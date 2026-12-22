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

namespace include_tests;

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * xoops_groupCacheKey(): the group segment of a cache id.
 *
 * @category  Xoops
 * @package   Tests
 * @author    XOOPS Development Team
 * @copyright 2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversFunction('xoops_groupCacheKey')]
#[CoversFunction('xoops_cacheIdSecret')]
class GroupCacheKeyTest extends TestCase
{
    /** @var string[] cacheid key and lock files that did not exist before this class ran */
    private static array $createdKeyFiles = [];

    public static function setUpBeforeClass(): void
    {
        require_once XOOPS_ROOT_PATH . '/include/file_safety.php';
        // The first call creates the site's cacheid key through the production
        // FileStorage; remember whether it was there so the checkout is left as found.
        // Creating it also leaves the lock file (.lock) beside it.
        $before = glob(XOOPS_VAR_PATH . '/data/*-key-cacheid.*') ?: [];
        xoops_groupCacheKey([1]);
        $after = glob(XOOPS_VAR_PATH . '/data/*-key-cacheid.*') ?: [];
        self::$createdKeyFiles = array_diff($after, $before);
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$createdKeyFiles as $file) {
            @unlink($file);
        }
    }

    #[Test]
    public function keyIsSixteenHexCharactersAndOrderIndependent(): void
    {
        $key = xoops_groupCacheKey([3, 1, 2]);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $key);
        $this->assertSame($key, xoops_groupCacheKey([2, 3, 1]));
        $this->assertSame($key, xoops_groupCacheKey(['1', '2', '3']));
    }

    #[Test]
    public function keyDiffersBetweenGroupSets(): void
    {
        $this->assertNotSame(xoops_groupCacheKey([1]), xoops_groupCacheKey([1, 2]));
    }

    #[Test]
    public function keyIsNotDerivedFromTheDatabaseCredentials(): void
    {
        $groups = [1, 2];
        sort($groups);
        $legacy = substr(md5(implode('-', $groups)), 0, 8) . '-' . substr(md5(XOOPS_DB_PASS . XOOPS_DB_NAME . XOOPS_DB_USER), 0, 8);

        $this->assertNotSame($legacy, xoops_groupCacheKey($groups));
        $this->assertNotSame(substr(md5('1-2'), 0, 16), xoops_groupCacheKey($groups));
    }

    #[Test]
    public function keyIsTheHmacOfTheGroupSetUnderTheStoredCacheidKey(): void
    {
        $secret = (string) \Xmf\Jwt\KeyFactory::build('cacheid')->getSigning();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{128}\z/', $secret);
        $this->assertSame(substr(hash_hmac('sha256', '1-2', $secret), 0, 16), xoops_groupCacheKey([2, 1]));
    }

    // xoops_cacheIdSecret(): creating and repairing the key, in a folder of its own.

    private string $keyDir = '';

    protected function tearDown(): void
    {
        if ($this->keyDir !== '') {
            foreach (glob($this->keyDir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->keyDir);
        }
    }

    private function storage(): \Xmf\Key\FileStorage
    {
        $this->keyDir = sys_get_temp_dir() . '/xoops-cacheid-' . bin2hex(random_bytes(8));
        mkdir($this->keyDir, 0700);

        return new \Xmf\Key\FileStorage($this->keyDir, 'unit');
    }

    #[Test]
    public function secretIsCreatedWhenNoKeyIsStored(): void
    {
        $storage = $this->storage();

        $secret = xoops_cacheIdSecret($storage);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{128}\z/', $secret);
        $this->assertSame($secret, $storage->fetch('cacheid'));
        $this->assertSame($secret, xoops_cacheIdSecret($storage));
    }

    #[Test]
    public function anIntactKeyIsKept(): void
    {
        $storage = $this->storage();
        $stored = \Xmf\Random::generateKey();
        $storage->save('cacheid', $stored);

        $this->assertSame($stored, xoops_cacheIdSecret($storage));
        $this->assertFileDoesNotExist($this->keyDir . '/unit-key-cacheid.lock', 'An intact key is read without taking the lock');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function damagedKeyFiles(): array
    {
        return [
            'empty file'             => [''],
            'key of the wrong form'  => ["<?php\nreturn 'short';\n"],
            'cut off inside the key' => ["<?php\nreturn '0123abcd"],
            'no opening PHP tag'     => [str_repeat('a', 128)],
            'code that throws'       => ["<?php\nreturn NO_SUCH_CONSTANT;\n"],
        ];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('damagedKeyFiles')]
    public function aDamagedKeyIsReplacedOnce(string $content): void
    {
        $storage = $this->storage();
        file_put_contents($this->keyDir . '/unit-key-cacheid.php', $content);

        ob_start();
        $secret = xoops_cacheIdSecret($storage);
        $printed = ob_get_clean();

        $this->assertSame('', $printed);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{128}\z/', $secret);
        $this->assertSame($secret, $storage->fetch('cacheid'));
        $this->assertSame($secret, xoops_cacheIdSecret($storage));
    }

    #[Test]
    public function noSecretWhenTheKeyCannotBeStored(): void
    {
        $this->storage();
        $file = $this->keyDir . '/not-a-folder';
        touch($file);

        // A warning outside the mask of the function's own handler goes to PHP's
        // handler, not to one set here: it is displayed (unless a buffer the
        // storage opened discards it) and recorded as the last error.
        $display = ini_set('display_errors', '1');
        error_clear_last();
        ob_start();
        try {
            $secret = xoops_cacheIdSecret(new \Xmf\Key\FileStorage($file, 'unit'));
        } finally {
            $printed = (string) ob_get_clean();
            ini_set('display_errors', (string) $display);
        }
        $last = (string) (error_get_last()['message'] ?? '');

        $this->assertSame('', $secret);
        foreach ([$this->keyDir, str_replace('/', '\\', $this->keyDir)] as $path) {
            $this->assertStringNotContainsString($path, $printed, 'A native warning carrying the key path got out');
            $this->assertStringNotContainsString($path, $last, 'A native warning carrying the key path got out');
        }
    }

    #[Test]
    public function noSecretWhenTheStoredKeyStaysDamaged(): void
    {
        $this->storage();
        $storage = new class ($this->keyDir, 'unit') extends \Xmf\Key\FileStorage {
            public function fetch($name)
            {
                return 'short';
            }

            public function replaceIfDamaged($name, $data, ?callable $isIntact = null)
            {
                return false;
            }
        };

        $this->assertSame('', xoops_cacheIdSecret($storage));
    }

    #[Test]
    public function theKeyAnotherRequestStoredIsTheSecret(): void
    {
        $this->storage();
        $winner = \Xmf\Random::generateKey();
        $storage = new class ($this->keyDir, 'unit', $winner) extends \Xmf\Key\FileStorage {
            private bool $replaced = false;

            public function __construct($storagePath, $systemSecret, private readonly string $winner)
            {
                parent::__construct($storagePath, $systemSecret);
            }

            public function fetch($name)
            {
                return $this->replaced ? $this->winner : false;
            }

            public function replaceIfDamaged($name, $data, ?callable $isIntact = null)
            {
                // Another request stored its key while this one waited for the lock.
                $this->replaced = true;

                return false;
            }
        };

        $this->assertSame($winner, xoops_cacheIdSecret($storage));
    }
}
