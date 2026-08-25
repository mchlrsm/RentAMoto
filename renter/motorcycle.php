<?php
/**
 * Motorcycle details.
 *
 * The page takes an ID from the URL, so it verifies the *row* is one this user may
 * see — a listing that is not ACTIVE + VERIFIED is not public, no matter who asks
 * (non-negotiable #4, Booking Rule 2). Owners and admins may preview their own.
 */
require_once __DIR__ . '/../includes/init.php';

$user = require_login();
$id   = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);

if ($id === false) {
    http_response_code(400);
    flash('error', 'That listing link is not valid.');
    redirect('renter/browse.php');
}

$bike = fetch_one(
    'SELECT m.*, u.name AS owner_name, u.created_at AS owner_since,
            (SELECT ROUND(AVG(r.overall_rating), 1) FROM ratings r WHERE r.motorcycle_id = m.id) AS rating,
            (SELECT COUNT(*) FROM ratings r WHERE r.motorcycle_id = m.id) AS rating_count,
            (SELECT COUNT(*) FROM bookings b WHERE b.motorcycle_id = m.id AND b.status = "COMPLETED") AS trips
     FROM motorcycles m
     JOIN users u ON u.id = m.owner_id
     WHERE m.id = ?',
    [$id]
);

if ($bike === null) {
    http_response_code(404);
    flash('error', 'That motorcycle no longer exists.');
    redirect('renter/browse.php');
}

$isPublic = $bike['status'] === 'ACTIVE' && $bike['verification_status'] === 'VERIFIED';
$isMine   = (int) $bike['owner_id'] === (int) $user['id'];

if (!$isPublic && !$isMine && !is_admin($user)) {
    http_response_code(403);
    exit('<h1>403 — Forbidden</h1><p>That listing is not available.</p>');
}

$photos = fetch_all(
    'SELECT photo_path, photo_type FROM motorcycle_photos WHERE motorcycle_id = ? ORDER BY sort_order',
    [$id]
);

// Owner-declared blackout windows (D-003 #2) plus anything a booking is holding.
$blocked = fetch_all(
    'SELECT start_datetime, end_datetime, "Unavailable" AS label
       FROM motorcycle_availability WHERE motorcycle_id = ? AND end_datetime >= NOW()
     UNION ALL
     SELECT start_datetime, end_datetime, "Booked" AS label
       FROM bookings
      WHERE motorcycle_id = ? AND end_datetime >= NOW()
        AND status IN (' . implode(',', array_fill(0, count(BOOKING_BLOCKING_STATUSES), '?')) . ')
     ORDER BY start_datetime LIMIT 12',
    array_merge([$id, $id], BOOKING_BLOCKING_STATUSES)
);

$eligible = renter_is_eligible($user);

$pageTitle   = $bike['brand'] . ' ' . $bike['model'];
$pageEyebrow = $bike['location'];
$pageHeading = $bike['brand'] . ' ' . $bike['model'];
$activeNav   = 'browse';
$navItems    = nav_for($user);

require __DIR__ . '/../includes/layout_top.php';
?>
<?php if (!$isPublic): ?>
    <div class="alert alert-warning">
        Preview — this listing is <strong><?php echo e(strtolower(str_replace('_', ' ', $bike['status']))); ?></strong>
        and not visible to renters yet.
    </div>
<?php endif; ?>

