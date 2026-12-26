<?php
/**
 * Tests for the read-only files at the end of the installation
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
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * mainfile.php and secure.php are read-only after the installation (issue #1773).
 */
#[CoversFunction('install_protectFiles')]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class InstallerProtectFilesTest extends TestCase
{
    #[Test]
    public function existingFilesBecomeReadOnlyAndMissingOnesAreSkipped(): void
    {
        require_once XOOPS_ROOT_PATH . '/install/include/functions.php';
        $file = (string) tempnam(sys_get_temp_dir(), 'xo');

        try {
            chmod($file, 0644);
            install_protectFiles($file . '-missing', $file);
            clearstatcache();
            self::assertSame(0444, fileperms($file) & 0777);
            self::assertFileDoesNotExist($file . '-missing');
        } finally {
            chmod($file, 0644);
            unlink($file);
        }
    }
}
