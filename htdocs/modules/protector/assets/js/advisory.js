/**
 * Security Advisory of Protector: can a browser open files in XOOPS_TRUST_PATH?
 *
 * @license GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
document.addEventListener('DOMContentLoaded', async function () {
    'use strict';

    const page = document.querySelector('.pr-advisory');
    if (!page) {
        return;
    }
    const labels = JSON.parse(page.dataset.labels);
    const summary = page.querySelector('.pr-summary');

    function summarize() {
        const count = (state) => page.querySelectorAll('[data-state="' + state + '"]').length;
        const bad = count('bad');
        summary.dataset.level = bad ? 'bad' : 'ok';
        summary.textContent = (bad ? summary.dataset.bad : summary.dataset.good)
            .replace('%1$s', bad || count('ok'))
            .replace('%2$s', page.querySelectorAll('.pr-check').length);
    }

    // The files answer with a picture and with the words "ALERT from Protector" when the web server shows them.
    async function isOpen(url) {
        // a server that does not answer must not hold up the page
        const options = {cache: 'no-store', credentials: 'omit', signal: AbortSignal.timeout(8000)};
        const results = await Promise.allSettled([
            fetch(url + '/public_check.png', options)
                .then((picture) => picture.ok && (picture.headers.get('Content-Type') || '').startsWith('image/')),
            fetch(url + '/public_check.php', options)
                .then(async (script) => script.ok && (await script.text()).includes('ALERT from Protector')),
        ]);
        if (results.some((result) => result.value === true)) {
            return true;
        }
        if (results.some((result) => result.status === 'rejected')) {
            throw new Error('no answer'); // one of the two is not enough to say that it is safe
        }
        return false;
    }

    const waiting = page.querySelector('[data-state="wait"]');
    if (waiting) {
        let state = 'hint';
        let label = labels.unknown;
        try {
            state = await isOpen(page.dataset.trustUrl) ? 'bad' : 'ok';
            label = labels[state];
        } catch (error) {
            // another host name than in XOOPS_URL: the link below the text still shows it
        }
        waiting.dataset.state = state;
        waiting.querySelector('.pr-state').textContent = label;
        const list = waiting.parentElement;
        if (state === 'bad') {
            waiting.querySelector('details').open = true;
            list.prepend(waiting);
        } else if (state === 'ok') {
            list.append(waiting);
        }
    }
    summarize();
});