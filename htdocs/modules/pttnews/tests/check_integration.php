<?php

declare(strict_types=1);

use XoopsModules\Pttnews\ContentLocaleService;
use XoopsModules\Pttnews\ContentPresenter;
use XoopsModules\Pttnews\ArticleMetadata;
use XoopsModules\Pttnews\ArticleCoverageMatrix;
use XoopsModules\Pttnews\Repository\NewsRepository;
use XoopsModules\Pttnews\Repository\ContentLocaleRepository;
use XoopsModules\Pttnews\SchemaManager;

require dirname(__DIR__, 3) . '/xoops_lib/vendor/autoload.php';

define('XOOPS_ROOT_PATH', dirname(__DIR__, 3));
define('XOOPS_URL', 'https://example.test');
require XOOPS_ROOT_PATH . '/class/database/mysqldatabase.php';
require dirname(__DIR__) . '/preloads/autoloader.php';

$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$rows = [
    ['tag' => 'en_US', 'native_name' => 'English', 'fallback_tag' => '', 'is_enabled' => 1, 'weight' => 10],
    ['tag' => 'fr', 'native_name' => 'Français', 'fallback_tag' => 'en_US', 'is_enabled' => 1, 'weight' => 20],
    ['tag' => 'fr_CA', 'native_name' => 'Français (Canada)', 'fallback_tag' => 'fr', 'is_enabled' => 1, 'weight' => 30],
    ['tag' => 'ar', 'native_name' => 'العربية', 'fallback_tag' => 'en_US', 'is_enabled' => 1, 'weight' => 40],
    ['tag' => 'de', 'native_name' => 'Deutsch', 'fallback_tag' => 'en_US', 'is_enabled' => 0, 'weight' => 50],
];
$locales = new ContentLocaleService($rows);
$check($locales->select('', 'en_US', 'de') === 'en_US', 'An empty locale request did not select the module default.');
$check($locales->select('fr-ca', 'en_US', 'en_US') === 'fr_CA', 'Regional locale was not canonicalized.');
$withoutRegional = new ContentLocaleService(array_values(array_filter($rows, static fn (array $row): bool => 'fr_CA' !== $row['tag'])));
$check($withoutRegional->select('fr_CA', 'en_US', 'en_US') === 'fr', 'An unavailable regional locale did not select its enabled parent.');
$check($locales->select('de', 'fr', 'en_US') === 'fr', 'Disabled locale remained publicly selectable.');
$check($locales->chain('fr_CA', 'en_US', 'en_US') === ['fr_CA', 'fr', 'en_US'], 'Fallback order is wrong.');
$check($locales->direction('ar') === 'rtl', 'Arabic direction is wrong.');

try {
    new ContentLocaleService([
        ['tag' => 'fr', 'fallback_tag' => 'de', 'is_enabled' => 1, 'weight' => 10],
        ['tag' => 'de', 'fallback_tag' => 'fr', 'is_enabled' => 1, 'weight' => 20],
    ]);
    throw new RuntimeException('Fallback cycle was accepted.');
} catch (DomainException) {
    // Expected.
}

$editorRows = $locales->editorRows([
    'de' => ['title' => 'Gespeichert'],
    'ja' => ['title' => '保存済み'],
]);
$check(isset($editorRows['de']) && !$editorRows['de']['is_enabled'], 'Disabled stored locale disappeared.');
$check(isset($editorRows['ja']) && $editorRows['ja']['is_removed'], 'Removed stored locale disappeared.');

$editorState = $locales->editorState(
    [
        'de' => ['title' => 'Ungespeichert'],
        'ja' => ['title' => '保存済み'],
        'fr' => ['title' => 'Brouillon non enregistré'],
    ],
    ['de', 'ja', 'fr'],
    'ar',
    'en_US',
);
$check(
    array_keys($editorState['rows']) === ['en_US', 'fr', 'ar', 'de', 'ja'],
    'Progressive locale selection lost its registry order or stored disabled/removed translations.',
);
$check(
    $editorState['rows']['fr']['translation']['title'] === 'Brouillon non enregistré',
    'Adding a language discarded an unsaved article or category translation.',
);
$check(
    $editorState['rows']['de']['translation']['title'] === 'Ungespeichert'
    && !$editorState['rows']['de']['is_enabled']
    && $editorState['rows']['ja']['is_removed'],
    'Progressive editing hid stored disabled or removed translation state.',
);
$check(array_keys($editorState['available']) === ['fr_CA'], 'The add-language selector offered an active or disabled locale.');

