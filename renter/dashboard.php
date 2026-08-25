<?php
require_once __DIR__ . '/../includes/init.php';

$user = require_role('RENTER', 'OWNER');

$stats = fetch_one(
    "SELECT
        COUNT(*)                                                          AS total_bookings,
        SUM(status IN ('CONFIRMED','PICKUP_PENDING','ACTIVE'))            AS active_bookings,
        SUM(status IN ('PENDING','OWNER_APPROVED','PAYMENT_PENDING'))     AS pending_bookings,
        COALESCE(SUM(CASE WHEN status = 'COMPLETED' THEN total_amount END), 0) AS lifetime_spend
     FROM bookings WHERE renter_id = ?",
    [$user['id']]
);

$recent = fetch_all(
    "SELECT b.id, b.reference, b.status, b.start_datetime, b.total_amount,
            m.brand, m.model
     FROM bookings b
     JOIN motorcycles m ON m.id = b.motorcycle_id
     WHERE b.renter_id = ?
     ORDER BY b.created_at DESC
     LIMIT 5",
    [$user['id']]
);

$eligible = renter_is_eligible($user);

$pageTitle   = 'Renter Dashboard';
$pageEyebrow = 'Renter';
$pageHeading = 'Welcome back, ' . $user['name'];
$activeNav   = 'overview';
$navItems    = [
    'overview'     => ['label' => 'Overview',      'href' => 'renter/dashboard.php'],
    'browse'       => ['label' => 'Browse',        'href' => 'renter/browse.php'],
    'bookings'     => ['label' => 'My Bookings',   'href' => 'renter/bookings.php'],
    'verification' => ['label' => 'Verification',  'href' => 'renter/verification.php'],
    'profile'      => ['label' => 'Profile',       'href' => 'renter/profile.php'],
];

require __DIR__ . '/../includes/layout_top.php';
?>
<?php if (!$eligible): ?>
    <div class="alert alert-warning">
        Your account is not yet eligible to book. Required: an <strong>ACTIVE</strong> account,
        a verified <strong>ID</strong>, and a verified <strong>driver's license</strong>.
        <a href="<?php echo e(url('renter/verification.php')); ?>">Submit documents</a>
    </div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card primary">
        <span class="stat-label">Total Bookings</span>
        <strong><?php echo e((int) $stats['total_bookings']); ?></strong>
    </div>
    <div class="stat-card ok">
        <span class="stat-label">Active Rentals</span>
        <strong><?php echo e((int) $stats['active_bookings']); ?></strong>
    </div>
    <div class="stat-card warn">
        <span class="stat-label">Awaiting Action</span>
        <strong><?php echo e((int) $stats['pending_bookings']); ?></strong>
    </div>
    <div class="stat-card value">
        <span class="stat-label">Lifetime Spend</span>
        <strong><?php echo e(money_short($stats['lifetime_spend'])); ?></strong>
    </div>
</div>

<div class="content-grid">
    <div class="panel">
        <h2>Recent Bookings</h2>
        <?php if (!$recent): ?>
            <p class="empty">No bookings yet. <a href="<?php echo e(url('renter/browse.php')); ?>">Browse motorcycles</a></p>
        <?php else: ?>
            <ul class="booking-list">
                <?php foreach ($recent as $booking): ?>
                    <li>
                        <span><?php echo e($booking['brand'] . ' ' . $booking['model']); ?>
                              <small><?php echo e(format_datetime($booking['start_datetime'])); ?></small></span>
                        <strong><span class="status-chip status-<?php echo e(strtolower($booking['status'])); ?>"><?php echo e(ucfirst(strtolower(str_replace('_', ' ', $booking['status'])))); ?></span></strong>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="panel">
        <h2>Quick Actions</h2>
        <div class="quick-actions">
            <a class="button" href="<?php echo e(url('renter/browse.php')); ?>">Browse motorcycles</a>
            <a class="button secondary" href="<?php echo e(url('renter/bookings.php')); ?>">My bookings</a>
            <a class="button secondary" href="<?php echo e(url('renter/verification.php')); ?>">Verification</a>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/layout_bottom.php'; ?>
