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
$block = new XoopsBlock(['dirname' => 'xoopspoll', 'title' => '_MI_XOOPSPOLL_BNAME2']);
$check($block->title('n') === 'Single Poll', 'Lazy-load the owning modinfo catalog');
$check($block->getVar('title', 'n') === '_MI_XOOPSPOLL_BNAME2', 'Display retains the stored key');
$check(method_exists($block, 'setTitle'), 'Block title setter preserves translations');
if (method_exists($block, 'setTitle')) {
    $block->setTitle('Single Poll');
    $check($block->rawTitle('n') === '_MI_XOOPSPOLL_BNAME2', 'Unchanged translated title retains its key');
    $block->setTitle('My poll');
    $check($block->rawTitle('n') === 'My poll', 'Custom title edits are stored');
    $block->setTitle('');
    $check($block->rawTitle('n') === '', 'An intentionally blank title stays blank');
    $block->setTitle('A "quoted" <poll>');
    $check($block->title('s') === 'A &quot;quoted&quot; &lt;poll&gt;', 'Title attributes are escaped once');
    $block->setTitle('_MI_XOOPSPOLL_BNAME1');
    $block->setTitle('Polls');
    $check($block->rawTitle('n') === '_MI_XOOPSPOLL_BNAME1', 'Both poll block keys survive form submission');
    $block->setTitle('_MI_XOOPSPOLL_MISSING');
    $check($block->title('n') === '_MI_XOOPSPOLL_MISSING', 'Missing translations remain visible');
}
$files = json_decode(file_get_contents(__DIR__ . '/fixtures/block-label-consumers.json'), true, 512, JSON_THROW_ON_ERROR);
foreach ($files as $file) {
    foreach (file(dirname(__DIR__) . '/' . $file) as $line) {
        if (str_contains($line, "type='hidden'") || preg_match('/^\s*(?:\/\/|\*)/', $line)) {
            continue;
        }
        $check(!preg_match('/->getVar\([\'"]title[\'"]/', $line), "$file still displays a raw title");
        $check(!preg_match('/->setVar\([\'"]title[\'"]/', $line), "$file bypasses title preservation");
    }
}
foreach (array_slice($failures, 0, 10) as $failure) {
    fwrite(STDERR, "FAIL: $failure\n");
}
echo count($files), ' block admin files; ', count($failures), " failures\n";
exit($failures === [] ? 0 : 1);
