<?php

declare(strict_types=1);

namespace modulesprotector\admin;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for M-3: prefix_manager.php prefix validation.
 *
 * The protector prefix manager validates DB prefix input using
 * validatePrefix() which rejects (dies) on invalid characters
 * rather than silently stripping them. This prevents destructive
 * operations from targeting the wrong table set.
 */
class PrefixManagerSanitizationTest extends TestCase
{
    /** Same pattern used in prefix_manager.php */
    private const INVALID_CHAR_PATTERN = '/[^0-9A-Za-z_-]/';

    /**
     * Simulate validatePrefix(): return value if valid, null if it would die.
     */
    private function isValidPrefix(string $value): bool
    {
        return !preg_match(self::INVALID_CHAR_PATTERN, $value);
    }

    #[Test]
    public function acceptsUppercaseLetters(): void
    {
        $this->assertTrue($this->isValidPrefix('MyPrefix'));
    }

    #[Test]
    public function acceptsLowercaseLetters(): void
    {
        $this->assertTrue($this->isValidPrefix('xoops'));
    }

    #[Test]
    public function acceptsMixedCase(): void
    {
        $this->assertTrue($this->isValidPrefix('XoOps_Test'));
    }

    #[Test]
    public function acceptsUnderscores(): void
    {
        $this->assertTrue($this->isValidPrefix('my_prefix_2'));
    }

    #[Test]
    public function acceptsNumbers(): void
    {
        $this->assertTrue($this->isValidPrefix('prefix123'));
    }

    #[Test]
    public function acceptsHyphens(): void
    {
        $this->assertTrue($this->isValidPrefix('my-prefix'));
    }

    #[Test]
    public function rejectsSpecialCharacters(): void
    {
        $this->assertFalse($this->isValidPrefix('pre!fix'));
    }

    #[Test]
    public function rejectsSpaces(): void
    {
        $this->assertFalse($this->isValidPrefix('my prefix'));
    }

    #[Test]
    public function rejectsSqlInjectionChars(): void
    {
        $this->assertFalse($this->isValidPrefix("xoops'; DROP TABLE --"));
    }

    #[Test]
    public function acceptsEmptyString(): void
    {
        // Empty prefix is valid at the pattern level (copy action generates a random one)
        $this->assertTrue($this->isValidPrefix(''));
    }

    public static function validPrefixProvider(): array
    {
        return [
            'simple lowercase'     => ['xoops'],
            'with underscore'      => ['xoops_test'],
            'uppercase'            => ['XOOPS'],
            'mixed case'           => ['XoopsDB'],
            'numbers'              => ['x2prefix3'],
            'underscore separated' => ['my_Db_prefix'],
            'with hyphens'         => ['my-prefix-2'],
        ];
    }

    #[Test]
    #[DataProvider('validPrefixProvider')]
    public function acceptsValidPrefixes(string $input): void
    {
        $this->assertTrue($this->isValidPrefix($input));
    }

    public static function invalidPrefixProvider(): array
    {
        return [
            'exclamation'   => ['prod!old'],
            'semicolon'     => ["xoops';"],
            'space'         => ['my prefix'],
            'dot'           => ['xoops.test'],
            'at sign'       => ['prefix@db'],
            'backtick'      => ['prefix`test'],
        ];
    }

    #[Test]
    #[DataProvider('invalidPrefixProvider')]
    public function rejectsInvalidPrefixes(string $input): void
    {
        $this->assertFalse($this->isValidPrefix($input));
    }

    #[Test]
    public function sourceFileUsesValidatePrefixNotPregReplace(): void
    {
        $source = file_get_contents(
            XOOPS_PATH . '/modules/protector/admin/prefix_manager.php'
        );
        $this->assertNotFalse($source, 'Failed to read prefix_manager.php');

        // The file should use validatePrefix() helper, not inline preg_replace for prefix values
        $this->assertStringContainsString('validatePrefix(', $source,
            'prefix_manager.php must use validatePrefix() to reject invalid input');
        // Verify getCmd is NOT used for prefix values
        $this->assertStringNotContainsString('getCmd', $source,
            'prefix_manager.php must not use getCmd() which lowercases values');
        // Verify no inline preg_replace sanitization of prefix values remains
        $this->assertStringNotContainsString('preg_replace(PREFIX_INVALID_CHAR_PATTERN,', $source,
            'prefix_manager.php must not silently strip characters — use validatePrefix() to reject');
    }

