<{* ModuleTools default letter choice: used when the module registers no <dirname>_letterschoice.tpl.
   A letter with entries links to its list (title = number of entries); one without is plain text.
   An entry without a count ("All" when render() gets none) links whenever it has a URL. *}>
<div class="mtools-letterschoice">
    <{foreach item=letter from=$alphabet}>
        <{if $letter.url && ($letter.count === null || $letter.count > 0)}>
            <a class="btn btn-sm btn-outline-primary" href="<{$letter.url|escape:'html':'UTF-8':false}>"<{if $letter.count !== null}> title="<{$letter.count|escape}>"<{/if}>><{$letter.letter|escape:'html':'UTF-8':false}></a>
        <{else}>
            <span class="btn btn-sm btn-outline-secondary disabled"><{$letter.letter|escape:'html':'UTF-8':false}></span>
        <{/if}>
    <{/foreach}>
</div>
