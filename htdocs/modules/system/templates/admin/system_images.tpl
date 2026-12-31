<!-- Header -->
<{include file="db:system_header.tpl"}>
<!-- Buttons -->
<div class="xo-buttons xo-page-actions">
    <{if !empty($imagecat_form)}>
        <button type="button" id="xo-addcat-btn" class="ui-corner-all tooltip" data-xo-dialog="xo-category-add"
                title="<{$smarty.const._AM_SYSTEM_IMAGES_ADDCAT}>">
            <img src="<{xoAdminIcons 'add.png'}>" alt="<{$smarty.const._AM_SYSTEM_IMAGES_ADDCAT}>"/>
            <{$smarty.const._AM_SYSTEM_IMAGES_ADDCAT}>
        </button>
    <{/if}>
    <{if !empty($image_form)}>
        <button type="button" id="xo-addimg-btn" class="ui-corner-all tooltip" data-xo-dialog="xo-images-add"
                title="<{$smarty.const._AM_SYSTEM_IMAGES_ADDIMG}>">
            <img src="<{xoAdminIcons 'add.png'}>" alt="<{$smarty.const._AM_SYSTEM_IMAGES_ADDIMG}>"/>
            <{$smarty.const._AM_SYSTEM_IMAGES_ADDIMG}>
        </button>
    <{/if}>
    <{if !empty($listimg)}>
        <button id="xo-addavatar-btn" class="ui-corner-all tooltip" onclick='location="admin.php?fct=images&amp;op=multiupload&amp;imgcat_id=<{$imgcat_id}>"'
                title="<{$smarty.const._AM_SYSTEM_IMAGES_MULTIUPLOAD}>">
            <img src="<{xoAdminIcons 'add.png'}>" alt="<{$smarty.const._AM_SYSTEM_IMAGES_MULTIUPLOAD}>"/>
            <{$smarty.const._AM_SYSTEM_IMAGES_MULTIUPLOAD}>
        </button>
    <{/if}>
