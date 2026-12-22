<nav class="pttnews-language-switch" aria-label="<{$smarty.const._MD_PTTNEWS_LANGUAGE|escape:'html'}>">
    <ul>
        <{foreach from=$language_links item=language}>
            <li><a href="<{$language.url|escape:'html'}>" lang="<{$language.tag|replace:'_':'-'|escape:'html'}>" dir="<{$language.direction|escape:'html'}>"<{if $language.active}> aria-current="page"<{/if}>><{$language.label|escape}></a></li>
        <{/foreach}>
    </ul>
</nav>

<article lang="<{$article.html_locale|escape:'html'}>" dir="<{$article.direction|escape:'html'}>">
    <p><a href="<{$article.category_url|escape:'html'}>"><{$article.category_title|default:''|escape}></a></p>
    <h2><{$article.title|escape}></h2>
    <p><time datetime="<{$article.published_at_iso|escape:'html'}>"><{$article.published_at_label|escape}></time></p>
    <div class="pttnews-body"><{$article.body_html}></div>
</article>
