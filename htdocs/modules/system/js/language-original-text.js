/**
 * System > Languages: shows the original text next to the replacement form.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    var form = document.querySelector('form[data-original-text]');
    if (!form || !window.fetch) {
        return;
    }
    var row = form.querySelector('[data-original-row]');
    var output = form.querySelector('[data-original-output]');
    var fields = ['locale', 'dirname', 'domain', 'msg_key'];
    var timer = 0;
    var latest = 0;

    function show() {
        var current = ++latest;
        if (form.elements.msg_key.value.trim() === '') {
            row.hidden = true;
            return;
        }
        var query = new URLSearchParams({fct: 'languages', original_text: '1'});
        fields.forEach(function (name) {
            query.set(name, form.elements[name].value);
        });
        fetch('admin.php?' + query.toString(), {credentials: 'same-origin'}).then(function (response) {
            if (!response.ok) {
                throw new Error(String(response.status));
            }
            return response.json();
        }).then(function (result) {
            if (current === latest) {
                output.textContent = result.text === null ? form.dataset.originalNone : result.text;
                row.hidden = false;
            }
        }).catch(function () {
            if (current === latest) {
                row.hidden = true;
            }
        });
    }

    fields.forEach(function (name) {
        ['input', 'change'].forEach(function (type) {
            form.elements[name].addEventListener(type, function () {
                ++latest; // an answer for the earlier values is no longer wanted
                clearTimeout(timer);
                timer = setTimeout(show, 300);
            });
        });
    });
});
