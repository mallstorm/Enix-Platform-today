<?php
namespace Enix\Import\Adapters;

class WooCommerceSqlAdapter extends AbstractDbImportAdapter
{
    public function key():string{return'woocommerce_sql';} public function label():string{return'WooCommerce SQL-бэкап';} public function group():string{return'marketplace';}
    public function description():string{return'SQL-бэкап WordPress + WooCommerce: товары и категории направляются прямо в Marketplace Enix Platform.';} public function icon():string{return'Woo SQL';} public function defaultPrefix():string{return'wp_';}
    public function extract(array$source,array$options=[]):array
    {
        $db=$this->db($source);$lim=$this->limit($options);$p=$this->package(['format'=>'woocommerce-sql']);
        $terms=[];foreach($db->rows('terms',$lim*4)as$r)$terms[(string)($r['term_id']??'')]=$r;
        $tax=[];foreach($db->rows('term_taxonomy',$lim*5)as$r)$tax[(string)($r['term_taxonomy_id']??'')]=$r;
        $rel=[];foreach($db->rows('term_relationships',$lim*10)as$r)$rel[(string)($r['object_id']??'')][]=(string)($r['term_taxonomy_id']??'');
        $meta=[];foreach($db->rows('postmeta',$lim*16)as$r)$meta[(string)($r['post_id']??'')][(string)($r['meta_key']??'')]=(string)($r['meta_value']??'');
        $rows=$db->rows('posts',$lim*8);$attachments=[];foreach($rows as$r)if(($r['post_type']??'')==='attachment')$attachments[(string)($r['ID']??'')]=(string)($r['guid']??'');
        foreach($rows as$r){if(($r['post_type']??'')!=='product')continue;$id=(string)($r['ID']??'');$category='Без категории';foreach($rel[$id]??[]as$tid){$t=$tax[$tid]??[];if(($t['taxonomy']??'')==='product_cat'){$category=(string)(($terms[(string)($t['term_id']??'')]['name']??'Без категории'));break;}}$m=$meta[$id]??[];$p['products'][]=['source_id'=>$id,'title'=>$r['post_title']??('Товар '.$id),'slug'=>$r['post_name']??'','description'=>$r['post_content']??'','short_description'=>$r['post_excerpt']??'','price'=>$m['_price']??$m['_regular_price']??0,'category'=>$category,'status'=>(($r['post_status']??'')==='publish'?'published':'draft'),'image'=>$attachments[(string)($m['_thumbnail_id']??'')]??'','sku'=>$m['_sku']??'','old_url'=>$r['guid']??'','compatibility'=>'Импорт WooCommerce SQL'];}
        $p['warnings'][]='Вариации, заказы, платёжные данные и плагины WooCommerce намеренно не импортируются. Базовые товары садятся в Marketplace.';return$p;
    }
}
