<{function name=m2icon icon='' letter=''}><{if $icon}><svg class="m2-icon" aria-hidden="true"><use href="#m2i-<{$icon}>"/></svg><{else}><span class="m2-letter" aria-hidden="true"><{$letter|escape}></span><{/if}><{/function}>
<header class="m2-top">
    <button type="button" class="m2-plain m2-only-small" data-m2-menu aria-controls="m2-side" aria-expanded="false" aria-label="<{$smarty.const._MODERN_MENU|escape}>"><{m2icon icon='menu'}></button>
    <nav class="m2-strip" aria-label="<{$smarty.const._MODERN_SYSTEM|escape}>">
        <{foreach item=entry from=$m2_services}>
            <a href="<{$entry.link|escape}>"<{if $entry.active}> aria-current="page"<{/if}> aria-label="<{$entry.title|escape}>" data-m2-tip="<{$entry.title|escape}>"><{m2icon icon=$entry.icon}><span><{$entry.title|escape}></span></a>
        <{/foreach}>
    </nav>
    <div class="m2-dots" role="group" aria-label="<{$smarty.const._MODERN_COLOR|escape}>">
        <button type="button" data-m2-set-color="" aria-pressed="false" aria-label="<{$smarty.const._MODERN_BLUE|escape}>" data-m2-tip="<{$smarty.const._MODERN_BLUE|escape}>"><i class="m2-dot"></i></button>
        <button type="button" data-m2-set-color="teal" aria-pressed="false" aria-label="<{$smarty.const._MODERN_TEAL|escape}>" data-m2-tip="<{$smarty.const._MODERN_TEAL|escape}>"><i class="m2-dot m2-dot-teal"></i></button>
        <button type="button" data-m2-set-color="violet" aria-pressed="false" aria-label="<{$smarty.const._MODERN_VIOLET|escape}>" data-m2-tip="<{$smarty.const._MODERN_VIOLET|escape}>"><i class="m2-dot m2-dot-violet"></i></button>
        <button type="button" data-m2-set-color="green" aria-pressed="false" aria-label="<{$smarty.const._MODERN_GREEN|escape}>" data-m2-tip="<{$smarty.const._MODERN_GREEN|escape}>"><i class="m2-dot m2-dot-green"></i></button>
        <button type="button" data-m2-set-color="orange" aria-pressed="false" aria-label="<{$smarty.const._MODERN_ORANGE|escape}>" data-m2-tip="<{$smarty.const._MODERN_ORANGE|escape}>"><i class="m2-dot m2-dot-orange"></i></button>
        <button type="button" data-m2-set-color="red" aria-pressed="false" aria-label="<{$smarty.const._MODERN_RED|escape}>" data-m2-tip="<{$smarty.const._MODERN_RED|escape}>"><i class="m2-dot m2-dot-red"></i></button>
    </div>
    <div class="m2-actions">
        <button type="button" class="m2-plain m2-only-small" data-m2-search aria-label="<{$smarty.const._MODERN_FIND|escape}>"><{m2icon icon='search'}></button>
        <a class="m2-plain" href="<{$xoops_url}>/" aria-label="<{$smarty.const._MODERN_VIEW_SITE|escape}>" data-m2-tip="<{$smarty.const._MODERN_VIEW_SITE|escape}>"><{m2icon icon='eye'}></a>
        <button type="button" class="m2-plain" data-m2-dark aria-pressed="<{if $dark_mode}>true<{else}>false<{/if}>" aria-label="<{$smarty.const._MODERN_DARK|escape}>" data-m2-tip="<{$smarty.const._MODERN_DARK|escape}>"><{m2icon icon='moon'}></button>
        <button type="button" class="m2-plain" data-m2-look aria-label="<{$smarty.const._MODERN_LOOK_SETTINGS|escape}>" data-m2-tip="<{$smarty.const._MODERN_LOOK_SETTINGS|escape}>"><{m2icon icon='palette'}></button>
        <a class="m2-plain" href="<{$xoops_url}>/user.php?op=logout" aria-label="<{$smarty.const._LOGOUT|escape}>" data-m2-tip="<{$smarty.const._LOGOUT|escape}>"><{m2icon icon='exit'}></a>
    </div>
</header>
<script>
(() => { // names beside the icons, as long as all of them have room
    const strip = document.querySelector('.m2-strip'), looks = [['m2-named'], ['m2-named', 'm2-tight']];
    const fit = () => {
        strip.classList.remove('m2-named', 'm2-tight');
        for (const look of looks) {
            strip.classList.add(...look);
            if (strip.scrollWidth <= strip.clientWidth) return;
        }
        strip.classList.remove('m2-named', 'm2-tight');
    };
    fit();
    new ResizeObserver(fit).observe(strip);
    document.fonts?.ready.then(fit);
})();
</script>
