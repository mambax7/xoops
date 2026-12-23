<?php
declare(strict_types=1);

// Run in a fresh process per language: php tests/system-language-fallback.php catalan
define('XOOPS_ROOT_PATH', dirname(__DIR__) . '/htdocs');
require XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
require XOOPS_ROOT_PATH . '/include/functions.php';
require XOOPS_ROOT_PATH . '/modules/system/include/functions.php';
require XOOPS_ROOT_PATH . '/modules/system/constants.php';

$language = $argv[1] ?? 'catalan';
if (!preg_match('/^[a-z_]+$/D', $language)) {
    throw new InvalidArgumentException('Invalid language folder.');
}
if (!is_file(XOOPS_ROOT_PATH . '/modules/system/language/' . $language . '/admin.php')) {
    echo "SKIP: the {$language} language pack is not installed (the core ships English only).\n";
    exit(0);
}
$GLOBALS['xoopsConfig']['language'] = $language;
$GLOBALS['xoops'] = new class {
    public function path(string $path): string { return XOOPS_ROOT_PATH . '/' . $path; }
};
set_error_handler(static function (int $severity, string $message): never {
    throw new RuntimeException($message);
});

// cp_header loads the selected general admin file before the section loader.
require XOOPS_ROOT_PATH . '/modules/system/language/' . $language . '/admin.php';
$translated = get_defined_constants(true)['user'];
system_loadLanguage('languages', 'system');
require XOOPS_ROOT_PATH . '/modules/system/admin/languages/xoops_version.php';

foreach (['admin.php', 'admin/languages.php'] as $file) {
    foreach ((new Xmf\I18n\Parser\LegacyDefineParser())->parseFile(
        XOOPS_ROOT_PATH . '/modules/system/language/english/' . $file
    ) as $entry) {
        if (!defined($entry->key)) {
            throw new RuntimeException('Missing fallback: ' . $entry->key);
        }
    }
}
foreach ($translated as $key => $value) {
    if (constant($key) !== $value) {
        throw new RuntimeException('Existing translation changed: ' . $key);
    }
}
system_loadLanguage('languages', 'system');
echo "PASS: {$language} admin metadata loads, missing entries fall back, translations stay intact.\n";
