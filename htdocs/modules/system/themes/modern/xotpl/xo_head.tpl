<{function name=m2icon icon='' letter=''}><{if $icon}><svg class="m2-icon" aria-hidden="true"><use href="#m2i-<{$icon}>"/></svg><{else}><span class="m2-letter" aria-hidden="true"><{$letter|escape}></span><{/if}><{/function}>
<header class="m2-top">
    <button type="button" class="m2-plain m2-only-small" data-m2-menu aria-controls="m2-side" aria-expanded="false" aria-label="<{$smarty.const._MODERN_MENU}>"><{m2icon icon='menu'}></button>
    <nav class="m2-strip" aria-label="<{$smarty.const._MODERN_SYSTEM}>">
        <{foreach item=entry from=$m2_services}>
            <a href="<{$entry.link|escape}>"<{if $entry.active}> aria-current="page"<{/if}> aria-label="<{$entry.title|escape}>" data-m2-tip="<{$entry.title|escape}>"><{m2icon icon=$entry.icon}></a>
        <{/foreach}>
    </nav>
    <div class="m2-actions">
        <button type="button" class="m2-plain m2-only-small" data-m2-search aria-label="<{$smarty.const._MODERN_FIND}>"><{m2icon icon='search'}></button>
        <a class="m2-plain" href="<{$xoops_url}>/" aria-label="<{$smarty.const._MODERN_VIEW_SITE}>" data-m2-tip="<{$smarty.const._MODERN_VIEW_SITE}>"><{m2icon icon='eye'}></a>
        <button type="button" class="m2-plain" data-m2-dark aria-pressed="<{if $dark_mode}>true<{else}>false<{/if}>" aria-label="<{$smarty.const._MODERN_DARK}>" data-m2-tip="<{$smarty.const._MODERN_DARK}>"><{m2icon icon='moon'}></button>
        <button type="button" class="m2-plain" data-m2-look aria-label="<{$smarty.const._MODERN_LOOK_SETTINGS}>" data-m2-tip="<{$smarty.const._MODERN_LOOK_SETTINGS}>"><{m2icon icon='palette'}></button>
        <a class="m2-plain" href="<{$xoops_url}>/user.php?op=logout" aria-label="<{$smarty.const._LOGOUT}>" data-m2-tip="<{$smarty.const._LOGOUT}>"><{m2icon icon='exit'}></a>
    </div>
</header>
