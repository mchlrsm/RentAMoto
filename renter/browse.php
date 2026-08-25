<?php
/**
 * Signed-in browse. The same listings as the public home, inside the dashboard shell,
 * plus what only a signed-in renter can be told: whether they may book yet.
 *
 * Full M4 filtering (price, brand, cc, transmission, fuel, sorting, pagination) still
 * belongs to M4; this is the discovery path the nav and the listing cards point at.
 */
require_once __DIR__ . '/../includes/init.php';

$user = require_login();

$location = trim($_GET['location'] ?? '');
$keyword  = trim($_GET['q'] ?? '');

$where  = ["m.status = 'ACTIVE'", "m.verification_status = 'VERIFIED'"];
$params = [];

// An owner browsing to rent shouldn't be shown their own machines.
if (can_list($user)) {
    $where[]      = 'm.owner_id <> :me';
    $params['me'] = $user['id'];
}

if ($location !== '') {
    $where[]            = 'm.location = :location';
    $params['location'] = $location;
}

if ($keyword !== '') {
    $where[]      = '(m.brand LIKE :kw OR m.model LIKE :kw OR m.location LIKE :kw)';
    $params['kw'] = '%' . $keyword . '%';
}

$motorcycles = fetch_all(
    'SELECT m.id, m.brand, m.model, m.year, m.engine_cc, m.transmission, m.location,
            m.daily_rate, m.security_deposit, m.motorcycle_type,
            u.name AS owner_name,
            (SELECT photo_path FROM motorcycle_photos p
              WHERE p.motorcycle_id = m.id ORDER BY p.sort_order LIMIT 1) AS photo,
            (SELECT ROUND(AVG(r.overall_rating), 1) FROM ratings r
              WHERE r.motorcycle_id = m.id) AS rating
     FROM motorcycles m
     JOIN users u ON u.id = m.owner_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY m.daily_rate ASC
     LIMIT 48',
    $params
);

$areas = fetch_all(
    "SELECT location, COUNT(*) AS n FROM motorcycles
     WHERE status = 'ACTIVE' AND verification_status = 'VERIFIED'
     GROUP BY location ORDER BY n DESC, location ASC"
);

$eligible = renter_is_eligible($user);

$pageTitle   = 'Browse';
$pageEyebrow = ucfirst(strtolower($user['role']));
$pageHeading = 'Browse motorcycles';
$activeNav   = 'browse';
$navItems    = nav_for($user);

require __DIR__ . '/../includes/layout_top.php';
?>
<?php if (!$eligible): ?>
    <div class="alert alert-warning">
        You can browse freely, but booking needs an approved ID and driver's licence.
        <a href="<?php echo e(url('renter/verification.php')); ?>">Get verified</a>
    </div>
<?php endif; ?>

<form class="hero-search" method="GET" action="<?php echo e(url('renter/browse.php')); ?>" role="search">
    <div class="field-group">
        <label for="q">Search</label>
        <input id="q" name="q" type="search" value="<?php echo e($keyword); ?>"
               placeholder="Brand, model, or area" autocomplete="off" data-filter-input>
    </div>
    <button type="submit">Search</button>
</form>

<div class="filter-row">
    <a class="area-chip<?php echo $location === '' ? ' is-active' : ''; ?>"
       href="<?php echo e(url('renter/browse.php')); ?>">All areas</a>
    <?php foreach ($areas as $area): ?>
        <a class="area-chip<?php echo $location === $area['location'] ? ' is-active' : ''; ?>"
           href="<?php echo e(url('renter/browse.php?location=' . urlencode($area['location']))); ?>">
            <?php echo e($area['location']); ?> <span><?php echo e($area['n']); ?></span>
        </a>
    <?php endforeach; ?>
</div>

<?php if (!$motorcycles): ?>
    <div class="panel">
        <p class="empty">
            Nothing available here yet.
            <a href="<?php echo e(url('renter/browse.php')); ?>">See every area</a>
        </p>
    </div>
<?php else: ?>
    <ul class="bike-grid" data-filter-list>
        <?php foreach ($motorcycles as $bike): ?>
            <?php $photoFile = __DIR__ . '/../' . $bike['photo']; ?>
            <li class="bike-card"
                data-search="<?php echo e(strtolower($bike['brand'] . ' ' . $bike['model'] . ' ' . $bike['location'])); ?>">
                <a class="bike-link" href="<?php echo e(url('renter/motorcycle.php?id=' . $bike['id'])); ?>">
                    <div class="bike-shot">
                        <?php if ($bike['photo'] && is_file($photoFile)): ?>
                            <img src="<?php echo e(url($bike['photo'])); ?>"
                                 alt="<?php echo e($bike['brand'] . ' ' . $bike['model']); ?>" loading="lazy">
                        <?php else: ?>
                            <span class="shot-missing">Photo coming soon</span>
                        <?php endif; ?>
                        <span class="bike-type"><?php echo e(str_replace('_', ' ', $bike['motorcycle_type'])); ?></span>
                    </div>

                    <div class="bike-body">
                        <p class="bike-area"><?php echo e($bike['location']); ?></p>
                        <h3><?php echo e($bike['brand'] . ' ' . $bike['model']); ?></h3>
                        <p class="bike-specs">
                            <?php echo e($bike['engine_cc']); ?>cc ·
                            <?php echo e(ucfirst(strtolower($bike['transmission']))); ?> ·
                            <?php echo e($bike['year']); ?>
                        </p>
                        <p class="bike-rate">
                            <strong><?php echo e(money_short($bike['daily_rate'])); ?></strong>
                            <span>/ day</span>
                        </p>
                        <p class="bike-deposit"><?php echo e(money_short($bike['security_deposit'])); ?> deposit</p>
                        <p class="bike-owner">
                            <?php echo e($bike['owner_name']); ?>
                            <?php if ($bike['rating'] !== null): ?>
                                <span class="bike-rating">★ <?php echo e($bike['rating']); ?></span>
                            <?php else: ?>
                                <span class="bike-rating is-new">New listing</span>
                            <?php endif; ?>
                        </p>
                    </div>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <p class="empty is-hidden" data-filter-empty>No machines match that search.</p>
<?php endif; ?>
<?php
$pageScripts = ['assets/browse.js'];
require __DIR__ . '/../includes/layout_bottom.php';
?>
