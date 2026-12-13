<?php
/**
 * Characterization tests for the System module classes of the 2.7.5 core replacements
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
use Xmf\Request;

require_once XOOPS_ROOT_PATH . '/modules/system/themes/ComposerAdvisories.php';
require_once XOOPS_ROOT_PATH . '/modules/system/themes/ComposerInfo.php';
require_once XOOPS_ROOT_PATH . '/modules/system/class/fineuploadhandler.php';
if (!class_exists('XoopsPreloadItem')) {
    require_once XOOPS_ROOT_PATH . '/class/preload.php';
}
require_once XOOPS_ROOT_PATH . '/modules/system/preloads/core.php';

/**
 * Pins what the System module classes do today, through their own entry points, so the
 * same tests can show whether a library replacement leaves the behavior unchanged.
 * The exceptions are the delete and chunk-cleanup cases with a link and the delete case
 * with a file that cannot be removed, which pin the fixed behavior: a link is removed or
 * left in place, never followed.
 *
 * No database and no HTTP server: each case calls the class directly. The upload and
 * delete cases work in a temporary folder of their own.
 */
#[CoversNothing]
#[Group('core-replacement')]
final class SystemClassesCharacterizationTest extends TestCase
{
    /** A 1x1 GIF. */
    private const GIF_BASE64 = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    private string $root = '';
    /** @var array{0: array, 1: array, 2: array, 3: array, 4: array} */
    private array $superglobals = [[], [], [], [], []];
    private mixed $savedSession = null;
    private bool $hadSession    = false;
    /** @var list<string> */
    private array $warnings = [];

    protected function setUp(): void
    {
        $this->superglobals = [$_GET, $_POST, $_REQUEST, $_FILES, $_SERVER];
        $this->hadSession   = isset($_SESSION);
        $this->savedSession = $_SESSION ?? null;
        $this->root         = str_replace('\\', '/', sys_get_temp_dir()) . '/cr_classes_' . getmypid() . '_' . bin2hex(random_bytes(4));
        mkdir($this->root . '/uploads', 0775, true);
        mkdir($this->root . '/chunks', 0775, true);
    }

    protected function tearDown(): void
    {
        [$_GET, $_POST, $_REQUEST, $_FILES, $_SERVER] = $this->superglobals;
        if ($this->hadSession) {
            $_SESSION = $this->savedSession;
        } else {
            unset($_SESSION);
        }
        self::removeTree($this->root);
    }

    // ------------------------------------------------------------ ComposerAdvisories: Str::isUrl (X-234)

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function advisoryLinkProvider(): array
    {
        return [
            'https address'               => ['https://github.com/advisories/GHSA-aaaa-bbbb-cccc', 'https://github.com/advisories/GHSA-aaaa-bbbb-cccc'],
            'https address, spaces round' => ['  https://example.com/a?b=1  ', 'https://example.com/a?b=1'],
            'http address'                => ['http://example.com/a', ''],
            'upper-case scheme'           => ['HTTPS://example.com/a', ''],
            'mixed-case scheme'           => ['Https://example.com/a', ''],
            'no slashes after the scheme' => ['https:example.com/a', ''],
            'space in the host'           => ['https://exa mple.com/', ''],
            'script address'              => ['javascript:alert(1)', ''],
            'relative path'               => ['/advisories/1', ''],
            'not a string'                => [['https://example.com/'], ''],
            'missing'                     => [null, ''],
        ];
    }

    #[Test]
    #[DataProvider('advisoryLinkProvider')]
    public function advisoryLinkKeepsOnlyALowerCaseHttpsAddress(mixed $link, string $expected): void
    {
        $advisory = ['affectedVersions' => '<2.0', 'title' => 'Advisory'];
        if ($link !== null) {
            $advisory['link'] = $link;
        }

        $found = \ComposerAdvisories::match(['acme/package' => '1.0.0'], ['acme/package' => [$advisory]]);

        $this->assertSame([['title' => 'Advisory', 'link' => $expected, 'cve' => '', 'severity' => '']], $found['acme/package']);
    }

    // ------------------------------------------------------------ ComposerInfo: the installed packages

