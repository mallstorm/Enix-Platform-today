<?php
/**
 * Shared data for per-vertical detail pages. Expects $verticalSlug; uses $structured_detail
 * passed by StructuredVerticalController. Sets $vfRecord, $vfId, $page, $id and the helpers
 * from data.php (snapshot of related public records for "more like this" blocks).
 */
require __DIR__ . '/data.php';
$vfRecord = (array)($structured_detail ?? []);
$vfId = (int)($vfRecord['id'] ?? 0);
$page = (string)$verticalSlug;
$id = $vfId;
$h = $vfH;
$vfPublicPath = $vfBase . '/' . ltrim((string)($structured_module['public_path'] ?? ''), '/');
$vfNotFound = $vfId <= 0;
