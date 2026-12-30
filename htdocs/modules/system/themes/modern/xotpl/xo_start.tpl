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
    <ul id="m2-attention" data-security="<{$smarty.const._MODERN_KIND_SECURITY|escape}>" data-notes="<{$smarty.const._MODERN_SECURITY_NOTES|escape}>" data-off="<{$smarty.const._MODERN_SECURITY_OFF|escape}>">
        <{foreach item=entry from=$m2_attention}>
        <li<{if $entry.kind == 'review'}> class="m2-review"<{/if}>>
            <span class="m2-chip <{if $entry.kind == 'review'}>m2-amber<{else}>m2-blue<{/if}>"><{if $entry.kind == 'review'}><{$smarty.const._MODERN_KIND_REVIEW}><{else}><{$smarty.const._MODERN_KIND_UPDATE}><{/if}></span>
            <span><{$entry.text|escape}></span>
            <a<{if $entry.kind == 'review'}> class="m2-button"<{/if}> href="<{$entry.link|escape}>"><{$entry.action|escape}></a>
        </li>
        <{/foreach}>
    </ul>
    <p class="m2-muted" id="m2-done"><{$smarty.const._MODERN_ALL_DONE}></p>
</section>

<{if $m2_cards}>
<div class="m2-numbers" data-m2-part="numbers">
    <{foreach item=card from=$m2_cards}>
    <a class="m2-card m2-number" href="<{$card.link|escape}>">
        <span class="m2-number-title"><{m2icon icon=$card.icon}><{$card.title|escape}></span>
        <strong><{$card.total}></strong>
        <small><{$smarty.const._MODERN_NEW_IN_30_DAYS|sprintf:$card.recent|escape}></small>
        <span class="m2-bars" aria-hidden="true"><{foreach item=height from=$card.weeks}><i style="height:<{$height}>%"></i><{/foreach}></span>
    </a>
    <{/foreach}>
</div>
<{/if}>

<div class="m2-two">
    <section class="m2-card" data-m2-part="activity">
        <h2><{$smarty.const._MODERN_ACTIVITY}></h2>
        <{if $m2_activity}>
        <ul class="m2-activity">
            <{foreach item=entry from=$m2_activity}>
            <{* html is escaped in ModernActivity::sentence() *}>
            <li><{m2icon icon=$entry.icon}><p><{$entry.html}><small><{$entry.where|escape}> · <time datetime="<{$entry.time}>"><{$entry.date|escape}></time></small></p></li>
            <{/foreach}>
        </ul>
        <{else}>
        <p class="m2-muted"><{$smarty.const._MODERN_ACTIVITY_EMPTY}></p>
        <{/if}>
    </section>
    <div>
        <{if $m2_events}>
        <section class="m2-card" data-m2-part="events">
            <div class="m2-card-head"><h2><{$smarty.const._MODERN_UPCOMING}></h2><a href="<{$m2_events.all|escape}>"><{$smarty.const._MODERN_ALL_EVENTS}></a></div>
            <{if $m2_events.events}>
            <ul class="m2-events">
                <{foreach item=event from=$m2_events.events}>
                <li><time class="m2-date" datetime="<{$event.start}>"<{if $event.allday}> data-m2-allday="<{$smarty.const._MODERN_ALL_DAY|escape}>"<{/if}>><{$event.date|escape}></time><p><a href="<{$event.link|escape}>"><bdi><{$event.title|escape:'html':'UTF-8':false}></bdi></a><small></small></p></li>
                <{/foreach}>
            </ul>
            <{else}>
            <p class="m2-muted"><{$smarty.const._MODERN_NO_EVENTS}></p>
            <{/if}>
        </section>
        <{/if}>
        <{if $m2_popular}>
        <section class="m2-card" data-m2-part="popular">
            <h2><{$smarty.const._MODERN_POPULAR}></h2>
            <ul class="m2-recent">
                <{foreach item=entry from=$m2_popular}>
                <li><a href="<{$entry.link|escape}>"><bdi><{$entry.title|escape}></bdi></a><small><{$entry.where|escape}> · <{$entry.count}></small></li>
                <{/foreach}>
            </ul>
        </section>
        <{/if}>
        <section class="m2-card" data-m2-part="continue">
            <h2><{$smarty.const._MODERN_CONTINUE}></h2>
            <ul class="m2-recent" id="m2-recent"></ul>
            <p class="m2-muted" id="m2-recent-empty"><{$smarty.const._MODERN_CONTINUE_EMPTY}></p>
        </section>
    </div>
