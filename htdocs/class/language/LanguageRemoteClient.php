<?php

declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * Bounded HTTPS client that revalidates and DNS-pins every language-service redirect.
 */
final class LanguageRemoteClient
{
    private const MAX_REDIRECTS = 3;
    private const CONNECT_TIMEOUT = 10;
    private string $lastError = '';

    /** Safe administrator-facing diagnosis; never exposes URLs, addresses or response bodies. */
    public function lastError(): string
    {
        return $this->lastError;
    }

    public function __construct(
        private readonly LanguagePackSecurityPolicy $policy,
        private readonly int $timeout = 60,
    ) {
    }

    /**
     * Fetch a bounded response body. Redirects are followed manually after full policy validation.
     */
    public function fetch(string $url, int $maximumBytes): ?string
    {
        $this->lastError = '';
        if (!function_exists('curl_init') || $maximumBytes < 1) {
            $this->lastError = 'PHP cURL is unavailable or the download size limit is invalid. Check the web-server PHP extensions.';
            return null;
        }

        $currentUrl = $url;
        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            $addresses = $this->policy->publicAddressesForUrl($currentUrl);
            if ([] === $addresses) {
                $this->lastError = 'The destination failed the HTTPS/DNS safety check. Check DNS and outbound HTTPS access; private addresses are not allowed.';
                return null;
            }

            $parts = parse_url($currentUrl);
            if (!is_array($parts) || !isset($parts['host'])) {
                $this->lastError = 'The download address is invalid.';
                return null;
            }
            $host = strtolower((string) $parts['host']);
            $body = '';
            $location = null;
            $overflow = false;

            $handle = curl_init($currentUrl);
            if (false === $handle) {
                $this->lastError = 'PHP could not initialize cURL. Check the web-server PHP configuration.';
                return null;
            }

            curl_setopt_array($handle, [
                CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$location): int {
                    if (str_starts_with(strtolower($line), 'location:')) {
                        $location = trim(substr($line, strlen('location:')));
                    }
                    return strlen($line);
                },
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_RESOLVE => [self::resolveEntry($host, $addresses)],
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_USERAGENT => 'XOOPS LanguageManager/2.8',
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (
                    &$body,
                    &$overflow,
                    $maximumBytes
                ): int {
                    if ((strlen($body) + strlen($chunk)) > $maximumBytes) {
                        $overflow = true;
                        return 0;
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ]);

            $executed = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            $error = curl_errno($handle);
            unset($handle);
            if (false === $executed || $overflow) {
                $this->lastError = $overflow ? 'The response exceeds the permitted download size.' : self::describeTransferError($error);
                return null;
            }
            if (200 === $status) {
                return $body;
            }
            if ($status < 300 || $status > 399 || null === $location || $redirects === self::MAX_REDIRECTS) {
                $this->lastError = match ($status) {
                    404 => 'GitHub returned HTTP 404: the requested manifest or release asset is not published at this location.',
                    403, 429 => 'GitHub refused or rate-limited the request (HTTP ' . $status . '). Try again later.',
                    default => 'The server returned an unexpected HTTP response (' . $status . ') or too many redirects.',
                };
                return null;
            }

            $nextUrl = $this->policy->resolveRedirectUrl($currentUrl, $location);
            if (null === $nextUrl) {
                $this->lastError = 'The download redirect failed the HTTPS destination safety check.';
                return null;
            }
            $currentUrl = $nextUrl;
        }

        return null;
    }

    /**
     * Pin a host to all of its checked addresses.
     *
     * They must share one entry: for a second entry with the same host and port, cURL
     * discards the first. Only the last address was left then, usually the IPv6 one, and
     * a server without IPv6 could not connect at all.
     *
     * @param string       $host      host name
     * @param list<string> $addresses IPv4 and IPv6 addresses
     *
     * @return string entry for CURLOPT_RESOLVE
     */
    private static function resolveEntry(string $host, array $addresses): string
    {
        return $host . ':443:' . implode(',', array_map(
            static fn (string $address): string => str_contains($address, ':') ? '[' . $address . ']' : $address,
            $addresses
        ));
    }

    /**
     * Explain a failed transfer.
     *
     * PHP calls a rejected certificate CURLE_SSL_CACERT. It does not define libcurl's newer
     * name for it, CURLE_PEER_FAILED_VERIFICATION. Because a match evaluates its arms in
     * order, one unknown constant hides every other message.
     *
     * @param int $error cURL error number
     *
     * @return string message for the administrator
     */
    private static function describeTransferError(int $error): string
    {
        return match ($error) {
            CURLE_SSL_CACERT,
            CURLE_SSL_CACERT_BADFILE => 'TLS certificate verification failed. Check curl.cainfo and the CA certificate bundle in the web-server php.ini; do not disable verification.',
            CURLE_OPERATION_TIMEDOUT => 'The HTTPS request timed out. Check server connectivity and try again.',
            CURLE_COULDNT_RESOLVE_HOST,
            CURLE_COULDNT_RESOLVE_PROXY => 'DNS lookup failed. Check the server DNS configuration.',
            CURLE_COULDNT_CONNECT => 'The HTTPS connection failed. Check the server firewall and outbound HTTPS access.',
            default => 'The HTTPS transfer failed (cURL error ' . $error . '). Check the web-server PHP log.',
        };
    }
}
