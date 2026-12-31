/**
 * Entry forms in a window above the list.
 *
 * <dialog class="xo-form-dialog" id="my-form" aria-label="Title">...</dialog> holds the form.
 * Anything with data-xo-dialog="my-form" opens it, and so does a link to #my-form.
 * data-xo-open opens it with the page, for example after an error; data-xo-open="changed" says that the form
 * already holds something that was typed.
 *
 * A click outside, the X and Escape close the window. If something was typed, a question comes first.
 *
 * @license GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
(function () {
    'use strict';

    const pristine = new WeakMap();
    let pressedOutside = false;

    function texts() {
        const own = document.getElementById('xo-dialog-texts');
        return Object.assign({close: 'Close', ask: 'Discard what you entered?', discard: 'Discard', keep: 'Keep editing'}, own ? own.dataset : {});
    }

    function button(text, action) {
        const part = document.createElement('button');
        part.type = 'button';
        part.textContent = text;
        part.addEventListener('click', action);
        return part;
    }

    function contents(dialog) {
        return JSON.stringify([...dialog.querySelectorAll('form')].map(function (form) {
            return [...new FormData(form)].map(([name, value]) => [name, value instanceof File ? value.name : value]);
        }));
    }

    function isOutside(dialog, event) {
        const box = dialog.getBoundingClientRect();
        return event.target === dialog
            && (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom);
    }

    function addHead(dialog) {
        if (dialog.querySelector(':scope > .xo-form-dialog-head')) {
            return;
        }
        const head = document.createElement('div');
        const title = document.createElement('h4');
        const close = button('\u00d7', () => leave(dialog));
        head.className = 'xo-form-dialog-head';
        title.textContent = dialog.getAttribute('aria-label') || '';
        close.title = texts().close;
        close.setAttribute('aria-label', close.title);
        head.append(title, close);
        dialog.prepend(head);
    }

    function open(dialog) {
        if (!(dialog instanceof HTMLDialogElement) || !dialog.matches('.xo-form-dialog') || dialog.open) {
            return;
        }
        addHead(dialog);
        dialog.showModal();
        if (!pristine.has(dialog)) {
            pristine.set(dialog, dialog.dataset.xoOpen === 'changed' ? '' : contents(dialog));
        }
        dialog.querySelector('form :is(input:not([type="hidden"], [readonly]), select, textarea)')?.focus();
    }

    function discard(dialog) {
        dialog.querySelectorAll('form').forEach(function (form) {
            form.reset();
            // switches, pictures and lists that follow a field
            form.querySelectorAll('select, input:checked').forEach((field) => field.dispatchEvent(new Event('change', {bubbles: true})));
        });
        pristine.set(dialog, contents(dialog));
        dialog.close();
    }

    // The question stands where the mouse is; without a mouse it stands in the middle.
    function ask(dialog, event) {
        const words = texts();
        const question = document.createElement('dialog');
        const text = document.createElement('p');
        const keep = button(words.keep, () => question.close());
        question.className = 'xo-discard-dialog';
        text.id = 'xo-discard-text';
        text.textContent = words.ask;
        question.setAttribute('aria-labelledby', text.id);
        question.append(text, button(words.discard, function () {
            question.close();
            discard(dialog);
        }), keep);
        question.addEventListener('click', (click) => isOutside(question, click) && question.close());
        question.addEventListener('close', () => question.remove());
        dialog.append(question);
        question.showModal();
        keep.focus();
        if (event && event.clientX) {
            const box = question.getBoundingClientRect();
            question.style.margin = '0';
            question.style.left = Math.max(8, Math.min(event.clientX - 40, innerWidth - box.width - 8)) + 'px';
            question.style.top = Math.max(8, Math.min(event.clientY - box.height + 24, innerHeight - box.height - 8)) + 'px';
        }
    }

    function leave(dialog, event) {
        if (contents(dialog) === pristine.get(dialog)) {
            dialog.close();
        } else {
            ask(dialog, event);
        }
    }

    function openFromAddress() {
        open(document.getElementById(location.hash.slice(1)));
    }

    document.addEventListener('pointerdown', function (event) {
        const dialog = event.target;
        pressedOutside = dialog instanceof HTMLDialogElement && isOutside(dialog, event);
    }, true);

    document.addEventListener('click', function (event) {
        const opener = event.target.closest('[data-xo-dialog]');
        if (opener && document.getElementById(opener.dataset.xoDialog)) {
            // the same link in a new tab still opens the page of the form
            if (!event.ctrlKey && !event.metaKey && !event.shiftKey) {
                event.preventDefault();
                open(document.getElementById(opener.dataset.xoDialog));
            }
        } else if (pressedOutside && event.target.matches('.xo-form-dialog') && isOutside(event.target, event)) {
            leave(event.target, event);
        }
    });

    // Escape. A file field also sends "cancel", that one is not meant.
    document.addEventListener('cancel', function (event) {
        if (event.target.matches('.xo-form-dialog')) {
            event.preventDefault();
            leave(event.target);
        }
    }, true);

    // Without the #name in the address, the same link opens the window again.
    document.addEventListener('close', function (event) {
        if (event.target.id && location.hash === '#' + event.target.id) {
            history.replaceState(null, '', location.pathname + location.search);
        }
    }, true);

    window.addEventListener('hashchange', openFromAddress);
    document.addEventListener('DOMContentLoaded', function () {
        open(document.querySelector('dialog[data-xo-open]'));
        openFromAddress();
    });
}());