<?php
/**
 * Concurrent System permission form saves on a disposable MySQL database.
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

use Xmf\Permissions\CoreGroupPermissionGateway;

if (!getenv('XOOPS_2FA_TEST_DATABASE')) {
    exit("SKIP: configure a disposable database as in twofactor/README.md.\n");
}
$worker = isset($argv[1]);
if (!$worker) {
    $prefix = 'twofactor_test_' . bin2hex(random_bytes(8));
    $dir = sys_get_temp_dir() . '/' . $prefix;
    mkdir($dir, 0700);
    putenv('XOOPS_2FA_TEST_DIR=' . $dir);
    putenv('XOOPS_2FA_TEST_PREFIX=' . $prefix);
}
require __DIR__ . '/twofactor/bootstrap.php';
require XOOPS_ROOT_PATH . '/kernel/object.php';
require XOOPS_ROOT_PATH . '/kernel/groupperm.php';
require_once XOOPS_ROOT_PATH . '/class/criteria.php';

// Only the web environment is simulated. Both workers use core's handler and the shipped XMF.
class MyTextSanitizer
{
    public static function getInstance(): self
    {
        return new self();
    }
}

function xoops_getHandler(string $name): object
{
    return $name === 'groupperm' ? $GLOBALS['handler'] : $GLOBALS['xoopsUser'];
}

function xoops_getenv(string $key): string
{
    return '';
}

function redirect_header(string $url, int $delay, string $message): void
{
    echo $message;
}

$xoopsDB = $db = testDatabase();
$db->allowWebChanges = true;
$db->logger = new class {
    public function __call(string $name, array $args): void
    {
    }
};
$handler = new XoopsGroupPermHandler($db);
$gateway = new CoreGroupPermissionGateway($handler);
$controller = XOOPS_VAR_PATH . '/modules/system/admin/groupperm.php';
if ($worker) {
    $xoopsUser = $xoopsSecurity = new class {
        public function isAdmin(int $id): bool
        {
            return $id === 7;
        }

        public function get(int $id): self
        {
            return $this;
        }

        public function getVar(string $name): bool
        {
            return $name === 'isactive';
        }

        public function getGroupList(): array
        {
            return array_combine(range(1, 5), range(1, 5));
        }

        public function check(): bool
        {
            return true;
        }
    };
    define('_MD_AM_PERMRESETNG', 'reset failed %s');
    define('_MD_AM_PERMADDOK', 'ok');
    define('_MD_AM_PERMADDNG', 'failed');
    define('_MD_AM_PERMADDNGP', 'parent');
    if ($argv[1] === 'selections') {
        $save = static function (array $data) use ($controller, $xoopsUser): void {
            $_POST = ['modid' => '7', 'perms' => ['view' => $data]];
            require $controller;
        };
        $scope = ['parents' => [9 => ''], 'itemname' => [9 => 'First']];
        $complete = $scope + ['complete' => '1'];
        $save($scope);
        $save($complete + ['groups' => 'invalid']);
        $save(['parents' => [], 'complete' => '1'] + $scope);
        check($gateway->groupIds('view', 9, 7) === [1], 'Incomplete submissions must preserve grants');
        $save($complete + ['groups' => [1 => [9 => '1'], 3 => [9 => '1']]]);
        check($gateway->groupIds('view', 9, 7) === [1, 3], 'Add a grant');
        $save($complete + ['groups' => [3 => [9 => '1']]]);
        check($gateway->groupIds('view', 9, 7) === [3], 'Remove one grant');
        $save($complete);
        check($gateway->groupIds('view', 9, 7) === [], 'Remove the last grant without a groups field');
        check($gateway->groupIds('view', 10, 7) === [2], 'Omitted item must keep its grants');
        $save($complete + ['groups' => [1 => [9 => '1']]]);
        $tree = ['parents' => [9 => '', 10 => '9'], 'itemname' => [9 => 'First', 10 => 'Child']];
        $save($tree);
        check($gateway->groupIds('view', 9, 7) === [1], 'Missing marker must preserve parent grants');
        check($gateway->groupIds('view', 10, 7) === [2], 'Missing marker must preserve child grants');
        $save($tree + ['complete' => '1']);
        check($gateway->groupIds('view', 9, 7) === [], 'Unchecked tree must clear parent grants');
        check($gateway->groupIds('view', 10, 7) === [], 'Unchecked tree must clear child grants');
        check($gateway->groupIds('edit', 9, 7) === [4], 'Other permission must keep its grants');
        exit;
    }
    if ($argv[1] === 'partial') {
        // Refuse additions for group 5 while keeping the real reads, locks and other writes.
        $handler = new class($db) extends XoopsGroupPermHandler {
            public function addRight($gperm_name, $gperm_itemid, $gperm_groupid, $gperm_modid = 1)
            {
                return $gperm_groupid !== 5 && parent::addRight($gperm_name, $gperm_itemid, $gperm_groupid, $gperm_modid);
            }
        };
        $view = [
            'groups' => [1 => [9 => '1'], 5 => [10 => '1']], // Item 11 is unchecked.
            'parents' => [9 => '', 10 => '', 11 => ''],
            'itemname' => [9 => 'First', 10 => 'Second & "more"', 11 => 'Third'],
        ];
        $edit = $view;
        $edit['itemname'][9] = "First\xFF item";
        $edit['groups'] = [5 => [9 => '1', 10 => '1']]; // Two failures for the same permission.
        $_POST = ['modid' => '7', 'perms' => ['view' => $view, 'edit' => $edit]];
    } else {
        $groups = array_fill_keys(explode(',', $argv[1]), [9 => '1']);
        $groups[1] = [10 => '1']; // Missing parent, must be rejected.
        $_POST = ['modid' => '7', 'perms' => ['view' => [
            'groups' => $groups,
            'parents' => [9 => '', 10 => '9'],
            'itemname' => [9 => 'Category', 10 => 'Child'],
        ]]];
    }
    require $controller;
    exit;
}

mkdir(dirname($controller), 0700, true);
mkdir($dir . '/include');
touch($dir . '/include/cp_header.php');
copy(XOOPS_ROOT_PATH . '/modules/system/admin/groupperm.php', $controller);
$table = $db->prefix('group_permission');
$schema = file_get_contents(XOOPS_ROOT_PATH . '/install/sql/mysql.structure.sql');
check(preg_match('/CREATE TABLE group_permission \(.*?\) ENGINE=[^;]+;/s', $schema, $match) === 1, 'Install DDL');
$db->conn->query(str_replace('CREATE TABLE group_permission', 'CREATE TABLE ' . $table, $match[0]));
check($handler->addRight('view', 9, 1, 7) && $handler->addRight('view', 10, 1, 7), 'Seed grants');
$jobs = [];
try {
    $barrier = $gateway->withItemLock(7, 9, function () use ($db, $gateway, &$jobs): void {
        foreach (['2,3', '4,5'] as $selection) {
            $proc = proc_open([PHP_BINARY, __FILE__, $selection], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            check(is_resource($proc), 'Start permission writer');
            $jobs[] = [$proc, $pipes];
        }
        // Prove both writes actually overlap and wait for XMF before changing the old grants.
        $until = microtime(true) + 5;
        do {
            $sql = "SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE DB = DATABASE() AND INFO LIKE 'SELECT GET_LOCK(%'";
            if ((int) $db->conn->query($sql)->fetch_row()[0] === 2) {
                check($gateway->groupIds('view', 9, 7) === [1], 'Earlier grants removed before lock');
                return;
            }
            usleep(20000);
        } while (microtime(true) < $until);
        foreach ($jobs as [$proc, $pipes]) {
            if (!proc_get_status($proc)['running']) {
                throw new RuntimeException('Writer bypassed lock or failed ' . stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]));
            }
        }
        throw new RuntimeException('Both saves must wait for the XMF item lock');
    });
    check($barrier['locked'], 'Acquire item lock');
    foreach ($jobs as [$proc, $pipes]) {
        $result = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        check(proc_close($proc) === 0 && $error === '' && $result === 'failed (parent)<br>ok<br>ok', 'Save failed ' . $error . $result);
    }
    check(in_array($gateway->groupIds('view', 9, 7), [[2, 3], [4, 5]], true), 'Expected one complete selection');
    check($gateway->groupIds('view', 10, 7) === [], 'Unchecked child should lose its grant');
    check($db->conn->query("SELECT COUNT(*) FROM $table")->fetch_row()[0] === '2', 'Unexpected extra rows');
    check($handler->addRight('view', 10, 2, 7) && $handler->addRight('view', 11, 3, 7), 'Seed partial save');
    $proc = proc_open([PHP_BINARY, __FILE__, 'partial'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    check(is_resource($proc), 'Start partial save');
    $result = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    check(proc_close($proc) === 0 && $error === '', 'Partial save failed ' . $error);
    check($gateway->groupIds('view', 9, 7) === [1], 'First item must change');
    check($gateway->groupIds('view', 10, 7) === [2], 'Failed item must keep its grants');
    check($gateway->groupIds('view', 11, 7) === [], 'Later unchecked item must lose its grant');
    $second = '<strong>Second &amp; &quot;more&quot;</strong>';
    check($result === implode('<br>', [
        'ok',
        'reset failed (view): ' . $second,
        "reset failed (edit): <strong>First\u{FFFD} item</strong>",
        'reset failed (edit): ' . $second,
    ]), 'Unexpected messages ' . $result);
    check($handler->addRight('edit', 9, 4, 7), 'Seed another permission');
    $proc = proc_open([PHP_BINARY, __FILE__, 'selections'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    check(is_resource($proc), 'Start selection saves');
    $result = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    check(proc_close($proc) === 0 && $error === '', 'Selection saves failed ' . $error . $result);
    echo "PASS add, remove some, remove all and partial permission forms\n";
    echo "PASS concurrent group permission saves\n";
} finally {
    foreach ($jobs as [$proc, $pipes]) {
        if (is_resource($proc)) {
            proc_terminate($proc);
            proc_close($proc);
        }
    }
}
