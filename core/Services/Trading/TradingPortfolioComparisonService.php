<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * 2.1.0 portfolio aggregation, comparison and ranking for read-only systems.
 *
 * Cross-currency portfolios use an index curve normalised to 100. Native
 * balance/equity sums are shown only as diagnostic totals and are explicitly
 * marked as mixed-currency when account currencies differ.
 */
final class TradingPortfolioComparisonService
{
    private DatabaseInterface $db;
    private string $rootDir;
    private TradingAnalyticsService $accountAnalytics;

    public function __construct(DatabaseInterface $db, string $rootDir)
    {
        $this->db=$db;$this->rootDir=rtrim($rootDir,'/\\');$this->accountAnalytics=new TradingAnalyticsService($db);
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        $this->syncLegacyPortfolioLinks();
        return [
            'portfolio_summaries'=>$this->portfolioSummaries(false),
            'strategy_rankings'=>$this->rankAccounts(['fresh_days'=>0],false,true),
            'comparison_rows'=>$this->compareAccounts([],false),
            'comparison_presets'=>$this->safeFindAll('trading_comparison_presets',[],['order'=>'id DESC']),
        ];
    }

    public function syncLegacyPortfolioLinks(): int
    {
        $created=0;$now=date('Y-m-d H:i:s');
        foreach($this->safeFindAll('trading_accounts',[],['order'=>'id ASC']) as $account){
            $portfolioId=(int)($account['portfolio_id']??0);$accountId=(int)($account['id']??0);
            if($portfolioId<=0||$accountId<=0||$this->safeFindOne('trading_portfolio_accounts',['portfolio_id'=>$portfolioId,'account_id'=>$accountId])){continue;}
            $this->db->insert('trading_portfolio_accounts',['portfolio_id'=>$portfolioId,'account_id'=>$accountId,'weight'=>1.0,'is_active'=>1,'created_at'=>$now,'updated_at'=>$now]);$created++;
        }
        return $created;
    }

    public function linkAccount(int $portfolioId,int $accountId,float $weight=1.0): int
    {
        $portfolio=$this->requirePortfolio($portfolioId);$account=$this->requireAccount($accountId);$weight=$this->normalWeight($weight);$now=date('Y-m-d H:i:s');
        $old=$this->safeFindOne('trading_portfolio_accounts',['portfolio_id'=>$portfolioId,'account_id'=>$accountId]);
        if($old){$this->db->update('trading_portfolio_accounts',['weight'=>$weight,'is_active'=>1,'updated_at'=>$now],['id'=>(int)$old['id']]);$id=(int)$old['id'];}
        else{$id=$this->db->insert('trading_portfolio_accounts',['portfolio_id'=>$portfolioId,'account_id'=>$accountId,'weight'=>$weight,'is_active'=>1,'created_at'=>$now,'updated_at'=>$now]);}
        if((int)($account['portfolio_id']??0)<=0){$this->db->update('trading_accounts',['portfolio_id'=>$portfolioId,'updated_at'=>$now],['id'=>$accountId]);}
        $this->refreshPortfolio((int)$portfolio['id']);return $id;
    }

    public function unlinkAccount(int $portfolioId,int $accountId): void
    {
        $this->db->delete('trading_portfolio_accounts',['portfolio_id'=>$portfolioId,'account_id'=>$accountId]);
        $account=$this->safeFindOne('trading_accounts',['id'=>$accountId]);
        if((int)($account['portfolio_id']??0)===$portfolioId){$this->db->update('trading_accounts',['portfolio_id'=>0,'updated_at'=>date('Y-m-d H:i:s')],['id'=>$accountId]);}
        if($this->safeFindOne('trading_portfolios',['id'=>$portfolioId])){$this->refreshPortfolio($portfolioId);}
    }

    public function refreshAllPortfolios(): int
    {
        $this->syncLegacyPortfolioLinks();$count=0;
        foreach($this->safeFindAll('trading_portfolios',['is_active'=>1],['order'=>'id ASC']) as $portfolio){$this->refreshPortfolio((int)$portfolio['id']);$count++;}
        return $count;
    }

