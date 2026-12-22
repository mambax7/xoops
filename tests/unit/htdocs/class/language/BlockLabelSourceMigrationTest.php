<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class BlockLabelSourceMigrationTest extends TestCase
{
    private string $temporary;
    private string $manifest;
    private string $catalog;
    private array $rows;

    protected function setUp(): void
    {
        $this->temporary = sys_get_temp_dir() . '/xoops-block-labels-' . bin2hex(random_bytes(8));
        mkdir($this->temporary . '/htdocs/modules/smartblocks/language/english', 0700, true);
        mkdir($this->temporary . '/private', 0700);
        $this->manifest = $this->temporary . '/htdocs/modules/smartblocks/xoops_version.php';
        $this->catalog = dirname($this->manifest) . '/language/english/modinfo.php';
        file_put_contents($this->manifest, <<<'PHP'
<?php
// Scanner must not execute this manifest.
throw new RuntimeException('Manifest executed');
$modversion['blocks'][] = [
    'file' => 'smartblock.php', 'name' => 'Left SmartBlock',
    'show_func' => 'b_smartblock_show', 'options' => '1',
];
$modversion['blocks'][] = [
    'file' => 'smartblock.php', 'name' => 'Right SmartBlock',
    'show_func' => 'b_smartblock_show', 'options' => '2',
];
PHP);
        file_put_contents($this->catalog, "<?php\ndeclare(strict_types=1);\ndefine('_MI_SMARTBLOCKS_NAME', 'SmartBlocks');\n");
        $this->rows = [
            ['bid' => 10, 'dirname' => 'smartblocks', 'func_num' => 0, 'func_file' => 'smartblock.php',
                'show_func' => 'b_smartblock_show', 'name' => 'Left SmartBlock', 'title' => 'Left SmartBlock'],
            ['bid' => 11, 'dirname' => 'smartblocks', 'func_num' => 1, 'func_file' => 'smartblock.php',
                'show_func' => 'b_smartblock_show', 'name' => 'Right SmartBlock', 'title' => 'My custom heading'],
            ['bid' => 12, 'dirname' => 'quotes', 'func_num' => 1, 'func_file' => 'category.php',
                'show_func' => 'showQuotesCategory', 'name' => '_MI_QUOTES_CATEGORY_BLOCK', 'title' => '_MI_QUOTES_CATEGORY_BLOCK'],
        ];
    }

    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->temporary, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->temporary);
    }

    private function migration(): BlockLabelSourceMigration
    {
        $path = XOOPS_ROOT_PATH . '/class/language/BlockLabelSourceMigration.php';
        self::assertFileExists($path);
        require_once $path;
        require_once XOOPS_ROOT_PATH . '/class/language/LabelResolver.php';
        $db = $this->createMock(XoopsMySQLDatabase::class);
        $db->method('prefix')->willReturnCallback(static fn (string $table): string => 'test_' . $table);
        $db->method('query')->willReturn($this->createStub(mysqli_result::class));
        $db->method('isResultSet')->willReturn(true);
        $index = 0;
        $db->method('fetchArray')->willReturnCallback(function () use (&$index): array|false {
            if ($index >= count($this->rows)) {
                $index = 0;
                return false;
            }
            return $this->rows[$index++];
        });
        $db->expects(self::never())->method('exec');
        return new BlockLabelSourceMigration($db, $this->temporary . '/htdocs', $this->temporary . '/private');
    }

    public function testPreviewIncludesBothLiteralColumnsButPreservesCustomTitles(): void
    {
        $preview = $this->migration()->preview();
        self::assertCount(4, $preview);
        self::assertSame(['name', 'title', 'name', 'title'], array_column($preview, 'column'));
        self::assertSame('_MI_SMARTBLOCKS_LEFT_SMARTBLOCK', $preview[0]['key']);
        self::assertSame(['ready', 'ready', 'ready', 'custom'], array_column($preview, 'status'));
        self::assertSame([], glob($this->temporary . '/private/*'));
    }

    public function testLiteralTableGroupsMatchingFieldsAndExcludesExistingConstants(): void
    {
        $migration = $this->migration();
        $groups = $migration->literalPreview();
        self::assertCount(3, $groups);
        self::assertSame('name, title', $groups[0]['column']);
        self::assertCount(2, $groups[0]['members']);
        self::assertSame('custom', $groups[2]['status']);
        $databaseOnly = [['table' => 'test_newblocks', 'row_id' => 10,
            'before' => ['name' => 'Left SmartBlock', 'title' => 'Left SmartBlock'],
            'after' => ['name' => '_MI_SMARTBLOCKS_EXISTING', 'title' => '_MI_SMARTBLOCKS_EXISTING']]];
        self::assertCount(2, $migration->literalPreview($databaseOnly), 'Recognized existing keys must not appear in both tables.');
        $result = $migration->apply(array_fill_keys($groups[0]['members'], '_MI_SMARTBLOCKS_LEFT'));
        self::assertSame(['name', 'title'], array_column($result['labels'], 'column'));
        self::assertSame(['_MI_SMARTBLOCKS_LEFT', '_MI_SMARTBLOCKS_LEFT'], array_column($result['labels'], 'key'));
        self::assertCount(2, $migration->literalPreview(), 'Already-defined constants belong only in database migration.');
    }

    public function testSelectedSourceChangesAreBackedUpAndLeaveDatabaseRelinkingSeparate(): void
    {
        $migration = $this->migration();
        $preview = $migration->preview();
        $original = file_get_contents($this->manifest);
        $result = $migration->apply([
            $preview[0]['id'] => '_MI_SMARTBLOCKS_LEFT',
            $preview[1]['id'] => '_MI_SMARTBLOCKS_LEFT',
        ]);
        $source = file_get_contents($this->manifest);
        self::assertStringContainsString("'name' => '_MI_SMARTBLOCKS_LEFT',", $source);
        self::assertStringContainsString("'name' => 'Right SmartBlock'", $source);
        // A selected non-English modinfo may not define the newly added key yet.
        $loadable = str_replace("throw new RuntimeException('Manifest executed');", '', $source);
        file_put_contents($this->temporary . '/manifest-check.php', $loadable);
        $blocks = (static function (string $path): array {
            $modversion = [];
            include $path;
            return $modversion['blocks'];
        })($this->temporary . '/manifest-check.php');
        self::assertSame('_MI_SMARTBLOCKS_LEFT', $blocks[0]['name']);
        $entries = (new Xmf\I18n\Parser\LegacyDefineParser())->parseFile($this->catalog);
        self::assertSame('Left SmartBlock', array_column($entries, 'value', 'key')['_MI_SMARTBLOCKS_LEFT']);
        $journal = json_decode(file_get_contents($this->temporary . '/private/' . $result['journal'] . '.json'), true);
        self::assertSame($original, $journal['files']['modules/smartblocks/xoops_version.php']['before']);
        self::assertSame('relink', $migration->preview()[0]['status']);
        $this->expectException(InvalidArgumentException::class);
        $migration->apply([$preview[0]['id'] => '_MI_SMARTBLOCKS_LEFT']);
    }

    public function testStaleSourceAndConflictingConstantAreRejectedWithoutWrites(): void
    {
        $migration = $this->migration();
        $preview = $migration->preview();
        file_put_contents($this->catalog, "\ndefine('_MI_SMARTBLOCKS_LEFT', 'Different text');\n", FILE_APPEND);
        try {
            $migration->apply([$preview[0]['id'] => '_MI_SMARTBLOCKS_LEFT']);
            self::fail('A stale selection must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertSame([], glob($this->temporary . '/private/*'));
        }
        $fresh = $migration->preview();
        $this->expectException(InvalidArgumentException::class);
        $migration->apply([$fresh[0]['id'] => '_MI_SMARTBLOCKS_LEFT']);
    }

    public function testCustomTitleAndExecutableKeyCannotBeApplied(): void
    {
        $migration = $this->migration();
        $preview = $migration->preview();
        foreach ([[$preview[3]['id'], '_MI_SMARTBLOCKS_CUSTOM'], [$preview[0]['id'], '_MI_SMARTBLOCKS_X; phpinfo()']] as [$id, $key]) {
            try {
                $migration->apply([$id => $key]);
                self::fail('Unsafe selection must be rejected.');
            } catch (InvalidArgumentException) {
                self::assertSame([], glob($this->temporary . '/private/*'));
            }
        }
    }

    public function testDynamicManifestAndUnsafeFolderAreListedForManualReview(): void
    {
        file_put_contents($this->manifest, "<?php\n\$modversion['blocks'][\$i]['name'] = 'Left SmartBlock';\n");
        $this->rows[1]['dirname'] = '../smartblocks';
        $preview = $this->migration()->preview();
        self::assertSame(['manual', 'manual', 'manual', 'manual'], array_column($preview, 'status'));
    }

    public function testLegacyBlockConstantsAreReusedWithoutSourceChanges(): void
    {
        file_put_contents($this->manifest, "<?php\n\$modversion['blocks'][] = ['file'=>MGO_FILE, 'name'=>MGO_LABEL, 'show_func'=>MGO_SHOW];");
        file_put_contents($this->catalog, "<?php\ndefine('MGO_FILE', 'smartblock.php'); define('MGO_LABEL', 'Left SmartBlock'); define('MGO_MENU', 'Left SmartBlock'); define('MGO_SHOW', 'b_smartblock_show');");
        $migration = $this->migration();
        $preview = $migration->preview();
        self::assertSame('relink', $preview[0]['status']);
        self::assertSame('MGO_LABEL', $preview[0]['key']);
        self::assertSame('relink', $preview[1]['status']);
        $this->rows[0]['name'] = $this->rows[0]['title'] = 'MGO_LABEL';
        self::assertNotContains(10, array_column($migration->preview(), 'bid'));
        self::assertSame([], glob($this->temporary . '/private/*'));
    }

    public function testRelinkerAndBlockDisplayUseOnlyTheOwningModulesLegacyKey(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/language/DatabaseLabelMigrator.php';
        require_once XOOPS_ROOT_PATH . '/kernel/block.php';
        $dirname = 'labeltest_' . bin2hex(random_bytes(6));
        $root = XOOPS_ROOT_PATH . '/modules/' . $dirname;
        $key = strtoupper($dirname) . '_BLOCK';
        mkdir($root . '/language/english', 0700, true);
        try {
            file_put_contents($root . '/language/english/modinfo.php', "<?php\ndefine('" . $key . "', 'Spotlights'); define('" . $key . "_MENU', 'Spotlights');");
            file_put_contents($root . '/xoops_version.php', "<?php\n\$modversion['blocks'][] = ['file'=>'spotlights.php', 'name'=>" . $key . ", 'show_func'=>'show_spotlights'];");
            $module = $this->createMock(XoopsModule::class);
            $module->method('getInfo')->willReturn([
                ['file' => 'spotlights.php', 'name' => 'Spotlights', 'show_func' => 'show_spotlights'],
            ]);
            $definitions = DatabaseLabelMigrator::blockDefinitions($dirname, $module);
            self::assertCount(1, $definitions);
            self::assertSame($key, $definitions[0]['key']);
            self::assertSame(['name'], DatabaseLabelMigrator::labelColumns(
                ['name' => 'Spotlights', 'title' => 'My custom heading'],
                $key,
                DatabaseLabelMigrator::labelValues($dirname, $key),
            ));
            $block = new XoopsBlock();
            $block->setVar('dirname', $dirname);
            $block->setVar('title', $key);
            self::assertSame('Spotlights', $block->title('n'), 'Missing active-pack keys fall back to the verified English catalog.');
            define($key, 'Projecteurs');
            self::assertSame('Projecteurs', $block->title('n'));
            self::assertFalse(XoopsLabelResolver::isToken($key, 'unrelated_module'));
            self::assertSame('PHP_VERSION', XoopsLabelResolver::resolve('PHP_VERSION', $dirname));
            self::assertSame('CUSTOM_HEADING', XoopsLabelResolver::resolve('CUSTOM_HEADING', $dirname));
            self::assertSame($key, XoopsLabelResolver::resolve($key, '../' . $dirname));
        } finally {
            unlink($root . '/xoops_version.php');
            unlink($root . '/language/english/modinfo.php');
            rmdir($root . '/language/english');
            rmdir($root . '/language');
            rmdir($root);
        }
    }

    public function testEmptyArrayInitializationPreservesExplicitAndAppendedBlockIndices(): void
    {
        $original = file_get_contents($this->manifest);
        $indexed = preg_replace('/\[\x27blocks\x27\]\[\]/', "['blocks'][9]", $original, 1);
        $this->rows[0]['func_num'] = 9;
        $this->rows[1]['func_num'] = 10;
        foreach (['[]', 'array()'] as $empty) {
            file_put_contents($this->manifest, str_replace('<?php', "<?php\n\$modversion['blocks'] = " . $empty . ';', $indexed));
            $migration = $this->migration();
            $preview = $migration->preview();
            self::assertSame(['ready', 'ready', 'ready', 'custom'], array_column($preview, 'status'));
            $migration->apply([$preview[0]['id'] => $preview[0]['key']]);
            self::assertSame('relink', $migration->preview()[0]['status']);
            self::assertStringContainsString("\$modversion['blocks'] = " . $empty . ';', file_get_contents($this->manifest));
            self::assertStringContainsString("'name' => 'Right SmartBlock'", file_get_contents($this->manifest));
        }
    }

    public function testConditionalAndUnpackedDefinitionsAreNeverAutomaticallyRewritten(): void
    {
        $block = "\$modversion['blocks'][] = ['name'=>'Left SmartBlock', 'file'=>'smartblock.php', 'show_func'=>'b_smartblock_show'];";
        foreach ([
                     '<?php if (true) ' . $block,
            "<?php if (false) \$modversion['blocks'] = []; " . $block,
            '<?php ' . $block . "\n\$modversion['blocks'] = [];",
            "<?php if (true): \$other = 1; " . $block . ' endif;',
                     str_replace('];', ", ...['name'=>'Left SmartBlock']];", '<?php ' . $block),
                     str_replace('];', ", 'na'.'me'=>'Left SmartBlock'];", '<?php ' . $block),
        ] as $source) {
            file_put_contents($this->manifest, $source);
            self::assertSame('manual', $this->migration()->preview()[0]['status'], $source);
        }
    }

    public function testMixedPhpAndDuplicateCatalogDefinitionsNeedManualReview(): void
    {
        foreach ([
                     '<?php if (false): ?>hidden<?php endif;',
                     "<?php define('_MI_SMARTBLOCKS_LEFT', 'Other'); define('_MI_SMARTBLOCKS_LEFT', 'Left SmartBlock');",
        ] as $source) {
            file_put_contents($this->catalog, $source);
            self::assertSame('manual', $this->migration()->preview()[0]['status']);
        }
    }

    public function testBackupDirectoryInsideDocumentRootCannotReceiveSourceCopies(): void
    {
        $migration = $this->migration();
        $preview = $migration->preview();
        $property = new ReflectionProperty($migration, 'db');
        $unsafe = new BlockLabelSourceMigration($property->getValue($migration), $this->temporary . '/htdocs', $this->temporary . '/htdocs/backups');
        $before = file_get_contents($this->manifest);
        try {
            $unsafe->apply([$preview[0]['id'] => $preview[0]['key']]);
            self::fail('Backups inside the document root must be rejected.');
        } catch (RuntimeException) {
            self::assertSame($before, file_get_contents($this->manifest));
            self::assertSame([], glob($this->temporary . '/htdocs/backups/*.json'));
        }
    }
}
