<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/simple_app.php';

$user = require_role('ADMIN');
ensure_simple_tables();

if (is_post()) {
    require_csrf();

    $action = $_POST['action'] ?? '';

    // Oversight only: an admin can take a listing off the marketplace (or put it back), nothing else.
    try {
        if ($action === 'pause' || $action === 'resume') {
            set_motorcycle_paused((int) ($_POST['id'] ?? 0), (int) $user['id'], true, $action === 'pause');
            flash('success', $action === 'pause' ? 'Listing paused.' : 'Listing is live again.');
        }
    } catch (Throwable $e) {
        flash('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'Something went wrong. Please try again.');
    }

    redirect('admin/motorcycles.php');
}

$motorcycles = load_all_motorcycles();
$ownerCount = (int) fetch_value("SELECT COUNT(*) FROM users WHERE role = 'OWNER'", [], 0);

$count = fn(string $phase): int => count(array_filter($motorcycles, fn($b) => bike_phase($b) === $phase));
$paused = $count('INACTIVE');
$live = count($motorcycles) - $paused; // every unpaused bike is on the marketplace, whatever its bookings
$renters = (int) fetch_value("SELECT COUNT(*) FROM users WHERE role = 'RENTER'", [], 0);
$rentalCount = (int) fetch_value('SELECT COUNT(*) FROM rentals', [], 0);
$openRentals = (int) fetch_value("SELECT COUNT(*) FROM rentals WHERE status = 'CONFIRMED'", [], 0);
$volume = (float) fetch_value("SELECT COALESCE(SUM(total_price), 0) FROM rentals WHERE status IN ('CONFIRMED', 'COMPLETED')", [], 0);

$flashes = take_flashes();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin — RentAMoto</title>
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
                <p class="dash-eyebrow">Admin</p>
                <h1>Platform overview</h1>
                <p class="muted">Read-only oversight of the marketplace. Admins do not rent, host or hold money.</p>
            </div>
            <a class="button secondary" href="../index.php">View marketplace</a>
        </header>

        <?php render_admin_nav('motorcycles'); ?>

        <section class="stat-grid" aria-label="Summary">
            <div class="stat is-accent">
                <span class="stat-icon"><?php echo dash_icon('bike'); ?></span>
                <p class="stat-label">Motorcycles</p>
                <p class="stat-value"><?php echo (int) count($motorcycles); ?></p>
                <p class="stat-sub"><?php echo (int) $live; ?> live · <?php echo (int) $count('BOOKED'); ?> out now<?php echo $count('RESERVED') ? ' · ' . (int) $count('RESERVED') . ' booked ahead' : ''; ?> · <?php echo (int) $paused; ?> paused</p>
            </div>
            <div class="stat">
                <span class="stat-icon"><?php echo dash_icon('people'); ?></span>
                <p class="stat-label">People</p>
                <p class="stat-value"><?php echo (int) ($renters + $ownerCount); ?></p>
                <p class="stat-sub"><?php echo (int) $ownerCount; ?> owners · <?php echo (int) $renters; ?> renters</p>
            </div>
            <div class="stat">
                <span class="stat-icon"><?php echo dash_icon('key'); ?></span>
                <p class="stat-label">Rentals</p>
                <p class="stat-value"><?php echo (int) $rentalCount; ?></p>
                <p class="stat-sub"><?php echo (int) $openRentals; ?> active or upcoming</p>
            </div>
            <div class="stat">
                <span class="stat-icon"><?php echo dash_icon('peso'); ?></span>
                <p class="stat-label">Booked value</p>
                <p class="stat-value">₱<?php echo e(number_format($volume, 0)); ?></p>
                <p class="stat-sub">Confirmed and completed</p>
            </div>
        </section>

        <div class="stack">
            <div class="panel">
                <div class="panel-head">
                    <h2>All motorcycles</h2>
                    <span class="section-count"><?php echo (int) count($motorcycles); ?> total</span>
                </div>

                <?php if (!$motorcycles): ?>
                    <p class="empty">No motorcycles have been listed yet. Owners add their own from their dashboard.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Motorcycle</th>
                                    <th>Owner</th>
                                    <th>Location</th>
                                    <th class="num">Daily rate</th>
                                    <th>Status</th>
                                    <th class="actions-col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($motorcycles as $bike): ?>
                                    <tr data-bike="<?php echo e((string) $bike['id']); ?>">
                                        <td>
                                            <div class="cell-bike">
                                                <?php if ($bike['image_path']): ?>
                                                    <img class="thumb" src="<?php echo e(url($bike['image_path'])); ?>" alt="">
                                                <?php else: ?>
                                                    <span class="thumb thumb-empty" aria-hidden="true"></span>
                                                <?php endif; ?>
                                                <span><strong><?php echo e($bike['brand'] . ' ' . $bike['model']); ?></strong><small><?php echo e((string) $bike['year']); ?></small></span>
                                            </div>
                                        </td>
                                        <td><?php echo e($bike['owner_name'] ?? '—'); ?></td>
                                        <td><?php echo e($bike['location']); ?></td>
                                        <td class="num">₱<?php echo e(number_format((float) $bike['daily_rate'], 2)); ?></td>
                                        <td><span class="status-chip status-<?php echo e(strtolower(bike_phase($bike))); ?>"><?php echo e(bike_status_label($bike)); ?></span></td>
                                        <td class="actions-col">
                                            <form method="POST" class="inline-form" data-event="motorcycle:<?php echo $bike['status'] === 'ACTIVE' ? 'pause' : 'resume'; ?>-requested">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="action" value="<?php echo $bike['status'] === 'ACTIVE' ? 'pause' : 'resume'; ?>">
                                                    <input type="hidden" name="id" value="<?php echo e((string) $bike['id']); ?>">
                                                    <button type="submit" class="button secondary compact"><?php echo $bike['status'] === 'ACTIVE' ? 'Pause' : 'Resume'; ?></button>
                                                </form>
                                            <small class="muted"><?php echo (int) $bike['rental_count']; ?> rental<?php echo (int) $bike['rental_count'] === 1 ? '' : 's'; ?></small>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </main>

    <script src="<?php echo e(asset('assets/events.js')); ?>" defer></script>
</body>
</html>
