<?php

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

declare(strict_types=1);

namespace Xoops\Upgrade\Tests\Upgrade;

use PhpToken;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Detects destructuring that can unpack a false result from fetchRow().
 *
 * @category  Xoops\Upgrade\Tests
 * @package   Xoops
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class FetchRowDestructuringTest extends TestCase
{
    #[Test]
    public function shippedCodeDoesNotDestructureFalseFromFetchRow(): void
    {
        $root = dirname(__DIR__, 3);
        $found = [];
        foreach (['htdocs', 'upgrade', 'extras'] as $directory) {
            $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator("$root/$directory", \FilesystemIterator::SKIP_DOTS),
                static function (\SplFileInfo $entry) use ($root): bool {
                    $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($root) + 1));
                    return !in_array($relative, ['htdocs/xoops_lib/vendor', 'upgrade/tests'], true);
                }
            ));
            foreach ($files as $file) {
                if (strtolower($file->getExtension()) !== 'php'
                    || in_array(strtolower($file->getFilename()), ['mainfile.php', 'secure.php'], true)) {
                    continue;
                }
                foreach (self::directFetches(file_get_contents($file->getPathname())) as [$line]) {
                    $found[] = substr($file->getPathname(), strlen($root) + 1) . ':' . $line;
                }
            }
        }

        self::assertSame([], $found, 'Normalize fetchRow() with ?: null before destructuring its result.');
    }

    #[Test]
    public function theScannerDistinguishesDirectFetchesFromOtherAssignments(): void
    {
        $source = <<<'PHP'
            <?php
            list($stats['x']) = $GLOBALS['xoopsDB']->fetchRow($result);
            while ([$id, $label] = $this->handler->db->fetchRow(
                $result
            )) {}
            if ($ok) [$x] = ($db->fetchRow($result));
            if ($ok) {} [$x] = $db->fetchRow($result);
            [$x] = ($db->fetchRow($result) ?: null);
            $row[0] = $db->fetchRow($result);
            $object->{$property}[0] = $db->fetchRow($result);
            [$x] = normalize($db->fetchRow($result));
            [$x] = $db->fetchRow($result)['nested'];
            // list($x) = $db->fetchRow($result);
            [$x] = $db->fetchRow($result) ?? null;
            $ok ? [$x] = $db->fetchRow($result) : null;
            ${$name}[0] = $db->fetchRow($result);
            PHP;

        self::assertSame([2, 3, 6, 7, 14, 15], array_column(self::directFetches($source), 0));
    }

    /**
     * @param string $source PHP source to scan.
     * @return list<array{int, int, int}> Method line and start/end byte offsets of the RHS call.
     */
    public static function directFetches(string $source): array
    {
        if (stripos($source, 'fetchRow') === false) {
            return [];
        }
        $tokens = array_values(array_filter(
            PhpToken::tokenize($source),
            static fn (PhpToken $token): bool => !$token->isIgnorable()
        ));
        $stack = $open = $close = [];
        foreach ($tokens as $index => $token) {
            if ($token->is(['(', '[', '{', T_ATTRIBUTE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $stack[] = $index;
            } elseif ($token->is([')', ']', '}']) && $stack !== []) {
                $start = array_pop($stack);
                $close[$start] = $index;
                $open[$index] = $start;
            }
        }

        $found = [];
        $endOfAssignment = [
            ';', ',', ':', ')', ']', '}', T_CLOSE_TAG, T_COALESCE,
            T_LOGICAL_AND, T_LOGICAL_OR, T_LOGICAL_XOR,
        ];
        foreach ($tokens as $assignment => $token) {
            if (!$token->is('=') || !isset($open[$assignment - 1])) {
                continue;
            }
            $left = $open[$assignment - 1];
            $before = $tokens[$left - 1] ?? null;
            if ($tokens[$left]->is('(')) {
                if (!$before?->is(T_LIST)) {
                    continue;
                }
            } elseif (!$tokens[$left]->is('[')
                || $before?->is([T_VARIABLE, T_STRING, T_CONSTANT_ENCAPSED_STRING, ']'])
                || ($before?->is('}') && ($tokens[($open[$left - 1] ?? 0) - 1] ?? null)?->is([
                    '$', T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON,
                ]))
                || ($before?->is(')') && !($tokens[($open[$left - 1] ?? 0) - 1] ?? null)?->is([
                    T_IF, T_ELSEIF, T_WHILE, T_FOR, T_FOREACH, T_DECLARE,
                ]))) {
                continue;
            }

            $start = $assignment + 1;
            while (isset($close[$start]) && $tokens[$start]->is('(')
                && ($tokens[$close[$start] + 1] ?? null)?->is($endOfAssignment)) {
                ++$start;
            }
            for ($i = $start; isset($tokens[$i]); ++$i) {
                $current = $tokens[$i];
                if ($current->is(T_STRING) && strcasecmp($current->text, 'fetchRow') === 0
                    && ($tokens[$i - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])
                    && ($tokens[$i + 1] ?? null)?->is('(') && isset($close[$i + 1])) {
                    $end = $close[$i + 1];
                    if (($tokens[$end + 1] ?? null)?->is($endOfAssignment)) {
                        $found[] = [$current->line, $tokens[$start]->pos, $tokens[$end]->pos + 1];
                    }
                    break;
                }
                if (isset($close[$i]) && $current->is(['(', '[', '{'])) {
                    $i = $close[$i];
                } elseif (!$current->is([
                    T_VARIABLE, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE,
                    T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_STATIC,
                ])) {
                    break;
                }
            }
        }
        return $found;
    }
}
