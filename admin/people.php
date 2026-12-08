<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/simple_app.php';

$user = require_role('ADMIN');
ensure_simple_tables();

$roles = ['RENTER' => 'Renters', 'OWNER' => 'Owners'];
$filter = isset($roles[$_GET['role'] ?? '']) ? $_GET['role'] : '';

$people = fetch_all(
    "SELECT u.id, u.name, u.email, u.role, u.status, u.wallet_balance, u.created_at,
            (SELECT COUNT(*) FROM rentals r WHERE r.renter_id = u.id) AS trips,
            (SELECT COUNT(*) FROM motorcycles m WHERE m.owner_id = u.id) AS bikes,
            (SELECT COUNT(*) FROM rentals r WHERE r.owner_id = u.id) AS hosted,
            (SELECT COALESCE(SUM(r.total_price), 0) FROM rentals r WHERE r.renter_id = u.id AND r.status IN ('CONFIRMED', 'COMPLETED')) AS spent,
            (SELECT COALESCE(SUM(r.total_price), 0) FROM rentals r WHERE r.owner_id = u.id AND r.status IN ('CONFIRMED', 'COMPLETED')) AS earned
     FROM users u
     WHERE u.role <> 'ADMIN'" . ($filter !== '' ? ' AND u.role = ?' : '') . '
     ORDER BY u.role DESC, u.name',
    $filter !== '' ? [$filter] : []
);

$counts = array_column(fetch_all("SELECT role, COUNT(*) AS n FROM users WHERE role <> 'ADMIN' GROUP BY role"), 'n', 'role');
$options = ['' => 'Everyone (' . array_sum(array_map('intval', $counts)) . ')'];
foreach ($roles as $key => $label) {
    $options[$key] = $label . ' (' . (int) ($counts[$key] ?? 0) . ')';
}

render_admin_head($user, 'People', 'people', 'People', 'The renters and owners on the platform, what they have booked or hosted, and their wallet balance (view only).');
?>
        <div class="panel">
            <div class="panel-head">
                <h2>Renters and owners</h2>
                <span class="section-count"><?php echo (int) count($people); ?> shown</span>
            </div>

            <?php render_admin_filter('role', $options, $filter); ?>

            <?php if (!$people): ?>
                <p class="empty">Nobody has signed up yet.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Person</th>
                                <th>Role</th>
                                <th>Joined</th>
                                <th class="num">Rented</th>
                                <th class="num">Spent</th>
                                <th class="num">Bikes</th>
                                <th class="num">Hosted</th>
                                <th class="num">Earned</th>
                                <th class="num">Wallet</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($people as $p): ?>
                                <tr>
                                    <td><strong><?php echo e($p['name']); ?></strong><small class="muted"><?php echo e($p['email']); ?></small></td>
                                    <td><span class="status-chip status-<?php echo $p['role'] === 'OWNER' ? 'reserved' : 'inactive'; ?>"><?php echo e(ucfirst(strtolower($p['role']))); ?></span></td>
                                    <td class="nowrap"><?php echo e(date('M j, Y', strtotime($p['created_at']))); ?></td>
                                    <td class="num"><?php echo (int) $p['trips']; ?></td>
                                    <td class="num">₱<?php echo e(number_format((float) $p['spent'], 0)); ?></td>
                                    <td class="num"><?php echo (int) $p['bikes']; ?></td>
                                    <td class="num"><?php echo (int) $p['hosted']; ?></td>
                                    <td class="num">₱<?php echo e(number_format((float) $p['earned'], 0)); ?></td>
                                    <td class="num">₱<?php echo e(number_format((float) $p['wallet_balance'], 2)); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
<?php render_admin_foot();
