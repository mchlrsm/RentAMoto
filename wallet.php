<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/simple_app.php';

$user = require_login();
if (is_admin($user)) {
    flash('error', 'Admins oversee transactions and do not hold a wallet.');
    redirect('admin/transactions.php');
}
ensure_simple_tables();

if (is_post()) {
    require_csrf();

    try {
        top_up_wallet((int) $user['id'], (float) ($_POST['amount'] ?? 0));
        flash('success', 'Wallet topped up. This is a demo balance — no real money moved.');
    } catch (InvalidArgumentException $e) {
        flash('error', $e->getMessage());
    }

    redirect('wallet.php');
}

$balance = wallet_balance((int) $user['id']);
$transactions = fetch_all(
    'SELECT type, amount, note, created_at FROM wallet_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 20',
    [$user['id']]
);
$flashes = take_flashes();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Balance Wallet — RentAMoto</title>
    <link rel="icon" type="image/svg+xml" href="<?php echo e(asset('assets/favicon.svg')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/style.css')); ?>">
</head>
<body class="public-body">
    <?php render_topbar($user); ?>

    <main class="public-main">
        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?php echo e($flash['type'] === 'error' ? 'error' : 'success'); ?>"><?php echo e($flash['message']); ?></div>
        <?php endforeach; ?>

        <div class="section-head"><h1>Balance Wallet</h1></div>

        <div class="split-grid">
            <div class="stack">
                <div class="panel wallet-card">
                    <p class="muted">Available balance</p>
                    <p class="wallet-amount">₱<?php echo e(number_format($balance, 2)); ?></p>
                    <p class="muted small">Used to pay for bookings. Owners earn into the same wallet.</p>
                </div>

                <div class="panel">
                    <h2>Recent activity</h2>
                    <?php if (!$transactions): ?>
                        <p class="empty">No activity yet — top up to make your first booking.</p>
                    <?php else: ?>
                        <ul class="booking-list">
                            <?php foreach ($transactions as $tx): ?>
                                <li>
                                    <span>
                                        <?php echo e($tx['note']); ?>
                                        <small><?php echo e(format_datetime($tx['created_at'])); ?></small>
                                    </span>
                                    <strong class="<?php echo (float) $tx['amount'] < 0 ? 'amount-out' : 'amount-in'; ?>">
                                        <?php echo (float) $tx['amount'] < 0 ? '−' : '+'; ?>₱<?php echo e(number_format(abs((float) $tx['amount']), 2)); ?>
                                    </strong>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>

            <aside class="panel">
                <h2>Top up</h2>
                <p class="muted">Add demo funds to your wallet.</p>
                <form method="POST" data-event="wallet:topup-requested">
                    <?php echo csrf_field(); ?>
                    <div class="field-group">
                        <label for="amount">Amount (₱)</label>
                        <input id="amount" name="amount" type="number" min="100" max="50000" step="50" value="2000" required>
                    </div>
                    <div class="chip-row">
                        <?php foreach ([500, 1000, 2000, 5000] as $preset): ?>
                            <button type="button" class="area-chip" data-amount="<?php echo $preset; ?>">₱<?php echo number_format($preset); ?></button>
                        <?php endforeach; ?>
                    </div>
                    <button type="submit" class="button">Top up wallet</button>
                </form>
            </aside>
        </div>
    </main>

    <script src="<?php echo e(asset('assets/events.js')); ?>" defer></script>
</body>
</html>
