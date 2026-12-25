<?php

/**
 * What the start page of the admin theme Modern shows.
 *
 * Only modules that the current user may administer are asked.
 *
 * @copyright   (c) 2000-2026 XOOPS Project (www.xoops.org)
 * @license     GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
class ModernDashboard
{
    private const WEEKS = 12;

    /**
     * Content of known modules: table, column with the time of creation (or ''), language constant, page for a new record.
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3?: string}>
     */
    private const CONTENT = [
        'alumni'        => ['alumni_profiles', 'created', '_MODERN_PROFILES'],
        'coursereview'  => ['coursereview_offerings', '', '_MODERN_COURSES'],
        'jobs'          => ['jobs_jobs', 'created', '_MODERN_JOBS'],
        'newbb'         => ['newbb_posts', 'post_time', '_MODERN_POSTS'],
        'oledrion'      => ['oledrion_products', 'product_submitted', '_MODERN_PRODUCTS'],
        'publisher'     => ['publisher_items', 'datesub', '_MODERN_ARTICLES', 'admin/item.php?op=mod'],
        'quotes'        => ['quotes_quote', 'created', '_MODERN_QUOTES'],
        'wfdownloads'   => ['wfdownloads_downloads', 'published', '_MODERN_DOWNLOADS'],
        'wgevents'      => ['wgevents_event', 'datecreated', '_MODERN_EVENTS', 'admin/event.php?op=new'],
        'wggallery'     => ['wggallery_images', 'img_date', '_MODERN_IMAGES', 'upload.php'],
        'wgteams'       => ['wgteams_members', '', '_MODERN_MEMBERS'],
        'xnewsletter'   => ['xnewsletter_letter', 'letter_created', '_MODERN_LETTERS', 'admin/letter.php?op=new_letter'],
        'xoopsfaq'      => ['xoopsfaq_contents', '', '_MODERN_ANSWERS'],
        'xoopspartners' => ['partners', '', '_MODERN_PARTNERS'],
        'xoopspoll'     => ['xoopspoll_desc', 'start_time', '_MODERN_POLLS'],
        'xoopstube'     => ['xoopstube_videos', 'published', '_MODERN_VIDEOS'],
    ];

    /** Records that wait for a decision: table, condition, page. */
    private const WAITING = [
        'newbb'     => ['newbb_posts', 'approved = 0', 'admin/index.php'],
        'publisher' => ['publisher_items', 'status = 1', 'admin/item.php'],
    ];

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
        foreach (self::WAITING as $dirname => [$table, $condition, $page]) {
            $count = isset($this->modules[$dirname]) ? $this->count($this->table($table), $condition) : 0;
            if ($count) {
                $items[] = $this->item('review', sprintf(_MODERN_WAITING, $this->name($dirname), $count), "/modules/$dirname/$page", _MODERN_REVIEW);
            }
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
     * New content of the last weeks, the current one last.
     *
     * @return array{max: int, total: int, weeks: list<array{label: string, count: int, height: int}>}
     */
    public function weeks(): array
    {
        $monday = strtotime('monday this week');
        $start  = strtotime('-' . (self::WEEKS - 1) . ' weeks', $monday);
        // Calendar weeks: a week with a change of the clock is an hour longer or shorter.
        $starts = array_map(static fn(int $week): int => (int) strtotime("+$week weeks", $start), range(0, self::WEEKS - 1));
        $counts = array_fill(0, self::WEEKS, 0);
        foreach (self::CONTENT as $dirname => [$table, $column]) {
            if ('' === $column || !isset($this->modules[$dirname])) {
                continue;
            }
            $result = $this->db->query(sprintf(
                'SELECT INTERVAL(%1$s, %5$s) - 1 AS week, COUNT(*) AS records FROM %3$s WHERE %1$s BETWEEN %2$d AND %4$d GROUP BY week',
                "`$column`",
                $start,
                $this->db->prefix($this->table($table)),
                time(),
                implode(', ', $starts)
            ));
            while ($this->db->isResultSet($result) && $row = $this->db->fetchArray($result)) {
                $counts[(int) $row['week']] += (int) $row['records'];
            }
        }
        $max   = max(1, ...$counts);
        $weeks = [];
        foreach ($counts as $week => $count) {
            $weeks[] = [
                'label'  => date('M j', $starts[$week]),
                'count'  => $count,
                'height' => (int) round(100 * $count / $max),
            ];
        }

        return ['max' => $max, 'total' => array_sum($counts), 'weeks' => $weeks];
    }

    /**
     * @return array<string, string> dirname => for example "16 articles"
     */
    public function counts(): array
    {
        $counts = [];
        foreach (self::CONTENT as $dirname => [$table, , $label]) {
            if (isset($this->modules[$dirname])) {
                $counts[$dirname] = sprintf(constant($label), $this->count($this->table($table)));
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
            if (isset($content[3], $this->modules[$dirname])) {
                $links[] = [
                    'title' => constant($content[2] . '_NEW'),
                    'link'  => XOOPS_URL . "/modules/$dirname/" . $content[3],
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

    /** NewBB before version 5 has its posts in bb_posts. */
    private function table(string $name): string
    {
        if ('newbb_posts' !== $name) {
            return $name;
        }
        static $posts = null;

        return $posts ??= (new \Xmf\Database\Tables())->useTable('newbb_posts') ? 'newbb_posts' : 'bb_posts';
    }

    /** The parameters come from the lists above, never from a request. */
    private function count(string $table, string $condition = '1 = 1'): int
    {
        $result = $this->db->query('SELECT COUNT(*) FROM ' . $this->db->prefix($table) . ' WHERE ' . $condition);
        $row    = $this->db->isResultSet($result) ? $this->db->fetchRow($result) : false;

        return $row ? (int) $row[0] : 0;
    }

    private function isAllowed(int $category): bool
    {
        require_once XOOPS_ROOT_PATH . '/modules/system/constants.php';
        $groups = $GLOBALS['xoopsUser']->getGroups();

        return in_array(XOOPS_GROUP_ADMIN, $groups, false)
            || xoops_getHandler('groupperm')->checkRight('system_admin', $category, $groups);
    }
}
