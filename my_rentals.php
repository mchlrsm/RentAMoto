<?php
// The renter's own bookings, with cancellation (free until the day before pickup).
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/simple_app.php';

$user = require_login();
ensure_simple_tables();

if (is_admin($user)) {
    redirect('admin/motorcycles.php');
}

if (is_post()) {
    require_csrf();

    try {
        if (($_POST['action'] ?? '') === 'cancel') {
            cancel_rental((int) ($_POST['rental_id'] ?? 0), (int) $user['id']);
            flash('success', 'Booking cancelled and refunded to your wallet.');
        } elseif (($_POST['action'] ?? '') === 'return') {
            $result = confirm_return((int) ($_POST['rental_id'] ?? 0), (int) $user['id']);
            flash('success', $result === 'completed'
                ? 'Both of you confirmed the return. The rental is complete.'
                : 'Thanks — saved. Waiting for the owner to confirm too.');
        }
    } catch (Throwable $e) {
        flash('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'Something went wrong. Please try again.');
    }

    redirect('my_rentals.php');
}

$rentals = load_renter_rentals((int) $user['id']);
$today = date('Y-m-d');
$flashes = take_flashes();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My rentals — RentAMoto</title>
    <link rel="icon" type="image/svg+xml" href="<?php echo e(asset('assets/favicon.svg')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/style.css')); ?>">
</head>
<body class="public-body dash-body">
    <?php render_topbar($user); ?>

    <main class="public-main">
        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?php echo e($flash['type'] === 'error' ? 'error' : 'success'); ?>"><?php echo e($flash['message']); ?></div>
        <?php endforeach; ?>

        <div class="section-head">
            <h1>My rentals</h1>
            <span class="section-count"><?php echo (int) count($rentals); ?> total</span>
        </div>

        <?php if (!$rentals): ?>
            <p class="empty">You haven't booked anything yet. <a href="index.php">Browse motorcycles</a>.</p>
        <?php else: ?>
            <div class="panel trip-panel">
                <ul class="trip-list">
                    <?php foreach ($rentals as $rental): ?>
                        <?php
                        $days = (int) (new DateTimeImmutable($rental['rental_date']))->diff(new DateTimeImmutable($rental['return_date']))->days;
                        $name = $rental['brand'] . ' ' . $rental['model'];
                        ?>
                        <li class="trip-row">
                            <a class="trip-photo" href="rental_result.php?id=<?php echo e((string) $rental['id']); ?>" tabindex="-1" aria-hidden="true">
                                <?php if ($rental['image_path']): ?>
                                    <img src="<?php echo e(url($rental['image_path'])); ?>" alt="">
                                <?php else: ?>
                                    <span class="thumb-empty"></span>
                                <?php endif; ?>
                            </a>
                            <div class="trip-main">
                                <a class="trip-title" href="rental_result.php?id=<?php echo e((string) $rental['id']); ?>"><?php echo e($name); ?></a>
                                <small><?php echo e(date('M j', strtotime($rental['rental_date']))); ?> → <?php echo e(date('M j, Y', strtotime($rental['return_date']))); ?> · <?php echo (int) $days; ?> day<?php echo $days === 1 ? '' : 's'; ?></small>
                                <small><?php echo e($rental['location']); ?> · Owner: <?php echo e($rental['owner_name'] ?? '—'); ?></small>
                            </div>
                            <strong class="trip-total">₱<?php echo e(number_format((float) $rental['total_price'], 2)); ?></strong>
                            <span class="trip-status"><span class="status-chip status-<?php echo e(strtolower($rental['status'])); ?>"><?php echo e($rental['status']); ?></span></span>
                            <div class="trip-actions">
                                <?php render_return_controls($rental, (int) $user['id']); ?>
                                <a class="button secondary compact" href="rental_result.php?id=<?php echo e((string) $rental['id']); ?>#chat">Message owner</a>
                                <?php if ($rental['status'] === 'CONFIRMED' && $rental['rental_date'] > $today): ?>
                                    <form method="POST" class="inline-form" data-event="rental:cancel-requested"
                                          data-confirm-title="Cancel this booking?"
                                          data-confirm="The full ₱<?php echo e(number_format((float) $rental['total_price'], 2)); ?> goes back to your wallet and the dates open up for other renters. This can't be undone."
                                          data-confirm-ok="Cancel booking" data-confirm-cancel="Keep booking" data-confirm-tone="danger">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="rental_id" value="<?php echo e((string) $rental['id']); ?>">
                                        <button type="submit" class="button secondary compact danger">Cancel</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </main>

    <script src="<?php echo e(asset('assets/events.js')); ?>" defer></script>
</body>
</html>
