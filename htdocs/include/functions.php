<?php
/**
 *  Xoops Functions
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
 * @since               2.0.0
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

require_once XOOPS_ROOT_PATH . '/include/theme_config.php';

/** @var \XoopsNotificationHandler $notification_handler */

/**
 * xoops_getHandler()
 *
 * Returns the kernel handler for $name, or false when it cannot be loaded and $optional
 * is true. (With $optional false, failure raises E_USER_ERROR, which XoopsLogger turns
 * into exit() — not a Throwable, so it cannot be caught.)
 *
 * NOT every handler extends XoopsObjectHandler. XoopsOnlineHandler, XoopsSessionHandler,
 * XoopsMemberHandler and XoopsConfigHandler are plain classes with their own APIs, so the
 * previous XoopsObjectHandler|false was inaccurate: static analysis concluded that
 * "$handler instanceof XoopsOnlineHandler" could never be true, and that methods such as
 * XoopsOnlineHandler::write() did not exist on the returned value. Callers that need a
 * specific handler should assert it with instanceof and let that narrow the type.
 *
 * @param  string $name     handler name, e.g. 'member', 'online', 'module'
 * @param  bool   $optional return false instead of raising a fatal when unavailable
 * @return XoopsObjectHandler|object|false
 */
function xoops_getHandler($name, $optional = false)
{
    static $handlers;
    $class = '';
    $name  = strtolower(trim($name));
    if (!isset($handlers[$name])) {
        if (file_exists($hnd_file = XOOPS_ROOT_PATH . '/kernel/' . $name . '.php')) {
            require_once $hnd_file;
        }
        $class = 'Xoops' . ucfirst($name) . 'Handler';
        if (class_exists($class)) {
            $xoopsDB         = XoopsDatabaseFactory::getDatabaseConnection();
            $handlers[$name] = new $class($xoopsDB);
        }
    }
    if (!isset($handlers[$name])) {
        trigger_error('Class <strong>' . $class . '</strong> does not exist<br>Handler Name: ' . $name, $optional ? E_USER_WARNING : E_USER_ERROR);
    }
    if (isset($handlers[$name])) {
        return $handlers[$name];
    }
    $inst = false;

    return $inst;
}

/**
 * xoops_getModuleHandler()
 *
 * @param string $name
 * @param mixed  $module_dir
 * @param bool   $optional
 * @return XoopsObjectHandler|false
 */
function xoops_getModuleHandler($name = null, $module_dir = null, $optional = false)
{
    static $handlers;
    // if $module_dir is not specified
    if (!isset($module_dir)) {
        // if a module is loaded
        if (isset($GLOBALS['xoopsModule']) && is_object($GLOBALS['xoopsModule'])) {
            $module_dir = $GLOBALS['xoopsModule']->getVar('dirname', 'n');
        } else {
            throw new \Exception('No Module is loaded');
        }
    } else {
        $module_dir = trim($module_dir);
    }
    $name = (!isset($name)) ? $module_dir : trim($name);
    if (!isset($handlers[$module_dir][$name])) {
        if (file_exists($hnd_file = XOOPS_ROOT_PATH . "/modules/{$module_dir}/class/{$name}.php")) {
            include_once $hnd_file;
        }
        $class = ucfirst(strtolower($module_dir)) . ucfirst($name) . 'Handler';
        if (class_exists($class)) {
            $xoopsDB                      = XoopsDatabaseFactory::getDatabaseConnection();
            $handlers[$module_dir][$name] = new $class($xoopsDB);
        } else {
            // Converted modules expose handlers through their namespace while
            // legacy modules and plugins still call xoops_getModuleHandler().
            // Keep that public API working during the gradual migration.
            $moduleNamespace = ucfirst(strtolower($module_dir));
            $handlerClass    = 'XoopsModules\\' . $moduleNamespace . '\\' . ucfirst($name) . 'Handler';
            if (!class_exists($handlerClass)) {
                $autoloadFile = XOOPS_ROOT_PATH . "/modules/{$module_dir}/preloads/autoloader.php";
                if (is_file($autoloadFile)) {
                    include_once $autoloadFile;
                }
            }
            if (class_exists($handlerClass)) {
                $xoopsDB                      = XoopsDatabaseFactory::getDatabaseConnection();
                $handlers[$module_dir][$name] = new $handlerClass($xoopsDB);
            }
        }
    }
    if (!isset($handlers[$module_dir][$name])) {
        $message = 'Handler does not exist<br>Module: ' . $module_dir . '<br>Name: ' . $name;
        if ($optional) {
            trigger_error($message, E_USER_WARNING);
        } else {
            throw new \Exception($message);
        }
    }
    if (isset($handlers[$module_dir][$name])) {
        return $handlers[$module_dir][$name];
    }
    $inst = false;

    return $inst;
}

/**
 * XOOPS class loader wrapper
 *
 * Temporary solution for XOOPS 2.3
 *
 * @param string $name                                          Name of class to be loaded
 * @param string $type                                          domain of the class, potential values:   core - located in /class/;
 *                                                              framework - located in /Frameworks/;
 *                                                              other - module class, located in /modules/[$type]/class/
 *
 * @return boolean
 */
function xoops_load($name, $type = 'core')
{
    if (!class_exists('XoopsLoad')) {
        require_once XOOPS_ROOT_PATH . '/class/xoopsload.php';
    }

    return XoopsLoad::load($name, $type);
}

/**
 * XOOPS language loader wrapper
 *
 * Temporary solution, not encouraged to use
 *
 * @param   string $name     Name of language file to be loaded, without extension
 * @param   string $domain   Module dirname; global language file will be loaded if $domain is set to 'global' or not specified
 * @param   string $language Language to be loaded, current language content will be loaded if not specified
 * @return  boolean
 * @todo    expand domain to multiple categories, e.g. module:system, framework:filter, etc.
 *
 */
