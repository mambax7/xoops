// Run: node tests/installer-language-packs.test.cjs
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');

(async () => {
    const element = () => ({children: [], handlers: {}, dataset: {}, checked: false, disabled: false, hidden: false, value: '',
        textContent: '', appendChild(child) { this.children.push(child); return child; },
        replaceChildren(...children) { this.children = children; }, setAttribute() {}, closest() { return null; },
        addEventListener(type, fn) { this.handlers[type] = fn; }, focus() { this.focused = true; }});
    const ids = Object.fromEntries(['installer-language-packs', 'pack-open', 'pack-close', 'pack-choices', 'pack-rows', 'pack-all', 'pack-accept', 'pack-confirm', 'pack-install', 'pack-progress', 'pack-results', 'pack-filter', 'pack-selected', 'lang'].map(id => [id, element()]));
    ids.lang.value = 'english';
    ids['installer-language-packs'].dataset = {token: 'secret', labels: JSON.stringify({error: 'Failed', installed: 'Installed', checking: 'Checking', installing: 'Installing', accept: 'Accept older', confirm: 'Confirm', empty: 'No matching packs', offline: 'GitHub unavailable', missing: 'Missing translations', results: 'Results'})};
    const requests = [];
    let offline = false, initialized;
    vm.runInNewContext(fs.readFileSync('htdocs/install/assets/js/language-packs.js', 'utf8'), {
        document: {readyState: 'loading', addEventListener(_, fn) { initialized = fn; }, getElementById: id => ids[id], createElement: element},
        URLSearchParams,
        fetch: async (_, options) => {
            requests.push(options.body.get('pack_action'));
            assert.equal(options.body.get('pack_token'), 'secret');
            if (offline) throw new Error('offline');
            const action = options.body.get('pack_action');
            const language = options.body.get('language');
            if (action === 'index') return {ok: true, json: async () => ({ok: true, languages: [{language: 'arabic'}, {language: 'french'}, {language: 'german'}]})};
            if (action === 'preview') return {ok: true, json: async () => ({ok: true, row: language === 'german' ? null : {language, name: language, nativeName: '<untrusted>', version: '2.7.1', older: true}})};
            assert.equal(options.body.get('confirm'), '1');
            assert.equal(options.body.get('accept_older'), '1');
            return {ok: true, json: async () => language === 'french' ? {ok: false, message: '<failure>'} : {ok: true, missing: ['_NEW'], local: ['arabic', 'english']}};
        },
    });
    initialized();
    assert.equal(requests.length, 0, 'Opening installer offline must not issue network requests.');
    await ids['pack-open'].handlers.click();
    assert.equal(ids['pack-rows'].children.length, 2, 'Unmatched versions must not appear as selectable languages.');
    ids['pack-filter'].value = 'arab';
    ids['pack-filter'].handlers.input();
    ids['pack-all'].checked = true;
    ids['pack-all'].handlers.change();
    assert.equal(ids['pack-rows'].children[1].hidden, true);
    assert.equal(ids['pack-rows'].children[1].children[0].children[0].checked, false, 'Select all must not select filtered-out languages.');
    assert.equal(ids['pack-selected'].textContent, '1');
    ids['pack-filter'].value = '';
    ids['pack-filter'].handlers.input();
    ids['pack-all'].checked = true;
    ids['pack-all'].handlers.change();
    assert.equal(ids['pack-rows'].children[0].children[0].children[0].checked, true);
    await ids['pack-install'].handlers.click();
    assert.equal(requests.filter(x => x === 'install').length, 0);
    ids['pack-confirm'].checked = true;
    await ids['pack-install'].handlers.click();
    assert.equal(requests.filter(x => x === 'install').length, 0, 'Testing fallback must require agreement.');
    ids['pack-accept'].checked = true;
    await ids['pack-install'].handlers.click();
    assert.equal(requests.filter(x => x === 'install').length, 2);
    assert.equal(ids.lang.value, 'english', 'Do not silently change the selected wizard language.');
    assert.equal(ids.lang.children.some(x => x.value === 'arabic'), true);
    assert.equal(ids['pack-results'].children.some(x => x.textContent.includes('french') && x.textContent.includes('<failure>')), true);
    assert.equal(ids['pack-results'].children.some(x => x.children.some(c => c.textContent.includes('_NEW'))), true);
    assert.equal(ids['pack-results'].focused, true);
    assert.equal(ids['pack-choices'].hidden, true, 'Return to the main selector after processing.');
    offline = true;
    await ids['pack-open'].handlers.click();
    assert.equal(ids['pack-progress'].textContent.includes('GitHub unavailable'), true);
    assert.equal(ids.lang.value, 'english');
    console.log('Installer language panel: offline, exact rows, selection, acceptance, results and return-to-picker passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