</div>
<!-- Category List -->
<{if empty($edit_form) && empty($listimg) && empty($multiupload)}>
    <table class="outer" cellspacing="1">
        <thead>
        <tr>
            <th><{$smarty.const._AM_SYSTEM_IMAGES_NAME}></th>
            <th><{$smarty.const._AM_SYSTEM_IMAGES_NBIMAGES}></th>
            <th><{$smarty.const._AM_SYSTEM_IMAGES_MAXSIZE}></th>
            <th><{$smarty.const._AM_SYSTEM_IMAGES_MAXWIDTH}></th>
            <th><{$smarty.const._AM_SYSTEM_IMAGES_MAXHEIGHT}></th>
            <th><{$smarty.const._AM_SYSTEM_IMAGES_DISPLAY}></th>
            <th><{$smarty.const._AM_SYSTEM_IMAGES_ACTIONS}></th>
        </tr>
        </thead>
        <tbody>
        <{foreach item=cat from=$cat_img|default:null}>
            <tr class="<{cycle values='odd, even'}> txtcenter">
                <td>
                    <a class="tooltip" href="admin.php?fct=images&amp;op=listimg&amp;imgcat_id=<{$cat.id}>" title="<{$smarty.const._AM_SYSTEM_IMAGES_VIEW}>">
                        <{$cat.name}>
                    </a>
                </td>
                <td><{$cat.count}></td>
                <td><{$cat.maxsize}></td>
                <td><{$cat.maxwidth}></td>
                <td><{$cat.maxheight}></td>
                <td class="xo-actions"><img id="loading_cat<{$cat.id}>" src="./images/spinner.gif" style="display:none;"
                                            alt="<{$smarty.const._AM_SYSTEM_LOADING}>"/><img class="cursorpointer tooltip" id="cat<{$cat.id}>"
                                                                                             onclick="system_setStatus( { fct: 'images', op: 'display_cat', imgcat_id: <{$cat.id}> }, 'cat<{$cat.id}>', 'admin.php' )"
                                                                                             src="<{if $cat.display}><{xoAdminIcons 'success.png'}><{else}><{xoAdminIcons 'cancel.png'}><{/if}>"
                                                                                             alt=""
                                                                                             title="<{if $cat.display}><{$smarty.const._AM_SYSTEM_IMAGES_OFF}><{else}><{$smarty.const._AM_SYSTEM_IMAGES_ON}><{/if}>"/>
                </td>
                <td class="xo-actions txtcenter">
                    <a class="tooltip" href="admin.php?fct=images&amp;op=listimg&amp;imgcat_id=<{$cat.id}>" title="<{$smarty.const._AM_SYSTEM_IMAGES_VIEW}>">
                        <img src="<{xoAdminIcons 'display.png'}>" alt="<{$smarty.const._AM_SYSTEM_IMAGES_VIEW}>"/></a>
                    <{if isset($xoops_isadmin)}>
                        <a class="tooltip" href="admin.php?fct=images&amp;op=editcat&amp;imgcat_id=<{$cat.id}>" title="<{$smarty.const._EDIT}>">
                            <img src="<{xoAdminIcons 'edit.png'}>" alt="<{$smarty.const._EDIT}>"/></a>
                        <a class="tooltip" href="admin.php?fct=images&amp;op=delcat&amp;imgcat_id=<{$cat.id}>" title="<{$smarty.const._DELETE}>">
                            <img src="<{xoAdminIcons 'delete.png'}>" alt=""/></a>
                    <{/if}>
                </td>
            </tr>
        <{/foreach}>
        <{if empty($cat_img)}>
            <tr>
                <td class="txtcenter bold odd" colspan="7"><{$smarty.const._AM_SYSTEM_IMAGES_NOCAT}></td>
            </tr>
        <{/if}>
        </tbody>
    </table>
    <!-- Nav menu -->
    <{if !empty($nav_menu)}>
        <div class="xo-avatar-pagenav floatright"><{$nav_menu}></div>
        <div class="clear spacer"></div>
    <{/if}>
