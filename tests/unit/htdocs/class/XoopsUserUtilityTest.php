<?php
declare(strict_types=1);

namespace xoopsclass;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/userutility.php';

/**
 * Unit tests for XoopsUserUtility::getIP().
 *
 * This class tests the static getIP() method which checks various proxy-related
 * $_SERVER headers and falls back to Xmf\IPAddress::fromRequest() (which uses
 * REMOTE_ADDR). The method returns either a dotted-quad string or an ip2long()
 * integer depending on the $asString parameter.
 *
 * Other methods (sendWelcome, validate, getUnameFromId, getUnameFromIds) depend
 * heavily on DB/mailer/global state and are not tested here.
 */
#[CoversClass(\XoopsUserUtility::class)]
class XoopsUserUtilityTest extends TestCase
{
    /**
     * @var array Backup of the original $_SERVER superglobal
     */
    private array $originalServer;

    /**
     * @var bool Whether Xmf\IPAddress is available in this environment
     */
    private static bool $xmfAvailable = false;

    public static function setUpBeforeClass(): void
    {
        self::$xmfAvailable = class_exists('Xmf\\IPAddress');
    }

    protected function setUp(): void
    {
        if (!self::$xmfAvailable) {
            $this->markTestSkipped('Xmf\\IPAddress class is not available in this test environment.');
        }

        $this->originalServer = $_SERVER;

        // Clear all proxy-related headers so each test starts from a clean state
        unset(
            $_SERVER['HTTP_X_FORWARDED_FOR'],
            $_SERVER['HTTP_X_FORWARDED'],
            $_SERVER['HTTP_FORWARDED_FOR'],
            $_SERVER['HTTP_FORWARDED'],
            $_SERVER['HTTP_VIA'],
            $_SERVER['HTTP_X_COMING_FROM'],
            $_SERVER['HTTP_COMING_FROM']
        );

        // Ensure REMOTE_ADDR has a known default
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        // Ensure ProxyCheck does not interfere: clear xoopsConfig proxy_env
        // so ProxyCheck::getProxyEnvConfig() returns false and fromRequest()
        // uses REMOTE_ADDR directly.
        if (isset($GLOBALS['xoopsConfig'])) {
            unset($GLOBALS['xoopsConfig']['proxy_env']);
        }
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->originalServer;
        if ('' !== $this->keyDir && is_dir($this->keyDir)) {
            foreach (glob($this->keyDir . '/*') ?: [] as $path) {
                is_dir($path) ? rmdir($path) : unlink($path);
            }
            rmdir($this->keyDir);
        }
        $this->keyDir = '';
    }

    // ---------------------------------------------------------------
    // Basic return type tests
    // ---------------------------------------------------------------

    /**
     * getIP(false) should return an integer (ip2long result) by default.
     */
    public function testGetIPDefaultReturnsInteger(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.168.1.100';

        $result = \XoopsUserUtility::getIP(false);

        $this->assertIsInt($result);
    }

    /**
     * getIP(true) should return a dotted-quad string.
     */
    public function testGetIPAsStringReturnsString(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.168.1.100';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertIsString($result);
    }

    /**
     * When called with no arguments, getIP() defaults to $asString=false
     * and returns an integer.
     */
    public function testGetIPNoArgumentReturnsInteger(): void
    {
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';

        $result = \XoopsUserUtility::getIP();

        $this->assertIsInt($result);
    }

    // ---------------------------------------------------------------
    // REMOTE_ADDR fallback tests
    // ---------------------------------------------------------------

    /**
     * When no proxy headers are set, getIP(true) should return REMOTE_ADDR.
     */
    public function testFallsBackToRemoteAddrWhenNoProxyHeaders(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.50';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('203.0.113.50', $result);
    }

    /**
     * When no proxy headers are set, getIP(false) should return ip2long of REMOTE_ADDR.
     */
    public function testFallsBackToRemoteAddrAsIntegerWhenNoProxyHeaders(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.50';

        $result = \XoopsUserUtility::getIP(false);

        $this->assertSame(ip2long('203.0.113.50'), $result);
    }

    /**
     * When all proxy headers are set to empty string, should use REMOTE_ADDR.
     */
    public function testUsesRemoteAddrWhenAllProxyHeadersEmpty(): void
    {
        $_SERVER['REMOTE_ADDR'] = '198.51.100.25';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '';
        $_SERVER['HTTP_X_FORWARDED']     = '';
        $_SERVER['HTTP_FORWARDED_FOR']   = '';
        $_SERVER['HTTP_FORWARDED']       = '';
        $_SERVER['HTTP_VIA']             = '';
        $_SERVER['HTTP_X_COMING_FROM']   = '';
        $_SERVER['HTTP_COMING_FROM']     = '';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('198.51.100.25', $result);
    }

    // ---------------------------------------------------------------
    // Individual proxy header tests
    // ---------------------------------------------------------------

    /**
     * HTTP_X_FORWARDED_FOR should be used when present.
     */
    public function testReadsHttpXForwardedFor(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '192.168.1.10';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('192.168.1.10', $result);
    }

    /**
     * HTTP_X_FORWARDED should be used when present (and X_FORWARDED_FOR absent).
     */
    public function testReadsHttpXForwarded(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_X_FORWARDED'] = '192.168.2.20';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('192.168.2.20', $result);
    }

    /**
     * HTTP_FORWARDED_FOR should be used when present (and higher-priority headers absent).
     */
    public function testReadsHttpForwardedFor(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_FORWARDED_FOR'] = '192.168.3.30';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('192.168.3.30', $result);
    }

    /**
     * HTTP_FORWARDED should be used when present (and higher-priority headers absent).
     */
    public function testReadsHttpForwarded(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_FORWARDED'] = '192.168.4.40';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('192.168.4.40', $result);
    }

    /**
     * HTTP_VIA should be used when present (and higher-priority headers absent).
     */
    public function testReadsHttpVia(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_VIA'] = '192.168.5.50';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('192.168.5.50', $result);
    }

    /**
     * HTTP_X_COMING_FROM should be used when present (and higher-priority headers absent).
     */
    public function testReadsHttpXComingFrom(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_X_COMING_FROM'] = '192.168.6.60';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('192.168.6.60', $result);
    }

    /**
     * HTTP_COMING_FROM should be used when present (and higher-priority headers absent).
     */
    public function testReadsHttpComingFrom(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_COMING_FROM'] = '192.168.7.70';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('192.168.7.70', $result);
    }

    // ---------------------------------------------------------------
    // Priority / precedence tests
    // ---------------------------------------------------------------

    /**
     * HTTP_X_FORWARDED_FOR takes precedence over all other proxy headers.
     */
    public function testXForwardedForTakesPrecedenceOverOtherHeaders(): void
    {
        $_SERVER['REMOTE_ADDR']          = '127.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '10.1.1.1';
        $_SERVER['HTTP_X_FORWARDED']     = '10.2.2.2';
        $_SERVER['HTTP_FORWARDED_FOR']   = '10.3.3.3';
        $_SERVER['HTTP_FORWARDED']       = '10.4.4.4';
        $_SERVER['HTTP_VIA']             = '10.5.5.5';
        $_SERVER['HTTP_X_COMING_FROM']   = '10.6.6.6';
        $_SERVER['HTTP_COMING_FROM']     = '10.7.7.7';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('10.1.1.1', $result);
    }

    /**
     * HTTP_X_FORWARDED takes precedence when HTTP_X_FORWARDED_FOR is absent.
     */
    public function testXForwardedTakesPrecedenceOverLowerHeaders(): void
    {
        $_SERVER['REMOTE_ADDR']        = '127.0.0.1';
        $_SERVER['HTTP_X_FORWARDED']   = '10.2.2.2';
        $_SERVER['HTTP_FORWARDED_FOR'] = '10.3.3.3';
        $_SERVER['HTTP_FORWARDED']     = '10.4.4.4';
        $_SERVER['HTTP_VIA']           = '10.5.5.5';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('10.2.2.2', $result);
    }

