<?php
/**
 * Characterization tests for core classes of the 2.7.5 core replacements
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Test
 * @package   core
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 * @since     2.7.5
 */
declare(strict_types=1);

namespace coreReplacement;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/xoopshttpget.php';

/**
 * Exposes the protected SSRF guard of XoopsHttpGet without a transport.
 */
final class CoreReplacementHttpGetProbe extends \XoopsHttpGet
{
    public function __construct()
    {
    }

    public function allowed(string $url): bool
    {
        return $this->isAllowedUrl($url);
    }
}

/**
 * Pins what XoopsHttpGet's address checks, the art admin menu and ModuleAdmin
 * render today, so the same tests can show that a library replacement leaves
 * the behavior unchanged.
 */
#[CoversNothing]
#[Group('core-replacement')]
final class CoreClassesCharacterizationTest extends TestCase
{
    /** Markup, quotes, an ampersand and a lone UTF-8 lead byte. */
    private const RAW = "A&B \"<i>\" 'q' \xC3";

    /** RAW as htmlspecialchars(ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') gives it. */
    private const ESCAPED = "A&amp;B &quot;&lt;i&gt;&quot; &#039;q&#039; \u{FFFD}";

    private const GLOBAL_KEYS = ['xoopsModule', 'xoopsConfig', 'xoTheme'];
    private array $savedGlobals = [];

    protected function setUp(): void
    {
        foreach (self::GLOBAL_KEYS as $key) {
            if (array_key_exists($key, $GLOBALS)) {
                $this->savedGlobals[$key] = $GLOBALS[$key];
            }
        }
    }

    protected function tearDown(): void
    {
        foreach (self::GLOBAL_KEYS as $key) {
            if (array_key_exists($key, $this->savedGlobals)) {
                $GLOBALS[$key] = $this->savedGlobals[$key];
            } else {
                unset($GLOBALS[$key]);
            }
        }
    }

    // --- class/xoopshttpget.php: Str::isIp -------------------------------------------

    /**
     * IP literals only: these need no DNS answer, so the result is the address check alone.
     *
     * @return array<string, array{string, bool}>
     */
    public static function ipLiteralProvider(): array
    {
        return [
            'public IPv4'            => ['http://93.184.216.34/', true],
            'public IPv4 with port'  => ['https://1.1.1.1:8443/x?y=1', true],
            'unspecified 0.0.0.0'    => ['http://0.0.0.0/', false],
            'reserved 240.0.0.1'     => ['http://240.0.0.1/', false],
            'broadcast'              => ['http://255.255.255.255/', false],
            'private 10/8'           => ['http://10.1.2.3/', false],
            'loopback'               => ['http://127.0.0.1/', false],
            'octal-looking 0177.0.0.1' => ['http://0177.0.0.1/', false],
        ];
    }

    #[Test]
    #[DataProvider('ipLiteralProvider')]
    public function httpGetAcceptsOnlyPublicIpLiterals(string $url, bool $allowed): void
    {
        $this->assertSame($allowed, (new CoreReplacementHttpGetProbe())->allowed($url), $url);
    }

    // --- Frameworks/art/functions.admin.php: HtmlBuilder::escape ---------------------

    #[Test]
    public function artAdminMenuEscapesTheMenuLinkAndTitle(): void
    {
        require_once XOOPS_ROOT_PATH . '/Frameworks/art/functions.admin.php';
        if (!\defined('_PREFERENCES')) {
            \define('_PREFERENCES', 'Preferences');
        }
        $GLOBALS['xoopsModule'] = new class (self::RAW) {
            public function __construct(private string $raw)
            {
            }

            /** @return list<array{title: string, link: string}> */
            public function getAdminMenu(): array
            {
                return [
                    ['title' => 'Index', 'link' => 'admin/index.php'],
                    ['title' => $this->raw, 'link' => 'admin/x.php?a=1&b=<2>' . "\xC3"],
                ];
            }

            public function getVar(string $key): mixed
            {
                return ['dirname' => 'crmod', 'name' => 'CR Module', 'hasconfig' => 1, 'mid' => 42][$key] ?? '';
            }
        };

        ob_start();
        loadModuleAdminMenu(1, 'Crumb');
        $html = (string) ob_get_clean();

        $this->assertStringContainsString(
            '<li class="current"><a href="' . XOOPS_URL . '/modules/crmod/admin/x.php?a=1&amp;b=&lt;2&gt;' . "\u{FFFD}" . '"><span>' . self::ESCAPED . '</span></a></li>',
            $html
        );
        $this->assertStringContainsString('<li><a href="' . XOOPS_URL . '/modules/crmod/admin/index.php"><span>Index</span></a></li>', $html);
        // The preferences link is built with a raw '&' (not part of this replacement).
        $this->assertStringContainsString('<li><a href="' . XOOPS_URL . '/modules/system/admin.php?fct=preferences&op=showmod&mod=42"><span>Preferences</span></a></li>', $html);
    }

