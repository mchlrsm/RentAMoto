<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/simple_app.php';

$user = require_login();
if ($user['role'] !== 'OWNER') {
    flash('error', 'Become an owner first to list motorcycles.');
    redirect('index.php');
}
$_SESSION['view'] = 'owner';
ensure_simple_tables();

if (is_post()) {
    require_csrf();

    $action = $_POST['action'] ?? 'add';
    $photo = null;

    try {
        if ($action === 'add') {
            $photo = store_motorcycle_image($_FILES['photo'] ?? null);
            add_motorcycle(
                (int) $user['id'],
                $_POST['brand'] ?? '',
                $_POST['model'] ?? '',
                $_POST['location'] ?? '',
                (float) ($_POST['daily_rate'] ?? 0),
                $photo
            );
            flash('success', 'Motorcycle listed. It is now visible in the marketplace.');
        } elseif ($action === 'return') {
            $result = confirm_return((int) ($_POST['rental_id'] ?? 0), (int) $user['id']);
            flash('success', $result === 'completed'
                ? 'Both of you confirmed the return. The rental is complete.'
                : 'Thanks — saved. Waiting for the renter to confirm too.');
        } elseif ($action === 'pause' || $action === 'resume') {
            set_motorcycle_paused((int) ($_POST['motorcycle_id'] ?? 0), (int) $user['id'], false, $action === 'pause');
            flash('success', $action === 'pause' ? 'Listing paused — renters can no longer see it.' : 'Listing is live again.');
        }
    } catch (Throwable $e) {
        if ($photo) {
            delete_motorcycle_image($photo); // listing was rejected; don't keep the orphan upload
        }
        flash('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'Something went wrong. Please try again.');
    }

    redirect('owner/dashboard.php');
}

$motorcycles = with_booking_state(fetch_all(
    'SELECT id, brand, model, year, location, daily_rate, status, image_path
     FROM motorcycles
     WHERE owner_id = ?
     ORDER BY created_at DESC, id DESC',
    [$user['id']]
));

$rentals = fetch_all(
    'SELECT r.id, r.renter_id, r.owner_id, r.customer_name, r.rental_date, r.return_date, r.total_price, r.status,
            r.renter_returned_at, r.owner_received_at, m.brand, m.model
     FROM rentals r
     JOIN motorcycles m ON m.id = r.motorcycle_id
     WHERE r.owner_id = ?
     ORDER BY r.id DESC',
    [$user['id']]
);

$today = date('Y-m-d');
$count = fn(string $phase): int => count(array_filter($motorcycles, fn($b) => bike_phase($b) === $phase));
$rentedOut = $count('BOOKED');
$reserved = $count('RESERVED');
$paused = $count('INACTIVE');
$live = count($motorcycles) - $paused; // every unpaused bike is on the marketplace, whatever its bookings
$completed = count(array_filter($rentals, fn($r) => $r['status'] === 'COMPLETED'));
$upcoming = count(array_filter($rentals, fn($r) => $r['status'] === 'CONFIRMED'));
$earned = (float) fetch_value(
    "SELECT COALESCE(SUM(amount), 0) FROM wallet_transactions WHERE user_id = ? AND type IN ('BOOKING_EARNING', 'REFUND')",
    [$user['id']],
    0
);
$balance = wallet_balance((int) $user['id']);
$firstName = explode(' ', trim($user['name']))[0];
$flashes = take_flashes();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Owner Dashboard — RentAMoto</title>
    <link rel="icon" type="image/svg+xml" href="<?php echo e(asset('assets/favicon.svg')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/style.css')); ?>">
</head>
<body class="public-body dash-body">
    <?php render_topbar($user, '../'); ?>

    <main class="public-main">
        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?php echo e($flash['type'] === 'error' ? 'error' : 'success'); ?>"><?php echo e($flash['message']); ?></div>
        <?php endforeach; ?>

        <header class="dash-head">
            <div>
                <p class="dash-eyebrow">Owner dashboard</p>
                <h1>Welcome back, <?php echo e($firstName); ?></h1>
                <p class="muted">Your motorcycles, your rentals, and what they've earned you.</p>
            </div>
            <a class="button secondary" href="../wallet.php">Open wallet</a>
        </header>

        <section class="stat-grid" aria-label="Summary">
            <div class="stat is-accent">
                <span class="stat-icon"><?php echo dash_icon('wallet'); ?></span>
                <p class="stat-label">Wallet balance</p>
                <p class="stat-value" data-wallet-balance>₱<?php echo e(number_format($balance, 2)); ?></p>
                <p class="stat-sub">Available to spend or keep</p>
            </div>
            <div class="stat">
                <span class="stat-icon"><?php echo dash_icon('trend'); ?></span>
                <p class="stat-label">Net earnings</p>
                <p class="stat-value">₱<?php echo e(number_format($earned, 2)); ?></p>
                <p class="stat-sub">After any refunds</p>
            </div>
            <div class="stat">
                <span class="stat-icon"><?php echo dash_icon('bike'); ?></span>
                <p class="stat-label">Motorcycles</p>
                <p class="stat-value"><?php echo (int) count($motorcycles); ?></p>
                <p class="stat-sub"><?php echo (int) $live; ?> live · <?php echo (int) $rentedOut; ?> out now<?php echo $reserved ? ' · ' . (int) $reserved . ' booked ahead' : ''; ?> · <?php echo (int) $paused; ?> paused</p>
            </div>
            <div class="stat">
                <span class="stat-icon"><?php echo dash_icon('key'); ?></span>
                <p class="stat-label">Rentals</p>
                <p class="stat-value"><?php echo (int) count($rentals); ?></p>
                <p class="stat-sub"><?php echo (int) $upcoming; ?> active or upcoming · <?php echo (int) $completed; ?> completed</p>
            </div>
        </section>

        <div class="split-grid dash-split">
            <div class="stack">
                <div class="panel">
                    <div class="panel-head">
                        <h2>My motorcycles</h2>
                        <span class="section-count"><?php echo (int) count($motorcycles); ?> listed</span>
                    </div>

                    <?php if (!$motorcycles): ?>
                        <p class="empty">You haven't listed a motorcycle yet — use the form to add your first one.</p>
                    <?php else: ?>
                        <ul class="dash-bikes">
                            <?php foreach ($motorcycles as $bike): ?>
                                <li class="dash-card">
                                    <div class="bike-shot">
                                        <?php if ($bike['image_path']): ?>
                                            <img src="<?php echo e(url($bike['image_path'])); ?>" alt="<?php echo e($bike['brand'] . ' ' . $bike['model']); ?>">
                                        <?php else: ?>
                                            <svg class="bike-icon" viewBox="0 0 64 40" aria-hidden="true">
                                                <circle cx="14" cy="30" r="8" fill="none" stroke="currentColor" stroke-width="2.5"/>
                                                <circle cx="50" cy="30" r="8" fill="none" stroke="currentColor" stroke-width="2.5"/>
                                                <path d="M14 30 L26 16 H38 L50 30 M26 16 L22 10 H16 M38 16 L42 22" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                                            </svg>
                                        <?php endif; ?>
                                        <span class="status-chip chip-float status-<?php echo e(strtolower(bike_phase($bike))); ?>"><?php echo e(bike_status_label($bike)); ?></span>
                                    </div>
                                    <div class="dash-card-body">
                                        <p class="bike-area"><?php echo e($bike['location']); ?></p>
                                        <h3><?php echo e($bike['brand'] . ' ' . $bike['model']); ?></h3>
                                        <?php if ($note = bike_booking_note($bike)): ?>
                                            <p class="dash-card-note"><?php echo e($note); ?><?php echo $bike['status'] === 'ACTIVE' ? ' · still open for other dates' : ''; ?></p>
                                        <?php endif; ?>
                                        <div class="dash-card-foot">
                                            <p class="bike-rate">
                                                <strong>₱<?php echo e(number_format((float) $bike['daily_rate'], 0)); ?></strong>
                                                <span>/ day</span>
                                            </p>
                                            <form method="POST" class="inline-form" data-event="motorcycle:<?php echo $bike['status'] === 'ACTIVE' ? 'pause' : 'resume'; ?>-requested">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="action" value="<?php echo $bike['status'] === 'ACTIVE' ? 'pause' : 'resume'; ?>">
                                                    <input type="hidden" name="motorcycle_id" value="<?php echo e((string) $bike['id']); ?>">
                                                    <button type="submit" class="button secondary compact"><?php echo $bike['status'] === 'ACTIVE' ? 'Pause' : 'Resume'; ?></button>
                                                </form>
                                        </div>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <div class="panel-head">
                        <h2>Rentals</h2>
                        <span class="section-count"><?php echo (int) count($rentals); ?> total</span>
                    </div>

                    <?php if (!$rentals): ?>
                        <div class="empty-state">
                            <span class="empty-icon"><?php echo dash_icon('calendar'); ?></span>
                            <h3>No rentals yet</h3>
                            <p>When someone books one of your motorcycles, the booking shows up here — and your earnings land in your wallet.</p>
                            <a class="button secondary compact" href="../index.php">See how it looks to renters</a>
                        </div>
                    <?php else: ?>
                        <ul class="rental-rows">
                            <?php foreach ($rentals as $rental): ?>
                                <?php $days = (int) (new DateTimeImmutable($rental['rental_date']))->diff(new DateTimeImmutable($rental['return_date']))->days; ?>
                                <li class="rental-row">
                                    <span class="avatar" aria-hidden="true"><?php echo e(mb_strtoupper(mb_substr(trim($rental['customer_name']), 0, 1))); ?></span>
                                    <span class="rental-main">
                                        <strong><?php echo e($rental['brand'] . ' ' . $rental['model']); ?></strong>
                                        <small><?php echo e($rental['customer_name']); ?> · <?php echo e(date('M j', strtotime($rental['rental_date']))); ?> → <?php echo e(date('M j', strtotime($rental['return_date']))); ?> · <?php echo (int) $days; ?> day<?php echo $days === 1 ? '' : 's'; ?></small>
                                    </span>
                                    <strong class="rental-total">₱<?php echo e(number_format((float) $rental['total_price'], 2)); ?></strong>
                                    <span class="status-chip status-<?php echo e(strtolower($rental['status'])); ?>"><?php echo e($rental['status']); ?></span>
                                    <span class="rental-action">
                                        <a class="button secondary compact" href="../rental_result.php?id=<?php echo e((string) $rental['id']); ?>#chat">Message</a>
                                        <?php render_return_controls($rental, (int) $user['id']); ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>

            <aside class="panel sticky-aside">
                <h2>List a motorcycle</h2>
                <p class="muted">Add one you're not riding today — it goes live in the marketplace as soon as you publish it.</p>

                <form method="POST" enctype="multipart/form-data" data-event="motorcycle:list-requested">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="add">

                    <div class="field-row">
                        <div class="field-group">
                            <label for="brand">Brand</label>
                            <input id="brand" name="brand" type="text" placeholder="Honda" maxlength="60" required>
                        </div>
                        <div class="field-group">
                            <label for="model">Model</label>
                            <input id="model" name="model" type="text" placeholder="Click 160" maxlength="60" required>
                        </div>
                    </div>

                    <div class="field-group">
                        <label for="location">Motorcycle location</label>
                        <input id="location" name="location" type="text" placeholder="Barangay, City" maxlength="150" required>
                    </div>

                    <div class="field-group">
                        <label for="daily_rate">Daily rate (₱)</label>
                        <input id="daily_rate" name="daily_rate" type="number" step="0.01" min="1" max="100000" placeholder="650" required>
                    </div>

                    <div class="field-group">
                        <label for="photo">Photo <span class="optional">(JPG, PNG or WebP, up to 3 MB)</span></label>
                        <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="file-input" data-preview="#photo-preview">
                        <div class="photo-preview" id="photo-preview" hidden><img alt="Selected photo preview"></div>
                    </div>

                    <button type="submit" class="button wide">List motorcycle</button>
                </form>
            </aside>
        </div>
    </main>

    <script src="<?php echo e(asset('assets/events.js')); ?>" defer></script>
</body>
</html>
