<?php
/** Flash notices after public form submissions (shared by vertical faces). */
foreach ((array)($structured_flash ?? []) as $vfNotice):
    $vfNoticeType = (string)($vfNotice['type'] ?? 'success');
?>
<p class="vf-flash vf-flash--<?=htmlspecialchars($vfNoticeType, ENT_QUOTES, 'UTF-8')?>" role="status"><?=htmlspecialchars((string)($vfNotice['message'] ?? ''), ENT_QUOTES, 'UTF-8')?></p>
<?php endforeach; ?>
