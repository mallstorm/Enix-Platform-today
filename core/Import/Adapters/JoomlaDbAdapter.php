<?php
namespace Enix\Import\Adapters;

class JoomlaDbAdapter extends AbstractDbImportAdapter
{
    public function key(): string{return 'joomla';} public function label(): string{return 'Joomla';} public function group(): string{return 'cms';} public function description(): string{return 'База Joomla 3–5: материалы, категории, пользователи и теги ядра com_content.';} public function icon(): string{return 'J!';} public function defaultPrefix(): string{return 'jos_';}
    public function extract(array $source,array $options=[]): array
    {
        $db=$this->db($source);$lim=$this->limit($options);$p=$this->package(['format'=>'joomla-db']);
        foreach($db->rows('categories',$lim) as $r){if(($r['extension']??'com_content')!=='com_content')continue;$p['categories'][]=['source_id'=>(string)($r['id']??''),'parent_source_id'=>(string)($r['parent_id']??''),'name'=>$r['title']??'','slug'=>$r['alias']??'','description'=>$r['description']??''];}
        foreach($db->rows('users',$lim) as $r)$p['users'][]=['source_id'=>(string)($r['id']??''),'name'=>$r['name']??$r['username']??'','username'=>$r['username']??'','email'=>$r['email']??'','registered_at'=>$r['registerDate']??null];
        foreach($db->rows('tags',$lim) as $r)$p['tags'][]=['source_id'=>(string)($r['id']??''),'name'=>$r['title']??'','slug'=>$r['alias']??''];
        $tagMap=[]; if($db->exists('contentitem_tag_map'))foreach($db->rows('contentitem_tag_map',$lim*4)as$r)$tagMap[(string)($r['content_item_id']??'')][]=(string)($r['tag_id']??'');
        foreach($db->rows('content',$lim) as $r)$p['posts'][]=['source_id'=>(string)($r['id']??''),'category_source_id'=>(string)($r['catid']??''),'user_source_id'=>(string)($r['created_by']??''),'title'=>$r['title']??'','slug'=>$r['alias']??'','short_content'=>$r['introtext']??'','content'=>($r['introtext']??'').($r['fulltext']??''),'status'=>((int)($r['state']??0)===1?'published':'draft'),'created_at'=>$r['created']??null,'updated_at'=>$r['modified']??null,'published_at'=>$r['publish_up']??null,'views'=>$r['hits']??0,'tag_source_ids'=>$tagMap[(string)($r['id']??'')]??[],'meta_description'=>$r['metadesc']??'','meta_keywords'=>$r['metakey']??''];
        $p['warnings'][]='Дополнительные компоненты Joomla (K2, VirtueMart, JoomShopping, Zoo) не смешиваются с ядром и требуют отдельного адаптера.';return$p;
    }
}
