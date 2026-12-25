<{if $translate_languages === null}><{include file="db:system_header.tpl"}><{/if}>
<{assign var=translateBase value="`$translate_script`translate=`$translate_locale.tag`"}>
<h4><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_TITLE|sprintf:$translate_locale.native_name|escape:'html'}></h4>
<{if $translate_languages !== null}>
<{if count($translate_languages) > 1}>
<ul id="language-translate-languages"><{foreach key=tag item=name from=$translate_languages}>
    <li><{if $tag == $translate_locale.tag}><strong aria-current="page"><{$name|escape:'html'}></strong><{else}><a href="translate.php?translate=<{$tag|escape:'url'}>"><{$name|escape:'html'}></a><{/if}></li>
<{/foreach}></ul>
<{/if}>
<p><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_TIPS}></p>
<{/if}>
<{if $translate_may_send}><p><a href="<{$translateBase|escape:'html'}>&amp;send=1"><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND}></a></p><{/if}>
<{if !$translate_show_texts}>
<table class="outer" id="language-progress" cellspacing="1" width="100%">
    <thead><tr>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_COMPONENT}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_PROGRESS}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_MISSING}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_OUTDATED}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_TOTAL}></th>
    </tr></thead>
    <tbody><{foreach item=row from=$translate_progress}>
        <tr class="<{cycle name='languageProgress' values='even,odd'}>">
            <td><a href="<{$translateBase|escape:'html'}>&amp;component=<{$row.dirname|escape:'url'}>"><{$row.name|escape:'html'}></a></td>
            <td><progress max="100" value="<{$row.percent}>" aria-label="<{$row.name|escape:'html'}>"><{$row.percent}>%</progress> <{$row.percent}>%</td>
            <td><{if $row.missing}><a href="<{$translateBase|escape:'html'}>&amp;component=<{$row.dirname|escape:'url'}>&amp;status=missing"><{$row.missing}></a><{else}>0<{/if}></td>
            <td><{if $row.outdated}><a href="<{$translateBase|escape:'html'}>&amp;component=<{$row.dirname|escape:'url'}>&amp;status=outdated"><{$row.outdated}></a><{else}>0<{/if}></td>
            <td><{$row.total}></td>
        </tr>
    <{/foreach}></tbody>
</table>
<{if $translate_languages === null}><p><a href="admin.php?fct=languages"><{$smarty.const._AM_SYSTEM_LANGUAGES}></a></p><{/if}>
<{else}>
<form method="get" action="<{if $translate_languages === null}>admin.php<{else}>translate.php<{/if}>" id="language-translate-filter">
    <{if $translate_languages === null}><input type="hidden" name="fct" value="languages"><{/if}>
    <input type="hidden" name="translate" value="<{$translate_locale.tag|escape:'html'}>">
    <label><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_COMPONENT}>
        <select name="component"><{foreach key=dirname item=name from=$translate_components}>
            <option value="<{$dirname|escape:'html'}>"<{if $dirname == $translate_component}> selected<{/if}>><{$name|escape:'html'}></option>
        <{/foreach}></select></label>
    <label><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_FILE}>
        <select name="file"><option value=""><{$smarty.const._ALL}></option><{foreach item=name from=$translate_texts.files}>
            <option value="<{$name|escape:'html'}>"<{if $name == $translate_file}> selected<{/if}>><{$name|escape:'html'}></option>
        <{/foreach}></select></label>
    <label><{$smarty.const._AM_SYSTEM_LANGUAGES_STATUS}>
        <select name="status"><option value=""><{$smarty.const._ALL}></option><{foreach key=value item=label from=$translate_status_labels}>
            <option value="<{$value}>"<{if $value == $translate_status}> selected<{/if}>><{$label|escape:'html'}></option>
        <{/foreach}></select></label>
    <label><{$smarty.const._SEARCH}> <input type="search" name="search" value="<{$translate_search|escape:'html'}>"></label>
    <button type="submit" class="formButton"><{$smarty.const._GO}></button>
    <a href="<{$translateBase|escape:'html'}>"><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_PROGRESS}></a>
</form>
<p role="status"><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_FOUND|sprintf:$translate_texts.total}></p>
<{if $translate_texts.rows}>
<table class="outer" id="language-translate" cellspacing="1" width="100%"
    data-url="<{$translate_script|escape:'html'}>"
    data-token="<{$translate_token|escape:'html'}>"
    data-locale="<{$translate_locale.tag|escape:'html'}>"
    data-dirname="<{$translate_component|escape:'html'}>"
    data-unsaved="<{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_UNSAVED|escape:'html'}>"
    data-saving="<{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_SAVING|escape:'html'}>"
    data-saved="<{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_SAVED|escape:'html'}>"
    data-failed="<{$smarty.const._AM_SYSTEM_LANGUAGES_OPERATION_FAILED|escape:'html'}>"
    <{foreach key=value item=label from=$translate_status_labels}>data-status-<{$value}>="<{$label|escape:'html'}>" <{/foreach}>>
    <thead><tr>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_ENGLISH}></th>
        <th><{$translate_locale.native_name|escape:'html'}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_STATUS}></th>
    </tr></thead>
    <tbody><{foreach item=row from=$translate_texts.rows}>
        <tr class="<{cycle name='languageTranslate' values='even,odd'}>" data-domain="<{$row.file|escape:'html'}>" data-key="<{$row.key|escape:'html'}>">
            <td><div class="language-text" lang="en" dir="ltr"><{$row.english|escape:'html'}></div><small><{$row.file|escape:'html'}> · <{$row.key|escape:'html'}></small></td>
            <td><{if $row.editable}>
                <textarea rows="2" lang="<{$translate_locale.tag|escape:'html'}>" dir="<{$translate_locale.direction|escape:'html'}>" aria-label="<{$row.english|escape:'html'}>"><{$row.replacement|default:$row.text|default:''|escape:'html'}></textarea>
                <button type="button" class="formButton" data-save disabled><{$smarty.const._AM_SYSTEM_LANGUAGES_SAVE}></button>
                <button type="button" class="formButton" data-reset<{if $row.replacement === null}> hidden<{/if}>><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_RESET}></button>
                <span data-message role="status" aria-live="polite"></span>
                <noscript><{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_JAVASCRIPT}></noscript>
            <{else}>
                <div class="language-text" lang="<{$translate_locale.tag|escape:'html'}>" dir="<{$translate_locale.direction|escape:'html'}>"><{$row.replacement|default:$row.text|default:'—'|escape:'html'}></div>
                <small><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_PACK_ONLY}></small>
            <{/if}></td>
            <td><span data-status="<{$row.status}>"><{$translate_status_labels[$row.status]|escape:'html'}></span></td>
        </tr>
    <{/foreach}></tbody>
</table>
<{if $translate_texts.pages > 1}>
<p><{if $translate_texts.page > 1}><a href="<{$translate_script|escape:'html'}><{$translate_query|escape:'html'}>&amp;page=<{$translate_texts.page-1}>"><{$smarty.const._PREVIOUS}></a> <{/if}>
    <{$translate_texts.page}> / <{$translate_texts.pages}>
    <{if $translate_texts.page < $translate_texts.pages}> <a href="<{$translate_script|escape:'html'}><{$translate_query|escape:'html'}>&amp;page=<{$translate_texts.page+1}>"><{$smarty.const._NEXT}></a><{/if}></p>
<{/if}>
<{/if}>
<{/if}>
