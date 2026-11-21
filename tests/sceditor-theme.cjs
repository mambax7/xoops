// Run: node tests/sceditor-theme.cjs (requires playwright-core and Microsoft Edge).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright-core');
const root = path.join(__dirname, '../htdocs');
const themeName = process.env.XOOPS_TEST_THEME || 'xoops2020';
const theme = fs.readFileSync(path.join(root, 'themes', themeName, 'theme.tpl'), 'utf8');
const wrapper = theme.match(/<body>\s*(<div class="horizontalMenucontainer">)/)?.[1] || '';
const menu = fs.readFileSync(path.join(root, 'themes', themeName, 'js/newapplication.js'), 'utf8')
    .split(/\r?\n/).find(line => line.startsWith('jQuery(function(b){'));
assert.ok(menu, 'load the actual theme menu initializer');

(async () => {
    const browser = await chromium.launch({ channel: 'msedge', headless: true });
    try {
        const page = await browser.newPage();
        await page.setContent('<!doctype html><body>' + wrapper
            + '<div class="horizontalMenu"></div><form><textarea id="message">[b]Heading[/b]\n\nParagraph</textarea></form>'
            + (wrapper ? '</div>' : '') + '</body>');
        await page.addScriptTag({ path: path.join(root, 'xoops_lib/Frameworks/jquery/jquery.js') });
        for (const file of ['minified/sceditor.min.js', 'minified/formats/bbcode.js', 'js/xoops-bbcode.js']) {
            await page.addScriptTag({ path: path.join(root, 'class/xoopseditor/sceditor', file) });
        }
        await page.evaluate(() => sceditor.create(document.getElementById('message'), {
            format: 'bbcode', emoticonsEnabled: false, autoUpdate: true,
            toolbar: 'bold,italic|source'
        }));
        await page.addScriptTag({ content: menu });
        await page.waitForFunction(() => document.querySelector('.horizontal-overlapbg'));
        const result = await page.evaluate(() => {
            const editor = sceditor.instance(document.getElementById('message'));
            const frame = document.querySelector('.sceditor-container iframe');
            return {
                sameDocument: editor.getBody().ownerDocument === frame.contentDocument,
                visibleText: frame.contentDocument.body.textContent,
                wrappers: document.querySelectorAll('body > .horizontalMenucontainer').length,
                source: editor.val()
            };
        });
        assert.ok(result.sameDocument, 'theme menu must not replace the editor iframe document');
        assert.ok(result.visibleText.includes('Heading'), 'BBCode must remain visible after menu initialization');
        assert.equal(result.wrappers, 1, 'keep the menu wrapper');
        assert.equal(result.source, '[b]Heading[/b]\n\nParagraph');
        await page.frameLocator('.sceditor-container iframe').locator('body').press('Control+End');
        await page.frameLocator('.sceditor-container iframe').locator('body').press('x');
        assert.ok(await page.evaluate(() => sceditor.instance(document.getElementById('message')).val().endsWith('Paragraphx')),
            'typing in the visible frame must update the editor source');
        console.log(`PASS: ${themeName} menu preserves the editor document, visible content, blank lines and typing.`);
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
