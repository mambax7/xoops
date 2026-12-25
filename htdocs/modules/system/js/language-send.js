/**
 * System > Languages > Translate > Send corrections: writes the chosen texts into one JSON
 * file, for an issue on GitHub, an email or a download. This page sends nothing by itself.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    var MAX_TEXTS = 100;    // a person has to read them
    var MAX_ISSUE = 60000;  // GitHub accepts 65536 characters
    var MAX_LINK = 6000;    // longer links are refused by some servers and browsers
    var MAX_MAIL = 1800;    // the limit of some mail programs

    var form = document.getElementById('language-send');
    if (!form) {
        return;
    }
    var boxes = Array.prototype.slice.call(form.querySelectorAll('input[name="correction"]'));
    var all = document.getElementById('language-send-all');
    var preview = form.querySelector('textarea[name="preview"]');
    var message = form.querySelector('[data-message]');
    var json = '';

    function chosen() {
        return boxes.filter(function (box) {
            return box.checked;
        });
    }

    function refresh() {
        var selected = chosen();
        var name = form.elements.contributor.value.trim();
        var data = {
            format: 'xoops-translation-corrections',
            version: 1,
            language: form.dataset.language,
            tag: form.dataset.tag,
            xoops: form.dataset.version,
            machine: form.elements.machine.checked
        };
        if (name) {
            data.contributor = name;
        }
        data.texts = selected.map(function (box) {
            var text = {module: box.dataset.module, file: box.dataset.file, key: box.dataset.key, english: box.dataset.english};
            if (box.dataset.moduleVersion) {
                text.module_version = box.dataset.moduleVersion;
            }
            if (box.dataset.before !== undefined) {
                text.before = box.dataset.before;
            }
            text.text = box.dataset.text;
            return text;
        });
        json = JSON.stringify(data, null, 1);
        preview.value = json;
        var tooMany = selected.length > MAX_TEXTS || json.length > MAX_ISSUE;
        Array.prototype.forEach.call(form.querySelectorAll('[data-send]'), function (button) {
            button.disabled = tooMany || selected.length === 0;
        });
        form.querySelector('[data-count-text]').textContent = form.dataset.count.replace('%d', String(selected.length));
        message.textContent = tooMany ? form.dataset.limit.replace('%d', String(MAX_TEXTS)) : '';
        all.checked = selected.length === boxes.length;
        all.indeterminate = selected.length > 0 && selected.length < boxes.length;
    }

    function subject() {
        // GitHub warns about duplicates if the titles look alike.
        var selected = chosen();
        return 'Corrections for ' + form.dataset.language + ': ' + selected[0].dataset.key.slice(0, 150)
            + (selected.length > 1 ? ' and ' + (selected.length - 1) + ' more' : '');
    }

    function download() {
        var link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([json + '\n'], {type: 'application/json'}));
        link.download = 'corrections-' + form.dataset.language + '.json';
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(function () {
            URL.revokeObjectURL(link.href);
        }, 10000);
        return link.download;
    }

    // At once, because a browser only opens a window during the click.
    function copy(text) {
        var field = document.createElement('textarea');
        field.value = text;
        document.body.appendChild(field);
        field.select();
        var copied = document.execCommand('copy');
        field.remove();
        return copied;
    }

    // Without the referrer, GitHub does not see the address of this site.
    function toGitHub() {
        var body = '```json\n' + json + '\n```\n';
        var base = form.dataset.repository + '/issues/new?title=' + encodeURIComponent(subject());
        var link = base + '&body=' + encodeURIComponent(body);
        if (link.length <= MAX_LINK) {
            window.open(link, '_blank', 'noreferrer');
            message.textContent = form.dataset.opened;
            return;
        }
        if (copy(body)) {
            window.open(base, '_blank', 'noreferrer');
            message.textContent = form.dataset.paste;
        } else {
            message.textContent = form.dataset.copyFailed;
        }
    }

    function byEmail() {
        var base = 'mailto:' + form.dataset.email + '?subject=' + encodeURIComponent(subject()) + '&body=';
        var link = base + encodeURIComponent(json.replace(/\n/g, '\r\n'));
        if (link.length > MAX_MAIL) {
            message.textContent = form.dataset.attach.replace('%s', download());
            link = base;
        } else {
            message.textContent = form.dataset.opened;
        }
        window.location.href = link;
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
    });
    form.addEventListener('change', function (event) {
        if (event.target === all) {
            boxes.forEach(function (box) {
                box.checked = all.checked;
            });
        }
        refresh();
    });
    form.addEventListener('click', function (event) {
        if (!event.target.matches('[data-send]')) {
            return;
        }
        refresh(); // the name can still have the focus
        if (event.target.dataset.send === 'github') {
            toGitHub();
        } else if (event.target.dataset.send === 'email') {
            byEmail();
        } else {
            message.textContent = form.dataset.downloaded.replace('%s', download());
        }
    });
    refresh();
});
