<?php

declare(strict_types=1);

namespace XoopsModules\Pttnews\Repository;

use Closure;
use DomainException;
use RuntimeException;
use Xmf\I18n\Catalog\FallbackPolicy;
use Xmf\I18n\Locale\LocaleTag;
use XoopsModules\Pttnews\ContentLocaleService;
use XoopsDatabaseFactory;
use XoopsMySQLDatabase;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final class NewsRepository
{
    public const LOCALES = ['en_US', 'de', 'ar', 'fr', 'es'];

    private readonly XoopsMySQLDatabase $db;
    private readonly FallbackPolicy $fallback;
    private readonly string $articleTable;
    private readonly string $articleTranslationTable;
    private readonly string $categoryTable;
    private readonly string $categoryTranslationTable;
    private readonly string $localeTable;
    private readonly ?Closure $readRows;
    private readonly Closure $clock;

    public function __construct(
        ?XoopsMySQLDatabase $db = null,
        ?FallbackPolicy $fallback = null,
        ?callable $readRows = null,
        ?callable $clock = null,
    )
    {
        $connection = $db ?? XoopsDatabaseFactory::getDatabaseConnection();
        if (!($connection instanceof XoopsMySQLDatabase)) {
            throw new RuntimeException('PTT News requires the XOOPS MySQL database driver.');
        }

        $this->db                       = $connection;
        $this->fallback                 = $fallback ?? new FallbackPolicy();
        $this->articleTable             = $this->db->prefix('pttnews_article');
        $this->articleTranslationTable  = $this->db->prefix('pttnews_article_tr');
        $this->categoryTable            = $this->db->prefix('pttnews_category');
        $this->categoryTranslationTable = $this->db->prefix('pttnews_category_tr');
        $this->localeTable              = $this->db->prefix('pttnews_locale');
        $this->readRows                 = null === $readRows ? null : Closure::fromCallable($readRows);
        $this->clock                    = null === $clock ? static fn (): int => time() : Closure::fromCallable($clock);
    }

    /**
     * Return published content in the active locale with deterministic fallback.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findPublished(string $locale, string $moduleDefault = 'en_US', string $siteDefault = 'en_US'): array
    {
        try {
            return $this->findArticles($locale, $moduleDefault, $siteDefault, true);
        } catch (RuntimeException) {
            return [];
        }
    }

    /** @return array<string, mixed>|null */
    public function findPublishedArticle(int $articleId, string $slug, string $locale, string $moduleDefault = 'en_US', string $siteDefault = 'en_US'): ?array
    {
        if ($articleId < 1 && '' === trim($slug)) {
            return null;
        }
        try {
            $slug = '' === trim($slug) ? '' : $this->validSlug($slug);
        } catch (RuntimeException) {
            return null;
        }
        $rows = $this->findArticles($locale, $moduleDefault, $siteDefault, true, 0, $articleId, $slug, 1);

        return $rows[0] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function findPublishedCategory(int $categoryId, string $slug, string $locale, string $moduleDefault = 'en_US', string $siteDefault = 'en_US'): ?array
    {
        if ($categoryId < 1 && '' === trim($slug)) {
            return null;
        }
        try {
            $validSlug = $categoryId > 0 ? '' : $this->validSlug($slug);
        } catch (RuntimeException) {
            return null;
        }
        $locales = $this->localeSql($locale, $moduleDefault, $siteDefault);
        $where = $categoryId > 0
            ? "c.category_id = {$categoryId}"
            : 'c.slug = ' . $this->db->quote($validSlug);
        $sql = "SELECT c.category_id, c.slug, tr.locale, tr.title, tr.description
                  FROM {$this->categoryTable} c
             LEFT JOIN {$this->categoryTranslationTable} tr ON tr.id = (
                       SELECT preferred.id FROM {$this->categoryTranslationTable} preferred
                        WHERE preferred.category_id = c.category_id
                          AND preferred.locale IN ({$locales})
                          AND NULLIF(TRIM(preferred.title), '') IS NOT NULL
                     ORDER BY FIELD(preferred.locale, {$locales}) LIMIT 1
                    )
                 WHERE {$where}
                 LIMIT 1";

        $category = $this->fetchOne($sql);

        return null !== $category && '' !== trim((string) ($category['title'] ?? '')) ? $category : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function findPublishedByCategory(int $categoryId, string $locale, string $moduleDefault = 'en_US', string $siteDefault = 'en_US'): array
    {
        if ($categoryId < 1) {
            return [];
        }

        return $this->findArticles($locale, $moduleDefault, $siteDefault, true, $categoryId);
    }

    /**
     * Return the administration article list in the selected XOOPS language.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAllArticles(string $locale, string $moduleDefault = 'en_US', string $siteDefault = 'en_US'): array
    {
        return $this->findArticles($locale, $moduleDefault, $siteDefault, false);
    }

    /**
     * Return categories with localized names and content/translation counts.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findCategories(string $locale, string $moduleDefault = 'en_US', string $siteDefault = 'en_US'): array
    {
        $locales = $this->localeSql($locale, $moduleDefault, $siteDefault);
        $sql = "SELECT c.category_id, c.slug, tr.locale, tr.title,
                       (SELECT COUNT(*) FROM {$this->articleTable} a WHERE a.category_id = c.category_id) AS article_count,
                       (SELECT COUNT(*) FROM {$this->categoryTranslationTable} all_tr WHERE all_tr.category_id = c.category_id AND NULLIF(TRIM(all_tr.title), '') IS NOT NULL) AS translation_count
                  FROM {$this->categoryTable} c
             LEFT JOIN {$this->categoryTranslationTable} tr
                    ON tr.id = (
                       SELECT preferred.id
                         FROM {$this->categoryTranslationTable} preferred
                        WHERE preferred.category_id = c.category_id
                          AND preferred.locale IN ({$locales})
                          AND NULLIF(TRIM(preferred.title), '') IS NOT NULL
                     ORDER BY FIELD(preferred.locale, {$locales})
                        LIMIT 1
                    )
              ORDER BY c.category_id";

        return $this->fetchAll($sql);
    }

    /**
     * Hydrate one category and every stored translation for the admin editor.
     *
     * @return array<string, mixed>|null
     */
    public function getCategory(int $categoryId): ?array
    {
        $sql      = "SELECT category_id, slug FROM {$this->categoryTable} WHERE category_id = {$categoryId}";
        $category = $this->fetchOne($sql);
        if (null === $category) {
            return null;
        }

        $category['translations'] = $this->translations(
            $this->categoryTranslationTable,
            'category_id',
            $categoryId,
            ['title', 'description'],
        );

        return $category;
    }

    /**
     * Hydrate one article and every stored translation for the admin editor.
     *
     * @return array<string, mixed>|null
     */
    public function getArticle(int $articleId): ?array
    {
        $sql = "SELECT article_id, category_id, slug, uid, is_published, publish_at
                  FROM {$this->articleTable}
                 WHERE article_id = {$articleId}";
        $article = $this->fetchOne($sql);
        if (null === $article) {
            return null;
        }

        $article['translations'] = $this->translations(
            $this->articleTranslationTable,
            'article_id',
            $articleId,
            ['title', 'summary', 'body', 'meta_title', 'meta_description'],
        );

        return $article;
    }

    /**
     * Insert or update a category and its complete translation set atomically.
     *
     * @param array<string, mixed> $category
     * @param array<string, array<string, mixed>> $translations
     * @throws RuntimeException When validation or persistence fails.
     */
    public function saveCategory(array $category, array $translations): int
    {
        $categoryId  = (int) ($category['category_id'] ?? 0);
        $slug        = $this->validSlug($category['slug'] ?? '');
        $existing     = $categoryId > 0 ? ($this->getCategory($categoryId)['translations'] ?? []) : [];
        $fields       = ['title', 'description'];
        $translations = $this->validTranslations($translations, $fields, $existing);
        $translations = $this->translationWrites($translations, $fields, $existing);
        $now         = time();

        $this->begin();
        try {
            if ($categoryId > 0) {
                if (null === $this->getCategory($categoryId)) {
                    throw new RuntimeException($this->message('_AM_PTTNEWS_CATEGORY_MISSING', 'The selected category no longer exists.'));
                }
                $sql = "UPDATE {$this->categoryTable}
                           SET slug = {$this->db->quote($slug)}, updated_at = {$now}
                         WHERE category_id = {$categoryId}";
                $this->exec($sql, 'The category could not be saved.');
            } else {
                $sql = "INSERT INTO {$this->categoryTable} (slug, created_at, updated_at)
                        VALUES ({$this->db->quote($slug)}, {$now}, {$now})";
                $this->exec($sql, 'The category could not be created.');
                $categoryId = (int) $this->db->getInsertId();
            }

            foreach ($translations as $locale => $translation) {
                $this->upsertTranslation(
                    $this->categoryTranslationTable,
                    'category_id',
                    $categoryId,
                    $locale,
                    $translation,
                );
            }
            $this->commit();
        } catch (\Throwable $exception) {
            $this->rollback();
            throw $exception;
        }

        return $categoryId;
    }

    /**
     * Insert or update an article and its complete translation set atomically.
     *
     * @param array<string, mixed> $article
     * @param array<string, array<string, mixed>> $translations
     * @throws RuntimeException When validation or persistence fails.
     */
    public function saveArticle(array $article, array $translations): int
    {
        $articleId   = (int) ($article['article_id'] ?? 0);
        $categoryId  = (int) ($article['category_id'] ?? 0);
        $slug        = $this->validSlug($article['slug'] ?? '');
        $published   = !empty($article['is_published']) ? 1 : 0;
        $publishAt   = max(0, (int) ($article['publish_at'] ?? 0));
        $uid         = max(0, (int) ($article['uid'] ?? 0));
        $existing = $articleId > 0 ? ($this->getArticle($articleId)['translations'] ?? []) : [];
        $fields       = ['title', 'summary', 'body', 'meta_title', 'meta_description'];
        $translations = $this->validTranslations(
            $translations,
            $fields,
            $existing,
        );
        $translations = $this->translationWrites($translations, $fields, $existing);

        if (null === $this->getCategory($categoryId)) {
            throw new RuntimeException($this->message('_AM_PTTNEWS_CATEGORY_INVALID', 'Select a valid category.'));
        }

        $now = time();
        $this->begin();
        try {
            if ($articleId > 0) {
                if (null === $this->getArticle($articleId)) {
                    throw new RuntimeException($this->message('_AM_PTTNEWS_ARTICLE_MISSING', 'The selected article no longer exists.'));
                }
                $sql = "UPDATE {$this->articleTable}
                           SET category_id = {$categoryId}, slug = {$this->db->quote($slug)},
                               is_published = {$published}, publish_at = {$publishAt}, updated_at = {$now}
                         WHERE article_id = {$articleId}";
                $this->exec($sql, 'The article could not be saved.');
            } else {
                $sql = "INSERT INTO {$this->articleTable}
                               (category_id, slug, uid, is_published, publish_at, created_at, updated_at)
                        VALUES ({$categoryId}, {$this->db->quote($slug)}, {$uid}, {$published}, {$publishAt}, {$now}, {$now})";
                $this->exec($sql, 'The article could not be created.');
                $articleId = (int) $this->db->getInsertId();
            }

            foreach ($translations as $locale => $translation) {
                $this->upsertTranslation(
                    $this->articleTranslationTable,
                    'article_id',
                    $articleId,
                    $locale,
                    $translation,
                );
            }
            $this->commit();
        } catch (\Throwable $exception) {
            $this->rollback();
            throw $exception;
        }

        return $articleId;
    }

    /** Publish or unpublish one article (the admin list's clickable status icon). */
    public function setArticlePublished(int $articleId, bool $published): void
    {
        $now = time();
        $this->exec(
            "UPDATE {$this->articleTable} SET is_published = " . ($published ? 1 : 0) . ", updated_at = {$now} WHERE article_id = {$articleId}",
            'The article could not be saved.',
        );
    }

    /**
     * Delete an article together with its translation rows.
     *
     * @throws RuntimeException When persistence fails.
     */
    public function deleteArticle(int $articleId): void
    {
        $this->begin();
        try {
            $this->exec(
                "DELETE FROM {$this->articleTranslationTable} WHERE article_id = {$articleId}",
                'Article translations could not be deleted.',
            );
            $this->exec(
                "DELETE FROM {$this->articleTable} WHERE article_id = {$articleId}",
                'The article could not be deleted.',
            );
            $this->commit();
        } catch (\Throwable $exception) {
            $this->rollback();
            throw $exception;
        }
    }

    /**
     * Delete an unused category while protecting articles from orphaning.
     *
     * @throws DomainException When the category still owns articles.
     * @throws RuntimeException When persistence fails.
     */
    public function deleteCategory(int $categoryId): void
    {
        $sql = "SELECT COUNT(*) AS total FROM {$this->articleTable} WHERE category_id = {$categoryId}";
        $row = $this->fetchOne($sql);
        if ((int) ($row['total'] ?? 0) > 0) {
            throw new DomainException($this->message('_AM_PTTNEWS_CATEGORY_IN_USE', 'Delete or move the category articles first.'));
        }

        $this->begin();
        try {
            $this->exec(
                "DELETE FROM {$this->categoryTranslationTable} WHERE category_id = {$categoryId}",
                'Category translations could not be deleted.',
            );
            $this->exec(
                "DELETE FROM {$this->categoryTable} WHERE category_id = {$categoryId}",
                'The category could not be deleted.',
            );
            $this->commit();
        } catch (\Throwable $exception) {
            $this->rollback();
            throw $exception;
        }
    }

    /**
     * Supply the three dashboard totals without exposing table details to controllers.
     *
     * @return array{categories: int, articles: int, translations: int}
     */
    public function counts(): array
    {
        $categoryTranslations = $this->count($this->categoryTranslationTable);
        $articleTranslations  = $this->count($this->articleTranslationTable);

        return [
            'categories'  => $this->count($this->categoryTable),
            'articles'    => $this->count($this->articleTable),
            'translations' => $categoryTranslations + $articleTranslations,
        ];
    }

    /** @return array<string, array{articles: int, categories: int}> */
    public function translationCoverage(): array
    {
        $sql = "SELECT locale, SUM(articles) AS articles, SUM(categories) AS categories FROM (
                    SELECT locale, COUNT(DISTINCT article_id) AS articles, 0 AS categories
                      FROM {$this->articleTranslationTable}
                     WHERE NULLIF(TRIM(title), '') IS NOT NULL GROUP BY locale
                    UNION ALL
                    SELECT locale, 0 AS articles, COUNT(DISTINCT category_id) AS categories
                      FROM {$this->categoryTranslationTable}
                     WHERE NULLIF(TRIM(title), '') IS NOT NULL GROUP BY locale
                ) coverage GROUP BY locale";
        $coverage = [];
        foreach ($this->fetchAll($sql) as $row) {
            $coverage[(string) $row['locale']] = [
                'articles' => (int) $row['articles'],
                'categories' => (int) $row['categories'],
            ];
        }

        return $coverage;
    }

    /**
     * Report whether each stored article-locale row has a usable title.
     *
     * This is availability data only; it does not imply editorial review or
     * that the other translated fields are complete.
     *
     * @return array<int, array<string, bool>>
     */
    public function articleTranslationCoverage(): array
    {
        $sql = "SELECT article_id, locale, title FROM {$this->articleTranslationTable} ORDER BY article_id, locale";
        $coverage = [];
        foreach ($this->fetchAll($sql) as $row) {
            $articleId = (int) ($row['article_id'] ?? 0);
            $locale = LocaleTag::normalize((string) ($row['locale'] ?? ''));
            if ($articleId < 1 || null === $locale) {
                continue;
            }
            $coverage[$articleId][$locale] = '' !== trim((string) ($row['title'] ?? ''));
        }

        return $coverage;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function findArticles(
        string $locale,
        string $moduleDefault,
        string $siteDefault,
        bool $publishedOnly,
        int $categoryId = 0,
        int $articleId = 0,
        string $slug = '',
        int $limit = 0,
    ): array
    {
        $locales = $this->localeSql($locale, $moduleDefault, $siteDefault);
        $now = ($this->clock)();
        $conditions = $publishedOnly ? ['a.is_published = 1', 'a.publish_at <= ' . $now] : [];
        if ($categoryId > 0) {
            $conditions[] = "a.category_id = {$categoryId}";
        }
        if ($articleId > 0) {
            $conditions[] = "a.article_id = {$articleId}";
        } elseif ('' !== $slug) {
            $conditions[] = 'a.slug = ' . $this->db->quote($slug);
        }
        $where = [] === $conditions ? '' : 'WHERE ' . implode(' AND ', $conditions);
        $limitSql = $limit > 0 ? ' LIMIT ' . $limit : '';
        // Public pages never show the author, so they keep working before the 1.4.0 update adds a.uid.
        $authorColumn = $publishedOnly ? '' : ' a.uid,';
        $sql = "SELECT a.article_id AS id, a.article_id, a.category_id, a.slug,{$authorColumn}
                       a.is_published, a.publish_at, tr.locale, tr.title, tr.summary, tr.body,
                       tr.meta_title, tr.meta_description,
                       cat_tr.title AS category_title,
                       (SELECT COUNT(*) FROM {$this->articleTranslationTable} all_tr WHERE all_tr.article_id = a.article_id AND NULLIF(TRIM(all_tr.title), '') IS NOT NULL) AS translation_count
                  FROM {$this->articleTable} a
             LEFT JOIN {$this->articleTranslationTable} tr
                    ON tr.id = (
                       SELECT preferred.id
                         FROM {$this->articleTranslationTable} preferred
                        WHERE preferred.article_id = a.article_id
                          AND preferred.locale IN ({$locales})
                          AND NULLIF(TRIM(preferred.title), '') IS NOT NULL
                     ORDER BY FIELD(preferred.locale, {$locales})
                        LIMIT 1
                    )
             LEFT JOIN {$this->categoryTranslationTable} cat_tr
                    ON cat_tr.id = (
                       SELECT preferred_cat.id
                         FROM {$this->categoryTranslationTable} preferred_cat
                        WHERE preferred_cat.category_id = a.category_id
                          AND preferred_cat.locale IN ({$locales})
                          AND NULLIF(TRIM(preferred_cat.title), '') IS NOT NULL
                     ORDER BY FIELD(preferred_cat.locale, {$locales})
                        LIMIT 1
                    )
                       {$where}
              ORDER BY a.publish_at DESC, a.article_id DESC{$limitSql}";

        $rows = $this->fetchAll($sql);
        if ($publishedOnly) {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $row): bool => 1 === (int) ($row['is_published'] ?? 0)
                    && (int) ($row['publish_at'] ?? PHP_INT_MAX) <= $now
                    && '' !== trim((string) ($row['title'] ?? '')),
            ));
        }
        if ($categoryId > 0) {
            $rows = array_values(array_filter($rows, static fn (array $row): bool => (int) ($row['category_id'] ?? 0) === $categoryId));
        }
        if ($articleId > 0) {
            $rows = array_values(array_filter($rows, static fn (array $row): bool => (int) ($row['article_id'] ?? $row['id'] ?? 0) === $articleId));
        } elseif ('' !== $slug) {
            $rows = array_values(array_filter($rows, static fn (array $row): bool => (string) ($row['slug'] ?? '') === $slug));
        }

        return $limit > 0 ? array_slice($rows, 0, $limit) : $rows;
    }

    private function localeSql(string $locale, string $moduleDefault, string $siteDefault): string
    {
        $moduleDefault = LocaleTag::normalize($moduleDefault) ?? 'en_US';
        $siteDefault   = LocaleTag::normalize($siteDefault) ?? 'en_US';
        $rows    = $this->contentLocaleRows();
        $chain   = [] === $rows
            ? $this->fallback->chain($locale, $moduleDefault)
            : (new ContentLocaleService($rows))->chain($locale, $moduleDefault, $siteDefault);

        return implode(', ', array_map($this->db->quote(...), $chain));
    }

    /**
     * @param string[] $fields
     * @return array<string, array<string, string>>
     */
    private function translations(string $table, string $foreignKey, int $id, array $fields): array
    {
        $sql  = 'SELECT locale, ' . implode(', ', $fields) . " FROM {$table} WHERE {$foreignKey} = {$id}";
        $rows = $this->fetchAll($sql);
        $translations = [];
        foreach ($rows as $row) {
            $locale = LocaleTag::normalize((string) ($row['locale'] ?? ''));
            if (null === $locale) {
                continue;
            }
            $translations[$locale] = [];
            foreach ($fields as $field) {
                $translations[$locale][$field] = (string) ($row[$field] ?? '');
            }
        }

        return $translations;
    }

    /**
     * @param array<string, array<string, mixed>> $translations
     * @param string[] $fields
     * @param array<string, array<string, string>> $existing
     * @return array<string, array<string, string>>
     */
    private function validTranslations(array $translations, array $fields, array $existing = []): array
    {
        $valid = [];
        $merged = $existing;
        foreach ($translations as $rawLocale => $input) {
            $locale = LocaleTag::normalize((string) $rawLocale);
            if (null === $locale || $locale !== $rawLocale || mb_strlen($locale, 'UTF-8') > 35) {
                throw new RuntimeException($this->message('_AM_PTTNEWS_INVALID_LOCALE', 'Use a valid canonical locale tag.'));
            }
            if (!is_array($input)) {
                throw new RuntimeException($this->message('_AM_PTTNEWS_TRANSLATION_INVALID', 'Translation fields must be text values.'));
            }
            foreach ($input as $field => $value) {
                if (!in_array($field, $fields, true) || !is_scalar($value)) {
                    throw new RuntimeException($this->message('_AM_PTTNEWS_TRANSLATION_INVALID', 'Translation fields must be text values.'));
                }
                $value = trim((string) $value);
                if (in_array($field, ['title', 'meta_title', 'meta_description'], true) && mb_strlen($value, 'UTF-8') > 255) {
                    throw new RuntimeException($this->message('_AM_PTTNEWS_META_TOO_LONG', 'SEO titles and descriptions may not exceed 255 characters.'));
                }
                $valid[$locale][$field]  = $value;
                $merged[$locale][$field] = $value;
            }
            if (!isset($existing[$locale]) && [] !== ($valid[$locale] ?? [])
                && [] === array_filter($valid[$locale], static fn (string $value): bool => '' !== $value)) {
                unset($valid[$locale]);
            }
        }

        foreach ($merged as $translation) {
            if ('' !== trim((string) ($translation['title'] ?? ''))) {
                return $valid;
            }
        }

        throw new RuntimeException($this->message('_AM_PTTNEWS_TITLE_REQUIRED', 'At least one language requires a title of at most 255 characters.'));
    }

    /**
     * Merge sparse submitted fields with stored rows before an INSERT ... ON DUPLICATE KEY write.
     *
     * @param array<string, array<string, string>> $translations
     * @param string[] $fields
     * @param array<string, array<string, string>> $existing
     * @return array<string, array<string, string>>
     */
    private function translationWrites(array $translations, array $fields, array $existing): array
    {
        $blank = array_fill_keys($fields, '');
        $writes = [];
        foreach ($translations as $locale => $translation) {
            $writes[$locale] = array_replace($blank, $existing[$locale] ?? [], $translation);
        }

        return $writes;
    }

    /** @return list<array<string, mixed>> */
    private function contentLocaleRows(): array
    {
        try {
            return $this->fetchAll("SELECT tag, native_name, fallback_tag, is_enabled, weight FROM {$this->localeTable} ORDER BY weight, tag");
        } catch (RuntimeException) {
            return [];
        }
    }

    /**
     * First free slug of the form "{base}-copy", "{base}-copy-2", ... for a cloned item.
     */
    public function copySlug(string $kind, string $base): string
    {
        $table = 'article' === $kind ? $this->articleTable : $this->categoryTable;
        $base  = rtrim(mb_substr($base, 0, 180), '-') . '-copy';
        for ($n = 1; ; ++$n) {
            $slug = 1 === $n ? $base : $base . '-' . $n;
            if (null === $this->fetchOne("SELECT 1 AS found FROM {$table} WHERE slug = {$this->db->quote($slug)}")) {
                return $slug;
            }
        }
    }

    private function validSlug(mixed $slug): string
    {
        $slug = trim(mb_strtolower((string) $slug));
        if (mb_strlen($slug) > 191 || 1 !== preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
            throw new RuntimeException($this->message('_AM_PTTNEWS_INVALID_SLUG', 'Use a lowercase slug containing letters, numbers, and single hyphens.'));
        }

        return $slug;
    }

    /**
     * @param array<string, string> $translation
     */
    private function upsertTranslation(
        string $table,
        string $foreignKey,
        int $id,
        string $locale,
        array $translation,
    ): void {
        $columns = [$foreignKey, 'locale'];
        $values  = [(string) $id, $this->db->quote($locale)];
        $updates = [];
        foreach ($translation as $field => $value) {
            $columns[] = $field;
            $quoted    = $this->db->quote($value);
            $values[]  = $quoted;
            $updates[] = "{$field} = {$quoted}";
        }

        $sql = "INSERT INTO {$table} (" . implode(', ', $columns) . ')
                VALUES (' . implode(', ', $values) . ')
                ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);
        $this->exec($sql, 'A translation could not be saved.');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchAll(string $sql): array
    {
        if (null !== $this->readRows) {
            $rows = ($this->readRows)($sql);
            if (!is_array($rows)) {
                throw new RuntimeException('PTT News could not read its content.');
            }

            return array_values(array_filter($rows, 'is_array'));
        }

        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            throw new RuntimeException('PTT News could not read its content.');
        }

        $rows = [];
        while (false !== ($row = $this->db->fetchArray($result))) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchOne(string $sql): ?array
    {
        if (null !== $this->readRows) {
            return $this->fetchAll($sql)[0] ?? null;
        }

        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            throw new RuntimeException('PTT News could not read its content.');
        }

        $row = $this->db->fetchArray($result);

        return false === $row ? null : $row;
    }

    private function count(string $table): int
    {
        $row = $this->fetchOne("SELECT COUNT(*) AS total FROM {$table}");

        return (int) ($row['total'] ?? 0);
    }

    private function begin(): void
    {
        $this->exec('START TRANSACTION', 'PTT News could not start the database transaction.');
    }

    private function commit(): void
    {
        $this->exec('COMMIT', 'PTT News could not commit the database transaction.');
    }

    private function rollback(): void
    {
        $this->db->exec('ROLLBACK');
    }

    private function exec(string $sql, string $message): void
    {
        if (!$this->db->exec($sql)) {
            throw new RuntimeException($message);
        }
    }

    private function message(string $constant, string $fallback): string
    {
        return defined($constant) ? (string) constant($constant) : $fallback;
    }
}
