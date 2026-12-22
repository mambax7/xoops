<nav class="pttnews-language-switch" aria-label="<{$smarty.const._MD_PTTNEWS_LANGUAGE|escape:'html'}>">
    <ul>
        <{foreach from=$language_links item=language}>
            <li><a href="<{$language.url|escape:'html'}>" lang="<{$language.tag|replace:'_':'-'|escape:'html'}>" dir="<{$language.direction|escape:'html'}>"<{if $language.active}> aria-current="page"<{/if}>><{$language.label|escape}></a></li>
        <{/foreach}>
    </ul>
</nav>

<section lang="<{$category.html_locale|escape:'html'}>" dir="<{$category.direction|escape:'html'}>">
    <h2><{$category.title|escape}></h2>
    <div class="pttnews-description"><{$category.description_html}></div>
    <{if !$articles|default:[]}>
        <p><{$smarty.const._MD_PTTNEWS_NONE}></p>
    <{else}>
        <ul class="pttnews-list">
            <{foreach from=$articles item=article}>
                <li lang="<{$article.html_locale|escape:'html'}>" dir="<{$article.direction|escape:'html'}>">
                    <h3><a href="<{$article.url|escape:'html'}>"><{$article.title|escape}></a></h3>
                    <p><{$article.summary|default:''|escape}></p>
                </li>
            <{/foreach}>
        </ul>
    <{/if}>
</section>
