// Chat as events: submitting publishes `message:sent`; every new message (mine or polled) publishes `message:received`.
(function () {
    const root = document.querySelector('[data-chat]');
    if (!root) {
        return;
    }

    const log = root.querySelector('[data-chat-log]');
    const form = root.querySelector('[data-chat-form]');
    const input = form.querySelector('[name="body"]');
    const errorBox = root.querySelector('[data-chat-error]');
    const me = Number(root.dataset.me);
    let lastId = Number(root.dataset.lastId || 0);

    // The shared bus from events.js (loaded first).
    const on = (name, fn) => RentAMoto.on(name, fn);
    const emit = (name, data) => RentAMoto.emit(name, data);

    function render(message) {
        const item = document.createElement('li');
        item.className = 'msg' + (message.sender_id === me ? ' mine' : '');
        item.dataset.id = message.id;
        const text = document.createElement('p');
        text.textContent = message.body;
        const time = document.createElement('small');
        time.textContent = message.time;
        item.append(text, time);
        return item;
    }

    // Handlers for message:received
    on('message:received', (message) => {
        if (log.querySelector('[data-id="' + message.id + '"]')) {
            return;
        }
        log.appendChild(render(message));
        lastId = Math.max(lastId, message.id);
        log.scrollTop = log.scrollHeight;
    });
    on('message:received', (message) => console.log('message:received', message.id));

    // Handlers for message:sent
    on('message:sent', () => {
        input.value = '';
        input.focus();
    });
    on('message:sent', (data) => {
        const body = new FormData(form);
        body.set('body', data.body);
        errorBox.textContent = '';

        fetch(root.dataset.endpoint, { method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then((response) => response.json())
            .then((result) => {
                if (!result.success) {
                    throw new Error(result.message);
                }
                emit('message:received', result.message);
            })
            .catch((error) => {
                errorBox.textContent = error.message || 'Message not sent. Try again.';
            });
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const body = input.value.trim();
        if (body) {
            emit('message:sent', { body });
        }
    });

    function poll() {
        if (document.hidden) {
            return;
        }
        fetch(root.dataset.endpoint + '&poll=1&after=' + lastId, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then((response) => response.json())
            .then((result) => (result.messages || []).forEach((message) => emit('message:received', message)))
            .catch(() => {});
    }

    log.scrollTop = log.scrollHeight;
    setInterval(poll, 3000);
})();
