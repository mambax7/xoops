<!-- theme.tpl (XOOPS + Bootstrap 5 layout example) -->

<!DOCTYPE html>
<html lang="<{$xoops_langcode}>" dir="<{$xoops_text_direction|default:'ltr'}>" data-theme="light" data-bs-theme="light">
<head>
    <{assign var=theme_name value=$xoTheme->folderName}>
    <meta charset="<{$xoops_charset}>">
    <meta name="keywords" content="<{$xoops_meta_keywords}>">
    <meta name="description" content="<{$xoops_meta_description}>">
    <meta name="robots" content="<{$xoops_meta_robots}>">
    <meta name="rating" content="<{$xoops_meta_rating}>">
    <meta name="author" content="<{$xoops_meta_author}>">
    <meta name="generator" content="XOOPS">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script>
        (function() {
            var stored = null;
            try { stored = localStorage.getItem('theme'); } catch (e) {}
            var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            var theme = stored || (prefersDark ? 'dark' : 'light');
            document.documentElement.setAttribute('data-theme', theme);
            document.documentElement.setAttribute('data-bs-theme', theme);
        })();
    </script>
    <!-- Owl Carousel Assets -->
    <link href="<{xoImgUrl}>js/owl/assets/owl.carousel.css" rel="stylesheet">
    <link href="<{xoImgUrl}>js/owl/assets/owl.theme.default.css" rel="stylesheet">

    <link href="<{$xoops_url}>/favicon.ico" rel="shortcut icon">
    <{if $xoops_is_rtl|default:false}>
    <link rel="stylesheet" type="text/css" href="<{xoAppUrl 'media/bootstrap5/css/bootstrap.rtl.min.css'}>">
    <{else}>
    <link rel="stylesheet" type="text/css" href="<{xoAppUrl 'media/bootstrap5/css/bootstrap.min.css'}>">
    <{/if}>
    <link rel="stylesheet" type="text/css" href="<{xoImgUrl}>css/xoops.css">
    <link rel="stylesheet" type="text/css" href="<{xoImgUrl}>css/reset.css">

<{*    <link rel="stylesheet" type="text/css" href="<{xoImgUrl}>css/style.css" >*}>
<{*    <link rel="stylesheet" type="text/css" href="<{xoImgUrl}>css/modules/_contact.css">*}>
<{*    <link rel="stylesheet" type="text/css" href="<{xoImgUrl}>css/modules/_downloads.css">*}>
<{*    <link rel="stylesheet" type="text/css" href="<{xoImgUrl}>css/modules/_gallery.css">*}>

    <link rel="stylesheet" type="text/css" media="all" href="<{$xoops_themecss}>">
    <{if $xoops_rtl|default:false}>
    <link rel="stylesheet" type="text/css" media="all" href="<{xoImgUrl}>rtl.css">
    <{/if}>

    <link rel="stylesheet" type="text/css" media="screen" href="<{xoImgUrl}>css/scrollup.css">
    <link rel="stylesheet" type="text/css" media="screen" href="<{xoImgUrl}>css/headhesive.css">
    <!-- Multi-level Menu -->
    <link rel="stylesheet" type="text/css" href="<{xoImgUrl}>css/multilevelmenu.css">

    <link rel="stylesheet" type="text/css" href="<{xoAppUrl 'media/font-awesome7/css/fontawesome.min.css'}>">
    <link rel="stylesheet" type="text/css" href="<{xoAppUrl 'media/font-awesome7/css/solid.min.css'}>">
    <link rel="stylesheet" type="text/css" href="<{xoAppUrl 'media/font-awesome7/css/brands.min.css'}>">
    <link rel="stylesheet" type="text/css" href="<{xoAppUrl 'media/font-awesome7/css/v4-shims.min.css'}>">


    <link rel="alternate" type="application/rss+xml" title="" href="<{xoAppUrl 'backend.php'}>">

    <title><{if isset($xoops_dirname) && $xoops_dirname == "system"}><{$xoops_sitename}><{if !empty($xoops_pagetitle)}> - <{$xoops_pagetitle}><{/if}><{elseif !empty($xoops_pagetitle)}><{$xoops_pagetitle}> - <{$xoops_sitename}><{else}><{$xoops_sitename}><{/if}></title>

    <script src="<{$xoops_url}>/browse.php?Frameworks/jquery/jquery.js"></script>
    <script src="<{xoAppUrl 'media/bootstrap5/js/bootstrap.bundle.min.js'}>"></script>

    <{include file="$theme_name/tpl/shareaholic-script.tpl"}>

    <{$xoops_module_header}>
    <link rel="stylesheet" type="text/css" href="<{xoImgUrl}>css/dark-mode.css">

</head>
<body id="<{$xoops_dirname}>">

<{include file="$theme_name/tpl/nav-menu.tpl"}>
<{if isset($xoops_page) && $xoops_page == "index"}>
    <{include file="$theme_name/tpl/slider.tpl"}>
<{/if}>

