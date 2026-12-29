<?php

/**
 * What the start page of the admin theme Modern shows.
 *
 * Only modules that the current user may administer are asked.
 *
 * @category    Theme
 * @package     Modern Theme
 * @author      XOOPS Development Team
 * @copyright   (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license     GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link        https://xoops.org
 */
class ModernDashboard
{
    private const WEEKS = 12;

    private const CARDS = 4;

    /**
     * Content of known modules. Only what visitors can see is counted: "where", and a date that has been reached.
     *
     * @var array<string, array{table: string, label: string, where?: string, date?: string, card?: string, new?: string}>
     */
    private const CONTENT = [
        'publisher'     => ['table' => 'publisher_items', 'label' => '_MODERN_ARTICLES', 'where' => 'status = 2', 'date' => 'datesub', 'card' => '_MODERN_CARD_ARTICLES', 'new' => 'admin/item.php?op=mod'],
        'newbb'         => ['table' => 'newbb_posts', 'label' => '_MODERN_POSTS', 'where' => 'approved = 1', 'date' => 'post_time', 'card' => '_MODERN_CARD_POSTS'],
        'alumni'        => ['table' => 'alumni_profiles', 'label' => '_MODERN_PROFILES', 'where' => "status = 'active'", 'date' => 'created', 'card' => '_MODERN_CARD_PROFILES'],
        'coursereview'  => ['table' => 'coursereview_offerings', 'label' => '_MODERN_COURSES'],
        'jobs'          => ['table' => 'jobs_jobs', 'label' => '_MODERN_JOBS', 'where' => "status = 'active'", 'date' => 'created', 'card' => '_MODERN_CARD_JOBS'],
        'oledrion'      => ['table' => 'oledrion_products', 'label' => '_MODERN_PRODUCTS', 'where' => 'product_online = 1', 'date' => 'product_submitted', 'card' => '_MODERN_CARD_PRODUCTS'],
        'quotes'        => ['table' => 'quotes_quote', 'label' => '_MODERN_QUOTES', 'where' => 'online = 1', 'date' => 'created', 'card' => '_MODERN_CARD_QUOTES'],
        'wfdownloads'   => ['table' => 'wfdownloads_downloads', 'label' => '_MODERN_DOWNLOADS', 'where' => 'status > 0 AND offline = 0 AND published > 0', 'date' => 'published', 'card' => '_MODERN_CARD_FILES'],
        'wgevents'      => ['table' => 'wgevents_event', 'label' => '_MODERN_EVENTS', 'where' => 'status IN (3, 4, 5)', 'date' => 'datecreated', 'card' => '_MODERN_CARD_EVENTS', 'new' => 'admin/event.php?op=new'],
        'wggallery'     => ['table' => 'wggallery_images', 'label' => '_MODERN_IMAGES', 'where' => 'img_state = 1', 'date' => 'img_date', 'card' => '_MODERN_CARD_IMAGES', 'new' => 'upload.php'],
        'wgteams'       => ['table' => 'wgteams_members', 'label' => '_MODERN_MEMBERS'],
        'xnewsletter'   => ['table' => 'xnewsletter_letter', 'label' => '_MODERN_LETTERS', 'where' => 'letter_sent > 0', 'date' => 'letter_sent', 'card' => '_MODERN_CARD_LETTERS', 'new' => 'admin/letter.php?op=new_letter'],
        'xoopsfaq'      => ['table' => 'xoopsfaq_contents', 'label' => '_MODERN_ANSWERS', 'where' => 'contents_active = 1'],
        'xoopspartners' => ['table' => 'partners', 'label' => '_MODERN_PARTNERS', 'where' => 'status = 1'],
        'xoopspoll'     => ['table' => 'xoopspoll_desc', 'label' => '_MODERN_POLLS', 'date' => 'start_time', 'card' => '_MODERN_CARD_POLLS'],
        'xoopstube'     => ['table' => 'xoopstube_videos', 'label' => '_MODERN_VIDEOS', 'where' => 'status > 0 AND offline = 0 AND published > 0', 'date' => 'published', 'card' => '_MODERN_CARD_VIDEOS'],
    ];

    /** The members of the site have a card like the content of a module. */
    private const USERS = ['table' => 'users', 'label' => '_MODERN_MEMBERS', 'where' => 'level > 0', 'date' => 'user_regdate', 'card' => '_MODERN_CARD_MEMBERS'];