$db = new class extends XoopsMySQLDatabase {
    /** @var list<string> */
    public array $writes = [];

    public function quote($string)
    {
        return "'" . str_replace("'", "''", (string) $string) . "'";
    }

    public function exec(string $sql): bool
    {
        $this->writes[] = $sql;

        return true;
    }
};
$db->setPrefix('custom');
$repository = new NewsRepository($db);
$coverageRepository = new NewsRepository(
    $db,
    null,
    static fn (string $query): array => str_contains($query, 'SELECT article_id, locale, title')
        ? [
            ['article_id' => 7, 'locale' => 'en_US', 'title' => 'Stored title'],
            ['article_id' => 7, 'locale' => 'fr', 'title' => '   '],
            ['article_id' => 7, 'locale' => 'de', 'title' => ''],
            ['article_id' => 8, 'locale' => 'de', 'title' => 'Gespeichert'],
        ]
        : [],
);
$check(
    $coverageRepository->articleTranslationCoverage() === [
        7 => ['en_US' => true, 'fr' => false, 'de' => false],
        8 => ['de' => true],
    ],
    'Article coverage did not report actual nonblank title availability by locale.',
);
$matrix = ArticleCoverageMatrix::build(
    [
        ['article_id' => 7, 'slug' => 'stored', 'title' => 'Stored title', 'locale' => 'en_US'],
        ['article_id' => 8, 'slug' => 'german', 'title' => 'Gespeichert', 'locale' => 'de'],
    ],
    [...$rows, ['tag' => 'it', 'native_name' => 'Italiano', 'is_enabled' => 0, 'weight' => 60]],
    $coverageRepository->articleTranslationCoverage(),
);
$check(array_column($matrix['locales'], 'tag') === ['en_US', 'fr', 'fr_CA', 'ar', 'de', 'it'], 'Coverage matrix did not use the independent content registry order.');
$check($matrix['rows'][0]['cells']['en_US']['available'], 'Coverage matrix hid an available title.');
$check(!$matrix['rows'][0]['cells']['fr']['available'], 'Coverage matrix treated a blank title as reviewed or complete.');
$check(
    $matrix['rows'][0]['cells']['fr']['edit_url'] === 'articles.php?op=edit&article_id=7&locale=fr#pttnews-locale-fr',
    'Coverage matrix did not link a locale cell to its article translation fieldset.',
);
$check(
    $matrix['rows'][0]['cells']['de']['edit_url'] !== ''
    && $matrix['rows'][0]['cells']['it']['edit_url'] === '',
    'Coverage matrix blocked a stored disabled-locale row or offered a new disabled-locale translation.',
);
$method = new ReflectionMethod($repository, 'validTranslations');
$actual = $method->invoke(
    $repository,
    ['ja' => ['body' => '更新'], 'de' => ['title' => '']],
    ['title', 'body'],
    ['ja' => ['title' => '保存済み', 'body' => '旧'], 'de' => ['title' => 'Deutsch', 'body' => 'Alt']],
);
$check($actual === ['ja' => ['body' => '更新'], 'de' => ['title' => '']], 'Sparse fields were expanded or discarded.');
$writes = new ReflectionMethod($repository, 'translationWrites');
$persisted = $writes->invoke(
    $repository,
    $actual,
    ['title', 'body'],
    ['ja' => ['title' => '保存済み', 'body' => '旧'], 'de' => ['title' => 'Deutsch', 'body' => 'Alt']],
);
$check(
    $persisted === [
        'ja' => ['title' => '保存済み', 'body' => '更新'],
        'de' => ['title' => '', 'body' => 'Alt'],
    ],
    'Sparse persistence did not merge submitted fields with stored fields.',
);
$upsert = new ReflectionMethod($repository, 'upsertTranslation');
$upsert->invoke($repository, 'custom_pttnews_article_tr', 'article_id', 9, 'ja', $persisted['ja']);
$lastWrite = end($db->writes);
$check(is_string($lastWrite) && str_contains($lastWrite, '(article_id, locale, title, body)'), 'Sparse save omitted fields required by the insert arm.');
$check(str_contains((string) $lastWrite, "title = '保存済み'") && str_contains((string) $lastWrite, "body = '更新'"), 'Sparse save did not preserve the stored title and update the submitted body.');

$bodyOnly = $writes->invoke($repository, ['fr_CA' => ['body' => 'Corps']], ['title', 'body'], []);
$check($bodyOnly === ['fr_CA' => ['title' => '', 'body' => 'Corps']], 'A sparse new translation was not made strict-SQL safe.');