    /**
     * HTTP_FORWARDED_FOR takes precedence when higher-priority headers are absent.
     */
    public function testForwardedForTakesPrecedenceOverLowerHeaders(): void
    {
        $_SERVER['REMOTE_ADDR']        = '127.0.0.1';
        $_SERVER['HTTP_FORWARDED_FOR'] = '10.3.3.3';
        $_SERVER['HTTP_FORWARDED']     = '10.4.4.4';
        $_SERVER['HTTP_VIA']           = '10.5.5.5';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('10.3.3.3', $result);
    }

    // ---------------------------------------------------------------
    // IPv4 correctness tests
    // ---------------------------------------------------------------

    /**
     * A standard public IPv4 address should be returned as-is in string mode.
     */
    public function testHandlesPublicIpv4Correctly(): void
    {
        $_SERVER['REMOTE_ADDR'] = '8.8.8.8';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('8.8.8.8', $result);
    }

    /**
     * The ip2long value should match PHP's ip2long() for the same address.
     */
    public function testIp2longMatchesPhpIp2long(): void
    {
        $_SERVER['REMOTE_ADDR'] = '172.16.254.1';

        $result = \XoopsUserUtility::getIP(false);

        $this->assertSame(ip2long('172.16.254.1'), $result);
    }

    /**
     * Test with the loopback address 127.0.0.1.
     */
    public function testHandlesLoopbackAddress(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        $resultString  = \XoopsUserUtility::getIP(true);
        $resultInteger = \XoopsUserUtility::getIP(false);

        $this->assertSame('127.0.0.1', $resultString);
        $this->assertSame(ip2long('127.0.0.1'), $resultInteger);
    }

    /**
     * Test with the address 0.0.0.0.
     */
    public function testHandlesZeroAddress(): void
    {
        $_SERVER['REMOTE_ADDR'] = '0.0.0.0';

        $resultString = \XoopsUserUtility::getIP(true);

        $this->assertSame('0.0.0.0', $resultString);
    }

    /**
     * Test with 255.255.255.255 (broadcast address).
     */
    public function testHandlesBroadcastAddress(): void
    {
        $_SERVER['REMOTE_ADDR'] = '255.255.255.255';

        $resultString  = \XoopsUserUtility::getIP(true);
        $resultInteger = \XoopsUserUtility::getIP(false);

        $this->assertSame('255.255.255.255', $resultString);
        $this->assertSame(ip2long('255.255.255.255'), $resultInteger);
    }

    // ---------------------------------------------------------------
    // Invalid proxy IP tests (falls back to REMOTE_ADDR)
    // ---------------------------------------------------------------

    /**
     * When the proxy header contains an invalid IP, getIP should fall back
     * to Xmf\IPAddress::fromRequest() which uses REMOTE_ADDR.
     */
    public function testInvalidProxyIpFallsBackToRemoteAddr(): void
    {
        $_SERVER['REMOTE_ADDR']          = '198.51.100.10';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = 'not-a-valid-ip';

        $result = \XoopsUserUtility::getIP(true);

        // The invalid proxy IP causes Xmf\IPAddress->asReadable() to return false,
        // so getIP falls back to Xmf\IPAddress::fromRequest() which uses REMOTE_ADDR.
        $this->assertSame('198.51.100.10', $result);
    }

    /**
     * A proxy header containing "unknown" (commonly sent by proxies) should
     * fall back to REMOTE_ADDR.
     */
    public function testProxyHeaderUnknownFallsBackToRemoteAddr(): void
    {
        $_SERVER['REMOTE_ADDR']          = '198.51.100.20';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = 'unknown';

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame('198.51.100.20', $result);
    }

    // ---------------------------------------------------------------
    // Proxy header with valid IP in integer mode
    // ---------------------------------------------------------------

    /**
     * When a proxy header contains a valid IP and asString is false,
     * the result should be the ip2long() of that proxy IP.
     */
    public function testProxyHeaderReturnsIntegerWhenAsStringFalse(): void
    {
        $_SERVER['REMOTE_ADDR']          = '127.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '10.20.30.40';

        $result = \XoopsUserUtility::getIP(false);

        $this->assertSame(ip2long('10.20.30.40'), $result);
    }

    // ---------------------------------------------------------------
    // Data provider tests for multiple IPs
    // ---------------------------------------------------------------

    /**
     * @return array<string, array{string, int}>
     */
    public static function ipAddressProvider(): array
    {
        return [
            'class A private'  => ['10.0.0.1',       ip2long('10.0.0.1')],
            'class B private'  => ['172.16.0.1',      ip2long('172.16.0.1')],
            'class C private'  => ['192.168.0.1',     ip2long('192.168.0.1')],
            'public DNS'       => ['8.8.4.4',         ip2long('8.8.4.4')],
            'loopback'         => ['127.0.0.1',       ip2long('127.0.0.1')],
            'high octets'      => ['250.200.150.100', ip2long('250.200.150.100')],
        ];
    }

    /**
     * @param string $ip       The IP address to set as REMOTE_ADDR
     * @param int    $expected The expected ip2long() value
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('ipAddressProvider')]
    public function testVariousIpAddressesReturnCorrectIp2long(string $ip, int $expected): void
    {
        $_SERVER['REMOTE_ADDR'] = $ip;

        $result = \XoopsUserUtility::getIP(false);

        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function ipStringProvider(): array
    {
        return [
            'class A private'  => ['10.0.0.1'],
            'class B private'  => ['172.16.0.1'],
            'class C private'  => ['192.168.0.1'],
            'public DNS'       => ['8.8.4.4'],
            'loopback'         => ['127.0.0.1'],
            'high octets'      => ['250.200.150.100'],
        ];
    }

    /**
     * @param string $ip The IP address to set as REMOTE_ADDR
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('ipStringProvider')]
    public function testVariousIpAddressesReturnCorrectString(string $ip): void
    {
        $_SERVER['REMOTE_ADDR'] = $ip;

        $result = \XoopsUserUtility::getIP(true);

        $this->assertSame($ip, $result);
    }

    // ---------------------------------------------------------------
    // Edge case: REMOTE_ADDR missing entirely
    // ---------------------------------------------------------------

    /**
     * When REMOTE_ADDR is not set (e.g., CLI), Xmf\IPAddress::fromRequest()
     * defaults to '0.0.0.0'. The result should reflect that.
     */
    public function testMissingRemoteAddrDefaultsToZeroAddress(): void
    {
        unset($_SERVER['REMOTE_ADDR']);

        $result = \XoopsUserUtility::getIP(true);

        // Xmf\IPAddress::fromRequest() uses '0.0.0.0' when REMOTE_ADDR is absent
        $this->assertSame('0.0.0.0', $result);
    }

    // ------------------------------------------------------------------
    // rememberFingerprint(): the claim a remember-me token carries so that a
    // change to the stored password hash revokes every earlier token.
    // ------------------------------------------------------------------

    private const FIXTURE_HASH = '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012345678';
    private const FIXTURE_KEY  = 'unit-test-signing-key';

    private static function userWithHash(?string $hash): \XoopsUser
    {
        require_once XOOPS_ROOT_PATH . '/kernel/user.php';
        $user = new \XoopsUser();
        $user->setVar('pass', $hash);

        return $user;
    }

    public function testRememberFingerprintIsAKeyedDigestOfTheStoredHash(): void
    {
        // hash_hmac('sha256', 'xoops-remember-pfp:' . FIXTURE_HASH, FIXTURE_KEY)
        $this->assertSame(
            'd61603731b34683b6c7f41f8bb89e1c2de86e9b852bfd29fbe9c1c766c50e9e3',
            \XoopsUserUtility::rememberFingerprint(self::userWithHash(self::FIXTURE_HASH), self::FIXTURE_KEY)
        );
    }

    public function testRememberFingerprintIsStableForTheSameHash(): void
    {
        $this->assertSame(
            \XoopsUserUtility::rememberFingerprint(self::userWithHash(self::FIXTURE_HASH), self::FIXTURE_KEY),
            \XoopsUserUtility::rememberFingerprint(self::userWithHash(self::FIXTURE_HASH), self::FIXTURE_KEY)
        );
    }

