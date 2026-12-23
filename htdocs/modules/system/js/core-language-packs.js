/* Official Core language discovery and installation. No third-party UI dependency. */
(() => {
    'use strict';
    async function initialize() {
        const form = document.getElementById('core-language-packs');
        if (!form) return;
        const rows = Array.from(form.querySelectorAll('tbody tr[data-language]'));
        const master = form.querySelector('[data-select-all]');
        const button = form.querySelector('button[type="submit"]');
        const progress = form.querySelector('[data-progress]');
        const results = form.querySelector('[data-results]');
        const confirmation = form.querySelector('input[name="confirm"]');
        const acceptOlder = form.querySelector('input[name="accept_incomplete"]');
        const filter = form.querySelector('[data-filter]'), count = form.querySelector('[data-selected-count]');
        const reports = typeof window !== 'undefined' ? window.XoopsLanguagePackResults : null;
        const scope = 'admin:' + form.dataset.reportScope + ':' + (form.dataset.component || 'core');
        reports?.restore(results, scope);
        let busy = false;
        // The report stays in this browser tab until it is closed here.
        const close = form.querySelector('[data-results-close]');
        const showClose = () => { if (close) close.hidden = busy || results.hidden || !reports; };
        close?.addEventListener('click', () => { reports.forget(results, scope); showClose(); });
        showClose();
        busy = true;
        const box = row => row.querySelector('input');
        const message = (row, value) => { row.querySelector('[data-field="message"]').textContent = value; };
        function controls() {
            const eligible = rows.filter(row => row.dataset.selectable === '1');
            const selected = eligible.filter(row => box(row).checked);
            rows.forEach(row => { box(row).disabled = busy || row.dataset.selectable !== '1'; });
            const visible = eligible.filter(row => !row.hidden), visibleSelected = visible.filter(row => box(row).checked).length;
            master.disabled = busy || visible.length === 0;
            master.checked = visible.length > 0 && visibleSelected === visible.length;
            master.indeterminate = visibleSelected > 0 && visibleSelected < visible.length;
            count.textContent = String(selected.length);
            button.disabled = busy || selected.length === 0;
            acceptOlder.required = selected.some(row => row.dataset.requiresOverride === '1');
        }
        filter.addEventListener('input', () => {
            const query = filter.value.trim().toLocaleLowerCase();
            rows.forEach(row => { row.hidden = row.dataset.removed === '1' || ![row.dataset.language, row.dataset.languageName, row.dataset.nativeName, row.dataset.code].join(' ').toLocaleLowerCase().includes(query); });
            controls();
        });
        async function request(row, action) {
            const body = new URLSearchParams({core_pack_action: action, language: row.dataset.language,
                XOOPS_TOKEN_REQUEST: form.querySelector('input[name="XOOPS_TOKEN_REQUEST"]').value});
            if (form.dataset.component) body.set('translation_module', form.dataset.component);
            if (action === 'install' || action === 'download') {
                body.set('confirm', '1');
                body.set('version', row.dataset.version);
                body.set('accept_incomplete', acceptOlder.checked ? '1' : '0');
            }
            const response = await fetch(form.action, {method: 'POST', body, credentials: 'same-origin'});
            if (action === 'download' && response.ok) {
                const disposition = response.headers.get('Content-Disposition') || '';
                const filename = /filename="([A-Za-z0-9._-]+\.zip)"/.exec(disposition);
                if (!filename) throw new Error(form.dataset.error);
                const url = URL.createObjectURL(await response.blob());
                const link = document.createElement('a');
                link.href = url;
                link.download = filename[1];
                document.body.appendChild(link);
                link.click();
                link.remove();
                setTimeout(() => URL.revokeObjectURL(url), 60000);
                return {download_only: true, message: form.dataset.downloaded};
            }
            // A page instead of data comes from a firewall or an ended session, not from GitHub.
            const data = await response.json().catch(() => { throw new Error(form.dataset.error); });
            if (!response.ok || !data.ok) throw new Error(data.message || form.dataset.error);
            return data;
        }
        master.addEventListener('change', () => {
            rows.forEach(row => { if (row.dataset.selectable === '1' && !row.hidden) box(row).checked = master.checked; });
            controls();
        });
        rows.forEach(row => box(row).addEventListener('change', controls));
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (busy || !form.reportValidity() || !confirmation.checked) return;
            const selected = rows.filter(row => row.dataset.selectable === '1' && box(row).checked);
            if (selected.some(row => row.dataset.requiresOverride === '1') && !acceptOlder.checked) {
                progress.textContent = form.dataset.overrideRequired;
                return;
            }
            busy = true;
            controls();
            const totals = {installed: 0, downloaded: 0, failed: 0, warnings: 0};
            const labels = {installed: form.dataset.resultInstalled, downloaded: form.dataset.resultDownloaded,
                failed: form.dataset.resultFailed, warnings: form.dataset.resultWarnings};
            const heading = document.createElement('h4');
            heading.textContent = form.dataset.resultTitle;
            const summary = document.createElement('p');
            results.replaceChildren(heading, summary);
            results.hidden = false;
            showClose(); // Closing it now would hide the results that are still to come.
            function reportResult(row, status, text) {
                const report = document.createElement('p');
                report.dataset.status = status;
                report.textContent = `${row.dataset.languageName || row.dataset.language}: ${labels[status]}\n${text}`;
                results.appendChild(report);
                totals[status]++;
                return report;
            }
            let completed = 0;
            let installed = false;
            for (const row of selected) {
                message(row, form.dataset.installing);
                try {
                    const result = await request(row, row.dataset.downloadOnly === '1' ? 'download' : 'install');
                    message(row, result.message);
                    const report = reportResult(row, result.download_only ? 'downloaded' : 'installed', result.message);
                    if (!result.download_only) {
                        installed = true;
                        row.dataset.selectable = '0';
                        row.dataset.removed = '1';
                        row.querySelector('[data-field="installed_revision"]').textContent = result.installed_revision || '—';
                        row.hidden = true;
                    }
                    if (result.warnings?.length) {
                        if (!result.missing?.length) totals.warnings++;
                        const warning = document.createElement('pre');
                        warning.textContent = result.warnings.join('\n');
                        report.appendChild(warning);
                    }
                    if (result.missing && result.missing.length) {
                        totals.warnings++;
                        const details = document.createElement('details');
                        const summary = document.createElement('summary');
                        summary.textContent = form.dataset.missing;
                        const list = document.createElement('pre');
                        list.textContent = result.missing.join('\n');
                        details.appendChild(summary);
                        details.appendChild(list);
                        report.appendChild(details);
                    }
                } catch (error) {
                    message(row, error.message || form.dataset.error);
                    reportResult(row, 'failed', error.message || form.dataset.error);
                }
                box(row).checked = false;
                progress.textContent = `${++completed} / ${selected.length}`;
                summary.textContent = Object.entries(totals).map(([status, count]) => `${labels[status]}: ${count}`).join(' · ');
                reports?.remember(results, scope);
            }
            if (installed && !form.dataset.component) {
                try {
                    const response = await fetch(form.action, {credentials: 'same-origin'});
                    if (!response.ok) throw new Error(form.dataset.error);
                    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                    const table = page.getElementById('installed-languages');
                    if (!table) throw new Error(form.dataset.error);
                    document.getElementById('installed-languages').replaceWith(table);
                    const availableForm = page.getElementById('core-language-packs');
                    if (availableForm && availableForm.dataset.indexOnline === '1') {
                        const available = new Set(Array.from(availableForm.querySelectorAll('tr[data-language]'), row => row.dataset.language));
                        rows.forEach(row => {
                            if (!available.has(row.dataset.language)) {
                                row.hidden = true;
                                row.dataset.removed = '1';
                                row.dataset.selectable = '0';
                            }
                        });
                    }
                } catch (error) {
                    // Results stay visible; the adjacent refresh link remains the fallback.
                    progress.textContent = error.message || form.dataset.error;
                    const warning = document.createElement('p');
                    warning.textContent = `${form.dataset.resultRefresh}: ${error.message || form.dataset.error}`;
                    results.appendChild(warning);
                }
            }
            summary.textContent = Object.entries(totals).map(([status, count]) => `${labels[status]}: ${count}`).join(' · ');
            reports?.remember(results, scope);
            results.focus();
            confirmation.checked = false;
            acceptOlder.checked = false;
            busy = false;
            showClose();
            controls();
        });
        // One repository per request avoids holding a PHP worker for the entire directory.
        let checked = 0;
        for (const row of rows) {
            try {
                const result = await request(row, 'preview');
                for (const field of ['latest_version', 'target_version', 'revision', 'installed_revision', 'message']) {
                    row.querySelector(`[data-field="${field}"]`).textContent = result.row[field] || '—';
                }
                row.dataset.version = result.row.version;
                row.dataset.selectable = result.row.selectable === true ? '1' : '0';
                row.dataset.requiresOverride = result.row.requires_override ? '1' : '0';
                row.dataset.downloadOnly = result.row.download_only ? '1' : '0';
            } catch (error) {
                message(row, error.message || form.dataset.error);
                row.dataset.selectable = '0';
            }
            progress.textContent = `${form.dataset.checking} ${++checked} / ${rows.length}`;
        }
        busy = false;
        controls();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
})();
