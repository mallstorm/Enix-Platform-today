<?php
$root=dirname(__DIR__); function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
$css=(string)file_get_contents($root.'/admin/assets/css/admin.css'); $index=(string)file_get_contents($root.'/admin/index.php'); $bundle=(string)file_get_contents($root.'/admin/assets/css/admin-shell.bundle.css'); $js=(string)file_get_contents($root.'/admin/assets/js/admin-shell.bundle.js');
check(!preg_match('/zoom\s*:\s*0?\.85/i',$css),'zoom 0.85 removed');
check(!is_file($root.'/admin/assets/css/admin-inline.css'),'conflicting inline css file removed');
check(str_contains($index,'AdminAssetRegistry'),'view assets collected server-side');
check(str_contains($index,'admin-shell.bundle.css'),'stable shell bundle in head');
check(str_contains($index,'admin-shell.bundle.js'),'stable shell JS bundle');
check(str_contains($bundle,'prefers-reduced-motion'),'reduced motion support');
check(str_contains($bundle,'focus-visible'),'visible keyboard focus');
check(str_contains($js,'aria-expanded'),'sidebar accessibility state');
check(!str_contains($index,'setTimeout(function(){ document.body'), 'no delayed body geometry rewrite');
echo "stabilization_0125_admin_render_static_smoke: OK\n";
