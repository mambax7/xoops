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
 * Reads version data from xoops_version.php as text, without executing it.
 *
 * Used on the command line, where module language constants are not loaded and
 * including the file could fail. It understands literal values only; anything
 * computed is reported as not readable, which the checks treat as Unknown.
 */
final class StaticModuleReader
{
    public function __construct(private readonly string $rootPath, private readonly string $libPath)
    {
    }

    /** @return array{version: ?string, min_php: ?string, min_xoops: ?string} */
    public function read(string $dirname): array
    {
        $empty = ['version' => null, 'min_php' => null, 'min_xoops' => null];
        if (preg_match('/^[A-Za-z0-9_\-]+$/', $dirname) !== 1) {
            return $empty;
        }
        $result = $empty;
        foreach ([$this->rootPath . '/modules/' . $dirname, $this->libPath . '/modules/' . $dirname] as $directory) {
            $file = $directory . '/xoops_version.php';
            if (!is_file($file) || filesize($file) > 524288) {
                continue;
            }
            $values = self::literals(self::source($file));
            foreach (array_keys($result) as $key) {
                $result[$key] ??= $values[$key] ?? null;
            }
        }

        return $result;
    }

    public function hasPreload(string $dirname): bool
    {
        $found = glob($this->rootPath . '/modules/' . $dirname . '/preloads/*.php');

        return is_array($found) && array_filter($found, static fn (string $f): bool => basename($f) !== 'index.php') !== [];
    }

    /** The file's text, or '' when it cannot be read. A warning must not reach the output: it would break a JSON report. */
    private static function source(string $file): string
    {
        set_error_handler(static fn (): bool => true);
        try {
            $source = file_get_contents($file);
        } finally {
            restore_error_handler();
        }

        return is_string($source) ? $source : '';
    }

    /**
     * The literal values of $modversion, read from the tokens of the file so that
     * comments and nested arrays are not mistaken for them. Two forms are read:
     * $modversion['key'] = 'value'; and the top-level entries of $modversion = [...].
     * A computed value stays unread.
     *
     * @return array<string, string>
     */
    private static function literals(string $source): array
    {
        if ($source === '') {
            return [];
        }
        try {
            $all = token_get_all($source);
        } catch (\Throwable) {
            return [];
        }
        $tokens = [];
        foreach ($all as $token) {
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $tokens[] = is_array($token) ? [$token[0], $token[1]] : [null, $token];
        }
        $text = static function (array $token): ?string {
            if ($token[0] === T_CONSTANT_ENCAPSED_STRING) {
                $inner = substr($token[1], 1, -1);

                return str_contains($inner, '\\') ? null : $inner;
            }

            return in_array($token[0], [T_LNUMBER, T_DNUMBER], true) ? $token[1] : null;
        };
        $is     = static fn (int $i, string $symbol): bool => isset($tokens[$i]) && $tokens[$i][0] === null && $tokens[$i][1] === $symbol;
        $values = [];
        $count  = count($tokens);
        for ($i = 0; $i < $count; ++$i) {
            if ($tokens[$i][0] !== T_VARIABLE || $tokens[$i][1] !== '$modversion') {
                continue;
            }
            // $modversion['key'] = literal;
            if ($is($i + 1, '[') && isset($tokens[$i + 2], $tokens[$i + 5]) && $is($i + 3, ']') && $is($i + 4, '=') && $is($i + 6, ';')) {
                $key   = $text($tokens[$i + 2]);
                $value = $text($tokens[$i + 5]);
                if ($key !== null && $value !== null && $value !== '') {
                    $values[$key] ??= $value;
                }
                continue;
            }
            // $modversion = [ 'key' => literal, ... ] or array( ... ): top-level entries only.
            if (!$is($i + 1, '=')) {
                continue;
            }
            $j = $i + 2;
            if (isset($tokens[$j]) && $tokens[$j][0] === T_ARRAY) {
                ++$j;
            }
            if (!$is($j, '[') && !$is($j, '(')) {
                continue;
            }
            $depth = 0;
            for (; $j < $count; ++$j) {
                if ($tokens[$j][0] === null && in_array($tokens[$j][1], ['[', '('], true)) {
                    ++$depth;
                } elseif ($tokens[$j][0] === null && in_array($tokens[$j][1], [']', ')'], true)) {
                    if (--$depth === 0) {
                        break;
                    }
                } elseif ($depth === 1 && $tokens[$j][0] === T_DOUBLE_ARROW && isset($tokens[$j - 1], $tokens[$j + 1], $tokens[$j + 2])
                    && $tokens[$j + 2][0] === null && in_array($tokens[$j + 2][1], [',', ']', ')'], true)) {
                    $key   = $text($tokens[$j - 1]);
                    $value = $text($tokens[$j + 1]);
                    if ($key !== null && $value !== null && $value !== '') {
                        $values[$key] ??= $value;
                    }
                }
            }
        }

        return $values;
    }
}
