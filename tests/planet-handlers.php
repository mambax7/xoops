<?php

declare(strict_types=1);

// Run: php tests/planet-handlers.php. Uses real Planet classes without a database connection.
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
                public function query($sql, $limit = 0, $start = 0)
                {
                    throw new LogicException('Handler loading must not query the database.');
                }
                public function exec(string $sql): bool
                {
                    throw new LogicException('Handler loading must not write to the database.');
                }
            };
            $database->setPrefix('test');
        }
        return $database;
    }
}
$GLOBALS['xoopsDB'] = XoopsDatabaseFactory::getDatabaseConnection();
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
foreach (['Category', 'Blog', 'Article', 'Bookmark', 'Rate', 'Xml'] as $name) {
    try {
        $handler = $helper->getHandler($name);
        if (!$handler instanceof ('Planet' . $name . 'Handler')) {
            throw new RuntimeException('The legacy Planet handler was not loaded.');
        }
        if ($handler !== $helper->getHandler(strtolower($name))) {
            throw new RuntimeException('Handler lookups must reuse the Core handler cache.');
        }
        if ($name === 'Xml' && !$handler->create('RSS2.0') instanceof UniversalFeedCreator) {
            throw new RuntimeException('The feed handler cannot create its feed.');
        }
        if ($name !== 'Xml' && !($handler->create() instanceof XoopsObject)) {
            throw new RuntimeException('Handler cannot create its entity.');
        }
    } catch (Throwable $error) {
        $failures[] = "$name: " . $error->getMessage();
    }
}
foreach ($failures as $failure) {
    fwrite(STDERR, "FAIL: $failure\n");
}
echo '6 Planet handlers; ', count($failures), " failures\n";
exit($failures === [] ? 0 : 1);
