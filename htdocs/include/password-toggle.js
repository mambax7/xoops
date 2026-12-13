document.querySelectorAll('button[data-password-toggle]').forEach((button) => {
    const ids = button.dataset.passwordToggle;
    const fields = ids.trim().split(/\s+/).map((id) => document.getElementById(id));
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

    button.setAttribute('aria-controls', ids);
    button.addEventListener('click', () => setVisible(button.getAttribute('aria-pressed') !== 'true'));
    button.form.addEventListener('submit', () => setVisible(false));
    button.hidden = false;
});
