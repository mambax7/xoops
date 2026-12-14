<?php
/**
 * The session address check behind a trusted proxy.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   kernel
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace kernel;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionClass;

require_once XOOPS_ROOT_PATH . '/kernel/session.php';

/**
 * The session address check compares with the same client address the session
 * stored: Xmf\IPAddress::fromRequest(), which reads the configured proxy header
 * only when REMOTE_ADDR is a trusted proxy.
 *
 * Only the trusted-proxy rows differ from the raw REMOTE_ADDR comparison; every
 * other row pins the behavior a direct visitor or an untrusted peer already had.
 * With an XMF without the trusted-proxy check, whose fromRequest() takes the proxy
 * header from anyone, the check keeps comparing with REMOTE_ADDR (the last two rows).
 */
class XoopsSessionHandlerTrustedProxyTest extends KernelTestCase
{
    private const SERVER_KEYS = ['REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR'];
    private const CONFIG_KEYS = ['proxy_env', 'proxy_trusted'];

    /** @var array<string, array{bool, mixed}> */
    private array $savedServer = [];

    /** @var array<string, array{bool, mixed}> */
    private array $savedConfig = [];

    private bool $hadConfig = false;

    protected function setUp(): void
    {
        foreach (self::SERVER_KEYS as $key) {
            $this->savedServer[$key] = [array_key_exists($key, $_SERVER), $_SERVER[$key] ?? null];
        }
        $this->hadConfig = isset($GLOBALS['xoopsConfig']) && is_array($GLOBALS['xoopsConfig']);
        if (!$this->hadConfig) {
            $GLOBALS['xoopsConfig'] = [];
        }
        foreach (self::CONFIG_KEYS as $key) {
            $this->savedConfig[$key] = [array_key_exists($key, $GLOBALS['xoopsConfig']), $GLOBALS['xoopsConfig'][$key] ?? null];
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedServer as $key => [$had, $value]) {
            if ($had) {
                $_SERVER[$key] = $value;
            } else {
                unset($_SERVER[$key]);
            }
        }
        if (!$this->hadConfig) {
            unset($GLOBALS['xoopsConfig']);
            return;
        }
        foreach ($this->savedConfig as $key => [$had, $value]) {
            if ($had) {
                $GLOBALS['xoopsConfig'][$key] = $value;
            } else {
                unset($GLOBALS['xoopsConfig'][$key]);
            }
        }
    }

