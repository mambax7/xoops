/* Modern: help pages. The core and the modules write them as plain HTML; here they get cards, a list of topics and readable headings. */
(() => {
    'use strict';
    const table = document.querySelector('#help-system'), texts = document.querySelector('#m2-help-texts')?.dataset;
    if (!table || !texts) return;
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const element = (tag, name, text) => { const part = document.createElement(tag); if (name) part.className = name; if (text) part.textContent = text; return part; };
    const byName = new Intl.Collator(document.documentElement.lang || undefined, { sensitivity: 'base', numeric: true });
    const plain = text => text.replace(/\s+/g, ' ').trim();
    const same = (a, b) => plain(a).toLowerCase() === plain(b).toLowerCase();
    // the icon that the module has in the menu
    const icon = name => {
        const link = $$('.m2-group [data-m2-module] .m2-link').find(other => same(other.lastElementChild.textContent, name));
        return link?.firstElementChild.cloneNode(true) ?? null;
    };
    const systemIcon = () => $('.m2-group[data-m2-group="system"] a[href*="fct=preferences"] .m2-icon')?.cloneNode(true) ?? null;
    const content = $('#help-content'), menu = $('.xo-help-menu', table);
    table.classList.add('m2-help');
    $$('a br', table).forEach(line => line.replaceWith(' '));

    // Start page of the help: one card for each module
    const titles = menu ? $$('h2', menu) : [];
    if (titles.length > 1) {
        table.classList.add('m2-help-all');
        const cards = titles.map(title => {
            const card = element('section', 'm2-help-card'), links = element('div', 'm2-help-links');
            let next = title.nextElementSibling;
            while (next && next.nodeName !== 'H2') { $$('a', next).forEach(link => { link.textContent = plain(link.textContent); links.append(link); }); next = next.nextElementSibling; }
            const name = plain(title.textContent), first = $('a', links), heading = element('h2'), image = icon(name);
            if (image) heading.append(image);
            if (first) { const link = element('a', '', name); link.href = first.href; heading.append(link); } else heading.append(name);
            if (links.childElementCount === 1) links.replaceChildren();
            card.append(heading, links);
            return card;
        }).filter(card => $('a', card));
        const [system, ...modules] = cards;
        modules.sort((a, b) => byName.compare($('h2', a).textContent, $('h2', b).textContent));
        system.classList.add('m2-help-wide');
        if (!$('.m2-icon', system)) $('h2', system).prepend(systemIcon() ?? '');
        const filter = element('input', 'm2-help-find'), none = element('p', 'm2-muted', texts.none), grid = element('div', 'm2-help-cards');
        filter.type = 'search'; filter.placeholder = texts.find; filter.setAttribute('aria-label', texts.find); none.hidden = true;
        grid.append(system, ...modules);
        filter.addEventListener('input', () => {
            const text = filter.value.trim().toLowerCase();
            grid.classList.toggle('m2-help-found', text !== '');
            let shown = 0;
            for (const card of cards) {
                const whole = $('h2', card).textContent.toLowerCase().includes(text), links = $$('.m2-help-links a', card);
                links.forEach(link => { link.hidden = !whole && !link.textContent.toLowerCase().includes(text); });
                card.hidden = !whole && links.every(link => link.hidden);
                shown += card.hidden ? 0 : 1;
            }
            none.hidden = shown > 0;
        });
        table.replaceWith(Object.assign(element('div', 'm2-help m2-help-all'), { id: 'help-system' }));
        $('#help-system').append(filter, grid, none);
        return;
    }
    if (!content) return;

    // One help page: one container, the topics at the side, the text beside them
    const links = menu ? $$('a', menu) : [];
    const heading = menu && $('h2', menu), name = heading ? plain(heading.textContent) : '';
    if (heading) { const image = icon(name) ?? systemIcon(); if (image) heading.prepend(image); }
    const topicOf = address => {
        const page = new URL(address, location.href).searchParams.get('page');
        return links.find(link => new URL(link.href).searchParams.get('page') === page) ?? null;
    };
    const outline = element('nav', 'm2-help-parts');
    outline.setAttribute('aria-label', texts.parts);
    menu?.after(outline);
    content.tabIndex = -1;

    // Headings in capitals are hard to read; known short forms stay
    const short = /^(XOOPS|PHP|FAQ|SEO|URL|URLS|CSV|RSS|API|HTML|CSS|SQL|PDF|XML|JSON|SMTP|IP|ID|XMF|GPL|USA|CAPTCHA|YOUTUBE|MYSQL)$/;
    const block = /^(H[1-6]|P|UL|OL|DL|DIV|TABLE|PRE|HR|HEADER|BLOCKQUOTE)$/;
    const near = (node, side) => { let other = node[side]; while (other && other.nodeType === 3 && !other.data.trim()) other = other[side]; return other; };

    // The headings for the list at the side
    const listed = parts => {
        if (parts.length < 3 || parts.length > 59) return [];
        const top = Math.min(...parts.map(part => +part.nodeName[1])), upper = parts.filter(part => +part.nodeName[1] === top);
        // a page with the fixed sections (#usage, #troubleshooting) also lists what is inside them
        const fixed = upper.some(part => part.id === 'usage' || part.id === 'troubleshooting');
        return (fixed ? parts.filter(part => +part.nodeName[1] <= top + 1) : upper.length > 2 ? upper : parts).map(part => ({ part, name: !fixed ? '' : +part.nodeName[1] === top ? 'm2-help-section' : 'm2-help-inside' }));
    };
    // What goes with a list of contents: its card, too, when that has nothing else but a heading
    const whole = list => {
        const card = list.parentElement;
        return card.matches('.card') && [...card.childNodes].every(part => part === list || /^H[1-6]$/.test(part.nodeName) || part.nodeType === 8 || (part.nodeType === 3 && !part.data.trim())) ? card : list;
    };
    // A list of contents that has nothing but its own heading and links to parts that the list at the side has, too
    const repeats = (list, head) => {
        const targets = $$('a', list).map(link => link.getAttribute('href') ?? ''), rest = list.cloneNode(true);
        $$('a, h1, h2, h3, h4, h5, h6', rest).forEach(part => part.remove());
        if (!menu || !targets.length || /[\p{L}\p{N}]/u.test(rest.textContent) || $('img, svg, video, input, button', rest)) return false;
        const gone = whole(list);
        const side = listed($$('h2, h3, h4, h5, h6', content).filter(part => !head.contains(part) && !gone.contains(part) && plain(part.textContent)));
        return targets.every(target => {
            const place = target.length > 1 && target.startsWith('#') ? document.getElementById(target.slice(1)) : null;
            return place && place !== content && content.contains(place) && side.some(({ part }) => place.contains(part));
        });
    };

    const show = address => {
        const current = topicOf(address), topic = plain(current?.textContent ?? name);
        links.forEach(link => { if (link === current) link.setAttribute('aria-current', 'page'); else link.removeAttribute('aria-current'); });

        // XOOPS 2.8 sends one header for every page; before, each page brought its own heading
        const old = $('.xo-help-head', content) ?? $('h1', content);
        const admin = $('.xo-help-head a, a[href*="/admin/"]', old?.parentNode ?? document.createElement('i'));
        const isAdmin = admin && old.contains(admin);
        // a page with a colored header needs no second one
        const hero = $('.hero', content), head = hero ?? element('header', 'm2-help-head');
        if (!hero) head.append(element('h1', '', topic || name));
        if (isAdmin && !(hero && $('a', hero))) { const link = element('a', 'm2-help-open', admin.href.includes('/modules/system/') ? texts.openPage : texts.open); link.href = admin.href; head.append(link); }
        if (!head.contains(old)) old?.remove();
        $$('h1', content).filter(other => !head.contains(other)).forEach(other => { const part = element('h2'); part.append(...other.childNodes); other.replaceWith(part); });
        const first = $$('h2, h3, h4, h5, h6', content).find(part => !head.contains(part));
        if (first && same(first.textContent, topic)) { if (first.id) head.id = first.id; first.remove(); }
        // the list at the side takes the place of the list of contents; a list that says more than that stays, and so do several lists
        const lists = $$('.toc', content);
        if (lists.length === 1 && repeats(lists[0], head)) whole(lists[0]).remove();
        content.prepend(head);

        // the path ends with the open page
        const path = $$('#xo-breadcrumb li:not(.xo-help)').at(-1);
        if (path) {
            if (path.dataset.m2Topic || !plain(path.textContent)) { path.dataset.m2Topic = '1'; path.textContent = topic; path.hidden = same(topic, name); }
            else if (!$('a', path)) { path.dataset.m2Topic = '1'; path.textContent = topic; }
        }

        const parts = $$('h2, h3, h4, h5, h6', content).filter(part => !head.contains(part)).filter(part => { if (plain(part.textContent)) return true; part.remove(); return false; });
        parts.forEach(part => {
            const text = plain(part.textContent);
            if (part.childElementCount || !/[A-Z]{4}/.test(text)) return;
            const all = text === text.toUpperCase();
            const words = text.replace(/[A-Z']+(?![a-z])/g, word => (short.test(word) || (!all && word.length < 5) ? word : word.toLowerCase()));
            part.textContent = words.charAt(0).toUpperCase() + words.slice(1);
        });

        // Line breaks that only make gaps between paragraphs
        $$('br', content).forEach(line => {
            const before = near(line, 'previousSibling'), after = near(line, 'nextSibling');
            if (!before || !after || block.test(before.nodeName) || block.test(after.nodeName)) line.remove();
            else if (before.nodeName === 'BR' && near(before, 'previousSibling')?.nodeName === 'BR') line.remove();
        });
        $$('p, div', content).forEach(part => { if (!part.childElementCount && !plain(part.textContent)) part.remove(); });
        if (!plain(content.textContent.replace(head.textContent, '')) && !$('img', content)) content.append(element('p', 'm2-muted', texts.empty));

        // On this page: below the topics, so that these keep their place
        const list = listed(parts.filter(part => part.isConnected)).map(({ part, name: kind }, index) => {
            part.id ||= 'part-' + (index + 1);
            const link = element('a', kind, plain(part.textContent)); link.href = '#' + part.id;
            return link;
        });
        outline.replaceChildren(...(list.length ? [element('strong', '', texts.parts), ...list] : []));
        content.scrollTop = 0;
    };

    // Another topic: only the text is exchanged, the rest of the page stays
    const pages = new Map();
    const load = address => {
        if (!pages.has(address)) {
            pages.set(address, fetch(address, { credentials: 'same-origin' }).then(async response => {
                const page = new DOMParser().parseFromString(await response.text(), 'text/html'), text = $('#help-content', page);
                if (!response.ok || response.redirected || !text || $('script', text)) throw new Error('open the page itself');
                return { title: page.title, text };
            }));
            pages.get(address).catch(() => {});
        }
        return pages.get(address);
    };
    const here = () => location.pathname + location.search;
    let turn = 0, shown = here();
    const open = async (address, remember) => {
        const mine = ++turn;
        try {
            const page = await load(address);
            if (mine !== turn) return;
            if (remember) history.pushState({ m2Help: true }, '', address);
            shown = here();
            document.title = page.title;
            content.replaceChildren(...page.text.cloneNode(true).childNodes);
            show(address);
            content.focus({ preventScroll: true });
        } catch {
            if (mine === turn) location.assign(address);
        }
    };
    // The open page again: back to its beginning
    const toTop = () => {
        ++turn; // stay on this page, whatever is still on its way
        if (location.hash) history.replaceState(history.state, '', here());
        if (getComputedStyle(content).overflowY === 'auto') content.scrollTop = 0; else content.scrollIntoView();
        content.focus({ preventScroll: true });
    };
    // The name of the module leads to its first page; System has many pages and an own start page
    const title = element('a');
    if (heading && links.length) {
        const first = new URL(links[0].href);
        if (first.searchParams.get('mid') === '1') first.searchParams.delete('page');
        title.href = first.href;
        title.append(...heading.childNodes);
        heading.append(title);
    }
    const pageOf = address => new URL(address, location.href).searchParams.get('page');
    [...links, ...(title.href ? [title] : [])].forEach(link => {
        ['pointerenter', 'focus'].forEach(event => link.addEventListener(event, () => load(link.href)));
        link.addEventListener('click', event => {
            if (event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (pageOf(link.href) !== pageOf(location.href)) open(link.href, true);
            else if (shown === here()) toTop();
            else open(link.href, false); // after Back, the page of this address is still on its way
        });
    });
    // A part of this page: only the text moves, the page around it stays where it is
    const goTo = (hash, move = true) => {
        const part = hash.length > 1 ? document.getElementById(decodeURIComponent(hash.slice(1))) : null;
        if (!part || !content.contains(part) || getComputedStyle(content).overflowY !== 'auto') return false;
        if (!move) return true;
        if (shown === here()) ++turn; // stay on this page, whatever is still on its way
        content.scrollTop += part.getBoundingClientRect().top - content.getBoundingClientRect().top - 14;
        part.tabIndex = -1;
        part.focus({ preventScroll: true });
        // on a short page nothing moves, so show where the part is
        const place = part.closest('.card') ?? part;
        place.classList.remove('m2-help-here');
        requestAnimationFrame(() => place.classList.add('m2-help-here'));
        return true;
    };
    table.addEventListener('click', event => {
        const link = event.target.closest('a[href*="#"]');
        if (!link || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        if (link.pathname + link.search !== location.pathname + location.search || !goTo(link.hash)) return;
        event.preventDefault();
        history.replaceState(history.state, '', link.hash);
    });
    addEventListener('popstate', () => { if (here() === shown) ++turn; else open(location.href, false); });
    show(location.href);
    // the address names a part: the browser moves the whole page to it, so take that back when it is done
    // (who has chosen a topic or a field in the meantime stays there)
    const start = () => { if (location.hash && goTo(location.hash, !turn && document.activeElement === document.body)) scrollTo(0, 0); };
    if (document.readyState === 'complete') start(); else addEventListener('load', () => setTimeout(start));
    // the other topics of a module are few; get them while nothing else is to do
    if (links.length < 9) (window.requestIdleCallback ?? (work => setTimeout(work, 600)))(() => links.filter(link => !link.hasAttribute('aria-current')).forEach(link => load(link.href)));
})();
