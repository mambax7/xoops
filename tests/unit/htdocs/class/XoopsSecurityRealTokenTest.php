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

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Runs the REAL class/xoopssecurity.php token round trip in a child process.
 *
 * The suite bootstrap defines a stub XoopsSecurity before any test can load
 * the real file, so XoopsSecurityTest works on a mirror of the source. This
 * test loads the real file in a separate PHP process with a session store of
 * its own and reports each scenario as JSON. Any PHP warning in the child
 * (for example an unguarded $_SERVER['HTTP_USER_AGENT'] read) is turned into
 * a failure.
 *
 * @category  Xoops
 * @package   Tests
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversNothing]
final class XoopsSecurityRealTokenTest extends TestCase
{
    /**
     * The real isSameOrigin() (sign-in intent and checkReferer() both use it):
     * scheme, host and effective port must all match XOOPS_URL exactly.
     */
    #[Test]
    public function realClassSameOriginComparesSchemeHostAndPortExactly(): void
    {
        $root   = var_export(XOOPS_ROOT_PATH, true);
        $script = <<<PHP
<?php
declare(strict_types=1);
define('XOOPS_ROOT_PATH', {$root});
define('XOOPS_DB_PREFIX', 'xt');
define('XOOPS_URL', 'http://example.test');
require XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
\$xoopsLogger = new class { public function addExtra(string \$a, string \$b): void {} };
require XOOPS_ROOT_PATH . '/class/xoopssecurity.php';
\$s = new XoopsSecurity();
\$r = [];
foreach (json_decode(\$argv[1], true) as \$url) {
    \$r[\$url] = \$s->isSameOrigin(\$url);
}
echo json_encode(\$r);
PHP;
        $expected = [
            'http://example.test'                  => true,
            'http://example.test/user.php?op=x'    => true,
            'http://EXAMPLE.test:80/'              => true,
            'http://example.test.attacker.test/'   => false, // prefix-sharing host
            'http://example.test@attacker.test/'   => false, // userinfo: the host is attacker.test
            'http://attacker.test/?example.test'   => false,
            'http://example.test:8080/'            => false, // non-default port
            'https://example.test/'                => false, // other scheme, other default port
            'null'                                 => false,
            ''                                     => false,
            '/user.php'                            => false, // no host
        ];
        $file = (string) tempnam(sys_get_temp_dir(), 'xsec');
        try {
            file_put_contents($file, $script);
            $process = proc_open(
                [PHP_BINARY, $file, json_encode(array_keys($expected), JSON_THROW_ON_ERROR)],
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
            unlink($file);
        }

        self::assertSame($expected, json_decode((string) $output, true, 512, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function realClassTokenContract(): void
    {
        $directory = sys_get_temp_dir() . '/xoops-security-' . bin2hex(random_bytes(4));
        self::assertTrue(mkdir($directory, 0700, true));
        $root     = var_export(XOOPS_ROOT_PATH, true);
        $script   = <<<PHP
<?php
declare(strict_types=1);
set_error_handler(static function (int \$no, string \$str, string \$file, int \$line): bool {
    throw new ErrorException(\$str, 0, \$no, \$file, \$line);
});
define('XOOPS_ROOT_PATH', {$root});
define('XOOPS_DB_PREFIX', 'xt');
define('XOOPS_URL', 'http://example.test');
require XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
\$xoopsLogger = new class { public function addExtra(string \$a, string \$b): void {} };
require XOOPS_ROOT_PATH . '/class/xoopssecurity.php';
session_start();
\$_SERVER['HTTP_USER_AGENT'] = 'Agent/1.0';
\$s = new XoopsSecurity();
\$r = [];

\$t = \$s->createToken();
\$r['shape'] = ['hex32' => (bool) preg_match('/^[a-f0-9]{32}\$/', \$t), 'entry' => \$_SESSION['XOOPS_TOKEN_SESSION'][0]];
\$r['legacyDigestOfNewEntry'] = \$s->validateToken(md5(\$r['shape']['entry']['id'] . 'Agent/1.0' . XOOPS_DB_PREFIX));
\$r['roundTrip'] = \$s->validateToken(\$t);
\$r['replay'] = \$s->validateToken(\$t);

\$t = \$s->createToken();
\$_SERVER['HTTP_USER_AGENT'] = 'Agent/2.0';
\$r['uaChange'] = \$s->validateToken(\$t);

\$t = \$s->createToken();
unset(\$_SERVER['HTTP_USER_AGENT']);
\$r['noUa'] = \$s->validateToken(\$t);

\$_SERVER['HTTP_USER_AGENT'] = 'Agent/1.0';
\$_SESSION['XOOPS_TOKEN_SESSION'] = [['id' => 'legacy-secret', 'expire' => time() + 300]];
\$r['legacyWrong'] = \$s->validateToken(str_repeat('0', 32));
\$r['legacy'] = \$s->validateToken(md5('legacy-secret' . 'Agent/1.0' . XOOPS_DB_PREFIX));
\$r['legacyReplay'] = \$s->validateToken(md5('legacy-secret' . 'Agent/1.0' . XOOPS_DB_PREFIX));

\$_SESSION['XOOPS_TOKEN_SESSION'] = [['id' => '', 'expire' => time() + 300]];
\$r['emptyId'] = \$s->validateToken(md5('' . 'Agent/1.0' . XOOPS_DB_PREFIX));

\$s->clearTokens();
\$oldForm = \$s->createToken();
for (\$i = 0; \$i < 50; ++\$i) {
    \$s->createToken();
}
\$r['oldForm'] = \$s->validateToken(\$oldForm);

\$first = \$s->createToken();
for (\$i = 0; \$i < 98; ++\$i) {
    \$s->createToken();
}
\$last = \$s->createToken();
\$r['firstRow'] = \$s->validateToken(\$first);
\$r['lastRow'] = \$s->validateToken(\$last);

\$s->clearTokens();
\$other = \$s->createToken(300, 'OTHER');
\$oldest = \$s->createToken();
for (\$i = 0; \$i < 148; ++\$i) {
    \$s->createToken();
}
\$s->createToken(-10);
\$s->createToken();
\$r['expiredBeforeTrim'] = \$s->validateToken(\$oldest, false);
for (\$i = 0; \$i < 150; ++\$i) {
    \$latest = \$s->createToken();
}
\$r['count'] = count(\$_SESSION['XOOPS_TOKEN_SESSION']);
\$r['sessionBytes'] = strlen(session_encode());
\$r['oldest'] = \$s->validateToken(\$oldest, false);
\$r['latest'] = \$s->validateToken(\$latest);
\$r['other'] = \$s->validateToken(\$other, true, 'OTHER');

\$count = static fn (): int => array_sum(array_map(static fn (\$list): int => is_array(\$list) ? count(\$list) : 0, \$_SESSION));
\$_SESSION = ['MODULE_SESSION' => ['a' => 1, 'b' => 2]];
foreach (['ONE', 'TWO', 'THREE'] as \$name) {
    \$tokens = [];
    for (\$i = 0; \$i < 150; ++\$i) {
        \$tokens[] = \$s->createToken(300, \$name);
    }
}
\$r['threeNames'] = [\$count(), strlen(session_encode()) < 50000];
\$r['firstOfCurrentName'] = \$s->validateToken(\$tokens[0], true, 'THREE');
\$r['newestOfOtherName'] = count(\$_SESSION['ONE_SESSION'] ?? []) > 0 && count(\$_SESSION['TWO_SESSION'] ?? []) > 0;
\$r['moduleData'] = \$_SESSION['MODULE_SESSION'];

\$_SESSION = [];
for (\$i = 0; \$i < 400; ++\$i) {
    \$newest = \$s->createToken(300, 'SCOPE' . \$i);
}
\$r['manyNames'] = [\$count(), count(\$_SESSION), \$s->validateToken(\$newest, true, 'SCOPE399')];

echo json_encode(\$r);
PHP;
        file_put_contents($directory . '/run.php', $script);
        try {
            $process = proc_open(
                [PHP_BINARY, '-d', 'output_buffering=0', '-d', 'session.save_path=' . $directory, $directory . '/run.php'],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            self::assertIsResource($process);
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), $errors . $output);
            $r = json_decode((string) $output, true, 512, JSON_THROW_ON_ERROR);
        } finally {
            foreach (glob($directory . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($directory);
        }

        self::assertTrue($r['shape']['hex32'], 'token stays 32 hex characters');
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $r['shape']['entry']['token'] ?? '', 'the public value is stored in the entry');
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $r['shape']['entry']['id'], 'pre-2.7.4 code reads id unguarded and hashes it; it must be random');
        self::assertNotSame($r['shape']['entry']['id'], $r['shape']['entry']['token']);
        self::assertFalse($r['legacyDigestOfNewEntry'], 'the old digest of a new entry is not a valid token');
        self::assertTrue($r['roundTrip']);
        self::assertFalse($r['replay'], 'token is single use');
        self::assertTrue($r['uaChange'], 'a User-Agent change no longer rejects the form');
        self::assertTrue($r['noUa'], 'no warning and no rejection without a User-Agent header');
        self::assertFalse($r['legacyWrong']);
        self::assertTrue($r['legacy'], 'a token issued before the upgrade still validates');
        self::assertFalse($r['legacyReplay']);
        self::assertFalse($r['emptyId']);
        self::assertTrue($r['oldForm']);
        self::assertTrue($r['firstRow']);
        self::assertTrue($r['lastRow']);
        self::assertTrue($r['expiredBeforeTrim']);
        self::assertSame(150, $r['count']);
        self::assertLessThan(65_535, $r['sessionBytes']);
        self::assertFalse($r['oldest']);
        self::assertTrue($r['latest']);
        self::assertTrue($r['other']);
        self::assertSame([252, true], $r['threeNames'], 'all names together stay below the limit; two values belong to a module');
        self::assertTrue($r['firstOfCurrentName'], 'a page with 150 forms keeps them all');
        self::assertTrue($r['newestOfOtherName'], 'the other names share the rest');
        self::assertSame(['a' => 1, 'b' => 2], $r['moduleData'], 'other session data is left alone');
        self::assertSame([250, 250, true], $r['manyNames'], 'names with a single token are limited too');
    }

    /** The page that keeps a session alive also keeps its open forms valid. */
    #[Test]
    public function openFormsGetTheFullTimeAgainButExpiredOnesDoNot(): void
    {
        $root   = var_export(XOOPS_ROOT_PATH, true);
        $script = <<<PHP
<?php
declare(strict_types=1);
define('XOOPS_ROOT_PATH', {$root});
require XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
require XOOPS_ROOT_PATH . '/class/xoopssecurity.php';
ini_set('session.gc_maxlifetime', '1200');
\$now = time();
\$_SESSION = [
    'XOOPS_TOKEN_SESSION' => [['token' => 'open', 'expire' => \$now + 5], ['token' => 'expired', 'expire' => \$now - 5]],
    'OTHER_SESSION'       => [['token' => 'longer', 'expire' => \$now + 9000], ['token' => 'short', 'expire' => \$now + 5]],
    'mine'                => ['expire' => 1],
];
(new XoopsSecurity())->renewTokens();
echo json_encode([
    'open'    => \$_SESSION['XOOPS_TOKEN_SESSION'][0]['expire'] - \$now,
    'expired' => \$_SESSION['XOOPS_TOKEN_SESSION'][1]['expire'] - \$now,
    'longer'  => \$_SESSION['OTHER_SESSION'][0]['expire'] - \$now,
    'short'   => \$_SESSION['OTHER_SESSION'][1]['expire'] - \$now,
    'mine'    => \$_SESSION['mine'],
]);
PHP;
        $file = (string) tempnam(sys_get_temp_dir(), 'xsec');
        try {
            file_put_contents($file, $script);
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
        } finally {
            unlink($file);
        }
        self::assertSame(0, $status, implode("\n", $lines));
        $result = json_decode((string) end($lines), true, 512, JSON_THROW_ON_ERROR);

        self::assertEqualsWithDelta(1200, $result['open'], 3);
        self::assertEqualsWithDelta(1200, $result['short'], 3, 'the lists of modules too');
        self::assertSame(-5, $result['expired']);
        self::assertSame(9000, $result['longer'], 'a longer time is not cut');
        self::assertSame(['expire' => 1], $result['mine'], 'other session data is left alone');
    }
}
