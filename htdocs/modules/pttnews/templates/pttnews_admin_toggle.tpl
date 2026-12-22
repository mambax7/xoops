<{* Clickable on/off status, posted with a CSRF token. Params: page, key, id, on (bool), tip_off (shown while on), tip_on (shown while off). Uses $toggle_token, $icons16, $action_style. *}>
<{if $on}><{assign var='pttnewsToggleTip' value=$tip_off}><{else}><{assign var='pttnewsToggleTip' value=$tip_on}><{/if}>
<form method="post" action="<{$page|escape:'html'}>" style="display:inline;margin:0">
    <input type="hidden" name="op" value="toggle">
    <input type="hidden" name="<{$key|escape:'html'}>" value="<{$id|escape:'html'}>">
    <input type="hidden" name="XOOPS_TOKEN_REQUEST" value="<{$toggle_token|escape:'html'}>">
    <button type="submit" title="<{$pttnewsToggleTip|escape:'html'}>" style="border:0;background:none;padding:0;cursor:pointer;color:inherit;font:inherit;text-decoration:underline"><{if $action_style|default:'icons' == 'icons'}><img src="<{$icons16|escape:'html'}>/<{if $on}>1<{else}>0<{/if}>.png" alt="<{$pttnewsToggleTip|escape:'html'}>"><{else}><{if $on}><{$smarty.const._YES}><{else}><{$smarty.const._NO}><{/if}><{/if}></button>
</form>
