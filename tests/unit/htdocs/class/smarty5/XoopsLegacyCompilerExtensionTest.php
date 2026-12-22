<?php
/**
 * Smarty 5 regression tests for released XOOPS compiler-tag syntax.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

declare(strict_types=1);

namespace Tests\Unit\Class\Smarty5;

use PHPUnit\Framework\TestCase;
use Smarty\Smarty;
use Xoops\Core\Smarty\XoopsLegacyCompilerExtension;

final class XoopsLegacyCompilerExtensionTest extends TestCase
{
    private mixed $previousXoops;

    protected function setUp(): void
    {
        $this->previousXoops = $GLOBALS['xoops'] ?? null;
        require_once XOOPS_ROOT_PATH . '/class/smarty5/XoopsLegacyCompilerExtension.php';
        require_once XOOPS_ROOT_PATH . '/class/smarty3_plugins/compiler.xoAppUrl.php';
    }

    protected function tearDown(): void
    {
        if (null === $this->previousXoops) {
            unset($GLOBALS['xoops']);
        } else {
            $GLOBALS['xoops'] = $this->previousXoops;
        }
    }

    public function testCamelCaseTagWithPositionalArgumentCompilesOnSmartyFive(): void
    {
        $GLOBALS['xoops'] = new class {
            public function url(string $path): string
            {
                return 'https://example.test/' . ltrim($path, '/');
            }
        };

        $smarty = new Smarty();
        $smarty->setLeftDelimiter('<{');
        $smarty->setRightDelimiter('}>');
        $smarty->addExtension(new XoopsLegacyCompilerExtension([
            'xoappurl' => \smarty_compiler_xoAppUrl(...),
        ]));

        self::assertSame(
            'https://example.test/user.php',
            $smarty->fetch("string:<{xoAppUrl 'user.php'}>"),
        );
    }
}
