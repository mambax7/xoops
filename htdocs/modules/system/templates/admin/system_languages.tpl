<{include file="db:system_header.tpl"}>
<link rel="stylesheet" href="<{$smarty.const.XOOPS_URL|escape:'html'}>/include/language-select.css">
<script src="<{$smarty.const.XOOPS_URL|escape:'html'}>/include/language-select.js" defer></script>

<{if $languages_bulk_error|default:''}><p class="errorMsg" role="alert"><{$languages_bulk_error|escape:'html'}></p><{/if}>
<{if $languages_bulk_results|default:[]}>
    <section aria-label="<{$smarty.const._AM_SYSTEM_LANGUAGES_BULK_RESULTS|escape:'html'}>" role="status">
        <h4><{$smarty.const._AM_SYSTEM_LANGUAGES_BULK_RESULTS}></h4>
        <ul><{foreach item=result from=$languages_bulk_results}>
            <li><strong><{$result.native_name|escape:'html'}> (<{$result.folder|escape:'html'}>)</strong>:
                <{$languages_bulk_labels[$result.reason]|escape:'html'}>
                <{if $result.detail}> <{$result.detail|escape:'html'}><{/if}>
            </li>
        <{/foreach}></ul>
    </section>
<{/if}>
<{if $languages_bulk_delete_preview|default:[]}>
    <section aria-labelledby="language-delete-heading">
        <h4 id="language-delete-heading"><{$smarty.const._AM_SYSTEM_LANGUAGES_BULK_DELETE_CONFIRM}></h4>
        <p><{$smarty.const._AM_SYSTEM_LANGUAGES_DELETE_TIPS}></p>
        <form method="post" action="admin.php?fct=languages" id="installed-language-delete-confirm">
            <{$languages_token}><input type="hidden" name="op" value="languages_delete">
            <input type="hidden" name="confirm" value="1">
            <{assign var=hasDeletableLanguage value=false}>
            <ul><{foreach item=locale from=$languages_bulk_delete_preview}>
                <li><{$locale.native_name|escape:'html'}> (<{$locale.folder|escape:'html'}>)
                    <{if $locale.is_protected}> — <{$smarty.const._AM_SYSTEM_LANGUAGES_BULK_PROTECTED}>
                    <{elseif $locale.has_conflict}> — <{$smarty.const._AM_SYSTEM_LANGUAGES_LOCALE_CONFLICT}>
                    <{else}>
                        <{assign var=hasDeletableLanguage value=true}>
                        <input type="hidden" name="folders[]" value="<{$locale.folder|escape:'html'}>">
                    <{/if}>
                </li>
            <{/foreach}></ul>
            <{if $hasDeletableLanguage}><button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_BULK_DELETE}></button><{/if}>
            <a href="admin.php?fct=languages"><{$smarty.const._AM_SYSTEM_LANGUAGES_CANCEL}></a>
        </form>
    </section>
<{/if}>

<ul id="language-checklist"><{foreach item=check from=$languages_checklist|default:[]}>
    <li><span aria-hidden="true"><{if $check.ok}>✓<{else}>○<{/if}></span> <{$check.label|escape:'html'}>: <{if $check.ok}><{$smarty.const._YES}><{else}><strong><{$smarty.const._NO}></strong><{/if}></li>
<{/foreach}></ul>

<h4><{$smarty.const._AM_SYSTEM_LANGUAGES_INSTALLED_TITLE}></h4>
<{* The same list for every row: built once, the row marks its own flag. *}>
<{capture name=flagOptions}>
    <option value=""><{$smarty.const._AM_SYSTEM_LANGUAGES_FLAG_NONE|escape:'html'}></option>
    <{foreach key=flagFile item=flagName from=$languages_flags|default:[]}>
        <option value="<{$flagFile|escape:'html'}>"><{$flagName|escape:'html'}></option>
    <{/foreach}>
