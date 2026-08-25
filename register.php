<?php
require_once __DIR__ . '/includes/init.php';

if (is_logged_in()) {
    redirect(home_for_role(current_user()['role']));
}

$message = '';

if (is_post()) {
    require_csrf();

    $name            = trim($_POST['name'] ?? '');
    $email           = trim($_POST['email'] ?? '');
    $phone           = trim($_POST['phone'] ?? '');
    $role            = $_POST['role'] ?? 'RENTER';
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
        $userId = transaction(function () use ($name, $email, $phone, $role, $password) {
            $id = insert_returning_id(
                'INSERT INTO users (name, email, phone, password, role, status)
                 VALUES (:name, :email, :phone, :password, :role, :status)',
                [
                    'name'     => $name,
                    'email'    => $email,
                    'phone'    => $phone !== '' ? $phone : null,
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'role'     => $role,
                    'status'   => 'PENDING',   // becomes ACTIVE once verification is approved (M2)
                ]
            );

            query('INSERT INTO user_profiles (user_id) VALUES (?)', [$id]);

            return $id;
        });

        login_user([
            'id' => $userId, 'name' => $name, 'email' => $email, 'role' => $role,
        ]);

        // One published event; subscribers write the audit row and the welcome
        // notification. Adding a welcome email later means adding a subscriber.
        emit('auth.registered', [
            'actor_id'    => $userId,
            'target_type' => 'user',
            'target_id'   => $userId,
            'description' => 'Account created as ' . $role,
            'notify'      => [[
                'user_id' => $userId,
                'title'   => 'Welcome to RentAMoto',
                'body'    => 'Submit your identity documents to activate your account.',
                'link'    => 'renter/verification.php',
            ]],
        ]);

        flash('success', 'Account created. Complete your verification to start booking.');
        redirect(home_for_role($role));
    }
}

$selectedRole = $_POST['role'] ?? 'RENTER';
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
    <link rel="stylesheet" href="<?php echo e(asset('assets/style.css')); ?>">
    <script src="<?php echo e(asset('assets/app.js')); ?>" defer></script>
    <script src="<?php echo e(asset('assets/register.js')); ?>" defer></script>
</head>
<body>
    <main class="login-page">
        <section class="login-card">
            <a class="card-brand" href="index.php">RentAMoto</a>

            <div class="brand">
                <h1>Create account</h1>
                <p>Two minutes, then verify your documents</p>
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
                    <small class="field-error" id="email-error"></small>
                </div>

                <div class="field-group">
                    <label for="phone">Phone <span class="optional">(optional)</span></label>
                    <input id="phone" name="phone" type="tel" value="<?php echo old('phone'); ?>" placeholder="+63 917 000 0000" autocomplete="tel">
                </div>

                <div class="field-group">
                    <label for="role">I want to</label>
                    <select id="role" name="role">
                        <option value="RENTER" <?php echo $selectedRole === 'RENTER' ? 'selected' : ''; ?>>Rent a motorcycle</option>
                        <option value="OWNER"  <?php echo $selectedRole === 'OWNER'  ? 'selected' : ''; ?>>List my motorcycle (owners can also rent)</option>
                    </select>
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
                    <small class="field-error" id="password-error"></small>
                </div>

                <div class="field-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input id="confirm_password" name="confirm_password" type="password" placeholder="Repeat your password" autocomplete="new-password" required>
                    <small class="field-error" id="confirm-password-error"></small>
                </div>

                <button type="submit">Create Account</button>
            </form>

            <p class="helper-text">
                Already have an account? <a href="login.php">Log in</a>
            </p>
        </section>
    </main>
    <div id="toast-stack" class="toast-stack" aria-live="polite"></div>
</body>
</html>
