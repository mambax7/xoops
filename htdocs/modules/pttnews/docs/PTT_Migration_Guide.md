# Parallel Translation Tables (PTT) Migration Guide for XOOPS Modules

This document explains how to add full per-locale content support to an existing
XOOPS module using the XMF I18n kit and the `pttdemo` / `pttnews` reference modules.

---

## 1. Design Overview

Parallel Translation Tables split each translatable entity into:

- a **base table** with language-neutral columns (IDs, slugs, dates, status, foreign keys), and
- a **translation table** with localized columns:
    - `locale` (e.g., `en`, `en_US`, `de`),
    - `title`, `summary`, `body`, SEO fields, etc.

At runtime you resolve the correct translation via a **fallback chain**:

`requested locale` → `language only` → `site default`.

---

## 2. Step-by-step recipe for an existing module

Assume your module is called `mymodule` and you have an entity `Article`
stored in table `mymodule_article` with columns like `title` and `body`.

### Step 1: Add the translation table

Add a new table:

```sql
CREATE TABLE mymodule_article_tr (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  article_id INT UNSIGNED NOT NULL,
  locale     VARCHAR(35) NOT NULL,
  title      VARCHAR(255) NOT NULL,
  summary    TEXT,
  body       LONGTEXT,
  meta_title VARCHAR(255),
  meta_description VARCHAR(255),
  UNIQUE KEY uniq_article_locale (article_id, locale),
  CONSTRAINT fk_mymodule_article_tr FOREIGN KEY (article_id)
    REFERENCES mymodule_article(article_id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

```

**Do not** remove `title` / `body` from the base table yet. They will act as fallback during migration.

---

### Step 2: Add a domain + translation class

Create `class/Domain/Article.php` and `ArticleTranslation.php` model classes similar to `pttnews`:

```php
final class Article
{
    public int $id;
    public string $slug;
    // non-localized fields...
    /** @var array<string,ArticleTranslation> */
    private array $translations = [];

    public function setTranslation(ArticleTranslation $tr): void { /* ... */ }
    public function getTranslation(string $locale): ?ArticleTranslation { /* ... */ }
}

final class ArticleTranslation
{
    public int $articleId;
    public string $locale;
    public string $title;
    public ?string $summary = null;
    public ?string $body = null;
}
```

---

### Step 3: Implement a translation repository

Create `class/Repository/ArticleTranslationRepository.php`:

```php
final class ArticleTranslationRepository
{
    private \XoopsDatabase $db;
    private string $table;

    public function __construct()
    {
        $this->db    = XoopsDatabaseFactory::getDatabaseConnection();
        $this->table = $this->db->prefix('mymodule_article_tr');
    }

    public function upsert(ArticleTranslation $tr): void
    {
        $sql = "INSERT INTO {$this->table}
                (article_id, locale, title, summary, body, meta_title, meta_description)
                VALUES (%d,%s,%s,%s,%s,%s,%s)
                ON DUPLICATE KEY UPDATE
                  title=VALUES(title),
                  summary=VALUES(summary),
                  body=VALUES(body),
                  meta_title=VALUES(meta_title),
                  meta_description=VALUES(meta_description)";
        // build and execute query...
    }

    public function findExact(int $articleId, string $locale): ?ArticleTranslation
    {
        // SELECT ... WHERE article_id = ? AND locale = ?
    }
}
```

This is your module’s implementation of the “TranslationRepository” concept.

---

### Step 4: Use LocaleFallback in your read layer

In your article listing/repository, inject `Xmf\Ptt\LocaleFallback` and try translations in order:

```php
$chain = $fallback->chain($requestedLocale, $siteDefault);

foreach ($chain as $loc) {
    $tr = $translationRepo->findExact($articleId, $loc);
    if ($tr) { return $tr; }
}

// Fallback to legacy base table title/body
```

The **`pttdemo` and `pttnews`** repositories in your source tree show complete examples.

---

### Step 5: Add an admin “Translation Matrix”

Add an admin controller and template:

* One row per article,
* Columns per locale (e.g., `en`, `de`, `fr`),
* Each cell has fields for `title`, `summary`, `body`,
* On save, create or update `mymodule_article_tr` rows with the translation repository.

You can copy the structure from `pttdemo`’s `admin/translations.php` and `pttdemo_admin_translations.tpl`.

---

### Step 6: If you used xLanguage tags, migrate them

Use `Xmf\Ptt\XLanguageParser` to parse fields like:

```text
[en]Hello[/en][de]Hallo[/de]
```

into `{ 'en' => 'Hello', 'de' => 'Hallo' }` and write them into `mymodule_article_tr`.
The script `scripts/migrate_xlanguage_to_ptt.php` in your repository demonstrates the pattern.

---

### Step 7: Keep legacy columns as fallback (for one release)

During the transition:

* Reads: try PTT first; if missing, use legacy `title` / `body`.
* Writes: new admin UI writes *only* PTT entries; optionally hide legacy fields from UI.

After a stable release, once you confirm PTT coverage is good and have backup, you can deprecate the legacy columns (in a major version only).

---

### Step 8: Add tests

Add unit and integration tests similar to:

* `LocaleFallbackTest` (fallback chain behaviour),
* `PttdemoPttIntegrationTest` (insert base+translations, assert repository returns correct localized title),
* `XLanguageParserTest` (xLanguage parsing).

Make sure they run via:

```bash
composer test
```

on PHP 7.4 / 8.1 / 8.4.

---

## 4) Putting it all together

* **Install `pttnews`** → example multi-entity PTT with seeded data.
* **Run `scripts/migrate_xlanguage_to_ptt.php`** → example xLanguage → PTT migration flow.
* **Run `composer test`** → unit + integration coverage for fallback, scanner, parser, repositories.

Once this is stable, you can point other module maintainers at:

* `pttdemo` for minimal PTT,
* `pttnews` for “real-world” PTT,
* `docs/PTT_Migration_Guide.md` for a checklist,
* and the XMF i18n kit as the reusable foundation across XOOPS.

---
