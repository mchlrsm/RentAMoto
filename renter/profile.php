<?php
// M2 — profile: the details other people see, plus the account facts you can change.
require_once __DIR__ . '/../includes/init.php';

$user = require_login();

if (is_post()) {
    require_csrf();

    $name  = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $bio   = trim($_POST['bio'] ?? '');
    $city  = trim($_POST['city'] ?? '');
    $province = trim($_POST['province'] ?? '');

    $errors = collect_errors([
        'name'  => v_required($name, 'Name') ?? v_length($name, 2, 100, 'Name'),
        'phone' => v_phone($phone),
        'bio'   => $bio === '' ? null : v_length($bio, 0, 500, 'Bio'),
    ]);

    if ($errors) {
        flash('error', reset($errors));
        redirect('renter/profile.php');
    }

    try {
        $avatar = null;

        if (has_upload('avatar')) {
            $avatar = store_upload($_FILES['avatar'], 'avatars', 'avatar');
        }

        transaction(function () use ($user, $name, $phone, $bio, $city, $province, $avatar) {
            query('UPDATE users SET name = ?, phone = ? WHERE id = ?',
                [$name, $phone !== '' ? $phone : null, $user['id']]);

            if ($avatar !== null) {
                $old = fetch_value('SELECT avatar_path FROM user_profiles WHERE user_id = ?', [$user['id']]);
                delete_upload($old ?: null);
            }

            query(
                'INSERT INTO user_profiles (user_id, bio, city, province, avatar_path)
                 VALUES (:id, :bio, :city, :province, :avatar)
                 ON DUPLICATE KEY UPDATE
                    bio = VALUES(bio), city = VALUES(city), province = VALUES(province),
                    avatar_path = COALESCE(VALUES(avatar_path), avatar_path)',
                ['id' => $user['id'], 'bio' => $bio !== '' ? $bio : null,
                 'city' => $city !== '' ? $city : null,
                 'province' => $province !== '' ? $province : null, 'avatar' => $avatar]
            );
        });

        $_SESSION['user_name'] = $name;

        emit('profile.updated', [
            'actor_id' => (int) $user['id'], 'target_type' => 'user',
            'target_id' => (int) $user['id'], 'description' => 'Profile updated',
        ]);

        flash('success', 'Profile saved.');
    } catch (UploadError $e) {
        flash('error', $e->getMessage());
    }

    redirect('renter/profile.php');
}

$profile = fetch_one(
    'SELECT bio, city, province, avatar_path FROM user_profiles WHERE user_id = ?',
    [$user['id']]
) ?? ['bio' => null, 'city' => null, 'province' => null, 'avatar_path' => null];

$stats = fetch_one(
    "SELECT COUNT(*) AS bookings,
            SUM(status = 'COMPLETED') AS completed
     FROM bookings WHERE renter_id = ?",
    [$user['id']]
);

$pageTitle   = 'Profile';
$pageEyebrow = ucfirst(strtolower($user['role']));
$pageHeading = 'Profile';
$activeNav   = 'profile';
$navItems    = nav_for($user);

require __DIR__ . '/../includes/layout_top.php';
?>
<div class="split-grid">
    <section class="panel">
        <h2>Your details</h2>

        <form method="POST" action="<?php echo e(url('renter/profile.php')); ?>"
              class="login-form" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>

            <div class="field-group">
                <label for="name">Full name</label>
                <input id="name" name="name" type="text" value="<?php echo e($user['name']); ?>" required>
            </div>

            <div class="field-row">
                <div class="field-group">
                    <label for="phone">Phone <span class="optional">(optional)</span></label>
                    <input id="phone" name="phone" type="tel" value="<?php echo e($user['phone']); ?>"
                           placeholder="+63 917 000 0000">
                </div>

                <div class="field-group">
                    <label for="avatar">Photo <span class="optional">(optional)</span></label>
                    <input id="avatar" name="avatar" type="file" class="file-input"
                           accept="image/jpeg,image/png">
                </div>
            </div>

            <div class="field-row">
                <div class="field-group">
                    <label for="city">City</label>
                    <input id="city" name="city" type="text" value="<?php echo e($profile['city']); ?>"
                           placeholder="Cebu City">
                </div>

                <div class="field-group">
                    <label for="province">Province</label>
                    <input id="province" name="province" type="text" value="<?php echo e($profile['province']); ?>"
                           placeholder="Cebu">
                </div>
            </div>

            <div class="field-group">
                <label for="bio">About you <span class="optional">(optional)</span></label>
                <textarea id="bio" name="bio" rows="4" maxlength="500"
                          placeholder="Owners see this when you request a booking."><?php echo e($profile['bio']); ?></textarea>
            </div>

            <button type="submit">Save profile</button>
        </form>
    </section>

    <aside class="stack">
        <section class="panel">
            <h2>Account</h2>
            <dl class="detail-list">
                <div><dt>Email</dt><dd><?php echo e($user['email']); ?></dd></div>
                <div><dt>Role</dt><dd><?php echo e(ucfirst(strtolower($user['role']))); ?></dd></div>
                <div>
                    <dt>Status</dt>
                    <dd>
                        <span class="status-chip status-<?php echo e(strtolower($user['status'])); ?>">
                            <?php echo e(ucfirst(strtolower($user['status']))); ?>
                        </span>
                    </dd>
                </div>
                <div><dt>Member since</dt><dd><?php echo e(format_datetime($user['created_at'], 'M Y')); ?></dd></div>
                <div><dt>Bookings</dt><dd><?php echo e((int) $stats['bookings']); ?> · <?php echo e((int) $stats['completed']); ?> completed</dd></div>
            </dl>
        </section>

        <section class="panel">
            <h2>Verification</h2>
            <?php if (renter_is_eligible($user)): ?>
                <p class="muted">Identity and licence approved — you can book.</p>
            <?php else: ?>
                <p class="muted">You need an approved ID and licence before booking.</p>
                <a class="button secondary" href="<?php echo e(url('renter/verification.php')); ?>">
                    Go to verification
                </a>
            <?php endif; ?>
        </section>
    </aside>
</div>
<?php require __DIR__ . '/../includes/layout_bottom.php'; ?>
