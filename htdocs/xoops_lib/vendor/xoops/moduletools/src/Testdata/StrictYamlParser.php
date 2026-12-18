<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Parses UTF-8 YAML strictly with plain mappings, lists, and scalars only.
 * Rejects duplicate keys, anchors, aliases, merge keys, YAML tags, and executable expressions.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
final class StrictYamlParser
{
    private const ENCODING = 'UTF-8';

    public static function parse(string $yaml): mixed
    {
        if (!\mb_check_encoding($yaml, self::ENCODING) || \str_contains($yaml, "\0")) {
            throw new FieldMapException('Field map YAML must be valid UTF-8 without NUL bytes.');
        }

        $trimmed = \trim($yaml);
        if ('' === $trimmed) {
            throw new FieldMapException('Field map YAML must not be empty.');
        }

        self::rejectForbiddenSyntax($yaml);
        self::rejectDuplicateKeys($yaml);

        $flags = \defined(Yaml::class . '::PARSE_EXCEPTION_ON_ALIAS')
            ? Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE | Yaml::PARSE_EXCEPTION_ON_ALIAS
            : Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE;
        try {
            $parsed = Yaml::parse($yaml, $flags);
        } catch (ParseException $error) {
            throw new FieldMapException('Invalid YAML in field map: ' . $error->getMessage(), 0, $error);
        }

        self::assertPlainData($parsed);

        return $parsed;
    }

    private static function rejectForbiddenSyntax(string $yaml): void
    {
        if (1 === \preg_match('/<\?(?:php|=|\s)/i', $yaml)) {
            throw new FieldMapException('Field map YAML must not contain PHP or executable code.');
        }

        $stripped = self::stripQuotedAndComments($yaml);

        if (1 === \preg_match('/(?:^|[\s,\[\{:])(?:&\S+|\*\S+)/', $stripped)) {
            throw new FieldMapException('Field map YAML must not use anchors or aliases.');
        }

        if (1 === \preg_match('/(?:^|[\s,\{])<<\s*:/', $stripped)) {
            throw new FieldMapException('Field map YAML must not use merge keys.');
        }

        if (1 === \preg_match('/(?:^|[\s,\[\{:])!!?\S+/', $stripped)) {
            throw new FieldMapException('Field map YAML must not use YAML tags.');
        }

        if (1 === \preg_match('/(?:^|:\s*|-\s*)@=/m', $stripped)) {
            throw new FieldMapException('Field map YAML must not contain expression syntax.');
        }
    }

    /**
     * Blank out single-quoted strings, double-quoted strings, block-scalar bodies, and YAML comments
     * so literal text values do not trigger structural syntax rejections.
     */
    private static function stripQuotedAndComments(string $yaml): string
    {
        $lines = \preg_split('/\r\n|\r|\n/', $yaml);
        if (false === $lines) {
            return $yaml;
        }

        $out = [];
        $inSingle = false;
        $inDouble = false;
        $inBlockScalar = false;
        $blockParentIndent = 0;
        $blockMinIndent = null;

        foreach ($lines as $line) {
            $trimmed = \ltrim($line, ' ');
            $indent = \strlen($line) - \strlen($trimmed);

            if ($inBlockScalar) {
                if ('' === \trim($line)) {
                    $out[] = '';
                    continue;
                }
                if ($indent > $blockParentIndent && (null === $blockMinIndent || $indent >= $blockMinIndent)) {
                    $blockMinIndent ??= $indent;
                    $out[] = \str_repeat(' ', $indent);
                    continue;
                }
                $inBlockScalar = false;
                $blockMinIndent = null;
            }

            $wasMultiLineQuoted = $inSingle || $inDouble;
            $strippedLine = self::stripLineQuotedAndComments($line, $inSingle, $inDouble);
            $out[] = $strippedLine;

            if (!$wasMultiLineQuoted && !$inSingle && !$inDouble) {
                $header = self::parseBlockScalarHeader($strippedLine, $indent);
                if (null !== $header) {
                    $inBlockScalar = true;
                    $blockParentIndent = $header['parentIndent'];
                    $blockMinIndent = $header['minIndent'];
                }
            }
        }

        return \implode("\n", $out);
    }

