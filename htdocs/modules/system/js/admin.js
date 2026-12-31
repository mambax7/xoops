/**
 * Administration function
 *
 * LICENSE
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * @copyright   (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license     GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package     system
 */

/**
 * Change the status of an item (avatar, userrank, smilies) ajax post request
 *
 * Exemple:
 * setStatus( {fct:'avatars', op:'display', avatar_id:1, avatar_display:0}, 'avt1', 'admin.php' )
 *
 * @author   MusS
 *
 * @array   data    store of data
 * @string  img     id of image
 * @file    file    file to call
 */

$(document).ready(function () {

// Cache selectors for performance
    const $helpView = $("a.help_view");
    const $helpHide = $("a.help_hide");
    const $helpPanel = $("div#xo-system-help");

    $(document).on('click', 'a.help_view', function(e) {
        e.preventDefault();
        $helpPanel.slideToggle(1000);
        $helpView.addClass('hidden');
        $helpHide.removeClass('hidden');
    });

    $(document).on('click', 'a.help_hide', function(e) {
        e.preventDefault();
        $helpPanel.slideToggle(1000);
        $helpHide.addClass('hidden');
        $helpView.removeClass('hidden');
    });




    if ('function' == typeof($("").tablesorter)) {
        // Banners
        $("#xo-bannerslist-sorter").tablesorter({sortList: [[0, 0]], headers: {5: {sorter: false}}});
        $("#xo-bannersfinish-sorter").tablesorter({sortList: [[0, 0]], headers: {6: {sorter: false}}});
        $("#xo-bannersclient-sorter").tablesorter({sortList: [[0, 0]], headers: {4: {sorter: false}}});
        // Comments
        $("#xo-comment-sorter").tablesorter({sortList: [[2, 0]], headers: {1: {sorter: false}, 7: {sorter: false}}});
        // Groups
        $("#xo-group-sorter").tablesorter({sortList: [[0, 0]], headers: {4: {sorter: false}}});
        // User Rank
        $("#xo-rank-sorter").tablesorter({sortList: [[0, 0]], headers: {4: {sorter: false}, 5: {sorter: false}}});
        // Users
        $("#xo-users-sorter").tablesorter({sortList: [[2, 0]], headers: {0: {sorter: false}, 1: {sorter: false}, 7: {sorter: false}}});
        // Smilies
        $("#xo-smilies-sorter").tablesorter({sortList: [[0, 0]], headers: {1: {sorter: false}, 3: {sorter: false}, 4: {sorter: false}}});
    }

    var c = system_readCookie('xoopsModsView');
    if (c) system_switchModsView(c);

});

function system_displayHelp() {
    $("div.panel_button").click(function () {
        $("div#panel").animate({
                height: "500px"
            })
            .animate({
                height: "400px"
            }, "fast");
        $("div.panel_button").toggle();

    });

    $("div#hide_button").click(function () {
        $("div#panel").animate({
            height: "0px"
        }, "fast");


    });
}

function _refreshToken(html, $tokenInput) {
    if (html?.includes('<input') && $tokenInput.length) {
        const $newToken = $('<div>').html(html).find('input[name="XOOPS_TOKEN_REQUEST"]').first();
        if ($newToken.length) {
            $tokenInput.val($newToken.val());
        }
    }
}

function system_setStatus(data, img, file) {
    const $img = $('img#' + img);
    // One request at a time: a click in the meantime is carried out when the first one is stored.
    if ($img.data('saving')) {
        $img.data('again', !$img.data('again'));
        return;
    }
    $img.data('saving', true);
    // The page was written with the state at that time. After a click, the icon knows better.
    const turnOn = $img.attr('src') !== IMG_ON;
    if ('visible' in data) {
        data.visible = turnOn ? 1 : 0;
    }
    const $form = $('form[name="moduleadmin"]');
    let $tokenInput = $form.length
        ? $form.find("input[name='XOOPS_TOKEN_REQUEST']").first()
        : $("input[name='XOOPS_TOKEN_REQUEST']").first();
    // Fall back to any token on the page (e.g. the control-panel footer token)
    // when the module-admin form does not carry one.
    if (!$tokenInput.length) {
        $tokenInput = $("input[name='XOOPS_TOKEN_REQUEST']").first();
    }
    if ($tokenInput.length) {
        data[$tokenInput.attr('name')] = $tokenInput.val();
    }
    // Post request
    $.post(file, data)
        .done(function (response) {
            _refreshToken(response, $tokenInput);
            $img.hide();
            $('#loading_' + img).show();
            setTimeout(function () {
                $('#loading_' + img).hide();
                $img.fadeIn('fast');
            }, 500);
            // Change image src
            $img.attr('src', turnOn ? IMG_ON : IMG_OFF);
        })
        .fail(function (jqXHR) {
            _refreshToken(jqXHR.responseText, $tokenInput);
            $img.removeData('again');
        })
        .always(function () {
            const again = $img.data('again');
            $img.removeData('saving').removeData('again');
            if (again) {
                system_setStatus(data, img, file);
            }
        });
}

/**
 * Opens a window with information, at once and without an effect.
 *
 * A second click on the same icon, a click outside the window or the key Escape closes it.
 *
 * Example:
 * display_dialog(id, true, true, 'slide', 'slide', 240, 450)
 *
 * @author Kraven30
 *
 * @param {number|string} id       the window is the element with the id "dialog" + id
 * @param {boolean}       bgiframe not used, kept for older templates
 * @param {boolean}       modal    not used, kept for older templates
 * @param {string}        hide     not used, kept for older templates
 * @param {string}        show     not used, kept for older templates
 * @param {number|string} height
 * @param {number}        width
 */