    /** Records that wait for a decision: table, condition, page, text, button. */
    private const WAITING = [
        'alumni'    => ['alumni_profiles', "status = 'pending'", 'admin/profiles.php', '_MODERN_WAITING', '_MODERN_REVIEW'],
        'contact'   => ['contact', 'contact_reply = 0', 'admin/main.php', '_MODERN_WAITING_ANSWER', '_MODERN_ANSWER'],
        'newbb'     => ['newbb_posts', 'approved = 0', 'admin/index.php', '_MODERN_WAITING', '_MODERN_REVIEW'],
        'publisher' => ['publisher_items', 'status = 1', 'admin/item.php', '_MODERN_WAITING', '_MODERN_REVIEW'],
    ];

    /** Entries in the list of what is read most. */
    private const POPULAR = 6;

    /** Seconds that the menu keeps a counter. The start page and the module itself always count again. */
    private const KEEP_WAITING = 300;

    /** @var array<string, array{total: int, recent: int}|null> */
    private array $stats = [];

    /** @var array<string, int>|null */
    private ?array $waiting = null;

    /** @var array<string, true>|null names of the tables of this site, without the prefix */
    private ?array $tables = null;

    /** @var array<string, XoopsModule> */
    private array $modules = [];

    /**
     * @param list<XoopsModule> $modules
     */
    public function __construct(private readonly XoopsDatabase $db, array $modules)
    {
        foreach ($modules as $module) {
            $this->modules[$module->getVar('dirname', 'n')] = $module;
        }
    }

    /**
     * @return list<array{kind: string, text: string, link: string, action: string}>
     */
    public function attention(): array
    {
        $items = [];
        foreach (array_filter(array_intersect_key($this->waiting('', true), self::WAITING)) as $dirname => $count) {
            [, , $page, $text, $action] = self::WAITING[$dirname];
            $items[] = $this->item('review', sprintf(constant($text), $this->name($dirname), $count), "/modules/$dirname/$page", constant($action));
        }
        $comments = $this->isAllowed(XOOPS_SYSTEM_COMMENT) ? $this->count('xoopscomments', 'com_status = 1') : 0;
        if ($comments) {
            $items[] = $this->item('review', sprintf(_MODERN_WAITING, _MODERN_COMMENTS, $comments), '/modules/system/admin.php?fct=comments&status=1', _MODERN_REVIEW);
        }

        if (!$this->isAllowed(XOOPS_SYSTEM_MODULE)) {
            return $items;
        }
        require_once XOOPS_ROOT_PATH . '/modules/system/class/ModuleReleases.php';
        foreach ($this->modules as $dirname => $module) {
            $files = (string) $module->getInfo('version');
            if ('' !== $files && $module->versionCompare($this->plain((string) $module->getVar('version', 'n')), $this->plain($files), '<')) {
                $items[] = $this->item('update', sprintf(_MODERN_FINISH_UPDATE, $this->name($dirname), $files), '/modules/system/admin.php?fct=modulesadmin&op=update&module=' . $dirname, _MODERN_UPDATE);
                continue;
            }
            $release = SystemModuleReleases::forModule($module);
            if (!empty($release['newer'])) {
                $items[] = ['kind' => 'update', 'text' => sprintf(_MODERN_NEW_RELEASE, $this->name($dirname), $release['tag']), 'link' => $release['url'], 'action' => _MODERN_LOOK];
            }
        }

        return $items;
    }

    /**
     * What waits in modules that report it with their widget. Modules that the theme counts itself are left out.
     *
     * @param array<string, array<string, mixed>> $widgets by dirname
     *
     * @return list<array{kind: string, text: string, link: string, action: string}>
     */
    public function attentionOfWidgets(array $widgets): array
    {
        $items = [];
        foreach ($this->entries(array_diff_key($widgets, self::WAITING), 'attention') as $entry) {
            $items[] = [
                'kind'   => 'review',
                'text'   => sprintf('%s: %s (%d)', $entry['where'], $entry['title'], $entry['count']),
                'link'   => $entry['link'],
                'action' => _MODERN_REVIEW,
            ];
        }

        return $items;
    }

    /**
     * Members wait for an answer, updates can wait for the administrator.
     *
     * @param list<array{kind: string, text: string, link: string, action: string}> $items
     *
     * @return list<array{kind: string, text: string, link: string, action: string}>
     */
    public static function peopleFirst(array $items): array
    {
        usort($items, static fn(array $a, array $b): int => ('review' === $b['kind']) <=> ('review' === $a['kind']));

        return $items;
    }