    /**
     * label => [proxy config, REMOTE_ADDR, X-Forwarded-For or null, stored sess_ip, expected validateId()]
     *
     * @return array<string, array{array<string, mixed>, string, ?string, string, bool}>
     */
    public static function cases(): array
    {
        $trusted = ['proxy_env' => 'HTTP_X_FORWARDED_FOR', 'proxy_trusted' => ['10.0.0.1']];

        return [
            // the fix: the stored visitor address is compared with the visitor address
            'trusted proxy, same visitor'                   => [$trusted, '10.0.0.1', '198.51.100.66', '198.51.100.66', true],
            'trusted proxy, visitor in the same /24'        => [$trusted, '10.0.0.1', '198.51.100.77', '198.51.100.66', true],
            // the check still refuses a session that moves
            'trusted proxy, visitor moved to another /24'   => [$trusted, '10.0.0.1', '203.0.113.50', '198.51.100.66', false],
            'trusted proxy, private visitor (proxy stored)' => [$trusted, '10.0.0.1', '192.168.1.10', '10.0.0.1', true],
            // a direct visitor: as before
            'direct, same /24'                              => [[], '192.168.1.100', null, '192.168.1.50', true],
            'direct, moved to another /24'                  => [[], '192.168.1.100', null, '10.0.0.1', false],
            'direct, spoofed header names the stored addr'  => [[], '203.0.113.9', '198.51.100.66', '198.51.100.66', false],
            // an untrusted peer: its header is ignored, as before
            'untrusted peer, header names the stored addr'  => [$trusted, '203.0.113.9', '198.51.100.66', '198.51.100.66', false],
            'untrusted peer, its own /24 stored'            => [$trusted, '203.0.113.9', '198.51.100.66', '203.0.113.20', true],
            'proxy_env without proxy_trusted'               => [['proxy_env' => 'HTTP_X_FORWARDED_FOR'], '10.0.0.1', '198.51.100.66', '198.51.100.66', false],
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('cases')]
    public function testValidateIdComparesWithTheClientAddress(array $config, string $remoteAddr, ?string $forwardedFor, string $storedIp, bool $expected): void
    {
        $this->assertTrue(\defined(\Xmf\ProxyCheck::class . '::TRUSTED_PROXIES_VARIABLE'), 'the bundled XMF has the trusted-proxy check');
        $this->assertValidateId($config, $remoteAddr, $forwardedFor, $storedIp, $expected);
    }

    /**
     * label => [proxy config, REMOTE_ADDR, X-Forwarded-For, stored sess_ip, expected validateId()]
     *
     * @return array<string, array{array<string, mixed>, string, string, string, bool}>
     */
    public static function casesWithoutTrustedProxyCheck(): array
    {
        $proxyEnv = ['proxy_env' => 'HTTP_X_FORWARDED_FOR'];

        return [
            // fromRequest() would return the forged header; REMOTE_ADDR is in another /24
            'no proxy check, forged header names the stored address' => [$proxyEnv, '203.0.113.9', '198.51.100.66', '198.51.100.66', false],
            // fromRequest() would return the header's other /24; REMOTE_ADDR is in the stored /24
            'no proxy check, peer in the stored /24, header elsewhere' => [$proxyEnv, '198.51.100.20', '203.0.113.9', '198.51.100.66', true],
        ];
    }

    /**
     * Runs in its own process, so the stand-in for an XMF without the trusted-proxy check is
     * declared before the bundled library is autoloaded.
     * See tests/fixtures/xmf-without-trusted-proxy-check.php.
     *
     * @param array<string, mixed> $config
     */
    #[DataProvider('casesWithoutTrustedProxyCheck')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testValidateIdKeepsTheConnectingAddressWithoutTrustedProxyCheck(array $config, string $remoteAddr, string $forwardedFor, string $storedIp, bool $expected): void
    {
        $this->assertFalse(class_exists(\Xmf\ProxyCheck::class, false), 'the bundled Xmf\ProxyCheck was loaded before the stand-in');
        require_once \dirname(__DIR__, 3) . '/fixtures/xmf-without-trusted-proxy-check.php';
        $this->assertFalse(\defined(\Xmf\ProxyCheck::class . '::TRUSTED_PROXIES_VARIABLE'), 'the stand-in has no trusted-proxy list');

        $this->assertValidateId($config, $remoteAddr, $forwardedFor, $storedIp, $expected);
        // with the request still set up: the stand-in did hand out the forged header
        $this->assertSame($forwardedFor, \Xmf\IPAddress::fromRequest()->asReadable(), 'the stand-in takes the header from any peer');
    }

    /**
     * @param array<string, mixed> $config
     */
    private function assertValidateId(array $config, string $remoteAddr, ?string $forwardedFor, string $storedIp, bool $expected): void
    {
        foreach (self::CONFIG_KEYS as $key) {
            unset($GLOBALS['xoopsConfig'][$key]);
        }
        foreach ($config as $key => $value) {
            $GLOBALS['xoopsConfig'][$key] = $value;
        }
        $_SERVER['REMOTE_ADDR'] = $remoteAddr;
        if ($forwardedFor === null) {
            unset($_SERVER['HTTP_X_FORWARDED_FOR']);
        } else {
            $_SERVER['HTTP_X_FORWARDED_FOR'] = $forwardedFor;
        }

        $db = $this->createMockDatabase();
        $db->method('query')->willReturn('mock_result');
        $db->method('isResultSet')->willReturn(true);
        $db->method('fetchRow')->willReturn([$storedIp]);

        $handler = (new ReflectionClass(\XoopsSessionHandler::class))->newInstanceWithoutConstructor();
        $this->setProtectedProperty($handler, 'db', $db);

        $this->assertSame(3, $handler->securityLevel, 'the core default level (a /24 for IPv4)');
        $this->assertSame($expected, $handler->validateId('session_id'));
    }
}
