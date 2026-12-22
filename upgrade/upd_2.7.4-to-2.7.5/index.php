<?php

/*
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

use Xoops\Upgrade\UpgradeControl;
use Xoops\Upgrade\XoopsUpgrade;

/**
 * Upgrade from 2.7.4 to 2.7.5
 *
 * Tasks:
 *  1. datahtaccess — replace the Apache 2.2-only xoops_data/.htaccess with the form
 *                    that works on Apache 2.2 and 2.4.
 *  2. bootstrapassets — remove retired wizard and editor assets. Theme cleanup is a separate webmaster action.
 *  3. tokensscopeindex — add idx_scope_issued(scope, issued_at) to the tokens table.
 *  4. retiredvendor — remove unchanged vendor files left over from 2.7.4.2.
 *
 * Why tokensscopeindex: session garbage collection deletes expired remember-me rows with
 * "DELETE ... WHERE issued_at < ? AND scope = 'rememberme' LIMIT 500"
 * (XoopsTokenHandler::purgeScope()). Through idx_issued_at alone it reads every old row
 * of every scope, recovery codes included, which never expire; the composite index reads
 * only the rows it deletes. idx_issued_at stays for purgeExpired(), which reads all scopes.
 * A fresh install creates the same index (install/sql/mysql.structure.sql).
 *
 * Why: xoops_data/.htaccess shipped as "order deny,allow / deny from all". Apache 2.4
 * without mod_access_compat answers that with HTTP 500 instead of 403. It still refuses
 * the request, so nothing is exposed, but every request into xoops_data looks like a
 * server fault. xoops_lib/.htaccess had the same defect and was fixed in 2.7.4 (#253).
 *
 * Only a file that still holds exactly those two directives is rewritten (case, spacing
 * and blank lines aside). A missing file, a symbolic link or any other content is the
 * site's own choice and is left alone; a site may have relocated xoops_data or written
 * its own rules. Existing sites keep their xoops_data on upgrade, so a fixed copy in the
 * release package never reaches them; hence this task.
 *
 * UpgradeControl scans every "*-to-*" directory and asks each patch's check_ methods
 * whether it applies; applicability is not decided by comparing version numbers.
 *
 * @category     Upgrade
 * @copyright    (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license      GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package      XOOPS
 * @link         https://xoops.org
 * @since        2.7.5
 * @author       XOOPS Team
 */
class Upgrade_275 extends XoopsUpgrade
{
    /**
     * The xoops_data/.htaccess written by this task. htdocs/xoops_data/.htaccess ships
     * the same text; Upgrade275Test keeps the two identical.
     */
    public const DATA_HTACCESS = <<<'HTACCESS'
# xoops_data holds the site configuration, caches and logs. Nothing in it is meant to
# be requested over the web.
#
# Apache only -- on nginx or IIS these directives are ignored. The safest
# configuration by far is to place xoops_data OUTSIDE the document root,
# which makes all of this moot.

# Apache 2.4
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>

# Apache 2.2
<IfModule !mod_authz_core.c>
    Order allow,deny
    Deny from all
</IfModule>

HTACCESS;

    /** Name of the tokens index purgeScope() reads. */
    private const TOKENS_INDEX = 'idx_scope_issued';

    /** Its columns, in index order: the scope is matched, the age is a range. */
    private const TOKENS_INDEX_COLUMNS = ['scope', 'issued_at'];

    /** What indexState() found: the schema could not be read. */
    private const INDEX_UNREADABLE = 'unreadable';

    /** No index of that name. */
    private const INDEX_ABSENT = 'absent';

    /** An index of that name in another shape: the name is taken. */
    private const INDEX_OTHER = 'other';

    /** The expected index. */
    private const INDEX_IN_PLACE = 'in place';

    /** Session key set when the file could not be written and the admin was told. */
    private const SKIP_KEY = 'xoops_upgrade_275_datahtaccess_skipped';

