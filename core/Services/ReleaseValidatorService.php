<?php
namespace Enix\Services;

use Enix\Core\PlatformRelease;

/**
 * Canonical release-validator facade for Enix Platform.
 *
 * CoreReleaseValidatorService remains the compatibility implementation of the
 * individual checks; product identity/version is injected here from the single
 * PlatformRelease source instead of being guessed by the legacy validator.
 */
final class ReleaseValidatorService
{
    private string $rootDir;

    public function __construct(?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
    }

    /** @return array<string,mixed> */
    public function validate(array $options = []): array
    {
        $release = PlatformRelease::metadata($this->rootDir);
        $expectedVersion = trim((string)($options['expected_version'] ?? ''));
        if ($expectedVersion === '' || $expectedVersion === 'unknown') {
            $expectedVersion = (string)$release['version'];
        }

        $legacyFile = $this->rootDir . '/core/Services/CoreReleaseValidatorService.php';
        if (!class_exists(CoreReleaseValidatorService::class, false) && is_file($legacyFile)) {
            require_once $legacyFile;
        }
        if (!class_exists(CoreReleaseValidatorService::class)) {
            return [
                'ok' => false,
                'product' => (string)$release['product'],
                'version' => $expectedVersion,
                'message' => 'CoreReleaseValidatorService отсутствует.',
                'summary' => ['critical' => 1, 'high' => 0],
                'sections' => [],
                'findings' => [],
            ];
        }

        $options['expected_version'] = $expectedVersion;
        $report = (new CoreReleaseValidatorService($this->rootDir))->validate($options);
        $report['product'] = (string)$release['product'];
        $report['version'] = $expectedVersion;
        $report['release'] = $release;
        $report['validator'] = 'platform_release_facade';
        return $report;
    }
}
