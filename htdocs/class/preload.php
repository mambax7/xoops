<?php
/**
 * Xoops Preload Classes
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package             kernel
 * @subpackage          class
 * @since               2.4.0
 * @author              trabis <lusopoemas@gmail.com>
 * @deprecated          To be deprecated in XOOPS 3
 */

/**
 * XOOPS preload implemented in XOOPS is different from methods defined in this class, thus module developers are advised to be careful if you use current preload methods
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

XoopsLoad::load('XoopsLists');
XoopsLoad::load('XoopsCache');
require_once XOOPS_ROOT_PATH . '/class/PathGuard.php';

/**
 * Class for handling events
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package             kernel
 * @subpackage          class
 * @author              trabis <lusopoemas@gmail.com>
 */
class XoopsPreload
{
    /**
     * @var array $_preloads array containing information about the event observers
     */
    public $_preloads = [];

    /**
     * @var array $_events array containing the events that are being observed
     */
    public $_events = [];

    private bool $activeModuleListAvailable = true;

    /** @var array<string, string> dirname => why the module was left out of this request */
    private array $failedModules = [];

    /**
     * Constructor
     *
     */
    protected function __construct()
    {
        $this->setPreloads();
        $this->setEvents();
    }

    /**
     * Allow one instance only!
     *
     * @return object
     */
    public static function getInstance()
    {
        static $instance = false;
        if (!$instance) {
            $instance = new XoopsPreload();
        }

        return $instance;
    }

    /**
     * Get available preloads information and set them to go!
     *
     * @return void
     */
    public function setPreloads()
    {
        $modules_list = XoopsCache::read('system_modules_active');
        if (!is_array($modules_list) || !in_array('system', $modules_list, true)) {
            // The entry is gone (cache files deleted, entry expired, folder cleared by a
            // wizard), or it is damaged: every installed site has the System module
            // active, so a list without it is not a list of this site's modules.
            // Listeners cannot be added later in this request: the first events
            // fire before the database layer exists, and Protector's pre- and postcheck
            // include each other when only the later events reach them. The list stays
            // with this request; xoops_getActiveModules() writes the entry again later,
            // as before, so an older read never replaces a list an administrator just saved.
            $modules_list = $this->readActiveModules();
        }
        $this->activeModuleListAvailable = $modules_list !== null;
        $this->_preloads = [];
        foreach ($modules_list ?? [] as $module) {
            $dir = $this->preloadDirectory($module);
            if ($dir === false) {
                continue;
            }
            foreach (XoopsLists::getFileListAsArray($dir) as $file) {
                if (!str_ends_with(strtolower($file), '.php')) {
                    continue;
                }
                $stem = substr($file, 0, -4);
                if (strtolower($stem) !== 'index') {
                    $this->_preloads[] = ['module' => $module, 'file' => $stem, 'filename' => $file];
                }
            }
        }
    }

    /**
     * Whether startup resolved an active module list, which may legitimately be empty.
     *
     * @return bool
     * @throws void
     */
    public function hasActiveModuleList(): bool
    {
        return $this->activeModuleListAvailable;
    }

    /**
     * Active modules whose preload failed. Their events do not run in this request.
     *
     * @return array<string, string> dirname => message of the error
     */
    public function getFailedModules(): array
    {
        return $this->failedModules;
    }

    /**
     * The folder of a module named in the active-module list.
     *
     * The names in that list go into include paths. Every caller that builds a path from
     * one resolves it here and skips a name that gives false.
     *
     * @param mixed $module a name from the active-module list
     *
     * @return string|false the canonical folder under modules/, or false
     */
    public static function moduleDirectory(mixed $module): string|false
    {
        // Use the same single-directory-name rule as the module installer.
        if (!is_string($module) || preg_match('/\A(?!\.)[\p{L}\p{N}\p{M}._-]+\z/u', $module) !== 1) {
            return false;
        }

        return PathGuard::resolveDir(XOOPS_ROOT_PATH . '/modules', $module);
    }

    private function preloadDirectory(mixed $module): string|false
    {
        $moduleRoot = self::moduleDirectory($module);
        if ($moduleRoot === false) {
            return false;
        }

        $preloadRoot = PathGuard::resolveDir($moduleRoot, 'preloads');
        return $preloadRoot === $moduleRoot ? false : $preloadRoot;
    }

