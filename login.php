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
            if ($user['status'] !== 'ACTIVE') {
                $message = 'This account is ' . strtolower($user['status']) . '. Contact the administrator.';
            } else {
                login_user($user);

                $redirectTo = home_for_role($user['role']);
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
    <link rel="icon" type="image/svg+xml" href="<?php echo e(asset('assets/favicon.svg')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/style.css')); ?>">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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
                <div class="alert alert-error"><?php echo e($message); ?></div>
            <?php endif; ?>

            <form method="POST" action="login.php" class="login-form">
                <?php echo csrf_field(); ?>

                <div class="field-group">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" value="<?php echo e($email); ?>" placeholder="you@example.com" autocomplete="username" required>
                </div>

                <div class="field-group">
                    <label for="password">Password</label>
                    <div class="password-wrap">
                        <input id="password" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" required>
                        <button type="button" class="password-toggle" id="password-toggle" aria-label="Show password" aria-pressed="false">Show</button>
                    </div>
                </div>

                <button type="submit" id="login-button">Log In</button>
            </form>

            <p class="helper-text note">
                <strong>Demo accounts</strong><br>
                Admin: admin@rentamoto.com / admin123<br>
                Renter: renter@rentamoto.com / Password123!<br>
                Owner: owner@rentamoto.com / Password123!
            </p>

            <p class="helper-text signup-link">
                Need an account? <a href="register.php">Create one</a>
            </p>
        </section>
    </main>

    <script src="<?php echo e(asset('assets/events.js')); ?>" defer></script>
</body>
</html>