    private static function stripLineQuotedAndComments(string $line, bool &$inSingle, bool &$inDouble): string
    {
        $out = '';
        $len = \strlen($line);
        $canStartQuote = !$inSingle && !$inDouble;
        $atLineStart = !$inSingle && !$inDouble;

        for ($i = 0; $i < $len; ++$i) {
            $ch = $line[$i];
            if ($inSingle) {
                if ("'" === $ch) {
                    if ($i + 1 < $len && "'" === $line[$i + 1]) {
                        ++$i;
                        continue;
                    }
                    $inSingle = false;
                    $canStartQuote = false;
                    $out .= "'";
                }
                continue;
            }
            if ($inDouble) {
                if ('\\' === $ch && $i + 1 < $len) {
                    ++$i;
                    continue;
                }
                if ('"' === $ch) {
                    $inDouble = false;
                    $canStartQuote = false;
                    $out .= '"';
                }
                continue;
            }
            if (' ' === $ch || "\t" === $ch) {
                $out .= $ch;
                continue;
            }
            if ('#' === $ch && ($atLineStart || ($i > 0 && (' ' === $line[$i - 1] || "\t" === $line[$i - 1])))) {
                break;
            }
            if ("'" === $ch && $canStartQuote) {
                $inSingle = true;
                $canStartQuote = false;
                $atLineStart = false;
                $out .= "'";
                continue;
            }
            if ('"' === $ch && $canStartQuote) {
                $inDouble = true;
                $canStartQuote = false;
                $atLineStart = false;
                $out .= '"';
                continue;
            }
            if ('[' === $ch || '{' === $ch || ',' === $ch) {
                $canStartQuote = true;
                $atLineStart = false;
                $out .= $ch;
                continue;
            }
            $next = $i + 1 < $len ? $line[$i + 1] : '';
            $followedBySeparator = '' === $next || ' ' === $next || "\t" === $next;
            if (':' === $ch && $followedBySeparator) {
                $canStartQuote = true;
                $atLineStart = false;
                $out .= $ch;
                continue;
            }
            if ($atLineStart && ('-' === $ch || '?' === $ch) && $followedBySeparator) {
                $canStartQuote = true;
                $atLineStart = false;
                $out .= $ch;
                continue;
            }
            $canStartQuote = false;
            $atLineStart = false;
            $out .= $ch;
        }

        return $out;
    }

    /**
     * @return null|array{parentIndent: int, minIndent: ?int}
     */
    private static function parseBlockScalarHeader(string $strippedLine, int $lineIndent): ?array
    {
        if (1 !== \preg_match('/^(?:[^:\r\n]+:\s*|\s*-(?:\s+-)*\s+)[|>](?:([+-])([1-9])?|([1-9])([+-])?)?\s*$/', $strippedLine, $m)) {
            return null;
        }

        $digit = '' !== ($m[2] ?? '') ? (int) $m[2] : ('' !== ($m[3] ?? '') ? (int) $m[3] : null);

        return [
            'parentIndent' => $lineIndent,
            'minIndent'    => null === $digit ? null : $lineIndent + $digit,
        ];
    }

    private static function assertPlainData(mixed $value): void
    {
        if (null === $value || \is_string($value) || \is_int($value) || \is_bool($value)) {
            return;
        }
        if (\is_float($value)) {
            if (!\is_finite($value)) {
                throw new FieldMapException('Field map YAML must not contain NaN or infinite floats.');
            }
            return;
        }
        if (\is_array($value)) {
            foreach ($value as $item) {
                self::assertPlainData($item);
            }
            return;
        }

        throw new FieldMapException('Field map YAML must contain only plain mappings, lists, and scalars.');
    }

    private static function rejectDuplicateKeys(string $yaml): void
    {
        $lines = \preg_split('/\r\n|\r|\n/', $yaml);
        if (false === $lines) {
            return;
        }

        self::rejectDuplicateBlockKeys(self::filterNonContentLines($lines));
    }

