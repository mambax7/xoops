<{if $block.links|default:[]}>
    <nav class="pttnews-language-switch" aria-label="<{$block.label|escape:'html'}>">
        <ul>
            <{foreach from=$block.links item=language}>
                <li><a href="<{$language.url|escape:'html'}>" lang="<{$language.tag|replace:'_':'-'|escape:'html'}>" dir="<{$language.direction|escape:'html'}>"<{if $language.active}> aria-current="page"<{/if}>><{$language.label|escape}></a></li>
            <{/foreach}>
        </ul>
    </nav>
<{/if}>
