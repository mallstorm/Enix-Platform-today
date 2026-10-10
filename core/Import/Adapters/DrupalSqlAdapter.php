<?php
namespace Enix\Import\Adapters;

class DrupalSqlAdapter extends AbstractDbImportAdapter
{
    public function key():string{return'drupal_sql';} public function label():string{return'Drupal SQL-бэкап';} public function group():string{return'cms';}
    public function description():string{return'SQL-бэкап Drupal 8–11: базовые материалы, страницы, пользователи, таксономии и комментарии.';} public function icon():string{return'DR SQL';} public function defaultPrefix():string{return'';}
    public function extract(array$source,array$options=[]):array
    {
        $db=$this->db($source);$lim=$this->limit($options);$p=$this->package(['format'=>'drupal-sql']);
        $body=[];if($db->exists('node__body'))foreach($db->rows('node__body',$lim*4)as$r)$body[(string)($r['entity_id']??'')]=(string)($r['body_value']??'');
        if($this->enabled($options,'users')&&$db->exists('users_field_data'))foreach($db->rows('users_field_data',$lim)as$r)$p['users'][]=['source_id'=>(string)($r['uid']??''),'name'=>$r['name']??'','username'=>$r['name']??'','email'=>$r['mail']??'','registered_at'=>!empty($r['created'])?date('Y-m-d H:i:s',(int)$r['created']):null];
        if($this->enabled($options,'categories')&&$db->exists('taxonomy_term_field_data'))foreach($db->rows('taxonomy_term_field_data',$lim)as$r)$p['categories'][]=['source_id'=>(string)($r['tid']??''),'name'=>$r['name']??'','slug'=>'term-'.($r['tid']??''),'description'=>''];
        if($db->exists('node_field_data'))foreach($db->rows('node_field_data',$lim*3)as$r){$id=(string)($r['nid']??'');$item=['source_id'=>$id,'user_source_id'=>(string)($r['uid']??''),'title'=>$r['title']??'','slug'=>'node-'.$id,'content'=>$body[$id]??'','status'=>!empty($r['status'])?'published':'draft','created_at'=>!empty($r['created'])?date('Y-m-d H:i:s',(int)$r['created']):null,'updated_at'=>!empty($r['changed'])?date('Y-m-d H:i:s',(int)$r['changed']):null,'old_url'=>'/node/'.$id];if(($r['type']??'')==='page'){if($this->enabled($options,'pages'))$p['pages'][]=$item;}elseif($this->enabled($options,'posts'))$p['posts'][]=$item;}
        if($this->enabled($options,'comments')&&$db->exists('comment_field_data'))foreach($db->rows('comment_field_data',$lim*4)as$r)$p['comments'][]=['source_id'=>(string)($r['cid']??''),'post_source_id'=>(string)($r['entity_id']??''),'parent_source_id'=>(string)($r['pid']??''),'user_source_id'=>(string)($r['uid']??''),'author_name'=>$r['name']??'','author_email'=>$r['mail']??'','content'=>'','status'=>!empty($r['status'])?'approved':'pending','created_at'=>!empty($r['created'])?date('Y-m-d H:i:s',(int)$r['created']):null];
        $p['warnings'][]='Drupal допускает произвольные bundles и поля. Базовый SQL-адаптер переносит безопасные сущности ядра; нестандартные поля подготовьте через JSON Enix Import.';return$p;
    }
}
