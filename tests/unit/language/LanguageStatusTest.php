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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/language/LanguageStatus.php';

/**
 * Status of the texts of a language: missing, outdated or translated.
 *
 * @category  Xoops
 * @package   Language
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(\XoopsLanguageStatus::class)]
final class LanguageStatusTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/status-' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    private function put(string $path, string $content): void
    {
        $path = $this->root . '/' . $path;
        is_dir(dirname($path)) || mkdir(dirname($path), 0777, true);
        file_put_contents($path, $content);
    }

    #[Test]
    public function everyTextHasItsStatus(): void
    {
        $this->put('modules/news/language/english/main.php', "<?php define('_A', 'One'); define('_B', 'Two'); define('_C', 'Three'); define('_D', 'Four');");
        $this->put('modules/news/language/english/index.php', '<?php');
        $this->put('modules/news/locale/en_US/admin/edit.php', "<?php return ['_E' => 'Edit <b>it</b>'];");
        $this->put('modules/news/language/german/main.php', "<?php define('_A', 'Eins');");
        $this->put('modules/news/locale/de/main.php', "<?php return ['_B' => 'Zwei'];");
        $this->put('modules/news/locale/de/sources.json', json_encode(['main' => [
            '_A' => \XoopsLanguageStatus::fingerprint('one!'), '_B' => \XoopsLanguageStatus::fingerprint('Pair'),
        ]], JSON_THROW_ON_ERROR));
        $status = new \XoopsLanguageStatus($this->root, 'german', 'de', ['news' => ['main' => ['_D' => 'Vier']]]);

        self::assertSame(['admin/edit', 'main'], $status->files('news'));
        $rows = array_column($status->rows('news', 'main'), null, 'key');
        self::assertSame(
            ['_A' => 'translated', '_B' => 'outdated', '_C' => 'missing', '_D' => 'translated'],
            array_map(static fn (array $row): string => $row['status'], $rows),
        );
        self::assertSame(['Zwei', null, 'Vier'], [$rows['_B']['text'], $rows['_D']['text'], $rows['_D']['replacement']]);
        self::assertTrue($rows['_A']['editable']);
        self::assertFalse($status->rows('news', 'admin/edit')[0]['editable'], 'a replacement cannot contain HTML');
        self::assertSame(['total' => 5, 'missing' => 2, 'outdated' => 1, 'translated' => 2, 'percent' => 40], $status->counts('news'));
    }

    #[Test]
    public function textsInOneFileAreFoundUnderTheNamesOfTheirFiles(): void
    {
        $this->put('modules/one/locale/en_US/texts.php', "<?php return ['main' => ['_MD_ONE_HELLO' => 'Hello'], 'admin/edit' => ['_AM_ONE_EDIT' => 'Edit']];");
        $this->put('modules/one/locale/en_US/modinfo.php', "<?php return ['_MI_ONE_NAME' => 'One'];");
        $this->put('modules/one/locale/de/texts.php', "<?php return ['main' => ['_MD_ONE_HELLO' => 'Hallo']];");
        $status = new \XoopsLanguageStatus($this->root, 'german', 'de');

        self::assertSame(['admin/edit', 'main', 'modinfo'], $status->files('one'));
        self::assertSame('Hallo', $status->rows('one', 'main')[0]['text']);
        self::assertSame(['total' => 3, 'missing' => 2, 'outdated' => 0, 'translated' => 1, 'percent' => 33], $status->counts('one'));
    }

    #[Test]
    public function aLanguageWithoutTheSourceListHasNothingOutdated(): void
    {
        $this->put('language/english/global.php', "<?php define('_CHARSET', 'UTF-8'); define('_YES', 'Yes'); define('_NO', 'No');");
        $this->put('language/german/global.php', "<?php define('_YES', 'Ja');");
        foreach ([null, 'broken'] as $sources) {
            null === $sources || $this->put('locale/de/sources.json', $sources);
            $status = new \XoopsLanguageStatus($this->root, 'german', 'de', ['' => ['core' => ['_NO' => 'Nein']]]);

            self::assertSame(['total' => 2, 'missing' => 0, 'outdated' => 0, 'translated' => 2, 'percent' => 100], $status->counts(''));
        }
    }

    #[Test]
    public function aReplacementThatIsNotUsedDoesNotCount(): void
    {
        $this->put('modules/news/locale/en/main.php', "<?php return ['_COUNT' => 'Value: %s', '_NAME' => 'Name'];");
        $status = new \XoopsLanguageStatus($this->root, 'german', 'de', ['news' => ['main' => ['_COUNT' => 'Wert: %d', '_NAME' => 'Name']]]);

        self::assertSame(['missing', 'translated'], array_column($status->rows('news', 'main'), 'status'));
        self::assertSame('Wert: %d', $status->rows('news', 'main')[0]['replacement'], 'shown, so that it can be corrected');
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function changes(): iterable
    {
        yield 'comma' => ['Save the file and close', 'Save the file, and close', true];
        yield 'case and spaces' => ['Log in now', 'log  in now.', true];
        yield 'other word' => ['Log in', 'Log on', false];
        yield 'other placeholder' => ['%s files', '%d files', false];
        yield 'percent sign and placeholder' => ['Use %%s', 'Use %s', false];
        yield 'numbered placeholder' => ['%1$s by %2$s', '%2$s by %1$s', false];
        yield 'mail placeholder' => ['Hello {NAME}', 'Hello {UNAME}', false];
        yield 'only signs' => [':', ' - ', false];
        yield 'umlaut' => ['Über uns', 'über uns', true];
    }

    #[Test]
    #[DataProvider('changes')]
    public function smallChangesKeepTheFingerprint(string $old, string $new, bool $same): void
    {
        self::assertSame($same, \XoopsLanguageStatus::fingerprint($old) === \XoopsLanguageStatus::fingerprint($new));
    }
}
