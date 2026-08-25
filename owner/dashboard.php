<?php
require_once __DIR__ . '/../includes/init.php';

$user = require_role('OWNER');

$fleet = fetch_one(
    "SELECT
        COUNT(*)                                                            AS total,
        SUM(status = 'ACTIVE' AND verification_status = 'VERIFIED')         AS live,
        SUM(status = 'PENDING_APPROVAL' OR verification_status = 'PENDING') AS awaiting_approval
     FROM motorcycles WHERE owner_id = ?",
    [$user['id']]
);

$bookings = fetch_one(
    "SELECT
        SUM(status = 'PENDING')                                   AS requests,
        SUM(status IN ('CONFIRMED','PICKUP_PENDING','ACTIVE'))     AS active,
        COALESCE(SUM(CASE WHEN status = 'COMPLETED' THEN rental_fee END), 0) AS earnings
     FROM bookings WHERE owner_id = ?",
    [$user['id']]
);

$requests = fetch_all(
    "SELECT b.id, b.reference, b.status, b.start_datetime, b.end_datetime, b.total_amount,
            m.brand, m.model, u.name AS renter_name
     FROM bookings b
     JOIN motorcycles m ON m.id = b.motorcycle_id
     JOIN users u       ON u.id = b.renter_id
     WHERE b.owner_id = ? AND b.status = 'PENDING'
     ORDER BY b.created_at ASC
     LIMIT 5",
    [$user['id']]
);

$pageTitle   = 'Owner Dashboard';
$pageEyebrow = 'Owner';
$pageHeading = 'Welcome back, ' . $user['name'];
$activeNav   = 'overview';
$navItems    = [
    'overview'    => ['label' => 'Overview',         'href' => 'owner/dashboard.php'],
    'motorcycles' => ['label' => 'My Motorcycles',   'href' => 'owner/motorcycles.php'],
    'requests'    => ['label' => 'Booking Requests', 'href' => 'owner/requests.php',
                      'badge' => (int) $bookings['requests']],
    'rentals'     => ['label' => 'Rentals',          'href' => 'owner/rentals.php'],
    'earnings'    => ['label' => 'Earnings',         'href' => 'owner/earnings.php'],
    'browse'      => ['label' => 'Browse',           'href' => 'renter/browse.php'],
];

require __DIR__ . '/../includes/layout_top.php';
?>
<?php if (!owner_is_eligible($user)): ?>
    <div class="alert alert-warning">
        You need an <strong>ACTIVE</strong> account with a verified <strong>ID</strong> before your
        listings can go live.
        <a href="<?php echo e(url('renter/verification.php')); ?>">Submit documents</a>
    </div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card blue">
        <span class="stat-label">Motorcycles</span>
        <strong><?php echo e((int) $fleet['total']); ?></strong>
    </div>
    <div class="stat-card green">
        <span class="stat-label">Live Listings</span>
        <strong><?php echo e((int) $fleet['live']); ?></strong>
    </div>
    <div class="stat-card yellow">
        <span class="stat-label">Booking Requests</span>
        <strong><?php echo e((int) $bookings['requests']); ?></strong>
    </div>
    <div class="stat-card red">
        <span class="stat-label">Completed Earnings</span>
        <strong><?php echo e(money_format_display($bookings['earnings'])); ?></strong>
    </div>
</div>

<div class="content-grid">
    <div class="panel">
        <h2>Pending Requests</h2>
        <?php if (!$requests): ?>
            <p class="empty">No booking requests waiting on you.</p>
        <?php else: ?>
            <ul class="booking-list">
                <?php foreach ($requests as $request): ?>
                    <li>
                        <span><?php echo e($request['brand'] . ' ' . $request['model']); ?>
                              <small><?php echo e($request['renter_name']); ?> ·
                                     <?php echo e(format_datetime($request['start_datetime'], 'M j')); ?>–<?php echo e(format_datetime($request['end_datetime'], 'M j')); ?></small></span>
                        <strong><?php echo e(money_format_display($request['total_amount'])); ?></strong>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="panel">
        <h2>Quick Actions</h2>
        <div class="quick-actions">
            <a class="button" href="<?php echo e(url('owner/motorcycle_form.php')); ?>">Add motorcycle</a>
            <a class="button secondary" href="<?php echo e(url('owner/requests.php')); ?>">Review requests</a>
            <a class="button secondary" href="<?php echo e(url('owner/earnings.php')); ?>">View earnings</a>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/layout_bottom.php'; ?>
