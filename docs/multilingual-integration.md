# Multilingual XOOPS 2.8 integration

Target: `280world2`. Donor snapshots remain unchanged. The pre-existing worktree changes, including deleted French legacy PHP catalogs, are preserved. No commit, production database update, label migration or remote pack installation was performed.

## Activation

1. Back up the site files and database; test the update on a staging copy first.
2. In System Administration, update System, PTT News and Umami so their registered settings, blocks, templates and schema changes are applied. The update hooks are idempotent; do not reinstall modules or replace existing content with seed data.
3. Review System → Languages: installed UI locales, enabled/default settings and overrides remain separate from module content languages.
4. Configure PTT News content locales in its Content languages administration and Umami content locales in module preferences. Umami defaults to `en,es`; examples of additional tags are `fr_CA` and `ar`. Existing translations remain stored when a locale is removed from the editable set.
5. Clear rendered template/block caches after the module updates. Check switching, a translated article, an RTL page and an editor save using the site's actual enabled languages and permissions.

Content links use module-scoped `locale`; global `lang` continues to select the XOOPS UI language. Authoring a content locale does not require a matching UI pack. Content and surrounding UI may therefore intentionally differ; HTML language tags/direction identify the content. Canonical internal tags use underscores; HTML uses BCP-47 hyphens.

Without an explicit `locale`, PTT News uses its configured module default before the mapped site/UI language; Umami considers the negotiated UI locale when enabled. PTT's default is therefore not an automatic UI-language preference. Its language links provide explicit selection, including content languages with no installed UI pack.

RSS cache identities include the effective locale. Umami/PTT multilingual blocks bypass the core's UI-locale-only block cache per request, without changing saved block settings. Add content-aware block cache keys only if profiling warrants caching these blocks.

## Follow-up improvements

PTT News now applies the selected article translation's metadata title and description, falling back to its title, summary and body when those fields are empty. Its dashboard includes an article-by-content-language title-availability matrix with editor links. Availability means a stored nonblank title, not a complete or editorially reviewed translation. Article and category forms show existing translations plus an Add content language control instead of opening every enabled locale. Unsaved values and disabled/removed stored translations are preserved.

Safe GET/HEAD navigation refreshes once when authentication discovers a different preferred UI language. The current response's translation context never changes halfway through rendering. POST, AJAX, CLI, explicit language choices and requests already carrying `_i18n_loc` do not refresh. Frontend and admin preferences use their respective cookies. Redirect and language-switch URLs preserve installation subdirectories without duplicating them.

When the locale registry is unavailable or empty, legacy selectors additionally discover validated modern manifests and managed installed packs through `InstalledLanguagePackDiscovery`. Normal registry-backed enabled-language selection remains authoritative.

Notification dispatch retains subject keys and logical template roots until each recipient is rendered. Subjects and bodies use the recipient's enabled preference, then the configured site language, then English; modern locale mail-template directories and legacy folders are supported. Subjects use locale-bound overrides and catalog lookup without changing the request's global locale or executing legacy language PHP. Already-materialized module subjects are reverse-mapped only when a unique catalog key can be identified; ambiguous or custom literals remain unchanged. Direct email addresses use the site default because they have no user preference. Existing four-argument notification overrides and public mail-template path overrides remain supported. A missing template fails dispatch even with debug output disabled.

With Debugbar enabled, its I18n panel reports lookup counts by resolution tier, missing keys, fallback-language hits and legacy-constant usage. Details are deduplicated and capped at 200 records; translation values, interpolation parameters and user data are not recorded. The observer is detached when diagnostics stop. Strict integration tests can attach `new Xmf\I18n\MissCollector(strict: true)` and call the instance `transFor()` API; the public static `translate()` facade continues returning the key instead of throwing.

The adoption scanner complements catalog validation:

```powershell
php scripts/i18n/scan.php
php scripts/i18n/scan.php htdocs/modules/pttnews
```

It reads PHP/Smarty/HTML without executing source and skips dependency/test directories. Counts are regex-based migration indicators, not correctness checks: comments or strings may match, and dynamic calls may be missed.

## Translation catalogs

The CLI reads legacy files with the existing parsers, without executing their PHP. It defaults to a dry run:

```powershell
php scripts/i18n/catalogs.php --folder=all
php scripts/i18n/catalogs.php --folder=all --write
php scripts/i18n/catalogs.php --folder=all --check
php scripts/i18n/catalogs.php --folder=german --validate
php scripts/i18n/catalogs.php --folder=german --module=system --write
php scripts/i18n/catalogs.php --contract --check
```

The generated core snapshot contains 230 catalogs for ten legacy language folders, plus 23 safely imported French array catalogs. French legacy PHP files were already deleted; those imported arrays cannot be regenerated from the remaining French mail templates. Conversion reports skipped dynamic expressions; the compatibility loader remains available for legacy values. Validation compares missing keys and named/printf placeholders, not linguistic translation quality.

The final semantic scan reports 25 existing missing entries: `_US_GROUP_ADMIN`, `_US_GROUP_USERS`, `_US_GROUP_ANONYMOUS`, `_US_LANGUAGE` and `_US_LANGUAGE_DESC` in Hebrew, Japanese, Portuguese, Russian and Traditional Chinese. English fallback remains available; no translated values were invented for these omissions. The donors have the same gaps. Arabic reset notices were aligned with the generic English behavior and Portuguese's `{extensions}` token was repaired. No placeholder mismatches remain in the scanned core sources. Named-template messages are not treated as sprintf strings; mixed formatter semantics require caller knowledge.

The independently generated English 2.8 pack contract is shipped under `htdocs/class/language/contracts/2.8.0/required-constants.json`, not the export-excluded docs directory. Regenerate with `--contract --write` when the English release reference changes.

