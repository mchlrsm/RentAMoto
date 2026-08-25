<?php
require_once __DIR__ . '/includes/init.php';

if (is_logged_in()) {
    emit('auth.logout', [
        'actor_id'    => current_user_id(),
        'target_type' => 'user',
        'target_id'   => current_user_id(),
        'description' => 'Signed out',
    ]);
}

logout_user();
redirect('login.php');