    public function testRememberFingerprintChangesWhenTheSamePasswordIsRehashed(): void
    {
        $first  = password_hash('secret', PASSWORD_DEFAULT);
        $second = password_hash('secret', PASSWORD_DEFAULT);
        $this->assertNotSame($first, $second, 'password_hash() salts every call');

        $this->assertNotSame(
            \XoopsUserUtility::rememberFingerprint(self::userWithHash($first), self::FIXTURE_KEY),
            \XoopsUserUtility::rememberFingerprint(self::userWithHash($second), self::FIXTURE_KEY)
        );
    }

    public function testRememberFingerprintChangesWithTheSigningKey(): void
    {
        $this->assertNotSame(
            \XoopsUserUtility::rememberFingerprint(self::userWithHash(self::FIXTURE_HASH), self::FIXTURE_KEY),
            \XoopsUserUtility::rememberFingerprint(self::userWithHash(self::FIXTURE_HASH), 'another-key')
        );
    }

    // rememberKey(): one snapshot of the signing bytes shared by the
    // fingerprint and the token signature, so the two can never disagree.

    private static function keyStorage(?string $bytes): \Xmf\Key\ArrayStorage
    {
        $storage = new \Xmf\Key\ArrayStorage();
        if (null !== $bytes) {
            $storage->save('rememberme', $bytes);
        }

        return $storage;
    }

    private static function storedKey(?string $bytes): \Xmf\Key\Basic
    {
        return new \Xmf\Key\Basic(self::keyStorage($bytes), 'rememberme');
    }

    /** Storage that holds $bytes and refuses every write. */
    private static function unwritableStorage(?string $bytes): \Xmf\Key\ArrayStorage
    {
        $storage = new class extends \Xmf\Key\ArrayStorage {
            public bool $writable = true;

            public function save($name, $data)
            {
                return $this->writable && parent::save($name, $data);
            }

            public function delete($name)
            {
                return $this->writable && parent::delete($name);
            }
        };
        if (null !== $bytes) {
            $storage->save('rememberme', $bytes);
        }
        $storage->writable = false;

        return $storage;
    }

    /** A SHA-512 hex digest, the form XMF writes. */
    private const STORED_KEY = 'b7e2c1d9a4f06e3b8d5a2c9f1e4b7d0a3c6f9e2b5d8a1c4f7e0b3d6a9c2f5e8b1d4a7c0f3e6b9d2a5c8f1e4b7d0a3c6f9e2b5d8a1c4f7e0b3d6a9c2f5e8b1d4a';

    public function testRememberKeySnapshotsTheSigningBytesOfTheStoredKey(): void
    {
        [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey(self::keyStorage(self::STORED_KEY)));

        $this->assertInstanceOf(\Xmf\Key\KeyAbstract::class, $snapshot);
        $this->assertSame(self::STORED_KEY, $snapshot->getSigning());
        $this->assertSame([], $warnings);
    }

    public function testRememberKeySnapshotIsNotAffectedByALaterChangeOfTheStoredKey(): void
    {
        $source   = self::keyStorage(self::STORED_KEY);
        $snapshot = \XoopsUserUtility::rememberKey($source);
        $source->save('rememberme', \Xmf\Random::generateKey()); // storage now holds different random bytes

        $this->assertSame(self::STORED_KEY, $snapshot->getSigning());
    }

    public function testRememberKeyAcceptsSixtyFourOrMoreLowercaseHexCharacters(): void
    {
        foreach ([substr(self::STORED_KEY, 0, 64), self::STORED_KEY] as $bytes) {
            [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey(self::keyStorage($bytes)));

            $this->assertSame($bytes, $snapshot?->getSigning());
            $this->assertSame([], $warnings);
        }
    }

    /** @return array<string, array{string}> */
    public static function damagedKeyBytes(): array
    {
        return [
            'the predictable key "1"' => ['1'],
            'empty'                   => [''],
            'cut short'               => [substr(self::STORED_KEY, 0, 63)],
            'upper case'              => [strtoupper(self::STORED_KEY)],
            'not hex'                 => [str_repeat('k', 128)],
            'trailing line feed'      => [self::STORED_KEY . "\n"],
        ];
    }

    /**
     * No valid token can have been signed with a key that is not in the form
     * XMF writes: it is replaced once, with a notice.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('damagedKeyBytes')]
    public function testRememberKeyReplacesADamagedKeyOnceAndSaysSo(string $bytes): void
    {
        $storage = self::keyStorage($bytes);
        [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));

        $this->assertInstanceOf(\Xmf\Key\KeyAbstract::class, $snapshot);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64,}$/D', $snapshot->getSigning());
        $this->assertSame($storage->fetch('rememberme'), $snapshot->getSigning(), 'the replacement is stored, not only returned');
        $this->assertCount(1, $warnings);
        $this->assertSame(E_USER_NOTICE, $warnings[0][0]);
        $this->assertStringContainsString('has been replaced', $warnings[0][1]);
    }

    /**
     * StorageInterface::fetch() returns false for a failed read: a key that
     * exists but reads as false may be intact, so it is not overwritten.
     */
    public function testRememberKeyLeavesAKeyThatExistsButCannotBeReadInOtherStorage(): void
    {
        $storage = new class extends \Xmf\Key\ArrayStorage {
            public array $saved = [];

            public function exists($name)
            {
                return true;
            }

            public function fetch($name)
            {
                return false;
            }

            public function save($name, $data)
            {
                $this->saved[] = $data;

                return true;
            }
        };
        [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));

