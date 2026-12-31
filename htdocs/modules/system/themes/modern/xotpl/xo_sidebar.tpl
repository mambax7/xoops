<{function name=m2icon icon='' letter=''}><{if $icon}><svg class="m2-icon" aria-hidden="true"><use href="#m2i-<{$icon}>"/></svg><{else}><span class="m2-letter" aria-hidden="true"><{$letter|escape}></span><{/if}><{/function}>
<aside class="m2-side" id="m2-side" aria-label="<{$smarty.const._MODERN_ADMINISTRATION|escape}>">
    <div class="m2-brand">
        <a class="m2-brand-name" href="<{$xoops_url}>/admin.php"><{$xoops_sitename|escape}><small><{$smarty.const.XOOPS_VERSION|escape}></small></a>
        <button type="button" class="m2-plain" data-m2-toggle="small" aria-label="<{$smarty.const._MODERN_SMALL_MENU|escape}>" title="<{$smarty.const._MODERN_SMALL_MENU|escape}>"><{m2icon icon='panel'}></button>
    </div>
    <button type="button" class="m2-find" data-m2-search title="<{$smarty.const._MODERN_FIND|escape}>"><{m2icon icon='search'}><span><{$smarty.const._MODERN_FIND}></span><kbd>Ctrl K</kbd></button>

    <nav class="m2-nav">
        <a class="m2-link" href="<{$xoops_url}>/admin.php"<{if $m2_home}> aria-current="page"<{/if}> title="<{$smarty.const._MODERN_START|escape}>"><{m2icon icon='home'}><span><{$smarty.const._MODERN_START}></span></a>

        <{* only this part scrolls: the start page stays in reach *}>
        <div class="m2-scroll">
        <section id="m2-pinned" hidden>
            <h2 class="m2-group-name"><{$smarty.const._MODERN_PINNED}></h2>
            <div></div>
        </section>

        <{* System first: it always has the same few entries *}>
        <details class="m2-group" data-m2-group="system"<{if $m2_open_system}> data-m2-current<{/if}> open>
            <summary><span><{$smarty.const._MODERN_SYSTEM}></span><small><{$m2_services|@count}></small><i class="m2-arrow"><{m2icon icon='chevron'}></i></summary>
            <{foreach item=entry from=$m2_services}>
                <a class="m2-link" href="<{$entry.link|escape}>"<{if $entry.active}> aria-current="page"<{/if}> title="<{$entry.title|escape}>"><{m2icon icon=$entry.icon}><span><{$entry.title|escape}></span></a>
            <{/foreach}>
        </details>

        <{if $m2_modules}>
        <details class="m2-group" data-m2-group="modules"<{if !$m2_open_system || $m2_home}> data-m2-current<{/if}> open>
            <summary><span><{$smarty.const._MODERN_MODULES}></span><small><{$m2_modules|@count}></small><i class="m2-arrow"><{m2icon icon='chevron'}></i></summary>
            <{foreach item=entry from=$m2_modules}>
                <div class="m2-row" data-m2-module="<{$entry.dirname|escape}>">
                    <a class="m2-link" href="<{$entry.link|escape}>"<{if $entry.active}> aria-current="page"<{/if}> title="<{$entry.name|escape}>"><{m2icon icon=$entry.icon letter=$entry.letter}><span><{$entry.name|escape}></span><{if $entry.waiting}><em class="m2-count"><span aria-hidden="true"><{if $entry.waiting > 99}>99+<{else}><{$entry.waiting}><{/if}></span><span class="m2-sr"><{$smarty.const._MODERN_COUNT_WAITING|sprintf:$entry.waiting|escape}></span></em><{/if}></a>
                    <button type="button" class="m2-pin" aria-pressed="false" aria-label="<{$smarty.const._MODERN_PIN|sprintf:$entry.name|escape}>" title="<{$smarty.const._MODERN_PIN|sprintf:$entry.name|escape}>"><{m2icon icon='pin'}></button>
                </div>
            <{/foreach}>
        </details>
        <{/if}>
        </div>
    </nav>
</aside>
<div class="m2-shade" data-m2-menu></div>
<script>
(() => { // keeps what was open, and shows the current entry
    const read = name => { try { return localStorage.getItem('m2.' + name); } catch { return null; } };
    for (const group of document.querySelectorAll('.m2-group')) {
        group.open = group.hasAttribute('data-m2-current') && !!group.querySelector('[aria-current]') || read('open.' + group.dataset.m2Group) !== '0';
    }
    let pinned = [];
    try { pinned = JSON.parse(read('pinned')) ?? []; } catch { /* starts empty */ }
    const place = document.querySelector('#m2-pinned');
    for (const row of document.querySelectorAll('[data-m2-module]')) {
        if (!pinned.includes(row.dataset.m2Module)) continue;
        row.querySelector('.m2-pin').setAttribute('aria-pressed', 'true');
        place.lastElementChild.append(row.cloneNode(true));
        place.hidden = false;
    }
    const nav = document.querySelector('.m2-scroll'), current = nav.querySelector('.m2-group [aria-current]');
    if (current) {
        const top = current.getBoundingClientRect().top - nav.getBoundingClientRect().top;
        if (top > nav.clientHeight - 60) nav.scrollTop = top - nav.clientHeight / 2;
    }
})();
</script>
