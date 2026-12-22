# Shared Administration Menu — Theme Designer's Guide

## What It Is

Every front-end theme wants the same thing for logged-in admins: a navbar menu with
shortcuts into the control panel — Settings, Tools, User, Image, plus a Block Edits
toggle. Writing that per theme means the URL and icon list gets copied N times, and
adding one entry means editing N files.

XOOPS ships it once instead. Three templates live with the System module and any theme
pulls them in through the `db:` resource:

| File | Role |
|---|---|
| `modules/system/templates/system_adminmenu_data.tpl` | The item list. Labels, icons, URLs. **The only file you edit to add a menu entry.** |
| `modules/system/templates/system_adminmenu.tpl` | Bootstrap 5 renderer. Takes parameters so themes can pass their own classes. |
| `modules/system/templates/system_adminmenu_js.tpl` | The Block Edits toggle, framework independent. |

Six themes share it today: xbootstrap5, xswatch5, xtailwind, xtailwind2, agy1, codex1.

---

## Quick Start — Bootstrap Themes

### 1. Include It In Your Navbar

Inside the navbar `<ul>`, guarded by `$xoops_isadmin`:

```smarty
<{if $xoops_isadmin|default:false}>
    <{include file="db:system_adminmenu.tpl" menuId="mytheme-admin-menu"}>
<{/if}>
```

The include emits a complete `<li>`, so it goes where your other `<li>` items go.
Put it in **both** branches of your menu template: the one that loops
`$xoMenuCategories` and the static fallback. Otherwise the menu vanishes the moment
the site's menu system is populated.

### 2. Fold Away The Duplicate

Most sites have an Administration category in the menu system pointing at `admin.php`.
Leaving it produces two Administration entries side by side. Skip it inside your
category loop:

```smarty
<{assign var='myAdminUrl' value=$xoops_url|cat:'/admin.php'}>
<{foreach from=$xoMenuCategories item=cat}>
    <{if ($xoops_isadmin|default:false) && ($cat.category_url|default:'') == $myAdminUrl}>
        <{continue}>
    <{/if}>
    ...
<{/foreach}>
```

Guard it with `$xoops_isadmin` so ordinary visitors keep the category they are
allowed to see. Leave any mobile drawer alone — it is usually hidden at desktop
widths, so there is no visible duplicate, and it is often the only admin entry point
on a phone.

### 3. Make Block Edits Work

The menu's Block Edits item toggles every element carrying the class
`toolbar-block-edit`. Add that class to whatever edit button your block template
already renders:

```smarty
<{if $xoops_isadmin|default:false}>
    <a class="toolbar-block-edit btn btn-sm btn-warning" style="display:none"
       href="<{xoAppUrl 'modules/system/admin.php?fct=blocksadmin&op=edit&bid='}><{$block.id}>"
       title="<{$smarty.const.THEME_TOOLBAR_EDIT_THIS_BLOCK|default:'Edit this block'}>">
        <i class="fa-solid fa-pen-to-square"></i>
    </a>
<{/if}>
```

That is the whole contract. No JavaScript of your own.

---

## Renderer Parameters

```smarty
<{include file="db:system_adminmenu.tpl"
          navItemClass="nav-item dropdown xo-hover-dropdown"
          menuId="mytheme-admin-menu"
          submenuToggleClass="dropdown-toggle"}>
```

| Parameter | Default | Use |
|---|---|---|
| `navItemClass` | `nav-item dropdown` | Extra classes on the top `<li>`, e.g. a hover-to-open class. |
| `menuId` | `xo-admin-menu` | Id of the toggle anchor. Give each theme its own so pages never collide. |
| `submenuToggleClass` | *(empty)* | See **The Submenu Arrow** below. |

---

## Non-Bootstrap Themes

A theme on Tailwind, DaisyUI or its own CSS cannot use Bootstrap dropdown markup. It
ships its own renderer and XOOPS picks it up automatically:

```
themes/{yourtheme}/modules/system/system_adminmenu.tpl
```

This is the standard XOOPS theme-override path, the same one used for module
templates. Your override includes the **same** data file, so the item list is still
not duplicated:

```smarty
<{include file="db:system_adminmenu_data.tpl"}>

<li>
    <details>
        <summary><{$smarty.const._ADMINISTRATION|default:'Administration'}></summary>
        <ul>
            <{foreach from=$xoAdminMenuTop item=top}>
                <li>
                    <{if $top.action|default:'' neq ''}>
                        <a href="#" onclick="<{$top.action}>(); return false;">
                            <span class="fa-solid <{$top.icon}>"></span> <{$top.label}></a>
                    <{else}>
                        <a href="<{$xoops_url}>/<{$top.path|escape}>">
                            <span class="fa-solid <{$top.icon}>"></span> <{$top.label}></a>
                    <{/if}>
                </li>
            <{/foreach}>
            <{foreach from=$xoAdminMenuGroups item=group}>
                <li><details>
                    <summary><span class="fa-solid <{$group.icon}>"></span> <{$group.label}></summary>
                    <ul>
                        <{foreach from=$group.items item=item}>
                            <li><a href="<{$xoops_url}>/<{$item.path|escape}>">
                                <span class="fa-solid <{$item.icon}>"></span> <{$item.label}></a></li>
                        <{/foreach}>
                    </ul>
                </details></li>
            <{/foreach}>
        </ul>
    </details>
</li>

<{include file="db:system_adminmenu_js.tpl"}>
```