<{/capture}>
<table id="installed-languages" class="outer" cellspacing="1" width="100%">
    <thead><tr>
        <th><label><input type="checkbox" form="installed-language-actions" onchange="xoopsCheckGroup(this.form, this, 'folders[]');"> <{$smarty.const._ALL}></label></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_SELECT}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_FLAG}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_LOCALE}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_DIRECTION}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_ENABLED_LABEL}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_DEFAULT}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_ACTION}></th>
    </tr></thead>
    <tbody><{foreach item=locale from=$languages_installed_locales|default:[]}>
        <tr class="<{cycle name='installedLanguages' values='even,odd'}>">
            <td><{if !$locale.is_default}><input type="checkbox" name="folders[]" form="installed-language-actions"
                value="<{$locale.folder|escape:'html'}>" aria-label="<{$locale.native_name|escape:'html'}> (<{$locale.folder|escape:'html'}>)"><{/if}></td>
            <td><{$locale.native_name|escape:'html'}> (<{$locale.folder|escape:'html'}>)</td>
            <td>
                <img<{if $locale.flag_url|default:''}> src="<{$locale.flag_url|escape:'html'}>"<{else}> hidden<{/if}> alt="" width="24">
                <{if !($locale.has_conflict|default:false)}>
                    <form method="post" action="admin.php?fct=languages" style="display:inline">
                        <{$languages_token}><input type="hidden" name="op" value="locale_flag">
                        <input type="hidden" name="tag" value="<{$locale.tag|escape:'html'}>">
                        <input type="hidden" name="folder" value="<{$locale.folder|escape:'html'}>">
                        <{assign var=rowFlag value=$locale.flag_stored|default:''|escape:'html'}>
                        <select name="flag_image" data-flags="<{$smarty.const.XOOPS_URL|escape:'html'}>/images/flags/" data-automatic="<{$locale.flag_auto_url|default:''|escape:'html'}>"
                               onchange="var i=this.closest('td').querySelector('img'),u=this.value?this.dataset.flags+encodeURIComponent(this.value):this.dataset.automatic;i.hidden=!u;if(u)i.src=u;"
                               aria-label="<{$smarty.const._AM_SYSTEM_LANGUAGES_FLAG|escape:'html'}>: <{$locale.native_name|escape:'html'}>"
                               title="<{$smarty.const._AM_SYSTEM_LANGUAGES_FLAG_HELP|escape:'html'}>">
                            <{$smarty.capture.flagOptions|replace:"value=\"`$rowFlag`\"":"value=\"`$rowFlag`\" selected" nofilter}>
                        </select>
                        <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_SAVE}></button>
                    </form>
                <{else}>—<{/if}>
            </td>
            <td><{$locale.tag|escape:'html'}></td><td><{$locale.direction|escape:'html'}></td>
            <td><{if $locale.is_enabled}>
                <img src="<{$smarty.const.XOOPS_URL|escape:'html'}>/Frameworks/moduleclasses/icons/16/1.png" alt="<{$smarty.const._YES|escape:'html'}>" title="<{$smarty.const._AM_SYSTEM_LANGUAGES_ENABLED_LABEL|escape:'html'}>">
                <{else}><img src="<{$smarty.const.XOOPS_URL|escape:'html'}>/Frameworks/moduleclasses/icons/16/0.png" alt="<{$smarty.const._NO|escape:'html'}>" title="<{$smarty.const._AM_SYSTEM_LANGUAGES_DISABLED_LABEL|escape:'html'}>"><{/if}>
            </td>
            <td><{if $locale.is_default}><img src="<{$smarty.const.XOOPS_URL|escape:'html'}>/Frameworks/moduleclasses/icons/16/1.png" alt="<{$smarty.const._YES|escape:'html'}>" title="<{$smarty.const._AM_SYSTEM_LANGUAGES_DEFAULT|escape:'html'}>"><{else}>—<{/if}></td>
            <td>
                <{if !($locale.has_conflict|default:false) && ($locale.is_registered|default:true)}><{if $locale.folder != 'english'}><a href="admin.php?fct=languages&amp;translate=<{$locale.tag|escape:'url'}>"><{$smarty.const._AM_SYSTEM_LANGUAGES_TRANSLATE}></a> <{/if}><a href="admin.php?fct=languages&amp;edit=<{$locale.tag|escape:'url'}>#locale-form"><{$smarty.const._AM_SYSTEM_LANGUAGES_EDIT}></a> <{/if}>
                <{if $locale.has_conflict|default:false}><{$smarty.const._AM_SYSTEM_LANGUAGES_LOCALE_CONFLICT}>
                <{else}>
                <{if !$locale.is_default && (!$locale.is_enabled || !$locale.is_protected)}>
                    <form method="post" action="admin.php?fct=languages" style="display:inline">
                        <{$languages_token}><input type="hidden" name="tag" value="<{$locale.tag|escape:'html'}>">
                        <input type="hidden" name="folder" value="<{$locale.folder|escape:'html'}>">
                        <input type="hidden" name="op" value="<{if $locale.is_enabled}>locale_disable<{else}>locale_enable<{/if}>">
                        <button type="submit" class="formButton"><{if $locale.is_enabled}><{$smarty.const._AM_SYSTEM_LANGUAGES_DISABLE}><{else}><{$smarty.const._AM_SYSTEM_LANGUAGES_ENABLE}><{/if}></button>
                    </form>
                <{/if}>
                <{if !$locale.is_default && $locale.is_enabled}>
                    <form method="post" action="admin.php?fct=languages" style="display:inline">
                        <{$languages_token}><input type="hidden" name="op" value="locale_default">
                        <input type="hidden" name="tag" value="<{$locale.tag|escape:'html'}>">
                        <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_MAKE_DEFAULT}></button>
                    </form>
                <{/if}>
                <{if !$locale.is_protected}>
                    <form method="post" action="admin.php?fct=languages" style="display:inline">
                        <{$languages_token}><input type="hidden" name="op" value="languages_delete_preview">
                        <input type="hidden" name="folders[]" value="<{$locale.folder|escape:'html'}>">
                        <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_DELETE}></button>
                    </form>
                <{/if}>
                <{/if}>
            </td>
        </tr>
    <{foreachelse}><tr><td colspan="8"><{$smarty.const._AM_SYSTEM_LANGUAGES_SYNC}></td></tr><{/foreach}></tbody>
</table>
<div>
<form method="post" action="admin.php?fct=languages" style="display:inline">
    <{$languages_token}><input type="hidden" name="op" value="cache_purge">
    <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_CACHE_PURGE|escape:'html'}></button>
</form>
<form method="post" action="admin.php?fct=languages" id="installed-language-actions" style="display:inline">
    <{$languages_token}>
    <button type="submit" name="op" value="languages_enable" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_BULK_ENABLE}></button>
    <button type="submit" name="op" value="languages_disable" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_BULK_DISABLE}></button>
    <button type="submit" name="op" value="languages_delete_preview" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_BULK_DELETE}></button>
</form>
</div>
<p class="tips"><{$smarty.const._AM_SYSTEM_LANGUAGES_DELETE_TIPS}></p>
<p><{$smarty.const._AM_SYSTEM_LANGUAGES_CACHE_PURGE_TIPS|escape:'html'}></p>
<{if $languages_browser !== null}>
<form method="post" action="admin.php?fct=languages">
    <{$languages_token}><input type="hidden" name="op" value="browser_language">
    <p>
        <input type="checkbox" id="browser-language" name="browser_language" value="1" aria-describedby="browser-language-help"<{if $languages_browser}> checked<{/if}>>
        <label for="browser-language"><{$smarty.const._AM_SYSTEM_LANGUAGES_BROWSER|escape:'html'}></label>
        <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_SAVE|escape:'html'}></button>
    </p>
    <p id="browser-language-help"><{$smarty.const._AM_SYSTEM_LANGUAGES_BROWSER_HELP|escape:'html'}></p>
</form>
<{/if}>
<{if $languages_translators_send !== null}>
<form method="post" action="admin.php?fct=languages">
    <{$languages_token}><input type="hidden" name="op" value="translators_send">
    <p>
        <input type="checkbox" id="translators-send" name="translators_send" value="1" aria-describedby="translators-send-help"<{if $languages_translators_send}> checked<{/if}>>
        <label for="translators-send"><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_TRANSLATORS|escape:'html'}></label>
        <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_SAVE|escape:'html'}></button>
    </p>
    <p id="translators-send-help"><{$smarty.const._AM_SYSTEM_LANGUAGES_SEND_TRANSLATORS_HELP|escape:'html'}></p>
</form>
<{/if}>

