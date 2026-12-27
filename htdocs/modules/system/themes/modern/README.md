# Modern, the admin theme of XOOPS

- The start page shows first what needs attention.
- System and Modules can be opened and closed in the menu; modules can be pinned.
- One search (Ctrl K) finds pages, settings and content.
- Dark mode, four colors, a compact view, right-to-left languages, phones.

## Own changes

Put them into `css/site.css`. The file is not part of the package and is loaded last. A `css/custom.css` from the earlier Modern theme is not loaded, because it was written for other elements.

## Widgets of modules

A module shows its numbers on the start page with `class/ModernThemeWidget.php`. The class implements `ModernThemeWidgetInterface` (`class/ModuleWidgetInterface.php`). Widgets written for the earlier Modern theme work without changes.

Two lists are optional. `attention` is what waits for a decision; it appears under "Needs you". `popular` is what visitors read most; the start page shows the highest counts of all modules. Each entry has `title`, `count` and `url`, and the address has to belong to the site.

## Translations

`language/<language>/main.php`. Texts that a translation does not have are shown in English.
