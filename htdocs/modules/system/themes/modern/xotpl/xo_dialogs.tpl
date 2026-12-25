<dialog id="m2-search" class="m2-dialog" aria-label="<{$smarty.const._MODERN_SEARCH|escape}>" data-endpoint="<{$m2_search|escape}>" data-pages="<{$smarty.const._MODERN_SEARCH_PAGES|escape}>" data-more="<{$smarty.const._MODERN_SEARCH_MORE|escape}>" data-none="<{$smarty.const._MODERN_SEARCH_NONE|escape}>">
    <input type="search" placeholder="<{$smarty.const._MODERN_SEARCH|escape}>" aria-label="<{$smarty.const._MODERN_SEARCH|escape}>" autocomplete="off" spellcheck="false">
    <div class="m2-results" aria-live="polite"></div>
    <p class="m2-muted"><{$smarty.const._MODERN_SEARCH_KEYS}></p>
</dialog>
<dialog id="m2-look" class="m2-dialog m2-look" aria-labelledby="m2-look-title">
    <h2 id="m2-look-title"><{$smarty.const._MODERN_LOOK_SETTINGS}></h2>
    <fieldset>
        <legend><{$smarty.const._MODERN_COLOR}></legend>
        <label><input type="radio" name="m2-color" value=""><i class="m2-dot"></i><{$smarty.const._MODERN_BLUE}></label>
        <label><input type="radio" name="m2-color" value="teal"><i class="m2-dot m2-dot-teal"></i><{$smarty.const._MODERN_TEAL}></label>
        <label><input type="radio" name="m2-color" value="violet"><i class="m2-dot m2-dot-violet"></i><{$smarty.const._MODERN_VIOLET}></label>
        <label><input type="radio" name="m2-color" value="red"><i class="m2-dot m2-dot-red"></i><{$smarty.const._MODERN_RED}></label>
    </fieldset>
    <label><input type="checkbox" name="m2-compact"><{$smarty.const._MODERN_COMPACT}></label>
    <form method="dialog"><button class="m2-button"><{$smarty.const._MODERN_CLOSE}></button></form>
</dialog>
<template id="m2-pref-tools">
    <input type="search" class="m2-filter" placeholder="<{$smarty.const._MODERN_FIND_SETTING|escape}>" aria-label="<{$smarty.const._MODERN_FIND_SETTING|escape}>">
</template>
<template id="m2-save-bar">
    <div class="m2-save" role="status"><span><{$smarty.const._MODERN_UNSAVED}></span><button type="reset" class="m2-button m2-quiet"><{$smarty.const._MODERN_UNDO}></button><button type="submit" class="m2-button"><{$smarty.const._MODERN_SAVE}></button></div>
</template>
<template id="m2-help-texts" data-find="<{$smarty.const._MODERN_HELP_FIND|escape}>" data-parts="<{$smarty.const._MODERN_HELP_PARTS|escape}>" data-open="<{$smarty.const._MODERN_HELP_OPEN|escape}>" data-open-page="<{$smarty.const._MODERN_HELP_OPEN_PAGE|escape}>" data-empty="<{$smarty.const._MODERN_HELP_EMPTY|escape}>" data-none="<{$smarty.const._MODERN_SEARCH_NONE|escape}>"></template>
