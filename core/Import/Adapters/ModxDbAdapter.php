<?php
namespace Enix\Import\Adapters;
class ModxDbAdapter extends AbstractDbImportAdapter
{
 public function key():string{return'modx';}public function label():string{return'MODX Revolution';}public function group():string{return'cms';}public function description():string{return'База MODX Revolution: документы Resource, дерево страниц и базовые SEO-поля.';}public function icon():string{return'MX';}public function defaultPrefix():string{return'modx_';}
 public function extract(array$source,array$options=[]):array{$db=$this->db($source);$p=$this->package(['format'=>'modx-db']);foreach($db->rows('site_content',$this->limit($options))as$r){if(!empty($r['deleted']))continue;$p['pages'][]=['source_id'=>(string)($r['id']??''),'title'=>$r['pagetitle']??$r['longtitle']??'','slug'=>$r['alias']??'','content'=>$r['content']??'','status'=>!empty($r['published'])?'published':'draft','sort_order'=>$r['menuindex']??0,'created_at'=>!empty($r['createdon'])?date('Y-m-d H:i:s',(int)$r['createdon']):null,'updated_at'=>!empty($r['editedon'])?date('Y-m-d H:i:s',(int)$r['editedon']):null,'meta_description'=>$r['description']??''];}$p['warnings'][]='Template Variables, чанки и сниппеты MODX не исполняются в Enix Platform; переносится безопасное содержимое документов.';return$p;}
}
