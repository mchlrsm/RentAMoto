/**
 * RentAMoto event core.
 *
 * Everything interactive in this app is event-driven: nothing runs top to bottom
 * waiting for the next line. Code registers listeners, and the browser calls them
 * when something happens.
 *
 *   event source  — the element where the event originates (button, form, input)
 *   event         — click, submit, input, keydown, focus, blur
 *   listener      — addEventListener, registered once at document level
 *   handler       — the function the browser runs when the event fires
 *   publisher     — code announcing that something happened (RAM.publish)
 *   subscriber    — code reacting to it (RAM.subscribe), unaware of the publisher
 *
 * PHP remains the authority. JavaScript only improves the experience.
 */
window.RAM = (function () {
    'use strict';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    // ---------------------------------------------------------------- 1. notification center
    // Observer / subscriber. Publishers never touch the DOM, and subscribers never
    // know who published — that loose coupling is the point.

    const subscribers = {};
    const history = [];

    function subscribe(eventName, subscriber) {
        (subscribers[eventName] ??= []).push(subscriber);

        return function unsubscribe() {
            subscribers[eventName] = subscribers[eventName].filter((s) => s !== subscriber);
        };
    }

    function once(eventName, subscriber) {
        const off = subscribe(eventName, (payload) => {
            off();
            subscriber(payload);
        });

        return off;
    }

    function publish(eventName, payload = {}) {
        history.push({ eventName, payload, at: new Date() });
        if (history.length > 50) history.shift();

        (subscribers[eventName] ?? []).forEach((subscriber) => {
            try {
                subscriber(payload, eventName);
            } catch (error) {
                console.error(`subscriber for "${eventName}" failed`, error);
            }
        });

        // Mirror onto the DOM so plain addEventListener works as well.
        document.dispatchEvent(new CustomEvent(`ram:${eventName}`, { detail: payload }));
    }

    // ---------------------------------------------------------------- 2. asynchronous requests
    // fetch() is asynchronous: it starts the request and returns immediately, so the
    // browser keeps handling other events while PHP works. Each stage is published.

    function request(url, data = {}, options = {}) {
        const body = data instanceof FormData ? data : new FormData();

        if (!(data instanceof FormData)) {
            Object.entries(data).forEach(([key, value]) => body.append(key, value));
        }

        if (!body.has('csrf_token')) {
            body.append('csrf_token', csrfToken);
        }

        const method  = (options.method ?? 'POST').toUpperCase();
        const context = { url, method, label: options.label ?? url };
        publish('request:start', context);

        // A GET carries no body — its values go in the query string instead.
        const target = method === 'GET'
            ? url + '?' + new URLSearchParams([...body].filter(([key]) => key !== 'csrf_token'))
            : url;

        return fetch(target, {
            method,
            body: method === 'GET' ? undefined : body,
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        })
            .then(async (response) => {
                const result = await response.json().catch(() => ({
                    success: false,
                    message: 'The server returned an unreadable response.',
                }));

                if (!response.ok || result.success === false) {
                    throw new Error(result.message || `Request failed (${response.status}).`);
                }

                return result;
            })
            .then((result) => {
                publish('request:success', { ...context, result });

                return result;
            })
            .catch((error) => {
                publish('request:error', { ...context, error });
                throw error;
            })
            .finally(() => publish('request:end', context));
    }

    // ---------------------------------------------------------------- 3. propagation
    // One listener on `document` serves every element, now and in the future, because
    // events bubble up from the target. Elements added later need no wiring.
    //
    // The confirm guard runs in the CAPTURE phase — document → target — so it can stop
    // a destructive click before the bubbling action handler ever sees it.

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-confirm]');

        if (trigger && !window.confirm(trigger.dataset.confirm)) {
            event.preventDefault();
            event.stopPropagation();
            publish('action:cancelled', { action: trigger.dataset.action ?? null });
        }
    }, true);   // <- true = capture phase

    // Bubbling phase: the actual click handler.
    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-action]');

        if (!trigger) {
            return;
        }

        publish('action', {
            action: trigger.dataset.action,
            dataset: { ...trigger.dataset },
            source: trigger,
            originalEvent: event,
        });
    });

    // ---------------------------------------------------------------- 4. form events
    // A form's `submit` event is the reliable source: it fires for a button click,
    // for Enter pressed in a field, and for requestSubmit() alike. Listening only for
    // button clicks would miss the keyboard path.

    document.addEventListener('submit', (event) => {
        const form = event.target;

        // A cancellable published event — subscribers stop a bad submit the same way
        // preventDefault() stops a DOM event.
        const gate = {
            form,
            cancelled: false,
            reason: null,
            cancel(reason) {
                this.cancelled = true;
                this.reason = reason;
            },
        };

        publish('form:validate', gate);

        if (gate.cancelled) {
            event.preventDefault();
            publish('form:invalid', gate);
            return;
        }

        if (!form.matches('[data-async]')) {
            return;   // ordinary forms post normally; PHP validates either way
        }

        event.preventDefault();   // stop the browser's default full-page navigation

        const submitButton = form.querySelector('[type="submit"]');
        const originalText = submitButton?.textContent;

        if (submitButton) {
            submitButton.disabled = true;   // state: blocks a duplicate submission
            submitButton.textContent = submitButton.dataset.busyText ?? 'Working...';
        }

        publish('form:submit', { form, name: form.name || form.id });

        request(form.action, new FormData(form), { label: form.id })
            .then((result) => {
                // A subscriber that sets handled = true takes over from the defaults
                // below — that is how login.js runs its own SweetAlert sequence.
                const outcome = { form, result, handled: false };
                publish('form:success', outcome);

                if (outcome.handled) {
                    return;
                }

                if (result.message) {
                    publish('notify', { type: 'success', message: result.message });
                }

                if (result.redirect) {
                    window.location.href = result.redirect;
                }
            })
            .catch((error) => {
                const failure = { form, error, handled: false };
                publish('form:error', failure);

                if (!failure.handled) {
                    publish('notify', { type: 'error', message: error.message });
                }
            })
            .finally(() => {
                if (submitButton) {
                    submitButton.disabled = false;
                    submitButton.textContent = originalText;
                }
            });
    });

    // ---------------------------------------------------------------- 5. input, focus, blur, keyboard

    // Typing clears the error state left by the last validation pass.
    document.addEventListener('input', (event) => {
        const field = event.target;

        if (!field.matches('input, textarea, select')) {
            return;
        }

        field.removeAttribute('aria-invalid');
        const error = document.querySelector(`#${field.id}-error`);
        if (error) error.textContent = '';

        const counter = document.querySelector(`[data-count-for="${field.id}"]`);
        if (counter) counter.textContent = `${field.value.length}/${field.maxLength}`;

        publish('field:input', { field, value: field.value });
    });

    // focus/blur do not bubble, so they are captured instead (focusin/focusout bubble,
    // both spellings are shown here deliberately).
    document.addEventListener('focusin', (event) => {
        event.target.closest('.field-group')?.classList.add('is-focused');
    });

    document.addEventListener('focusout', (event) => {
        const field = event.target;
        field.closest('.field-group')?.classList.remove('is-focused');

        // Validate on blur — the user has finished with the field.
        if (field.matches('[data-validate]') && field.value !== '') {
            const valid = field.checkValidity();
            field.toggleAttribute('aria-invalid', !valid);
            publish('field:blur', { field, valid });
        }
    });

    // Keyboard: Escape closes whatever is open.
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            publish('key:escape', { target: event.target });
            document.querySelectorAll('[data-dismissible].is-open')
                .forEach((element) => element.classList.remove('is-open'));
        }
    });

    // ---------------------------------------------------------------- 6. built-in subscribers
    // Each is a small, independent reaction. Adding another behaviour means adding a
    // subscriber, not editing the publisher.

    subscribe('notify', ({ type = 'info', message }) => {
        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
        toast.textContent = message;

        (document.querySelector('#toast-stack') ?? document.body).appendChild(toast);
        setTimeout(() => toast.remove(), 4500);
    });

    subscribe('request:start', () => document.body.classList.add('is-loading'));
    subscribe('request:end',   () => document.body.classList.remove('is-loading'));

    // The event log panel — present only when a page opts in with #event-log.
    ['action', 'form:submit', 'form:success', 'form:error', 'request:start', 'request:success', 'request:error']
        .forEach((eventName) => subscribe(eventName, (payload) => {
            const log = document.querySelector('#event-log');

            if (!log) {
                return;
            }

            const row = document.createElement('li');
            row.innerHTML = `<code>${eventName}</code> <small>${new Date().toLocaleTimeString()}</small>`;
            log.prepend(row);

            while (log.children.length > 12) {
                log.lastElementChild.remove();
            }
        }));

    return { subscribe, once, publish, request, history, csrfToken };
}());
