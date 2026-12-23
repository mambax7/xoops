<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

/**
 * Requirement lists shared by the checks.
 *
 * These mirror install/include/config.php. The installer directory is removed
 * after installation, so the lists have to live in core for a live site to be
 * checked against them. The installer should read them from here.
 */
final class Rules
{
    public const MIN_RECOMMENDED_PHP = '8.2.0';

    /**
     * Required extensions, each with the functions or classes that must exist
     * for it to count. A loaded extension whose symbols are missing (a broken
     * or partial build) is treated as absent, as the installer does.
     *
     * @var array<string, list<string>>
     */
    public const REQUIRED_EXTENSIONS = [
        'mysqli'   => ['mysqli_report', 'mysqli'],
        'session'  => [],
        'pcre'     => [],
        'filter'   => [],
        'fileinfo' => [],
    ];

    /** @var list<string> what two-factor enrollment and verification call */
    public const TWO_FACTOR_SYMBOLS = [
        'sodium_crypto_aead_xchacha20poly1305_ietf_keygen',
        'sodium_crypto_aead_xchacha20poly1305_ietf_encrypt',
        'sodium_crypto_aead_xchacha20poly1305_ietf_decrypt',
    ];

    /** @var list<string> below the web root */
    public const WRITABLE_DIRECTORIES = [
        'uploads/', 'uploads/avatars/', 'uploads/files/', 'uploads/images/', 'uploads/ranks/', 'uploads/smilies/',
    ];

    /** @var list<string> */
    public const RECOMMENDED_EXTENSIONS = ['mbstring', 'intl', 'iconv', 'xml', 'zlib', 'gd', 'exif', 'curl'];
}