`xtailwind` and `xtailwind2` are working examples.

---

## Adding A Menu Entry

Edit `system_adminmenu_data.tpl` and nothing else. Every theme, including ones with
their own renderer, picks it up:

```smarty
['label' => $smarty.const.THEME_TOOLBAR_MENUS|default:'Menus',
 'icon'  => 'fa-bars',
 'path'  => 'modules/system/admin.php?fct=menus'],
```

- `path` is relative to `$xoops_url`. Write a plain `&` between query parameters; the
  renderer escapes it.
- `label` resolves a constant with an English fallback, so a theme that has not
  translated the string still reads correctly.
- Font Awesome is injected site-wide by the core header, so icons work even in themes
  that ship no icon font of their own.

---

## Traps And Lessons

Each of these cost real debugging time. They apply well beyond this menu.

### `{assign}` inside an included template does not reach the parent

This is the big one. In Smarty 3+ an `{include}` gets its own scope, so a data file
full of `{assign}` hands the caller **nothing**. The symptom is maddening: the menu
shell renders perfectly with zero items inside it.

```smarty
<{assign var='xoAdminMenuGroups' scope='parent' value=[...]}>
```

Without `scope='parent'` the variable dies with the include.

### A `db:` template needs its database row

The `db:` resource looks the template up in the `tplfile` table. Registering it in
`xoops_version.php` is not enough on its own — run a **System module update** in the
admin so the row is created. Until then `db:` silently falls back to the *current*
module's template directory, which means the menu appears on System pages and
disappears everywhere else.

### Confirm where blocks are *actually* rendered

Several themes ship `tpl/leftBlock.tpl` and friends that nothing includes, because
`theme.tpl` loops the blocks inline instead. Editing the unused file changes nothing
and looks like a caching problem. Grep `theme.tpl` for `$block.content` and
`$xoops_lblocks` before editing a block partial.

### Stale compiled templates hide your edits

Changes to `theme.tpl` in particular can keep serving an old compiled copy. If an
edit stubbornly has no effect, clear the matching entries under
`xoops_data/caches/smarty_compile/` and `xoops_data/caches/smarty_cache/`. They
regenerate on the next request.

### `xoAppUrl` already escapes its output

Write a plain `&` in the argument. Passing `&amp;` yields `&amp;amp;` in the HTML,
and PHP then receives a parameter literally named `amp;op`.

```smarty
<{* right *}>  <{xoAppUrl 'modules/system/admin.php?fct=preferences&op=showmod'}>
<{* wrong *}>  <{xoAppUrl 'modules/system/admin.php?fct=preferences&amp;op=showmod'}>
```

### The submenu arrow: two valid, conflicting conventions

Submenus fly out sideways, so the arrow must point **right**, not down. Two
stylesheets do that in different ways and they fight over the same `::after`:

- **Core** `modules/system/css/multilevelmenu.css` rotates Bootstrap's caret by -90°
  and matches **only** `.dropdown-submenu > .dropdown-toggle::after`. Themes relying
  on it must pass `submenuToggleClass="dropdown-toggle"`. agy1 and codex1 do.
- **Theme-local** stylesheets such as xbootstrap5's own `multilevelmenu.css` draw a
  border triangle on `.dropdown-submenu > a:after`, needing no class. There, adding
  `dropdown-toggle` brings Bootstrap's own downward caret back into the same
  pseudo-element and the arrow points the wrong way. Leave the parameter unset.

If your arrows look wrong, check which of the two stylesheets your theme loads before
touching any CSS.

### Three different ways themes hide the block-edit buttons

Some themes hide nothing, some hide `.toolbar-block-edit` outright in CSS, and some
reveal it only under an ancestor `.toolbar-edit-on`. A toggle that merely clears the
inline style cannot beat a stylesheet rule, so the button stays invisible and the
menu item looks broken. The shared script therefore reads the **computed** visibility,
flips it, keeps the `toolbar-edit-on` class in sync, and falls back to an explicit
display value only when a stylesheet still wins. Reading real state rather than
tracking a flag is also why the first click works whether your theme starts the
buttons shown or hidden.

### `getVar()` is not an escaper

Unrelated to this menu but worth repeating in any theme work: `XoopsObject::getVar()`
dispatches on the field's DTYPE, and `XOBJ_DTYPE_OTHER` returns the value raw. Escape
at the point of output, especially inside an HTML attribute.

---

## Checklist

- [ ] Include added to **both** branches of the nav template, guarded by `$xoops_isadmin`.
- [ ] Administration category skipped in the category loop.
- [ ] `toolbar-block-edit` class on the block edit button.
- [ ] `menuId` unique to the theme.
- [ ] `submenuToggleClass` set or omitted to match the stylesheet drawing the arrow.
- [ ] Non-Bootstrap theme: override at `themes/{theme}/modules/system/system_adminmenu.tpl`,
      including `db:system_adminmenu_data.tpl`.
- [ ] Verified as an admin in a browser, not only by reading the template.
