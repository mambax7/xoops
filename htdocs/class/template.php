<?php
/**
 * XOOPS template engine class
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
 * @author              Kazumi Ono <onokazu@xoops.org>
 * @author              Skalpa Keo <skalpa@xoops.org>
 * @author              Taiwen Jiang <phppp@users.sourceforge.net>
 * @package             kernel
 * @subpackage          core
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

xoops_loadLanguage('global');
require_once __DIR__ . '/smarty5/XoopsLegacyCompilerExtension.php';
require_once __DIR__ . '/smarty5/XoopsPhpFunctionsExtension.php';

// Smarty 5 moved its classes into a namespace. Modules written for Smarty 3 and 4 use the old names in type
// declarations and checks with instanceof. PHP does not load a class for these, so the names must exist here.
foreach ([
    'Smarty'                   => \Smarty\Smarty::class,
    'Smarty_Internal_Template' => \Smarty\Template::class,
    'SmartyException'          => \Smarty\Exception::class,
] as $xoopsOldSmartyName => $xoopsNewSmartyName) {
    if (!class_exists($xoopsOldSmartyName, false)) {
        class_alias($xoopsNewSmartyName, $xoopsOldSmartyName);
    }
}
unset($xoopsOldSmartyName, $xoopsNewSmartyName);

/**
 * Template engine
 *
 * @package             kernel
 * @subpackage          core
 * @author              Kazumi Ono <onokazu@xoops.org>
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 */
class XoopsTpl extends \Smarty\Smarty
{
    /** @var xos_opal_Theme */
    public $currentTheme;
    /**
     * XoopsTpl constructor.
     */
    public function __construct()
    {
        global $xoopsConfig;

        parent::__construct();

        $this->setLeftDelimiter('<{');
        $this->setRightDelimiter('}>');
        $this->setTemplateDir(XOOPS_THEME_PATH);
        $this->setCacheDir(XOOPS_VAR_PATH . '/caches/smarty_cache');
        $this->setCompileDir(XOOPS_VAR_PATH . '/caches/smarty_compile');
        $this->compile_check   = \Smarty\Smarty::COMPILECHECK_ON; // ($xoopsConfig['theme_fromfile'] == 1);
        // Smarty 5 removed plugin-directory discovery from its supported API.
        // Use the bundled bridge to register each released XOOPS callback and
        // resource explicitly without invoking deprecated addPluginsDir().
        $legacyPluginLoader = new \Smarty\Extension\BCPluginsAdapter($this);
        $legacyPluginLoader->loadPluginsFromDir(XOOPS_ROOT_PATH . '/class/smarty3_plugins/');
        $compilerCallbacks = [];
        foreach ($this->registered_plugins['compiler'] ?? [] as $name => $registration) {
            if (isset($registration[0]) && is_callable($registration[0])) {
                $compilerCallbacks[strtolower((string) $name)] = $registration[0];
            }
        }
        $this->addExtension(new \Xoops\Core\Smarty\XoopsLegacyCompilerExtension($compilerCallbacks));
        $this->registerLowercasePluginAliases();
        // Last, so a plugin or a modifier of Smarty with the same name comes first.
        $this->addExtension(new \Xoops\Core\Smarty\XoopsPhpFunctionsExtension());

        // Register the count function
        $this->registerPlugin('modifier', 'count', 'count');
        // Register the strstr function
        $this->registerPlugin('modifier', 'strstr', 'strstr');
        // Register the trim function
        $this->registerPlugin('modifier', 'trim', 'trim');
        // Assuming $smarty is your Smarty instance
        $this->registerPlugin('modifier', 'file_exists', 'file_exists');
        // Templates of older modules write <{$id|intval}>
        $this->registerPlugin('modifier', 'intval', 'intval');
        // Smarty 4 deprecates unregistered PHP functions used as modifiers.
        $this->registerPlugin('modifier', 'sprintf', 'sprintf');

        // The Smarty console follows the same audience as the debug logger
        // (debugLevel: 2 admins only, 1 members, else everyone); a visitor
        // outside it must not switch it on with ?SMARTY_DEBUG.
        // Level 2 means system administrators, as for the logger: by now
        // $xoopsUserIsAdmin holds the current module's admin right instead.
        $debugLevel = XoopsLogger::debugLevel();
        $viewer     = $GLOBALS['xoopsUser'] ?? null;
        // Short-circuit: isAdmin() can query permissions, needless when off.
        $debugAudience = !empty($xoopsConfig['debug_mode']) && match ($debugLevel) {
            2       => $viewer instanceof \XoopsUser && $viewer->isAdmin(1),
            1       => is_object($viewer),
            default => true,
        };
        if ($xoopsConfig['debug_mode'] && $debugAudience) {
            $this->debugging_ctrl = 'URL';
            // $this->debug_tpl = XOOPS_ROOT_PATH . '/class/smarty/xoops_tpl/debug.tpl';
            if ($xoopsConfig['debug_mode'] == 3) {
                $this->debugging = true;
            }
        }
        $this->setCompileId();

        // Guard language metadata because a partial or third-party pack can omit
        // it. Direction is constrained to the only valid HTML values and falls
        // back to XMF's locale-aware detector when the declaration is absent or
        // invalid.
        $langcode  = \defined('_LANGCODE') ? (string) \_LANGCODE : 'en';
        $charset   = \defined('_CHARSET') ? (string) \_CHARSET : 'UTF-8';
        $direction = \defined('_TEXT_DIRECTION') ? \strtolower(\trim((string) \_TEXT_DIRECTION)) : '';
        $locale    = str_replace('_', '-', $langcode);
        if (\class_exists(\Xmf\I18n\Translation::class)
            && \Xmf\I18n\Translation::isInitialized()) {
            try {
                $context = \Xmf\I18n\Translation::getInstance()->context();
                $locale = $context->bcp47();
                $direction = \Xmf\I18n\Direction::dir($context->tag);
            } catch (\Throwable) {
                // Keep the constant-derived compatibility values.
            }
        }
        if (!\in_array($direction, ['ltr', 'rtl'], true)) {
            $direction = \class_exists(\Xmf\I18n\Direction::class)
                ? \Xmf\I18n\Direction::dir()
                : 'ltr';
        }
        $isRtl   = 'rtl' === $direction;
        $rtlFlag = \defined('_RTL') && (bool) \_RTL === $isRtl ? \_RTL : ($isRtl ? '1' : '0');

        $this->assign(
            [
                'xoops_url'            => XOOPS_URL,
                'xoops_rootpath'       => XOOPS_ROOT_PATH,
                'xoops_langcode'       => $langcode,
                'xoops_locale'         => $locale,
                'xoops_charset'        => $charset,
                'xoops_text_direction' => $direction,
                'xoops_text_dir'       => $direction,
                'xoops_is_rtl'         => $isRtl,
                'xoops_rtl'            => $rtlFlag,
                'xoops_version'        => XOOPS_VERSION,
                'xoops_upload_url'     => XOOPS_UPLOAD_URL,
            ],
        );
        $xoopsPreload = XoopsPreload::getInstance();
        $xoopsPreload->triggerEvent('core.class.template.new', [$this]);
    }