    /** @return array<string,mixed> */
    public function refreshPortfolio(int $portfolioId): array
    {
        $portfolio=$this->requirePortfolio($portfolioId);$accounts=$this->portfolioAccountRows($portfolioId,false);$analytics=$this->buildPortfolioAnalytics($portfolio,$accounts);$now=date('Y-m-d H:i:s');$json=json_encode($analytics,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $old=$this->safeFindOne('trading_portfolio_analytics',['portfolio_id'=>$portfolioId]);
        if($old){$this->db->update('trading_portfolio_analytics',['analytics_json'=>$json,'generated_at'=>$now,'updated_at'=>$now],['id'=>(int)$old['id']]);}
        else{$this->db->insert('trading_portfolio_analytics',['portfolio_id'=>$portfolioId,'analytics_json'=>$json,'generated_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);}
        $summary=(array)($analytics['summary']??[]);
        $this->db->insert('trading_portfolio_snapshots',['portfolio_id'=>$portfolioId,'captured_at'=>$now,'native_balance_sum'=>(float)($summary['native_balance_sum']??0),'native_equity_sum'=>(float)($summary['native_equity_sum']??0),'weighted_return_percent'=>(float)($summary['weighted_return_percent']??0),'max_drawdown_percent'=>(float)($summary['max_account_drawdown']??0),'analytics_json'=>$json,'created_at'=>$now]);
        return $analytics;
    }

    /** @return array<string,mixed> */
    public function cachedPortfolio(int $portfolioId): array
    {
        $row=$this->safeFindOne('trading_portfolio_analytics',['portfolio_id'=>$portfolioId]);$decoded=json_decode((string)($row['analytics_json']??''),true);
        return is_array($decoded)?$decoded:$this->refreshPortfolio($portfolioId);
    }

    /** @return array<int,array<string,mixed>> */
    public function portfolioSummaries(bool $publicOnly=true): array
    {
        $this->syncLegacyPortfolioLinks();$where=$publicOnly?['visibility'=>'public','is_active'=>1]:['is_active'=>1];$out=[];
        foreach($this->safeFindAll('trading_portfolios',$where,['order'=>'id DESC']) as $portfolio){$out[]=$this->decoratePortfolio($portfolio,$publicOnly);}
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public function publicPortfolios(): array { return $this->portfolioSummaries(true); }

    /** @return array<string,mixed>|null */
    public function publicPortfolioBySlug(string $slug): ?array
    {
        $slug=$this->slug($slug);$portfolio=$this->safeFindOne('trading_portfolios',['slug'=>$slug,'visibility'=>'public','is_active'=>1]);return $portfolio?$this->decoratePortfolio($portfolio,true):null;
    }

    /** @param array<string,mixed> $filters @return array<int,array<string,mixed>> */
    public function compareAccounts(array $filters=[],bool $publicOnly=true): array
    {
        $where=$publicOnly?['visibility'=>'public']:[];$out=[];
        foreach($this->safeFindAll('trading_accounts',$where,['order'=>'id DESC']) as $account){
            $row=$publicOnly?$this->publicComparisonRow($account):$this->comparisonRow($account);
            if(!$row||!$this->matchesFilters($row,$filters)){continue;}
            $out[]=$row;
        }
        $sort=(string)($filters['sort']??'gain');$allowed=['gain','max_drawdown','profit_factor','sharpe_ratio','recovery_factor','risk_score','trades','title'];if(!in_array($sort,$allowed,true)){$sort='gain';}$direction=strtolower((string)($filters['direction']??($sort==='max_drawdown'?'asc':'desc')))==='asc'?1:-1;
        usort($out,static function(array $a,array $b)use($sort,$direction):int{$av=$a[$sort]??0;$bv=$b[$sort]??0;return $direction*($av<=>$bv);});
        return $out;
    }

    /** @param array<string,mixed> $filters @return array<int,array<string,mixed>> */
    public function rankAccounts(array $filters=[],bool $publicOnly=true,bool $persist=false): array
    {
        $filters=array_merge(['min_trades'=>0,'min_active_days'=>0,'max_drawdown'=>100.0,'fresh_days'=>$publicOnly?7:0],$filters);$rows=[];
        foreach($this->compareAccounts($filters,$publicOnly) as $row){
            if($publicOnly&&($row['gain']===null||$row['max_drawdown']===null)){continue;}
            if((int)$row['trades']<(int)$filters['min_trades']||(int)$row['active_days']<(int)$filters['min_active_days']||(float)$row['max_drawdown']>(float)$filters['max_drawdown']){continue;}
            $freshDays=max(0,(int)$filters['fresh_days']);$lastTs=strtotime((string)($row['last_sync_at']??''))?:0;if($freshDays>0&&($lastTs<=0||$lastTs<time()-$freshDays*86400)){continue;}
            $score=$this->rankingScore($row);$row['ranking_score']=$score;$rows[]=$row;
        }
        usort($rows,static fn(array $a,array $b):int=>(float)$b['ranking_score']<=>(float)$a['ranking_score']);
        foreach($rows as $index=>&$row){$row['ranking_position']=$index+1;}unset($row);
        if($persist){$this->persistRankings($rows);}
        return $rows;
    }

    /** @param array<string,mixed> $filters */
    public function saveComparisonPreset(string $title,array $filters,string $visibility='private'): int
    {
        $title=trim($title);if($title===''){throw new RuntimeException('Укажите название набора сравнения.');}$slug=$this->slug($title);$visibility=in_array($visibility,['public','private','unlisted'],true)?$visibility:'private';$now=date('Y-m-d H:i:s');$data=['title'=>$title,'slug'=>$slug,'filters_json'=>json_encode($this->cleanFilters($filters),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'visibility'=>$visibility,'updated_at'=>$now];$old=$this->safeFindOne('trading_comparison_presets',['slug'=>$slug]);if($old){$this->db->update('trading_comparison_presets',$data,['id'=>(int)$old['id']]);return (int)$old['id'];}$data['created_at']=$now;return $this->db->insert('trading_comparison_presets',$data);
    }

    /** @return array<string,mixed> */
    private function decoratePortfolio(array $portfolio,bool $public): array
    {
        $id=(int)($portfolio['id']??0);$accounts=$this->portfolioAccountRows($id,$public);$analytics=$public?$this->buildPortfolioAnalytics($portfolio,$accounts):$this->cachedPortfolio($id);$portfolio['analytics']=$analytics;$portfolio['summary']=(array)($analytics['summary']??[]);$portfolio['accounts']=$accounts;return $portfolio;
    }

    /** @return array<int,array<string,mixed>> */
    private function portfolioAccountRows(int $portfolioId,bool $public): array
    {
        $links=$this->safeFindAll('trading_portfolio_accounts',['portfolio_id'=>$portfolioId,'is_active'=>1],['order'=>'id ASC']);$out=[];
        foreach($links as $link){$account=$this->safeFindOne('trading_accounts',['id'=>(int)($link['account_id']??0)]);if(!$account||($public&&(string)($account['visibility']??'')!=='public')){continue;}$row=$public?$this->publicComparisonRow($account):$this->comparisonRow($account);if(!$row){continue;}$row['portfolio_weight']=(float)($link['weight']??1);$out[]=$row;}
        return $out;
    }

    /** @return array<string,mixed> */
    private function comparisonRow(array $account): array
    {
        $id=(int)($account['id']??0);$analytics=$this->accountAnalytics->cachedForAccount($id);$s=(array)($analytics['summary']??[]);$broker=$this->safeFindOne('trading_brokers',['id'=>(int)($account['broker_id']??0)])??[];$robot=$this->safeFindOne('trading_robots',['id'=>(int)($account['robot_id']??0)])??[];$magic=$this->magicNumbers($id);$verification=$this->safeFindOne('trading_account_verifications',['account_id'=>$id,'verification_type'=>'connection']);
        return array_merge($account,[
            'analytics'=>$analytics,'stats'=>$s,'broker_name'=>(string)($broker['name']??''),'robot_title'=>(string)($robot['title']??''),'market_type'=>(string)($robot['market_type']??'forex'),'magic_numbers'=>$magic,'verified'=>(string)($verification['status']??'pending')==='verified',
            'gain'=>(float)($s['gain']??0),'max_drawdown'=>(float)($s['max_drawdown']??0),'profit_factor'=>(float)($s['profit_factor']??0),'win_rate'=>(float)($s['win_rate']??0),'expectancy'=>(float)($s['expectancy']??0),'recovery_factor'=>(float)($s['recovery_factor']??0),'sharpe_ratio'=>(float)($s['sharpe_ratio']??0),'risk_score'=>(int)($s['risk_score']??100),'trades'=>(int)($s['trades']??0),'active_days'=>(int)($s['active_days']??0),
        ]);
    }


    /** @return array<string,mixed>|null */
    private function publicComparisonRow(array $account): ?array
    {
        $safe=(new TradingPortfolioService($this->db,$this->rootDir))->publicAccount((int)($account['id']??0));
        if(!$safe){return null;}
        $row=$this->comparisonRow($account);$analytics=(array)($safe['analytics']??[]);$s=(array)($analytics['summary']??[]);$permissions=(array)($safe['permissions']??[]);
        $visible=static fn(string $key,bool $default=true):bool=>array_key_exists($key,$permissions)?(bool)$permissions[$key]:$default;
        $row['analytics']=$analytics;$row['stats']=(array)($safe['stats']??[]);
        foreach(['gain','max_drawdown','profit_factor','win_rate','expectancy','recovery_factor','sharpe_ratio','risk_score','trades','active_days'] as $key){$row[$key]=array_key_exists($key,$s)?$s[$key]:null;}
        if(!$visible('show_broker',true)){$row['broker_name']='';}
        if(!$visible('show_magic_numbers',false)){$row['magic_numbers']=[];}
        return $row;
    }

    /** @param array<string,mixed> $portfolio @param array<int,array<string,mixed>> $accounts @return array<string,mixed> */
    private function buildPortfolioAnalytics(array $portfolio,array $accounts): array
    {
        $totalWeight=array_sum(array_map(static fn(array $a):float=>max(0.000001,(float)($a['portfolio_weight']??1)),$accounts));$summary=['accounts_count'=>count($accounts),'weighted_return_percent'=>0.0,'weighted_gain'=>0.0,'weighted_max_drawdown'=>0.0,'max_account_drawdown'=>0.0,'weighted_risk_score'=>100.0,'native_balance_sum'=>0.0,'native_equity_sum'=>0.0,'trades'=>0,'real_accounts'=>0,'demo_accounts'=>0,'verified_accounts'=>0,'currencies'=>[],'mixed_currency'=>false];$allocation=[];$brokerAllocation=[];$platformAllocation=[];$currencyAllocation=[];
        foreach($accounts as &$account){$weight=max(0.000001,(float)($account['portfolio_weight']??1));$share=$totalWeight>0?$weight/$totalWeight:0;$account['weight_percent']=round($share*100,2);$summary['weighted_gain']+=$share*(float)$account['gain'];$summary['weighted_return_percent']=$summary['weighted_gain'];$summary['weighted_max_drawdown']+=$share*(float)$account['max_drawdown'];$summary['max_account_drawdown']=max((float)$summary['max_account_drawdown'],(float)$account['max_drawdown']);$summary['weighted_risk_score']+=$share*((float)$account['risk_score']-100);$summary['native_balance_sum']+=(float)($account['stats']['balance']??0);$summary['native_equity_sum']+=(float)($account['stats']['equity']??0);$summary['trades']+=(int)$account['trades'];$type=(string)($account['account_type']??'unknown');if($type==='real'){$summary['real_accounts']++;}if($type==='demo'){$summary['demo_accounts']++;}if(!empty($account['verified'])){$summary['verified_accounts']++;}$currency=(string)($account['currency']??'USD');$currencyAllocation[$currency]=($currencyAllocation[$currency]??0)+$share*100;$broker=(string)($account['broker_name']??'Без брокера');$brokerAllocation[$broker]=($brokerAllocation[$broker]??0)+$share*100;$platform=strtoupper((string)($account['platform']??'unknown'));$platformAllocation[$platform]=($platformAllocation[$platform]??0)+$share*100;$allocation[]=['account_id'=>(int)$account['id'],'title'=>(string)$account['title'],'weight_percent'=>round($share*100,2),'gain'=>(float)$account['gain'],'max_drawdown'=>(float)$account['max_drawdown'],'risk_score'=>(int)$account['risk_score'],'currency'=>$currency];}
        unset($account);$summary['weighted_gain']=round((float)$summary['weighted_gain'],2);$summary['weighted_return_percent']=$summary['weighted_gain'];$summary['weighted_max_drawdown']=round((float)$summary['weighted_max_drawdown'],2);$summary['weighted_risk_score']=round((float)$summary['weighted_risk_score'],2);$summary['native_balance_sum']=round((float)$summary['native_balance_sum'],2);$summary['native_equity_sum']=round((float)$summary['native_equity_sum'],2);$summary['currencies']=array_values(array_keys($currencyAllocation));$summary['mixed_currency']=count($currencyAllocation)>1;
        return ['summary'=>$summary,'index_series'=>$this->portfolioIndexSeries($accounts),'allocation'=>$allocation,'broker_allocation'=>$this->allocationRows($brokerAllocation,'broker'),'platform_allocation'=>$this->allocationRows($platformAllocation,'platform'),'currency_allocation'=>$this->allocationRows($currencyAllocation,'currency'),'generated_at'=>date('Y-m-d H:i:s'),'methodology'=>'Weighted index normalised to 100; native money sums are diagnostic only without FX conversion.'];
    }

    /** @param array<int,array<string,mixed>> $accounts @return array<int,array<string,mixed>> */
    private function portfolioIndexSeries(array $accounts): array
    {
        $dates=[];$curves=[];$totalWeight=0.0;
        foreach($accounts as $account){$series=(array)($account['analytics']['chart_series']??[]);if(!$series){continue;}$weight=max(0.000001,(float)($account['portfolio_weight']??1));$totalWeight+=$weight;$base=(float)($series[0]['equity']??0);if($base<=0){$base=(float)($series[0]['balance']??0);}if($base<=0){continue;}$curve=[];foreach($series as $point){$date=substr((string)($point['captured_at']??''),0,10);if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)){continue;}$equity=(float)($point['equity']??$point['balance']??0);$curve[$date]=$equity>0?$equity/$base*100:100.0;$dates[$date]=true;}$curves[]=['weight'=>$weight,'points'=>$curve];}
        if(!$curves){return [];}$dates=array_keys($dates);sort($dates);$out=[];$last=array_fill(0,count($curves),100.0);
        foreach($dates as $date){$value=0.0;$effectiveWeight=0.0;foreach($curves as $i=>$curve){if(isset($curve['points'][$date])){$last[$i]=(float)$curve['points'][$date];}$value+=(float)$curve['weight']*$last[$i];$effectiveWeight+=(float)$curve['weight'];}$index=$effectiveWeight>0?$value/$effectiveWeight:100.0;$out[]=['date'=>$date,'index_value'=>round($index,4),'return_percent'=>round($index-100,4)];}
        return $out;
    }

    /** @param array<string,float> $values @return array<int,array<string,mixed>> */
    private function allocationRows(array $values,string $label): array { arsort($values);$rows=[];foreach($values as $name=>$share){$rows[][$label]=(string)$name;$rows[count($rows)-1]['share_percent']=round((float)$share,2);}return $rows; }

    /** @param array<string,mixed> $row @param array<string,mixed> $filters */
    private function matchesFilters(array $row,array $filters): bool
    {
        foreach(['account_type','platform','market_type'] as $key){$want=trim((string)($filters[$key]??''));if($want!==''&&strtolower((string)($row[$key]??''))!==strtolower($want)){return false;}}
        $brokerId=(int)($filters['broker_id']??0);if($brokerId>0&&(int)($row['broker_id']??0)!==$brokerId){return false;}
        $magic=trim((string)($filters['magic_number']??''));if($magic!==''&&!in_array((int)$magic,(array)($row['magic_numbers']??[]),true)){return false;}
        $verified=trim((string)($filters['verified']??''));if($verified==='yes'&&empty($row['verified'])){return false;}if($verified==='no'&&!empty($row['verified'])){return false;}
        return true;
    }

    /** @return array<int,int> */
    private function magicNumbers(int $accountId): array
    {
        $numbers=[];foreach(['trading_positions','trading_orders','trading_deals'] as $table){foreach($this->safeFindAll($table,['account_id'=>$accountId]) as $row){$value=(int)($row['magic_number']??0);if($value!==0){$numbers[$value]=true;}}}$numbers=array_keys($numbers);sort($numbers);return array_values($numbers);
    }

    /** @param array<string,mixed> $row */
    private function rankingScore(array $row): float
    {
        $gain=max(-100.0,min(300.0,(float)($row['gain']??0)));$dd=max(0.0,(float)($row['max_drawdown']??0));$pf=max(0.0,min(5.0,(float)($row['profit_factor']??0)));$sharpe=max(-3.0,min(4.0,(float)($row['sharpe_ratio']??0)));$recovery=max(-5.0,min(10.0,(float)($row['recovery_factor']??0)));$risk=max(0,min(100,(int)($row['risk_score']??100)));$score=$risk*.35+max(-10,min(25,$gain*.2))+min(15,$pf*3)+max(-5,min(10,$sharpe*2))+max(-5,min(10,$recovery))+(!empty($row['verified'])?5:0)-min(15,$dd*.25);return round(max(0,min(100,$score)),2);
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function persistRankings(array $rows): void
    {
        $this->db->delete('trading_strategy_rankings',['entity_type'=>'account']);$now=date('Y-m-d H:i:s');foreach($rows as $row){$this->db->insert('trading_strategy_rankings',['entity_type'=>'account','entity_id'=>(int)$row['id'],'position'=>(int)$row['ranking_position'],'score'=>(float)$row['ranking_score'],'metrics_json'=>json_encode(['gain'=>$row['gain'],'max_drawdown'=>$row['max_drawdown'],'profit_factor'=>$row['profit_factor'],'sharpe_ratio'=>$row['sharpe_ratio'],'recovery_factor'=>$row['recovery_factor'],'risk_score'=>$row['risk_score']],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'generated_at'=>$now,'created_at'=>$now]);}
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    private function cleanFilters(array $filters): array { $out=[];foreach(['account_type','platform','market_type','broker_id','magic_number','verified','min_trades','min_active_days','max_drawdown','fresh_days','sort','direction'] as $key){if(isset($filters[$key])&&$filters[$key]!==''){$out[$key]=is_scalar($filters[$key])?(string)$filters[$key]:'';}}return $out; }
    private function normalWeight(float $weight): float{return round(max(0.000001,min(1000000.0,$weight)),6);}
    private function slug(string $value): string{$value=strtolower(trim($value));$value=preg_replace('/[^a-z0-9_-]+/','-',$value)??'';return trim($value,'-')?:'comparison-'.date('YmdHis');}
    private function requirePortfolio(int $id): array{$row=$this->safeFindOne('trading_portfolios',['id'=>$id]);if(!$row){throw new RuntimeException('Торговый портфель не найден.');}return $row;}
    private function requireAccount(int $id): array{$row=$this->safeFindOne('trading_accounts',['id'=>$id]);if(!$row){throw new RuntimeException('Торговый счёт не найден.');}return $row;}
    private function safeFindAll(string $table,array $conditions=[],array $options=[]):array{try{return $this->db->findAll($table,$conditions,$options);}catch(Throwable $e){return [];}}
    private function safeFindOne(string $table,array $conditions=[]):?array{try{return $this->db->findOne($table,$conditions);}catch(Throwable $e){return null;}}
}
