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

use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Internal\PackageLanguage;
use Xoops\ModuleTools\Internal\PathContainment;
use Xoops\ModuleTools\Internal\Webmaster;

/**
 * Class DirectoryChecker
 * check status of a directory
 *
 * @api Stable Common-tier API (Lab\* is experimental, module-local code is private).
 * @deprecated since 1.4.0. Use Xoops\Helpers\Utility\Filesystem for new code; retained through XOOPS 2.8.
 */
class DirectoryChecker
{
    // ponytail: fixed cap on new levels per call; no upload or cache tree nests this deep
    /**
     * @var int
     */
    private const MAX_NEW_LEVELS = 32;

    /**
     * @param     $path
     * @param int $mode
     * @param     $redirectFile
     *
     * @return bool|string
     */
    public static function getDirectoryStatus($path, $mode = 0755, $redirectFile = null)
    {
        $pathIcon16 = \Xmf\Module\Admin::iconUrl('', '16');

        if (empty($path)) {
            return false;
        }
        $mode = PathContainment::normalizeMode($mode);
        if ($mode === null) {
            return false;
        }
        $displayPath  = self::escape((string)$path);
        $redirectFile = self::safeRedirect($redirectFile);

        if (!@\is_dir($path)) {
            $path_status = "<img src='$pathIcon16/0.png' >";
            $path_status .= "$displayPath (" . self::message('NOTAVAILABLE', 'not available') . ') ';
            $path_status .= self::actionForm('mtools_createdir', (string)$path, $redirectFile, self::message('CREATETHEDIR', 'Create it'), $mode);
        } elseif (@\is_writable($path)) {
            $path_status = "<img src='$pathIcon16/1.png' >";
            $path_status .= "$displayPath (" . self::message('AVAILABLE', 'available') . ') ';
            $currentMode = mb_substr(\decoct(\fileperms($path)), 2);
            if ($currentMode != \decoct($mode)) {
                $path_status = "<img src='$pathIcon16/0.png' >";
                $path_status .= $displayPath . ' ' . sprintf(
                    self::message('NOTWRITABLE', 'should be writable as %s; current mode is %s'),
                    \decoct($mode),
                    $currentMode
                );
                $path_status .= ' ' . self::actionForm('mtools_setdirperm', (string)$path, $redirectFile, self::message('SETMPERM', 'Set the permission'), $mode);
            }
        } else {
            $currentMode = mb_substr(\decoct(\fileperms($path)), 2);
            $hasMode     = (\fileperms($path) & 0777) === $mode;
            if ($hasMode && ($mode & 0222) === 0) {
                // A read-only mode was asked for, and the directory has it.
                $path_status = "<img src='$pathIcon16/1.png' >";
                $path_status .= "$displayPath (" . self::message('AVAILABLE', 'available') . ') ';
            } else {
                $path_status = "<img src='$pathIcon16/0.png' >";
                $path_status .= $displayPath . ' ' . sprintf(
                    self::message('NOTWRITABLE', 'should be writable as %s; current mode is %s'),
                    \decoct($mode),
                    $currentMode
                );
                // Setting the mode it already has would change nothing.
                if (!$hasMode) {
                    $path_status .= ' ' . self::actionForm('mtools_setdirperm', (string)$path, $redirectFile, self::message('SETMPERM', 'Set the permission'), $mode);
                }
            }
        }

        return $path_status;
    }

    /**
     * Handle the "Create it" / "Set the permission" button posts.
     *
     * Call it from an admin page BEFORE any output; it redirects when it acts.
     */
    public static function handleRequest(?string $redirectFile = null, ?string $allowedBasePath = null): void
    {
        // A field posted as an array (path[]=x) is not a request this form sends: refused before
        // a cast turns it into "Array" with a warning.
        foreach (['op', 'path', 'mode'] as $field) {
            if (isset($_POST[$field]) && !\is_string($_POST[$field])) {
                return;
            }
        }
        $op = (string)($_POST['op'] ?? '');
        if ('mtools_createdir' !== $op && 'mtools_setdirperm' !== $op) {
            return;
        }

        // An invalid mode is refused by createDirectory()/setDirectoryPermissions(), after the
        // checks below, so the administrator is told the action failed.
        $mode         = $_POST['mode'] ?? '0755';
        $path         = (string)($_POST['path'] ?? '');
        $redirectFile = self::safeRedirect($redirectFile);

        // Only a webmaster may create directories or change modes on the server. A module admin is
        // not enough even with a caller-chosen base: a shared base such as XOOPS_UPLOAD_PATH still
        // holds every other module's directories.
        if (!Webmaster::isCurrentUser()) {
            \redirect_header($redirectFile, 3, \defined('_NOPERM') ? \_NOPERM : 'Permission denied.');
            exit;
        }
        // Fail closed: no security service means no token check is possible, so no write.
        $security = self::runtimeGlobal('xoopsSecurity');
        if (!\is_object($security) || !\method_exists($security, 'check') || !$security->check()) {
            $errors = (\is_object($security) && \method_exists($security, 'getErrors'))
                ? \implode('<br>', $security->getErrors())
                : 'Security token missing or invalid';
            \redirect_header($redirectFile, 3, '' !== $errors ? $errors : 'Security token missing or invalid');
            exit;
        }

        if ('mtools_createdir' === $op) {
            $ok  = self::createDirectory($path, $mode, $allowedBasePath);
            $msg = $ok ? self::message('DIRCREATED', 'The directory has been created') : self::message('DIRNOTCREATED', 'The directory cannot be created');
        } else {
            $ok  = self::setDirectoryPermissions($path, $mode, $allowedBasePath);
            $msg = $ok ? self::message('PERMSET', 'The permission has been set') : self::message('PERMNOTSET', 'The permission cannot be set');
        }

        \redirect_header($redirectFile, 2, $msg . ': ' . self::escape($path));
        exit;
    }

