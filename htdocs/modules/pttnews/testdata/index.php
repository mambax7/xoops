<?php

declare(strict_types=1);

/**
 * Target of the ModuleTools sample-data buttons on the dashboard.
 * Import and Clear delete every article, so both go through a confirmation form.
 */

use Xmf\Request;
use Xoops\ModuleTools\Common\TestdataButtons;
use XoopsModules\Pttnews\SchemaManager;

require dirname(__DIR__) . '/admin/admin_header.php';
// The button labels and messages live in the ModuleTools package catalog.
\Xoops\ModuleTools\Internal\PackageLanguage::load('common', (string) ($xoopsConfig['language'] ?? 'english'));

$op        = Request::getCmd('op', '', Request::getMethod() === 'POST' ? 'POST' : 'GET');
$dashboard = $helper->url('admin/index.php');
$labels    = [
    'load'  => ['_CO_MTOOLS_LOAD_SAMPLEDATA_CONFIRM', '_CO_MTOOLS_LOAD_SAMPLEDATA_SUCCESS'],
    'clear' => ['_CO_MTOOLS_CLEAR_SAMPLEDATA_CONFIRM', '_CO_MTOOLS_CLEAR_SAMPLEDATA_OK'],
    'save'  => ['', '_CO_MTOOLS_SAVE_SAMPLEDATA_SUCCESS'],
];
if (!isset($labels[$op])) {
    redirect_header($dashboard, 2, _AM_PTTNEWS_NONE);
}
if (!TestdataButtons::isAuthorizedRequest()) {
    redirect_header($dashboard, 3, implode('<br>', $GLOBALS['xoopsSecurity']->getErrors()) ?: _NOPERM);
}

[$confirm, $success] = $labels[$op];
if ('' !== $confirm && !Request::hasVar('ok', 'POST')) {
    xoops_cp_header();
    xoops_confirm(['op' => $op, 'ok' => 1], 'index.php', constant($confirm), constant('_CO_MTOOLS_CONFIRM'));
    xoops_cp_footer();
    exit;
}

try {
    $schema = new SchemaManager();
    match ($op) {
        'load'  => $schema->replaceSamples(),
        'clear' => $schema->clearContent(),
        'save'  => $schema->exportSamples(),
    };
    redirect_header($dashboard, 2, constant($success));
} catch (Throwable $exception) {
    redirect_header($dashboard, 3, $exception->getMessage());
}
