<?php
/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

/**
 * Smarty plugin
 *
 * Fetches templates from a database
 *
 * @copyright       2000-2026 XOOPS Project (https://xoops.org)
 * @license         GNU GPL 2 or later (http://www.gnu.org/licenses/gpl-2.0.html)
 */
class Smarty_Resource_Db extends \Smarty\Resource\CustomPlugin
{

    /**
     * Fetch a template and its modification time from database
     *
     * @param  string  $name   template name
     * @param  string  $source template source
     * @param  int     $mtime  template modification timestamp (epoch)
     *
     * @return void
     */
    protected function fetch($name, &$source, &$mtime)
    {
        $tpl = $this->dbTplInfo($name);
        if (is_object($tpl)) {
            /** @var XoopsTplFile $tpl */
            $source = $tpl->getVar('tpl_source', 'n');
            $mtime = $tpl->getVar('tpl_lastmodified', 'n');
        } elseif (is_string($tpl) && is_file($tpl) && is_readable($tpl)) {
            $contents = file_get_contents($tpl);
            $modified = filemtime($tpl);
            $source = ($contents !== false) ? $contents : null;
            $mtime = ($modified !== false) ? $modified : null;
        } else {
            $source = null;
            $mtime = null;
        }
    }

    /**
     * Get template info from db, or file name if available
     *
     * @param string $tpl_name template name
     *
     * @return XoopsTplFile|string|null tpl object from database, absolute file name path, or null
     */
    private function dbTplInfo($tpl_name)
    {
        static $cache = [];
        global $xoopsConfig;
        // $xoops = Xoops::getInstance();

        $tplset = $xoopsConfig['template_set'];
        $theme = $xoopsConfig['theme_set'] ?? 'default';
        $module = $this->getCurrentModuleDirname();
        $cacheKey = implode('|', [
            $tplset,
            $theme,
            $xoopsConfig['cpanel'] ?? 'default',
            $module ?? '',
            $tpl_name,
        ]);
        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }
        $tplfile_handler = xoops_getHandler('tplfile'); // $xoops->getHandlerTplFile();
        // If we're not using the "default" template set, then get the templates from the DB
        if ($tplset !== 'default') {
            $tplobj = $tplfile_handler->find($tplset, null, null, null, $tpl_name, true);
            if (count($tplobj)) {
                return $cache[$cacheKey] = $tplobj[0];
            }
        }
        // If we'using the default tplset, get the template from the filesystem
        $tplobj = $tplfile_handler->find('default', null, null, null, $tpl_name, true);

