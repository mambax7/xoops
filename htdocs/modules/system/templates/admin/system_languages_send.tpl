<{if $translate_languages === null}><{include file="db:system_header.tpl"}><{/if}>
<{assign var=translateBase value="`$translate_script`translate=`$translate_locale.tag`"}>
<h4><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_TITLE|sprintf:$translate_locale.native_name|escape:'html'}></h4>
<p><a href="<{$translateBase|escape:'html'}>"><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_PROGRESS}></a></p>
<{if !$send_corrections}>
<p><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_NONE|escape:'html'}></p>
<{else}>
<p><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_HELP|escape:'html'}></p>
<noscript><p><{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_JAVASCRIPT}></p></noscript>
<form id="language-send"
    data-language="<{$translate_locale.folder|escape:'html'}>"
    data-tag="<{$translate_locale.tag|escape:'html'}>"
    data-version="<{$send_version|escape:'html'}>"
    data-repository="<{$send_repository|escape:'html'}>"
    data-email="translation@xoops.org"
    data-count="<{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_COUNT|escape:'html'}>"
    data-limit="<{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_LIMIT|escape:'html'}>"
    data-paste="<{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_PASTE|escape:'html'}>"
    data-copy-failed="<{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_COPY_FAILED|escape:'html'}>"
    data-attach="<{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_ATTACH|escape:'html'}>"
    data-opened="<{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_OPENED|escape:'html'}>"
    data-downloaded="<{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_DOWNLOADED|escape:'html'}>">
<table class="outer" cellspacing="1" width="100%">
    <thead><tr>
        <th><input type="checkbox" id="language-send-all" aria-label="<{$smarty.const._ALL|escape:'html'}>"></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE_ENGLISH}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_BEFORE}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_NOW}></th>
    </tr></thead>
    <tbody><{foreach item=row from=$send_corrections}>
        <tr class="<{cycle name='languageSend' values='even,odd'}>">
            <td><input type="checkbox" name="correction" aria-label="<{$row.text|escape:'html'}>"
                data-module="<{$row.module|escape:'html'}>" data-module-version="<{$row.version|escape:'html'}>"
                data-file="<{$row.file|escape:'html'}>" data-key="<{$row.key|escape:'html'}>"
                data-english="<{$row.english|escape:'html'}>"<{if $row.before !== null}> data-before="<{$row.before|escape:'html'}>"<{/if}> data-text="<{$row.text|escape:'html'}>"></td>
            <td><div class="language-text" lang="en" dir="ltr"><{$row.english|escape:'html'}></div><small><{$row.name|escape:'html'}> · <{$row.file|escape:'html'}> · <{$row.key|escape:'html'}></small></td>
            <td><div class="language-text" lang="<{$translate_locale.tag|escape:'html'}>" dir="<{$translate_locale.direction|escape:'html'}>"><{$row.before|default:'—'|escape:'html'}></div></td>
            <td><div class="language-text" lang="<{$translate_locale.tag|escape:'html'}>" dir="<{$translate_locale.direction|escape:'html'}>"><{$row.text|escape:'html'}></div></td>
        </tr>
    <{/foreach}></tbody>
</table>
<p><label><input type="checkbox" name="machine"> <{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_MACHINE|escape:'html'}></label></p>
<p><label><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_NAME|escape:'html'}> <input type="text" name="contributor" maxlength="60" autocomplete="off"></label>
    <br><small><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_NAME_HELP|escape:'html'}></small></p>
<details>
    <summary><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_PREVIEW|escape:'html'}></summary>
    <textarea name="preview" rows="14" readonly dir="ltr" aria-label="<{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_PREVIEW|escape:'html'}>"></textarea>
</details>
<p>
    <{if $send_repository}><button type="button" class="formButton" data-send="github"><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_GITHUB|escape:'html'}></button><{/if}>
    <button type="button" class="formButton" data-send="email"><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_EMAIL|escape:'html'}></button>
    <button type="button" class="formButton" data-send="download"><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_DOWNLOAD|escape:'html'}></button>
    <span data-count-text></span>
</p>
<p data-message role="status" aria-live="polite"></p>
</form>
<{/if}>