    /**
     * Contents of vendor/composer/installed.json and the outcome of reading it. null
     * writes no file; UNREADABLE puts something there that cannot be read.
     *
     * @return array<string, array{string|null, string}>
     */
    public static function installedFileProvider(): array
    {
        $valid   = '{"packages":[{"name":"acme/package","version":"1.2.3","dist":{"type":"zip"}}],"dev":true}';
        $found   = 'return [{"name":"acme\/package","version":"1.2.3"}]';
        $syntax  = 'throw JsonException: Syntax error';
        $noList  = 'throw RuntimeException: Composer installed.json has no package list.';
        $invalid = 'throw RuntimeException: Composer installed.json contains invalid package metadata.';
        $noRead  = 'throw RuntimeException: Failed to read Composer installed.json.';

        return [
            'installed packages'             => [$valid, $found],
            'pretty-printed'                 => ["\n  " . $valid . "\n", $found],
            'no packages installed'          => ['{"packages":[],"dev":true}', 'return []'],
            'object without packages'        => ['{"dev":true}', $noList],
            'Composer 1 list of packages'    => ['[{"name":"acme/package","version":"1.2.3"}]', $noList],
            'JSON null'                      => ['null', $noList],
            'package without a version'      => ['{"packages":[{"name":"acme/package"}]}', $invalid],
            'package name not a string'      => ['{"packages":[{"name":7,"version":"1.2.3"}]}', $invalid],
            'truncated JSON'                 => ['{"packages": [', $syntax],
            'empty file'                     => ['', $syntax],
            'byte order mark'                => ["\xEF\xBB\xBF" . $valid, $syntax],
            'missing file'                   => [null, $noRead],
            'unreadable file'                => [self::UNREADABLE, $noRead],
        ];
    }

    private const UNREADABLE = "\0unreadable";

    /**
     * ComposerInfo reads XOOPS_TRUST_PATH/vendor/composer/installed.json. The bootstrap has
     * defined that constant, so each case runs the shipped method in its own process with
     * the constant set to a temporary folder (tests/fixtures/composer-installed-packages.php).
     */
    #[Test]
    #[DataProvider('installedFileProvider')]
    public function installedPackagesAreReadOrReported(?string $content, string $expected): void
    {
        $trust = $this->root . '/trust';
        $file  = $trust . '/vendor/composer/installed.json';
        mkdir(\dirname($file), 0775, true);
        if ($content === self::UNREADABLE) {
            if (DIRECTORY_SEPARATOR === '\\') {
                // Windows has no unreadable mode for chmod(); a folder in the file's place
                // fails to open with "Permission denied", as an unreadable file does elsewhere.
                mkdir($file);
            } else {
                file_put_contents($file, '{"packages":[]}');
                chmod($file, 0000);
                if (is_readable($file)) {
                    $this->markTestSkipped('this account reads files whatever their mode (root)');
                }
            }
        } elseif ($content !== null) {
            file_put_contents($file, $content);
        }

        $command = escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr '
            . escapeshellarg(\dirname(__DIR__, 3) . '/fixtures/composer-installed-packages.php') . ' '
            . escapeshellarg($trust) . ' 2>&1';
        exec($command, $output, $status);
        if (is_file($file)) {
            chmod($file, 0644);
        }

        $this->assertSame(0, $status, implode("\n", $output));
        $this->assertSame($expected, implode("\n", $output));
    }

    // ------------------------------------------------------------ SystemCorePreload: the redirect message, escaped once

    /**
     * An entity already in the message is kept; everything else is escaped with the HTML 4.01 table.
     */
    #[Test]
    public function theRedirectMessageIsEscapedOnceInHtml401(): void
    {
        $_SESSION['redirect_message'] = "Tom's &amp; \"q\"<br>next &apos; \xff";
        $method = new \ReflectionMethod(\SystemCorePreload::class, 'redirectMessageLiteral');
        $json   = (string) $method->invoke(null);

        // HTML 4.01 table: "'" is &#039;, and &apos; is not an entity there, so it is escaped.
        $this->assertSame("Tom&#039;s &amp; &quot;q&quot;<br>\nnext &amp;apos; \u{FFFD}", json_decode($json));
    }

    #[Test]
    public function theRedirectMessageLiteralIsAJavaScriptString(): void
    {
        $_SESSION['redirect_message'] = "<b>Saved</b> & <script>x()</script>'\"<BR/>2 &lt;3";
        $method = new \ReflectionMethod(\SystemCorePreload::class, 'redirectMessageLiteral');

        $literal = (string) $method->invoke(null);

        $this->assertSame("Saved &amp; x()&#039;&quot;<br>\n2 &lt;3", json_decode($literal));
        // Inside the quotes, every markup character is a JSON escape.
        $this->assertMatchesRegularExpression('/^"[^<>&\'"]*"$/', $literal);
    }

