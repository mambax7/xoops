// Run with a disposable headless Chrome on --remote-debugging-port=9338.
// Copyright XOOPS Project, GPL-2.0-or-later.
import fs from 'node:fs';
const tabs = await (await fetch('http://localhost:9338/json')).json();
const ws = new WebSocket(tabs.find(tab => tab.type === 'page').webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once:true}));
let id = 0;
const pending = new Map();
ws.addEventListener('message', event => {
    const message = JSON.parse(event.data);
    if (message.id) { pending.get(message.id)(message); pending.delete(message.id); }
});
const call = (method, params = {}) => new Promise(resolve => {
    pending.set(++id, resolve); ws.send(JSON.stringify({id,method,params}));
});
try {
    for (const width of [320, 1280]) {
        await call('Emulation.setDeviceMetricsOverride', {width,height:800,deviceScaleFactor:1,mobile:false});
        await call('Page.navigate', {url:'http://280test0.lo/__language_check.html'});
        await new Promise(resolve => setTimeout(resolve, 500));
        const html = fs.readFileSync(new URL('./language-select.html', import.meta.url), 'utf8');
        const frame = (await call('Page.getFrameTree')).result.frameTree.frame.id;
        await call('Page.setDocumentContent', {frameId:frame, html});
        await new Promise(resolve => setTimeout(resolve, 2000));
        const result = await call('Runtime.evaluate', {expression:'document.getElementById("result").textContent',returnByValue:true});
        const message = result.result.result.value;
        console.log(width, message);
        if (!message.startsWith('PASS:')) process.exitCode = 1;
    }
} finally { await call('Browser.close'); ws.close(); }
