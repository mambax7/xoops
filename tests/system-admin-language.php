<?php

declare(strict_types=1);

// Run: php tests/system-admin-language.php [language] (no site bootstrap or database).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

define('XOOPS_ROOT_PATH', dirname(__DIR__) . '/htdocs');
require XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
require XOOPS_ROOT_PATH . '/include/functions.php';

$GLOBALS['xoopsConfig'] = ['language' => $argv[1] ?? 'english'];
$GLOBALS['xoops'] = new class {
    public function path(string $path): string
    {
        return XOOPS_ROOT_PATH . '/' . $path;
    }
};

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
try {
    if (defined('_AM_SYSTEM_DBUPDATED')) {
        throw new RuntimeException('The parent catalog must not be preloaded.');
    }
    if (xoops_loadLanguage('admin/modulesadmin', 'system') === false
        || !defined('_AM_SYSTEM_DBUPDATED')
        || _AM_SYSTEM_MODULES_DBUPDATE !== _AM_SYSTEM_DBUPDATED) {
        throw new RuntimeException('System admin sections must load their parent language catalog.');
    }
    xoops_loadLanguage('admin/modulesadmin', 'system');
    if (xoops_loadLanguage('nonexistent-test-catalog', 'system') !== false) {
        throw new RuntimeException('Missing catalogs must still return false.');
    }
} finally {
    restore_error_handler();
}

echo 'PASS: direct System admin catalog loading, aliases, and repeat loads ('
    . $GLOBALS['xoopsConfig']['language'] . ").\n";
