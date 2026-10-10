<?php
namespace Enix\Admin;

/**
 * Stage 5 deterministic admin asset registry.
 *
 * Core shell assets are immutable, versioned bundles. Page views are rendered
 * once before the shell so legacy <link rel="stylesheet"> and <style> blocks
 * can be moved into <head> before first paint without runtime cache writes.
 */
final class AdminAssetRegistry
{
    private const BUILD_ID = '2.3.46n16-stage45-20260712';

    public static function buildId(): string
    {
        return self::BUILD_ID;
    }

    /**
     * @return array{html:string,links:list<string>,styles:string}
     */
    public static function extractViewHeadAssets(string $html): array
    {
        $links = [];
        $styles = [];

        $html = (string)preg_replace_callback(
            '~<link\b[^>]*\brel=(?:["\']stylesheet["\']|stylesheet)[^>]*>~i',
            static function (array $match) use (&$links): string {
                $tag = trim((string)$match[0]);
                if ($tag !== '') {
                    $links[hash('sha256', preg_replace('/\s+/', ' ', $tag) ?: $tag)] = $tag;
                }
                return '';
            },
            $html
        );

        $html = (string)preg_replace_callback(
            '~<style\b[^>]*>(.*?)</style>~is',
            static function (array $match) use (&$styles): string {
                $css = trim((string)($match[1] ?? ''));
                if ($css !== '') {
                    $styles[] = $css;
                }
                return '';
            },
            $html
        );

        return [
            'html' => $html,
            'links' => array_values($links),
            'styles' => implode("\n\n", $styles),
        ];
    }
}
