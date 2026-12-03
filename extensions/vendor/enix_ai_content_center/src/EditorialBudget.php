<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;
use Enix\Database\DatabaseInterface;
use RuntimeException;

/**
 * Reservations are serialized with editorial writes. A crashed request keeps its reservation.
 * ACC 3.0 adds a spend ledger (migration 004) for per-article, per-agent and token limits.
 * Limits are optional: an absent key means "no limit"; a present positive value is enforced before the request is sent.
 */
final class EditorialBudget
{
    private const EPS=0.000000001;
    public function __construct(private DatabaseInterface $db,private AiContentRepository $repo) {}
    public function ledgerReady(): bool
    {
        try { return (bool)$this->db->findOne('ai_content_editorial_state',['id'=>4]); } catch (\Throwable) { return false; }
    }
    private static function limit(array $limits,string $key): ?float
    {
        if (!array_key_exists($key,$limits) || $limits[$key]===null || $limits[$key]==='') { return null; }
        $value=(float)$limits[$key];return $value>0?$value:null;
    }
    /** Sums money and tokens from ledger rows. Unknown actual cost is counted at the reserved quote (conservative). */
    private function totals(array $conditions): array
    {
        $amount=0.0;$tokens=0;$unknown=0;
        foreach ($this->db->findAll('ai_content_editorial_spend',$conditions) as $row) {
            $amount+=$row['actual_amount']!==null?(float)$row['actual_amount']:(float)$row['quote_amount'];
            $tokens+=$row['input_tokens']!==null&&$row['output_tokens']!==null?(int)$row['input_tokens']+(int)$row['output_tokens']:(int)$row['tokens_reserved'];
            if ($row['status']==='settled' && empty($row['cost_known'])) { $unknown++; }
        }
        return ['amount'=>$amount,'tokens'=>$tokens,'unknown'=>$unknown];
    }
    private function assertLedger(int $channel,array $limits,float $quote,int $project,string $agent,int $tokens,array $keys): void
    {
        $declared=false;
        foreach (['article_usd','article_tokens','day_tokens','month_tokens'] as $key) { if (self::limit($limits,$key)!==null) { $declared=true; } }
        if (!empty($limits['agent_day_usd'])) { $declared=true; }
        if (!$this->ledgerReady()) {
            if ($declared) { throw new RuntimeException('Заданы лимиты 3.0 (статья, агент, токены): примените миграцию 004_ai_editorial_agents.sql.'); }
            return;
        }
        if ($project>0) {
            $t=$this->totals(['project_id'=>$project]);
            if (($l=self::limit($limits,'article_usd'))!==null && $t['amount']+$quote>$l+self::EPS) { throw new RuntimeException('Лимит бюджета статьи исчерпан (USD).'); }
            if (($l=self::limit($limits,'article_tokens'))!==null && $t['tokens']+$tokens>$l) { throw new RuntimeException('Лимит токенов статьи исчерпан.'); }
        }
        $agentLimit=self::limit((array)($limits['agent_day_usd'] ?? []),$agent);
        if ($agentLimit!==null) {
            $t=$this->totals(['channel_id'=>$channel,'agent'=>$agent,'day_key'=>$keys['day']]);
            if ($t['amount']+$quote>$agentLimit+self::EPS) { throw new RuntimeException('Дневной лимит агента «'.EditorialAgents::label($agent).'» исчерпан (UTC).'); }
        }
        foreach (['day'=>'day_key','month'=>'month_key'] as $period=>$column) {
            if (($l=self::limit($limits,$period.'_tokens'))!==null) {
                $t=$this->totals(['channel_id'=>$channel,$column=>$keys[$period]]);
                if ($t['tokens']+$tokens>$l) { throw new RuntimeException('Лимит токенов редакции исчерпан: '.$period.' (UTC).'); }
            }
        }
    }
    public function reserve(int $channel,float $quote,?int $now=null,int $project=0,string $agent='architect',int $tokens=0,string $model=''): int
    {
        if (!is_finite($quote) || $quote<0) { throw new RuntimeException('Некорректная оценка стоимости запроса.'); }
        $now ??= time();$quote=ceil($quote*1e8)/1e8;
        return $this->repo->editorial()->synchronized(function() use($channel,$quote,$now,$project,$agent,$tokens,$model):int {
            $policy=$this->repo->research()->policy($channel);$limits=(array)($policy['automation'] ?? []);
            if (($limits['mode'] ?? '')!=='automatic' || !$this->repo->automation()->ready()) { throw new RuntimeException('Автоматический режим выключен или миграция 003 не применена.'); }
            $keys=['day'=>$channel.':day:'.gmdate('Y-m-d',$now),'month'=>$channel.':month:'.gmdate('Y-m',$now)];
            $this->assertLedger($channel,$limits,$quote,$project,$agent,$tokens,['day'=>gmdate('Y-m-d',$now),'month'=>gmdate('Y-m',$now)]);
            foreach ($keys as $period=>$key) {
                $row=$this->db->findOne('ai_content_editorial_budget_windows',['window_key'=>$key]);
                $row ??= ['window_key'=>$key,'channel_id'=>$channel,'request_count'=>0,'spent'=>0,'reserved'=>0];
                if ((int)$row['request_count']>=(int)($limits[$period.'_requests'] ?? 0) || (float)$row['spent']+(float)$row['reserved']+$quote>(float)($limits[$period.'_usd'] ?? 0)+self::EPS) { throw new RuntimeException('Лимит AI редакции исчерпан: '.$period.' (UTC).'); }
                $data=['request_count'=>(int)$row['request_count']+1,'reserved'=>(float)$row['reserved']+$quote];
                if ($this->db->findOne('ai_content_editorial_budget_windows',['window_key'=>$key])) { $this->db->update('ai_content_editorial_budget_windows',$data,['window_key'=>$key]); }
                else { $this->db->insert('ai_content_editorial_budget_windows',array_replace($row,$data)); }
            }
            $stamp=gmdate('Y-m-d H:i:s',$now);
            $id=$this->db->insert('ai_content_editorial_budget_reservations',['channel_id'=>$channel,'day_key'=>$keys['day'],'month_key'=>$keys['month'],'quote_amount'=>$quote,'actual_amount'=>null,'status'=>'reserved','created_at'=>$stamp,'updated_at'=>$stamp]);
            if ($this->ledgerReady()) {
                $this->db->insert('ai_content_editorial_spend',['reservation_id'=>$id,'channel_id'=>$channel,'project_id'=>$project,'agent'=>$agent,'model'=>Text::sub($model,0,190),'day_key'=>gmdate('Y-m-d',$now),'month_key'=>gmdate('Y-m',$now),'tokens_reserved'=>max(0,$tokens),'input_tokens'=>null,'output_tokens'=>null,'quote_amount'=>$quote,'actual_amount'=>null,'cost_known'=>0,'status'=>'reserved','created_at'=>$stamp,'updated_at'=>$stamp]);
            }
            return $id;
        });
    }
    /** @param array{input_tokens?:int,output_tokens?:int}|null $usage */
    public function settle(int $id,?float $actual,?array $usage=null): void
    {
        $this->repo->editorial()->synchronized(function() use($id,$actual,$usage):void {
            $row=$this->db->findOne('ai_content_editorial_budget_reservations',['id'=>$id]);
            if (!$row || $row['status']!=='reserved') { return; }
            $quote=(float)$row['quote_amount'];$known=$actual!==null && is_finite($actual) && $actual>=0;$amount=$known?ceil($actual*1e8)/1e8:$quote;
            foreach (['day_key','month_key'] as $field) {
                $window=$this->db->findOne('ai_content_editorial_budget_windows',['window_key'=>$row[$field]]);
                $this->db->update('ai_content_editorial_budget_windows',['reserved'=>max(0,(float)$window['reserved']-$quote),'spent'=>(float)$window['spent']+$amount],['window_key'=>$row[$field]]);
            }
            $this->db->update('ai_content_editorial_budget_reservations',['status'=>'settled','actual_amount'=>$amount,'updated_at'=>gmdate('Y-m-d H:i:s')],['id'=>$id]);
            if ($this->ledgerReady() && $this->db->findOne('ai_content_editorial_spend',['reservation_id'=>$id])) {
                $data=['status'=>'settled','actual_amount'=>$amount,'cost_known'=>$known?1:0,'updated_at'=>gmdate('Y-m-d H:i:s')];
                if ($usage && isset($usage['input_tokens'],$usage['output_tokens'])) { $data['input_tokens']=max(0,(int)$usage['input_tokens']);$data['output_tokens']=max(0,(int)$usage['output_tokens']); }
                $this->db->update('ai_content_editorial_spend',$data,['reservation_id'=>$id]);
            }
            if ($amount>$quote+0.00000001) {
                $channel=(int)$row['channel_id'];$this->db->update('ai_content_channels',['enabled'=>0,'last_error'=>'Стоимость AI превысила резерв; проверьте ставки.'],['id'=>$channel]);
                $this->repo->automation()->event($channel,0,'budget_overrun','Расход превысил резерв. Автоматическая подготовка приостановлена; проверьте ставки моделей.');
            }
        });
    }
    private static function accumulate(array $bucket,float $amount,int $tokens,bool $estimated): array
    {
        return ['requests'=>$bucket['requests']+1,'amount'=>$bucket['amount']+$amount,'tokens'=>$bucket['tokens']+$tokens,'estimated'=>$bucket['estimated'] || $estimated];
    }
    public function windows(int $channel): array { return $this->db->findAll('ai_content_editorial_budget_windows',['channel_id'=>$channel],['order'=>'window_key DESC','limit'=>20]); }
    /** Spend by agent and by article for the admin UI. Unknown actual cost is shown as an estimate, never as zero. */
    public function ledger(int $channel,int $limit=500): array
    {
        if (!$this->ledgerReady()) { return ['ready'=>false,'agents'=>[],'articles'=>[],'unknown'=>0]; }
        $agents=[];$articles=[];$unknown=0;
        foreach ($this->db->findAll('ai_content_editorial_spend',['channel_id'=>$channel],['order'=>'reservation_id DESC','limit'=>$limit]) as $row) {
            $amount=$row['actual_amount']!==null?(float)$row['actual_amount']:(float)$row['quote_amount'];
            $tokens=$row['input_tokens']!==null&&$row['output_tokens']!==null?(int)$row['input_tokens']+(int)$row['output_tokens']:(int)$row['tokens_reserved'];
            $est=$row['status']==='reserved' || empty($row['cost_known']);if ($row['status']==='settled' && empty($row['cost_known'])) { $unknown++; }
            $agentKey=(string)$row['agent'];$articleKey=(int)$row['project_id'];
            $agents[$agentKey] ??= ['requests'=>0,'amount'=>0.0,'tokens'=>0,'estimated'=>false];
            $articles[$articleKey] ??= ['requests'=>0,'amount'=>0.0,'tokens'=>0,'estimated'=>false];
            $agents[$agentKey]=self::accumulate($agents[$agentKey],$amount,$tokens,$est);
            $articles[$articleKey]=self::accumulate($articles[$articleKey],$amount,$tokens,$est);
        }
        return ['ready'=>true,'agents'=>$agents,'articles'=>$articles,'unknown'=>$unknown];
    }
}
