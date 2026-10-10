<?php
namespace Enix\Core;

/** Centralized release metadata reader. */
final class ReleaseManifest
{
    /** @return array<string,mixed> */
    public static function load(?string $root=null): array
    {
        $root=$root?:((defined('ROOT_DIR')?ROOT_DIR:dirname(__DIR__,2)));
        $file=rtrim($root,'/\\').'/RELEASE.json';
        if(!is_file($file)){return [];}
        $decoded=json_decode((string)@file_get_contents($file),true);
        return is_array($decoded)?$decoded:[];
    }
    public static function version(?string $root=null): string{return trim((string)(self::load($root)['version']??''))?:'2.1.0';}
}