function xoops_loadLanguage($name, $domain = '', $language = null)
{
    /**
     * Set pageType
     */
    if ($name === 'pagetype') {
        $name = xoops_getOption('pagetype');
    }
    /**
     * We must check later for an empty value. As xoops_getOption could be empty
     */
    if (empty($name)) {
        return false;
    }
    //    $language = empty($language) ? $GLOBALS['xoopsConfig']['language'] : $language;
    global $xoopsConfig;
    $language = empty($language) ? $xoopsConfig['language'] : $language;
    // Keep the file inside a language folder (plain PHP: this also runs from install/ and
    // upgrade/). A name may name a sub folder ("admin/menus") but no ".." segment or NUL
    // byte; a domain is a module dirname; a language that is not a plain folder name reads
    // the English copy.
    $name = (string) $name;
    if (false !== strpos($name, "\0") || in_array('..', preg_split('#[/\\\\]#', $name), true)) {
        return false;
    }
    $isGlobal = empty($domain) || 'global' === $domain;
    if (!$isGlobal && !preg_match('/^[A-Za-z0-9_-]+$/D', (string) $domain)) {
        return false;
    }
    $path      = ($isGlobal ? '' : "modules/{$domain}/") . 'language';
    $language  = (string) $language;
    $languages = preg_match('/^[A-Za-z0-9_-][A-Za-z0-9_.-]*$/D', $language) ? array_unique([$language, 'english']) : ['english'];
    // Protector and similar modules have their texts in xoops_lib.
    require_once XOOPS_ROOT_PATH . '/class/language/LanguageFolder.php';
    $trusted = $isGlobal ? '' : XoopsLanguageFolder::trusted((string) $domain);
    $locate  = static fn (string $folder): string => '' === $trusted
        ? $GLOBALS['xoops']->path("{$path}/{$folder}/{$name}.php")
        : XoopsLanguageFolder::file((string) $domain, $folder, $name);
    $fileinc = null;
    foreach ($languages as $candidate) {
        $file = $locate($candidate);
        if (file_exists($file)) {
            $fileinc = $file;
            break;
        }
    }
    $fallback = $locate('english');
    // The same texts can be in files that return an array: locale/de/main.php.
    require_once XOOPS_ROOT_PATH . '/class/language/LanguageCatalogs.php';
    $selected = $locate($languages[0]);
    $english  = XoopsLanguageCatalogs::texts($fallback, 'english');
    if (null === $fileinc && [] === $english && [] === XoopsLanguageCatalogs::texts($selected, $languages[0])) {
        return false;
    }
    // System admin sections alias constants from the shared admin catalog.
    if ($domain === 'system' && str_starts_with($name, 'admin/')) {
        xoops_loadLanguage('admin', $domain, $language);
    }
    require_once XOOPS_ROOT_PATH . '/class/language/LanguageReplacements.php';
    $mydirname = $isGlobal ? '' : (string) $domain; // files in xoops_lib build the names of their constants from it
    XoopsLanguageReplacements::begin($name, $isGlobal ? '' : (string) $domain, $languages[0], [$selected, $fallback]);
    try {
        $ret = null === $fileinc ? true : include_once $fileinc;
    } finally {
        XoopsLanguageReplacements::end();
    }
    XoopsLanguageCatalogs::define($english);
    // Two modules can share a folder in xoops_lib. The file has run for the first one, so the
    // constants with the name of the second one are still missing.
    if ('' !== $trusted && null !== $fileinc && true === $ret) {
        XoopsLanguageCatalogs::define(XoopsLanguageFolder::texts($fileinc, (string) $domain));
    }

    // An older translation may have the file but lack newly introduced keys.
    // Parse English literals so existing translations are never redefined and
    // fallback PHP is not executed a second time alongside the selected file.
    static $fallbackLoaded = [];
    if ($fileinc !== $fallback && is_file($fallback) && !isset($fallbackLoaded[$fallback . $mydirname])) {
        foreach (XoopsLanguageFolder::texts($fallback, $isGlobal ? '' : (string) $domain) as $key => $text) {
            if (!defined($key)) {
                define($key, $text);
            }
        }
        $fallbackLoaded[$fallback . $mydirname] = true;
    }

    return $ret;
}

/**
 * Resolve a database-backed XOOPS label in the current request language.
 *
 * Constant keys are the portable storage format. Literal values remain
 * untouched so administrators can still give modules and blocks custom
 * display names.
 *
 * @param string $label  Constant key or custom literal
 * @param string $domain Module dirname whose modinfo file owns the key
 */
function xoops_localizeLabel(string $label, string $domain = ''): string
{
    require_once XOOPS_ROOT_PATH . '/class/language/LabelResolver.php';

    return XoopsLabelResolver::resolve($label, $domain);
}

/**
 * YOU SHOULD BE CAREFUL WITH USING THIS METHOD SINCE IT WILL BE DEPRECATED
 */
/**
 * xoops_getActiveModules()
 *
 * Get active modules from cache file
 *
 * @return array
 */
function xoops_getActiveModules()
{
    static $modules_active;
    if (is_array($modules_active)) {
        return $modules_active;
    }
    xoops_load('XoopsCache');
    $modules_active = XoopsCache::read('system_modules_active');
    // Every installed site has the System module active, so an entry without it is
    // damaged and is rebuilt, as XoopsPreload::setPreloads() treats it.
    if (!is_array($modules_active) || !in_array('system', $modules_active, true)) {
        $modules_active = xoops_setActiveModules();
    }

    return $modules_active;
}

/**
 * YOU SHOULD BE CAREFUL WITH USING THIS METHOD SINCE IT WILL BE DEPRECATED
 */
/**
 * xoops_setActiveModules()
 *
 * Write active modules to cache file
 *
 * @return array
 */
function xoops_setActiveModules()
{
    xoops_load('XoopsCache');
    /** @var XoopsModuleHandler $module_handler */
    $module_handler = xoops_getHandler('module');
    $modules_obj    = $module_handler->getObjects(new Criteria('isactive', 1));
    $modules_active = [];
    foreach (array_keys($modules_obj) as $key) {
        $modules_active[] = $modules_obj[$key]->getVar('dirname');
    }
    unset($modules_obj);
    XoopsCache::write('system_modules_active', $modules_active);

    return $modules_active;
}

/**
 * YOU SHOULD BE CAREFUL WITH USING THIS METHOD SINCE IT WILL BE DEPRECATED
 */
/**
 * xoops_isActiveModule()
 *
 * Checks is module is installed and active
 *
 * @param $dirname
 * @return bool
 */
function xoops_isActiveModule($dirname)
{
    return (is_string($dirname) || is_int($dirname)) && in_array((string) $dirname, xoops_getActiveModules(), true);
}

/**
 * xoops_header()
 *
 * @param mixed $closehead
 * @return void
 */
