// The browser's publish/subscribe bus. Every script publishes events here and subscribes to the ones it
// cares about, so rental.js-style code never calls another feature directly:
//   rental:requested            (simple.js)  booking form submitted
//   message:sent / :received    (chat.js)    chat
//   wallet:topup-requested      a form with data-event="wallet:topup-requested" was submitted ...
//   rental:cancel-requested     ... and so on for every form that carries data-event.
// A handler of a `*-requested` event may call event.cancel() to stop the form being sent.
(function () {
    const handlers = {};

    const bus = (window.RentAMoto = {
        on(name, handler) {
            (handlers[name] = handlers[name] || []).push(handler);
        },
        emit(name, data) {
            (handlers[name] || []).concat(handlers['*'] || []).forEach((handler) => handler(data, name));
        },
    });

    // ---------------------------------------------------------------- notices

    bus.on('ui:notice', (notice) => {
        const main = document.querySelector('main') || document.body;
        let box = main.querySelector('[data-notice]');
        if (!box) {
            box = document.createElement('div');
            box.setAttribute('data-notice', '');
            box.setAttribute('role', 'alert');
            main.prepend(box);
        }
        box.className = 'alert alert-' + (notice.type === 'error' ? 'error' : 'success');
        box.textContent = notice.text;
    });

    // Anything that changes the wallet publishes wallet:changed; every balance on the page follows.
    bus.on('wallet:changed', (change) => {
        const text = '₱' + Number(change.balance).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.querySelectorAll('[data-wallet-balance]').forEach((node) => {
            node.textContent = text;
        });
    });

    // ---------------------------------------------------------------- form events

    // A form with data-event="x:y-requested" publishes that event instead of submitting straight away.
    document.addEventListener('submit', (submitEvent) => {
        const form = submitEvent.target.closest('form[data-event]');
        if (!form || form.dataset.sending === 'true') {
            return;
        }

        submitEvent.preventDefault();

        const event = {
            form,
            values: Object.fromEntries(new FormData(form)),
            cancelled: false,
            cancel(reason) {
                this.cancelled = true;
                if (reason) {
                    bus.emit('ui:notice', { type: 'error', text: reason });
                }
            },
        };

        bus.emit(form.dataset.event, event);

        if (event.cancelled) {
            return;
        }

        form.dataset.sending = 'true';
        const button = form.querySelector('[type="submit"]');
        if (button) {
            button.disabled = true;
        }
        form.submit();
    });

    // ---------------------------------------------------------------- handlers

    // Ask before anything destructive. Forms carry their own wording in data-confirm.
    ['rental:cancel-requested', 'rental:return-requested'].forEach((name) => {
        bus.on(name, (event) => {
            if (!window.confirm(event.form.dataset.confirm || 'Are you sure?')) {
                event.cancel();
            }
        });
    });

    bus.on('wallet:topup-requested', (event) => {
        const amount = Number(event.values.amount);
        if (!Number.isFinite(amount) || amount < 100 || amount > 50000) {
            event.cancel('Top-up must be between ₱100 and ₱50,000.');
        }
    });

    // Both listing forms (owner and admin) take an optional photo: catch the 3 MB limit before uploading.
    bus.on('motorcycle:list-requested', (event) => {
        const photo = event.form.querySelector('input[type="file"]');
        const file = photo && photo.files[0];
        if (file && file.size > 3 * 1024 * 1024) {
            event.cancel('The photo must be 3 MB or smaller.');
        }
    });

    // Choosing a photo publishes photo:selected; a handler shows it in the preview box the input points at.
    document.addEventListener('change', (change) => {
        const input = change.target.closest('input[type="file"][data-preview]');
        if (input) {
            bus.emit('photo:selected', { input, file: input.files[0] || null });
        }
    });

    bus.on('photo:selected', ({ input, file }) => {
        const box = document.querySelector(input.dataset.preview);
        const image = box && box.querySelector('img');
        if (!box || !image) {
            return;
        }
        if (image.dataset.url) {
            URL.revokeObjectURL(image.dataset.url);
            delete image.dataset.url;
        }
        if (file && file.type.startsWith('image/')) {
            image.dataset.url = URL.createObjectURL(file);
            image.src = image.dataset.url;
            box.hidden = false;
        } else {
            box.hidden = true;
        }
    });

    // Quick-amount chips on the wallet page.
    document.addEventListener('click', (click) => {
        const chip = click.target.closest('[data-amount]');
        const input = document.querySelector('#amount');
        if (chip && input) {
            input.value = chip.dataset.amount;
            bus.emit('wallet:amount-picked', { amount: Number(chip.dataset.amount) });
        }
    });

    // Show / Hide on a password field publishes password:toggle-requested; the handler flips the field.
    document.addEventListener('click', (click) => {
        const button = click.target.closest('.password-toggle');
        const input = button && button.closest('.password-wrap')?.querySelector('input');
        if (input) {
            bus.emit('password:toggle-requested', { button, input });
        }
    });

    bus.on('password:toggle-requested', ({ button, input }) => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.textContent = show ? 'Hide' : 'Show';
        button.setAttribute('aria-pressed', String(show));
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        input.focus();
    });
})();
