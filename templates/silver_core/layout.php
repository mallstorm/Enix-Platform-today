<?php
/**
 * Полноценный стандартный шаблон Enix Platform.
 * Общий функционал подключается из templates/_core/layout.php,
 * визуальная индивидуальность — из template.json и assets/theme.css.
 */
$enix_standard_template = basename(__DIR__);
require dirname(__DIR__) . '/_core/layout.php';