</div>

<{if $m2_modules}>
<h2 class="m2-heading" data-m2-part="modules"><{$smarty.const._MODERN_YOUR_MODULES}></h2>
<div class="m2-tiles" data-m2-part="modules">
    <{foreach item=entry from=$m2_modules}>
    <a class="m2-tile" href="<{$entry.link|escape}>"><{m2icon icon=$entry.icon letter=$entry.letter}><span><strong><{$entry.name|escape}></strong><{if isset($m2_counts[$entry.dirname])}><small><{$m2_counts[$entry.dirname]|escape}></small><{/if}></span></a>
    <{/foreach}>
</div>
<{/if}>

<div id="m2-messages"<{if $m2_framed}> data-m2-framed<{/if}>><{$xoops_contents|default:''}></div>

<{* One row of buttons, and below it the part that was chosen. With a known security problem the list of packages is open
    and stays visible, whatever is chosen in "Appearance". *}>
<{assign var='m2_unsafe' value=!empty($composerAdvisoriesAffected)}>
<div class="m2-card m2-folds"<{if !$m2_unsafe}> data-m2-part="system"<{/if}>>
    <div class="m2-folds-bar">
        <{if $m2_widgets}><button type="button" aria-expanded="false" aria-controls="m2-fold-modules" data-m2-part="system"><{$smarty.const._MODERN_MODULE_DETAILS}></button><{/if}>
        <button type="button" aria-expanded="false" aria-controls="m2-fold-system" data-m2-part="system"><{$smarty.const._MODERN_SYSTEM_INFORMATION}></button>
        <{if !empty($composerPackages)}><button type="button" aria-expanded="<{if $m2_unsafe}>true<{else}>false<{/if}>" aria-controls="m2-fold-composer"><{$smarty.const._MODERN_COMPOSER_PACKAGES}><{if $m2_unsafe}> <span class="m2-chip m2-red">&#9888; <{$composerAdvisoriesAffected}></span><{/if}></button><{/if}>
    </div>
    <{if $m2_widgets}>
    <div id="m2-fold-modules" data-m2-part="system" hidden>
    <div class="m2-widgets">
        <{foreach item=widget from=$m2_widgets}><{if is_array($widget)}>
        <section>
            <h3><{if !empty($widget.admin_url)}><a href="<{$widget.admin_url|escape}>"><{$widget.title|escape}></a><{else}><{$widget.title|escape}><{/if}></h3>
            <{if !empty($widget.stats)}><dl><{foreach key=name item=value from=$widget.stats}><div><dt><{$name|replace:'_':' '|capitalize|escape}></dt><dd><{$value|escape}></dd></div><{/foreach}></dl><{/if}>
            <{if !empty($widget.recent)}><ul><{foreach item=item from=$widget.recent}><li><{$item.title|truncate:50|escape}><{if !empty($item.status)}> <span class="m2-chip"><{$item.status|escape}></span><{/if}></li><{/foreach}></ul><{/if}>
        </section>
        <{/if}><{/foreach}>
    </div>
    </div>
    <{/if}>
    <div id="m2-fold-system" data-m2-part="system" hidden>
    <div class="m2-info">
        <{foreach item=part from=$m2_system}>
        <section>
            <h3><{m2icon icon=$part.icon}><{$part.title|escape}></h3>
            <dl class="m2-facts"><{foreach key=name item=value from=$part.facts}><div><dt><{$name|escape}></dt><dd><bdi><{$value|escape}></bdi></dd></div><{/foreach}></dl>
        </section>
        <{/foreach}>
    </div>
    <{if $m2_snapshot}><p class="m2-info-link"><a href="<{$xoops_url}>/modules/system/admin.php?fct=snapshot"><{$smarty.const._MODERN_OPEN_SNAPSHOT}></a></p><{/if}>
    </div>
    <{if !empty($composerPackages)}>
    <div id="m2-fold-composer"<{if !$m2_unsafe}> hidden<{/if}>>
    <{include file=$composerPackagesTemplate tableClass="outer" advisoriesUnavailable=$smarty.const._MODERN_COMPOSER_ADVISORIES_UNAVAILABLE advisoriesNone=$smarty.const._MODERN_COMPOSER_ADVISORIES_NONE}>
    </div>
    <{/if}>
