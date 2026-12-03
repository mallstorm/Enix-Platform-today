<?php
declare(strict_types=1);
// Schema 5: the classic editor was merged into the unified constructor. The
// restored touch/mobile capabilities are now asserted on the unified Studio.
$root=dirname(__DIR__); function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
$view=(string)file_get_contents($root.'/admin/views/templates/builder.php').(string)file_get_contents($root.'/admin/views/templates/builder_studio.php');
$js=(string)file_get_contents($root.'/admin/assets/js/layout-composer.js');
check(!is_file($root.'/admin/views/templates/builder_classic.php'),'classic editor removed');
check(str_contains($js,"window.matchMedia('(pointer: coarse)')"),'coarse pointer mode present');
check(str_contains($js,'chip.draggable = !isMobile()'),'desktop drag and mobile drag disable present');
check(str_contains($js,"actionButton('↑', 'Выше'") && str_contains($js,'function moveBlock('),'mobile arrow movement present');
check(str_contains($js,'function bindTouchBlockDrag(') && str_contains($view,'mobile-builder-steps'),'mobile tap/select helper present');
echo "selected_restore_layout_builder_smoke: OK\n";
