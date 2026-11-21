/* XOOPS installer language panel. Uses the same server-side pack services as admin. */
(function () {
    'use strict';
    const initialize = function () {
        const get = id => document.getElementById(id);
        const root = get('installer-language-packs');
        if (!root) return;
        const labels = JSON.parse(root.dataset.labels);
        const open = get('pack-open'), close = get('pack-close'), choices = get('pack-choices');
        const body = get('pack-rows'), master = get('pack-all'), accept = get('pack-accept'), confirm = get('pack-confirm');
        const install = get('pack-install'), progress = get('pack-progress'), results = get('pack-results'), selector = get('lang');
        const filter = get('pack-filter'), count = get('pack-selected');
        const reports = typeof window !== 'undefined' ? window.XoopsLanguagePackResults : null;
        reports?.restore(results, 'installer');
        let rows = [], busy = false;
        const node = (tag, text = '') => { const el = document.createElement(tag); el.textContent = text; return el; };
        const selected = () => rows.filter(row => row.box.checked && !row.box.disabled);
        const update = () => {
            const available = rows.filter(row => !row.box.disabled && !row.tr.hidden);
            const visibleSelected = available.filter(row => row.box.checked).length;
            master.checked = available.length > 0 && visibleSelected === available.length;
            master.indeterminate = visibleSelected > 0 && visibleSelected < available.length;
            count.textContent = String(selected().length);
            install.disabled = busy || selected().length === 0;
        };
        const applyFilter = () => {
            const query = filter.value.trim().toLocaleLowerCase();
            rows.forEach(row => { row.tr.hidden = row.box.disabled || ![row.name, row.nativeName, row.language, row.code].join(' ').toLocaleLowerCase().includes(query); });
            update();
        };
        filter.addEventListener('input', applyFilter);
        const request = async (action, fields = {}) => {
            const response = await fetch('page_langselect.php', {method: 'POST', credentials: 'same-origin',
                body: new URLSearchParams({pack_action: action, pack_token: root.dataset.token, ...fields})});
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error(data.message || labels.error);
            return data;
        };
        const lock = value => {
            busy = value;
            open.disabled = close.disabled = master.disabled = accept.disabled = confirm.disabled = value;
            root.setAttribute('aria-busy', String(value));
            update();
        };
        const hide = () => { choices.hidden = true; open.setAttribute('aria-expanded', 'false'); };
        // Never leave the wizard while a batch is still writing its language files.
        const form = root.closest('form');
        if (form) form.addEventListener('submit', event => { if (busy) event.preventDefault(); });
        master.addEventListener('change', () => { rows.forEach(row => { if (!row.box.disabled && !row.tr.hidden) row.box.checked = master.checked; }); update(); });
        close.addEventListener('click', () => { hide(); selector.focus(); });
        open.addEventListener('click', async () => {
            if (busy) return;
            choices.hidden = false;
            open.setAttribute('aria-expanded', 'true');
            body.replaceChildren(); rows = []; accept.checked = confirm.checked = false;
            lock(true);
            progress.textContent = labels.checking;
            let problems = 0;
            try {
                const index = await request('index');
                for (const entry of index.languages) {
                    progress.textContent = labels.checking + ': ' + entry.language;
                    try {
                        const {row} = await request('preview', {language: entry.language});
                        if (!row) continue;
                        const tr = node('tr'), box = node('input'); box.type = 'checkbox';
                        box.setAttribute('aria-label', row.name || row.language);
                        const cell = node('td'); cell.appendChild(box); tr.appendChild(cell);
                        tr.appendChild(node('td', row.name || row.language));
                        const native = node('td', row.nativeName); native.setAttribute('dir', 'auto'); tr.appendChild(native);
                        tr.appendChild(node('td', row.version + (row.older ? ' — ' + labels.older : '')));
                        body.appendChild(tr); rows.push({...row, box, tr}); box.addEventListener('change', update);
                    } catch (error) {
                        problems++;
                        results.hidden = false;
                        results.appendChild(node('p', entry.language + ': ' + labels.error + ' — ' + error.message));
                    }
                }
                progress.textContent = (rows.length ? labels.checking + ': ' + rows.length : labels.empty)
                    + (problems ? ' · ' + labels.error + ': ' + problems : '');
            } catch (error) {
                progress.textContent = labels.offline + ' ' + error.message;
            } finally { lock(false); applyFilter(); }
        });
        install.addEventListener('click', async () => {
            if (busy || !selected().length) return;
            if (!confirm.checked) { progress.textContent = labels.confirm; confirm.focus(); return; }
            if (selected().some(row => row.older) && !accept.checked) { progress.textContent = labels.accept; accept.focus(); return; }
            const queue = selected(), accepted = accept.checked;
            results.replaceChildren(node('h3', labels.results)); results.hidden = false;
            const summary = node('p'); results.appendChild(summary);
            let installed = 0, failed = 0;
            lock(true);
            for (const row of queue) {
                row.box.disabled = true;
                progress.textContent = labels.installing + ': ' + (row.name || row.language);
                const report = node('p'); results.appendChild(report);
                try {
                    const data = await request('install', {language: row.language, confirm: '1', accept_older: accepted ? '1' : '0'});
                    installed++;
                    report.textContent = (row.name || row.language) + ': ' + labels.installed;
                    if (data.missing && data.missing.length) report.appendChild(node('span', ' — ' + labels.missing + ' (' + data.missing.length + '): ' + data.missing.join(', ')));
                    if (data.warnings?.length) report.appendChild(node('span', ' — ' + data.warnings.join('\n')));
                    if (!data.local.includes(row.language)) report.appendChild(node('span', ' — ' + labels.not_selectable));
                    const current = selector.value;
                    selector.replaceChildren(...data.local.map(language => { const option = node('option', language); option.value = language; return option; }));
                    selector.value = data.local.includes(current) ? current : 'english';
                    row.tr.hidden = true;
                } catch (error) {
                    failed++;
                    report.textContent = (row.name || row.language) + ': ' + labels.error + ' — ' + error.message;
                    row.box.disabled = false;
                }
                row.box.checked = false;
                summary.textContent = labels.installed + ': ' + installed + ' · ' + labels.error + ': ' + failed;
                reports?.remember(results, 'installer');
            }
            lock(false); confirm.checked = accept.checked = false;
            progress.textContent = summary.textContent; hide(); results.focus();
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
}());
