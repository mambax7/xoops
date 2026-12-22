<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MultilingualLabelArchitectureTest extends TestCase
{
    #[Test]
    public function blockRenderingEscapesResolvedTitlesAndPersistenceKeepsRawNames(): void
    {
        $theme = file_get_contents(XOOPS_ROOT_PATH . '/class/theme_blocks.php');
        $admin = file_get_contents(XOOPS_ROOT_PATH . '/modules/system/admin/blocksadmin/main.php');

        self::assertIsString($theme);
        self::assertStringContainsString("\$xobject->title('s')", $theme);
        self::assertIsString($admin);
        self::assertStringContainsString("\$block->rawName('n')", $admin);
        self::assertStringContainsString("\$arr[\$i]['name'] = \$blocks_arr[\$i]->name('s');", $admin);
        self::assertStringContainsString("\$arr[\$i]['title'] = \$blocks_arr[\$i]->title('s');", $admin);
        self::assertStringNotContainsString('$name = $block->name();', $admin);
    }

    #[Test]
    public function modulePersistenceUsesAnExplicitRawAccessor(): void
    {
        $module = file_get_contents(XOOPS_ROOT_PATH . '/kernel/module.php');
        $admin = file_get_contents(XOOPS_ROOT_PATH . '/modules/system/admin/modulesadmin/modulesadmin.php');

        self::assertIsString($module);
        self::assertStringContainsString('public function getVar($key, ?string $format = null)', $module);
        self::assertStringContainsString('public function rawName(?string $format = null)', $module);
        self::assertIsString($admin);
        self::assertStringContainsString("\$module->rawName('n')", $admin);
    }

    #[Test]
    public function oneResolverAndOneMigratorOwnTheCrossCuttingBehavior(): void
    {
        $resolver = XOOPS_ROOT_PATH . '/class/language/LabelResolver.php';
        $migrator = XOOPS_ROOT_PATH . '/class/language/DatabaseLabelMigrator.php';
        $profile = file_get_contents(XOOPS_ROOT_PATH . '/modules/profile/include/functions.php');
        $system = file_get_contents(XOOPS_ROOT_PATH . '/modules/system/include/update.php');
        $upgrade = file_get_contents(XOOPS_ROOT_PATH . '/../upgrade/upd_2.7.4-to-2.8.0/index.php');

        self::assertFileExists($resolver);
        self::assertFileExists($migrator);
        $migratorSource = file_get_contents($migrator);
        self::assertIsString($migratorSource);
        self::assertStringContainsString('private function installedModules()', $migratorSource);
        self::assertStringNotContainsString('MODULE_KEYS', $migratorSource);
        self::assertIsString($profile);
        self::assertStringContainsString('XoopsLabelResolver::resolve', $profile);
        self::assertStringNotContainsString('str_starts_with($key', $profile);
        self::assertIsString($system);
        self::assertStringContainsString('new DatabaseLabelMigrator(', $system);
        self::assertStringNotContainsString('system_language_label_keys_update_legacy', $system);
        self::assertIsString($upgrade);
        self::assertStringContainsString("'labelkeys'", $upgrade);
        self::assertStringContainsString('function check_labelkeys()', $upgrade);
        self::assertStringContainsString('function apply_labelkeys()', $upgrade);
        self::assertStringContainsString('new DatabaseLabelMigrator(', $upgrade);
    }
}
