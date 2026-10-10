<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Enix Platform 2.1.0 Trading Signals catalog.
 *
 * This service intentionally stops at monitoring, discovery and catalogue
 * subscriptions. It does not create execution events, copy trades or expose
 * subscriber-agent endpoints.
 */
final class TradingSignalsCatalogService
{
    private DatabaseInterface $db;
    private string $rootDir;

    public function __construct(DatabaseInterface $db,string $rootDir)
    {
        $this->db=$db;$this->rootDir=rtrim($rootDir,'/\\');
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        return [
            'signal_providers'=>$this->decorateProviders($this->safeFindAll('trading_signal_providers',[],['order'=>'id DESC']),false),
            'signal_products'=>$this->decorateProducts($this->safeFindAll('trading_signal_products',[],['order'=>'id DESC']),false),
            'signal_plans'=>$this->safeFindAll('trading_signal_plans',[],['order'=>'product_id ASC, sort_order ASC, id ASC']),
            'signal_reviews'=>$this->safeFindAll('trading_signal_reviews',[],['order'=>'id DESC']),
            'signal_subscriptions'=>$this->safeFindAll('trading_signal_subscriptions',[],['order'=>'id DESC']),
            'signal_change_log'=>$this->safeFindAll('trading_signal_change_log',[],['order'=>'id DESC']),
            'signal_public_catalog_url'=>'/trading/signals',
        ];
    }

    /** @param array<string,mixed> $input */
    public function createProvider(array $input): int
    {
        $name=$this->required($input['display_name']??$input['title']??'','Название поставщика');
        $slug=$this->uniqueSlug('trading_signal_providers',(string)($input['slug']??$name),(int)($input['id']??0));$now=$this->now();
        $data=['slug'=>$slug,'display_name'=>$name,'company_name'=>trim((string)($input['company_name']??'')),'bio'=>trim((string)($input['bio']??'')),'website'=>trim((string)($input['website']??'')),'support_contact'=>trim((string)($input['support_contact']??'')),'avatar_url'=>trim((string)($input['avatar_url']??'')),'status'=>$this->enum((string)($input['status']??'active'),['active','draft','suspended'],'active'),'verified'=>!empty($input['verified'])?1:0,'updated_at'=>$now];
        $id=(int)($input['id']??0);if($id>0&&$this->safeFindOne('trading_signal_providers',['id'=>$id])){$this->db->update('trading_signal_providers',$data,['id'=>$id]);return $id;}
        $data['created_at']=$now;return $this->db->insert('trading_signal_providers',$data);
    }

    /** @param array<string,mixed> $input */
    public function createProduct(array $input): int
    {
        $providerId=(int)($input['provider_id']??0);$this->requireProvider($providerId);
        $title=$this->required($input['title']??'','Название сигнала');$id=(int)($input['id']??0);$slug=$this->uniqueSlug('trading_signal_products',(string)($input['slug']??$title),$id);$now=$this->now();
        $sourceType=$this->enum((string)($input['source_type']??'manual'),['account','portfolio','manual'],'manual');$accountId=$sourceType==='account'?(int)($input['source_account_id']??0):0;$portfolioId=$sourceType==='portfolio'?(int)($input['source_portfolio_id']??0):0;
        $visibility=$this->enum((string)($input['visibility']??'private'),['public','private','unlisted'],'private');$status=$this->enum((string)($input['status']??'draft'),['draft','published','paused','archived'],'draft');
        if($status==='published'&&$visibility!=='private'){$this->assertPublicSource($sourceType,$accountId,$portfolioId);}
        $data=['provider_id'=>$providerId,'slug'=>$slug,'title'=>$title,'short_description'=>trim((string)($input['short_description']??'')),'full_description'=>trim((string)($input['full_description']??'')),'market_type'=>$this->enum((string)($input['market_type']??'forex'),['forex','stocks','crypto','mixed'],'forex'),'platform'=>$this->enum((string)($input['platform']??'mixed'),['mt4','mt5','ctrader','ibkr','alpaca','crypto','mixed'],'mixed'),'source_type'=>$sourceType,'source_account_id'=>$accountId,'source_portfolio_id'=>$portfolioId,'risk_profile'=>$this->enum((string)($input['risk_profile']??'moderate'),['low','moderate','high','speculative'],'moderate'),'minimum_deposit'=>max(0,(float)($input['minimum_deposit']??0)),'visibility'=>$visibility,'status'=>$status,'subscription_enabled'=>isset($input['subscription_enabled'])?(!empty($input['subscription_enabled'])?1:0):1,'updated_at'=>$now];
        if($status==='published'){$data['published_at']=$now;}
        if($id>0&&$this->safeFindOne('trading_signal_products',['id'=>$id])){$this->db->update('trading_signal_products',$data,['id'=>$id]);$productId=$id;}
        else{$data+=['subscriber_count'=>0,'average_rating'=>0,'reviews_count'=>0,'published_at'=>$status==='published'?$now:null,'created_at'=>$now];$productId=$this->db->insert('trading_signal_products',$data);}
        $this->addChangeLog(['product_id'=>$productId,'change_type'=>'product','title'=>$id>0?'Карточка стратегии обновлена':'Карточка стратегии создана','details'=>'Карточка стратегии обновлена. Доступ real-copy управляется отдельным product gate.','visibility'=>'public']);
        return $productId;
    }