## Safe label relinking

System → Languages exposes a preview of recognized shipped labels. Select up to 500 rows, confirm and apply. Candidate fingerprints are reclassified on the server; writes compare original values so custom or concurrently edited text is not silently replaced.

Originals are persisted before writes in private `XOOPS_VAR_PATH/language_manager/label-relinks` journals. A failed batch can be partially applied: retain its journal ID and use the guarded reversal action. Reversal skips rows whose values changed afterward. Never expose or delete the recovery journals before confirming the migration. Backups are still required.

## Signed pack installation

Remote installation remains deliberately disabled until Sodium is available and a trusted, base64-encoded Ed25519 public key is configured as `XOOPS_LANGUAGE_PACK_PUBLIC_KEY` in site-local configuration. Obtain that key through a trusted release channel, never from the downloaded pack or index. No key was invented or configured by this integration.

Publishers sign `LanguagePackInfo::signaturePayload()`: the following UTF-8 fields separated by LF, with no trailing LF:

```text
xoops-language-pack-v1
<legacy language folder>
<canonical locale tag>
<core version>
<lowercase archive SHA256>
```

The signature is base64 encoded. Installation still checks archive paths, independent release-contract coverage and checksums, and uses activation/recovery journals. Installation/update refuses to overwrite locally modified managed files or conflicting unmanaged files. Removal requires a disabled, non-default locale and unchanged managed files. Existing unsigned or differently versioned remote-index entries cannot be installed through this path.

A pack's folder and canonical tag must agree with any existing registry identity in both directions. Conflicting identities are rejected before activation; use a matching pack or plan an explicit registry migration. Administrator metadata is not silently renamed. Diagnostic details are logged on the server.

## Verification and limits

Implementation and review evidence is recorded in [the integration plan](plans/active/multilingual-integration/PLAN.md) and its adjacent task reports.

The follow-up checks cover discovery/scanning, locale negotiation and switching, the real preload's cookie/redirect headers over isolated loopback HTTP, and Debugbar diagnostics: 109 tests / 301 assertions / 1 existing skip pass on PHP 8.2.32, 8.4.25 and 8.5.10. GET/HEAD, POST/AJAX exclusions, separate admin cookies, rejected-cookie loop prevention and subdirectory URLs are exercised. The HTTP fixture seeds authentication state; it does not exercise a production login or database. The existing notification-object suite also passes on PHP 8.4.25 (104 tests / 173 assertions), with its pre-existing duplicate-constant bootstrap warnings.

Recipient-mail checks pass on those same three PHP versions: 17 tests / 104 assertions. They exercise real mailer rendering with a transport spy, consecutive recipient locales, database override isolation, modern and legacy templates, literal/key reuse, unavailable templates, request/site language differences and extension compatibility. No real mail was sent.

Running the follow-up core and mail checks together also passes on all three versions: 126 tests / 405 assertions / 1 existing skip.

PTT's four non-live scripts (`check_integration.php`, `check_multilingual.php`, `check_templates.php`, `check_editor.php`) pass on all three versions. The follow-up covers metadata projection/application, title availability and escaped editor links, and actual article/category form rendering with the Legacy renderer, including draft retention, disabled/removed translations, the Add button's validation bypass and CSRF token presence. All 81 PTT PHP files pass PHP 8.4 lint. The procedural controllers' CSRF gate and mutually exclusive Add/save branches were reviewed, not exercised through authenticated POST requests; no end-to-end admin-save claim is made.

- Translation engine: 227 tests / 660 assertions / 1 skip, passing on PHP 8.2.32, 8.4.25 and 8.5.10.
- Core integration (language tools/security, System Languages, binding/cache/contract/negotiation/registry and RSS): 195 tests / 1,141 assertions / 5 skips, no failures on all three PHP versions.
- All six standalone Umami checks pass on those three versions, including SQL execution in an isolated SQLite database and all eight admin form/list renders. All 149 Umami PHP files pass PHP 8.4 lint.
- Both PTT News non-live checks pass on those three versions, including empty/invalid selection, sparse persistence, published/detail/category filtering, real body purification, and safe schema decisions. All 77 PTT PHP files pass PHP 8.4 lint. Core, Umami and PTT task reviews are approved; see the adjacent reports for their exact scope.
- Read-only HTTP smoke: PTT default/Arabic listings and malformed-slug handling, plus four Spanish Umami listing/detail/search routes, returned HTTP 200 without fatal-error markers. This does not validate registered database templates, permissions, or authenticated administration; module updates have not been run.
- Catalog regeneration check: 230 files, zero drift; 2.8 English reference contract matches. Semantic completeness remains limited by the 25 entries listed above.
- Modified-scope `git diff --check` is clean. The whole dirty workspace has pre-existing whitespace findings in vendor documentation and `tasks/lessons.md`; those unrelated files were left unchanged.

Known environment output: legacy test bootstrap/cache warnings, six warnings and one deprecation from the existing manifest test, a missing PHP 8.2 Xdebug DLL, and a PHP 8.5 bootstrap reflection deprecation. These are recorded rather than hidden. This is focused integration verification, not a claim that the entire XOOPS suite or a production deployment passed.

PTT's and recipient mail's targeted PHPStan runs could not start because the existing configuration/bootstrap references the absent optional Kint package. No static-analysis pass is claimed. The database-writing PTT `check_admin.php` and Umami live fixture/bridge checks were deliberately not run.

Live install/update, signed remote-package publishing, authenticated admin writes and recovery against the real database are intentionally not exercised. Use a staging backup to validate those deployment operations before release. Existing baseline cache/bootstrap warnings are not evidence that these operations have been validated.
