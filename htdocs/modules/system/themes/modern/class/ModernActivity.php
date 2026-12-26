<?php

/**
 * What happened on the site lately, and which events come next, for the start page of Modern.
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
class ModernActivity
{
    private const ROWS = 6;

    private const EVENTS = 4;

    /** So many of the newest pictures are looked at: a large gallery must not slow the page down. */
    private const PICTURES = 5000;

    /**
     * Modules with events: query for the coming ones, public page of one event.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const EVENT_SOURCES = [
        'wgevents' => ['SELECT id, name AS title, datefrom AS start, allday FROM %s WHERE status IN (3, 4, 5) AND datefrom > %d ORDER BY datefrom', 'event.php?op=show&id='],
        'extcal'   => ['SELECT event_id AS id, event_title AS title, event_start AS start, 0 AS allday FROM %s WHERE event_approved = 1 AND event_start > %d ORDER BY event_start', 'event.php?event='],
    ];

    private const EVENT_TABLES = ['wgevents' => 'wgevents_event', 'extcal' => 'extcal_event'];

    /** @var array<string, XoopsModule> */
    private array $modules = [];

    /**
     * @param XoopsDatabase        $db
     * @param ModernDashboard      $dashboard knows the tables and the rights
     * @param list<XoopsModule>    $modules   that this user may administer
     * @param array<string, array> $widgets   what the modules deliver with ModernThemeWidget
     */
    public function __construct(private readonly XoopsDatabase $db, private readonly ModernDashboard $dashboard, array $modules, private readonly array $widgets)
    {
        foreach ($modules as $module) {
            $this->modules[$module->getVar('dirname', 'n')] = $module;
        }
    }

    /**
     * The newest first.
     *
     * @return list<array{icon: string, html: string, where: string, time: string, date: string}> time in UTC, date in the format of the site
     */
    public function recent(): array
    {
        $rows = [...$this->posts(), ...$this->articles(), ...$this->pictures(), ...$this->messages(), ...$this->comments(), ...$this->members(), ...$this->fromWidgets()];
        $rows = array_filter($rows, static fn(array $row): bool => $row['time'] > 0 && $row['time'] <= time());
        usort($rows, static fn(array $a, array $b): int => $b['time'] <=> $a['time']);
        $rows  = array_slice($rows, 0, self::ROWS);
        $names = $this->names(array_column($rows, 'uid'));

        return array_map(static fn(array $row): array => [
            'icon'  => $row['icon'],
            'html'  => self::sentence($row['text'], '' !== $row['name'] ? $row['name'] : ($names[$row['uid']] ?? (string) ($GLOBALS['xoopsConfig']['anonymous'] ?? '')), $row['title'], $row['link'], $row['number'] ?? 1),
            'where' => $row['where'],
            'time'  => gmdate('Y-m-d\TH:i:s\Z', $row['time']),
            'date'  => (string) formatTimestamp($row['time'], 's'),
        ], $rows);
    }

    /**
     * The next ones of all modules with events.
     *
     * @return array{all: string, events: list<array{title: string, link: string, start: string, date: string, allday: bool}>}|null null without a module for events
     */
    public function events(): ?array
    {
        $all  = null;
        $rows = [];
        foreach (self::EVENT_SOURCES as $dirname => [$sql, $page]) {
            if (!$this->has($dirname, self::EVENT_TABLES[$dirname])) {
                continue;
            }
            $base = XOOPS_URL . "/modules/$dirname/";
            $all ??= $base . 'index.php';
            foreach ($this->rows(sprintf($sql, $this->db->prefix(self::EVENT_TABLES[$dirname]), time()), self::EVENTS) as $row) {
                $rows[] = ['link' => $base . $page . (int) $row['id']] + $row;
            }
        }
        if (null === $all) {
            return null;
        }
        usort($rows, static fn(array $a, array $b): int => (int) $a['start'] <=> (int) $b['start']);

        return ['all' => $all, 'events' => array_map(static fn(array $row): array => [
            'title'  => (string) $row['title'],
            'link'   => $row['link'],
            'start'  => date('Y-m-d\TH:i', (int) xoops_getUserTimestamp((int) $row['start'])),
            'date'   => (string) formatTimestamp((int) $row['start'], 's'),
            'allday' => (bool) $row['allday'],
        ], array_slice($rows, 0, self::EVENTS))];
    }

    /**
     * One row in HTML. Names and titles come from members, so they are escaped here.
     *
     * @param string $text   text of the language file with %1$s for the name, %2$s for the title and %3$d for the number
     * @param string $name   of the member or guest
     * @param string $title  of the entry
     * @param string $link   of the title, or of the name when the text has no title; may be empty
     * @param int    $number of the entries in this row
     *
     * @return string HTML
     */
    public static function sentence(string $text, string $name, string $title, string $link, int $number = 1): string
    {
        $escape = static fn(string $part): string => htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false);
        $name   = '<strong><bdi>' . $escape($name) . '</bdi></strong>';
        $title  = '<bdi>' . $escape($title) . '</bdi>';
        if (preg_match('~^https?://~i', $link)) {
            $open = '<a href="' . $escape($link) . '">';
            if (str_contains($text, '%2$s')) {
                $title = $open . $title . '</a>';
            } else {
                $name = $open . $name . '</a>';
            }
        }

        return sprintf($escape($text), $name, $title, $number);
    }

    private function has(string $dirname, string $table): bool
    {
        return isset($this->modules[$dirname]) && '' !== $this->dashboard->table($table);
    }

    /** @return list<array<string, mixed>> */
    private function posts(): array
    {
        if (!$this->has('newbb', 'newbb_posts')) {
            return [];
        }
        $posts  = $this->dashboard->table('newbb_posts');
        $topics = str_replace('posts', 'topics', $posts);
        $rows   = [];
        foreach ($this->rows(sprintf(
            'SELECT p.post_id, p.pid, p.post_time, p.uid, p.poster_name, p.subject, t.topic_title FROM %s p LEFT JOIN %s t ON t.topic_id = p.topic_id WHERE p.approved = 1 AND p.post_time <= %d ORDER BY p.post_time DESC',
            $this->db->prefix($posts),
            $this->db->prefix($topics),
            time()
        )) as $row) {
            $rows[] = $this->row('newbb', (int) $row['pid'] ? _MODERN_DID_REPLY : _MODERN_DID_START, (string) ($row['topic_title'] ?? $row['subject']), 'viewtopic.php?post_id=' . (int) $row['post_id'], (int) $row['post_time'], (int) $row['uid'], (int) $row['uid'] ? '' : (string) $row['poster_name']);
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function articles(): array
    {
        if (!$this->has('publisher', 'publisher_items')) {
            return [];
        }
        $rows = [];
        foreach ($this->rows(sprintf('SELECT itemid, title, uid, author_alias, datesub FROM %s WHERE status = 2 AND datesub <= %d ORDER BY datesub DESC', $this->db->prefix('publisher_items'), time())) as $row) {
            $rows[] = $this->row('publisher', _MODERN_DID_PUBLISH, (string) $row['title'], 'item.php?itemid=' . (int) $row['itemid'], (int) $row['datesub'], (int) $row['uid'], (string) $row['author_alias']);
        }

        return $rows;
    }

    /**
     * One row for each member, album and day.
     *
     * @return list<array<string, mixed>>
     */
    private function pictures(): array
    {
        if (!$this->has('wggallery', 'wggallery_images')) {
            return [];
        }
        $images = $this->db->prefix('wggallery_images');
        $newest = (int) ($this->rows('SELECT MAX(img_id) AS newest FROM ' . $images, 1)[0]['newest'] ?? 0);
        $now    = time();
        $zone   = (int) xoops_getUserTimestamp($now) - $now + (int) date('Z', $now); // a day begins at midnight of this user
        $rows   = [];
        foreach ($this->rows(sprintf(
            'SELECT i.img_submitter, i.img_albid, COUNT(*) AS pictures, MAX(i.img_date) AS added, MAX(i.img_title) AS title, MAX(a.alb_name) AS album'
            . ' FROM %s i INNER JOIN %s a ON a.alb_id = i.img_albid WHERE i.img_state = 1 AND a.alb_state = 1 AND i.img_date <= %d AND i.img_id > %d'
            . ' GROUP BY i.img_submitter, i.img_albid, FLOOR((i.img_date + (%d)) / 86400) ORDER BY added DESC',
            $images,
            $this->db->prefix('wggallery_albums'),
            $now,
            $newest - self::PICTURES,
            $zone
        )) as $row) {
            $number = (int) $row['pictures'];
            $title  = 1 === $number ? trim((string) $row['title']) : '';
            $text   = match (true) {
                $number > 1   => _MODERN_DID_PICTURES,
                '' !== $title => _MODERN_DID_PICTURE,
                default       => _MODERN_DID_PICTURE_TO,
            };
            $rows[] = ['number' => $number] + $this->row('wggallery', $text, '' !== $title ? $title : (string) $row['album'], 'images.php?op=list&alb_id=' . (int) $row['img_albid'], (int) $row['added'], (int) $row['img_submitter']);
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function messages(): array
    {
        if (!$this->has('contact', 'contact')) {
            return [];
        }
        $rows = [];
        foreach ($this->rows(sprintf('SELECT contact_id, contact_uid, contact_name, contact_subject, contact_create FROM %s WHERE contact_create <= %d ORDER BY contact_create DESC', $this->db->prefix('contact'), time())) as $row) {
            $rows[] = $this->row('contact', _MODERN_DID_WRITE, (string) $row['contact_subject'], 'admin/main.php?op=view&id=' . (int) $row['contact_id'], (int) $row['contact_create'], (int) $row['contact_uid'], (string) $row['contact_name']);
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function comments(): array
    {
        if (!$this->dashboard->isAllowed(XOOPS_SYSTEM_COMMENT)) {
            return [];
        }
        $rows = [];
        foreach ($this->rows(sprintf('SELECT com_id, com_title, com_uid, com_created FROM %s WHERE com_status = 2 AND com_created <= %d ORDER BY com_created DESC', $this->db->prefix('xoopscomments'), time())) as $row) {
            $rows[] = $this->systemRow('chat', _MODERN_DID_COMMENT, (string) $row['com_title'], '/modules/system/admin.php?fct=comments&op=comments_jump&com_id=' . (int) $row['com_id'], _MODERN_COMMENTS, (int) $row['com_created'], (int) $row['com_uid']);
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function members(): array
    {
        if (!$this->dashboard->isAllowed(XOOPS_SYSTEM_USER)) {
            return [];
        }
        $rows = [];
        foreach ($this->rows(sprintf('SELECT uid, uname, user_regdate FROM %s WHERE level > 0 AND user_regdate <= %d ORDER BY user_regdate DESC', $this->db->prefix('users'), time())) as $row) {
            $rows[] = $this->systemRow('user', _MODERN_DID_JOIN, (string) $row['uname'], '/userinfo.php?uid=' . (int) $row['uid'], _MODERN_CARD_MEMBERS, (int) $row['user_regdate'], (int) $row['uid']);
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> rows of modules that deliver them, with the optional key "url" */
    private function fromWidgets(): array
    {
        $rows = [];
        foreach ($this->widgets as $dirname => $widget) {
            if (!isset($this->modules[$dirname]) || !is_array($widget['recent'] ?? null)) {
                continue;
            }
            foreach ($widget['recent'] as $item) {
                if (!is_array($item) || !isset($item['title'], $item['date'])) {
                    continue;
                }
                $time   = is_numeric($item['date']) ? (int) $item['date'] : (int) strtotime((string) $item['date']);
                $author = trim((string) ($item['author'] ?? ''));
                $row    = $this->row($dirname, '' === $author ? '%2$s' : _MODERN_DID_ADD, (string) $item['title'], '', $time, 0, $author);
                $row['link'] = (string) ($item['url'] ?? '');
                $rows[]      = $row;
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function row(string $dirname, string $text, string $title, string $page, int $time, int $uid, string $name = ''): array
    {
        return [
            'icon'  => ModernIcons::forModule($dirname) ?: 'box',
            'text'  => $text,
            'title' => $title,
            'link'  => XOOPS_URL . "/modules/$dirname/$page",
            'where' => (string) $this->modules[$dirname]->getVar('name', 'n'),
            'time'  => $time,
            'uid'   => $uid,
            'name'  => trim($name),
        ];
    }

    /** @return array<string, mixed> */
    private function systemRow(string $icon, string $text, string $title, string $path, string $where, int $time, int $uid): array
    {
        return ['icon' => $icon, 'text' => $text, 'title' => $title, 'link' => XOOPS_URL . $path, 'where' => $where, 'time' => $time, 'uid' => $uid, 'name' => ''];
    }

    /**
     * @param list<int> $uids
     *
     * @return array<int, string> real names, or the user names of members without one
     */
    private function names(array $uids): array
    {
        $uids = array_filter(array_unique(array_map(intval(...), $uids)));
        if (!$uids) {
            return [];
        }
        $names = [];
        foreach ($this->rows(sprintf('SELECT uid, uname, name FROM %s WHERE uid IN (%s)', $this->db->prefix('users'), implode(', ', $uids))) as $row) {
            $names[(int) $row['uid']] = '' !== trim((string) $row['name']) ? (string) $row['name'] : (string) $row['uname'];
        }

        return $names;
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $sql, int $limit = self::ROWS): array
    {
        $rows   = [];
        $result = $this->db->query($sql, $limit);
        while ($this->db->isResultSet($result) && $row = $this->db->fetchArray($result)) {
            $rows[] = $row;
        }

        return $rows;
    }
}
