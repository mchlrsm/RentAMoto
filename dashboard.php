<?php
// Router only — sends each role to its own dashboard.
require_once __DIR__ . '/includes/init.php';

$user = require_login();
redirect(home_for_role($user['role']));
