# XMF I18n Kit (ready-to-merge patch)


```

xoops_lib/Xoops/Core/Translation/
 ├─ AutoTranslateProviderInterface.php
 ├─ GlossaryInterface.php
 ├─ LangfileScanner.php
 ├─ LangfileDiff.php
 ├─ LangfileWriter.php
 ├─ PlaceholdersGuard.php
 ├─ LocaleFallback.php
 ├─ Pipeline/PrefillPipeline.php
 ├─ Provider/
 │   ├─ DeepLProvider.php
 │   └─ GoogleTranslateProvider.php
 ├─ Staging/
 │   └─ StagingStore.php
 ├─ History/
 │   └─ HistoryWriter.php
 ├─ QuotaManager.php
 ├─ CostLedger.php
 └─ README.md


```

# XMF I18n Kit (Parallel Translation Tables)

This library provides the infrastructure to implement full multilingual content
and translation workflows in XOOPS.

## Key Features
- Translation Memory & Glossary
- Staging (MACHINE/TM/REVIEWED/APPROVED)
- History tracking and source hash diff
- Locale fallbacks (en_GB → en → default)
- Auto-translation providers (DeepL, Google)
- CLI + Admin UI integration
- Parallel Translation Tables (PTT) pattern ready

## Quick Start
1. Copy into `xoops_lib/Xoops/Core/Translation`.
2. Run the SQL in `docs/i18n_tables.sql`.
3. Use `\Xmf\Ptt\Pipeline\PrefillPipeline` from modules or the CLI.
4. To adapt an existing module:
    - Add `<mod>_tr` table for translations.
    - Implement `TranslationRepositoryInterface` with methods:
      `findByLocale($id,$locale)` and `saveTranslation($id,$locale,$data)`.
5. Run tests with `composer test`.
