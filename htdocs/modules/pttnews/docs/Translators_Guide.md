# Translators Guide – XOOPS PTT & I18n Workflow

This guide explains how to translate XOOPS modules using the new translation
workflow based on Parallel Translation Tables (PTT) and the XMF I18n kit.

You don't need to be a developer to use this – only access to XOOPS admin.

---

## 1. Concepts in plain language

- **Base language**: Usually English. Original text that developers write.
- **Locales**: Language codes like `en`, `de`, `fr`. Sometimes with country, e.g. `pt_BR`.
- **PTT (Parallel Translation Tables)**: Each module stores its text in per-language rows
  in the database (one row per language), instead of mixing labels in files everywhere.
- **Status**:
    - `MACHINE` – machine-translated suggestion.
    - `TM` – pulled from Translation Memory (previous human-approved translation).
    - `GLOSSARY` – from a preferred terms list.
    - `REVIEWED` – checked by a human.
    - `APPROVED` – finalized and safe to use.

---

## 2. Where you will work

Go to your XOOPS admin:

- Open **xLanguage** → **Translations** (or similar menu item).
- You will see:
    - A **dashboard** per module (e.g., `system`, `pttdemo`, `pttnews`),
    - Counts of **Missing**, **Machine**, **Reviewed**, **Approved**, `Stale`.

There is also a **Staging / Review** table that lists new or updated translations
waiting for human review.

---

## 3. Flow of work

### Step 1 – Identify what needs attention

On the dashboard:

- Look for modules with **Missing** or **Machine** counts.
- Click into the module to see the detailed list of keys.

For PTT modules like `pttdemo` and `pttnews`, these keys correspond to
titles, summaries, bodies, etc. in specific languages.

---

### Step 2 – Machine prefill (optional)

If allowed on your site, you can bulk-generate initial translations:

1. Choose the target language (for example, **German (de)**).
2. Click **Prefill Missing**.
3. Optionally choose a provider (e.g. **DeepL** or **Google**).

The system will:

- Check translation memory (previous translations),
- Apply any glossary rules,
- Call the machine translation provider,
- Store the suggestions in **Staging** with status `MACHINE`, `TM`, or `GLOSSARY`.

Nothing is written to language files or used on the site yet.

---

### Step 3 – Review machine suggestions

In the **Staging (Review)** section you’ll see rows like:

- Module, File, Key
- Source (original text)
- Candidate (suggested translation)
- Status: `MACHINE`, `TM`, or `GLOSSARY`

Your tasks:

1. Read the **source** and **candidate** carefully.
2. Fix terminology, grammar, tone, and placeholders (e.g. `%s`, `%1$d`, `{name}`).
3. When you are satisfied:
    - Click **Mark Reviewed** to say “looks okay, but not final”, or
    - Click **Approve** to mark it as final (`APPROVED`).

The system records **who** approved, **when**, and keeps a history of changes.

---

### Step 4 – Placeholders and variables

Some texts contain placeholders such as:

- `%s`, `%d`, `%1$s` (for values inserted at runtime),
- `{name}`, `{count}`.

These **must remain unchanged** in your translation.

If you accidentally change them, the system can warn you and block approval.
You should:

- Keep the placeholder exactly as in the original,
- Move it around in the sentence only if it still makes sense grammatically.

Example:

- English: `Hello %s, you have %d messages.`
- German: `Hallo %s, du hast %d Nachrichten.`

Do **not** translate `%s` or `%d`.

---

### Step 5 – Writing files (for file-based language packs)

For modules that still use PHP language files (`define('_KEY', 'value');`):

- After enough keys are **APPROVED**, an admin (with higher permissions) can:
    - Click **Write Files** or run the CLI command (e.g. `i18n:write`).
- The system will generate normalized language files under each module’s `language` directory.

For PTT-only modules (like `pttnews` article titles/bodies), translations
live in the database and do not require file generation. The site will pick
them up automatically for the configured language.

---

### Step 6 – Stale translations

When developers change the original English source text, existing translations
may become **stale**. The system:

- Computes a hash (“fingerprint”) of the source text.
- If it changes, translations are marked `STALE`.

Your job:

- Review stale items;
- If only a minor typo changed, you may just **Mark Reviewed** again,
- If the meaning changed, update the translation accordingly and **Approve**.

---

## 4. Best practices for translators

- **Consistency** – use the same wording across modules for the same concept
  (this is where the glossary helps).
- **Short labels** – menu items and buttons should stay short and clear.
- **Respect variables** – `%s`, `%d`, `{name}` must not be altered.
- **Avoid hard-coded HTML** unless necessary; if you see tags, keep them valid.
- **Coordinate with other translators** – especially on terminology and
  capitalization rules.

---

## 5. Where to look for examples

For concrete examples:

- **pttdemo** – simple PTT module, single entity, good to start understanding.
- **pttnews** – articles + categories with multiple locales, and seeded data.
- The **xLanguage Translations** dashboard shows how the workflow looks end-to-end.

If you follow these steps, you’ll never have to touch PHP files directly;
you work entirely in the web UI, with clear statuses and history.

