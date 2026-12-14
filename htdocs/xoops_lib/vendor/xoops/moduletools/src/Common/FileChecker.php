<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Common;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */

use Xoops\Helpers\Utility\Filesystem;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Internal\PackageLanguage;
use Xoops\ModuleTools\Internal\PathContainment;

/**
 * Class FileChecker
 * check status of a directory
 *
 * @api Stable Common-tier API (Lab\* is experimental, module-local code is private).
 * @deprecated since 1.4.0. Use Xoops\Helpers\Utility\Filesystem for new code; retained through XOOPS 2.8.
 */
class FileChecker
{
    /**
     * @param string      $file_path
     * @param string|null $original_file_path
     * @param string|null $redirectFile
     * @return bool|string
     */
    public static function getFileStatus($file_path, $original_file_path = null, $redirectFile = null)
    {
        $pathIcon16 = \Xmf\Module\Admin::iconUrl('', '16');

        if (empty($file_path)) {
            return false;
        }
        $filePath = self::escape((string)$file_path);

        if (null === $original_file_path) {
            if (self::fileExists($file_path)) {
                $path_status = "<img src='$pathIcon16/1.png' >";
                $path_status .= "$filePath (" . self::message('AVAILABLE', 'available') . ') ';
            } else {
                $path_status = "<img src='$pathIcon16/0.png' >";
                $path_status .= "$filePath (" . self::message('NOTAVAILABLE', 'not available') . ') ';
            }
        } else {
            if (self::compareFiles($file_path, $original_file_path)) {
                $path_status = "<img src='$pathIcon16/1.png' >";
                $path_status .= "$filePath (" . self::message('AVAILABLE', 'available') . ') ';
            } else {
                $path_status = "<img src='$pathIcon16/0.png' >";
                $path_status .= "$filePath (" . self::message('NOTAVAILABLE', 'not available') . ') ';
            }
        }

        return $path_status;
    }

    /**
     * @param   $source_path
     * @param   $destination_path
     */
    public static function copyFile($source_path, $destination_path, ?string $allowedBasePath = null): bool
    {
        if (
            !self::isAllowedPath((string)$source_path, $allowedBasePath)
            || !self::isAllowedPath((string)$destination_path, $allowedBasePath)
        ) {
            return false;
        }

        return Filesystem::copy((string)$source_path, (string)$destination_path);
    }

    /**
     * @param   $file1_path
     * @param   $file2_path
     */
    public static function compareFiles($file1_path, $file2_path): bool
    {
        if (!self::fileExists($file1_path) || !self::fileExists($file2_path)) {
            return false;
        }
        if (\filetype($file1_path) !== \filetype($file2_path)) {
            return false;
        }
        if (\filesize($file1_path) !== \filesize($file2_path)) {
            return false;
        }

        $crc1 = \hash_file('crc32b', $file1_path);
        $crc2 = \hash_file('crc32b', $file2_path);

        return false !== $crc1 && false !== $crc2 && $crc1 === $crc2;
    }

    /**
     * @param   $file_path
     */
    public static function fileExists($file_path): bool
    {
        return \is_file($file_path);
    }

    /**
     * @param     $target
     * @param int $mode
     */
    public static function setFilePermissions($target, $mode = 0644, ?string $allowedBasePath = null): bool
    {
        $mode = PathContainment::normalizeMode($mode);
        if ($mode === null || !self::isAllowedPath((string)$target, $allowedBasePath) || !\is_file((string)$target)) {
            return false;
        }

        return @\chmod((string)$target, $mode);
    }

    private static function isAllowedPath(string $path, ?string $allowedBasePath): bool
    {
        return PathContainment::isAllowedPath($path, $allowedBasePath);
    }

    private static function message(string $suffix, string $fallback): string
    {
        $constant = '_CO_MTOOLS_' . $suffix;
        if (!defined($constant)) {
            PackageLanguage::load('common', self::siteLanguage());
        }

        return defined($constant) ? (string)constant($constant) : $fallback;
    }

    /** @legacy-global-accessor */
    private static function siteLanguage(): string
    {
        $config = $GLOBALS['xoopsConfig'] ?? [];

        return \is_array($config) ? (string)($config['language'] ?? 'english') : 'english';
    }

    private static function escape(string $value): string
    {
        return HtmlBuilder::escape($value);
    }
}