<details<{if $languages_is_edit}> open<{/if}>>
<summary><{$smarty.const._AM_SYSTEM_LANGUAGES_ADVANCED}></summary>
<h4><{$smarty.const._AM_SYSTEM_LANGUAGES_HEALTH_TITLE}></h4>
<table class="outer" cellspacing="1" width="100%">
    <tbody>
    <{foreach item=check from=$languages_health}>
        <tr class="<{cycle values='even,odd'}>">
            <td class="width2 txtcenter"><{if $check.status == 'ok'}>✓<{else}>⚠<{/if}></td>
            <td class="bold"><{$check.label|escape:'html'}></td>
            <td><{$check.detail|escape:'html'}></td>
        </tr>
    <{/foreach}>
    </tbody>
</table>

<h4><{$smarty.const._AM_SYSTEM_LANGUAGES_REGISTRY_TITLE}></h4>
<div class="xo-buttons" style="margin:1em 0">
    <form method="post" action="admin.php?fct=languages" style="display:inline">
        <{$languages_token}>
        <input type="hidden" name="op" value="sync">
        <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_SYNC}></button>
    </form>
    <a class="formButton" href="admin.php?fct=languages#locale-form"><{$smarty.const._AM_SYSTEM_LANGUAGES_ADD_LOCALE}></a>
</div>

<table class="outer" cellspacing="1" width="100%">
    <thead>
    <tr>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_LOCALE}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_NATIVE_NAME}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_FOLDER}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_DIRECTION}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_STATUS}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_DEFAULT}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_INSTALLED}></th>
        <th><{$smarty.const._AM_SYSTEM_LANGUAGES_ACTION}></th>
    </tr>
    </thead>
    <tbody>
    <{foreach item=locale from=$languages_locales}>
        <tr class="<{cycle values='even,odd'}>">
            <td><code><{$locale.tag|escape:'html'}></code></td>
            <td><{$locale.native_name|escape:'html'}></td>
            <td><{$locale.folder|escape:'html'}></td>
            <td><{$locale.direction|escape:'html'}></td>
            <td><{if $locale.is_enabled}><{$smarty.const._AM_SYSTEM_LANGUAGES_ENABLED_LABEL}><{else}><{$smarty.const._AM_SYSTEM_LANGUAGES_DISABLED_LABEL}><{/if}></td>
            <td><{if $locale.is_default}><strong><{$smarty.const._YES}></strong><{else}><{$smarty.const._NO}><{/if}></td>
            <td><{if $locale.is_installed}><{$smarty.const._YES}><{else}><{$smarty.const._NO}><{/if}></td>
            <td class="xo-actions">
                <a href="admin.php?fct=languages&amp;edit=<{$locale.tag|escape:'url'}>#locale-form"><{$smarty.const._AM_SYSTEM_LANGUAGES_EDIT}></a>
                <{if !$locale.is_default}>
                    <form method="post" action="admin.php?fct=languages" style="display:inline">
                        <{$languages_token}><input type="hidden" name="tag" value="<{$locale.tag|escape:'html'}>">
                        <{if $locale.is_enabled}>
                            <input type="hidden" name="op" value="locale_default">
                            <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_MAKE_DEFAULT}></button>
                        <{else}>
                            <input type="hidden" name="op" value="locale_enable">
                            <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_ENABLE}></button>
                        <{/if}>
                    </form>
                <{/if}>
                <{if $locale.is_enabled && !$locale.is_default}>
                    <form method="post" action="admin.php?fct=languages" style="display:inline">
                        <{$languages_token}><input type="hidden" name="op" value="locale_disable">
                        <input type="hidden" name="tag" value="<{$locale.tag|escape:'html'}>">
                        <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_DISABLE}></button>
                    </form>
                <{/if}>
                <form method="post" action="admin.php?fct=languages" style="display:inline">
                    <{$languages_token}><input type="hidden" name="op" value="locale_up">
                    <input type="hidden" name="tag" value="<{$locale.tag|escape:'html'}>">
                    <button type="submit" class="formButton" title="<{$smarty.const._AM_SYSTEM_LANGUAGES_MOVE_UP|escape:'html'}>">↑</button>
                </form>
                <form method="post" action="admin.php?fct=languages" style="display:inline">
                    <{$languages_token}><input type="hidden" name="op" value="locale_down">
                    <input type="hidden" name="tag" value="<{$locale.tag|escape:'html'}>">
                    <button type="submit" class="formButton" title="<{$smarty.const._AM_SYSTEM_LANGUAGES_MOVE_DOWN|escape:'html'}>">↓</button>
                </form>
                <{if !$locale.is_installed && !$locale.is_enabled && !$locale.is_default}>
                    <form method="post" action="admin.php?fct=languages" style="display:inline">
                        <{$languages_token}><input type="hidden" name="op" value="locale_delete">
                        <input type="hidden" name="tag" value="<{$locale.tag|escape:'html'}>">
                        <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_DELETE}></button>
                    </form>
                <{/if}>
                <{if $languages_pack_mutation_enabled && $locale.is_installed && !$locale.is_enabled && !$locale.is_default}>
                    <form method="post" action="admin.php?fct=languages">
                        <{$languages_token}><input type="hidden" name="op" value="pack_remove">
                        <input type="hidden" name="folder" value="<{$locale.folder|escape:'html'}>">
                        <label><input type="checkbox" name="confirm" value="1" required> <{$smarty.const._AM_SYSTEM_LANGUAGES_CONFIRM_CHANGE}></label>
                        <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_PACK_REMOVE}></button>
                    </form>
                <{/if}>
            </td>
        </tr>
    <{foreachelse}>
        <tr><td colspan="8"><em><{$smarty.const._AM_SYSTEM_LANGUAGES_SYNC}></em></td></tr>
    <{/foreach}>
    </tbody>
</table>

</details>
<dialog class="xo-form-dialog" id="locale-form" aria-labelledby="locale-form-title"<{if $languages_is_edit}> data-xo-open<{/if}>>
    <div class="xo-form-dialog-head">
        <h4 id="locale-form-title"><{if $languages_is_edit}><{$smarty.const._AM_SYSTEM_LANGUAGES_EDIT_LOCALE}><{else}><{$smarty.const._AM_SYSTEM_LANGUAGES_ADD_LOCALE}><{/if}></h4>
        <button type="button" data-xo-close aria-label="<{$smarty.const._CLOSE|escape}>" title="<{$smarty.const._CLOSE|escape}>">&times;</button>
    </div>
