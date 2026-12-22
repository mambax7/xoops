<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\I18n\Catalog\CatalogCacheInterface;
use Xmf\I18n\Loader\CatalogLoaderInterface;
use Xmf\I18n\Xoops\CachedCatalogLoader;
use Xmf\I18n\Xoops\FileCatalogCache;

/** Counts every call, per method, so tests can assert exact invocation counts. */
final class SpyCatalogLoader implements CatalogLoaderInterface
{
    public int $loadCalls = 0;

    public int $sourcesCalls = 0;

    /** @param array<string,string>|null $result */
    public function __construct(private readonly ?array $result, private readonly array $sourcePaths)
    {
    }

    public function load(string $dirname, string $domain, string $locale): ?array
    {
        $this->loadCalls++;

        return $this->result;
    }

    public function has(string $dirname, string $domain, string $locale): bool
    {
        return null !== $this->result;
    }

    /** @return list<string> */
    public function sources(string $dirname, string $domain, string $locale): array
    {
        $this->sourcesCalls++;

        return $this->sourcePaths;
    }
}

#[CoversClass(CachedCatalogLoader::class)]
final class CachedCatalogLoaderTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/xmf_i18n_ccl_' . uniqid();
        mkdir($this->tmpDir . '/cache', 0777, true);
        file_put_contents($this->tmpDir . '/source.php', "<?php\nreturn [];\n");
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->tmpDir);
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

    private function cache(): FileCatalogCache
    {
        return new FileCatalogCache('en_US', $this->tmpDir . '/cache');
    }

    #[Test]
    public function firstCallIsAMissWritesThenSubsequentCallsInTheSameInstanceHit(): void
    {
        $inner = new SpyCatalogLoader(['_A' => 'x'], [$this->tmpDir . '/source.php']);
        $loader = new CachedCatalogLoader($inner, $this->cache(), 'salt');

        $first = $loader->load('', 'main', 'en_US');
        self::assertSame(['_A' => 'x'], $first);
        self::assertSame(1, $inner->loadCalls);

        $second = $loader->load('', 'main', 'en_US');
        self::assertSame(['_A' => 'x'], $second);
        self::assertSame(1, $inner->loadCalls, 'A repeated load() within the same instance must be a cache hit, not a second inner load().');
    }

    #[Test]
    public function afterAWriteAFreshInstanceOverTheSameCacheDirIsAHit(): void
    {
        $inner = new SpyCatalogLoader(['_A' => 'x'], [$this->tmpDir . '/source.php']);
        $loaderA = new CachedCatalogLoader($inner, $this->cache(), 'salt');
        $loaderA->load('', 'main', 'en_US');
        self::assertSame(1, $inner->loadCalls);

        // A brand-new CachedCatalogLoader (simulating a new request) reading
        // the same persisted cache directory must NOT call inner->load() again.
        $loaderB = new CachedCatalogLoader($inner, $this->cache(), 'salt');
        $result = $loaderB->load('', 'main', 'en_US');

        self::assertSame(['_A' => 'x'], $result);
        self::assertSame(1, $inner->loadCalls, 'A fresh instance must read the persisted disk cache rather than reloading.');
    }

    #[Test]
    public function touchingASourceFileChangesTheStampAndForcesAReloadOnTheNextInstance(): void
    {
        $inner = new SpyCatalogLoader(['_A' => 'x'], [$this->tmpDir . '/source.php']);

        $loaderA = new CachedCatalogLoader($inner, $this->cache(), 'salt');
        $loaderA->load('', 'main', 'en_US');
        self::assertSame(1, $inner->loadCalls);

        // Ensure a distinguishable mtime (filesystem timestamp resolution).
        sleep(1);
        touch($this->tmpDir . '/source.php');

        // A NEW instance is required: the stamp is memoised per-instance, so
        // reusing $loaderA would never re-stat the (already-memoised) source.
        $loaderB = new CachedCatalogLoader($inner, $this->cache(), 'salt');
        $loaderB->load('', 'main', 'en_US');

        self::assertSame(2, $inner->loadCalls, 'A changed source mtime must invalidate the stamp and force exactly one reload.');
    }

    #[Test]
    public function aNullResultFromTheInnerLoaderIsNeverPersistedToDisk(): void
    {
        $inner = new SpyCatalogLoader(null, [$this->tmpDir . '/source.php']);
        $loaderA = new CachedCatalogLoader($inner, $this->cache(), 'salt');

        self::assertNull($loaderA->load('', 'main', 'en_US'));
        self::assertSame(1, $inner->loadCalls);
        self::assertDirectoryDoesNotExist($this->tmpDir . '/cache/en_US', 'A miss must never be written to disk as a negative cache entry.');

        // A fresh instance must ask the inner loader again (proving nothing
        // was cached), e.g. a language pack installed later is picked up.
        $loaderB = new CachedCatalogLoader($inner, $this->cache(), 'salt');
        self::assertNull($loaderB->load('', 'main', 'en_US'));
        self::assertSame(2, $inner->loadCalls);
    }

    #[Test]
    public function hasDelegatesToLoadAndReflectsAHit(): void
    {
        $inner = new SpyCatalogLoader(['_A' => 'x'], [$this->tmpDir . '/source.php']);
        $loader = new CachedCatalogLoader($inner, $this->cache(), 'salt');

        self::assertTrue($loader->has('', 'main', 'en_US'));
    }

    #[Test]
    public function hasReflectsAMissWhenInnerHasNoCatalog(): void
    {
        $inner = new SpyCatalogLoader(null, []);
        $loader = new CachedCatalogLoader($inner, $this->cache(), 'salt');

        self::assertFalse($loader->has('', 'main', 'en_US'));
    }

    #[Test]
    public function sourcesDelegatesDirectlyToTheInnerLoader(): void
    {
        $inner = new SpyCatalogLoader(['_A' => 'x'], [$this->tmpDir . '/source.php', $this->tmpDir . '/other.php']);
        $loader = new CachedCatalogLoader($inner, $this->cache(), 'salt');

        self::assertSame([$this->tmpDir . '/source.php', $this->tmpDir . '/other.php'], $loader->sources('', 'main', 'en_US'));
    }

    #[Test]
    public function isEnabledReflectsWhetherXoopsVarPathIsUsable(): void
    {
        // The test suite bootstrap always defines a non-empty XOOPS_VAR_PATH.
        self::assertTrue(CachedCatalogLoader::isEnabled());
    }

    #[Test]
    public function differentSaltsProduceIndependentCacheEntriesForTheSameTriple(): void
    {
        $innerA = new SpyCatalogLoader(['_A' => 'salt-a-value'], [$this->tmpDir . '/source.php']);
        $loaderA = new CachedCatalogLoader($innerA, $this->cache(), 'salt-a');
        self::assertSame(['_A' => 'salt-a-value'], $loaderA->load('', 'main', 'en_US'));

        // Same physical cache dir, different salt (e.g. a core version bump)
        // and a DIFFERENT inner result: must not read the salt-a cache entry.
        $innerB = new SpyCatalogLoader(['_A' => 'salt-b-value'], [$this->tmpDir . '/source.php']);
        $loaderB = new CachedCatalogLoader($innerB, $this->cache(), 'salt-b');
        $result = $loaderB->load('', 'main', 'en_US');

        self::assertSame(['_A' => 'salt-b-value'], $result);
        self::assertSame(1, $innerB->loadCalls, 'A differently-salted stamp must be a fresh miss, never served from the other salt entry.');
    }
}
