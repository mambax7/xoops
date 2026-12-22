# Per-Module Themes: Developer Tutorial

## What It Is

A module can have its own theme. Visitors on that module's pages see the module's
theme, and every other page (Home, other modules, `user.php`, `search.php`) keeps
the site theme the administrator chose in General Settings.

The switch happens for one request at a time. Nothing is written to the site
`theme_set` setting or to the visitor's session, so when a visitor clicks Home
they are back on the site theme with no extra steps.

This guide uses the Umami module (`modules/umami`) and its theme (`themes/umami`)
as the example.

| Where the visitor is | Theme used |
|---|---|
| `/modules/umami/…` with the Umami **Module theme** set to `umami` | `umami` |
| `/modules/umami/…` with **Module theme** set to *Site default* | site theme |
| `/` (Home), including when Umami is the start module | site theme |
| any other module, or core pages such as `/user.php` | site theme (or the visitor's own theme) |

On a module's own pages, the module theme also overrides a theme the visitor chose
in the theme selector block. That choice is still in effect on every other page.

---

## How Core Resolves It

The work happens in `htdocs/header.php`, just before the theme object is created:

```php
$themeOptions = ['contentTemplate' => $xoopsOption['template_main'] ?? []];
if (isset($xoopsModule) && is_object($xoopsModule)) {
    $moduleTheme = xoops_resolveModuleTheme($GLOBALS['xoopsModuleConfig'] ?? null, defined('XOOPS_STARTPAGE_REDIRECTED'), XOOPS_THEME_PATH);
    if ('' !== $moduleTheme) {
        $themeOptions['folderName'] = $moduleTheme;
    }
}
$xoTheme = $xoopsThemeFactory->createInstance($themeOptions);
```

`xoops_resolveModuleTheme()` (in `include/theme_config.php`) returns an empty string,
which means "use the site theme", when:

- the request is the start page (`/` served by the start module);
- the module has no `theme` preference, or it is set to *Site default*;
- the name is not a valid theme name (`../x`, arrays, and so on);
- `themes/{name}/theme.tpl` (or `theme.html`) does not exist, for example after a
  theme folder was deleted. The page then falls back to the site theme, not to
  `default`.

Passing `folderName` to `createInstance()` skips the factory's request and session
branch completely. That branch is the only place where a theme choice is saved to
the session, so the module theme cannot persist.

The administrator's control panel has its own header, so it is never affected.

---

## Step by Step: Add Theme Selection to a Module

### 1. Declare the preference

In `xoops_version.php`, add one config item named exactly `theme` with the
form type `theme`:

```php
$modversion['config'][] = [
    'name'        => 'theme',
    'title'       => '_MI_UMAMI_THEME',
    'description' => '_MI_UMAMI_THEME_DESC',
    'formtype'    => 'theme',
    'valuetype'   => 'text',
    'default'     => 'umami',
];
```

Choosing the default:

- If the module ships its own theme, use that theme's folder name (Umami uses
  `umami`). If the folder is missing, the page falls back to the site theme.
- If the module does not ship a theme, use `''`. Administrators can still pick
  any installed theme later.

The name `theme` is the contract: core reads `$xoopsModuleConfig['theme']`, so any
other name is ignored.

### 2. Add the language strings

Umami keeps its strings in locale catalogs (`locale/en/modinfo.php`,
`locale/es/modinfo.php`). A classic module adds them to
`language/{lang}/modinfo.php`:

```php
define('_MI_UMAMI_THEME', 'Module theme');
define('_MI_UMAMI_THEME_DESC', 'Theme for the Umami public pages. Home and other modules keep the site theme. Choose Site default to use the site theme here too.');
```

You don't need a string for the *— Site default —* option; core provides it
(`_MD_AM_MODULE_THEME_SITE`).

### 3. Update the module

Go to **System → Modules → your module → Update**. Config rows are only
created on install or update. Until you update, the module has no `theme`
setting and keeps rendering in the site theme. This is safe; nothing breaks.

### 4. Choose the theme

