<link rel="stylesheet" href="<{$block.stylesheet|escape:'html'}>">
<nav class="system-language-switcher system-language-switcher--<{$block.display|escape:'html'}>" aria-label="<{$block.label|escape:'html'}>" style="--language-columns:<{$block.columns}>;--language-flag-size:<{$block.flag_size}>px">
    <{if $block.display == 'dropdown'}>
    <link rel="stylesheet" href="<{$smarty.const.XOOPS_URL|escape:'html'}>/include/language-select.css">
    <script src="<{$smarty.const.XOOPS_URL|escape:'html'}>/include/language-select.js" defer></script>
    <form method="get" action="<{$block.action|escape:'html'}>">
        <{foreach item=field from=$block.query_fields}>
            <input type="hidden" name="<{$field.name|escape:'html'}>" value="<{$field.value|escape:'html'}>">
        <{/foreach}>
        <label><span class="system-language-switcher__sr-only"><{$block.label|escape:'html'}></span>
            <select name="lang" data-xoops-language-select>
                <{foreach item=locale from=$block.locales}>
                    <option value="<{$locale.canonical_tag|escape:'html'}>" data-flag="<{$locale.flag_url|escape:'html'}>" lang="<{$locale.tag|escape:'html'}>" dir="<{$locale.direction|escape:'html'}>"<{if $locale.selected}> selected<{/if}>><{$locale.label|escape:'html'}></option>
                <{/foreach}>
            </select>
        </label>
        <button type="submit"><{$block.label|escape:'html'}></button>
    </form>
    <{else}>
    <ul class="system-language-switcher__list">
        <{foreach item=locale from=$block.locales}>
            <li class="system-language-switcher__item" dir="<{$locale.direction|escape:'html'}>">
                <a href="<{$locale.url|escape:'html'}>"
                   lang="<{$locale.tag|escape:'html'}>"
                   hreflang="<{$locale.tag|escape:'html'}>"
                   aria-label="<{$locale.label|escape:'html'}>" title="<{$locale.label|escape:'html'}>"
                   <{if $locale.selected}>aria-current="true"<{/if}>>
                    <{if $block.display != 'text' && $locale.flag_url != ''}>
                        <img src="<{$locale.flag_url|escape:'html'}>" alt="" width="<{$block.flag_size}>" loading="lazy">
                    <{/if}>
                    <{if $block.display != 'images' || $locale.flag_url == ''}><span><{$locale.label|escape:'html'}></span><{/if}>
                </a>
            </li>
        <{/foreach}>
    </ul>
    <{/if}>
</nav>