    /** @param array<string,mixed> $input */
    public function createPlan(array $input): int
    {
        $productId=(int)($input['product_id']??0);$this->requireProduct($productId);$now=$this->now();
        $data=['product_id'=>$productId,'title'=>$this->required($input['title']??'','Название тарифа'),'billing_period'=>$this->enum((string)($input['billing_period']??'monthly'),['free','monthly','yearly','one_time'],'monthly'),'price'=>max(0,(float)($input['price']??0)),'currency'=>strtoupper(substr(preg_replace('/[^A-Za-z]/','',(string)($input['currency']??'USD')),0,8))?:'USD','trial_days'=>max(0,(int)($input['trial_days']??0)),'description'=>trim((string)($input['description']??'')),'status'=>$this->enum((string)($input['status']??'active'),['active','inactive','archived'],'active'),'sort_order'=>(int)($input['sort_order']??100),'updated_at'=>$now];
        $id=(int)($input['id']??0);if($id>0&&$this->safeFindOne('trading_signal_plans',['id'=>$id])){$this->db->update('trading_signal_plans',$data,['id'=>$id]);$planId=$id;}else{$data['created_at']=$now;$planId=$this->db->insert('trading_signal_plans',$data);}
        $this->addChangeLog(['product_id'=>$productId,'change_type'=>'plan','title'=>'Тарифы обновлены','details'=>'Обновлены условия подписки на стратегию. Исполнение регулируется независимыми real-only gates.','visibility'=>'public']);return $planId;
    }

    /** @param array<string,mixed> $input */
    public function createReview(array $input): int
    {
        $productId=(int)($input['product_id']??0);$this->requireProduct($productId);$rating=(int)($input['rating']??0);if($rating<1||$rating>5){throw new RuntimeException('Оценка отзыва должна быть от 1 до 5.');}$now=$this->now();
        $id=$this->db->insert('trading_signal_reviews',['product_id'=>$productId,'author_name'=>$this->required($input['author_name']??'','Имя автора'),'rating'=>$rating,'title'=>trim((string)($input['title']??'')),'body'=>trim((string)($input['body']??'')),'status'=>$this->enum((string)($input['status']??'pending'),['pending','approved','rejected'],'pending'),'verified_subscriber'=>!empty($input['verified_subscriber'])?1:0,'created_at'=>$now,'updated_at'=>$now]);$this->refreshProductMetrics($productId);return $id;
    }

    public function moderateReview(int $reviewId,string $status): void
    {
        $row=$this->safeFindOne('trading_signal_reviews',['id'=>$reviewId]);if(!$row){throw new RuntimeException('Отзыв не найден.');}$status=$this->enum($status,['pending','approved','rejected'],'pending');$this->db->update('trading_signal_reviews',['status'=>$status,'updated_at'=>$this->now()],['id'=>$reviewId]);$this->refreshProductMetrics((int)$row['product_id']);
    }

    /** @param array<string,mixed> $input */
    public function recordSubscription(array $input): int
    {
        $productId=(int)($input['product_id']??0);$this->requireProduct($productId);$planId=(int)($input['plan_id']??0);if($planId>0){$plan=$this->safeFindOne('trading_signal_plans',['id'=>$planId,'product_id'=>$productId]);if(!$plan){throw new RuntimeException('Тариф не принадлежит выбранной стратегии.');}}
        $now=$this->now();$id=$this->db->insert('trading_signal_subscriptions',['product_id'=>$productId,'plan_id'=>$planId,'subscriber_ref_masked'=>trim((string)($input['subscriber_ref_masked']??'')),'status'=>$this->enum((string)($input['status']??'active'),['pending','active','cancelled','expired'],'active'),'starts_at'=>trim((string)($input['starts_at']??''))?:$now,'expires_at'=>trim((string)($input['expires_at']??''))?:null,'created_at'=>$now,'updated_at'=>$now]);$this->refreshProductMetrics($productId);return $id;
    }

