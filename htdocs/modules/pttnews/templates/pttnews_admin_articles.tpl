<{$navigation}>
<{$buttons}>

<{if $error|default:'' != ''}>
    <div class="errorMsg"><{$error|escape}></div>
<{/if}>

<{if $form|default:'' != ''}>
    <{$form}>
<{/if}>

<{if !$articles|default:[]}>
    <p><{$smarty.const._AM_PTTNEWS_NONE}></p>
<{else}>
    <table class="outer" width="100%">
        <thead>
            <tr class="head">
                <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_ID}></th>
                <th><{$smarty.const._AM_PTTNEWS_TITLE}></th>
                <th><{$smarty.const._AM_PTTNEWS_CATEGORY}></th>
                <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_AUTHOR}></th>
                <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_PUBLISHED}></th>
                <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_PUBLISH_AT}></th>
                <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_TRANSLATIONS}></th>
                <th style="text-align:center"><{$smarty.const._AM_PTTNEWS_ACTIONS}></th>
            </tr>
        </thead>
        <tbody>
            <{foreach from=$articles item=article}>
                <tr class="<{cycle values='even,odd'}>">
                    <td style="text-align:center"><{$article.article_id|escape}></td>
                    <td lang="<{$article.locale|default:''|replace:'_':'-'|escape:'html'}>" dir="<{$article.direction|default:'ltr'|escape:'html'}>"><a href="<{$module_url|escape:'html'}>/article.php?id=<{$article.article_id|escape:'url'}>"><{$article.title|default:$article.slug|escape}></a></td>
                    <td><a href="<{$module_url|escape:'html'}>/category.php?id=<{$article.category_id|escape:'url'}>"><{$article.category_title|default:''|escape}></a></td>
                    <td style="text-align:center"><{$article.author_link}></td>
                    <td style="text-align:center"><{include file='db:pttnews_admin_toggle.tpl' page='articles.php' key='article_id' id=$article.article_id on=$article.is_published tip_off=$smarty.const._AM_PTTNEWS_UNPUBLISH tip_on=$smarty.const._AM_PTTNEWS_PUBLISH}></td>
                    <td style="text-align:center"><{$article.publish_at_label|escape}></td>
                    <td style="text-align:center"><{$article.translation_count|escape}>/<{$locale_count|default:0|escape}></td>
                    <td style="text-align:center"><{include file='db:pttnews_admin_actions.tpl' page='articles.php' key='article_id' id=$article.article_id clone=true}></td>
                </tr>
            <{/foreach}>
        </tbody>
    </table>
<{/if}>
