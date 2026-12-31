<!-- Header -->
<{include file="db:system_header.tpl"}>
<script type="text/javascript">
    IMG_ON = '<{xoAdminIcons 'success.png'}>';
    IMG_OFF = '<{xoAdminIcons 'cancel.png'}>';
</script>
<!-- Buttons -->
<{if isset($type) && $type == 's'}>
    <div class="xo-buttons xo-page-actions">
        <button id="xo-addavatar-btn" class="ui-corner-all tooltip" onclick='location="admin.php?fct=avatars&amp;op=multiupload"'
                title="<{$smarty.const._AM_SYSTEM_AVATAR_MULTIUPLOAD}>">
            <img src="<{xoAdminIcons 'add.png'}>" alt="<{$smarty.const._AM_SYSTEM_AVATAR_MULTIUPLOAD}>"/>
            <{$smarty.const._AM_SYSTEM_AVATAR_MULTIUPLOAD}>
        </button>
    </div>
<{/if}>
<{if !empty($view_cat)}>
    <div class="xo-buttons xo-page-actions">
        <button type="button" class="ui-corner-all tooltip" data-xo-dialog="xo-avatar-add" title="<{$smarty.const._AM_SYSTEM_AVATAR_ADD}>">
            <img src="<{xoAdminIcons 'add.png'}>" alt=""/>
            <{$smarty.const._AM_SYSTEM_AVATAR_ADD}>
        </button>
    </div>
    <!-- Display Avatar header for switch between system & custom category -->
    <table class="outer" cellspacing="1">
        <thead>
        <tr>
            <th class="txtcenter"><{$smarty.const._AM_SYSTEM_AVATAR_SYSTEM}></th>
            <th class="txtcenter"><{$smarty.const._AM_SYSTEM_AVATAR_CUSTOM}></th>
        </tr>
        </thead>
        <tbody>
        <tr class="odd">
            <td class="txtcenter">
                <a class="tooltip" href="admin.php?fct=avatars&amp;op=listavt&amp;type=s" title="<{$smarty.const._AM_SYSTEM_AVATAR_SYSTEM}>">
                    <img src="<{xoAdminIcons 'avatar_system.png'}>" alt="<{$smarty.const._AM_SYSTEM_AVATAR_SYSTEM}>"/>
                </a>

                <div class="spacer"><{$smarty.const._AM_SYSTEM_AVATAR_SYSTEM}>&nbsp;:&nbsp;<strong><{$count_system}></strong></div>
            </td>
            <td class="txtcenter">
                <a class="tooltip" href="admin.php?fct=avatars&amp;op=listavt&amp;type=c" title="<{$smarty.const._AM_SYSTEM_AVATAR_CUSTOM}>">
                    <img src="<{xoAdminIcons 'avatar_custom.png'}>" alt="<{$smarty.const._AM_SYSTEM_AVATAR_CUSTOM}>"/>
                </a>

                <div class="spacer"><{$smarty.const._AM_SYSTEM_AVATAR_CUSTOM}>&nbsp;:&nbsp;<strong><{$count_custom}></strong></div>
            </td>
        </tr>
        </tbody>
    </table>
    <br>