    /**
     * Renders output from template data
     *
     * @param string $tplSource The template to render
     * @param bool   $display   If rendered text should be output or returned
     * @param mixed   $vars
     *
     * @return string Rendered output if $display was false
     */
    public function fetchFromData($tplSource, $display = false, $vars = null)
    {
        // $vars go on the template object only, so they do not outlive this call.
        $template = $this->createTemplate('eval:' . $tplSource, $this);
        if (isset($vars)) {
            $template->assign($vars);
        }
        $out = $template->fetch();
        if ($display) {
            echo $out;

            return '';
        }

        return $out;
    }

    /**
     * Write a compiled or cached template so that other requests never miss it.
     *
     * On Windows, Smarty deletes the old file before it moves the new one into place, and
     * it tries only once. A request that reads the file at that moment makes the move fail,
     * and a request that comes in between finds no file. Here the new file replaces the old
     * one in a single step, repeated while another request holds the old one open.
     *
     * @param string $_filepath complete file path
     * @param string $_contents file content
     *
     * @return bool true
     * @throws \Smarty\Exception when the file cannot be written
     */
    public function writeFile($_filepath, $_contents)
    {
        $directory = dirname((string) $_filepath);
        if ('Windows' !== PHP_OS_FAMILY || !is_dir($directory)) {
            return parent::writeFile($_filepath, $_contents);
        }

        $temporary = $directory . DIRECTORY_SEPARATOR . 'wrt' . bin2hex(random_bytes(12));
        if (strlen((string) $_contents) !== @file_put_contents($temporary, (string) $_contents)) {
            @unlink($temporary);
            throw new \Smarty\Exception("unable to write file {$temporary}");
        }
        for ($attempt = 1; $attempt <= 50; ++$attempt) {
            if (@rename($temporary, $_filepath)) {
                @chmod($_filepath, 0666 & ~umask());

                return true;
            }
            usleep(random_int(2000, 4000 * min($attempt, 10)));
        }
        @unlink($temporary);

        throw new \Smarty\Exception("unable to write file {$_filepath}");
    }

