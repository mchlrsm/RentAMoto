<?php
require_once __DIR__ . '/includes/init.php';

if (is_logged_in()) {
    redirect(home_for_role(current_user()['role']));
}

$message = '';
$email   = '';

if (is_post()) {
    require_csrf();

    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $message = 'Please enter both email and password.';
    } else {
        $user = fetch_one(
            'SELECT id, name, email, password, role, status FROM users WHERE email = ? LIMIT 1',
            [$email]
        );

        if ($user && password_verify($password, $user['password'])) {
            if (in_array($user['status'], ['BANNED', 'SUSPENDED', 'DEACTIVATED'], true)) {
                $message = 'This account is ' . strtolower($user['status']) . '. Contact the administrator.';
            } else {
                login_user($user);

                // Publish the domain event; the subscribers in includes/events.php
                // write the audit row. This page never touches audit_logs itself.
                emit('auth.login', [
                    'actor_id'    => (int) $user['id'],
                    'target_type' => 'user',
                    'target_id'   => (int) $user['id'],
                    'description' => 'Successful login as ' . $user['role'],
                ]);

                $redirectTo = home_for_role($user['role']);

                if (is_ajax()) {
                    json_response(['success' => true, 'redirect' => url($redirectTo)]);
                }

                redirect($redirectTo);
            }
        } else {
            $message = 'Invalid email or password.';
        }
    }

    if (is_ajax()) {
        json_response(['success' => false, 'message' => $message], 401);
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RentAMoto Login</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400;12..96,600;12..96,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo e(asset('assets/style.css')); ?>">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="<?php echo e(asset('assets/app.js')); ?>" defer></script>
    <script src="<?php echo e(asset('assets/login.js')); ?>" defer></script>
</head>
<body>
    <main class="login-page">
        <section class="login-card">
            <a class="card-brand" href="index.php">RentAMoto</a>

            <div class="brand">
                <h1>Sign in</h1>
                <p>Enter your credentials to continue</p>
            </div>

            <?php foreach (take_flashes() as $flash): ?>
                <div class="alert alert-<?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div>
            <?php endforeach; ?>

            <?php if ($message !== ''): ?>
                <script>
                    window.loginError = <?php echo json_encode($message, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                </script>
            <?php endif; ?>

            <form method="POST" action="login.php" class="login-form" id="login-form" data-async>
                <?php echo csrf_field(); ?>

                <div class="field-group">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" value="<?php echo e($email); ?>" placeholder="you@example.com" autocomplete="username" required>
                    <small class="field-error" id="email-error"></small>
                </div>

                <div class="field-group">
                    <label for="password">Password</label>
                    <div class="password-wrap">
                        <input id="password" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" required>
                        <button type="button" class="password-toggle" id="password-toggle" aria-label="Show password" aria-pressed="false">Show</button>
                    </div>
                    <small class="field-error" id="password-error"></small>
                </div>

                <button type="submit" id="login-button">Log In</button>
            </form>

            <p class="helper-text note">
                Demo account: admin@rentamoto.com / admin123
            </p>

            <p class="helper-text signup-link">
                Need an account? <a href="register.php">Create one</a>
            </p>
        </section>
    </main>
    <div id="toast-stack" class="toast-stack" aria-live="polite"></div>
</body>
</html>
