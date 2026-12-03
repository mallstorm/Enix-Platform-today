<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;
use Enix\Database\DatabaseInterface;
use RuntimeException;

/** Local similarity checks; this does not claim uniqueness across the Internet. */
final class EditorialOriginality
{
    public function __construct(private DatabaseInterface $db) {}
    public static function words(string $text): array
    {
        return preg_split('/[^\pL\pN]+/u',Text::lower(html_entity_decode(strip_tags($text),ENT_QUOTES|ENT_HTML5,'UTF-8')),-1,PREG_SPLIT_NO_EMPTY) ?: [];
    }
    public static function fingerprint(string $text): string { $w=array_unique(self::words($text));sort($w);return hash('sha256',implode(' ',$w)); }
    public static function similarity(string $a,string $b): float
    {
        $a=array_unique(self::words($a));$b=array_unique(self::words($b));
        return !$a || !$b?0:count(array_intersect($a,$b))/max(1,min(count($a),count($b)));
    }
    public function corpus(int $excludePost=0): array
    {
        $out=[];
        for ($offset=0;;$offset+=200) {
            $rows=$this->db->findAll('posts',[],['order'=>'id ASC','limit'=>200,'offset'=>$offset]);
            foreach ($rows as $row) { if ((int)$row['id']!==$excludePost) { $out[]=$row; } }
            if (count($rows)<200) { break; }
            if ($offset>=9800) { throw new RuntimeException('Архив больше 10 000 материалов: требуется расширенная проверка оригинальности.'); }
        }
        return $out;
    }
    public function topicDuplicate(string $topic,array $candidates=[]): string
    {
        foreach ($this->corpus() as $post) {
            if (self::similarity($topic,(string)$post['title'])>=0.82) { return 'Похожая тема уже есть в CMS #'.$post['id'].': '.$post['title']; }
        }
        foreach ($candidates as $candidate) {
            if (in_array($candidate['status'],['ready','queued'],true) && self::similarity($topic,$candidate['topic'])>=0.82) { return 'Повтор темы банка #'.$candidate['id'].': '.$candidate['topic']; }
        }
        return '';
    }
    private static function shingles(string $text): array
    {
        $w=self::words($text);$out=[];
        for ($i=0;$i+5<=count($w);$i++) { $out[implode(' ',array_slice($w,$i,5))]=true; }
        return $out;
    }
    public function check(string $html,array $sources=[],int $excludePost=0): array
    {
        $own=self::shingles($html);$matches=[];
        if (count($own)<20) { return ['method'=>'local_5_word_shingles','checked'=>false,'matches'=>[],'blockers'=>['Текст слишком короткий для проверки оригинальности.']]; }
        $documents=[];
        foreach ($this->corpus($excludePost) as $post) { $documents[]=['id'=>'post:'.$post['id'],'text'=>$post['full_content'] ?? '']; }
        foreach ($sources as $source) { $documents[]=['id'=>$source['id'],'text'=>$source['text']]; }
        foreach ($documents as $document) {
            $other=self::shingles((string)$document['text']);$ratio=count(array_intersect_key($own,$other))/count($own);
            if ($ratio>=0.65) { $matches[]=['document'=>$document['id'],'overlap'=>round($ratio,3)]; }
        }
        return ['method'=>'local_5_word_shingles','checked'=>true,'documents'=>count($documents),'matches'=>$matches,'blockers'=>$matches?['Высокое совпадение с архивом или разрешённым источником; переработайте текст.']:[]];
    }
}
