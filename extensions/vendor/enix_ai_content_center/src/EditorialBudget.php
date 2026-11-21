<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;
use Enix\Database\DatabaseInterface;
use RuntimeException;

/** Reservations are serialized with editorial writes. A crashed request keeps its reservation. */
final class EditorialBudget
{
    public function __construct(private DatabaseInterface $db,private AiContentRepository $repo) {}
    public function reserve(int $channel,float $quote,?int $now=null): int
    {
        if (!is_finite($quote) || $quote<0) { throw new RuntimeException('Некорректная оценка стоимости запроса.'); }
        $now ??= time();$quote=ceil($quote*1e8)/1e8;
        return $this->repo->editorial()->synchronized(function() use($channel,$quote,$now):int {
            $policy=$this->repo->research()->policy($channel);$limits=(array)($policy['automation'] ?? []);
            if (($limits['mode'] ?? '')!=='automatic' || !$this->repo->automation()->ready()) { throw new RuntimeException('Автоматический режим выключен или миграция 003 не применена.'); }
            $keys=['day'=>$channel.':day:'.gmdate('Y-m-d',$now),'month'=>$channel.':month:'.gmdate('Y-m',$now)];
            foreach ($keys as $period=>$key) {
                $row=$this->db->findOne('ai_content_editorial_budget_windows',['window_key'=>$key]);
                $row ??= ['window_key'=>$key,'channel_id'=>$channel,'request_count'=>0,'spent'=>0,'reserved'=>0];
                if ((int)$row['request_count']>=(int)($limits[$period.'_requests'] ?? 0) || (float)$row['spent']+(float)$row['reserved']+$quote>(float)($limits[$period.'_usd'] ?? 0)+0.000000001) { throw new RuntimeException('Лимит AI редакции исчерпан: '.$period.' (UTC).'); }
                $data=['request_count'=>(int)$row['request_count']+1,'reserved'=>(float)$row['reserved']+$quote];
                if ($this->db->findOne('ai_content_editorial_budget_windows',['window_key'=>$key])) { $this->db->update('ai_content_editorial_budget_windows',$data,['window_key'=>$key]); }
                else { $this->db->insert('ai_content_editorial_budget_windows',array_replace($row,$data)); }
            }
            return $this->db->insert('ai_content_editorial_budget_reservations',['channel_id'=>$channel,'day_key'=>$keys['day'],'month_key'=>$keys['month'],'quote_amount'=>$quote,'actual_amount'=>null,'status'=>'reserved','created_at'=>gmdate('Y-m-d H:i:s',$now),'updated_at'=>gmdate('Y-m-d H:i:s',$now)]);
        });
    }
    public function settle(int $id,?float $actual): void
    {
        $this->repo->editorial()->synchronized(function() use($id,$actual):void {
            $row=$this->db->findOne('ai_content_editorial_budget_reservations',['id'=>$id]);
            if (!$row || $row['status']!=='reserved') { return; }
            $quote=(float)$row['quote_amount'];$amount=$actual!==null && is_finite($actual) && $actual>=0?ceil($actual*1e8)/1e8:$quote;
            foreach (['day_key','month_key'] as $field) {
                $window=$this->db->findOne('ai_content_editorial_budget_windows',['window_key'=>$row[$field]]);
                $this->db->update('ai_content_editorial_budget_windows',['reserved'=>max(0,(float)$window['reserved']-$quote),'spent'=>(float)$window['spent']+$amount],['window_key'=>$row[$field]]);
            }
            $this->db->update('ai_content_editorial_budget_reservations',['status'=>'settled','actual_amount'=>$amount,'updated_at'=>gmdate('Y-m-d H:i:s')],['id'=>$id]);
            if ($amount>$quote+0.00000001) {
                $channel=(int)$row['channel_id'];$this->db->update('ai_content_channels',['enabled'=>0,'last_error'=>'Стоимость AI превысила резерв; проверьте ставки.'],['id'=>$channel]);
                $this->repo->automation()->event($channel,0,'budget_overrun','Расход превысил резерв. Автоматическая подготовка приостановлена; проверьте ставки моделей.');
            }
        });
    }
    public function windows(int $channel): array { return $this->db->findAll('ai_content_editorial_budget_windows',['channel_id'=>$channel],['order'=>'window_key DESC','limit'=>20]); }
}
