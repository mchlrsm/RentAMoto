<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/simple_app.php';

$user = require_login();

$motorcycleId = (int) ($_GET['id'] ?? 0);
$motorcycle = fetch_one(
    "SELECT m.id, m.owner_id, m.brand, m.model, m.year, m.daily_rate, m.location, m.image_path, owner.name AS owner_name
     FROM motorcycles m
     LEFT JOIN users owner ON owner.id = m.owner_id
     WHERE m.id = ? AND m.status = 'ACTIVE' LIMIT 1",
    [$motorcycleId]
);

// Browsers get sent back to the marketplace; the fetch() in simple.js gets a JSON answer it can show.
$refuse = function (string $message): never {
    if (is_ajax()) {
        json_response(['success' => false, 'message' => $message], 409);
    }
    flash('error', $message);
    redirect('index.php');
};

if (!$motorcycle) {
    $refuse('Selected motorcycle is not available.');
}

if (is_admin($user)) {
    $refuse('Admins oversee the platform and cannot book — see the Admin pages instead.');
}

if ((int) $motorcycle['owner_id'] === (int) $user['id']) {
    $refuse('This is your own motorcycle — switch to another listing to rent.');
}

$walletBalance = wallet_balance((int) $user['id']);
$bookedRanges = booked_ranges((int) $motorcycle['id']);

$message = '';