<form method="post" action="admin.php?fct=languages" class="outer">
    <{$languages_token}>
    <input type="hidden" name="op" value="locale_save">
    <table class="outer" cellspacing="1" width="100%">
        <tr><td class="head"><label for="language-tag"><{$smarty.const._AM_SYSTEM_LANGUAGES_LOCALE}></label></td><td class="even"><input id="language-tag" type="text" name="tag" maxlength="35" required value="<{$languages_edit.tag|escape:'html'}>"<{if $languages_is_edit}> readonly<{/if}>></td></tr>
        <tr><td class="head"><label for="language-folder"><{$smarty.const._AM_SYSTEM_LANGUAGES_FOLDER}></label></td><td class="even"><input id="language-folder" type="text" name="folder" maxlength="50" required value="<{$languages_edit.folder|escape:'html'}>"></td></tr>
        <tr><td class="head"><label for="language-native"><{$smarty.const._AM_SYSTEM_LANGUAGES_NATIVE_NAME}></label></td><td class="even"><input id="language-native" type="text" name="native_name" maxlength="100" required value="<{$languages_edit.native_name|escape:'html'}>"></td></tr>
        <tr><td class="head"><label for="language-flag"><{$smarty.const._AM_SYSTEM_LANGUAGES_FLAG}></label></td><td class="even">
            <select id="language-flag" name="flag_image" aria-describedby="language-flag-help">
                <option value=""><{$smarty.const._AM_SYSTEM_LANGUAGES_FLAG_NONE}></option>
                <{foreach key=flagFile item=flagName from=$languages_flags|default:[]}>
                    <option value="<{$flagFile|escape:'html'}>"<{if $flagFile == ($languages_edit.flag_image|default:'')}> selected<{/if}>><{$flagName|escape:'html'}></option>
                <{/foreach}>
            </select>
            <p id="language-flag-help"><{$smarty.const._AM_SYSTEM_LANGUAGES_FLAG_HELP}></p>
        </td></tr>
        <tr><td class="head"><label for="language-english"><{$smarty.const._AM_SYSTEM_LANGUAGES_ENGLISH_NAME}></label></td><td class="even"><input id="language-english" type="text" name="english_name" maxlength="100" required value="<{$languages_edit.english_name|escape:'html'}>"></td></tr>
        <tr><td class="head"><label for="language-direction"><{$smarty.const._AM_SYSTEM_LANGUAGES_DIRECTION}></label></td><td class="even"><select id="language-direction" name="direction"><option value="ltr"<{if $languages_edit.direction == 'ltr'}> selected<{/if}>>LTR</option><option value="rtl"<{if $languages_edit.direction == 'rtl'}> selected<{/if}>>RTL</option></select></td></tr>
        <tr><td class="head"><label for="language-fallback"><{$smarty.const._AM_SYSTEM_LANGUAGES_FALLBACK}></label></td><td class="even"><select id="language-fallback" name="fallback_tag" data-xoops-language-select><option value=""></option><{foreach item=fallback from=$languages_locales}><{if $fallback.tag != $languages_edit.tag}><option value="<{$fallback.tag|escape:'html'}>" data-flag="<{$fallback.flag_url|escape:'html'}>"<{if $fallback.tag == $languages_edit.fallback_tag}> selected<{/if}>><{$fallback.native_name|escape:'html'}> (<{$fallback.tag|escape:'html'}>)</option><{/if}><{/foreach}></select></td></tr>
        <tr><td class="head"><label for="language-weight"><{$smarty.const._AM_SYSTEM_LANGUAGES_WEIGHT}></label></td><td class="even"><input id="language-weight" type="number" min="0" max="65535" name="weight" value="<{$languages_edit.weight|escape:'html'}>"></td></tr>
        <tr><td class="head"><label for="language-enabled"><{$smarty.const._AM_SYSTEM_LANGUAGES_ENABLED_LABEL}></label></td><td class="even"><input id="language-enabled" type="checkbox" name="is_enabled" value="1"<{if $languages_edit.is_enabled}> checked<{/if}><{if $languages_edit.is_default}> disabled<{/if}>><{if $languages_edit.is_default}><input type="hidden" name="is_enabled" value="1"><{/if}></td></tr>
        <tr><td class="head"></td><td class="even"><button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_SAVE}></button> <a href="admin.php?fct=languages"><{$smarty.const._AM_SYSTEM_LANGUAGES_CANCEL}></a></td></tr>
    </table>
</form>
</dialog>
<h4 id="language-packages"><{if $languages_translation_module|default:''}><{$smarty.const._AM_SYSTEM_LANGUAGES_MODULE_CHECK|escape:'html'}>: <{$languages_translation_module|escape:'html'}> <{$languages_translation_version|escape:'html'}><{else}><{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_TITLE}><{/if}></h4>
<{if !$languages_pack_index_online}><div class="warningMsg"><{$smarty.const._AM_SYSTEM_LANGUAGES_PACK_INDEX_OFFLINE}></div><{/if}>
<{if $languages_pack_index_error|default:''}><p class="warningMsg"><{$languages_pack_index_error|escape:'html'}></p><{/if}>
<p class="tips"><{$smarty.const._AM_SYSTEM_LANGUAGES_PACK_SAFETY}></p>
<{if !($languages_pack_install_enabled|default:false)}><p class="warningMsg"><{$smarty.const._AM_SYSTEM_LANGUAGES_PACK_RUNTIME_REQUIRED}></p><{/if}>
<form method="post" action="admin.php?fct=languages">
    <{$languages_token}><input type="hidden" name="op" value="refresh_index">
    <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_REFRESH}></button>
