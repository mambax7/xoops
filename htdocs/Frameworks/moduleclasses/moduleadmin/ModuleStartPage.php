<?php

/**
 * The start page of a module inside the shared administration of ModuleTools:
 * what needs attention, key numbers, recent activity and health.
 *
 * It uses what the module gives to ModuleAdmin and its own tables, so that a module needs no changes.
 * Nothing is lost: what is not a number stays on the page as the module wrote it.
 *
 * @category  Frameworks
 * @package   ModuleAdmin
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
class ModuleStartPage
{
    private const NUMBERS = 9;

    private const ROWS = 6;

    /** Tables with more entries are only sorted by a column that has an index. */
    private const LARGE = 50000;

    /** Words of records that wait for a decision. Other languages use the color of the line. */
    private const WAITING = '/\b(wait\w*|pending|approv\w* need\w*|need\w* approv\w*|awaiting|unanswered|broken|requests?|reported|to be validated)\b/i';

    /** The same words in records that are done. */
    private const DONE = '/\b(?:processed|answered|closed|approved|no)\b/i';

    /** Columns with the time of an entry, the best first. */
    private const TIMES = ['created', 'created_at', 'date_created', 'datecreated', 'time_create', 'createdat', 'datesub', 'date_sub', 'published', 'submitted', 'submitdate', 'dateadded', 'added', 'date', 'post_time', 'indate', 'time'];

    private const TITLES = ['title', 'name', 'subject', 'question', 'headline'];

    private const AUTHORS = ['uid', 'submitter', 'user_id', 'userid', 'author_id'];

    /** @var array<string, array{label: string, url: string, kind?: string}> pages of the administration */
    private readonly array $pages;

    /** @var array<string, array<string, array{type: string, key: bool}>>|null columns of the tables of the module */
    private ?array $tables = null;

    /**
     * @param array<string, array{label: string, url: string, kind?: string}> $pages
     */
    public function __construct(private readonly XoopsDatabase $db, private readonly XoopsModule $module, array $pages)
    {
        $this->pages = array_filter($pages, static fn(array $page, string $key): bool => !in_array($page['kind'] ?? '', ['home', 'settings', 'tools'], true) && 'about' !== $key, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param list<array{title: string}>              $boxes  of ModuleAdmin
     * @param list<array{label: string, line: string}> $lines  of these boxes, in HTML
     * @param list<string>                             $checks in HTML
     *
     * @return array{attention: list<array{label: string, url: string}>|null, numbers: array<string, int>, activity: list<array<string, mixed>>|null, health: string, rest: string} attention is null when the module says nothing about entries that wait
     */
    public function build(array $boxes, array $lines, array $checks): array
    {
        $attention = null;
        $numbers   = [];
        $rest      = '';
        foreach ($boxes as $box) {
            $own   = array_column(array_filter($lines, static fn(array $line): bool => $line['label'] == $box['title']), 'line');
            $found = self::numbers($own);
            $other = [];
            foreach ($own as $i => $line) {
                if (!isset($found[$i])) {
                    $other[] = $line;
                    continue;
                }
                ['label' => $label, 'number' => $number] = $found[$i];
                if (self::waits($line)) {
                    $attention ??= [];
                    if ($number > 0) {
                        $attention[] = ['label' => $label . ': ' . $number, 'url' => $this->link($line, $label)];
                    }
                }
                if (isset($numbers[$label]) || count($numbers) >= self::NUMBERS) {
                    $other[] = $line;
                    continue;
                }
                $numbers[$label] = $number;
            }
            $other = array_filter($other, static fn(string $line): bool => '' !== self::plain($line) || str_contains($line, '<'));
            if ([] !== $other) {
                $rest .= '<section class="mt-panel"><h2 dir="auto">' . $box['title'] . "</h2>\n" . implode("<br>\n", $other) . "</section>\n";
            }
        }
        $contents = $this->contents();
        if ([] === $numbers) {
            foreach (array_slice($contents, 0, self::NUMBERS, true) as $table => $page) {
                $numbers[$page['label']] = $this->count($table);
            }
            $main = [] === $numbers ? $this->mainTable() : '';
            if ('' !== $main) {
                $numbers[(string) $this->module->getVar('name', 'n')] = $this->count($main);
            }
            // A table that cannot be read has no number. It is not zero.
            $numbers = array_filter($numbers, is_int(...));
        }
        // short paths, with places where a long one may break
        $checks = array_map(static fn(string $line): string => (string) preg_replace_callback('~>[^<]*~', static fn(array $text): string => (string) preg_replace('~(?<=\w)/(?=\w)~', '/<wbr>', str_replace([XOOPS_ROOT_PATH . '/', str_replace('\\', '/', XOOPS_ROOT_PATH) . '/'], '', $text[0])), $line), $checks);
        $health = new ModuleHealth();
        foreach ($checks as $line) {
            $html = self::withoutPicture($line);
            if ('' !== trim(html_entity_decode(strip_tags($html, '<a><button><input><img>'), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\r\n\u{A0}")) {
                $health->addHtml(self::state($line), $html);
            }
        }

        return [
            'attention' => $attention,
            'numbers'   => $numbers,
            'activity'  => $this->activity($contents),
            'health'    => $health->render(),
            'rest'      => $rest,
        ];
    }

    /** ModuleAdmin marks its lines with the pictures 1.png and 0.png, and what stops a module with a class */
    private static function state(string $line): string
    {
        return match (true) {
            str_contains($line, 'health-critical') => ModuleHealth::CRITICAL,
            str_contains($line, '/0.png')          => ModuleHealth::WARNING,
            str_contains($line, '/1.png')          => ModuleHealth::OK,
            default                                => ModuleHealth::INFO,
        };
    }

    /** The icon says it now: without the old picture and without red and green text */
    private static function withoutPicture(string $line): string
    {
        return (string) preg_replace(['~<img\b[^>]*/[01]\.png[^>]*>\s*~', '~(<span)\s+style=([\'"])\s*color\s*:\s*(?:red|green)\b[^\'"]*\2~i'], ['', '$1'], $line);
    }

    /**
     * Lines with exactly one number, and a short name for it.
     *
     * "There are 6 Categories in the database" and "There are 2 Files in the database" have the same words around
     * the name. These words are left out, in every language.
     *
     * @param list<string> $lines HTML
     *
     * @return array<int, array{label: string, number: int}>
     */
    public static function numbers(array $lines): array
    {
        $texts = [];
        foreach ($lines as $i => $line) {
            $text = self::plain($line);
            if (preg_match('~<(?:form|input|button|select|table|img)\b~i', $line) || mb_strlen($text) > 90 || !preg_match('/^\D*?(?<![\p{L}\d.,:\/_-])(\d{1,9})(?![\d.,:\/_%-]*\d|[.,]?\d|\s*(?:[KMG]B?|bytes?|%)\b)\D*$/u', $text, $match, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            [$number, $at] = $match[1];
            $texts[$i]     = [(int) $number, self::words(substr($text, 0, $at)), self::words(substr($text, $at + strlen($number)))];
        }
        $found = [];
        foreach ($texts as $i => [$number, $before, $after]) {
            if ([] !== $before && [] !== $after) {
                $start = $end = 0;
                foreach ($texts as $j => [, $otherBefore, $otherAfter]) {
                    if ($i !== $j && $before === $otherBefore) {
                        $start = count($before);
                        for ($same = 0; $same < min(count($after), count($otherAfter)) - 1 && $after[count($after) - 1 - $same] === $otherAfter[count($otherAfter) - 1 - $same]; ++$same) {
                        }
                        $end = max($end, $same);
                    }
                }
                $before = array_slice($before, $start);
                $after  = array_slice($after, 0, count($after) - $end);
            }
            $label = trim(implode(' ', [...$before, ...$after]), " \t:.;*=-");
            if (substr_count($label, ': ') > 1) { // Descriptions table: name of the table: descriptions
                $label = substr($label, strrpos($label, ': ') + 2);
            }
            $label = (string) preg_replace(['/^there (?:are|is) (?:currently )?/i', '/\s+in (?:the|our|your) database$/i', '/^(?:number|total number) of /i', '/^you have created /i', '/ (?:are|have been) (?=(?:waiting|published|hidden)\b)/i', '/ to be validated$/i'], ['', '', '', '', ' ', ''], $label);
            if (mb_strlen($label) < 2 || mb_strlen($label) > 48) {
                continue;
            }
            $found[$i] = ['label' => mb_strtoupper(mb_substr($label, 0, 1)) . mb_substr($label, 1), 'number' => $number];
        }

        return $found;
    }

    private static function plain(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        return preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** The whole line counts: its label can be shorter, "Files" for "There are 3 Files to be validated". */
    private static function waits(string $line): bool
    {
        $text = self::plain($line);

        return (preg_match(self::WAITING, $text) && !preg_match(self::DONE, $text)) || (bool) preg_match('/color\s*[:=]\s*["\']?\s*(?:red|#f00|#ff0000)\b/i', $line);
    }

    /** The page for a number: the link of the module, or the page with the same name. */
    private function link(string $line, string $label): string
    {
        if (preg_match('~<a\b[^>]*\shref\s*=\s*(["\'])(.*?)\1~is', $line, $match)) {
            $url = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!preg_match('~^\s*(?:[a-z][a-z0-9+.-]*:|//)~i', $url) || str_starts_with($url, XOOPS_URL . '/')) {
                return $url;
            }
        }
        foreach ($this->pages as $page) {
            if (mb_strlen($page['label']) > 3 && false !== mb_stripos($label, $page['label'])) {
                return $page['url'];
            }
        }

        foreach ($this->pages as $page) {
            foreach (self::words($label) as $word) {
                if (strlen($word) > 4 && preg_match(self::WAITING, $word) && false !== stripos($page['url'], rtrim($word, 's'))) {
                    return $page['url'];
                }
            }
        }

        return $this->pages[array_key_first($this->pages) ?? '']['url'] ?? 'index.php';
    }

    /** The table with the name of the module: module, module_modules or users_module. */
    private function mainTable(): string
    {
        $dirname = (string) $this->module->getVar('dirname', 'n');
        foreach (array_keys($this->tables()) as $table) {
            $name = str_starts_with($table, $dirname . '_') ? substr($table, strlen($dirname) + 1) : substr($table, (int) strrpos('_' . $table, '_'));
            if ($table === $dirname || self::stem($name) === self::stem($dirname)) {
                return $table;
            }
        }

        return '';
    }

    /**
     * Tables that have a page of their own in the administration: x_categories belongs to category.php.
     *
     * @return array<string, array{label: string, url: string}>
     */
    private function contents(): array
    {
        $names = [];
        foreach ($this->pages as $key => $page) {
            $file = (string) preg_replace('/^admin[._]/', '', basename((string) parse_url($page['url'], PHP_URL_PATH), '.php'));
            parse_str((string) parse_url($page['url'], PHP_URL_QUERY), $query);
            foreach ([$file, (string) $key, is_string($query['op'] ?? null) ? $query['op'] : ''] as $name) {
                if ('' !== $name) {
                    $names[self::stem($name)] ??= $page;
                }
            }
        }
        $contents = [];
        $labels   = [];
        foreach (array_keys($this->tables()) as $table) {
            $prefix = $this->module->getVar('dirname', 'n') . '_';
            $name   = str_starts_with($table, $prefix) ? substr($table, strlen($prefix)) : $table;
            $page   = $names[self::stem($name)] ?? null;
            if (null === $page && str_contains($name, '_')) {
                $page = $names[self::stem(substr($name, strrpos($name, '_') + 1))] ?? null;
            }
            if (null !== $page && !isset($labels[$page['label']])) {
                $labels[$page['label']] = true;
                $contents[$table]       = $page;
            }
        }

        return $contents;
    }

    private static function stem(string $name): string
    {
        $name = str_replace(['_', '-'], '', strtolower($name));

        return (string) preg_replace(['/ies$/', '/(?<=[xs]|ch|sh)es$/', '/(?<!s)s$/', '/^cat(?:egorie|egory)?$/'], ['y', '', '', 'category'], $name);
    }

    /** @return array<string, array<string, array{type: string, key: bool}>> */
    private function tables(): array
    {
        if (null !== $this->tables) {
            return $this->tables;
        }
        $this->tables = [];
        foreach ((array) $this->module->getInfo('tables') as $table) {
            if (!is_string($table) || !preg_match('/^\w+$/', $table) || isset($this->tables[$table])) {
                continue;
            }
            $result = $this->db->query('SHOW TABLES LIKE ' . $this->db->quote(addcslashes($this->db->prefix($table), '\\_%')));
            if (!$this->db->isResultSet($result) || !$this->db->fetchRow($result)) {
                continue;
            }
            $result = $this->db->query('SHOW COLUMNS FROM `' . $this->db->prefix($table) . '`');
            while ($this->db->isResultSet($result) && $row = $this->db->fetchArray($result)) {
                $this->tables[$table][$row['Field']] = ['type' => strtolower((string) $row['Type']), 'key' => '' !== (string) $row['Key']];
            }
        }

        return $this->tables;
    }

    /** By the estimate of the database, which costs nothing */
    private function isLarge(string $table): bool
    {
        $result = $this->db->query('SHOW TABLE STATUS LIKE ' . $this->db->quote(addcslashes($this->db->prefix($table), '\\_%')));

        return $this->db->isResultSet($result) && (int) ($this->db->fetchArray($result)['Rows'] ?? 0) > self::LARGE;
    }

    private function count(string $table): ?int
    {
        $result = $this->db->query('SELECT COUNT(*) FROM `' . $this->db->prefix($table) . '`');

        return $this->db->isResultSet($result) ? (int) ($this->db->fetchRow($result)[0] ?? 0) : null;
    }

    /**
     * The newest entries of the tables that have a time and a title.
     *
     * @param array<string, array{label: string, url: string}> $contents
     *
     * @return list<array<string, mixed>>|null null without such an entry
     */
    private function activity(array $contents): ?array
    {
        $rows = null;
        foreach ($contents as $table => $page) {
            $columns = $this->tables()[$table];
            $time    = self::column($columns, self::TIMES, '/^(?:int|bigint|datetime|timestamp)\b/');
            $title   = self::column($columns, self::TITLES, '/^(?:var)?char|^(?:tiny|medium)?text/');
            if ('' === $time || '' === $title || (!$columns[$time]['key'] && $this->isLarge($table))) {
                continue;
            }
            $rows ??= [];
            $author = self::column($columns, self::AUTHORS, '/int\b/');
            $isInt  = str_contains(explode('(', $columns[$time]['type'])[0], 'int');
            $result = $this->db->query(
                sprintf('SELECT %s AS title, %s AS time%s FROM `%s` WHERE %s ORDER BY `%s` DESC', "`$title`", $isInt ? "`$time`" : "UNIX_TIMESTAMP(`$time`)", '' === $author ? '' : ", `$author` AS uid", $this->db->prefix($table), self::notInFuture($time, $isInt), $time),
                self::ROWS
            );
            while ($this->db->isResultSet($result) && $row = $this->db->fetchArray($result)) {
                $text = mb_strimwidth(self::plain((string) $row['title']), 0, 80, '…');
                $moment = self::moment((int) $row['time']);
                if ($moment < 315532800 || '' === $text) { // before 1980: not a time
                    continue;
                }
                $rows[] = [
                    'label'     => $text,
                    'url'       => $page['url'],
                    'status'    => $page['label'],
                    'tone'      => 'neutral',
                    'uid'       => (int) ($row['uid'] ?? 0),
                    'timestamp' => $moment,
                    'date'      => (string) formatTimestamp($moment, 's'),
                ];
            }
        }
        if (!$rows) {
            return null;
        }
        usort($rows, static fn(array $a, array $b): int => $b['timestamp'] <=> $a['timestamp']);

        return array_map(static function (array $row): array {
            $row['author'] = $row['uid'] > 0 ? self::plain((string) XoopsUser::getUnameFromId($row['uid'])) : '';
            unset($row['uid']);

            return $row;
        }, array_slice($rows, 0, self::ROWS));
    }

    /** A number is a timestamp or a day such as 20261230, see moment(). Both have their own "today". */
    private static function notInFuture(string $column, bool $isInt): string
    {
        return $isInt
            ? sprintf('(`%1$s` <= %2$s OR `%1$s` BETWEEN 29991232 AND %3$d)', $column, date('Ymd'), time())
            : "`$column` <= NOW()";
    }

    /** Some modules store a day as a number: 20261230. Everything else is a timestamp already. */
    public static function moment(int $value): int
    {
        [$year, $month, $day] = [intdiv($value, 10000), intdiv($value, 100) % 100, $value % 100];

        return $year >= 1980 && $year <= 2999 && checkdate($month, $day, $year) ? (int) mktime(12, 0, 0, $month, $day, $year) : $value;
    }

    /**
     * The column with one of these names, also with a prefix as in cat_created.
     *
     * @param array<string, array{type: string, key: bool}> $columns
     * @param list<string>                                  $names
     */
    private static function column(array $columns, array $names, string $type): string
    {
        $fitting = array_filter($columns, static fn(array $column): bool => (bool) preg_match($type, $column['type']));
        foreach ($names as $name) {
            foreach (array_keys($fitting) as $column) {
                if (strtolower($column) === $name) {
                    return $column;
                }
            }
            foreach (array_keys($fitting) as $column) {
                if (preg_match('/^[a-z0-9]{1,14}_' . $name . '$/i', $column) && !preg_match('/birth|start|end|expir|cache|due|prep|cook|modif|update/i', $column)) {
                    return $column;
                }
            }
        }

        return '';
    }
}
