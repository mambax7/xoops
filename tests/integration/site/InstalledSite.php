<?php
/**
 * Installed-site fixture: a seeded copy of the core served by PHP's built-in server
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   core
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 * @since     2.7.5
 */
declare(strict_types=1);

/**
 * One disposable installed site for an HTTP integration run.
 *
 * The shipped schema and seed data go into the database named by
 * XOOPS_2FA_TEST_DATABASE under a random table prefix, and the core is copied
 * into a private temporary docroot that reuses the installed vendor directory
 * read-only. A local PHP server then runs the real mainfile, common bootstrap,
 * controllers and templates; sessions are stored in MySQL.
 *
 * A cookie jar is a plain name => value array owned by the caller, so a run
 * can keep as many independent clients as it needs. stop() removes only the
 * generated tables and the private temporary directory, and is safe to call
 * from a finally block whether or not start() completed.
 */
final class InstalledSite
{
    /** Table prefix and temporary directory name. seed.php accepts no other shape. */
    public readonly string $prefix;
    /** Private temporary root holding the docroot, data directory and logs. */
    public readonly string $temp;
    /** Docroot of the copied site. */
    public readonly string $docroot;
    /** Base URL of the local server, without a trailing slash. */
    public readonly string $url;
    /** The source htdocs of this checkout. */
    public readonly string $source;

    private ?mysqli $db = null;
    /** @var resource|null */
    private $server = null;
    /** @var list<string> */
    private array $tables = [];
    /** The resolved path of $temp, recorded when start() created it; '' until then. stop() removes nothing outside it. */
    private string $ownedRoot = '';
    /** @var array<string, int> bytes of each log file newProblems() has read */
    private array $logOffsets = [];

    /**
     * Reserves a port and names the run; nothing is created until start().
     *
     * @param string $stem lowercase name of the calling harness, part of the prefix
     *
     * @throws RuntimeException when the stem is not lowercase letters or no port is free
     */
    public function __construct(string $stem)
    {
        if (preg_match('/^[a-z]+$/', $stem) !== 1) {
            throw new RuntimeException('The site stem must be lowercase letters');
        }
        $this->source  = dirname(__DIR__, 3) . '/htdocs';
        $this->prefix  = $stem . '_http_' . bin2hex(random_bytes(8));
        $this->temp    = str_replace('\\', '/', sys_get_temp_dir()) . '/' . $this->prefix;
        $this->docroot = $this->temp . '/htdocs';
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if (!is_resource($socket)) {
            throw new RuntimeException('Cannot reserve HTTP port');
        }
        $this->url = 'http://' . stream_socket_get_name($socket, false);
        fclose($socket);
    }

