// Run: node tests/publisher-theme-images.cjs (requires playwright-core and Microsoft Edge).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright-core');
const htdocs = path.join(__dirname, '../htdocs');

(async () => {
    const browser = await chromium.launch({ channel: 'msedge', headless: true });
    try {
        for (const theme of ['xoops2020', 'xoops2026']) {
            const themeRoot = path.join(htdocs, 'themes', theme);
            const template = fs.readFileSync(path.join(themeRoot, 'modules/publisher/publisher_item.tpl'), 'utf8');
            const images = template.match(/<img\b[\s\S]*?\/>/g)
                .filter(tag => /src="<\{\$(?:item\.image_path|image\.path)\}>"/.test(tag));
            assert.equal(images.length, 3, 'Cover gallery main/secondary images and the single-image branch');
            const sizes = [[1200, 800], [600, 900], [320, 200]];
            const markup = images.map((tag, index) => {
                const [width, height] = sizes[index];
                const source = 'data:image/svg+xml,' + encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}"><rect width="100%" height="100%" fill="steelblue"/></svg>`);
                return tag.replace(/<\{\$(?:item\.image_path|image\.path)\}>/, source)
                    .replace(/<\{[^}]*\}>/g, 'Fixture');
            });
            const page = await browser.newPage();
            await page.setContent(`<!doctype html><main>
                <div id="articleslider" class="owl-carousel"><div class="owl-item"><div class="item">${markup[0]}</div></div><div class="owl-item"><div class="item">${markup[1]}</div></div></div>
                <figure>${markup[2]}</figure>
            </main>`);
            for (const file of ['bootstrap.min.css', 'style2.css', 'edit.css']) {
                const cssPath = path.join(themeRoot, 'css', file);
                if (fs.existsSync(cssPath)) await page.addStyleTag({ path: cssPath });
            }
            await page.addStyleTag({ path: path.join(htdocs, 'modules/publisher/assets/css/publisher.css') });
            await page.addStyleTag({ content: template.match(/<style>([\s\S]*?)<\/style>/)[1] });
            // Owl normally sets these dimensions during initialization.
            await page.addStyleTag({ content: '#articleslider { display:block } #articleslider .owl-item { float:none; width:100% }' });
            await page.locator('main img').evaluateAll(images => Promise.all(images.map(image => image.decode())));
            for (const width of [1920, 768, 360]) {
                await page.setViewportSize({ width, height: 1000 });
                const measurements = await page.locator('main img').evaluateAll(images => images.map(image => {
                    const bounds = image.getBoundingClientRect();
                    return { width: bounds.width, height: bounds.height, naturalWidth: image.naturalWidth,
                        naturalHeight: image.naturalHeight, available: image.parentElement.getBoundingClientRect().width };
                }));
                for (const [index, image] of measurements.entries()) {
                    assert.ok(image.width > 0 && image.height > 0, `${theme}: image ${index} must be visible`);
                    assert.ok(image.width <= image.available + 1, `${theme}: image ${index} must fit at ${width}px`);
                    assert.ok(Math.abs(image.height - image.width * image.naturalHeight / image.naturalWidth) <= 1,
                        `${theme}: image ${index} must keep its aspect ratio at ${width}px (${image.width}x${image.height})`);
                }
            }
            await page.close();
            console.log(`PASS: ${theme} single and gallery images preserve proportions at desktop, tablet, and mobile widths`);
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