In **your module → Preferences**, the *Module theme* dropdown lists
*— Site default —* followed by every folder in `themes/`. The list is read each
time the page opens, so a theme you add later shows up without another module
update.

### 5. Make sure every public page goes through the core header

The theme is chosen in `htdocs/header.php`, so each public script must follow the
usual order:

```php
$GLOBALS['xoopsOption']['template_main'] = 'umami_index.tpl';
require __DIR__ . '/header.php';            // module bootstrap
require XOOPS_ROOT_PATH . '/header.php';    // theme is chosen here
umami_prepare_theme();                      // $xoTheme exists only from here on
```

Anything that touches `$GLOBALS['xoTheme']` (stylesheets, scripts, meta tags)
must come after the core header. Comment and notification pages under
`/modules/umami/` go through the same header, so they get the module theme too.

### 6. Optional: a one-click setup action

Umami's **Site setup** page has a checkbox, "Use the Umami theme on Umami pages".
It writes the module preference and never the site setting:

```php
// src/Application/SetupService.php
if (!empty($choices['theme'])) {
    $this->setConfig('theme', 'umami', $this->moduleId());   // conf_modid = Umami's mid
}
```

Never write `theme_set` (the config row with `conf_modid = 0`) from module code.
That setting changes the theme for the whole site, which is exactly the bug this
feature replaces.

---

## Designing a Module Theme: How It Differs From xbootstrap5

xbootstrap5 is a **site theme**. It has to present any module, any block and any
page, so it owns the whole page. The Umami theme is a **module theme**. It serves one
module whose templates already know the design, so it deliberately does very
little.

| Concern | xbootstrap5 (site theme) | umami (module theme) |
|---|---|---|
| Size | CSS/JS/fonts, `tpl/` partials, `theme_autorun.php`, `language/`, `modules/` overrides for many modules | `theme.ini`, `theme.tpl` (~35 lines), `style.css` (~1.5 KB) |
| Header, navigation, footer | Owned by the theme (site menu, login, admin menu, search) | Owned by the **module** (`umami_nav.tpl`, footer promo in `umami_index.tpl`); the theme prints only `<{$xoops_contents}>` |
| Blocks | Renders every zone: left/right columns, top/bottom center, left and right | Renders none on Umami pages (see below) |
| Component styling | Theme CSS plus `themes/xbootstrap5/modules/{dir}/…` template overrides | Module CSS `modules/umami/assets/css/umami.css` (~21 KB), added through `$xoTheme->addStylesheet()`; module templates need no override |
| Page hook | Framework classes | `<body id="<{$xoops_dirname}>">`, so `body#umami` can reset the page chrome |
| Language/direction | Site language | The module sets `lang`/`dir` on its wrapper from its own content locale (`$umami_locale`, `$umami_dir`) |
| Admin conveniences | Shared Administration menu, block-edit toolbar | None; admins manage content from the control panel |

### Feature 1: The module owns the page, the theme is a frame

On Umami pages the theme prints a skip link and `<{$xoops_contents}>` inside a
full-width `<main class="site-main--umami">`. The masthead, language switch,
search box, account link, menus and footer all come from module templates. That
keeps the design next to the data it presents, and module templates can be reused
if you switch the module to *Site default*: they still render, now inside
xbootstrap5.

### Feature 2: Block-free by design

`themes/umami/theme.tpl` checks the module:

```smarty
<{if $xoops_dirname == 'umami'}>
  <section class="site-content"><{$xoops_contents}></section>
<{else}>
  … top-center / left / right / bottom-center block zones …
<{/if}>
```

