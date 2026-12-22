<{if $block.articles|default:[]}>
    <ul class="pttnews-list">
        <{foreach from=$block.articles item=article}>
            <li lang="<{$article.html_locale|escape:'html'}>" dir="<{$article.direction|escape:'html'}>">
                <a href="<{$article.url|escape:'html'}>"><{$article.title|escape}></a>
            </li>
        <{/foreach}>
    </ul>
<{/if}>