</form>
<p><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_VERSION}>: <{if $languages_translation_module|default:''}><{$languages_translation_version|escape:'html'}><{else}><{$languages_core_version|default:''|escape:'html'}><{/if}></p>
<p class="tips"><{if $languages_translation_module|default:''}><{$smarty.const._AM_SYSTEM_LANGUAGES_MODULE_TIPS|escape:'html'}><{else}><{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_TIPS}><{/if}></p>
<form id="core-language-packs" method="post" action="admin.php?fct=languages"
    data-component="<{$languages_translation_module|default:''|escape:'html'}>"
    data-report-scope="<{$languages_report_scope|default:''|escape:'html'}>"
    data-index-online="<{if $languages_pack_index_online}>1<{else}>0<{/if}>"
    data-result-title="<{$smarty.const._AM_SYSTEM_LANGUAGES_RESULTS_TITLE|escape:'html'}>"
    data-result-installed="<{$smarty.const._AM_SYSTEM_LANGUAGES_RESULTS_INSTALLED|escape:'html'}>"
    data-result-downloaded="<{$smarty.const._AM_SYSTEM_LANGUAGES_RESULTS_DOWNLOADED|escape:'html'}>"
    data-result-failed="<{$smarty.const._AM_SYSTEM_LANGUAGES_RESULTS_FAILED|escape:'html'}>"
    data-result-warnings="<{$smarty.const._AM_SYSTEM_LANGUAGES_RESULTS_WARNINGS|escape:'html'}>"
    data-result-refresh="<{$smarty.const._AM_SYSTEM_LANGUAGES_RESULTS_REFRESH|escape:'html'}>"
    data-override-required="<{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_ACCEPT_OLDER|escape:'html'}>"
    data-downloaded="<{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_DOWNLOADED|escape:'html'}>"
    data-missing="<{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_MISSING_LIST|escape:'html'}>"
    data-checking="<{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_CHECKING|escape:'html'}>"
    data-installing="<{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_INSTALLING|escape:'html'}>"
    data-error="<{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_ERROR|escape:'html'}>">
    <{$languages_token}>
    <p><label for="core-pack-filter"><{$smarty.const._AM_SYSTEM_LANGUAGES_FILTER|escape:'html'}></label>
        <input type="search" id="core-pack-filter" data-filter>
        <{$smarty.const._AM_SYSTEM_LANGUAGES_SELECTED|escape:'html'}> <output data-selected-count aria-live="polite">0</output></p>
    <table class="outer" cellspacing="1" width="100%">
        <thead><tr><th><label><input type="checkbox" data-select-all disabled> <{$smarty.const._ALL}></label></th>
            <th><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_SELECT}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_NATIVE_NAME}></th>
            <th<{if $languages_translation_module|default:''}> hidden<{/if}>><{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_LATEST}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_TARGET}></th>
            <th><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_REVISION}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_INSTALLED_REVISION}></th>
            <th><{$smarty.const._AM_SYSTEM_LANGUAGES_STATUS}></th></tr></thead>
        <tbody><{foreach item=coreLanguage from=$languages_core_languages|default:[]}>
            <tr class="<{cycle name='coreLanguages' values='even,odd'}>" data-language="<{$coreLanguage.language|escape:'html'}>" data-language-name="<{$coreLanguage.name|default:$coreLanguage.language|escape:'html'}>"
                data-native-name="<{$coreLanguage.nativeName|default:''|escape:'html'}>" data-code="<{$coreLanguage.code|default:''|escape:'html'}>">
                <td><input type="checkbox" name="core_languages[]" value="<{$coreLanguage.language|escape:'html'}>" aria-label="<{$coreLanguage.language|escape:'html'}>" disabled></td>
                <td><{$coreLanguage.name|default:$coreLanguage.language|escape:'html'}></td><td><{$coreLanguage.nativeName|default:$coreLanguage.language|escape:'html'}></td>
                <td data-field="latest_version"<{if $languages_translation_module|default:''}> hidden<{/if}>>—</td><td data-field="target_version">—</td><td data-field="revision">—</td><td data-field="installed_revision">—</td>
                <td data-field="message"><{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_CHECKING}></td>
            </tr>
        <{foreachelse}><tr><td colspan="8"><{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_EMPTY}></td></tr><{/foreach}></tbody>
    </table>
    <p data-progress role="status" aria-live="polite"></p>
    <button type="button" class="formButton" data-results-close hidden><{$smarty.const._AM_SYSTEM_LANGUAGES_RESULTS_TITLE|escape:'html'}>: <{$smarty.const._CLOSE|escape:'html'}></button>
    <div data-results role="status" aria-live="polite" tabindex="-1" hidden></div>
    <p<{if $languages_translation_module|default:''}> hidden<{/if}>><label><input type="checkbox" name="accept_incomplete" value="1"> <{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_ACCEPT_OLDER}></label></p>
    <label><input type="checkbox" name="confirm" value="1" required> <{$smarty.const._AM_SYSTEM_LANGUAGES_CONFIRM_CHANGE}></label>
    <button type="submit" class="formButton" disabled><{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_INSTALL}></button>
    <noscript><p><{$smarty.const._AM_SYSTEM_LANGUAGES_CORE_JAVASCRIPT}></p></noscript>
</form>
<p><a href="admin.php?fct=languages"><{$smarty.const._AM_SYSTEM_LANGUAGES_REFRESH_INSTALLED}></a></p>
<form method="get" action="admin.php">
    <input type="hidden" name="fct" value="languages">
    <label for="package-language"><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_SELECT}></label>
    <select id="package-language" name="package_language" required data-xoops-language-select>
        <option value=""></option>
        <{foreach item=packLanguage from=$languages_package_languages|default:[]}><option value="<{$packLanguage.language|escape:'html'}>" data-flag="<{$languages_flags_by_folder[$packLanguage.language]|default:''|escape:'html'}>"<{if $packLanguage.language == $languages_package_language|default:''}> selected<{/if}>><{$packLanguage.nativeName|default:$packLanguage.language|escape:'html'}> (<{$packLanguage.language|escape:'html'}>)</option><{/foreach}>
    </select>
    <button type="submit" class="formButton"><{$smarty.const._PREVIEW}></button>
</form>
<{foreach item=packageResult from=$languages_package_results|default:[]}>
    <p class="<{if $packageResult.ok}>confirmMsg<{else}>errorMsg<{/if}>"><{$packageResult.component|escape:'html'}>: <{if $packageResult.ok}><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_DONE}><{else}><{$packageResult.message|escape:'html'}><{/if}></p>
    <{if $packageResult.warnings|default:[]}><details><summary><{$smarty.const._AM_SYSTEM_LANGUAGES_RESULTS_WARNINGS|escape:'html'}></summary>
        <ul><{foreach item=packWarning from=$packageResult.warnings}><li><{$packWarning|escape:'html'}></li><{/foreach}></ul></details><{/if}>