    /** @param array<string,mixed> $input */
    public function addChangeLog(array $input): int
    {
        $productId=(int)($input['product_id']??0);$this->requireProduct($productId);$now=$this->now();return $this->db->insert('trading_signal_change_log',['product_id'=>$productId,'change_type'=>$this->slug((string)($input['change_type']??'update')),'title'=>$this->required($input['title']??'','Заголовок изменения'),'details'=>trim((string)($input['details']??'')),'visibility'=>$this->enum((string)($input['visibility']??'public'),['public','internal'],'public'),'occurred_at'=>trim((string)($input['occurred_at']??''))?:$now,'created_at'=>$now]);
    }

    public function setProductStatus(int $productId,string $status): void
    {
        $product=$this->requireProduct($productId);$status=$this->enum($status,['draft','published','paused','archived'],'draft');if($status==='published'&&(string)($product['visibility']??'private')!=='private'){$this->assertPublicSource((string)($product['source_type']??'manual'),(int)($product['source_account_id']??0),(int)($product['source_portfolio_id']??0));}$data=['status'=>$status,'updated_at'=>$this->now()];if($status==='published'){$data['published_at']=$this->now();}$this->db->update('trading_signal_products',$data,['id'=>$productId]);$this->addChangeLog(['product_id'=>$productId,'change_type'=>'status','title'=>'Статус стратегии: '.$status,'details'=>'Изменён статус карточки в мониторинговом каталоге.','visibility'=>'public']);
    }

    /** @return array<string,mixed> */
    public function refreshProductMetrics(int $productId): array
    {
        $this->requireProduct($productId);$reviews=$this->safeFindAll('trading_signal_reviews',['product_id'=>$productId,'status'=>'approved']);$sum=0;foreach($reviews as $review){$sum+=(int)($review['rating']??0);}$subscriptions=$this->safeFindAll('trading_signal_subscriptions',['product_id'=>$productId,'status'=>'active']);$data=['subscriber_count'=>count($subscriptions),'average_rating'=>count($reviews)?round($sum/count($reviews),2):0,'reviews_count'=>count($reviews),'updated_at'=>$this->now()];$this->db->update('trading_signal_products',$data,['id'=>$productId]);return $data;
    }

    public function refreshAllMetrics(): int
    {
        $count=0;foreach($this->safeFindAll('trading_signal_products') as $product){$this->refreshProductMetrics((int)$product['id']);$count++;}return $count;
    }

    /** @param array<string,mixed> $filters @return array<int,array<string,mixed>> */
    public function publicCatalog(array $filters=[]): array
    {
        $out=[];foreach($this->safeFindAll('trading_signal_products',['status'=>'published','visibility'=>'public'],['order'=>'id DESC']) as $product){$decorated=$this->decorateProduct($product,true);if($this->matchesFilters($decorated,$filters)){$out[]=$decorated;}}
        $sort=(string)($filters['sort']??'rating');$allowed=['rating','subscribers','growth','drawdown','price','title'];if(!in_array($sort,$allowed,true)){$sort='rating';}usort($out,static function(array $a,array $b)use($sort):int{$key=['rating'=>'average_rating','subscribers'=>'subscriber_count','growth'=>'growth','drawdown'=>'max_drawdown','price'=>'minimum_plan_price','title'=>'title'][$sort];$av=$a[$key]??0;$bv=$b[$key]??0;return $sort==='drawdown'||$sort==='price'?($av<=>$bv):($bv<=>$av);});return $out;
    }

    /** @return array<string,mixed>|null */
    public function publicProductBySlug(string $slug): ?array
    {
        $row=$this->safeFindOne('trading_signal_products',['slug'=>$this->slug($slug),'status'=>'published']);if(!$row||!in_array((string)($row['visibility']??''),['public','unlisted'],true)){return null;}return $this->decorateProduct($row,true);
    }

    /** @return array<string,mixed>|null */
    public function publicProviderBySlug(string $slug): ?array
    {
        $row=$this->safeFindOne('trading_signal_providers',['slug'=>$this->slug($slug),'status'=>'active']);if(!$row){return null;}$provider=$this->decorateProvider($row,true);$provider['products']=array_values(array_filter($this->publicCatalog(),static fn(array $product):bool=>(int)($product['provider_id']??0)===(int)($row['id']??0)));return $provider;
    }

