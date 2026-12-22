# PTT News: A Guide to Multilingual Content in XOOPS 2.8.0

## Part 1 — How XOOPS 2.8.0 Handles Multiple Languages

XOOPS has always separated *interface language* from *content*. Understanding
this separation is the key to everything else in this guide.

### 1.1 Two different kinds of "language" in XOOPS

XOOPS 2.8.0 actually deals with language in two independent layers:

1. **UI language packs** — the static, file-based translations of labels,
   buttons, and system messages. These live under `language/<code>/` inside
   XOOPS core and inside every module, as plain PHP files full of
   `define('_SOME_KEY', 'Some Text');` constants. A visitor's UI language is
   chosen once (by the site's configuration, the visitor's browser/session
   preference, or a `language` query parameter) and every `_SOME_KEY` constant
   used anywhere in a page is resolved from that one pack. This is what most
   people mean by "translating XOOPS" and it is what module packages such as
   `admin.php`, `main.php`, and `modinfo.php` provide.

2. **Content locales** — the language(s) that a piece of *data* (an article,
   a category, a product description) is written in. This has nothing to do
   with which UI language pack is installed. A German-speaking visitor might
   browse a site whose interface is in English, while reading an article that
   only exists in French and German. XOOPS 2.8.0 does not solve this problem
   at the core level — it is a per-module concern, and it is exactly the
   problem the **Parallel Translation Tables (PTT)** pattern exists to solve.

Confusing the two is the single most common mistake when adding
"multilingual support" to a module: installing a Polish UI language pack
does **not** give a module the ability to store a Polish version of a news
article. That requires PTT.

### 1.2 The traditional (legacy) approach: xLanguage bracket tags

Before PTT, many XOOPS modules stored multilingual content by concatenating
every language into a single text field using bracket tags, for example:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

At render time, a helper (xLanguage) scanned the string, found the block
matching the current UI language, and displayed only that block. This works,
but it has real costs: every row grows with every language you add, there is
no way to know which languages are actually present without parsing the
whole string, database indexing and full-text search on a single language
are impossible, and adding a completely new language means editing every
existing row instead of simply inserting new ones. `Xmf\Ptt\XLanguageParser`
exists specifically to read this legacy bracket-tag format so it can be
migrated away from.

### 1.3 The modern approach: Parallel Translation Tables (PTT)

PTT splits each translatable *thing* into two tables:

- A **base table** holding everything that is language-neutral: the numeric
  ID, the slug/URL key, timestamps, publish status, and foreign keys to
  other base tables. There is exactly one base row per "thing," no matter
  how many languages it has been translated into.
- A **translation table** holding everything that *is* language-specific:
  title, summary, body, SEO title/description. There is one translation row
  per (base row, locale) pair — as many rows as you have translations, and
  not one row more.

The two tables are tied together by the base row's ID plus a `locale`
column, and a `UNIQUE KEY` over `(base_id, locale)` guarantees you can never
accidentally store two competing translations for the same language. Adding
a 33rd language to a module built this way costs zero schema changes and
zero changes to existing rows — it is simply new translation rows.

At read time, a **fallback chain** decides which translation row to actually
show a visitor: try the exact locale the visitor asked for; if that does not
exist, try the base language of that locale (e.g. `de` for a request of
`de_AT`); if that still does not exist, fall back to the module's configured
default language, then the site's default language, then a hard-coded last
resort (`en_US`). The visitor always sees *something* sensible instead of a
blank field, and editors are never forced to translate everything into every
language before publishing.

## Part 2 — The PTT News Module: Architecture and Runtime Behavior

`pttnews` is XOOPS 2.8.0's real-world reference implementation of PTT — a
small news module (categories and articles) built specifically to
demonstrate the pattern end to end, alongside the minimal `pttdemo` module.

### 2.1 Database schema

`pttnews` defines five tables (see `sql/mysql.sql`):

| Table                  | Role                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Base table for categories: `category_id`, `slug`, timestamps |
| `pttnews_category_tr`   | Translations of categories: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Base table for articles: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, timestamps |
| `pttnews_article_tr`    | Translations of articles: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | The module's own **content-language registry** (see below)  |

