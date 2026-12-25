<{* Head of a module. A module with the workspace of ModuleTools brings its own tabs. *}>
<{* Every module: first the line of links right under the toolbar, then the name and the version, then the tabs. *}>
<{capture assign="m2_head"}>
<{if !empty($m2_module)}>
<header class="m2-pagehead">
    <h1><{$m2_module.name|escape}></h1>
    <{if $m2_module.version}><span class="m2-muted"><{$smarty.const._MODERN_MODULE_VERSION|sprintf:$m2_module.version|escape}></span><{/if}>
    <{if $m2_module.release}><a class="m2-chip m2-blue" href="<{$m2_module.release.url|escape}>"><{$smarty.const._MODERN_NEW_RELEASE|sprintf:$m2_module.name:$m2_module.release.tag|escape}></a><{/if}>
</header>
<{if $m2_module.links && !(($xoops_contents|default:'')|m2_has_menu)}>
<nav class="m2-links" aria-label="<{$m2_module.name|escape}>">
    <{foreach item=entry from=$m2_module.links}><a href="<{$entry.link|escape}>"<{if $entry.active}> aria-current="page"<{/if}>><{$entry.title|escape}></a><{/foreach}>
</nav>
<{/if}>
<{/if}>
<{/capture}>
<{$m2_page = $m2_head|m2_under_links:($xo_system_menu|default:''):($xoops_contents|default:'')}>
<{if $m2_page.menu}><div id="xo-nav-options"><{$m2_page.menu}></div><{/if}>

<{if $m2_sections}>
<div class="m2-prefs">
    <nav class="m2-sections" aria-label="<{$smarty.const._MODERN_SECTIONS|escape}>">
        <{foreach item=section from=$m2_sections}><a href="<{$section.link|escape}>"<{if $section.active}> aria-current="page"<{/if}>><{$section.title|escape}></a><{/foreach}>
    </nav>
    <div class="m2-prefs-body"><{$m2_page.contents}></div>
</div>
<{else}>
<{$m2_page.contents}>
<{/if}>