    /**
     * Replace block-scalar bodies and comments while keeping quoted keys intact for duplicate checks.
     *
     * @param list<string> $lines
     *
     * @return list<string>
     */
    private static function filterNonContentLines(array $lines): array
    {
        $out = [];
        $inSingle = false;
        $inDouble = false;
        $inBlockScalar = false;
        $blockParentIndent = 0;
        $blockMinIndent = null;

        foreach ($lines as $line) {
            $trimmed = \ltrim($line, ' ');
            $indent = \strlen($line) - \strlen($trimmed);

            if ($inBlockScalar) {
                if ('' === \trim($line)) {
                    $out[] = '';
                    continue;
                }
                if ($indent > $blockParentIndent && (null === $blockMinIndent || $indent >= $blockMinIndent)) {
                    $blockMinIndent ??= $indent;
                    $out[] = '';
                    continue;
                }
                $inBlockScalar = false;
                $blockMinIndent = null;
            }

            $wasMultiLineQuoted = $inSingle || $inDouble;
            $strippedLine = self::stripLineQuotedAndComments($line, $inSingle, $inDouble);
            $out[] = $wasMultiLineQuoted ? '' : $line;

            if (!$wasMultiLineQuoted && !$inSingle && !$inDouble) {
                $header = self::parseBlockScalarHeader($strippedLine, $indent);
                if (null !== $header) {
                    $inBlockScalar = true;
                    $blockParentIndent = $header['parentIndent'];
                    $blockMinIndent = $header['minIndent'];
                }
            }
        }

        return $out;
    }

    /**
     * @param list<string> $lines
     */
    private static function rejectDuplicateBlockKeys(array $lines): void
    {
        /** @var array<int, array<string, true>> $scopes */
        $scopes = [];
        $flowDepth = 0;
        $flowLines = [];
        $inSingle = false;
        $inDouble = false;

        foreach ($lines as $line) {
            $stripped = self::stripLineQuotedAndComments($line, $inSingle, $inDouble);
            $trimmed = \ltrim($line, ' ');
            $indent = \strlen($line) - \strlen($trimmed);

            if ($flowDepth > 0) {
                $flowLines[] = $line;
                $flowDepth = \max(0, $flowDepth + self::flowDepthDelta($stripped));
                continue;
            }
            if ('' === \trim($stripped)) {
                continue;
            }

            $content = $trimmed;
            $keyIndent = $indent;
            if ('-' === $content[0] && (1 === \strlen($content) || ' ' === $content[1] || "\t" === $content[1])) {
                foreach (\array_keys($scopes) as $scopeIndent) {
                    if ($scopeIndent >= $indent) {
                        unset($scopes[$scopeIndent]);
                    }
                }
                $afterDash = \ltrim(\substr($content, 1), " \t");
                if ('' === $afterDash || '#' === $afterDash[0]) {
                    continue;
                }
                $keyIndent = $indent + (\strlen($content) - \strlen($afterDash));
                $content = $afterDash;
            } else {
                foreach (\array_keys($scopes) as $scopeIndent) {
                    if ($scopeIndent > $indent) {
                        unset($scopes[$scopeIndent]);
                    }
                }
            }

            $parsed = self::extractLeadingMappingKey($content);
            if (null !== $parsed) {
                $key = $parsed['key'];
                if (isset($scopes[$keyIndent][$key])) {
                    throw new FieldMapException(\sprintf('Duplicate YAML key "%s" in field map.', $key));
                }
                $scopes[$keyIndent][$key] = true;
            }

            // Only a collection at the start of a value can continue onto the next line.
            $value = $parsed['rest'] ?? $content;
            if (1 === \preg_match('/^(?:(?:---|-)\s+)*[\[{]/', $value)) {
                $flowLines[] = $value;
                $flowDepth = \max(0, self::flowDepthDelta($stripped));
            }
        }

        self::rejectDuplicateFlowKeys(\implode("\n", $flowLines));
    }

