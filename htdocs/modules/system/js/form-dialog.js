/**
 * Entry forms in a window above the list.
 *
 * <dialog class="xo-form-dialog" id="my-form" aria-label="Title">...</dialog> holds the form.
 * Anything with data-xo-dialog="my-form" opens it, and so does a link to #my-form.
 * data-xo-open opens it with the page, for example after an error; data-xo-open="changed" says that the form
 * already holds something that was typed.
 *
 * <a href="...edit page..." data-xo-edit="my-form"> shows a form of that page in a window: "my-form" is the id of the
 * form there, or of an element around it. Without JavaScript and in a new tab, the link opens the page.
 *
 * A click outside, the X and Escape close the window. If something was typed, a question comes first.
 *
 * @license GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
(function () {
    'use strict';

    const pristine = new WeakMap();
    let pressedOutside = false;
    let loading = null;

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
        // a form that is still on its way comes too late
        loading?.abort();
        addHead(dialog);
        dialog.showModal();
        if (!pristine.has(dialog)) {
            pristine.set(dialog, dialog.dataset.xoOpen === 'changed' ? '' : contents(dialog));
        }
        dialog.querySelector('form :is(input:not([type="hidden"], [readonly]), select, textarea)')?.focus();
    }

    function discard(dialog) {
        dialog.querySelectorAll('form').forEach(function (form) {
            // a button named "reset" hides form.reset()
            HTMLFormElement.prototype.reset.call(form);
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

    // The other windows leave the page for that time: names and ids of their forms are often the same.
    function showEdit(part, page) {
        const form = part.matches('form') ? part : part.querySelector('form');
        const check = 'xoopsFormValidate_' + form.getAttribute('id');
        const before = window[check];
        const others = [...document.querySelectorAll('.xo-form-dialog')].map(function (other) {
            const place = document.createComment('');
            other.replaceWith(place);
            return [place, other];
        });
        const dialog = document.createElement('dialog');
        dialog.className = 'xo-form-dialog';
        dialog.setAttribute('aria-label', form.querySelector('th[colspan="2"]')?.textContent.trim() || '');
        dialog.append(part, ...[...page.scripts].filter((script) => script.textContent.includes('function ' + check + '(')));
        // a script from another page runs only as a new one
        dialog.querySelectorAll('script').forEach(function (script) {
            const copy = document.createElement('script');
            [...script.attributes].forEach((attribute) => copy.setAttribute(attribute.name, attribute.value));
            copy.textContent = script.textContent;
            script.replaceWith(copy);
        });
        // "Cancel" goes back one page, here it closes the window
        dialog.querySelectorAll('[onclick*="history."]').forEach(function (cancel) {
            cancel.removeAttribute('onclick');
            cancel.addEventListener('click', (event) => leave(dialog, event));
        });
        dialog.addEventListener('close', function (event) {
            if (event.target === dialog) {
                dialog.remove();
                others.forEach(([place, other]) => place.replaceWith(other));
                window[check] = before;
            }
        });
        // a theme gives its buttons and fields only to the content of the page
        (document.querySelector('.content-wrapper') || document.body).append(dialog);
        open(dialog);
    }

    async function edit(link) {
        if (link.hasAttribute('aria-busy')) {
            return;
        }
        // only the last click counts
        loading?.abort();
        const request = loading = new AbortController();
        link.setAttribute('aria-busy', 'true');
        let part = null;
        let page = null;
        try {
            const answer = await fetch(link.href, {credentials: 'same-origin', signal: request.signal});
            if (answer.ok) {
                page = new DOMParser().parseFromString(await answer.text(), 'text/html');
                part = page.getElementById(link.dataset.xoEdit);
            }
        } catch {
            // the page itself shows what is wrong
        }
        link.removeAttribute('aria-busy');
        if (request.signal.aborted) {
            return;
        }
        if (part && (part.matches('form') || part.querySelector('form'))) {
            showEdit(part, page);
        } else {
            location.assign(link.href);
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
        const editor = event.target.closest('a[data-xo-edit]');
        if (editor) {
            if (!event.ctrlKey && !event.metaKey && !event.shiftKey) {
                event.preventDefault();
                edit(editor);
            }
        } else if (opener && document.getElementById(opener.dataset.xoDialog)) {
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