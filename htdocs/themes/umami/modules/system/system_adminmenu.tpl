<{* Administration menu — Umami theme override of db:system_adminmenu.tpl.
   Plain <details> markup (the theme has no Bootstrap). The item list comes from the
   shared data file; add entries there, never here. *}>
<{include file="db:system_adminmenu_data.tpl"}>

<li>
  <details class="umami-sitenav__drop">
    <summary><span class="fa-solid fa-screwdriver-wrench"></span> <{$smarty.const.MENUS_ADMIN|default:'Administration'}></summary>
    <ul>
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
          <details class="umami-sitenav__sub">
            <summary><span class="fa-solid <{$group.icon}>"></span> <{$group.label}></summary>
            <ul>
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
