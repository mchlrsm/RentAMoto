<?php
require_once __DIR__ . '/../includes/init.php';

$user = require_role('ADMIN');

$users = fetch_one(
    "SELECT COUNT(*) AS total,
            SUM(role = 'OWNER'  AND status = 'ACTIVE') AS active_owners,
            SUM(role = 'RENTER' AND status = 'ACTIVE') AS active_renters,
            SUM(status = 'PENDING')                    AS pending_users
     FROM users"
);

$verifications = (int) fetch_value(
    "SELECT COUNT(*) FROM user_verifications WHERE status IN ('PENDING','UNDER_REVIEW')", [], 0
);

$motorcycles = fetch_one(
    "SELECT COUNT(*) AS total,
            SUM(verification_status = 'VERIFIED') AS verified,
            SUM(status = 'PENDING_APPROVAL')      AS awaiting_approval
     FROM motorcycles"
);

$bookings = fetch_one(
    "SELECT COUNT(*) AS total,
            SUM(status IN ('CONFIRMED','PICKUP_PENDING','ACTIVE','RETURN_PENDING')) AS active,
            SUM(status = 'COMPLETED')  AS completed,
            SUM(status = 'CANCELLED')  AS cancelled,
            COALESCE(SUM(total_amount), 0) AS total_value
     FROM bookings"
);

$openDisputes = (int) fetch_value(
    "SELECT COUNT(*) FROM disputes WHERE status IN ('OPEN','UNDER_REVIEW','AWAITING_RESPONSE')", [], 0
);

$recentBookings = fetch_all(
    "SELECT b.reference, b.status, b.total_amount, b.created_at,
            m.brand, m.model, r.name AS renter_name
     FROM bookings b
     JOIN motorcycles m ON m.id = b.motorcycle_id
     JOIN users r       ON r.id = b.renter_id
     ORDER BY b.created_at DESC
     LIMIT 6"
);

$pageTitle   = 'Admin Dashboard';
$pageEyebrow = 'Administrator';
$pageHeading = 'Platform Overview';
$activeNav   = 'overview';
$navItems    = nav_for($user, ['verifications' => $verifications, 'listings' => (int) $motorcycles['awaiting_approval'], 'disputes' => $openDisputes]);

require __DIR__ . '/../includes/layout_top.php';
?>
<div class="stats-grid">
    <div class="stat-card primary">
        <span class="stat-label">Total Users</span>
        <strong><?php echo e((int) $users['total']); ?></strong>
    </div>
    <div class="stat-card ok">
        <span class="stat-label">Verified Motorcycles</span>
        <strong><?php echo e((int) $motorcycles['verified']); ?></strong>
    </div>
    <div class="stat-card warn">
        <span class="stat-label">Pending Verifications</span>
        <strong><?php echo e($verifications); ?></strong>
    </div>
    <div class="stat-card value">
        <span class="stat-label">Total Rental Value</span>
        <strong><?php echo e(money_short($bookings['total_value'])); ?></strong>
    </div>
</div>

<div class="stats-grid secondary">
    <div class="stat-card">
        <span class="stat-label">Active Owners</span>
        <strong><?php echo e((int) $users['active_owners']); ?></strong>
    </div>
    <div class="stat-card">
        <span class="stat-label">Active Renters</span>
        <strong><?php echo e((int) $users['active_renters']); ?></strong>
    </div>
    <div class="stat-card">
        <span class="stat-label">Active Rentals</span>
        <strong><?php echo e((int) $bookings['active']); ?></strong>
    </div>
    <div class="stat-card">
        <span class="stat-label">Completed Rentals</span>
        <strong><?php echo e((int) $bookings['completed']); ?></strong>
    </div>
    <div class="stat-card">
        <span class="stat-label">Open Disputes</span>
        <strong><?php echo e($openDisputes); ?></strong>
    </div>
</div>

<div class="content-grid">
    <div class="panel">
        <h2>Recent Bookings</h2>
        <?php if (!$recentBookings): ?>
            <p class="empty">No bookings yet. Run <code>seed.php</code> to load demo data.</p>
        <?php else: ?>
            <ul class="booking-list">
                <?php foreach ($recentBookings as $booking): ?>
                    <li>
                        <span><?php echo e($booking['brand'] . ' ' . $booking['model']); ?>
                              <small><?php echo e($booking['reference']); ?> · <?php echo e($booking['renter_name']); ?></small></span>
                        <strong><span class="status-chip status-<?php echo e(strtolower($booking['status'])); ?>"><?php echo e(ucfirst(strtolower(str_replace('_', ' ', $booking['status'])))); ?></span></strong>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="panel">
        <h2>Queues</h2>
        <div class="quick-actions">
            <?php echo action_link('admin/verifications.php', 'Verifications (' . $verifications . ')', true); ?>
            <?php echo action_link('admin/motorcycles.php', 'Listing approvals (' . (int) $motorcycles['awaiting_approval'] . ')'); ?>
            <?php echo action_link('admin/disputes.php', 'Disputes (' . $openDisputes . ')'); ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/layout_bottom.php'; ?>
