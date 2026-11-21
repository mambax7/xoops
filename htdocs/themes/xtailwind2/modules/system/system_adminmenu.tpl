<{* Administration menu — xTailwind2 override of db:system_adminmenu.tpl (DaisyUI markup).
   The item list is NOT duplicated here: it comes from the shared data file. *}>
<{include file="db:system_adminmenu_data.tpl"}>

<li>
    <details class="dropdown dropdown-end">
        <summary class="btn btn-ghost rounded-full px-4 text-sm font-medium">
            <span class="fa-solid fa-screwdriver-wrench"></span> <{$smarty.const.MENUS_ADMIN|default:'Administration'}>
        </summary>
        <ul class="menu dropdown-content z-50 mt-3 w-72 rounded-3xl border border-base-300/80 bg-base-100/95 p-3 text-base-content shadow-2xl backdrop-blur-xl">
            <{foreach from=$xoAdminMenuTop item=top}>
                <li>
                    <{if $top.action|default:'' neq ''}>
                        <a class="rounded-2xl px-3 py-2" href="#" onclick="<{$top.action}>(); return false;"><span class="fa-solid <{$top.icon}>"></span> <{$top.label}></a>
                    <{else}>
                        <a class="rounded-2xl px-3 py-2" href="<{$xoops_url}>/<{$top.path|escape}>"><span class="fa-solid <{$top.icon}>"></span> <{$top.label}></a>
                    <{/if}>
                </li>
            <{/foreach}>

            <{foreach from=$xoAdminMenuGroups item=group}>
                <li>
                    <details>
                        <summary class="rounded-2xl px-3 py-2"><span class="fa-solid <{$group.icon}>"></span> <{$group.label}></summary>
                        <ul class="min-w-max">
                            <{foreach from=$group.items item=item}>
                                <li><a class="rounded-2xl px-3 py-2" href="<{$xoops_url}>/<{$item.path|escape}>"><span class="fa-solid <{$item.icon}>"></span> <{$item.label}></a></li>
                            <{/foreach}>
                        </ul>
                    </details>
                </li>
            <{/foreach}>
        </ul>
    </details>
</li>

<{include file="db:system_adminmenu_js.tpl"}>
