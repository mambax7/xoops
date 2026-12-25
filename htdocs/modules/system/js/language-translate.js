/**
 * System > Languages > Translate: saves a text with its button, with Ctrl+Enter, or when its field is left.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    var table = document.getElementById('language-translate');
    if (!table || !window.fetch) {
        return;
    }
    var pending = 0;
    var queue = Promise.resolve(); // one after another, each answer brings the next token
    var latest = new Map(); // number of the last change by row
    var stored = new Map(); // text by row that is saved, or on its way
    var confirmed = new Map(); // text by row that the server has for sure

    function show(row, state) {
        var message = row.querySelector('[data-message]');
        message.dataset.message = state;
        message.textContent = table.dataset[state];
    }

    function changed(row) {
        var field = row.querySelector('textarea');
        return field.value !== (stored.has(row) ? stored.get(row) : field.defaultValue);
    }

    function refresh(row) {
        var open = changed(row);
        row.querySelector('[data-save]').disabled = !open;
        if (open) {
            show(row, 'unsaved');
        } else {
            row.querySelector('[data-message]').textContent = '';
        }
    }

    function save(row) {
        if (changed(row)) {
            send(row, 'save');
        }
    }

    function send(row, action) {
        var field = row.querySelector('textarea');
        var message = row.querySelector('[data-message]');
        var value = action === 'save' ? field.value : '';
        var typed = field.value;
        var current = (latest.get(row) || 0) + 1;
        latest.set(row, current);
        stored.set(row, typed);
        row.querySelector('[data-save]').disabled = true;
        show(row, 'saving');
        ++pending;
        // The text stays in its field, and the button can try again.
        function failed(reason) {
            if (latest.get(row) === current) {
                // After a refusal the old text is still there. After a lost connection nobody knows.
                if (!reason) {
                    confirmed.set(row, null);
                }
                stored.set(row, reason ? (confirmed.has(row) ? confirmed.get(row) : field.defaultValue) : null);
                row.querySelector('[data-save]').disabled = false;
                // The reason belongs to the text that was sent, not to a newer one in the field.
                show(row, field.value === typed ? 'failed' : 'unsaved');
                if (reason && field.value === typed) {
                    message.textContent = reason;
                }
            }
        }
        queue = queue.then(function () {
            return fetch(table.dataset.url, {
                method: 'POST',
                credentials: 'same-origin',
                // A stalled connection must not hold up the texts behind it.
                signal: window.AbortSignal && AbortSignal.timeout ? AbortSignal.timeout(30000) : undefined,
                keepalive: value.length < 5000, // a link can be the reason for leaving the field; browsers limit the size
                body: new URLSearchParams({
                    translation_action: action,
                    XOOPS_TOKEN_REQUEST: table.dataset.token,
                    locale: table.dataset.locale,
                    dirname: table.dataset.dirname,
                    domain: row.dataset.domain,
                    msg_key: row.dataset.key,
                    value: value
                })
            });
        }).then(function (response) {
            return response.json();
        }).then(function (answer) {
            if (!answer.ok) {
                failed(answer.message || table.dataset.failed);
                return;
            }
            var status = row.querySelector('[data-status]');
            table.dataset.token = answer.token;
            status.dataset.status = answer.status;
            status.textContent = table.getAttribute('data-status-' + answer.status);
            row.querySelector('[data-reset]').hidden = !answer.replaced;
            confirmed.set(row, answer.value);
            if (latest.get(row) !== current) {
                return; // an answer of an earlier change is not shown
            }
            stored.set(row, answer.value);
            if (field.value === typed) {
                field.value = answer.value;
                show(row, 'saved');
            } else {
                refresh(row); // the field has a newer text by now
            }
        }).catch(function () {
            failed('');
        }).then(function () {
            --pending;
        });
    }

    // Leaving the page would drop a change that is not sent yet.
    window.addEventListener('beforeunload', function (event) {
        if (pending > 0 || Array.prototype.some.call(table.querySelectorAll('[data-save]:not([disabled])'), function (button) {
            return changed(button.closest('tr'));
        })) {
            event.preventDefault();
        }
    });

    table.addEventListener('input', function (event) {
        if (event.target.matches('textarea')) {
            refresh(event.target.closest('tr'));
        }
    });
    table.addEventListener('change', function (event) {
        if (event.target.matches('textarea')) {
            save(event.target.closest('tr'));
        }
    });
    table.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && (event.ctrlKey || event.metaKey) && event.target.matches('textarea')) {
            event.preventDefault();
            save(event.target.closest('tr'));
        }
    });
    table.addEventListener('click', function (event) {
        // Leaving the field has already saved the text, unless it failed.
        if (event.target.matches('[data-save]')) {
            save(event.target.closest('tr'));
        } else if (event.target.matches('[data-reset]')) {
            send(event.target.closest('tr'), 'reset');
        }
    });
});
