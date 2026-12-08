<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/simple_app.php';

$user = require_role('ADMIN');
ensure_simple_tables();

$types = [
    'TOPUP'           => 'Top-ups',
    'BOOKING_PAYMENT' => 'Booking payments',
    'BOOKING_EARNING' => 'Owner earnings',
    'REFUND'          => 'Refunds',
];
$filter = isset($types[$_GET['type'] ?? '']) ? $_GET['type'] : '';

$ledger = fetch_all(
    'SELECT t.id, t.type, t.amount, t.note, t.created_at, t.rental_id, u.name AS person, u.role,
            m.brand, m.model
     FROM wallet_transactions t
     JOIN users u ON u.id = t.user_id
     LEFT JOIN rentals r ON r.id = t.rental_id
     LEFT JOIN motorcycles m ON m.id = r.motorcycle_id'
    . ($filter !== '' ? ' WHERE t.type = ?' : '') . '
     ORDER BY t.id DESC LIMIT 300',
    $filter !== '' ? [$filter] : []
);

$sum = fn (string $where): float => (float) fetch_value("SELECT COALESCE(SUM(amount), 0) FROM wallet_transactions WHERE $where", [], 0);
$toppedUp = $sum("type = 'TOPUP'");
$paid = -$sum("type = 'BOOKING_PAYMENT'");
$refunded = $sum("type = 'REFUND' AND amount > 0");
$balances = (float) fetch_value('SELECT COALESCE(SUM(wallet_balance), 0) FROM users', [], 0);
$ledgerTotal = $sum('1 = 1');
$balanced = abs($balances - $ledgerTotal) < 0.005;
$entries = (int) fetch_value('SELECT COUNT(*) FROM wallet_transactions', [], 0);

$counts = array_column(fetch_all('SELECT type, COUNT(*) AS n FROM wallet_transactions GROUP BY type'), 'n', 'type');
$options = ['' => 'All (' . $entries . ')'];
foreach ($types as $key => $label) {
    $options[$key] = $label . ' (' . (int) ($counts[$key] ?? 0) . ')';
}

render_admin_head($user, 'Transactions', 'transactions', 'Transactions', 'Every wallet movement on the platform. This is a read-only ledger: nothing here can be added or edited.');
?>
        <section class="stat-grid" aria-label="Money summary">
            <div class="stat">
                <span class="stat-icon"><?php echo dash_icon('wallet'); ?></span>
                <p class="stat-label">Topped up</p>
                <p class="stat-value">₱<?php echo e(number_format($toppedUp, 0)); ?></p>
                <p class="stat-sub">Demo funds added by users</p>
            </div>
            <div class="stat">
                <span class="stat-icon"><?php echo dash_icon('peso'); ?></span>
                <p class="stat-label">Paid for bookings</p>
                <p class="stat-value">₱<?php echo e(number_format($paid, 0)); ?></p>
                <p class="stat-sub">Renters → owners</p>
            </div>
            <div class="stat">
                <span class="stat-icon"><?php echo dash_icon('trend'); ?></span>
                <p class="stat-label">Refunded</p>
                <p class="stat-value">₱<?php echo e(number_format($refunded, 0)); ?></p>
                <p class="stat-sub">From cancelled bookings</p>
            </div>
            <div class="stat <?php echo $balanced ? '' : 'is-alert'; ?>">
                <span class="stat-icon"><?php echo dash_icon('key'); ?></span>
                <p class="stat-label">Ledger check</p>
                <p class="stat-value"><?php echo $balanced ? 'Balanced' : 'Mismatch'; ?></p>
                <p class="stat-sub">Balances ₱<?php echo e(number_format($balances, 2)); ?> · ledger ₱<?php echo e(number_format($ledgerTotal, 2)); ?></p>
            </div>
        </section>

        <div class="panel">
            <div class="panel-head">
                <h2>Ledger</h2>
                <span class="section-count"><?php echo (int) count($ledger); ?> shown</span>
            </div>

            <?php render_admin_filter('type', $options, $filter); ?>

            <?php if (!$ledger): ?>
                <p class="empty">No transactions yet.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>When</th>
                                <th>Person</th>
                                <th>Type</th>
                                <th>Rental</th>
                                <th>Note</th>
                                <th class="num">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ledger as $t): $amount = (float) $t['amount']; ?>
                                <tr>
                                    <td class="nowrap"><?php echo e(format_datetime($t['created_at'], 'M j, g:i A')); ?></td>
                                    <td><strong><?php echo e($t['person']); ?></strong><small class="muted"> <?php echo e(ucfirst(strtolower($t['role']))); ?></small></td>
                                    <td><span class="status-chip status-<?php echo $amount < 0 ? 'cancelled' : 'confirmed'; ?>"><?php echo e($types[$t['type']] ?? $t['type']); ?></span></td>
                                    <td>
                                        <?php if ($t['rental_id']): ?>
                                            <a href="../rental_result.php?id=<?php echo (int) $t['rental_id']; ?>">#<?php echo (int) $t['rental_id']; ?> <?php echo e(trim(($t['brand'] ?? '') . ' ' . ($t['model'] ?? ''))); ?></a>
                                        <?php else: ?>
                                            <small class="muted">—</small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo e($t['note']); ?></td>
                                    <td class="num money <?php echo $amount < 0 ? 'is-out' : 'is-in'; ?>"><?php echo $amount < 0 ? '−' : '+'; ?>₱<?php echo e(number_format(abs($amount), 2)); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
<?php render_admin_foot();
