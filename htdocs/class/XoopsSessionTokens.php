<?php

/**
 * XOOPS form tokens of parallel requests
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license         GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package         core
 * @since           2.8.0
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * Joins the form tokens when two requests of one session run at the same time.
 *
 * Every request stores the whole session at its end. Without this class the request
 * that ends last also stores the tokens it found at its start, so a form that was
 * opened in another tab meanwhile could not be sent any more.
 *
 * The three versions of the session decide: a token that another request added stays,
 * and a token that another request used is not valid a second time. All other values
 * of the session are those of the request that ends last, as before.
 *
 * @category  Core
 * @package   XOOPS
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class XoopsSessionTokens
{
    /** Tokens of one name, as in XoopsSecurity */
    private const MAX_TOKENS_PER_NAME = 150;

    /** The column can be a TEXT of 64 KB; a session that would come near keeps only its own tokens. */
    private const MAX_BYTES = 60000;

    private const LIST_NAME = '_SESSION';

    /**
     * @param string $before the session as this request read it
     * @param string $stored the session as it is stored now
     * @param string $mine   the session as this request wants to store it
     *
     * @return string $mine with the tokens of the other requests, or $mine when they cannot be joined
     */
    public static function merge(string $before, string $stored, string $mine): string
    {
        // The other formats of PHP are not in use with XOOPS.
        if ($stored === $before || $stored === $mine || 'php' !== ini_get('session.serialize_handler')) {
            return $mine;
        }
        $old  = self::values($before);
        $now  = self::values($stored);
        $new  = self::values($mine);
        $user = 'xoopsUserId';
        // After a sign-in, a sign-out or a lock the tokens belong to another account.
        if (
            null === $old || null === $now || null === $new
            || ($old[$user] ?? '') !== ($new[$user] ?? '') || ($now[$user] ?? '') !== ($new[$user] ?? '')
        ) {
            return $mine;
        }

        $own = $new;
        foreach (array_keys($old + $now + $new) as $name) {
            $name = (string) $name;
            if (!str_ends_with($name, self::LIST_NAME) || ($old[$name] ?? '') === ($now[$name] ?? '')) {
                continue;
            }
            $oldTokens = self::tokens($old[$name] ?? '');
            $nowTokens = self::tokens($now[$name] ?? '');
            $newTokens = self::tokens($new[$name] ?? '');
            if (null === $oldTokens || null === $nowTokens || null === $newTokens) {
                continue;
            }
            // The lists are in the order of the forms: first what is stored, then the new forms of this request.
            $tokens = array_diff_key($nowTokens, array_diff_key($oldTokens, $newTokens)) + array_diff_key($newTokens, $oldTokens);
            foreach ($tokens as $id => $token) {
                // Each of the requests can have given the open forms more time.
                $tokens[$id]['expire'] = max((int) $token['expire'], (int) ($newTokens[$id]['expire'] ?? 0));
            }
            if (isset($own[$name])) {
                $own[$name] = serialize(array_values(array_intersect_key($newTokens, $tokens)));
            }
            $new[$name] = serialize(array_values(array_slice($tokens, -self::MAX_TOKENS_PER_NAME)));
        }

        $merged = self::text($new);

        // Without room for the new forms of other requests, at least no used token becomes valid again.
        return strlen($merged) > max(self::MAX_BYTES, strlen($mine)) ? self::text($own) : $merged;
    }

    /** @param array<string, string> $values see values() */
    private static function text(array $values): string
    {
        $text = '';
        foreach ($values as $name => $value) {
            $text .= $name . '|' . $value;
        }

        return $text;
    }

    /**
     * @param string $value a serialized value of the session, or '' when it is missing
     *
     * @return array<string, array<string, mixed>>|null by token; null when it is no list of tokens
     */
    private static function tokens(string $value): ?array
    {
        $list = '' === $value ? [] : unserialize($value, ['allowed_classes' => false]);
        if (!is_array($list)) {
            return null;
        }
        $tokens = [];
        foreach ($list as $token) {
            $id = is_array($token) ? ($token['token'] ?? $token['id'] ?? null) : null;
            if (!is_string($id) || !is_int($token['expire'] ?? null)) {
                return null;
            }
            $tokens[':' . $id] = $token;
        }

        return $tokens;
    }

    /**
     * The serialized values of a session by their names.
     *
     * A search for the name alone could find it inside of a text, so every value is followed to its end.
     *
     * @return array<string, string>|null null when the session has another form or uses references
     */
    private static function values(string $session): ?array
    {
        $values = [];
        $at     = 0;
        while ($at < strlen($session)) {
            $bar = strpos($session, '|', $at);
            $end = false === $bar ? null : self::end($session, $bar + 1);
            if (null === $end) {
                return null;
            }
            $values[substr($session, $at, $bar - $at)] = substr($session, $bar + 1, $end - $bar - 1);
            $at = $end;
        }

        return $values;
    }

    /**
     * @return int|null position after the serialized value that starts at $at
     */
    private static function end(string $text, int $at): ?int
    {
        // References are numbered over the whole session, so they allow no change of a part.
        if (preg_match('/\G(?:N;|b:[01];|i:-?\d+;|d:[^;]+;|([sE]):(\d+):"|a:(\d+):\{|O:\d+:"[^"]*":(\d+):\{|C:\d+:"[^"]*":(\d+):\{)/', $text, $found, PREG_UNMATCHED_AS_NULL, $at) !== 1) {
            return null;
        }
        $at += strlen($found[0]);
        if (isset($found[1])) {
            $at += (int) $found[2];

            return '";' === substr($text, $at, 2) ? $at + 2 : null;
        }
        if (isset($found[5])) {
            $at += (int) $found[5];

            return '}' === ($text[$at] ?? '') ? $at + 1 : null;
        }
        $count = $found[3] ?? $found[4] ?? null;
        if (null === $count) {
            return $at;
        }
        for ($i = 2 * (int) $count; $i > 0; --$i) {
            $at = self::end($text, $at);
            if (null === $at) {
                return null;
            }
        }

        return '}' === ($text[$at] ?? '') ? $at + 1 : null;
    }
}
