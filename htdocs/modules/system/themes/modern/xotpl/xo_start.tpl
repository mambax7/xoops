<{function name=m2icon icon='' letter=''}><{if $icon}><svg class="m2-icon" aria-hidden="true"><use href="#m2i-<{$icon}>"/></svg><{else}><span class="m2-letter" aria-hidden="true"><{$letter|escape}></span><{/if}><{/function}>
<header class="m2-pagehead">
    <h1 id="m2-hello" data-morning="<{$smarty.const._MODERN_MORNING|sprintf:$m2_user|escape}>" data-afternoon="<{$smarty.const._MODERN_AFTERNOON|sprintf:$m2_user|escape}>" data-evening="<{$smarty.const._MODERN_EVENING|sprintf:$m2_user|escape}>"><{$smarty.const._MODERN_WELCOME|sprintf:$m2_user|escape}></h1>
    <{if $m2_create}>
    <details class="m2-new">
        <summary class="m2-button"><{m2icon icon='plus'}><{$smarty.const._MODERN_NEW}></summary>
        <div class="m2-menu"><{foreach item=entry from=$m2_create}><a href="<{$entry.link|escape}>"><{$entry.title|escape}></a><{/foreach}></div>
    </details>
    <{/if}>
</header>

<section class="m2-card m2-attention">
    <h2><{$smarty.const._MODERN_ATTENTION}></h2>
    <ul id="m2-attention" data-security="<{$smarty.const._MODERN_KIND_SECURITY|escape}>">
        <{foreach item=entry from=$m2_attention}>
        <li>
            <span class="m2-chip <{if $entry.kind == 'review'}>m2-amber<{else}>m2-blue<{/if}>"><{if $entry.kind == 'review'}><{$smarty.const._MODERN_KIND_REVIEW}><{else}><{$smarty.const._MODERN_KIND_UPDATE}><{/if}></span>
            <span><{$entry.text|escape}></span>
            <a href="<{$entry.link|escape}>"><{$entry.action|escape}></a>
        </li>
        <{/foreach}>
    </ul>
    <p class="m2-muted" id="m2-done"><{$smarty.const._MODERN_ALL_DONE}></p>
</section>

<div class="m2-two">
    <section class="m2-card">
        <h2><{$smarty.const._MODERN_WEEKS}></h2>
        <p class="m2-muted"><{$smarty.const._MODERN_WEEKS_NOTE|sprintf:$m2_weeks.total}></p>
        <ol class="m2-chart">
            <{foreach item=week from=$m2_weeks.weeks}>
            <li tabindex="0" data-m2-tip="<{$smarty.const._MODERN_WEEK_OF|sprintf:$week.label:$week.count|escape}>" aria-label="<{$smarty.const._MODERN_WEEK_OF|sprintf:$week.label:$week.count|escape}>"><i style="height:<{$week.height}>%"></i><small><{$week.label|escape}></small></li>
            <{/foreach}>
        </ol>
    </section>
    <section class="m2-card">
        <h2><{$smarty.const._MODERN_CONTINUE}></h2>
        <ul class="m2-recent" id="m2-recent"></ul>
        <p class="m2-muted" id="m2-recent-empty"><{$smarty.const._MODERN_CONTINUE_EMPTY}></p>
    </section>
</div>

<{if $m2_modules}>
<h2 class="m2-heading"><{$smarty.const._MODERN_YOUR_MODULES}></h2>
<div class="m2-tiles">
    <{foreach item=entry from=$m2_modules}>
    <a class="m2-tile" href="<{$entry.link|escape}>"><{m2icon icon=$entry.icon letter=$entry.letter}><span><strong><{$entry.name|escape}></strong><{if isset($m2_counts[$entry.dirname])}><small><{$m2_counts[$entry.dirname]|escape}></small><{/if}></span></a>
    <{/foreach}>
</div>
<{/if}>

<div id="m2-messages"><{$xoops_contents|default:''}></div>

<{if $m2_widgets}>
<details class="m2-card m2-fold">
    <summary><{$smarty.const._MODERN_MODULE_DETAILS}></summary>
    <div class="m2-widgets">
        <{foreach item=widget from=$m2_widgets}><{if is_array($widget)}>
        <section>
            <h3><{if !empty($widget.admin_url)}><a href="<{$widget.admin_url|escape}>"><{$widget.title|escape}></a><{else}><{$widget.title|escape}><{/if}></h3>
            <{if !empty($widget.stats)}><dl><{foreach key=name item=value from=$widget.stats}><div><dt><{$name|replace:'_':' '|capitalize|escape}></dt><dd><{$value|escape}></dd></div><{/foreach}></dl><{/if}>
            <{if !empty($widget.recent)}><ul><{foreach item=item from=$widget.recent}><li><{$item.title|truncate:50|escape}><{if !empty($item.status)}> <span class="m2-chip"><{$item.status|escape}></span><{/if}></li><{/foreach}></ul><{/if}>
        </section>
        <{/if}><{/foreach}>
    </div>
</details>
<{/if}>

<details class="m2-card m2-fold">
    <summary><{$smarty.const._MODERN_SYSTEM_INFORMATION}></summary>
    <dl class="m2-facts"><{foreach key=name item=value from=$m2_system}><div><dt><{$name|escape}></dt><dd><{$value|escape}></dd></div><{/foreach}></dl>
</details>
<{if !empty($composerPackages)}>
<details class="m2-card m2-fold"<{if !empty($composerAdvisoriesAffected)}> open<{/if}>>
    <summary><{$smarty.const._MODERN_COMPOSER_PACKAGES}></summary>
    <{include file=$composerPackagesTemplate tableClass="outer" advisoriesUnavailable=$smarty.const._MODERN_COMPOSER_ADVISORIES_UNAVAILABLE advisoriesNone=$smarty.const._MODERN_COMPOSER_ADVISORIES_NONE}>
</details>
<{/if}>
<script>
(() => { // the warnings of the core become rows of the list
    const list = document.querySelector('#m2-attention'), box = document.querySelector('#m2-messages');
    for (const message of [...box.querySelectorAll('.errorMsg')].filter(m => !m.parentElement.closest('.errorMsg')).reverse()) {
        const row = document.createElement('li'), chip = document.createElement('span'), text = document.createElement('span');
        chip.className = 'm2-chip m2-red';
        chip.textContent = list.dataset.security;
        text.append(...message.querySelectorAll(':scope > div > *, :scope > div')[0]?.childNodes ?? message.childNodes);
        row.append(chip, text);
        list.prepend(row);
        message.remove();
    }
    document.querySelector('#m2-done').hidden = list.childElementCount > 0;
    const hour = new Date().getHours(), hello = document.querySelector('#m2-hello');
    hello.textContent = hour < 4 || hour >= 18 ? hello.dataset.evening : hour < 12 ? hello.dataset.morning : hello.dataset.afternoon;
    let recent = [];
    try { recent = JSON.parse(localStorage.getItem('m2.recent.' + document.body.dataset.m2User)) ?? []; } catch { /* starts empty */ }
    const place = document.querySelector('#m2-recent');
    for (const page of recent.slice(0, 6)) {
        const url = new URL(page.url, location.href);
        if (url.origin !== location.origin) continue;
        const row = document.createElement('li'), link = document.createElement('a'), where = document.createElement('small');
        link.href = url.href;
        link.textContent = page.title;
        where.textContent = page.where;
        row.append(link, where);
        place.append(row);
    }
    document.querySelector('#m2-recent-empty').hidden = place.childElementCount > 0;
})();
</script>