    // --- Frameworks/moduleclasses/moduleadmin/moduleadmin.php: escape, Str::isUrl ----

    private static function moduleAdmin(array $menu, array $info = []): \ModuleAdmin
    {
        if (!\defined('XOOPS_FRAMEWORKS_MODULEADMIN_VERSION')) {
            require_once XOOPS_ROOT_PATH . '/Frameworks/moduleclasses/moduleadmin/xoops_version.php';
        }
        require_once XOOPS_ROOT_PATH . '/Frameworks/moduleclasses/moduleadmin/moduleadmin.php';
        $GLOBALS['xoopsConfig'] = ['language' => 'english'];
        $GLOBALS['xoopsModule'] = new class ($menu, $info) {
            public array $adminmenu = [];

            public function __construct(private array $menu, private array $info)
            {
            }

            public function getVar(string $key, string $format = 'e'): mixed
            {
                return ['dirname' => 'crmod', 'mid' => 42, 'version' => '1.0.0', 'last_update' => 1700000000][$key] ?? '';
            }

            public function getInfo(string $key = ''): mixed
            {
                $info = $this->info + [
                    'name' => 'CR Module', 'description' => 'Description', 'help' => '', 'image' => 'images/logo.png',
                    'release_date' => '2025/01/15', 'author' => 'Author', 'nickname' => 'nick', 'license' => 'GPL',
                    'license_url' => 'https://www.gnu.org/licenses/gpl-2.0.html', 'website' => 'https://xoops.org',
                    'module_website_url' => 'xoops.org', 'module_website_name' => 'XOOPS', 'min_php' => false,
                    'min_xoops' => false, 'min_admin' => false, 'min_db' => false,
                ];

                return $key !== '' ? ($info[$key] ?? false) : $info;
            }

            public function loadAdminMenu(): void
            {
                $this->adminmenu = $this->menu;
            }

            public function getStatus(): string
            {
                return (string) ($this->info['status'] ?? 'Final');
            }
        };

        return new \ModuleAdmin();
    }

    /**
     * @return list<array{title: string, link: string, icon: string, desc: string}>
     */
    private static function menu(): array
    {
        return [
            ['title' => self::RAW, 'link' => 'admin/a.php?x=1&y=<2>', 'icon' => 'images/a.png', 'desc' => self::RAW],
            ['title' => 'Remote', 'link' => 'admin/b.php', 'icon' => 'https://cdn.example/b.png', 'desc' => ''],
            ['title' => 'Upper', 'link' => 'admin/c.php', 'icon' => 'HTTPS://CDN.EXAMPLE/C.PNG', 'desc' => ''],
            ['title' => 'Script', 'link' => 'admin/d.php', 'icon' => 'javascript:alert(1)', 'desc' => ''],
            ['title' => 'Quote', 'link' => 'admin/e.php', 'icon' => 'https://cdn.example/e.png?a=1&b="2"', 'desc' => ''],
        ];
    }

