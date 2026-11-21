<{if $xoBlocks.canvas_right}>
    <div class="col-md-3 xoops-side-blocks">
        <{foreach item=block from=$xoBlocks.canvas_right|default:null}>
            <aside>
                <{if $block.title}><h4 class="block-title"><{$block.title}></h4><{/if}>
                <{if $xoops_isadmin|default:false}><a class="toolbar-block-edit btn btn-sm btn-warning" style="display:none" href="<{xoAppUrl 'modules/system/admin.php?fct=blocksadmin&op=edit&bid='}><{$block.id}>" title="<{$smarty.const.THEME_TOOLBAR_EDIT_THIS_BLOCK|default:'Edit this block'}>"><span class="fa-solid fa-pen-to-square"></span></a><{/if}>
                <{$block.content}>
            </aside>
        <{/foreach}>
    </div>
<{/if}>
