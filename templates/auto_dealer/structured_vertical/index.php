<?php
// Full catalog in the vertical's own face (catalog mode: no promo blocks, all records, filters).
$verticalSlug = 'auto_dealer';
$structured_catalog_view = true;
require dirname(__DIR__, 2) . '/_structured_vertical/data.php';
require dirname(__DIR__) . '/home/face.php';
