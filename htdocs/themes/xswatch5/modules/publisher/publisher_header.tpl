<{if isset($publisher_display_breadcrumb)}>
    <!-- Do not display breadcrumb if you are on indexpage, or you do not want to display the module name -->
    <{if $module_home or $categoryPath}>
        <ol class="breadcrumb">
            <{if isset($module_home)}>
                <li class="breadcrumb-item<{if empty($categoryPath)}> active<{/if}>" dir="auto"><{$module_home}></li>
            <{/if}>
            <{if !empty($categoryPath)}>
                <{if !$categoryPath|strstr:'<li>'}>
                    <{assign var=categoryPath value="<li>$categoryPath</li>"}>
                <{/if}>
                <{$categoryPath|replace:'<li>':'<li dir="auto" class="breadcrumb-item">'}>
            <{/if}>
        </ol>
    <{/if}>
<{/if}>

<{if !empty($title_and_welcome) && !empty($lang_mainintro)}>
    <div class="p-3 bg-body-tertiary border rounded">
        <{$lang_mainintro}>
    </div>
<{/if}>
