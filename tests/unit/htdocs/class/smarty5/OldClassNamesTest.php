<?php
/**
 * Class names of Smarty 3 and 4 in modules.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   class
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** A module that names the classes of Smarty 3 and 4 works with the template engine of today. */
final class OldClassNamesTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testOldNamesMeanTheCurrentClasses(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/template.php';

        // As a module writes it: a type declaration does not load a class.
        $render = static fn (Smarty $tpl): string => $tpl::class;
        $tpl    = (new ReflectionClass(XoopsTpl::class))->newInstanceWithoutConstructor();

        self::assertSame(XoopsTpl::class, $render($tpl));
        self::assertTrue(is_a(\Smarty\Template::class, 'Smarty_Internal_Template', true));

        try {
            throw new \Smarty\Exception('Unable to load template');
        } catch (SmartyException $e) {
            self::assertSame('Unable to load template', $e->getMessage());
        }
    }
}