    /**
     * XoopsTpl::touch
     *
     * @param  mixed $resourceName
     * @return bool
     */
    public function xoopsTouch($resourceName)
    {
        //$result = $this->compileAllTemplates($resourceName, true); // May be necessary?
        $this->clearCache($resourceName);
        return true;
    }

    /**
     * returns an auto_id for auto-file-functions
     *
     * @param  string $cache_id
     * @param  string $compile_id
     * @return string |null
     */
    public function _get_auto_id($cache_id = null, $compile_id = null)
    {
        if (isset($cache_id)) {
            return isset($compile_id) ? $compile_id . '-' . $cache_id : $cache_id;
        } elseif (isset($compile_id)) {
            return $compile_id;
        } else {
            return null;
        }
    }

    /**
     * XoopsTpl::setCompileId()
     *
     * @param  mixed $module_dirname
     * @param  mixed $theme_set
     * @param  mixed $template_set
     * @return void
     */
    public function setCompileId($module_dirname = null, $theme_set = null, $template_set = null)
    {
        global $xoopsConfig;

        $template_set      = empty($template_set) ? $xoopsConfig['template_set'] : $template_set;
        // Use === '' rather than empty() — a theme directory literally
        // named "0" is legitimate, and empty('0') would silently swap
        // it for the global. Issue #45 / R-063.
        $theme_set         = (null === $theme_set || '' === $theme_set) ? $xoopsConfig['theme_set'] : $theme_set;
        if (class_exists('XoopsSystemCpanel', false)) {
            $cPrefix = 'cp-';
            $theme_set =  isset($xoopsConfig['cpanel']) ? $cPrefix . $xoopsConfig['cpanel'] : $cPrefix . 'default';
        }
        $module_dirname    = empty($module_dirname) ? (empty($GLOBALS['xoopsModule']) ? 'system' : $GLOBALS['xoopsModule']->getVar('dirname', 'n')) : $module_dirname;
        $this->compile_id  = substr(md5(XOOPS_URL), 0, 8) . '-' . $module_dirname . '-' . $theme_set . '-' . $template_set;
        //$this->_compile_id = $this->compile_id;
    }

    /**
     * XoopsTpl::clearCache()
     *
     * @param  mixed $module_dirname
     * @param  mixed $theme_set
     * @param  mixed $template_set
     * @return bool
     */
    public function xoopsClearCache($module_dirname = null, $theme_set = null, $template_set = null)
    {
        $compile_id = $this->compile_id;
        $this->setCompileId($module_dirname, $template_set, $theme_set);
        return $this->clearCompiledTemplate(null, $compile_id);
    }