<div class="split-grid">
    <div class="stack">
        <section class="gallery">
            <?php
            $shown = array_values(array_filter($photos,
                static fn ($p) => is_file(__DIR__ . '/../' . $p['photo_path'])));
            ?>
            <?php if ($shown): ?>
                <div class="gallery-main">
                    <img src="<?php echo e(url($shown[0]['photo_path'])); ?>"
                         alt="<?php echo e($pageTitle); ?>">
                </div>
                <?php if (count($shown) > 1): ?>
                    <div class="gallery-strip">
                        <?php foreach (array_slice($shown, 1, 4) as $photo): ?>
                            <img src="<?php echo e(url($photo['photo_path'])); ?>"
                                 alt="<?php echo e($photo['photo_type']); ?>" loading="lazy">
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="gallery-main is-empty">
                    <span class="shot-missing">Photos coming soon</span>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel">
            <h2>Specifications</h2>
            <dl class="detail-list">
                <div><dt>Type</dt><dd><?php echo e(ucwords(strtolower(str_replace('_', ' ', $bike['motorcycle_type'])))); ?></dd></div>
                <div><dt>Engine</dt><dd><?php echo e($bike['engine_cc']); ?> cc</dd></div>
                <div><dt>Transmission</dt><dd><?php echo e(ucfirst(strtolower($bike['transmission']))); ?></dd></div>
                <div><dt>Fuel</dt><dd><?php echo e(ucfirst(strtolower($bike['fuel_type']))); ?></dd></div>
                <div><dt>Year</dt><dd><?php echo e($bike['year']); ?></dd></div>
                <?php if ($bike['color']): ?>
                    <div><dt>Colour</dt><dd><?php echo e($bike['color']); ?></dd></div>
                <?php endif; ?>
                <div><dt>Location</dt><dd><?php echo e($bike['location']); ?></dd></div>
            </dl>
        </section>

        <?php if ($bike['description']): ?>
            <section class="panel">
                <h2>About this motorcycle</h2>
                <p class="muted"><?php echo nl2br(e($bike['description'])); ?></p>
            </section>
        <?php endif; ?>

        <?php if ($bike['rental_rules']): ?>
            <section class="panel">
                <h2>Rental rules</h2>
                <p class="muted"><?php echo nl2br(e($bike['rental_rules'])); ?></p>
            </section>
        <?php endif; ?>

        <section class="panel">
            <h2>Availability</h2>
            <?php if (!$blocked): ?>
                <p class="muted">No blocked dates ahead — it's open.</p>
            <?php else: ?>
                <ul class="booking-list">
                    <?php foreach ($blocked as $window): ?>
                        <li>
                            <span>
                                <?php echo e(format_datetime($window['start_datetime'], 'M j, Y')); ?>
                                — <?php echo e(format_datetime($window['end_datetime'], 'M j, Y')); ?>
                            </span>
                            <strong><span class="status-chip"><?php echo e($window['label']); ?></span></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="muted small">Dates outside these windows can be requested.</p>
            <?php endif; ?>
        </section>
    </div>

    <aside class="stack">
        <section class="panel booking-box">
            <p class="bike-rate">
                <strong><?php echo e(money_short($bike['daily_rate'])); ?></strong>
                <span>/ day</span>
            </p>

            <?php if ($bike['hourly_rate']): ?>
                <p class="muted small">
                    <?php echo e(money_short($bike['hourly_rate'])); ?> / hour for trips under a day
                </p>
            <?php endif; ?>

            <dl class="detail-list">
                <div><dt>Security deposit</dt><dd><?php echo e(money_short($bike['security_deposit'])); ?></dd></div>
                <div><dt>Completed trips</dt><dd><?php echo e((int) $bike['trips']); ?></dd></div>
                <div>
                    <dt>Rating</dt>
                    <dd>
                        <?php if ($bike['rating'] !== null): ?>
                            ★ <?php echo e($bike['rating']); ?>
                            <span class="muted small">(<?php echo e((int) $bike['rating_count']); ?>)</span>
                        <?php else: ?>
                            <span class="muted">New listing</span>
                        <?php endif; ?>
                    </dd>
                </div>
            </dl>

            <?php if ($isMine): ?>
                <p class="muted small">This is your listing.</p>
            <?php elseif (!$eligible): ?>
                <a class="button" href="<?php echo e(url('renter/verification.php')); ?>">Get verified to book</a>
                <p class="muted small">An approved ID and driver's licence are required before booking.</p>
            <?php else: ?>
                <?php echo action_link('renter/book.php?motorcycle=' . $bike['id'], 'Request to book', true); ?>
                <p class="muted small">
                    You're verified and eligible. The owner approves every request —
                    you are not charged when you ask.
                </p>
            <?php endif; ?>
        </section>

        <section class="panel">
            <h2>Owner</h2>
            <p class="owner-name"><?php echo e($bike['owner_name']); ?></p>
            <p class="muted small">
                Hosting since <?php echo e(format_datetime($bike['owner_since'], 'M Y')); ?>
            </p>
        </section>
    </aside>
</div>
<?php require __DIR__ . '/../includes/layout_bottom.php'; ?>