    /** Paths relative to the deployed web root, including the uploaded upgrade folder. */
    private const OBSOLETE_BOOTSTRAP_FILES = [
        'install/assets/css/bootstrap.css',
        'install/assets/css/bootstrap.min.css',
        'install/assets/fonts/glyphicons-halflings-regular.eot',
        'install/assets/fonts/glyphicons-halflings-regular.svg',
        'install/assets/fonts/glyphicons-halflings-regular.ttf',
        'install/assets/fonts/glyphicons-halflings-regular.woff',
        'install/assets/fonts/glyphicons-halflings-regular.woff2',
        'install/assets/js/bootstrap.js',
        'install/assets/js/bootstrap.min.js',
        'upgrade/assets/css/bootstrap.css',
        'upgrade/assets/css/bootstrap.min.css',
        'upgrade/assets/fonts/glyphicons-halflings-regular.eot',
        'upgrade/assets/fonts/glyphicons-halflings-regular.svg',
        'upgrade/assets/fonts/glyphicons-halflings-regular.ttf',
        'upgrade/assets/fonts/glyphicons-halflings-regular.woff',
        'upgrade/assets/fonts/glyphicons-halflings-regular.woff2',
        'upgrade/assets/js/bootstrap.js',
        'upgrade/assets/js/bootstrap.min.js',
        'upgrade/assets/js/jquery.js',
        'upgrade/assets/js/xo-installer.js',
        'class/xoopseditor/tinymce5/js/tinymce/plugins/xoopsemoticons/css/bootstrap.min.css',
        'class/xoopseditor/tinymce5/js/tinymce/plugins/xoopsimagemanager/css/bootstrap.min.css',
        'class/xoopseditor/tinymce5/js/tinymce/plugins/xoopsimagemanager/js/bootstrap.bundle.min.js',
        'class/xoopseditor/tinymce7/js/tinymce/plugins/xoopsimagemanager/css/bootstrap.min.css',
        'class/xoopseditor/tinymce7/js/tinymce/plugins/xoopsimagemanager/js/bootstrap.bundle.min.js',
    ];

    /**
     * @param XoopsMySQLDatabase $db      database connection
     * @param UpgradeControl     $control upgrade control instance
     */
    public function __construct(XoopsMySQLDatabase $db, UpgradeControl $control)
    {
        parent::__construct($db, $control, basename(__DIR__));
        // An installed translation may predate the optional theme cleanup.
        require_once dirname(__DIR__) . '/language/english/upd_2.7.4-to-2.7.5.php';
        $this->tasks = ['datahtaccess', 'bootstrapassets', 'tokensscopeindex', 'retiredvendor'];
    }

    // =========================================================================
    // Task 1: datahtaccess
    // =========================================================================

    /**
     * Is xoops_data/.htaccess anything other than the legacy two-line file?
     *
     * A file that could not be written is also counted as done for the rest of the
     * session, as long as it is still the legacy file, so the upgrade can finish once
     * the administrator has been told to replace it.
     *
     * @return bool true when there is nothing to do
     */
    public function check_datahtaccess(): bool
    {
        $legacy = self::isLegacyFile(self::dataHtaccessPath());
        if (!empty($_SESSION[self::SKIP_KEY])) {
            if ($legacy) {
                return true;
            }
            unset($_SESSION[self::SKIP_KEY]);
        }

        return !$legacy;
    }

    /**
     * Rewrite a legacy xoops_data/.htaccess.
     *
     * @return bool true when the file was rewritten, needed no change, or could not be
     *              written and the administrator was told
     */
    public function apply_datahtaccess(): bool
    {
        $path = self::dataHtaccessPath();
        if (!self::isLegacyFile($path)) {
            return true;
        }

        $shown = htmlspecialchars($this->relativePath($path), ENT_QUOTES, 'UTF-8');
        if (!$this->replaceFile($path, self::DATA_HTACCESS)) {
            $this->logError(_XOOPS_UPGRADE_275_HTACCESS_NOT_WRITTEN, $shown);
            $_SESSION[self::SKIP_KEY] = true;

            return true;
        }
        $this->logSuccess(_XOOPS_UPGRADE_275_HTACCESS_UPDATED, $shown);

        return true;
    }