<{/if}>
<{if !empty($images)}>
    <{if !empty($per_page)}><{include file=$per_page.template}><{/if}>
    <!-- Image list -->
    <div>
        <{foreach item=img from=$images|default:null}>
            <div class="floatleft">
                <div class="ui-corner-all xo-thumb txtcenter">
                    <div class="xo-thumbimg">
                        <img class="tooltip" src="<{$xoops_url}>/image.php?id=<{$img.image_id}>&amp;width=120&amp;height=120" alt="<{$img.image_nicename}>"
                             title="<{$img.image_nicename}>" loading="lazy" style="max-width:120px; max-height:120px;"/>
                    </div>
                    <div class="xo-actions txtcenter">
                        <div class="spacer bold"><{$img.image_nicename}></div>
						<img id="loading_img<{$img.image_id}>" src="./images/spinner.gif" style="display:none;" alt="<{$smarty.const._AM_SYSTEM_LOADING}>"/>
						<img class="cursorpointer tooltip" id="img<{$img.image_id}>"
							onclick="system_setStatus( { fct: 'images', op: 'display_img', image_id: '<{$img.image_id}>' }, 'img<{$img.image_id}>', 'admin.php' )"
							src="<{if $img.image_display}><{xoAdminIcons 'success.png'}><{else}><{xoAdminIcons 'cancel.png'}><{/if}>"
							alt="<{$smarty.const._IMGDISPLAY}>" title="<{$smarty.const._IMGDISPLAY}>"/>
						<{if empty($db_store)}>
							<a class="lightbox tooltip" href="<{$xoops_upload_url}>/<{$img.image_name}>" title="<{$smarty.const._PREVIEW}>">
						<{else}>
							<a class="lightbox tooltip" href="<{$xoops_url}>/image.php?id=<{$img.image_id}>" title="<{$smarty.const._PREVIEW}>">
						<{/if}>
						<img src="<{xoAdminIcons 'display.png'}>" alt="<{$smarty.const._AM_SYSTEM_IMAGES_VIEW}>"/></a>
						<a class="tooltip" href="admin.php?fct=images&amp;op=editimg&amp;image_id=<{$img.image_id}>" title="<{$smarty.const._EDIT}>"><img src="<{xoAdminIcons 'edit.png'}>" alt="<{$smarty.const._EDIT}>"/></a>
                        <a class="tooltip" href="admin.php?fct=images&amp;op=delfile&amp;image_id=<{$img.image_id}>" title="<{$smarty.const._DELETE}>"><img src="<{xoAdminIcons 'delete.png'}>" alt="<{$smarty.const._DELETE}>"/></a>
						<button type="button" class="xo-icon-button tooltip" onclick="display_dialog(<{$img.image_id}>, true, true, 'slide', 'slide', 'auto', 620);" title="<{$smarty.const._AM_SYSTEM_IMAGES_URL}>"><img src="<{xoAdminIcons 'url.png'}>" alt="<{$smarty.const._AM_SYSTEM_IMAGES_URL}>"/></button>
                    </div>
                </div>
            </div>
            <div id="dialog<{$img.image_id}>" title="<{$img.image_nicename}>" style='display:none;'>
                <div class="xo-copy">
                    <input type="text" readonly aria-label="<{$smarty.const._AM_SYSTEM_IMAGES_ADDRESS|escape}>" value="<{if empty($db_store)}><{$xoops_upload_url}>/<{$img.image_name|escape}><{else}><{$xoops_url}>/image.php?id=<{$img.image_id}><{/if}>">
                    <button type="button" onclick="xo_copy(this)" data-copied="<{$smarty.const._AM_SYSTEM_COPIED|escape}>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 9h11v11H9zM5 15H4V4h11v1"/></svg><span role="status"><{$smarty.const._AM_SYSTEM_COPY}></span></button>
                </div>
            </div>
        <{/foreach}>
        <div class="clear"></div>
    </div>
    <{if !empty($nav_menu)}>
        <div class="xo-avatar-pagenav floatright"><{$nav_menu}></div>
        <div class="clear spacer"></div>
    <{/if}>
<{/if}>

<!-- Add Image form -->
<{if !empty($image_form)}>
<dialog class="xo-form-dialog" id="xo-images-add" aria-labelledby="xo-images-add-title">
    <div class="xo-form-dialog-head">
        <h4 id="xo-images-add-title"><{$image_form.title}></h4>
        <button type="button" data-xo-close aria-label="<{$smarty.const._CLOSE|escape}>" title="<{$smarty.const._CLOSE|escape}>">&times;</button>
    </div>
    <{$image_form.javascript}>
    <form name="<{$image_form.name}>" id="<{$image_form.name}>" action="<{$image_form.action}>" method="<{$image_form.method}>"
            <{$image_form.extra}> >
        <table class="outer">
            <{foreach item=element from=$image_form.elements|default:null}>
                <{if isset($element.hidden) && $element.hidden != true && !empty($element.body)}>
                    <tr>
                        <td class="odd aligntop">
                            <div class="spacer bold"><{$element.caption|default:''}><{if !empty($element.required)}><span class="red">&nbsp;*</span><{/if}></div>
                            <{if !empty($element.description)}>
                                <div class="spacer"><{$element.description|default:''}></div>
                            <{/if}>
                        </td>
                        <td class="even"><{$element.body}></td>
                    </tr>
                <{else}>
                    <{$element.body}>
                <{/if}>
            <{/foreach}>
        </table>
    </form>
