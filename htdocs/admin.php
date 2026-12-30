<?php
/**
 * XOOPS admin file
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
 */

use Xmf\Request;

$xoopsOption['pagetype'] = 'admin';

include __DIR__ . '/mainfile.php';
include_once $GLOBALS['xoops']->path('include/cp_functions.php');
/**
 * Admin Authentication
 */
if ($xoopsUser) {
    if (!$xoopsUser->isAdmin(-1)) {
        redirect_header('index.php', 2, _AD_NORIGHT);
    }
} else {
    redirect_header('index.php', 2, _AD_NORIGHT);
}

if (1 === Request::getInt('composer_updates', 0, 'POST')) {
    // The inline debug panel would append HTML to the JSON response.
    $xoopsLogger->activated = false;
    $token = Request::getString('XOOPS_COMPOSER_UPDATES_REQUEST', '', 'POST');
    if ('' === $token || !$xoopsSecurity->check(false, $token, 'XOOPS_COMPOSER_UPDATES')) {
        http_response_code(403);
        exit;
    }

    // Release metadata requests should not lock the administrator's other tabs.
    session_write_close();
    require_once XOOPS_ROOT_PATH . '/modules/system/themes/ComposerInfo.php';
    try {
        $updates = ComposerInfo::refreshUpdates();
    } catch (\Throwable $e) {
        $xoopsLogger->log('warning', 'Composer release check unavailable.', ['exception' => $e]);
        $updates = ['complete' => false, 'updates' => []];
    }
    header('Cache-Control: no-store');
    if (str_contains(Request::getString('HTTP_ACCEPT', '', 'SERVER'), 'application/json')) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($updates, JSON_THROW_ON_ERROR);
    } else {
        header('Location: ' . XOOPS_URL . '/admin.php#composer-packages', true, 303);
    }
    exit;
}

xoops_cp_header();
// ###### Output warn messages for security ######
/**
 * Error warning messages
 */
