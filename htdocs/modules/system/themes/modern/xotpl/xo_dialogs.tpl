<dialog id="m2-search" class="m2-dialog" aria-label="<{$smarty.const._MODERN_SEARCH|escape}>" data-endpoint="<{$m2_search|escape}>" data-pages="<{$smarty.const._MODERN_SEARCH_PAGES|escape}>" data-more="<{$smarty.const._MODERN_SEARCH_MORE|escape}>" data-none="<{$smarty.const._MODERN_SEARCH_NONE|escape}>">
    <input type="search" placeholder="<{$smarty.const._MODERN_SEARCH|escape}>" aria-label="<{$smarty.const._MODERN_SEARCH|escape}>" autocomplete="off" spellcheck="false">
    <div class="m2-results" aria-live="polite"></div>
    <p class="m2-muted"><{$smarty.const._MODERN_SEARCH_KEYS}></p>
</dialog>
<dialog id="m2-look" class="m2-dialog m2-look" aria-labelledby="m2-look-title">
    <form method="dialog"><h2 id="m2-look-title"><{$smarty.const._MODERN_LOOK_SETTINGS}></h2><button class="m2-plain" aria-label="<{$smarty.const._MODERN_CLOSE|escape}>"><svg class="m2-icon" aria-hidden="true"><use href="#m2i-close"/></svg></button></form>
    <fieldset>
        <legend><{$smarty.const._MODERN_MODE}></legend>
        <div class="m2-modes">
            <label><input type="radio" name="m2-mode" value="light"><svg class="m2-icon" aria-hidden="true"><use href="#m2i-sun"/></svg><{$smarty.const._MODERN_MODE_LIGHT}></label>
            <label><input type="radio" name="m2-mode" value="dark"><svg class="m2-icon" aria-hidden="true"><use href="#m2i-moon"/></svg><{$smarty.const._MODERN_MODE_DARK}></label>
            <label><input type="radio" name="m2-mode" value="system"><svg class="m2-icon" aria-hidden="true"><use href="#m2i-half"/></svg><{$smarty.const._MODERN_MODE_SYSTEM}></label>
        </div>
    </fieldset>
    <fieldset>
        <legend><{$smarty.const._MODERN_COLOR}></legend>
        <div class="m2-colors">
            <label><input type="radio" name="m2-color" value=""><i class="m2-dot"></i><{$smarty.const._MODERN_BLUE}></label>
            <label><input type="radio" name="m2-color" value="teal"><i class="m2-dot m2-dot-teal"></i><{$smarty.const._MODERN_TEAL}></label>
            <label><input type="radio" name="m2-color" value="violet"><i class="m2-dot m2-dot-violet"></i><{$smarty.const._MODERN_VIOLET}></label>
            <label><input type="radio" name="m2-color" value="green"><i class="m2-dot m2-dot-green"></i><{$smarty.const._MODERN_GREEN}></label>
            <label><input type="radio" name="m2-color" value="orange"><i class="m2-dot m2-dot-orange"></i><{$smarty.const._MODERN_ORANGE}></label>
            <label><input type="radio" name="m2-color" value="red"><i class="m2-dot m2-dot-red"></i><{$smarty.const._MODERN_RED}></label>
        </div>
    </fieldset>
    <fieldset>
        <legend><{$smarty.const._MODERN_DISPLAY}></legend>
        <label class="m2-switch"><span><{$smarty.const._MODERN_COLORFUL}><small><{$smarty.const._MODERN_COLORFUL_HINT}></small></span><input type="checkbox" name="m2-colorful"></label>
        <label class="m2-switch"><span><{$smarty.const._MODERN_COMPACT}></span><input type="checkbox" name="m2-compact"></label>
        <label class="m2-switch"><span><{$smarty.const._MODERN_LARGE}></span><input type="checkbox" name="m2-large"></label>
    </fieldset>
    <{if $m2_home}>
    <fieldset>
        <legend><{$smarty.const._MODERN_START_PARTS}></legend>
        <label class="m2-switch"><span><{$smarty.const._MODERN_NUMBERS}></span><input type="checkbox" name="m2-part" value="numbers"></label>
        <label class="m2-switch"><span><{$smarty.const._MODERN_ACTIVITY}></span><input type="checkbox" name="m2-part" value="activity"></label>
        <label class="m2-switch"><span><{$smarty.const._MODERN_UPCOMING}></span><input type="checkbox" name="m2-part" value="events"></label>
        <label class="m2-switch"><span><{$smarty.const._MODERN_POPULAR}></span><input type="checkbox" name="m2-part" value="popular"></label>
        <label class="m2-switch"><span><{$smarty.const._MODERN_CONTINUE}></span><input type="checkbox" name="m2-part" value="continue"></label>
        <label class="m2-switch"><span><{$smarty.const._MODERN_YOUR_MODULES}></span><input type="checkbox" name="m2-part" value="modules"></label>
        <label class="m2-switch"><span><{$smarty.const._MODERN_SYSTEM_INFORMATION}></span><input type="checkbox" name="m2-part" value="system"></label>
    </fieldset>
    <{/if}>
    <button type="button" class="m2-button m2-quiet" data-m2-reset><{$smarty.const._MODERN_RESET}></button>
</dialog>
<template id="m2-pref-tools">
    <input type="search" class="m2-filter" placeholder="<{$smarty.const._MODERN_FIND_SETTING|escape}>" aria-label="<{$smarty.const._MODERN_FIND_SETTING|escape}>">
</template>
<template id="m2-save-bar">
    <div class="m2-save" role="status"><span><{$smarty.const._MODERN_UNSAVED}></span><button type="reset" class="m2-button m2-quiet"><{$smarty.const._MODERN_UNDO}></button><button type="submit" class="m2-button"><{$smarty.const._MODERN_SAVE}></button></div>
</template>
<template id="m2-help-texts" data-find="<{$smarty.const._MODERN_HELP_FIND|escape}>" data-parts="<{$smarty.const._MODERN_HELP_PARTS|escape}>" data-open="<{$smarty.const._MODERN_HELP_OPEN|escape}>" data-open-page="<{$smarty.const._MODERN_HELP_OPEN_PAGE|escape}>" data-empty="<{$smarty.const._MODERN_HELP_EMPTY|escape}>" data-none="<{$smarty.const._MODERN_SEARCH_NONE|escape}>"></template>
