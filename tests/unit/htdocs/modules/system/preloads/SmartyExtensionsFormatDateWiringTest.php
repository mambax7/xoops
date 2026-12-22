<?php
/**
 * The System Smarty-extensions preload gives FormatExtension core's formatTimestamp()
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

namespace modulessystem;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Characterization test: SystemSmartyextensionsPreload passes core's formatTimestamp()
 * to FormatExtension, so format_date renders a Unix timestamp the way XOOPS does.
 */
#[Group('core-replacement')]
final class SmartyExtensionsFormatDateWiringTest extends TestCase
{
    #[Test]
    public function preloadRegistersFormatExtensionForNumericTimestamps(): void
    {
        require_once XOOPS_ROOT_PATH . '/modules/system/preloads/smartyextensions.php';

        $ref = new \ReflectionProperty(\SystemSmartyextensionsPreload::class, 'registry');
        $registry = $ref->getValue();
        $hadSecurity = array_key_exists('xoopsSecurity', $GLOBALS);
        $origSecurity = $GLOBALS['xoopsSecurity'] ?? null;

        $smarty = new \Smarty\Smarty();
        $smarty->setLeftDelimiter('<{');
        $smarty->setRightDelimiter('}>');
        $compileDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xoops_format_date_' . bin2hex(random_bytes(4));
        mkdir($compileDir, 0755, true);
        $smarty->setCompileDir($compileDir);

        try {
            $ref->setValue(null, null);
            $GLOBALS['xoopsSecurity'] = new \XoopsSecurity();
            \SystemSmartyextensionsPreload::eventCoreClassTemplateNew([$smarty]);

            $ts = 1700000000;
            $smarty->assign('ts', $ts);

            // Numeric timestamps go through formatTimestamp(), so 's' is the XOOPS short date format.
            self::assertSame(
                (string) formatTimestamp($ts, 'Y-m-d H:i:s'),
                $smarty->fetch("string:<{\$ts|format_date:'Y-m-d H:i:s'}>"),
            );
            self::assertSame(
                (string) formatTimestamp($ts, 's'),
                $smarty->fetch("string:<{\$ts|format_date:'s'}>"),
            );
        } finally {
            $ref->setValue(null, $registry);
            if (!$hadSecurity) {
                unset($GLOBALS['xoopsSecurity']);
            } else {
                $GLOBALS['xoopsSecurity'] = $origSecurity;
            }
            \Xoops\Helpers\Utility\Filesystem::deleteDirectory($compileDir);
        }
    }

    /**
     * A guest sees a timestamp in the site time zone
     */
    #[Test]
    public function guestSeesTimestampInSiteTimeZone(): void
    {
        // 1700000000 is 2023-11-14 22:13:20 UTC, so 17:13:20 at UTC-5.
        self::assertSame('2023-11-14 17:13:20', self::renderAsGuest("<{\$ts|format_date:'Y-m-d H:i:s'}>", 1700000000));
    }

    /**
     * relative_time shifts both times into the guest's calendar
     *
     * Both the timestamp and the current time go through formatTimestamp(), so at a site
     * offset of UTC-5 a time 2 hours 30 minutes ago is still "2 hours ago", and one 3 days
     * and 30 minutes ahead is "3 days from now". A shift of only one of the two times would
     * be 5 hours off and give "7 hours ago" or "2 days from now".
     */
    #[Test]
    public function relativeTimeShiftsBothTimesIntoTheGuestCalendar(): void
    {
        self::assertSame('2 hours ago', self::renderAsGuest('<{$ts|relative_time}>', time() - 9000));
        self::assertSame('3 days from now', self::renderAsGuest('<{$ts|relative_time}>', time() + 3 * 86400 + 1800));
    }

    /**
     * Renders a template for a guest at a site time zone of UTC-5, with $ts assigned
     *
     * Runs in a child PHP process: the test bootstrap defines a formatTimestamp() stub that
     * ignores time zones, and the real one in include/functions.php cannot replace it here.
     * The child loads the real function and XoopsLocal; the database the group permission
     * handler asks for is a double that never connects.
     */
    private static function renderAsGuest(string $template, int $timestamp): string
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xoops_format_date_tz_' . bin2hex(random_bytes(4));
        self::assertTrue(mkdir($directory . DIRECTORY_SEPARATOR . 'compile', 0700, true));
        $script = <<<'PHP'
<?php
declare(strict_types=1);

[, $root, $compileDir, $template, $timestamp] = $argv;
define('XOOPS_ROOT_PATH', $root);
define('XOOPS_PATH', $root . '/xoops_lib');
define('XOOPS_TRUST_PATH', $root . '/xoops_lib');
define('XOOPS_VAR_PATH', $root . '/xoops_data');
define('XOOPS_URL', 'http://localhost');
define('XOOPS_DB_PREFIX', 'xoops');
define('DS', DIRECTORY_SEPARATOR);

require XOOPS_PATH . '/vendor/autoload.php';
require XOOPS_ROOT_PATH . '/class/xoopsload.php';
require XOOPS_ROOT_PATH . '/include/functions.php';
require XOOPS_ROOT_PATH . '/language/english/global.php';
require XOOPS_ROOT_PATH . '/kernel/object.php';
require XOOPS_ROOT_PATH . '/class/database/database.php';
require XOOPS_ROOT_PATH . '/class/database/mysqldatabase.php';
require XOOPS_ROOT_PATH . '/class/xoopskernel.php';
$GLOBALS['xoops'] = new xos_kernel_Xoops2();

class XoopsPreloadItem
{
}

final class XoopsDatabaseFactory
{
    public static function getDatabaseConnection(): XoopsMySQLDatabase
    {
        return new class extends XoopsMySQLDatabaseSafe {
        };
    }
}

// Site time zone UTC-5, server time zone 0, no member logged in.
$GLOBALS['xoopsConfig'] = ['language' => 'english', 'default_TZ' => '-5', 'server_TZ' => '0'];
$GLOBALS['xoopsUser']   = null;

require XOOPS_ROOT_PATH . '/modules/system/preloads/smartyextensions.php';

$smarty = new Smarty\Smarty();
$smarty->setLeftDelimiter('<{');
$smarty->setRightDelimiter('}>');
$smarty->setCompileDir($compileDir);
SystemSmartyextensionsPreload::eventCoreClassTemplateNew([$smarty]);
$smarty->assign('ts', (int) $timestamp);
echo $smarty->fetch('string:' . $template);
PHP;
        file_put_contents($directory . DIRECTORY_SEPARATOR . 'run.php', $script);

        try {
            $process = proc_open(
                [
                    PHP_BINARY, '-d', 'date.timezone=UTC', '-d', 'display_errors=stderr',
                    $directory . DIRECTORY_SEPARATOR . 'run.php',
                    XOOPS_ROOT_PATH, $directory . DIRECTORY_SEPARATOR . 'compile',
                    $template, (string) $timestamp,
                ],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            self::assertIsResource($process);
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), $errors . $output);
        } finally {
            \Xoops\Helpers\Utility\Filesystem::deleteDirectory($directory);
        }
        self::assertSame('', $errors);

        return (string) $output;
    }
}
