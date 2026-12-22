# Shared language dropdown

Language dropdowns use saved flag assignments from System → Languages. Images
are resolved by `LanguageFlags`; no second country/language mapping is maintained.

Existing `XoopsFormSelectLang` callers are enhanced automatically. Their submitted
values and installed-language filtering are unchanged. A module with its own
content-language list passes explicit choices (or `[]`, then calls `addOption()`):

```php
$select = new XoopsFormSelectLang('Language', 'locale', 'bg', 1, [
    'bg' => 'Български (bg)',
    'pt_BR' => 'Português (pt-BR)',
]);
```

Labels are plain text. Flags are looked up by legacy folder, locale tag, or its
hyphenated spelling. Disabled registry entries can provide display metadata but
are not added to the selectable language list.

For hand-written templates, load `include/language-select.css` and
`include/language-select.js`, mark the select with `data-xoops-language-select`,
and add an escaped `data-flag` URL to each option. Use the existing registry/flag
resolver to provide those URLs. Keep an associated label and explicit option values.
The frontend language block and System Languages forms demonstrate this pattern.

The single-select control supports flags in both the selected value and the menu,
arrow keys, Home/End, type-ahead, Enter/Space, Escape, Tab, RTL, disabled options,
form reset, native validation and normal input/change events. Selecting a language
does not submit a form. External scripts should dispatch `change` after assigning
the native select's value, just as they would for other enhanced form controls.
No-JavaScript, multiple-select and multi-row controls retain the native select.
Unknown, missing or unsafe images get a neutral icon; language names remain visible.

Coverage: core preferences/Profile language fields, PTT News article/category
editors and fallback selector, System Languages dropdowns, and the frontend
language-switcher block's dropdown mode. Third-party custom templates must opt in;
the pre-installation language picker has no saved registry assignments to use.

## Checks

```powershell
php htdocs/xoops_lib/vendor/bin/phpunit -c tests/phpunit.xml.dist tests/unit/htdocs/class/xoopsforms/XoopsFormSelectLangTest.php
php tests/language-select-registry.php
```

For browser checks, start a disposable headless Chrome with
`--remote-debugging-port=9338`, then run `node tests/language-select-browser.mjs`.
It uses local assets at `http://280test0.lo`, exercises 320px/1280px viewports, and
closes that disposable browser. It does not log in or write site content.