    /** @return array<string,int> */
    /** @param array<string,mixed> $product @return array<string,mixed> */
    private function decorateProduct(array $product,bool $public): array
    {
        $id=(int)($product['id']??0);$provider=$this->safeFindOne('trading_signal_providers',['id'=>(int)($product['provider_id']??0)]);$plans=$this->safeFindAll('trading_signal_plans',['product_id'=>$id,'status'=>'active'],['order'=>'sort_order ASC, id ASC']);$reviews=$this->safeFindAll('trading_signal_reviews',$public?['product_id'=>$id,'status'=>'approved']:['product_id'=>$id],['order'=>'id DESC']);$changes=$this->safeFindAll('trading_signal_change_log',$public?['product_id'=>$id,'visibility'=>'public']:['product_id'=>$id],['order'=>'occurred_at DESC, id DESC']);
        $source=$this->publicSource((string)($product['source_type']??'manual'),(int)($product['source_account_id']??0),(int)($product['source_portfolio_id']??0));$metrics=$this->sourceMetrics($source);$prices=array_map(static fn(array $plan):float=>(float)($plan['price']??0),$plans);$minPrice=$prices?min($prices):0;
        $product['provider']=$provider?$this->decorateProvider($provider,$public):null;$product['plans']=$plans;$product['reviews']=$reviews;$product['change_log']=$changes;$product['source']=$source;$product['source_metrics']=$metrics;$product['minimum_plan_price']=$minPrice;$product['pricing_type']=$minPrice<=0?'free':'paid';$product['growth']=$metrics['growth'];$product['max_drawdown']=$metrics['max_drawdown'];$product['profit_factor']=$metrics['profit_factor'];$product['expected_payoff']=$metrics['expected_payoff'];$product['risk_score']=$metrics['risk_score'];$product['copying_available']=!empty($product['real_copy_allowed']);$product['execution_available']=!empty($product['real_copy_allowed']);return $product;
    }

    /** @param array<string,mixed>|null $source @return array<string,mixed> */
    private function sourceMetrics(?array $source): array
    {
        $stats=(array)($source['stats']??[]);$summary=(array)($source['summary']??[]);return ['growth'=>$stats['gain']??$summary['weighted_return_percent']??null,'max_drawdown'=>$stats['max_drawdown']??$summary['weighted_max_drawdown']??null,'profit_factor'=>$stats['profit_factor']??null,'expected_payoff'=>$stats['expectancy']??null,'recovery_factor'=>$stats['recovery_factor']??null,'sharpe_ratio'=>$stats['sharpe_ratio']??null,'risk_score'=>$stats['risk_score']??$summary['weighted_risk_score']??null,'trades'=>$stats['trades']??$summary['trades']??null,'leverage'=>$source['leverage']??null];
    }

    /** @return array<string,mixed>|null */
    private function publicSource(string $type,int $accountId,int $portfolioId): ?array
    {
        if($type==='account'&&$accountId>0){return (new TradingPortfolioService($this->db,$this->rootDir))->publicAccount($accountId);}if($type==='portfolio'&&$portfolioId>0){$row=$this->safeFindOne('trading_portfolios',['id'=>$portfolioId,'visibility'=>'public','is_active'=>1]);return $row?(new TradingPortfolioComparisonService($this->db,$this->rootDir))->publicPortfolioBySlug((string)($row['slug']??'')):null;}return null;
    }

    private function assertPublicSource(string $type,int $accountId,int $portfolioId): void
    {
        if($type==='manual'){throw new RuntimeException('Публичная стратегия должна быть привязана к подтверждённому read-only счёту или портфелю. Ручной источник разрешён только для черновика или приватной карточки.');}
        if(!$this->publicSource($type,$accountId,$portfolioId)){throw new RuntimeException('Для публичной стратегии выберите публичный read-only счёт или публичный портфель.');}
        if($type==='account'&&!$this->isVerifiedAccount($accountId)){throw new RuntimeException('Публичная стратегия должна ссылаться на подтверждённый read-only счёт.');}
        if($type==='portfolio'&&!$this->isVerifiedPortfolio($portfolioId)){throw new RuntimeException('Публичная стратегия должна ссылаться на портфель из подтверждённых публичных read-only счетов.');}
    }

