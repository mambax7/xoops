# ADR 0001: One multilingual content standard for XOOPS 2.8 modules

- **Status:** Proposed
- **Date:** 2026-09-25
- **Builds on:** ADR-002, ADR-008, ADR-010, ADR-011, ADR-016, ADR-019 in
  [`00/multilingual/Codex/12-Architectural-Decision-Records.md`](../00/multilingual/Codex/12-Architectural-Decision-Records.md)
- **Amends:** ADR-008 (table suffix only)

Claims are tagged **[verified]** (checked in the 280test0 tree on the date above) or
**[assumed]** (not yet proven by code or tests).

## Context

XOOPS 2.8.0 is where the multilingual standard for every module gets set. After that,
modules move to XOOPS 4.0 and XMF 2.0, where building a module should mostly mean
reusing shared parts. Two prototype modules exist, each with its own approach:

| | pttNews | Umami |
|---|---|---|
| Content text per language | base row + `{entity}_tr` (entity id, locale, typed text columns) **[verified]** | base row + `{entity}_locale` (same shape + `lock_version`) **[verified]** |
| Revisions, per-language drafts and publishing | no: `is_published` on the base row **[verified]** | yes: `{entity}_revision` + `workflow_state` per locale **[verified]** |
| Stale / machine-translated field tracking | no | `field_state` per field and locale; unreviewed MT is never published **[verified]** |
| Slugs | one column on the base row, same in every language **[verified]** | per locale, in a shared slug table **[verified]** |
| Locale list and fallback | own `pttnews_locale` table with `fallback_tag` **[verified]** | module preference over core's locale settings **[verified]** |
| Language-file translation (scan, write, diff, MT pipeline, cost ledger, placeholder guard) | yes, bundled `Xmf\Ptt\*` kit, about 830 lines **[verified]** | no |
| Size of the content layer | n/a | about 1,300 lines in `src/Translation`, 90-assertion contract suite **[verified]** |

So the two prototypes don't compete. pttNews's content tables have the same shape as
Umami's simplest tier. pttNews's language-file tooling covers a different job, which
Umami doesn't do at all.

## Decision

### 1. Two layers

- **Content translation** (database rows): Umami's translation layer is the standard.
- **Language-file translation** (module `language/` and `locale/` catalogs): pttNews's
  tooling is the starting point. It merges with the xTransam-derived catalog tooling that
  ADR-010 already routes into `Xmf\I18n`.

### 2. Two tiers of translatable entity

A module declares a tier for each entity (today: the `revisioned` flag of
`EntityDefinition`) **[verified]**.

| Tier | Tables | Use for |
|---|---|---|
| **Translatable** | `{module}_{entity}` + `{module}_{entity}_locale` (typed columns, `lock_version`) | media, terms, promos, categories, and everything pttNews stores today |
| **Translatable + Moderated** | the above + `{module}_{entity}_revision`, per-locale `workflow_state`, field state, workflow log | articles, recipes, pages: anything with drafts, review or history |

Typed columns stay the default, as ADR-008 decided. No field-per-locale columns (ADR-016)
and no EAV.

### 3. Shared services

These services are shared, never re-implemented per module:

- field state
- translation memory
- glossary
- slugs (per locale)
- workflow log
- the locale registry

A module never owns a locale table: the list of content locales and their fallback come
from core's `LocaleRegistry` (`fallback_tag`) **[verified in 2.8 XMF per the design doc]**.

### 4. Naming

Translation tables are named `{module}_{entity}_locale`. This replaces ADR-008's
`{entity}_i18n` suffix. The rest of ADR-008 stands. Reason: the executed golden DDL and
the 4.0 design (`docs/umami/translation-layer-design.md`) already use `_locale`.

### 5. Where the code lives

**Engine in XMF.** The engine (stores, canonicaliser, slug registry, translation memory,
field state) goes into XMF on 2.8, under `Xmf\I18n\Content`, and keeps that fully
qualified class name in XMF 2.0. This follows ADR-002: 4.0 then adopts it through a
package update, with no namespace migration.

**Admin UI in ModuleTools.** The admin pieces go into `xoops/moduletools`:
- list, pager and delete helpers
- the per-locale editor, coverage grid and workflow actions

ModuleTools may change freely. The mTools module it replaced was never really used.

**Tables on 2.8.** Each module keeps its own copies of the shared-service tables
(`{module}_field_state`, …), so it installs and uninstalls on its own. A library can't
own tables.

**Tables in 4.0.** The same code uses a single `xmf_*` set. The switch is one prefix:
`Sql::shared($service)` + the module's `SHARED_TABLES` constant **[verified: Umami routes
every shared table through it]**.

### 6. Machine translation

There is one MT-provider and glossary interface for both layers. It is admin-only and
asynchronous (ADR-011). A machine-translated field is never public until a person has
reviewed it.

### 7. When to extract

Extract when both of these hold:

1. pttNews content has moved onto the Translatable tier, so the layer has a second real
   consumer.
2. Umami's golden DDL has gone one full slice without schema changes.

The gate is `tests/translation-layer.php`. It moves with the code and must pass unchanged
(harness-as-review-unit, lesson L-2026-034).

## Consequences

**Gains**

- Every future multilingual module declares entities and tiers instead of writing
  storage, revisions, slugs or staleness logic.
- pttNews and Umami stop diverging, so there's one model to document, test and port.
- The 4.0 Blueprint generates the same DDL for 2.8 and 4.0 (design doc, principle 6).

**Costs**

- **pttNews migration:**
  - rename `*_tr` → `*_locale` and add `lock_version`
  - move slugs from the base row into the slug table
  - replace `pttnews_locale` with the core registry
  - map `is_published` onto a per-locale state
- **Rename at extraction:** `umami_slug` becomes `umami_slugs` to match `xmf_slugs`
  (deferred: Umami's update refuses a live schema that differs from the DDL).
- **Declarations move:** the entity factories in `EntityDefinition` are Umami-specific and
  move into the module.
- **Classmap:** XMF's authoritative classmap must be regenerated for the new namespace
  (ADR-002).

## Alternatives rejected

- **pttNews's model as the standard.** No revisions, staleness or per-locale slugs. Every
  editorial module would rebuild them.
- **Engine in ModuleTools.** Contradicts ADR-002. It would force a namespace migration at
  4.0, which is exactly what XMF avoids.
- **Extract now.** The two consumers use different models and the schema still changes each
  slice, so the public API would be a guess.
- **Field-per-locale columns or a multilingual object trait.** Already rejected by ADR-016.

## Open questions

- Does pttNews need the Moderated tier for articles, or is Translatable enough for news?
  **[assumed: Translatable]**
- Final namespace: `Xmf\I18n\Content` vs a separate `Xmf\Translation`?
- Which of pttNews's language-file tools overlap xTransam's (ADR-010), and which one wins
  each overlap?
