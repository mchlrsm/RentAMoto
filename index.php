<?php
/**
 * Public home — the marketplace front door.
 *
 * A renter's first encounter is the machines available near them, not a login form
 * (Blueprint §12 · D-007). Signing in is only required to *book*.
 *
 * Full filtering, sorting, and pagination are M4; this page ships the location-first
 * discovery path and the listing grid it will grow into.
 */
require_once __DIR__ . '/includes/init.php';

$location = trim($_GET['location'] ?? '');
$keyword  = trim($_GET['q'] ?? '');

// Only ACTIVE + VERIFIED listings are ever public (Booking Rule 2).
$where  = ["m.status = 'ACTIVE'", "m.verification_status = 'VERIFIED'"];
$params = [];

if ($location !== '') {
    $where[]            = 'm.location = :location';
    $params['location'] = $location;
}

if ($keyword !== '') {
    $where[]           = '(m.brand LIKE :kw OR m.model LIKE :kw OR m.location LIKE :kw)';
    $params['kw']      = '%' . $keyword . '%';
}

$sql = 'SELECT m.id, m.brand, m.model, m.year, m.engine_cc, m.transmission, m.location,
               m.daily_rate, m.hourly_rate, m.security_deposit, m.motorcycle_type,
               u.name AS owner_name,
               (SELECT photo_path FROM motorcycle_photos p
                 WHERE p.motorcycle_id = m.id ORDER BY p.sort_order LIMIT 1) AS photo,
               (SELECT ROUND(AVG(r.overall_rating), 1) FROM ratings r
                 WHERE r.motorcycle_id = m.id) AS rating
        FROM motorcycles m
        JOIN users u ON u.id = m.owner_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY m.daily_rate ASC
        LIMIT 24';

$motorcycles = fetch_all($sql, $params);

// Areas with something actually available, and how many.
$areas = fetch_all(
    "SELECT location, COUNT(*) AS n
     FROM motorcycles
     WHERE status = 'ACTIVE' AND verification_status = 'VERIFIED'
     GROUP BY location
     ORDER BY n DESC, location ASC"
);

$totalAvailable = array_sum(array_column($areas, 'n'));
$cheapest       = $motorcycles ? min(array_column($motorcycles, 'daily_rate')) : null;

$pageTitle = 'Motorcycles for rent in Cebu';

require __DIR__ . '/includes/layout_public_top.php';
?>
<section class="hero">
    <h1 class="hero-mark">
Rent a motorcycle near you
    </h1>

    <p class="hero-copy">
        <?php echo e($totalAvailable); ?> verified
        <?php echo $totalAvailable === 1 ? 'machine' : 'machines'; ?> listed by owners across Cebu.
        <?php if ($cheapest !== null): ?>
            From <?php echo e(money_short($cheapest)); ?> a day.
        <?php endif; ?>
        Browse freely — you only need an account to book.
    </p>

    <!-- Event source: typing publishes field:input; browse.js debounces and filters. -->
    <form class="hero-search" method="GET" action="index.php" role="search">
        <div class="field-group">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="<?php echo e($keyword); ?>"
                   placeholder="Brand, model, or area — e.g. NMAX, Mandaue"
                   autocomplete="off" data-filter-input>
        </div>
        <button type="submit">Search</button>
    </form>

    <div class="area-strip" role="group" aria-label="Filter by area">
        <a class="area-chip<?php echo $location === '' ? ' is-active' : ''; ?>"
           href="<?php echo e(url('index.php')); ?>">
            All areas <span><?php echo e($totalAvailable); ?></span>
        </a>
        <?php foreach ($areas as $area): ?>
            <a class="area-chip<?php echo $location === $area['location'] ? ' is-active' : ''; ?>"
               href="<?php echo e(url('index.php?location=' . urlencode($area['location']))); ?>">
                <?php echo e($area['location']); ?> <span><?php echo e($area['n']); ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<section class="listings">
    <h2 class="section-head">
        <?php echo $location !== '' ? e($location) : 'All areas'; ?>
        <span class="section-count"><?php echo e(count($motorcycles)); ?> listed</span>
    </h2>

    <?php if (!$motorcycles): ?>
        <p class="empty">
            Nothing listed here yet.
            <a href="<?php echo e(url('index.php')); ?>">See every area</a>
        </p>
    <?php else: ?>
        <ul class="bike-grid" data-filter-list>
            <?php foreach ($motorcycles as $bike): ?>
                <?php $photoFile = __DIR__ . '/' . $bike['photo']; ?>
                <li class="bike-card"
                    data-search="<?php echo e(strtolower($bike['brand'] . ' ' . $bike['model'] . ' ' . $bike['location'])); ?>">
                <a class="bike-link" href="<?php echo e(url(is_logged_in() ? 'renter/browse.php' : 'login.php')); ?>">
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

                        <p class="bike-deposit">
                            <?php echo e(money_short($bike['security_deposit'])); ?> deposit
                        </p>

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
</section>

<section class="list-cta">
    <div>
        <h2>Own a motorcycle?</h2>
        <p>
            List it, set your own rate and deposit, and approve every request yourself.
            Admin verifies your ID and the unit's OR/CR before it goes live.
        </p>
    </div>
    <a class="button compact" href="<?php echo e(url('register.php')); ?>">Become an owner</a>
</section>

<?php require __DIR__ . '/includes/layout_public_bottom.php'; ?>
