<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

use Xoops\Diagnostics\Probe\DatabaseProbe;
use Xoops\Diagnostics\Probe\MysqliDatabaseProbe;
use Xoops\Diagnostics\Probe\NativeFilesystemProbe;
use Xoops\Diagnostics\Probe\NativePhpProbe;
use Xoops\Diagnostics\Probe\NullDatabaseProbe;
use Xoops\Diagnostics\Probe\XoopsDatabaseProbe;

/**
 * The only place that reads XOOPS globals, constants and superglobals.
 */
final class ContextFactory
{
    private const MAIN_CONFIG = ['debug_mode', 'theme_set', 'cpanel', 'template_set', 'language', 'use_mysession', 'closesite', 'startpage', 'theme_fromfile'];
    private const USER_CONFIG = ['allow_register', 'activation_type'];

    /**
     * For a normal request, after common.php has run.
     *
     * @param bool $full false reads paths, PHP and the request only: enough for the
     *                   dashboard warnings, without loading every module's metadata
     */
    public static function fromXoops(bool $full = true): Context
    {
        if (!$full) {
            return self::build(Context::RUNTIME_WEB, self::request(), [], new NullDatabaseProbe(), [], false);
        }

        $xoopsConfig = is_array($GLOBALS['xoopsConfig'] ?? null) ? $GLOBALS['xoopsConfig'] : [];
        $config      = [];
        foreach (self::MAIN_CONFIG as $name) {
            if (isset($xoopsConfig[$name]) && is_scalar($xoopsConfig[$name])) {
                $config[$name] = $xoopsConfig[$name];
            }
        }
        $config['environment']         = defined('XOOPS_ENV') ? (string) constant('XOOPS_ENV') : null;
        $config['error_screen_status'] = defined('XOOPS_ERROR_SCREEN_STATUS') ? (string) constant('XOOPS_ERROR_SCREEN_STATUS') : null;
        $config['debug_file']          = self::debugFileState();
        $config['session_handler']     = is_object($GLOBALS['sess_handler'] ?? null) ? $GLOBALS['sess_handler']::class : 'php';
        $config['smarty_version']      = self::smartyVersion();
        $config['server_software']     = self::serverSoftware();
        if (function_exists('gd_info')) {
            $gd                      = gd_info();
            $config['gd_version']    = (string) ($gd['GD Version'] ?? '');
            $config['image_formats'] = implode(', ', array_keys(array_filter([
                'JPEG' => $gd['JPEG Support'] ?? false,
                'PNG'  => $gd['PNG Support'] ?? false,
                'GIF'  => $gd['GIF Create Support'] ?? false,
                'WebP' => $gd['WebP Support'] ?? false,
                'AVIF' => $gd['AVIF Support'] ?? false,
            ])));
        }
        try {
            $userConfig = self::handler('config')->getConfigsByCat(XOOPS_CONF_USER);
            foreach (self::USER_CONFIG as $name) {
                if (is_array($userConfig) && isset($userConfig[$name]) && is_scalar($userConfig[$name])) {
                    $config[$name] = $userConfig[$name];
                }
            }
        } catch (\Throwable) {
            // left unset
        }

        try {
            $mailer = self::handler('config')->getConfigsByCat(XOOPS_CONF_MAILER);
            if (is_array($mailer)) {
                $config['mail_method']   = (string) ($mailer['mailmethod'] ?? '');
                // As XoopsMultiMailer does it: an empty From falls back to the admin address.
                $config['mail_from_set'] = trim((string) ($mailer['from'] ?? '')) !== ''
                    || trim((string) ($xoopsConfig['adminmail'] ?? '')) !== '';
            }
        } catch (\Throwable) {
            // left unset: the mail check reports Unknown
        }

        $modules = [];
        try {
            $moduleObjects = self::handler('module')->getObjects();
        } catch (\Throwable) {
            // left empty: the module checks report "module list not available"
            $moduleObjects = [];
        }
        $moduleObjects = is_array($moduleObjects) ? $moduleObjects : [];
        $modules       = self::describeModules($moduleObjects, XOOPS_ROOT_PATH, new StaticModuleReader(XOOPS_ROOT_PATH, XOOPS_PATH));
        foreach ($moduleObjects as $module) {
            try {
                if ($module->getVar('dirname', 'n') === 'protector' && $module->getVar('isactive')) {
                    $options = self::handler('config')->getConfigsByCat(0, $module->getVar('mid'));
                    if (is_array($options) && array_key_exists('global_disabled', $options)) {
                        $config['protector_global_disabled'] = (int) $options['global_disabled'];
                    }
                }
            } catch (\Throwable) {
                // left unset: the Protector check reports Unknown
            }
        }
        usort($modules, static fn (ModuleInfo $a, ModuleInfo $b): int => strcmp($a->dirname, $b->dirname));

        $db = is_object($GLOBALS['xoopsDB'] ?? null) ? new XoopsDatabaseProbe($GLOBALS['xoopsDB']) : new NullDatabaseProbe();

        return self::build(Context::RUNTIME_WEB, self::request(), $config, $db, $modules, true);
    }

