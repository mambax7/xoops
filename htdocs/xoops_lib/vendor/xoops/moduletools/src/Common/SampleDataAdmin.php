<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Common;

use Xmf\Module\Helper;
use Xmf\Request;
use Xoops\ModuleTools\Internal\PackageLanguage;
use Xoops\ModuleTools\Internal\SampleDataStore;
use Xoops\ModuleTools\Internal\Webmaster;

/** Shared dispatcher for modules that use the standard sample-data operations. */
final class SampleDataAdmin
{
    /** Get a translated label from the ModuleTools sample-data catalog. */
    public static function label(string $suffix, string $fallback = ''): string
    {
        return PackageLanguage::label('', $suffix, $fallback);
    }

    /**
     * Format the table engines reported by a sample-data operation.
     *
     * @param array<string, string|null> $engines
     */
    public static function engineList(array $engines): string
    {
        return SampleDataStore::engineList($engines);
    }

    /** Check membership in the site-wide Webmasters group. */
    public static function isWebmaster(): bool
    {
        return Webmaster::isCurrentUser();
    }

    public static function handleDashboardAction(Helper $helper): bool
    {
        $op = Request::getCmd('op', '', 'GET');
        if ($op !== 'hide_buttons' && $op !== 'show_buttons') {
            return false;
        }
        if (!self::isModuleAdministrator($helper)) {
            redirect_header($helper->url('admin/index.php'), 3, _NOPERM);
            return true;
        }

        if ($op === 'hide_buttons') {
            TestdataButtons::hideButtons($helper);
        } else {
            TestdataButtons::showButtons($helper);
        }
        return true;
    }

    public static function serve(Helper $helper): void
    {
        if (!self::isModuleAdministrator($helper)) {
            redirect_header($helper->url('admin/index.php'), 3, _NOPERM);
            return;
        }

        $helper->loadLanguage('admin');
        $sample = new TestdataSample($helper);
        $op = Request::getCmd('op', '', 'REQUEST');

        switch ($op) {
            case 'datasets':
            case 'generate':
                $html = $op === 'datasets' ? $sample->dataSets() : $sample->generateData();
                xoops_cp_header();
                echo $html;
                xoops_cp_footer();
                return;
            case 'save':
                $sample->saveData();
                return;
            case 'load':
            case 'clear':
                if (Request::getMethod() === 'POST' && Request::getInt('ok', 0, 'POST') === 1) {
                    if ($op === 'load') {
                        $sample->loadData();
                    } else {
                        $sample->clearData();
                    }
                    return;
                }

                $moduleName = strtoupper($helper->dirname());
                $key = $op === 'load' ? 'LOAD_SAMPLEDATA_CONFIRM' : 'CLEAR_SAMPLEDATA_CONFIRM';
                $default = $op === 'load'
                    ? 'Replace current records with the shipped sample data?'
                    : 'Clear all sample-data tables for this module?';
                $message = defined("_CO_{$moduleName}_{$key}")
                    ? (string) constant("_CO_{$moduleName}_{$key}")
                    : $default;
                xoops_cp_header();
                // A relative action keeps any path prefix that a reverse proxy strips from SCRIPT_NAME.
                $script = Output::localPath(basename(str_replace('\\', '/', Request::getString('SCRIPT_NAME', '', 'SERVER'))));
                xoops_confirm(['op' => $op, 'ok' => 1], $script, $message);
                xoops_cp_footer();
                return;
            default:
                redirect_header($helper->url('admin/index.php'), 1, '');
        }
    }

    private static function isModuleAdministrator(Helper $helper): bool
    {
        $user = self::runtimeUser();
        $module = $helper->getModule();
        if (!$user instanceof \XoopsUser || !$module instanceof \XoopsModule) {
            return false;
        }

        $moduleId = (int) $module->getVar('mid');
        return $moduleId > 0 && $user->isAdmin($moduleId);
    }

    /** @legacy-global-accessor */
    private static function runtimeUser(): mixed
    {
        return $GLOBALS['xoopsUser'] ?? null;
    }
}
