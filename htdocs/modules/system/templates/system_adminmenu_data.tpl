<{* Administration menu — shared DATA only, no markup.
   Defines $xoAdminMenuTop and $xoAdminMenuGroups for any renderer to loop over.
   Include this, never edit a renderer, when adding or changing an entry.

   Item keys:
     label  resolved text
     icon   Font Awesome class (the core header loads Font Awesome on every page)
     path   URL relative to $xoops_url, or '' for the Block Edits toggle
     action optional JS handler name instead of a link
*}>

<{assign var='xoAdminMenuTop' scope='parent' value=[
    ['label' => $smarty.const.MENUS_ADMIN|default:'Administration',
     'icon'  => 'fa-gauge',
     'path'  => 'admin.php'],
    ['label'  => $smarty.const.THEME_TOOLBAR_SHOW_BLOCK_EDIT|default:'Block Edits',
     'icon'   => 'fa-edit',
     'path'   => '',
     'action' => 'xoToggleBlockEdits']
]}>

<{assign var='xoAdminMenuTools' value=[
    ['label' => $smarty.const.THEME_TOOLBAR_SYSTEM_OPTIONS|default:'System Options',
     'icon' => 'fa-list-check',      'path' => 'modules/system/admin.php'],
    ['label' => $smarty.const.THEME_TOOLBAR_MODULES|default:'Modules',
     'icon' => 'fa-rectangle-list',  'path' => 'modules/system/admin.php?fct=modulesadmin'],
    ['label' => $smarty.const.THEME_TOOLBAR_BLOCKS|default:'Blocks',
     'icon' => 'fa-object-ungroup',  'path' => 'modules/system/admin.php?fct=blocksadmin'],
    ['label' => $smarty.const.THEME_TOOLBAR_TEMPLATES|default:'Templates',
     'icon' => 'fa-file',            'path' => 'modules/system/admin.php?fct=tplsets'],
    ['label' => $smarty.const.THEME_TOOLBAR_MAINTENANCE|default:'Maintenance',
     'icon' => 'fa-wrench',          'path' => 'modules/system/admin.php?fct=maintenance'],
    ['label' => $smarty.const.THEME_TOOLBAR_DEBUGMODE|default:'Debug Mode',
     'icon' => 'fa-bug-slash',       'path' => 'modules/system/admin.php?fct=preferences&op=show&confcat_id=1#debug_mode']
]}>

<{* "This Module" only makes sense outside the System module itself *}>
<{if isset($xoops_dirname) && $xoops_dirname neq '' && $xoops_dirname neq 'system'}>
    <{append var='xoAdminMenuTools' value=[
        'label' => $smarty.const.THEME_TOOLBAR_THIS_MODULE|default:'This Module',
        'icon'  => 'fa-hand-point-up',
        'path'  => 'modules/'|cat:$xoops_dirname|cat:'/admin/index.php'
    ]}>
<{/if}>

<{assign var='xoAdminMenuGroups' scope='parent' value=[
    ['label' => $smarty.const.THEME_TOOLBAR_SETTINGS|default:'Settings',
     'icon'  => 'fa-wrench',
     'items' => [
        ['label' => $smarty.const.THEME_TOOLBAR_SYSTEM_CONFIG|default:'System Configuration',
         'icon' => 'fa-list-check',     'path' => 'modules/system/admin.php?fct=preference'],
        ['label' => $smarty.const.THEME_TOOLBAR_PREFERENCES|default:'Preferences',
         'icon' => 'fa-wrench',         'path' => 'modules/system/admin.php?fct=preferences'],
        ['label' => $smarty.const.THEME_TOOLBAR_SYSTEM_MODULE|default:'System Module',
         'icon' => 'fa-gear',           'path' => 'modules/system/admin.php?fct=preferences&op=showmod&mod=1'],
        ['label' => $smarty.const.THEME_TOOLBAR_GENERAL_SETTINGS|default:'General Settings',
         'icon' => 'fa-rectangle-list', 'path' => 'modules/system/admin.php?fct=preferences&op=show&confcat_id=1'],
        ['label' => $smarty.const.THEME_TOOLBAR_MENUS|default:'Menus',
         'icon' => 'fa-bars',           'path' => 'modules/system/admin.php?fct=menus'],
        ['label' => $smarty.const.THEME_TOOLBAR_LANGUAGES|default:'Languages',
         'icon' => 'fa-language',       'path' => 'modules/system/admin.php?fct=languages'],
        ['label' => $smarty.const._AM_SYSTEM_SNAPSHOT|default:'Support Snapshot',
         'icon' => 'fa-stethoscope',    'path' => 'modules/system/admin.php?fct=snapshot']
     ]],
    ['label' => $smarty.const.THEME_TOOLBAR_TOOLS|default:'Tools',
     'icon'  => 'fa-screwdriver-wrench',
     'items' => $xoAdminMenuTools],
    ['label' => $smarty.const.THEME_TOOLBAR_USER_TOOLS|default:'User',
     'icon'  => 'fa-users',
     'items' => [
        ['label' => $smarty.const.THEME_TOOLBAR_USERS|default:'Users',
         'icon' => 'fa-user',              'path' => 'modules/system/admin.php?fct=users'],
        ['label' => $smarty.const.THEME_TOOLBAR_GROUPS|default:'Groups',
         'icon' => 'fa-users',             'path' => 'modules/system/admin.php?fct=groups'],
        ['label' => $smarty.const.THEME_TOOLBAR_RANKS|default:'Ranks',
         'icon' => 'fa-sort-amount-desc',  'path' => 'modules/system/admin.php?fct=userrank'],
        ['label' => $smarty.const.THEME_TOOLBAR_FIND|default:'Find',
         'icon' => 'fa-magnifying-glass',  'path' => 'modules/system/admin.php?fct=findusers'],
        ['label' => $smarty.const.THEME_TOOLBAR_MAIL|default:'Mail',
         'icon' => 'fa-envelope',          'path' => 'modules/system/admin.php?fct=mailusers'],
        ['label' => $smarty.const.THEME_TOOLBAR_COMMENTS|default:'Comments',
         'icon' => 'fa-comment',           'path' => 'modules/system/admin.php?fct=comments']
     ]],
    ['label' => $smarty.const.THEME_TOOLBAR_IMAGE_TOOLS|default:'Image',
     'icon'  => 'fa-image',
     'items' => [
        ['label' => $smarty.const.THEME_TOOLBAR_IMAGES|default:'Images',
         'icon' => 'fa-image',       'path' => 'modules/system/admin.php?fct=images'],
        ['label' => $smarty.const.THEME_TOOLBAR_AVATARS|default:'Avatars',
         'icon' => 'fa-user',        'path' => 'modules/system/admin.php?fct=avatars'],
        ['label' => $smarty.const.THEME_TOOLBAR_SMILIES|default:'Smilies',
         'icon' => 'fa-thumbs-up',   'path' => 'modules/system/admin.php?fct=smilies'],
        ['label' => $smarty.const.THEME_TOOLBAR_BANNERS|default:'Banners',
         'icon' => 'fa-chart-line',  'path' => 'modules/system/admin.php?fct=banners']
     ]]
]}>