    /**
     * Replace a file's content without ever leaving it empty or half-written.
     *
     * The text goes to a sibling temporary file first, which is checked, given the
     * original's permissions and then renamed over the original. A failed or short
     * write leaves the original untouched: an .htaccess cut off mid-write would stop
     * protecting the folder and no longer look like the legacy file, so it would never
     * be retried.
     *
     * @param string $path    file to replace
     * @param string $content new content
     *
     * @return bool true when the file now holds exactly $content
     */
    protected function replaceFile(string $path, string $content): bool
    {
        $temp = $path . '.tmp-' . bin2hex(random_bytes(4));
        set_error_handler(static fn (): bool => true);
        try {
            $replaced = $this->writeFile($temp, $content) === strlen($content)
                && chmod($temp, fileperms($path) & 0777)
                && rename($temp, $path);
            if (!$replaced && file_exists($temp)) {
                unlink($temp);
            }
        } finally {
            restore_error_handler();
        }

        return $replaced;
    }

    /**
     * Write a file; the seam the tests use to simulate a failing disk.
     *
     * @param string $path    file to write
     * @param string $content content
     *
     * @return int|false bytes written, or false
     */
    protected function writeFile(string $path, string $content): int|false
    {
        return file_put_contents($path, $content, LOCK_EX);
    }

    /**
     * @return string absolute path of xoops_data/.htaccess
     */
    private static function dataHtaccessPath(): string
    {
        return rtrim(XOOPS_VAR_PATH, '/\\') . '/.htaccess';
    }

    /**
     * Does the file hold exactly the two legacy directives?
     *
     * Apache reads directives case-insensitively, so case, surrounding spaces, runs of
     * spaces, line endings, blank lines and a byte-order mark do not matter. Anything
     * else, including a comment, makes it the site's own file. A symbolic link or an
     * unreadable file is never treated as legacy.
     *
     * @param string $path file to inspect
     *
     * @return bool
     */
    private static function isLegacyFile(string $path): bool
    {
        if (!is_file($path) || is_link($path)) {
            return false;
        }
        $content = self::readCandidateFile($path);
        if (!is_string($content)) {
            return false;
        }
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        $lines = [];
        foreach (preg_split('/\R/', strtolower($content)) as $line) {
            $line = trim((string) preg_replace('/[ \t]+/', ' ', $line));
            if ('' !== $line) {
                $lines[] = $line;
            }
        }

        return $lines === ['order deny,allow', 'deny from all'];
    }

    /**
     * Yield existing candidates. A false value means the file could not be inspected.
     *
     * @param array<string, string|string[]|null> $manifest exact vendor digest, theme digests or null for mandatory assets
     * @return \Generator<string, array{0: string, 1: int, 2: int}|false> relative name => path, device and inode, or failure
     */
    private function obsoleteFiles(array $manifest, string $base = XOOPS_ROOT_PATH): \Generator
    {
        $root = realpath($base);
        foreach ($manifest as $relative => $hashes) {
            if (false === $root) {
                yield $relative => false;
                continue;
            }
            $path = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $originalDirectory = self::inOriginalDirectory($path);
            if (false === $originalDirectory) {
                continue;
            }
            if (null === $originalDirectory || (!is_link($path) && !file_exists($path))) {
                if (!self::isConfirmedAbsent($path)) {
                    yield $relative => false;
                }
                continue;
            }
            if (null === $hashes) {
                if (is_file($path) || is_link($path)) {
                    yield $relative => [$path, 0, 0];
                }
                continue;
            }
            if (is_link($path) || !is_file($path)) {
                continue;
            }
            set_error_handler(static fn (): bool => true, E_WARNING);
            try {
                $stat = lstat($path);
            } finally {
                restore_error_handler();
            }
            if (false === $stat) {
                yield $relative => false;
                continue;
            }
            if ($stat['nlink'] > 1) {
                continue;
            }
            $stock = is_string($hashes)
                ? self::matchesVendorDigest($path, $hashes)
                : $this->isStockThemeFile($path, $hashes);
            if (null === $stock) {
                yield $relative => false;
            } elseif ($stock) {
                yield $relative => [$path, $stat['dev'], $stat['ino']];
            }
        }
    }

