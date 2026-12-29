/**
 * An eye inside every password field shows what was typed.
 *
 * It needs no change in forms or templates. A field with data-password-toggle="off" gets no eye.
 * The words for the eye come from the button of the field ({xoPasswordToggle}) or from the script tag.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   core
 * @since     2.7.5
 */
(() => {
    const words = document.currentScript?.dataset ?? {};
    const css = `
        .xo-password { position: relative; box-sizing: border-box; min-width: 0; max-width: 100%; }
        .xo-password > .xo-password-eye {
            all: unset; position: absolute; z-index: 6; inset-block: 0; inset-inline-end: 0; box-sizing: border-box; width: 2.5em;
            display: flex; align-items: center; justify-content: center; color: inherit; opacity: 0.7; cursor: pointer;
        }
        .xo-password > .xo-password-eye:hover { opacity: 1; }
        .xo-password > .xo-password-eye:focus-visible { opacity: 1; outline: 2px solid currentColor; outline-offset: -4px; border-radius: 6px; }
        .xo-password-eye > svg { width: 1.25em; height: 1.25em; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }`;
    const sheet = new CSSStyleSheet();
    sheet.replaceSync(css);
    // Edge draws an eye of its own. Other browsers leave this rule out.
    try { sheet.insertRule('.xo-password > input::-ms-reveal { display: none; }'); } catch { /* not Edge */ }
    document.adoptedStyleSheets = [...document.adoptedStyleSheets, sheet];

    function icon(crossed) {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg'), path = document.createElementNS(svg.namespaceURI, 'path');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        path.setAttribute('d', 'M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6Z' + (crossed ? ' M4 4l16 16' : ''));
        svg.append(path);
        return svg;
    }

    /** The frame takes the place of the field in the page, so the eye can stand inside it. */
    function frame(field) {
        const style = getComputedStyle(field), box = document.createElement('span'), parent = getComputedStyle(field.parentElement);
        const { borderRadius, margin, verticalAlign, flexGrow } = style, focused = document.activeElement === field;
        const room = field.parentElement.clientWidth - parseFloat(parent.paddingLeft) - parseFloat(parent.paddingRight);
        // A field in a closed part of the page has no size yet, but its rule says how wide it will be.
        const width = field.offsetWidth;
        const share = !field.offsetWidth && style.width.endsWith('%') ? style.width : '';
        const fills = share !== '' || (field.offsetWidth > 0 && field.offsetWidth >= room - 1);
        const grows = parent.display.endsWith('flex') && parent.flexDirection.startsWith('row') && flexGrow !== '0';

        box.className = 'xo-password';
        box.style.display = fills || grows ? 'block' : 'inline-block';
        box.style.margin = margin;
        box.style.verticalAlign = verticalAlign;
        box.style.width = share;
        if (grows) box.style.flex = '1 1 0';
        field.before(box);
        box.append(field);
        field.style.margin = '0';
        field.style.borderRadius = borderRadius; // in a group of fields, only the outer corners are round
        field.style.paddingInlineEnd = '2.5em';
        if (fills || grows) {
            field.style.boxSizing = 'border-box';
            field.style.width = '100%';
        } else if (field.offsetWidth < width - 1 || field.offsetWidth < box.offsetWidth - 1) {
            // A width such as 50% counts from the frame now: the frame takes it over
            box.style.width = `${width / room * 100}%`;
            field.style.boxSizing = 'border-box';
            field.style.width = '100%';
        }
        if (focused) field.focus();
        return box;
    }

    for (const field of document.querySelectorAll('input[type="password"]')) {
        if (field.dataset.passwordToggle === 'off' || field.closest('.xo-password')) continue;
        const given = field.nextElementSibling?.matches('button[data-password-toggle]') ? field.nextElementSibling : null;
        const show = given?.textContent.trim() || words.show || 'Show password', hide = given?.dataset.hideLabel || words.hide || 'Hide password';
        const eye = given ?? document.createElement('button');

        const setVisible = visible => {
            field.type = visible ? 'text' : 'password';
            eye.title = visible ? hide : show;
            eye.setAttribute('aria-label', eye.title);
            eye.replaceChildren(icon(visible)); // the icon shows what a click does: open eye = show, crossed eye = hide
        };
        eye.type = 'button';
        eye.className = 'xo-password-eye';
        eye.removeAttribute('aria-pressed'); // the name of the button says what it does
        if (field.id) eye.setAttribute('aria-controls', field.id);
        eye.addEventListener('mousedown', event => event.preventDefault()); // the cursor stays in the field
        eye.addEventListener('click', () => setVisible(field.type === 'password'));
        // Hidden again before it is sent, so the browser does not keep it as an ordinary text
        // (a script that calls form.submit() sends no "submit", only "formdata")
        for (const event of ['submit', 'formdata']) field.form?.addEventListener(event, () => setVisible(false));
        setVisible(false);
        given?.remove(); // a group of fields rounds the corners of its last element
        frame(field).append(eye);
        eye.hidden = false;
    }
})();