    /**
     * @return null|array{key: string, rest: string}
     */
    private static function extractLeadingMappingKey(string $text): ?array
    {
        if ('' === $text) {
            return null;
        }

        if ("'" === $text[0]) {
            $len = \strlen($text);
            $key = '';
            for ($i = 1; $i < $len; ++$i) {
                if ("'" === $text[$i]) {
                    if ($i + 1 < $len && "'" === $text[$i + 1]) {
                        $key .= "'";
                        ++$i;
                        continue;
                    }
                    $after = \ltrim(\substr($text, $i + 1), " \t");
                    if ('' !== $after && ':' === $after[0] && (1 === \strlen($after) || ' ' === $after[1] || "\t" === $after[1])) {
                        return ['key' => $key, 'rest' => \ltrim(\substr($after, 1), " \t")];
                    }
                    return null;
                }
                $key .= $text[$i];
            }
            return null;
        }

        if ('"' === $text[0]) {
            $len = \strlen($text);
            $raw = '';
            for ($i = 1; $i < $len; ++$i) {
                if ('\\' === $text[$i] && $i + 1 < $len) {
                    $decoded = self::decodeDoubleQuotedEscape($text, $i);
                    if (null === $decoded) {
                        throw new FieldMapException('Field map contains an invalid escape in a double-quoted key.');
                    }
                    $raw .= $decoded['char'];
                    $i = $decoded['index'];
                    continue;
                }
                if ('"' === $text[$i]) {
                    $after = \ltrim(\substr($text, $i + 1), " \t");
                    if ('' !== $after && ':' === $after[0] && (1 === \strlen($after) || ' ' === $after[1] || "\t" === $after[1])) {
                        return ['key' => $raw, 'rest' => \ltrim(\substr($after, 1), " \t")];
                    }
                    return null;
                }
                $raw .= $text[$i];
            }
            return null;
        }

        if ('[' === $text[0] || '{' === $text[0] || '#' === $text[0]) {
            return null;
        }

        if (1 === \preg_match('/^([^:\r\n#\[\]\{\},]+?)\s*:(?:[ \t]+(.*)|$)/', $text, $m)) {
            $key = \rtrim($m[1]);
            if ('' === $key) {
                return null;
            }
            return ['key' => $key, 'rest' => (string) ($m[2] ?? '')];
        }

        return null;
    }

    private static function flowDepthDelta(string $strippedLine): int
    {
        return \substr_count($strippedLine, '{') + \substr_count($strippedLine, '[')
            - \substr_count($strippedLine, '}') - \substr_count($strippedLine, ']');
    }

    private static function rejectDuplicateFlowKeys(string $yaml): void
    {
        /** @var list<array{type: string, expectKey: bool, keys: array<string, true>}> $stack */
        $stack = [];
        $len = \strlen($yaml);
        $inComment = false;

        for ($i = 0; $i < $len; ++$i) {
            $ch = $yaml[$i];
            if ($inComment) {
                if ("\n" === $ch || "\r" === $ch) {
                    $inComment = false;
                }
                continue;
            }
            if ([] === $stack) {
                if ('#' === $ch && ($i === 0 || ' ' === $yaml[$i - 1] || "\t" === $yaml[$i - 1] || "\n" === $yaml[$i - 1])) {
                    $inComment = true;
                    continue;
                }
                if ("'" === $ch || '"' === $ch) {
                    $i = self::skipQuotedToken($yaml, $i, $ch);
                    continue;
                }
            }
            if ('{' === $ch) {
                $stack[] = ['type' => 'map', 'expectKey' => true, 'keys' => []];
                continue;
            }
            if ('[' === $ch) {
                $stack[] = ['type' => 'seq', 'expectKey' => false, 'keys' => []];
                continue;
            }
            if ([] === $stack) {
                continue;
            }
            $topIdx = \count($stack) - 1;
            if ('}' === $ch || ']' === $ch) {
                \array_pop($stack);
                continue;
            }
            if (',' === $ch) {
                if ('map' === $stack[$topIdx]['type']) {
                    $stack[$topIdx]['expectKey'] = true;
                }
                continue;
            }
            if (' ' === $ch || "\t" === $ch || "\n" === $ch || "\r" === $ch) {
                continue;
            }
            if ('#' === $ch && (' ' === $yaml[$i - 1] || "\t" === $yaml[$i - 1] || "\n" === $yaml[$i - 1])) {
                $inComment = true;
                continue;
            }
            if ('map' === $stack[$topIdx]['type'] && $stack[$topIdx]['expectKey']) {
                $keyResult = self::readFlowKey($yaml, $i);
                $stack[$topIdx]['expectKey'] = false;
                if (null !== $keyResult) {
                    $key = $keyResult['key'];
                    if (isset($stack[$topIdx]['keys'][$key])) {
                        throw new FieldMapException(\sprintf('Duplicate YAML key "%s" in field map.', $key));
                    }
                    $stack[$topIdx]['keys'][$key] = true;
                    $i = $keyResult['nextIndex'];
                }
                continue;
            }
            if ("'" === $ch || '"' === $ch) {
                $previous = $i - 1;
                while ($previous >= 0 && \str_contains(" \t\r\n", $yaml[$previous])) {
                    --$previous;
                }
                if ($previous >= 0 && \str_contains('[:,', $yaml[$previous])) {
                    $i = self::skipQuotedToken($yaml, $i, $ch);
                }
            }
        }
    }

