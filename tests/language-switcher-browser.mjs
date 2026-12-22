// Isolated template layout check; requires disposable Chrome on port 9338.
import fs from 'node:fs';
import {execFileSync} from 'node:child_process';
const tabs = await (await fetch('http://localhost:9338/json')).json();
const ws = new WebSocket(tabs.find(tab => tab.type === 'page').webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once:true}));
let id = 0;
const pending = new Map();
ws.addEventListener('message', event => { const message = JSON.parse(event.data); if (message.id) { pending.get(message.id)(message); pending.delete(message.id); } });
const call = (method, params = {}) => new Promise(resolve => { pending.set(++id, resolve); ws.send(JSON.stringify({id, method, params})); });
try {
    await call('Network.enable');
    await call('Network.setCacheDisabled', {cacheDisabled:true});
    await call('Emulation.setDeviceMetricsOverride', {width:1280,height:1000,deviceScaleFactor:1,mobile:false});
    await call('Page.navigate', {url:'http://280test0.lo/'});
    await new Promise(resolve => setTimeout(resolve, 1800));
    const html = execFileSync('C:/wamp64/bin/php/php8.5.0/php.exe', ['-d', 'xdebug.mode=off', 'tests/language-switcher-fixture.php'], {encoding:'utf8'});
    const frameId = (await call('Page.getFrameTree')).result.frameTree.frame.id;
    await call('Page.setDocumentContent', {frameId, html});
    await new Promise(resolve => setTimeout(resolve, 500));
    const result = await call('Runtime.evaluate', {returnByValue:true, expression:`(() => {
        const nav = document.querySelector('.system-language-switcher--images');
        if (!nav) return {error:'No image-mode switcher found'};
        const images = [...nav.querySelectorAll('img')];
        const bounds = images.map(image => image.getBoundingClientRect());
        const first = bounds[0];
        const nextRow = bounds.find(rect => rect.top > first.top + 1);
        const selected = nav.querySelector('[aria-current="true"]');
        nav.scrollIntoView({block:'center'});
        return {count:images.length, horizontalGap:bounds[1].left-first.right,
            verticalGap:nextRow ? nextRow.top-first.bottom : 0,
            selected:selected?.getAttribute('lang'), outline:selected ? getComputedStyle(selected).outline : null,
            ring:selected ? getComputedStyle(selected.querySelector('img')).boxShadow : null};
    })()`});
    const value = result.result.result.value;
    console.log(JSON.stringify(value));
    if (value.error || value.horizontalGap > 12 || value.verticalGap > 1 || !value.selected || value.ring === 'none' || !value.outline?.includes('solid')) process.exitCode = 1;
    const shot = await call('Page.captureScreenshot', {format:'png'});
    fs.writeFileSync(new URL('../.tmp-language-switcher.png', import.meta.url), Buffer.from(shot.result.data,'base64'));
} finally { await call('Browser.close'); ws.close(); }