$invalidLocaleRejected = false;
try {
    $method->invoke($repository, ['bad/locale' => ['title' => 'x']], ['title'], []);
} catch (ReflectionException $exception) {
    throw $exception;
} catch (Throwable $exception) {
    $invalidLocaleRejected = $exception instanceof RuntimeException;
}
$check($invalidLocaleRejected, 'Invalid locale key was accepted.');

$longLocaleRejected = false;
try {
    $method->invoke($repository, ['en_abcdefgh_abcdefgh_abcdefgh_abcdefgh' => ['title' => 'x']], ['title'], []);
} catch (Throwable $exception) {
    $longLocaleRejected = $exception instanceof RuntimeException;
}
$check($longLocaleRejected, 'A canonical locale longer than the schema boundary was accepted.');

$now = 1_800_000_000;
$stubRows = [
    ['article_id' => 1, 'id' => 1, 'category_id' => 4, 'slug' => 'live', 'is_published' => 1, 'publish_at' => $now - 1, 'locale' => 'en_US', 'title' => 'Live'],
    ['article_id' => 2, 'id' => 2, 'category_id' => 4, 'slug' => 'draft', 'is_published' => 0, 'publish_at' => $now - 1, 'locale' => 'en_US', 'title' => 'Draft'],
    ['article_id' => 3, 'id' => 3, 'category_id' => 4, 'slug' => 'future', 'is_published' => 1, 'publish_at' => $now + 1, 'locale' => 'en_US', 'title' => 'Future'],
    ['article_id' => 4, 'id' => 4, 'category_id' => 5, 'slug' => 'other', 'is_published' => 1, 'publish_at' => $now - 1, 'locale' => 'en_US', 'title' => 'Other'],
    ['article_id' => 5, 'id' => 5, 'category_id' => 4, 'slug' => 'partial', 'is_published' => 1, 'publish_at' => $now - 1, 'locale' => 'fr_CA', 'title' => '', 'body' => 'Corps'],
];
$stubRepository = new NewsRepository(
    $db,
    null,
    static fn (string $query): array => str_contains($query, 'FROM custom_pttnews_article a') ? $stubRows : [],
    static fn (): int => $now,
);
$check(array_column($stubRepository->findPublished('en_US'), 'slug') === ['live', 'other'], 'Public listing exposed a draft or future article.');
$check(null === $stubRepository->findPublishedArticle(2, '', 'en_US'), 'Public detail exposed a draft article.');
$check(null === $stubRepository->findPublishedArticle(3, '', 'en_US'), 'Public detail exposed a future article.');
$check(($stubRepository->findPublishedArticle(1, '', 'en_US')['slug'] ?? '') === 'live', 'Public detail hid a published article.');
$check(array_column($stubRepository->findPublishedByCategory(4, 'en_US'), 'slug') === ['live'], 'Category listing exposed a draft or future article.');
$check(null === $stubRepository->findPublishedArticle(0, 'Bad/Slug', 'en_US'), 'Malformed article route was not handled as not found.');
$check(null === $stubRepository->findPublishedCategory(0, 'Bad/Slug', 'en_US'), 'Malformed category route was not handled as not found.');
$blankCategoryRepository = new NewsRepository(
    $db,
    null,
    static fn (string $query): array => str_contains($query, 'FROM custom_pttnews_category c')
        ? [['category_id' => 4, 'slug' => 'partial', 'locale' => 'fr_CA', 'title' => '', 'description' => 'Texte']]
        : [],
);
$check(null === $blankCategoryRepository->findPublishedCategory(4, '', 'fr_CA'), 'A blank-title category translation hid public fallback.');

$metadataRepository = new NewsRepository(
    $db,
    null,
    static fn (string $query): array => str_contains($query, 'tr.meta_title, tr.meta_description')
        ? [[
            'article_id' => 6,
            'id' => 6,
            'category_id' => 4,
            'slug' => 'localized-metadata',
            'is_published' => 1,
            'publish_at' => $now - 1,
            'locale' => 'fr',
            'title' => 'Titre visible',
            'summary' => 'Résumé visible',
            'body' => 'Corps',
            'meta_title' => 'Titre pour la recherche',
            'meta_description' => 'Description pour la recherche',
        ]]
        : [],
    static fn (): int => $now,
);
$metadataArticle = $metadataRepository->findPublishedArticle(6, '', 'fr');
$check(
    ($metadataArticle['meta_title'] ?? '') === 'Titre pour la recherche'
    && ($metadataArticle['meta_description'] ?? '') === 'Description pour la recherche',
    'The public article query did not hydrate localized metadata.',
);

