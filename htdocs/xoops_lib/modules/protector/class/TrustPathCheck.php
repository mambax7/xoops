<?php

declare(strict_types=1);

/**
 * Can a browser reach XOOPS_TRUST_PATH? For the page "Security Advisory".
 *
 * @category  Module
 * @package   Protector
 * @author    XOOPS Development Team
 * @link      https://xoops.org
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
final class ProtectorTrustPathCheck
{
    /**
     * The address under which a browser would find the module in XOOPS_TRUST_PATH.
     *
     * @param string $root    XOOPS_ROOT_PATH
     * @param string $trust   XOOPS_TRUST_PATH
     * @param string $siteUrl XOOPS_URL
     * @return string '' when the folder lies above everything that XOOPS_URL tells about
     */
    public static function url(string $root, string $trust, string $siteUrl): string
    {
        $root     = self::folders($root);
        $trust    = self::folders($trust);
        $siteUrl  = rtrim($siteUrl, '/');
        $sitePath = trim((string) parse_url($siteUrl, PHP_URL_PATH), '/');
        $site     = '' === $sitePath ? [] : explode('/', $sitePath);
        $common   = 0;
        while (isset($root[$common], $trust[$common]) && self::same($root[$common], $trust[$common])) {
            ++$common;
        }
        $up = count($root) - $common;
        if ($up > count($site)) {
            return '';
        }
        $host = '' === $sitePath ? $siteUrl : substr($siteUrl, 0, -strlen('/' . $sitePath));
        $path = [...array_slice($site, 0, count($site) - $up), ...array_map(rawurlencode(...), array_slice($trust, $common))];

        return $host . '/' . implode('/', [...$path, 'modules', 'protector']);
    }

    /**
     * Is the folder outside of what the web server shows? Only true when the server says which folder that is,
     * and when this site is in it: some hosts report another folder.
     *
     * @param string $root         XOOPS_ROOT_PATH
     * @param string $trust        XOOPS_TRUST_PATH
     * @param string $documentRoot DOCUMENT_ROOT of the web server
     * @return bool
     */
    public static function isOutside(string $root, string $trust, string $documentRoot): bool
    {
        $site   = realpath($root);
        $shown  = '' === $documentRoot ? false : realpath($documentRoot);
        $folder = realpath($trust);
        if (false === $site || false === $shown || false === $folder || !self::contains($shown, $site)) {
            return false;
        }
        // Each folder on the way counts: a symbolic link among what the web server shows makes the files behind it visible.
        for ($path = $trust; $path !== dirname($path); $path = dirname($path)) {
            $real = realpath($path);
            if (false === $real || self::contains($shown, $real)) {
                return false;
            }
        }

        return true;
    }

    private static function contains(string $folder, string $path): bool
    {
        $path = self::folders($path);
        foreach (self::folders($folder) as $level => $name) {
            if (!isset($path[$level]) || !self::same($name, $path[$level])) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    private static function folders(string $path): array
    {
        $path = trim(str_replace('\\', '/', $path), '/');

        return '' === $path ? [] : explode('/', $path);
    }

    /** Windows does not care about C: or c: */
    private static function same(string $one, string $other): bool
    {
        return '\\' === DIRECTORY_SEPARATOR ? 0 === strcasecmp($one, $other) : $one === $other;
    }
}
