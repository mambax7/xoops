/**
 * System > Languages > Translate: saves a text when its field is left.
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
    var queues = new Map(); // the changes of one text are sent one after another

    function send(row, action) {
        var field = row.querySelector('textarea');
        var message = row.querySelector('[data-message]');
        var value = field.value;
        message.textContent = table.dataset.saving;
        ++pending;
        queues.set(row, (queues.get(row) || Promise.resolve()).then(function () {
            return fetch('admin.php?fct=languages', {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true, // a link can be the reason for leaving the field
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
                message.textContent = answer.message || table.dataset.failed;
                return;
            }
            var status = row.querySelector('[data-status]');
            table.dataset.token = answer.token;
            status.dataset.status = answer.status;
            status.textContent = table.getAttribute('data-status-' + answer.status);
            row.querySelector('[data-reset]').hidden = !answer.replaced;
            if (field.value === value) { // the field can have a newer text by now
                field.value = answer.value;
            }
            message.textContent = table.dataset.saved;
        }).catch(function () {
            message.textContent = table.dataset.failed;
        }).then(function () {
            --pending;
        }));
    }

    // Leaving the page would drop a change that is not sent yet.
    window.addEventListener('beforeunload', function (event) {
        if (pending > 0) {
            event.preventDefault();
        }
    });

    table.addEventListener('change', function (event) {
        if (event.target.matches('textarea')) {
            send(event.target.closest('tr'), 'save');
        }
    });
    table.addEventListener('click', function (event) {
        if (event.target.matches('[data-reset]')) {
            send(event.target.closest('tr'), 'reset');
        }
    });
});
