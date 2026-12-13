<?php

declare(strict_types=1);

/*
 * Stand-in for Xmf\ProxyCheck and Xmf\IPAddress of an XMF without the trusted-proxy check, for
 * tests that run in a separate process before the bundled library is autoloaded. It keeps the two
 * properties a caller can observe: ProxyCheck has no TRUSTED_PROXIES_VARIABLE constant, and
 * fromRequest() takes the address from the configured proxy_env header whoever sent it.
 * It is not the real library code.
 */

namespace Xmf;

class ProxyCheck
{
    /**
     * @return string|false the first address of the proxy_env header, from any peer
     */
    public function get()
    {
        $name = $GLOBALS['xoopsConfig']['proxy_env'] ?? '';
        if (!is_string($name) || $name === '' || !isset($_SERVER[$name]) || !is_string($_SERVER[$name])) {
            return false;
        }
        $ip = trim(explode(',', $_SERVER[$name])[0]);

        return filter_var($ip, FILTER_VALIDATE_IP) === false ? false : $ip;
    }
}

class IPAddress
{
    /** @var string|false */
    private $ip;

    public function __construct(string $ip)
    {
        $this->ip = filter_var($ip, FILTER_VALIDATE_IP) === false ? false : $ip;
    }

    public static function fromRequest(): static
    {
        $ip = (isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
        $proxyIp = (new ProxyCheck())->get();

        return new static($proxyIp === false ? $ip : $proxyIp);
    }

    /**
     * @return string|false
     */
    public function asReadable()
    {
        return $this->ip;
    }
}
