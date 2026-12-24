<?php

declare(strict_types=1);

/**
 * System section: Support Snapshot
 *
 * Read-only. This page changes no setting, stores nothing and makes no
 * request to another server.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

use Xmf\Request;
use Xoops\Diagnostics\Collector;
use Xoops\Diagnostics\ContextFactory;
use Xoops\Diagnostics\Format\SnapshotDiff;
use Xoops\Diagnostics\Format\SnapshotFormatException;
use Xoops\Diagnostics\Format\SnapshotReader;
use Xoops\Diagnostics\Render\BbcodeRenderer;
use Xoops\Diagnostics\Render\HtmlRenderer;
use Xoops\Diagnostics\Render\JsonRenderer;
use Xoops\Diagnostics\Render\MarkdownRenderer;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

if (!is_object($xoopsUser) || !is_object($xoopsModule) || !$xoopsUser->isAdmin($xoopsModule->mid())) {
    exit(_NOPERM);
}

// Tolerant of a System module that has not been updated yet: the preference
// does not exist then, and the page stays reachable.
$snapshotActive = xoops_getModuleOption('active_snapshot', 'system');
if (false !== $snapshotActive && !(bool) $snapshotActive) {
    redirect_header('admin.php', 2, _AM_SYSTEM_NOTACTIVE);
}

require_once XOOPS_ROOT_PATH . '/class/diagnostics/autoload.php';

$snapshot = (new Collector())->snapshot(ContextFactory::fromXoops());
$exports  = [
    'json'     => (new JsonRenderer())->render($snapshot),
    'markdown' => (new MarkdownRenderer())->render($snapshot),
    'bbcode'   => (new BbcodeRenderer())->render($snapshot),
];

// Compare a pasted earlier snapshot with the current one. Nothing is stored.
$comparison = null;
if ('POST' === Request::getMethod() && 'compare' === Request::getCmd('op', '', 'POST')) {
    // Read raw: the text is only ever passed to json_decode(), and input
    // filtering would alter it.
    $pasted     = trim(Request::getText('previous', '', 'POST'));
    $comparison = ['pasted' => $pasted];
    if (!$GLOBALS['xoopsSecurity']->check()) {
        $comparison['error'] = implode(' ', $GLOBALS['xoopsSecurity']->getErrors());
    } elseif ('' === $pasted) {
        $comparison['error'] = _AM_SYSTEM_SNAPSHOT_L_COMPARE_EMPTY;
    } else {
        try {
            $reader                = new SnapshotReader();
            $comparison['changes'] = (new SnapshotDiff())->compare($reader->read($pasted), $reader->read($exports['json']));
        } catch (SnapshotFormatException $exception) {
            $comparison['error'] = $exception->getMessage();
        } catch (\Throwable) {
            // Whatever a pasted text does to the comparison, the page answers with a message.
            $comparison['error'] = _AM_SYSTEM_SNAPSHOT_L_COMPARE_INVALID;
        }
    }
}

$labels = [];
foreach (get_defined_constants(true)['user'] ?? [] as $name => $value) {
    if (str_starts_with($name, '_AM_SYSTEM_SNAPSHOT_L_') && is_string($value)) {
        $labels[strtolower(substr($name, strlen('_AM_SYSTEM_SNAPSHOT_L_')))] = $value;
    }
}

xoops_cp_header();
$xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
$xoBreadCrumb->addLink(_AM_SYSTEM_CONFIG, XOOPS_URL . '/modules/system/admin.php');
$xoBreadCrumb->addLink(_AM_SYSTEM_SNAPSHOT);
$xoBreadCrumb->render();

echo (new HtmlRenderer($labels))->render(
    $snapshot,
    XOOPS_URL,
    $exports,
    XOOPS_URL . '/modules/system/admin.php?fct=snapshot',
    $GLOBALS['xoopsSecurity']->getTokenHTML(),
    $comparison,
);

xoops_cp_footer();
