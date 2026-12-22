<h2><{$smarty.const._MD_PTTNEWS_TITLE}></h2>
<p><{$smarty.const._MD_PTTNEWS_DESC}></p>

<nav class="pttnews-language-switch" aria-label="<{$smarty.const._MD_PTTNEWS_LANGUAGE|escape:'html'}>">
    <strong><{$smarty.const._MD_PTTNEWS_LANGUAGE}>:</strong>
    <ul>
        <{foreach from=$language_links item=language}>
            <li>
                <a href="<{$language.url|escape:'html'}>" lang="<{$language.tag|replace:'_':'-'|escape:'html'}>" dir="<{$language.direction|escape:'html'}>"<{if $language.active}> aria-current="page"<{/if}>>
                    <{$language.label|escape}>
                </a>
            </li>
        <{/foreach}>
    </ul>
</nav>

<{if !$articles}>
    <p><{$smarty.const._MD_PTTNEWS_NONE}></p>
<{else}>
    <ul class="pttnews-list">
        <{foreach from=$articles item=article}>
            <li lang="<{$article.html_locale|escape:'html'}>" dir="<{$article.direction|default:'ltr'|escape:'html'}>">
                <h3><a href="<{$article.url|escape:'html'}>"><{$article.title|default:''|escape}></a></h3>
                <p class="pttnews-category"><a href="<{$article.category_url|escape:'html'}>"><{$article.category_title|default:''|escape}></a></p>
                <p class="pttnews-meta">
                    <{$smarty.const._MD_PTTNEWS_PUBLISHED_AT}>:
                    <time datetime="<{$article.published_at_iso|escape:'html'}>"><{$article.published_at_label|escape}></time>
                </p>
                <p><{$article.summary|default:''|escape}></p>
            </li>
        <{/foreach}>
    </ul>
<{/if}>
