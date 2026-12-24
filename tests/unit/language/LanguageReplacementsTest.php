<?php
/*
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

declare(strict_types=1);

namespace language;

use kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;

require_once XOOPS_ROOT_PATH . '/class/language/LanguageCatalogs.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguageReplacements.php';

/**
 * Text replacements for language constants. Tests that define constants run in a
 * process of their own.
 *
 * @category  Xoops
 * @package   Language
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(\XoopsLanguageReplacements::class)]
final class LanguageReplacementsTest extends KernelTestCase
{
    private string $language = '';

    private string $file = '';

    protected function setUp(): void
    {
        parent::setUp();
        // A language of its own, so no cache file of another test is read.
        $this->language = 'replace' . bin2hex(random_bytes(4));
        $this->file     = sys_get_temp_dir() . '/' . $this->language . '.php';
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['xoopsDB']);
        if (is_file($this->file)) {
            unlink($this->file);
        }
        foreach (glob(XOOPS_VAR_PATH . '/caches/i18n/overrides.*' . substr($this->language, -8) . '*.php') ?: [] as $cache) {
            unlink($cache);
        }
        parent::tearDown();
    }

    /** @param array<string, string> $texts text by key, for the core file "demo" */
    private function save(array $texts, string $domain = 'demo'): void
    {
        $rows = [];
        foreach ($texts as $key => $text) {
            $rows[] = ['dirname' => '', 'domain' => $domain, 'msg_key' => $key, 'value' => $text];
        }
        $database = $this->createMockDatabase();
        $database->method('query')->willReturn(['rows']);
        $database->method('isResultSet')->willReturn(true);
        $database->method('fetchArray')->willReturnCallback(static function () use (&$rows): array|false {
            return array_shift($rows) ?? false;
        });
        $GLOBALS['xoopsDB'] = $database;
    }

    private function load(string $name = 'demo'): void
    {
        \XoopsLanguageReplacements::begin($name, '', $this->language, [$this->file]);
        try {
            include $this->file;
        } finally {
            \XoopsLanguageReplacements::end();
        }
    }

    #[Test]
    #[RunInSeparateProcess]
    public function aReplacementWinsAndCausesNoWarning(): void
    {
        file_put_contents($this->file, "<?php define('_DEMO_NAME', 'Username'); define('_DEMO_OTHER', 'Other');");
        $this->save(['_DEMO_NAME' => 'Member name']);
        $warnings = [];
        set_error_handler(static function (int $type, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        try {
            $this->load();
        } finally {
            restore_error_handler();
        }

        self::assertSame('Member name', constant('_DEMO_NAME'));
        self::assertSame('Other', constant('_DEMO_OTHER'));
        self::assertSame([], $warnings);
    }

    #[Test]
    #[RunInSeparateProcess]
    public function otherErrorsStillReachThePreviousHandler(): void
    {
        define('_DEMO_TWICE', 'first');
        file_put_contents($this->file, "<?php define('_DEMO_NAME', 'a'); define('_DEMO_TWICE', 'b'); trigger_error('note', E_USER_NOTICE);");
        $this->save(['_DEMO_NAME' => 'x']);
        $seen = [];
        set_error_handler(static function (int $type, string $message) use (&$seen): bool {
            $seen[] = $message;

            return true;
        });
        try {
            $this->load();
            trigger_error('after', E_USER_NOTICE);
        } finally {
            restore_error_handler();
        }

        self::assertCount(3, $seen);
        self::assertStringStartsWith('Constant _DEMO_TWICE already defined', $seen[0]);
        self::assertSame(['note', 'after'], array_slice($seen, 1));
    }

    #[Test]
    #[RunInSeparateProcess]
    public function onlyKeysOfTheFileAreDefined(): void
    {
        file_put_contents($this->file, "<?php define('_CHARSET', 'UTF-8'); define('_DEMO_NAME', 'a');");
        $this->save(['_DEMO_FOREIGN' => 'x', '_CHARSET' => 'broken', 'not a key' => 'x', '_DEMO_NAME' => 'b']);
        $texts = \XoopsLanguageReplacements::texts('demo', '', $this->language);
        \XoopsLanguageReplacements::begin('demo', '', $this->language, [$this->file]);
        \XoopsLanguageReplacements::end();

        self::assertArrayNotHasKey('_CHARSET', $texts);
        self::assertFalse(defined('_DEMO_FOREIGN'));
        self::assertSame('b', constant('_DEMO_NAME'));
    }

    #[Test]
    public function theCoreDomainMeansTheGlobalFile(): void
    {
        $this->save(['_DEMO_SEARCH' => 'Find'], 'core');

        self::assertSame(['_DEMO_SEARCH' => 'Find'], \XoopsLanguageReplacements::texts('global', '', $this->language));
        self::assertSame([], \XoopsLanguageReplacements::texts('user', '', $this->language));
    }

    #[Test]
    public function aLeadingSlashInTheNameDoesNotMatter(): void
    {
        $this->save(['_DEMO_SEARCH' => 'Find'], 'admin/images');

        self::assertSame(['_DEMO_SEARCH' => 'Find'], \XoopsLanguageReplacements::texts('/admin/images', '', $this->language));
    }

    /** @return iterable<string, array{string, string}> */
    public static function plainTexts(): iterable
    {
        yield 'attribute' => ['" onmouseover="alert(1)', "\u{201C} onmouseover\u{FF1D}\u{201D}alert(1)"];
        yield 'pair of quotes' => ['The "old" name ("new")', "The \u{201C}old\u{201D} name (\u{201C}new\u{201D})"];
        yield 'apostrophe' => ["L'image", "L\u{2019}image"];
        yield 'entities' => ['&#39;&#x27;&apos;&#0034;&quot;', "\u{2019}\u{2019}\u{2019}\u{201D}\u{201D}"];
        yield 'backslash' => ['a\\', "a\u{2216}"];
        yield 'attribute without quotes' => ['Email onmouseover=alert(1)', "Email onmouseover\u{FF1D}alert(1)"];
        yield 'attribute without quotes, spaces' => ["Email onclick \t= alert(1)", "Email onclick \t\u{FF1D} alert(1)"];
        yield 'attribute after a slash' => ['x /onclick=alert(1)', "x /onclick\u{FF1D}alert(1)"];
        yield 'web address stays' => ['See https://xoops.org/a.php?b=1&c=2', 'See https://xoops.org/a.php?b=1&c=2'];
        yield 'line breaks' => ["Please\r\n  enter %s\n", 'Please enter %s'];
        yield 'other entities stay' => ['a&nbsp;b &amp; c', 'a&nbsp;b &amp; c'];
    }

    #[Test]
    #[DataProvider('plainTexts')]
    public function aReplacementCannotEndTheStringAroundIt(string $saved, string $shown): void
    {
        self::assertSame($shown, \XoopsLanguageReplacements::plain($saved));
    }

    #[Test]
    #[RunInSeparateProcess]
    public function theTranslationDecidesWhatFitsAndNotTheEnglishArray(): void
    {
        $root  = sys_get_temp_dir() . '/' . $this->language;
        $files = ["$root/language/{$this->language}/demo.php", "$root/language/english/demo.php"];
        $array = "$root/locale/en_US/demo.php";
        mkdir(dirname($files[0]), 0777, true);
        mkdir(dirname($array), 0777, true);
        file_put_contents($files[0], "<?php define('_DEMO_COUNT', '%d Titel');");
        file_put_contents($array, "<?php return ['_DEMO_COUNT' => 'titles'];");
        try {
            $this->save([]);
            \XoopsLanguageCatalogs::texts($files[0], $this->language); // asks the registry for the language
            $this->save(['_DEMO_COUNT' => '%d Namen']);
            \XoopsLanguageReplacements::begin('demo', '', $this->language, $files);
            \XoopsLanguageReplacements::end();
        } finally {
            unlink($files[0]);
            unlink($array);
            foreach (["language/{$this->language}", 'language', 'locale/en_US', 'locale', ''] as $folder) {
                rmdir("$root/$folder");
            }
        }

        self::assertSame('%d Namen', constant('_DEMO_COUNT'));
    }

    #[Test]
    #[RunInSeparateProcess]
    public function aReplacementThatNoLongerFitsIsNotUsed(): void
    {
        file_put_contents($this->file, "<?php define('_DEMO_COUNT', '%s posts'); define('_DEMO_SUM', 'a' . '%s');");
        $this->save(['_DEMO_COUNT' => '%s of %s', '_DEMO_SUM' => '%s %s']);
        $this->load();

        self::assertSame('%s posts', constant('_DEMO_COUNT'));
        self::assertSame('a%s', constant('_DEMO_SUM'));
    }

    #[Test]
    #[RunInSeparateProcess]
    public function aKeyThatTheFileOnlyMentionsIsNotDefined(): void
    {
        file_put_contents($this->file, "<?php define('_DEMO_NAME', '_DEMO_MENTIONED'); // '_DEMO_COMMENT'");
        $this->save(['_DEMO_MENTIONED' => 'x', '_DEMO_COMMENT' => 'x', '_DEMO_NAME' => 'b']);
        $this->load();

        self::assertSame('b', constant('_DEMO_NAME'));
        self::assertFalse(defined('_DEMO_MENTIONED'));
        self::assertFalse(defined('_DEMO_COMMENT'));
    }

    #[Test]
    public function withoutADatabaseNothingIsReplaced(): void
    {
        unset($GLOBALS['xoopsDB']);

        self::assertSame([], \XoopsLanguageReplacements::texts('global', '', $this->language));
    }

    /** @return iterable<string, array{string|null, string, bool}> */
    public static function placeholders(): iterable
    {
        yield 'no placeholders' => ['Username', '100% name', true];
        yield 'same' => ['Hello %s', 'Welcome %s', true];
        yield 'fewer' => ['%s of %s', 'Page %s', true];
        yield 'none left' => ['Hello %s', 'Hello', true];
        yield 'more' => ['Hello %s', '%s and %s', false];
        yield 'numbered' => ['%1$s of %2$s', '%2$s: %1$s', true];
        yield 'number too high' => ['%1$s of %2$s', '%3$s', false];
        yield 'unknown placeholder' => ['%s new', '100% y %s', false];
        yield 'escaped percent sign' => ['%s new', '100%% %s', true];
        yield 'original with a percent sign' => ['Sale: 20%', 'Offer: 30%', true];
        yield 'sentence with a percent sign' => ['20% off', '20% discount', true];
        yield 'calculated original' => [null, '%s', false];
        yield 'calculated original, no placeholder' => [null, 'Text', true];
        yield 'text as number' => ['Hello %s', 'Hello %d', false];
        yield 'number as text' => ['%d posts', '%s posts', true];
        yield 'other number format' => ['%d posts', '%05.1f posts', true];
        yield 'width from a value' => ['%s took %s seconds', '%*s', false];
        yield 'width from a value in both' => ['%*s', '%*s!', true];
        yield 'precision from a value' => ['%s took %s seconds', '%.*s', false];
        yield 'huge width' => ['Hello %s', '%999999999s', false];
        yield 'only an escaped percent sign' => ['100%% %%s', '%s', false];
        yield 'rare placeholder' => ['%h', '%s %s', false];
        yield 'more than twenty values' => [str_repeat('%s ', 21), str_repeat('%s ', 22), false];
        yield 'position zero' => ['%s', '%0$s', false];
    }

    #[Test]
    #[DataProvider('placeholders')]
    public function placeholdersMustFit(?string $original, string $replacement, bool $fits): void
    {
        self::assertSame($fits, \XoopsLanguageReplacements::placeholdersFit($original, $replacement));
    }
}