    // ------------------------------------------------------------ SystemFineUploadHandler: Filesystem::extension, ::mimeType (X-226)

    /**
     * @return array<string, array{string, string, string|null, int, array<string, mixed>}>
     */
    public static function uploadProvider(): array
    {
        $gif       = (string) base64_decode(self::GIF_BASE64);
        $badExt    = ['error' => 'File has an invalid extension, it should be one of gif, jpg, png.', 'preventRetry' => true];
        $badType   = ['error' => 'File is of an invalid type.', 'preventRetry' => true];

        return [
            'gif'                              => ['photo.gif', $gif, null, 1, ['stored' => 'photo.gif', 'mime' => 'image/gif']],
            'upper-case extension'             => ['PHOTO.GIF', $gif, null, 1, ['stored' => 'PHOTO.GIF', 'mime' => 'image/gif']],
            'mixed-case extension'             => ['photo.Gif', $gif, null, 1, ['stored' => 'photo.Gif', 'mime' => 'image/gif']],
            'double extension, image last'     => ['photo.php.gif', $gif, null, 1, ['stored' => 'photo.php.gif', 'mime' => 'image/gif']],
            'double extension, script last'    => ['photo.gif.php', $gif, null, 1, $badExt],
            'no extension'                     => ['photo', $gif, null, 1, $badExt],
            'trailing dot'                     => ['photo.', $gif, null, 1, $badExt],
            'extension of another image type'  => ['photo.png', $gif, null, 1, ['stored' => 'photo.png', 'mime' => 'image/gif']],
            'text file named gif'              => ['photo.gif', "plain text\n", null, 1, $badType],
            'qqfilename wins over file name'   => ['upload.bin', $gif, 'named.jpg', 1, ['stored' => 'named.jpg', 'mime' => 'image/gif']],
            'NUL in qqfilename'                => ['upload.bin', $gif, "photo.php\0.gif", 1, ['exception' => 'Invalid file name.']],
            'NUL in qqfilename, chunked upload' => ['upload.bin', $gif, "photo.php\0.gif", 2, ['stored' => '0', 'mime' => 'image/gif']],
        ];
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[Test]
    #[DataProvider('uploadProvider')]
    public function uploadIsCheckedByExtensionAndContent(string $name, string $content, ?string $qqfilename, int $parts, array $expected): void
    {
        $tmp = $this->root . '/php' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, $content);
        $_GET     = [];
        $_POST    = [];
        $_REQUEST = [];
        $_FILES   = ['qqfile' => ['name' => $name, 'type' => 'image/gif', 'tmp_name' => $tmp, 'error' => 0, 'size' => strlen($content)]];
        $_SERVER['CONTENT_TYPE'] = 'multipart/form-data; boundary=x';
        Request::setVar('qquuid', 'cr1', 'REQUEST');
        if ($qqfilename !== null) {
            Request::setVar('qqfilename', $qqfilename, 'REQUEST');
        }
        if ($parts > 1) {
            Request::setVar('qqtotalparts', (string) $parts, 'REQUEST');
            Request::setVar('qqpartindex', '0', 'REQUEST');
        }
        // Stops at the store, which needs a real HTTP upload: the case shows what passed the checks.
        $handler = new class (new \stdClass()) extends \SystemFineUploadHandler {
            protected function storeUploadedFile($target, $mimeType, $uuid)
            {
                return ['stored' => basename((string) $target), 'mime' => $mimeType];
            }
        };
        $handler->allowedExtensions = ['gif', 'jpg', 'png'];
        $handler->allowedMimeTypes  = ['image/gif', 'image/jpeg', 'image/png'];
        $handler->chunksFolder      = $this->root . '/chunks';

        try {
            $result = $handler->handleUpload($this->root . '/uploads');
        } catch (\RuntimeException $e) {
            $result = ['exception' => $e->getMessage()];
        }

        $this->assertSame($expected, $result);
    }

    // ------------------------------------------------------------ SystemFineUploadHandler: Filesystem::deleteDirectory (X-226)

