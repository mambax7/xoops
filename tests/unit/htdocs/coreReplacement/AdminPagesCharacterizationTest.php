<?php
/**
 * Characterization tests for the module admin pages of the 2.7.5 core replacements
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

use DOMDocument;
use DOMXPath;
use mysqli;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * Runs the module admin pages on a disposable installed site, over HTTP.
 *
 * Each test pins what a page does today, so the same test can show that a library
 * replacement leaves the behavior unchanged. The site is a copy of this tree's htdocs
 * with its own tables in the database named by XOOPS_2FA_TEST_DATABASE; without that
 * variable the tests are skipped. Set XOOPS_CR_CAPTURE_DIR to also save every admin
 * page body, normalized, for a before/after comparison.
 */
#[CoversNothing]
#[Group('core-replacement')]
final class AdminPagesCharacterizationTest extends TestCase
{
    private const ADMIN_USER     = 'cradmin';
    private const ADMIN_PASSWORD = 'test-password-only';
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

    // ------------------------------------------------------------ Xmf\Module\Admin rows

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function adminPageProvider(): array
    {
        return [
            'pm admin.php'           => ['pm', 'admin.php', 'Home'],
            'pm prune.php'           => ['pm', 'prune.php', 'Prune Messages'],
            'pm about.php'           => ['pm', 'about.php', 'About'],
            'profile index.php'      => ['profile', 'index.php', 'Home'],
            'profile user.php'       => ['profile', 'user.php', 'Users'],
            'profile category.php'   => ['profile', 'category.php', 'Categories'],
            'profile field.php'      => ['profile', 'field.php', 'Fields'],
            'profile step.php'       => ['profile', 'step.php', 'Registration Steps'],
            'profile permissions.php' => ['profile', 'permissions.php', 'Permissions'],
            'profile about.php'      => ['profile', 'about.php', 'About'],
        ];
    }

    /**
     * Every module admin page prints its navigation title: one CPbigTitle block with the
     * page's own menu entry, and no PHP error.
     */
    #[Test]
    #[DataProvider('adminPageProvider')]
    public function adminPagePrintsItsNavigationTitle(string $module, string $page, string $title): void
    {
        $offset   = self::serverLogSize();
        $response = $this->get("/modules/$module/admin/$page");
        self::capture("$module-$page", $response['body']);

        $this->assertStringContainsString(' 200', $response['status'], $response['body']);
        $this->assertSame(1, substr_count($response['body'], '<div class="CPbigTitle"'), 'one navigation title block');
        $this->assertMatchesRegularExpression(
            '~<div class="CPbigTitle" style="background-image: url\(\'' . preg_quote(self::$siteUrl, '~') . '/modules/' . $module . '/[^\']+\'\); background-repeat: no-repeat; background-position: left; padding-left: 50px;">\s*<strong>' . preg_quote($title, '~') . '</strong></div><br>~',
            $response['body'],
        );
        $this->assertSame([], self::phpErrorsSince($offset), 'PHP errors while rendering the page');
    }