<{/foreach}>
<{if !empty($languages_component_packs)}>
<p class="tips"><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_TIPS}></p>
<form method="post" action="admin.php?fct=languages#language-packages">
    <{$languages_token}><input type="hidden" name="op" value="component_packs_install">
    <input type="hidden" name="package_language" value="<{$languages_package_language|escape:'html'}>">
    <input type="hidden" name="package_page" value="<{$languages_package_page|default:1|escape:'html'}>">
    <table class="outer" cellspacing="1" width="100%">
        <thead><tr><th><label><input type="checkbox" onchange="xoopsCheckGroup(this.form, this, 'package_ids[]');"> <{$smarty.const._ALL}></label></th>
            <th><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_COMPONENT}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_VERSION}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_TARGET}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_REVISION}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_STATUS}></th></tr></thead>
        <tbody><{foreach item=componentPack from=$languages_component_packs}><tr class="<{cycle name='componentPacks' values='even,odd'}>">
            <td><{if $languages_pack_install_enabled && $componentPack.available && !$componentPack.current}>
                <input type="checkbox" name="package_ids[]" value="<{$componentPack.id|escape:'html'}>" aria-label="<{$componentPack.component|escape:'html'}>">
                <input type="hidden" name="package_versions[<{$componentPack.id|escape:'html'}>]" value="<{$componentPack.version|escape:'html'}>">
            <{/if}></td>
            <td><{$componentPack.component|escape:'html'}> (<{$componentPack.type|escape:'html'}>)</td>
            <td><{$componentPack.version|escape:'html'}></td><td><{$componentPack.target_version|escape:'html'}></td><td><{$componentPack.revision|escape:'html'}></td>
            <td><{if !$componentPack.available}><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_MISSING}><{elseif $componentPack.current}><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_CURRENT}><{else}><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_AVAILABLE}><{/if}></td>
        </tr><{/foreach}></tbody>
    </table>
    <label><input type="checkbox" name="confirm" value="1" required> <{$smarty.const._AM_SYSTEM_LANGUAGES_CONFIRM_CHANGE}></label>
    <button type="submit" class="formButton"<{if !$languages_pack_install_enabled}> disabled<{/if}>><{$smarty.const._AM_SYSTEM_LANGUAGES_PACKAGE_INSTALL}></button>
</form>
<{if $languages_package_pages|default:1 > 1}>
<p><{if $languages_package_page > 1}><a href="admin.php?fct=languages&amp;package_language=<{$languages_package_language|escape:'url'}>&amp;package_page=<{$languages_package_page-1}>#language-packages"><{$smarty.const._PREVIOUS}></a> <{/if}>
    <{$languages_package_page|escape:'html'}> / <{$languages_package_pages|escape:'html'}>
    <{if $languages_package_page < $languages_package_pages}> <a href="admin.php?fct=languages&amp;package_language=<{$languages_package_language|escape:'url'}>&amp;package_page=<{$languages_package_page+1}>#language-packages"><{$smarty.const._NEXT}></a><{/if}></p>
<{/if}>
<{/if}>
<{if $languages_available|count > 0}>
<table class="outer" cellspacing="1" width="100%">
    <thead><tr><th><{$smarty.const._AM_SYSTEM_LANGUAGES_NATIVE_NAME}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_LOCALE}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_UPDATED}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_COVERAGE}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_CHECKSUM}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_SIGNATURE}></th></tr></thead>
    <tbody><{foreach item=pack from=$languages_available}><tr class="<{cycle values='even,odd'}>"><td><{$pack.name|escape:'html'}> (<{$pack.folder|escape:'html'}>)
        <{if ($languages_pack_install_enabled|default:false)}>
        <form method="post" action="admin.php?fct=languages"><{$languages_token}>
            <input type="hidden" name="op" value="pack_install"><input type="hidden" name="folder" value="<{$pack.folder|escape:'html'}>">
            <label><input type="checkbox" name="confirm" value="1" required> <{$smarty.const._AM_SYSTEM_LANGUAGES_CONFIRM_CHANGE}></label>
            <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_PACK_INSTALL}></button>
        </form>
        <{/if}>
    </td><td><{$pack.locale|escape:'html'}></td><td><{$pack.updated|escape:'html'}></td><td><{$pack.coverage|escape:'html'}>%</td><td><{if $pack.has_checksum}><{$smarty.const._YES}><{else}><{$smarty.const._NO}><{/if}></td><td><{if $pack.has_signature}><{$smarty.const._YES}><{else}><{$smarty.const._NO}><{/if}></td></tr><{/foreach}></tbody>
</table>
<{/if}>

<h4 id="label-relink"><{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_TITLE}></h4>
<p class="tips"><{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_TIPS}></p>
<{if !empty($languages_label_error)}><p class="errorMsg"><{$languages_label_error|escape:'html'}></p><{/if}>
<form method="get" action="admin.php">
    <input type="hidden" name="fct" value="languages">
    <input type="hidden" name="relink_preview" value="1">
    <button type="submit" class="formButton"><{$smarty.const._PREVIEW}></button>