<main class="container maincontainer pt-4">
<{*<main class="container maincontainer">*}>

    <button id="theme-toggle" class="btn btn-sm btn-outline-light position-fixed top-0 end-0 m-2 z-3">🌙</button>
    <div class="row">
        <aside class="col-md-3 xoops-side-blocks">
            <{foreach item=block from=$xoops_lblocks}>
                <div class="mb-4">
                    <h4 class="block-title"><{$block.title}></h4>
                    <{if $xoops_isadmin|default:false}><a class="toolbar-block-edit btn btn-sm btn-warning" style="display:none" href="<{xoAppUrl 'modules/system/admin.php?fct=blocksadmin&op=edit&bid='}><{$block.id}>" title="<{$smarty.const.THEME_TOOLBAR_EDIT_THIS_BLOCK|default:'Edit this block'}>"><span class="fa-solid fa-pen-to-square"></span></a><{/if}>
                    <div class="block-content"><{$block.content}></div>
                </div>
            <{/foreach}>
        </aside>

        <section class="<{if $xoops_rblocks}>col-md-6<{else}>col-md-9<{/if}>">
            <{if $xoBlocks.page_topcenter || $xoBlocks.page_topleft || $xoBlocks.page_topright}>
            <div class="row top-blocks">
                <{include file="$theme_name/tpl/centerBlock.tpl"}>
                <{include file="$theme_name/tpl/centerLeft.tpl"}>
                <{include file="$theme_name/tpl/centerRight.tpl"}>
            </div>
            <{/if}>
            <{$xoops_contents}>
        </section>

        <{if $xoops_rblocks}>
        <aside class="col-md-3 xoops-side-blocks">
            <{foreach item=block from=$xoops_rblocks}>
                <div class="mb-4">
                    <h4 class="block-title"><{$block.title}></h4>
                    <{if $xoops_isadmin|default:false}><a class="toolbar-block-edit btn btn-sm btn-warning" style="display:none" href="<{xoAppUrl 'modules/system/admin.php?fct=blocksadmin&op=edit&bid='}><{$block.id}>" title="<{$smarty.const.THEME_TOOLBAR_EDIT_THIS_BLOCK|default:'Edit this block'}>"><span class="fa-solid fa-pen-to-square"></span></a><{/if}>
                    <div class="block-content"><{$block.content}></div>
                </div>
            <{/foreach}>
        </aside>
        <{/if}>
    </div>
</main>

<{if $xoBlocks.page_bottomcenter || $xoBlocks.page_bottomright || $xoBlocks.page_bottomleft}>
    <div class="bottom-blocks">
        <div class="container">
            <div class="row">
                <{include file="$theme_name/tpl/leftBottom.tpl"}>

                <{include file="$theme_name/tpl/centerBottom.tpl"}>

                <{include file="$theme_name/tpl/rightBottom.tpl"}>
            </div>
        </div>
    </div>
    <!-- .bottom-blocks -->
<{/if}>


<{if $xoBlocks.footer_center || $xoBlocks.footer_right || $xoBlocks.footer_left}>
    <div class="footer-blocks">
        <div class="container">
            <div class="row">
                <{include file="$theme_name/tpl/leftFooter.tpl"}>

                <{include file="$theme_name/tpl/centerFooter.tpl"}>

                <{include file="$theme_name/tpl/rightFooter.tpl"}>
            </div>
        </div>
    </div>
    <!-- .footer-blocks -->
<{/if}>


<{*=============================  JS   ==================================*}>

<!-- 1. Plugins that require jQuery -->
<script src="<{xoImgUrl}>js/jquery.scrollUp.min.js"></script>
<script src="<{xoImgUrl}>js/masonry.pkgd.min.js"></script>
<script src="<{xoImgUrl}>js/imagesloaded.pkgd.min.js"></script>
<script src="<{xoImgUrl}>js/headhesive.min.js"></script>


<!-- 2. Your custom scripts (js.js etc.) -->

<script src="<{xoImgUrl}>js/theme-toggle.js"></script>
<script src="<{xoImgUrl}>js/js.js"></script>

<!-- 3. Inline scripts (AFTER all libraries) -->
<script>
    // Set options
    var options = {
        offset: '#stickyMenuHere',
        classes: {
            clone: 'adhesiveHeader--clone',
            stick: 'adhesiveHeader--stick',
            unstick: 'adhesiveHeader--unstick'
        }
    };
    // Initialise with options
    var adhesiveHeader = new Headhesive('.adhesiveHeader', options);
    // Headhesive destroy
    // adhesiveHeader.destroy();
</script>

<{if $xoBlocks.footer_all}>
    <div class="footer-blocks footer-blocks-all">
        <div class="container">
            <{foreach item=block from=$xoBlocks.footer_all|default:null}>
            <div class="xoops-footer-blocks">
                <{if $block.title}><h4><{$block.title}></h4><{/if}>
                <{$block.content}>
            </div>
            <{/foreach}>
        </div>
    </div>
<{/if}>
<footer class="footer mt-4">
    <h3>
        <{$xoops_slogan}>
        <a class="credits" href="https://xoops.org">XOOPS CMS</a>
    </h3>
</footer>

</body>
</html>
