<?php
namespace Enix\Import\Adapters;

class WordPressSqlAdapter extends AbstractDbImportAdapter
{
    public function key(): string{return'wordpress_sql';} public function label(): string{return'WordPress SQL-бэкап';} public function group(): string{return'cms';}
    public function description(): string{return'SQL-бэкап WordPress: записи, страницы, рубрики, теги, пользователи, комментарии, обложки и старые URL.';} public function icon(): string{return'WP SQL';} public function defaultPrefix(): string{return'wp_';}
    public function extract(array $source,array $options=[]):array
    {
        $db=$this->db($source);$lim=$this->limit($options);$p=$this->package(['format'=>'wordpress-sql']);
        $terms=[];foreach($db->rows('terms',$lim*3)as$r)$terms[(string)($r['term_id']??'')]=$r;
        $tax=[];foreach($db->rows('term_taxonomy',$lim*4)as$r){$id=(string)($r['term_taxonomy_id']??'');$tax[$id]=$r;$term=$terms[(string)($r['term_id']??'')]??[];$item=['source_id'=>$id,'parent_source_id'=>(string)($r['parent']??''),'name'=>$term['name']??'','slug'=>$term['slug']??'','description'=>$r['description']??''];if(($r['taxonomy']??'')==='category'&&$this->enabled($options,'categories'))$p['categories'][]=$item;elseif(($r['taxonomy']??'')==='post_tag'&&$this->enabled($options,'tags'))$p['tags'][]=$item;}
        if($this->enabled($options,'users'))foreach($db->rows('users',$lim)as$r)$p['users'][]=['source_id'=>(string)($r['ID']??''),'name'=>$r['display_name']??$r['user_login']??'','username'=>$r['user_login']??'','email'=>$r['user_email']??'','registered_at'=>$r['user_registered']??null,'website'=>$r['user_url']??''];
        $rel=[];foreach($db->rows('term_relationships',$lim*8)as$r)$rel[(string)($r['object_id']??'')][]=(string)($r['term_taxonomy_id']??'');
        $meta=[];if($db->exists('postmeta'))foreach($db->rows('postmeta',$lim*12)as$r)$meta[(string)($r['post_id']??'')][(string)($r['meta_key']??'')]=(string)($r['meta_value']??'');
        $attachments=[];$rawPosts=$db->rows('posts',$lim*5);foreach($rawPosts as$r)if(($r['post_type']??'')==='attachment')$attachments[(string)($r['ID']??'')]=(string)($r['guid']??'');
        foreach($rawPosts as$r){$type=(string)($r['post_type']??'post');if(!in_array($type,['post','page'],true))continue;$id=(string)($r['ID']??'');$status=(($r['post_status']??'')==='publish')?'published':'draft';$thumb=$attachments[(string)($meta[$id]['_thumbnail_id']??'')]??'';$tagIds=[];$cat='';foreach($rel[$id]??[]as$tid){$taxonomy=(string)($tax[$tid]['taxonomy']??'');if($taxonomy==='category'&&$cat==='')$cat=$tid;if($taxonomy==='post_tag')$tagIds[]=$tid;}$item=['source_id'=>$id,'user_source_id'=>(string)($r['post_author']??''),'title'=>$r['post_title']??'','slug'=>$r['post_name']??'','content'=>$r['post_content']??'','excerpt'=>$r['post_excerpt']??'','status'=>$status,'created_at'=>$r['post_date']??null,'updated_at'=>$r['post_modified']??null,'old_url'=>$r['guid']??'','image'=>$thumb];if($type==='page'){if($this->enabled($options,'pages'))$p['pages'][]=$item;}else{if($this->enabled($options,'posts')){$item['category_source_id']=$cat;$item['tag_source_ids']=$tagIds;$p['posts'][]=$item;}}}
        if($this->enabled($options,'comments'))foreach($db->rows('comments',$lim*5)as$r)$p['comments'][]=['source_id'=>(string)($r['comment_ID']??''),'post_source_id'=>(string)($r['comment_post_ID']??''),'parent_source_id'=>(string)($r['comment_parent']??''),'user_source_id'=>(string)($r['user_id']??''),'author_name'=>$r['comment_author']??'','author_email'=>$r['comment_author_email']??'','content'=>$r['comment_content']??'','ip_address'=>$r['comment_author_IP']??'','status'=>(($r['comment_approved']??'')==='1'?'approved':'pending'),'created_at'=>$r['comment_date']??null];
        $p['warnings'][]='Плагины WordPress и произвольные post_type не выполняются. WooCommerce импортируйте отдельным SQL-адаптером магазина.';return$p;
    }
}
