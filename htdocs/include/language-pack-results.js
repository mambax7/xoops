/* Latest language-pack report in this browser tab. No HTML or credentials are stored. */
(() => {
    'use strict';
    const key = scope => 'xoops-language-report:' + location.pathname + ':' + scope;
    window.XoopsLanguagePackResults = {
        remember(container, scope) {
            try {
                // ponytail: retain only the latest bounded report; use receipts for a full audit history.
                const text = container.children?.length ? Array.from(container.children, child => child.textContent).join('\n\n') : container.textContent;
                sessionStorage.setItem(key(scope), JSON.stringify({time: Date.now(), text: text.slice(0, 100000)}));
            } catch (_) { /* Storage can be disabled; the current report still works. */ }
        },
        forget(container, scope) {
            try {
                sessionStorage.removeItem(key(scope));
            } catch (_) { /* Storage can be disabled; hiding the report is enough then. */ }
            container.replaceChildren();
            container.hidden = true;
        },
        restore(container, scope) {
            try {
                const report = JSON.parse(sessionStorage.getItem(key(scope)) || 'null');
                if (!report || typeof report.text !== 'string' || !Number.isFinite(report.time)
                    || Date.now() - report.time > 86400000 || report.text.length > 100000) return;
                container.textContent = report.text;
                container.style.whiteSpace = 'pre-wrap';
                container.hidden = false;
            } catch (_) { /* Missing, corrupt or inaccessible storage must not block installation. */ }
        },
    };
})();