    /**
     * @param     $target
     * @param int $mode
     */
    public static function createDirectory($target, $mode = 0755, ?string $allowedBasePath = null): bool
    {
        $mode = PathContainment::normalizeMode($mode);
        if ($mode === null || !self::isAllowedPath((string)$target, $allowedBasePath)) {
            return false;
        }

        // The path is validated once: with ".." refused and the nearest existing ancestor inside
        // the base, every missing component is a plain child of it. Collected once and created
        // top-down, so a deep path costs one walk, not one full re-validation per level.
        $missing = [];
        for ($dir = (string)$target; !\is_dir($dir); $dir = \dirname($dir)) {
            if (\count($missing) >= self::MAX_NEW_LEVELS || $dir === \dirname($dir)) {
                return false;
            }
            $missing[] = $dir;
        }
        // Each level this call creates is made writable for its owner (whatever the umask) until
        // its child exists, as a mode such as 0555 would refuse the next level; the mode is then
        // set deepest first, with chmod(), so the umask does not change it. Only levels this call
        // created are changed: one another request made meanwhile is left as it is.
        $created = [];
        foreach (\array_reverse($missing) as $dir) {
            if (!self::isAllowedPath($dir, $allowedBasePath)) {
                return self::removeCreated($created, $mode);
            }
            // Native mkdir(): false for a level another request made meanwhile.
            if (@\mkdir($dir, $mode | 0700)) {
                $created[] = $dir;
                if (!@\chmod($dir, $mode | 0700)) {
                    return self::removeCreated($created, $mode);
                }
            } elseif (!\is_dir($dir)) {
                return self::removeCreated($created, $mode);
            }
        }
        foreach (\array_reverse($created) as $dir) {
            if (!@\chmod($dir, $mode)) {
                return self::removeCreated($created, $mode);
            }
        }

        return true;
    }

    /**
     * Undoes a failed createDirectory() call, deepest first: each level it created is removed, or,
     * where that fails (another request put something in it), given the requested mode, so none
     * keeps the temporary owner-write bit. Always false.
     *
     * @param list<string> $created shallowest first
     */
    private static function removeCreated(array $created, int $mode): bool
    {
        foreach (\array_reverse($created) as $dir) {
            if (!@\rmdir($dir)) {
                @\chmod($dir, $mode);
            }
        }

        return false;
    }

    /**
     * @param     $target
     * @param int $mode
     */
    public static function setDirectoryPermissions($target, $mode = 0755, ?string $allowedBasePath = null): bool
    {
        $mode = PathContainment::normalizeMode($mode);
        if ($mode === null || !self::isAllowedPath((string)$target, $allowedBasePath) || !\is_dir((string)$target)) {
            return false;
        }

        return @\chmod((string)$target, $mode);
    }

    /**
     * @param   $dir_path
     */
    public static function dirExists($dir_path): bool
    {
        return \is_dir($dir_path);
    }

    private static function actionForm(string $op, string $path, string $redirectFile, string $label, int $mode): string
    {
        $security = self::runtimeGlobal('xoopsSecurity');
        $token    = (\is_object($security) && \method_exists($security, 'getTokenHTML')) ? $security->getTokenHTML() : '';

        return "<form action='" . self::escape($redirectFile) . "' method='post' style='display:inline;'>"
            . $token
            . "<input type='hidden' name='op' value='" . self::escape($op) . "'>"
            . "<input type='hidden' name='path' value='" . self::escape($path) . "'>"
            . "<input type='hidden' name='mode' value='" . self::escape(\decoct($mode)) . "'>"
            . "<button type='submit' class='submit'>" . $label . '</button>'
            . '</form>';
    }

    /** Only a local path is accepted (see {@see Output::localPath()}); the fallback is validated too. */
    private static function safeRedirect(?string $redirectFile): string
    {
        return Output::localPath((string)($redirectFile ?? ''), (string)($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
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
    private static function runtimeGlobal(string $name): mixed
    {
        return $GLOBALS[$name] ?? null;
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