The Umami design reproduces a reference layout (Drupal's Umami profile). Site-wide
blocks such as Main Menu or Login would distort it, so the theme leaves them out.
This is the theme deciding what it prints. The blocks themselves are unchanged
and still appear on every page that uses the site theme.

Where do Umami's own four blocks (Featured, Promoted, Collections, Latest) go? They
are installed on **Top Page**, so they show on Home, in the site theme, to promote
Umami content. That's intended: the module shows its content on its own pages, and its
blocks show it elsewhere.

If your module theme *should* show blocks, don't copy the `if`. Print the
zones you support and let each block's **Visible in** setting (Blocks admin) decide
where it appears:

| Visible in | Meaning |
|---|---|
| Top Page | Home only |
| All Pages | Every page, in any theme that prints that zone |
| *your module* | Only your module's pages |

A block has one position. If you need the same block on the right on Home but at
the bottom on your module's pages, **clone** it in the Blocks admin and give each
copy its own position and *Visible in* setting.

### Feature 3: A fallback branch for use as a site theme

The `else` branch above is a generic shell: header with site name, the four block
zones, and a footer. It only runs if an administrator makes `umami` the *site* theme.
A module theme doesn't need this branch, but without it the theme would show bare
content everywhere if someone selected it site-wide. Keep a minimal one.

### Feature 4: Assets are split by owner

- `themes/umami/style.css` covers the page frame only: background, skip link,
  generic block boxes, fallback header and footer.
- `modules/umami/assets/css/umami.css` covers every Umami component, loaded by
  `umami_prepare_theme()`.

Because of this split, the module still looks right under any theme, and the
theme stays small. A site theme like xbootstrap5 does the opposite: one large
stylesheet styles every module's markup.

### Feature 5: Give visitors a way back to Home

A site theme always has the site menu. A module theme that hides the site chrome
must supply its own link to `<{$xoops_url}>/`, or visitors have no visible way
back to Home.

Umami solves this with a **theme override of a module template**:
`themes/umami/modules/umami/umami_nav.tpl` replaces the module's
`umami_nav.tpl`, but only while the Umami theme is active. In its top utility row it
renders:

- **left:** the site menu from `$xoMenuCategories` (Home, Account, …), the same data
  xbootstrap5's navbar uses, plus the shared Administration menu for admins;
- **centre:** the Umami search;
- **right:** the language switch (it replaces the module's *My account* link,
  which the Account dropdown now covers).

Dropdowns are native `<details>` elements, so no Bootstrap is needed. The
Administration menu keeps its single item list in
`modules/system/templates/system_adminmenu_data.tpl`. The theme only supplies
a markup override at `themes/umami/modules/system/system_adminmenu.tpl` (see
`docs/theme-admin-menu-tutorial.md`).

If the module is switched to *Site default*, the override is not used. The
module's own `umami_nav.tpl` renders inside xbootstrap5, whose navbar already
has Home, Account and Administration, so nothing appears twice.

Below 1200px the module hides its utility row. The theme shows it anyway, without
the search box, so Home stays reachable on phones.

### Feature 6: Compiled templates are per theme

Smarty compiles each template once per module/theme pair (for example
`…_umami_umami_default^…` and `…_umami_xbootstrap5_default^…` in
`xoops_data/caches/smarty_compile`). Switching the module theme does not need a cache
clear. If you **edit** `theme.tpl` and don't see the change, clear
`xoops_data/caches/smarty_compile`.

---

## Checklist

- [ ] `xoops_version.php` declares `name => 'theme'`, `formtype => 'theme'`.
- [ ] `_MI_…_THEME` / `_MI_…_THEME_DESC` exist in every language the module ships.
- [ ] Module updated; *Module theme* appears in Preferences.
- [ ] Every public script sets `template_main`, then includes the core
      `header.php`, then touches `$xoTheme`.
- [ ] Module code never writes `theme_set`.
- [ ] The module theme links back to the site home.
- [ ] Blocks: decide whether the theme prints zones; set *Visible in* accordingly.

## Verifying

Open these as a visitor, or from a shell:

```bash
for u in / /modules/umami/ /modules/umami/recipes.php /; do
  curl -s "http://280test0.lo$u" | grep -o 'themes/[a-z0-9_]*/' | sort -u | tr '\n' ' '; echo " $u"
done
```

Expected: `/` shows the site theme (for example `themes/xbootstrap5/`), both Umami
URLs show `themes/umami/`, and the final `/` shows the site theme again. Then set
*Module theme* to *— Site default —* and confirm the Umami URLs render in the
site theme.

Automated coverage lives in `tests/unit/htdocs/include/ThemeConfigTest.php`
(`moduleTheme*` tests).
