<!DOCTYPE html>
<html lang="<{$xoops_langcode}>" dir="<{$xoops_text_direction|default:'ltr'|escape}>">
<head>
    <{include file="$theme_tpl/xo_metas.tpl"}>
</head>
<body id="<{$xoops_dirname|escape}>" class="<{$xoops_langcode}><{if $dark_mode}> dark-mode<{/if}>" data-m2-user="<{$m2_uid}>" data-m2-path="<{$smarty.const.XOOPS_COOKIE_PATH|default:'/'|escape}>">
<script>
(() => { // before the first paint, so that nothing jumps
    const read = name => { try { return localStorage.getItem('m2.' + name); } catch { return null; } };
    const body = document.body;
    body.dataset.m2Color = read('color') ?? '';
    body.classList.toggle('m2-small', read('small') === '1');
    for (const name of ['compact', 'large', 'calm']) body.classList.toggle('m2-' + name, read(name) === '1');
    body.dataset.m2Hide = read('hide') ?? '';
    if (read('mode') === 'system') body.classList.toggle('dark-mode', matchMedia('(prefers-color-scheme: dark)').matches);
})();
</script>
<{$m2_sprite}>
<a class="m2-skip" href="#m2-content"><{$smarty.const._MODERN_SKIP}></a>
<{include file="$theme_tpl/xo_sidebar.tpl"}>
<div class="m2-main">
    <{include file="$theme_tpl/xo_head.tpl"}>
    <main id="m2-content" class="content-wrapper<{if !empty($m2_module)}> m2-module<{/if}>" tabindex="-1">
        <{if $m2_home}><{include file="$theme_tpl/xo_start.tpl"}><{else}><{include file="$theme_tpl/xo_page.tpl"}><{/if}>
    </main>
    <footer class="m2-footer"><{$xoops_sitename|escape}> · <{$smarty.const.XOOPS_VERSION}></footer>
</div>
<{include file="$theme_tpl/xo_dialogs.tpl"}>
<div id="modern-page-end" hidden></div>
</body>
</html>
