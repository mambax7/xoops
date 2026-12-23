<?php

declare(strict_types=1);

// Run: php tests/block-labels.php (no database connection or writes).
define('XOOPS_ROOT_PATH', dirname(__DIR__) . '/htdocs');
define('XOOPS_VAR_PATH', XOOPS_ROOT_PATH . '/xoops_data');
if (!is_file(XOOPS_VAR_PATH . '/configs/textsanitizer/config.php')) {
    throw new RuntimeException('Run against a configured XOOPS development tree.');
}
require XOOPS_ROOT_PATH . '/class/module.textsanitizer.php';
require XOOPS_ROOT_PATH . '/kernel/object.php';
require XOOPS_ROOT_PATH . '/kernel/block.php';
require XOOPS_ROOT_PATH . '/include/functions.php';
$GLOBALS['xoopsConfig'] = ['language' => 'english'];
$GLOBALS['xoops'] = new class {
    public function path(string $path): string
    {
        return XOOPS_ROOT_PATH . '/' . $path;
    }
};
$failures = [];
$check = static function (bool $passed, string $message) use (&$failures): void {
    if (!$passed) {
        $failures[] = $message;
    }
};
$block = new XoopsBlock(['dirname' => 'system', 'title' => '_MI_SYSTEM_BNAME2']);
$check($block->title('n') === 'User Menu', 'Lazy-load the owning modinfo catalog');
$check($block->getVar('title', 'n') === '_MI_SYSTEM_BNAME2', 'Display retains the stored key');
$check(method_exists($block, 'setTitle'), 'Block title setter preserves translations');
if (method_exists($block, 'setTitle')) {
    $block->setTitle('User Menu');
    $check($block->rawTitle('n') === '_MI_SYSTEM_BNAME2', 'Unchanged translated title retains its key');
    $block->setTitle('My menu');
    $check($block->rawTitle('n') === 'My menu', 'Custom title edits are stored');
    $block->setTitle('');
    $check($block->rawTitle('n') === '', 'An intentionally blank title stays blank');
    $block->setTitle('A "quoted" <menu>');
    $check($block->title('s') === 'A &quot;quoted&quot; &lt;menu&gt;', 'Title attributes are escaped once');
    $block->setTitle('_MI_SYSTEM_BNAME4');
    $block->setTitle('Search');
    $check($block->rawTitle('n') === '_MI_SYSTEM_BNAME4', 'Both block keys survive form submission');
    $block->setTitle('_MI_SYSTEM_MISSING');
    $check($block->title('n') === '_MI_SYSTEM_MISSING', 'Missing translations remain visible');
}
foreach (array_slice($failures, 0, 10) as $failure) {
    fwrite(STDERR, "FAIL: $failure\n");
}
echo 'Block titles: ', count($failures), " failures\n";
exit($failures === [] ? 0 : 1);
