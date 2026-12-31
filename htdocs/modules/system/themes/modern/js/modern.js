/* Admin theme Modern */
(() => {
    'use strict';
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const body = document.body;
    const store = {
        get(name) { try { return localStorage.getItem('m2.' + name); } catch { return null; } },
        set(name, value) { try { localStorage.setItem('m2.' + name, value); } catch { /* works without memory */ } },
        list(name) { try { const list = JSON.parse(this.get(name)); return Array.isArray(list) ? list : []; } catch { return []; } },
    };
    const cookie = (name, value) => {
        const secure = location.protocol === 'https:' ? ';secure' : '';
        document.cookie = `${name}=${value};max-age=31536000;path=/;samesite=lax${secure}`;
    };

    // Menu: open and closed parts, small menu, menu on a phone
    $$('.m2-group').forEach(group => group.addEventListener('toggle', () => store.set('open.' + group.dataset.m2Group, group.open ? '1' : '0')));
    $('[data-m2-toggle="small"]').addEventListener('click', () => store.set('small', body.classList.toggle('m2-small') ? '1' : '0'));
    const opener = $('.m2-top [data-m2-menu]');
    const showMenu = open => {
        body.classList.toggle('m2-menu-open', open);
        opener.setAttribute('aria-expanded', String(open));
        if (open) $('.m2-side a').focus(); else if ($('.m2-side').contains(document.activeElement)) opener.focus();
    };
    $$('[data-m2-menu]').forEach(button => button.addEventListener('click', () => showMenu(!body.classList.contains('m2-menu-open'))));

    // Start page: a row of buttons, one part open at a time. The same button closes it.
    const folds = $$('.m2-folds-bar > button');
    const openFold = chosen => folds.forEach(button => {
        const open = button === chosen;
        button.setAttribute('aria-expanded', String(open));
        document.getElementById(button.getAttribute('aria-controls')).hidden = !open;
    });
    folds.forEach(button => button.addEventListener('click', () => openFold(button.getAttribute('aria-expanded') === 'true' ? null : button)));
    const openLinkedFold = () => { // admin.php#composer-packages
        const target = location.hash.length > 1 && document.getElementById(location.hash.slice(1));
        const fold = target && folds.find(button => document.getElementById(button.getAttribute('aria-controls')).contains(target));
        if (fold) { openFold(fold); target.scrollIntoView(); }
    };
    addEventListener('hashchange', openLinkedFold);
    openLinkedFold();

    // Pinned modules
    const pinned = $('#m2-pinned');
    let names = store.list('pinned'); // also right when the browser stores nothing
    $('.m2-nav').addEventListener('click', event => {
        const button = event.target.closest('.m2-pin');
        if (!button) return;
        const name = button.closest('[data-m2-module]').dataset.m2Module;
        const pin = !names.includes(name);
        names = pin ? [...names, name] : names.filter(other => other !== name);
        store.set('pinned', JSON.stringify(names));
        const row = $(`.m2-group [data-m2-module="${CSS.escape(name)}"]`);
        $('.m2-pin', row).setAttribute('aria-pressed', String(pin));
        if (pin) pinned.lastElementChild.append(row.cloneNode(true));
        else $(`[data-m2-module="${CSS.escape(name)}"]`, pinned)?.remove();
        pinned.hidden = !pinned.lastElementChild.childElementCount;
    });

    // Appearance: kept in this browser
    const dark = $('[data-m2-dark]'), look = $('#m2-look'), system = matchMedia('(prefers-color-scheme: dark)');
    const mode = () => store.get('mode') === 'system' ? 'system' : body.classList.contains('dark-mode') ? 'dark' : 'light';
    const hidden = () => (body.dataset.m2Hide ?? '').split(' ').filter(Boolean);
    const showLook = () => { // buttons and fields show what is chosen
        const color = body.dataset.m2Color ?? '';
        dark.setAttribute('aria-pressed', String(body.classList.contains('dark-mode')));
        $$('[data-m2-set-color]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.m2SetColor === color)));
        $$('[name="m2-color"]', look).forEach(input => { input.checked = input.value === color; });
        $$('[name="m2-mode"]', look).forEach(input => { input.checked = input.value === mode(); });
        $('[name="m2-colorful"]', look).checked = !body.classList.contains('m2-calm');
        for (const name of ['compact', 'large']) $(`[name="m2-${name}"]`, look).checked = body.classList.contains('m2-' + name);
        $$('[name="m2-part"]', look).forEach(input => { input.checked = !hidden().includes(input.value); });
    };
    const setMode = value => {
        store.set('mode', value);
        const on = value === 'system' ? system.matches : value === 'dark';
        body.classList.toggle('dark-mode', on);
        cookie('xoops_dark_mode', on ? '1' : '0'); // the server and the modules read it
        showLook();
    };
    const setColor = value => { store.set('color', body.dataset.m2Color = value); showLook(); };
    const setSwitch = (name, on) => store.set(name, body.classList.toggle('m2-' + name, on) ? '1' : '0');
    const setHidden = names => store.set('hide', body.dataset.m2Hide = names.join(' '));
    if (mode() === 'system') setMode('system');
    system.addEventListener('change', () => { if (store.get('mode') === 'system') setMode('system'); });
    dark.addEventListener('click', () => setMode(body.classList.contains('dark-mode') ? 'light' : 'dark'));
    $$('[data-m2-set-color]').forEach(button => button.addEventListener('click', () => setColor(button.dataset.m2SetColor)));
    $('[data-m2-look]').addEventListener('click', () => { showLook(); look.showModal(); });
    look.addEventListener('change', ({ target }) => {
        if (target.name === 'm2-mode') setMode(target.value);
        else if (target.name === 'm2-color') setColor(target.value);
        else if (target.name === 'm2-colorful') setSwitch('calm', !target.checked);
        else if (target.name === 'm2-part') setHidden(target.checked ? hidden().filter(name => name !== target.value) : [...hidden(), target.value]);
        else setSwitch(target.name.slice(3), target.checked);
    });
    $('[data-m2-reset]').addEventListener('click', () => {
        for (const name of ['calm', 'compact', 'large']) setSwitch(name, false);
        setHidden([]);
        setColor('');
        setMode('light');
    });
    showLook();

    // Search: the entries of the menu at once, and what the modules find
    const dialog = $('#m2-search'), query = $('input', dialog), results = $('.m2-results', dialog);
    const label = link => (link.title || link.textContent).trim();
    const pages = [...$$('.m2-nav > .m2-link, .m2-group .m2-link'), ...$$('.m2-sections a, .mt-tabs a[href], #buttonbar_mod a[href]')]
        .map(link => ({ url: link.href, label: label(link), detail: $('summary span', link.closest('.m2-group') ?? document.createElement('i'))?.textContent ?? document.title.split(' · ')[0] }));
    let request, timer;
    const select = link => {
        $$('a[aria-selected]', results).forEach(other => other.removeAttribute('aria-selected'));
        link?.setAttribute('aria-selected', 'true');
        link?.scrollIntoView({ block: 'nearest' });
    };
    const list = (title, items) => {
        if (!items.length) return;
        const heading = document.createElement('h3');
        heading.textContent = title;
        results.append(heading);
        for (const item of items) {
            const url = new URL(item.url, location.href);
            if (url.origin !== location.origin || !['http:', 'https:'].includes(url.protocol)) continue;
            const link = document.createElement('a'), detail = document.createElement('small');
            link.href = url.href;
            link.append(item.label, detail);
            detail.textContent = item.detail ?? '';
            results.append(link);
        }
    };
    const find = () => {
        const text = query.value.trim().toLowerCase();
        const own = pages.filter(page => page.label.toLowerCase().includes(text))
            .sort((a, b) => b.label.toLowerCase().startsWith(text) - a.label.toLowerCase().startsWith(text)).slice(0, text ? 12 : 60);
        results.replaceChildren();
        list(dialog.dataset.pages, own);
        select($('a', results));
        clearTimeout(timer);
        request?.abort();
        const none = () => { if (!results.childElementCount) results.textContent = dialog.dataset.none; };
        if (!dialog.dataset.endpoint || text.length < 2) { none(); return; }
        timer = setTimeout(async () => {
            request = new AbortController();
            try {
                const url = new URL(dialog.dataset.endpoint);
                url.searchParams.set('q', query.value.trim());
                const response = await fetch(url, { signal: request.signal });
                const known = new Set(own.map(page => page.url));
                if (response.ok) list(dialog.dataset.more, (await response.json()).filter(item => !known.has(new URL(item.url, location.href).href)));
                if (!$('a[aria-selected]', results)) select($('a', results));
                none();
            } catch (error) {
                if (error.name !== 'AbortError') none();
            }
        }, 180);
    };
    const search = () => {
        if (dialog.open) return;
        showMenu(false);
        dialog.showModal();
        query.select();
        find();
    };
    $$('[data-m2-search]').forEach(button => button.addEventListener('click', search));
    query.addEventListener('input', find);
    dialog.addEventListener('keydown', event => {
        const links = $$('a', results), index = links.findIndex(link => link.hasAttribute('aria-selected'));
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const next = links[(index + (event.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length];
            select(next);
            if (results.contains(document.activeElement)) next?.focus();
        } else if (event.key === 'Enter' && event.target === query) {
            event.preventDefault();
            links[index]?.click();
        }
    });
    $$('.m2-dialog').forEach(box => box.addEventListener('click', event => {
        const { left, right, top, bottom } = box.getBoundingClientRect(), { clientX: x, clientY: y } = event;
        if (event.target === box && (x < left || x > right || y < top || y > bottom)) box.close();
    }));
    // before the search of a single module gets the key
    window.addEventListener('keydown', event => {
        if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            event.stopImmediatePropagation();
            search();
        } else if (event.key === 'Escape') {
            if (body.classList.contains('m2-menu-open')) showMenu(false);
            $$('.m2-new[open]').forEach(menu => { menu.open = false; });
        }
    }, true);
    document.addEventListener('click', event => $$('.m2-new[open]').forEach(menu => { if (!menu.contains(event.target)) menu.open = false; }));

    // Help of the system pages
    const help = on => {
        body.classList.toggle('help-active', on);
        $$('.tips, #xo-system-help, .xo-help-content').forEach(part => part.classList.toggle('help-visible', on));
        cookie('xoops_help_visible', on ? '1' : '0');
    };
    $$('.help_view').forEach(button => button.addEventListener('click', event => { event.preventDefault(); help(true); }));
    $$('.help_hide').forEach(button => button.addEventListener('click', event => { event.preventDefault(); help(false); }));
    if (/(?:^|; )xoops_help_visible=1/.test(document.cookie)) help(true);

    // Preferences: find a setting, and save from everywhere on a long page
    const form = $('#pref_form');
    if (form) {
        const rows = $$('tr', form).filter(row => $('td.head', row));
        if (rows.length > 6) {
            form.before($('#m2-pref-tools').content.cloneNode(true));
            const filter = $('.m2-filter');
            filter.addEventListener('input', () => {
                const text = filter.value.trim().toLowerCase();
                rows.forEach(row => { row.hidden = !$('td.head', row).textContent.toLowerCase().includes(text); });
            });
            filter.addEventListener('keydown', event => { if (event.key === 'Enter') event.preventDefault(); });
        }
        const save = $('input[type="submit"]', form);
        form.addEventListener('input', () => {
            if ($('.m2-save', form)) return;
            form.append($('#m2-save-bar').content.cloneNode(true));
            // the handler of this form reads the name of the button
            $('.m2-save [type="submit"]', form).addEventListener('click', event => { if (save) { event.preventDefault(); save.click(); } });
        });
        form.addEventListener('reset', () => $('.m2-save', form)?.remove());
    }

    // Rights of a group: modules by name, as in the menu. The order in the page has no meaning for the form
    const rights = $('#groupform');
    if (rights) {
        const byName = new Intl.Collator(document.documentElement.lang || undefined, { sensitivity: 'base', numeric: true });
        const text = part => part.textContent.trim();
        ['admin_mids[]', 'read_mids[]'].forEach(name => {
            const cells = $$(`input[name="${name}"]`, rights).map(input => input.closest('td'));
            cells[0]?.parentNode.append(...cells.sort((a, b) => byName.compare(text(a), text(b))));
        });
        // blocks: a name and a table for each module; the system stays first
        const cell = $('input[name="read_bids[]"]', rights)?.closest('table').parentNode;
        if (cell) {
            const parts = $$(':scope > strong', cell).map(title => {
                const nodes = [title];
                while (nodes.at(-1).nextSibling && nodes.at(-1).nextSibling.nodeName !== 'STRONG') nodes.push(nodes.at(-1).nextSibling);
                return nodes;
            });
            const [first, ...others] = parts;
            others.sort((a, b) => byName.compare(text(a[0]), text(b[0])));
            cell.append(...[first, ...others].flat());
        }
    }

    // Pages opened lately, for the start page
    const current = $('.m2-group [aria-current]');
    if (current && !location.search.match(/[?&]op=(?!list|show|mod|edit|new|showmod)/)) {
        const tab = $('.mt-tabs a[aria-current="page"], #buttonbar_mod #current a, .m2-sections a[aria-current]')?.textContent.trim();
        const where = label(current), name = 'recent.' + body.dataset.m2User, url = location.pathname + location.search;
        const page = { url, title: tab ? `${where}: ${tab}` : where, where: $('summary span', current.closest('.m2-group')).textContent };
        store.set(name, JSON.stringify([page, ...store.list(name).filter(other => other.url !== url && other.title !== page.title)].slice(0, 12)));
    }
})();