        if (!count($tplobj)) {
            return $cache[$cacheKey] = $this->getCurrentModuleTemplatePath($tpl_name)
                ?? $this->getSystemTemplatePath($tpl_name);
        }
        /** @var XoopsTplFile $tplobj */
        $tplobj = $tplobj[0];
        $module = $tplobj->getVar('tpl_module', 'n');
        $type = $tplobj->getVar('tpl_type', 'n');
        // Construct template path
        switch ($type) {
            case 'block':
                $directory = XOOPS_ROOT_PATH . '/themes'; //\XoopsBaseConfig::get('themes-path');
                $path = 'blocks/';
                break;
            case 'admin':
                $theme = $xoopsConfig['cpanel'] ?? 'default';
                $directory = XOOPS_ROOT_PATH . '/modules/system/themes'; //\XoopsBaseConfig::get('adminthemes-path');
                $path = 'admin/';
                break;
            default:
                $directory = XOOPS_ROOT_PATH . '/themes'; //\XoopsBaseConfig::get('themes-path');
                $path = '';
                if (class_exists('XoopsSystemCpanel', false)) {
                    $directory = XOOPS_ADMINTHEME_PATH;
                    $theme     = $xoopsConfig['cpanel'] ?? 'default';
                }
                break;
        }
        // First, check for an overloaded version within the theme folder
        $filepath = $directory . "/{$theme}/modules/{$module}/{$path}{$tpl_name}";
        if (!file_exists($filepath)) {
            // If no custom version exists, get the tpl from its default location
            $filepath = XOOPS_ROOT_PATH . "/modules/{$module}/templates/{$path}{$tpl_name}";
            if (!file_exists($filepath)) {
                return $cache[$cacheKey] = $tplobj ;
            }
        }
        return $cache[$cacheKey] = $filepath;
    }

    /**
     * Return the active module dirname when it is safe to use in a path.
     *
     * @return string|null
     */
    private function getCurrentModuleDirname()
    {
        $module = $GLOBALS['xoopsModule'] ?? null;
        if (!is_object($module) || !method_exists($module, 'getVar')) {
            return null;
        }

        $dirname = (string) $module->getVar('dirname', 'n');
        $basename = basename($dirname);
        if ($basename !== $dirname || !preg_match('/^[A-Za-z0-9_-]+$/', $basename)) {
            return null;
        }

        return $basename;
    }

    /**
     * Resolve a missing database registration from the active module manifest.
     *
     * Only manifest-registered basenames are eligible. This keeps the fallback
     * contained to module templates and prevents arbitrary filesystem reads.
     *
     * @param string $tplName template name
     *
     * @return string|null absolute template path, or null when unavailable
     */
    private function getCurrentModuleTemplatePath($tplName)
    {
        return $this->getManifestTemplatePath($tplName, $GLOBALS['xoopsModule'] ?? null, $this->getCurrentModuleDirname());
    }

    /**
     * Resolve a missing registration of a System template.
     *
     * Themes include System templates on every page. After an upgrade a new one is
     * registered only when the System module is updated, and until then the page
     * must not fail.
     *
     * @param string $tplName template name
     *
     * @return string|null absolute template path, or null when unavailable
     */
    private function getSystemTemplatePath($tplName)
    {
        if (!str_starts_with((string) $tplName, 'system_')) {
            return null;
        }
        $module = xoops_getHandler('module')->getByDirname('system');

        return $this->getManifestTemplatePath($tplName, $module, 'system');
    }

    /**
     * The file of a template that the manifest of $module lists.
     *
     * @param string      $tplName template name
     * @param mixed       $module  the module object
     * @param string|null $dirname its safe directory name
     *
     * @return string|null absolute template path, or null when unavailable
     */
    private function getManifestTemplatePath($tplName, $module, $dirname)
    {
        $tplName = (string) $tplName;
        $basename = basename($tplName);
        if ($basename !== $tplName
            || str_contains($basename, '\\')
            || !preg_match('/^[A-Za-z0-9_.-]+\.tpl$/i', $basename)
        ) {
            return null;
        }

        if ($dirname === null || !is_object($module) || !method_exists($module, 'getInfo')) {
            return null;
        }

        $templates = $module->getInfo('templates');
        if (!is_array($templates)) {
            return null;
        }

        foreach ($templates as $template) {
            if (!is_array($template) || (string) ($template['file'] ?? '') !== $basename) {
                continue;
            }

            $type = (string) ($template['type'] ?? 'module');
            $path = in_array($type, ['block', 'blocks'], true) ? 'blocks/' : '';
            $path = ($type === 'admin') ? 'admin/' : $path;

            if ($type === 'admin') {
                $theme = $GLOBALS['xoopsConfig']['cpanel'] ?? 'default';
                $directory = XOOPS_ROOT_PATH . '/modules/system/themes';
            } else {
                $theme = $GLOBALS['xoopsConfig']['theme_set'] ?? 'default';
                $directory = XOOPS_ROOT_PATH . '/themes';
                if ($type === 'module' && class_exists('XoopsSystemCpanel', false)) {
                    $directory = defined('XOOPS_ADMINTHEME_PATH')
                        ? XOOPS_ADMINTHEME_PATH
                        : XOOPS_ROOT_PATH . '/modules/system/themes';
                    $theme = $GLOBALS['xoopsConfig']['cpanel'] ?? 'default';
                }
            }

            $themePath = $directory . "/{$theme}/modules/{$dirname}/{$path}{$basename}";
            if (is_file($themePath)) {
                return $themePath;
            }

            $modulePath = XOOPS_ROOT_PATH . "/modules/{$dirname}/templates/{$path}{$basename}";
            return is_file($modulePath) ? $modulePath : null;
        }

        return null;
    }

    /**
     * The absolute path of an unregistered template name, or '' (no source).
     *
     * @param string $name template name as given to the db: resource
     * @return string
     */
    private static function templateFile(string $name): string
    {
        if (str_contains($name, '://') || !preg_match('/\.(tpl|html)\z/i', $name)) {
            return '';
        }
        $real = realpath($name);
        // The resolved file too: a .tpl symlink to mainfile.php must not be read.
        if (false === $real || !is_file($real) || !preg_match('/\.(tpl|html)\z/i', $real)) {
            return '';
        }
        $roots = [XOOPS_ROOT_PATH];
        foreach (['XOOPS_PATH', 'XOOPS_VAR_PATH'] as $constant) {
            if (defined($constant)) {
                $roots[] = constant($constant);
            }
        }
        foreach ($roots as $root) {
            $root = realpath((string) $root);
            if (false !== $root && str_starts_with($real, rtrim($root, '\\/') . DIRECTORY_SEPARATOR)) {
                return $real;
            }
        }

        return '';
    }
}