    private static function matchesVendorDigest(string $path, string $digest): ?bool
    {
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            $actual = hash_file('sha256', $path);
            return false === $actual ? null : $actual === $digest;
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @param string[] $hashes stock SHA-256 digests for this exact theme path
     * @return bool|null null when the content could not be verified
     */
    protected function isStockThemeFile(string $file, array $hashes): ?bool
    {
        if (is_link($file) || !is_file($file)) {
            return false;
        }
        // Every stock file fits in 1 MiB, including CRLF checkouts. Bound reads of custom files.
        $limit = 1048576;
        $content = self::readCandidateFile($file, $limit + 1);
        if (false === $content) {
            return null;
        }
        return strlen($content) <= $limit
            && in_array(hash('sha256', str_replace("\r\n", "\n", $content)), $hashes, true);
    }

    /** A failed read leaves the file untouched and keeps absolute paths off the upgrade page. */
    private static function readCandidateFile(string $path, ?int $length = null): string|false
    {
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            return file_get_contents($path, false, null, 0, $length);
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @return bool true when every mandatory asset is gone or belongs to a linked directory
     */
    public function check_bootstrapassets(): bool
    {
        return !$this->obsoleteFiles(array_fill_keys(self::OBSOLETE_BOOTSTRAP_FILES, null))->valid();
    }

    /**
     * @return bool true when the obsolete wizard and editor files were removed
     */
    public function apply_bootstrapassets(): bool
    {
        $ok = true;
        $manifest = array_fill_keys(self::OBSOLETE_BOOTSTRAP_FILES, null);
        foreach ($this->obsoleteFiles($manifest) as $relative => $candidate) {
            if (false === $candidate || !$this->removeLeftover($candidate[0])) {
                $message = false === $candidate ? _XOOPS_UPGRADE_275_ASSET_UNREADABLE : _XOOPS_UPGRADE_275_ASSET_NOT_REMOVED;
                $this->logError($message, $relative);
                $ok = false;
            }
        }
        return $ok;
    }

    /**
     * @return bool true when the optional action can archive an asset or report an inspection failure
     */
    public function hasThemeAssets(): bool
    {
        return $this->obsoleteFiles(require __DIR__ . '/bootstrap-theme-hashes.php')->valid();
    }

    /**
     * Move recognized theme assets into a fresh private recovery directory, retaining the
     * inode even if an editor still has the file open. Only the separate wizard action calls this.
     *
     * @return bool true when every eligible file was archived
     * @throws \Random\RandomException when the operating system cannot generate an archive name
     */
    public function archiveThemeAssets(): bool
    {
        $hashes = require __DIR__ . '/bootstrap-theme-hashes.php';
        $archive = null;
        $ok = true;
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            foreach ($this->obsoleteFiles($hashes) as $relative => $candidate) {
                if (false === $candidate) {
                    $this->logError(_XOOPS_UPGRADE_275_ASSET_UNREADABLE, $relative);
                    $ok = false;
                    continue;
                }
                if (null === $archive) {
                    $name = 'theme-assets-275-' . bin2hex(random_bytes(12));
                    $dir = XOOPS_VAR_PATH . '/' . $name;
                    if (!mkdir($dir, 0700)) {
                        $this->logError(_XOOPS_UPGRADE_275_ARCHIVE_UNAVAILABLE, $relative);
                        return false;
                    }
                    $archive = $dir;
                    if (
                        file_put_contents($archive . '/.htaccess', self::DATA_HTACCESS) !== strlen(self::DATA_HTACCESS)
                        || false === file_put_contents($archive . '/index.html', '')
                    ) {
                        $this->logError(_XOOPS_UPGRADE_275_ARCHIVE_UNAVAILABLE, $relative);
                        return false;
                    }
                }
                $saved = $archive . '/' . $relative;
                $dir = dirname($saved);
                if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
                    $this->logError(_XOOPS_UPGRADE_275_ARCHIVE_UNAVAILABLE, $relative);
                    $ok = false;
                } elseif (!$this->archiveThemeFile($candidate, $archive, $relative, $hashes[$relative])) {
                    $ok = false;
                }
                // A restored file leaves its folders empty as well. rmdir stops at the first
                // directory containing a recovery copy.
                for ($parent = dirname($relative); '.' !== $parent; $parent = dirname($parent)) {
                    $dir = $archive . '/' . $parent;
                    if (is_dir($dir) && !rmdir($dir)) {
                        break;
                    }
                }
            }
        } finally {
            if (null !== $archive) {
                $entries = scandir($archive);
                $guards = ['.htaccess', 'index.html'];
                if (false !== $entries && [] === array_diff($entries, ['.', '..'], $guards)) {
                    foreach (array_intersect($guards, $entries) as $guard) {
                        unlink($archive . '/' . $guard);
                    }
                    rmdir($archive);
                } else {
                    $this->log(sprintf(_XOOPS_UPGRADE_275_ARCHIVE_LOCATION, 'xoops_data/' . basename($archive) . '/'));
                }
            }
            restore_error_handler();
        }
        return $ok;
    }