</dialog>
<{/if}>
<!-- Add Category form -->
<{if !empty($imagecat_form)}>
<dialog class="xo-form-dialog" id="xo-category-add" aria-labelledby="xo-category-add-title">
    <div class="xo-form-dialog-head">
        <h4 id="xo-category-add-title"><{$imagecat_form.title}></h4>
        <button type="button" data-xo-close aria-label="<{$smarty.const._CLOSE|escape}>" title="<{$smarty.const._CLOSE|escape}>">&times;</button>
    </div>
    <{$imagecat_form.javascript}>
    <form name="<{$imagecat_form.name}>" id="<{$imagecat_form.name}>" action="<{$imagecat_form.action}>" method="<{$imagecat_form.method}>"
            <{$imagecat_form.extra}> >
        <table class="outer">
            <{foreach item=element from=$imagecat_form.elements|default:null}>
                <{if isset($element.hidden) && $element.hidden != true && !empty($element.body)}>
                    <tr>
                        <td class="odd aligntop">
                            <div class="spacer bold"><{$element.caption|default:''}><{if !empty($element.required)}><span class="red">&nbsp;*</span><{/if}></div>
                            <{if !empty($element.description)}>
                                <div class="spacer"><{$element.description|default:''}></div>
                            <{/if}>
                        </td>
                        <td class="even"><{$element.body}></td>
                    </tr>
                <{else}>
                    <{$element.body}>
                <{/if}>
            <{/foreach}>
        </table>
    </form>
</dialog>
<{/if}>
<{if !empty($multiupload)}>
    <div class="clear"></div>
    <{include file="db:system_trigger_uploads.tpl"}>
    <h2><{$imgcat_name}></h2>
    <div id="fine-uploader-manual-trigger"></div>
    <div><{$smarty.const._IMGMAXSIZE}> <{$imgcat_maxsize}></div>
    <div><{$smarty.const._IMGMAXWIDTH}> <{$imgcat_maxwidth}></div>
    <div><{$smarty.const._IMGMAXHEIGHT}> <{$imgcat_maxheight}></div>
    <!-- Your code to create an instance of Fine Uploader and bind to the DOM/template
    ====================================================================== -->
    <script>
        var imgcat_maxheight = "<{$imgcat_maxheight}>";
        var imgcat_maxwidth = "<{$imgcat_maxwidth}>";
        var imgcat_maxsize = "<{$imgcat_maxsize}>";
        var fineup_debug = "<{$fineup_debug}>";

        var manualUploader = new qq.FineUploader({
            element: document.getElementById('fine-uploader-manual-trigger'),
            template: 'qq-template-manual-trigger',
            request: {
                endpoint: '<{$xoops_url}>/ajaxfineupload.php',
                params: {
                    "Authorization": "<{$jwt}>"
                }
            },
            text: {
                formatProgress: "<{$smarty.const._FORMATPROGRESS|escape:'javascript'}>",
                failUpload: "<{$smarty.const._FAILUPLOAD|escape:'javascript'}>",
                waitingForResponse: "<{$smarty.const._WAITINGFORRESPONSE|escape:'javascript'}>",
                paused: "<{$smarty.const._PAUSED|escape:'javascript'}>"
            },
            messages: {
                typeError: "<{$smarty.const._TYPEERROR|escape:'javascript'}>",
                sizeError: "<{$smarty.const._SIZEERROR|escape:'javascript'}>",
                minSizeError: "<{$smarty.const._MINSIZEERROR|escape:'javascript'}>",
                emptyError: "<{$smarty.const._EMPTYERROR|escape:'javascript'}>",
                noFilesError: "<{$smarty.const._NOFILESERROR|escape:'javascript'}>",
                tooManyItemsError: "<{$smarty.const._TOOMANYITEMSERROR|escape:'javascript'}>",
                maxHeightImageError: "<{$smarty.const._MAXHEIGHTIMAGEERROR|escape:'javascript'}>",
                maxWidthImageError: "<{$smarty.const._MAXWIDTHIMAGEERROR|escape:'javascript'}>",
                minHeightImageError: "<{$smarty.const._MINHEIGHTIMAGEERROR|escape:'javascript'}>",
                minWidthImageError: "<{$smarty.const._MINWIDTHIMAGEERROR|escape:'javascript'}>",
                retryFailTooManyItems: "<{$smarty.const._RETRYFAILTOOMANYITEMS|escape:'javascript'}>",
                onLeave: "<{$smarty.const._ONLEAVE|escape:'javascript'}>",
                unsupportedBrowserIos8Safari: "<{$smarty.const._UNSUPPORTEDBROWSERIOS8SAFARI|escape:'javascript'}>"
            },
            thumbnails: {
                placeholders: {
                    waitingPath: '<{$xoops_url}>/media/fine-uploader/placeholders/waiting-generic.png',
                    notAvailablePath: '<{$xoops_url}>/media/fine-uploader/placeholders/not_available-generic.png'
                }
            },
            validation: {
                acceptFiles: ['image/jpeg', 'image/gif', 'image/png'],
                allowedExtensions: ['jpeg', 'jpg', 'png', 'gif'],
                image: {
                    maxHeight: imgcat_maxheight,
                    maxWidth: imgcat_maxwidth
                },
                sizeLimit: imgcat_maxsize
            },
            autoUpload: false,
            callbacks: {
            onError: function(id, name, errorReason, xhrOrXdr) {
                 console.log(qq.format("Error uploading {}.  Reason: {}", name, errorReason));
             }
         },
            debug: fineup_debug
        });
        qq(document.getElementById("trigger-upload")).attach("click", function() {
            manualUploader.uploadStoredFiles();
        });
    </script>
