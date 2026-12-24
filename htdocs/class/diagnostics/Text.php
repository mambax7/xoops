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
 * On-screen wording in the site language.
 *
 * Every text has an English default in the code and a constant in
 * modules/system/language/english/admin/snapshot.php, where translators find it.
 * Without the constant the English default is shown, so the collector also
 * works where no language file is loaded, such as the command line.
 */
final class Text
{
    public const PREFIX = '_AM_SYSTEM_SNAPSHOT_';

    /** A short label; its constant is named after the English text. */
    public static function s(string $english): string
    {
        return self::named('S_' . self::slug($english), $english);
    }

    /** A text with a constant named by the caller, for example "M_SECURITY_HTTPS_WARNING". */
    public static function named(string $name, string $english): string
    {
        $constant = self::PREFIX . $name;

        return defined($constant) && is_string(constant($constant)) ? constant($constant) : $english;
    }

    public static function slug(string $text): string
    {
        return substr(trim((string) preg_replace('/[^A-Z0-9]+/', '_', strtoupper($text)), '_'), 0, 48);
    }
}
