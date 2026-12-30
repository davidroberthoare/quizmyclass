(() => {
    'use strict';

    // Re-reads the results page while a quiz is live and swaps in the changed part.
    const region = document.querySelector('[data-live-results]');
    const status = document.querySelector('[data-live-status]');
    if (!region) {
        return;
    }

    const busy = () => document.querySelector('.modal-in') !== null
        || region.contains(document.activeElement) && document.activeElement.matches('input, textarea, select');
    const say = (text) => {
        if (status.textContent !== text) {
            status.textContent = text;
        }
    };

    const refresh = async () => {
        if (document.hidden || busy()) {
            return;
        }
        try {
            const response = await fetch(window.location.href, { credentials: 'same-origin', cache: 'no-store' });
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = page.querySelector('[data-live-results]');
            if (!response.ok || !next) {
                // The quiz was closed, or the session ended: say so instead of showing stale numbers as live.
                say('Live updates stopped. Reload the page.');
                return;
            }
            if (!busy() && next.innerHTML !== region.innerHTML) {
                region.innerHTML = next.innerHTML;
            }
            say('Live: up to date.');
        } catch (error) {
            say('Could not refresh. Trying again…');
        }
    };

    window.setInterval(refresh, 5000);
})();
