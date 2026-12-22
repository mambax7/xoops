<?php

declare(strict_types=1);

define('XOOPS_ROOT_PATH', dirname(__DIR__, 3));
define('XOOPS_URL', 'https://example.test');
define('XOOPS_TRUST_PATH', XOOPS_ROOT_PATH . '/xoops_lib');
define('NWLINE', "\n");
// XoopsFormEditor's handler caches the editor list under XOOPS_VAR_PATH.
define('XOOPS_VAR_PATH', sys_get_temp_dir() . '/pttnews-editor-' . getmypid());
is_dir(XOOPS_VAR_PATH . '/caches/xoops_cache') || mkdir(XOOPS_VAR_PATH . '/caches/xoops_cache', 0777, true);

require XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
require XOOPS_ROOT_PATH . '/class/xoopsload.php';

function xoops_load(string $name, string $type = 'core'): bool|string|null
{
    return XoopsLoad::load($name, $type);
}

function formatTimestamp(int $timestamp, string $format = 'm'): string
{
    return date('m/d/Y', $timestamp);
}

require_once XOOPS_ROOT_PATH . '/language/english/global.php';
$GLOBALS['xoopsConfig'] = ['language' => 'english'];

$GLOBALS['xoopsSecurity'] = new class {
    public function createToken(int $timeout = 0, string $name = 'XOOPS_TOKEN'): string
    {
        return 'non-live-token';
    }
};

require XOOPS_ROOT_PATH . '/class/xoopsformloader.php';
xoops_load('xoopsformrendererinterface');
xoops_load('xoopsformrenderer');
xoops_load('xoopsformrendererlegacy');
XoopsFormRenderer::getInstance()->set(new XoopsFormRendererLegacy());

require dirname(__DIR__) . '/preloads/autoloader.php';
require_once dirname(__DIR__) . '/language/english/admin.php';

$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$locales = [
    ['tag' => 'en_US', 'native_name' => 'English', 'fallback_tag' => '', 'is_enabled' => 1, 'weight' => 10],
    ['tag' => 'fr', 'native_name' => 'Français', 'fallback_tag' => 'en_US', 'is_enabled' => 1, 'weight' => 20],
    ['tag' => 'de', 'native_name' => 'Deutsch', 'fallback_tag' => 'en_US', 'is_enabled' => 0, 'weight' => 30],
    ['tag' => 'ar', 'native_name' => 'العربية', 'fallback_tag' => 'en_US', 'is_enabled' => 1, 'weight' => 40],
];

$article = [
    'article_id' => 9,
    'category_id' => 4,
    'slug' => '',
    'is_published' => 0,
    'publish_at' => 1_800_000_000,
    'draft_publish_at' => ['date' => 'not-a-date', 'time' => '3600'],
    'translations' => [
        'en_US' => ['title' => 'Unsaved article title', 'summary' => '', 'body' => 'Unsaved body'],
        'de' => ['title' => '', 'summary' => 'Stored disabled draft', 'body' => ''],
        'ja' => ['title' => '保存された下書き', 'summary' => '', 'body' => ''],
    ],
];
$articleForm = new XoopsModules\Pttnews\Form\ArticleForm(
    $article,
    [['category_id' => 4, 'title' => 'News', 'slug' => 'news']],
    $locales,
    'articles.php',
    'en_US',
    ['en_US', 'de', 'ja'],
    'fr',
    'textarea', // plain editor: this bootstrap does not load the DHTML toolbar's language
);
$articleHtml = $articleForm->render();
$check(str_contains($articleHtml, "name='translations[en_US][body]'") || str_contains($articleHtml, 'name="translations[en_US][body]"'), 'The article body is not rendered through the configured editor.');
$check(str_contains($articleHtml, 'pttnews-locale-head'), 'Language sections lost their coloured header row.');
$check(str_contains($articleHtml, '/images/flags/'), 'Language section headers lost their flag.');
$check(str_contains($articleHtml, "name='translations[fr][title]'"), 'Article Add Language did not render the newly selected locale.');
$check(str_contains($articleHtml, 'Unsaved article title'), 'Article Add Language discarded an unsaved title.');
$check(str_contains($articleHtml, 'Stored disabled draft'), 'Article Add Language hid a stored disabled translation.');
$check(str_contains($articleHtml, '保存された下書き'), 'Article Add Language hid a removed-registry translation.');
$check(str_contains($articleHtml, 'not-a-date'), 'Article Add Language did not preserve the raw posted date.');
$check(
    str_contains($articleHtml, 'name=\'add_language\'')
    && str_contains($articleHtml, 'formnovalidate')
    && str_contains($articleHtml, 'this.form.onsubmit=null'),
    'Article Add Language remains blocked by save-only client validation.',
);
$check(str_contains($articleHtml, 'function xoopsFormValidate_pttnews_article_form'), 'Normal article save validation was removed.');
$check(str_contains($articleHtml, 'name="XOOPS_TOKEN_REQUEST"'), 'Article Add Language form lost its CSRF token.');

$category = [
    'category_id' => 5,
    'slug' => '',
    'translations' => [
        'en_US' => ['title' => 'Unsaved category title', 'description' => 'Unsaved category description'],
        'de' => ['title' => '', 'description' => 'Stored disabled category draft'],
        'ja' => ['title' => '保存されたカテゴリ', 'description' => ''],
    ],
];
$categoryForm = new XoopsModules\Pttnews\Form\CategoryForm(
    $category,
    $locales,
    'categories.php',
    'en_US',
    ['en_US', 'de', 'ja'],
    'fr',
    'textarea',
);
$categoryHtml = $categoryForm->render();
$check(str_contains($categoryHtml, "name='translations[fr][title]'"), 'Category Add Language did not render the newly selected locale.');
$check(str_contains($categoryHtml, 'Unsaved category title'), 'Category Add Language discarded an unsaved title.');
$check(str_contains($categoryHtml, 'Stored disabled category draft'), 'Category Add Language hid a stored disabled translation.');
$check(str_contains($categoryHtml, '保存されたカテゴリ'), 'Category Add Language hid a removed-registry translation.');
$check(
    str_contains($categoryHtml, 'formnovalidate')
    && str_contains($categoryHtml, 'this.form.onsubmit=null'),
    'Category Add Language remains blocked by save-only client validation.',
);
$check(str_contains($categoryHtml, 'function xoopsFormValidate_pttnews_category_form'), 'Normal category save validation was removed.');
$check(str_contains($categoryHtml, 'name="XOOPS_TOKEN_REQUEST"'), 'Category Add Language form lost its CSRF token.');

echo "pttnews progressive editor checks passed\n";
