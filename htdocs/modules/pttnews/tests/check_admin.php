<?php

declare(strict_types=1);

use XoopsModules\Pttnews\Repository\NewsRepository;
use XoopsModules\Pttnews\SchemaManager;
use XoopsModules\Pttnews\Form\ArticleForm;
use XoopsModules\Pttnews\Form\CategoryForm;
use XoopsModules\Pttnews\Repository\ContentLocaleRepository;

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REMOTE_ADDR']    = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'PTT News test';

ob_start();
require dirname(__DIR__, 3) . '/mainfile.php';
ob_end_clean();

require dirname(__DIR__) . '/preloads/autoloader.php';
require_once XOOPS_ROOT_PATH . '/class/xoopsformloader.php';
require_once dirname(__DIR__) . '/language/english/admin.php';
XoopsLogger::getInstance()->activated = false;

$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$db = new XoopsMySQLDatabaseSafe();
$db->setPrefix(XOOPS_DB_PREFIX . '_pttnews_test_' . getmypid());
$check($db->connect(), 'Could not open the isolated PTT News test database connection.');

$tables = [
    'pttnews_article_tr',
    'pttnews_article',
    'pttnews_category_tr',
    'pttnews_category',
    'pttnews_locale',
];

try {
    $schema = new SchemaManager($db, dirname(__DIR__));
    $schema->ensure();

    $status = $schema->status();
    $check(count($status) === 5 && !in_array(false, $status, true), 'Schema repair did not create all five tables.');
    // Sample data = 24 fixture rows + the tutorial (1 article row + one translation per shipped language).
    $sampleRows = $schema->loadSamplesIfEmpty();
    $check($sampleRows > 25 && $schema->tutorialExists(), 'Sample import did not load the fixtures plus the tutorial.');
    $check($schema->loadSamplesIfEmpty() === 0, 'Sample import is not idempotent.');

    $repository = new NewsRepository($db);
    $locales    = (new ContentLocaleRepository($db))->all();
    $counts     = $repository->counts();
    $check($counts === ['categories' => 2, 'articles' => 3, 'translations' => $sampleRows - 25 + 20], 'Dashboard counts are wrong.');

    $german = $repository->findPublished('german', 'en_US');
    $german = array_values(array_filter($german, static fn (array $row): bool => 'how-to-use-ptt' === $row['slug']));
    $check($german[0]['title'] === 'So funktionieren parallele Übersetzungstabellen', 'German selection is wrong.');

    $categoryForm = new CategoryForm($repository->getCategory(1) ?? [], $locales, 'categories.php');
    $check(
        in_array('translations[ar][title]', $categoryForm->getElementNames(), true),
        'The category editor does not expose the Arabic translation.',
    );
    $articleForm = new ArticleForm(
        $repository->getArticle(1) ?? [],
        $repository->findCategories('english'),
        $locales,
        'articles.php',
    );
    $check(
        in_array('translations[es][body]', $articleForm->getElementNames(), true),
        'The article editor does not expose the Spanish body.',
    );

    $categoryId = $repository->saveCategory(
        ['category_id' => 0, 'slug' => 'culture'],
        [
            'en_US' => ['title' => 'Culture', 'description' => 'Culture news.'],
            'de'    => ['title' => 'Kultur', 'description' => 'Kulturnachrichten.'],
            'ar'    => ['title' => 'الثقافة', 'description' => 'أخبار الثقافة.'],
            'fr'    => ['title' => 'Culture', 'description' => 'Actualités culturelles.'],
            'es'    => ['title' => 'Cultura', 'description' => 'Noticias culturales.'],
        ],
    );
    $check($categoryId > 2, 'Category create did not return a new ID.');

    $articleId = $repository->saveArticle(
        [
            'article_id'   => 0,
            'category_id'  => $categoryId,
            'slug'         => 'museum-opens',
            'is_published' => 1,
            'publish_at'   => 1735948800,
        ],
        [
            'en_US' => ['title' => 'Museum opens', 'summary' => 'A new museum.', 'body' => 'English body.'],
            'de'    => ['title' => 'Museum eröffnet', 'summary' => 'Ein neues Museum.', 'body' => 'Deutscher Text.'],
            'ar'    => ['title' => 'افتتاح متحف', 'summary' => 'متحف جديد.', 'body' => 'النص العربي.'],
            'fr'    => ['title' => 'Ouverture du musée', 'summary' => 'Un nouveau musée.', 'body' => 'Texte français.'],
            'es'    => ['title' => 'Abre el museo', 'summary' => 'Un museo nuevo.', 'body' => 'Texto español.'],
        ],
    );
    $check($articleId > 2, 'Article create did not return a new ID.');

    $spanish = $repository->getArticle($articleId);
    $check($spanish['translations']['es']['title'] === 'Abre el museo', 'Article translations were not saved.');

    try {
        $repository->deleteCategory($categoryId);
        throw new RuntimeException('A category with articles was deleted.');
    } catch (DomainException) {
        // Expected: administrators must move or delete articles first.
    }

    $check((int) $spanish['uid'] === 0, 'An article saved without an author must keep uid 0.');
    $check((int) $repository->getArticle(1)['uid'] === 1, 'Sample articles must be credited to uid 1.');

    // Clone: the copy slug must be free, and repeat clones must count up.
    $check($repository->copySlug('article', 'museum-opens') === 'museum-opens-copy', 'First clone slug is wrong.');
    $repository->saveArticle(
        ['article_id' => 0, 'category_id' => $categoryId, 'slug' => 'museum-opens-copy', 'uid' => 7, 'publish_at' => 1],
        ['en_US' => ['title' => 'Museum opens']],
    );
    $check($repository->copySlug('article', 'museum-opens') === 'museum-opens-copy-2', 'Second clone slug is wrong.');
    $copy = $repository->findAllArticles('en_US');
    $copy = array_values(array_filter($copy, static fn (array $row): bool => $row['slug'] === 'museum-opens-copy'))[0];
    $check((int) $copy['uid'] === 7, 'The author was not stored on create.');
    $check($repository->copySlug('category', 'news') === 'news-copy', 'Category clone slug is wrong.');
    $repository->deleteArticle((int) $copy['article_id']);

    $repository->deleteArticle($articleId);
    $repository->deleteCategory($categoryId);
    $check($repository->getArticle($articleId) === null, 'Article delete did not remove the article.');
    $check($repository->getCategory($categoryId) === null, 'Category delete did not remove the category.');

    // 1.3.0 -> 1.4.0 upgrade: drop the author column, then ensure() re-adds it and credits uid 1.
    $check($db->exec('ALTER TABLE `' . $db->prefix('pttnews_article') . '` DROP COLUMN uid'), 'Could not simulate the 1.3.0 schema.');
    $schema->ensure();
    $schema->ensure();
    $check((int) $repository->getArticle(2)['uid'] === 1, 'The upgrade did not credit existing articles to uid 1.');

    // Sample data buttons: clear, import (replace), export.
    $schema->clearContent();
    $check($repository->counts() === ['categories' => 0, 'articles' => 0, 'translations' => 0], 'Clear left content behind.');
    $check($schema->replaceSamples() === $sampleRows, 'Import did not load the fixtures plus the tutorial.');
    $check($schema->replaceSamples() === $sampleRows, 'Import must replace, not add to, existing content.');
    $check($repository->counts()['articles'] === 3 && $schema->tutorialExists(), 'Import duplicated articles or lost the tutorial.');
    $exportDir = $schema->exportSamples();
    try {
        $exported = \Xmf\Yaml::readWrapped($exportDir . '/pttnews_article_tr.yml.php');
        $check(is_array($exported) && count($exported) === 10 + $sampleRows - 25, 'Export did not write every article translation.');
    } finally {
        array_map('unlink', glob($exportDir . '/*') ?: []);
        rmdir($exportDir);
    }
} finally {
    foreach ($tables as $table) {
        $sql = 'DROP TABLE IF EXISTS `' . $db->prefix($table) . '`';
        $db->exec($sql);
    }
    $GLOBALS['xoopsConfig']['debug_mode'] = 0;
}

echo "pttnews admin checks passed\n";
