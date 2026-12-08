<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/simple_app.php';

$user = require_login();
$rentalId = (int) ($_GET['id'] ?? 0);
$rental = get_rental_result($rentalId);

if (!$rental || !can_view_rental($rental, $user)) {
    flash('error', 'Rental not found.');
    redirect('index.php');
}

if (is_post()) {
    require_csrf();

    try {
        if (($_POST['action'] ?? '') === 'return') {
            $result = confirm_return($rentalId, (int) $user['id']);
            flash('success', $result === 'completed'
                ? 'Both of you confirmed the return. The rental is complete.'
                : 'Thanks — saved. Waiting for the ' . ((int) $user['id'] === (int) $rental['owner_id'] ? 'renter' : 'owner') . ' to confirm too.');
        }
    } catch (Throwable $e) {
        flash('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'Something went wrong. Please try again.');
    }

    redirect('rental_result.php?id=' . $rentalId);
}

$flashes = take_flashes();

// The conversation about this rental: renter <-> owner (admins can view the rental but not join the chat).
$userId = (int) $user['id'];
$isRenter = $userId === (int) $rental['renter_id'];
$isOwner = $userId === (int) $rental['owner_id'];
$chatPartner = $isRenter ? $rental['owner_name'] : ($isOwner ? $rental['renter_name'] : null);
$chatMessages = $chatPartner ? load_thread_messages((int) $rental['motorcycle_id'], (int) $rental['renter_id']) : [];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rental — RentAMoto</title>
    <link rel="icon" type="image/svg+xml" href="<?php echo e(asset('assets/favicon.svg')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/style.css')); ?>">
</head>
<body class="public-body">
    <?php render_topbar($user); ?>

    <main class="public-main">
        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?php echo e($flash['type'] === 'error' ? 'error' : 'success'); ?>"><?php echo e($flash['message']); ?></div>
        <?php endforeach; ?>

        <div class="stack result-wrap">
                <div class="panel">
                    <?php if ($isOwner): ?>
                        <p class="modal-kicker">Booking</p>
                        <h1><?php echo e($rental['brand'] . ' ' . $rental['model']); ?> · <?php echo e($rental['customer_name']); ?></h1>
                        <p class="muted">Booked and paid from <?php echo e($rental['renter_name'] ?? 'the renter'); ?>'s wallet. Here are the details.</p>
                    <?php elseif ($isRenter): ?>
                        <p class="modal-kicker">Payment received</p>
                        <h1>You're set, <?php echo e($rental['customer_name']); ?></h1>
                        <p class="muted">Your booking is confirmed and paid from your wallet. Here's what was saved.</p>
                    <?php else: ?>
                        <p class="modal-kicker">Booking #<?php echo (int) $rental['id']; ?></p>
                        <h1><?php echo e($rental['brand'] . ' ' . $rental['model']); ?> · <?php echo e($rental['customer_name']); ?></h1>
                    <?php endif; ?>

                    <dl class="detail-list">
                        <div><dt>Motorcycle</dt><dd><?php echo e($rental['brand'] . ' ' . $rental['model']); ?></dd></div>
                        <div><dt>Owner</dt><dd><?php echo e($rental['owner_name'] ?? 'Not assigned'); ?></dd></div>
                        <div><dt>Location</dt><dd><?php echo e($rental['location']); ?></dd></div>
                        <div><dt>Pickup date</dt><dd><?php echo e($rental['rental_date']); ?></dd></div>
                        <div><dt>Return date</dt><dd><?php echo e($rental['return_date']); ?></dd></div>
                        <div><dt>Total</dt><dd>₱<?php echo e(number_format((float) $rental['total_price'], 2)); ?></dd></div>
                        <div><dt>Status</dt><dd><span class="status-chip status-<?php echo e(strtolower($rental['status'])); ?>"><?php echo e($rental['status']); ?></span></dd></div>
                    </dl>
                </div>

                <?php if (in_array($rental['status'], ['CONFIRMED', 'COMPLETED'], true)): ?>
                    <div class="panel" id="return">
                        <div class="panel-head">
                            <h2>Return</h2>
                            <span class="section-count">Due back <?php echo e(date('M j, Y', strtotime($rental['return_date']))); ?></span>
                        </div>
                        <p class="muted">The rental is complete once <strong>both</strong> of you confirm the motorcycle came back. Confirming opens on the return date.</p>
                        <ul class="return-steps">
                            <li class="<?php echo $rental['renter_returned_at'] ? 'is-done' : ''; ?>">
                                <span class="step-dot" aria-hidden="true"></span>
                                <span><strong>Renter</strong> — <?php echo $rental['renter_returned_at'] ? 'returned it · ' . e(format_datetime($rental['renter_returned_at'], 'M j, g:i A')) : 'has not confirmed yet'; ?></span>
                            </li>
                            <li class="<?php echo $rental['owner_received_at'] ? 'is-done' : ''; ?>">
                                <span class="step-dot" aria-hidden="true"></span>
                                <span><strong>Owner</strong> — <?php echo $rental['owner_received_at'] ? 'got it back · ' . e(format_datetime($rental['owner_received_at'], 'M j, g:i A')) : 'has not confirmed yet'; ?></span>
                            </li>
                        </ul>
                        <?php if ($isRenter || $isOwner): ?>
                            <div class="return-action"><?php render_return_controls($rental, $userId); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($chatPartner): ?>
                    <div class="panel" id="chat">
                        <div class="panel-head">
                            <h2>Message <?php echo e($chatPartner); ?></h2>
                            <span class="section-count"><?php echo e($isRenter ? 'Owner' : 'Renter'); ?></span>
                        </div>
                        <?php if (!$chatMessages): ?>
                            <p class="muted">Arrange pickup details or ask a question — <?php echo e($chatPartner); ?> gets your message right here.</p>
                        <?php endif; ?>
                        <?php render_chat_box($userId, (int) $rental['motorcycle_id'], (int) $rental['renter_id'], $chatMessages); ?>
                    </div>
                <?php endif; ?>

                <a class="button secondary" href="<?php echo $isOwner ? 'owner/dashboard.php' : 'index.php'; ?>"><?php echo $isOwner ? 'Back to dashboard' : 'Back to motorcycles'; ?></a>
        </div>
    </main>

    <?php if ($chatPartner): ?>
        <script src="<?php echo e(asset('assets/events.js')); ?>" defer></script>
        <script src="<?php echo e(asset('assets/chat.js')); ?>" defer></script>
    <?php endif; ?>
</body>
</html>