</form>
<{if $languages_label_preview_requested|default:false}>
<{if $languages_label_preview_ok|default:false}>
    <{if !empty($languages_label_preview)}>
    <form method="post" action="admin.php?fct=languages">
        <{$languages_token}><input type="hidden" name="op" value="relink_apply">
        <table class="outer" cellspacing="1" width="100%">
            <thead><tr>
                <th><label><input type="checkbox" onchange="xoopsCheckGroup(this.form, this, 'ids[]');"> <{$smarty.const._ALL}></label></th>
                <th><{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_MODULE}></th>
                <th><{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_NAME}></th>
                <th><{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_AFTER}></th>
                <th><{$smarty.const._TITLE}></th>
                <th><{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_AFTER}></th>
            </tr></thead>
            <tbody><{foreach item=change from=$languages_label_preview}>
                <tr class="<{cycle name='labelRelink' values='even,odd'}>">
                    <td><label title="<{$change.table|escape:'html'}>"><input type="checkbox" name="ids[]" value="<{$change.id|escape:'html'}>"> #<{$change.row_id|escape:'html'}></label></td>
                    <td><{$change.dirname|default:''|escape:'html'}></td>
                    <td><{foreach key=column item=value from=$change.before}><{if $column != 'title'}><div><{if $column != 'name'}><small><{$column|escape:'html'}>:</small> <{/if}><{$value|escape:'html'}></div><{/if}><{/foreach}></td>
                    <td><{foreach key=column item=value from=$change.after}><{if $column != 'title'}><div>
                        <{if $column == 'field_options'}><code><{$value|escape:'html'}></code><{else}>
                        <input type="text" name="relink_keys[<{$change.id|escape:'html'}>][<{$column|escape:'html'}>]" value="<{$value|escape:'html'}>" maxlength="150" size="40" aria-label="<{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_AFTER|escape:'html'}> #<{$change.row_id|escape:'html'}> <{$column|escape:'html'}>">
                        <{/if}>
                    </div><{/if}><{/foreach}></td>
                    <td><{$change.before.title|default:''|escape:'html'}></td>
                    <td><{if isset($change.after.title)}><input type="text" name="relink_keys[<{$change.id|escape:'html'}>][title]" value="<{$change.after.title|escape:'html'}>" maxlength="150" size="40" aria-label="<{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_AFTER|escape:'html'}> #<{$change.row_id|escape:'html'}> title"><{/if}></td>
                </tr>
            <{/foreach}></tbody>
        </table>
        <label><input type="checkbox" name="confirm" value="1" required> <{$smarty.const._AM_SYSTEM_LANGUAGES_CONFIRM_CHANGE}></label>
        <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_APPLY}></button>
    </form>
    <{if $languages_label_pages|default:1 > 1}>
    <p><{if $languages_label_page > 1}><a href="admin.php?fct=languages&amp;relink_preview=1&amp;relink_page=<{$languages_label_page-1}>#label-relink"><{$smarty.const._PREVIOUS}></a> <{/if}>
        <{$languages_label_page|escape:'html'}> / <{$languages_label_pages|escape:'html'}>
        <{if $languages_label_page < $languages_label_pages}> <a href="admin.php?fct=languages&amp;relink_preview=1&amp;relink_page=<{$languages_label_page+1}>#label-relink"><{$smarty.const._NEXT}></a><{/if}></p>
    <{/if}>
    <{else}><p><{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_EMPTY}></p><{/if}>
<{else}><p class="warningMsg"><{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_UNAVAILABLE}></p><{/if}>
<{/if}>
<{if !empty($languages_label_journals)}>
    <{foreach item=journal from=$languages_label_journals}>
    <form method="post" action="admin.php?fct=languages">
        <{$languages_token}><input type="hidden" name="op" value="relink_revert"><input type="hidden" name="journal" value="<{$journal.id|escape:'html'}>">
        <code><{$journal.id|escape:'html'}></code> (<{$journal.created|escape:'html'}> UTC)
        <label><input type="checkbox" name="confirm" value="1" required> <{$smarty.const._AM_SYSTEM_LANGUAGES_CONFIRM_CHANGE}></label>
        <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_REVERT}></button>
    </form>
    <{/foreach}>
<{/if}>

<h4 id="block-label-sources"><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_TITLE}></h4>
<p class="tips"><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_TIPS}></p>
<form method="get" action="admin.php">
    <input type="hidden" name="fct" value="languages">
    <input type="hidden" name="block_preview" value="1">
    <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_CHECK}></button>
</form>
<{if !empty($languages_block_error)}><p class="errorMsg"><{$languages_block_error|escape:'html'}></p><{/if}>
<{if $languages_block_requested|default:false}>
    <p><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_BACKUP}> <code><{$languages_block_backup_directory|default:''|escape:'html'}></code></p>
    <{if !$languages_block_can_apply}><p class="warningMsg"><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_WEBMASTER}></p><{/if}>
    <{if !empty($languages_block_rows)}>
    <p><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_TOTAL}> <{$languages_block_total|escape:'html'}></p>
    <form method="post" action="admin.php?fct=languages&amp;block_preview=1">
        <{if $languages_block_can_apply}>
            <{$languages_token}><input type="hidden" name="op" value="block_labels_apply">
        <{/if}>
        <table class="outer" cellspacing="1" width="100%">
            <thead><tr>
                <th><{if $languages_block_can_apply}><label><input type="checkbox" onchange="xoopsCheckGroup(this.form, this, 'block_ids[]');"> <{$smarty.const._ALL}></label><{/if}></th>
                <th><{$smarty.const._AM_SYSTEM_LANGUAGES_FOLDER}></th>
                <th><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_ROW}></th>
                <th><{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_BEFORE}></th>
                <th><{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_AFTER}></th>
                <th><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_CODE}></th>
                <th><{$smarty.const._AM_SYSTEM_LANGUAGES_STATUS}></th>
            </tr></thead>
            <tbody><{foreach item=blockLabel from=$languages_block_rows}>
                <tr class="<{cycle values='even,odd'}>">
                    <td><{if $languages_block_can_apply}><input type="checkbox" name="block_ids[]" value="<{$blockLabel.id|escape:'html'}>" aria-label="#<{$blockLabel.bid|escape:'html'}> <{$blockLabel.column|escape:'html'}>"><{else}><input type="checkbox" disabled aria-label="#<{$blockLabel.bid|escape:'html'}> <{$blockLabel.column|escape:'html'}>"><{/if}></td>
                    <td><{$blockLabel.dirname|escape:'html'}></td>
                    <td>#<{$blockLabel.bid|escape:'html'}> (<{$blockLabel.column|escape:'html'}>)</td>
                    <td><{$blockLabel.text|escape:'html'}></td>
                    <td><{if $languages_block_can_apply}>
                        <input type="text" name="block_keys[<{$blockLabel.id|escape:'html'}>]" value="<{$blockLabel.key|escape:'html'}>" maxlength="150" size="45" oninput="xoopsUpdateBlockLabelPreview(this)" aria-label="<{$smarty.const._AM_SYSTEM_LANGUAGES_RELINK_AFTER|escape:'html'}> #<{$blockLabel.bid|escape:'html'}> <{$blockLabel.column|escape:'html'}>">
                    <{else}><code><{$blockLabel.key|escape:'html'}></code><{/if}></td>
                    <td><{if $blockLabel.status == 'ready'}><details data-label-value="<{$blockLabel.php_value|default:''|escape:'html'}>">
                        <summary><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_CODE}></summary>
                        <code>modules/<{$blockLabel.dirname|escape:'html'}>/language/english/modinfo.php</code>
                        <pre data-define-preview>\define('<{$blockLabel.key|escape:'html'}>', <{$blockLabel.php_value|default:''|escape:'html'}>);</pre>
                        <code>modules/<{$blockLabel.dirname|escape:'html'}>/xoops_version.php</code>
                        <pre data-manifest-preview>'name' =&gt; '<{$blockLabel.key|escape:'html'}>',</pre>
                    </details><{/if}></td>
                    <td><{if $blockLabel.status == 'ready'}><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_READY}>
                        <{elseif $blockLabel.status == 'custom'}><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_CUSTOM}>
                        <{else}><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_MANUAL}><div><{$blockLabel.reason|default:''|escape:'html'}></div><{/if}></td>
                </tr>
            <{/foreach}></tbody>
        </table>
        <{if $languages_block_can_apply}>
            <label><input type="checkbox" name="confirm" value="1" required> <{$smarty.const._AM_SYSTEM_LANGUAGES_CONFIRM_CHANGE}></label>
            <button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_APPLY}></button>
        <{/if}>
    </form>
    <p><{if $languages_block_page > 1}><a href="admin.php?fct=languages&amp;block_preview=1&amp;block_page=<{$languages_block_page-1}>#block-label-sources"><{$smarty.const._PREVIOUS}></a> <{/if}>
        <{$languages_block_page|escape:'html'}> / <{$languages_block_pages|escape:'html'}>
        <{if $languages_block_page < $languages_block_pages}> <a href="admin.php?fct=languages&amp;block_preview=1&amp;block_page=<{$languages_block_page+1}>#block-label-sources"><{$smarty.const._NEXT}></a><{/if}></p>
    <{else}><p><{$smarty.const._AM_SYSTEM_LANGUAGES_BLOCK_EMPTY}></p><{/if}>
