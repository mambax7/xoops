<{* Administration menu — shared Bootstrap 5 renderer.

   Usage in any Bootstrap theme's navbar <ul>, guarded by $xoops_isadmin:
       <{include file="db:system_adminmenu.tpl"}>

   Optional parameters:
       navItemClass        classes for the top <li> (default "nav-item dropdown")
       menuId              id of the toggle anchor  (default "xo-admin-menu")
       submenuToggleClass  pass "dropdown-toggle" when the theme relies on core's
                           modules/system/css/multilevelmenu.css, which draws the
                           sideways submenu arrow only on that class. Leave unset for
                           themes with their own ".dropdown-submenu > a:after" rule,
                           where the class would bring back Bootstrap's competing caret.

   A theme needing different markup (DaisyUI, Tailwind, plain CSS) ships its own
   themes/{theme}/modules/system/system_adminmenu.tpl and includes
   db:system_adminmenu_data.tpl from it. The item list lives only in that data file.
*}>
<{include file="db:system_adminmenu_data.tpl"}>

<li class="<{$navItemClass|default:'nav-item dropdown'}>">
    <a class="nav-link dropdown-toggle" href="#" id="<{$menuId|default:'xo-admin-menu'}>"
       role="button" data-bs-toggle="dropdown" aria-expanded="false">
        <span class="fa-solid fa-screwdriver-wrench"></span> <{$smarty.const.MENUS_ADMIN|default:'Administration'}>
    </a>
    <ul class="dropdown-menu" aria-labelledby="<{$menuId|default:'xo-admin-menu'}>">
        <{foreach from=$xoAdminMenuTop item=top}>
            <li>
                <{if $top.action|default:'' neq ''}>
                    <a class="dropdown-item" href="#" onclick="<{$top.action}>(); return false;">
                        <span class="fa-solid <{$top.icon}>"></span> <{$top.label}>
                    </a>
                <{else}>
                    <a class="dropdown-item" href="<{$xoops_url}>/<{$top.path|escape}>">
                        <span class="fa-solid <{$top.icon}>"></span> <{$top.label}>
                    </a>
                <{/if}>
            </li>
        <{/foreach}>
        <li><hr class="dropdown-divider"></li>

        <{foreach from=$xoAdminMenuGroups item=group}>
            <li class="dropdown-submenu">
                <{* See submenuToggleClass above: whether this carries dropdown-toggle
                     decides which stylesheet draws the sideways arrow. *}>
                <a class="dropdown-item <{$submenuToggleClass|default:''}>" href="#">
                    <span class="fa-solid <{$group.icon}>"></span> <{$group.label}>
                </a>
                <ul class="dropdown-menu">
                    <{foreach from=$group.items item=item}>
                        <li>
                            <a class="dropdown-item" href="<{$xoops_url}>/<{$item.path|escape}>">
                                <span class="fa-solid <{$item.icon}>"></span> <{$item.label}>
                            </a>
                        </li>
                    <{/foreach}>
                </ul>
            </li>
        <{/foreach}>
    </ul>
</li>

<{include file="db:system_adminmenu_js.tpl"}>
