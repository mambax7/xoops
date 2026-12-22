<?php
/**
 * Characterization tests for the front-end pages and System code of the 2.7.5 core replacements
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

use mysqli;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * Runs PM pages, the System blocks, the template date modifier and the fine-uploader
 * endpoint on a disposable installed site, over HTTP.
 *
 * Each test pins what the code does today, so the same test can show that a library
 * replacement leaves the behavior unchanged. The one exception is the date modifier
 * test, which pins the fixed behavior: timestamps in the site and user time zone.
 * The site is a copy of this tree's htdocs
 * with its own tables in the database named by XOOPS_2FA_TEST_DATABASE; without that
 * variable the tests are skipped. Two probe pages from tests/fixtures/core-replacement/probes
 * are copied into the site for code that has no page of its own. The harness is the
 * one of AdminPagesCharacterizationTest. Set XOOPS_CR_CAPTURE_DIR to also save the pages.
 */
#[CoversNothing]
#[Group('core-replacement')]
final class FrontEndCharacterizationTest extends TestCase
{
    private const ADMIN_USER     = 'cradmin';
    private const ADMIN_PASSWORD = 'test-password-only';
    /** Quotes and an ampersand, to show how the address is escaped. */
    private const ADMIN_EMAIL = 'o\'brien&co"x@example.invalid';
    /** A 1x1 GIF. */
    private const GIF_BASE64 = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    private static ?string $buildError = null;
    private static string $temp        = '';
    private static string $docroot     = '';
    private static string $siteUrl     = '';
    private static string $prefix      = '';
    /** @var resource|null */
    private static $server = null;
    private static ?mysqli $db = null;
    /** @var array<string, string> */
    private static array $cookies = [];

