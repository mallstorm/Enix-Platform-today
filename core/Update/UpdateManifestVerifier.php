<?php
declare(strict_types=1);

namespace Enix\Update;

use RuntimeException;

/**
 * Strict update-package manifest verifier.
 *
 * Official packages use Ed25519. A local-owner package is intentionally not a
 * cryptographic signature: it is accepted only for files_only updates after an
 * explicit, CSRF-protected confirmation during the apply request. Exact file
 * inventory and SHA-256 verification remain mandatory in both modes.
 */
final class UpdateManifestVerifier
{
    public const MANIFEST_FILES = [
        'enix-release.json',
        'release.json',
        'manifest.json',
        'meta/manifest.json',
    ];

    /** @var array<string,string> key-id => base64 public key */
    private const TRUSTED_KEYS = [
        '3428a3228793de65' => 'fUGaa/0/KkCGT+hWIUeM0n1N9Z6tPRUSRZuZzjDHi5s=',
    ];

    /** Test-only key. Production never accepts it. */
    private const TEST_KEYS = [
        '5dc1107cc616e7dc' => 'woSpnSdzlqqnOWb7i0fVRQdLkXfB+0XdmBK238QTOII=',
    ];

    /** @return array<string,mixed> */
    public static function validate(array $manifest, string $sourceRoot, array $runtimeConfig = []): array
    {
        $errors = [];
        $warnings = [];
        $required = [
            'package_id', 'source_version', 'target_version', 'files',
            'migrations', 'affected_tables', 'update_class', 'signature',
        ];
        foreach ($required as $field) {
            if (!array_key_exists($field, $manifest)) {
                $errors[] = 'Manifest: отсутствует обязательное поле ' . $field . '.';
            }
        }

        $updateClass = strtolower(trim((string)($manifest['update_class'] ?? '')));
        if (!in_array($updateClass, ['files_only', 'schema_migration', 'data_migration', 'mixed'], true)) {
            $errors[] = 'Manifest: update_class должен быть files_only, schema_migration, data_migration или mixed.';
        }

        $migrations = array_values((array)($manifest['migrations'] ?? []));
        $affectedTables = array_values((array)($manifest['affected_tables'] ?? []));
        if ($updateClass === 'files_only' && ($migrations !== [] || $affectedTables !== [])) {
            $errors[] = 'Manifest: files_only не может содержать migrations или affected_tables.';
        }
        if (in_array($updateClass, ['schema_migration', 'data_migration', 'mixed'], true) && $migrations === []) {
            $errors[] = 'Manifest: DB update обязан содержать хотя бы одну migration.';
        }

        $migrationIds = [];
        foreach ($migrations as $index => $migration) {
            if (!is_array($migration)) {
                $errors[] = 'Manifest: migration #' . ($index + 1) . ' должна быть объектом с id/path/type.';
                continue;
            }
            $migrationId = trim((string)($migration['id'] ?? ''));
            $migrationPath = self::normalizeRelativePath((string)($migration['path'] ?? ''));
            $migrationType = strtolower(trim((string)($migration['type'] ?? pathinfo($migrationPath, PATHINFO_EXTENSION))));
            if ($migrationId === '' || !preg_match('/^[A-Za-z0-9_.-]{3,160}$/', $migrationId)) {
                $errors[] = 'Manifest: migration #' . ($index + 1) . ' имеет некорректный id.';
            } elseif (isset($migrationIds[$migrationId])) {
                $errors[] = 'Manifest: повтор migration id ' . $migrationId . '.';
            } else {
                $migrationIds[$migrationId] = true;
            }
            if ($migrationPath === '') {
                $errors[] = 'Manifest: migration ' . ($migrationId !== '' ? $migrationId : '#' . ($index + 1)) . ' имеет некорректный path.';
            }
            if (!in_array($migrationType, ['sql', 'php'], true)) {
                $errors[] = 'Manifest: migration ' . ($migrationId !== '' ? $migrationId : '#' . ($index + 1)) . ' имеет неподдерживаемый type.';
            }
        }
        foreach ($affectedTables as $table) {
            if (!preg_match('/^[A-Za-z0-9_]{1,128}$/', (string)$table)) {
                $errors[] = 'Manifest: affected_tables содержит некорректное имя.';
                break;
            }
        }

        $packageId = trim((string)($manifest['package_id'] ?? ''));
        if ($packageId === '' || !preg_match('/^[A-Za-z0-9_.-]{3,160}$/', $packageId)) {
            $errors[] = 'Manifest: некорректный package_id.';
        }

        $releaseBranch = trim((string)($manifest['release_branch'] ?? $manifest['target_branch'] ?? $manifest['branch'] ?? ''));
        if ($releaseBranch === '') {
            $errors[] = 'Manifest: release_branch/target_branch не задан.';
        }
        $currentBranch = trim((string)($runtimeConfig['current_branch'] ?? ''));
        if ($currentBranch !== '' && $releaseBranch !== '' && !self::matchesVersionConstraint($currentBranch, $releaseBranch)) {
            $errors[] = 'Пакет предназначен для ветки ' . $releaseBranch . ', текущая ветка: ' . $currentBranch . '.';
        }

        $currentVersion = trim((string)($runtimeConfig['current_version'] ?? ''));
        $sourceVersion = $manifest['source_version'] ?? '';
        if ($currentVersion !== '' && !self::matchesVersionConstraint($currentVersion, $sourceVersion, $currentBranch)) {
            $errors[] = 'Пакет не совместим с текущей версией ' . $currentVersion . ' (source_version).';
        }

        $minPhp = trim((string)($manifest['min_php'] ?? ''));
        $maxPhp = trim((string)($manifest['max_php'] ?? ''));
        if ($minPhp !== '' && version_compare(PHP_VERSION, $minPhp, '<')) {
            $errors[] = 'Требуется PHP не ниже ' . $minPhp . ', текущая версия ' . PHP_VERSION . '.';
        }
        if ($maxPhp !== '' && version_compare(PHP_VERSION, $maxPhp, '>')) {
            $errors[] = 'Требуется PHP не выше ' . $maxPhp . ', текущая версия ' . PHP_VERSION . '.';
        }

        foreach ((array)($manifest['required_extensions'] ?? []) as $extension) {
            $extension = trim((string)$extension);
            if ($extension !== '' && !extension_loaded($extension)) {
                $errors[] = 'Требуется PHP-расширение ' . $extension . '.';
            }
        }

        $requiredDisk = max(0, (int)($manifest['required_free_disk'] ?? 0));
        $freeDisk = @disk_free_space($sourceRoot);
        if ($requiredDisk > 0 && is_float($freeDisk) && $freeDisk < $requiredDisk) {
            $errors[] = 'Недостаточно свободного места: требуется ' . $requiredDisk . ' байт.';
        }

        $signatureReport = self::verifySignature($manifest, $runtimeConfig);
        if (!$signatureReport['ok']) {
            $errors[] = (string)$signatureReport['message'];
        } elseif (!empty($signatureReport['requires_confirmation'])) {
            $warnings[] = (string)$signatureReport['message'];
        }

        $filesReport = self::verifyFileInventory($manifest, $sourceRoot);
        foreach ($filesReport['errors'] as $error) {
            $errors[] = $error;
        }
        foreach ($filesReport['warnings'] as $warning) {
            $warnings[] = $warning;
        }

        return [
            'ok' => $errors === [],
            'errors' => $errors,
            'warnings' => $warnings,
            'signature' => $signatureReport,
            'files' => $filesReport,
            'update_class' => $updateClass,
            'package_id' => $packageId,
            'release_branch' => $releaseBranch,
        ];
    }

