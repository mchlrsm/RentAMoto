<?php
require_once __DIR__ . '/includes/init.php';

if (is_logged_in()) {
    redirect(home_for_role(current_user()['role']));
}

$message = '';
$role = 'RENTER';

if (is_post()) {
    require_csrf();

    $name            = trim($_POST['name'] ?? '');
    $email           = trim($_POST['email'] ?? '');
    $phone           = trim($_POST['phone'] ?? '');
    $role            = 'RENTER'; // everyone starts as a renter; owners opt in later
    $password        = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    $errors = collect_errors([
        'name'     => v_required($name, 'Full name') ?? v_length($name, 2, 100, 'Full name'),
        'email'    => v_required($email, 'Email') ?? v_email($email),
        'phone'    => v_phone($phone),
        'role'     => v_in($role, ['RENTER', 'OWNER'], 'Account type'),
        'password' => v_required($password, 'Password') ?? v_password($password),
        'confirm'  => $password === $confirmPassword ? null : 'Passwords do not match.',
    ]);

    if ($errors) {
        $message = reset($errors);
    } elseif (fetch_value('SELECT 1 FROM users WHERE email = ?', [$email], false)) {
        $message = 'An account with that email already exists.';
    } else {
        $userId = transaction(function () use ($name, $email, $phone, $password, $role) {
            $id = insert_returning_id(
                "INSERT INTO users (name, email, phone, password, role, status)
                 VALUES (:name, :email, :phone, :password, :role, 'ACTIVE')",
                [
                    'name'     => $name,
                    'email'    => $email,
                    'phone'    => $phone !== '' ? $phone : null,
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'role'     => $role,
                ]
            );

            return $id;
        });

        login_user([
            'id' => $userId, 'name' => $name, 'email' => $email, 'role' => $role,
        ]);
        flash('success', 'Account created. You can now rent a motorcycle.');
        redirect('index.php');
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | RentAMoto</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400;12..96,600;12..96,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/svg+xml" href="<?php echo e(asset('assets/favicon.svg')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/style.css')); ?>">
</head>
<body>
    <main class="login-page">
        <section class="login-card">
            <a class="card-brand" href="index.php">RentAMoto</a>

            <div class="brand">
                <h1>Create account</h1>
                <p>Create an account to rent a motorcycle</p>
            </div>

            <?php if ($message !== ''): ?>
                <div class="alert alert-error"><?php echo e($message); ?></div>
            <?php endif; ?>

            <form method="POST" action="register.php" class="login-form" id="register-form" novalidate>
                <?php echo csrf_field(); ?>

                <div class="field-group">
                    <label for="name">Full Name</label>
                    <input id="name" name="name" type="text" value="<?php echo old('name'); ?>" placeholder="Jane Doe" autocomplete="name" required>
                </div>

                <div class="field-group">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" value="<?php echo old('email'); ?>" placeholder="you@example.com" autocomplete="email" required>
                </div>

                <div class="field-group">
                    <label for="phone">Phone <span class="optional">(optional)</span></label>
                    <input id="phone" name="phone" type="tel" value="<?php echo old('phone'); ?>" placeholder="+63 917 000 0000" autocomplete="tel">
                </div>

                <div class="field-group">
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" placeholder="Create a strong password" autocomplete="new-password" required>
                    <ul class="password-rules" aria-label="Password requirements">
                        <li id="rule-length">At least 8 characters</li>
                        <li id="rule-upper">One uppercase letter</li>
                        <li id="rule-lower">One lowercase letter</li>
                        <li id="rule-number">One number</li>
                        <li id="rule-special">One special character</li>
                    </ul>
                </div>

                <div class="field-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input id="confirm_password" name="confirm_password" type="password" placeholder="Repeat your password" autocomplete="new-password" required>
                </div>

                <button type="submit">Create Account</button>
            </form>

            <p class="helper-text">
                Already have an account? <a href="login.php">Log in</a>
            </p>
        </section>
    </main>
</body>
</html>
