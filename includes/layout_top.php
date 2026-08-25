<?php
// Shared page shell. Set $pageTitle / $navItems / $activeNav before including.
// Pages that are their own full document (login, register) don't use this.

$layoutUser  = current_user();
$pageTitle   = $pageTitle   ?? APP_NAME;
$activeNav   = $activeNav   ?? '';
$navItems    = $navItems    ?? [];
$unreadCount = $layoutUser
    ? (int) fetch_value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$layoutUser['id']], 0)
    : 0;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title><?php echo e($pageTitle); ?> | <?php echo e(APP_NAME); ?></title>
    <link rel="stylesheet" href="<?php echo e(url('assets/style.css')); ?>">
</head>
<body class="dashboard-body">
    <div class="dashboard-shell">
        <aside class="sidebar">
            <div class="sidebar-brand"><?php echo e(APP_NAME); ?></div>
            <nav class="nav-menu">
                <?php foreach ($navItems as $key => $item): ?>
                    <a href="<?php echo e(url($item['href'])); ?>"
                       class="nav-item<?php echo $activeNav === $key ? ' active' : ''; ?>">
                        <?php echo e($item['label']); ?>
                        <?php if (($item['badge'] ?? 0) > 0): ?>
                            <span class="nav-badge"><?php echo e($item['badge']); ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <a href="<?php echo e(url('logout.php')); ?>" class="logout-btn sidebar-logout">Logout</a>
        </aside>

        <section class="dashboard-content">
            <header class="dashboard-header">
                <div>
                    <p class="eyebrow"><?php echo e($pageEyebrow ?? 'Dashboard'); ?></p>
                    <h1><?php echo e($pageHeading ?? $pageTitle); ?></h1>
                </div>
                <div class="header-user">
                    <?php if ($layoutUser): ?>
                        <span class="role-chip role-<?php echo e(strtolower($layoutUser['role'])); ?>">
                            <?php echo e($layoutUser['role']); ?>
                        </span>
                        <span><?php echo e($layoutUser['email']); ?></span>
                        <?php if ($unreadCount > 0): ?>
                            <span class="nav-badge"><?php echo e($unreadCount); ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </header>

            <?php foreach (take_flashes() as $flash): ?>
                <div class="alert alert-<?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div>
            <?php endforeach; ?>

            <main>