    /**
     * What is known about each installed module. One module that cannot be read
     * must not take the others with it: a broken module is the case in which
     * this report is needed. Such a module is kept, with its problem named.
     *
     * @param iterable<object> $moduleObjects XoopsModule objects
     * @return list<ModuleInfo>
     */
    public static function describeModules(iterable $moduleObjects, string $rootPath, StaticModuleReader $reader): array
    {
        $modules = [];
        foreach ($moduleObjects as $module) {
            try {
                $dirname = (string) $module->getVar('dirname', 'n');
                $stored  = (string) $module->getVar('version', 'n');
                $active  = (bool) $module->getVar('isactive');
            } catch (\Throwable) {
                continue;
            }
            if (!is_file($rootPath . '/modules/' . $dirname . '/xoops_version.php')) {
                $modules[] = new ModuleInfo($dirname, $active, $stored, null, problem: 'folder_missing');
                continue;
            }
            // xoops_version.php is the module's own code: whatever it prints stays off the page.
            ob_start();
            try {
                // Quiet: getInfo() alone would print "Module File for ... Not Found!" above the page.
                $module->loadInfo($dirname, false);
                $onDisk = $module->getInfo('version');
                $onDisk = is_scalar($onDisk) && (string) $onDisk !== '' ? (string) $onDisk : null;
                $minDb  = $module->getInfo('min_db');
                $modules[] = new ModuleInfo(
                    $dirname,
                    $active,
                    $stored,
                    $onDisk,
                    self::optional($module->getInfo('min_php')),
                    self::optional($module->getInfo('min_xoops')),
                    is_array($minDb) ? array_map('strval', array_filter($minDb, 'is_scalar')) : null,
                    $onDisk === null ? null : (bool) $module->versionCompare($stored, $onDisk),
                    $reader->hasPreload($dirname),
                );
            } catch (\Throwable) {
                $modules[] = new ModuleInfo($dirname, $active, $stored, null, hasPreload: $reader->hasPreload($dirname), problem: 'metadata_error');
            } finally {
                ob_end_clean();
            }
        }

        return $modules;
    }

    /**
     * For the command line, after mainfile.php was included with "nocommon".
     * Works without sessions, Smarty, the module handlers or the admin theme.
     */
    public static function fromCli(): Context
    {
        $db = new NullDatabaseProbe();
        if (defined('XOOPS_DB_HOST') && defined('XOOPS_DB_USER') && defined('XOOPS_DB_NAME')) {
            $db = MysqliDatabaseProbe::connect(
                (string) XOOPS_DB_HOST,
                (string) XOOPS_DB_USER,
                defined('XOOPS_DB_PASS') ? (string) XOOPS_DB_PASS : '',
                (string) XOOPS_DB_NAME,
                defined('XOOPS_DB_PREFIX') ? (string) XOOPS_DB_PREFIX : '',
                defined('XOOPS_DB_CHARSET') ? (string) XOOPS_DB_CHARSET : '',
            ) ?? $db;
        }
        $prefix  = $db->tablePrefix();
        $config  = ['environment' => defined('XOOPS_ENV') ? (string) constant('XOOPS_ENV') : null];
        $modules = [];
        if ($prefix !== '' && preg_match('/^[A-Za-z0-9_]+$/', $prefix) === 1) {
            $names     = "'" . implode("','", [...self::MAIN_CONFIG, ...self::USER_CONFIG, 'mailmethod', 'from', 'adminmail']) . "'";
            $fromSet   = null;
            $adminMail = false;
            foreach ($db->rows('SELECT conf_name, conf_value FROM ' . $prefix . 'config WHERE conf_modid = 0 AND conf_name IN (' . $names . ')') ?? [] as [$name, $value]) {
                if ($name === 'mailmethod') {
                    $config['mail_method'] = (string) $value;
                } elseif ($name === 'from') {
                    $fromSet = trim((string) $value) !== '';
                } elseif ($name === 'adminmail') {
                    $adminMail = trim((string) $value) !== '';
                } else {
                    $config[(string) $name] = $value;
                }
            }
            if ($fromSet !== null) {
                // As XoopsMultiMailer does it: an empty From falls back to the admin address.
                $config['mail_from_set'] = $fromSet || $adminMail;
            }
            $disabled = $db->scalar(
                'SELECT c.conf_value FROM ' . $prefix . 'config c JOIN ' . $prefix . 'modules m ON m.mid = c.conf_modid'
                . " WHERE m.dirname = 'protector' AND c.conf_name = 'global_disabled'"
            );
            if ($disabled !== null) {
                $config['protector_global_disabled'] = (int) $disabled;
            }
            $reader = new StaticModuleReader(XOOPS_ROOT_PATH, XOOPS_PATH);
            foreach ($db->rows('SELECT dirname, version, isactive FROM ' . $prefix . 'modules ORDER BY dirname') ?? [] as [$dirname, $stored, $active]) {
                if (!is_file(XOOPS_ROOT_PATH . '/modules/' . $dirname . '/xoops_version.php')) {
                    $modules[] = new ModuleInfo((string) $dirname, (bool) (int) $active, (string) $stored, null, problem: 'folder_missing');
                    continue;
                }
                $info      = $reader->read((string) $dirname);
                $modules[] = new ModuleInfo(
                    (string) $dirname,
                    (bool) (int) $active,
                    (string) $stored,
                    $info['version'],
                    $info['min_php'],
                    $info['min_xoops'],
                    null,
                    $info['version'] === null ? null : self::versionOlder((string) $stored, $info['version']),
                    $reader->hasPreload((string) $dirname),
                );
            }
        }

        return self::build(Context::RUNTIME_CLI, null, $config, $db, $modules, true);
    }

