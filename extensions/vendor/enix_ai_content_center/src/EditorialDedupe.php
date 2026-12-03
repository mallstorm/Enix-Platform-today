<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;
use Enix\Database\DatabaseInterface;

/**
 * Topic de-duplication across the whole site and across ALL editorials.
 * Local heuristic: stemmed word sets, title similarity and thesis overlap. It is not an embedding model; the discovery
 * agent additionally reports `novel` / `duplicate_post_ids`, and both signals must agree before a topic is accepted.
 * A repeat of an existing post is allowed only as a justified update: the post must be old enough and the news hook
 * must carry a fact (number, version, year) that the existing post does not contain.
 */
final class EditorialDedupe
{
    public const UPDATE_MIN_AGE_DAYS=30;
    private const STOP=['как','что','это','для','или','при','про','над','под','без','the','and','for','with','how','what','your','you'];
    public function __construct(private DatabaseInterface $db,private AiContentRepository $repo) {}
    public static function stems(string $text): array
    {
        $out=[];
        foreach (EditorialOriginality::words($text) as $word) {
            if (Text::len($word)<3 || in_array($word,self::STOP,true)) { continue; }
            $out[Text::sub($word,0,5)]=true;
        }
        return array_keys($out);
    }
    public static function score(string $a,string $b): float
    {
        $x=self::stems($a);$y=self::stems($b);
        if (count($x)<2 || count($y)<2) { return $a!=='' && Text::lower(trim($a))===Text::lower(trim($b))?1.0:0.0; }
        $common=count(array_intersect($x,$y));
        $jaccard=$common/max(1,count(array_unique(array_merge($x,$y))));$contain=$common/max(1,min(count($x),count($y)));
        return max($jaccard/0.6*0.82,$contain);   // jaccard 0.6 ≙ duplicate threshold 0.82
    }
    private static function novelFact(string $hook,string $existing): bool
    {
        if (preg_match_all('/\d+(?:[.,]\d+)*/u',$hook,$m)) {
            $have=EditorialOriginality::words($existing);
            foreach ($m[0] as $token) { if (!in_array(Text::lower($token),$have,true) && !str_contains($existing,$token)) { return true; } }
        }
        return false;
    }
    private function postAgeDays(array $post): ?int
    {
        $date=(string)($post['published_at'] ?? '') ?: (string)($post['created_at'] ?? '');
        $time=$date!==''?strtotime($date.' UTC'):false;
        return $time===false?null:(int)floor((time()-$time)/86400);
    }
    /**
     * @param array{exclude_candidate?:int,theses?:array,update_of?:int,hook?:string} $ctx
     * @return array{verdict:string,reason:string,matches:array<int,array<string,mixed>>,update_of:int}
     */
    public function check(string $topic,int $channelId,array $ctx=[]): array
    {
        $theses=trim(implode(' ',array_map('strval',(array)($ctx['theses'] ?? []))));$hook=trim((string)($ctx['hook'] ?? ''));$updateOf=(int)($ctx['update_of'] ?? 0);
        $matches=[];
        foreach ($this->repo->research()->originality()->corpus() as $post) {
            $s=max(self::score($topic,(string)$post['title']),$theses!==''?self::score($theses,(string)$post['title'].' '.(string)($post['short_content'] ?? ''))*0.9:0);
            if ($s>=0.82) { $matches[]=['kind'=>'post','id'=>(int)$post['id'],'title'=>(string)$post['title'],'score'=>round($s,2),'post'=>$post]; }
        }
        $names=[];foreach ($this->repo->editorial()->channels() as $channel) { $names[(int)$channel['id']]=(string)$channel['name']; }
        if ($this->repo->research()->ready()) {
            foreach ($this->db->findAll('ai_content_topic_candidates',[],['order'=>'id DESC','limit'=>2000]) as $candidate) {
                if (!in_array($candidate['status'],['ready','queued'],true) || (int)$candidate['id']===(int)($ctx['exclude_candidate'] ?? 0)) { continue; }
                $s=self::score($topic,(string)$candidate['topic']);
                if ($s>=0.82) { $matches[]=['kind'=>'candidate','id'=>(int)$candidate['id'],'title'=>(string)$candidate['topic'],'score'=>round($s,2),'channel'=>$names[(int)$candidate['channel_id']] ?? ('#'.$candidate['channel_id'])]; }
            }
        }
        if ($this->repo->automation()->ready()) {
            foreach ($this->db->findAll('ai_content_editorial_calendar',[],['order'=>'item_id DESC','limit'=>500]) as $row) {
                if (!in_array($row['status'],['preparing','waiting','revising','needs_review','paused'],true)) { continue; }
                $item=$this->repo->editorial()->item((int)$row['item_id']);$project=$item?$this->repo->project((int)$item['project_id']):null;
                if (!$project) { continue; }
                $s=self::score($topic,(string)$project['name']);
                if ($s>=0.82) { $matches[]=['kind'=>'in_flight','id'=>(int)$row['item_id'],'title'=>(string)$project['name'],'score'=>round($s,2),'channel'=>$names[(int)$row['channel_id']] ?? ('#'.$row['channel_id'])]; }
            }
        }
        if (!$matches) { return ['verdict'=>'unique','reason'=>'','matches'=>[],'update_of'=>0]; }
        usort($matches,static fn($a,$b)=>$b['score']<=>$a['score']);
        $top=$matches[0];$public=array_map(static function(array $m): array { unset($m['post']);return $m; },$matches);
        // Justified update: only against one old post, and only with a genuinely new fact.
        if (count($matches)===1 && $top['kind']==='post' && $updateOf>0 && $updateOf===$top['id'] && $hook!=='') {
            $age=$this->postAgeDays($top['post']);
            $existing=(string)$top['post']['title'].' '.(string)($top['post']['short_content'] ?? '').' '.strip_tags((string)($top['post']['full_content'] ?? ''));
            if ($age!==null && $age>=self::UPDATE_MIN_AGE_DAYS && self::novelFact($hook,$existing)) {
                return ['verdict'=>'update_allowed','reason'=>'Обновление материала CMS #'.$top['id'].': '.Text::sub($hook,0,300),'matches'=>$public,'update_of'=>$top['id']];
            }
        }
        $where=['post'=>'в CMS #','candidate'=>'в банке тем редакции «','in_flight'=>'в подготовке у редакции «'][$top['kind']];
        $label=$top['kind']==='post'?$where.$top['id'].': '.$top['title']:$where.($top['channel'] ?? '').'»: '.$top['title'];
        return ['verdict'=>'duplicate','reason'=>'Повтор темы '.$label,'matches'=>$public,'update_of'=>0];
    }
}