    /**
     * @return null|array{key: string, nextIndex: int}
     */
    private static function readFlowKey(string $yaml, int $start): ?array
    {
        $len = \strlen($yaml);
        $ch = $yaml[$start];
        $key = '';
        $pos = $start;

        if ("'" === $ch || '"' === $ch) {
            $end = self::skipQuotedToken($yaml, $start, $ch);
            $raw = \substr($yaml, $start, $end - $start + 1);
            $parsed = self::extractLeadingMappingKey($raw . ':');
            if (null === $parsed) {
                return null;
            }
            $key = $parsed['key'];
            $pos = $end + 1;
        } else {
            while ($pos < $len && !\str_contains(":,{}[]\n\r", $yaml[$pos])) {
                $key .= $yaml[$pos];
                ++$pos;
            }
            $key = \trim($key);
        }

        while ($pos < $len && (' ' === $yaml[$pos] || "\t" === $yaml[$pos])) {
            ++$pos;
        }
        if ($pos < $len && ':' === $yaml[$pos]) {
            return ['key' => $key, 'nextIndex' => $pos];
        }

        return null;
    }

    /**
     * Decode one double-quoted YAML escape using the same rules as Symfony's decoder.
     *
     * @return null|array{char: string, index: int}
     */
    private static function decodeDoubleQuotedEscape(string $text, int $slashIndex): ?array
    {
        $letterIndex = $slashIndex + 1;
        if ($letterIndex >= \strlen($text)) {
            return null;
        }
        $esc = $text[$letterIndex];
        $simple = [
            '0' => "\x0",
            'a' => "\x7",
            'b' => "\x8",
            't' => "\t",
            'n' => "\n",
            'v' => "\x0B",
            'f' => "\x0C",
            'r' => "\r",
            'e' => "\x1B",
            ' ' => ' ',
            '"' => '"',
            '/' => '/',
            '\\' => '\\',
            'N' => "\xC2\x85",
            '_' => "\xC2\xA0",
            'L' => "\xE2\x80\xA8",
            'P' => "\xE2\x80\xA9",
        ];
        if ("\t" === $esc) {
            return ['char' => "\t", 'index' => $letterIndex];
        }
        if (isset($simple[$esc])) {
            return ['char' => $simple[$esc], 'index' => $letterIndex];
        }
        if ('x' === $esc || 'u' === $esc || 'U' === $esc) {
            $width = 'x' === $esc ? 2 : ('u' === $esc ? 4 : 8);
            $hex = \substr($text, $letterIndex + 1, $width);
            if (\strlen($hex) !== $width || 1 !== \preg_match('/^[0-9a-fA-F]+$/', $hex)) {
                return null;
            }
            $code = \hexdec($hex);
            if (!\is_int($code) || $code > 0x10FFFF || ($code >= 0xD800 && $code <= 0xDFFF)) {
                return null;
            }

            return ['char' => self::codePointToUtf8($code), 'index' => $letterIndex + $width];
        }

        return null;
    }

    private static function codePointToUtf8(int $code): string
    {
        if ($code < 0x80) {
            return \chr($code);
        }
        if ($code < 0x800) {
            return \chr(0xC0 | ($code >> 6)) . \chr(0x80 | ($code & 0x3F));
        }
        if ($code < 0x10000) {
            return \chr(0xE0 | ($code >> 12))
                . \chr(0x80 | (($code >> 6) & 0x3F))
                . \chr(0x80 | ($code & 0x3F));
        }

        return \chr(0xF0 | ($code >> 18))
            . \chr(0x80 | (($code >> 12) & 0x3F))
            . \chr(0x80 | (($code >> 6) & 0x3F))
            . \chr(0x80 | ($code & 0x3F));
    }

    private static function skipQuotedToken(string $yaml, int $start, string $quote): int
    {
        $len = \strlen($yaml);
        for ($i = $start + 1; $i < $len; ++$i) {
            if ("'" === $quote) {
                if ("'" === $yaml[$i]) {
                    if ($i + 1 < $len && "'" === $yaml[$i + 1]) {
                        ++$i;
                        continue;
                    }
                    return $i;
                }
                continue;
            }
            if ('\\' === $yaml[$i] && $i + 1 < $len) {
                ++$i;
                continue;
            }
            if ('"' === $yaml[$i]) {
                return $i;
            }
        }

        return $len - 1;
    }
}
