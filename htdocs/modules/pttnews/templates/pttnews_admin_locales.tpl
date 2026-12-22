<{$navigation}>
<{$buttons}>

<{if $form|default:'' != ''}><{$form}><{/if}>

<table class="outer" width="100%">
    <thead>
        <tr class="head">
            <th scope="col" style="width:48px;text-align:center"><{$smarty.const._AM_PTTNEWS_FLAG}></th>
            <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_LANGUAGE_TAG}></th>
            <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_NATIVE_NAME}></th>
            <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_ENABLED}></th>
            <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_FALLBACK}></th>
            <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_ARTICLE_COVERAGE}></th>
            <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_CATEGORY_COVERAGE}></th>
            <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_UI_PACK}></th>
            <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_ACTIONS}></th>
        </tr>
    </thead>
    <tbody>
        <{foreach from=$locales item=locale}>
            <tr class="<{cycle values='even,odd'}>">
                <td style="text-align:center">
                    <{if $locale_flags[$locale.tag]|default:'' != ''}>
                        <img src="<{$locale_flags[$locale.tag]|escape:'html'}>" alt="" width="24" height="18" style="object-fit:contain;vertical-align:middle">
                    <{else}>
                        <span aria-hidden="true">—</span>
                    <{/if}>
                </td>
                <td style="text-align:center"><code><{$locale.tag|escape}></code></td>
                <td style="text-align:center" lang="<{$locale.tag|replace:'_':'-'|escape:'html'}>" dir="<{$locale.direction|escape:'html'}>"><{$locale.native_name|escape}></td>
                <td style="text-align:center"><{if $locale.locale_id}><{include file='db:pttnews_admin_toggle.tpl' page='locales.php' key='locale_id' id=$locale.locale_id on=$locale.is_enabled tip_off=$smarty.const._AM_PTTNEWS_LANGUAGE_DISABLE tip_on=$smarty.const._AM_PTTNEWS_LANGUAGE_ENABLE}><{elseif $locale.is_enabled}><img src="<{$icons16|escape:'html'}>/1.png" alt="<{$smarty.const._YES|escape:'html'}>"><{else}><img src="<{$icons16|escape:'html'}>/0.png" alt="<{$smarty.const._NO|escape:'html'}>"><{/if}></td>
                <td style="text-align:center"><{$locale.fallback_tag|default:'—'|escape}></td>
                <td style="text-align:center"><{$locale.article_actual|escape}> / <{$locale.article_missing|escape}> <{$smarty.const._AM_PTTNEWS_ACTUAL_MISSING}></td>
                <td style="text-align:center"><{$locale.category_actual|escape}> / <{$locale.category_missing|escape}> <{$smarty.const._AM_PTTNEWS_ACTUAL_MISSING}></td>
                <td style="text-align:center"><{if $locale.ui_pack_available}><img src="<{$icons16|escape:'html'}>/1.png" alt="<{$smarty.const._AM_PTTNEWS_AVAILABLE|escape:'html'}>" title="<{$smarty.const._AM_PTTNEWS_AVAILABLE|escape:'html'}>"><{else}><img src="<{$icons16|escape:'html'}>/0.png" alt="<{$smarty.const._AM_PTTNEWS_UNAVAILABLE|escape:'html'}>" title="<{$smarty.const._AM_PTTNEWS_UNAVAILABLE|escape:'html'}>"><{/if}></td>
                <td style="text-align:center">
                    <{if $locale.locale_id}>
                        <{include file='db:pttnews_admin_actions.tpl' page='locales.php' key='locale_id' id=$locale.locale_id clone=false}>
                    <{else}>
                        <{$smarty.const._AM_PTTNEWS_LANGUAGE_REMOVED}>
                    <{/if}>
                </td>
            </tr>
        <{/foreach}>
    </tbody>
</table>
