/* Shared language selector. Copyright XOOPS Project, GPL-2.0-or-later. */
(() => {
    'use strict';
    if (window.XoopsLanguageSelect) {
        window.XoopsLanguageSelect.init();
        return;
    }
    const initialized = new WeakSet();
    let serial = 0;
    let active = null;

    function enhance(select) {
        if (initialized.has(select) || select.multiple || select.size > 1) return;
        let flags;
        try { flags = JSON.parse(select.dataset.languageFlags || '{}'); }
        catch { return; } // Malformed metadata must leave the native select usable.
        if (!flags || typeof flags !== 'object') return;
        initialized.add(select);
        const id = 'xoops-language-' + (++serial);
        const wrapper = document.createElement('span');
        wrapper.className = 'xoops-language-select';
        select.before(wrapper);
        wrapper.append(select);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'xoops-language-select__button';
        button.setAttribute('role', 'combobox');
        button.setAttribute('aria-haspopup', 'listbox');
        button.setAttribute('aria-expanded', 'false');
        button.setAttribute('aria-controls', id);
        const labelIds = Array.from(select.labels || [], (label, index) => {
            if (!label.id) label.id = id + '-label-' + index;
            return label.id;
        });
        const labelledBy = select.getAttribute('aria-labelledby') || labelIds.join(' ');
        if (labelledBy) button.setAttribute('aria-labelledby', labelledBy);
        else button.setAttribute('aria-label', select.getAttribute('aria-label') || select.title || select.name);
        if (select.hasAttribute('aria-describedby')) button.setAttribute('aria-describedby', select.getAttribute('aria-describedby'));
        wrapper.append(button);
        const list = document.createElement('div');
        list.id = id;
        list.className = 'xoops-language-select__list';
        list.setAttribute('role', 'listbox');
        if (labelledBy) list.setAttribute('aria-labelledby', labelledBy);
        else list.setAttribute('aria-label', button.getAttribute('aria-label'));
        let items = [];
        let current = -1;
        let search = '';
        let searchTime = 0;
        const disabled = option => option.disabled || option.parentElement?.disabled;

        function content(option) {
            const row = document.createElement('span');
            row.className = 'xoops-language-select__content';
            const icon = document.createElement('span');
            icon.className = 'xoops-language-select__flag';
            icon.setAttribute('aria-hidden', 'true');
            icon.textContent = '◎';
            const source = option?.dataset.flag || flags[option?.value];
            if (source) {
                try {
                    const url = new URL(source, document.baseURI);
                    if (url.origin === location.origin && /^https?:$/.test(url.protocol)) {
                        const image = document.createElement('img');
                        image.src = url.href;
                        image.alt = '';
                        image.addEventListener('error', () => { icon.textContent = '◎'; });
                        icon.replaceChildren(image);
                    }
                } catch { /* Keep the neutral icon for invalid URLs. */ }
            }
            const label = document.createElement('bdi');
            label.textContent = option?.textContent || '';
            label.dir = option?.dir || 'auto';
            if (option?.lang) label.lang = option.lang;
            row.append(icon, label);
            return row;
        }
        function sync() {
            button.replaceChildren(content(select.options[select.selectedIndex]));
            button.disabled = select.matches(':disabled');
            button.setAttribute('aria-required', String(select.required));
        }
        function close() {
            list.remove();
            button.setAttribute('aria-expanded', 'false');
            button.removeAttribute('aria-activedescendant');
            if (active?.button === button) active = null;
        }
        function highlight(index) {
            if (!items[index] || disabled(select.options[index])) return;
            current = index;
            items.forEach((item, i) => item.classList.toggle('is-active', i === current));
            button.setAttribute('aria-activedescendant', items[index].id);
            items[index].scrollIntoView({block: 'nearest'});
        }
        function choose() {
            if (current < 0 || disabled(select.options[current])) return;
            const changed = select.selectedIndex !== current;
            select.selectedIndex = current;
            close();
            sync();
            if (changed) {
                select.dispatchEvent(new Event('input', {bubbles: true}));
                select.dispatchEvent(new Event('change', {bubbles: true}));
            }
        }
        function open() {
            if (select.matches(':disabled') || !select.options.length) return;
            active?.close();
            list.replaceChildren();
            items = Array.from(select.options, (option, index) => {
                const item = document.createElement('div');
                item.id = id + '-' + index;
                item.className = 'xoops-language-select__option';
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', String(option.selected));
                item.setAttribute('aria-disabled', String(!!disabled(option)));
                item.append(content(option));
                item.addEventListener('pointerdown', event => event.preventDefault());
                item.addEventListener('click', () => {
                    if (!disabled(option)) { current = index; choose(); button.focus(); }
                });
                list.append(item);
                return item;
            });
            document.body.append(list);
            const bounds = button.getBoundingClientRect();
            const style = getComputedStyle(button);
            list.style.direction = style.direction;
            list.style.font = style.font;
            list.style.backgroundColor = style.backgroundColor;
            list.style.color = style.color;
            const below = innerHeight - bounds.bottom - 8;
            const above = bounds.top - 8;
            const height = Math.min(320, Math.max(below, above));
            list.style.maxHeight = Math.max(44, height) + 'px';
            list.style.width = Math.min(Math.max(bounds.width, 220), innerWidth - 16) + 'px';
            // Physical viewport coordinates, independent of the text direction.
            list.style.left = Math.max(8, Math.min(bounds.left, innerWidth - list.offsetWidth - 8)) + 'px';
            list.style.top = (below >= Math.min(320, list.scrollHeight) || below >= above
                ? bounds.bottom + 4 : Math.max(8, bounds.top - list.offsetHeight - 4)) + 'px';
            button.setAttribute('aria-expanded', 'true');
            active = {button, list, close};
            current = -1;
            highlight(select.selectedIndex);
            if (current < 0) highlight(Array.from(select.options).findIndex(option => !disabled(option)));
        }
        button.addEventListener('click', () => active?.button === button ? close() : open());
        button.addEventListener('keydown', event => {
            const opened = active?.button === button;
            if (event.key === 'Escape') { if (opened) event.preventDefault(); close(); return; }
            if (event.key === 'Tab') { if (opened) choose(); return; }
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                if (opened) choose(); else open();
                return;
            }
            if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
                event.preventDefault();
                if (!opened) open();
                const step = event.key === 'ArrowUp' || event.key === 'End' ? -1 : 1;
                let next = event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1 : current + step;
                while (next >= 0 && next < items.length && disabled(select.options[next])) next += step;
                highlight(next);
            } else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
                event.preventDefault();
                if (!opened) open();
                search = Date.now() - searchTime < 700 ? search + event.key : event.key;
                searchTime = Date.now();
                const index = Array.from(select.options).findIndex(option =>
                    !disabled(option) && option.textContent.trim().toLocaleLowerCase().startsWith(search.toLocaleLowerCase()));
                highlight(index);
            }
        });
        button.addEventListener('blur', close);
        select.addEventListener('change', sync);
        select.addEventListener('focus', () => button.focus());
        select.addEventListener('invalid', () => { button.setAttribute('aria-invalid', 'true'); button.focus(); });
        select.addEventListener('change', () => button.removeAttribute('aria-invalid'));
        select.form?.addEventListener('reset', () => setTimeout(() => { close(); sync(); button.removeAttribute('aria-invalid'); }, 0));
        new MutationObserver(() => { close(); sync(); }).observe(select, {subtree: true, childList: true, attributes: true, characterData: true});
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');
        select.classList.add('xoops-language-select__native');
        sync();
    }
    function init(root = document) {
        if (root.matches?.('select[data-xoops-language-select]')) enhance(root);
        root.querySelectorAll?.('select[data-xoops-language-select]').forEach(enhance);
    }
    document.addEventListener('pointerdown', event => {
        if (active && !active.button.contains(event.target) && !active.list.contains(event.target)) active.close();
    });
    document.addEventListener('scroll', event => { if (active && !active.list.contains(event.target)) active.close(); }, true);
    window.addEventListener('resize', () => active?.close());
    window.XoopsLanguageSelect = {init};
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => init());
    else init();
    new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(node => {
        if (node.nodeType === 1) init(node);
    }))).observe(document.documentElement, {childList: true, subtree: true});
})();
