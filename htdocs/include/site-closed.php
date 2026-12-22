<?php
/**
 * XOOPS Closed Site
 *
 * Temporary solution for "site closed" status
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
 * @since               2.0.17
 * @author              Taiwen Jiang <phppp@users.sourceforge.net>
 */
defined('XOOPS_ROOT_PATH') || exit('Restricted access');

global $xoopsConfig, $xoopsUser;

$allowed = false;
if (is_object($xoopsUser)) {
    foreach ($xoopsUser->getGroups() as $group) {
        if (in_array($group, $xoopsConfig['closesite_okgrp']) || XOOPS_GROUP_ADMIN == $group) {
            $allowed = true;
            break;
        }
    }
} elseif (\Xmf\Request::hasVar('xoops_login', 'POST')) {
    include_once $GLOBALS['xoops']->path('include/checklogin.php');
    exit();
} elseif (\Xmf\Request::hasVar('xoops_2fa', 'POST') || \Xmf\Request::hasVar('xoops_2fa_send', 'POST') || ('2fa' === \Xmf\Request::getString('op', '', 'GET') && isset($_SESSION['xoops2faPending']))) {
    // The challenge after a closed-site login: user.php is never reached on
    // a closed site, so the page is served from here.
    include_once $GLOBALS['xoops']->path('include/checklogin2fa.php');
    exit();
} elseif ('logout' === \Xmf\Request::getString('op', '')) {
    // Abandoning that challenge: user.php is never reached here either. The
    // shared helpers decide and end the session; the confirmation is a page
    // of its own, as header.php would show the closed site around it. A
    // visitor with no session falls through to the closed-site page.
    require_once $GLOBALS['xoops']->path('include/logout.php');
    if (xoops_logout_has_session()) {
        xoops_loadLanguage('user');
        if (xoops_logout_request_is_confirmed()) {
            xoops_logout_perform();
        }
        require_once $GLOBALS['xoops']->path('class/template.php');
        require_once $GLOBALS['xoops']->path('class/theme.php');
        $xoopsThemeFactory                = new xos_opal_ThemeFactory();
        $themeConfig                      = xoops_resolveThemeConfig($xoopsConfig);
        $xoopsThemeFactory->allowedThemes = $themeConfig['theme_set_allowed'];
        $xoopsThemeFactory->defaultTheme  = $themeConfig['theme_set'];
        // No banner: the page shows none, and fetching one counts an impression.
        $GLOBALS['xoTheme']               = $xoopsThemeFactory->createInstance(['plugins' => [], 'renderBanner' => false]);
        $themeConfig                      = xoops_resolveThemeConfig($xoopsConfig);
        ob_start();
        xoops_confirm(['op' => 'logout'], XOOPS_URL . '/user.php', xoops_logout_confirm_message(), _LOGOUT);
        $confirmation = (string) ob_get_clean();
        $escape       = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $styles       = '';
        foreach ([XOOPS_URL . '/xoops.css', (string) xoops_getcss($themeConfig['theme_set'])] as $href) {
            if ('' !== $href) {
                $styles .= '<link rel="stylesheet" type="text/css" media="screen" href="' . $escape($href) . '"/>';
            }
        }
        // The form carries a token of this session: no cache may keep it.
        header('Cache-Control: no-store, private');
        echo '<!DOCTYPE html>' . "\n"
            . '<html lang="' . $escape(_LANGCODE) . '"><head><meta charset="' . $escape(_CHARSET) . '"/>'
            . '<meta name="robots" content="noindex,nofollow"/>'
            . '<title>' . $escape((string) $xoopsConfig['sitename']) . ' - ' . $escape(_LOGOUT) . '</title>'
            . $styles
            . '</head><body><div class="width60 txtcenter" style="margin: 3em auto;">' . $confirmation . '</div></body></html>';
        exit();
    }
}

