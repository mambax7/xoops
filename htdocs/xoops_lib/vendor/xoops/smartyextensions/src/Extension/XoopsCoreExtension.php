<?php

declare(strict_types=1);

namespace Xoops\SmartyExtensions\Extension;

use Xmf\I18n\Security\PathException;
use Xmf\I18n\Security\PathGuard;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\SmartyExtensions\AbstractExtension;

/**
 * XOOPS core Smarty functions and modifiers.
 *
 * Wraps the procedural plugins from htdocs/class/smarty4_plugins/ as methods
 * so they can be registered through the extension registry.
 *
 * No constructor — XOOPS globals are accessed lazily inside each method.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 */
final class XoopsCoreExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            'xo_get_config'        => $this->xoGetConfig(...),
            'xo_get_current_user'  => $this->xoGetCurrentUser(...),
            'xo_get_module_info'   => $this->xoGetModuleInfo(...),
            'xo_get_notifications' => $this->xoGetNotifications(...),
            'xo_module_url'        => $this->xoModuleUrl(...),
            'xo_render_block'      => $this->xoRenderBlock(...),
            'xo_render_menu'       => $this->xoRenderMenu(...),
            'xo_avatar'            => $this->xoAvatar(...),
            'xo_debug'             => $this->xoDebug(...),
        ];
    }

    public function getModifiers(): array
    {
        return [
            'translate' => $this->translate(...),
        ];
    }

    // ---------------------------------------------------------------
    //  Functions
    // ---------------------------------------------------------------

    /**
     * Retrieves a XOOPS configuration value by name.
     *
     * Usage: <{xo_get_config name="sitename" assign="val"}>
     */
    public function xoGetConfig(array $params, object $template): string
    {
        global $xoopsConfig;

        $name = $params['name'] ?? '';
        $remaining = 4096;
        $result = \is_array($xoopsConfig) && \is_string($name) && !self::isSecretKey($name)
            ? self::publicConfigValue($xoopsConfig[$name] ?? null, $remaining)
            : null;

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $result);
            return '';
        }

        if (!\is_scalar($result) && !$result instanceof \Stringable) {
            return '';
        }

        return HtmlBuilder::escape((string) $result);
    }

    private static function isSecretKey(string $name): bool
    {
        return \preg_match('/pass(?:word|wd)?|pwd|salt|secret|(?:private|api)[_-]?key|token|two[_-]?factor|2fa|otp|\A(?:adminmail|smtpuser|ldap_manager_dn)\z/i', $name) === 1;
    }

    private static function publicConfigValue(mixed $value, int &$remaining, int $depth = 0): mixed
    {
        if (!\is_array($value)) {
            return \is_scalar($value) ? $value : null;
        }
        // A configuration array can contain a reference back to itself.
        if ($depth >= 64) {
            return null;
        }
        $result = [];
        foreach ($value as $key => $item) {
            // Share the budget across siblings. Never return a partially filtered setting.
            if (--$remaining < 0) {
                break;
            }
            if (!self::isSecretKey((string) $key)) {
                $result[$key] = self::publicConfigValue($item, $remaining, $depth + 1);
                if ($remaining < 0) {
                    break;
                }
            }
        }
        return $remaining < 0 ? null : $result;
    }

    /**
     * Returns the current logged-in XOOPS user as an associative array.
     *
     * Usage: <{xo_get_current_user assign="user"}>
     */
    public function xoGetCurrentUser(array $params, object $template): string
    {
        global $xoopsUser;

        $result = null;
        if ($xoopsUser instanceof \XoopsUser) {
            $result = [
                'uid'      => $xoopsUser->getVar('uid'),
                'uname'    => $xoopsUser->getVar('uname'),
                'name'     => $xoopsUser->getVar('name'),
                'email'    => $xoopsUser->getVar('email'),
                'groups'   => $xoopsUser->getGroups(),
                'is_admin' => $xoopsUser->isAdmin(),
            ];
        }

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $result);
            return '';
        }

        return '';
    }

    /**
     * Retrieves module information by dirname.
     *
     * Usage: <{xo_get_module_info dirname="news" assign="mod"}>
     */
    public function xoGetModuleInfo(array $params, object $template): string
    {
        $dirname = $params['dirname'] ?? '';
        $result = null;

        if ($dirname !== '') {
            $module = \XoopsModule::getByDirname($dirname);
            if ($module instanceof \XoopsModule) {
                $result = [
                    'mid'         => $module->getVar('mid'),
                    'name'        => $module->getVar('name'),
                    'version'     => $module->getVar('version'),
                    'description' => $module->getVar('description'),
                    'dirname'     => $module->getVar('dirname'),
                    'isactive'    => (bool) $module->getVar('isactive'),
                ];
            }
        }

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $result);
            return '';
        }

        return '';
    }

    /**
     * Retrieves the current user's notifications.
     *
     * Usage: <{xo_get_notifications assign="notifications"}>
     */
    public function xoGetNotifications(array $params, object $template): string
    {
        global $xoopsUser;

        $result = [];

        if ($xoopsUser instanceof \XoopsUser) {
            $notificationHandler = \xoops_getHandler('notification');
            $notifications = $notificationHandler->getByUser($xoopsUser->getVar('uid'));

            foreach ($notifications as $notification) {
                $result[] = [
                    'not_id'   => $notification->getVar('not_id'),
                    'modid'    => $notification->getVar('not_modid'),
                    'category' => $notification->getVar('not_category'),
                    'itemid'   => $notification->getVar('not_itemid'),
                    'event'    => $notification->getVar('not_event'),
                ];
            }
        }

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $result);
            return '';
        }

        return '';
    }

    /**
     * Generates a module-relative URL using XOOPS_URL.
     *
     * An invalid module name gives an empty result, as does a path whose part before the query or
     * fragment, taken as written after its leading slashes are removed, holds anything but ASCII
     * letters, digits, `.`, `_`, `~`, `-` and `/`, or has a `.` or `..` segment or an empty
     * segment other than one trailing slash, or whose query or fragment holds a literal control
     * character or a backslash. A space, a percent sign or a non-ASCII character belongs in
     * `params`.
     *
     * Usage: <{xo_module_url module="news" path="article.php" params=$queryParams}>
     */
    public function xoModuleUrl(array $params, object $template): string
    {
        $module = $params['module'] ?? '';
        $url = '';
        try {
            $dirname = PathGuard::dirname(\is_string($module) ? $module : '');
            $path = $params['path'] ?? '';
            $path = \is_string($path) ? \ltrim($path, '/') : null;
            if ($path !== null && self::staysInModule($path)) {
                $baseUrl = \defined('XOOPS_URL') ? \rtrim(XOOPS_URL, '/') : '';
                $url = $baseUrl . '/modules/' . $dirname;
                if ($path !== '') {
                    $url .= '/' . $path;
                }
                if (!empty($params['params']) && \is_array($params['params'])) {
                    $url = self::appendQuery($url, $params['params']);
                }
            }
        } catch (PathException) {
            $url = '';
        }

        if (!empty($params['assign'])) {
            // assign stores the raw URL; callers escape when interpolating into HTML
            $template->assign($params['assign'], $url);
            return '';
        }

        return HtmlBuilder::escape($url);
    }

    /**
     * Whether a module-relative path stays in the module's folder. The part before the query or
     * fragment is taken as written, without decoding, and must hold only ASCII letters, digits,
     * `.`, `_`, `~`, `-` and `/`, with no segment that is `.` or `..` and no empty segment except
     * one trailing slash; with no percent sign there, no encoded dot, slash, backslash or space
     * can form a segment that a browser or a server resolves as `..`. The query and fragment may
     * not hold a literal control character or a backslash. Each check passes only on a match
     * result, so a regex error refuses the path.
     */
    private static function staysInModule(string $path): bool
    {
        $pathPart = \substr($path, 0, \strcspn($path, '?#'));

        return \preg_match('/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]/', $path) === 0
            && !\str_contains($path, '\\')
            && \preg_match('#\A(?:(?!\.\.?(?:/|\z))[A-Za-z0-9._~-]+/)*(?:(?!\.\.?\z)[A-Za-z0-9._~-]+)?\z#', $pathPart) === 1;
    }

    /**
     * Renders a XOOPS block by its options array.
     *
     * Usage: <{xo_render_block options=$blockOptions}>
     */
    public function xoRenderBlock(array $params, object $template): string
    {
        $options = $params['options'] ?? [];
        $block = $options['block'] ?? null;
        $result = '';

        if (\is_object($block) && \method_exists($block, 'getContent')) {
            $result = (string) $block->getContent();
        }

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $result);
            return '';
        }

        return $result;
    }

    /**
     * Renders a module's admin menu as an HTML list.
     *
     * Usage: <{xo_render_menu module="news"}>
     */
    public function xoRenderMenu(array $params, object $template): string
    {
        $moduleDirname = $params['module'] ?? '';
        $result = '';

        $viewer = $GLOBALS['xoopsUser'] ?? null;
        if ($viewer instanceof \XoopsUser && \is_string($moduleDirname) && \preg_match('/^[a-z0-9_-]+\z/i', $moduleDirname) && \function_exists('xoops_getHandler')) {
            $handler = \xoops_getHandler('module');
            $module = \is_callable([$handler, 'getByDirname']) ? $handler->getByDirname($moduleDirname) : null;
            $moduleId = $module instanceof \XoopsModule ? (int) \filter_var($module->getVar('mid'), FILTER_VALIDATE_INT) : 0;
            if ($module instanceof \XoopsModule && $moduleId > 0 && $viewer->isAdmin($moduleId)) {
                $result = self::adminMenuList($module, $moduleDirname);
            }
        }

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $result);
            return '';
        }

        return $result;
    }

    /**
     * The module's admin menu as a list of its safe links, or '' when the menu cannot be read.
     *
     * A module's menu file may use constants from its admin and modinfo language files, which its
     * admin pages load and a front-end page does not, so both are loaded first. An error while the
     * menu is read gives an empty menu: the page still renders, and the error text is not shown.
     */
    private static function adminMenuList(\XoopsModule $module, string $dirname): string
    {
        try {
            if (\function_exists('xoops_loadLanguage')) {
                \xoops_loadLanguage('admin', $dirname);
                \xoops_loadLanguage('modinfo', $dirname);
            }
            $base = (\defined('XOOPS_URL') && \is_string(XOOPS_URL) ? \rtrim(XOOPS_URL, '/') : '') . '/modules/' . $dirname . '/';
            $result = '<ul class="nav">';
            foreach ($module->getAdminMenu() as $item) {
                $link = $item['link'] ?? '';
                if (!\is_string($link) || $link === '' || !self::isSafeUrl($link)) {
                    continue;
                }
                if (!\str_starts_with($link, '/') && \parse_url($link, PHP_URL_SCHEME) === null) {
                    $link = $base . $link;
                }
                $link = HtmlBuilder::escape($link);
                $title = HtmlBuilder::escape(\is_string($item['title'] ?? null) ? $item['title'] : '');
                $result .= '<li class="nav-item"><a class="nav-link" href="' . $link . '">' . $title . '</a></li>';
            }
        } catch (\Throwable) {
            return '';
        }

        return $result . '</ul>';
    }

    /**
     * Renders a local user avatar with optional Gravatar fallback.
     *
     * Usage: <{xo_avatar uid=$userId size=64}>
     *        <{xo_avatar email=$email gravatar=true size=48 class="rounded-circle"}>
     */
    public function xoAvatar(array $params, object $template): string
    {
        $uid = (int) ($params['uid'] ?? 0);
        $email = $params['email'] ?? '';
        $gravatar = self::booleanParam($params['gravatar'] ?? null);
        $size = \max(1, \min(512, (int) ($params['size'] ?? 64)));
        $class = $params['class'] ?? 'avatar';

        $avatarUrl = '';

        // Try XOOPS user avatar first
        if ($uid > 0) {
            $memberHandler = \xoops_getHandler('member');
            $user = $memberHandler->getUser($uid);
            if ($user instanceof \XoopsUser) {
                $avatar = $user->getVar('user_avatar');
                if ($avatar && $avatar !== 'blank.gif') {
                    $avatarUrl = (\defined('XOOPS_UPLOAD_URL') ? XOOPS_UPLOAD_URL : 'uploads') . '/' . $avatar;
                }
                if ($gravatar && $email === '') {
                    $email = $user->getVar('email', 'n');
                }
            }
        }

        // Gravatar fallback
        if ($gravatar && $avatarUrl === '' && \is_string($email) && \trim($email) !== '') {
            $hash = \md5(\strtolower(\trim($email)));
            $avatarUrl = 'https://www.gravatar.com/avatar/' . $hash . '?s=' . $size . '&d=mp';
        }

        $html = '';
        if ($avatarUrl !== '') {
            $safeUrl = HtmlBuilder::escape($avatarUrl);
            $safeClass = HtmlBuilder::escape(\is_string($class) ? $class : 'avatar');
            $html = '<img src="' . $safeUrl . '" width="' . $size . '" height="' . $size . '" class="' . $safeClass . '" alt="Avatar" loading="lazy">';
        }

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $html);
            return '';
        }

        return $html;
    }

    /**
     * Dumps a variable for debugging. Only outputs when XOOPS debug mode is active.
     *
     * Usage: <{xo_debug var=$someVariable}>
     *        <{xo_debug var=$someVariable label="My Var"}>
     */
    public function xoDebug(array $params, object $template): string
    {
        if (!self::isDebugAudience()) {
            return '';
        }

        $var = $params['var'] ?? null;
        $label = $params['label'] ?? 'debug';

        $dump = HtmlBuilder::escape(\print_r($var, true));
        $safeLabel = HtmlBuilder::escape(\is_string($label) ? $label : 'debug');

        return '<details class="xo-debug" style="background:#f8f9fa;border:1px solid #dee2e6;padding:0.5em;margin:0.5em 0;font-family:monospace;font-size:0.85em;">'
            . '<summary><strong>' . $safeLabel . '</strong></summary>'
            . '<pre style="margin:0.5em 0 0;white-space:pre-wrap;">' . $dump . '</pre>'
            . '</details>';
    }

    // ---------------------------------------------------------------
    //  Modifiers
    // ---------------------------------------------------------------

    /**
     * Looks up a XOOPS language constant. Returns the constant value when defined;
     * otherwise the optional $default, or the original string when no default is given.
     *
     * The $default argument lets this modifier replace the common
     * `<{$smarty.const.X|default:'…'}>` idiom (which leaks the literal constant
     * name when X is undefined) with `<{"X"|translate:'…'}>`.
     *
     * Returns a raw string (language constants may contain markup); pipe through
     * |escape when interpolating the result into HTML attribute/text context.
     *
     * Only language constants (`_UPPER_CASE` names) are read, so a value that
     * reaches this modifier from the database cannot name another constant
     * (XOOPS_DB_PASS, …). For a constant with another name, write
     * `<{$smarty.const.NAME}>` in the template.
     *
     * Usage: <{$string|translate}>
     *        <{"_MI_NEWS_TITLE"|translate}>
     *        <{"_MI_NEWS_TITLE"|translate:'Latest news'}>
     */
    public function translate(string $string, ?string $default = null): string
    {
        if (self::isLanguageConstant($string)) {
            return (string) \constant($string);
        }

        return $default ?? $string;
    }
}
