/**
 * Admin verification queue — a subscriber, like everything else.
 *
 * Approve and reject publish through the shared delegated click listener in app.js;
 * this file reacts, calls the endpoint, and updates the card in place. No page reload,
 * and no second click handler.
 */
(function () {
    'use strict';

    const queue = document.querySelector('[data-review-queue]');

    if (!queue) {
        return;
    }

    const ENDPOINT = window.location.pathname;

    function settle(card, message) {
        card.classList.add('is-settled');
        card.querySelector('.review-actions')?.remove();
        RAM.publish('notify', { type: 'success', message });

        // Fade the card out of the queue once the admin has read the result.
        window.setTimeout(() => {
            card.style.opacity = '0';
            window.setTimeout(() => card.remove(), 260);
        }, 1200);
    }

    function decide(card, id, decision, reason) {
        card.classList.add('is-busy');

        RAM.request(ENDPOINT, { id, decision, reason: reason ?? '' })
            .then((result) => {
                settle(card, result.message);

                const badge = document.querySelector('.nav-item.active .nav-badge');
                if (badge) {
                    badge.textContent = result.pending;
                    badge.classList.toggle('is-hidden', result.pending === 0);
                }

                RAM.publish('verification:reviewed', { id, decision });
            })
            .catch((error) => {
                RAM.publish('notify', { type: 'error', message: error.message });
            })
            .finally(() => card.classList.remove('is-busy'));
    }

    RAM.subscribe('action', ({ action, dataset, source }) => {
        if (action !== 'verification:approve' && action !== 'verification:reject') {
            return;
        }

        const card = source.closest('[data-review-id]');

        if (action === 'verification:approve') {
            decide(card, dataset.id, 'VERIFIED');
            return;
        }

        // A rejection must tell the user what to fix.
        const reason = window.prompt('Why is this being rejected? The user will see this.');

        if (reason === null) {
            return;
        }

        if (reason.trim() === '') {
            RAM.publish('notify', { type: 'error', message: 'A reason is required to reject.' });
            return;
        }

        decide(card, dataset.id, 'REJECTED', reason.trim());
    });
}());