$previousTemplate = $GLOBALS['xoopsTpl'] ?? null;
$previousTheme = $GLOBALS['xoTheme'] ?? null;
$GLOBALS['xoopsTpl'] = new class {
    /** @var array<string, string> */
    public array $assigned = [];

    public function assign(string $name, string $value): void
    {
        $this->assigned[$name] = $value;
    }
};
$GLOBALS['xoTheme'] = new class {
    /** @var array<string, string> */
    public array $meta = [];

    public function addMeta(string $type, string $name, string $value): string
    {
        $this->meta[$name] = $value;

        return $value;
    }
};
ArticleMetadata::apply($metadataArticle ?? []);
$check(
    ($GLOBALS['xoopsTpl']->assigned['xoops_pagetitle'] ?? '') === 'Titre pour la recherche'
    && ($GLOBALS['xoTheme']->meta['description'] ?? '') === 'Description pour la recherche',
    'Localized article metadata was not applied to the page title and description.',
);
$GLOBALS['xoopsTpl'] = $previousTemplate;
$GLOBALS['xoTheme'] = $previousTheme;

$saveRows = static function (string $query): array {
    if (str_contains($query, 'SELECT article_id, category_id') && str_contains($query, 'article_id = 9')) {
        return [['article_id' => 9, 'category_id' => 3, 'slug' => 'saved', 'is_published' => 1, 'publish_at' => 10]];
    }
    if (str_contains($query, 'SELECT locale, title, summary, body, meta_title, meta_description') && str_contains($query, 'article_id = 9')) {
        return [
            ['locale' => 'ja', 'title' => '保存済み', 'summary' => '概要', 'body' => '旧', 'meta_title' => '', 'meta_description' => ''],
            ['locale' => 'de', 'title' => 'Deaktiviert', 'summary' => '', 'body' => 'Bleibt', 'meta_title' => '', 'meta_description' => ''],
        ];
    }
    if (str_contains($query, 'SELECT category_id, slug') && str_contains($query, 'category_id = 3')) {
        return [['category_id' => 3, 'slug' => 'category']];
    }

    return [];
};
$savingRepository = new NewsRepository($db, null, $saveRows, static fn (): int => $now);
$savingRepository->saveArticle(
    ['article_id' => 9, 'category_id' => 3, 'slug' => 'saved', 'is_published' => 1, 'publish_at' => 10],
    ['ja' => ['body' => '更新']],
);
$translationWrites = array_values(array_filter($db->writes, static fn (string $query): bool => str_contains($query, 'INSERT INTO custom_pttnews_article_tr')));
$savedSql = end($translationWrites);
$check(is_string($savedSql) && str_contains($savedSql, "title = '保存済み'") && str_contains($savedSql, "body = '更新'"), 'Article save flow did not persist the sparse update safely.');
$check(!str_contains(implode("\n", $translationWrites), "'de'"), 'An omitted disabled or removed translation was unexpectedly rewritten.');

$presenter = new ContentPresenter(
    'https://example.test/modules/pttnews',
    static fn (string $body): string => '<safe>' . htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</safe>',
);
$article = $presenter->article([
    'article_id' => 7,
    'category_id' => 3,
    'slug' => 'regional-story',
    'locale' => 'ar',
    'title' => '<Title>',
    'body' => '<script>x</script>',
    'publish_at' => 1_735_948_800,
], 'ar');
$check($article['direction'] === 'rtl' && $article['html_locale'] === 'ar', 'Presenter locale metadata is wrong.');
$check(str_contains($article['url'], 'article.php?id=7&locale=ar'), 'Article URL lost the module locale.');
$check($article['body_html'] === '<safe>&lt;script&gt;x&lt;/script&gt;</safe>', 'Body sanitizer was bypassed.');

defined('XOOPS_VAR_PATH') || define('XOOPS_VAR_PATH', sys_get_temp_dir() . '/pttnews-non-live-' . getmypid());
is_dir(XOOPS_VAR_PATH . '/configs/textsanitizer') || mkdir(XOOPS_VAR_PATH . '/configs/textsanitizer', 0777, true);
require_once XOOPS_ROOT_PATH . '/class/module.textsanitizer.php';
// XOOPS-code decoding loads sanitizer extensions through $xoops->path(); a real request always has it.
$GLOBALS['xoops'] ??= new class {
    public function path(string $path): string
    {
        return XOOPS_ROOT_PATH . '/' . $path;
    }
};
$GLOBALS['xoopsConfig'] ??= ['language' => 'english'];
require_once XOOPS_ROOT_PATH . '/language/english/global.php'; // _QUOTEC and other code-block labels
$defaultPresenter = new ContentPresenter('https://example.test/modules/pttnews');
$unsafe = $defaultPresenter->article(['article_id' => 8, 'body' => '<p onclick="evil()">Text</p><script>evil()</script>'], 'en_US');
$check(!str_contains((string) $unsafe['body_html'], '<script') && !str_contains((string) $unsafe['body_html'], 'onclick'), 'Production body sanitizer left executable HTML in output.');

