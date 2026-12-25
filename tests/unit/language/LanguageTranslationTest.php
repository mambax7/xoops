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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\I18n\Xoops\Catalog\OverrideRepository;
use Xmf\I18n\Xoops\Registry\LocaleRegistry;

require_once XOOPS_ROOT_PATH . '/class/language/language_manager.php';
require_once XOOPS_ROOT_PATH . '/class/language/LabelResolver.php';
require_once XOOPS_ROOT_PATH . '/modules/system/language/english/admin/languages.php';
require_once XOOPS_ROOT_PATH . '/modules/system/admin/languages/LanguageAdminService.php';

/**
 * Saving and resetting a text on the translation page.
 *
 * @category  Xoops
 * @package   Language
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class LanguageTranslationTest extends TestCase
{
    private string $root = '';

    /** @var list<string> statements that change the database */
    private array $statements = [];

    private bool $works = true;

    /** @var array<string, string> replacements of the file "user" */
    private array $overrides = [];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/translation-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/language/english', 0777, true);
        mkdir($this->root . '/language/german');
        file_put_contents($this->root . '/language/english/user.php', "<?php define('_T_NAME', 'Name'); define('_T_SENT', 'Sent to %s'); define('_T_HTML', '<b>Name</b>');");
        file_put_contents($this->root . '/language/german/user.php', "<?php define('_T_NAME', 'Benutzername');");
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    #[Test]
    public function onlyTextsOfThisSiteThatFitArePartOfTheCorrections(): void
    {
        $this->overrides = [
            '_T_NAME' => 'Mitgliedsname',
            '_T_SENT' => 'An %d gesendet', // %d does not fit %s
            '_T_HTML' => 'Name',           // can only change in the language pack
            '_T_GONE' => 'Alt',            // English does not have it any more
        ];

        self::assertSame([[
            'module' => '', 'name' => 'XOOPS', 'version' => '', 'file' => 'user', 'key' => '_T_NAME',
            'english' => 'Name', 'before' => 'Benutzername', 'text' => 'Mitgliedsname',
        ]], $this->service()->corrections('de'));
    }

    #[Test]
    public function theTextOfThePackIsNoCorrection(): void
    {
        $this->overrides = ['_T_NAME' => 'Benutzername'];

        self::assertSame([], $this->service()->corrections('de'));
    }

    private function service(): \SystemLanguageAdminService
    {
        $rows     = [];
        $result   = $this->createStub(\mysqli_result::class);
        $database = $this->createStub(\XoopsMySQLDatabase::class);
        $database->method('prefix')->willReturnCallback(static fn (string $table): string => 't_' . $table);
        $database->method('quote')->willReturnCallback(static fn (string $text): string => "'" . $text . "'");
        $database->method('isResultSet')->willReturn(true);
        $database->method('query')->willReturnCallback(function (string $sql) use (&$rows, $result): \mysqli_result {
            if (str_contains($sql, 't_i18n_overrides')) {
                foreach ($this->overrides as $key => $value) {
                    $replacements[] = ['override_id' => 1, 'dirname' => '', 'domain' => 'user', 'msg_key' => $key, 'locale' => 'de', 'value' => $value, 'updated' => 1, 'updated_by' => 1];
                }
                $rows = $replacements ?? [];

                return $result;
            }
            $rows = str_contains($sql, 't_i18n_locales') ? [[
                'locale_id' => 1, 'tag' => 'de', 'legacy_folder' => 'german', 'native_name' => 'Deutsch', 'english_name' => 'German',
                'direction' => 'ltr', 'fallback_tag' => '', 'is_enabled' => 1, 'is_default' => 0, 'weight' => 1,
                'flag_image' => '', 'pack_version' => '', 'coverage' => 0,
            ]] : [];

            return $result;
        });
        $database->method('escape')->willReturnArgument(0);
        $database->method('fetchRow')->willReturn([1]); // the table exists
        $database->method('fetchArray')->willReturnCallback(static function () use (&$rows): array|false {
            return array_shift($rows) ?? false;
        });
        $database->method('exec')->willReturnCallback(function (string $sql): bool {
            $this->statements[] = $sql;

            return $this->works;
        });

        return new \SystemLanguageAdminService(
            $database,
            new LocaleRegistry($database, $this->root . '/registry'),
            new OverrideRepository($database, $this->root . '/overrides'),
            $this->createStub(\LanguageManager::class),
            $this->root,
            $this->root . '/var',
        );
    }

    /** @return array<string, mixed> */
    private function save(string $value, string $key = '_T_NAME', string $dirname = '', string $domain = 'user'): array
    {
        return $this->service()->saveTranslation(['locale' => 'de', 'dirname' => $dirname, 'domain' => $domain, 'msg_key' => $key, 'value' => $value], 1);
    }

    #[Test]
    public function aNewTextIsStoredForThisSite(): void
    {
        $this->save('Mitgliedsname');
        $this->save('Gesendet an %s', '_T_SENT');

        self::assertCount(2, $this->statements);
        self::assertStringStartsWith('INSERT INTO `t_i18n_overrides`', $this->statements[0]);
        self::assertStringContainsString("'Mitgliedsname'", $this->statements[0]);
        self::assertStringContainsString("'Gesendet an %s'", $this->statements[1]);
    }

    #[Test]
    public function anEmptyTextAndTheTextOfThePackRemoveTheReplacement(): void
    {
        self::assertSame('Benutzername', $this->save('')['text']);
        $this->save(' Benutzername ');

        self::assertCount(2, $this->statements);
        foreach ($this->statements as $sql) {
            self::assertStringStartsWith('DELETE FROM `t_i18n_overrides`', $sql);
        }
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function refused(): iterable
    {
        yield 'HTML' => ['<b>x</b>', '_T_NAME', '', 'user'];
        yield 'backslash' => ['a\\b', '_T_NAME', '', 'user'];
        yield 'other placeholder' => ['Gesendet an %d', '_T_SENT', '', 'user'];
        yield 'original with HTML' => ['x', '_T_HTML', '', 'user'];
        yield 'unknown constant' => ['x', '_T_UNKNOWN', '', 'user'];
        yield 'unknown file' => ['x', '_T_NAME', '', 'main'];
        yield 'module that is not active' => ['x', '_T_NAME', 'news', 'user'];
        yield 'other folder' => ['x', '_T_NAME', '../news', 'user'];
    }

    #[Test]
    #[DataProvider('refused')]
    public function aWrongRequestChangesNothing(string $value, string $key, string $dirname, string $domain): void
    {
        try {
            $this->save($value, $key, $dirname, $domain);
            self::fail('not refused');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $this->statements);
        }
        $this->save('Mitgliedsname'); // the same service accepts a correct request
        self::assertCount(1, $this->statements);
    }

    #[Test]
    public function aFailedChangeIsReported(): void
    {
        $this->works = false;

        $this->expectException(\RuntimeException::class);
        $this->save('');
    }
}
