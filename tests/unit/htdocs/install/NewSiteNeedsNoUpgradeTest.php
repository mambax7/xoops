<?php
/**
 * A new site has no open steps in the upgrade wizard
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Test
 * @package   installer
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace install;

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The installer and the package leave nothing for the wizard to do.
 */
#[CoversFunction('install_markTemplatesClean')]
class NewSiteNeedsNoUpgradeTest extends TestCase
{
    #[Test]
    public function installerStoresTheTextKeyOfEveryEditor(): void
    {
        $installer = (string) file_get_contents(XOOPS_ROOT_PATH . '/install/include/makedata.php');
        $registries = glob(XOOPS_ROOT_PATH . '/class/xoopseditor/*/editor_registry.php') ?: [];
        self::assertNotSame([], $registries);

        foreach ($registries as $registry) {
            $editor = basename(dirname($registry));
            if (preg_match("/'title'\s*=>\s*(_XOOPS_EDITOR_\w+)/", (string) file_get_contents($registry), $title)) {
                self::assertMatchesRegularExpression("/'" . $editor . "'\s*=>\s*'" . $title[1] . "'/", $installer, $editor);
            }
        }
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function installerWritesTheMarkerThatTheWizardLooksFor(): void
    {
        require_once XOOPS_ROOT_PATH . '/install/include/functions.php';
        $folder = sys_get_temp_dir() . '/xo' . bin2hex(random_bytes(4));
        mkdir($folder . '/data', 0777, true);
        mkdir($folder . '/caches/smarty_compile', 0777, true);
        touch($folder . '/caches/smarty_compile/index.php');
        touch($folder . '/caches/smarty_compile/old.tpl.php');

        try {
            install_markTemplatesClean($folder);
            install_markTemplatesClean($folder . '/missing');
            $marker = array_map(basename(...), glob($folder . '/data/*') ?: []);
            self::assertCount(1, $marker);
            $wizard = (string) file_get_contents(dirname(XOOPS_ROOT_PATH) . '/upgrade/upd_2.7.0-to-2.7.1/index.php');
            self::assertStringContainsString("'/" . $marker[0] . "'", $wizard);
            self::assertSame(['index.php'], array_map(basename(...), glob($folder . '/caches/smarty_compile/*') ?: []));
            self::assertStringContainsString(
                'install_markTemplatesClean(XOOPS_VAR_PATH);',
                (string) file_get_contents(XOOPS_ROOT_PATH . '/install/page_end.php'),
            );
        } finally {
            array_map('unlink', array_merge(glob($folder . '/data/*') ?: [], glob($folder . '/caches/smarty_compile/*') ?: []));
            array_map('rmdir', [$folder . '/caches/smarty_compile', $folder . '/caches', $folder . '/data', $folder]);
        }
    }
}