    /**
     * Copies the core, installs and seeds the database, and starts the server.
     *
     * @param array<string, mixed> $xoopsConfig  contents of xoops_data/configs/xoopsconfig.php
     * @param bool                 $recordErrors write every PHP error to the core debug log
     *                                           (xoops_data/data/debug.php, file log only,
     *                                           nothing displayed), so newProblems() sees
     *                                           warnings, notices and deprecations too
     *
     * @return void
     *
     * @throws RuntimeException when any step fails
     */
    public function start(array $xoopsConfig = [], bool $recordErrors = false): void
    {
        foreach (['mysqli', 'sodium', 'dom'] as $extension) {
            if (!extension_loaded($extension)) {
                throw new RuntimeException("Missing extension: $extension");
            }
        }
        // Only a directory this run created is ever removed: an existing path
        // under the random name is someone else's, and is refused.
        self::check(!file_exists($this->temp) && mkdir($this->temp, 0700), 'Cannot create the temporary root ' . $this->temp);
        $this->ownedRoot = (string) realpath($this->temp);
        self::copyTree($this->source, $this->docroot);
        foreach (['data', 'data/data', 'data/configs', 'data/caches', 'data/caches/smarty_compile', 'data/caches/smarty_cache', 'data/caches/xoops_cache', 'data/logs'] as $dir) {
            mkdir($this->temp . '/' . $dir, 0700);
        }
        file_put_contents($this->temp . '/data/configs/xoopsconfig.php', '<?php return ' . var_export($xoopsConfig, true) . ';');
        copy($this->source . '/install/include/license.dist.php', $this->temp . '/data/data/license.php');
        if ($recordErrors) {
            $debug = ['enabled' => true, 'display_errors' => false, 'error_reporting' => E_ALL, 'core_log' => ['enabled' => true, 'file' => 'debug.log']];
            file_put_contents($this->temp . '/data/data/debug.php', '<?php return ' . var_export($debug, true) . ';');
        }
        $main = file_get_contents($this->source . '/mainfile.dist.php');
        foreach (['XOOPS_ROOT_PATH' => $this->docroot, 'XOOPS_PATH' => str_replace('\\', '/', realpath($this->source . '/xoops_lib')), 'XOOPS_VAR_PATH' => $this->temp . '/data', 'XOOPS_URL' => $this->url] as $key => $value) {
            $main = preg_replace('/define\(\'' . $key . '\', \'[^\']*\'\);/', 'define(' . var_export($key, true) . ', ' . var_export($value, true) . ');', $main);
        }
        file_put_contents($this->docroot . '/mainfile.php', $main);
        $host = getenv('XOOPS_2FA_TEST_HOST') ?: '127.0.0.1';
        $port = getenv('XOOPS_2FA_TEST_PORT') ?: '3306';
        $user = getenv('XOOPS_2FA_TEST_USER') ?: 'root';
        $pass = getenv('XOOPS_2FA_TEST_PASSWORD') ?: '';
        $name = (string) getenv('XOOPS_2FA_TEST_DATABASE');
        $secure = "<?php\n";
        foreach (['XOOPS_DB_TYPE' => 'mysql', 'XOOPS_DB_CHARSET' => 'utf8mb4', 'XOOPS_DB_PREFIX' => $this->prefix, 'XOOPS_DB_HOST' => $host . ':' . $port, 'XOOPS_DB_USER' => $user, 'XOOPS_DB_PASS' => $pass, 'XOOPS_DB_NAME' => $name, 'XOOPS_DB_PCONNECT' => 0] as $key => $value) {
            $secure .= 'define(' . var_export($key, true) . ', ' . var_export($value, true) . ");\n";
        }
        file_put_contents($this->temp . '/data/data/secure.php', $secure);
        $this->db = new mysqli($host, $user, $pass, $name, (int) $port);
        $this->db->set_charset('utf8mb4');
        // Every table the shipped DDL creates under this prefix, so stop() can drop exactly those.
        preg_match_all('/CREATE TABLE (\w+)\s*\(/', file_get_contents($this->source . '/install/sql/mysql.structure.sql'), $ddl);
        $this->tables = array_map(fn ($table) => $this->prefix . '_' . $table, $ddl[1]);
        $seed = proc_open([PHP_BINARY, __DIR__ . '/seed.php'], [['pipe', 'r'], ['file', $this->temp . '/seed.log', 'w'], ['file', $this->temp . '/seed.log', 'a']], $pipes, $this->docroot, ['XOOPS_HTTP_SITE_ROOT' => $this->docroot] + getenv(), ['create_no_window' => true]);
        self::check(is_resource($seed), 'Could not start installer seed');
        fclose($pipes[0]);
        $seedExit = proc_close($seed);
        self::check($seedExit === 0 && str_contains((string) file_get_contents($this->temp . '/seed.log'), 'Installed shipped schema and seed data'), 'Seed failed: ' . file_get_contents($this->temp . '/seed.log'));
        // Mail is intentionally unavailable; the real best-effort notice code runs.
        // PHP errors go to this run's own file, whatever error_log php.ini names.
        // Where OPcache runs, it checks an included file's timestamp on every
        // request, so a file a test changes is seen whatever php.ini sets.
        $address = substr($this->url, strlen('http://'));
        $this->server = proc_open([PHP_BINARY, '-d', 'opcache.validate_timestamps=1', '-d', 'opcache.revalidate_freq=0', '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' . $this->temp . '/php-error.log', '-d', 'session.name=PHPSESSID', '-d', 'session.serialize_handler=php_serialize', '-d', 'disable_functions=mail,popen', '-d', 'SMTP=127.0.0.1', '-d', 'smtp_port=1', '-S', $address, '-t', $this->docroot], [['pipe', 'r'], ['file', $this->temp . '/server.log', 'a'], ['file', $this->temp . '/server.log', 'a']], $pipes, $this->docroot, null, ['create_no_window' => true]);
        self::check(is_resource($this->server), 'Could not start HTTP server');
        fclose($pipes[0]);
        // The port was released before the server bound it, so another process
        // may hold it: the server is ready only once it serves a marker that
        // exists in this run's docroot alone. A refused connection while the
        // server starts is expected, not a warning.
        $marker = bin2hex(random_bytes(16));
        file_put_contents($this->docroot . '/fixture-ready.txt', $marker);
        $probe = stream_context_create(['http' => ['timeout' => 1, 'ignore_errors' => true, 'follow_location' => 0, 'header' => 'Connection: close']]);
        set_error_handler(static fn (): bool => true);
        try {
            for ($i = 0, $ready = false; $i < 100 && !$ready; ++$i) {
                $ready = file_get_contents($this->url . '/fixture-ready.txt', false, $probe) === $marker;
                $ready || usleep(50000);
            }
        } finally {
            restore_error_handler();
            unlink($this->docroot . '/fixture-ready.txt');
        }
        self::check($ready, 'HTTP server did not start on ' . $address . ': ' . $this->serverLog());
    }

