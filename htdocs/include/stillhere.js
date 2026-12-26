/**
 * Ask "Are you still here?" before the sign-in time ends.
 *
 * Whoever types, clicks or moves the mouse stays signed in without a question.
 * The question comes only when nobody has touched a page of this site since the
 * last request to the server. All tabs of a browser share what they know.
 *
 * class/theme.php adds this file to every page of a signed-in account.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
(() => {
    'use strict';

    const script = document.currentScript;
    if (!script?.dataset.session || window.top !== window.self || !window.HTMLDialogElement) return;
    const config = JSON.parse(script.dataset.session);
    const texts = config.texts;
    const life = config.life * 1000;
    const lead = Math.min(300000, life / 5); // the question stays this long
    const key = name => 'xoops.session.' + config.path + '.' + name;
    const read = name => { try { const value = localStorage.getItem(key(name)); return value === null ? null : Number(value) || 0; } catch { return null; } };
    const write = (name, value) => { try { localStorage.setItem(key(name), value); } catch { /* this tab alone */ } };

    let contact = Date.now(); // last answer of the server to this account
    let touched = 0;
    let busy = false;
    let retryAt = 0;
    let dismissed = -1;
    let state = '';
    let box = null;
    write('contact', contact);
    // "Remember me" belongs to the last sign-in of this browser, so all tabs share it.
    let remembered = config.remember;
    write('remember', Number(remembered));

    const touch = event => {
        // Browsers also report a move when the page moves under a mouse that lies still.
        if (state || (event.type === 'pointermove' && !event.movementX && !event.movementY)) return;
        const now = Date.now();
        if (now - touched > 5000) {
            touched = now;
            write('touched', now);
        }
    };
    for (const type of ['keydown', 'pointerdown', 'pointermove', 'wheel', 'touchstart']) {
        window.addEventListener(type, touch, { capture: true, passive: true });
    }

    const call = async fields => {
        const answer = await fetch(config.url, { method: 'POST', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: new URLSearchParams(fields) });
        if (!answer.ok) throw new Error(String(answer.status));
        return answer.json();
    };

    const renew = async () => {
        if (busy) return;
        busy = true;
        const asked = Date.now();
        try {
            const answer = await call({});
            // An answer that says no is old when somebody has signed in since the question.
            if (answer.signedIn || !(read('contact') > asked)) {
                // Locked: the password is enough. Otherwise nobody is signed in any more.
                contact = answer.signedIn ? Date.now() : answer.locked ? Date.now() - life : 0;
                write('contact', contact);
                if (answer.locked) { // the server asks for the password all the same
                    remembered = false;
                    write('remember', 0);
                }
            }
            retryAt = 0;
        } catch {
            retryAt = Date.now() + 10000;
            if (state === 'ask') box.note.textContent = texts.failed;
        }
        busy = false;
        tick();
    };

    // Signs out at once. The link alone would ask for a confirmation.
    const leave = async () => {
        try {
            const { token } = await call({ leave: '1' });
            const form = document.createElement('form');
            form.method = 'post';
            form.action = config.signIn;
            for (const [name, value] of Object.entries({ op: 'logout', XOOPS_TOKEN_REQUEST: token ?? '' })) {
                form.append(Object.assign(document.createElement('input'), { type: 'hidden', name, value }));
            }
            document.body.append(form);
            form.submit();
        } catch {
            location.href = config.signOut;
        }
    };

    const build = () => {
        const host = document.createElement('div');
        const root = host.attachShadow({ mode: 'open' }); // no style of a theme reaches it
        root.innerHTML = `<style>
            dialog { box-sizing: border-box; width: min(420px, calc(100vw - 32px)); padding: 24px; border: 1px solid #c9d1e0; border-radius: 12px; background: #fff; color: #1a2233; font: 16px/1.5 system-ui, sans-serif; text-align: center; }
            dialog::backdrop { background: rgb(10 16 28 / .55); }
            svg { display: block; width: 64px; height: 64px; margin: 4px auto 12px; fill: none; stroke: #1d54a8; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
            h2 { margin: 0; font-size: 21px; line-height: 1.3; }
            p { margin: 0 0 18px; }
            p:empty { display: none; }
            #time { margin: 0 0 6px; color: #a3241c; font-size: 18px; font-weight: 600; font-variant-numeric: tabular-nums; }
            #note { color: #a3241c; font-weight: 600; }
            div { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; }
            button { padding: 10px 18px; border: 1px solid #1d54a8; border-radius: 8px; background: #1d54a8; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
            #second { background: none; color: #1d54a8; }
            button:focus-visible { outline: 3px solid #1d54a8; outline-offset: 2px; }
            @media (prefers-color-scheme: dark) {
                dialog { border-color: #3a475f; background: #182233; color: #e8edf7; }
                button { border-color: #8ab6f9; background: #8ab6f9; color: #0f1522; }
                #second { color: #8ab6f9; }
                #time, #note { color: #ff9d94; }
                svg { stroke: #8ab6f9; }
                button:focus-visible { outline-color: #8ab6f9; }
            }
        </style><dialog aria-labelledby="title" aria-describedby="text"><h2 id="title"></h2><svg viewBox="0 0 48 48" aria-hidden="true"><circle cx="24" cy="24" r="18"/><path d="M24 13v11l7 5"/></svg><p id="time"></p><p id="text"></p><p id="note" role="status"></p><div><button type="button" id="first"></button><button type="button" id="second"></button></div></dialog>`;
        document.body.append(host);
        const part = id => root.getElementById(id);
        box = { dialog: root.querySelector('dialog'), title: part('title'), time: part('time'), text: part('text'), note: part('note'), first: part('first'), second: part('second'), page: '' };
        box.first.addEventListener('click', () => {
            if (state === 'ask') renew();
            else window.open(config.signIn, '_blank', 'noopener'); // this tab keeps what was typed, and notices the sign-in
        });
        box.second.addEventListener('click', () => {
            if (state === 'ask') leave();
            else dismiss();
        });
        box.dialog.addEventListener('cancel', event => { // the Escape key: somebody is there
            event.preventDefault();
            if (state === 'ask') renew();
            else dismiss();
        });
    };

    const show = (next, title, time, text, first, second) => {
        if (!box) build();
        box.time.textContent = time; // changes every second
        if (state === next) return;
        if (!state) box.page = document.title;
        state = next;
        box.title.textContent = title;
        box.text.textContent = text;
        box.note.textContent = '';
        box.first.textContent = first;
        box.second.textContent = second;
        document.title = title + ' - ' + box.page; // seen in the tab, when another one is open
        if (!box.dialog.open) box.dialog.showModal();
        box.first.focus();
    };

    const close = () => {
        if (!state) return;
        state = '';
        document.title = box.page;
        box.dialog.close();
    };

    const dismiss = () => {
        dismissed = contact;
        close();
    };

    const tick = () => {
        const now = Date.now();
        const known = read('contact');
        // 0: the server has told one of the tabs that nobody is signed in any more.
        contact = known === 0 ? 0 : Math.min(now, Math.max(contact, known ?? 0));
        remembered = Boolean(read('remember') ?? remembered);
        const left = contact + life - now;
        const here = remembered || Math.max(touched, read('touched')) > contact;
        if (left > lead) {
            close();
            if (here && now - contact > life / 3 && now >= retryAt) renew();
        } else if (left > 0) {
            if (here && now >= retryAt) {
                renew(); // also when somebody begins to work in another tab while this one asks
            } else if (!here || state === 'ask') {
                const seconds = Math.ceil(left / 1000);
                const clock = Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
                show('ask', texts.ask, texts.left.replace('%s', clock), texts.why, texts.stay, texts.leave);
            }
        } else if (remembered && contact) {
            if (now >= retryAt) renew(); // after sleep: this device signs in again by itself
        } else if (dismissed !== contact) {
            show(contact ? 'locked' : 'gone', texts.over, '', contact ? texts.locked : texts.gone, texts.signIn, texts.close);
        }
    };
    setInterval(tick, 1000);
    document.addEventListener('visibilitychange', tick); // after sleep, or back from another tab
})();