    /**
     *
     * @deprecated DO NOT USE THESE METHODS, ACCESS THE CORRESPONDING PROPERTIES INSTEAD
     * @param $dirname
     */
    public function xoops_setTemplateDir($dirname)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '($value) is deprecated since XOOPS 2.5.4, please use \'$xoopsTpl->template_dir=$value;\' instead.');

        $this->template_dir = $dirname;
    }

    /**
     * @deprecated DO NOT USE THESE METHODS, ACCESS THE CORRESPONDING PROPERTIES INSTEAD
     * @return string
     */
    public function xoops_getTemplateDir()
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '() is deprecated since XOOPS 2.5.4, please use \'$xoopsTpl->template_dir;\' instead.');

        return $this->template_dir;
    }

    /**
     * @deprecated DO NOT USE THESE METHODS, ACCESS THE CORRESPONDING PROPERTIES INSTEAD
     * @param bool $flag
     */
    public function xoops_setDebugging($flag = false)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '($value) is deprecated since XOOPS 2.5.4, please use \'$xoopsTpl->debugging=$value;\' instead.');

        $this->debugging = is_bool($flag) ? $flag : false;
    }

    /**
     * @deprecated DO NOT USE THESE METHODS, ACCESS THE CORRESPONDING PROPERTIES INSTEAD
     * @param int $num
     */
    public function xoops_setCaching($num = 0)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '($value) is deprecated since XOOPS 2.5.4, please use \'$xoopsTpl->caching=$value;\' instead.');

        $this->caching = (int) $num;
    }

    /**
     * @deprecated DO NOT USE THESE METHODS, ACCESS THE CORRESPONDING PROPERTIES INSTEAD
     * @param $dirname
     */
    public function xoops_setCompileDir($dirname)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '($value) is deprecated since XOOPS 2.5.4, please use \'$xoopsTpl->compile_dir=$value;\' instead.');

        $this->compile_dir = $dirname;
    }

    /**
     * @deprecated DO NOT USE THESE METHODS, ACCESS THE CORRESPONDING PROPERTIES INSTEAD
     * @param $dirname
     */
    public function xoops_setCacheDir($dirname)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '($value) is deprecated since XOOPS 2.5.4, please use \'$xoopsTpl->cache_dir=$value;\' instead.');

        $this->cache_dir = $dirname;
    }

    /**
     * @deprecated DO NOT USE THESE METHODS, ACCESS THE CORRESPONDING PROPERTIES INSTEAD
     * @return bool
     */
    public function xoops_canUpdateFromFile()
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '($value) is deprecated since XOOPS 2.5.4, please use \'$xoopsTpl->compile_check;\' instead.');

        return $this->compile_check;
    }

    /**
     * @deprecated DO NOT USE THESE METHODS, ACCESS THE CORRESPONDING PROPERTIES INSTEAD
     * @param $data
     *
     * @return string
     */
    public function xoops_fetchFromData($data)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '($value) is deprecated since XOOPS 2.5.4, please use \'$xoopsTpl->fetchFromData($value);\' instead.');

        return $this->fetchFromData($data);
    }

    /**
     * @deprecated DO NOT USE THESE METHODS, ACCESS THE CORRESPONDING PROPERTIES INSTEAD
     * @param int $num
     */
    public function xoops_setCacheTime($num = 0)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '($value) is deprecated since XOOPS 2.5.4, please use \'$xoopsTpl->cache_lifetime=$value;\' instead.');

        if (($num = (int) $num) <= 0) {
            $this->caching = 0;
        } else {
            $this->cache_lifetime = $num;
        }
    }

    /**
     * Smarty 5 compatibility bridge for released XOOPS callers.
     *
     * @param string $tpl_var
     * @param mixed  $value
     * @param bool   $nocache
     *
     * @return $this
     */
    public function assignByRef($tpl_var, &$value, $nocache = false)
    {
        $variable = new \Smarty\Variable();
        $variable->value =& $value;
        $variable->setNocache((bool) $nocache);
        $this->tpl_vars[$tpl_var] = $variable;

        return $this;
    }

    /**
     * Smarty 5 compatibility bridge for released XOOPS callers.
     *
     * @param string $tpl_var
     * @param mixed  $value
     * @param bool   $merge
     * @param bool   $nocache
     *
     * @return $this
     */
    public function appendByRef($tpl_var, &$value, $merge = false, $nocache = false)
    {
        $current = $this->getTemplateVars($tpl_var);
        $current = is_array($current) ? $current : [];
        if ($merge && is_array($value)) {
            foreach ($value as $key => &$item) {
                $current[$key] =& $item;
            }
            unset($item);
        } else {
            $current[] =& $value;
        }

        $this->assign($tpl_var, $current, (bool) $nocache);

        return $this;
    }

    /**
     * Smarty 5 normalizes parsed tag names to lowercase. Preserve released
     * camel-case XOOPS tags by registering an equivalent lowercase key.
     */
    private function registerLowercasePluginAliases(): void
    {
        foreach ($this->registered_plugins as $type => $plugins) {
            if ('compiler' === $type) {
                continue;
            }
            foreach ($plugins as $name => $registration) {
                $normalized = strtolower((string) $name);
                if ($normalized === $name || isset($this->registered_plugins[$type][$normalized])) {
                    continue;
                }

                $this->registerPlugin(
                    $type,
                    $normalized,
                    $registration[0],
                    (bool) ($registration[1] ?? true),
                );
            }
        }
    }

    /**
     * deprecated assign_by_ref
     *
     * @param string $tpl_var the template variable name
     * @param mixed  &$value  the referenced value to assign
     * @deprecated
     */
    public function assign_by_ref($tpl_var, &$value)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use assignByRef');
        $this->assignByRef($tpl_var, $value);
    }

    /**
     * deprecated append_by_ref
     *
     * @param string  $tpl_var the template variable name
     * @param mixed   &$value  the referenced value to append
     * @param boolean $merge   flag if array elements shall be merged
     * @deprecated
     */
    public function append_by_ref($tpl_var, &$value, $merge = false)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use appendByRef');
        $this->appendByRef($tpl_var, $value, $merge);
    }

    /**
     * deprecated clear_assign
     *
     * @param string $tpl_var the template variable to clear
     * @deprecated
     */
    public function clear_assign($tpl_var)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use clearAssign');
        $this->clearAssign($tpl_var);
    }

    /**
     * deprecated register_function
     *
     * @param string $function      the name of the template function
     * @param string $function_impl the name of the PHP function to register
     * @param bool   $cacheable
     * @param mixed  $cache_attrs
     *
     * @throws \SmartyException
     * @deprecated
     */
    public function register_function($function, $function_impl, $cacheable = true, $cache_attrs = null)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use registerPlugin');
        $this->registerPlugin('function', $function, $function_impl, $cacheable, $cache_attrs);
    }

    /**
     * deprecated unregister_function
     *
     * @param string $function name of template function
     * @deprecated
     */
    public function unregister_function($function)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use unregisterPlugin');
        $this->unregisterPlugin('function', $function);
    }

    /**
     * deprecated register_object
     *
     * @param string  $object        name of template object
     * @param object  $object_impl   the referenced PHP object to register
     * @param array   $allowed       list of allowed methods (empty = all)
     * @param boolean $smarty_args   smarty argument format, else traditional
     * @param array   $block_methods list of methods that are block format
     *
     * @throws   SmartyException
     * @internal param array $block_functs list of methods that are block format
     * @deprecated
     */
    public function register_object(
        $object,
        $object_impl,
        $allowed = [],
        $smarty_args = true,
        $block_methods = []
    ) {
        $allowed     = (array)$allowed;
        $smarty_args = (bool)$smarty_args;
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use registerObject');
        $this->registerObject($object, $object_impl, $allowed, $smarty_args, $block_methods);
    }

    /**
     * deprecated unregister_object
     *
     * @param string $object name of template object
     * @deprecated
     */
    public function unregister_object($object)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use unregisterObject');
        $this->unregisterObject($object);
    }

    /**
     * deprecated register_block
     *
     * @param string $block      name of template block
     * @param string $block_impl PHP function to register
     * @param bool   $cacheable
     * @param mixed  $cache_attrs
     *
     * @throws \SmartyException
     * @deprecated
     */
    public function register_block($block, $block_impl, $cacheable = true, $cache_attrs = null)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use registerPlugin');
        $this->registerPlugin('block', $block, $block_impl, $cacheable, $cache_attrs);
    }

    /**
     * deprecated unregister_block
     *
     * @param string $block name of template function
     * @deprecated
     */
    public function unregister_block($block)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use unregisterPlugin');
        $this->unregisterPlugin('block', $block);
    }

    /**
     * deprecated register_compiler_function
     *
     * @param string $function      name of template function
     * @param string $function_impl name of PHP function to register
     * @param bool   $cacheable
     *
     * @throws \SmartyException
     * @deprecated
     */
    public function register_compiler_function($function, $function_impl, $cacheable = true)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use registerPlugin');
        $this->registerPlugin('compiler', $function, $function_impl, $cacheable);
    }

    /**
     * deprecated unregister_compiler_function
     *
     * @param string $function name of template function
     * @deprecated
     */
    public function unregister_compiler_function($function)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use unregisterPlugin');
        $this->unregisterPlugin('compiler', $function);
    }

    /**
     * deprecated register_modifier
     *
     * @param string $modifier      name of template modifier
     * @param string $modifier_impl name of PHP function to register
     *
     * @throws \SmartyException
     * @deprecated
     */
    public function register_modifier($modifier, $modifier_impl)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use registerPlugin');
        $this->registerPlugin('modifier', $modifier, $modifier_impl);
    }

    /**
     * deprecated unregister_modifier
     *
     * @param string $modifier name of template modifier
     * @deprecated
     */
    public function unregister_modifier($modifier)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use unregisterPlugin');
        $this->unregisterPlugin('modifier', $modifier);
    }

    /**
     * deprecated register_resource
     *
     * @param string $type      name of resource
     * @param array  $functions array of functions to handle resource
     * @deprecated
     */
    public function register_resource($type, $functions)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use registerResource');
        $this->registerResource($type, $functions);
    }

    /**
     * deprecated unregister_resource
     *
     * @param string $type name of resource
     * @deprecated
     */
    public function unregister_resource($type)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use unregisterResource');
        $this->unregisterResource($type);
    }

    /**
     * deprecated register_prefilter
     *
     * @param callable $function
     *
     * @throws \SmartyException
     * @deprecated
     */
    public function register_prefilter($function)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use registerFilter');
        $this->registerFilter('pre', $function);
    }

    /**
     * deprecated unregister_prefilter
     *
     * @param callable $function
     * @deprecated
     */
    public function unregister_prefilter($function)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use unregisterFilter');
        $this->unregisterFilter('pre', $function);
    }

    /**
     * deprecated register_postfilter
     *
     * @param callable $function
     *
     * @throws \SmartyException
     * @deprecated
     */
    public function register_postfilter($function)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use registerFilter');
        $this->registerFilter('post', $function);
    }

    /**
     * deprecated unregister_postfilter
     *
     * @param callable $function
     * @deprecated
     */
    public function unregister_postfilter($function)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use unregisterFilter');
        $this->unregisterFilter('post', $function);
    }

    /**
     * deprecated register_outputfilter
     *
     * @param callable $function
     *
     * @throws \SmartyException
     * @deprecated
     */
    public function register_outputfilter($function)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use registerFilter');
        $this->registerFilter('output', $function);
    }

    /**
     * deprecated unregister_outputfilter
     *
     * @param callable $function
     * @deprecated
     */
    public function unregister_outputfilter($function)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use unregisterFilter');
        $this->unregisterFilter('output', $function);
    }

    /**
     * deprecated load_filter
     *
     * @param string $type filter type
     * @param string $name filter name
     *
     * @throws \SmartyException
     * @deprecated
     */
    public function load_filter($type, $name)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use loadFilter');
        $this->loadFilter($type, $name);
    }

    /**
     * deprecated clear_cache
     *
     * @param string $tpl_file   name of template file
     * @param string $cache_id   name of cache_id
     * @param string $compile_id name of compile_id
     * @param string $exp_time   expiration time
     *
     * @return boolean
     * @deprecated
     */
    public function clear_cache($tpl_file = null, $cache_id = null, $compile_id = null, $exp_time = null)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use clearCache');
        return $this->clearCache($tpl_file, $cache_id, $compile_id, $exp_time);
    }

    /**
     * deprecated clear_all_cache
     *
     * @param string $exp_time expire time
     *
     * @return boolean
     * @deprecated
     */
    public function clear_all_cache($exp_time = null)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use clearCache');
        return $this->clearCache(null, null, null, $exp_time);
    }

    /**
     * deprecated is_cached
     *
     * @param string $tpl_file name of template file
     * @param string $cache_id
     * @param string $compile_id
     *
     * @return bool
     * @throws \Exception
     * @throws \SmartyException
     * @deprecated
     */
    public function is_cached($tpl_file, $cache_id = null, $compile_id = null)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use isCached');
        return $this->isCached($tpl_file, $cache_id, $compile_id);
    }

    /**
     * deprecated clear_all_assign
     * @deprecated
     */
    public function clear_all_assign()
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use clearAllAssign');
        $this->clearAllAssign();
    }

    /**
     * deprecated clear_compiled_tpl
     *
     * @param string $tpl_file
     * @param string $compile_id
     * @param string $exp_time
     *
     * @return boolean results of {@link smarty_core_rm_auto()}
     * @deprecated
     */
    public function clear_compiled_tpl($tpl_file = null, $compile_id = null, $exp_time = null)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use clearCompiledTemplate');
        return $this->clearCompiledTemplate($tpl_file, $compile_id, $exp_time);
    }

    /**
     * deprecated template_exists
     *
     * @param string $tpl_file
     *
     * @return bool
     * @throws \SmartyException
     * @deprecated
     */
    public function template_exists($tpl_file)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use templateExists');
        return $this->templateExists($tpl_file);
    }

    /**
     * deprecated get_template_vars
     *
     * @param string $name
     *
     * @return array
     * @deprecated
     */
    public function get_template_vars($name = null)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use getTemplateVars');
        return $this->getTemplateVars($name);
    }

    /**
     * deprecated get_config_vars
     *
     * @param string $name
     *
     * @return array
     * @deprecated
     */
    public function get_config_vars($name = null)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use getConfigVars');
        return $this->getConfigVars($name);
    }

    /**
     * deprecated config_load
     *
     * @param string $file
     * @param string $section
     * @param string $scope
     * @deprecated
     */
    public function config_load($file, $section = null, $scope = 'global')
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use ConfigLoad');
        $this->ConfigLoad($file, $section, $scope);
    }

    /**
     * deprecated get_registered_object
     *
     * @param string $name
     *
     * @return object
     * @deprecated
     */
    public function get_registered_object($name)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use getRegisteredObject');
        return $this->getRegisteredObject($name);
    }

    /**
     * deprecated clear_config
     *
     * @param string $var
     * @deprecated
     */
    public function clear_config($var = null)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated, please use clearConfig');
        $this->clearConfig($var);
    }
}

/**
 * function to update compiled template file in templates_c folder
 *
 * @param  string  $tpl_id
 * @param  boolean $clear_old
 * @return boolean
 */
function xoops_template_touch($tpl_id)
{
    $tplfile_handler = xoops_getHandler('tplfile');
    $tplfile         = $tplfile_handler->get((int) $tpl_id);

    if (is_object($tplfile)) {
        $file = $tplfile->getVar('tpl_file', 'n');
        $tpl  = new XoopsTpl();

        return $tpl->xoopsTouch('db:' . $file);
    }

    return false;
}

/**
 * Clear the module cache
 *
 * @param  int $mid Module ID
 * @return void
 */
function xoops_template_clear_module_cache($mid)
{
    $block_arr = XoopsBlock::getByModule($mid);
    $count     = count($block_arr);
    if ($count > 0) {
        $xoopsTpl          = new XoopsTpl();
        $xoopsTpl->caching = 2;
        for ($i = 0; $i < $count; ++$i) {
            if ($block_arr[$i]->getVar('template') != '') {
                // Every cache id of the block: blk_<bid> carries per-member and language/group suffixes.
                $xoopsTpl->clearCache('db:' . $block_arr[$i]->getVar('template'));
            }
        }
    }
}
