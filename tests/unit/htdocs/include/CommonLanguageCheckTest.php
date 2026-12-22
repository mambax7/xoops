<?php
/**
 * Tests for the site-language check in include/common.php
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   core
 * @since     2.7.5
 */

declare(strict_types=1);

namespace Tests\Unit\Include;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A language-switching preload may set the site language on core.include.common.language.
 * Core then keeps the language only if it names a folder under language/, before anything
 * builds a path from it. common.php cannot be included in a unit test, so the order is
 * pinned on the source text; tests/integration/language/switcher.php drives it over HTTP.
 */
final class CommonLanguageCheckTest extends TestCase
{
    #[Test]
    public function theLanguageIsCheckedAfterTheLanguageEventAndBeforeItIsUsed(): void
    {
        $source = (string) file_get_contents(XOOPS_ROOT_PATH . '/include/common.php');
        $event  = strpos($source, "triggerEvent('core.include.common.language')");
        $check  = strpos($source, "is_dir(XOOPS_ROOT_PATH . '/language/' . \$xoopsConfig['language'])");
        $first  = strpos($source, "xoops_loadLanguage('global')");

        self::assertNotFalse($event, 'language event');
        self::assertNotFalse($check, 'language folder check');
        self::assertNotFalse($first, 'first language load');
        self::assertTrue($event < $check && $check < $first, 'the check sits between the event and the first language load');
        self::assertSame(1, substr_count($source, "\$xoopsConfig['language'] = 'english';"), 'one fallback assignment');

        // Nothing between the event and the check reads the language.
        $between = substr($source, $event, $check - $event);
        self::assertSame(1, substr_count($between, "\$xoopsConfig['language']"), 'only the check itself reads the language before it is checked');
    }
}
