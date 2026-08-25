/**
 * Notification bell — a subscriber, not a script that runs top to bottom.
 *
 * It never listens for clicks itself. app.js owns the one delegated click listener
 * and publishes `action`; this file subscribes and reacts. Two independent features
 * can react to the same click without knowing about each other.
 */
(function () {
    'use strict';

    const panel   = document.querySelector('#notification-panel');
    const badge   = document.querySelector('[data-notification-count]');
    const list    = document.querySelector('[data-notification-list]');
    const ENDPOINT = document.body.dataset.notificationsUrl ?? 'api/notifications.php';

    if (!panel || !list) {
        return;
    }

    function render(notifications) {
        list.innerHTML = '';

        if (!notifications.length) {
            list.innerHTML = '<li class="empty">Nothing yet.</li>';
            return;
        }

        notifications.forEach((notification) => {
            const item = document.createElement('li');
            item.className = notification.unread ? 'is-unread' : '';
            item.dataset.action = 'notifications:read';
            item.dataset.id = notification.id;
            item.dataset.link = notification.link ?? '';

            const title = document.createElement('strong');
            title.textContent = notification.title;

            const when = document.createElement('small');
            when.textContent = notification.when;

            item.append(title, when);

            if (notification.body) {
                const body = document.createElement('span');
                body.textContent = notification.body;
                item.append(body);
            }

            list.append(item);
        });
    }

    function setCount(count) {
        if (!badge) return;

        badge.textContent = count;
        badge.classList.toggle('is-hidden', count === 0);
    }

    function load() {
        return RAM.request(ENDPOINT, {}, { method: 'GET', label: 'notifications' })
            .then((result) => {
                setCount(result.count);
                render(result.notifications);
                RAM.publish('notifications:loaded', result);
            })
            .catch(() => {
                list.innerHTML = '<li class="empty">Could not load notifications.</li>';
            });
    }

    // --- subscribers -----------------------------------------------------------

    RAM.subscribe('action', ({ action, dataset, source }) => {
        if (action === 'notifications:toggle') {
            const open = panel.classList.toggle('is-open');
            source.setAttribute('aria-expanded', String(open));

            if (open) {
                load();
            }
            return;
        }

        if (action === 'notifications:read') {
            RAM.request(ENDPOINT, { id: dataset.id }).then((result) => {
                setCount(result.count);
                source.classList.remove('is-unread');

                if (dataset.link) {
                    window.location.href = dataset.link;
                }
            });
            return;
        }

        if (action === 'notifications:read-all') {
            RAM.request(ENDPOINT, { all: 1 }).then((result) => {
                setCount(result.count);
                list.querySelectorAll('.is-unread').forEach((row) => row.classList.remove('is-unread'));
                RAM.publish('notify', { type: 'success', message: 'All notifications marked read.' });
            });
        }
    });

    // Escape closes the panel — published by the keyboard listener in app.js.
    RAM.subscribe('key:escape', () => {
        panel.querySelector('.bell')?.setAttribute('aria-expanded', 'false');
    });

    // A click anywhere else closes it. Registered in the capture phase so it runs
    // before the delegated action handler re-opens it.
    document.addEventListener('click', (event) => {
        if (!panel.contains(event.target)) {
            panel.classList.remove('is-open');
            panel.querySelector('.bell')?.setAttribute('aria-expanded', 'false');
        }
    });
}());
