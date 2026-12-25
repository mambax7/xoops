<meta charset="<{$xoops_charset|default:'utf-8'}>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><{if $m2_title}><{$m2_title|escape}> · <{/if}><{$xoops_sitename|escape}></title>
<link rel="icon" href="<{$xoops_url}>/favicon.ico">
<{* The browser shows the page when all of it is here: no empty page between two pages *}>
<link rel="expect" href="#modern-page-end" blocking="render">
<script>
addEventListener('pagereveal', event => { // the old page is still shown; end that as soon as the new one is ready
    const change = event.viewTransition;
    if (!change) { return; }
    change.ready.catch(() => {});
    const parsed = performance.getEntriesByType('navigation')[0]?.domContentLoadedEventStart > 0;
    const ready = parsed ? Promise.resolve() : new Promise(done => addEventListener('DOMContentLoaded', done, {once: true}));
    ready.then(() => document.fonts.ready).then(() => requestAnimationFrame(() => requestAnimationFrame(() => change.skipTransition())));
});
</script>
<{$xoops_module_header}>