    #[Test]
    public function deleteRemovesTheUploadFolderAndEverythingInIt(): void
    {
        mkdir($this->root . '/uploads/t1/sub/deeper', 0775, true);
        file_put_contents($this->root . '/uploads/t1/a.txt', 'a');
        file_put_contents($this->root . '/uploads/t1/sub/b.txt', 'b');
        file_put_contents($this->root . '/uploads/t1/sub/deeper/.hidden', 'c');

        [$result, $warnings] = $this->delete('t1');

        $this->assertSame(['success' => true, 'uuid' => 't1'], $result);
        $this->assertDirectoryDoesNotExist($this->root . '/uploads/t1');
        $this->assertSame([], $warnings);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function directoryLinkProvider(): array
    {
        return [
            'symbolic link'      => ['symlink'],
            'directory junction' => ['junction'],
        ];
    }

    /**
     * A link inside the upload folder to a folder outside it: the delete removes the link
     * itself and leaves the folder it points to, with everything in it, untouched.
     */
    #[Test]
    #[DataProvider('directoryLinkProvider')]
    public function deleteRemovesALinkWithoutTouchingItsTarget(string $type): void
    {
        mkdir($this->root . '/uploads/j1', 0775, true);
        mkdir($this->root . '/outside/sub', 0775, true);
        file_put_contents($this->root . '/outside/keep.txt', 'k');
        file_put_contents($this->root . '/outside/sub/keep2.txt', 'k2');
        file_put_contents($this->root . '/uploads/j1/a.txt', 'a');
        $reason = self::makeDirectoryLink($this->root . '/outside', $this->root . '/uploads/j1/link', $type);
        if ($reason !== null) {
            $this->markTestSkipped($reason);
        }

        [$result, $warnings] = $this->delete('j1');

        $this->assertSame(['success' => true, 'uuid' => 'j1'], $result);
        $this->assertDirectoryDoesNotExist($this->root . '/uploads/j1');
        $this->assertSame(['.', '..', 'keep.txt', 'sub'], scandir($this->root . '/outside'), 'the folder the link points to is untouched');
        $this->assertSame('k2', file_get_contents($this->root . '/outside/sub/keep2.txt'));
        $this->assertSame([], $warnings);
    }

    /**
     * An upload folder that is itself a link: the delete is refused, the link stays and the
     * folder it points to is untouched.
     */
    #[Test]
    #[DataProvider('directoryLinkProvider')]
    public function deleteRefusesAnUploadFolderThatIsALink(string $type): void
    {
        mkdir($this->root . '/outside/sub', 0775, true);
        file_put_contents($this->root . '/outside/keep.txt', 'k');
        file_put_contents($this->root . '/outside/sub/keep2.txt', 'k2');
        $reason = self::makeDirectoryLink($this->root . '/outside', $this->root . '/uploads/l1', $type);
        if ($reason !== null) {
            $this->markTestSkipped($reason);
        }

        [$result, $warnings] = $this->delete('l1');

        $this->assertSame(['success' => false, 'uuid' => 'l1', 'error' => 'Unable to delete the file.'], $result);
        $this->assertDirectoryExists($this->root . '/uploads/l1');
        $this->assertSame(['.', '..', 'keep.txt', 'sub'], scandir($this->root . '/outside'), 'the folder the link points to is untouched');
        $this->assertSame('k2', file_get_contents($this->root . '/outside/sub/keep2.txt'));
        $this->assertSame([], $warnings);
    }

    /**
     * The expired-chunk cleanup at the start of an upload: a plain expired chunk folder is
     * removed, a linked one stays and the folder it points to is untouched.
     */
    #[Test]
    #[DataProvider('directoryLinkProvider')]
    public function chunkCleanupLeavesALinkedChunkFolderAndItsTarget(string $type): void
    {
        mkdir($this->root . '/chunks/plain', 0775, true);
        file_put_contents($this->root . '/chunks/plain/0', 'p');
        mkdir($this->root . '/outside/sub', 0775, true);
        file_put_contents($this->root . '/outside/keep.txt', 'k');
        file_put_contents($this->root . '/outside/sub/keep2.txt', 'k2');
        $reason = self::makeDirectoryLink($this->root . '/outside', $this->root . '/chunks/linked', $type);
        if ($reason !== null) {
            $this->markTestSkipped($reason);
        }
        $tmp = $this->root . '/php' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, (string) base64_decode(self::GIF_BASE64, true));
        $_GET     = [];
        $_POST    = [];
        $_REQUEST = [];
        $_FILES   = ['qqfile' => ['name' => 'a.gif', 'type' => 'image/gif', 'tmp_name' => $tmp, 'error' => 0, 'size' => (int) filesize($tmp)]];
        $_SERVER['CONTENT_TYPE'] = 'multipart/form-data; boundary=x';
        Request::setVar('qquuid', 'cr2', 'REQUEST');
        $handler = new class (new \stdClass()) extends \SystemFineUploadHandler {
            protected function storeUploadedFile($target, $mimeType, $uuid)
            {
                return ['stored' => basename((string) $target)];
            }
        };
        $handler->allowedExtensions = ['gif', 'jpg', 'png'];
        $handler->allowedMimeTypes  = ['image/gif', 'image/jpeg', 'image/png'];
        $handler->chunksFolder      = $this->root . '/chunks';
        // Every run cleans up, and every chunk folder counts as expired.
        $handler->chunksCleanupProbability = 1;
        $handler->chunksExpireIn           = -1;

        $result = $handler->handleUpload($this->root . '/uploads');
        clearstatcache();

        $this->assertSame(['stored' => 'a.gif'], $result);
        $this->assertDirectoryDoesNotExist($this->root . '/chunks/plain');
        $this->assertDirectoryExists($this->root . '/chunks/linked');
        $this->assertSame(['.', '..', 'keep.txt', 'sub'], scandir($this->root . '/outside'), 'the folder the link points to is untouched');
        $this->assertSame('k2', file_get_contents($this->root . '/outside/sub/keep2.txt'));
    }

