<?php
namespace Enix\Import\Adapters;

use RuntimeException;

class WooCommerceCsvAdapter extends AbstractImportAdapter
{
    public function key(): string { return 'woocommerce'; }
    public function label(): string { return 'WooCommerce CSV'; }
    public function group(): string { return 'marketplace'; }
    public function description(): string { return 'Импорт CSV-каталога WooCommerce в Marketplace: товары, категории, цены и изображения.'; }
    public function icon(): string { return 'WC'; }
    public function sourceKind(): string { return 'file'; }
    public function acceptedExtensions(): array { return ['csv']; }
    public function extract(array $source, array $options = []): array
    {
        $file=$this->requireFile($source); $fh=fopen($file,'rb'); if(!$fh) throw new RuntimeException('Не удалось открыть CSV.');
        $header=fgetcsv($fh,0,','); if(!is_array($header)) throw new RuntimeException('CSV пуст.'); $header=array_map(fn($x)=>trim((string)$x),$header); $p=$this->package(['format'=>'woocommerce-csv']); $limit=$this->limit($options); $n=0;
        while(($values=fgetcsv($fh,0,','))!==false && $n++<$limit){ $r=[]; foreach($header as $i=>$key)$r[$key]=$values[$i]??''; $name=$r['Name']??$r['name']??''; if(trim((string)$name)==='')continue; $cats=$r['Categories']??$r['categories']??'Без категории'; $cat=trim(explode(',',(string)$cats)[0]??'Без категории'); $images=trim((string)($r['Images']??$r['images']??'')); $image=trim(explode(',',$images)[0]??''); $p['products'][]=['source_id'=>(string)($r['ID']??$r['SKU']??uniqid('wc-',true)),'title'=>$name,'slug'=>$r['Slug']??'','short_description'=>$r['Short description']??'','description'=>$r['Description']??'','price'=>$r['Regular price']??$r['Price']??0,'category'=>$cat?:'Без категории','image'=>$image,'status'=>(($r['Published']??'1')==='1'?'published':'draft'),'compatibility'=>'Импорт WooCommerce','version'=>'2.1.0','meta_keywords'=>$r['Tags']??'']; }
        fclose($fh); return $p;
    }
}