    /**
     * Probe with the empty archive index so a failed rename never changes the live asset's link count.
     * A common filesystem guarantees rename() moves the inode, including writes through open handles.
     *
     * @param array{0: string, 1: int, 2: int} $candidate path, device and inode before hashing
     * @param string[] $hashes known hashes for the original path
     */
    private function archiveThemeFile(array $candidate, string $archive, string $relative, array $hashes): bool
    {
        [$path, $device, $inode] = $candidate;
        $saved = $archive . '/' . $relative;
        $probe = dirname($path) . '/.xoops-archive-' . bin2hex(random_bytes(12));
        if (0 === $inode || !function_exists('link') || true !== self::inOriginalDirectory($path)
            || !link($archive . '/index.html', $probe)
        ) {
            $this->logError(_XOOPS_UPGRADE_275_ARCHIVE_UNAVAILABLE, $relative);
            return false;
        }
        if (!$this->removeLeftover($probe)) {
            // Name the leftover so it can be removed by hand; a retry would only add another.
            $this->logError(_XOOPS_UPGRADE_275_ASSET_NOT_REMOVED, dirname($relative) . '/' . basename($probe));
            return false;
        }
        if (true !== self::inOriginalDirectory($path) || !rename($path, $saved)) {
            $this->logError(_XOOPS_UPGRADE_275_ARCHIVE_UNAVAILABLE, $relative);
            return false;
        }
        clearstatcache(true);
        $after = lstat($saved);
        $same = $after !== false && $device === $after['dev'] && $inode === $after['ino'] && 1 === $after['nlink'];
        $stock = $this->isStockThemeFile($saved, $hashes);
        if ($same && true === $stock) {
            return true;
        }
        // A no-clobber restore keeps a newer live file intact if another editor got there first.
        $restored = true === self::inOriginalDirectory($path) && (is_link($saved)
            ? function_exists('symlink') && false !== ($target = readlink($saved)) && symlink($target, $path)
            : is_file($saved) && link($saved, $path));
        // Once the live entry is back the archived name is no recovery copy: left in place, it
        // would be a second name for the same file and follow every later edit.
        if (!$restored || !unlink($saved)) {
            $this->logError(_XOOPS_UPGRADE_275_ARCHIVE_RECOVER, $relative, 'xoops_data/' . basename($archive) . '/' . $relative);
            return false;
        }
        if (false !== $stock) {
            // Still a stock file, or unreadable: it is back in place and can be archived on a retry.
            $this->logError(_XOOPS_UPGRADE_275_ARCHIVE_UNAVAILABLE, $relative);
            return false;
        }
        return true;
    }

