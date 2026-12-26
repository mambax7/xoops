<?php

declare(strict_types=1);

namespace modulessystem;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/modules/system/class/PerPage.php';
defined('_AM_SYSTEM_PER_PAGE_SHOWN') || define('_AM_SYSTEM_PER_PAGE_SHOWN', '%1$d to %2$d of %3$d');

/**
 * @category  Test
 * @package   System
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class SystemPerPageTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $get = [];

    protected function setUp(): void
    {
        $this->get = $_GET;
        $_GET      = [];
        unset($_SESSION['system_per_page']);
    }

    protected function tearDown(): void
    {
        $_GET = $this->get;
        unset($_SESSION['system_per_page']);
    }

    #[Test]
    public function thePreferenceCountsUntilTheAdministratorChooses(): void
    {
        self::assertSame(30, \SystemPerPage::fromRequest('images', 30)->limit);
        $_GET['limit'] = '60';
        self::assertSame(60, \SystemPerPage::fromRequest('images', 30)->limit);
        $_GET = [];
        self::assertSame(60, \SystemPerPage::fromRequest('images', 30)->limit, 'kept');
        self::assertSame(15, \SystemPerPage::fromRequest('avatars', 15)->limit, 'every list has its own');
    }

    #[Test]
    public function onlyNumbersOfTheListAreAccepted(): void
    {
        $_SESSION['system_per_page'] = ['images' => 60];
        foreach (['100000', '0', '-15', '17', 'all', '', '15abc', '15.5', '015'] as $limit) {
            $_GET['limit'] = $limit;
            self::assertSame(60, \SystemPerPage::fromRequest('images', 30)->limit, 'the choice stays: ' . $limit);
        }
        $_SESSION['system_per_page'] = ['images' => 5000];
        $_GET                        = [];
        self::assertSame(30, \SystemPerPage::fromRequest('images', 30)->limit);
    }

    #[Test]
    public function anotherPreferenceJoinsTheList(): void
    {
        self::assertSame([15, 20, 30, 60, 120], \SystemPerPage::fromRequest('images', 20)->bar(87, 0, [])['choices']);
        self::assertSame(15, \SystemPerPage::fromRequest('images', 0)->limit, 'an empty preference');
    }

    #[Test]
    public function thePageKeepsTheEntryThatWasInView(): void
    {
        $perPage = \SystemPerPage::fromRequest('images', 60);

        self::assertSame([0, 60, 60, 0, 0], [$perPage->start(87, 45), $perPage->start(87, 75), $perPage->start(87, 5000), $perPage->start(87, -3), $perPage->start(0, 10)]);
        $bar = $perPage->bar(87, 60, ['fct' => 'images']);
        self::assertSame(['61 to 87 of 87', true, ['fct' => 'images', 'start' => '60']], [$bar['shown'], $bar['show'], $bar['query']]);
        self::assertFalse($perPage->bar(15, 0, [])['show'], 'every choice would show the same');
    }

    #[Test]
    public function aSearchWithSpecialCharactersAndSeveralGroupsIsKept(): void
    {
        $perPage = \SystemPerPage::fromRequest('users', 15);
        $query   = ['fct' => 'users', 'uname' => 'Tom & "Jerry"', 'selgroups' => [2, 5]];

        self::assertSame(
            ['fct' => 'users', 'uname' => 'Tom & "Jerry"', 'selgroups[0]' => '2', 'selgroups[1]' => '5', 'from' => '15'],
            $perPage->bar(40, 15, $query, 'from')['query'],
        );
        $several = $perPage->bar(40, null, $query);
        self::assertSame(['', false], [$several['shown'], isset($several['query']['start'])], 'a page with several lists');
        self::assertSame('', $perPage->nav(15, 0, $query), 'one page needs no numbers');
    }

    #[Test]
    public function theSeparatorOfTheServerDoesNotChangeTheFields(): void
    {
        $before = (string) ini_get('arg_separator.output');
        ini_set('arg_separator.output', '&amp;');
        try {
            $query = \SystemPerPage::fromRequest('avatars', 15)->bar(40, 0, ['fct' => 'avatars', 'op' => 'listavt'])['query'];
        } finally {
            ini_set('arg_separator.output', $before);
        }

        self::assertSame(['fct' => 'avatars', 'op' => 'listavt', 'start' => '0'], $query);
    }
}