    /**
     * What visitors read most, from the widgets of all modules.
     *
     * @param array<string, array<string, mixed>> $widgets by dirname
     *
     * @return list<array{title: string, link: string, where: string, count: int}>
     */
    public function popular(array $widgets): array
    {
        $entries = $this->entries($widgets, 'popular');
        usort($entries, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);

        return array_slice($entries, 0, self::POPULAR);
    }

    /**
     * @param array<string, array<string, mixed>> $widgets
     *
     * @return list<array{title: string, link: string, where: string, count: int}> only complete entries with an address of this site
     */
    private function entries(array $widgets, string $key): array
    {
        $entries = [];
        foreach ($widgets as $dirname => $widget) {
            if (!isset($this->modules[$dirname]) || !is_array($widget[$key] ?? null)) {
                continue;
            }
            foreach ($widget[$key] as $entry) {
                if (!is_array($entry) || !is_scalar($entry['title'] ?? null) || !is_scalar($entry['url'] ?? null)) {
                    continue;
                }
                $title = trim(html_entity_decode((string) $entry['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $count = is_numeric($entry['count'] ?? null) ? (int) $entry['count'] : 0;
                if ('' !== $title && $count > 0 && str_starts_with((string) $entry['url'], XOOPS_URL . '/')) {
                    $entries[] = ['title' => $title, 'link' => (string) $entry['url'], 'where' => $this->name((string) $dirname), 'count' => $count];
                }
            }
        }

        return $entries;
    }

    /**
     * How many records wait in the modules of this administrator. The menu shows it on every page.
     *
     * @param string        $current dirname of the module that is open: there the number must be right at once
     * @param bool          $all     count everything again
     * @param \Closure|null $widgets gives the widgets of a list of modules; they report what waits in modules that the theme does not know
     *
     * @return array<string, int> dirname => number
     */
    public function waiting(string $current = '', bool $all = false, ?\Closure $widgets = null): array
    {
        if (null !== $this->waiting) {
            return $this->waiting;
        }
        xoops_load('XoopsCache');
        $kept          = XoopsCache::read('modern_waiting');
        $kept          = is_array($kept) ? $kept : [];
        $counts        = $kept;
        $this->waiting = [];
        foreach (self::WAITING as $dirname => [$table, $condition]) {
            if (!isset($this->modules[$dirname])) {
                continue;
            }
            // Every count has its own time, because writing the list again keeps the older ones longer.
            $old = (int) ($counts[$dirname]['time'] ?? 0) <= time() - self::KEEP_WAITING;
            if ($all || $old || $dirname === $current) {
                $count = $this->count($this->table($table), $condition);
                if (null === $count) {
                    unset($counts[$dirname]); // the database did not answer: nothing is shown and nothing is kept
                    continue;
                }
                $counts[$dirname] = ['count' => $count, 'time' => time()];
            }
            $this->waiting[$dirname] = (int) $counts[$dirname]['count']; // the cache returns text
        }
        $ask = [];
        foreach (null === $widgets ? [] : array_diff_key($this->modules, self::WAITING) as $dirname => $module) {
            if (!is_file(XOOPS_ROOT_PATH . "/modules/$dirname/class/ModernThemeWidget.php")) {
                continue;
            }
            if ($all || $dirname === $current || (int) ($counts[$dirname]['time'] ?? 0) <= time() - self::KEEP_WAITING) {
                $ask[] = (string) $dirname;
            } else {
                $this->waiting[$dirname] = (int) $counts[$dirname]['count'];
            }
        }
        $answers = [] === $ask ? [] : $widgets($ask);
        foreach ($ask as $dirname) {
            // A widget that fails is asked again after the same time, not on every page.
            $count = array_sum(array_column($this->entries(array_intersect_key($answers, [$dirname => true]), 'attention'), 'count'));

            $counts[$dirname]        = ['count' => $count, 'time' => time()];
            $this->waiting[$dirname] = $count;
        }
        if ($counts !== $kept) {
            XoopsCache::write('modern_waiting', $counts, self::KEEP_WAITING);
        }

        return $this->waiting;
    }

    /**
     * The cards with numbers: articles, posts and members first, then the modules with the most content.
     *
     * @return list<array{title: string, icon: string, link: string, total: int, recent: int, weeks: list<int>}>
     */
    public function cards(): array
    {
        $rest = [];
        foreach (self::CONTENT as $dirname => $content) {
            $total = isset($content['card'], $this->modules[$dirname]) ? ($this->stats($dirname)['total'] ?? 0) : 0;
            if ($total > 0) {
                $rest[$dirname] = $total;
            }
        }
        arsort($rest);
        $first = array_filter(['publisher', 'newbb', 'users'], fn(string $name): bool => isset($rest[$name]) || ('users' === $name && $this->isAllowed(XOOPS_SYSTEM_USER) && null !== $this->stats($name)));
        $names = array_slice(array_unique([...$first, ...array_keys($rest)]), 0, self::CARDS);

        return array_map(fn(string $name): array => [
            'title' => constant($this->content($name)['card']),
            'icon'  => 'users' === $name ? 'users' : ModernIcons::forModule($name),
            'link'  => XOOPS_URL . ('users' === $name ? '/modules/system/admin.php?fct=users' : "/modules/$name/" . ($this->modules[$name]->getInfo('adminindex') ?: 'index.php')),
            'weeks' => $this->weeks($name),
        ] + $this->stats($name), $names);
    }

    /** @return array{table: string, label: string, where?: string, date?: string, card?: string, new?: string} */
    private function content(string $name): array
    {
        return 'users' === $name ? self::USERS : self::CONTENT[$name];
    }

    /** What visitors can see, as a condition for the database. */
    private function visible(string $name): string
    {
        $content    = $this->content($name);
        $conditions = isset($content['where']) ? [$content['where']] : [];
        if (isset($content['date'])) {
            $conditions[] = "`{$content['date']}` <= " . time();
        }

        return $conditions ? implode(' AND ', $conditions) : '1 = 1';
    }

    /** @return array{total: int, recent: int}|null visible records, and those of the last 30 days; null when the number is not known */
    private function stats(string $name): ?array
    {
        if (!array_key_exists($name, $this->stats)) {
            $content = $this->content($name);
            if ('' === $this->table($content['table'])) {
                return $this->stats[$name] = null;
            }
            $recent  = isset($content['date']) ? sprintf('SUM(`%s` > %d)', $content['date'], time() - 30 * 86400) : '0';
            $result  = $this->db->query("SELECT COUNT(*), $recent FROM " . $this->db->prefix($this->table($content['table'])) . ' WHERE ' . $this->visible($name));
            $row     = $this->db->isResultSet($result) ? $this->db->fetchRow($result) : false;

            $this->stats[$name] = $row ? ['total' => (int) $row[0], 'recent' => (int) $row[1]] : null;
        }

        return $this->stats[$name];
    }

    /**
     * New records in each of the last weeks, the current one last.
     *
     * @return list<int> heights of the bars, 0 to 100
     */
    private function weeks(string $name): array
    {
        $content = $this->content($name);
        // Calendar weeks: a week with a change of the clock is an hour longer or shorter.
        $start  = strtotime('-' . (self::WEEKS - 1) . ' weeks', strtotime('monday this week'));
        $starts = array_map(static fn(int $week): int => (int) strtotime("+$week weeks", $start), range(0, self::WEEKS - 1));
        $counts = array_fill(0, self::WEEKS, 0);
        $result = $this->db->query(sprintf(
            'SELECT INTERVAL(`%1$s`, %2$s) - 1 AS week, COUNT(*) AS records FROM %3$s WHERE `%1$s` >= %4$d AND %5$s GROUP BY week',
            $content['date'],
            implode(', ', $starts),
            $this->db->prefix($this->table($content['table'])),
            $start,
            $this->visible($name)
        ));
        while ($this->db->isResultSet($result) && $row = $this->db->fetchArray($result)) {
            $counts[(int) $row['week']] = (int) $row['records'];
        }
        $max = max(1, ...$counts);

        return array_map(static fn(int $count): int => (int) round(100 * $count / $max), $counts);
    }

    /**
     * @return array<string, string> dirname => for example "16 articles"
     */
    public function counts(): array
    {
        $counts = [];
        foreach (self::CONTENT as $dirname => $content) {
            $stats = isset($this->modules[$dirname]) ? $this->stats($dirname) : null;
            if (null !== $stats) {
                $counts[$dirname] = sprintf(constant($content['label']), $stats['total']);
            }
        }

        return $counts;
    }

    /**
     * @return list<array{title: string, link: string}>
     */
    public function createLinks(): array
    {
        $links = [];
        foreach (self::CONTENT as $dirname => $content) {
            if (isset($content['new'], $this->modules[$dirname])) {
                $links[] = [
                    'title' => constant($content['label'] . '_NEW'),
                    'link'  => XOOPS_URL . "/modules/$dirname/" . $content['new'],
                ];
            }
        }
        if ($this->isAllowed(XOOPS_SYSTEM_USER)) {
            $links[] = ['title' => _MODERN_USER_NEW, 'link' => XOOPS_URL . '/modules/system/admin.php?fct=users&op=users_add'];
        }

        return $links;
    }

    /**
     * @return array{kind: string, text: string, link: string, action: string}
     */
    private function item(string $kind, string $text, string $path, string $action): array
    {
        return ['kind' => $kind, 'text' => $text, 'link' => XOOPS_URL . $path, 'action' => $action];
    }

    private function name(string $dirname): string
    {
        return $this->modules[$dirname]->getVar('name', 'n');
    }

    private function plain(string $version): string
    {
        return strtolower((string) preg_replace('/[\s_-]?(stable|final)$/i', '', trim($version)));
    }

    /**
     * NewBB before version 5 has its posts in bb_posts. Another module with a known dirname can have other tables.
     *
     * @param string $name name in the lists above, without the prefix
     *
     * @return string an empty string when the site has no such table
     */
    public function table(string $name): string
    {
        if (null === $this->tables) {
            $prefix = $this->db->prefix() . '_';
            $result = $this->db->query('SHOW TABLES LIKE ' . $this->db->quote(addcslashes($prefix, '\\_%') . '%'));
            if (!$this->db->isResultSet($result)) {
                return '';
            }
            $this->tables = [];
            while ($row = $this->db->fetchRow($result)) {
                $this->tables[substr((string) $row[0], strlen($prefix))] = true;
            }
        }
        foreach ('newbb_posts' === $name ? [$name, 'bb_posts'] : [$name] as $table) {
            if (isset($this->tables[$table])) {
                return $table;
            }
        }

        return '';
    }

    /** The parameters come from the lists above, never from a request. Null when the query fails. */
    private function count(string $table, string $condition = '1 = 1'): ?int
    {
        if ('' === $table) {
            return null === $this->tables ? null : 0; // no answer, or no such table
        }
        $result = $this->db->query('SELECT COUNT(*) FROM ' . $this->db->prefix($table) . ' WHERE ' . $condition);
        $row    = $this->db->isResultSet($result) ? $this->db->fetchRow($result) : false;

        return $row ? (int) $row[0] : null;
    }

    /**
     * What the section "System Information" shows. Checks and details are in the Support Snapshot.
     *
     * @param string $server version that the database reports
     * @param string $smarty version of Smarty
     *
     * @return list<array{title: string, icon: string, facts: array<string, string>}>
     */
    public static function systemInformation(string $server, string $smarty): array
    {
        // MariaDB reports for example 10.6.22-MariaDB, or 5.5.5-10.6.22-MariaDB-log
        $database = preg_match('/([\d.]+)-MariaDB/i', $server, $found) ? ['MariaDB' => $found[1]] : ['MySQL' => $server];
        $limits   = [
            _MODERN_MEMORY_LIMIT       => (string) ini_get('memory_limit'),
            _MODERN_UPLOAD_MAX_SIZE    => (string) ini_get('upload_max_filesize'),
            _MODERN_POST_MAX_SIZE      => (string) ini_get('post_max_size'),
            _MODERN_MAX_EXECUTION_TIME => ini_get('max_execution_time') . ' s',
        ];

        return [
            ['title' => _MODERN_CORE_AND_SERVER, 'icon' => 'info', 'facts' => [
                'XOOPS'                  => (string) preg_replace('/^XOOPS\s+/i', '', XOOPS_VERSION),
                'PHP'                    => PHP_VERSION . ' (' . PHP_SAPI . ')',
            ] + $database + [
                'Smarty'                 => $smarty,
                _MODERN_OPERATING_SYSTEM => 'Darwin' === PHP_OS_FAMILY ? 'macOS' : PHP_OS_FAMILY,
            ]],
            ['title' => _MODERN_PHP_LIMITS, 'icon' => 'sliders', 'facts' => $limits],
        ];
    }

    /**
     * May this administrator open the section of the System module?
     *
     * @param int $category one of the constants XOOPS_SYSTEM_...
     *
     * @return bool
     */
    public function isAllowed(int $category): bool
    {
        require_once XOOPS_ROOT_PATH . '/modules/system/constants.php';
        $groups = $GLOBALS['xoopsUser']->getGroups();

        return in_array(XOOPS_GROUP_ADMIN, $groups, false)
            || xoops_getHandler('groupperm')->checkRight('system_admin', $category, $groups);
    }
}
