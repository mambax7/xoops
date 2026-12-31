/**
 * Entry forms in a window above the list.
 *
 * <button type="button" data-xo-dialog="my-form"> opens <dialog class="xo-form-dialog" id="my-form">,
 * a link to #my-form does the same. data-xo-open on the dialog opens it with the page, for example after an error.
 * The window closes with data-xo-close or Escape and keeps what was typed.
 *
 * @license GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
(function () {
    'use strict';

    function open(dialog) {
        if (!(dialog instanceof HTMLDialogElement) || dialog.open) {
            return;
        }
        dialog.showModal();
        const field = dialog.querySelector('form :is(input:not([type="hidden"], [readonly]), select, textarea)');
        if (field) {
            field.focus();
        }
    }

    function openFromAddress() {
        open(document.getElementById(location.hash.slice(1)));
    }

    document.addEventListener('click', function (event) {
        const opener = event.target.closest('[data-xo-dialog]');
        if (opener) {
            open(document.getElementById(opener.dataset.xoDialog));
        } else if (event.target.closest('[data-xo-close]')) {
            event.target.closest('dialog').close();
        }
    });

    // Without the #name in the address, the same link opens the window again.
    document.addEventListener('close', function (event) {
        if (location.hash === '#' + event.target.id) {
            history.replaceState(null, '', location.pathname + location.search);
        }
    }, true);

    window.addEventListener('hashchange', openFromAddress);
    document.addEventListener('DOMContentLoaded', function () {
        open(document.querySelector('dialog[data-xo-open]'));
        openFromAddress();
    });
}());
