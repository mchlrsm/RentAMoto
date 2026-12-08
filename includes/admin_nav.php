<?php
// The admin console is read-only oversight: motorcycles, rentals, transactions and people.
// The only action an admin has is pausing/resuming a listing (moderation). Nobody here can move money.

/** $active is one of 'motorcycles', 'rentals', 'transactions', 'people'. */
function render_admin_nav(string $active): void
{
    $tabs = [
        'motorcycles'  => ['Motorcycles', 'motorcycles.php'],
        'rentals'      => ['Rentals', 'rentals.php'],
        'transactions' => ['Transactions', 'transactions.php'],
        'people'       => ['People', 'people.php'],
    ];
    ?>
    <nav class="admin-tabs" aria-label="Admin sections">
        <?php foreach ($tabs as $key => [$label, $file]): ?>
            <a href="<?php echo e($file); ?>" class="<?php echo $key === $active ? 'is-on' : ''; ?>"<?php echo $key === $active ? ' aria-current="page"' : ''; ?>><?php echo e($label); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php
}

/** Opens an admin page: <head>, top bar, flashes and the section tabs. Pair with render_admin_foot(). */
function render_admin_head(array $user, string $title, string $active, string $heading, string $blurb): void
{
    $flashes = take_flashes();
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($title); ?> — RentAMoto</title>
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
                <h1><?php echo e($heading); ?></h1>
                <p class="muted"><?php echo e($blurb); ?></p>
            </div>
            <a class="button secondary" href="../index.php">View marketplace</a>
        </header>

        <?php render_admin_nav($active); ?>
    <?php
}

function render_admin_foot(): void
{
    ?>
    </main>
</body>
</html>
    <?php
}

/** Filter chips that reload the page with ?<param>=<value>. $options is value => label ('' = everything). */
function render_admin_filter(string $param, array $options, string $current): void
{
    ?>
    <div class="area-strip admin-filter">
        <?php foreach ($options as $value => $label): ?>
            <a class="area-chip<?php echo (string) $value === $current ? ' is-active' : ''; ?>" href="?<?php echo $value === '' ? '' : e($param . '=' . $value); ?>"><?php echo e($label); ?></a>
        <?php endforeach; ?>
    </div>
    <?php
}
