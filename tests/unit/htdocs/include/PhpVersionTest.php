<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
#[CoversNothing]
final class PhpVersionTest extends TestCase
{
    #[Test]
    public function theMessageAsksForTheVersionThatTheLibrariesNeed(): void
    {
        $needed = json_decode((string) file_get_contents(dirname(XOOPS_ROOT_PATH) . '/composer.dist.json'), true, 512, JSON_THROW_ON_ERROR)['require']['php'];
        $this->assertSame(1, preg_match('/^\^(\d+)\.(\d+)/', $needed, $version));

        $source = (string) file_get_contents(XOOPS_ROOT_PATH . '/include/phpversion.php');
        $this->assertStringContainsString(sprintf('PHP_VERSION_ID < %d%02d00', $version[1], $version[2]), $source);
        $this->assertStringContainsString("needs PHP {$version[1]}.{$version[2]} or later</h1>", $source);
    }

    #[Test]
    public function theCheckRunsBeforeTheLibrariesAreLoaded(): void
    {
        foreach (['/include/common.php' => '/class/xoopsload.php', '/install/include/common.inc.php' => '/vendor/autoload.php'] as $file => $later) {
            $source = (string) file_get_contents(XOOPS_ROOT_PATH . $file);
            $check  = strpos($source, "/include/phpversion.php';");
            $this->assertIsInt($check, $file);
            $this->assertLessThan(strpos($source, $later), $check, $file);
        }
    }

    #[Test]
    public function nothingHappensOnThisVersion(): void
    {
        $this->expectOutputString('');
        require XOOPS_ROOT_PATH . '/include/phpversion.php';
    }
}
