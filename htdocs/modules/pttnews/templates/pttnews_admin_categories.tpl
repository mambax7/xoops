<{$navigation}>
<{$buttons}>

<{if $error|default:'' != ''}>
    <div class="errorMsg"><{$error|escape}></div>
<{/if}>

<{if $form|default:'' != ''}>
    <{$form}>
<{/if}>

<{if !$categories|default:[]}>
    <p><{$smarty.const._AM_PTTNEWS_NONE}></p>
<{else}>
    <table class="outer" width="100%">
        <thead>
            <tr class="head">
                <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_ID}></th>
                <th><{$smarty.const._AM_PTTNEWS_SLUG}></th>
                <th><{$smarty.const._AM_PTTNEWS_TITLE}></th>
                <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_ARTICLES}></th>
                <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_TRANSLATIONS}></th>
                <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_ACTIONS}></th>
            </tr>
        </thead>
        <tbody>
            <{foreach from=$categories item=category}>
                <tr class="<{cycle values='even,odd'}>">
                    <td style="text-align:center"><{$category.category_id|escape}></td>
                    <td><{$category.slug|escape}></td>
                    <td lang="<{$category.locale|default:''|replace:'_':'-'|escape:'html'}>" dir="<{$category.direction|default:'ltr'|escape:'html'}>"><a href="<{$module_url|escape:'html'}>/category.php?id=<{$category.category_id|escape:'url'}>"><{$category.title|default:$category.slug|escape}></a></td>
                    <td style="text-align:center"><{$category.article_count|escape}></td>
                    <td style="text-align:center"><{$category.translation_count|escape}>/<{$locale_count|default:0|escape}></td>
                    <td style="text-align:center"><{include file='db:pttnews_admin_actions.tpl' page='categories.php' key='category_id' id=$category.category_id clone=true}></td>
                </tr>
            <{/foreach}>
        </tbody>
    </table>
<{/if}>
