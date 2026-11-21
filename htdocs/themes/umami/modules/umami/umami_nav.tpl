<{* Umami theme override of modules/umami/templates/umami_nav.tpl.
   Under this theme the module header also carries the site navigation (Home, Account,
   Administration), because the theme itself prints no site chrome. The site-menu part
   mirrors themes/xbootstrap5/tpl/nav-menu.tpl; dropdowns are native <details>.
   The masthead below the utility row is unchanged from the module template. *}>
<{function name=umamiSiteSubMenu}>
  <{foreach from=$menuItems item=subItem}>
    <li>
      <{if $subItem.children}>
        <details class="umami-sitenav__sub">
          <summary><{$subItem.prefix|default:''}> <{$subItem.title|escape}></summary>
          <ul><{call name=umamiSiteSubMenu menuItems=$subItem.children}></ul>
        </details>
      <{else}>
        <a href="<{if $subItem.url|default:'' neq ''}><{$subItem.url|escape}><{else}>#<{/if}>" target="<{$subItem.target|default:'_self'}>"<{if $subItem.target|default:'' == '_blank'}> rel="noopener noreferrer"<{/if}>><{$subItem.prefix|default:''}> <{$subItem.title|escape}></a>
      <{/if}>
    </li>
  <{/foreach}>
<{/function}>
<header class="umami-header">
  <div class="umami-header__utility">
    <nav class="umami-sitenav" aria-label="<{$xoops_sitename|escape:'html'}>">
      <ul class="umami-sitenav__list">
        <{if isset($xoMenuCategories) && $xoMenuCategories}>
          <{assign var='umamiAdminUrl' value=$xoops_url|cat:'/admin.php'}>
          <{foreach from=$xoMenuCategories item=cat}>
            <{* The Administration category is folded into the admin dropdown below *}>
            <{if ($xoops_isadmin|default:false) && ($cat.category_url|default:'') == $umamiAdminUrl}><{continue}><{/if}>
            <li>
              <{if $cat.items}>
                <details class="umami-sitenav__drop">
                  <summary><{$cat.category_prefix|default:''}> <{$cat.category_title|escape}></summary>
                  <ul>
                    <{if $cat.category_url|default:'#' neq '#' && $cat.category_url|default:'' neq ''}>
                      <li><a href="<{$cat.category_url|escape}>"><{$cat.category_title|escape}></a></li>
                    <{/if}>
                    <{call name=umamiSiteSubMenu menuItems=$cat.items}>
                  </ul>
                </details>
              <{else}>
                <a href="<{if $cat.category_url|default:'' neq ''}><{$cat.category_url|escape}><{else}>#<{/if}>" target="<{$cat.category_target|default:'_self'}>"<{if $cat.category_target|default:'' == '_blank'}> rel="noopener noreferrer"<{/if}>><{$cat.category_prefix|default:''}> <{$cat.category_title|escape}></a>
              <{/if}>
            </li>
          <{/foreach}>
        <{else}>
          <{* Fallback when the menu system is disabled *}>
          <li><a href="<{$xoops_url}>/"><span class="fa fa-home"></span> <{$smarty.const._YOURHOME|default:'Home'}></a></li>
          <li>
            <details class="umami-sitenav__drop">
              <summary><span class="fa fa-user"></span> <{$umami_labels.account|escape}></summary>
              <ul>
                <{if $xoops_isuser|default:false}>
                  <li><a href="<{$xoops_url}>/user.php"><{$umami_labels.account|escape}></a></li>
                  <li><a href="<{$xoops_url}>/user.php?op=logout"><{$smarty.const._LOGOUT}></a></li>
                <{else}>
                  <li><a href="<{$xoops_url}>/user.php"><{$smarty.const._LOGIN}></a></li>
                  <li><a href="<{$xoops_url}>/register.php"><{$smarty.const._REGISTER}></a></li>
                <{/if}>
              </ul>
            </details>
          </li>
        <{/if}>
        <{if $xoops_isadmin|default:false}>
          <{include file="db:system_adminmenu.tpl"}>
        <{/if}>
      </ul>
    </nav>
    <form class="umami-header__search" action="<{$umami_url|escape:'html'}>/search.php" method="get" role="search">
      <input type="hidden" name="locale" value="<{$umami_locale|escape:'html'}>">
      <label class="umami-sr-only" for="umami-search"><{$umami_labels.search|escape}></label>
      <span aria-hidden="true" class="umami-header__search-icon"></span>
      <input id="umami-search" type="search" name="q" placeholder="<{$umami_labels.search_placeholder|escape:'html'}>">
      <button type="submit"><{$umami_labels.search|escape}></button>
    </form>
    <div class="umami-header__languages" aria-label="<{$umami_labels.language|escape:'html'}>">
      <{foreach item=language from=$umami_languages}>
        <a href="<{$language.url|escape:'html'}>" lang="<{$language.locale|escape:'html'}>" hreflang="<{$language.locale|escape:'html'}>"<{if $language.active}> aria-current="page"<{/if}>><{$language.label|escape}></a>
      <{/foreach}>
    </div>
  </div>
  <div class="umami-header__masthead">
    <a class="umami-logo" href="<{$umami_url|escape:'html'}>/?locale=<{$umami_locale|escape:'url'}>" aria-label="<{$umami_labels.magazine|escape:'html'}>">
      <img src="<{$umami_url|escape:'html'}>/assets/images/logo.svg" width="220" height="92" alt="<{$umami_labels.magazine|escape:'html'}>">
    </a>
    <button class="umami-nav__toggle" type="button" aria-expanded="false" aria-controls="umami-navigation"><span class="umami-sr-only"><{$umami_labels.menu|escape}></span><span aria-hidden="true">☰</span></button>
    <nav class="umami-primary-nav" id="umami-navigation" aria-label="<{$umami_labels.menu|escape:'html'}>">
      <a href="<{$umami_url|escape:'html'}>/?locale=<{$umami_locale|escape:'url'}>"><{$umami_labels.home|escape}></a>
      <a href="<{$umami_url|escape:'html'}>/articles.php?locale=<{$umami_locale|escape:'url'}>"><{$umami_labels.articles|escape}></a>
      <a href="<{$umami_url|escape:'html'}>/recipes.php?locale=<{$umami_locale|escape:'url'}>"><{$umami_labels.recipes|escape}></a>
    </nav>
  </div>
</header>
<script>
  // One dropdown open at a time; a click outside closes them.
  document.addEventListener('click', function (e) {
    document.querySelectorAll('.umami-sitenav details[open]').forEach(function (d) {
      if (!d.contains(e.target)) { d.removeAttribute('open'); }
    });
  });
</script>
