// Shared behaviour for logged-in pages.
// The CSRF token lives in <meta name="csrf-token"> — send it on every fetch POST.
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

window.postJson = function postJson(url, data) {
    const body = data instanceof FormData ? data : new FormData();

    if (!(data instanceof FormData) && data) {
        Object.entries(data).forEach(([key, value]) => body.append(key, value));
    }

    body.append('csrf_token', csrfToken);

    return fetch(url, {
        method: 'POST',
        body,
        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
    }).then((response) => response.json());
};

// Confirm before any destructive action marked data-confirm.
document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-confirm]');

    if (trigger && !window.confirm(trigger.dataset.confirm)) {
        event.preventDefault();
    }
});
