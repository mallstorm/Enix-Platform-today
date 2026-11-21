<?php
$root=dirname(__DIR__);$assert=static function(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}};
foreach([
'core/Services/HotelResidenceService.php','core/Controllers/HotelResidenceController.php','admin/controllers/HotelResidenceController.php','admin/views/hotel_residence/index.php','data/migrations/040_hotel_residence_business_logic.sql',
'core/Services/RestaurantDeliveryService.php','core/Controllers/RestaurantDeliveryController.php','admin/controllers/RestaurantDeliveryController.php','admin/views/restaurant_delivery/index.php','data/migrations/041_restaurant_delivery_business_logic.sql',
'RELEASE.json','core/Core/ReleaseManifest.php','install/schema_current.manifest.json','tools/build_release.php'
] as $f){$assert(is_file($root.'/'.$f),'required file exists '.$f);}
$router=file_get_contents($root.'/core/Core/Router.php');$assert(str_contains($router,"'hotel'")&&str_contains($router,"'restaurant'"),'public domain routes registered');
$registry=file_get_contents($root.'/core/Modules/TemplateContentRegistry.php');$assert(str_contains($registry,"'hotel_residence'")&&str_contains($registry,"'restaurant_delivery'"),'special template dashboards registered');
$hub=file_get_contents($root.'/admin/controllers/VerticalHubController.php');$assert(str_contains($hub,"['hotel_residence', 'restaurant_delivery']"),'specialized verticals blocked from generic hub');
$hotelHome=file_get_contents($root.'/templates/hotel_residence/home/index.php');$restHome=file_get_contents($root.'/templates/restaurant_delivery/home/index.php');$assert(!str_contains($hotelHome,"_vertical/home.php")&&!str_contains($restHome,"_vertical/home.php"),'public homes no longer generic shell');
$release=json_decode(file_get_contents($root.'/RELEASE.json'),true);$schemaManifest=json_decode(file_get_contents($root.'/install/schema_current.manifest.json'),true);$assert(version_compare((string)($release['version']??'0'),'2.1.0','>=')&&(int)($schemaManifest['latest_sequence']??0)>=130,'release and schema manifest current');
$installer=file_get_contents($root.'/install/index.php');$assert(str_contains($installer,'applyMySQLInstallMigrations')&&str_contains($installer,'MigrationRunner'),'clean installer invokes migration chain');
echo "VERTICAL BUSINESS 2.1.0 STATIC: PASS\n";