    #[Test]
    public function copySkipsViewDefinitionsBeforeCheckingTableDdl(): void
    {
        $source = file_get_contents(XOOPS_PATH . '/modules/protector/admin/prefix_manager.php');
        $this->assertNotFalse($source);
        $this->assertMatchesRegularExpression(
            '/if \(isset\(\$row_create\[\'Create View\'\]\)\) \{\s+continue;\s+\}\s+\$create_old/',
            $source
        );
    }

    #[Test]
    public function prefixActionsDoNotWriteQueryLogsToTheSession(): void
    {
        $source = file_get_contents(XOOPS_PATH . '/modules/protector/admin/prefix_manager.php');
        $this->assertNotFalse($source);
        $this->assertStringNotContainsString("->dump('queries')", $source);
        $this->assertStringNotContainsString("\$_SESSION['protector_logger'] =", $source);
    }

    #[Test]
    public function onlyTheCopyRunsWithoutForeignKeyChecks(): void
    {
        $source = file_get_contents(XOOPS_PATH . '/modules/protector/admin/prefix_manager.php');
        $this->assertNotFalse($source);
        // The delete leaves the checks to the server.
        $this->assertSame(1, substr_count($source, 'prefixManagerWithoutForeignKeyChecks($db,'));
        $this->assertMatchesRegularExpression(
            '/finally\s*\{\s*\$sql = \'SET SESSION FOREIGN_KEY_CHECKS = @protector_fk_checks, SESSION SQL_MODE = @protector_sql_mode\'/',
            $source
        );
    }

    #[Test]
    public function backupsSkipViewsAndRestoreTheImportConnectionSetting(): void
    {
        $source = file_get_contents(XOOPS_PATH . '/modules/protector/admin/prefix_manager.php');
        $this->assertNotFalse($source);
        $this->assertMatchesRegularExpression(
            '/isset\(\$create\[\'Create View\'\]\)\)\s*\{\s*continue;/',
            $source
        );
        $this->assertStringContainsString('SET @protector_fk_checks = @@SESSION.FOREIGN_KEY_CHECKS;', $source);
        $this->assertStringContainsString('SET FOREIGN_KEY_CHECKS = @protector_fk_checks;', $source);
        $this->assertStringContainsString("SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';", $source);
        $this->assertStringContainsString('SET SQL_MODE = @protector_sql_mode;', $source);
        $this->assertStringContainsString('SET NAMES $charset;', $source);
    }

    #[Test]
    public function failedPrefixWritesUseAnErrorInsteadOfTheSuccessMessage(): void
    {
        $source = file_get_contents(XOOPS_PATH . '/modules/protector/admin/prefix_manager.php');
        $this->assertNotFalse($source);
        foreach (['copyErrors', 'dropErrors'] as $errors) {
            $this->assertStringContainsString('$' . $errors . " ? implode('<br>', $" . $errors . ') : _AM_MSG_DBUPDATED', $source);
        }
    }

    /** Load one helper of the page, which cannot be included in a test. */
    private static function helper(string $name): callable
    {
        if (!function_exists($name)) {
            $source = str_replace("\r\n", "\n", (string) file_get_contents(XOOPS_PATH . '/modules/protector/admin/prefix_manager.php'));
            self::assertSame(1, preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match));
            eval($match[0]);
        }

