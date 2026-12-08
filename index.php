<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/simple_app.php';

ensure_simple_tables();
$user = current_user();
$motorcycles = load_motorcycles();
$flashes = take_flashes();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RentAMoto — Motorcycle rentals, peer to peer</title>
    <link rel="icon" type="image/svg+xml" href="<?php echo e(asset('assets/favicon.svg')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/style.css')); ?>">
</head>
<body class="public-body">
    <?php render_topbar($user); ?>

    <main class="public-main">
        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?php echo e($flash['type'] === 'error' ? 'error' : 'success'); ?>"><?php echo e($flash['message']); ?></div>
        <?php endforeach; ?>

        <section class="hero">
            <h1 class="hero-mark">Rent a motorcycle from <span class="hero-hot">someone nearby.</span></h1>
            <p class="hero-copy">Owners list what they're not riding today; renters book it directly. No fleet, no middleman — just two people and one request.</p>
            <ul class="hero-perks">
                <li>Pay from your wallet</li>
                <li>Pick any free dates</li>
                <li>Chat with the owner</li>
            </ul>
        </section>

        <div class="section-head">
            <h2>Available now</h2>
            <span class="section-count"><?php echo (int) count($motorcycles); ?> listed</span>
        </div>

        <?php if (!$motorcycles): ?>
            <p class="empty">
                No motorcycles are listed right now.
                <?php if ($user && $user['role'] === 'OWNER'): ?>
                    <a href="owner/dashboard.php">List yours</a>.
                <?php endif; ?>
            </p>
        <?php else: ?>
            <ul class="bike-grid">
                <?php foreach ($motorcycles as $bike): ?>
                    <li class="bike-card">
                        <a class="bike-link" href="rental.php?id=<?php echo e((string) $bike['id']); ?>">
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
                            </div>
                            <div class="bike-body">
                                <p class="bike-area"><?php echo e($bike['location']); ?></p>
                                <h3><?php echo e($bike['brand'] . ' ' . $bike['model']); ?></h3>
                                <p class="bike-specs"><?php echo e((string) $bike['year']); ?></p>
                                <p class="bike-rate">
                                    <strong>₱<?php echo e(number_format((float) $bike['daily_rate'], 0)); ?></strong>
                                    <span>/ day</span>
                                </p>
                                <div class="bike-owner">
                                    <span>Hosted by <?php echo e($bike['owner_name'] ?? 'a RentAMoto owner'); ?></span>
                                </div>
                            </div>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </main>

    <footer class="public-foot">
        <div class="foot-line">
            <span>RentAMoto — a peer-to-peer rental demo</span>
            <span>Built event-driven, start to finish</span>
        </div>
    </footer>

    <script src="<?php echo e(asset('assets/events.js')); ?>" defer></script>
    <script src="<?php echo e(asset('assets/simple.js')); ?>" defer></script>
</body>
</html>