<{/if}>

<script>
function xoopsUpdateBlockLabelPreview(input) {
    const preview = input.closest('tr').querySelector('details');
    if (!preview) return;
    preview.querySelector('[data-define-preview]').textContent = "\\define('" + input.value + "', " + preview.dataset.labelValue + ");";
    preview.querySelector('[data-manifest-preview]').textContent = "'name' => '" + input.value + "',";
}
</script>

<h4><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDES_TITLE}></h4>
<p class="tips"><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_TIPS}><br><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_HOWTO}></p>
<{if $languages_overrides|count > 0}>
<table class="outer" cellspacing="1" width="100%">
    <thead><tr><th><{$smarty.const._AM_SYSTEM_LANGUAGES_LOCALE}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_DIRNAME}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_DOMAIN}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_KEY}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_ORIGINAL}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_VALUE}></th><th><{$smarty.const._AM_SYSTEM_LANGUAGES_ACTION}></th></tr></thead>
    <tbody><{foreach item=override from=$languages_overrides}><tr class="<{cycle values='even,odd'}>"><td><{$override.locale|escape:'html'}></td><td><{$override.dirname|escape:'html'}></td><td><{$override.domain|escape:'html'}></td><td><code><{$override.msgKey|escape:'html'}></code></td><td><{if $override.original === null}><em><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_NO_ORIGINAL}></em><{else}><{$override.original|truncate:120|escape:'html'}><{/if}></td><td><{$override.value|truncate:120|escape:'html'}></td><td><form method="post" action="admin.php?fct=languages"><{$languages_token}><input type="hidden" name="op" value="override_delete"><input type="hidden" name="override_id" value="<{$override.overrideId|escape:'html'}>"><button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_DELETE}></button></form></td></tr><{/foreach}></tbody>
</table>
<{else}><p><em><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDES_EMPTY}></em></p><{/if}>

<div class="xo-buttons xo-page-actions">
    <button type="button" class="ui-corner-all" data-xo-dialog="text-replacement"><img src="<{xoAdminIcons 'add.png'}>" alt=""/> <{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_ADD}></button>
</div>
<dialog class="xo-form-dialog" id="text-replacement" aria-labelledby="text-replacement-title"<{if $languages_override_error}> data-xo-open<{/if}>>
    <div class="xo-form-dialog-head">
        <h4 id="text-replacement-title"><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_ADD}></h4>
        <button type="button" data-xo-close aria-label="<{$smarty.const._CLOSE|escape}>" title="<{$smarty.const._CLOSE|escape}>">&times;</button>
    </div>
<{if $languages_override_error}><p class="errorMsg" role="alert"><{$languages_override_error|escape:'html'}></p><{/if}>
<form method="post" action="admin.php?fct=languages" class="outer" data-original-text data-original-none="<{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_NO_ORIGINAL|escape:'html'}>">
    <{$languages_token}><input type="hidden" name="op" value="override_save">
    <table class="outer" cellspacing="1" width="100%">
        <tr><td class="head"><label for="override-locale"><{$smarty.const._AM_SYSTEM_LANGUAGES_LOCALE}></label></td><td class="even"><select id="override-locale" name="locale" required data-xoops-language-select><{foreach item=locale from=$languages_locales}><option value="<{$locale.tag|escape:'html'}>" data-flag="<{$locale.flag_url|escape:'html'}>"<{if $locale.tag == $languages_override_form.locale}> selected<{/if}>><{$locale.native_name|escape:'html'}> (<{$locale.tag|escape:'html'}>)</option><{/foreach}></select></td></tr>
        <tr><td class="head"><label for="override-dirname"><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_DIRNAME}></label></td><td class="even"><input id="override-dirname" type="text" name="dirname" maxlength="50" value="<{$languages_override_form.dirname|escape:'html'}>"></td></tr>
        <tr><td class="head"><label for="override-domain"><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_DOMAIN}></label></td><td class="even"><input id="override-domain" type="text" name="domain" maxlength="32" value="<{$languages_override_form.domain|escape:'html'}>" required></td></tr>
        <tr><td class="head"><label for="override-key"><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_KEY}></label></td><td class="even"><input id="override-key" type="text" name="msg_key" maxlength="191" value="<{$languages_override_form.msg_key|escape:'html'}>" required></td></tr>
        <tr hidden data-original-row><td class="head"><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_ORIGINAL}></td><td class="even"><output data-original-output for="override-locale override-dirname override-domain override-key" style="white-space:pre-wrap"></output></td></tr>
        <tr><td class="head"><label for="override-value"><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_VALUE}></label></td><td class="even"><textarea id="override-value" name="value" rows="4" cols="80" maxlength="65535" required><{$languages_override_form.value|escape:'html'}></textarea></td></tr>
        <tr><td class="head"></td><td class="even"><button type="submit" class="formButton"><{$smarty.const._AM_SYSTEM_LANGUAGES_OVERRIDE_SAVE}></button></td></tr>
    </table>
</form>
</dialog>
