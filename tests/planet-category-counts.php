<?php

declare(strict_types=1);

// Run: php tests/planet-category-counts.php. No database connection or writes.
define('XOOPS_ROOT_PATH', dirname(__DIR__) . '/htdocs');
define('XOOPS_VERSION', 'XOOPS 2.8.0-Alpha1');
define('XOOPS_TRUST_PATH', XOOPS_ROOT_PATH . '/xoops_lib');
define('XOOPS_CACHE_PATH', XOOPS_ROOT_PATH . '/cache');
require XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
require XOOPS_ROOT_PATH . '/class/database/mysqldatabase.php';
require XOOPS_ROOT_PATH . '/kernel/object.php';
require XOOPS_ROOT_PATH . '/include/functions.php';

class XoopsDatabaseFactory
{
    public static function getDatabaseConnection(): XoopsMySQLDatabaseSafe
    {
        static $database;
        if ($database === null) {
            $database = new class extends XoopsMySQLDatabaseSafe {
                public array $rows = [];
                public bool $failQuery = false;
                private mysqli_result $result;

                public function __construct()
                {
                    $this->result = (new ReflectionClass(mysqli_result::class))->newInstanceWithoutConstructor();
                    $this->setPrefix('test');
                }

                public function query($sql, $limit = 0, $start = 0)
                {
                    if (!str_starts_with($sql, 'SELECT ') || !str_contains($sql, 'GROUP BY ')) {
                        throw new LogicException('Only the category-count SELECT is allowed.');
                    }
                    return $this->failQuery ? false : $this->result;
                }

                public function fetchRow($result)
                {
                    if ($result !== $this->result) {
                        throw new LogicException('Cannot fetch a failed query.');
                    }
                    return array_shift($this->rows) ?? false;
                }

                public function exec(string $sql): bool
                {
                    throw new LogicException('This test must not write to the database.');
                }
            };
        }
        return $database;
    }
}
$database = XoopsDatabaseFactory::getDatabaseConnection();
$GLOBALS['xoopsDB'] = $database;
$GLOBALS['xoopsModule'] = null;
$GLOBALS['xoopsConfig'] = ['server_TZ' => 0, 'language' => 'english'];
$GLOBALS['xoops'] = new class {
    public function path(string $path): string
    {
        return XOOPS_ROOT_PATH . '/' . $path;
    }
};
require XOOPS_ROOT_PATH . '/language/english/global.php';
require XOOPS_ROOT_PATH . '/modules/planet/bootstrap.php';
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$helper = (new ReflectionClass(XoopsModules\Planet\Helper::class))->newInstanceWithoutConstructor();
$failures = [];
$cases = [
    'empty result' => [[], false, []],
    'rows followed by EOF' => [[['2', '3'], ['5', '7']], false, [2 => '3', 5 => '7']],
    'zero category and count' => [[['0', '0']], false, [0 => '0']],
    'query failure' => [[], true, false],
];
foreach (['Blog', 'Article'] as $name) {
    $handler = $helper->getHandler($name);
    foreach ($cases as $label => [$rows, $failQuery, $expected]) {
        $database->rows = $rows;
        $database->failQuery = $failQuery;
        try {
            if ($handler->getCountsByCategory() !== $expected) {
                throw new RuntimeException('Category counts did not preserve the result.');
            }
        } catch (Throwable $error) {
            $failures[] = "$name $label: " . $error->getMessage();
        }
    }
}
foreach ($failures as $failure) {
    fwrite(STDERR, "FAIL: $failure\n");
}
echo '8 Planet category-count cases; ', count($failures), " failures\n";
exit($failures === [] ? 0 : 1);
