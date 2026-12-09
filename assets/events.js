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

    // ---------------------------------------------------------------- dialogs

    // Every "are you sure?" on the site publishes ui:confirm-requested instead of calling window.confirm(),
    // so all pop-ups share one RentAMoto-styled dialog. The handler calls request.answer(true | false).
    //   { kicker, title, message, confirmLabel, cancelLabel, tone: 'danger' | undefined, answer(ok) }
    bus.on('ui:confirm-requested', (request) => {
        const previousFocus = document.activeElement;

        const dialog = document.createElement('div');
        dialog.className = 'rental-modal ui-dialog' + (request.tone === 'danger' ? ' is-danger' : '');
        dialog.innerHTML =
            '<div class="rental-modal-backdrop" data-answer="no"></div>'
            + '<section class="rental-modal-card" role="alertdialog" aria-modal="true" aria-labelledby="ui-dialog-title" aria-describedby="ui-dialog-message">'
            + '<p class="modal-kicker"></p>'
            + '<h2 id="ui-dialog-title"></h2>'
            + '<p id="ui-dialog-message" class="ui-dialog-message"></p>'
            + '<div class="ui-dialog-actions">'
            + '<button type="button" class="button secondary" data-answer="no"></button>'
            + '<button type="button" class="button" data-answer="yes"></button>'
            + '</div></section>';

        // textContent, never innerHTML, for the words: they can contain amounts and names.
        dialog.querySelector('.modal-kicker').textContent = request.kicker || 'Please confirm';
        dialog.querySelector('h2').textContent = request.title || 'Are you sure?';
        dialog.querySelector('.ui-dialog-message').textContent = request.message || '';
        dialog.querySelector('[data-answer="no"].button').textContent = request.cancelLabel || 'Cancel';
        dialog.querySelector('[data-answer="yes"]').textContent = request.confirmLabel || 'Confirm';

        const buttons = [...dialog.querySelectorAll('button')];
        const close = (ok) => {
            document.removeEventListener('keydown', onKey, true);
            dialog.remove();
            if (previousFocus && previousFocus.focus) {
                previousFocus.focus();
            }
            request.answer(ok);
        };
        const onKey = (key) => {
            if (key.key === 'Escape') {
                key.preventDefault();
                close(false);
            } else if (key.key === 'Tab') {
                // Keep focus inside the dialog: wrap between its two buttons.
                const next = buttons.indexOf(document.activeElement) === 0 ? 1 : 0;
                key.preventDefault();
                buttons.at(key.shiftKey ? 1 - next : next).focus();
            }
        };

        dialog.addEventListener('click', (click) => {
            const choice = click.target.closest('[data-answer]');
            if (choice) {
                close(choice.dataset.answer === 'yes');
            }
        });
        document.addEventListener('keydown', onKey, true);
        document.body.appendChild(dialog);
        // A destructive action starts on the safe choice; anything else on the main button.
        buttons.at(request.tone === 'danger' ? 0 : 1).focus();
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

    // Ask before anything that cannot be undone. Any data-event form that carries data-confirm is held back,
    // the styled dialog asks (ui:confirm-requested), and a "yes" sends the form through the bus again.
    // Wording: data-confirm (message), data-confirm-title, data-confirm-ok, data-confirm-cancel, data-confirm-tone.
    // A '*' handler runs after the event's own handlers, so a form that failed validation is never asked about.
    bus.on('*', (event, name) => {
        const form = event && event.form;
        if (!name.endsWith('-requested') || !form || !form.dataset.confirm || event.cancelled) {
            return;
        }
        if (form.dataset.confirmed === 'true') {
            delete form.dataset.confirmed;
            return;
        }

        event.cancel();
        bus.emit('ui:confirm-requested', {
            title: form.dataset.confirmTitle,
            message: form.dataset.confirm,
            confirmLabel: form.dataset.confirmOk,
            cancelLabel: form.dataset.confirmCancel,
            tone: form.dataset.confirmTone,
            answer(ok) {
                if (ok) {
                    form.dataset.confirmed = 'true';
                    form.requestSubmit();
                }
            },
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
