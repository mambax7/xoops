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
