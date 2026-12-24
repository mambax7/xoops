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
    public function path(string $path): string { return __DIR__ . '/template.php'; }
};
const XOOPS_GROUP_ANONYMOUS = 3;
function xoops_isActiveModule(string $dirname): bool { return 'news' === $dirname && !getenv('RSS_TEST_NEWS_OFF'); }
$xoopsConfig = ['language' => $argv[1]];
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
    public function isCached(string $name, ?string $id = null): bool { $this->lookup = $id; return true; }
    public function display(string $name, ?string $id = null): void { echo json_encode([$this->lookup, $id]); }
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
    }

    protected function tearDown(): void
    {
        foreach (['backend.php', 'mainfile.php', 'template.php'] as $file) {
            if (is_file($this->directory . '/' . $file)) {
                unlink($this->directory . '/' . $file);
            }
        }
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
        try {
            self::assertNotSame($with, $this->cacheId('english'));
        } finally {
            putenv('RSS_TEST_NEWS_OFF');
        }
    }

    #[Test]
    public function readersWithTheSameGroupsShareACopy(): void
    {
        self::assertSame($this->cacheId('english', '1,2'), $this->cacheId('english', '2,1'));
    }

    /** Runs the real entry point; only its bootstrap and the template engine are replaced. */
    private function cacheId(string ...$arguments): string
    {
        $process = proc_open([PHP_BINARY, '-n', $this->directory . '/backend.php', ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $output . $errors);
        [$lookup, $display] = json_decode($output, true, 4, JSON_THROW_ON_ERROR);
        self::assertIsString($lookup);
        self::assertSame($lookup, $display, 'the copy that was looked up is shown');

        return $lookup;
    }
}
