<?php
require_once __DIR__ . '/includes/init.php';

if (is_logged_in()) {
    query(
        'INSERT INTO audit_logs (user_id, action, target_type, target_id, description, ip_address)
         VALUES (?, ?, ?, ?, ?, ?)',
        [current_user_id(), 'LOGOUT', 'user', current_user_id(), 'Signed out', $_SERVER['REMOTE_ADDR'] ?? null]
    );
}

logout_user();
redirect('index.php');
