<?php
/**
 * Tests for the inline notification form switch in include/notification_select.php
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   core
 * @since     2.7.5
 */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * footer.php includes notification_select.php before the page renders; its
 * $xoops_notification['show'] decides whether system_notification_select.tpl
 * (and the theme copies) print the inline form. The form is drawn for the member
 * viewing the page, so it is not shown on a page whose content the theme caches.
 *
 * The theme states are the ones header.php and xos_opal_Theme leave behind:
 * - fills the cache: a module cache time above 0, and checkCache() has switched
 *   content caching on (Smarty caching 2) before it found no cached copy;
 * - cache time set, caching off: the state after a cache hit (render() has
 *   already run and switched caching off) and on a POST (checkCache() skips it);
 *   this checks the guard only, the cache-hit flow itself is left to a site run;
 * - cache time zeroed after header.php: caching stays on, the page is cached;
 * - not cached: cache time 0 (also after the redirect-message preload or the
 *   fail-closed cache-id path, which both zero it before or in checkCache()).
 *
 * Runs in a separate process: notification_select.php works in the global scope
 * and loads the notification functions, here a stand-in for one module with one
 * subscribable event (fixtures/notification-functions-stub.php).
 *
 * @category  XoopsTest
 * @package   XoopsCore27
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class NotificationSelectCachedPageTest extends TestCase
{
    /**
     * @return array<string, array{int, int}>
     */
    public static function cachedPageProvider(): array
    {
        return [
            'request that fills the cache'      => [3600, 2],
            'cache hit or POST: cache time set, caching off' => [3600, 0],
            'cache time zeroed after header.php' => [0, 2],
        ];
    }

    /**
     * No member gets the inline form on a cached module page
     */
    #[Test]
    #[DataProvider('cachedPageProvider')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aCachedModulePageShowsNoForm(int $cacheLifetime, int $caching): void
    {
        $assigned = $this->select(self::theme($cacheLifetime, $caching));

        $this->assertSame(['show' => 0], $assigned['xoops_notification']);
        $this->assertArrayNotHasKey('lang_notificationoptions', $assigned, 'Nothing of the form is prepared.');
    }

    /**
     * An uncached module page shows the form with the module's events
     */
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function anUncachedModulePageShowsTheForm(): void
    {
        $assigned = $this->select(self::theme(0, 0));

        $this->assertSame(1, $assigned['xoops_notification']['show']);
        $this->assertSame('notification_update.php', $assigned['xoops_notification']['target_page']);
        $this->assertSame(
            ['new_item'],
            array_keys($assigned['xoops_notification']['categories']['global']['events'])
        );
        $this->assertSame(_NOT_NOTIFICATIONOPTIONS, $assigned['lang_notificationoptions']);
    }

    /**
     * Without a theme object nothing is cached, and the form shows
     */
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aPageWithoutATheme(): void
    {
        $assigned = $this->select(null);

        $this->assertSame(1, $assigned['xoops_notification']['show']);
    }

    /**
     * A guest never gets the form, cached or not
     */
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aGuestGetsNoForm(): void
    {
        $assigned = $this->select(self::theme(0, 0), false);

        $this->assertSame(['show' => 0], $assigned['xoops_notification']);
    }

    /**
     * The theme as header.php and checkCache() leave it
     */
    private static function theme(int $cacheLifetime, int $caching): object
    {
        $template          = new stdClass();
        $template->caching = $caching;
        $theme                       = new stdClass();
        $theme->contentCacheLifetime = $cacheLifetime;
        $theme->template             = $template;

        return $theme;
    }

    /**
     * Runs notification_select.php as footer.php does and returns what it assigned
     *
     * @return array<string, mixed>
     */
    private function select(?object $theme, bool $member = true): array
    {
        require_once XOOPS_ROOT_PATH . '/language/english/notification.php';
        $GLOBALS['xoops'] = new class {
            public function path(string $relPath): string
            {
                if ($relPath === 'include/notification_functions.php') {
                    return __DIR__ . '/fixtures/notification-functions-stub.php';
                }

                return XOOPS_ROOT_PATH . '/' . ltrim($relPath, '/');
            }
        };
        if ($theme !== null) {
            $GLOBALS['xoTheme'] = $theme;
        }
        $GLOBALS['xoopsModule'] = new class {
            public function getVar(string $name): int
            {
                return 7;
            }
        };
        $GLOBALS['xoopsUser'] = $member ? new class {
            public function getVar(string $name): int|string
            {
                return $name === 'notify_method' ? 1 : 3;
            }

            public function isAdmin(int $mid): bool
            {
                return false;
            }
        } : null;
        $GLOBALS['xoopsTpl'] = new class {
            /** @var array<string, mixed> */
            public array $vars = [];

            /**
             * @param array<string, mixed>|string $name
             */
            public function assign(array|string $name, mixed $value = null): void
            {
                if (is_array($name)) {
                    $this->vars = $name + $this->vars;
                } else {
                    $this->vars[$name] = $value;
                }
            }
        };

        (static function (): void {
            extract($GLOBALS, EXTR_REFS | EXTR_SKIP);
            include XOOPS_ROOT_PATH . '/include/notification_select.php';
        })();

        return $GLOBALS['xoopsTpl']->vars;
    }
}
