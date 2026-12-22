<?php

declare(strict_types=1);

namespace xmf\I18n\Xoops;

use kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Xmf\I18n\Xoops\Registry\LocaleRegistry;
use Xmf\I18n\Xoops\Registry\LocaleRow;

/**
 * P3 spec §4 test 5. Every scenario runs against a mocked XoopsMySQLDatabase
 * (createMockDatabase(), {@see KernelTestCase}) — no real database.
 *
 * loadFromDb() issues two distinct queries: an information_schema existence
 * probe, then (only when the table exists) the SELECT of rows. The mock's
 * query() callback below tells them apart by SQL text and returns a small
 * tagged array so isResultSet()/fetchRow()/fetchArray() can be scripted
 * consistently without a real mysqli_result.
 */
#[CoversClass(LocaleRegistry::class)]
final class LocaleRegistryTest extends KernelTestCase
{
    /** @var list<string> temp cache dirs created by newRegistry(), removed in tearDown() */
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

    private function newRegistry(object $db): LocaleRegistry
    {
        $dir             = sys_get_temp_dir() . '/xmf_i18n_test_' . uniqid();
        $this->tmpDirs[] = $dir;

        return new LocaleRegistry($db, $dir);
    }

    /**
     * @param bool                        $tableExists
     * @param array<int,array<string,mixed>>|false $rowsOrFailure false => the
     *        SELECT itself fails (isResultSet() false) even though the table exists
     */
    private function wireDb(bool $tableExists, array|false $rowsOrFailure = []): object
    {
        $db = $this->createMockDatabase();

        $rowsQueue = [];

        $db->method('query')->willReturnCallback(
            function (string $sql) use ($tableExists, $rowsOrFailure, &$rowsQueue) {
                if (str_contains($sql, 'information_schema.TABLES')) {
                    return ['kind' => 'count', 'value' => $tableExists ? 1 : 0];
                }

                if (str_contains($sql, 'FROM `xoops_i18n_locales`')) {
                    if (false === $rowsOrFailure) {
                        return false;
                    }
                    $rowsQueue = $rowsOrFailure;

                    return ['kind' => 'rows'];
                }

                return false;
            }
        );

        $db->method('isResultSet')->willReturnCallback(
            static fn ($result): bool => is_array($result)
        );

        $db->method('fetchRow')->willReturnCallback(
            static fn ($result) => ($result['kind'] ?? null) === 'count' ? [$result['value']] : false
        );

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

    private function row(string $tag, string $folder, bool $enabled, bool $default = false, int $weight = 0): array
    {
        return [
            'locale_id'     => 1,
            'tag'           => $tag,
            'legacy_folder' => $folder,
            'native_name'   => '',
            'english_name'  => '',
            'direction'     => 'ltr',
            'charset'       => 'UTF-8',
            'fallback_tag'  => '',
            'is_enabled'    => $enabled ? '1' : '0',
            'is_default'    => $default ? '1' : '0',
            'weight'        => (string) $weight,
            'flag_image'    => '',
            'pack_version'  => '',
            'coverage'      => '0',
        ];
    }

    #[Test]
    public function tableMissingYieldsEmptyEverything(): void
    {
        $db       = $this->wireDb(tableExists: false);
        $registry = $this->newRegistry($db);

        self::assertSame([], $registry->enabled());
        self::assertSame([], $registry->enabledFolders());
        self::assertSame([], $registry->all());
        self::assertFalse($registry->isAvailable());
    }

    #[Test]
    public function selectQueryFailureYieldsEmptyEvenThoughTableExists(): void
    {
        $db       = $this->wireDb(tableExists: true, rowsOrFailure: false);
        $registry = $this->newRegistry($db);

        self::assertSame([], $registry->enabled());
        self::assertSame([], $registry->enabledFolders());
    }

    #[Test]
    public function tablePresentButZeroRowsYieldsEmpty(): void
    {
        $db       = $this->wireDb(tableExists: true, rowsOrFailure: []);
        $registry = $this->newRegistry($db);

        self::assertSame([], $registry->all());
        self::assertSame([], $registry->enabledFolders());
        self::assertFalse($registry->isAvailable());
    }

    #[Test]
    public function populatedTableYieldsOrderedEnabledFolders(): void
    {
        $rows = [
            $this->row('en_US', 'english', enabled: true, default: true, weight: 0),
            $this->row('fr', 'french', enabled: true, weight: 1),
            $this->row('de', 'german', enabled: false, weight: 2),
        ];
        $db       = $this->wireDb(tableExists: true, rowsOrFailure: $rows);
        $registry = $this->newRegistry($db);

        self::assertSame(['english', 'french'], $registry->enabledFolders());
        self::assertCount(2, $registry->enabled());
        self::assertCount(3, $registry->all());
        self::assertTrue($registry->isAvailable());

        $default = $registry->defaultRow();
        self::assertNotNull($default);
        self::assertSame('en_US', $default->tag);

        $byFolder = $registry->byFolder('french');
        self::assertNotNull($byFolder);
        self::assertSame('fr', $byFolder->tag);
        self::assertFalse($byFolder->isRtl());
    }

    #[Test]
    public function filesystemCacheRoundTripPreservesEveryRowField(): void
    {
        $rows = [[
            'locale_id'     => '7',
            'tag'           => 'ar',
            'legacy_folder' => 'arabic',
            'native_name'   => 'العربية',
            'english_name'  => 'Arabic',
            'direction'     => 'rtl',
            'charset'       => 'UTF-8',
            'fallback_tag'  => 'en_US',
            'is_enabled'    => '1',
            'is_default'    => '0',
            'weight'        => '10',
            'flag_image'    => 'ar.png',
            'pack_version'  => '2.8.0',
            'coverage'      => '99',
        ]];
        $database = $this->wireDb(tableExists: true, rowsOrFailure: $rows);
        $cacheDir = sys_get_temp_dir() . '/xmf_i18n_roundtrip_' . uniqid();
        $this->tmpDirs[] = $cacheDir;

        $fromDatabase = (new LocaleRegistry($database, $cacheDir))->all()[0];
        $fromCache = (new LocaleRegistry($database, $cacheDir))->all()[0];

        self::assertEquals($fromDatabase, $fromCache);
        self::assertSame('arabic', $fromCache->legacyFolder);
        self::assertSame('العربية', $fromCache->nativeName);
        self::assertTrue($fromCache->isEnabled);
        self::assertTrue($fromCache->isRtl());

        $cache = file_get_contents($cacheDir . '/registry.php');
        self::assertIsString($cache);
        self::assertStringContainsString("'legacy_folder' => 'arabic'", $cache);
        self::assertStringNotContainsString("'legacyFolder'", $cache);
    }

    #[Test]
    public function setDefaultUsesOneAtomicUpdateForAnEnabledRegisteredLocale(): void
    {
        $db = $this->wireDb(
            tableExists: true,
            rowsOrFailure: [$this->row('fr', 'french', enabled: true)],
        );

        $execLog = [];
        $db->method('exec')->willReturnCallback(function (string $sql) use (&$execLog) {
            $execLog[] = $sql;

            return true;
        });

        $registry = $this->newRegistry($db);

        self::assertTrue($registry->setDefault('fr'));
        self::assertCount(1, $execLog);
        self::assertStringContainsString('is_default = CASE', $execLog[0]);
        self::assertStringContainsString("WHEN tag = 'fr' THEN 1 ELSE 0 END", $execLog[0]);
    }

    #[Test]
    public function everyMutatorPurgesTheInstanceMemoisation(): void
    {
        $row  = $this->row('en_US', 'english', enabled: true);
        $db   = $this->createMockDatabase();

        $rowsQueryCount = 0;
        $rowsQueue      = [];

        $db->method('query')->willReturnCallback(
            function (string $sql) use (&$rowsQueryCount, &$rowsQueue, $row) {
                if (str_contains($sql, 'information_schema.TABLES')) {
                    return ['kind' => 'count', 'value' => 1];
                }
                if (str_contains($sql, 'FROM `xoops_i18n_locales`')) {
                    ++$rowsQueryCount;
                    $rowsQueue = [$row];

                    return ['kind' => 'rows'];
                }

                return false;
            }
        );
        $db->method('isResultSet')->willReturnCallback(static fn ($result): bool => is_array($result));
        $db->method('fetchRow')->willReturnCallback(
            static fn ($result) => ($result['kind'] ?? null) === 'count' ? [$result['value']] : false
        );
        $db->method('fetchArray')->willReturnCallback(
            function ($result) use (&$rowsQueue) {
                if (($result['kind'] ?? null) !== 'rows') {
                    return false;
                }

                return array_shift($rowsQueue) ?? false;
            }
        );
        $db->method('exec')->willReturn(true);

        $registry = $this->newRegistry($db);

        // Prime the in-instance memoisation: exactly one "rows" query so far.
        self::assertCount(1, $registry->all());
        self::assertSame(1, $rowsQueryCount);
        self::assertCount(1, $registry->all(), 'memoised: no further query on a second read');
        self::assertSame(1, $rowsQueryCount);

        // Every mutator purges the memoisation, so the row-query count must
        // advance by exactly one per call below — a stale in-memory copy
        // would leave the counter frozen at 1.
        self::assertTrue($registry->setEnabled('en_US', false));
        $registry->all();
        self::assertSame(2, $rowsQueryCount);

        self::assertTrue($registry->setDefault('en_US'));
        $registry->all();
        self::assertSame(3, $rowsQueryCount);

        self::assertTrue($registry->delete('en_US'));
        $registry->all();
        self::assertSame(4, $rowsQueryCount);

        self::assertTrue($registry->reorder(['en_US' => 5]));
        $registry->all();
        self::assertSame(5, $rowsQueryCount);

        self::assertTrue($registry->upsert(LocaleRow::fromArray($row)));
        $registry->all();
        self::assertSame(6, $rowsQueryCount);

        // purgeCache() alone (no write) must have the same effect.
        $registry->purgeCache();
        $registry->all();
        self::assertSame(7, $rowsQueryCount);
    }
}