        $this->assertNull($snapshot);
        $this->assertSame([], $storage->saved, 'an unreadable key is not replaced');
        $this->assertCount(1, $warnings);
        $this->assertSame(E_USER_WARNING, $warnings[0][0]);
    }

    public function testRememberKeyCreatesAMissingKeyWithoutANotice(): void
    {
        $storage = self::keyStorage(null);
        [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64,}$/D', $snapshot?->getSigning() ?? '');
        $this->assertSame($storage->fetch('rememberme'), $snapshot->getSigning());
        $this->assertSame([], $warnings, 'a first key on a new site is no repair');
    }

    public function testRememberKeyIsNullWhenADamagedKeyCannotBeReplaced(): void
    {
        [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey(self::unwritableStorage('1')));

        $this->assertNull($snapshot);
        $this->assertCount(1, $warnings);
        $this->assertSame(E_USER_WARNING, $warnings[0][0]);
        $this->assertStringContainsString('could not be replaced', $warnings[0][1]);
    }

    // The real key file, read by include.

    private string $keyDir = '';

    private function keyFileStorage(): \Xmf\Key\FileStorage
    {
        $this->keyDir = sys_get_temp_dir() . '/xoops-remember-' . bin2hex(random_bytes(6));
        mkdir($this->keyDir);

        return new \Xmf\Key\FileStorage($this->keyDir, 'unit');
    }

    private function keyFile(): string
    {
        return $this->keyDir . '/unit-key-rememberme.php';
    }

    public function testRememberKeyReadsTheKeyFileXmfWritesWithoutTheLock(): void
    {
        $storage = $this->keyFileStorage();
        $this->assertTrue((new \Xmf\Key\Basic($storage, 'rememberme'))->create());
        // Some XMF releases leave the lock file of create() behind, so the read is judged
        // by what it adds to the folder.
        $before = scandir($this->keyDir);

        [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64,}$/D', $snapshot?->getSigning() ?? '');
        $this->assertSame($snapshot->getSigning(), include $this->keyFile());
        $this->assertSame([], $warnings);
        $this->assertSame($before, scandir($this->keyDir), 'an intact key is read without creating a lock file');
    }

    public function testRememberKeyIsTheKeyAnotherRequestStored(): void
    {
        $this->keyFileStorage();
        file_put_contents($this->keyFile(), ''); // the damaged key both requests found
        $winner  = \Xmf\Random::generateKey();
        $storage = new class ($this->keyDir, 'unit', $winner) extends \Xmf\Key\FileStorage {
            private bool $replaced = false;

            public function __construct($storagePath, $systemSecret, private readonly string $winner)
            {
                parent::__construct($storagePath, $systemSecret);
            }

            public function fetch($name)
            {
                return $this->replaced ? $this->winner : false; // XMF reads an empty key file as false
            }

            public function replaceIfDamaged($name, $data, ?callable $isIntact = null)
            {
                // Another request stored its key while this one waited for the lock.
                $this->replaced = true;

                return false;
            }
        };

        [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));

        $this->assertSame($winner, $snapshot?->getSigning());
        $this->assertSame([], $warnings, 'this request replaced nothing');
    }

    public function testRememberKeyIsNullWhenTheStoredKeyStaysDamaged(): void
    {
        $this->keyFileStorage();
        file_put_contents($this->keyFile(), "<?php\nreturn 'short';\n");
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

        [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));

        $this->assertNull($snapshot);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
        $this->assertStringContainsString('could not be replaced', $warnings[0][1]);
    }

    /** @return array<string, array{string}> */
    public static function damagedKeyFiles(): array
    {
        return [
            'zero bytes'              => [''],
            'cut off mid-write'       => ["<?php\nreturn '" . substr(self::STORED_KEY, 0, 20)],
            'lost its PHP tag'        => [self::STORED_KEY],
            'a key of the wrong form' => ["<?php\nreturn 'not-a-hex-digest';\n"],
        ];
    }

    /**
     * A damaged file is replaced with a valid key in place, and nothing of
     * it reaches the page.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('damagedKeyFiles')]
    public function testRememberKeyReplacesADamagedKeyFile(string $contents): void
    {
        $storage = $this->keyFileStorage();
        file_put_contents($this->keyFile(), $contents);
        $this->expectOutputString('');

        [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));

        $this->assertInstanceOf(\Xmf\Key\KeyAbstract::class, $snapshot);
        $this->assertSame($snapshot->getSigning(), include $this->keyFile());
        $this->assertSame([E_USER_NOTICE], array_column($warnings, 0));
    }

    public function testRememberKeyLeavesAKeyFileItCannotReadAlone(): void
    {
        $storage = $this->keyFileStorage();
        mkdir($this->keyFile());

        [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));

        $this->assertNull($snapshot);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
        $this->assertStringContainsString('no signing bytes', $warnings[0][1]);
        $this->assertStringNotContainsString($this->keyDir, $warnings[0][1], 'no filesystem path in the report');
        $this->assertDirectoryExists($this->keyFile(), 'an unreadable key is not a damaged one');
    }

    public function testRememberKeyLeavesAnIntactKeyFileItMayNotReadAlone(): void
    {
        $storage = $this->keyFileStorage();
        $this->assertTrue((new \Xmf\Key\Basic($storage, 'rememberme'))->create());
        $intact = file_get_contents($this->keyFile());
        chmod($this->keyFile(), 0200);
        try {
            if (is_readable($this->keyFile())) {
                $this->markTestSkipped('This account can read a write-only file.');
            }
            [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));
        } finally {
            chmod($this->keyFile(), 0600);
        }

        $this->assertNull($snapshot);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
        $this->assertStringContainsString('no signing bytes', $warnings[0][1]);
        $this->assertSame($intact, file_get_contents($this->keyFile()), 'a key that cannot be read can be intact, so it is kept');
    }

    public function testRememberKeyLeavesADamagedKeyFileItCannotWriteAlone(): void
    {
        $storage = $this->keyFileStorage();
        file_put_contents($this->keyFile(), '');
        chmod($this->keyFile(), 0444);
        try {
            if (is_writable($this->keyFile())) {
                $this->markTestSkipped('This account can write a read-only file.');
            }
            // A warning outside the mask of the helper's own handler goes to PHP's
            // standard handler, not to the recorder, and is seen in error_get_last().
            error_clear_last();
            [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));

            $this->assertNull(error_get_last(), 'the storage does not report the failed write itself');
            $this->assertNull($snapshot);
            $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
            $this->assertStringContainsString('could not be replaced', $warnings[0][1]);
            $this->assertSame('', file_get_contents($this->keyFile()), 'a read-only key file keeps its access mode and is not replaced');
        } finally {
            chmod($this->keyFile(), 0644);
        }
    }

    // readRememberClaims() and rememberedUser(): the cookie's own checks.

    private const ACCOUNT_HASH = '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012345678';

    /** A device credential: 43 base64url characters, as XoopsTokenHandler::create() makes them. */
    private const RT = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJ_-01234';

    private static function account(int $uid = 5, int $level = 1, string $hash = self::ACCOUNT_HASH): \XoopsUser
    {
        require_once XOOPS_ROOT_PATH . '/kernel/user.php';
        $user = new \XoopsUser();
        $user->setVar('uid', $uid);
        $user->setVar('level', $level);
        $user->setVar('pass', $hash);

        return $user;
    }

    private static function members(\XoopsUser|false $user): object
    {
        return new class ($user) {
            public function __construct(private \XoopsUser|false $user)
            {
            }

            public function getUser(int $uid): \XoopsUser|false
            {
                return 5 === $uid ? $this->user : false;
            }
        };
    }

    /**
     * A token signed with the stored key; $claims override the issued ones,
     * and the claims named in $omit are left out altogether.
     *
     * @param array<string, mixed> $claims
     * @param list<string>         $omit
     */
    private static function token(array $claims = [], int $lifetime = 3600, string $key = self::STORED_KEY, array $omit = []): string
    {
        $snapshot = self::storedKey($key);
        $issued   = ['uid' => 5, 'pfp' => \XoopsUserUtility::rememberFingerprint(self::account(), $key), 'fgen' => '', 'rt' => self::RT];

        return \Xmf\Jwt\TokenFactory::build($snapshot, array_diff_key($claims + $issued, array_flip($omit)), $lifetime);
    }

    public function testReadRememberClaimsRefusesAMalformedTokenWithoutThrowing(): void
    {
        $key = self::storedKey(self::STORED_KEY);
        $b64 = static fn (string $json): string => rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
        // firebase/php-jwt indexes its algorithm table with the header's alg before
        // checking the signature: an array alg is a TypeError, not an exception it maps
        $arrayAlg = $b64('{"alg":["HS256"],"typ":"JWT"}') . '.' . $b64('{"uid":5}') . '.c2ln';

        foreach ([['an', 'array'], 12, '', 'not.a.token', $arrayAlg, self::token() . 'x'] as $token) {
            $this->assertFalse(\XoopsUserUtility::readRememberClaims($key, $token), var_export($token, true));
        }
        $this->assertSame(5, \XoopsUserUtility::readRememberClaims($key, self::token())->uid);
    }

    public function testRememberedUserAcceptsAnIssuedTokenAndReturnsItsFactorGeneration(): void
    {
        $user = self::account();

        $this->assertSame(['user' => $user, 'fgen' => '', 'rt' => self::RT], \XoopsUserUtility::rememberedUser(self::token(), self::members($user), self::keyStorage(self::STORED_KEY)));
        $this->assertSame(['user' => $user, 'fgen' => 'gen1', 'rt' => self::RT], \XoopsUserUtility::rememberedUser(self::token(['fgen' => 'gen1']), self::members($user), self::keyStorage(self::STORED_KEY)));
    }

    public function testRememberedUserReadsATokenWithoutAFactorClaimAsTheEmptyGeneration(): void
    {
        $snapshot = self::storedKey(self::STORED_KEY);
        $token    = \Xmf\Jwt\TokenFactory::build($snapshot, ['uid' => 5, 'pfp' => \XoopsUserUtility::rememberFingerprint(self::account(), self::STORED_KEY), 'rt' => self::RT], 3600);

        $this->assertSame('', \XoopsUserUtility::rememberedUser($token, self::members(self::account()), self::keyStorage(self::STORED_KEY))['fgen'] ?? null);
    }

    /** @return array<string, array{\Closure(): array{mixed, object}}> */
    public static function refusedRememberCookies(): array
    {
        $members = static fn (): object => self::members(self::account());

        return [
            'not a string'                 => [static fn (): array => [['token'], $members()]],
            'tampered signature'           => [static fn (): array => [self::token() . 'x', $members()]],
            'signed with another key'      => [static fn (): array => [self::token([], 3600, str_repeat('0', 128)), $members()]],
            // TokenFactory adds exp only for a positive lifetime, so the past one is a claim
            'expired'                      => [static fn (): array => [self::token(['exp' => time() - 60], 0), $members()]],
            'no expiry claim'              => [static fn (): array => [self::token([], 0), $members()]],
            // json_encode() drops a zero fraction, so only a real fraction stays a float
            'expiry not an integer'        => [static fn (): array => [self::token(['exp' => time() + 3600.5], 0), $members()]],
            'uid as a string'              => [static fn (): array => [self::token(['uid' => '5']), $members()]],
            // never handed to the member handler, which takes an id
            'uid as an array'              => [static fn (): array => [self::token(['uid' => [5]]), $members()]],
            'uid zero'                     => [static fn (): array => [self::token(['uid' => 0]), $members()]],
            'uid of a missing account'     => [static fn (): array => [self::token(['uid' => 6]), $members()]],
            'account answers another uid'  => [static fn (): array => [self::token(), self::members(self::account(7))]],
            'account deactivated'          => [static fn (): array => [self::token(), self::members(self::account(5, 0))]],
            'password changed since issue' => [static fn (): array => [self::token(), self::members(self::account(5, 1, '$2y$10$another'))]],
            'fingerprint missing'          => [static fn (): array => [self::token(['pfp' => null]), $members()]],
            'fingerprint not a string'     => [static fn (): array => [self::token(['pfp' => ['x']]), $members()]],
            'fingerprint of another hash'  => [static fn (): array => [self::token(['pfp' => str_repeat('0', 64)]), $members()]],
            'factor claim not a string'    => [static fn (): array => [self::token(['fgen' => 1]), $members()]],
            'factor claim null'            => [static fn (): array => [self::token(['fgen' => null]), $members()]],
            // issued before 2.7.5: no device row a logout or "forget" could retire
            'device credential missing'    => [static fn (): array => [self::token(omit: ['rt']), $members()]],
            'device credential null'       => [static fn (): array => [self::token(['rt' => null]), $members()]],
            'device credential not a string' => [static fn (): array => [self::token(['rt' => [self::RT]]), $members()]],
            'device credential too short'  => [static fn (): array => [self::token(['rt' => substr(self::RT, 1)]), $members()]],
            'device credential too long'   => [static fn (): array => [self::token(['rt' => self::RT . 'x']), $members()]],
            'device credential bad char'   => [static fn (): array => [self::token(['rt' => substr(self::RT, 1) . '+']), $members()]],
            'device credential trailing newline' => [static fn (): array => [self::token(['rt' => substr(self::RT, 1) . "\n"]), $members()]],
        ];
    }

    /**
     * @param \Closure(): array{mixed, object} $case the cookie value and the member handler
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('refusedRememberCookies')]
    public function testRememberedUserRefusesACookieThatFailsAnyCheck(\Closure $case): void
    {
        [$token, $members] = $case();
        [$result, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberedUser($token, $members, self::keyStorage(self::STORED_KEY)));

        $this->assertFalse($result);
        $this->assertSame([], $warnings, 'a refused cookie is refused silently');
    }

    public function testRememberedUserKeepsTheCookieWhenTheAccountCannotBeRead(): void
    {
        $members = new class {
            public function getUser(int $uid): never
            {
                throw new \RuntimeException('database unavailable');
            }
        };

        $this->assertNull(\XoopsUserUtility::rememberedUser(self::token(), $members, self::keyStorage(self::STORED_KEY)));
    }

    /**
     * The database reports a failed query as false, not an exception, and
     * getUser() returns null for that as for a missing account: lookupUser()
     * tells the two apart.
     */
    public function testRememberedUserKeepsTheCookieWhenTheAccountLookupFailsWithoutThrowing(): void
    {
        $lookup = static fn (\XoopsUser|false|null $answer): object => new class ($answer) {
            public function __construct(private \XoopsUser|false|null $answer)
            {
            }

            public function lookupUser(int $uid): \XoopsUser|false|null
            {
                return $this->answer;
            }

            public function getUser(int $uid): never
            {
                throw new \LogicException('lookupUser() must be preferred');
            }
        };
        $storage = self::keyStorage(self::STORED_KEY);

        $this->assertNull(\XoopsUserUtility::rememberedUser(self::token(), $lookup(null), $storage), 'a failed read keeps the cookie');
        $this->assertFalse(\XoopsUserUtility::rememberedUser(self::token(), $lookup(false), $storage), 'a missing account refuses it');
        $user = self::account();
        $this->assertSame(['user' => $user, 'fgen' => '', 'rt' => self::RT], \XoopsUserUtility::rememberedUser(self::token(), $lookup($user), $storage));
    }

    public function testRememberedUserReadsANullFromGetUserAsAMissingAccount(): void
    {
        $members = new class {
            public function getUser(int $uid): ?\XoopsUser
            {
                return null;
            }
        };

        $this->assertFalse(\XoopsUserUtility::rememberedUser(self::token(), $members, self::keyStorage(self::STORED_KEY)));
    }

    public function testRememberKeyStillAcceptsAKeyObject(): void
    {
        $key = \XoopsUserUtility::rememberKey(self::storedKey(self::STORED_KEY));

        $this->assertInstanceOf(\Xmf\Key\KeyAbstract::class, $key);
        $this->assertSame(self::STORED_KEY, $key->getSigning());
        $this->assertIsArray(\XoopsUserUtility::rememberedUser(self::token(), self::members(self::account()), self::storedKey(self::STORED_KEY)));
        // 2.7.4 and 2.7.4.1 named the parameter $stored.
        $this->assertSame(self::STORED_KEY, \XoopsUserUtility::rememberKey(stored: self::storedKey(self::STORED_KEY))?->getSigning());
        $this->assertIsArray(\XoopsUserUtility::rememberedUser(self::token(), self::members(self::account()), stored: self::storedKey(self::STORED_KEY)));
    }

    /**
     * A key object is checked as in 2.7.4.1: bytes that are not a key are
     * refused, and nothing it prints reaches the page; it is not replaced.
     */
    public function testRememberKeyRefusesADamagedKeyObjectWithoutReplacingIt(): void
    {
        $storage = self::keyStorage('1');
        [$snapshot, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey(new \Xmf\Key\Basic($storage, 'rememberme')));

        $this->assertNull($snapshot);
        $this->assertSame('1', $storage->fetch('rememberme'), 'not replaced');
        $this->assertCount(1, $warnings);
        $this->assertSame(E_USER_WARNING, $warnings[0][0]);

        $printing = new class (self::keyStorage(self::STORED_KEY), 'rememberme') extends \Xmf\Key\Basic {
            public function getSigning()
            {
                echo 'leaked';

                return parent::getSigning();
            }
        };
        ob_start();
        $key = \XoopsUserUtility::rememberKey($printing);
        $this->assertSame('', ob_get_clean());
        $this->assertSame(self::STORED_KEY, $key?->getSigning());
    }

    /**
     * A key that failed to read once and reads well on the second look is
     * kept, not overwritten.
     */
    public function testRememberKeyKeepsAKeyThatReadsWellOnTheSecondLook(): void
    {
        $storage = new class extends \Xmf\Key\ArrayStorage {
            public int $reads = 0;
            public array $saved = [];

            public function exists($name)
            {
                return true;
            }

            public function fetch($name)
            {
                echo 'leaked';

                return 1 === ++$this->reads ? false : 'b7e2c1d9a4f06e3b8d5a2c9f1e4b7d0a3c6f9e2b5d8a1c4f7e0b3d6a9c2f5e8b';
            }

            public function save($name, $data)
            {
                $this->saved[] = $data;

                return true;
            }
        };
        ob_start();
        self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));
        $this->assertSame('', ob_get_clean(), 'neither read prints into the page');

        $this->assertSame(2, $storage->reads);
        $this->assertSame([], $storage->saved);
    }

    /** A lookupUser() the utility may not call does not stand in for getUser(). */
    public function testRememberedUserFallsBackToGetUserWhenLookupUserIsNotPublic(): void
    {
        $members = new class (self::account()) {
            public function __construct(private \XoopsUser $user)
            {
            }

            public function getUser(int $uid): \XoopsUser
            {
                return $this->user;
            }

            private function lookupUser(int $uid): never
            {
                throw new \LogicException('not callable from outside');
            }
        };

        $this->assertIsArray(\XoopsUserUtility::rememberedUser(self::token(), $members, self::keyStorage(self::STORED_KEY)));
    }

    public function testRememberCookieNameIsEmptyWhenTheFeatureIsOff(): void
    {
        $had   = array_key_exists('xoopsConfig', $GLOBALS);
        $saved = $GLOBALS['xoopsConfig'] ?? null;
        try {
            foreach (['' => '', '0' => '', 'xoops_user' => 'xoops_user'] as $setting => $name) {
                $GLOBALS['xoopsConfig']['usercookie'] = (string) $setting;
                $this->assertSame($name, \XoopsUserUtility::rememberCookieName(), var_export($setting, true));
            }
            $GLOBALS['xoopsConfig']['usercookie'] = ['xoops_user'];
            $this->assertSame('', \XoopsUserUtility::rememberCookieName());
            unset($GLOBALS['xoopsConfig']['usercookie']);
            $this->assertSame('', \XoopsUserUtility::rememberCookieName());
        } finally {
            self::restoreGlobal('xoopsConfig', $had, $saved);
        }
    }

    /**
     * The real helper, loaded into a namespace where xoops_setcookie() records
     * its arguments and the site is served over HTTPS for example.org.
     */
    private const COOKIE_SANDBOX = __NAMESPACE__ . '\\ClearCookieSandbox';

    /**
     * Load the real helper into a namespace where xoops_setcookie() records its
     * arguments (and answers $GLOBALS['cookieSent'], true by default) and the
     * site is served over HTTPS for example.org.
     *
     * @return string the sandboxed class name
     */
    private static function cookieSandbox(): string
    {
        $ns = self::COOKIE_SANDBOX;
        if (!class_exists($ns . '\\XoopsUserUtility', false)) {
            // Test code only: the shipped file is evaluated into a test namespace, as
            // LoginSessionBehaviourTest does, so its unqualified calls reach the recorder.
            require_once XOOPS_ROOT_PATH . '/kernel/user.php';
            define($ns . '\\XOOPS_PROT', 'https://');
            define($ns . '\\XOOPS_COOKIE_DOMAIN', 'example.org');
            eval('namespace ' . $ns . '; function xoops_setcookie(string $name, ?string $value = "", int $expire = 0, ?string $path = "/", ?string $domain = "", ?bool $secure = null, bool $httponly = true): bool'
                . ' { $GLOBALS["clearCookieCalls"][] = [$name, $value, $expire < time(), $path, $domain, $secure, $httponly];'
                . ' $GLOBALS["cookieExpires"][] = $expire; return $GLOBALS["cookieSent"] ?? true; }'
                . ' class XoopsUser extends \XoopsUser {}'
                . ' class XoopsMemberHandler { public const REMEMBER_SCOPE = "rememberme"; }');
            $source = (string) file_get_contents(XOOPS_ROOT_PATH . '/class/userutility.php');
            self::assertStringStartsWith('<?php', $source);
            eval('namespace ' . $ns . ";\n" . substr($source, strlen('<?php')));
        }

        return $ns . '\\XoopsUserUtility';
    }

    /**
     * A token store recording the calls the remember-me helpers make.
     *
     * @param bool|\Throwable         $verify what verify() answers or throws
     * @param string|false|\Throwable $create what create() answers or throws
     */
    private static function tokenStore(bool|\Throwable $verify = true, string|false|\Throwable $create = self::RT): object
    {
        return new class ($verify, $create) {
            /** @var list<array<int, mixed>> */
            public array $calls = [];

            public function __construct(private bool|\Throwable $verify, private string|false|\Throwable $create)
            {
            }

            public function verify(int $uid, string $scope, string $raw, bool $strict = false): bool
            {
                $this->calls[] = ['verify', $uid, $scope, $raw, $strict];
                if ($this->verify instanceof \Throwable) {
                    throw $this->verify;
                }

                return $this->verify;
            }

            public function create(int $uid, string $scope, ?int $ttl = 3600, bool $revokePrevious = true, ?string $raw = null, ?int $expiresAt = null): string|false
            {
                $this->calls[] = ['create', $uid, $scope, $ttl, $revokePrevious, $raw, $expiresAt];
                if ($this->create instanceof \Throwable) {
                    throw $this->create;
                }

                return $this->create;
            }
        };
    }

    /** A member handler that offers $tokens as its token store (null for none). */
    private static function tokenMembers(?object $tokens): object
    {
        return new class ($tokens) {
            public function __construct(private ?object $tokens)
            {
            }

            public function getTokenHandler(): ?object
            {
                return $this->tokens;
            }
        };
    }

    /**
     * Run $call while the browser presents $token as the remember-me cookie
     * $name ('' turns the feature off, a null token sends no cookie).
     */
    private static function withRememberCookie(string $name, ?string $token, \Closure $call): mixed
    {
        $hadConfig   = array_key_exists('xoopsConfig', $GLOBALS);
        $savedConfig = $GLOBALS['xoopsConfig'] ?? null;
        $savedCookie = $_COOKIE;
        try {
            $GLOBALS['xoopsConfig']['usercookie'] = $name;
            $_COOKIE = null === $token ? [] : [$name => $token];

            return $call();
        } finally {
            self::restoreGlobal('xoopsConfig', $hadConfig, $savedConfig);
            $_COOKIE = $savedCookie;
        }
    }

    public function testRetirePresentedRememberUsesUpTheAccountsOwnDeviceCredential(): void
    {
        require_once XOOPS_ROOT_PATH . '/kernel/member.php';
        foreach ([true, false] as $wasLive) {   // a row already used, revoked or expired is just as retired
            $tokens = self::tokenStore($wasLive);
            $result = self::withRememberCookie('xoops_user', self::token(), static fn () => \XoopsUserUtility::retirePresentedRemember(5, self::tokenMembers($tokens), self::keyStorage(self::STORED_KEY)));

            $this->assertTrue($result);
            $this->assertSame([['verify', 5, 'rememberme', self::RT, true]], $tokens->calls);
        }
    }

    /** @return array<string, array{\Closure(): array{string, ?string, int}}> cookie name, cookie, account */
    public static function presentedCookiesWithNothingToRetire(): array
    {
        return [
            'feature off'             => [static fn (): array => ['', self::token(), 5]],
            'nobody signed in'        => [static fn (): array => ['xoops_user', self::token(), 0]],
            'no cookie sent'          => [static fn (): array => ['xoops_user', null, 5]],
            'empty cookie'            => [static fn (): array => ['xoops_user', '', 5]],
            "another account's cookie" => [static fn (): array => ['xoops_user', self::token(['uid' => 6]), 5]],
            'uid claim as a string'   => [static fn (): array => ['xoops_user', self::token(['uid' => '5']), 5]],
            'tampered signature'      => [static fn (): array => ['xoops_user', self::token() . 'x', 5]],
            // (an expired cookie of the account's own is still handed to verify(): its row expired with it, so that is a no-op)
            'issued before 2.7.5'     => [static fn (): array => ['xoops_user', self::token(omit: ['rt']), 5]],
            'credential claim null'   => [static fn (): array => ['xoops_user', self::token(['rt' => null]), 5]],
            'malformed credential'    => [static fn (): array => ['xoops_user', self::token(['rt' => 'short']), 5]],
        ];
    }

    /**
     * Nothing this account holds is live on the server for that cookie, so
     * there is nothing to retire, and that is no failure.
     *
     * @param \Closure(): array{string, ?string, int} $case
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('presentedCookiesWithNothingToRetire')]
    public function testRetirePresentedRememberHasNothingToRetire(\Closure $case): void
    {
        require_once XOOPS_ROOT_PATH . '/kernel/member.php';
        [$name, $token, $uid] = $case();
        $tokens = self::tokenStore();

        $this->assertTrue(self::withRememberCookie($name, $token, static fn () => \XoopsUserUtility::retirePresentedRemember($uid, self::tokenMembers($tokens), self::keyStorage(self::STORED_KEY))));
        $this->assertSame([], $tokens->calls);
    }

    public function testASignInRetiresAnotherAccountsCookieUnderTheAccountItNames(): void
    {
        require_once XOOPS_ROOT_PATH . '/kernel/member.php';
        $tokens = self::tokenStore();
        $result = self::withRememberCookie('xoops_user', self::token(['uid' => 6]), static fn () => \XoopsUserUtility::retirePresentedRemember(5, self::tokenMembers($tokens), self::keyStorage(self::STORED_KEY), true));

        $this->assertTrue($result);
        // only the one row the cookie names, under the account it was signed for
        $this->assertSame([['verify', 6, 'rememberme', self::RT, true]], $tokens->calls);
    }

    public function testASignInCannotConfirmAnotherAccountsCookieWhenTheTokenStoreFails(): void
    {
        require_once XOOPS_ROOT_PATH . '/kernel/member.php';
        $tokens = self::tokenStore(new \RuntimeException('Token consumption failed'));
        $result = self::withRememberCookie('xoops_user', self::token(['uid' => 6]), static fn () => \XoopsUserUtility::retirePresentedRemember(5, self::tokenMembers($tokens), self::keyStorage(self::STORED_KEY), true));

        $this->assertFalse($result);
    }

    /** @return array<string, array{mixed}> */
    public static function uidClaimsNamingNoAccount(): array
    {
        return ['a string' => ['6'], 'zero' => [0], 'negative' => [-6], 'null' => [null]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('uidClaimsNamingNoAccount')]
    public function testASignInRetiresNothingForACookieNamingNoAccount(mixed $uid): void
    {
        require_once XOOPS_ROOT_PATH . '/kernel/member.php';
        $tokens = self::tokenStore();
        $result = self::withRememberCookie('xoops_user', self::token(['uid' => $uid]), static fn () => \XoopsUserUtility::retirePresentedRemember(5, self::tokenMembers($tokens), self::keyStorage(self::STORED_KEY), true));

        $this->assertTrue($result);
        $this->assertSame([], $tokens->calls);
    }

    public function testRetirePresentedRememberCannotConfirmWithoutTheKey(): void
    {
        $tokens = self::tokenStore();
        [$result, $warnings] = self::withRecordedWarnings(static fn () => self::withRememberCookie('xoops_user', self::token(), static fn () => \XoopsUserUtility::retirePresentedRemember(5, self::tokenMembers($tokens), self::unwritableStorage(''))));

        $this->assertFalse($result, 'a live row may exist: it cannot be identified until the key returns');
        $this->assertSame([], $tokens->calls);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
    }

    public function testRetirePresentedRememberCannotConfirmWhenTheTokenStoreFails(): void
    {
        require_once XOOPS_ROOT_PATH . '/kernel/member.php';
        $retire = static fn (object $members): bool => self::withRememberCookie('xoops_user', self::token(), static fn () => \XoopsUserUtility::retirePresentedRemember(5, $members, self::keyStorage(self::STORED_KEY)));

        $this->assertFalse($retire(self::tokenMembers(null)), 'no token store');
        $this->assertFalse($retire(self::tokenMembers(self::tokenStore(new \RuntimeException('Token consumption failed')))), 'the write failed');
    }

    /** The issued cookie, decoded with the stored key, and the recorded calls. */
    private static function issue(object $tokens, string $generation = 'gen1', bool $sent = true, string $name = 'xoops_user', ?\Xmf\Key\StorageInterface $storage = null): array
    {
        $class = self::cookieSandbox();
        $user  = new (self::COOKIE_SANDBOX . '\\XoopsUser')();
        $user->setVar('uid', 5);
        $user->setVar('pass', self::ACCOUNT_HASH);
        $GLOBALS['clearCookieCalls'] = [];
        $GLOBALS['cookieExpires']    = [];
        $GLOBALS['cookieSent']       = $sent;
        try {
            $before = time();
            $result = self::withRememberCookie($name, null, static fn () => $class::issueRememberCookie($user, $generation, self::tokenMembers($tokens), $storage ?? self::keyStorage(self::STORED_KEY)));

            return [$result, $GLOBALS['clearCookieCalls'], $GLOBALS['cookieExpires'], $before];
        } finally {
            unset($GLOBALS['clearCookieCalls'], $GLOBALS['cookieExpires'], $GLOBALS['cookieSent']);
        }
    }

    public function testIssueRememberCookieWritesOneDeadlineIntoTheRowTheTokenAndTheCookie(): void
    {
        $tokens = self::tokenStore();
        [$sent, $cookies, $expires, $before] = self::issue($tokens);

        $this->assertTrue($sent);
        $this->assertCount(1, $tokens->calls);
        [$call, $uid, $scope, $ttl, $revokePrevious, $raw, $deadline] = $tokens->calls[0];
        $this->assertSame(['create', 5, 'rememberme', null, false, null], [$call, $uid, $scope, $ttl, $revokePrevious, $raw], 'one row per device: other devices keep theirs');
        $this->assertGreaterThanOrEqual($before + \XoopsUserUtility::REMEMBER_LIFETIME, $deadline);
        $this->assertLessThanOrEqual(time() + \XoopsUserUtility::REMEMBER_LIFETIME, $deadline);
        $this->assertSame([$deadline], $expires);
        // [name, value, expired, path, domain, secure, httponly]
        $this->assertSame(['xoops_user', false, '/', 'example.org', true, true], [$cookies[0][0], $cookies[0][2], $cookies[0][3], $cookies[0][4], $cookies[0][5], $cookies[0][6]]);

        $claims = \Xmf\Jwt\TokenReader::fromString(self::storedKey(self::STORED_KEY), $cookies[0][1]);
        $this->assertIsObject($claims);
        $this->assertSame(5, $claims->uid);
        $this->assertSame(\XoopsUserUtility::rememberFingerprint(self::account(), self::STORED_KEY), $claims->pfp);
        $this->assertSame('gen1', $claims->fgen);
        $this->assertSame(self::RT, $claims->rt);
        $this->assertSame($deadline, $claims->exp);
    }

    public function testIssueRememberCookieRetiresTheRowOfACookieThatWasNotSent(): void
    {
        $tokens = self::tokenStore();
        [$sent] = self::issue($tokens, 'gen1', false);

        $this->assertFalse($sent);
        $this->assertSame(['create', 'verify'], array_column($tokens->calls, 0));
        $this->assertSame(['verify', 5, 'rememberme', self::RT, false], $tokens->calls[1]);
    }

    public function testIssueRememberCookieSendsNothingWithoutAStoredRow(): void
    {
        foreach ([false, new \RuntimeException('tokens table missing')] as $create) {
            $tokens = self::tokenStore(true, $create);
            [$sent, $cookies] = self::issue($tokens);

            $this->assertFalse($sent);
            $this->assertSame(['create'], array_column($tokens->calls, 0));
            $this->assertSame([], $cookies);
        }
    }

    public function testIssueRememberCookieStoresNothingWithoutAFeatureATokenStoreOrAKey(): void
    {
        $tokens = self::tokenStore();
        $this->assertFalse(self::issue($tokens, '', true, '')[0], 'feature off');
        [[$sent, $cookies], $warnings] = self::withRecordedWarnings(static fn () => self::issue($tokens, '', true, 'xoops_user', self::unwritableStorage('')));
        $this->assertFalse($sent, 'no key');
        $this->assertSame([], $cookies);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
        $this->assertSame([], $tokens->calls);

        $class = self::cookieSandbox();
        $user  = new (self::COOKIE_SANDBOX . '\\XoopsUser')();
        $this->assertFalse(self::withRememberCookie('xoops_user', null, static fn () => $class::issueRememberCookie($user, '', self::tokenMembers(null), self::keyStorage(self::STORED_KEY))), 'no token store');
    }

    /**
     * The real helper, loaded into a namespace where xoops_setcookie() records
     * its arguments and the site is served over HTTPS for example.org.
     */
    public function testClearRememberCookieRemovesBothFormsWithTheFlagsItWasIssuedWith(): void
    {
        $class = self::cookieSandbox();
        $had   = array_key_exists('xoopsConfig', $GLOBALS);
        $saved = $GLOBALS['xoopsConfig'] ?? null;
        try {
            foreach (['', '0'] as $off) {
                $GLOBALS['xoopsConfig']['usercookie'] = $off;
                $GLOBALS['clearCookieCalls']          = [];
                $class::clearRememberCookie();
                $this->assertSame([], $GLOBALS['clearCookieCalls'], 'setcookie() refuses an empty name');
            }
            $GLOBALS['xoopsConfig']['usercookie'] = 'xoops_user';
            $GLOBALS['clearCookieCalls']          = [];
            $class::clearRememberCookie();
            // [name, value, expired, path, domain, secure, httponly]
            $this->assertSame([
                ['xoops_user', null, true, '/', 'example.org', true, true],
                ['xoops_user', null, true, '/', '', true, true],
            ], $GLOBALS['clearCookieCalls']);
        } finally {
            self::restoreGlobal('xoopsConfig', $had, $saved);
            unset($GLOBALS['clearCookieCalls']);
        }
    }

    /**
     * Put a global back as it was: its value, or absent.
     */
    private static function restoreGlobal(string $name, bool $had, mixed $saved): void
    {
        if ($had) {
            $GLOBALS[$name] = $saved;
        } else {
            unset($GLOBALS[$name]);
        }
    }

    public function testRememberedUserKeepsTheCookieWhenNoSigningKeyIsAvailable(): void
    {
        [$result, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberedUser(self::token(), self::members(self::account()), self::unwritableStorage('')));

        $this->assertNull($result);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
    }

    /**
     * Key storage that throws on every read.
     */
    private static function throwingStorage(): \Xmf\Key\ArrayStorage
    {
        $storage = new class extends \Xmf\Key\ArrayStorage {
            public function fetch($name)
            {
                throw new \RuntimeException('storage unavailable');
            }
        };
        $storage->save('rememberme', 'bytes');

        return $storage;
    }

    /**
     * Runs $fn with an error handler that records warnings instead of reporting
     * them; the handler is restored before anything is asserted.
     *
     * @return array{0: mixed, 1: list<array{int, string}>} [return value, warnings]
     */
    private static function withRecordedWarnings(callable $fn): array
    {
        $warnings = [];
        set_error_handler(static function (int $no, string $msg) use (&$warnings): bool {
            $warnings[] = [$no, $msg];

            return true;
        });
        try {
            $result = $fn();
        } finally {
            restore_error_handler();
        }

        return [$result, $warnings];
    }

    public function testRememberKeyIsNullAndWarnsWhenNoSigningBytesCanBeRead(): void
    {
        // A key that could not be created, or a damaged one that could not be
        // replaced, gives no signing bytes; nothing may be fingerprinted or
        // signed with '', and the caller's silence must be explained by a warning.
        foreach ([self::unwritableStorage(null), self::unwritableStorage('')] as $storage) {
            [$result, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));

            $this->assertNull($result);
            $this->assertCount(1, $warnings);
            $this->assertSame(E_USER_WARNING, $warnings[0][0]);
        }
    }

    public function testRememberKeyIsNullAndWarnsWhenKeyStorageThrows(): void
    {
        // FileStorage reads the key file with include, so a corrupted file is a
        // ParseError, and key generation can throw on an entropy failure. Either
        // must fail closed as a warning, never abort login or restore.
        [$result, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey(self::throwingStorage()));

        $this->assertNull($result);
        $this->assertCount(1, $warnings);
        $this->assertSame(E_USER_WARNING, $warnings[0][0]);
        $this->assertStringContainsString('RuntimeException', $warnings[0][1]);
        $this->assertStringNotContainsString('storage unavailable', $warnings[0][1], 'the diagnostic must not echo the exception message');
    }

    public function testRememberKeyNamesTheFailureWhenStoringANewKeyThrows(): void
    {
        $storage = new class extends \Xmf\Key\ArrayStorage {
            public function save($name, $data)
            {
                throw new \LengthException('no entropy at /var/www/xoops_data');
            }
        };

        [$result, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));

        $this->assertNull($result);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
        $this->assertStringContainsString('LengthException at ', $warnings[0][1]);
        $this->assertStringNotContainsString('/var/www', $warnings[0][1], 'the diagnostic must not echo the exception message');
    }

    public function testRememberKeyReportsAReplacementThatDoesNotReadBack(): void
    {
        // The new key was written, so every cookie signed with the old one is
        // revoked: that is reported even when the key cannot be read right after.
        $storage = new class extends \Xmf\Key\ArrayStorage {
            public bool $readsBack = true;

            public function save($name, $data)
            {
                return $this->readsBack ? parent::save($name, $data) : true; // stored where this read does not see it
            }
        };
        $storage->save('rememberme', '1');
        $storage->readsBack = false;

        [$result, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));

        $this->assertNull($result);
        $this->assertSame([E_USER_NOTICE, E_USER_WARNING], array_column($warnings, 0));
        $this->assertStringContainsString('has been replaced', $warnings[0][1]);
        $this->assertStringContainsString('no signing bytes', $warnings[1][1]);
    }

    public function testRememberKeyNamesAnAnonymousExceptionClassWithoutItsPath(): void
    {
        $storage = new class extends \Xmf\Key\ArrayStorage {
            public function fetch($name)
            {
                throw new class ('storage unavailable') extends \RuntimeException {};
            }
        };

        [$result, $warnings] = self::withRecordedWarnings(static fn () => \XoopsUserUtility::rememberKey($storage));

        $this->assertNull($result);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
        $this->assertStringContainsString('RuntimeException@anonymous at ', $warnings[0][1]);
        $this->assertStringNotContainsString(__DIR__, $warnings[0][1], 'an anonymous class name carries the path of its file');
    }

    public function testRememberKeyStaysNullWhenTheErrorHandlerTurnsWarningsIntoExceptions(): void
    {
        // An error-screen provider or a module may install a handler that
        // converts E_USER_WARNING into an ErrorException. Reporting the failure
        // must not then become the failure: the helper runs during login and
        // session restore, where an escaping exception ends the request.
        set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
            throw new \ErrorException($msg, 0, $no, $file, $line);
        });
        try {
            $fromThrowingStorage = \XoopsUserUtility::rememberKey(self::throwingStorage());
            $fromUnwritable      = \XoopsUserUtility::rememberKey(self::unwritableStorage(''));
            $fromReplacedKey     = \XoopsUserUtility::rememberKey(self::keyStorage('1')); // its notice throws too
        } finally {
            restore_error_handler();
        }

        $this->assertNull($fromThrowingStorage);
        $this->assertNull($fromUnwritable);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64,}$/D', $fromReplacedKey?->getSigning() ?? '');
    }

    public function testRememberFingerprintOfAnUnsetHashIsStillSixtyFourHexCharacters(): void
    {
        // External-auth accounts may carry no local hash; the claim must still
        // be well formed so the restore comparison has something to compare.
        // setVar() discards null, so the user is left at its initialised default
        // and the precondition is asserted rather than assumed.
        require_once XOOPS_ROOT_PATH . '/kernel/user.php';
        $user = new \XoopsUser();
        $this->assertNull($user->getVar('pass', 'n'));

        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{64}$/',
            \XoopsUserUtility::rememberFingerprint($user, self::FIXTURE_KEY)
        );
    }

    public function testPasswordProblemNamesAPasswordThatPasswordHashRefuses(): void
    {
        foreach (["\0", "abc\0def", "abcdef\0"] as $password) {
            $this->assertNotSame('', \XoopsUserUtility::passwordProblem($password), bin2hex($password));
        }
        // What it lets through, password_hash() takes: long, multibyte, control characters, spaces.
        foreach (['', '0', 'correct horse', "tab\there\f", 'пароль-密碼', str_repeat('x', 5000)] as $password) {
            $this->assertSame('', \XoopsUserUtility::passwordProblem($password));
            $this->assertTrue(password_verify($password, password_hash($password, PASSWORD_BCRYPT, ['cost' => 4])));
        }
    }
}
