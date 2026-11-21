<{* Administration menu — xTailwind2 theme (DaisyUI nested details/summary) *}>
<{* Include only when $xoops_isadmin. Font Awesome is injected site-wide by the core header. *}>
<li>
    <details class="dropdown dropdown-end">
        <summary class="btn btn-ghost rounded-full px-4 text-sm font-medium">
            <span class="fa-solid fa-screwdriver-wrench"></span> <{$smarty.const.MENUS_ADMIN|default:'Administration'}>
        </summary>
        <ul class="menu dropdown-content z-50 mt-3 w-72 rounded-3xl border border-base-300/80 bg-base-100/95 p-3 text-base-content shadow-2xl backdrop-blur-xl">
            <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'admin.php'}>"><span class="fa-solid fa-gauge"></span> <{$smarty.const.MENUS_ADMIN|default:'Administration'}></a></li>
            <li><a class="rounded-2xl px-3 py-2" href="#" onclick="xtw2ToggleBlockEdits(); return false;"><span class="fa-solid fa-edit"></span> <{$smarty.const.THEME_TOOLBAR_SHOW_BLOCK_EDIT|default:'Block Edits'}></a></li>

            <li>
                <details>
                    <summary class="rounded-2xl px-3 py-2"><span class="fa-solid fa-wrench"></span> <{$smarty.const.THEME_TOOLBAR_SETTINGS|default:'Settings'}></summary>
                    <ul class="min-w-max">
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=preference'}>"><span class="fa-solid fa-list-check"></span> <{$smarty.const.THEME_TOOLBAR_SYSTEM_CONFIG|default:'System Configuration'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=preferences'}>"><span class="fa-solid fa-wrench"></span> <{$smarty.const.THEME_TOOLBAR_PREFERENCES|default:'Preferences'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=preferences&op=showmod&mod=1'}>"><span class="fa-solid fa-gear"></span> <{$smarty.const.THEME_TOOLBAR_SYSTEM_MODULE|default:'System Module'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=preferences&op=show&confcat_id=1'}>"><span class="fa-solid fa-rectangle-list"></span> <{$smarty.const.THEME_TOOLBAR_GENERAL_SETTINGS|default:'General Settings'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=menus'}>"><span class="fa-solid fa-bars"></span> <{$smarty.const.THEME_TOOLBAR_MENUS|default:'Menus'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=languages'}>"><span class="fa-solid fa-language"></span> <{$smarty.const.THEME_TOOLBAR_LANGUAGES|default:'Languages'}></a></li>
                    </ul>
                </details>
            </li>

            <li>
                <details>
                    <summary class="rounded-2xl px-3 py-2"><span class="fa-solid fa-screwdriver-wrench"></span> <{$smarty.const.THEME_TOOLBAR_TOOLS|default:'Tools'}></summary>
                    <ul class="min-w-max">
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php'}>"><span class="fa-solid fa-list-check"></span> <{$smarty.const.THEME_TOOLBAR_SYSTEM_OPTIONS|default:'System Options'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=modulesadmin'}>"><span class="fa-solid fa-rectangle-list"></span> <{$smarty.const.THEME_TOOLBAR_MODULES|default:'Modules'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=blocksadmin'}>"><span class="fa-solid fa-object-ungroup"></span> <{$smarty.const.THEME_TOOLBAR_BLOCKS|default:'Blocks'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=tplsets'}>"><span class="fa-solid fa-file"></span> <{$smarty.const.THEME_TOOLBAR_TEMPLATES|default:'Templates'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=maintenance'}>"><span class="fa-solid fa-wrench"></span> <{$smarty.const.THEME_TOOLBAR_MAINTENANCE|default:'Maintenance'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=preferences&op=show&confcat_id=1#debug_mode'}>"><span class="fa-solid fa-bug-slash"></span> <{$smarty.const.THEME_TOOLBAR_DEBUGMODE|default:'Debug Mode'}></a></li>
                        <{if isset($xoops_dirname) && $xoops_dirname neq '' && $xoops_dirname neq 'system'}>
                            <li><a class="rounded-2xl px-3 py-2" href="<{$xoops_url}>/modules/<{$xoops_dirname|escape}>/admin/index.php"><span class="fa-solid fa-hand-point-up"></span> <{$smarty.const.THEME_TOOLBAR_THIS_MODULE|default:'This Module'}></a></li>
                        <{/if}>
                    </ul>
                </details>
            </li>

            <li>
                <details>
                    <summary class="rounded-2xl px-3 py-2"><span class="fa-solid fa-users"></span> <{$smarty.const.THEME_TOOLBAR_USER_TOOLS|default:'User'}></summary>
                    <ul class="min-w-max">
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=users'}>"><span class="fa-solid fa-user"></span> <{$smarty.const.THEME_TOOLBAR_USERS|default:'Users'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=groups'}>"><span class="fa-solid fa-users"></span> <{$smarty.const.THEME_TOOLBAR_GROUPS|default:'Groups'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=userrank'}>"><span class="fa-solid fa-sort-amount-desc"></span> <{$smarty.const.THEME_TOOLBAR_RANKS|default:'Ranks'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=findusers'}>"><span class="fa-solid fa-magnifying-glass"></span> <{$smarty.const.THEME_TOOLBAR_FIND|default:'Find'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=mailusers'}>"><span class="fa-solid fa-envelope"></span> <{$smarty.const.THEME_TOOLBAR_MAIL|default:'Mail'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=comments'}>"><span class="fa-solid fa-comment"></span> <{$smarty.const.THEME_TOOLBAR_COMMENTS|default:'Comments'}></a></li>
                    </ul>
                </details>
            </li>

            <li>
                <details>
                    <summary class="rounded-2xl px-3 py-2"><span class="fa-solid fa-image"></span> <{$smarty.const.THEME_TOOLBAR_IMAGE_TOOLS|default:'Image'}></summary>
                    <ul class="min-w-max">
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=images'}>"><span class="fa-solid fa-image"></span> <{$smarty.const.THEME_TOOLBAR_IMAGES|default:'Images'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=avatars'}>"><span class="fa-solid fa-user"></span> <{$smarty.const.THEME_TOOLBAR_AVATARS|default:'Avatars'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=smilies'}>"><span class="fa-solid fa-thumbs-up"></span> <{$smarty.const.THEME_TOOLBAR_SMILIES|default:'Smilies'}></a></li>
                        <li><a class="rounded-2xl px-3 py-2" href="<{xoAppUrl 'modules/system/admin.php?fct=banners'}>"><span class="fa-solid fa-chart-line"></span> <{$smarty.const.THEME_TOOLBAR_BANNERS|default:'Banners'}></a></li>
                    </ul>
                </details>
            </li>
        </ul>
    </details>
</li>

<script>
    // The theme hides .toolbar-block-edit until an ancestor carries .toolbar-edit-on
    // (see css/input.css). The inline fallback covers builds whose compiled
    // styles.css predates that rule.
    function xtw2ToggleBlockEdits() {
        var on = document.body.classList.toggle('toolbar-edit-on');
        document.querySelectorAll('.toolbar-block-edit').forEach(function (el) {
            el.style.display = on ? '' : 'none';
        });
    }
</script>