    /** False for a redirected parent and null when its location cannot be established. */
    private static function inOriginalDirectory(string $path): ?bool
    {
        clearstatcache(true);
        $dir = dirname($path);
        $actual = realpath($dir);
        if (false === $actual) {
            return null;
        }
        return PHP_OS_FAMILY === 'Windows' ? strcasecmp($actual, $dir) === 0 : $actual === $dir;
    }

    // =========================================================================
    // Task 3: tokensscopeindex
    // =========================================================================

    /**
     * Does the tokens table carry idx_scope_issued(scope, issued_at)?
     *
     * Verified by shape (a plain, full-column index on these columns in this order),
     * not by name: another shape does not serve the cleanup's statement.
     *
     * @return bool true when the index is in place
     */
    public function check_tokensscopeindex(): bool
    {
        return self::INDEX_IN_PLACE === $this->indexState($this->db->prefix('tokens'), self::TOKENS_INDEX, self::TOKENS_INDEX_COLUMNS);
    }

    /**
     * Add idx_scope_issued, rebuilding an index of that name in another shape.
     *
     * idx_issued_at stays: purgeExpired() reads every scope by age through it.
     *
     * @return bool true when the index is in place afterwards
     */
    public function apply_tokensscopeindex(): bool
    {
        $table     = $this->db->prefix('tokens');
        $state     = $this->indexState($table, self::TOKENS_INDEX, self::TOKENS_INDEX_COLUMNS);
        $dropIndex = 'ALTER TABLE `' . $table . '` DROP INDEX `' . self::TOKENS_INDEX . '`';
        // Derived from the constant, so apply_ cannot build a shape check_ rejects.
        $addIndex  = 'ALTER TABLE `' . $table . '` ADD INDEX `' . self::TOKENS_INDEX . '` (`'
                   . implode('`, `', self::TOKENS_INDEX_COLUMNS) . '`)';

        if (self::INDEX_UNREADABLE === $state) {
            // No blind DDL: without the schema, an ADD could hit an index that exists.
            $this->logError(_XOOPS_UPGRADE_275_TOKENS_INDEX_UNREADABLE, $this->escapeForLog($table), $this->escapeForLog($addIndex . ';'));
            return false;
        }
        if (self::INDEX_IN_PLACE === $state) {
            return true;
        }
        // A UNIQUE, prefixed or otherwise different index of this name still holds the
        // name, and ADD would fail on the duplicate.
        if (self::INDEX_OTHER === $state) {
            $this->ddl($dropIndex);
        }
        $this->ddl($addIndex);
        // Verified as check_ verifies, which also accepts an index a concurrent run added.
        $state = $this->indexState($table, self::TOKENS_INDEX, self::TOKENS_INDEX_COLUMNS);
        if (self::INDEX_IN_PLACE === $state) {
            return true;
        }
        if (self::INDEX_UNREADABLE === $state) {
            // Whether either statement ran is unknown, so no DROP is suggested: it could
            // remove a correct index. A retry that can read the schema says what is left.
            $this->logError(_XOOPS_UPGRADE_275_TOKENS_INDEX_UNREADABLE, $this->escapeForLog($table), $this->escapeForLog($addIndex . ';'));
            return false;
        }
        // What is left to do, from the table as it is now: the DROP may have run.
        $manual = (self::INDEX_OTHER === $state ? $dropIndex . '; ' : '') . $addIndex . ';';
        $this->logError(_XOOPS_UPGRADE_275_TOKENS_INDEX_NOT_ADDED, $this->escapeForLog($table), $this->escapeForLog($manual));

        return false;
    }