Both translation tables carry a `UNIQUE KEY (parent_id, locale)`, exactly as
described in Part 1.3, and both use a `locale` column widened to
`VARCHAR(35)` so it can hold full BCP-47 tags such as `pt_BR` or `zh_Hant`,
not just two-letter codes.

### 2.2 The content-language registry (`pttnews_locale`)

This is the part that goes beyond the minimal PTT pattern, and it is the
heart of how `pttnews` manages *which* content languages exist. Rather than
hard-coding a list of locales, `pttnews` stores its own registry table:
`locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

This registry is deliberately independent of which XOOPS UI language packs
are installed. A site administrator can enable a "Bulgarian" content
language for articles even if no Bulgarian UI language pack for `pttnews`
itself is installed — visitors would read Bulgarian article bodies inside an
English (or any other) admin/UI chrome. `ContentLocaleRepository::all()`
does cross-reference the installed UI packs (via
`InstalledLanguagePackDiscovery`, falling back to scanning
`language/*/global.php` if that service is unavailable) purely to flag each
row with `ui_pack_available`, as a hint to editors — never as a restriction
on what content locales are allowed.

`ContentLocaleService` is where the registry's rules live:

- **`select()`** picks the single best locale to render right now, trying in
  order: the requested tag, the requested tag's base language, the module's
  configured default, the site's default, and finally the hard-coded
  `en_US`.
- **`chain()`** builds the *entire* ordered fallback list instead of a single
  winner — used wherever the UI needs to try several translation rows in
  sequence (for example, when rendering a list where each article might have
  a different actual language available).
- **`assertNoFallbackCycles()`** walks every row's `fallback_tag` chain at
  construction time and throws if two locales fall back to each other,
  preventing an infinite loop from ever reaching the render layer.
- **`editorState()`** computes exactly which locale rows an editing form
  should display: every locale that already has a stored translation, plus
  any locale the admin is actively adding, while still allowing a
  previously-used locale to be edited even after an administrator disables
  or removes it from the registry (`editorRows()` synthesizes a placeholder,
  `is_removed`-flagged row for orphaned translations so editors never lose
  access to content that is technically "invisible" to new edits).

`ContentLocaleContext::fromRequest()` is the single entry point most
front-end pages use: it loads the registry, resolves the module default and
site default, reads any `locale` query-string override, and hands back one
immutable object carrying the resolved locale tag plus a `links()` helper
that produces a ready-to-render language switcher (one link per enabled
locale, correctly marked `active`, with `direction` already resolved via
`Xmf\I18n\Direction` for right-to-left languages such as Arabic, Hebrew, and
Persian).

### 2.3 Reading translated content

`Repository\NewsRepository` is where base rows are joined against
translation rows. Typical read methods accept a requested locale, resolve
it through `ContentLocaleService`, and `LEFT JOIN` the translation table on
`(id, locale)`, falling back to the next locale in the chain when the exact
join produces no row — the same fallback logic described in Part 1.3,
applied concretely to `pttnews_article_tr` and `pttnews_category_tr`.

`ContentPresenter` then takes a raw joined row and turns it into something a
template can use directly: it builds the article/category URLs (preserving
the resolved `locale` as a query parameter so a visitor who explicitly picked
a language keeps browsing in it), sets `html_locale` (locale tag with
underscores turned into hyphens, as required by the HTML `lang` attribute),
resolves text `direction` for the template's `dir="ltr|rtl"` attribute,
sanitizes the article body through XOOPS's `MyTextSanitizer` and
`HtmlSanitizer::purify()`, and formats the publish timestamp.

`ArticleCoverageMatrix` builds the data behind the admin "translation
coverage" dashboard: for every article and every registered locale, it
reports whether a translation row actually exists, and produces a
ready-to-use edit URL for that specific article/locale cell — the concrete
implementation of the "Translation Matrix" admin pattern (one row per
content item, one column per locale).

### 2.4 Editing translated content

`Form\ArticleForm`, `Form\CategoryForm`, and `Form\LocaleFieldset` build the
admin editing screens. Rather than one flat form, an article's edit screen
is the base fields (slug, category, publish status/date) plus a repeating
**locale fieldset** block — one block per locale currently in play for that
article, produced by `ContentLocaleService::editorState()`. Saving posts one
base-table update plus one upsert per submitted translation row (an insert
if `(article_id, locale)` does not exist yet, an update if it does — the
same "upsert into the translation table" step described generically in the
PTT migration guide).

### 2.5 Install, update, and sample data

`SchemaManager` owns the module's database lifecycle. `ensure()` is called
on both fresh install and every module update: it reads `sql/mysql.sql`,
compares the CREATE TABLE statements against `information_schema` to find
which of the five tables are actually missing, and creates only those —
making updates idempotent and non-destructive to existing data. When the
`pttnews_locale` table itself is the one being created (fresh install, or an
update from a pre-registry version of the module), `ensure()` also seeds the
five built-in defaults (English, German, Arabic, French, Spanish) via
`ContentLocaleRepository::seedDefaultsIfEmpty()`, and separately calls
`seedMissingStoredLocales()` to make sure that if translation rows already
exist for a locale that has no registry entry yet, that locale is
automatically added to the registry rather than silently becoming
inaccessible to editors. `ensureLocaleWidth()` additionally widens any
narrower legacy `locale` column it finds to the current `VARCHAR(35)`, so
older installs can safely receive BCP-47 tags going forward.

`loadSamplesIfEmpty()` is the "Load Sample Content" action surfaced in the
admin dashboard (`_AM_PTTNEWS_SAMPLE_*` constants in `admin.php`): it loads a
small fixed set of demo categories and articles, translated into the five
built-in locales, from the YAML fixture files under `testdata/` — but only
if every one of the module's tables is still completely empty, so it can
never overwrite real content.

## Part 3 — Converting Your Own Module to the PTT Architecture

At a high level, moving an existing module from single-language (or legacy
bracket-tag) storage to PTT is six steps:

1. **Split your schema.** For every table that currently mixes structural
   and translatable columns, create a new `<table>_tr` table holding just
   the translatable columns plus `locale`, and add a
   `UNIQUE KEY (parent_id, locale)` (with a `FOREIGN KEY ... ON DELETE
   CASCADE` back to the base table, if your storage engine supports it).
   Leave the base table's remaining columns as pure structure: IDs, slugs,
   dates, status flags, foreign keys.
2. **Model both halves in code.** A base domain class plus a translation
   class with `setTranslation()`/`getTranslation(string $locale)`, mirroring
   `pttnews`'s base/`_tr` split, keeps the two concerns from leaking into
   each other.
3. **Add a translation repository.** One method to `upsert()` a translation
   row (insert-or-update on the `(parent_id, locale)` unique key) and one to
   `findExact()` a single row — this is all the persistence layer needs to
   support full CRUD on translations.
4. **Resolve locales the same way `pttnews` does.** Either reuse
   `ContentLocaleService`/`ContentLocaleContext` directly if your module can
   depend on `pttnews`, or replicate the same three ideas in your own
   module: a small registry of enabled content locales with fallback tags
   and weights, a `select()`/`chain()` pair for resolving one locale versus
   a full fallback list, and cycle detection on `fallback_tag`. Either way,
   `Xmf\Ptt\LocaleFallback::chain()` is available as the generic,
   module-agnostic building block if you don't need a full registry table.
5. **Migrate legacy content once, then keep it as a safety net.** If your
   module currently stores xLanguage bracket-tag content, run it through
   `Xmf\Ptt\XLanguageParser` in a one-time migration script to populate the
   new translation table, but keep the old column in place (read-only) for
   at least one release, falling back to it only when no PTT translation row
   exists yet — never delete legacy data until you are certain every row has
   been migrated.
6. **Update your admin UI last.** Add a "Translation Matrix" style overview
   (one row per item, one column per locale, à la `ArticleCoverageMatrix`)
   and a repeating locale-fieldset block on each edit form (à la
   `Form\LocaleFieldset`) so editors can see coverage at a glance and add a
   missing translation without hunting for it.

The `pttdemo` module is the minimal skeleton showing steps 1–4 in isolation
with almost no other logic to distract from them; `pttnews` (this module) is
the realistic version with categories, articles, an admin dashboard, sample
data, and the content-language registry layered on top; and the developer
guide (`docs/PTT_Migration_Guide.md`) plus the translator guide
(`docs/Translators_Guide.md`) that ship inside this module cover the same
ground from the developer's and the translator's point of view,
respectively. Reading all three together is the fastest path to converting
a real module.
