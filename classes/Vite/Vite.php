<?php

namespace HHK\Vite;

/**
 * Vite.php
 *
 * Renders the <script>/<link> tags for files built by Vite (npm run build),
 * looking up their hashed names in public/build/.vite/manifest.json.
 *
 * The build is a classic (IIFE) script, not an ES module, so the tags are
 * plain <script src>, which runs in place like the files it replaced.
 *
 * @author    Will Ireland <wireland@nonprofitsoftwarecorp.org>
 * @copyright 2010-2026 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */
class Vite
{
    /** @var array<string, array<string, mixed>>|null */
    private static ?array $manifest = null;

    /**
     * <script> tag for an entry, e.g. Vite::script('resources/js/vendor.js'),
     * the path given to build.rollupOptions.input in vite.config.js.
     */
    public static function script(string $entry): string
    {
        $file = self::file($entry);

        if ($file === null) {
            return self::missing($entry);
        }

        return '<script type="text/javascript" src="' . self::url($file) . '"></script>';
    }

    /**
     * <link> tag for a CSS file in the manifest. With cssCodeSplit off (see
     * vite.config.js) a build's CSS is one file under the key "style.css".
     */
    public static function css(string $key = 'style.css'): string
    {
        $file = self::file($key);

        if ($file === null) {
            return self::missing($key);
        }

        return '<link href="' . self::url($file) . '" rel="stylesheet" type="text/css" />';
    }

    private static function file(string $key): ?string
    {
        return self::manifest()[$key]['file'] ?? null;
    }

    private static function url(string $file): string
    {
        return self::basePath() . '/build/' . $file;
    }

    /**
     * Logs a missing build and returns an HTML comment in place of the tag,
     * so pages and AJAX endpoints that never use the assets still work.
     */
    private static function missing(string $key): string
    {
        error_log("HHK Vite: '$key' not found in " . self::manifestPath() . '; run `npm run build`.');

        return '<!-- Vite build missing ' . htmlspecialchars($key) . ': run npm run build -->';
    }

    /**
     * The URL path under which this instance's public/ dir is served, e.g.
     * "/siteA" when an Alias maps {domain}/siteA/ to it, or "" when public/
     * is the document root. Found by removing the running script's path
     * within public/ from the end of SCRIPT_NAME, so it needs no settings.
     */
    private static function basePath(): string
    {
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        $scriptFile = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
        $publicRoot = realpath(REL_BASE_DIR . 'public');

        if ($scriptFile === false || $publicRoot === false) {
            return '';
        }

        $scriptFile = str_replace('\\', '/', $scriptFile);
        $publicRoot = str_replace('\\', '/', $publicRoot);

        if (!str_starts_with($scriptFile, $publicRoot . '/')) {
            return '';
        }

        $suffix = substr($scriptFile, strlen($publicRoot));

        if (!str_ends_with($scriptName, $suffix)) {
            return '';
        }

        return substr($scriptName, 0, -strlen($suffix));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function manifest(): array
    {
        if (self::$manifest !== null) {
            return self::$manifest;
        }

        $path = self::manifestPath();
        $manifest = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        self::$manifest = is_array($manifest) ? $manifest : [];

        return self::$manifest;
    }

    private static function manifestPath(): string
    {
        return REL_BASE_DIR . 'public' . DS . 'build' . DS . '.vite' . DS . 'manifest.json';
    }
}
