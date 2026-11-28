<?php
// Full catalog in the vertical's own face (catalog mode: no promo blocks, all records, filters).
$verticalSlug = 'company_directory';
$structured_catalog_view = true;
require dirname(__DIR__, 2) . '/_structured_vertical/data.php';
require dirname(__DIR__) . '/home/face.php';