    /** The comparison XoopsModule::versionCompare() makes: suffix after "-" ignored. */
    public static function versionOlder(string $stored, string $onDisk): bool
    {
        $normalize = static fn (string $v): string => trim(explode('-', strtolower(trim($v)), 2)[0]);

        return version_compare($normalize($stored), $normalize($onDisk), '<');
    }

    /**
     * @param array<string, string|int|float|bool|null> $config
     * @param list<ModuleInfo>                          $modules
     */
    private static function build(string $runtime, ?RequestInfo $request, array $config, DatabaseProbe $db, array $modules, bool $withLibraries): Context
    {
        $php       = new NativePhpProbe();
        $web       = $runtime === Context::RUNTIME_WEB;
        // In a Git checkout composer.dist.json is one folder above the web root.
        $platform  = $withLibraries ? LibraryReader::platformPhp(XOOPS_PATH, [dirname(XOOPS_ROOT_PATH)]) : null;
        $libraries = $withLibraries ? LibraryReader::read(XOOPS_PATH, [dirname(XOOPS_ROOT_PATH)]) : [];
        if ($web && $platform !== null) {
            // The PHP that serves the site, against what the bundled libraries require.
            array_unshift($libraries, new LibraryInfo('php', $php->version(), $platform));
        }

        return new Context(
            $runtime,
            defined('XOOPS_VERSION') ? (string) XOOPS_VERSION : '',
            (string) XOOPS_ROOT_PATH,
            (string) XOOPS_PATH,
            (string) XOOPS_VAR_PATH,
            defined('XOOPS_URL') ? (string) XOOPS_URL : '',
            defined('XOOPS_COOKIE_DOMAIN') ? (string) XOOPS_COOKIE_DOMAIN : '',
            $request,
            $config,
            new NativeFilesystemProbe(),
            $db,
            $php,
            $modules,
            $libraries,
            time(),
        );
    }

    private static function request(): ?RequestInfo
    {
        // The web server always has a document root. It is the legacy banner's
        // only request input, so it decides whether there is a request at all.
        if (($_SERVER['HTTP_HOST'] ?? '') === '' && ($_SERVER['DOCUMENT_ROOT'] ?? '') === '') {
            return null;
        }

        return new RequestInfo(
            rtrim((string) (defined('XOOPS_PROT') ? XOOPS_PROT : 'http://'), ':/'),
            (string) ($_SERVER['HTTP_HOST'] ?? ''),
            (string) ($_SERVER['DOCUMENT_ROOT'] ?? ''),
        );
    }

    private static function optional(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    private static function debugFileState(): ?string
    {
        if (!function_exists('xoops_getDebugConfig')) {
            return null;
        }
        if (function_exists('xoops_getDebugConfigError') && (string) xoops_getDebugConfigError() !== '') {
            return 'load_failed';
        }
        $debug = xoops_getDebugConfig();

        return is_array($debug) && $debug !== [] ? 'active' : 'not_present';
    }

    /** Product and version only, e.g. "Apache/2.4.62". Never the host name. */
    private static function serverSoftware(): ?string
    {
        $software = (string) ($_SERVER['SERVER_SOFTWARE'] ?? '');

        return preg_match('/^[A-Za-z][A-Za-z0-9_\-]*(?:\/[0-9][0-9A-Za-z.\-]*)?/', $software, $match) === 1 ? $match[0] : null;
    }

    private static function smartyVersion(): ?string
    {
        foreach (['\\Smarty\\Smarty', '\\Smarty'] as $class) {
            if (class_exists($class) && defined($class . '::SMARTY_VERSION')) {
                return (string) constant($class . '::SMARTY_VERSION');
            }
        }

        return null;
    }

    /**
     * A kernel handler, or an exception the callers already catch.
     */
    private static function handler(string $name): object
    {
        $handler = xoops_getHandler($name);
        if (!is_object($handler)) {
            throw new \RuntimeException('Handler not available: ' . $name);
        }

        return $handler;
    }
}