    /**
     * The two About pages print the donation form for the XOOPS Foundation and the module
     * information box.
     */
    #[Test]
    #[DataProvider('aboutPageProvider')]
    public function aboutPagePrintsDonationFormAndModuleInformation(string $module, string $name): void
    {
        $body = $this->get("/modules/$module/admin/about.php")['body'];

        $this->assertSame(1, substr_count($body, '<div id="about_donate">'));
        $this->assertStringContainsString('<input name="business" type="hidden" value="xoopsfoundation@gmail.com">', $body);
        $this->assertStringContainsString('<div id="about">', $body);
        $this->assertMatchesRegularExpression('~color: #2F5376; font-weight: bold;">\s*' . preg_quote($name, '~') . ' [0-9.]+  \(\d\d/\d\d/\d{4}\)~', $body);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function aboutPageProvider(): array
    {
        return [
            'pm'      => ['pm', 'Private Messaging'],
            'profile' => ['profile', 'User Profile'],
        ];
    }

    /**
     * The two module index pages print the menu icons after the navigation.
     */
    #[Test]
    #[DataProvider('indexPageProvider')]
    public function indexPagePrintsMenuIconsAfterTheNavigation(string $module, string $page, string $link): void
    {
        $body = $this->get("/modules/$module/admin/$page")['body'];

        $title = strpos($body, '<div class="CPbigTitle"');
        $icons = strpos($body, '<div class="rmmenuicon">');
        $this->assertNotFalse($title);
        $this->assertNotFalse($icons);
        $this->assertGreaterThan($title, $icons, 'menu icons follow the navigation title');
        $this->assertStringContainsString('<a href="../' . $link . '"', $body);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function indexPageProvider(): array
    {
        return [
            'pm admin.php'      => ['pm', 'admin.php', 'admin/prune.php'],
            'profile index.php' => ['profile', 'index.php', 'admin/field.php'],
        ];
    }

    /**
     * The Profile list pages print their "add" button after the navigation.
     */
    #[Test]
    #[DataProvider('buttonPageProvider')]
    public function listPagePrintsItsAddButtonAfterTheNavigation(string $page, string $link, string $label): void
    {
        $body = $this->get("/modules/profile/admin/$page")['body'];

        $title   = strpos($body, '<div class="CPbigTitle"');
        $buttons = strpos($body, '<div class="xo-buttons">');
        $this->assertNotFalse($title);
        $this->assertNotFalse($buttons);
        $this->assertGreaterThan($title, $buttons, 'buttons follow the navigation title');
        $this->assertStringContainsString("<a class='ui-corner-all tooltip' href='$link' title='$label' >", $body);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function buttonPageProvider(): array
    {
        return [
            'category.php' => ['category.php', 'category.php?op=new', 'Add Category'],
            'field.php'    => ['field.php', 'field.php?op=new', 'Add Field'],
            'step.php'     => ['step.php', 'step.php?op=new', 'Add Step'],
            'user.php'     => ['user.php', 'user.php?op=new', 'Add User'],
        ];
    }

    // ------------------------------------------------------------ Xmf\Request::getArray rows (FILES)

    /**
     * @return array<string, array{string, string, string, string, string, array<string, string>}>
     */
    public static function uploadFormProvider(): array
    {
        return [
            // fct, token page op, save op, file field, table, other fields
            'avatars'  => ['avatars', 'list', 'save', 'avatar_file', 'avatar', ['avatar_name' => 'cr avatar', 'avatar_weight' => '0', 'avatar_display' => '1', 'avatar_id' => '0']],
            'smilies'  => ['smilies', 'new_smilie', 'save_smilie', 'smile_url', 'smiles', ['code' => ':cr:', 'emotion' => 'cr smilie', 'display' => '1']],
            'userrank' => ['userrank', 'userrank_new', 'userrank_save', 'rank_image', 'ranks', ['rank_title' => 'cr rank', 'rank_min' => '0', 'rank_max' => '0', 'rank_special' => '1']],
        ];
    }

    /**
     * A form whose file field is posted empty saves the record with the image picked
     * from the folder, and uploads nothing.
     *
     * @param array<string, string> $fields
     */
    #[Test]
    #[DataProvider('uploadFormProvider')]
    public function emptyFileFieldSavesTheSelectedImage(string $fct, string $tokenOp, string $saveOp, string $field, string $table, array $fields): void
    {
        $folder = self::uploadFolder($fct);
        $before = self::rowCount($table);
        $files  = self::folderListing($folder);

        $response = $this->postForm($fct, $tokenOp, ['op' => $saveOp, $field => 'blank.gif'] + $fields, [$field => ['', '']]);

        $this->assertSame($before + 1, self::rowCount($table), 'one record saved: ' . self::text($response['body']));
        $this->assertSame("$folder/blank.gif", self::lastImage($table));
        $this->assertSame($files, self::folderListing($folder), 'no file uploaded');
        $this->assertStringNotContainsString('errorMsg', $response['body']);
    }

    /**
     * A form with a real image uploads it under the page's prefix and saves the record
     * with the uploaded file. The avatar column holds 30 characters, so the stored avatar
     * path is cut there.
     *
     * @param array<string, string> $fields
     */
    #[Test]
    #[DataProvider('uploadFormProvider')]
    public function uploadedFileIsSavedWithTheRecord(string $fct, string $tokenOp, string $saveOp, string $field, string $table, array $fields): void
    {
        $folder = self::uploadFolder($fct);
        $before = self::rowCount($table);
        $files  = self::folderListing($folder);

        $response = $this->postForm($fct, $tokenOp, ['op' => $saveOp, $field => 'blank.gif'] + $fields, [$field => ['cr.gif', base64_decode(self::GIF_BASE64)]]);

        $this->assertSame($before + 1, self::rowCount($table), 'one record saved: ' . self::text($response['body']));
        $added = array_values(array_diff(self::folderListing($folder), $files));
        $this->assertCount(1, $added, 'one file uploaded');
        $prefix = ['avatars' => 'savt', 'smilies' => 'smil', 'ranks' => 'rank'][$folder];
        $this->assertMatchesRegularExpression('~^' . $prefix . '[0-9a-f.]+\.gif$~', $added[0]);
        $width = ['avatar' => 30, 'smiles' => 100, 'ranks' => 255][$table];
        $this->assertSame(substr("$folder/{$added[0]}", 0, $width), self::lastImage($table));
        $this->assertStringNotContainsString('errorMsg', $response['body']);
    }

    /**
     * A form posted without the file field at all is treated as an upload attempt: the
     * uploader finds no file, the page shows its error and saves nothing, although an
     * image was picked from the folder.
     *
     * @param array<string, string> $fields
     */
    #[Test]
    #[DataProvider('uploadFormProvider')]
    public function missingFileFieldIsAnUploadErrorAndSavesNothing(string $fct, string $tokenOp, string $saveOp, string $field, string $table, array $fields): void
    {
        $folder = self::uploadFolder($fct);
        $before = self::rowCount($table);
        $files  = self::folderListing($folder);

        $response = $this->postForm($fct, $tokenOp, ['op' => $saveOp, $field => 'blank.gif'] + $fields, []);

        $this->assertSame($before, self::rowCount($table), 'nothing saved: ' . self::text($response['body']));
        $this->assertSame($files, self::folderListing($folder), 'no file uploaded');
        $this->assertStringContainsString('errorMsg', $response['body']);
    }

    // ------------------------------------------------------------ Xmf\FilterInput::clean row

    /**
     * The rename confirmation shows the new module name cleaned of markup, trimmed and
     * HTML-escaped; the submit stores the cleaned name.
     */
    #[Test]
    public function moduleRenameCleansTheNewName(): void
    {
        $mid     = self::moduleId('pm');
        $oldname = self::moduleName($mid);
        $newname = "  <b>Private</b> Mail &amp; <script>alert(1)</script>\"Co\" O'Neil <a href=\"x\">link</a>  ";

        $token    = self::token($this->get('/modules/system/admin.php?fct=modulesadmin')['body']);
        $response = $this->post('/modules/system/admin.php?fct=modulesadmin', $token + ['op' => 'confirm', 'module' => [$mid], 'oldname' => [$mid => $oldname], 'newname' => [$mid => $newname]]);
        self::capture('modulesadmin-confirm', $response['body']);

        $this->assertStringContainsString(
            '<input type="hidden" name="newname[' . $mid . ']" value="Private Mail &amp; alert(1)&quot;Co&quot; O&apos;Neil link"/>',
            $response['body'],
        );

        $token = self::token($response['body']);
        $this->post('/modules/system/admin.php?fct=modulesadmin', $token + ['op' => 'submit', 'module' => [$mid], 'oldname' => [$mid => $oldname], 'newname' => [$mid => $newname]]);
        try {
            $this->assertSame('Private Mail & alert(1)"Co" O\'Neil link', self::moduleName($mid));
        } finally {
            $stmt = self::$db->prepare('UPDATE `' . self::$prefix . '_modules` SET name=? WHERE mid=?');
            $stmt->bind_param('si', $oldname, $mid);
            $stmt->execute();
        }
    }

    // ------------------------------------------------------------ tplsets/jquery.php rows

    /**
     * The template tree lists sub-folders, then only the files whose last extension is
     * html, htm, css or tpl in any case, each with that extension in lower case.
     */
    #[Test]
    public function templateTreeListsOnlyTemplateFilesWithTheirLowerCaseExtension(): void
    {
        $dir = self::$docroot . '/themes/crfixture';
        mkdir($dir . '/sub', 0700, true);
        foreach (['Upper.TPL', 'plain.tpl', 'page.HTML', 'old.htm', 'style.Css', 'noext', '.hidden', '.tpl', 'double.tpl.bak', 'archive.tar.tpl', 'ünïcode.tpl', 'readme.txt', 'index.html', 'script.php'] as $name) {
            file_put_contents($dir . '/' . $name, 'x');
        }

        $response = $this->post('/modules/system/admin/tplsets/jquery.php', ['op' => 'TPLS_display_folder', 'dir' => 'crfixture']);
        self::capture('tplsets-jquery', $response['body']);

        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $response['body']);
        $xpath   = new DOMXPath($dom);
        $entries = [];
        foreach ($xpath->query('//ul[@class="jqueryFileTree"]/li') as $li) {
            $a         = $xpath->query('a', $li)->item(0);
            $entries[] = $li->getAttribute('class') . ' ' . $a->textContent . ' ' . ($a->getAttribute('onclick') ?: $a->getAttribute('rel'));
        }
        $this->assertSame([
            'directory collapsed sub crfixture/sub/',
            'file ext_tpl .tpl tpls_edit_file("crfixture\/.tpl", "tpl");',
            'file ext_tpl archive.tar.tpl tpls_edit_file("crfixture\/archive.tar.tpl", "tpl");',
            'file ext_htm old.htm tpls_edit_file("crfixture\/old.htm", "htm");',
            'file ext_html page.HTML tpls_edit_file("crfixture\/page.HTML", "html");',
            'file ext_tpl plain.tpl tpls_edit_file("crfixture\/plain.tpl", "tpl");',
            'file ext_css style.Css tpls_edit_file("crfixture\/style.Css", "css");',
            'file ext_tpl Upper.TPL tpls_edit_file("crfixture\/Upper.TPL", "tpl");',
            // json_encode() writes the two non-ASCII letters as backslash-u escapes; chr(92) is the backslash.
            'file ext_tpl ünïcode.tpl tpls_edit_file("crfixture\/' . chr(92) . 'u00fcn' . chr(92) . 'u00efcode.tpl", "tpl");',
        ], $entries);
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
        $seedLog = '';
        $exit    = proc_close($seed);
        $seedLog = (string) file_get_contents(self::$temp . '/seed.log');
        self::check($exit === 0 && str_contains($seedLog, 'Installed shipped schema and seed data'), 'Seed failed: ' . $seedLog);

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
        $admin = self::request('/modules/system/admin.php');
        self::check(str_contains($admin['body'], 'fct=modulesadmin'), 'Administrator login failed: ' . self::text($admin['body']));

        foreach (['pm', 'profile'] as $module) {
            $confirm = self::request('/modules/system/admin.php?fct=modulesadmin&op=install&module=' . $module);
            $result  = self::request('/modules/system/admin.php', self::token($confirm['body']) + ['op' => 'install_ok', 'fct' => 'modulesadmin', 'module' => $module]);
            self::check(self::moduleId($module) > 0, "Module $module was not installed: " . self::text($result['body']));
        }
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
     * @return array{status: string, headers: string, body: string}
     */
    private function get(string $path): array
    {
        return self::request($path);
    }

    /**
     * @param array<string, mixed> $post
     * @return array{status: string, headers: string, body: string}
     */
    private function post(string $path, array $post): array
    {
        return self::request($path, $post);
    }

    /**
     * Posts a System admin form with a fresh token from the page that shows it.
     *
     * @param array<string, string>               $fields
     * @param array<string, array{string, string}> $files field => [file name, content]
     * @return array{status: string, headers: string, body: string}
     */
    private function postForm(string $fct, string $tokenOp, array $fields, array $files): array
    {
        $page  = self::request("/modules/system/admin.php?fct=$fct&op=$tokenOp");
        $token = self::token($page['body']);

        return self::request("/modules/system/admin.php?fct=$fct", $token + $fields, $files);
    }

    /**
     * @param array<string, mixed>|null           $post
     * @param array<string, array{string, string}> $files
     * @return array{status: string, headers: string, body: string}
     */
    private static function request(string $path, ?array $post = null, array $files = []): array
    {
        $headers = ['Connection: close', 'Referer: ' . self::$siteUrl . '/user.php'];
        if (self::$cookies !== []) {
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
        foreach ($responseHeaders as $header) {
            if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $header, $match)) {
                self::$cookies[$match[1]] = $match[2];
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

    // ------------------------------------------------------------ site state

    private static function moduleId(string $dirname): int
    {
        $stmt = self::$db->prepare('SELECT mid FROM `' . self::$prefix . '_modules` WHERE dirname=?');
        $stmt->bind_param('s', $dirname);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();

        return (int) ($row[0] ?? 0);
    }

    private static function moduleName(int $mid): string
    {
        $result = self::$db->query('SELECT name FROM `' . self::$prefix . '_modules` WHERE mid=' . $mid);

        return (string) ($result->fetch_row()[0] ?? '');
    }

    private static function rowCount(string $table): int
    {
        return (int) self::$db->query('SELECT COUNT(*) FROM `' . self::$prefix . '_' . $table . '`')->fetch_row()[0];
    }

    private static function lastImage(string $table): string
    {
        $column = ['avatar' => 'avatar_file', 'smiles' => 'smile_url', 'ranks' => 'rank_image'][$table];
        $key    = ['avatar' => 'avatar_id', 'smiles' => 'id', 'ranks' => 'rank_id'][$table];

        return (string) self::$db->query("SELECT `$column` FROM `" . self::$prefix . '_' . $table . "` ORDER BY `$key` DESC LIMIT 1")->fetch_row()[0];
    }

    private static function uploadFolder(string $fct): string
    {
        return ['avatars' => 'avatars', 'smilies' => 'smilies', 'userrank' => 'ranks'][$fct];
    }

    /**
     * @return list<string>
     */
    private static function folderListing(string $folder): array
    {
        $names = array_values(array_diff((array) scandir(self::$docroot . '/uploads/' . $folder), ['.', '..']));
        sort($names);

        return $names;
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
        $body = str_replace([self::$siteUrl, self::$prefix, str_replace('/', '\\', self::$docroot), self::$docroot], ['http://SITE', 'PREFIX', 'DOCROOT', 'DOCROOT'], $body);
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
