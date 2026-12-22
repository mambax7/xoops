<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class DatabaseLabelJournalTest extends TestCase
{
    public function testPreparedBlocksJournalOnlySelectedUnchangedFields(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/language/DatabaseLabelMigrator.php';
        $directory = sys_get_temp_dir() . '/xoops-prepared-labels-' . bin2hex(random_bytes(8));
        $database = $this->createMock(XoopsMySQLDatabase::class);
        $database->method('prefix')->willReturnCallback(static fn ($table) => 'test_' . $table);
        $database->method('quote')->willReturnCallback(static fn ($value) => "'" . str_replace("'", "''", $value) . "'");
        $database->method('query')->willReturn($this->createStub(mysqli_result::class));
        $database->method('isResultSet')->willReturn(true);
        $database->method('fetchArray')->willReturn(['name' => 'Left block', 'title' => 'My custom title']);
        $database->method('getAffectedRows')->willReturn(1);
        $database->expects(self::once())->method('exec')->willReturnCallback(function (string $sql) use ($directory): bool {
            self::assertCount(1, glob($directory . '/*.json'), 'Journal must exist before the write.');
            self::assertStringContainsString("SET name = '_MI_SMARTBLOCKS_LEFT'", $sql);
            self::assertStringNotContainsString('title =', $sql);
            self::assertStringContainsString('bid = 10', $sql);
            self::assertStringContainsString("BINARY name = BINARY 'Left block'", $sql);
            return true;
        });
        $label = ['bid' => 10, 'dirname' => 'smartblocks', 'func_num' => 0,
            'func_file' => 'smartblock.php', 'show_func' => 'show_left',
            'column' => 'name', 'text' => 'Left block', 'key' => '_MI_SMARTBLOCKS_LEFT'];
        try {
            $migrator = new DatabaseLabelMigrator($database);
            $result = $migrator->applyPreparedBlocks([$label], $directory);
            self::assertSame(1, $result['applied']);
            $journal = json_decode(file_get_contents($directory . '/' . $result['journal'] . '.json'), true);
            self::assertSame(['name' => 'Left block'], $journal['changes'][0]['before']);
            $label['text'] = 'Stale original';
            $skipped = $migrator->applyPreparedBlocks([$label], $directory);
            self::assertSame(0, $skipped['applied']);
            self::assertSame(1, $skipped['skipped']);
            self::assertCount(1, glob($directory . '/*.json'));
        } finally {
            foreach (glob($directory . '/*') ?: [] as $path) { unlink($path); }
            if (is_dir($directory)) { rmdir($directory); }
        }
    }

    public function testPreviewApplyAndGuardedReversalPreserveCustomLabels(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/language/LabelResolver.php';
        require_once XOOPS_ROOT_PATH . '/class/language/DatabaseLabelMigrator.php';
        $directory = sys_get_temp_dir() . '/xoops-label-' . bin2hex(random_bytes(8));
        $database = $this->createMock(XoopsMySQLDatabase::class);
        $database->method('prefix')->willReturnCallback(static fn ($table) => 'test_' . $table);
        $database->method('quote')->willReturnCallback(static fn ($value) => "'" . str_replace("'", "''", $value) . "'");
        $result = (new ReflectionClass(mysqli_result::class))->newInstanceWithoutConstructor();
        $sql = '';
        $read = false;
        $current = 'Personal';
        $affected = 0;
        $database->method('query')->willReturnCallback(static function ($query) use (&$sql, &$read, $result) {
            $sql = $query;
            $read = false;
            return $result;
        });
        $database->method('isResultSet')->willReturn(true);
        $database->method('fetchRow')->willReturnCallback(static function () use (&$sql) { return [str_contains($sql, "'test_profile_category'") ? 1 : 0]; });
        $database->method('fetchArray')->willReturnCallback(static function () use (&$read, &$sql, &$current) {
            if ($read || !str_contains($sql, 'cat_weight = 1')) {
                return false;
            }
            $read = true;
            return ['cat_id' => 3, 'cat_title' => $current];
        });
        $database->method('getAffectedRows')->willReturnCallback(static function () use (&$affected) { return $affected; });
        $database->method('exec')->willReturnCallback(function ($query) use (&$current, &$affected, $directory) {
            self::assertCount(1, glob($directory . '/*.json'), 'Journal must exist before a database write.');
            self::assertStringContainsString('BINARY cat_title', $query);
            preg_match("/SET cat_title = '([^']*)'.*BINARY cat_title = BINARY '([^']*)'/", $query, $match);
            $affected = ($current === ($match[2] ?? null)) ? 1 : 0;
            if ($affected) {
                $current = $match[1];
            }
            return true;
        });
        try {
            $migrator = new DatabaseLabelMigrator($database);
            $preview = $migrator->preview();
            self::assertCount(1, $preview);
            self::assertSame('Personal', $preview[0]['before']['cat_title']);
            self::assertSame('profile', $preview[0]['dirname']);
            foreach (['_PROFILE_MI_UNKNOWN_LABEL', "_PROFILE_MI_CATEGORY_MESSAGING';", ['bad'], str_repeat('A', 192)] as $invalidKey) {
                try {
                    $migrator->applySelected([$preview[0]['id']], $directory,
                        [$preview[0]['id'] => ['cat_title' => $invalidKey]]);
                    self::fail('Invalid keys must not reach the journal or database.');
                } catch (InvalidArgumentException $exception) {
                    self::assertStringContainsString('declared language constant', $exception->getMessage());
                }
                self::assertSame('Personal', $current);
                self::assertFalse(is_dir($directory));
            }
            $batch = $migrator->applySelected([$preview[0]['id']], $directory,
                [$preview[0]['id'] => ['cat_title' => '_PROFILE_MI_CATEGORY_MESSAGING']]);
            self::assertSame(1, $batch['applied']);
            self::assertSame('_PROFILE_MI_CATEGORY_MESSAGING', $current);
            self::assertSame([], $migrator->preview());
            self::assertSame(1, $migrator->revert($batch['journal'], $directory)['applied']);
            self::assertSame('Personal', $current);
            $current = 'My custom title';
            self::assertSame(0, $migrator->revert($batch['journal'], $directory)['applied']);
            self::assertSame('My custom title', $current);
        } finally {
            foreach (glob($directory . '/*') ?: [] as $file) {
                unlink($file);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function testSecondWriteFailureRetainsJournalAndReversalRestoresOnlyAppliedRow(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/language/LabelResolver.php';
        require_once XOOPS_ROOT_PATH . '/class/language/DatabaseLabelMigrator.php';
        $directory = sys_get_temp_dir() . '/xoops-label-' . bin2hex(random_bytes(8));
        $database = $this->createMock(XoopsMySQLDatabase::class);
        $database->method('prefix')->willReturnCallback(static fn ($table) => 'test_' . $table);
        $database->method('quote')->willReturnCallback(static fn ($value) => "'" . str_replace("'", "''", $value) . "'");
        $result = (new ReflectionClass(mysqli_result::class))->newInstanceWithoutConstructor();
        $sql = '';
        $read = false;
        $values = [3 => 'Personal', 4 => 'Messaging'];
        $affected = 0;
        $writes = 0;
        $failing = true;
        $database->method('query')->willReturnCallback(static function ($query) use (&$sql, &$read, $result) {
            $sql = $query;
            $read = false;
            return $result;
        });
        $database->method('isResultSet')->willReturn(true);
        $database->method('fetchRow')->willReturnCallback(static function () use (&$sql): array {
            return [str_contains($sql, "'test_profile_category'") ? 1 : 0];
        });
        $database->method('fetchArray')->willReturnCallback(static function () use (&$read, &$sql, &$values) {
            if ($read || 1 !== preg_match('/cat_weight = ([12])/', $sql, $match)) {
                return false;
            }
            $read = true;
            $id = 2 + (int) $match[1];
            return ['cat_id' => $id, 'cat_title' => $values[$id]];
        });
        $database->method('getAffectedRows')->willReturnCallback(static function () use (&$affected): int {
            return $affected;
        });
        $database->method('exec')->willReturnCallback(function ($query) use (
            &$affected, &$failing, &$values, &$writes, $directory
        ) {
            self::assertCount(1, glob($directory . '/*.json'), 'Journal must exist before every database write.');
            ++$writes;
            if ($failing && 2 === $writes) {
                return false;
            }
            preg_match("/WHERE cat_id = (\d+).*BINARY cat_title = BINARY '([^']*)'/", $query, $where);
            preg_match("/SET cat_title = '([^']*)'/", $query, $set);
            $id = (int) ($where[1] ?? 0);
            $affected = isset($values[$id]) && $values[$id] === ($where[2] ?? null) ? 1 : 0;
            if ($affected) {
                $values[$id] = $set[1];
            }
            return true;
        });
        try {
            $migrator = new DatabaseLabelMigrator($database);
            $preview = $migrator->preview();
            self::assertCount(2, $preview);
            try {
                $migrator->applySelected(array_column($preview, 'id'), $directory);
                self::fail('The second write must fail.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Recovery journal:', $exception->getMessage());
            }
            $journals = glob($directory . '/*.json');
            self::assertCount(1, $journals);
            self::assertSame('_PROFILE_MI_CATEGORY_PERSONAL', $values[3]);
            self::assertSame('Messaging', $values[4]);

            $failing = false;
            $batch = $migrator->revert(basename($journals[0], '.json'), $directory);
            self::assertSame(1, $batch['applied']);
            self::assertSame(1, $batch['skipped']);
            self::assertSame('Personal', $values[3]);
            self::assertSame('Messaging', $values[4]);
        } finally {
            foreach (glob($directory . '/*') ?: [] as $file) {
                unlink($file);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function testMalformedJournalTargetIsRejectedBeforeAnyWrite(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/language/DatabaseLabelMigrator.php';
        $directory = sys_get_temp_dir() . '/xoops-label-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($directory, 0700, true));
        $journal = str_repeat('a', 32);
        $valid = [
            'table' => 'test_profile_category', 'id_column' => 'cat_id', 'row_id' => 3,
            'before' => ['cat_title' => 'Personal'], 'after' => ['cat_title' => '_PROFILE_MI_CATEGORY_PERSONAL'],
        ];
        file_put_contents($directory . '/' . $journal . '.json', json_encode([
            'version' => 1,
            'changes' => [$valid, array_replace($valid, ['table' => 'test_users'])],
        ], JSON_THROW_ON_ERROR));
        $database = $this->createMock(XoopsMySQLDatabase::class);
        $database->method('prefix')->willReturnCallback(static fn ($table) => 'test_' . $table);
        $database->expects(self::never())->method('exec');
        try {
            $this->expectException(InvalidArgumentException::class);
            (new DatabaseLabelMigrator($database))->revert($journal, $directory);
        } finally {
            unlink($directory . '/' . $journal . '.json');
            rmdir($directory);
        }
    }
}
