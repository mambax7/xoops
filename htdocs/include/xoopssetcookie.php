<?php
/*
 You may not change or alter any portion of this comment or credits of supporting
 developers from this source code or any supporting source code which is considered
 copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

/**
 * Safe, modern cookie setter with RFC 6265 domain validation and SameSite support.
 *
 * This function replaces the legacy func_get_args() version with an explicit
 * signature, making it more robust and easier for static analysis to validate.
 *
 * @copyright       Copyright 2021-2025 The XOOPS Project https://xoops.org
 * @license         GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author          Richard Griffith <richard@geekwright.com>
 *
 * @param string $name The name of the cookie.
 * @param string|null $value The value of the cookie.
 * @param int|array $expire Unix expiry timestamp or PHP setcookie() options. Omitted keys keep XOOPS defaults.
 *                          When passing an array, omit the remaining arguments.
 * @param string|null $path The path on the server in which the cookie will be available on.
 * @param string|null $domain The (sub)domain that the cookie is available to.
 * @param bool|null $secure Indicates that the cookie should only be transmitted over a secure HTTPS connection.
 * If null, it will be auto-detected.
 * @param bool $httponly When TRUE the cookie will be made accessible only through the HTTP protocol.
 * @param string $samesite The SameSite attribute ('Lax', 'Strict', 'None').
 * @return bool True on success, false on failure.
 */
function xoops_setcookie(
    string $name,
    ?string $value = '',
    int|array $expire = 0,
    ?string $path = '/',
    ?string $domain = '',
    ?bool $secure = null,
    bool $httponly = true,
    string $samesite = 'Lax'
): bool {
    if (headers_sent()) {
        return false;
    }

    $options = [];
    if (is_array($expire)) {
        if (func_num_args() > 3) {
            throw new \ValueError('Cannot combine cookie options with positional arguments after argument 3');
        }
        $options = array_change_key_case($expire);
        // Apply the same host and HTTPS rules to both calling conventions.
        $domain = $options['domain'] ?? '';
        $secure = $options['secure'] ?? null;
        unset($options['domain'], $options['secure']);
        $expire = 0;
    }

    // Convert null values to empty string for compatibility with setcookie.
    $value = $value ?? '';
    $host = parse_url(XOOPS_URL, PHP_URL_HOST);
    if (!is_string($host)) {
        $host = ''; // Fallback for invalid XOOPS_URL
    }
    if (!is_string($domain)) {
        $domain = ''; // Fallback for invalid domain
    }

    // Validate the domain BEFORE using it.
    if (!xoops_cookieDomainMatches($host, $domain)) {
        $originalDomain = $domain;
        $domain = ''; // Auto-correct to a safe, host-only cookie

        if (defined('XOOPS_DEBUG_MODE') && XOOPS_DEBUG_MODE) {
            trigger_error(
                sprintf(
                    '[XOOPS Cookie] Invalid domain "%s" for host "%s" (cookie: %s) - using host-only.',
                    $originalDomain,
                    $host,
                    $name
                ),
                E_USER_WARNING
            );
        }
    }

    // Auto-detect 'secure' flag if not explicitly set
    if ($secure === null) {
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    }

    $options += [
        'expires'  => $expire,
        'path'     => $path,
        'secure'   => $secure,
        'httponly' => $httponly,
        'samesite' => $samesite,
    ];
    if ($domain !== '') {
        $options['domain'] = $domain;
    }
    return setcookie($name, $value, $options);
}

/**
 * Validate a cookie domain against the current host while remaining
 * compatible with older RegDom releases that do not provide domainMatches().
 */
function xoops_cookieDomainMatches(string $host, string $domain): bool
{
    $host = strtolower(trim($host));
    $domain = strtolower(ltrim(trim($domain), '.'));
    if ($domain === '') {
        return true;
    }
    if ($domain === 'localhost') {
        return false;
    }
    if (filter_var($host, FILTER_VALIDATE_IP) || filter_var($domain, FILTER_VALIDATE_IP)) {
        return false;
    }
    if (class_exists('\Xoops\RegDom\RegisteredDomain') && is_callable(['\Xoops\RegDom\RegisteredDomain', 'domainMatches'])) {
        return \Xoops\RegDom\RegisteredDomain::domainMatches($host, $domain);
    }
    if ($host === $domain) {
        return true;
    }

    return (strlen($host) > strlen($domain)) && (substr_compare($host, '.' . $domain, -1 - strlen($domain)) === 0);
}

/**
 * @param array $args 'name', 'value' and 'options' corresponding to php 7.3 arguments to setcookie()
 *
 * @return string
 */
function xoops_buildCookieHeader($args)
{
    //$optionsKeys = array('expires', 'path', 'domain', 'secure', 'httponly', 'samesite');
    $options = $args['options'];

    $header = 'Set-Cookie: ' . $args['name'] . '=' . rawurlencode($args['value']) . ' ';

    if (isset($options['expires']) && 0 !== $options['expires']) {
        $dateTime = new DateTime();
        if (time() >= $options['expires']) {
            $dateTime->setTimestamp(0);
            $header = 'Set-Cookie: ' . $args['name'] . '=deleted ; expires=' . $dateTime->format(DateTime::COOKIE) . ' ; Max-Age=0 ';
        } else {
            $dateTime->setTimestamp($options['expires']);
            $header .= '; expires=' . $dateTime->format(DateTime::COOKIE) . ' ';
        }
    }

    if (isset($options['path']) && '' !== $options['path']) {
        $header .= '; path=' . $options['path'] . ' ';
    }

    if (isset($options['domain']) && '' !== $options['domain']) {
        $header .= '; domain=' . $options['domain'] . ' ';
    }

    if (isset($options['secure']) && true === (bool) $options['secure']) {
        $header .= '; Secure ';
    }

    if (isset($options['httponly']) && true === (bool) $options['httponly']) {
        $header .= '; HttpOnly ';
    }

    if (isset($options['samesite']) && '' !== $options['samesite']) {
        $header .= '; samesite=' . $options['samesite'] . ' ';
    }

    return $header;
}
