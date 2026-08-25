<?php
// Public shell — the marketplace anyone can browse without signing in
// (Blueprint §12: Home · Browse Motorcycles · Motorcycle Details).

$publicUser = current_user();
$pageTitle  = $pageTitle ?? APP_NAME;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <meta name="description" content="Peer-to-peer motorcycle rental in Cebu. Verified riders, verified machines.">
    <title><?php echo e($pageTitle); ?> | <?php echo e(APP_NAME); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400;12..96,600;12..96,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo e(asset('assets/style.css')); ?>">
</head>
<body class="public-body" data-notifications-url="<?php echo e(url('api/notifications.php')); ?>">
    <header class="public-bar">
        <a class="public-brand" href="<?php echo e(url('index.php')); ?>">
            RentAMoto
        </a>

        <nav class="public-nav">
            <?php if ($publicUser): ?>
                <a class="public-link" href="<?php echo e(url(home_for_role($publicUser['role']))); ?>">Dashboard</a>
                <a class="button compact" href="<?php echo e(url('logout.php')); ?>">Sign out</a>
            <?php else: ?>
                <a class="public-link" href="<?php echo e(url('login.php')); ?>">Sign in</a>
                <a class="button compact" href="<?php echo e(url('register.php')); ?>">Create account</a>
            <?php endif; ?>
        </nav>
    </header>

    <?php foreach (take_flashes() as $flash): ?>
        <div class="public-flash alert alert-<?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div>
    <?php endforeach; ?>

    <main class="public-main">
