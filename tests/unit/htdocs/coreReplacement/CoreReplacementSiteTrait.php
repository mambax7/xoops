<?php
/**
 * A disposable installed site for the core-replacement characterization tests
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
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Throwable;

/**
 * Builds a copy of this tree's htdocs with its own tables in the database named by
 * XOOPS_2FA_TEST_DATABASE, serves it with PHP's built-in server and logs the
 * administrator in. Without that variable every test of the class is skipped.
 *
 * This is the harness of AdminPagesCharacterizationTest and FrontEndCharacterizationTest
 * in one place; those two keep their own copy. A class that uses the trait implements
 * afterSeed() for its own data, written before the server starts.
 */
trait CoreReplacementSiteTrait
{
    private static string $adminUser     = 'cradmin';
    private static string $adminPassword = 'test-password-only';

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

    /**
     * Writes the class's own data once the tables are seeded, before the server starts.
     */
    abstract protected static function afterSeed(): void;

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
        try {
            if (self::$db instanceof mysqli) {
                $result = self::$db->query("SHOW TABLES LIKE '" . self::$db->real_escape_string(self::$prefix) . "\\_%'");
                $tables = $result ? array_column($result->fetch_all(), 0) : [];
                self::$db->query('SET FOREIGN_KEY_CHECKS=0');
                foreach ($tables as $table) {
                    self::$db->query('DROP TABLE IF EXISTS `' . $table . '`');
                }
                self::$db->close();
            }
        } finally {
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
        $exit    = proc_close($seed);
        $seedLog = (string) file_get_contents(self::$temp . '/seed.log');
        self::check($exit === 0 && str_contains($seedLog, 'Installed shipped schema and seed data'), 'Seed failed: ' . $seedLog);

        static::afterSeed();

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
        $probe = '/ready.txt';
        $nonce = bin2hex(random_bytes(16));
        self::check(file_put_contents(self::$docroot . $probe, $nonce) === strlen($nonce), 'Cannot write site probe');
        $context = stream_context_create(['http' => ['timeout' => 0.2, 'follow_location' => 0]]);
        $ready = false;
        try {
            for ($i = 0; $i < 100; ++$i) {
                self::check(proc_get_status(self::$server)['running'], 'HTTP server exited during startup');
                if (@file_get_contents(self::$siteUrl . $probe, false, $context) === $nonce) {
                    $ready = true;
                    break;
                }
                usleep(50000);
            }
        } finally {
            unlink(self::$docroot . $probe);
        }
        self::check($ready && proc_get_status(self::$server)['running'], 'Disposable HTTP site did not start');

        self::request('/user.php');
        self::request('/user.php', ['op' => 'login', 'uname' => self::$adminUser, 'pass' => self::$adminPassword]);
        $adminPage = self::request('/modules/system/admin.php');
        self::check(str_contains($adminPage['body'], 'fct=modulesadmin'), 'Administrator login failed: ' . self::text($adminPage['body']));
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

    /**
     * @param array<string, mixed>|null $post
     * @param list<string>              $headers extra request headers
     * @return array{status: string, headers: string, body: string}
     */
    private static function request(string $path, ?array $post = null, array $headers = [], bool $guest = false): array
    {
        $headers = array_merge(['Connection: close', 'Referer: ' . self::$siteUrl . '/user.php'], $headers);
        if (self::$cookies !== [] && !$guest) {
            $headers[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v) => $k . '=' . $v, array_keys(self::$cookies), self::$cookies));
        }
        $content = '';
        if ($post !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $content   = http_build_query($post);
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
     * The value of a response header, or '' when the response has none.
     */
    private static function header(array $page, string $name): string
    {
        return preg_match('/^' . preg_quote($name, '/') . ':\s*(.*)$/mi', $page['headers'], $match) ? trim($match[1]) : '';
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