if (!$allowed) {
    require_once $GLOBALS['xoops']->path('class/template.php');
    require_once $GLOBALS['xoops']->path('class/theme.php');
    $xoopsThemeFactory                = null;
    $xoopsThemeFactory                = new xos_opal_ThemeFactory();
    $themeConfig                      = xoops_resolveThemeConfig($xoopsConfig);
    $xoopsThemeFactory->allowedThemes = $themeConfig['theme_set_allowed'];
    $xoopsThemeFactory->defaultTheme  = $themeConfig['theme_set'];
    $xoTheme                          = $xoopsThemeFactory->createInstance(
        [
            'plugins' => [],
        ],
    );
    // Re-resolve to capture any factory-driven fallback (e.g. the
    // pre-flight theme was structurally valid but theme.tpl / theme.html
    // wasn't present on disk, so createInstance wrote 'default' back to
    // $GLOBALS['xoopsConfig']['theme_set']). The template assigns below
    // use the post-factory value so the rendered closed-site page is
    // consistent with the theme the factory actually picked.
    $themeConfig = xoops_resolveThemeConfig($xoopsConfig);
    $xoTheme->addScript(
        '/include/xoops.js',
        [
            'type' => 'text/javascript',
        ],
    );
    $xoopsTpl = $xoTheme->template;
    $xoopsTpl->assign(
        [
            'xoops_theme'       => $themeConfig['theme_set'],
            'xoops_imageurl'    => XOOPS_THEME_URL . '/' . $themeConfig['theme_set'] . '/',
            'xoops_themecss'    => xoops_getcss($themeConfig['theme_set']),
            'xoops_requesturi'  => htmlspecialchars($_SERVER['REQUEST_URI'], ENT_QUOTES | ENT_HTML5),
            'xoops_sitename'    => htmlspecialchars($xoopsConfig['sitename'], ENT_QUOTES | ENT_HTML5),
            'xoops_slogan'      => htmlspecialchars($xoopsConfig['slogan'], ENT_QUOTES | ENT_HTML5),
            'xoops_dirname'     => !empty($xoopsModule) ? $xoopsModule->getVar('dirname') : 'system',
            'xoops_banner'      => $xoopsConfig['banners'] ? xoops_getbanner() : '&nbsp;',
            'xoops_pagetitle'   => isset($xoopsModule) && is_object($xoopsModule) ? $xoopsModule->getVar('name') : htmlspecialchars($xoopsConfig['slogan'], ENT_QUOTES | ENT_HTML5),
            'lang_login'        => _LOGIN,
            'lang_username'     => _USERNAME,
            'lang_password'     => _PASSWORD,
            'lang_siteclosemsg' => $xoopsConfig['closesite_text'],
        ],
    );
    if (isset($_SESSION['redirect_message'])) {
        $xoopsTpl->assign('redirect_message', $_SESSION['redirect_message']);
        unset($_SESSION['redirect_message']);
    }

    /** @var XoopsConfigHandler $config_handler */
    $config_handler = xoops_getHandler('config');
    $criteria       = new CriteriaCompo(new Criteria('conf_modid', 0));
    $criteria->add(new Criteria('conf_catid', XOOPS_CONF_METAFOOTER));
    $config = $config_handler->getConfigs($criteria, true);
    foreach (array_keys($config) as $i) {
        $name  = $config[$i]->getVar('conf_name', 'n');
        // Installed defaults are stored as language keys; show them in the request language.
        $value = XoopsLabelResolver::resolveInstallDefault((string) $config[$i]->getVar('conf_value', 'n'));
        // limited substitutions for {X_SITEURL} and {X_YEAR}
        if ($name === 'footer' || $name === 'meta_copyright') {
            $value = str_replace('{X_SITEURL}', XOOPS_URL . '/', $value);
            $value = str_replace('{X_YEAR}', date('Y', time()), $value);
        }
        if (substr($name, 0, 5) === 'meta_') {
            $xoopsTpl->assign("xoops_$name", htmlspecialchars($value, ENT_QUOTES | ENT_HTML5));
        } else {
            // prefix each tag with 'xoops_'
            $xoopsTpl->assign("xoops_$name", $value);
        }
    }
    $xoopsTpl->debugging      = false;
    $xoopsTpl->debugging_ctrl = 'none';
    $xoopsTpl->caching        = 0;
    // handle error and transition to tpl naming convention
    if ($xoopsTpl->templateExists('db:system_siteclosed.tpl')) {
        $xoopsTpl->display('db:system_siteclosed.tpl');
    } elseif ($xoopsTpl->templateExists('db:system_siteclosed.html')) {
        $xoopsTpl->display('db:system_siteclosed.html');
    } else {
        echo $xoopsConfig['closesite_text'];
    }
    exit();
}
unset($allowed, $group);

return true;