    #[Test]
    public function moduleAdminMenuIndexEscapesValuesAndKeepsUrlIcons(): void
    {
        $html = self::moduleAdmin(self::menu())->renderMenuIndex();
        $path = XOOPS_URL . '/modules/crmod/';

        $this->assertStringContainsString('<a href="../admin/a.php?x=1&amp;y=&lt;2&gt;" title="' . self::ESCAPED . '">', $html);
        $this->assertStringContainsString('<img src="' . $path . 'images/a.png" alt="' . self::ESCAPED . '" />', $html);
        $this->assertStringContainsString('<span>' . self::ESCAPED . '</span>', $html);
        $this->assertStringContainsString('<img src="https://cdn.example/b.png" alt="Remote" />', $html);
        $this->assertStringContainsString('<img src="HTTPS://CDN.EXAMPLE/C.PNG" alt="Upper" />', $html);
        $this->assertStringContainsString('<img src="' . $path . 'javascript:alert(1)" alt="Script" />', $html);
        // A valid URL with a quote in its query is kept as a URL, then escaped.
        $this->assertStringContainsString('<img src="https://cdn.example/e.png?a=1&amp;b=&quot;2&quot;" alt="Quote" />', $html);
    }

    #[Test]
    public function moduleAdminButtonsEscapeValuesAndKeepUrlIcons(): void
    {
        $admin = self::moduleAdmin(self::menu());
        $admin->addItemButton(self::RAW, 'edit.php?op=new&id=<1>', 'add');
        $admin->addItemButton('Remote', 'r.php', 'https://cdn.example/r', 'data-x="1"');
        $admin->addItemButton('Upper', 'u.php', 'HTTP://CDN.EXAMPLE/U');
        $html = $admin->renderButton('left', '|');
        $icons = XOOPS_URL . '/Frameworks/moduleclasses/icons/32/';

        $this->assertStringContainsString(
            "<a class='ui-corner-all tooltip' href='edit.php?op=new&amp;id=&lt;1&gt;' title='" . self::ESCAPED . "' >"
            . "<img src='" . $icons . "add.png' title='" . self::ESCAPED . "' alt='" . self::ESCAPED . "' />" . self::ESCAPED . "</a>\n|",
            $html
        );
        $this->assertStringContainsString("href='r.php' title='Remote' data-x=\"1\"><img src='https://cdn.example/r.png' title='Remote'", $html);
        $this->assertStringContainsString("<img src='HTTP://CDN.EXAMPLE/U.png' title='Upper'", $html);
    }

    #[Test]
    public function moduleAdminNavigationEscapesTheCurrentEntry(): void
    {
        $html = self::moduleAdmin(self::menu())->addNavigation('a.php?x=1&y=<2>');

        $this->assertStringContainsString("background-image: url('" . XOOPS_URL . "/modules/crmod/images/a.png')", $html);
        $this->assertStringContainsString('<strong>' . self::ESCAPED . '</strong></div><br>', $html);
    }

    #[Test]
    public function moduleAdminAboutEscapesTheMetadataAndTheBusinessField(): void
    {
        $html = self::moduleAdmin(self::menu(), ['description' => self::RAW, 'license' => '<b>GPL</b>', 'status' => '<i>RC</i>'])
            ->renderAbout("o'brien&co@example.com", false);

        $this->assertStringContainsString('<text>' . self::ESCAPED . "</text><br>\n", $html);
        $this->assertStringContainsString('<text>&lt;i&gt;RC&lt;/i&gt;</text><br>', $html);
        $this->assertStringContainsString('&lt;b&gt;GPL&lt;/b&gt;', $html);
        // The donation form appears only for an alphanumeric id or a valid address.
        $this->assertStringContainsString('<input name="business" type="hidden" value="o&#039;brien&amp;co@example.com">', $html);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function changelogLineProvider(): array
    {
        return [
            'allowed tags kept'    => ['<b>bold</b> <H2>t</H2> <br/>', '<b>bold</b> <h2>t</h2> <br/>'],
            'script escaped'       => ['<script>alert("x")</script>', '&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;'],
            'attribute escaped'    => ['<b onclick="x">y</b>', '&lt;b onclick=&quot;x&quot;&gt;y</b>'],
            'entity double-encoded' => ['a &amp; b \'c\'', 'a &amp;amp; b &#039;c&#039;'],
            'invalid UTF-8'        => ["x \xC3 y", "x \u{FFFD} y"],
        ];
    }

    #[Test]
    #[DataProvider('changelogLineProvider')]
    public function moduleAdminChangelogLinesAreEscapedWithAFewTagsKept(string $line, string $expected): void
    {
        self::moduleAdmin([]);
        $this->assertSame($expected, \ModuleAdmin::sanitizeChangelogLine($line));
    }
}