function display_dialog(id, bgiframe, modal, hide, show, height, width) {
    const dialog = $("#dialog" + id);
    const outside = "click.xoDialog" + id;

    if (dialog.hasClass("ui-dialog-content") && dialog.dialog("isOpen")) {
        dialog.dialog("close");
        return;
    }
    dialog.dialog({
        height: height,
        minHeight: 0,
        width: Math.min(width, $(window).width() - 20),
        open: function () {
            dialog.find("input[readonly]").first().trigger("focus").trigger("select");
            // not for the click that opens the window
            setTimeout(function () {
                $(document).on(outside, function (event) {
                    if (!dialog.dialog("widget")[0].contains(event.target)) {
                        dialog.dialog("close");
                    }
                });
            });
        },
        close: function () {
            $(document).off(outside);
        }
    });
    dialog.dialog("open");
}

/**
 * Copies the text of the field before a button.
 *
 * @param {HTMLButtonElement} button its attribute data-copied has the text to show afterwards
 */
function xo_copy(button) {
    var field = button.parentNode.querySelector("input"), text = button.querySelector("span");
    var done = function () {
        if (!button.dataset.label) {
            button.dataset.label = text.textContent;
        }
        text.textContent = button.dataset.copied;
        clearTimeout(button.xoTimer);
        button.xoTimer = setTimeout(function () {
            text.textContent = button.dataset.label;
        }, 2000);
    };
    // Browsers offer the clipboard only to pages with https and on localhost.
    var select = function () {
        field.focus();
        field.select();
        if (document.execCommand("copy")) {
            done();
        }
    };
    if (window.isSecureContext && navigator.clipboard) {
        navigator.clipboard.writeText(field.value).then(done, select);
    } else {
        select();
    }
}

function xo_toggle(object) {
    $(object).toggle();
}

function fadeOut(object) {
    $(object).fadeOut('slow');
}

function fadeIn(object) {
    $(object).fadeIn('slow');
}

/**
 * Display select groups
 *
 * @author  Kraven30
 * @Example changeDisplay (value, option ,display_id);
 */
function changeDisplay(value, option, display_id) {
    if (value == option) {
        document.getElementById(display_id).style.display = "";
    } else {
        document.getElementById(display_id).style.display = "none";
        document.getElementById('selgroups').style.display = "none";
    }
}

/**
 * Display block preview
 *
 * @author  MusS
 * @Example blocks_preview();
 */
function blocks_preview() {
    var queryString = $('#blockform').formSerialize();

    $.post('admin.php?type=preview', queryString,
        function (reponse, textStatus) {
            if (textStatus == 'success') {
                $("#xo-preview-block").html(reponse);
                $("#xo-preview-dialog").dialog({modal: true});
                if (!$("#xo-preview-dialog").dialog('isOpen')) {
                    $("#xo-preview-dialog").dialog({
                        modal: modal,
                        hide: true,
                        show: true,
                        autoOpen: false
                    });
                    $("#xo-preview-dialog").dialog("open");
                }
            }
        });
}

/**
 * Synchronise user post
 *
 * @author  Kraven30
 */
function xoAdminToken() {
    var $t = $("input[name='XOOPS_TOKEN_REQUEST']").first();
    return $t.length ? $t.val() : '';
}
function display_post(uid) {
    $('#display_post_' + uid).hide();
    $("#loading_" + uid).show();
    $.ajax({
        type: "POST",
        url: "./admin/users/jquery.php",
        data: "op=display_post&uid=" + uid + "&XOOPS_TOKEN_REQUEST=" + encodeURIComponent(xoAdminToken()),
        success: function (msg) {
            $('#display_post_' + uid).html(msg);
            $('#loading_' + uid).hide();
            $("#display_post_" + uid).fadeIn('fast');
        }
    });
}
function system_switchModsView(c) {
    switch (c) {
        case 'large':
        default:
            system_moduleLargeView();
            break;
        case 'list':
            system_moduleListView();
            break;
    }
}

function system_moduleLargeView() {
    $('.xo-logonormal').fadeIn('fast');
    $('.xo-mods').addClass('hide');
    $('.xo-modsimages').removeClass('xo-actions');

    system_eraseCookie('xoopsModsView');
    system_createCookie('xoopsModsView', 'large', 365);
}

function system_moduleListView() {
    $('.xo-logonormal').fadeOut('fast');
    $('.xo-mods').removeClass('hide');
    $('.xo-modsimages').addClass('xo-actions');

    system_eraseCookie('xoopsModsView');
    system_createCookie('xoopsModsView', 'list', 365);
}

// cookie functions http://www.quirksmode.org/js/cookies.html
function system_createCookie(name, value, days) {
    if (days) {
        var date = new Date();
        date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
        var expires = "; expires=" + date.toGMTString();
    }
    else var expires = "";
    document.cookie = name + "=" + value + expires + ";path=/;samesite=Lax;";
}
function system_readCookie(name) {
    var nameEQ = name + "=";
    var ca = document.cookie.split(';');
    for (var i = 0; i < ca.length; i++) {
        var c = ca[i];
        while (c.charAt(0) == ' ') c = c.substring(1, c.length);
        if (c.indexOf(nameEQ) == 0) return c.substring(nameEQ.length, c.length);
    }
    return null;
}
function system_eraseCookie(name) {
    system_createCookie(name, "", -1);
}
// /cookie functions
