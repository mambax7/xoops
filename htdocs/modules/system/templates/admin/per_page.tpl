<{* The number of entries on one page. The values come from the class SystemPerPage. *}>
<{if $per_page.show}>
<form class="xo-per-page" method="get" action="admin.php">
    <{foreach key=name item=value from=$per_page.query}><input type="hidden" name="<{$name|escape}>" value="<{$value|escape}>"><{/foreach}>
    <{if $per_page.shown}><span><bdi><{$per_page.shown|escape}></bdi></span><{/if}>
    <label><{$smarty.const._AM_SYSTEM_PER_PAGE}>
        <select name="limit" onchange="this.form.submit()">
            <{foreach item=number from=$per_page.choices}><option value="<{$number}>"<{if $number == $per_page.limit}> selected<{/if}>><{$number}></option><{/foreach}>
        </select></label>
    <noscript><button type="submit"><{$smarty.const._AM_SYSTEM_PER_PAGE_SHOW}></button></noscript>
</form>
<{/if}>
