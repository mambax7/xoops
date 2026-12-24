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

/**
 * The feed is cached for an hour. Readers share a copy only when they have the same
 * groups and the same language.
 *
 * @category  Test
 * @package   Tests
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class BackendRssCacheKeyTest extends TestCase
{
    private const BOOTSTRAP = <<<'PHP'
<?php
$GLOBALS['xoopsLogger'] = (object) ['activated' => true];
$GLOBALS['xoops'] = new class {
    public function path(string $path): string { return __DIR__ . '/' . basename($path); }
};
const XOOPS_ROOT_PATH = __DIR__;
const XOOPS_URL = 'https://example.org';
const _LANGCODE = 'en';
function xoops_load(string $name): void {}
function formatTimestamp(int $time, string $format): string { return $format; }
function checkEmail(string $email, bool $antispam): string { return $email; }
class XoopsLocal { public static function convert_encoding(string $text): string { return $text; } }
const XOOPS_GROUP_ANONYMOUS = 3;
function xoops_isActiveModule(string $dirname): bool { return 'news' === $dirname && !getenv('RSS_TEST_NEWS_OFF'); }
$xoopsConfig = ['language' => $argv[1], 'sitename' => 'Site', 'slogan' => 'Slogan', 'adminmail' => 'a@example.org'];
if (isset($argv[2])) {
    $GLOBALS['xoopsUser'] = new class {
        public function getGroups(): array { return explode(',', $GLOBALS['argv'][2]); }
    };
}
PHP;

    private const TEMPLATE = <<<'PHP'
<?php
class XoopsTpl {
    public int $caching = 0;
    public int $cache_lifetime = 0;
    private ?string $lookup = null;
    private array $titles = [];
    public function isCached(string $name, ?string $id = null): bool { $this->lookup = $id; return !getenv('RSS_TEST_NO_COPY'); }
    public function assign(string $name, mixed $value): void {}
    public function append(string $name, array $item): void { $this->titles[] = $item['title']; }
    public function display(string $name, ?string $id = null): void {
        echo json_encode([$this->lookup, $id, $this->titles, class_exists('NewsStory', false)]);
    }
}
PHP;

    private const NEWS = <<<'PHP'
<?php
class NewsStory {
    public static function getAllPublished(int $limit, int $start, bool $checkRight): array { return $checkRight ? [new self()] : []; }
    public function title(): string { return 'Article'; }
    public function storyid(): int { return 1; }
    public function published(): int { return 1; }
    public function hometext(): string { return 'Text'; }
}
PHP;

    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/xoops-rss-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->directory, 0700));
        file_put_contents($this->directory . '/backend.php', (string) file_get_contents(XOOPS_ROOT_PATH . '/backend.php'));
        file_put_contents($this->directory . '/mainfile.php', self::BOOTSTRAP);
        file_put_contents($this->directory . '/template.php', self::TEMPLATE);
        file_put_contents($this->directory . '/class.newsstory.php', self::NEWS);
        mkdir($this->directory . '/images');
        file_put_contents($this->directory . '/images/logo.png', base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
    }

    protected function tearDown(): void
    {
        putenv('RSS_TEST_NO_COPY');
        putenv('RSS_TEST_NEWS_OFF');
        foreach (['backend.php', 'mainfile.php', 'template.php', 'class.newsstory.php', 'images/logo.png'] as $file) {
            if (is_file($this->directory . '/' . $file)) {
                unlink($this->directory . '/' . $file);
            }
        }
        rmdir($this->directory . '/images');
        rmdir($this->directory);
    }

    #[Test]
    public function readersWithOtherGroupsOrLanguagesGetAnotherCopy(): void
    {
        $guest = $this->cacheId('english');

        self::assertNotSame($guest, $this->cacheId('french'), 'another language');
        self::assertNotSame($guest, $this->cacheId('english', '2'), 'a member');
        self::assertNotSame($this->cacheId('english', '2'), $this->cacheId('english', '1,2'), 'an administrator');
        self::assertNotSame($this->cacheId('custom:a'), $this->cacheId('custom_a'), 'similar names');
    }

    #[Test]
    public function aCopyWithNewsArticlesIsNotUsedAfterNewsIsSwitchedOff(): void
    {
        $with = $this->cacheId('english');
        putenv('RSS_TEST_NEWS_OFF=1');

        self::assertNotSame($with, $this->cacheId('english'));
    }

    #[Test]
    public function aNewCopyListsTheArticlesOfTheActiveNewsModule(): void
    {
        putenv('RSS_TEST_NO_COPY=1');
        [, , $titles, $newsLoaded] = $this->feed('english');

        self::assertSame(['Article'], $titles);
        self::assertTrue($newsLoaded);
    }

    #[Test]
    public function aNewCopyDoesNotLoadANewsModuleThatIsSwitchedOff(): void
    {
        putenv('RSS_TEST_NO_COPY=1');
        putenv('RSS_TEST_NEWS_OFF=1');
        [, , $titles, $newsLoaded] = $this->feed('english');

        self::assertSame([], $titles);
        self::assertFalse($newsLoaded);
    }

    #[Test]
    public function aNewsModuleWithoutItsFilesGivesNoArticles(): void
    {
        putenv('RSS_TEST_NO_COPY=1');
        unlink($this->directory . '/class.newsstory.php');

        self::assertSame([], $this->feed('english')[2]);
    }

    #[Test]
    public function manyGroupsGiveAShortFileName(): void
    {
        self::assertLessThan(100, strlen($this->cacheId('english', implode(',', range(100, 200)))));
    }

    #[Test]
    public function readersWithTheSameGroupsShareACopy(): void
    {
        self::assertSame($this->cacheId('english', '1,2'), $this->cacheId('english', '2,1'));
    }

    private function cacheId(string ...$arguments): string
    {
        [$lookup, $display] = $this->feed(...$arguments);
        self::assertIsString($lookup);
        self::assertSame($lookup, $display, 'the copy that was looked up is shown');

        return $lookup;
    }

    /**
     * Runs the real entry point; only its bootstrap, the template engine and News are replaced.
     *
     * @return array{?string, ?string, list<string>, bool} cache id of the lookup and of the output, titles, News loaded
     */
    private function feed(string ...$arguments): array
    {
        $process = proc_open([PHP_BINARY, '-n', $this->directory . '/backend.php', ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $output . $errors);

        return json_decode($output, true, 4, JSON_THROW_ON_ERROR);
    }
}
