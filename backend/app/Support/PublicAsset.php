<?php

namespace App\Support;

/**
 * Fingerprinted addresses for the portfolio's own stylesheet and scripts
 * (/styles.css?v=...), so browsers can cache them for a year and still pick
 * up a new release immediately.
 */
final class PublicAsset
{
    public const FILES = ['styles.css', 'app.mjs', 'portfolio-data.mjs', 'favicon.svg'];

    public static function version(string $file): ?string
    {
        static $versions = [];
        if (! in_array($file, self::FILES, true)) {
            return null;
        }
        $path = dirname(base_path()).DIRECTORY_SEPARATOR.$file;

        return $versions[$file] ??= is_file($path) ? substr(hash_file('sha256', $path), 0, 12) : null;
    }

    public static function url(string $file): string
    {
        $version = self::version($file);

        return '/'.$file.($version ? '?v='.$version : '');
    }
}
