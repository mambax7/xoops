<{* Edit / Delete / Clone links. Params: page, key, id, clone (bool). Uses $action_style and $icons16. *}>
<{assign var='pttnewsActionUrl' value=$page|cat:'?'|cat:$key|cat:'='|cat:$id}>
<{if $action_style|default:'icons' == 'icons'}>
    <a href="<{$pttnewsActionUrl|escape:'html'}>&amp;op=edit" title="<{$smarty.const._AM_PTTNEWS_EDIT|escape:'html'}>"><img src="<{$icons16|escape:'html'}>/edit.png" alt="<{$smarty.const._AM_PTTNEWS_EDIT|escape:'html'}>"></a>
    <a href="<{$pttnewsActionUrl|escape:'html'}>&amp;op=delete" title="<{$smarty.const._AM_PTTNEWS_DELETE|escape:'html'}>"><img src="<{$icons16|escape:'html'}>/delete.png" alt="<{$smarty.const._AM_PTTNEWS_DELETE|escape:'html'}>"></a>
    <{if $clone|default:false}>
        <a href="<{$pttnewsActionUrl|escape:'html'}>&amp;op=clone" title="<{$smarty.const._AM_PTTNEWS_CLONE|escape:'html'}>"><img src="<{$icons16|escape:'html'}>/editcopy.png" alt="<{$smarty.const._AM_PTTNEWS_CLONE|escape:'html'}>"></a>
    <{/if}>
<{else}>
    <a href="<{$pttnewsActionUrl|escape:'html'}>&amp;op=edit"><{$smarty.const._AM_PTTNEWS_EDIT}></a>
    | <a href="<{$pttnewsActionUrl|escape:'html'}>&amp;op=delete"><{$smarty.const._AM_PTTNEWS_DELETE}></a>
    <{if $clone|default:false}>
        | <a href="<{$pttnewsActionUrl|escape:'html'}>&amp;op=clone"><{$smarty.const._AM_PTTNEWS_CLONE}></a>
    <{/if}>
<{/if}>