function xoops_header($closehead = true)
{
    global $xoopsConfig;

    $themeSet = $xoopsConfig['theme_set'];
    $themePath = XOOPS_THEME_PATH . '/' . $themeSet . '/';
    $themeUrl = XOOPS_THEME_URL . '/' . $themeSet . '/';
    include_once XOOPS_ROOT_PATH . '/class/template.php';
    $headTpl = new \XoopsTpl();
    $GLOBALS['xoopsHeadTpl'] = $headTpl;  // expose template for use by caller
    $headTpl->assign(
        [
            'closeHead'      => (bool) $closehead,
            'themeUrl'       => $themeUrl,
            'themePath'      => $themePath,
            'xoops_langcode' => _LANGCODE,
            'xoops_charset'  => _CHARSET,
            'xoops_sitename' => $xoopsConfig['sitename'],
            'xoops_url'      => XOOPS_URL,
        ],
    );

    if (file_exists($themePath . 'theme_autorun.php')) {
        include_once($themePath . 'theme_autorun.php');
    }

    $headItems = [];
    $headItems[] = '<script type="text/javascript" src="' . XOOPS_URL . '/include/xoops.js"></script>';
    $headItems[] = '<script defer src="' . XOOPS_URL . '/include/password-toggle.js?v=' . (int) filemtime(XOOPS_ROOT_PATH . '/include/password-toggle.js')
        . '" data-show="' . htmlspecialchars(defined('_SHOW_PASSWORD') ? _SHOW_PASSWORD : 'Show password', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . '" data-hide="' . htmlspecialchars(defined('_HIDE_PASSWORD') ? _HIDE_PASSWORD : 'Hide password', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></script>';
    $headItems[] = '<link rel="stylesheet" type="text/css" media="all" href="' . XOOPS_URL . '/xoops.css">';
    $headItems[] = '<link rel="stylesheet" type="text/css" media="all"  as="font" crossorigin="anonymous" href="' . XOOPS_URL . '/media/font-awesome6/css/fontawesome.min.css">';
    $headItems[] = '<link rel="stylesheet" type="text/css" media="all"  as="font" crossorigin="anonymous" href="' . XOOPS_URL . '/media/font-awesome6/css/solid.min.css">';
    $headItems[] = '<link rel="stylesheet" type="text/css" media="all"  as="font" crossorigin="anonymous" href="' . XOOPS_URL . '/media/font-awesome6/css/brands.min.css">';
    $headItems[] = '<link rel="stylesheet" type="text/css" media="all"  as="font" crossorigin="anonymous" href="' . XOOPS_URL . '/media/font-awesome6/css/v4-shims.min.css">';
    $languageFile = 'language/' . $GLOBALS['xoopsConfig']['language'] . '/style.css';
    if (file_exists($GLOBALS['xoops']->path($languageFile))) {
        $headItems[] = '<link rel="stylesheet" type="text/css" media="all" href="' . $GLOBALS['xoops']->url($languageFile) . '">';
    }
    $themecss = xoops_getcss($xoopsConfig['theme_set']);
    if ($themecss !== '') {
        $headItems[] = '<link rel="stylesheet" type="text/css" media="all" href="' . $themecss . '">';
    }
    $headTpl->assign('headItems', $headItems);

    if (!headers_sent()) {
        header('Content-Type:text/html; charset=' . _CHARSET);
        header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
        header('Cache-Control: no-store, no-cache, max-age=1, s-maxage=1, must-revalidate, post-check=0, pre-check=0');
        header('Pragma: no-cache');
    }

    $output = $headTpl->fetch('db:system_popup_header.tpl');
    echo $output;
}

/**
 * xoops_footer
 *
 * @return void
 */
function xoops_footer()
{
    global $xoopsConfig;

    $themeSet = $xoopsConfig['theme_set'];
    $themePath = XOOPS_THEME_URL . '/' . $themeSet . '/';
    include_once XOOPS_ROOT_PATH . '/class/template.php';
    $footTpl = new \XoopsTpl();
    $footTpl->assign(
        [
            'themePath'      => $themePath,
            'xoops_langcode' => _LANGCODE,
            'xoops_charset'  => _CHARSET,
            'xoops_sitename' => $xoopsConfig['sitename'],
            'xoops_url'      => XOOPS_URL,
        ],
    );
    $output = $footTpl->fetch('db:system_popup_footer.tpl');
    echo $output;
    ob_end_flush();
}

/**
 * xoops_error
 *
 * @param mixed  $msg
 * @param string $title
 * @return void
 */
function xoops_error($msg, $title = '')
{
    echo '<div class="errorMsg">';
    if ($title != '') {
        echo '<strong>' . $title . '</strong><br><br>';
    }
    if (is_object($msg)) {
        $msg = (array) $msg;
    }
    if (is_array($msg)) {
        foreach ($msg as $key => $value) {
            if (is_numeric($key)) {
                $key = '';
            }
            xoops_error($value, $key);
        }
    } else {
        echo "<div>{$msg}</div>";
    }
    echo '</div>';
}

/**
 * xoops_warning
 *
 * @param mixed  $msg
 * @param string $title
 * @return void
 */
function xoops_warning($msg, $title = '')
{
    echo '<div class="warningMsg">';
    if ($title != '') {
        echo '<strong>' . $title . '</strong><br><br>';
    }
    if (is_object($msg)) {
        $msg = (array) $msg;
    }
    if (is_array($msg)) {
        foreach ($msg as $key => $value) {
            if (is_numeric($key)) {
                $key = '';
            }
            xoops_warning($value, $key);
        }
    } else {
        echo "<div>{$msg}</div>";
    }
    echo '</div>';
}

/**
 * xoops_result
 *
 * @param mixed  $msg
 * @param string $title
 * @return void
 */
function xoops_result($msg, $title = '')
{
    echo '<div class="resultMsg">';
    if ($title != '') {
        echo '<strong>' . $title . '</strong><br><br>';
    }
    if (is_object($msg)) {
        $msg = (array) $msg;
    }
    if (is_array($msg)) {
        foreach ($msg as $key => $value) {
            if (is_numeric($key)) {
                $key = '';
            }
            xoops_result($value, $key);
        }
    } else {
        echo "<div>{$msg}</div>";
    }
    echo '</div>';
}

/**
 * xoops_confirm()
 *
 * $msg is output as HTML; callers must escape any untrusted text in it.
 * Field names, values and radio captions in $hiddens are escaped here
 * (see xoops_confirm_fields()), and so is the submit label (see
 * xoops_confirm_submit_label()).
 *
 * Template contract (system_confirm.tpl and theme copies): <{$hiddens}>
 * is ready-made HTML, and <{$submit}> and <{$action}> arrive escaped for an
 * HTML attribute. Print them unmodified; an |escape modifier would encode
 * them a second time.
 *
 * @param array  $hiddens  field name => scalar (hidden input) or caption => value array (radio group)
 * @param mixed  $action
 * @param mixed  $msg
 * @param string $submit
 * @param mixed  $addtoken
 * @return void
 */
function xoops_confirm($hiddens, $action, $msg, $submit = '', $addtoken = true)
{
    if (!isset($GLOBALS['xoTheme']) || !is_object($GLOBALS['xoTheme'])) {
        include_once $GLOBALS['xoops']->path('/class/theme.php');
        $GLOBALS['xoTheme'] = new \xos_opal_Theme();
    }
    require_once $GLOBALS['xoops']->path('/class/template.php');
    require_once __DIR__ . '/html_safety.php';
    $tempHiddens = xoops_confirm_fields((array) $hiddens);
    $confirmTpl = new \XoopsTpl();
    $confirmTpl->assign('msg', $msg);
    $confirmTpl->assign('action', htmlspecialchars($action, ENT_QUOTES | ENT_HTML5));
    $confirmTpl->assign('hiddens', $tempHiddens);
    $confirmTpl->assign('addtoken', $addtoken);
    if ($addtoken != false) {
        $confirmTpl->assign('token', $GLOBALS['xoopsSecurity']->getTokenHTML());
    }
    // Escaped once for both outputs: the template and the fallback put the
    // label into value="" and title="" attributes.
    $submit = xoops_confirm_submit_label($submit, _SUBMIT);
    $confirmTpl->assign('submit', $submit);
    $html = $confirmTpl->fetch('db:system_confirm.tpl');
    if (!empty($html)) {
        echo $html;
    } else {
        echo '<div class="confirmMsg">' . $msg . '<br>
			  <form method="post" action="' . htmlspecialchars($action, ENT_QUOTES | ENT_HTML5) . '">';
        echo $tempHiddens;
        if ($addtoken != false) {
            echo $GLOBALS['xoopsSecurity']->getTokenHTML();
        }
        // TODO - these buttons should go through formRenderer
        echo '<input type="submit" class="btn btn-default btn-secondary" name="confirm_submit" value="' . $submit . '" title="' . $submit . '"/>
			  <input type="button" class="btn btn-default btn-secondary" name="confirm_back" value="' . _CANCEL . '" onclick="history.go(-1);" title="' . _CANCEL . '" />
			  </form>
			  </div>';
    }
}

/**
 * xoops_getUserTimestamp()
 *
 * @param mixed  $time
 * @param string $timeoffset
 * @return int
 */
function xoops_getUserTimestamp($time, $timeoffset = '')
{
    global $xoopsConfig, $xoopsUser;
    if ($timeoffset == '') {
        if ($xoopsUser) {
            $timeoffset = $xoopsUser->getVar('timezone_offset');
        } else {
            $timeoffset = $xoopsConfig['default_TZ'];
        }
    }
    $usertimestamp = (int) $time + ((float) $timeoffset - $xoopsConfig['server_TZ']) * 3600;

    return (int) $usertimestamp;
}

/**
 * Function to display formatted times in user timezone
 * @param        $time
 * @param string $format
 * @param string $timeoffset
 * @return string
 */
function formatTimestamp($time, $format = 'l', $timeoffset = '')
{
    xoops_load('XoopsLocal');

    return XoopsLocal::formatTimestamp($time, $format, $timeoffset);
}

/**
 * Function to calculate server timestamp from user-entered time (timestamp)
 * @param int     $timestamp
 * @param float|null $userTZ
 * @return int
 */
function userTimeToServerTime($timestamp, $userTZ = null)

{
    global $xoopsConfig;
    if (!isset($userTZ)) {
        $userTZ = (float) $xoopsConfig['default_TZ'];
    }
    $serverTZ = (float)$xoopsConfig['server_TZ'];
    $timestamp -= (int)(($userTZ - $serverTZ) * 3600);

    return $timestamp;
}

/**
 * xoops_makepass()
 *
 * @return string
 */
function xoops_makepass()
{
    $makepass  = '';
    $syllables = [
        'er',
        'in',
        'tia',
        'wol',
        'fe',
        'pre',
        'vet',
        'jo',
        'nes',
        'al',
        'len',
        'son',
        'cha',
        'ir',
        'ler',
        'bo',
        'ok',
        'tio',
        'nar',
        'sim',
        'ple',
        'bla',
        'ten',
        'toe',
        'cho',
        'co',
        'lat',
        'spe',
        'ak',
        'er',
        'po',
        'co',
        'lor',
        'pen',
        'cil',
        'li',
        'ght',
        'wh',
        'at',
        'the',
        'he',
        'ck',
        'is',
        'mam',
        'bo',
        'no',
        'fi',
        've',
        'any',
        'way',
        'pol',
        'iti',
        'cs',
        'ra',
        'dio',
        'sou',
        'rce',
        'sea',
        'rch',
        'pa',
        'per',
        'com',
        'bo',
        'sp',
        'eak',
        'st',
        'fi',
        'rst',
        'gr',
        'oup',
        'boy',
        'ea',
        'gle',
        'tr',
        'ail',
        'bi',
        'ble',
        'brb',
        'pri',
        'dee',
        'kay',
        'en',
        'be',
        'se',
    ];
    // Use a CSPRNG: generated passwords must not be predictable (SECURITY.md M-3).
    $syllableCount = count($syllables);
    for ($count = 1; $count <= 4; ++$count) {
        if (random_int(0, 9) === 1) {
            $makepass .= sprintf('%0.0f', random_int(1, 50));
        } else {
            $makepass .= sprintf('%s', $syllables[random_int(0, $syllableCount - 1)]);
        }
    }

    return $makepass;
}

/**
 * checkEmail()
 *
 * @param mixed $email
 * @param mixed $antispam
 * @return bool|mixed
 */
function checkEmail($email, $antispam = false)
{
    if (!$email || !preg_match('/^[^@]{1,64}@[^@]{1,255}$/', $email)) {
        return false;
    }
    $email_array      = explode('@', $email);
    $local_array      = explode('.', $email_array[0]);
    $local_arrayCount = count($local_array);
    for ($i = 0; $i < $local_arrayCount; ++$i) {
        if (!preg_match("/^(([A-Za-z0-9!#$%&'*+\/\=?^_`{|}~-][A-Za-z0-9!#$%&'*+\/\=?^_`{|}~\.-]{0,63})|(\"[^(\\|\")]{0,62}\"))$/", $local_array[$i])) {
            return false;
        }
    }
    if (!preg_match('/^\[?[0-9\.]+\]?$/', $email_array[1])) {
        $domain_array = explode('.', $email_array[1]);
        if (count($domain_array) < 2) {
            return false; // Not enough parts to domain
        }
        for ($i = 0, $iMax = count($domain_array); $i < $iMax; ++$i) {
            if (!preg_match('/^(([A-Za-z0-9][A-Za-z0-9-]{0,61}[A-Za-z0-9])|([A-Za-z0-9]+))$/', $domain_array[$i])) {
                return false;
            }
        }
    }
    if ($antispam) {
        $email = str_replace('@', ' at ', $email);
        $email = str_replace('.', ' dot ', $email);
    }

    return $email;
}

/**
 * formatURL()
 *
 * @param string $url    URL to format
 * @param bool   $secure When true, use https:// instead of http:// as the default scheme
 * @return string
 */
function formatURL($url, $secure = false)
{
    $url = trim($url);
    if ($url != '') {
        if ((!preg_match('/^http[s]*:\/\//i', $url)) && (!preg_match('/^ftp*:\/\//i', $url)) && (!preg_match('/^ed2k*:\/\//i', $url))) {
            $url = ($secure ? 'https://' : 'http://') . $url;
        }
    }

    return $url;
}

/**
 * Function to get banner html tags for use in templates
 */
function xoops_getbanner()
{
    global $xoopsConfig;

    $db      = XoopsDatabaseFactory::getDatabaseConnection();
    $sql = 'SELECT COUNT(*) FROM ' . $db->prefix('banner');
    $result = $db->query($sql);
    if (!$db->isResultSet($result)) {
        throw new \RuntimeException(
            \sprintf(_DB_QUERY_ERROR, $sql) . $db->error(),
            E_USER_ERROR,
        );
    }
    [$numrows] = ($db->fetchRow($result) ?: null);
    if ($numrows > 1) {
        --$numrows;
        $bannum = mt_rand(0, $numrows);
    } else {
        $bannum = 0;
    }
    if ($numrows > 0) {
        $sql = 'SELECT * FROM ' . $db->prefix('banner');
        $result = $db->query($sql, 1, $bannum);
        if (!$db->isResultSet($result)) {
            throw new \RuntimeException(
                \sprintf(_DB_QUERY_ERROR, $sql) . $db->error(),
                E_USER_ERROR,
            );
        }
        [$bid, $cid, $imptotal, $impmade, $clicks, $imageurl, $clickurl, $date, $htmlbanner, $htmlcode] = ($db->fetchRow($result) ?: null);
        if ($xoopsConfig['my_ip'] == xoops_getenv('REMOTE_ADDR')) {
            // EMPTY
        } else {
            ++$impmade;
            $sql = sprintf('UPDATE %s SET impmade = %u WHERE bid = %u', $db->prefix('banner'), $impmade, $bid);
            $db->exec($sql);
            /**
             * Check if this impression is the last one
             */
            if ($imptotal > 0 && $impmade >= $imptotal) {
                $newid = $db->genId($db->prefix('bannerfinish') . '_bid_seq');
                $sql   = sprintf('INSERT INTO %s (bid, cid, impressions, clicks, datestart, dateend) VALUES (%u, %u, %u, %u, %u, %u)', $db->prefix('bannerfinish'), $newid, $cid, $impmade, $clicks, $date, time());
                $db->exec($sql);
                $db->exec(sprintf('DELETE FROM %s WHERE bid = %u', $db->prefix('banner'), $bid));
            }
        }
        /**
         * Print the banner
         */
        $bannerobject = '';
        // Escape the stored URL/click values before they land in HTML
        // attributes. The WEBURL input filter permits spaces, so an unquoted
        // attribute could otherwise carry an event handler; quote and escape
        // every interpolated attribute (the htmlcode branch stays raw by
        // design — it is admin-authored ad markup).
        $safeImageUrl = htmlspecialchars((string) $imageurl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeClickUrl = htmlspecialchars((string) $clickurl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($htmlbanner) {
            if ($htmlcode) {
                $bannerobject = $htmlcode;
            } else {
                $bannerobject = $bannerobject . '<div id="xo-bannerfix">';
                // $bannerobject = $bannerobject . '<div id="xo-fixbanner">';
                $bannerobject = $bannerobject . ' <iframe src="' . $safeImageUrl . '" border="0" scrolling="no" allowtransparency="true" width="480px" height="60px" style="border:0" title="' . $safeClickUrl . '"> </iframe>';
                $bannerobject .= '</div>';
                // $bannerobject .= '</div>';
            }
        } else {
            $bannerobject = '<div id="xo-bannerfix">';
            if (false !== stripos($imageurl, '.swf')) {
                $bannerobject = $bannerobject . '<div id ="xo-fixbanner">' . '<a href="' . XOOPS_URL . '/banners.php?op=click&amp;bid=' . $bid . '" rel="external" title="' . $safeClickUrl . '"></a></div>' . '<object type="application/x-shockwave-flash" width="468" height="60" data="' . $safeImageUrl . '" style="z-index:100;">' . '<param name="movie" value="' . $safeImageUrl . '" />' . '<param name="wmode" value="opaque" />' . '</object>';
            } else {
                $bannerobject = $bannerobject . '<a href="' . XOOPS_URL . '/banners.php?op=click&amp;bid=' . $bid . '" rel="external" title="' . $safeClickUrl . '"><img src="' . $safeImageUrl . '" alt="' . $safeClickUrl . '" /></a>';
            }

            $bannerobject .= '</div>';
        }

        return $bannerobject;
    }
    return null;
}

/**
 * Function to redirect a user to certain pages
 * @param        $url
 * @param int    $time
 * @param string $message
 * @param bool   $addredirect
 * @param bool   $allowExternalLink
 */
function redirect_header($url, $time = 3, $message = '', $addredirect = true, $allowExternalLink = false)
{
    global $xoopsConfig, $xoopsLogger, $xoopsUserIsAdmin;

    // Check the target before any preload sees it: the System preload sends the
    // Location header itself and exits when redirect_message_ajax is on.
    if (preg_match('/[\x00-\x1F\x7F]|about:|script:/i', $url)) {
        if (!preg_match('/^\b(java)?script:([\s]*)history\.go\(-\d*\)([\s]*[;]*[\s]*)$/si', $url)) {
            $url = XOOPS_URL;
        }
    }
    if (!$allowExternalLink) {
        require_once __DIR__ . '/file_safety.php';
        $decoded = html_entity_decode((string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Validate any scheme-bearing (http:, data:, mailto:, ...) or
        // root-relative target against XOOPS_URL (full scheme/host/port match,
        // not a prefix). The probe mirrors browser parsing: "\" reads as "/"
        // and TAB/LF/CR are dropped, so "/\host" and "/<TAB>/host" are
        // recognised as scheme-relative. Bare relative paths carry no scheme
        // and are left untouched, matching the previous behaviour.
        $probe = ltrim(str_replace('\\', '/', (string) preg_replace('/[\t\n\r]+/', '', $decoded)));
        if ((null !== parse_url($probe, PHP_URL_SCHEME) || str_starts_with($probe, '/'))
            && !xoops_isLocalUrl($url)) {
            $url = XOOPS_URL;
        }
    }

    $xoopsPreload = XoopsPreload::getInstance();
    $xoopsPreload->triggerEvent('core.include.functions.redirectheader.start', [$url, $time, $message, $addredirect, $allowExternalLink]);
    // under normal circumstance this event will exit, so listen for the .start above
    $xoopsPreload->triggerEvent('core.include.functions.redirectheader', [$url, $time, $message, $addredirect, $allowExternalLink]);

    if (defined('XOOPS_CPFUNC_LOADED')) {
        $theme = 'default';
    } else {
        $theme = $xoopsConfig['theme_set'];
    }

    require_once XOOPS_ROOT_PATH . '/class/template.php';
    require_once XOOPS_ROOT_PATH . '/class/theme.php';
    $xoopsThemeFactory                = null;
    $xoopsThemeFactory                = new xos_opal_ThemeFactory();
    $xoopsThemeFactory->allowedThemes = $xoopsConfig['theme_set_allowed'];
    $xoopsThemeFactory->defaultTheme  = $theme;
    // Name the folder: the factory would otherwise prefer the visitor's
    // session theme over defaultTheme, while the template variables below
    // are built for $theme.
    $xoTheme                          = $xoopsThemeFactory->createInstance(
        [
            'folderName'   => $theme,
            'plugins'      => [],
            'renderBanner' => false,
        ],
    );
    $xoopsTpl                         = $xoTheme->template;
    $xoopsTpl->assign(
        [
            'xoops_theme'      => $theme,
            'xoops_imageurl'   => XOOPS_THEME_URL . '/' . $theme . '/',
            'xoops_themecss'   => xoops_getcss($theme),
            'xoops_requesturi' => htmlspecialchars($_SERVER['REQUEST_URI'], ENT_QUOTES | ENT_HTML5),
            'xoops_sitename'   => htmlspecialchars($xoopsConfig['sitename'], ENT_QUOTES | ENT_HTML5),
            'xoops_slogan'     => htmlspecialchars($xoopsConfig['slogan'], ENT_QUOTES | ENT_HTML5),
            'xoops_dirname'    => isset($xoopsModule) && is_object($xoopsModule) ? $xoopsModule->getVar('dirname') : 'system',
            'xoops_pagetitle'  => isset($xoopsModule) && is_object($xoopsModule) ? $xoopsModule->getVar('name') : htmlspecialchars($xoopsConfig['slogan'], ENT_QUOTES | ENT_HTML5),
        ],
    );
    if ($xoopsConfig['debug_mode'] == 2 && $xoopsUserIsAdmin) {
        $xoopsTpl->assign('time', 300);
        $xoopsTpl->assign('xoops_logdump', $xoopsLogger->dump());
    } else {
        $xoopsTpl->assign('time', (int) $time);
    }
    if (!empty($_SERVER['REQUEST_URI']) && $addredirect && false !== strpos($url, 'user.php')) {
        // Heal any escaped-ampersand layers the incoming URI already carries, rather than
        // folding them into the next hop's redirect and passing the damage along. See
        // xoops_normalizeUrlSeparators() for how the layers accumulate.
        //
        // Required here rather than relied upon: the include above runs only when
        // $allowExternalLink is false, so on the other path the helper would be missing
        // and the normalisation would silently not happen.
        require_once __DIR__ . '/file_safety.php';
        $requestUri = xoops_normalizeUrlSeparators($_SERVER['REQUEST_URI']);

        if (false === strpos($url, '?')) {
            $url .= '?xoops_redirect=' . urlencode($requestUri);
        } else {
            // A plain "&" separator. This wrote the HTML entity "&amp;" straight into the
            // query string, which names the parameter "amp;xoops_redirect" as far as any
            // parser is concerned, and seeded the layering described above. Escaping for
            // HTML belongs at output, not in the value.
            $url .= '&xoops_redirect=' . urlencode($requestUri);
        }
    }
//    if (defined('SID') && SID && (!isset($_COOKIE[session_name()]) || ($xoopsConfig['use_mysession'] && $xoopsConfig['session_name'] != '' && !isset($_COOKIE[$xoopsConfig['session_name']])))) {
//        if (false === strpos($url, '?')) {
//            $url .= '?' . SID;
//        } else {
//            $url .= '&amp;' . SID;
//        }
//    }
    $url = preg_replace('/&amp;/i', '&', htmlspecialchars($url, ENT_QUOTES | ENT_HTML5));
    $xoopsTpl->assign('url', $url);
    $message = trim($message) != '' ? $message : _TAKINGBACK;
    $xoopsTpl->assign('message', $message);
    $xoopsTpl->assign('lang_ifnotreload', sprintf(_IFNOTRELOAD, $url));

    $xoopsTpl->display('db:system_redirect.tpl');
    exit();
}

/**
 * xoops_getenv()
 *
 * @param mixed $key
 * @return string
 */
function xoops_getenv($key)
{
    $ret = '';
    if (array_key_exists($key, $_SERVER) && isset($_SERVER[$key])) {
        $ret = $_SERVER[$key];

        return $ret;
    }
    if (array_key_exists($key, $_ENV) && isset($_ENV[$key])) {
        $ret = $_ENV[$key];

        return $ret;
    }

    return $ret;
}

/**
 * Function to get css file for a certain themeset
 * @param string $theme
 * @return string
 */
function xoops_getcss($theme = '')
{
    // Defence in depth — the boundary normalise in common.php already
    // resolves $xoopsConfig['theme_set'], but $theme is a public
    // parameter and may be passed raw by future callers.
    // xoops_validateThemeValue() handles the scalar gate + validate so
    // an array / object input never reaches the (string) cast (which
    // would emit a conversion warning on PHP 8.x AND let "Array" pass
    // the path-safety check).
    $theme = xoops_validateThemeValue($theme);
    if ($theme === '') {
        $theme = xoops_resolveThemeConfig($GLOBALS['xoopsConfig'] ?? [])['theme_set'];
    }
    $uagent  = xoops_getenv('HTTP_USER_AGENT');
    $str_css = 'styleNN.css';
    if (false !== stripos($uagent, 'mac')) {
        $str_css = 'styleMAC.css';
    } elseif (preg_match('/MSIE (\d\.\d{1,2})/i', $uagent)) {
        $str_css = 'style.css';
    }
    if (is_dir(XOOPS_THEME_PATH . '/' . $theme)) {
        if (file_exists(XOOPS_THEME_PATH . '/' . $theme . '/' . $str_css)) {
            return XOOPS_THEME_URL . '/' . $theme . '/' . $str_css;
        } elseif (file_exists(XOOPS_THEME_PATH . '/' . $theme . '/style.css')) {
            return XOOPS_THEME_URL . '/' . $theme . '/style.css';
        }
    }
    if (is_dir(XOOPS_THEME_PATH . '/' . $theme . '/css')) {
        if (file_exists(XOOPS_THEME_PATH . '/' . $theme . '/css/' . $str_css)) {
            return XOOPS_THEME_URL . '/' . $theme . '/css/' . $str_css;
        } elseif (file_exists(XOOPS_THEME_PATH . '/' . $theme . '/css/style.css')) {
            return XOOPS_THEME_URL . '/' . $theme . '/css/style.css';
        }
    }

    return '';
}

/**
 * xoops_getMailer()
 *
 * @return \XoopsMailer|\XoopsMailerLocal
 */
function xoops_getMailer()
{
    global $xoopsConfig;
    include_once XOOPS_ROOT_PATH . '/class/xoopsmailer.php';
    if (file_exists($file = XOOPS_ROOT_PATH . '/language/' . $xoopsConfig['language'] . '/xoopsmailerlocal.php')) {
        include_once $file;
    } elseif (file_exists($file = XOOPS_ROOT_PATH . '/language/english/xoopsmailerlocal.php')) {
        include_once $file;
    }

    // A new mailer per call: a shared instance carried the previous message's
    // recipients, tags, template and HTML mode into the next one.
    return class_exists('XoopsMailerLocal') ? new XoopsMailerLocal() : new XoopsMailer();
}

/**
 * xoops_getrank()
 *
 * Resolves a user's rank, either the one explicitly assigned to them or the special
 * rank matching their post count. Always returns the full shape: when no row matches,
 * the title and image are empty strings rather than the array being absent.
 *
 * @param  integer $rank_id
 * @param  mixed   $posts
 * @return array{title: string, image: string, id: int}
 */
function xoops_getrank($rank_id = 0, $posts = 0)
{
    $db      = XoopsDatabaseFactory::getDatabaseConnection();
    $myts    = \MyTextSanitizer::getInstance();
    $rank_id = (int) $rank_id;
    $posts   = (int) $posts;
    if ($rank_id != 0) {
        $sql = 'SELECT rank_title AS title, rank_image AS image FROM ' . $db->prefix('ranks') . ' WHERE rank_id = ' . $rank_id;
    } else {
        $sql = 'SELECT rank_title AS title, rank_image AS image FROM ' . $db->prefix('ranks') . ' WHERE rank_min <= ' . $posts . ' AND rank_max >= ' . $posts . ' AND rank_special = 0';
    }
    $result = $db->query($sql);
    if (!$db->isResultSet($result)) {
        throw new \RuntimeException(
            \sprintf(_DB_QUERY_ERROR, $sql) . $db->error(),
            E_USER_ERROR,
        );
    }
    $rank = $db->fetchArray($result);

    // No row matches when the user's rank_id no longer exists, or when their post count
    // falls outside every non-special rank range (a gap between rank_min/rank_max, or no
    // ranks defined at all). fetchArray() then returns false, and this went straight on to
    // $rank['title'] — "Trying to access array offset on false" — passing the resulting
    // null into htmlSpecialChars(), which is a TypeError and therefore fatal on PHP 8.
    // That killed every page rendering such a user; on xoops.org it took down newbb topic
    // pages through XoopsUser::rank().
    if (!is_array($rank)) {
        $rank = ['title' => '', 'image' => ''];
    }

    $rank['title'] = $myts->htmlSpecialChars((string) ($rank['title'] ?? ''));
    $rank['image'] = (string) ($rank['image'] ?? '');
    $rank['id']    = $rank_id;

    return $rank;
}

/**
 * Returns the portion of string specified by the start and length parameters. If $trimmarker is supplied, it is appended to the return string. This function works fine with multibyte characters if mb_* functions exist on the server.
 *
 * @param string $str
 * @param int    $start
 * @param int    $length
 * @param string $trimmarker
 * @return string
 */
function xoops_substr($str, $start, $length, $trimmarker = '...')
{
    xoops_load('XoopsLocal');

    return XoopsLocal::substr($str, $start, $length, $trimmarker);
}

// RMV-NOTIFY
// ################ Notification Helper Functions ##################
// We want to be able to delete by module, by user, or by item.
// How do we specify this??
/**
 * @param $module_id
 *
 * @return mixed
 */
function xoops_notification_deletebymodule($module_id)
{
    $notification_handler = xoops_getHandler('notification');

    return $notification_handler->unsubscribeByModule($module_id);
}

/**
 * xoops_notification_deletebyuser()
 *
 * @param mixed $user_id
 * @return
 */
function xoops_notification_deletebyuser($user_id)
{
    $notification_handler = xoops_getHandler('notification');

    return $notification_handler->unsubscribeByUser($user_id);
}

/**
 * xoops_notification_deletebyitem()
 *
 * @param mixed $module_id
 * @param mixed $category
 * @param mixed $item_id
 * @return
 */
function xoops_notification_deletebyitem($module_id, $category, $item_id)
{
    $notification_handler = xoops_getHandler('notification');

    return $notification_handler->unsubscribeByItem($module_id, $category, $item_id);
}

/**
 * xoops_comment_count()
 *
 * @param mixed $module_id
 * @param mixed $item_id
 * @return
 */
function xoops_comment_count($module_id, $item_id = null)
{
    /** @var \XoopsCommentHandler $comment_handler */
    $comment_handler = xoops_getHandler('comment');
    $criteria        = new CriteriaCompo(new Criteria('com_modid', (int) $module_id));
    if (isset($item_id)) {
        $criteria->add(new Criteria('com_itemid', (int) $item_id));
    }

    return $comment_handler->getCount($criteria);
}

/**
 * xoops_comment_delete()
 *
 * @param mixed $module_id
 * @param mixed $item_id
 * @return bool
 */
function xoops_comment_delete($module_id, $item_id)
{
    if ((int) $module_id > 0 && (int) $item_id > 0) {
        /** @var \XoopsCommentHandler $comment_handler */
        $comment_handler = xoops_getHandler('comment');
        $comments        = $comment_handler->getByItemId($module_id, $item_id);
        if (is_array($comments)) {
            $count       = count($comments);
            $deleted_num = [];
            for ($i = 0; $i < $count; ++$i) {
                if (false !== $comment_handler->delete($comments[$i])) {
                    // store poster ID and deleted post number into array for later use
                    $poster_id = $comments[$i]->getVar('com_uid');
                    if ($poster_id != 0) {
                        $deleted_num[$poster_id] = !isset($deleted_num[$poster_id]) ? 1 : ($deleted_num[$poster_id] + 1);
                    }
                }
            }
            /** @var XoopsMemberHandler $member_handler */
            $member_handler = xoops_getHandler('member');
            foreach ($deleted_num as $user_id => $post_num) {
                // update user posts
                $com_poster = $member_handler->getUser($user_id);
                if (is_object($com_poster)) {
                    $member_handler->updateUserByField($com_poster, 'posts', $com_poster->getVar('posts') - $post_num);
                }
            }

            return true;
        }
    }

    return false;
}

/**
 * xoops_groupperm_deletebymoditem()
 *
 * Group Permission Helper Functions
 *
 * @param mixed $module_id
 * @param mixed $perm_name
 * @param mixed $item_id
 * @return bool
 */
function xoops_groupperm_deletebymoditem($module_id, $perm_name, $item_id = null)
{
    // do not allow system permissions to be deleted
    if ((int) $module_id <= 1) {
        return false;
    }
    /** @var  XoopsGroupPermHandler $gperm_handler */
    $gperm_handler = xoops_getHandler('groupperm');

    return $gperm_handler->deleteByModule($module_id, $perm_name, $item_id);
}

/**
 * xoops_utf8_encode()
 *
 * @param mixed $text
 * @return string
 */
function xoops_utf8_encode($text)
{
    xoops_load('XoopsLocal');

    return XoopsLocal::utf8_encode($text);
}

/**
 * xoops_utf8_decode()
 *
 * @param mixed $text
 * @return string
 */
function xoops_utf8_decode($text)
{
    xoops_load('XoopsLocal');

    return XoopsLocal::utf8_decode($text);
}

/**
 * xoops_convert_encoding()
 *
 * @param mixed $text
 * @return string
 */
function xoops_convert_encoding($text)
{
    return xoops_utf8_encode($text);
}

/**
 * xoops_trim()
 *
 * @param mixed $text
 * @return string
 */
function xoops_trim($text)
{
    xoops_load('XoopsLocal');

    return XoopsLocal::trim($text);
}

/**
 * YOU SHOULD NOT USE THIS METHOD, IT WILL BE REMOVED
 */
/**
 * xoops_getOption()
 *
 * @param mixed $option
 * @internal param string $type
 * @deprecated
 * @return string
 */
function xoops_getOption($option)
{
    $ret = $GLOBALS['xoopsOption'][$option] ?? '';

    return $ret;
}

/**
 * YOU SHOULD NOT USE THIS METHOD, IT WILL BE REMOVED
 */
/**
 * xoops_getConfigOption()
 *
 * @param mixed  $option
 * @param array|string $type
 * @internal param string $dirname
 * @deprecated
 * @return bool
 */
function xoops_getConfigOption($option, $type = 'XOOPS_CONF')
{
    static $coreOptions = [];

    if (is_array($coreOptions) && array_key_exists($option, $coreOptions)) {
        return $coreOptions[$option];
    }
    $ret            = false;
    /** @var XoopsConfigHandler $config_handler */
    $config_handler = xoops_getHandler('config');
    $configs        = $config_handler->getConfigsByCat(is_array($type) ? $type : constant($type));
    if ($configs) {
        if (isset($configs[$option])) {
            $ret = $configs[$option];
        }
    }
    $coreOptions[$option] = $ret;

    return $ret;
}

/**
 * YOU SHOULD NOT USE THIS METHOD, IT WILL BE REMOVED
 */
/**
 * xoops_setConfigOption()
 *
 * @param mixed $option
 * @param mixed  $new
 * @return void
@deprecated
 */
function xoops_setConfigOption($option, $new = null)
{
    if (isset($GLOBALS['xoopsConfig'][$option]) && null !== $new) {
        $GLOBALS['xoopsConfig'][$option] = $new;
    }
}

/**
 * YOU SHOULD NOT USE THIS METHOD, IT WILL BE REMOVED
 */
/**
 * xoops_getModuleOption
 *
 * Method for module developers getting a module config item. This could be from any module requested.
 *
 * @param mixed  $option
 * @param string $dirname
 * @return mixed
 * @deprecated
 */
function xoops_getModuleOption($option, $dirname = '')
{
    static $modOptions = [];
    if (is_array($modOptions) && isset($modOptions[$dirname][$option])) {
        return $modOptions[$dirname][$option];
    }

    $ret            = false;
    /** @var XoopsModuleHandler $module_handler */
    $module_handler = xoops_getHandler('module');
    $module         = $module_handler->getByDirname($dirname);
    /** @var XoopsConfigHandler $config_handler */
    $config_handler = xoops_getHandler('config');
    if (is_object($module)) {
        $moduleConfig = $config_handler->getConfigsByCat(0, $module->getVar('mid'));
        if (isset($moduleConfig[$option])) {
            $ret = $moduleConfig[$option];
        }
    }
    $modOptions[$dirname][$option] = $ret;

    return $ret;
}

/**
 * Determine the base domain name for a URL. The primary use for this is to set the domain
 * used for cookies to represent any subdomains.
 *
 * The registrable domain is determined using the public suffix list. If the domain is not
 * registrable, an empty string is returned. This empty string can be used in setcookie()
 * as the domain, which restricts cookie to just the current host.
 *
 * @param string $url URL or hostname to process
 *
 * @return string the registrable domain or an empty string
 */
function xoops_getBaseDomain($url)
{
    $parts = parse_url($url);
    $host = '';
    if (!empty($parts['host'])) {
        $host = $parts['host'];
        if (strtolower($host) === 'localhost') {
            return 'localhost';
        }
        // bail if this is an IPv4 address (IPv6 will fail later)
        if (false !== filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return '';
        }
        $regdom = new \Xoops\RegDom\RegisteredDomain();
        $host = $regdom->getRegisteredDomain($host);
    }
    return $host ?? '';
}

/**
 * YOU SHOULD NOT USE THIS METHOD, IT WILL BE REMOVED
 */
/**
 * Function to get the domain from a URL.
 *
 * @param string $url the URL to be stripped.
 * @return string
 * @deprecated
 */
function xoops_getUrlDomain($url)
{
    $domain = '';
    $_URL   = parse_url($url);

    if (!empty($_URL) && !empty($_URL['host'])) {
        $domain = $_URL['host'];
    }

    return $domain;
}

/**
 * Check that the variable passed as $name is set, and if not, set with the specified $default.
 *
 * Note that $name is passed by reference, so it will be established in the caller's context
 * if not already set. The value of $name is returned for convenience as well.
 *
 * @param mixed $name    Passed by reference variable. Will be created if is not set.
 * @param mixed $default The default to use if $name is not set
 *
 * @return mixed the value in $name
 */
function makeSet(&$name, $default)
{
    if (!isset($name)) {
        $name = $default;
    }
    return $name;
}

include_once __DIR__ . '/functions.encoding.php';
include_once __DIR__ . '/functions.legacy.php';
