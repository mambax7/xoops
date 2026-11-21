<?php

declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

use Xmf\I18n\Parser\LegacyDefineParser;
use Xmf\I18n\Security\PathGuard;

/** Source preparation only: database relinking stays in DatabaseLabelMigrator. */
final class BlockLabelSourceMigration
{
    public function __construct(
        private readonly XoopsMySQLDatabase $db,
        private readonly string $rootPath,
        private readonly string $journalDirectory,
    ) {
    }

    /** @return list<array<string,mixed>> Every nonblank literal name/title, including custom blocks. */
    public function preview(): array
    {
        require_once __DIR__ . '/LabelResolver.php';
        $sql = 'SELECT bid, dirname, func_num, func_file, show_func, name, title FROM '
            . $this->db->prefix('newblocks') . ' ORDER BY dirname, bid';
        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof mysqli_result)) {
            throw new RuntimeException('Unable to inspect block labels.');
        }
        $modules = $rows = $reasons = [];
        while (false !== ($block = $this->db->fetchArray($result))) {
            $dirname = (string) $block['dirname'];
            foreach (['name', 'title'] as $column) {
                $text = (string) $block[$column];
                if (trim($text) === '' || XoopsLabelResolver::isToken($text)) {
                    continue;
                }
                if (!array_key_exists($dirname, $modules)) {
                    try {
                        $modules[$dirname] = $this->inspect($dirname);
                    } catch (Throwable $exception) {
                        $modules[$dirname] = null;
                        $reasons[$dirname] = $exception->getMessage();
                    }
                }
                $module = $modules[$dirname];
                $definition = $module['blocks'][(int) $block['func_num']] ?? null;
                $key = self::suggest($dirname, $text, (int) $block['bid']);
                $status = 'manual';
                if ($definition !== null && $definition['file'] === $block['func_file']
                    && $definition['show_func'] === $block['show_func']) {
                    if (!$definition['literal'] && $text === $definition['name']) {
                        continue;
                    }
                    if ($definition['literal']) {
                        $status = $definition['name'] === $text ? 'ready' : 'custom';
                    } else {
                        $key = $definition['name'];
                        $status = ($module['constants'][$key] ?? null) === $text ? 'relink' : 'custom';
                    }
                }
                $id = hash('sha256', json_encode([$block, $column, $module['hash'] ?? ''], JSON_THROW_ON_ERROR));
                $rows[] = [
                    'id' => $id, 'bid' => (int) $block['bid'], 'dirname' => $dirname,
                    'column' => $column, 'text' => $text, 'key' => $key, 'status' => $status,
                    'func_num' => (int) $block['func_num'],
                    'func_file' => (string) $block['func_file'], 'show_func' => (string) $block['show_func'],
                    'source_hash' => $module['hash'] ?? '',
                    'reason' => $reasons[$dirname] ?? 'No matching supported inline block definition. Included or computed definitions require manual review.',
                ];
            }
        }
        return $rows;
    }

    /** Group identical block fields; existing source constants belong in database migration. */
    public function literalPreview(array $databaseCandidates = []): array
    {
        $existing = [];
        foreach ($databaseCandidates as $candidate) {
            if ($candidate['table'] === $this->db->prefix('newblocks')) {
                foreach ($candidate['before'] as $column => $text) {
                    $existing[$candidate['row_id']][$column] = $text;
                }
            }
        }
        $groups = [];
        foreach ($this->preview() as $row) {
            if ($row['status'] === 'relink'
                || ($existing[$row['bid']][$row['column']] ?? null) === $row['text']) {
                continue;
            }
            $group = hash('sha256', json_encode([$row['bid'], $row['text'], $row['key'], $row['status']], JSON_THROW_ON_ERROR));
            if (!isset($groups[$group])) {
                $groups[$group] = $row + ['members' => [], 'php_value' => var_export($row['text'], true)];
            } else {
                $groups[$group]['column'] .= ', ' . $row['column'];
            }
            $groups[$group]['members'][] = $row['id'];
            $groups[$group]['id'] = hash('sha256', implode(':', $groups[$group]['members']));
        }
        return array_values($groups);
    }

    private static function suggest(string $dirname, string $text, int $bid): string
    {
        $folder = trim((string) preg_replace('/[^A-Z0-9]+/', '_', strtoupper($dirname)), '_');
        $label = trim((string) preg_replace('/[^A-Z0-9]+/', '_', strtoupper($text)), '_');
        return '_MI_' . ($folder !== '' ? $folder : 'CUSTOM') . '_'
            . ($label !== '' ? substr($label, 0, 90) : 'BLOCK_' . $bid);
    }

    /**
     * Apply only freshly reclassified selections; no paths or PHP arrive from the browser.
     * @param array<string,string> $selections fingerprint => proposed constant
     * @return array{files:int,journal:string,labels:list<array<string,mixed>>}
     * @throws InvalidArgumentException|RuntimeException
     */
    public function apply(array $selections): array
    {
        if ($selections === [] || count($selections) > 200) {
            throw new InvalidArgumentException('Select between 1 and 200 block fields (up to 100 grouped rows).');
        }
        $current = array_column($this->preview(), null, 'id');
        $modules = $labels = [];
        foreach ($selections as $id => $key) {
            $row = $current[$id] ?? null;
            if ($row === null || $row['status'] !== 'ready') {
                throw new InvalidArgumentException('A selected block changed or needs manual review. Refresh the check.');
            }
            $labels[] = array_replace($row, ['key' => $key]);
            $dirname = $row['dirname'];
            $prefix = '_MI_' . strtoupper(str_replace('-', '_', $dirname)) . '_';
            if (!is_string($key) || strlen($key) > 150 || !str_starts_with($key, $prefix)
                || preg_match('/^_[A-Z][A-Z0-9_]+$/D', $key) !== 1 || strlen($key) <= strlen($prefix)) {
                throw new InvalidArgumentException('Use a valid constant beginning with ' . $prefix);
            }
            $modules[$dirname] ??= $this->inspect($dirname);
            $module = &$modules[$dirname];
            if ($module['hash'] !== $row['source_hash']) {
                throw new InvalidArgumentException('Module source changed during the check. Refresh and try again.');
            }
            if (array_key_exists($key, $module['constants']) && $module['constants'][$key] !== $row['text']) {
                throw new InvalidArgumentException('Constant already exists with a different or dynamic value: ' . $key);
            }
            $definition = $module['blocks'][$row['func_num']];
            $offset = $definition['offset'];
            if (isset($module['replacements'][$offset]) && $module['replacements'][$offset]['key'] !== $key) {
                throw new InvalidArgumentException('Matching name/title selections must use the same constant.');
            }
            $module['replacements'][$offset] = ['length' => $definition['length'], 'key' => $key];
            if (!array_key_exists($key, $module['constants'])) {
                $module['constants'][$key] = $row['text'];
                $module['additions'] = ($module['additions'] ?? '')
                    . '\\define(' . var_export($key, true) . ', ' . var_export($row['text'], true) . ");\n";
            }
            unset($module);
        }

        $files = [];
        foreach ($modules as $dirname => $module) {
            // Catalog first: the manifest must never reference a not-yet-defined key.
            if (!empty($module['additions'])) {
                $offset = $module['catalog_end'];
                $after = substr_replace($module['catalog'], "\n" . $module['additions'], $offset, 0);
                $files['modules/' . $dirname . '/language/english/modinfo.php'] = [
                    'before' => $module['catalog'], 'after' => $after,
                ];
            }
            $after = $module['manifest'];
            krsort($module['replacements']);
            foreach ($module['replacements'] as $offset => $replacement) {
                // Late-bound keys also work before other language packs add the new define.
                $after = substr_replace($after, var_export($replacement['key'], true), $offset, $replacement['length']);
            }
            $files['modules/' . $dirname . '/xoops_version.php'] = ['before' => $module['manifest'], 'after' => $after];
        }
        foreach ($files as $relative => $change) {
            PhpToken::tokenize($change['after'], TOKEN_PARSE);
            $path = PathGuard::resolve($this->rootPath, $relative);
            if (!is_writable($path) || file_get_contents($path) !== $change['before']) {
                throw new RuntimeException('Source changed or is not writable: ' . $relative);
            }
        }
        return $this->writeFiles($files) + ['labels' => $labels];
    }

    /** Read, never execute, another module's PHP. */
    private function inspect(string $dirname): array
    {
        PathGuard::dirname($dirname);
        $moduleRoot = PathGuard::resolve($this->rootPath, 'modules/' . $dirname);
        if (is_link($moduleRoot) || is_file($moduleRoot . '/module.json')) {
            throw new RuntimeException('Linked or dual-manifest module needs manual review.');
        }
        $manifest = $this->readSource(PathGuard::resolve($moduleRoot, 'xoops_version.php'));
        $catalog = $this->readSource(PathGuard::resolve($moduleRoot, 'language/english/modinfo.php'));
        $catalogEnd = strlen($catalog);
        $openTags = 0;
        foreach (PhpToken::tokenize($catalog, TOKEN_PARSE) as $token) {
            if ($token->id === T_OPEN_TAG && ++$openTags > 1) {
                throw new RuntimeException('Multi-section PHP catalogs need manual review.');
            }
            if ($token->id === T_INLINE_HTML && trim($token->text) !== '') {
                throw new RuntimeException('Mixed PHP/HTML catalogs need manual review.');
            }
            if (in_array($token->id, [T_RETURN, T_NAMESPACE, T_HALT_COMPILER], true)) {
                throw new RuntimeException('Unsupported catalog format.');
            }
            if ($token->id === T_CLOSE_TAG) {
                $catalogEnd = min($catalogEnd, $token->pos);
            }
        }
        $parser = new LegacyDefineParser();
        $constants = [];
        foreach ($parser->parseString($catalog) as $entry) {
            if (array_key_exists($entry->key, $constants)) {
                throw new RuntimeException('Duplicate catalog constants need manual review.');
            }
            $constants[$entry->key] = $entry->value;
        }
        foreach ($parser->skippedDynamic() as $dynamic) {
            if ($dynamic['name'] === '(dynamic)') {
                throw new RuntimeException('Dynamic catalog keys.');
            }
            $constants[$dynamic['name']] = null;
        }
        return [
            'manifest' => $manifest, 'catalog' => $catalog, 'constants' => $constants,
            'catalog_end' => $catalogEnd, 'hash' => hash('sha256', $manifest . "\0" . $catalog),
            'blocks' => self::parseBlocks($manifest, $constants),
        ];
    }

    private function readSource(string $path): string
    {
        if (!is_file($path) || is_link($path) || !is_readable($path) || filesize($path) > 1024 * 1024) {
            throw new RuntimeException('Missing, linked, oversized or unreadable module source.');
        }
        $source = file_get_contents($path);
        if ($source === false || !mb_check_encoding($source, 'UTF-8')) {
            throw new RuntimeException('Module source must be readable UTF-8.');
        }
        return $source;
    }

    /**
     * Recognize literal block-array assignments, preserving exact source offsets.
     * ponytail: computed indices/other manifest forms require manual review; extend
     * the parser only for a demonstrated form, never execute manifests to discover it.
     * Shared with database relinking to recover exact legacy keys without reverse guessing.
     * @param string $source Module manifest source
     * @param array<string,string|null> $constants Statically parsed owning catalog values
     * @return array<int,array<string,mixed>> Block definitions keyed by manifest index
     * @throws \ParseError For syntactically invalid source
     */
    public static function parseBlocks(string $source, array $constants = []): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($source, TOKEN_PARSE),
            static fn (PhpToken $token): bool => $token->id === T_OPEN_TAG || !$token->isIgnorable()
        ));
        $blocks = [];
        $next = $braces = $alternate = 0;
        for ($i = 0, $count = count($tokens); $i < $count; ++$i) {
            $token = $tokens[$i];
            if (in_array($token->id, [T_IF, T_FOR, T_FOREACH, T_WHILE, T_SWITCH], true)) {
                $parentheses = 0;
                for ($k = $i + 1; $k < $count; ++$k) {
                    if ($tokens[$k]->text === '(') {
                        ++$parentheses;
                    }
                    if ($tokens[$k]->text === ')' && --$parentheses === 0) {
                        if (($tokens[$k + 1]->text ?? '') === ':') {
                            ++$alternate;
                        }
                        break;
                    }
                }
            }
            if (in_array($token->id, [T_ENDIF, T_ENDFOR, T_ENDFOREACH, T_ENDWHILE, T_ENDSWITCH], true)) {
                --$alternate;
            }
            if ($token->text === '{') {
                ++$braces;
            }
            if ($token->text === '}') {
                --$braces;
            }
            if ($token->text !== '$modversion' || ($tokens[$i + 1]->text ?? '') !== '['
                || self::literal($tokens[$i + 2] ?? null) !== 'blocks') {
                continue;
            }
            $previous = $tokens[$i - 1] ?? null;
            if ($braces !== 0 || $alternate !== 0
                || ($previous?->id !== T_OPEN_TAG && !in_array($previous?->text, [';', '}'], true))
                || ($tokens[$i + 3]->text ?? '') !== ']') {
                return [];
            }
            // A top-level empty initialization is safe before any block definitions.
            // Later resets remain manual so discarded definitions are never rewritten.
            if (($tokens[$i + 4]->text ?? '') === '=' && $blocks === []) {
                $j = $i + 5;
                if (($tokens[$j]->id ?? 0) === T_ARRAY) {
                    ++$j;
                    $open = '(';
                    $close = ')';
                } else {
                    $open = '[';
                    $close = ']';
                }
                if (($tokens[$j]->text ?? '') === $open
                    && ($tokens[$j + 1]->text ?? '') === $close
                    && ($tokens[$j + 2]->text ?? '') === ';') {
                    $i = $j + 2;
                    $next = 0;
                    continue;
                }
            }
            if (($tokens[$i + 4]->text ?? '') !== '[') {
                return [];
            }
            $j = $i + 5;
            if (($tokens[$j]->text ?? '') === ']') {
                $index = $next;
            } elseif (($tokens[$j]->id ?? 0) === T_LNUMBER && ctype_digit($tokens[$j]->text)) {
                $index = (int) $tokens[$j++]->text;
            } else {
                return [];
            }
            if (($tokens[$j++]->text ?? '') !== ']' || ($tokens[$j++]->text ?? '') !== '=') {
                return [];
            }
            if (($tokens[$j]->id ?? 0) === T_ARRAY) {
                ++$j;
            }
            $open = $tokens[$j]->text ?? '';
            if (!in_array($open, ['[', '('], true) || isset($blocks[$index])) {
                return [];
            }
            $close = $open === '[' ? ']' : ')';
            $depth = 1;
            $definition = [];
            $expectKey = true;
            for (++$j; $j < $count; ++$j) {
                $part = $tokens[$j];
                if (in_array($part->id, [T_FUNCTION, T_FN], true)) {
                    return [];
                }
                if (in_array($part->text, ['[', '('], true)) {
                    ++$depth;
                }
                if (in_array($part->text, [']', ')'], true)) {
                    --$depth;
                }
                if ($depth === 0) {
                    break;
                }
                if ($depth !== 1) {
                    continue;
                }
                if ($part->text === ',') {
                    $expectKey = true;
                    continue;
                }
                $key = self::literal($part);
                if ($expectKey) {
                    // Unpacking, computed keys and positional entries may override a name.
                    if ($key === null || ($tokens[$j + 1]->text ?? '') !== '=>') {
                        return [];
                    }
                    $expectKey = false;
                }
                if (!in_array($key, ['name', 'file', 'show_func'], true)
                    || ($tokens[$j + 1]->text ?? '') !== '=>') {
                    continue;
                }
                $valueToken = $tokens[$j + 2] ?? null;
                $value = self::literal($valueToken);
                $literal = $value !== null;
                if (!$literal && $valueToken?->id === T_STRING) {
                    if ($key === 'name' && (XoopsLabelResolver::isToken($valueToken->text)
                        || isset($constants[$valueToken->text]))) {
                        $value = $valueToken->text;
                    } elseif ($key !== 'name') {
                        $value = $constants[$valueToken->text] ?? null;
                    }
                }
                if ($value === null || !in_array($tokens[$j + 3]->text ?? '', [',', $close], true)
                    || isset($definition[$key])) {
                    return [];
                }
                $definition[$key] = $value;
                if ($key === 'name') {
                    $legacyKey = preg_match('/^[A-Z][A-Z0-9]*_[A-Z0-9_]+\z/', $value) === 1
                        && isset($constants[$value]);
                    $definition += ['literal' => $literal && !XoopsLabelResolver::isToken($value) && !$legacyKey,
                        'offset' => $valueToken->pos, 'length' => strlen($valueToken->text)];
                }
                $j += 2;
            }
            if (!isset($definition['name'], $definition['file'], $definition['show_func'])
                || ($tokens[$j + 1]->text ?? '') !== ';') {
                return [];
            }
            $blocks[$index] = $definition;
            $next = max($next, $index + 1);
            $i = $j + 1;
        }
        return $blocks;
    }

    private static function literal(?PhpToken $token): ?string
    {
        if ($token?->id !== T_CONSTANT_ENCAPSED_STRING) {
            return null;
        }
        if ($token->text[0] === '"' && str_contains($token->text, '\\')) {
            return null;
        }
        // The existing non-executing catalog parser owns PHP string decoding.
        $entries = (new LegacyDefineParser())->parseString("<?php define('_VALUE', " . $token->text . ');');
        return $entries[0]->value ?? null;
    }

    /** Back up the complete batch first; atomic replacements and guarded rollback. */
    private function writeFiles(array $files): array
    {
        $root = str_replace('\\', '/', (string) realpath($this->rootPath));
        $directory = str_replace('\\', '/', $this->journalDirectory);
        if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
            throw new RuntimeException('Unable to create the source-backup directory.');
        }
        $directory = PathGuard::resolve($directory, '');
        if (str_starts_with(strtolower($directory . '/'), strtolower(rtrim($root, '/') . '/'))) {
            throw new RuntimeException('Source backups must be outside the document root.');
        }
        $lockPath = PathGuard::resolve($directory, 'source-migration.lock');
        if (is_link($lockPath)) {
            throw new RuntimeException('Invalid source lock.');
        }
        $lock = fopen($lockPath, 'c');
        if ($lock === false) {
            throw new RuntimeException('Unable to open the source lock.');
        }
        $id = bin2hex(random_bytes(16));
        $changed = [];
        $backedUp = false;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another source migration is running.');
            }
            $journal = PathGuard::resolve($directory, $id . '.json');
            $data = json_encode(['files' => $files], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
            if (file_put_contents($journal, $data, LOCK_EX) !== strlen($data)) {
                throw new RuntimeException('Unable to save source backups.');
            }
            $backedUp = true;
            foreach ($files as $relative => $change) {
                $path = PathGuard::resolve($this->rootPath, $relative);
                if (file_get_contents($path) !== $change['before']) {
                    throw new RuntimeException('Source changed since preview: ' . $relative);
                }
                $this->replace($path, $change['after'], $directory);
                $changed[$relative] = $change;
            }
        } catch (Throwable $exception) {
            $rollbackFailed = false;
            foreach (array_reverse($changed, true) as $relative => $change) {
                try {
                    $path = PathGuard::resolve($this->rootPath, $relative);
                    if (file_get_contents($path) !== $change['after']) {
                        throw new RuntimeException('Source changed');
                    }
                    $this->replace($path, $change['before'], $directory);
                } catch (Throwable) {
                    $rollbackFailed = true;
                }
            }
            throw new RuntimeException(($rollbackFailed ? 'Manual recovery required. ' : 'Source update stopped. ')
                . $exception->getMessage() . ($backedUp ? ' Backup: ' . $id : ''), 0, $exception);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return ['files' => count($files), 'journal' => $id];
    }

    private function replace(string $path, string $contents, string $directory): void
    {
        $temporary = tempnam($directory, 'block-source-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to stage module source.');
        }
        try {
            if (file_put_contents($temporary, $contents, LOCK_EX) !== strlen($contents)
                || !chmod($temporary, fileperms($path) & 0777) || !rename($temporary, $path)) {
                throw new RuntimeException('Unable to replace module source.');
            }
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($path, true);
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
