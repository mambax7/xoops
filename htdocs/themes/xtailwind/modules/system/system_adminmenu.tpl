<{* Administration menu — xTailwind override of db:system_adminmenu.tpl (DaisyUI markup).
   The item list is NOT duplicated here: it comes from the shared data file. *}>
<{include file="db:system_adminmenu_data.tpl"}>

<li>
    <details>
        <summary>
            <span class="fa-solid fa-screwdriver-wrench"></span> <{$smarty.const.MENUS_ADMIN|default:'Administration'}>
        </summary>
        <ul class="bg-primary text-primary-content rounded-t-none p-2 z-50 min-w-max">
            <{foreach from=$xoAdminMenuTop item=top}>
                <li>
                    <{if $top.action|default:'' neq ''}>
                        <a href="#" onclick="<{$top.action}>(); return false;"><span class="fa-solid <{$top.icon}>"></span> <{$top.label}></a>
                    <{else}>
                        <a href="<{$xoops_url}>/<{$top.path|escape}>"><span class="fa-solid <{$top.icon}>"></span> <{$top.label}></a>
                    <{/if}>
                </li>
            <{/foreach}>

            <{foreach from=$xoAdminMenuGroups item=group}>
                <li>
                    <details>
                        <summary><span class="fa-solid <{$group.icon}>"></span> <{$group.label}></summary>
                        <ul class="bg-primary text-primary-content p-2 z-50 min-w-max">
                            <{foreach from=$group.items item=item}>
                                <li><a href="<{$xoops_url}>/<{$item.path|escape}>"><span class="fa-solid <{$item.icon}>"></span> <{$item.label}></a></li>
                            <{/foreach}>
                        </ul>
                    </details>
                </li>
            <{/foreach}>
        </ul>
    </details>
</li>

<{include file="db:system_adminmenu_js.tpl"}>
