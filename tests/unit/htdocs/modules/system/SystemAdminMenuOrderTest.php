<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/modules/system/include/adminmenu.php';

/**
 * A System section can ask for its place in the admin menu with 'menu_after'.
 */
final class SystemAdminMenuOrderTest extends TestCase
{
    private const FILES = [0 => 'avatars', 3 => 'preferences', 4 => 'smilies', 5 => 'snapshot', 6 => 'users'];

    /** @return array<int, array{title: string}> */
    private static function menu(): array
    {
        return array_map(static fn (string $file): array => ['title' => $file], self::FILES);
    }

    /** @param array<int, array{title: string}> $menu */
    private static function titles(array $menu): array
    {
        return array_values(array_column($menu, 'title'));
    }

    #[Test]
    public function aSectionIsListedRightAfterTheOneItNames(): void
    {
        $menu = system_adminmenu_apply_menu_after(self::menu(), self::FILES, [5 => 'preferences']);

        self::assertSame(['avatars', 'preferences', 'snapshot', 'smilies', 'users'], self::titles($menu));
        self::assertSame('snapshot', $menu[5]['title']);
    }

    #[Test]
    public function aSectionThatNamesItselfOrAnUnknownSectionStaysInTheMenu(): void
    {
        $expected = ['avatars', 'preferences', 'smilies', 'snapshot', 'users'];

        self::assertSame($expected, self::titles(system_adminmenu_apply_menu_after(self::menu(), self::FILES, [5 => 'snapshot'])));
        self::assertSame($expected, self::titles(system_adminmenu_apply_menu_after(self::menu(), self::FILES, [5 => 'nowhere'])));
        // The named section exists but is not in this administrator's menu.
        $withoutPreferences = self::menu();
        unset($withoutPreferences[3]);
        self::assertSame(
            ['avatars', 'smilies', 'snapshot', 'users'],
            self::titles(system_adminmenu_apply_menu_after($withoutPreferences, self::FILES, [5 => 'preferences'])),
        );
    }

    #[Test]
    public function theAdminThemesUseTheSharedFunction(): void
    {
        foreach (['default', 'modern'] as $theme) {
            $source = (string) file_get_contents(XOOPS_ROOT_PATH . '/modules/system/themes/' . $theme . '/menu.php');
            self::assertStringContainsString('system_adminmenu_apply_menu_after(', $source, $theme);
        }
    }

    #[Test]
    public function theWebmasterPermissionIsCheckedInTheTableBeforeItIsSeeded(): void
    {
        $source = (string) file_get_contents(XOOPS_ROOT_PATH . '/modules/system/include/update.php');
        $start  = strpos($source, 'function system_snapshot_seed_admin_permission');
        self::assertIsInt($start);
        // Without the fifth argument checkRight() says yes for webmasters and the row is never written.
        self::assertStringContainsString("checkRight('system_admin', \$category, \$groupId, \$moduleId, false)", substr($source, $start, 900));
    }

    #[Test]
    public function theInstallerSwitchesEverySystemSectionOn(): void
    {
        // The menus leave out a section whose active_ preference does not exist.
        $installer = (string) file_get_contents(XOOPS_ROOT_PATH . '/install/include/makedata.php');
        $sections  = array_map(static fn(string $file): string => basename(dirname($file)), glob(XOOPS_ROOT_PATH . '/modules/system/admin/*/xoops_version.php') ?: []);
        self::assertContains('snapshot', $sections);
        foreach ($sections as $section) {
            self::assertStringContainsString("'active_" . $section . "'", $installer, $section);
        }
    }

    #[Test]
    public function theInstallerGrantsWebmastersEverySystemSection(): void
    {
        preg_match_all("/define\\('XOOPS_SYSTEM_[A-Z_]+',\\s*(\\d+)\\);/", (string) file_get_contents(XOOPS_ROOT_PATH . '/modules/system/constants.php'), $sections);
        $highest = max(array_map('intval', $sections[1]));
        self::assertGreaterThanOrEqual(21, $highest);

        // A new site is not installed through the System module's install hook: the installer writes the rows itself.
        $installer = (string) file_get_contents(XOOPS_ROOT_PATH . '/install/include/makedata.php');
        self::assertStringContainsString('$sysAdminItem <= ' . $highest . ';', $installer);
    }
}
