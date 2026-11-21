<!doctype html>
<html lang="<{$xoops_langcode|escape:'html'}>" dir="<{$xoops_text_direction|default:'ltr'|escape:'html'}>">
<head>
  <meta charset="<{$xoops_charset|escape:'html'}>">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="<{$xoops_meta_robots|escape:'html'}>">
  <meta name="description" content="<{$xoops_meta_description|escape:'html'}>">
  <meta name="keywords" content="<{$xoops_meta_keywords|escape:'html'}>">
  <meta name="author" content="<{$xoops_meta_author|escape:'html'}>">
  <title><{if !empty($xoops_pagetitle)}><{$xoops_pagetitle|escape}> — <{/if}><{$xoops_sitename|escape}></title>
  <link href="<{$xoops_url|escape:'html'}>/favicon.ico" rel="shortcut icon">
  <link rel="stylesheet" href="<{xoImgUrl 'style.css'}>">
  <{$xoops_module_header}>
</head>
<body id="<{$xoops_dirname|escape:'html'}>">
  <a class="site-skip" href="#site-main"><{if $xoops_dirname == 'umami'}><{$umami_labels.skip|escape}><{else}>Skip to content<{/if}></a>
  <{if $xoops_dirname != 'umami'}>
    <header class="site-header"><a class="site-brand" href="<{$xoops_url|escape:'html'}>/">Umami</a><span><{$xoops_slogan|escape}></span></header>
  <{/if}>
  <main id="site-main" class="<{if $xoops_dirname == 'umami'}>site-main--umami<{else}>site-main<{/if}>">
    <{if $xoops_dirname == 'umami'}>
      <section class="site-content"><{$xoops_contents}></section>
    <{else}>
      <{if $xoBlocks.page_topcenter}><section class="site-blocks site-blocks--top"><{foreach item=block from=$xoBlocks.page_topcenter}><article class="site-block"><h2><{$block.title|escape}></h2><{$block.content}></article><{/foreach}></section><{/if}>
      <div class="site-layout">
        <{if $xoBlocks.canvas_left}><aside class="site-sidebar"><{foreach item=block from=$xoBlocks.canvas_left}><section class="site-block"><h2><{$block.title|escape}></h2><{$block.content}></section><{/foreach}></aside><{/if}>
        <section class="site-content"><{$xoops_contents}></section>
        <{if $xoBlocks.canvas_right}><aside class="site-sidebar"><{foreach item=block from=$xoBlocks.canvas_right}><section class="site-block"><h2><{$block.title|escape}></h2><{$block.content}></section><{/foreach}></aside><{/if}>
      </div>
      <{if $xoBlocks.page_bottomcenter}><section class="site-blocks site-blocks--bottom"><{foreach item=block from=$xoBlocks.page_bottomcenter}><article class="site-block"><h2><{$block.title|escape}></h2><{$block.content}></article><{/foreach}></section><{/if}>
    <{/if}>
  </main>
  <{if $xoops_dirname != 'umami'}><footer class="site-footer"><span><{$xoops_footer}></span><a href="https://xoops.org">Powered by XOOPS</a></footer><{/if}>
</body>
</html>
