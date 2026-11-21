<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/core/Database/SqlPlaceholderBinder.php';
use Enix\Database\SqlPlaceholderBinder as B;

$q = static fn($v): string => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string)$v : "'" . addcslashes((string)$v, "\\'") . "'");
$assert = static function (bool $ok, string $msg): void { if (!$ok) { throw new RuntimeException($msg); } };

// 1. Normal binding.
$assert(B::bind('SELECT 1 WHERE a = ? AND b = ?', ['x', 5], $q) === "SELECT 1 WHERE a = 'x' AND b = 5", 'basic positional');
// 2. Regression: '?' inside an earlier value must not capture later placeholders.
$term = ' OR 1=1 -- ?';
$sql = B::bind('SELECT * FROM p WHERE t LIKE ? OR b LIKE ?', [$term, $term], $q);
$assert($sql === "SELECT * FROM p WHERE t LIKE '" . addcslashes($term, "\\'") . "' OR b LIKE '" . addcslashes($term, "\\'") . "'", 'value containing ? must not be re-scanned: ' . $sql);
$sql = B::bind('WHERE name = ? AND secret = ?', ['x?', ' OR 1=1 -- '], $q);
$assert($sql === "WHERE name = 'x?' AND secret = ' OR 1=1 -- '", 'second value must stay quoted: ' . $sql);
// 3. Named params: value containing :other must not be substituted.
$sql = B::bind('WHERE a = :a AND b = :b', ['a' => ':b', 'b' => 'z'], $q);
$assert($sql === "WHERE a = ':b' AND b = 'z'", 'named re-scan: ' . $sql);
// 4. Placeholders in literals/comments/casts stay untouched.
$sql = B::bind("SELECT '?' AS q, \"?\" AS d, `a?` FROM t /* ? */ WHERE x = ? -- ?\n AND y::int = ?", [1, 2], $q);
$assert($sql === "SELECT '?' AS q, \"?\" AS d, `a?` FROM t /* ? */ WHERE x = 1 -- ?\n AND y::int = 2", 'literals/comments: ' . $sql);
// 5. Escaped quote inside literal.
$sql = B::bind("WHERE a = 'it\\'s ?' AND b = ?", ['v'], $q);
$assert($sql === "WHERE a = 'it\\'s ?' AND b = 'v'", 'escaped quote: ' . $sql);
// 6. More placeholders than params stays as-is.
$assert(B::bind('a = ? AND b = ?', [1], $q) === 'a = 1 AND b = ?', 'extra placeholder');
echo "OK sql_placeholder_binder_smoke\n";
