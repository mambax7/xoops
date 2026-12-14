<{* ModuleTools default breadcrumb: used when the module registers no <dirname>_common_breadcrumb.tpl.
   Titles and links arrive as the module passed them (often already escaped by getVar()); escaping
   without double encoding keeps both cases readable. *}>
<nav class="mtools-breadcrumb" aria-label="breadcrumb">
    <ol class="breadcrumb">
        <{foreach item=bread from=$breadcrumb name=bcloop}>
            <{if $smarty.foreach.bcloop.last || !$bread.link}>
                <li class="breadcrumb-item active"<{if $smarty.foreach.bcloop.last}> aria-current="page"<{/if}>><{$bread.title|escape:'html':'UTF-8':false}></li>
            <{else}>
                <li class="breadcrumb-item"><a href="<{$bread.link|escape:'html':'UTF-8':false}>"><{$bread.title|escape:'html':'UTF-8':false}></a></li>
            <{/if}>
        <{/foreach}>
    </ol>
</nav>