    /**
     * Read active modules in the same order as xoops_setActiveModules().
     * Protector needs the list before the normal database layer starts.
     *
     * @return string[]|null Active module directory names, or null on failure.
     */
    protected function readActiveModules(): ?array
    {
        foreach (['XOOPS_DB_HOST', 'XOOPS_DB_USER', 'XOOPS_DB_PASS', 'XOOPS_DB_NAME', 'XOOPS_DB_PREFIX'] as $setting) {
            if (!defined($setting)) {
                return null;
            }
        }
        if (!extension_loaded('mysqli') || !defined('MYSQLI_OPT_READ_TIMEOUT')
            || preg_match('/\A[A-Za-z0-9_]*\z/', XOOPS_DB_PREFIX) !== 1) {
            return null;
        }

        $reportMode = (new mysqli_driver())->report_mode;
        $connection = null;
        // This read runs before XOOPS sets up its error handler.
        set_error_handler(static fn (): bool => true);
        try {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            $connection = mysqli_init();
            $host = str_starts_with(XOOPS_DB_HOST, 'p:') ? substr(XOOPS_DB_HOST, 2) : XOOPS_DB_HOST;
            // A dedicated, nonpersistent connection keeps the read timeout
            // out of the application's database connection.
            if ($connection === false
                || !$connection->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5)
                || !$connection->options(MYSQLI_OPT_READ_TIMEOUT, 5)
                || !$connection->real_connect($host, XOOPS_DB_USER, XOOPS_DB_PASS, XOOPS_DB_NAME)) {
                return null;
            }
            if (defined('XOOPS_DB_CHARSET') && XOOPS_DB_CHARSET !== '' && !$connection->set_charset(XOOPS_DB_CHARSET)) {
                return null;
            }

            $result = $connection->query(
                'SELECT `dirname` FROM `' . XOOPS_DB_PREFIX . '_modules` WHERE `isactive` = 1 ORDER BY `weight` ASC, `mid` ASC'
            );
            if (!($result instanceof mysqli_result)) {
                return null;
            }

            $modules = [];
            while (is_array($row = $result->fetch_row())) {
                if (is_string($row[0] ?? null) && $row[0] !== '') {
                    $modules[] = $row[0];
                }
            }

            return $row === null ? $modules : null;
        } catch (\Throwable) {
            return null;
        } finally {
            if ($connection instanceof mysqli) {
                try {
                    $connection->close();
                } catch (\Throwable) {
                    // A failed close does not change the read result.
                }
            }
            mysqli_report($reportMode);
            restore_error_handler();
        }
    }

    /**
     * Get available events and set them to go!
     *
     * @return void
     */
    public function setEvents()
    {
        $classes = [];
        foreach ($this->_preloads as $preload) {
            $dir = $this->preloadDirectory($preload['module']);
            $filename = $preload['filename'] ?? ($preload['file'] . '.php');
            $path = $dir === false ? false : PathGuard::resolveFile($dir, $filename, ['php']);
            if ($path === false) {
                continue;
            }

            if (isset($this->failedModules[$preload['module']])) {
                continue;
            }
            try {
                include_once $path;
            } catch (\Throwable $error) {
                // A site must not run without its protection and not know it.
                if ('protector' === $preload['module']) {
                    throw $error;
                }
                // One module must not stop the site, or nobody could deactivate it.
                $this->failedModules[$preload['module']] = $error->getMessage();
                // Its other preloads that were loaded before must not work without this one.
                foreach ($this->_events as $event_name => $events) {
                    $this->_events[$event_name] = array_values(array_filter($events, static fn(array $event): bool => !in_array($event['class_name'], $classes[$preload['module']] ?? [], true)));
                }
                $this->_events = array_filter($this->_events);
                // error_log() and not trigger_error(): XOOPS has no error handler yet, the warning could end up on the page.
                $message = (string) preg_replace('/[\r\n]+/', ' ', $error->getMessage());
                error_log(sprintf('XOOPS: module %s was left out, its preload %s failed: %s in %s:%d', $preload['module'], $filename, $message, basename($error->getFile()), $error->getLine()));
                continue;
            }
            $class_name = ucfirst($preload['module']) . ucfirst($preload['file']) . 'Preload';
            if (!class_exists($class_name)) {
                continue;
            }
            $classes[$preload['module']][] = $class_name;
            $class_methods = get_class_methods($class_name);
            foreach ($class_methods as $method) {
                if (strpos($method, 'event') === 0) {
                    $event_name                   = strtolower(str_replace('event', '', $method));
                    $event                        = ['class_name' => $class_name, 'method' => $method];
                    $this->_events[$event_name][] = $event;
                }
            }
        }
    }

    /**
     * Triggers a specific event
     *
     * @param string $event_name Name of the event to trigger
     * @param mixed  $args       Value for the methods, passed on as it is: an array, an event object or any other value
     *
     * @return void
     */
    public function triggerEvent($event_name, $args = [])
    {
        $event_name = strtolower(str_replace('.', '', $event_name));
        if (isset($this->_events[$event_name])) {
            foreach ($this->_events[$event_name] as $event) {
                call_user_func([$event['class_name'], $event['method']], $args);
            }
        }
    }
}

/**
 * XoopsPreloadItem
 *
 * Class which is extended by any preload item.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package             kernel
 * @subpackage          class
 * @author              trabis <lusopoemas@gmail.com>
 */
class XoopsPreloadItem
{
    /**
     * XoopsPreloadItem constructor.
     */
    public function __construct() {}
}
