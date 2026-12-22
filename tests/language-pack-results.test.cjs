const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const storage = new Map();
const context = {window: {}, location: {pathname: '/install/page_langselect.php'},
    sessionStorage: {getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value)},
    Date};
vm.runInNewContext(fs.readFileSync('htdocs/include/language-pack-results.js', 'utf8'), context);
const ui = context.window.XoopsLanguagePackResults;
ui.remember({textContent: 'Installed: Arabic\nFailed: <unsafe>'}, 'installer');
const report = {hidden: true, style: {}, textContent: ''};
ui.restore(report, 'installer');
assert.equal(report.hidden, false);
assert.equal(report.textContent, 'Installed: Arabic\nFailed: <unsafe>');
const other = {hidden: true, style: {}, textContent: ''};
ui.restore(other, 'admin:42');
assert.equal(other.hidden, true, 'Reports must not cross user/screen scopes.');
context.sessionStorage.getItem = () => { throw new Error('Blocked storage'); };
assert.doesNotThrow(() => ui.restore(report, 'installer'));
console.log('Language results: text-only restoration, scope isolation and blocked storage passed.');
