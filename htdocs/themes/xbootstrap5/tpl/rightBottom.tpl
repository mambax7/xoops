<{if $xoBlocks.page_bottomright}>
    <aside class="col-sm-4 col-md-4">
        <{foreach item=block from=$xoBlocks.page_bottomright|default:null}>
            <div class="xoops-bottom-blocks">
                <{if $block.title}><h4><{$block.title}></h4><{/if}>
                <{if $xoops_isadmin|default:false}><a class="toolbar-block-edit btn btn-sm btn-warning" style="display:none" href="<{xoAppUrl 'modules/system/admin.php?fct=blocksadmin&op=edit&bid='}><{$block.id}>" title="<{$smarty.const.THEME_TOOLBAR_EDIT_THIS_BLOCK|default:'Edit this block'}>"><span class="fa-solid fa-pen-to-square"></span></a><{/if}>
                <{$block.content}>
            </div>
        <{/foreach}>
    </aside>
<{/if}>
