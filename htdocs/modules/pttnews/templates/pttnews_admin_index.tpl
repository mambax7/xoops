<{if $coverage_rows|default:[] && $coverage_locales|default:[]}>
<fieldset>
    <legend style="font-weight: bold; color: #900;"><{$smarty.const._AM_PTTNEWS_TITLE_AVAILABILITY}></legend>
    <div style="padding: 8px;">
    <p><{$smarty.const._AM_PTTNEWS_TITLE_AVAILABILITY_INTRO}></p>
    <table class="outer" width="100%">
        <thead>
            <tr class="head">
                <th><{$smarty.const._AM_PTTNEWS_TITLE}></th>
                <{foreach from=$coverage_locales item=coverage_locale}>
                    <th style="text-align:center" lang="<{$coverage_locale.html_locale|escape:'html'}>" dir="<{$coverage_locale.direction|escape:'html'}>" title="<{$coverage_locale.html_locale|escape:'html'}>">
                        <{$coverage_locale.native_name|default:$coverage_locale.html_locale|escape}><{if !$coverage_locale.is_enabled}> <small>(<{$smarty.const._AM_PTTNEWS_LANGUAGE_DISABLED}>)</small><{/if}>
                    </th>
                <{/foreach}>
            </tr>
        </thead>
        <tbody>
            <{foreach from=$coverage_rows item=coverage_row}>
                <tr class="<{cycle values='even,odd'}>">
                    <td lang="<{$coverage_row.locale|default:''|replace:'_':'-'|escape:'html'}>" dir="<{$coverage_row.direction|default:'ltr'|escape:'html'}>"><a href="<{$module_url|escape:'html'}>/article.php?id=<{$coverage_row.article_id|escape:'url'}>"><{$coverage_row.title|default:$coverage_row.slug|escape}></a></td>
                    <{foreach from=$coverage_row.cells item=coverage_cell}>
                        <td style="text-align:center">
                            <{if $coverage_cell.edit_url != ''}><a href="<{$coverage_cell.edit_url|escape:'html'}>"><{/if}>
                            <{if $action_style|default:'icons' == 'icons'}>
                                <{if $coverage_cell.available}><img src="<{$icons16|escape:'html'}>/1.png" alt="<{$smarty.const._YES|escape:'html'}>" title="<{$smarty.const._YES|escape:'html'}>"><{else}><img src="<{$icons16|escape:'html'}>/0.png" alt="<{$smarty.const._NO|escape:'html'}>" title="<{$smarty.const._NO|escape:'html'}>"><{/if}>
                            <{else}>
                                <{if $coverage_cell.available}><{$smarty.const._YES}><{else}><{$smarty.const._NO}><{/if}>
                            <{/if}>
                            <{if $coverage_cell.edit_url != ''}></a><{/if}>
                        </td>
                    <{/foreach}>
                </tr>
            <{/foreach}>
        </tbody>
    </table>
    </div>
</fieldset>
<{/if}>