<{/if}>
<!-- Display Avatar list for each category -->
<{if !empty($avatars_list)}>
    <{if !empty($per_page)}><{include file=$per_page.template}><{/if}>
    <{foreach item=avatar from=$avatars_list|default:null}>
        <div class="floatleft">
            <div class="ui-corner-all xo-thumb txtcenter">
                <div class="xo-thumbimg">
                    <img class="tooltip" src="<{$xoops_url}>/uploads/<{$avatar.avatar_file|escape}>"
                         alt="<{$avatar.avatar_name}>" title="<{$avatar.avatar_name}>"/>
                </div>
                <div class="xo-actions txtcenter">
                    <div class="spacer bold"><{$avatar.avatar_name}></div>
                    <img id="loading_avt<{$avatar.avatar_id}>" src="images/spinner.gif" style="display:none;" title="<{$smarty.const._AM_SYSTEM_LOADING}>"
                         alt="<{$smarty.const._AM_SYSTEM_LOADING}>"/><img class="tooltip" id="avt<{$avatar.avatar_id}>"
                                                                          onclick="system_setStatus( { fct: 'avatars', op: 'display', avatar_id: <{$avatar.avatar_id}> }, 'avt<{$avatar.avatar_id}>', 'admin.php' )"
                                                                          src="<{if !empty($avatar.avatar_display)}><{xoAdminIcons 'success.png'}><{else}><{xoAdminIcons 'cancel.png'}><{/if}>"
                                                                          alt="<{$smarty.const._IMGDISPLAY}>" title="<{$smarty.const._IMGDISPLAY}>"/>
                    <{if isset($avatar.type) &&  $avatar.type == 'c'}>
                        <a href="<{$xoops_url}>/modules/profile/userinfo.php?uid=<{$avatar.user}>" title="<{$smarty.const._AM_SYSTEM_AVATAR_USERS}>">
                            <img src="<{xoAdminIcons 'edit.png'}>" alt="<{$smarty.const._AM_SYSTEM_AVATAR_USERS}>"/>
                        </a>
                    <{else}>
                        <img class="cursorhelp tooltip" src="<{xoAdminIcons 'forum.png'}>" alt="<{$avatar.count}> <{$smarty.const._AM_SYSTEM_AVATAR_USERS}>"
                             title="<{$avatar.count}> <{$smarty.const._AM_SYSTEM_AVATAR_USERS}>"/>
                    <{/if}>
                    <a class="tooltip" href="admin.php?fct=avatars&amp;op=edit&amp;avatar_id=<{$avatar.avatar_id}>" title="<{$smarty.const._EDIT}>">
                        <img src="<{xoAdminIcons 'edit.png'}>" alt="<{$smarty.const._EDIT}>"/>
                    </a>
                    <a class="tooltip" href="admin.php?fct=avatars&amp;op=delfile&amp;avatar_id=<{$avatar.avatar_id}>" title="<{$smarty.const._DELETE}>">
                        <img src="<{xoAdminIcons 'delete.png'}>" alt="<{$smarty.const._DELETE}>"/>
                    </a>
                </div>
            </div>
        </div>
    <{/foreach}>
    <!-- Display Avatars navigation -->
    <div class="clear">&nbsp;</div>
    <{if !empty($nav_menu)}>
        <div class="xo-pagenav floatright"><{$nav_menu}></div>
        <div class="clear spacer"></div>
    <{/if}>
<{/if}>

<{if !empty($multiupload)}>
    <div class="xo-buttons xo-page-actions">
        <button id="xo-addavatar-btn" class="ui-corner-all tooltip" onclick='location="admin.php?fct=avatars&amp;op=listavt&amp;type=s"'
                title="<{$smarty.const._AM_SYSTEM_AVATAR_SYSTEM}>">
            <img src="<{xoAdminIcons 'view.png'}>" alt="<{$smarty.const._AM_SYSTEM_AVATAR_SYSTEM}>"/>
            <{$smarty.const._AM_SYSTEM_AVATAR_SYSTEM}>
        </button>
    </div>
    <{include file="db:system_trigger_uploads.tpl"}>
    <h2><{$smarty.const._AM_SYSTEM_AVATAR_SYSTEM}></h2>
    <div id="fine-uploader-manual-trigger"></div>
    <div><{$smarty.const._IMGMAXSIZE}> <{$imgcat_maxsize}></div>
    <div><{$smarty.const._IMGMAXWIDTH}> <{$imgcat_maxwidth}></div>
    <div><{$smarty.const._IMGMAXHEIGHT}> <{$imgcat_maxheight}></div>
    <!-- Your code to create an instance of Fine Uploader and bind to the DOM/template
    ====================================================================== -->
    <script>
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
                    maxHeight: <{$imgcat_maxheight}>,
                    maxWidth: <{$imgcat_maxwidth}>
                },
                sizeLimit: <{$imgcat_maxsize}>
            },
            autoUpload: false,
            callbacks: {
            onError: function(id, name, errorReason, xhrOrXdr) {
                 console.log(qq.format("Error uploading {}.  Reason: {}", name, errorReason));
             }
         },
        debug: <{$fineup_debug}>
        });

        qq(document.getElementById("trigger-upload")).attach("click", function() {
            manualUploader.uploadStoredFiles();
        });
    </script>
<{/if}>

<!-- Display Avatar form (add,edit) -->
<{if !empty($form) && !empty($view_cat)}>
<dialog class="xo-form-dialog" id="xo-avatar-add" aria-labelledby="xo-avatar-add-title">
    <div class="xo-form-dialog-head">
        <h4 id="xo-avatar-add-title"><{$smarty.const._AM_SYSTEM_AVATAR_ADD}></h4>
        <button type="button" data-xo-close aria-label="<{$smarty.const._CLOSE|escape}>" title="<{$smarty.const._CLOSE|escape}>">&times;</button>
    </div>
    <{$form}>
</dialog>
<{elseif !empty($form)}>
    <div class="spacer"><{$form}></div>
<{/if}>
<!-- Display Avatar images on edit page -->
