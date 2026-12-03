<?php
$root=dirname(__DIR__);$assert=static function(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}};
$registry=(string)file_get_contents($root.'/core/Modules/TemplateContentRegistry.php');
$home=(string)file_get_contents($root.'/core/Controllers/HomeController.php');
$native=(string)file_get_contents($root.'/templates/_structured_vertical/native-home.php');
$layout=(string)file_get_contents($root.'/templates/_vertical/layout.php');
$assert(str_contains($home,'renderNativeSpecializedHomepage'),'specialized homepage bypass implemented');
$assert(str_contains($native,"'auto_dealer'")&&str_contains($native,"'saas_status'"),'all structured native profiles declared');
$assert(!str_contains($native,'Открыть раздел'),'native homepage has no artificial section CTA');
$assert(!str_contains($layout,'>Раздел<'),'layout has no artificial section nav');
$themes=['photo_motion','video_stream','aurea_architecture','eco_artisan','ai_nova','creative_festival','algo_portfolio','edu_academy','medical_clinic','hotel_residence','restaurant_delivery','auto_dealer','job_board','company_directory','knowledge_base','charity_foundation','sports_league','crypto_portfolio','saas_status'];
foreach($themes as $theme){$assert(is_file($root.'/templates/'.$theme.'/home/index.php'),'native home entry exists '.$theme);$assert(is_file($root.'/templates/'.$theme.'/layout.php'),'native layout exists '.$theme);}
foreach(['templates/edu_academy/home/face.php','templates/medical_clinic/home/face.php','templates/hotel_residence/home/face.php','templates/restaurant_delivery/home/face.php','templates/algo_portfolio/home/face.php'] as $rel){$body=(string)file_get_contents($root.'/'.$rel);$assert(!str_contains($body,'вынесены в отдель'),'landing is not a placeholder '.$rel);}
$assert(str_contains($registry,'StructuredVerticalCatalog::get'),'admin registry keeps structured modules');
echo "NATIVE SPECIALIZED TEMPLATES 2.1.0 STATIC: PASS\n";
