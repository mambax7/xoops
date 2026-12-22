<?php

declare(strict_types=1);

namespace xmf\I18n\Xoops;

use kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Xmf\I18n\Xoops\Catalog\DbOverrideProvider;

/**
 * P3 spec §4 test 7. Every scenario runs against a mocked
 * XoopsMySQLDatabase (createMockDatabase(), {@see KernelTestCase}) — no real
 * database, and the temp cache directory is unique per test so cache reads
 * never leak between scenarios.
 */
#[CoversClass(DbOverrideProvider::class)]
final class DbOverrideProviderTest extends KernelTestCase
{
    /** @var list<string> temp cache dirs created by newProvider(), removed in tearDown() */
    private array $tmpDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tmpDirs as $dir) {
            $this->removeTree($dir);
        }
        $this->tmpDirs = [];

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

    private function newCacheDir(): string
    {
        $dir             = sys_get_temp_dir() . '/xmf_i18n_override_test_' . uniqid();
        $this->tmpDirs[] = $dir;

        return $dir;
    }

    private function newProvider(object $db, string $locale = 'fr'): DbOverrideProvider
    {
        return new DbOverrideProvider($db, $locale, $this->newCacheDir());
    }

    /** @param array<int,array<string,mixed>>|false $rowsOrFailure false => query() itself fails */
    private function wireDb(array|false $rowsOrFailure): object
    {
        $db = $this->createMockDatabase();

        $rowsQueue = ((false !== $rowsOrFailure) ? $rowsOrFailure : []);

        $db->method('query')->willReturnCallback(
            function (string $sql) use ($rowsOrFailure) {
                if (false === $rowsOrFailure) {
                    return false;
                }

                return ['kind' => 'rows'];
            }
        );

        $db->method('isResultSet')->willReturnCallback(static fn ($result): bool => is_array($result));

        $db->method('fetchArray')->willReturnCallback(
            function ($result) use (&$rowsQueue) {
                if (($result['kind'] ?? null) !== 'rows') {
                    return false;
                }

                return array_shift($rowsQueue) ?? false;
            }
        );

        return $db;
    }

    private function row(string $dirname, string $domain, string $key, string $value): array
    {
        return [
            'dirname' => $dirname,
            'domain'  => $domain,
            'msg_key' => $key,
            'value'   => $value,
        ];
    }

    #[Test]
    public function exactlyOneQueryServesMultipleLookups(): void
    {
        $rows = [
            $this->row('system', 'main', 'GREETING', 'Bonjour'),
            $this->row('system', 'main', 'FAREWELL', 'Au revoir'),
        ];
        $db = $this->wireDb($rows);
        $db->expects(self::once())->method('query');

        $provider = $this->newProvider($db);

        self::assertSame('Bonjour', $provider->lookup('system', 'main', 'GREETING', 'fr'));
        self::assertSame('Au revoir', $provider->lookup('system', 'main', 'FAREWELL', 'fr'));
        self::assertNull($provider->lookup('system', 'main', 'MISSING', 'fr'));
        self::assertFalse($provider->isEmpty());
    }

    #[Test]
    public function isEmptyTrueWhenQueryFails(): void
    {
        $db       = $this->wireDb(false);
        $provider = $this->newProvider($db);

        self::assertTrue($provider->isEmpty());
        self::assertNull($provider->lookup('system', 'main', 'GREETING', 'fr'));
    }

    #[Test]
    public function isEmptyTrueWhenMapIsEmpty(): void
    {
        $db       = $this->wireDb([]);
        $provider = $this->newProvider($db);

        self::assertTrue($provider->isEmpty());
    }

    #[Test]
    public function cachedEmptyMapCostsZeroQueriesOnAFreshInstance(): void
    {
        $cacheDir = $this->newCacheDir();
        $db       = $this->wireDb([]);
        $db->expects(self::once())->method('query');

        $first = new DbOverrideProvider($db, 'fr', $cacheDir);
        self::assertTrue($first->isEmpty());

        // A brand-new provider instance for the same locale/cache dir must
        // read the cached (empty) sentinel and never call query() again.
        $second = new DbOverrideProvider($db, 'fr', $cacheDir);
        self::assertTrue($second->isEmpty());
        self::assertNull($second->lookup('system', 'main', 'GREETING', 'fr'));
    }

    #[Test]
    public function crossLocaleLookupReturnsNullWithoutQuerying(): void
    {
        $db = $this->createMockDatabase();
        $db->expects(self::never())->method('query');

        $provider = $this->newProvider($db, 'fr');

        self::assertNull($provider->lookup('system', 'main', 'GREETING', 'de'));
    }
}