    /**
     * The connection to the disposable database, for direct fixture changes.
     *
     * @return mysqli
     *
     * @throws RuntimeException before start() has connected
     */
    public function db(): mysqli
    {
        self::check($this->db instanceof mysqli, 'The site is not started');

        return $this->db;
    }

    /**
     * Sends one request with a cookie jar and applies the response's cookies to it.
     *
     * The jar holds the cookies scoped to '/'. One the response deletes (an
     * expiry not in the future) leaves it. Redirects are not followed. A 5xx
     * response fails the run.
     *
     * @param string               $path    path and query on the site, starting with '/'
     * @param array<string,string> $jar     the client's cookies, updated in place
     * @param array|string|null    $post    an array is a form post, a string a raw XML body
     *
     * @param int|null $expectedServerError Exact 5xx status allowed by the test.
     *
     * @return array{status:int, headers:string, body:string, location:?string, cookies:list<array{name:string, value:string, deleted:bool, expires:?int, path:string, line:string}>}
     *
     * @throws RuntimeException when the request fails or the server returns an unexpected 5xx
     */
    public function request(string $path, array &$jar, array|string|null $post = null, ?int $expectedServerError = null): array
    {
        $headers = ['Connection: close', 'Referer: ' . $this->url . '/user.php'];
        if ($jar !== []) {
            $headers[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v) => $k . '=' . $v, array_keys($jar), $jar));
        }
        if ($post !== null) {
            $headers[] = 'Content-Type: ' . (is_string($post) ? 'text/xml' : 'application/x-www-form-urlencoded');
        }
        $context = stream_context_create(['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => implode("\r\n", $headers), 'content' => $post === null ? '' : (is_string($post) ? $post : http_build_query($post)), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20]]);
        // The stream's metadata carries the response headers on every PHP version,
        // without the $http_response_header variable that PHP 8.5 deprecates.
        $stream = fopen($this->url . $path, 'r', false, $context);
        self::check(is_resource($stream), 'HTTP request failed: ' . $path);
        $lines = stream_get_meta_data($stream)['wrapper_data'];
        $body = stream_get_contents($stream);
        fclose($stream);
        self::check(is_array($lines) && $lines !== [] && is_string($body), 'HTTP response unreadable: ' . $path);
        $status = preg_match('/^HTTP\/\S+ (\d{3})/', (string) $lines[0], $match) === 1 ? (int) $match[1] : 0;
        $cookies = [];
        $location = null;
        foreach ($lines as $line) {
            if (preg_match('/^Location:\s*(.+)$/i', $line, $match)) {
                $location = trim($match[1]);
            }
            if (!preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)(.*)$/i', $line, $match)) {
                continue;
            }
            // As a browser reads it (RFC 6265): Max-Age wins over a parseable Expires,
            // neither means a session cookie, and an expiry not in the future deletes.
            $attributes = $match[3];
            $maxAge = preg_match('/;\s*Max-Age=(-?\d+)/i', $attributes, $found) === 1 ? (int) $found[1] : null;
            $expiresAt = preg_match('/;\s*Expires=([^;]+)/i', $attributes, $found) === 1 ? strtotime(trim($found[1])) : false;
            $expires = $maxAge !== null ? time() + $maxAge : ($expiresAt === false ? null : $expiresAt);
            $deleted = $expires !== null && $expires <= time();
            $cookiePath = preg_match('/;\s*Path=([^;]*)/i', $attributes, $found) === 1 ? trim($found[1]) : self::defaultCookiePath($path);
            $cookies[] = ['name' => $match[1], 'value' => $match[2], 'deleted' => $deleted, 'expires' => $expires, 'path' => $cookiePath, 'line' => $line];
            // The jar models the site-wide cookies only: a cookie scoped to a
            // narrower path neither sets nor deletes the one a browser keeps for '/'.
            if ($cookiePath !== '/') {
                continue;
            }
            if ($deleted) {
                unset($jar[$match[1]]);
            } else {
                $jar[$match[1]] = $match[2];
            }
        }
        self::check($status < 500 || $status === $expectedServerError, 'HTTP ' . $status . ' server error: ' . strip_tags(substr($body, 0, 1000)));

        return ['status' => $status, 'headers' => implode("\n", $lines), 'body' => $body, 'location' => $location, 'cookies' => $cookies];
    }

    /**
     * The XOOPS security-token fields rendered on a page.
     *
     * @param array{body:string} $page a response from request()
     *
     * @return array<string,string>
     *
     * @throws RuntimeException when the page renders no token
     */
    public function token(array $page): array
    {
        $dom = self::parse($page['body']);
        $token = [];
        foreach ($dom->getElementsByTagName('input') as $input) {
            $name = $input->getAttribute('name');
            if (str_starts_with($name, 'XOOPS_TOKEN')) {
                $token[$name] = $input->getAttribute('value');
            }
        }
        self::check($token !== [], 'Real CSRF fields missing from rendered page: ' . substr(strip_tags($page['body']), 0, 500));

        return $token;
    }

    /**
     * The PHP session XOOPS stored for a jar's session cookie.
     *
     * @param array<string,string> $jar
     *
     * @return array<string,mixed>|null null when the jar has no stored session
     *
     * @throws RuntimeException when a stored session cannot be decoded
     */
    public function session(array $jar): ?array
    {
        $row = $this->db()->execute_query("SELECT sess_data FROM `{$this->prefix}_session` WHERE sess_id=?", [$jar['PHPSESSID'] ?? ''])->fetch_assoc();
        if (!is_array($row)) {
            return null;
        }
        $data = unserialize($row['sess_data'], ['allowed_classes' => false]);
        self::check(is_array($data), 'Unexpected PHP session encoding');

        return $data;
    }

    /**
     * Activates or deactivates a seeded module and clears the site's generated cache.
     *
     * @param string $dirname module directory name
     * @param bool   $active  the new state
     *
     * @return void
     *
     * @throws RuntimeException when no seeded module has that name
     */
    public function setModuleActive(string $dirname, bool $active): void
    {
        self::check($this->db()->execute_query("SELECT mid FROM `{$this->prefix}_modules` WHERE dirname=?", [$dirname])->num_rows === 1, "Module $dirname is not seeded");
        $this->db()->execute_query("UPDATE `{$this->prefix}_modules` SET isactive=? WHERE dirname=?", [(int) $active, $dirname]);
        // Preload and module lists are cached per site; only this site's cache is cleared.
        foreach (glob($this->temp . '/data/caches/xoops_cache/*') as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /**
     * What the server wrote so far, for a failure report: its request log, then the PHP error log.
     *
     * @return string
     */
    public function serverLog(): string
    {
        return (is_file($this->temp . '/server.log') ? (string) file_get_contents($this->temp . '/server.log') : '')
            . "\n--- PHP error log ---\n" . $this->errorLog();
    }

    /**
     * The PHP error log of this run's server.
     *
     * @return string
     */
    public function errorLog(): string
    {
        return is_file($this->temp . '/php-error.log') ? (string) file_get_contents($this->temp . '/php-error.log') : '';
    }

    /**
     * Errors the server logged since the previous call.
     *
     * The PHP error log holds fatal errors and uncaught exceptions ("XOOPS
     * fatal error: ...") and whatever PHP reports outside the XOOPS handler.
     * Warnings, notices and deprecations raised after boot are visible only
     * when start() was asked to record errors: with debugging off and no
     * debug.php, XOOPS sets error_reporting(0) and they are never logged.
     *
     * @return list<string>
     */
    public function newProblems(): array
    {
        preg_match_all('/^.*(?:PHP (?:Fatal error|Parse error|Warning|Notice|Deprecated)|XOOPS fatal error).*$/mi', $this->unread($this->temp . '/php-error.log'), $php);
        // XoopsFileLogger::entryLabel(): the PSR-3 level for messages, its own label for
        // deprecations, uncaught exceptions and failed queries. The first summary line follows.
        preg_match_all('/^=+\[[^\]]*\]\s+=+ (WARNING|NOTICE|ERROR|CRITICAL|ALERT|EMERGENCY|DEPRECATED|EXCEPTION|QUERY ERROR) =+\R\s*\w+\s*= (.*)$/m', $this->unread($this->temp . '/data/logs/debug.log'), $core);
        $problems = array_map('rtrim', $php[0]);
        foreach ($core[1] as $i => $level) {
            $problems[] = $level . ': ' . rtrim($core[2][$i]);
        }

        return $problems;
    }

    /**
     * The part of a log file not read by a previous call.
     */
    private function unread(string $file): string
    {
        $log = is_file($file) ? (string) file_get_contents($file) : '';
        $new = substr($log, $this->logOffsets[$file] ?? 0);
        $this->logOffsets[$file] = strlen($log);

        return $new;
    }

    /**
     * Stops the server and removes the generated tables and temporary directory.
     *
     * @return void
     */
    public function stop(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        $this->server = null;
        // The copied site holds secure.php with the database password: it is
        // removed even when dropping the tables fails (mysqli throws by default).
        // A table that cannot be dropped does not stop the others; the failures
        // are reported once everything else is cleaned up.
        $errors = [];
        try {
            if ($this->db instanceof mysqli) {
                foreach (array_merge(['SET FOREIGN_KEY_CHECKS=0'], array_map(static fn ($table) => 'DROP TABLE IF EXISTS `' . $table . '`', $this->tables)) as $sql) {
                    try {
                        $this->db->query($sql);
                    } catch (Throwable $e) {
                        $errors[] = $sql . ': ' . $e->getMessage();
                    }
                }
                $this->db->close();
            }
        } finally {
            $this->db = null;
            // Bounded by the root recorded at creation, never by a fresh realpath():
            // a root replaced by a link resolves elsewhere and removes nothing.
            if ($this->ownedRoot !== '' && !is_link($this->temp) && is_dir($this->temp)) {
                self::removeTree($this->temp, $this->ownedRoot);
            }
            $this->ownedRoot = '';
        }
        self::check($errors === [], 'Could not drop the generated tables: ' . implode('; ', $errors));
    }

    /**
     * The path a cookie set without a Path attribute applies to (RFC 6265 5.1.4).
     */
    private static function defaultCookiePath(string $requestPath): string
    {
        $path = (string) parse_url($requestPath, PHP_URL_PATH);
        $slash = strrpos($path, '/');

        return ($slash === false || $slash === 0) ? '/' : substr($path, 0, $slash);
    }

    /**
     * @throws RuntimeException when the condition is false
     */
    private static function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    /**
     * Parses rendered HTML; markup the parser does not know is not a failure.
     *
     * @param string $html a response body, possibly empty
     *
     * @return DOMDocument
     */
    public static function parse(string $html): DOMDocument
    {
        $dom = new DOMDocument();
        if ($html === '') {
            return $dom;
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $dom;
    }

    /**
     * Copies the files a request can load, skipping the library, data, upgrade and VCS trees.
     *
     * @throws RuntimeException when a file cannot be copied
     */
    private static function copyTree(string $source, string $target): void
    {
        mkdir($target, 0700);
        foreach (new DirectoryIterator($source) as $file) {
            if ($file->isDot() || $file->isLink()) {
                continue;
            }
            $name = $file->getFilename();
            if (in_array($name, ['xoops_lib', 'xoops_data', 'upgrade', '.git', 'node_modules', 'vendor', 'mainfile.php'], true)) {
                continue;
            }
            if ($file->isDir()) {
                self::copyTree($file->getPathname(), $target . '/' . $name);
            } elseif (in_array(strtolower($file->getExtension()), ['php', 'tpl', 'html', 'css', 'sql', 'json', 'txt'], true)) {
                self::check(copy($file->getPathname(), $target . '/' . $name), 'Cannot copy fixture file');
            }
        }
    }

    /**
     * Removes a directory tree that must lie inside $root.
     *
     * @throws RuntimeException when a path resolves outside $root
     */
    private static function removeTree(string $path, string $root): void
    {
        $real = realpath($path);
        self::check($real !== false && ($real === $root || str_starts_with($real, $root . DIRECTORY_SEPARATOR)), 'Cleanup escaped temporary root');
        foreach (new DirectoryIterator($path) as $file) {
            if ($file->isDot()) {
                continue;
            }
            if ($file->isLink()) {
                // chmod() would change the link's target, which may lie outside $root.
                // Windows removes a directory link with rmdir(), which does not follow it.
                (PHP_OS_FAMILY === 'Windows' && is_dir($file->getPathname())) ? rmdir($file->getPathname()) : unlink($file->getPathname());
            } elseif ($file->isDir()) {
                self::removeTree($file->getPathname(), $root);
            } else {
                chmod($file->getPathname(), 0600);
                unlink($file->getPathname());
            }
        }
        rmdir($path);
    }
}