    /** @return array{ok:bool,message:string,key_id:string,algorithm:string,verified:bool,requires_confirmation:bool} */
    public static function verifySignature(array $manifest, array $runtimeConfig = []): array
    {
        $signature = is_array($manifest['signature'] ?? null) ? (array)$manifest['signature'] : [];
        $algorithm = strtolower(trim((string)($signature['algorithm'] ?? '')));
        $keyId = trim((string)($signature['key_id'] ?? ''));
        $encoded = trim((string)($signature['value'] ?? ''));
        $environment = strtolower((string)($runtimeConfig['environment'] ?? $runtimeConfig['app_env'] ?? 'production'));
        $allowUnsignedDev = !empty($runtimeConfig['update_allow_unsigned_dev']) && in_array($environment, ['dev', 'development', 'test', 'testing'], true);

        if ($algorithm === 'local-owner') {
            $updateClass = strtolower(trim((string)($manifest['update_class'] ?? '')));
            $migrations = array_values((array)($manifest['migrations'] ?? []));
            $affected = array_values((array)($manifest['affected_tables'] ?? []));
            if ($updateClass !== 'files_only' || $migrations !== [] || $affected !== []) {
                return [
                    'ok' => false,
                    'message' => 'local-owner разрешён только для строго files_only пакета без migrations и affected_tables.',
                    'key_id' => $keyId,
                    'algorithm' => $algorithm,
                    'verified' => false,
                    'requires_confirmation' => false,
                ];
            }
            $approved = !empty($runtimeConfig['local_owner_approved']);
            return [
                'ok' => true,
                'message' => $approved
                    ? 'Локальный files-only пакет явно подтверждён владельцем сайта.'
                    : 'Локальный files-only пакет требует отдельного подтверждения владельца непосредственно перед применением.',
                'key_id' => $keyId !== '' ? $keyId : 'site-owner',
                'algorithm' => $algorithm,
                'verified' => $approved,
                'requires_confirmation' => !$approved,
            ];
        }

        if ($algorithm === '' || $keyId === '' || $encoded === '') {
            if ($allowUnsignedDev) {
                return [
                    'ok' => true,
                    'message' => 'Unsigned package разрешён только в dev/test.',
                    'key_id' => '',
                    'algorithm' => 'none',
                    'verified' => false,
                    'requires_confirmation' => false,
                ];
            }
            return [
                'ok' => false,
                'message' => 'Пакет не имеет обязательной цифровой подписи.',
                'key_id' => $keyId,
                'algorithm' => $algorithm,
                'verified' => false,
                'requires_confirmation' => false,
            ];
        }
        if ($algorithm !== 'ed25519') {
            return [
                'ok' => false,
                'message' => 'Неподдерживаемый алгоритм подписи: ' . $algorithm . '.',
                'key_id' => $keyId,
                'algorithm' => $algorithm,
                'verified' => false,
                'requires_confirmation' => false,
            ];
        }
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            return [
                'ok' => false,
                'message' => 'Для проверки подписи требуется расширение sodium.',
                'key_id' => $keyId,
                'algorithm' => $algorithm,
                'verified' => false,
                'requires_confirmation' => false,
            ];
        }
        $trustedKeys = self::TRUSTED_KEYS;
        if (in_array($environment, ['dev', 'development', 'test', 'testing'], true)) {
            $trustedKeys += self::TEST_KEYS;
        }
        $publicEncoded = $trustedKeys[$keyId] ?? '';
        if ($publicEncoded === '') {
            return [
                'ok' => false,
                'message' => 'Ключ подписи не входит в доверенный keyring: ' . $keyId . '.',
                'key_id' => $keyId,
                'algorithm' => $algorithm,
                'verified' => false,
                'requires_confirmation' => false,
            ];
        }
        $public = base64_decode($publicEncoded, true);
        $signatureBytes = base64_decode($encoded, true);
        if ($public === false || $signatureBytes === false) {
            return [
                'ok' => false,
                'message' => 'Подпись или public key имеют некорректный base64.',
                'key_id' => $keyId,
                'algorithm' => $algorithm,
                'verified' => false,
                'requires_confirmation' => false,
            ];
        }
        $payload = self::canonicalPayload($manifest);
        $ok = sodium_crypto_sign_verify_detached($signatureBytes, $payload, $public);
        return [
            'ok' => $ok,
            'message' => $ok ? 'Цифровая подпись manifest подтверждена.' : 'Цифровая подпись manifest недействительна.',
            'key_id' => $keyId,
            'algorithm' => $algorithm,
            'verified' => $ok,
            'requires_confirmation' => false,
        ];
    }

    public static function canonicalPayload(array $manifest): string
    {
        unset($manifest['signature'], $manifest['_manifest_source'], $manifest['_strict_manifest']);
        $normalized = self::sortRecursive($manifest);
        $json = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        if (!is_string($json)) {
            throw new RuntimeException('Не удалось сериализовать manifest для проверки подписи.');
        }
        return $json;
    }

    /** @return array{ok:bool,checked:int,errors:array<int,string>,warnings:array<int,string>} */
    public static function verifyFileInventory(array $manifest, string $sourceRoot): array
    {
        $errors = [];
        $warnings = [];
        $declared = [];
        foreach ((array)($manifest['files'] ?? []) as $path => $hash) {
            if (is_array($hash)) {
                $row = $hash;
                $path = (string)($row['path'] ?? $path);
                $hash = (string)($row['sha256'] ?? '');
            }
            $path = self::normalizeRelativePath((string)$path);
            $hash = strtolower(trim((string)$hash));
            if ($path === '' || !preg_match('/^[a-f0-9]{64}$/', $hash)) {
                $errors[] = 'Manifest files содержит некорректную запись: ' . (string)$path . '.';
                continue;
            }
            if (isset($declared[$path])) {
                $errors[] = 'Manifest files содержит повтор пути: ' . $path . '.';
                continue;
            }
            $declared[$path] = $hash;
        }
        if ($declared === []) {
            $errors[] = 'Manifest files пуст: точный inventory обязателен.';
        }

        $actual = [];
        $root = realpath($sourceRoot);
        if ($root === false) {
            return ['ok' => false, 'checked' => 0, 'errors' => ['Не удалось определить source root пакета.'], 'warnings' => []];
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $file) {
            if ($file->isLink()) {
                $errors[] = 'В staging найден symlink: ' . $file->getPathname() . '.';
                continue;
            }
            if (!$file->isFile()) {
                continue;
            }
            $path = self::normalizeRelativePath(substr(str_replace('\\', '/', $file->getPathname()), strlen(rtrim(str_replace('\\', '/', $root), '/')) + 1));
            if ($path === '' || in_array($path, self::MANIFEST_FILES, true)) {
                continue;
            }
            $actual[$path] = hash_file('sha256', $file->getPathname()) ?: '';
        }

        foreach ($declared as $path => $expected) {
            if (!array_key_exists($path, $actual)) {
                $errors[] = 'Файл из manifest отсутствует в пакете: ' . $path . '.';
                continue;
            }
            if ($actual[$path] === '' || !hash_equals($expected, $actual[$path])) {
                $errors[] = 'SHA-256 не совпадает: ' . $path . '.';
            }
        }
        foreach ($actual as $path => $hash) {
            if (!array_key_exists($path, $declared)) {
                $errors[] = 'В пакете найден незадекларированный файл: ' . $path . '.';
            }
        }

        return ['ok' => $errors === [], 'checked' => count($actual), 'errors' => $errors, 'warnings' => $warnings];
    }

    /** @param mixed $constraint */
    private static function matchesVersionConstraint(string $current, $constraint, string $currentBranch = ''): bool
    {
        $values = is_array($constraint) ? $constraint : preg_split('/[,;\s]+/', trim((string)$constraint));
        if (!is_array($values) || $values === []) {
            return false;
        }
        foreach ($values as $value) {
            $value = trim((string)$value);
            if ($value === '') {
                continue;
            }
            if ($value === '*' || $value === $current || ($currentBranch !== '' && $value === $currentBranch)) {
                return true;
            }
            if (str_ends_with($value, '.*') && str_starts_with($current, substr($value, 0, -1))) {
                return true;
            }
        }
        return false;
    }

    /** @return mixed */
    private static function sortRecursive($value)
    {
        if (!is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map([self::class, 'sortRecursive'], $value);
        }
        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = self::sortRecursive($item);
        }
        return $value;
    }

    private static function normalizeRelativePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        if ($path === '' || str_contains($path, "\0") || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:\//', $path)) {
            return '';
        }
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..' || preg_match('/[\x00-\x1F\x7F]/', $part)) {
                return '';
            }
            $parts[] = $part;
        }
        return implode('/', $parts);
    }
}
