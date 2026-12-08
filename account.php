<?php
// Opt-in owner mode and the Renter/Owner view switch (one account, two views).
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/simple_app.php';

$user = require_login();

if (!is_post() || is_admin($user)) {
    redirect('index.php');
}

require_csrf();

$action = $_POST['action'] ?? '';

if ($action === 'become_owner' && $user['role'] === 'RENTER') {
    query("UPDATE users SET role = 'OWNER' WHERE id = ? AND role = 'RENTER'", [$user['id']]);
    $_SESSION['user_role'] = 'OWNER';
    $_SESSION['view'] = 'owner';
    flash('success', 'You can now host. List your first motorcycle below.');
    redirect('owner/dashboard.php');
}

if ($action === 'switch_view' && $user['role'] === 'OWNER') {
    $view = ($_POST['view'] ?? '') === 'owner' ? 'owner' : 'renter';
    $_SESSION['view'] = $view;
    redirect($view === 'owner' ? 'owner/dashboard.php' : 'index.php');
}

redirect('index.php');