<{/if}>
<!-- Edit form image -->
<{if !empty($edit_form)}>
    <div id="xo-images-add" class="">
        <{$edit_thumbs}>
        <br>
        <{$edit_form.javascript}>
        <form name="<{$edit_form.name}>" id="<{$edit_form.name}>" action="<{$edit_form.action}>" method="<{$edit_form.method}>"
                <{$edit_form.extra}> >
            <table class="outer">
                <tr>
                    <th colspan="2"><{$edit_form.title}></th>
                </tr>
                <{foreach item=element from=$edit_form.elements|default:null}>
                    <{if isset($element.hidden) && $element.hidden != true && !empty($element.body)}>
                        <tr>
                            <td class="odd aligntop">
                                <div class="spacer bold"><{$element.caption|default:''}><{if !empty($element.required)}><span class="red">&nbsp;*</span><{/if}></div>
                                <{if !empty($element.description)}>
                                    <div class="spacer"><{$element.description|default:''}></div>
                                <{/if}>
                            </td>
                            <td class="even"><{$element.body}></td>
                        </tr>
                    <{else}>
                        <{$element.body}>
                    <{/if}>
                <{/foreach}>
            </table>
        </form>
    </div>
<{/if}>
<script type="text/javascript">
    IMG_ON = "<{xoAdminIcons 'success.png'}>";
    IMG_OFF = "<{xoAdminIcons 'cancel.png'}>";

    $('.lightbox').lightBox({
        imageLoading: 'language/<{if isset($xoops_language)}><{$xoops_language}><{else}>english<{/if}>/images/lightbox-ico-loading.gif',
        imageBtnClose: 'language/<{if isset($xoops_language)}><{$xoops_language}><{else}>english<{/if}>/images/lightbox-btn-close.gif',
        imageBtnNext: 'language/<{if isset($xoops_language)}><{$xoops_language}><{else}>english<{/if}>/images/lightbox-btn-next.gif',
        imageBtnPrev: 'language/<{if isset($xoops_language)}><{$xoops_language}><{else}>english<{/if}>/images/lightbox-btn-prev.gif',
        imageBlank: 'language/<{if isset($xoops_language)}><{$xoops_language}><{else}>english<{/if}>/images/lightbox-blank.gif'
    });


</script>
