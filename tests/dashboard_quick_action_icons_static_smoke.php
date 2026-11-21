<?php
$root=dirname(__DIR__);$assert=static function(bool $ok,string $message):void{if(!$ok){fwrite(STDERR,"FAIL: {$message}\n");exit(1);}};
$registry=(string)file_get_contents($root.'/core/Modules/TemplateContentRegistry.php');$dashboard=(string)file_get_contents($root.'/admin/views/dashboard/index.php');
foreach(['components','home','integrations','latest_posts','users'] as $icon){$assert(is_file($root.'/admin/assets/icons/quick-actions/'.$icon.'.svg'),'quick action icon exists '.$icon);}
$assert(str_contains($dashboard,"return is_file(\$iconPath) ? \$safeName : 'default';"),'dashboard quick icons use safe fallback');
$assert(str_contains($dashboard,'$dashboardQuickIconName((string)($quickAction[\'icon\'] ?? \'default\'))'),'dashboard renders quick icons through fallback');
$assert(str_contains($dashboard,'this.onerror=null'),'browser fallback protects quick-action icons');
echo "DASHBOARD QUICK ACTION ICONS 2.1.0 STATIC: PASS\n";
