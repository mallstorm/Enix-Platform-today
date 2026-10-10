<?php
// EnixCMS 2.3.22 — Marketplace Seller Center: Files & Versions.
// Данные и структура БД не меняются: используются существующие таблицы marketplace_product_files,
// marketplace_product_images и marketplace_product_versions из MarketplaceStorageService::ensureSchema().
$dir = dirname(__DIR__) . '/marketplace_file_checks';
if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
return true;