</div>
<script>
(() => { // the warnings of the core become rows of the list
    const list = document.querySelector('#m2-attention'), box = document.querySelector('#m2-messages');
    const rows = [], notes = [], warnings = box.querySelector('#xo-security-notes');
    const addRow = content => {
        const row = document.createElement('li'), chip = document.createElement('span');
        chip.className = 'm2-chip m2-red';
        chip.textContent = list.dataset.security;
        row.append(chip, content);
        rows.push(row);
    };
    // XOOPS 2.7 prints the security notes without a frame of their own; on 2.8 a message outside the frame is not one of them
    const isNote = message => 'm2Framed' in box.dataset ? warnings?.contains(message) : true;
    for (const message of [...box.querySelectorAll('.errorMsg')].filter(m => !m.parentElement.closest('.errorMsg'))) {
        const text = document.createElement('span');
        text.append(...message.querySelectorAll(':scope > div > *, :scope > div')[0]?.childNodes ?? message.childNodes);
        if (isNote(message)) notes.push(text); else addRow(text);
        message.remove();
    }
    warnings?.remove();
    // Several security notes are one line. It is open as long as one of them is new to this browser.
    if (notes.length) {
        const key = 'm2.notes.' + document.body.dataset.m2User, now = notes.map(note => note.textContent.trim());
        let seen = [];
        try {
            const kept = JSON.parse(localStorage.getItem(key));
            if (Array.isArray(kept)) seen = kept;
            localStorage.setItem(key, JSON.stringify(now));
        } catch { /* stays open */ }
        if (notes.length === 1) {
            addRow(notes[0]);
        } else {
            const all = document.createElement('details'), summary = document.createElement('summary'), entries = document.createElement('div'), off = document.createElement('p');
            all.className = 'm2-notes';
            all.open = now.some(note => !seen.includes(note));
            summary.textContent = list.dataset.notes.replace('%d', notes.length);
            entries.append(...notes);
            off.className = 'm2-muted';
            off.textContent = list.dataset.off;
            all.append(summary, entries, ...[box.querySelector('#xo-security-link')].filter(Boolean), off);
            addRow(all);
        }
    }
    // What members wait for stays on top: a long list of notes must not hide it
    const reviews = list.querySelectorAll('.m2-review');
    if (reviews.length) reviews[reviews.length - 1].after(...rows); else list.prepend(...rows);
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
    // Dates in the words of the language of the page
    const lang = document.documentElement.lang || undefined, ago = new Intl.RelativeTimeFormat(lang, { numeric: 'auto' });
    for (const time of document.querySelectorAll('.m2-activity time')) {
        const minutes = Math.round((Date.now() - new Date(time.dateTime)) / 60000);
        time.title = new Date(time.dateTime).toLocaleString(lang);
        if (minutes < 60) time.textContent = ago.format(-Math.max(0, minutes), 'minute');
        else if (minutes < 1440) time.textContent = ago.format(-Math.floor(minutes / 60), 'hour');
        else if (minutes < 43200) time.textContent = ago.format(-Math.floor(minutes / 1440), 'day');
    }
    for (const time of document.querySelectorAll('.m2-date')) { // already in the time zone of the user
        const start = new Date(time.dateTime + ':00Z'), part = options => new Intl.DateTimeFormat(lang, { timeZone: 'UTC', ...options }).format(start);
        const month = document.createElement('span'), day = document.createElement('b');
        month.textContent = part({ month: 'short' });
        day.textContent = part({ day: 'numeric' });
        time.title = part({ dateStyle: 'full' });
        time.replaceChildren(month, day);
        time.nextElementSibling.querySelector('small').textContent = part({ weekday: 'long' }) + ', ' + (time.dataset.m2Allday ?? part({ timeStyle: 'short' }));
    }
})();
</script>
