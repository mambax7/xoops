(() => {
    const panel = document.getElementById('composer-packages');
    if (!panel) {
        return;
    }

    const form = panel.querySelector('[data-composer-check]');
    const button = form.querySelector('button');
    const status = panel.querySelector('[data-composer-status]');
    const rows = panel.querySelectorAll('[data-composer-package]');
    form.addEventListener('submit', async event => {
        event.preventDefault();
        button.disabled = true;
        status.textContent = status.dataset.checking;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: new URLSearchParams(new FormData(form))
            });
            if (!response.ok) {
                throw new Error('Release check failed');
            }
            const { complete, updates } = await response.json();
            let found = false;
            for (const row of rows) {
                const newer = updates[row.dataset.composerPackage] || '';
                row.querySelector('[data-newer-version]').textContent = newer;
                row.classList.toggle('has-update', Boolean(newer));
                found ||= Boolean(newer);
            }
            status.textContent = complete ? (found ? status.dataset.checked : status.dataset.current) : status.dataset.incomplete;
        } catch {
            status.textContent = status.dataset.unavailable;
        } finally {
            button.disabled = false;
        }
    });
})();