    /**
     * How does the index named $indexName on $table stand against the expected one?
     *
     * One read answers both questions, whether the name is taken and whether the index
     * has the expected shape, so a failed read is never mistaken for a missing index.
     * In place means a plain (NON_UNIQUE = 1), BTREE index of full columns, $columns in
     * this order, judged on every part of it: a UNIQUE index of the same name would
     * refuse two tokens of one scope issued in the same second, and an index led by a
     * prefixed column, say (hash(8), scope, issued_at), does not serve the cleanup.
     *
     * @param string   $table     fully prefixed table name
     * @param string   $indexName index to inspect
     * @param string[] $columns   the expected columns, in index order
     * @return string one of the INDEX_* constants
     */
    private function indexState(string $table, string $indexName, array $columns): string
    {
        $result = $this->read(
            'SELECT COLUMN_NAME, NON_UNIQUE, INDEX_TYPE, SUB_PART FROM information_schema.STATISTICS'
            . ' WHERE TABLE_SCHEMA = DATABASE()'
            . " AND TABLE_NAME = '" . $this->db->escape($table) . "'"
            . " AND INDEX_NAME = '" . $this->db->escape($indexName) . "'"
            . ' ORDER BY SEQ_IN_INDEX'
        );
        if (!$this->db->isResultSet($result)) {
            return self::INDEX_UNREADABLE;
        }
        $found = [];
        $plain = true;
        while (is_array($row = $this->db->fetchRow($result))) {
            $plain   = $plain && 1 === (int) $row[1] && 'BTREE' === strtoupper((string) $row[2]) && null === $row[3];
            $found[] = (string) $row[0];
        }
        if ([] === $found) {
            return self::INDEX_ABSENT;
        }

        return $plain && $columns === $found ? self::INDEX_IN_PLACE : self::INDEX_OTHER;
    }

    /**
     * Run a read; a statement that throws (mysqli strict mode) reads as a failed one.
     *
     * @param string $sql the statement
     * @return mixed the result, false on failure
     */
    private function read(string $sql): mixed
    {
        try {
            return $this->db->query($sql);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Run a DDL statement whose outcome the caller verifies from the schema afterwards.
     *
     * A statement that throws (mysqli strict mode) is treated as one that failed, so the
     * verification and the report to the administrator still run.
     *
     * @param string $sql the statement
     * @return void
     */
    private function ddl(string $sql): void
    {
        try {
            $this->db->exec($sql);
        } catch (\Throwable $e) {
            // the caller re-reads the schema and reports what is left to do
        }
    }

    public function check_retiredvendor(): bool
    {
        $files = require __DIR__ . '/retired-vendor.php';

        return !$this->obsoleteFiles($files, XOOPS_TRUST_PATH)->valid();
    }

    public function apply_retiredvendor(): bool
    {
        $files = require __DIR__ . '/retired-vendor.php';
        $ok = true;
        foreach ($this->obsoleteFiles($files, XOOPS_TRUST_PATH) as $relative => $candidate) {
            if (false === $candidate) {
                $this->logError(_XOOPS_UPGRADE_275_ASSET_UNREADABLE, $relative);
                $ok = false;
                continue;
            }
            [$path, $device, $inode] = $candidate;
            clearstatcache(true);
            set_error_handler(static fn (): bool => true, E_WARNING);
            try {
                $now = lstat($path);
            } finally {
                restore_error_handler();
            }
            if (false === $now || $now['dev'] !== $device || $now['ino'] !== $inode || $now['nlink'] !== 1
                || is_link($path) || true !== self::inOriginalDirectory($path)
                || true !== self::matchesVendorDigest($path, $files[$relative]) || !$this->removeLeftover($path)
            ) {
                $this->logError(_XOOPS_UPGRADE_275_ASSET_NOT_REMOVED, $relative);
                $ok = false;
            }
        }

        return $ok;
    }
}

return Upgrade_275::class;
