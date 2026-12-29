<?php

declare(strict_types=1);

namespace modulessystem;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 4) . '/fixtures/user-timestamp.php';
require_once XOOPS_ROOT_PATH . '/class/database/mysqldatabase.php';
require_once XOOPS_ROOT_PATH . '/kernel/module.php';
require_once XOOPS_ROOT_PATH . '/kernel/user.php';
require_once XOOPS_ROOT_PATH . '/modules/system/themes/modern/class/ModernActivity.php';
require_once XOOPS_ROOT_PATH . '/modules/system/themes/modern/class/ModernDashboard.php';
require_once XOOPS_ROOT_PATH . '/modules/system/themes/modern/class/ModernIcons.php';
require_once XOOPS_ROOT_PATH . '/modules/system/themes/modern/language/english/main.php';

/**
 * @copyright   (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license     GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
final class ModernStartPageTest extends TestCase
{
    #[Test]
    public function namesAndTitlesOfMembersAreEscaped(): void
    {
        $html = \ModernActivity::sentence('%1$s replied in %2$s', '<script>alert(1)</script>', 'A "b" & 100% <i>c</i>', 'https://example.org/?a=1&b=2');

        self::assertSame(
            '<strong><bdi>&lt;script&gt;alert(1)&lt;/script&gt;</bdi></strong> replied in '
            . '<a href="https://example.org/?a=1&amp;b=2"><bdi>A &quot;b&quot; &amp; 100% &lt;i&gt;c&lt;/i&gt;</bdi></a>',
            $html
        );
    }

    #[Test]
    public function modulesThatAreNotInTheListGetAnIconByTheirName(): void
    {
        self::assertSame('image', \ModernIcons::forModule('myGallery'));
        self::assertSame('calendar', \ModernIcons::forModule('clubevents'));
        self::assertSame('', \ModernIcons::forModule('xyz'));

        $sprite = \ModernIcons::sprite();
        foreach ((new \ReflectionClassConstant(\ModernIcons::class, 'HINTS'))->getValue() as $icon => $parts) {
            self::assertStringContainsString('id="m2i-' . $icon . '"', $sprite);
            foreach (explode('|', $parts) as $part) {
                self::assertNotSame('', \ModernIcons::forModule($part), $part);
            }
        }
    }

    #[Test]
    public function titlesThatAreStoredEscapedAreNotEscapedTwice(): void
    {
        self::assertStringContainsString('<bdi>Q &amp; A</bdi>', \ModernActivity::sentence('%2$s', '', 'Q &amp; A', ''));
    }

    #[Test]
    public function onlyWebAddressesBecomeLinks(): void
    {
        self::assertStringNotContainsString('<a ', \ModernActivity::sentence('%1$s added %2$s', 'Anna', 'Title', 'javascript:alert(1)'));
    }

    #[Test]
    public function theNameIsTheLinkWhenTheTextHasNoTitle(): void
    {
        self::assertSame(
            '<a href="https://example.org/"><strong><bdi>Anna</bdi></strong></a> joined the site',
            \ModernActivity::sentence('%1$s joined the site', 'Anna', 'anna', 'https://example.org/')
        );
    }

    #[Test]
    public function aKnownDirnameWithOtherTablesHasNoNumber(): void
    {
        $dashboard = new \ModernDashboard($this->database(['x_publisher_items'], [3, 2]), [$this->module('jobs'), $this->module('publisher')]);

        self::assertSame(['publisher' => sprintf(_MODERN_ARTICLES, 3)], $dashboard->counts());
        self::assertSame('', $dashboard->table('jobs_jobs'));
    }

    #[Test]
    public function postsOfOldNewbbVersionsAreFound(): void
    {
        self::assertSame('bb_posts', (new \ModernDashboard($this->database(['x_bb_posts'], []), []))->table('newbb_posts'));
        self::assertSame('newbb_posts', (new \ModernDashboard($this->database(['x_bb_posts', 'x_newbb_posts'], []), []))->table('newbb_posts'));
    }

    #[Test]
    public function aFailedCountIsNeitherShownNorKept(): void
    {
        xoops_load('XoopsCache');
        \XoopsCache::delete('modern_waiting');
        try {
            $modules = [$this->module('contact'), $this->module('publisher')];
            $tables  = ['x_contact', 'x_publisher_items'];
            $failing = new \ModernDashboard($this->database($tables, null), $modules);
            self::assertSame([], $failing->waiting());
            self::assertSame([], $failing->counts());
            // The same when the list of tables is not delivered.
            self::assertSame([], (new \ModernDashboard($this->database([], [4]), $modules))->waiting());
            self::assertFalse(\XoopsCache::read('modern_waiting'));

            self::assertSame(['contact' => 4, 'publisher' => 4], (new \ModernDashboard($this->database($tables, [4]), $modules))->waiting());
            // From now on the number is kept, until the module itself is open.
            $changed = $this->database($tables, [7]);
            self::assertSame(['contact' => 4, 'publisher' => 4], (new \ModernDashboard($changed, $modules))->waiting());
            self::assertSame(['contact' => 7, 'publisher' => 4], (new \ModernDashboard($changed, $modules))->waiting('contact'));
            self::assertSame(['contact' => 7, 'publisher' => 7], (new \ModernDashboard($changed, $modules))->waiting('', true));

            // A count ends after five minutes, although another one was written later.
            \XoopsCache::write('modern_waiting', ['contact' => ['count' => 1, 'time' => time() - 301], 'publisher' => ['count' => 2, 'time' => time() - 60]], 300);
            self::assertSame(['contact' => 7, 'publisher' => 2], (new \ModernDashboard($changed, $modules))->waiting());
        } finally {
            \XoopsCache::delete('modern_waiting');
        }
    }

    #[Test]
    public function eventsOfBothModulesAreShownInTheirOrder(): void
    {
        $now       = time();
        $database  = $this->database(['x_wgevents_event', 'x_extcal_event'], null, [
            'x_wgevents_event' => [['id' => 1, 'title' => 'Second', 'start' => $now + 2 * 86400, 'allday' => 0], ['id' => 2, 'title' => 'Fourth', 'start' => $now + 9 * 86400, 'allday' => 1]],
            'x_extcal_event'   => [['id' => 3, 'title' => 'First', 'start' => $now + 86400, 'allday' => 0], ['id' => 4, 'title' => 'Third', 'start' => $now + 3 * 86400, 'allday' => 0], ['id' => 5, 'title' => 'Fifth', 'start' => $now + 20 * 86400, 'allday' => 0]],
        ]);
        $modules   = [$this->module('extcal'), $this->module('wgevents')];
        $events    = (new \ModernActivity($database, new \ModernDashboard($database, $modules), $modules, []))->events();

        self::assertNotNull($events);
        self::assertSame(['First', 'Second', 'Third', 'Fourth'], array_column($events['events'], 'title'));
        self::assertNull((new \ModernActivity($database, new \ModernDashboard($database, []), [], []))->events());
    }

    #[Test]
    public function eventsOfTheSameMinuteKeepTheirOrder(): void
    {
        $minute   = intdiv(time(), 60) * 60 + 86400;
        $late     = static fn(int $id): array => ['id' => $id, 'title' => 'Late ' . $id, 'start' => $minute + 40 + $id, 'allday' => 0];
        $database = $this->database(['x_wgevents_event', 'x_extcal_event'], null, [
            'x_wgevents_event' => array_map($late, [1, 2, 3, 4]),
            'x_extcal_event'   => [['id' => 5, 'title' => 'Early', 'start' => $minute + 5, 'allday' => 0]],
        ]);
        $modules  = [$this->module('extcal'), $this->module('wgevents')];

        $events = (new \ModernActivity($database, new \ModernDashboard($database, $modules), $modules, []))->events();

        self::assertSame(['Early', 'Late 1', 'Late 2', 'Late 3'], array_column($events['events'] ?? [], 'title'));
    }

    #[Test]
    public function picturesOfOneDayAreOneRow(): void
    {
        $now      = time();
        $picture  = static fn(int $number, string $title, int $ago): array => ['img_submitter' => 5, 'img_albid' => 7, 'pictures' => $number, 'added' => $now - $ago, 'title' => $title, 'album' => 'Around the campus'];
        $database = $this->database(['x_wggallery_images'], null, [
            'x_wggallery_images' => [$picture(12, 'IMG_1', 60), $picture(1, 'The old gate', 90000), $picture(1, '', 180000)],
            'x_users'            => [['uid' => 5, 'uname' => 'anna', 'name' => 'Anna', 'user_regdate' => 0]],
        ]);
        $modules  = [$this->module('wggallery')];

        $before = $GLOBALS['xoopsUser'] ?? null;
        $admin  = $this->createStub(\XoopsUser::class);
        $admin->method('getGroups')->willReturn([XOOPS_GROUP_ADMIN]);
        $GLOBALS['xoopsUser'] = $admin;
        try {
            $rows = (new \ModernActivity($database, new \ModernDashboard($database, $modules), $modules, []))->recent();
        } finally {
            $GLOBALS['xoopsUser'] = $before;
        }

        self::assertSame(
            ['Anna added 12 pictures to Around the campus', 'Anna added the picture The old gate', 'Anna added a picture to Around the campus'],
            array_map(strip_tags(...), array_column($rows, 'html'))
        );
        self::assertStringContainsString('/modules/wggallery/images.php?op=list&amp;alb_id=7"', $rows[0]['html']);
        self::assertSame('image', $rows[0]['icon']);
    }

    #[Test]
    public function modulesReportWhatWaitsAndWhatIsReadMost(): void
    {
        $page      = XOOPS_URL . '/modules/recipes/item.php?id=';
        $dashboard = new \ModernDashboard($this->database([], null), [$this->module('recipes'), $this->module('events'), $this->module('publisher')]);
        $widgets   = [
            'recipes'   => [
                'attention' => [['title' => 'Waiting for review', 'count' => 4, 'url' => $page . '1'], ['title' => 'Nothing', 'count' => 0, 'url' => $page . '2'], 'no entry', ['title' => 'No address', 'count' => 3]],
                'popular'   => [['title' => 'Soup &amp; bread', 'count' => '20', 'url' => $page . '3'], ['title' => 'Elsewhere', 'count' => 99, 'url' => 'https://example.net/'], ['title' => 'Script', 'count' => 99, 'url' => 'javascript:alert(1)']],
            ],
            'events'    => ['popular' => array_map(static fn(int $number): array => ['title' => "Event $number", 'count' => $number, 'url' => $page . $number], range(15, 30))],
            // the theme counts the articles of Publisher itself
            'publisher' => ['attention' => [['title' => 'Articles', 'count' => 2, 'url' => $page . '5']], 'popular' => 'wrong'],
            'closed'    => ['attention' => [['title' => 'Not for this administrator', 'count' => 2, 'url' => $page . '6']]],
        ];

        self::assertSame([['kind' => 'review', 'text' => 'recipes: Waiting for review (4)', 'link' => $page . '1', 'action' => _MODERN_REVIEW]], $dashboard->attentionOfWidgets($widgets));
        self::assertSame(['Event 30', 'Event 29', 'Event 28', 'Event 27', 'Event 26', 'Event 25'], array_column($dashboard->popular($widgets), 'title'));
        self::assertSame([['title' => 'Soup & bread', 'link' => $page . '3', 'where' => 'recipes', 'count' => 20]], $dashboard->popular(['recipes' => $widgets['recipes']]));
    }

    #[Test]
    public function theMenuShowsWhatWidgetsReport(): void
    {
        xoops_load('XoopsCache');
        \XoopsCache::delete('modern_waiting');
        $before = $GLOBALS['xoopsUser'] ?? null;
        $folder = XOOPS_ROOT_PATH . '/modules/testwaiting/class';
        mkdir($folder, 0777, true);
        file_put_contents($folder . '/ModernThemeWidget.php', "<?php\n");
        $asked   = [];
        $posts   = 2;
        $widgets = static function (array $dirnames) use (&$asked, &$posts): array {
            $asked[] = $dirnames;

            return ['testwaiting' => ['attention' => [
                ['title' => 'Posts', 'count' => $posts, 'url' => XOOPS_URL . '/modules/testwaiting/admin/a.php'],
                ['title' => 'Comments', 'count' => 3, 'url' => XOOPS_URL . '/modules/testwaiting/admin/b.php'],
            ]]];
        };
        $new = fn(): \ModernDashboard => new \ModernDashboard($this->database([], []), [$this->module('testwaiting'), $this->module('other')]);
        try {
            self::assertSame(['testwaiting' => 5], $new()->waiting('', false, $widgets));
            $posts = 7;
            self::assertSame(['testwaiting' => 5], $new()->waiting('other', false, $widgets));
            self::assertCount(1, $asked, 'The number is kept for the next pages.');
            self::assertSame(['testwaiting' => 10], $new()->waiting('testwaiting', false, $widgets));
            self::assertSame([['testwaiting'], ['testwaiting']], $asked);
            self::assertSame([], $new()->waiting());
            // The menu asks first, then the start page lists what the theme counts itself
            $user  = $this->createStub(\XoopsUser::class);
            $user->method('getGroups')->willReturn([XOOPS_GROUP_ADMIN]);
            $GLOBALS['xoopsUser'] = $user;
            $start = new \ModernDashboard($this->database([], null), [$this->module('testwaiting')]);
            $posts = 1;
            self::assertSame(['testwaiting' => 4], $start->waiting('', true, $widgets));
            self::assertSame([], $start->attention());
        } finally {
            $GLOBALS['xoopsUser'] = $before;
            \XoopsCache::delete('modern_waiting');
            unlink($folder . '/ModernThemeWidget.php');
            rmdir($folder);
            rmdir(dirname($folder));
        }
    }

    #[Test]
    public function peopleComeBeforeUpdates(): void
    {
        $item = static fn(string $kind, string $text): array => ['kind' => $kind, 'text' => $text, 'link' => '', 'action' => ''];
        $list = \ModernDashboard::peopleFirst([$item('review', 'a'), $item('update', 'b'), $item('update', 'c'), $item('review', 'd')]);

        self::assertSame(['a', 'd', 'b', 'c'], array_column($list, 'text'));
    }

    #[Test]
    public function theDatabaseHasItsOwnName(): void
    {
        $facts = static fn(string $server): array => \ModernDashboard::systemInformation($server, '5.8.0')[0]['facts'];

        self::assertSame('8.4.10', $facts('8.4.10')['MySQL']);
        self::assertSame('10.6.22', $facts('10.6.22-MariaDB')['MariaDB']);
        self::assertSame('10.11.6', $facts('5.5.5-10.11.6-MariaDB-log')['MariaDB']);
        self::assertArrayNotHasKey('MySQL', $facts('10.6.22-MariaDB'));
        self::assertStringNotContainsString('XOOPS', $facts('8.4.10')['XOOPS']);
        self::assertSame('5.8.0', $facts('8.4.10')['Smarty']);
    }

    private function module(string $dirname): \XoopsModule
    {
        $module = $this->createStub(\XoopsModule::class);
        $module->method('getVar')->willReturn($dirname);

        return $module;
    }

    /**
     * @param list<string> $tables names with the prefix x_
     * @param list<int>|null $row  answer to every other query, null when they fail
     * @param array<string, list<array<string, mixed>>> $records of a table
     */
    private function database(array $tables, ?array $row, array $records = []): \XoopsDatabase
    {
        $rows     = [];
        $database = $this->createStub(\XoopsMySQLDatabase::class);
        $database->method('prefix')->willReturnCallback(static fn(string $table = ''): string => '' === $table ? 'x' : 'x_' . $table);
        $database->method('isResultSet')->willReturnCallback(static fn(mixed $result): bool => true === $result);
        $database->method('query')->willReturnCallback(static function (string $sql) use (&$rows, $tables, $row, $records): bool {
            $found = array_filter($records, static fn(string $table): bool => str_contains($sql, $table), ARRAY_FILTER_USE_KEY);
            $rows  = match (true) {
                str_starts_with($sql, 'SHOW TABLES') => array_map(static fn(string $table): array => [$table], $tables),
                [] !== $found => reset($found),
                null === $row => [],
                default => [$row],
            };

            return [] !== $rows;
        });
        $next = static function () use (&$rows): array|false {
            return array_shift($rows) ?? false;
        };
        $database->method('fetchRow')->willReturnCallback($next);
        $database->method('fetchArray')->willReturnCallback($next);

        return $database;
    }
}