$module = dirname(__DIR__);
$sql = (string) file_get_contents($module . '/sql/mysql.sql');
$allPresent = array_fill_keys([
    'pttnews_category', 'pttnews_locale', 'pttnews_category_tr', 'pttnews_article', 'pttnews_article_tr',
], true);
$check(SchemaManager::missingTables($sql, $allPresent) === [], 'A repeated schema update would recreate tables.');
$check(SchemaManager::missingTables($sql, ['pttnews_category' => true]) === [
    'pttnews_locale', 'pttnews_category_tr', 'pttnews_article', 'pttnews_article_tr',
], 'Schema update does not isolate missing bare table names.');
$check(SchemaManager::requiresLocaleWiden('varchar(16)'), 'Legacy locale width was not detected.');
$check(!SchemaManager::requiresLocaleWiden('varchar(35)'), 'Current locale width would be altered repeatedly.');
$check(!SchemaManager::requiresLocaleWiden('VARCHAR(64)'), 'A wider locale column would be destructively narrowed.');
$check(SchemaManager::shouldSeedStoredLocales(['pttnews_locale']), 'Initial registry migration would not preserve stored locale tags.');
$check(!SchemaManager::shouldSeedStoredLocales([]), 'A later update would resurrect deliberately removed locales.');
$check(ContentLocaleRepository::missingTags(['ja', 'de', 'fr-CA'], ['de']) === ['ja', 'fr_CA'], 'Stored translation locales would be lost or duplicated during upgrade.');
require_once XOOPS_ROOT_PATH . '/class/database/sqlutility.php';
$pieces = [];
SqlUtility::splitMySqlFile($pieces, trim($sql));
foreach ($pieces as $piece) {
    if (1 !== preg_match('/^CREATE\s+TABLE\s+`?([A-Za-z][A-Za-z0-9_]*)`?/i', trim($piece), $match)) {
        continue;
    }
    $prefixed = SqlUtility::prefixQuery($piece, 'tenant');
    $check(is_array($prefixed) && str_contains((string) ($prefixed[0] ?? ''), 'tenant_' . $match[1]), 'Install SQL did not accept a non-default XOOPS prefix.');
}
$manifest = (string) file_get_contents($module . '/xoops_version.php');
$admin = (string) file_get_contents($module . '/admin/locales.php');
$preload = (string) file_get_contents($module . '/preloads/core.php');
$contextSource = (string) file_get_contents($module . '/class/ContentLocaleContext.php');
$articleTemplate = (string) file_get_contents($module . '/templates/pttnews_article.tpl');
$indexTemplate = (string) file_get_contents($module . '/templates/pttnews_index.tpl');
$check(str_contains($sql, 'CREATE TABLE pttnews_locale'), 'Locale registry table is not installable.');
$check(preg_match_all('/locale\s+VARCHAR\(35\)/', $sql) >= 2, 'Translation locale columns are not regional-safe.');
$check(str_contains($manifest, "'pttnews_locale'"), 'Manifest does not own the locale registry.');
$check(str_contains($manifest, "'b_pttnews_recent_show'"), 'Recent block is not registered.');
$check(str_contains($manifest, "'b_pttnews_languages_show'"), 'Language block is not registered.');
$check(str_contains($preload, "setVar('bcachetime', 0)"), 'Module content blocks can reuse the wrong locale cache.');
$check(str_contains($contextSource, "'pttnews' === \$module->getVar('dirname')") && str_contains($contextSource, "Helper::getInstance()->getConfig('default_lang', 'en_US')"), 'Blocks can inherit another module\'s content-locale configuration.');
$check(str_contains($admin, "'POST' === \$method") && str_contains($admin, "xoopsSecurity']->check()"), 'Locale mutations are not POST+CSRF guarded.');
$check(str_contains($articleTemplate, '<{$article.body_html}>'), 'Sanitized body is not rendered as HTML.');
$check(!str_contains($articleTemplate, '<{$article.title}>'), 'Plain article title is rendered without escaping.');
$check(str_contains($indexTemplate, "language.tag|replace:'_':'-'") && str_contains($indexTemplate, 'language.direction|escape'), 'Index language switcher lacks BCP 47 language and direction metadata.');

echo "pttnews non-live integration checks passed\n";