    private function isVerifiedAccount(int $accountId): bool
    {
        $account=$this->safeFindOne('trading_accounts',['id'=>$accountId,'visibility'=>'public']);if(!$account){return false;}if((string)($account['verification_status']??'')==='verified'){return true;}$verification=$this->safeFindOne('trading_account_verifications',['account_id'=>$accountId,'verification_type'=>'connection']);return (string)($verification['status']??'')==='verified';
    }

    private function isVerifiedPortfolio(int $portfolioId): bool
    {
        $portfolio=$this->safeFindOne('trading_portfolios',['id'=>$portfolioId,'visibility'=>'public','is_active'=>1]);if(!$portfolio){return false;}(new TradingPortfolioComparisonService($this->db,$this->rootDir))->syncLegacyPortfolioLinks();$links=$this->safeFindAll('trading_portfolio_accounts',['portfolio_id'=>$portfolioId,'is_active'=>1]);if(!$links){return false;}foreach($links as $link){if(!$this->isVerifiedAccount((int)($link['account_id']??0))){return false;}}return true;
    }

    /** @param array<string,mixed> $product @param array<string,mixed> $filters */
    private function matchesFilters(array $product,array $filters): bool
    {
        foreach(['market_type','platform','risk_profile','pricing_type'] as $key){$expected=trim((string)($filters[$key]??''));if($expected!==''&&$expected!=='all'&&(string)($product[$key]??'')!==$expected){return false;}}
        $q=$this->lower(trim((string)($filters['q']??'')));if($q!==''&&!str_contains($this->lower((string)($product['title']??'').' '.(string)($product['short_description']??'').' '.(string)($product['provider']['display_name']??'')),$q)){return false;}
        $rating=(float)($filters['min_rating']??0);if($rating>0&&(float)($product['average_rating']??0)<$rating){return false;}$dd=(float)($filters['max_drawdown']??0);if($dd>0&&($product['max_drawdown']===null||(float)$product['max_drawdown']>$dd)){return false;}return true;
    }

    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function decorateProducts(array $rows,bool $public): array { return array_map(fn(array $row):array=>$this->decorateProduct($row,$public),$rows); }
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function decorateProviders(array $rows,bool $public): array { return array_map(fn(array $row):array=>$this->decorateProvider($row,$public),$rows); }
    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function decorateProvider(array $row,bool $public): array { if($public){unset($row['support_contact']);}$row['products_count']=$this->db->count('trading_signal_products',['provider_id'=>(int)($row['id']??0),'status'=>'published']);return $row; }
    /** @return array<string,mixed> */
    private function requireProvider(int $id): array { $row=$this->safeFindOne('trading_signal_providers',['id'=>$id]);if(!$row){throw new RuntimeException('Поставщик сигналов не найден.');}return $row; }
    /** @return array<string,mixed> */
    private function requireProduct(int $id): array { $row=$this->safeFindOne('trading_signal_products',['id'=>$id]);if(!$row){throw new RuntimeException('Стратегия каталога не найдена.');}return $row; }
    private function uniqueSlug(string $table,string $value,int $ignoreId=0): string { $base=$this->slug($value);if($base===''){$base='item';}$slug=$base;$i=2;while(($row=$this->safeFindOne($table,['slug'=>$slug]))&&(int)($row['id']??0)!==$ignoreId){$slug=$base.'-'.$i++;}return $slug; }
    private function slug(string $value): string { $value=$this->lower(trim($value));$value=preg_replace('/[^a-z0-9а-яё_-]+/u','-',$value)??'';return trim($value,'-_'); }
    private function lower(string $value): string { return function_exists('mb_strtolower')?mb_strtolower($value,'UTF-8'):strtolower($value); }
    private function required(mixed $value,string $label): string { $value=trim((string)$value);if($value===''){throw new RuntimeException($label.' обязательно.');}return $value; }
    private function enum(string $value,array $allowed,string $fallback): string { return in_array($value,$allowed,true)?$value:$fallback; }
    private function now(): string { return date('Y-m-d H:i:s'); }
    /** @return array<int,array<string,mixed>> */
    private function safeFindAll(string $table,array $where=[],array $options=[]): array { try{return $this->db->findAll($table,$where,$options);}catch(Throwable $e){return [];} }
    /** @return array<string,mixed>|null */
    private function safeFindOne(string $table,array $where=[]): ?array { try{return $this->db->findOne($table,$where);}catch(Throwable $e){return null;} }
}
