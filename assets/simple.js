// Publishes and subscribes through the shared bus in events.js (loaded first).
let eventLogEntries = [];

function onRentalRequested(handler) {
    RentAMoto.on('rental:requested', handler);
}

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, (ch) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[ch]));
}

function logEvent(name, text) {
    const time = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    eventLogEntries.push({ name, text, time });

    const list = document.querySelector('#event-log');
    if (list) {
        list.innerHTML = eventLogEntries.map((entry) =>
            '<li><span><code>' + escapeHtml(entry.name) + '</code> ' + escapeHtml(entry.text) + '</span>'
            + '<small>' + escapeHtml(entry.time) + '</small></li>'
        ).join('');
    }
}

// The booking page lists the dates already paid for in data-booked; the server re-checks every booking.
function bookedClash(form, startDate, endDate) {
    let ranges = [];
    try {
        ranges = JSON.parse(form.dataset.booked || '[]');
    } catch (error) {
        return null;
    }
    // ISO dates compare as strings. The return day itself is free: a range [start, end) holds the paid nights.
    return ranges.find((range) => startDate < range.end && endDate > range.start) || null;
}

function formatDay(isoDate) {
    return new Date(isoDate + 'T00:00:00').toLocaleDateString([], { month: 'short', day: 'numeric' });
}

function clashMessage(range) {
    return 'Already booked ' + formatDay(range.start) + ' – ' + formatDay(range.end) + '. Choose dates outside that range.';
}

function triggerRentalRequested(data) {
    eventLogEntries = [];
    console.log('ONE EVENT -> MULTIPLE HANDLERS');
    logEvent('rental:requested', 'Event published — ' + data.customerName + ' requested this motorcycle for ₱' + data.totalAmount);

    RentAMoto.emit('rental:requested', data);

    sessionStorage.setItem('rentamoto_event_log', JSON.stringify(eventLogEntries));
}

onRentalRequested((data) => {
    data.form.dataset.submitRental = 'true';
    logEvent('handler:save', 'Handler 1 — flags the form to POST the request to rental.php');
});

onRentalRequested((data) => {
    const button = data.form.querySelector('[type="submit"]');
    button.disabled = true;
    button.textContent = 'Processing payment...';
    data.form.querySelector('[data-price-output]').textContent = 'Motorcycle marked unavailable after confirmation.';
    logEvent('handler:availability', 'Handler 2 — marks the motorcycle unavailable in the UI');
});

onRentalRequested((data) => {
    logEvent('handler:payment', 'Handler 3 — charges ₱' + data.totalAmount + ' to the Balance Wallet; booking confirms once it clears');
});

onRentalRequested((data) => {
    const output = data.form.querySelector('[data-confirmation-output]');
    output.hidden = false;
    output.textContent = 'Paying for ' + data.customerName + ': ₱' + data.totalAmount;
    logEvent('handler:confirm', 'Handler 4 — renders the confirmation banner for ' + data.customerName);
});

onRentalRequested((data) => {
    logEvent('handler:lambda', 'Anonymous arrow function — proof this is one event reaching many handlers');
});

document.addEventListener('submit', (event) => {
    const form = event.target.closest('[data-rental-form]');

    if (!form || form.dataset.submitRental === 'true') {
        return;
    }

    event.preventDefault();

    const total = form.querySelector('[name="total_price"]')?.value || '0.00';
    const data = {
        form,
        motorcycleId: form.querySelector('[name="motorcycle_id"]')?.value || '',
        renterId: form.dataset.renterId || '',
        ownerId: form.dataset.ownerId || '',
        customerName: form.querySelector('[name="customer_name"]')?.value.trim() || '',
        rentalDate: form.querySelector('[name="rental_date"]')?.value || '',
        returnDate: form.querySelector('[name="return_date"]')?.value || '',
        totalAmount: total,
    };

    if (!data.customerName || !data.rentalDate || !data.returnDate || total === '0') {
        form.querySelector('[data-price-output]').textContent = 'Complete the form and calculate the price first.';
        return;
    }

    const clash = bookedClash(form, data.rentalDate, data.returnDate);
    if (clash) {
        form.querySelector('[data-price-output]').textContent = clashMessage(clash);
        return;
    }

    triggerRentalRequested(data);

    const submitButton = form.querySelector('[type="submit"]');
    submitButton.disabled = true;

    fetch(form.action || window.location.href, {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
    })
        .then((response) => response.json().catch(() => ({ success: false, message: 'Something went wrong. Please try again.' })))
        .then((result) => {
            if (!result.success) {
                throw new Error(result.message || 'Rental request could not be saved.');
            }

            const rental = result.rental;
            RentAMoto.emit('wallet:changed', { balance: result.balance });
            const output = form.querySelector('[data-confirmation-output]');
            const modal = document.querySelector('[data-rental-modal]');
            const modalDetails = document.querySelector('[data-rental-modal-details]');
            output.hidden = false;
            output.textContent = 'Payment received for ' + rental.customer_name
                + '. Owner: ' + (rental.owner_name || 'Not assigned')
                + '. Status: ' + rental.status
                + '. Total: ₱' + rental.total_price;
            modalDetails.innerHTML = '<p><strong>Motorcycle:</strong> ' + rental.brand + ' ' + rental.model + '</p>'
                + '<p><strong>Owner:</strong> ' + (rental.owner_name || 'Not assigned') + '</p>'
                + '<p><strong>Total:</strong> ₱' + rental.total_price + '</p>'
                + '<p><strong>Status:</strong> ' + rental.status + '</p>';
            modal.hidden = false;
            submitButton.textContent = 'Booking confirmed';
            form.querySelector('[data-price-output]').textContent = 'Those dates are now yours.';
        })
        .catch((error) => {
            form.dataset.submitRental = 'false';
            submitButton.disabled = false;
            submitButton.textContent = 'Pay & confirm booking';
            form.querySelector('[data-confirmation-output]').hidden = true;
            logEvent('payment:failed', error.message);
            form.querySelector('[data-price-output]').textContent = error.message;
            console.error('Rental request failed:', error);
        });
});

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-close-rental-modal]')) {
        document.querySelector('[data-rental-modal]').hidden = true;
    }
});

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-action="select-motorcycle"]');

    if (!button) {
        return;
    }

    const bikeId = button.dataset.bikeId;
    if (bikeId) {
        window.location.href = 'rental.php?id=' + encodeURIComponent(bikeId);
    }
});

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-action="calculate-price"]');

    if (!button) {
        return;
    }

    const form = button.closest('form');
    if (!form) {
        return;
    }

    const motorcycleId = form.querySelector('[name="motorcycle_id"]')?.value;
    const startDate = form.querySelector('[name="rental_date"]')?.value;
    const endDate = form.querySelector('[name="return_date"]')?.value;
    const output = form.querySelector('[data-price-output]');

    if (!motorcycleId || !startDate || !endDate || !output) {
        output.textContent = 'Please select dates first.';
        return;
    }

    const start = new Date(startDate);
    const end = new Date(endDate);

    if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()) || end <= start) {
        output.textContent = 'Return date must be after rental date.';
        return;
    }

    const clash = bookedClash(form, startDate, endDate);
    if (clash) {
        output.textContent = clashMessage(clash);
        return;
    }

    const diffDays = Math.max(1, Math.ceil((end - start) / 86400000));
    const dailyRate = Number(form.dataset.dailyRate || 0);
    const total = diffDays * dailyRate;

    output.textContent = 'Estimated total: ₱' + total.toFixed(2) + ' for ' + diffDays + ' day(s)';
    form.querySelector('[name="total_price"]').value = total.toFixed(2);
});