    public static function setUpBeforeClass(): void
    {
        if (!getenv('XOOPS_2FA_TEST_DATABASE')) {
            return;
        }
        try {
            self::buildSite();
        } catch (Throwable $e) {
            $mysql            = $e instanceof \mysqli_sql_exception ? ' (MySQL error ' . $e->getCode() . ')' : '';
            self::$buildError = $e->getMessage() . $mysql . "\n" . self::serverLogTail();
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        self::$server = null;
        if (self::$db instanceof mysqli) {
            $result = self::$db->query("SHOW TABLES LIKE '" . self::$db->real_escape_string(self::$prefix) . "\\_%'");
            $tables = $result ? array_column($result->fetch_all(), 0) : [];
            self::$db->query('SET FOREIGN_KEY_CHECKS=0');
            foreach ($tables as $table) {
                self::$db->query('DROP TABLE IF EXISTS `' . $table . '`');
            }
            self::$db->close();
        }
        self::$db = null;
        $keep = getenv('XOOPS_CR_LOG_DIR');
        if (is_string($keep) && $keep !== '' && is_dir($keep) && self::$temp !== '') {
            // Kept for the record before the folder goes: the logs are the only trace of a failed request.
            foreach (['server.log', 'access.log', 'seed.log'] as $log) {
                if (is_file(self::$temp . '/' . $log)) {
                    copy(self::$temp . '/' . $log, $keep . '/' . basename(self::$temp) . '-' . substr((string) strrchr(static::class, '\\'), 1) . '-' . $log);
                }
            }
        }
        if (self::$temp !== '' && is_dir(self::$temp)) {
            self::removeTree(self::$temp, (string) realpath(self::$temp));
        }
    }

    protected function setUp(): void
    {
        if (!getenv('XOOPS_2FA_TEST_DATABASE')) {
            $this->markTestSkipped('Set XOOPS_2FA_TEST_DATABASE to an explicitly disposable database.');
        }
        if (self::$buildError !== null) {
            $this->fail('The disposable site could not be built: ' . self::$buildError);
        }
    }

    // ------------------------------------------------------------ system_blocks.php: HtmlBuilder::escape (X-225)

    #[Test]
    public function siteInfoBlockGivesGuestsAnEscapedMailtoLink(): void
    {
        $offset = self::serverLogSize();
        $page   = self::request('/cr-probe/blocks.php', null, [], [], true);
        $data   = json_decode($page['body'], true);
        self::capture('probe-blocks', $page['body']);

        $this->assertIsArray($data, 'Probe answer: ' . self::text($page['body']));
        $links = [];
        foreach ($data['info']['groups'] ?? [] as $group) {
            foreach ($group['users'] ?? [] as $user) {
                $links[] = $user['msglink'];
            }
        }
        $this->assertContains(
            '<a href="mailto:o&#039;brien&amp;co&quot;x@example.invalid"><img src="' . self::$siteUrl . '/images/icons/em_small.gif" border="0" width="16" height="14" alt="" /></a>',
            $links
        );
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    #[Test]
    public function themesBlockPrintsTheScreenshotOfTheCurrentTheme(): void
    {
        $offset = self::serverLogSize();
        $page   = self::request('/cr-probe/blocks.php', null, [], [], true);
        $data   = json_decode($page['body'], true);

        $this->assertIsArray($data, 'Probe answer: ' . self::text($page['body']));
        $this->assertStringStartsWith(
            '<img vspace="2" id="xoops_theme_img" src="' . self::$siteUrl . '/themes/' . rawurlencode($data['theme']) . '/shot.gif"  alt="screenshot" width="120" /><br>',
            (string) ($data['themes']['theme_select'] ?? '')
        );
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    // ------------------------------------------------------------ preloads/smartyextensions.php: FormatExtension formatter (X-230)

    /**
     * A timestamp in a template is shown in the site time zone to guests and in the
     * user's own time zone to a member, as formatTimestamp() shows it in PHP code;
     * 's', 'm' and 'l' are the XOOPS short, medium and long date formats.
     */
    #[Test]
    public function formatDateModifierFollowsTheSiteAndUserTimeZone(): void
    {
        $timestamp = 1700000000; // the probe's timestamp
        $users     = '`' . self::$prefix . '_users`';
        $config    = '`' . self::$prefix . '_config`';
        $admin     = "'" . self::ADMIN_USER . "'";
        $userZone  = self::$db->query("SELECT timezone_offset FROM $users WHERE uname=$admin")->fetch_row()[0] ?? null;
        $siteZone  = self::$db->query("SELECT conf_value FROM $config WHERE conf_modid=0 AND conf_name='default_TZ'")->fetch_row()[0] ?? null;
        self::check($userZone !== null && $siteZone !== null, 'Cannot read the time zone settings');
        $offset = self::serverLogSize();
        try {
            // The server zone (server_TZ) stays 0, as installed.
            self::check(self::$db->query("UPDATE $config SET conf_value='-5' WHERE conf_modid=0 AND conf_name='default_TZ'"), 'Cannot set the site time zone');
            self::check(self::$db->query("UPDATE $users SET timezone_offset='5.5' WHERE uname=$admin"), 'Cannot set the user time zone');

            foreach (['guest, site zone -5' => [true, -5.0], 'member, user zone +5.5' => [false, 5.5]] as $who => [$guest, $hours]) {
                $page = self::request('/cr-probe/format-date.php', null, [], [], $guest);
                $data = json_decode($page['body'], true);
                self::capture('probe-format-date-' . ($guest ? 'guest' : 'member'), $page['body']);

                $this->assertIsArray($data, 'Probe answer: ' . self::text($page['body']));
                $this->assertArrayNotHasKey('error', $data, (string) ($data['error'] ?? ''));
                // XOOPS shifts the timestamp by the zone and formats it in PHP's zone.
                $local = (new \DateTimeImmutable('@' . ($timestamp + (int) round($hours * 3600))))->setTimezone(new \DateTimeZone($data['timezone']));
                $this->assertSame(
                    [
                        's'         => $local->format('m/d/Y'),
                        'm'         => $local->format('m/d/Y G:i'),
                        'l'         => $local->format('Y/n/j G:i:s'),
                        'Y-m-d H:i' => $local->format('Y-m-d H:i'),
                    ],
                    array_map(static fn (array $pair): string => $pair['modifier'], $data['formats']),
                    "$who (PHP time zone {$data['timezone']})"
                );
            }
            $this->assertSame([], self::phpErrorsSince($offset));
        } finally {
            $stmt = self::$db->prepare("UPDATE $config SET conf_value=? WHERE conf_modid=0 AND conf_name='default_TZ'");
            $stmt->bind_param('s', $siteZone);
            $stmt->execute();
            $stmt = self::$db->prepare("UPDATE $users SET timezone_offset=? WHERE uname=$admin");
            $stmt->bind_param('s', $userZone);
            $stmt->execute();
        }
    }

    // ------------------------------------------------------------ pm/readpmsg.php: Request::getHeader (X-163)

    /**
     * @return array<string, array{string|null, int}>
     */
    public static function fetchDestProvider(): array
    {
        return [
            'no header'            => [null, 1],
            'document'             => ['document', 1],
            'Document'             => ['Document', 1],
            'empty value'          => ['', 1],
            'image'                => ['image', 0],
            'iframe'               => ['iframe', 0],
            'spaces round it'      => ['  document  ', 0],
            'markup round it'      => ['<b>document</b>', 0],
        ];
    }

    #[Test]
    #[DataProvider('fetchDestProvider')]
    public function messageIsMarkedReadOnlyWhenShownAsAPage(?string $fetchDest, int $read): void
    {
        $subject = 'CR read ' . bin2hex(random_bytes(4));
        $msgId   = self::insertMessage($subject);
        $offset  = self::serverLogSize();

        $page = self::request('/modules/pm/readpmsg.php?msg_id=' . $msgId, null, [], $fetchDest === null ? [] : ['Sec-Fetch-Dest: ' . $fetchDest]);

        $this->assertStringContainsString($subject, $page['body'], 'The message is shown: ' . self::text($page['body']));
        $this->assertSame($read, self::readFlag($msgId));
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    // ------------------------------------------------------------ pm/pmlite.php: Request::getBool, getCmd, getInt, getString (X-209)

    /**
     * @return array<string, array{string, string}>
     */
    public static function pmliteJumpProvider(): array
    {
        return [
            'send'                    => ['send=1', '~^pmlite\.php\?refresh=\d+&send=1$~'],
            'send=yes'                => ['send=yes', '~^pmlite\.php\?refresh=\d+&send=1$~'],
            'send=0'                  => ['send=0', '~^pmlite\.php\?refresh=\d+$~'],
            'send as an array'        => ['send[]=1', '~^pmlite\.php\?refresh=\d+$~'],
            'send2 with a user'       => ['send2=1&to_userid=7', '~^pmlite\.php\?refresh=\d+&send2=1&to_userid=7$~'],
            'user id with letters'    => ['send2=1&to_userid=7abc', '~^pmlite\.php\?refresh=\d+&send2=1&to_userid=7$~'],
            'negative user id'        => ['send2=1&to_userid=-4', '~^pmlite\.php\?refresh=\d+&send2=1&to_userid=-4$~'],
            'reply'                   => ['reply=1&msg_id=3', '~^pmlite\.php\?refresh=\d+&reply=1&msg_id=3$~'],
            'send wins over reply'    => ['send=1&reply=1&msg_id=3', '~^pmlite\.php\?refresh=\d+&send=1$~'],
            'nothing'                 => ['', '~^pmlite\.php\?refresh=\d+$~'],
            'refresh empty'           => ['refresh=&send=1', '~^pmlite\.php\?refresh=\d+&send=1$~'],
            'op=submit only by POST'  => ['op=submit&send=1', '~^pmlite\.php\?refresh=\d+&send=1$~'],
        ];
    }

    #[Test]
    #[DataProvider('pmliteJumpProvider')]
    public function pmliteJumpsToARefreshAddressFirst(string $query, string $location): void
    {
        $offset = self::serverLogSize();
        $page   = self::request('/modules/pm/pmlite.php' . ($query === '' ? '' : '?' . $query));

        $this->assertMatchesRegularExpression('~ 302 ~', $page['status']);
        $this->assertMatchesRegularExpression('~^Location: ~mi', $page['headers']);
        preg_match('~^Location: (.*)$~mi', $page['headers'], $match);
        $this->assertMatchesRegularExpression($location, trim($match[1] ?? ''));
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    #[Test]
    public function pmliteShowsTheFormForTheChosenUser(): void
    {
        $offset = self::serverLogSize();
        $page   = self::request('/modules/pm/pmlite.php?refresh=1&send2=1&to_userid=1');
        self::capture('pmlite-send2', $page['body']);

        $this->assertMatchesRegularExpression('~<input[^>]+name=["\']to_userid["\'][^>]*value=["\']1["\']~', $page['body']);
        $this->assertMatchesRegularExpression('~<input[^>]+name=["\']op["\'][^>]*value=["\']submit["\']~', $page['body']);
        // pm_pmlite.tpl prints $to_username, which this path never assigns: the "To:" cell stays empty.
        $this->assertMatchesRegularExpression("~To: </td>\\s*<td class='even txtleft'></td>~", $page['body']);
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    #[Test]
    public function pmliteSubmitStoresTheMessage(): void
    {
        $form    = self::request('/modules/pm/pmlite.php?refresh=1&send2=1&to_userid=1');
        $subject = 'CR submit ' . bin2hex(random_bytes(4));
        $body    = 'Submitted text ' . bin2hex(random_bytes(4));
        $before  = self::rowCount('priv_msgs');
        $offset  = self::serverLogSize();

        $page = self::request('/modules/pm/pmlite.php', self::token($form['body']) + ['op' => 'SUBMIT', 'to_userid' => '1', 'subject' => $subject, 'message' => $body, 'msg_image' => '']);

        $this->assertSame($before + 1, self::rowCount('priv_msgs'), self::text($page['body']));
        $messages = self::$db->query('SELECT msg_text FROM `' . self::$prefix . "_priv_msgs` WHERE subject='" . self::$db->real_escape_string($subject) . "' AND to_userid=1")->fetch_all();
        $this->assertSame([[$body]], $messages);
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    // ------------------------------------------------------------ ajaxfineupload.php: fineavatar/fineim handlers, Request::getArray (X-212)
    //                                                               and SystemFineUploadHandler, Filesystem::extension (X-226)

    #[Test]
    public function avatarUploadStoresTheImageAndItsRecord(): void
    {
        $jwt    = self::uploadToken('/modules/system/admin.php?fct=avatars&op=multiupload');
        $before = self::rowCount('avatar');
        $offset = self::serverLogSize();

        $result = self::upload($jwt, 'cra1', 'cr_avatar-one.gif');

        $this->assertSame(['success' => true, 'uuid' => 'cra1', 'uploadName' => 'cr_avatar-one.gif'], $result);
        $this->assertSame($before + 1, self::rowCount('avatar'));
        $row = self::$db->query('SELECT avatar_file, avatar_name, avatar_mimetype, avatar_type FROM `' . self::$prefix . '_avatar` ORDER BY avatar_id DESC LIMIT 1')->fetch_assoc();
        $this->assertMatchesRegularExpression('~^avatars/savt[0-9a-f]{13}\.gif$~', $row['avatar_file']);
        $this->assertSame(['cr avatar one', 'image/gif', 's'], [$row['avatar_name'], $row['avatar_mimetype'], $row['avatar_type']]);
        $this->assertSame(base64_decode(self::GIF_BASE64), file_get_contents(self::$docroot . '/uploads/' . $row['avatar_file']));
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    #[Test]
    public function avatarUploadWithANulInTheNameIsRejected(): void
    {
        $jwt    = self::uploadToken('/modules/system/admin.php?fct=avatars&op=multiupload');
        $before = self::rowCount('avatar');
        $offset = self::serverLogSize();

        $result = self::upload($jwt, 'cra2', "cr.php\0.gif");

        $this->assertSame(['success' => false, 'error' => 'Upload rejected.', 'preventRetry' => true], $result);
        $this->assertSame($before, self::rowCount('avatar'));
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    /**
     * The handlers keep their chunks in the relative folder "chunks", which the site does
     * not have, so a chunked upload stops at that check once the name checks have passed.
     */
    #[Test]
    public function chunkedAvatarUploadWithANulInTheNameReachesTheChunkFolderCheck(): void
    {
        $jwt    = self::uploadToken('/modules/system/admin.php?fct=avatars&op=multiupload');
        $before = self::rowCount('avatar');
        $offset = self::serverLogSize();

        $result = self::upload($jwt, 'cra3', "cr.php\0.gif", ['qqtotalparts' => '2', 'qqpartindex' => '0']);

        $this->assertSame(['error' => "Server error. Chunks directory isn't writable or executable.", 'uploadName' => null], $result);
        $this->assertSame($before, self::rowCount('avatar'));
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function storeTypeProvider(): array
    {
        return ['folder' => ['file'], 'database' => ['db']];
    }

    #[Test]
    #[DataProvider('storeTypeProvider')]
    public function imageUploadStoresTheImageAndItsRecord(string $storeType): void
    {
        $imgcat = self::imageCategory($storeType);
        $jwt    = self::uploadToken('/modules/system/admin.php?fct=images&op=multiupload&imgcat_id=' . $imgcat);
        $offset = self::serverLogSize();

        $result = self::upload($jwt, 'cri' . $storeType, 'cr_image-one.gif');

        $row = self::$db->query('SELECT image_id, image_name, image_nicename, image_mimetype FROM `' . self::$prefix . '_image` WHERE imgcat_id=' . $imgcat)->fetch_assoc();
        $this->assertIsArray($row, json_encode($result));
        $this->assertSame(['success' => true, 'uuid' => 'cri' . $storeType, 'image_id' => (int) $row['image_id'], 'name' => 'cr image one', 'uploadName' => 'cr_image-one.gif'], $result);
        $this->assertSame(['cr image one', 'image/gif'], [$row['image_nicename'], $row['image_mimetype']]);
        if ($storeType === 'db') {
            $body = self::$db->query('SELECT image_body FROM `' . self::$prefix . '_imagebody` WHERE image_id=' . (int) $row['image_id'])->fetch_row()[0] ?? null;
            $this->assertSame(base64_decode(self::GIF_BASE64), $body);
        } else {
            $this->assertMatchesRegularExpression('~^images/img[0-9a-f]{13}\.gif$~', $row['image_name']);
            $this->assertSame(base64_decode(self::GIF_BASE64), file_get_contents(self::$docroot . '/uploads/' . $row['image_name']));
        }
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    /**
     * The "no PHP errors" assertions can fail: a PHP warning and an error XOOPS hides from
     * the requester both reach phpErrorsSince(). A warning inside a page that loaded
     * common.php does not: with debug mode off XOOPS sets error_reporting(0), so that
     * probe runs without the bootstrap.
     */
    #[Test]
    public function phpErrorsSinceSeesAWarningAndAHiddenFatal(): void
    {
        $probes = [
            'cr_log_probe_warning' => "<?php\n\$probe = [];\necho \$probe['cr_log_probe_warning'];\n",
            'cr_log_probe_fatal'   => "<?php\ninclude __DIR__ . '/mainfile.php';\nthrow new \\RuntimeException('cr_log_probe_fatal');\n",
        ];
        foreach ($probes as $marker => $code) {
            $file = '/' . $marker . '.php';
            file_put_contents(self::$docroot . $file, $code);
            $offset = self::serverLogSize();
            self::request($file);
            $errors = self::phpErrorsSince($offset);
            unlink(self::$docroot . $file);
            $this->assertNotEmpty(preg_grep('/' . $marker . '/', $errors), $marker . ': ' . implode("\n", $errors) . "\n" . self::serverLogTail());
        }
    }

    /**
     * A page whose MySQL connect fails leaves the MySQL error number in server.log: core
     * keeps only "Unable to connect to database", so the server's prepend file logs it.
     */
    #[Test]
    public function aFailedConnectInAPageLogsTheMySqlErrorNumber(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        $this->assertIsResource($socket, 'Cannot reserve a port');
        $closed = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $file = '/cr_connect_probe.php';
        file_put_contents(self::$docroot . $file, "<?php\nmysqli_report(MYSQLI_REPORT_OFF);\n@new mysqli('127.0.0.1', 'none', 'none', 'none', $closed);\n");
        $offset = self::serverLogSize();
        self::request($file);
        self::request('/user.php');
        usleep(100000);
        $log = (string) file_get_contents(self::$temp . '/server.log', false, null, $offset);
        unlink(self::$docroot . $file);
        $this->assertSame(1, preg_match_all('~Test site: MySQL connect error \((\d+)\) .+ for /cr_connect_probe\.php\r?$~m', $log, $match), $log);
        $this->assertNotSame('0', $match[1][0]);
        $this->assertStringNotContainsString('for /user.php', $log);
    }

    // ------------------------------------------------------------ site

    private static function buildSite(): void
    {
        foreach (['mysqli', 'dom'] as $extension) {
            if (!extension_loaded($extension)) {
                throw new RuntimeException("Missing extension: $extension");
            }
        }
        $source        = dirname(__DIR__, 4) . '/htdocs';
        self::$prefix  = 'core_replacement_' . bin2hex(random_bytes(8));
        self::$temp    = str_replace('\\', '/', sys_get_temp_dir()) . '/' . self::$prefix;
        self::$docroot = self::$temp . '/htdocs';
        mkdir(self::$temp, 0700);
        self::copyTree($source, self::$docroot);
        foreach (['data', 'data/data', 'data/configs', 'data/caches', 'data/caches/smarty_compile', 'data/caches/smarty_cache', 'data/caches/xoops_cache', 'data/logs'] as $dir) {
            mkdir(self::$temp . '/' . $dir, 0700);
        }
        copy($source . '/install/include/license.dist.php', self::$temp . '/data/data/license.php');
        mkdir(self::$docroot . '/cr-probe', 0700);
        foreach (['blocks.php', 'format-date.php'] as $probe) {
            self::check(copy(dirname(__DIR__, 3) . '/fixtures/core-replacement/probes/' . $probe, self::$docroot . '/cr-probe/' . $probe), 'Cannot copy probe ' . $probe);
        }

        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        self::check(is_resource($socket), 'Cannot reserve an HTTP port');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        self::$siteUrl = 'http://' . $address;

        $main = (string) file_get_contents($source . '/mainfile.dist.php');
        foreach (['XOOPS_ROOT_PATH' => self::$docroot, 'XOOPS_PATH' => str_replace('\\', '/', (string) realpath($source . '/xoops_lib')), 'XOOPS_VAR_PATH' => self::$temp . '/data', 'XOOPS_URL' => self::$siteUrl] as $key => $value) {
            $main = (string) preg_replace('/define\(\'' . $key . '\', \'[^\']*\'\);/', 'define(' . var_export($key, true) . ', ' . var_export($value, true) . ');', $main);
        }
        file_put_contents(self::$docroot . '/mainfile.php', $main);
        $host   = getenv('XOOPS_2FA_TEST_HOST') ?: '127.0.0.1';
        $port   = getenv('XOOPS_2FA_TEST_PORT') ?: '3306';
        $user   = getenv('XOOPS_2FA_TEST_USER') ?: 'root';
        $pass   = getenv('XOOPS_2FA_TEST_PASSWORD') ?: '';
        $name   = (string) getenv('XOOPS_2FA_TEST_DATABASE');
        $secure = "<?php\n";
        foreach (['XOOPS_DB_TYPE' => 'mysql', 'XOOPS_DB_CHARSET' => 'utf8mb4', 'XOOPS_DB_PREFIX' => self::$prefix, 'XOOPS_DB_HOST' => $host . ':' . $port, 'XOOPS_DB_USER' => $user, 'XOOPS_DB_PASS' => $pass, 'XOOPS_DB_NAME' => $name, 'XOOPS_DB_PCONNECT' => 0] as $key => $value) {
            $secure .= 'define(' . var_export($key, true) . ', ' . var_export($value, true) . ");\n";
        }
        file_put_contents(self::$temp . '/data/data/secure.php', $secure);

        self::$db = new mysqli($host, $user, $pass, $name, (int) $port);
        self::$db->set_charset('utf8mb4');

        $seed = proc_open([PHP_BINARY, dirname(__DIR__, 3) . '/fixtures/core-replacement/seed.php'], [['pipe', 'r'], ['file', self::$temp . '/seed.log', 'w'], ['file', self::$temp . '/seed.log', 'a']], $pipes, self::$docroot, ['XOOPS_CR_HTTP_ROOT' => self::$docroot] + getenv(), ['create_no_window' => true]);
        self::check(is_resource($seed), 'Could not start the installer seed');
        fclose($pipes[0]);
        $exit    = proc_close($seed);
        $seedLog = (string) file_get_contents(self::$temp . '/seed.log');
        self::check($exit === 0 && str_contains($seedLog, 'Installed shipped schema and seed data'), 'Seed failed: ' . $seedLog);

        // The administrator shows a webmaster address to guests; it holds quotes and an ampersand.
        $stmt  = self::$db->prepare('UPDATE `' . self::$prefix . '_users` SET email=?, user_viewemail=1 WHERE uname=?');
        $email = self::ADMIN_EMAIL;
        $admin = self::ADMIN_USER;
        $stmt->bind_param('ss', $email, $admin);
        self::check($stmt->execute(), 'Could not set the administrator address');

        // PHP's errors go to server.log through error_log: without it PHP writes to php.ini's
        // error_log, where there is one, and phpErrorsSince() reads a log that never receives an
        // error. The server's own request lines go to access.log: on Windows two writers to one
        // file overwrite each other's lines.
        touch(self::$temp . '/server.log');
        // A failed connect inside a page leaves only "Unable to connect to database": core drops
        // the MySQL error number. The prepend file logs it to server.log at the end of such a
        // request, then runs php.ini's own auto_prepend_file, if there is one.
        $prepend = self::$temp . '/connect-report.php';
        $code    = "<?php\nregister_shutdown_function(static function (): void {\n    if (0 !== mysqli_connect_errno()) {\n"
            . "        error_log(sprintf('Test site: MySQL connect error (%d) %s in process %d for %s', mysqli_connect_errno(), mysqli_connect_error(), getmypid(), \$_SERVER['REQUEST_URI'] ?? ''));\n    }\n});\n";
        if ((string) ini_get('auto_prepend_file') !== '') {
            $code .= 'require ' . var_export((string) ini_get('auto_prepend_file'), true) . ";\n";
        }
        file_put_contents($prepend, $code);
        self::$server = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' . self::$temp . '/server.log', '-d', 'auto_prepend_file=' . $prepend, '-d', 'error_reporting=-1', '-d', 'session.name=PHPSESSID', '-d', 'disable_functions=mail,popen', '-d', 'SMTP=127.0.0.1', '-d', 'smtp_port=1', '-S', $address, '-t', self::$docroot], [['pipe', 'r'], ['file', self::$temp . '/access.log', 'a'], ['file', self::$temp . '/access.log', 'a']], $pipes, self::$docroot, null, ['create_no_window' => true]);
        self::check(is_resource(self::$server), 'Could not start the HTTP server');
        fclose($pipes[0]);
        for ($i = 0; $i < 100; ++$i) {
            $ready = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
            if ($ready) {
                fclose($ready);
                break;
            }
            usleep(50000);
        }

        self::request('/user.php');
        self::request('/user.php', ['op' => 'login', 'uname' => self::ADMIN_USER, 'pass' => self::ADMIN_PASSWORD]);
        $adminPage = self::request('/modules/system/admin.php');
        self::check(str_contains($adminPage['body'], 'fct=modulesadmin'), 'Administrator login failed: ' . self::text($adminPage['body']));

        $confirm = self::request('/modules/system/admin.php?fct=modulesadmin&op=install&module=pm');
        $result  = self::request('/modules/system/admin.php', self::token($confirm['body']) + ['op' => 'install_ok', 'fct' => 'modulesadmin', 'module' => 'pm']);
        self::check(self::moduleId('pm') > 0, 'Module pm was not installed: ' . self::text($result['body']));
    }

    private static function copyTree(string $source, string $target): void
    {
        mkdir($target, 0700);
        foreach (new \DirectoryIterator($source) as $file) {
            if ($file->isDot() || $file->isLink()) {
                continue;
            }
            $name = $file->getFilename();
            if (in_array($name, ['xoops_lib', 'xoops_data', 'upgrade', '.git', 'node_modules', 'vendor', 'mainfile.php'], true)) {
                continue;
            }
            if ($file->isDir()) {
                self::copyTree($file->getPathname(), $target . '/' . $name);
            } elseif (in_array(strtolower($file->getExtension()), ['php', 'tpl', 'html', 'css', 'sql', 'json', 'txt', 'js', 'gif', 'png', 'jpg', 'svg', 'xml'], true)) {
                self::check(copy($file->getPathname(), $target . '/' . $name), 'Cannot copy ' . $name);
            }
        }
    }

    private static function removeTree(string $path, string $root): void
    {
        $real = realpath($path);
        if ($real === false || ($real !== $root && !str_starts_with($real, $root . DIRECTORY_SEPARATOR))) {
            return;
        }
        foreach (new \DirectoryIterator($path) as $file) {
            if ($file->isDot()) {
                continue;
            }
            if ($file->isDir() && !$file->isLink()) {
                self::removeTree($file->getPathname(), $root);
            } else {
                @chmod($file->getPathname(), 0600);
                @unlink($file->getPathname());
            }
        }
        @rmdir($path);
    }

    // ------------------------------------------------------------ HTTP

    /**
     * @param array<string, mixed>|null           $post
     * @param array<string, array{string, string}> $files   field => [file name, content]
     * @param list<string>                         $headers extra request headers
     * @return array{status: string, headers: string, body: string}
     */
    private static function request(string $path, ?array $post = null, array $files = [], array $headers = [], bool $guest = false): array
    {
        $headers = array_merge(['Connection: close', 'Referer: ' . self::$siteUrl . '/user.php'], $headers);
        if (self::$cookies !== [] && !$guest) {
            $headers[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v) => $k . '=' . $v, array_keys(self::$cookies), self::$cookies));
        }
        $content = '';
        if ($post !== null && $files === []) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $content   = http_build_query($post);
        } elseif ($post !== null) {
            $boundary  = 'cr' . bin2hex(random_bytes(8));
            $headers[] = 'Content-Type: multipart/form-data; boundary=' . $boundary;
            foreach (explode('&', http_build_query($post)) as $pair) {
                [$key, $value] = array_map('urldecode', explode('=', $pair, 2) + [1 => '']);
                $content .= "--$boundary\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n$value\r\n";
            }
            foreach ($files as $field => [$filename, $data]) {
                $type     = $filename === '' ? 'application/octet-stream' : 'image/gif';
                $content .= "--$boundary\r\nContent-Disposition: form-data; name=\"$field\"; filename=\"$filename\"\r\nContent-Type: $type\r\n\r\n$data\r\n";
            }
            $content .= "--$boundary--\r\n";
        }
        $context = stream_context_create(['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => implode("\r\n", $headers), 'content' => $content, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 60]]);
        $body    = @file_get_contents(self::$siteUrl . $path, false, $context);
        self::check(is_string($body), "HTTP request failed: $path");
        $responseHeaders = $http_response_header ?? [];
        if (!$guest) {
            foreach ($responseHeaders as $header) {
                if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $header, $match)) {
                    self::$cookies[$match[1]] = $match[2];
                }
            }
        }

        return ['status' => (string) ($responseHeaders[0] ?? ''), 'headers' => implode("\n", $responseHeaders), 'body' => $body];
    }

    /**
     * @return array<string, string>
     */
    private static function token(string $body): array
    {
        $token = [];
        if (preg_match_all('~<input[^>]+name=["\'](XOOPS_TOKEN_REQUEST)["\'][^>]*value=["\']([^"\']+)["\']~', $body, $matches, PREG_SET_ORDER)) {
            $token[$matches[0][1]] = $matches[0][2];
        }
        self::check($token !== [], 'No security token on the page: ' . self::text($body));

        return $token;
    }

    /**
     * The fine-uploader token an admin page prints into its script.
     */
    private static function uploadToken(string $page): string
    {
        $body = self::request($page)['body'];
        self::check((bool) preg_match('~"Authorization":\s*"([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)"~', $body, $match), 'No upload token on ' . $page . ': ' . self::text($body));

        return $match[1];
    }

    /**
     * Posts one GIF to the fine-uploader endpoint, as the uploader script does.
     *
     * @param array<string, string> $extra more form fields
     * @return array<string, mixed>
     */
    private static function upload(string $jwt, string $uuid, string $qqfilename, array $extra = []): array
    {
        $gif  = (string) base64_decode(self::GIF_BASE64);
        $page = self::request('/ajaxfineupload.php', ['Authorization' => $jwt, 'qquuid' => $uuid, 'qqfilename' => $qqfilename, 'qqtotalfilesize' => (string) strlen($gif)] + $extra, ['qqfile' => ['upload.gif', $gif]]);
        $data = json_decode($page['body'], true);
        self::check(is_array($data), 'Upload answer is not JSON: ' . $page['status'] . ' ' . self::text($page['body']));

        return $data;
    }

    // ------------------------------------------------------------ site state

    private static function moduleId(string $dirname): int
    {
        $stmt = self::$db->prepare('SELECT mid FROM `' . self::$prefix . '_modules` WHERE dirname=?');
        $stmt->bind_param('s', $dirname);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();

        return (int) ($row[0] ?? 0);
    }

    private static function rowCount(string $table): int
    {
        return (int) self::$db->query('SELECT COUNT(*) FROM `' . self::$prefix . '_' . $table . '`')->fetch_row()[0];
    }

    private static function insertMessage(string $subject): int
    {
        $stmt = self::$db->prepare('INSERT INTO `' . self::$prefix . "_priv_msgs` (msg_image, subject, from_userid, to_userid, msg_time, msg_text, read_msg, from_delete, from_save, to_delete, to_save) VALUES ('', ?, 1, 1, ?, 'Characterization message', 0, 1, 0, 0, 0)");
        $time = time();
        $stmt->bind_param('si', $subject, $time);
        self::check($stmt->execute(), 'Could not store a message: ' . self::$db->error);

        return (int) self::$db->insert_id;
    }

    private static function readFlag(int $msgId): int
    {
        return (int) self::$db->query('SELECT read_msg FROM `' . self::$prefix . '_priv_msgs` WHERE msg_id=' . $msgId)->fetch_row()[0];
    }

    private static function imageCategory(string $storeType): int
    {
        $stmt = self::$db->prepare('INSERT INTO `' . self::$prefix . "_imagecategory` (imgcat_name, imgcat_maxsize, imgcat_maxwidth, imgcat_maxheight, imgcat_display, imgcat_weight, imgcat_type, imgcat_storetype) VALUES (?, 100000, 200, 200, 1, 0, 'C', ?)");
        $name = 'CR ' . $storeType . ' ' . bin2hex(random_bytes(3));
        $stmt->bind_param('ss', $name, $storeType);
        self::check($stmt->execute(), 'Could not create an image category: ' . self::$db->error);

        return (int) self::$db->insert_id;
    }

    // ------------------------------------------------------------ logs and evidence

    private static function serverLogSize(): int
    {
        clearstatcache();

        return is_file(self::$temp . '/server.log') ? (int) filesize(self::$temp . '/server.log') : 0;
    }

    /**
     * The PHP errors, and the errors XOOPS hides from the requester ("XOOPS fatal error:",
     * XoopsLogger::logHiddenFatal()), that the site logged after $offset.
     *
     * @return list<string>
     */
    private static function phpErrorsSince(int $offset): array
    {
        usleep(100000);
        $log = (string) file_get_contents(self::$temp . '/server.log', false, null, $offset);
        preg_match_all('~^.*(?:PHP (?:Fatal error|Parse error|Warning|Notice|Deprecated|Strict Standards)|XOOPS fatal error:).*$~m', $log, $matches);

        return $matches[0];
    }

    private static function serverLogTail(): string
    {
        $tail = '';
        foreach (['server.log', 'access.log'] as $log) {
            if (is_file(self::$temp . '/' . $log)) {
                $tail .= "\n" . $log . ":\n" . substr((string) file_get_contents(self::$temp . '/' . $log), -3000);
            }
        }

        return $tail;
    }

    private static function capture(string $name, string $body): void
    {
        $dir = getenv('XOOPS_CR_CAPTURE_DIR');
        if (!$dir || !is_dir($dir)) {
            return;
        }
        $body = str_replace([self::$siteUrl, str_replace('/', '\/', self::$siteUrl), self::$prefix, str_replace('/', '\\', self::$docroot), self::$docroot], ['http://SITE', 'http:\/\/SITE', 'PREFIX', 'DOCROOT', 'DOCROOT'], $body);
        $body = (string) preg_replace('~(name=["\']XOOPS_TOKEN_REQUEST["\'][^>]*value=["\'])[^"\']+~', '$1TOKEN', $body);
        $body = (string) preg_replace('~\b\d{4}/\d{1,2}/\d{1,2}( \d{1,2}:\d{2})?~', 'DATE', $body);
        file_put_contents($dir . '/' . preg_replace('~[^a-z0-9.-]+~i', '_', $name) . '.html', $body);
    }

    private static function text(string $body): string
    {
        return substr(trim((string) preg_replace('~\s+~', ' ', strip_tags($body))), 0, 800);
    }

    private static function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }
}
