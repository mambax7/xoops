<?php
/**
 * Tests for system_language_label() and its use in the Preferences and module screens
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

namespace Tests\Unit\Modules\System;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Configuration categories, titles, descriptions and option labels come from database rows
 * that module manifests fill. Only a language constant (`_UPPER_CASE`) is translated; any
 * other name, including another constant's, stays literal. The constants are defined by this
 * test only.
 */
final class SystemLanguageLabelTest extends TestCase
{
    private const HELPER = XOOPS_ROOT_PATH . '/modules/system/include/language_label.php';

    public static function setUpBeforeClass(): void
    {
        if (is_file(self::HELPER)) {
            require_once self::HELPER;
        }
        foreach ([
            'XOOPS_SYSTEM_LABEL_TEST_OTHER' => 'value that is not a label',
            '_SYSTEM_LABEL_TEST_TITLE'      => 'Translated title',
            '_SYSTEM_LABEL_TEST_INT'        => 123,
        ] as $name => $value) {
            if (!defined($name)) {
                define($name, $value);
            }
        }
    }

    /** @return iterable<string, array{mixed, ?string}> */
    public static function labels(): iterable
    {
        yield 'language constant'          => ['_SYSTEM_LABEL_TEST_TITLE', 'Translated title'];
        yield 'other constant'             => ['XOOPS_SYSTEM_LABEL_TEST_OTHER', null];
        yield 'non-string constant'        => ['_SYSTEM_LABEL_TEST_INT', null];
        yield 'undefined language name'    => ['_SYSTEM_LABEL_TEST_UNDEFINED', null];
        yield 'plain text'                 => ['Site name', null];
        yield 'trailing newline'           => ["_SYSTEM_LABEL_TEST_TITLE\n", null];
        yield 'integer'                    => [123, null];
        yield 'null'                       => [null, null];
    }

    #[Test]
    #[DataProvider('labels')]
    public function onlyLanguageConstantsAreResolved(mixed $label, ?string $expected): void
    {
        self::assertTrue(function_exists('system_language_label'), 'system_language_label() is missing');
        self::assertSame($expected, system_language_label($label));
    }

    /**
     * The controllers cannot run in a unit test, so the lookups are pinned on the source:
     * no constant name taken from a variable is resolved without the helper.
     *
     * @return iterable<string, array{string}>
     */
    public static function controllers(): iterable
    {
        yield 'preferences' => ['modules/system/admin/preferences/main.php'];
        yield 'modules'     => ['modules/system/admin/modulesadmin/modulesadmin.php'];
    }

    #[Test]
    #[DataProvider('controllers')]
    public function controllersResolveNamesOnlyThroughTheHelper(string $file): void
    {
        $source = (string) file_get_contents(XOOPS_ROOT_PATH . '/' . $file);
        self::assertSame(0, preg_match_all('/\b(?:defined|constant)\s*\(\s*\$/', $source, $m), $file . ': ' . implode(', ', $m[0]));
        self::assertStringContainsString('system_language_label(', $source);
    }
}
