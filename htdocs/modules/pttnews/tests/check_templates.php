<?php

declare(strict_types=1);

use Smarty\Smarty;

require dirname(__DIR__, 3) . '/xoops_lib/vendor/autoload.php';

defined('_YES') || define('_YES', 'Yes');
defined('_NO') || define('_NO', 'No');
require_once dirname(__DIR__) . '/language/english/admin.php';

$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$compileDir = sys_get_temp_dir() . '/pttnews-smarty-' . getmypid();
is_dir($compileDir) || mkdir($compileDir, 0777, true);

try {
    $smarty = new Smarty();
    $smarty->setLeftDelimiter('<{');
    $smarty->setRightDelimiter('}>');
    $smarty->setCompileDir($compileDir);
    $smarty->assign([
        'navigation' => '',
        'icons16' => 'http://example.test/icons/16',
        'module_url' => 'http://example.test/modules/pttnews',
        'buttons' => '',
        'error' => '',
        'counts' => ['categories' => 1, 'articles' => 1, 'translations' => 1],
        'sample_form' => '',
        'sample_exists' => false,
        'items' => [],
        'coverage_locales' => [[
            'tag' => 'fr',
            'html_locale' => 'fr',
            'native_name' => 'Français',
            'direction' => 'ltr',
            'is_enabled' => true,
        ]],
        'coverage_rows' => [[
            'article_id' => 7,
            'slug' => 'article',
            'title' => 'Titre',
            'locale' => 'fr',
            'direction' => 'ltr',
            'cells' => [[
                'available' => false,
                'edit_url' => 'articles.php?op=edit&article_id=7&locale=fr#pttnews-locale-fr',
            ]],
        ]],
    ]);

    $html = $smarty->fetch('file:' . dirname(__DIR__) . '/templates/pttnews_admin_index.tpl');
    $check(str_contains($html, _AM_PTTNEWS_TITLE_AVAILABILITY_INTRO), 'Coverage meaning was not rendered.');
    $check(str_contains($html, 'article_id=7&amp;locale=fr#pttnews-locale-fr'), 'Coverage edit link was not safely rendered.');
    $check(str_contains($html, '/0.png" alt="No"'), 'Icon mode did not show a missing title as the unavailable icon.');
    $check(str_contains($html, '/article.php?id=7'), 'The coverage title does not link to the front end.');
    $check(!str_contains($html, '(fr'), 'Coverage headers must show the language name without its code.');

    $smarty->assign('action_style', 'text');
    $html = $smarty->fetch('file:' . dirname(__DIR__) . '/templates/pttnews_admin_index.tpl');
    $check(1 === preg_match('/>\s*No\s*<\/a>/', $html), 'Text mode did not show a missing title as unavailable.');

    // Shared Edit / Delete / Clone links, in both styles.
    $actions = dirname(__DIR__) . '/templates/pttnews_admin_actions.tpl';
    $smarty->assign(['page' => 'articles.php', 'key' => 'article_id', 'id' => 7, 'clone' => true]);
    $html = $smarty->fetch('file:' . $actions);
    foreach (['edit', 'delete', 'clone'] as $op) {
        $check(str_contains($html, 'articles.php?article_id=7&amp;op=' . $op), "Text action {$op} is missing.");
    }
    $check(!str_contains($html, '<img'), 'Text mode must not render icons.');
    $smarty->assign(['action_style' => 'icons', 'clone' => false]);
    $html = $smarty->fetch('file:' . $actions);
    $check(str_contains($html, '/edit.png') && str_contains($html, '/delete.png'), 'Icon mode must render the edit and delete icons.');
    $check(!str_contains($html, 'op=clone'), 'Clone must be omitted when not requested.');

    // Clickable on/off status: a POST form with the CSRF token, icon and tooltip for the next action.
    $smarty->assign(['page' => 'locales.php', 'key' => 'locale_id', 'id' => 3, 'on' => true,
        'tip_off' => 'Disable language', 'tip_on' => 'Enable language', 'toggle_token' => 't0k']);
    $html = $smarty->fetch('file:' . dirname(__DIR__) . '/templates/pttnews_admin_toggle.tpl');
    $check(str_contains($html, 'method="post"') && str_contains($html, 'name="op" value="toggle"'), 'The toggle must post op=toggle.');
    $check(str_contains($html, 'name="locale_id" value="3"') && str_contains($html, 'name="XOOPS_TOKEN_REQUEST" value="t0k"'), 'The toggle lost its id or token.');
    $check(str_contains($html, '/1.png') && str_contains($html, 'title="Disable language"'), 'An enabled item must offer "Disable".');
    $smarty->assign('on', false);
    $html = $smarty->fetch('file:' . dirname(__DIR__) . '/templates/pttnews_admin_toggle.tpl');
    $check(str_contains($html, '/0.png') && str_contains($html, 'title="Enable language"'), 'A disabled item must offer "Enable".');

    // XOOPS resolves block templates from templates/blocks/ (class/smarty3_plugins/resource.db.php).
    foreach (['pttnews_block_recent.tpl', 'pttnews_block_languages.tpl'] as $blockTemplate) {
        $check(is_file(dirname(__DIR__) . '/templates/blocks/' . $blockTemplate), "Block template {$blockTemplate} must live in templates/blocks/.");
    }
} finally {
    foreach (new FilesystemIterator($compileDir, FilesystemIterator::SKIP_DOTS) as $file) {
        if ($file->isFile()) {
            unlink($file->getPathname());
        }
    }
    rmdir($compileDir);
}

echo "pttnews Smarty 5 template checks passed\n";
