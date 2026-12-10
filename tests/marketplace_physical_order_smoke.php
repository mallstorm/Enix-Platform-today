<?php
declare(strict_types=1);
use Enix\Database\SQLiteDatabase;
use Enix\Services\Marketplace\PhysicalMarketplaceService;
use Enix\Services\Marketplace\MarketplaceStorageService;

define('ROOT_DIR',dirname(__DIR__)); define('CORE_DIR',ROOT_DIR.'/core');
define('DATA_DIR',sys_get_temp_dir().'/enix_physical_order_'.bin2hex(random_bytes(5)));
require CORE_DIR.'/Autoloader.php';
\Enix\Core\Autoloader::register();
if (!SQLiteDatabase::isSupported()) { echo "SKIP: PDO SQLite unavailable\n"; exit; }
mkdir(DATA_DIR,0700,true);
$db=new SQLiteDatabase(['driver'=>'sqlite','prefix'=>'enix_','sqlite_path'=>DATA_DIR.'/test.sqlite']);
function marketCheck(bool $ok,string $reason): void { if (!$ok) { throw new RuntimeException($reason); } }
try {
    $db->connect();
    foreach (['marketplace_products','marketplace_fulfillment_products','marketplace_fulfillment_orders','marketplace_fulfillment_lines',
            'marketplace_fulfillment_sellers','marketplace_fulfillment_payment_notes','marketplace_orders','marketplace_order_items','marketplace_order_events','marketplace_product_licenses'] as $table) {
        $db->replaceTable($table,[]);
    }
    $item=$db->insert('marketplace_products',['author_id'=>7,'title'=>'Упаковка тестового мела','currency'=>'RUB','price'=>120,'discount_percent'=>0,'status'=>'published','sales_count'=>0]);
    $physical=new PhysicalMarketplaceService($db);
    $config=$physical->productConfig(['product_type'=>'physical','stock_quantity'=>6,'shipping_mode'=>'both','shipping_price'=>'48.50',
        'pickup_address'=>'Тестовый склад','physical_unit'=>'упаковка 500 г','physical_delivery_label'=>'Доставка магазина']);
    $physical->saveProductConfig($item,$config);
    $buyer=['id'=>9,'status'=>'active','email'=>'market-test@example.test'];
    $info=['recipient_name'=>'Покупатель стенда','recipient_phone'=>'+7 900 100-00-00','delivery_address'=>'Тестовый адрес 10'];
    $q=$physical->quote([$item=>2],7);
    marketCheck($q['subtotal']==='240.00' && $q['shipping_price']==='48.50' && $q['total']==='288.50','Incorrect item and shipping amount');
    $pickup=$physical->create([$item=>2],7,$buyer,$info+['fulfillment_method'=>'pickup','payment_method'=>'pay_on_pickup']);
    marketCheck((float)$pickup['amount']===240.0 && $pickup['status']==='pending_payment','Pickup must exclude delivery charge');
    $id=(int)$pickup['id'];
    marketCheck((int)$physical->product($item)['stock_quantity']===4,'Quantity was not reserved');
    marketCheck($physical->changeStatus($id,'ready_pickup',7) && $physical->changeStatus($id,'completed',7),'Pickup handover did not complete');
    marketCheck($physical->details($physical->order($id))['fulfillment_status']==='completed','Fulfillment status did not persist');
    marketCheck($db->count('marketplace_product_licenses')===0,'Physical pickup issued a license');

    $physical->saveSellerPayment(7,'Тестовые реквизиты владельца');
    $delivery=$physical->create([$item=>3],7,$buyer,$info+['fulfillment_method'=>'delivery','payment_method'=>'manual_card'],$physical->sellerPayment(7));
    $id=(int)$delivery['id'];
    marketCheck((float)$delivery['amount']===408.50 && (int)$physical->product($item)['stock_quantity']===1,'Wrong delivery total or reservation');
    $storage=new MarketplaceStorageService($db,ROOT_DIR);
    $physical->saveSellerPayment(7,'Новые тестовые реквизиты');
    marketCheck($physical->orderPaymentNote($id)==='Тестовые реквизиты владельца','Order payment notes were not preserved');
    marketCheck($physical->changeStatus($id,'payment_confirmed',7),'Seller could not confirm manual payment');
    marketCheck($physical->changeStatus($id,'shipped',7,'QA-TRACK-123') && $physical->changeStatus($id,'completed',7),'Delivery state did not reach completion');
    $recipient=$physical->details($physical->order($id),true);
    marketCheck($recipient['tracking_code']==='QA-TRACK-123' && $recipient['delivery_address']==='Тестовый адрес 10' && $recipient['shipping_amount']==='48.50','Delivery snapshot is incomplete');
    marketCheck((int)$db->findOne('marketplace_products',['id'=>$item])['sales_count']===5,'Completed unit count was incorrect');

    $cancel=$physical->create([$item=>1],7,$buyer,$info+['fulfillment_method'=>'delivery','payment_method'=>'manual_card']);
    $id=(int)$cancel['id'];
    $blocked=false;
    try { $physical->create([$item=>1],7,$buyer,$info+['fulfillment_method'=>'delivery','payment_method'=>'manual_card']); }
    catch (DomainException) { $blocked=true; }
    marketCheck($blocked && $db->count('marketplace_orders')===3,'Out-of-stock validation retained a partial order');
    marketCheck($storage->updateOrderStatus($id,'cancelled') && $storage->updateOrderStatus($id,'cancelled'),'Cancellation should be safe to repeat');
    marketCheck((int)$physical->product($item)['stock_quantity']===1,'Cancellation did not restore stock exactly once');

    $expiry=$physical->create([$item=>1],7,$buyer,$info+['fulfillment_method'=>'pickup','payment_method'=>'pay_on_pickup']);
    $db->update('marketplace_fulfillment_orders',['reservation_expires_at'=>'2000-01-01 00:00:00'],['order_id'=>(int)$expiry['id']]);
    marketCheck($physical->expire()===1 && $physical->expire()===0 && (int)$physical->product($item)['stock_quantity']===1,'Expired reservation was not restored exactly once');
    marketCheck($db->count('marketplace_product_licenses')===0,'Physical orders must remain separate from licensing');
    echo "Marketplace: pickup, shipping, manual pay, stock cap, cancellation and expiry OK\n";
} finally {
    $db->close();
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DATA_DIR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
    }
    rmdir(DATA_DIR);
}