if (is_post()) {
    require_csrf();

    $customerName = trim($_POST['customer_name'] ?? '');
    $rentalDate = trim($_POST['rental_date'] ?? '');
    $returnDate = trim($_POST['return_date'] ?? '');

    if ($customerName === '' || $rentalDate === '' || $returnDate === '') {
        $message = 'Please complete all rental fields.';

        if (is_ajax()) {
            json_response(['success' => false, 'message' => $message], 422);
        }
    } else {
        try {
            $rentalId = save_rental((int) $motorcycle['id'], $customerName, $rentalDate, $returnDate);

            if (is_ajax()) {
                json_response([
                    'success' => true,
                    'rental' => get_rental_result($rentalId),
                    'balance' => wallet_balance((int) $user['id']),
                ]);
            }

            redirect('rental_result.php?id=' . (int) $rentalId);
        } catch (InvalidArgumentException $e) {
            $message = $e->getMessage();

            if (is_ajax()) {
                json_response(['success' => false, 'message' => $message], 422);
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($motorcycle['brand'] . ' ' . $motorcycle['model']); ?> — RentAMoto</title>
    <link rel="icon" type="image/svg+xml" href="<?php echo e(asset('assets/favicon.svg')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/style.css')); ?>">
</head>
<body class="public-body">
    <?php render_topbar($user); ?>

    <main class="public-main">
        <?php if ($message !== ''): ?>
            <div class="alert alert-error"><?php echo e($message); ?></div>
        <?php endif; ?>

        <div class="split-grid">
            <div class="stack">
                <div class="gallery">
                    <div class="gallery-main">
                        <?php if ($motorcycle['image_path']): ?>
                            <img src="<?php echo e(url($motorcycle['image_path'])); ?>" alt="<?php echo e($motorcycle['brand'] . ' ' . $motorcycle['model']); ?>">
                        <?php else: ?>
                            <svg class="bike-icon" viewBox="0 0 64 40" aria-hidden="true">
                                <circle cx="14" cy="30" r="8" fill="none" stroke="currentColor" stroke-width="2.5"/>
                                <circle cx="50" cy="30" r="8" fill="none" stroke="currentColor" stroke-width="2.5"/>
                                <path d="M14 30 L26 16 H38 L50 30 M26 16 L22 10 H16 M38 16 L42 22" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="panel">
                    <p class="bike-area"><?php echo e($motorcycle['location']); ?></p>
                    <h1><?php echo e($motorcycle['brand'] . ' ' . $motorcycle['model']); ?></h1>
                    <p class="owner-name">Hosted by <?php echo e($motorcycle['owner_name'] ?? 'a RentAMoto owner'); ?></p>
                    <a class="button secondary compact" href="chat.php?b=<?php echo e((string) $motorcycle['id']); ?>">Message owner</a>

                    <dl class="detail-list">
                        <div><dt>Year</dt><dd><?php echo e((string) $motorcycle['year']); ?></dd></div>
                        <div><dt>Location</dt><dd><?php echo e($motorcycle['location']); ?></dd></div>
                        <div><dt>Daily rate</dt><dd>₱<?php echo e(number_format((float) $motorcycle['daily_rate'], 2)); ?></dd></div>
                    </dl>
                </div>

                <div class="panel">
                    <h2>Rental terms</h2>
                    <ul class="terms-list">
                        <li>Rentals run from 1 to <?php echo (int) MAX_RENTAL_DAYS; ?> days.</li>
                        <li>Booked dates are blocked; every other date stays open for booking.</li>
                        <li>You pay from your wallet when you confirm.</li>
                        <li>Free cancellation until the day before pickup — you get a full refund.</li>
                    </ul>
                </div>
            </div>

            <aside class="panel booking-box">
                <p class="bike-rate">
                    <strong>₱<?php echo e(number_format((float) $motorcycle['daily_rate'], 2)); ?></strong>
                    <span>/ day</span>
                </p>

                <form method="POST" data-rental-form
                      data-booked="<?php echo e(json_encode($bookedRanges)); ?>"
                      data-owner-id="<?php echo e((string) ($motorcycle['owner_id'] ?? '')); ?>"
                      data-renter-id="<?php echo e((string) $user['id']); ?>"
                      data-daily-rate="<?php echo e((string) $motorcycle['daily_rate']); ?>">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="motorcycle_id" value="<?php echo e((string) $motorcycle['id']); ?>">

                    <div class="field-group">
                        <label for="customer_name">Your full name</label>
                        <input id="customer_name" name="customer_name" type="text" required maxlength="100"
                               value="<?php echo e($user['name']); ?>">
                    </div>

                    <?php if ($bookedRanges): ?>
                        <div class="booked-dates">
                            <p><strong>Already booked</strong> — pick other dates:</p>
                            <ul>
                                <?php foreach ($bookedRanges as $range): ?>
                                    <li><?php echo e(date('M j', strtotime($range['start']))); ?> – <?php echo e(date('M j', strtotime($range['end']))); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <div class="field-row">
                        <div class="field-group">
                            <label for="rental_date">Pickup date</label>
                            <input id="rental_date" name="rental_date" type="date" required min="<?php echo e(date('Y-m-d')); ?>">
                        </div>
                        <div class="field-group">
                            <label for="return_date">Return date</label>
                            <input id="return_date" name="return_date" type="date" required min="<?php echo e(date('Y-m-d', strtotime('+1 day'))); ?>">
                        </div>
                    </div>

                    <input type="hidden" name="total_price" value="0">

                    <fieldset class="pay-methods">
                        <legend>Payment method</legend>
                        <label class="pay-option is-selected">
                            <input type="radio" name="payment_method" value="WALLET" checked>
                            <span>Balance Wallet <small><span data-wallet-balance>₱<?php echo e(number_format($walletBalance, 2)); ?></span> available · <a href="wallet.php">Top up</a></small></span>
                        </label>
                        <?php foreach (['GCash', 'Maya', 'Credit / debit card', 'Cash on pickup'] as $method): ?>
                            <label class="pay-option is-disabled" title="Coming soon">
                                <input type="radio" name="payment_method" value="" disabled>
                                <span><?php echo e($method); ?> <small>Coming soon</small></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>

                    <div class="field-group">
                        <button type="button" class="button secondary" data-action="calculate-price">Calculate price</button>
                        <p data-price-output class="price-readout">Select your dates to see the total.</p>
                        <p data-confirmation-output class="alert alert-success" hidden></p>
                    </div>

                    <button type="submit" class="button">Pay &amp; confirm booking</button>
                </form>
            </aside>
        </div>
    </main>

    <div class="rental-modal" data-rental-modal hidden>
        <div class="rental-modal-backdrop" data-close-rental-modal></div>
        <section class="rental-modal-card" role="dialog" aria-modal="true" aria-labelledby="rental-modal-title">
            <button type="button" class="rental-modal-close" data-close-rental-modal aria-label="Close">&times;</button>
            <p class="modal-kicker">Payment received</p>
            <h2 id="rental-modal-title">Your booking is confirmed</h2>
            <div data-rental-modal-details></div>
            <button type="button" class="button" data-close-rental-modal>Continue</button>
        </section>
    </div>

    <script src="<?php echo e(asset('assets/events.js')); ?>" defer></script>
    <script src="<?php echo e(asset('assets/simple.js')); ?>" defer></script>
</body>
</html>
