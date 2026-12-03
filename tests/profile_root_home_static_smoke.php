<?php
$root=dirname(__DIR__);
$assert=static function(bool $ok,string $message):void{if(!$ok){fwrite(STDERR,"FAIL: {$message}\n");exit(1);}};
$router=(string)file_get_contents($root.'/core/Core/Router.php');
$home=(string)file_get_contents($root.'/core/Controllers/HomeController.php');
$settingsController=(string)file_get_contents($root.'/admin/controllers/SettingsController.php');
$settingsView=(string)file_get_contents($root.'/admin/views/settings/index.php');
$assert(!str_contains($router,'dispatchActiveTemplateHome'),'router no longer intercepts root with profile controller');
$assert(!str_contains($router,'redirectActiveTemplateAliasToRoot'),'profile namespace routes are not redirects');
$assert(str_contains($router,"if (\$path === '')")&&str_contains($router,"\$this->run(HomeController::class, 'indexAction');"),'root uses standard HomeController');
$assert(str_contains($home,'renderNativeSpecializedHomepage'),'HomeController has native specialized homepage path');
$assert(strpos($home,'renderNativeSpecializedHomepage()') < strpos($home,"\$homeMode = strtolower"),'specialized root renders before classic news pipeline');
$assert(str_contains($home,'TemplateContentRegistry::isSpecialized'),'native root uses centralized specialized registry');
$assert(!str_contains($settingsController,'getProfileHomeModes'),'obsolete profile home selector removed from settings controller');
$assert(!str_contains($settingsView,"\$select('profile_home_mode'"),'obsolete profile home selector removed from settings view');
foreach(['academy','clinic','hotel','restaurant','cars','jobs','companies','kb','charity','league','crypto','status'] as $alias){$assert(str_contains($router,"\$path === '{$alias}'"),'functional namespace route '.$alias);}
foreach([
 'templates/edu_academy/home/index.php'=>"/face.php",
 'templates/medical_clinic/home/index.php'=>"/face.php",
 'templates/hotel_residence/home/index.php'=>"/face.php",
 'templates/restaurant_delivery/home/index.php'=>"/face.php",
 'templates/algo_portfolio/home/index.php'=>"/face.php",
 'templates/m3u_portal/home/index.php'=>"/face.php",
 'templates/auto_dealer/home/index.php'=>"/face.php",
 'templates/saas_status/home/index.php'=>"/face.php",
 'templates/_structured_vertical/home.php'=>'native-home.php',
] as $rel=>$needle){$body=(string)file_get_contents($root.'/'.$rel);$assert(str_contains($body,$needle),'theme root uses native homepage '.$rel);}
$verticalLayout=(string)file_get_contents($root.'/templates/_vertical/layout.php');
$assert(!str_contains($verticalLayout,'>Раздел<'),'generic Раздел navigation removed');
$assert(str_contains($verticalLayout,'Автомобили')&&str_contains($verticalLayout,'Сервисы и инциденты'),'meaningful public navigation labels present');
echo "PROFILE ROOT HOME 2.1.0 STATIC: PASS\n";
