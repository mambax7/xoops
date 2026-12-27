<?php
/**
 * What a module asks for, and what the site has.
 *
 * @category  Tests
 * @package   XOOPS
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class XoopsModuleRequirementsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        defined('XOOPS_VERSION') || require_once XOOPS_ROOT_PATH . '/include/version.php';
        require_once XOOPS_ROOT_PATH . '/kernel/object.php';
        require_once XOOPS_ROOT_PATH . '/kernel/module.php';
    }

    private static function module(array $info): \XoopsModule
    {
        $module = new \XoopsModule();
        $module->modinfo = $info + ['name' => 'Example', 'dirname' => 'example'];

        return $module;
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function modules(): iterable
    {
        yield 'asks for nothing' => [[], []];
        yield 'empty' => [['min_php' => '', 'min_xoops' => null], []];
        yield 'no text' => [['min_php' => ['8.4'], 'min_xoops' => ['2.8.0']], []];
        yield 'this PHP' => [['min_php' => PHP_VERSION], []];
        yield 'older site is enough' => [['min_php' => '7.4', 'min_xoops' => '2.5.10'], []];
        yield 'newer PHP' => [['min_php' => '99.1'], ['PHP']];
        yield 'number' => [['min_php' => 99], ['PHP']];
        yield 'newer XOOPS' => [['min_xoops' => '99.0.0-Beta1', 'min_php' => '7.4'], ['XOOPS']];
        yield 'both' => [['min_xoops' => '99.0', 'min_php' => '99'], ['PHP', 'XOOPS']];
    }

    #[DataProvider('modules')]
    public function testFindsWhatIsMissing(array $info, array $expected): void
    {
        self::assertSame($expected, array_keys(self::module($info)->unmetRequirements()));
    }

    public function testAPreReleaseOfTheSameVersionIsEnough(): void
    {
        $found = trim(str_replace('XOOPS', '', XOOPS_VERSION));
        $base  = explode('-', $found)[0];

        self::assertSame([], self::module(['min_xoops' => $base])->unmetRequirements());
        self::assertSame([], self::module(['min_xoops' => $base . '-RC9'])->unmetRequirements());
    }

    public function testNamesBothVersions(): void
    {
        $xoops = trim(str_replace('XOOPS', '', XOOPS_VERSION));

        self::assertSame(
            ['PHP' => ['needed' => '99.1', 'found' => PHP_VERSION], 'XOOPS' => ['needed' => '99.0.0-Beta1', 'found' => $xoops]],
            self::module(['min_php' => ' 99.1 ', 'min_xoops' => '99.0.0-Beta1'])->unmetRequirements(),
        );
    }
}
