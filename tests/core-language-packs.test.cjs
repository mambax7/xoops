// Run: node tests/core-language-packs.test.cjs
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');

(async () => {
    let initialize;
    const element = () => ({value: '', checked: false, disabled: true, textContent: '', dataset: {}, handlers: {}, children: [],
        appendChild(child) { this.children.push(child); },
        replaceChildren(...children) { this.children = children; },
        focus() { this.focused = true; },
        addEventListener(name, callback) { this.handlers[name] = callback; }});
    const master = element(), button = element(), progress = element(), confirmation = element(), token = element(), acceptOlder = element(), results = element(), closeButton = element();
    results.hidden = true;
    const closeStates = [];
    const filter = element(), selectedCount = element();
    let refreshed = false;
    token.value = 'csrf';
    const rows = Array.from({length: 56}, (_, index) => {
        const box = element();
        const fields = Object.fromEntries(['latest_version', 'target_version', 'revision', 'installed_revision', 'message'].map(key => [key, element()]));
        return {dataset: {language: 'language' + index}, box, fields,
            querySelector(selector) { return selector === 'input' ? box : fields[selector.match(/"([^"]+)"/)[1]]; }};
    });
    const controls = {'[data-select-all]': master, 'button[type="submit"]': button, '[data-progress]': progress, '[data-results]': results, '[data-results-close]': closeButton,
        '[data-filter]': filter, '[data-selected-count]': selectedCount,
        'input[name="confirm"]': confirmation, 'input[name="XOOPS_TOKEN_REQUEST"]': token, 'input[name="accept_incomplete"]': acceptOlder};
    const form = {...element(), action: 'admin.php?fct=languages', dataset: {checking: 'Checking', installing: 'Installing', error: 'Failed',
        resultTitle: 'Download results', resultInstalled: 'Installed', resultDownloaded: 'ZIP only (not installed)', resultFailed: 'Problems', resultWarnings: 'With warnings'},
        querySelector: selector => controls[selector], querySelectorAll: () => rows, reportValidity: () => confirmation.checked};
    const installs = [], downloads = [];
    vm.runInNewContext(fs.readFileSync('htdocs/modules/system/js/core-language-packs.js', 'utf8'), {
        document: {readyState: 'loading', getElementById: id => id === 'core-language-packs' ? form : {replaceWith() { refreshed = true; }}, addEventListener: (_, callback) => { initialize = callback; },
            createElement: () => ({...element(), click() { downloads.push(this.download); }, remove() {}}), body: {appendChild() {}}},
        DOMParser: class { parseFromString() { return {getElementById: id => id === 'installed-languages' ? {} : {
            dataset: {indexOnline: '1'}, querySelectorAll: () => [rows[1], rows[2]],
        }}; } },
        URL: {createObjectURL: () => 'blob:zip', revokeObjectURL() {}},
        setTimeout: callback => callback(),
        window: {XoopsLanguagePackResults: {restore(container) { container.hidden = false; }, remember() { closeStates.push(closeButton.hidden); }, forget(container) { container.hidden = true; }}},
        URLSearchParams,
        fetch: async (_, options) => {
            if (!options.body) return {ok: true, text: async () => '<table id="installed-languages"></table>'};
            assert.equal(options.body.get('XOOPS_TOKEN_REQUEST'), 'csrf');
            const language = options.body.get('language');
            if (options.body.get('core_pack_action') === 'download') {
                assert.equal(options.body.get('accept_incomplete'), '1');
                assert.equal(options.body.get('confirm'), '1');
                assert.equal(options.body.get('version'), '2.8.0-Alpha1');
                return {ok: true, headers: {get: () => 'attachment; filename="older.zip"'}, blob: async () => 'ZIP bytes'};
            }
            if (options.body.get('core_pack_action') === 'install') {
                assert.equal(options.body.get('confirm'), '1');
                assert.equal(options.body.get('version'), form.dataset.component ? '2.48' : '2.8.0-Alpha1');
                installs.push(language);
                if (form.dataset.component) {
                    assert.equal(options.body.get('translation_module'), 'marquee');
                    return {ok: true, json: async () => ({ok: true, installed_revision: 3, message: 'Installed module translation', warnings: ['Review mail placeholders']})};
                }
                return {ok: true, json: async () => ({ok: language !== 'language1', installed_revision: 2, message: language === 'language1' ? 'Refused' : 'Installed', missing: language === 'language0' ? ['_MISSING'] : []})};
            }
            return {ok: true, json: async () => ({ok: true, row: {version: '2.8.0-Alpha1', target_version: '2.8.0-Alpha1',
                latest_version: '2.8.0', revision: 1, installed_revision: '', message: '<safe text>', selectable: language !== 'language55',
                requires_override: language === 'language0', download_only: language === 'language2'}})};
        },
    });
    await initialize();
    assert.equal(closeButton.hidden, false, 'A report from before can be closed.');
    assert.equal(rows[0].fields.message.textContent, '<safe text>');
    assert.equal(rows[55].box.disabled, true);
    filter.value = 'language54';
    filter.handlers.input();
    master.checked = true;
    master.handlers.change();
    assert.equal(rows.filter(row => row.box.checked).length, 1, 'Select all selects only matching visible rows.');
    assert.equal(rows[0].hidden, true);
    assert.equal(selectedCount.textContent, '1');
    filter.value = '';
    filter.handlers.input();
    master.checked = true;
    master.handlers.change();
    assert.equal(rows.filter(row => row.box.checked).length, 55, 'Select all spans more than 50 languages, excluding blocked rows.');
    await form.handlers.submit({preventDefault() {}});
    assert.equal(installs.length, 0, 'Confirmation must be required.');
    confirmation.checked = true;
    await form.handlers.submit({preventDefault() {}});
    assert.equal(installs.length, 0, 'Older packs require their separate acceptance.');
    acceptOlder.checked = true;
    await form.handlers.submit({preventDefault() {}});
    assert.equal(installs.length, 54, 'Official older packs install; an explicit ZIP-only request stays separate and failures do not stop the queue.');
    assert.equal(installs[0], 'language0', 'An older official pack must use installation, not ZIP-only download.');
    assert.deepEqual(downloads, ['older.zip']);
    assert.equal(rows[0].fields.installed_revision.textContent, 2);
    assert.equal(rows[2].fields.installed_revision.textContent, '—', 'A ZIP-only download is not an installed language.');
    assert.equal(rows[1].fields.message.textContent, 'Refused');
    assert.equal(rows[54].fields.message.textContent, 'Installed');
    assert.equal(rows[54].fields.installed_revision.textContent, 2, 'Use the installed revision, not stale preview metadata.');
    assert.equal(confirmation.checked, false);
    assert.equal(refreshed, true, 'Installed controls must refresh after successful installs.');
    assert.equal(rows[0].hidden, true, 'Installed languages must leave the available table.');
    assert.notEqual(rows[1].hidden, true, 'Failures remain visible for retry.');
    assert.equal(rows[55].hidden, true, 'Aliases removed by the fresh server inventory must also leave the available table.');
    assert.equal(results.children.filter(item => item.dataset.status).length, 55, 'Every selected language, including failures and ZIP-only downloads, must appear in the notification.');
    assert.equal(results.children.find(item => item.dataset.status === 'failed').textContent, 'language1: Problems\nRefused');
    assert.equal(results.children.find(item => item.dataset.status === 'downloaded').textContent.startsWith('language2: ZIP only (not installed)'), true);
    assert.equal(results.children[1].textContent, 'Installed: 53 · ZIP only (not installed): 1 · Problems: 1 · With warnings: 1');
    assert.equal(results.children.find(item => item.dataset.status === 'installed').children[0].children[1].textContent, '_MISSING', 'Missing-translation report survives the table refresh.');
    assert.equal(closeStates.length > 50 && closeStates.every(hidden => hidden === true), true, 'The report cannot be closed while packs are still being installed.');
    assert.equal(closeButton.hidden, false, 'A finished report can be closed.');
    assert.equal(results.focused, true, 'Completion must bring the persistent notification into focus.');
    rows[1].box.checked = true;
    confirmation.checked = true;
    await form.handlers.submit({preventDefault() {}});
    assert.equal(results.children[1].textContent, 'Installed: 0 · ZIP only (not installed): 0 · Problems: 1 · With warnings: 0', 'An all-failed retry must still notify, without counting earlier successes.');
    assert.equal(results.children.filter(item => item.dataset.status).length, 1);
    form.dataset.component = 'marquee';
    rows[1].dataset.version = '2.48';
    rows[1].box.checked = true;
    confirmation.checked = true;
    refreshed = false;
    await form.handlers.submit({preventDefault() {}});
    assert.equal(refreshed, false, 'A module translation must not refresh/filter the Core language inventory.');
    assert.equal(rows[1].fields.installed_revision.textContent, 3);
    assert.equal(results.children[1].textContent, 'Installed: 1 · ZIP only (not installed): 0 · Problems: 0 · With warnings: 1');
    assert.equal(results.children.find(item => item.dataset.status === 'installed').children[0].textContent, 'Review mail placeholders');
    closeButton.handlers.click();
    assert.equal(results.hidden, true);
    assert.equal(closeButton.hidden, true);
    console.log('Core language queue: select-all, confirmation, version/CSRF, failure isolation and safe text passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
