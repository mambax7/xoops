<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\I18n\Xoops\FileCatalogCache;

#[CoversClass(FileCatalogCache::class)]
final class FileCatalogCacheTest extends TestCase
{
    private string $baseDir;

    protected function setUp(): void
    {
        $this->baseDir = sys_get_temp_dir() . '/xmf_i18n_filecache_' . uniqid();
        mkdir($this->baseDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->baseDir);
        parent::tearDown();
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ('.' === $item || '..' === $item) {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeTree($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    private function key(string $dirname, string $domain, string $locale, string $stamp): string
    {
        return $dirname . '|' . $domain . '|' . $locale . '|' . $stamp;
    }

    #[Test]
    public function roundTripsACatalogThroughSetAndGet(): void
    {
        $cache = new FileCatalogCache('en_US', $this->baseDir);
        $key = $this->key('', 'main', 'en_US', 'stamp-1');
        $catalog = ['_HELLO' => 'Hello', '_BYE' => 'Bye'];

        $cache->set($key, $catalog);

        self::assertSame($catalog, $cache->get($key));
        self::assertTrue($cache->has($key));
    }

    #[Test]
    public function stampMismatchIsAMissAndTheWriterOverwritesTheStaleFile(): void
    {
        $cache = new FileCatalogCache('en_US', $this->baseDir);
        $keyOld = $this->key('', 'main', 'en_US', 'stamp-old');
        $keyNew = $this->key('', 'main', 'en_US', 'stamp-new');

        $cache->set($keyOld, ['_A' => 'old']);

        // Same physical file (dirname/domain/locale identical), different
        // stamp embedded in the key => must miss rather than return stale data.
        self::assertNull($cache->get($keyNew));

        $cache->set($keyNew, ['_A' => 'new']);
        self::assertSame(['_A' => 'new'], $cache->get($keyNew));
        // The old stamp no longer matches the now-overwritten file.
        self::assertNull($cache->get($keyOld));
    }

    #[Test]
    public function aCacheFileThatEchoesIsATreatedAsAMissWithNoOutputLeaked(): void
    {
        $cache = new FileCatalogCache('en_US', $this->baseDir);
        $file = $this->baseDir . '/en_US/core.main.php';
        @mkdir(dirname($file), 0775, true);
        file_put_contents(
            $file,
            "<?php\necho 'LEAKED OUTPUT';\nreturn ['stamp' => 'stamp-1', 'catalog' => ['_A' => 'x']];\n"
        );

        ob_start();
        $result = $cache->get($this->key('', 'main', 'en_US', 'stamp-1'));
        $leaked = ob_get_clean();

        self::assertSame('', $leaked, 'safeInclude() must swallow all output from the included cache file.');
        // The file itself is well-formed (matching stamp) so this proves the
        // ECHO is suppressed without otherwise breaking a valid read.
        self::assertSame(['_A' => 'x'], $result);
    }

    #[Test]
    public function aCorruptCacheFileIsATreatedAsAMiss(): void
    {
        $cache = new FileCatalogCache('en_US', $this->baseDir);
        $file = $this->baseDir . '/en_US/core.main.php';
        @mkdir(dirname($file), 0775, true);
        file_put_contents($file, "<?php\nreturn null;\n");

        self::assertNull($cache->get($this->key('', 'main', 'en_US', 'stamp-1')));
    }

    #[Test]
    public function setWriteIsAtomicAndLeavesNoTmpFileBehind(): void
    {
        $cache = new FileCatalogCache('en_US', $this->baseDir);
        $cache->set($this->key('', 'main', 'en_US', 'stamp-1'), ['_A' => 'x']);

        $localeDir = $this->baseDir . '/en_US';
        self::assertTrue(is_dir($localeDir));

        $leftoverTmp = glob($localeDir . '/*.tmp');
        self::assertSame([], $leftoverTmp, 'No .tmp file should remain after a successful atomic write.');
        self::assertFileExists($localeDir . '/core.main.php');
    }

    #[Test]
    public function fallbackLocalesAreCachedWithoutMixingLocales(): void
    {
        // A French page also loads the English fallback catalog.
        $frenchPage = new FileCatalogCache('fr', $this->baseDir);
        $frenchPage->set($this->key('', 'main', 'en_US', 'stamp-1'), ['_A' => 'en']);

        self::assertFileExists($this->baseDir . '/en_US/core.main.php');
        self::assertDirectoryDoesNotExist($this->baseDir . '/fr');
        self::assertNull($frenchPage->get($this->key('', 'main', 'fr', 'stamp-1')));

        $englishPage = new FileCatalogCache('en_US', $this->baseDir);
        self::assertSame(['_A' => 'en'], $englishPage->get($this->key('', 'main', 'en_US', 'stamp-1')));
    }

    #[Test]
    public function purgeWithLocaleRemovesOnlyThatLocalesTree(): void
    {
        $en = new FileCatalogCache('en_US', $this->baseDir);
        $en->set($this->key('', 'main', 'en_US', 'stamp-1'), ['_A' => 'en']);
        $fr = new FileCatalogCache('fr', $this->baseDir);
        $fr->set($this->key('', 'main', 'fr', 'stamp-1'), ['_A' => 'fr']);

        // purge() is a static helper keyed off baseDirectory(); use clear()
        // (the instance method) for the injected $baseDir instead.
        $en->clear();

        self::assertFalse(is_dir($this->baseDir . '/en_US'));
        self::assertTrue(is_dir($this->baseDir . '/fr'));
        self::assertSame(['_A' => 'fr'], $fr->get($this->key('', 'main', 'fr', 'stamp-1')));
    }

    /**
     * purge() is a static method that always operates on baseDirectory()
     * (XOOPS_VAR_PATH-derived), never on an injected $baseDir — so these
     * exercise it against the REAL base directory, using a guaranteed-unique
     * throwaway locale name to avoid disturbing any concurrently-cached data.
     */
    #[Test]
    public function purgeWithLocaleRemovesOnlyThatLocaleFromTheRealBaseDirectory(): void
    {
        // Must be a PathGuard-canonical locale tag (lang + 2-letter region)
        // for FileCatalogCache to accept it at all; a throwaway fake region
        // keeps this from ever colliding with a real installed locale.
        $locale = 'zz_ZZ';
        FileCatalogCache::purge($locale); // pre-clean in case a previous run left it behind

        $cache = new FileCatalogCache($locale);
        $cache->set($this->key('', 'main', $locale, 'stamp-1'), ['_A' => 'x']);

        $dir = FileCatalogCache::baseDirectory() . '/' . $locale;
        self::assertTrue(is_dir($dir));

        self::assertTrue(FileCatalogCache::purge($locale));
        self::assertFalse(is_dir($dir));
    }

    #[Test]
    public function purgeRejectsAnUnsafeLocaleComponentWithoutThrowing(): void
    {
        self::assertFalse(FileCatalogCache::purge('../evil'));
    }

    #[Test]
    public function clearNeverFollowsASymlinkedEntry(): void
    {
        if ('\\' === DIRECTORY_SEPARATOR) {
            self::markTestSkipped('Symlink-skip is exercised on POSIX; Windows junction coverage lives in PathGuardTest.');
        }

        $cache = new FileCatalogCache('en_US', $this->baseDir);
        $cache->set($this->key('', 'main', 'en_US', 'stamp-1'), ['_A' => 'en']);

        $outside = $this->baseDir . '_outside_' . uniqid();
        mkdir($outside, 0777, true);
        file_put_contents($outside . '/secret.txt', 'do-not-touch');

        $link = $this->baseDir . '/en_US/escape_link';
        symlink($outside, $link);

        $cache->clear();

        self::assertFileExists($outside . '/secret.txt', 'clear() must never follow a symlink to delete outside content.');

        @unlink($outside . '/secret.txt');
        @unlink($link);
        @rmdir($outside);
    }

    #[Test]
    public function clearRemovesAWindowsJunctionAsALeafWithoutFollowingItAndReportsRealSuccess(): void
    {
        if ('\\' !== DIRECTORY_SEPARATOR) {
            self::markTestSkipped('Windows junction test; POSIX symlink coverage is clearNeverFollowsASymlinkedEntry().');
        }

        $cache = new FileCatalogCache('en_US', $this->baseDir);
        $cache->set($this->key('', 'main', 'en_US', 'stamp-1'), ['_A' => 'en']);

        $outside = $this->baseDir . '_outside_' . uniqid();
        mkdir($outside, 0777, true);
        file_put_contents($outside . '/secret.txt', 'do-not-touch');

        $link    = $this->baseDir . '/en_US/junction_link';
        $linkWin = str_replace('/', '\\', $link);
        $tgtWin  = str_replace('/', '\\', $outside);

        exec('cmd /c mklink /J ' . escapeshellarg($linkWin) . ' ' . escapeshellarg($tgtWin) . ' 2>&1', $out, $rc);

        if (0 !== $rc || !file_exists($link)) {
            self::markTestSkipped('Could not create a Windows junction for the cache-purge probe: ' . implode(' ', $out));
        }

        try {
            $cache->clear();

            self::assertFalse(is_dir($this->baseDir . '/en_US'), 'K-06: the junction must not defeat clear() — the whole locale tree must be gone.');
            self::assertFileExists($outside . '/secret.txt', 'clear() must never descend into (or delete the contents of) a junction target.');
        } finally {
            @rmdir($link);
            @unlink($outside . '/secret.txt');
            @rmdir($outside);
        }
    }

    #[Test]
    public function purgeReturnsTheRealOutcomeNotAnUnconditionalTrue(): void
    {
        if ('\\' !== DIRECTORY_SEPARATOR) {
            self::markTestSkipped('Windows junction test.');
        }

        $locale = 'zz_JN';
        FileCatalogCache::purge($locale);

        $cache = new FileCatalogCache($locale);
        $cache->set($this->key('', 'main', $locale, 'stamp-1'), ['_A' => 'x']);

        $base = FileCatalogCache::baseDirectory();
        $dir  = $base . '/' . $locale;
        self::assertTrue(is_dir($dir));

        $outside = $base . '_outside_' . uniqid();
        mkdir($outside, 0777, true);
        file_put_contents($outside . '/secret.txt', 'do-not-touch');

        $link    = $dir . '/junction_link';
        $linkWin = str_replace('/', '\\', $link);
        $tgtWin  = str_replace('/', '\\', $outside);
        exec('cmd /c mklink /J ' . escapeshellarg($linkWin) . ' ' . escapeshellarg($tgtWin) . ' 2>&1', $out, $rc);

        if (0 !== $rc || !file_exists($link)) {
            self::markTestSkipped('Could not create a Windows junction for the purge-return-value probe: ' . implode(' ', $out));
        }

        try {
            $result = FileCatalogCache::purge($locale);

            self::assertTrue($result, 'purge() must report true only when the tree is genuinely gone.');
            self::assertFalse(is_dir($dir));
            self::assertFileExists($outside . '/secret.txt');
        } finally {
            @rmdir($link);
            @unlink($outside . '/secret.txt');
            @rmdir($outside);
        }
    }

    #[Test]
    public function malformedKeyNeverThrowsAndIsTreatedAsAMiss(): void
    {
        $cache = new FileCatalogCache('en_US', $this->baseDir);

        self::assertNull($cache->get('not-enough-parts'));
        self::assertFalse($cache->has('not-enough-parts'));
    }

    #[Test]
    public function pathTraversalInKeyComponentsIsRejectedWithoutThrowing(): void
    {
        $cache = new FileCatalogCache('en_US', $this->baseDir);

        self::assertNull($cache->get($this->key('../evil', 'main', 'en_US', 'stamp-1')));

        // set() with an unsafe dirname must not write anywhere at all.
        $cache->set($this->key('../evil', 'main', 'en_US', 'stamp-1'), ['_A' => 'x']);
        self::assertFalse(is_dir($this->baseDir . '/en_US'));
    }
}
