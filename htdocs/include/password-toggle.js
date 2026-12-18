/**
 * Toggle password visibility in the current form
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
document.querySelectorAll('button[data-password-toggle]').forEach((button) => {
    // Single controls sit beside their input, even when multiple forms use the same field name.
    const ids = button.dataset.passwordToggle.trim();
    const fields = ids ? ids.split(/\s+/).map((id) => document.getElementById(id)) : [button.previousElementSibling];
    if (!button.form || fields.some((field) => !field || field.form !== button.form || field.type !== 'password')) {
        return;
    }

    const showLabel = button.textContent;
    function setVisible(visible) {
        fields.forEach((field) => {
            field.type = visible ? 'text' : 'password';
        });
        button.setAttribute('aria-pressed', String(visible));
        button.textContent = visible ? button.dataset.hideLabel : showLabel;
    }

    if (ids) {
        button.setAttribute('aria-controls', ids);
    }
    button.addEventListener('click', () => setVisible(button.getAttribute('aria-pressed') !== 'true'));
    button.form.addEventListener('submit', () => setVisible(false));
    button.hidden = false;
});