// Define Stylesheet
$xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
// Not one of the warnings that can be switched off: the module does not work.
foreach (XoopsPreload::getInstance()->getFailedModules() as $failedModule => $failedReason) {
    xoops_error(sprintf(
        _AD_WARNING_MODULE_FAILED,
        htmlspecialchars($failedModule, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        htmlspecialchars(str_replace(XOOPS_ROOT_PATH, '', $failedReason), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
    ));
    echo '<br>';
}
if (!isset($xoopsConfig['admin_warnings_enable']) || $xoopsConfig['admin_warnings_enable']) {
    // The warnings are findings of the diagnostics collector (class/diagnostics),
    // printed with the same texts and in the same order as before. The checks
    // themselves, and many more, are on the Support Snapshot page.
    try {
        require_once XOOPS_ROOT_PATH . '/class/diagnostics/autoload.php';
        $diagnosticsContext  = \Xoops\Diagnostics\ContextFactory::fromXoops(false);
        // No time budget here: a slow file system must not make a warning disappear
        // that the dashboard has always shown.
        $diagnosticsFindings = (new \Xoops\Diagnostics\Collector(0.0))->run(
            $diagnosticsContext,
            \Xoops\Diagnostics\CheckRegistry::legacyBannerChecks($diagnosticsContext)
        );
        // The id lets an admin theme show these notes together. Other messages stay outside.
        echo '<div id="xo-security-notes">' . (new \Xoops\Diagnostics\Render\LegacyBannerRenderer())->render($diagnosticsFindings) . '</div>';
        $diagnosticsCritical = 0;
        $diagnosticsWarning  = 0;
        foreach ($diagnosticsFindings as $diagnosticsFinding) {
            if (\Xoops\Diagnostics\Severity::Critical === $diagnosticsFinding->severity) {
                ++$diagnosticsCritical;
            } elseif (\Xoops\Diagnostics\Severity::Warning === $diagnosticsFinding->severity) {
                ++$diagnosticsWarning;
            }
        }
        // The link only where it leads somewhere: the section is switched on and
        // this administrator may open it. The warnings above do not depend on either.
        $diagnosticsActive = xoops_getModuleOption('active_snapshot', 'system');
        $diagnosticsLink   = (false === $diagnosticsActive || (bool) $diagnosticsActive) && is_object($xoopsUser);
        if ($diagnosticsLink) {
            $diagnosticsSystem = xoops_getHandler('module')->getByDirname('system');
            $diagnosticsLink   = is_object($diagnosticsSystem) && xoops_getHandler('groupperm')->checkRight(
                'system_admin',
                21, // XOOPS_SYSTEM_SNAPSHOT, defined in modules/system/constants.php
                $xoopsUser->getGroups(),
                (int) $diagnosticsSystem->getVar('mid')
            );
        }
        if ($diagnosticsLink && $diagnosticsCritical + $diagnosticsWarning > 0) {
            xoops_loadLanguage('admin/snapshot', 'system');
            echo '<p id="xo-security-link"><a href="' . XOOPS_URL . '/modules/system/admin.php?fct=snapshot">'
                . htmlspecialchars(sprintf(
                    defined('_AM_SYSTEM_SNAPSHOT_DASHBOARD') ? _AM_SYSTEM_SNAPSHOT_DASHBOARD : 'Critical: %1$d, warnings: %2$d. Open the Support Snapshot',
                    $diagnosticsCritical,
                    $diagnosticsWarning
                ), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</a></p>';
        }
        unset($diagnosticsContext, $diagnosticsFindings, $diagnosticsFinding, $diagnosticsCritical, $diagnosticsWarning, $diagnosticsActive, $diagnosticsLink, $diagnosticsSystem);
    } catch (\Throwable $diagnosticsError) {
        // Never let the report take the dashboard down, and never fail silently.
        xoops_error('The site checks could not run (' . htmlspecialchars(get_class($diagnosticsError), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ').');
        echo '<br>';
    }
}

$xoopsorgnews = Request::getInt('xoopsorgnews', 0, 'GET');
if ($xoopsorgnews !== 0 && !function_exists('xml_parser_create')) {
    xoops_warning(_AD_WARNING_NO_XML);
    echo '<br>';
    $xoopsorgnews = 0;
}

if ($xoopsorgnews !== 0) {
    // Multiple feeds
    $myts     = \MyTextSanitizer::getInstance();
    $rssurl   = [];
    $rssurl[] = 'https://xoops.org/modules/publisher/backend.php';
    if ($URLs = include $GLOBALS['xoops']->path('language/' . xoops_getConfigOption('language') . '/backend.php')) {
        $rssurl = array_unique(array_merge($URLs, $rssurl));
    }
    $rssfile = 'adminnews-' . xoops_getConfigOption('language');
    xoops_load('XoopsCache');
    $items = [];
    if (!$items = XoopsCache::read($rssfile)) {
        XoopsLoad::load('xoopshttpget');
        require_once $GLOBALS['xoops']->path('class/xml/rss/xmlrss2parser.php');

        xoops_load('XoopsLocal');
        $cnt    = 0;
        foreach ($rssurl as $url) {
            try {
                $httpGet = new XoopsHttpGet($url);
            } catch (\RuntimeException $e) {
                echo htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '<br>';
                break;
            }
            $rssdata    = $httpGet->fetch();
            if (false === $rssdata) {
                echo htmlspecialchars((string) $httpGet->getError(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '<br>';
            } else {
                $rss2parser = new XoopsXmlRss2Parser($rssdata);
                if (false !== $rss2parser->parse()) {
                    $_items = & $rss2parser->getItems();
                    $count = count($_items);
                    for ($i = 0; $i < $count; ++$i) {
                        $_items[$i]['title'] = XoopsLocal::convert_encoding($_items[$i]['title'], _CHARSET, 'UTF-8');
                        $_items[$i]['description'] = XoopsLocal::convert_encoding($_items[$i]['description'], _CHARSET, 'UTF-8');
                        $items[(string) strtotime($_items[$i]['pubdate']) . '-' . (string) ($cnt++)] = $_items[$i];
                    }
                } else {
                    echo $rss2parser->getErrors();
                }
            }
        }
        //krsort($items);
        XoopsCache::write($rssfile, $items, 86400);
    }
    if ($items != '') {
        // Feed links land in href attributes; only http(s) may reach the admin
        // page, and a rejected URL renders as plain text rather than an empty href.
        $feedLink = static function ($url, string $text, string $extra = ''): string {
            $url = trim((string) $url);
            if (!preg_match('#^https?://#i', $url)) {
                return $text;
            }

            return '<a href="' . htmlspecialchars($url, ENT_QUOTES | ENT_HTML5) . '" rel="external"' . $extra . '>' . $text . '</a>';
        };
        $ret = '<table id="xoopsorgnews" class="outer width100">';
        foreach (array_keys($items) as $i) {
            $ret .= '<tr class="head"><td>' . $feedLink($items[$i]['link'], htmlspecialchars($items[$i]['title'], ENT_QUOTES | ENT_HTML5));
            $ret .= ' (' . htmlspecialchars($items[$i]['pubdate'], ENT_QUOTES | ENT_HTML5) . ')</td></tr>';
            if ($items[$i]['description'] != '') {
                // Remote feed body (xoops.org). Trusted, but a compromised or
                // MITM feed could otherwise script the admin session — strip
                // markup so only plain text reaches the admin page.
                $ret .= '<tr><td class="odd">' . strip_tags((string) $items[$i]['description']);
                if (!empty($items[$i]['guid'])) {
                    $ret .= '&nbsp;&nbsp;' . $feedLink($items[$i]['guid'], _MORE, ' title=""');
                }
                $ret .= '</td></tr>';
            } elseif ($items[$i]['guid'] != '') {
                $ret .= '<tr><td class="even aligntop"></td><td colspan="2" class="odd">' . $feedLink($items[$i]['guid'], _MORE) . '</td></tr>';
            }
        }
        $ret .= '</table>';
        echo $ret;
    }
}
xoops_cp_footer();
