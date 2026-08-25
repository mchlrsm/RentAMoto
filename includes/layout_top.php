<?php
// Shared page shell. Set $pageTitle / $navItems / $activeNav before including.
// Pages that are their own full document (login, register) don't use this.

$layoutUser  = current_user();
$pageTitle   = $pageTitle   ?? APP_NAME;
$activeNav   = $activeNav   ?? '';
$navItems    = $navItems    ?? [];
$unreadCount = $layoutUser ? unread_notification_count((int) $layoutUser['id']) : 0;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title><?php echo e($pageTitle); ?> | <?php echo e(APP_NAME); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400;12..96,600;12..96,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo e(asset('assets/style.css')); ?>">
</head>
<body class="dashboard-body" data-notifications-url="<?php echo e(url('api/notifications.php')); ?>">
    <div class="dashboard-shell">
        <aside class="sidebar">
            <div class="sidebar-brand"><?php echo e(APP_NAME); ?></div>
            <nav class="nav-menu">
                <?php foreach ($navItems as $key => $item): ?>
                    <?php if ($item['ready'] ?? true): ?>
                        <a href="<?php echo e(url($item['href'])); ?>"
                           class="nav-item<?php echo $activeNav === $key ? ' active' : ''; ?>">
                            <?php echo e($item['label']); ?>
                            <?php if (($item['badge'] ?? 0) > 0): ?>
                                <span class="nav-badge"><?php echo e($item['badge']); ?></span>
                            <?php endif; ?>
                        </a>
                    <?php else: ?>
                        <span class="nav-item is-soon" aria-disabled="true">
                            <?php echo e($item['label']); ?>
                            <span class="soon-tag">Soon</span>
                        </span>
                    <?php endif; ?>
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

                <?php if ($layoutUser): ?>
                    <div class="header-user">
                        <span class="role-chip role-<?php echo e(strtolower($layoutUser['role'])); ?>">
                            <?php echo e($layoutUser['role']); ?>
                        </span>
                        <span><?php echo e($layoutUser['email']); ?></span>

                        <!-- Event source: the bell. Its click bubbles to the delegated
                             listener in app.js, which publishes the "action" event. -->
                        <div class="bell-wrap" data-dismissible id="notification-panel">
                            <button type="button" class="bell" data-action="notifications:toggle"
                                    aria-haspopup="true" aria-expanded="false" aria-label="Notifications">
                                🔔
                                <span class="nav-badge<?php echo $unreadCount > 0 ? '' : ' is-hidden'; ?>"
                                      data-notification-count><?php echo e($unreadCount); ?></span>
                            </button>

                            <div class="bell-panel">
                                <div class="bell-panel-head">
                                    <strong>Notifications</strong>
                                    <button type="button" class="link-button" data-action="notifications:read-all">
                                        Mark all read
                                    </button>
                                </div>
                                <ul data-notification-list>
                                    <li class="empty">Loading…</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </header>

            <?php foreach (take_flashes() as $flash): ?>
                <div class="alert alert-<?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div>
            <?php endforeach; ?>

            <main>
