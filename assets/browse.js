/**
 * Browse filtering — a subscriber to the shared `field:input` event.
 *
 * app.js already publishes every input event; this file subscribes and narrows the
 * grid in place. Typing filters instantly (no round trip); pressing Enter submits
 * the form so the server does the same filtering for a shareable URL and for anyone
 * without JavaScript. The server query is the authority either way.
 */
(function () {
    'use strict';

    const list  = document.querySelector('[data-filter-list]');
    const input = document.querySelector('[data-filter-input]');
    const empty = document.querySelector('[data-filter-empty]');

    if (!list || !input) {
        return;
    }

    const cards = [...list.querySelectorAll('.bike-card')];
    let timer = null;

    function applyFilter(term) {
        const needle = term.trim().toLowerCase();
        let shown = 0;

        cards.forEach((card) => {
            const match = needle === '' || card.dataset.search.includes(needle);
            card.classList.toggle('is-filtered-out', !match);
            if (match) shown += 1;
        });

        empty?.classList.toggle('is-hidden', shown > 0);
        RAM.publish('browse:filtered', { term: needle, shown, total: cards.length });
    }

    // Debounce: a keystroke is an event, but filtering on every one of them wastes work.
    RAM.subscribe('field:input', ({ field, value }) => {
        if (field !== input) {
            return;
        }

        window.clearTimeout(timer);
        timer = window.setTimeout(() => applyFilter(value), 140);
    });

    RAM.subscribe('key:escape', ({ target }) => {
        if (target === input && input.value !== '') {
            input.value = '';
            applyFilter('');
        }
    });
}());