    /**
     * A file that cannot be removed: the delete stops there, so that file and the entries
     * after it are left, and it reports failure.
     */
    #[Test]
    public function deleteStopsAtAFileItCannotRemove(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('A read-only file blocks unlink() only on Windows; elsewhere the folder permissions decide.');
        }
        mkdir($this->root . '/uploads/r1', 0775, true);
        foreach (['a.txt', 'b.txt', 'c.txt'] as $file) {
            file_put_contents($this->root . '/uploads/r1/' . $file, 'x');
        }
        chmod($this->root . '/uploads/r1/b.txt', 0444);

        [$result, $warnings] = $this->delete('r1');

        $this->assertSame(['success' => false, 'uuid' => 'r1', 'error' => 'Unable to delete the file.'], $result);
        $this->assertSame(['.', '..', 'b.txt', 'c.txt'], scandir($this->root . '/uploads/r1'));
        $this->assertSame([], $warnings);
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function delete(string $uuid): array
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_REQUEST                  = [];
        Request::setVar('qquuid', $uuid, 'REQUEST');
        $handler  = new class (new \stdClass()) extends \SystemFineUploadHandler {};
        $uploads  = $this->root . '/uploads';
        $warnings = [];
        set_error_handler(static function (int $number, string $message) use (&$warnings): bool {
            // A warning silenced with @ is not counted, as XoopsLogger::handleError() skips it.
            if (!(error_reporting() & $number)) {
                return true;
            }
            // Up to PHP 8.5 the warning names the path, from 8.6 it does not; the disk state shows which entry.
            $warnings[] = (string) preg_replace('/^(\w+)\(.*\): /', '$1(): ', $message);

            return true;
        });
        try {
            $result = $handler->handleDelete(str_replace('/', DIRECTORY_SEPARATOR, $uploads));
        } finally {
            restore_error_handler();
        }
        clearstatcache();

        return [$result, $warnings];
    }

    /**
     * Makes a link to a directory.
     *
     * @return string|null null when the link exists, else why it cannot be made here
     */
    private static function makeDirectoryLink(string $target, string $link, string $type): ?string
    {
        if ($type === 'junction') {
            if (PHP_OS_FAMILY !== 'Windows') {
                return 'Directory junctions are a Windows feature.';
            }
            exec('cmd /c mklink /J ' . escapeshellarg(str_replace('/', '\\', $link)) . ' ' . escapeshellarg(str_replace('/', '\\', $target)) . ' 2>NUL', $output, $exit);

            return $exit === 0 && is_dir($link) ? null : 'mklink /J cannot create a junction here.';
        }
        if (!@symlink($target, $link)) {
            return 'A symbolic link to a directory cannot be created here (on Windows it needs the symbolic-link privilege or developer mode).';
        }

        return null;
    }

    private static function removeTree(string $path): void
    {
        if ($path === '' || !file_exists($path)) {
            return;
        }
        $real = (string) realpath($path);
        foreach (array_diff((array) scandir($path), ['.', '..']) as $entry) {
            $child = $path . '/' . $entry;
            // A link or junction is removed itself, never followed. On Windows readlink()
            // also answers for a plain folder, so a junction is told by where it leads.
            if (is_link($child) || realpath($child) !== $real . DIRECTORY_SEPARATOR . $entry) {
                @rmdir($child) || @unlink($child);
            } elseif (is_dir($child)) {
                self::removeTree($child);
            } else {
                @chmod($child, 0666);
                @unlink($child);
            }
        }
        @rmdir($path);
    }
}