        return $name(...);
    }

    #[Test]
    public function foreignKeysPointToTheCopiedTables(): void
    {
        self::helper('prefixManagerQuoteIdentifier');
        $rewrite = self::helper('prefixManagerRewriteForeignKeys');
        $sql     = "CREATE TABLE `new_items` (\n  `cid` int COMMENT 'REFERENCES `old_x`',\n"
            . "  CONSTRAINT `old_fk` FOREIGN KEY (`cid`) REFERENCES `old_category` (`id`) ON DELETE CASCADE,\n"
            . "  CONSTRAINT `old_fk2` FOREIGN KEY (`cid`) REFERENCES `old_test_users` (`id`),\n"
            . "  CONSTRAINT `other_fk` FOREIGN KEY (`cid`) REFERENCES `shared` (`id`)\n) ENGINE=InnoDB";

        $this->assertSame(
            // old_test is another site: its table is not copied, so the key still points to it.
            str_replace(['`old_fk`', '`old_fk2`', '`old_category`', '`other_fk`'], ['`new_fk`', '`new_fk2`', '`new_category`', '`new_other_fk_' . substr(hash('sha256', 'other_fk'), 0, 8) . '`'], $sql),
            $rewrite($sql, 'old', 'new', ['old_items', 'old_category'], 'strval')
        );
    }

    #[Test]
    public function copiedForeignKeysGetNewNamesThatTheServerAccepts(): void
    {
        self::helper('prefixManagerQuoteIdentifier');
        $rewrite = self::helper('prefixManagerRewriteForeignKeys');
        $long    = str_repeat('k', 64);
        $sql     = "  CONSTRAINT `$long` FOREIGN KEY (`a`) REFERENCES `OLD_category` (`id`),\n"
            . '  CONSTRAINT `' . substr($long, 1) . 'x` FOREIGN KEY (`b`) REFERENCES `OLD_category` (`id`)';

        $result = $rewrite($sql, 'old', 'new', ['old_category'], 'strtolower');

        $this->assertSame(2, preg_match_all('/CONSTRAINT `(new_[^`]+)`/', $result, $match));
        $this->assertSame([64, 64], array_map('strlen', $match[1]));
        $this->assertNotSame($match[1][0], $match[1][1]);
        $two = $rewrite("  CONSTRAINT `old_fk` FOREIGN KEY (`a`) REFERENCES `x` (`id`),\n  CONSTRAINT `fk` FOREIGN KEY (`b`) REFERENCES `x` (`id`)", 'old', 'new', [], 'strval');
        $this->assertSame(2, preg_match_all('/CONSTRAINT `(new_[^`]+)`/', $two, $match));
        $this->assertNotSame($match[1][0], $match[1][1], 'old_fk and fk stay different');
        $this->assertSame(2, substr_count($result, 'REFERENCES `new_category`'), 'the server compares names without case');
    }

    #[Test]
    public function aLongerPrefixKeepsItsTables(): void
    {
        $owns   = self::helper('prefixManagerOwnsTable');
        $tables = [
            'foo_users', 'foo_xoopscomments', 'foo_bar_items', 'foo_bar_users', 'foo_bar_xoopscomments',
            'foo_shop_users', 'foobar_users', 'FOO_CASE_users', 'FOO_CASE_xoopscomments',
        ];

        $this->assertTrue($owns('foo_users', 'foo', $tables, 'strval'));
        $this->assertFalse($owns('foo_bar_items', 'foo', $tables, 'strval'), 'foo_bar is a site of its own');
        $this->assertFalse($owns('foo_bar_xoopscomments', 'foo', $tables, 'strval'));
        $this->assertTrue($owns('foo_bar_items', 'foo_bar', $tables, 'strval'));
        $this->assertTrue($owns('foo_shop_users', 'foo', $tables, 'strval'), 'a module table, not a site');
        $this->assertFalse($owns('foobar_users', 'foo', $tables, 'strval'));
        $this->assertFalse($owns('foo_case_users', 'foo', $tables, 'strtolower'));
        $this->assertTrue($owns('foo_case_users', 'foo', $tables, 'strval'), 'the server tells the names apart');
    }

    #[Test]
    public function settingsAreRestoredWhenTheOperationFails(): void
    {
        $without = self::helper('prefixManagerWithoutForeignKeyChecks');
        $sent    = [];
        $db      = $this->createStub(\XoopsMySQLDatabase::class);
        $db->method('exec')->willReturnCallback(static function (string $sql) use (&$sent): bool {
            $sent[] = $sql;

            return true;
        });

        try {
            $without($db, static function () use (&$sent): never {
                $sent[] = 'work';
                throw new \DomainException('stop');
            });
            $this->fail('The exception must reach the caller.');
        } catch (\DomainException) {
        }

        $this->assertCount(3, $sent);
        $this->assertStringContainsString('SESSION FOREIGN_KEY_CHECKS = 0', $sent[0]);
        $this->assertSame('work', $sent[1]);
        $this->assertSame('SET SESSION FOREIGN_KEY_CHECKS = @protector_fk_checks, SESSION SQL_MODE = @protector_sql_mode', $sent[2]);
    }

    #[Test]
    public function getCmdWouldLowercaseButValidateDoesNot(): void
    {
        // Demonstrate the problem: strtolower (what getCmd does) loses case
        $input = 'MyPrefix_Test';
        $getCmdResult = strtolower($input);

        $this->assertSame('myprefix_test', $getCmdResult, 'getCmd lowercases');
        $this->assertTrue($this->isValidPrefix($input), 'validatePrefix accepts mixed case');
    }
}
