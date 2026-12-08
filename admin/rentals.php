<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/simple_app.php';

$user = require_role('ADMIN');
ensure_simple_tables();

$statuses = ['CONFIRMED' => 'Confirmed', 'COMPLETED' => 'Completed', 'CANCELLED' => 'Cancelled'];
$filter = isset($statuses[$_GET['status'] ?? '']) ? $_GET['status'] : '';

$rentals = fetch_all(
    'SELECT r.id, r.rental_date, r.return_date, r.total_price, r.status, r.renter_returned_at, r.owner_received_at,
            m.brand, m.model, m.image_path, renter.name AS renter_name, owner.name AS owner_name
     FROM rentals r
     JOIN motorcycles m ON m.id = r.motorcycle_id
     JOIN users renter ON renter.id = r.renter_id
     JOIN users owner ON owner.id = r.owner_id'
    . ($filter !== '' ? ' WHERE r.status = ?' : '') . '
     ORDER BY r.id DESC LIMIT 300',
    $filter !== '' ? [$filter] : []
);

$counts = array_column(fetch_all('SELECT status, COUNT(*) AS n FROM rentals GROUP BY status'), 'n', 'status');
$total = array_sum(array_map('intval', $counts));
$today = date('Y-m-d');

/** Where a confirmed rental stands today. */
$phase = function (array $r) use ($today): array {
    if ($r['status'] !== 'CONFIRMED') {
        return [ucfirst(strtolower($r['status'])), strtolower($r['status'])];
    }
    if ($r['return_date'] <= $today) {
        return ['Awaiting return', 'booked'];
    }

    return $r['rental_date'] <= $today ? ['Out now', 'booked'] : ['Booked ahead', 'reserved'];
};

$options = ['' => 'All (' . $total . ')'];
foreach ($statuses as $key => $label) {
    $options[$key] = $label . ' (' . (int) ($counts[$key] ?? 0) . ')';
}

render_admin_head($user, 'Rentals', 'rentals', 'Rentals', 'Every booking between a renter and an owner, and how far each return has got.');
?>
        <div class="panel">
            <div class="panel-head">
                <h2>All rentals</h2>
                <span class="section-count"><?php echo (int) count($rentals); ?> shown</span>
            </div>

            <?php render_admin_filter('status', $options, $filter); ?>

            <?php if (!$rentals): ?>
                <p class="empty">No rentals here yet.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Motorcycle</th>
                                <th>Renter</th>
                                <th>Owner</th>
                                <th>Dates</th>
                                <th class="num">Total</th>
                                <th>Status</th>
                                <th>Return</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rentals as $r): [$label, $class] = $phase($r); ?>
                                <tr>
                                    <td><a href="../rental_result.php?id=<?php echo (int) $r['id']; ?>"><?php echo (int) $r['id']; ?></a></td>
                                    <td>
                                        <div class="cell-bike">
                                            <?php if ($r['image_path']): ?>
                                                <img class="thumb" src="<?php echo e(url($r['image_path'])); ?>" alt="">
                                            <?php else: ?>
                                                <span class="thumb thumb-empty" aria-hidden="true"></span>
                                            <?php endif; ?>
                                            <span><strong><?php echo e($r['brand'] . ' ' . $r['model']); ?></strong></span>
                                        </div>
                                    </td>
                                    <td><?php echo e($r['renter_name']); ?></td>
                                    <td><?php echo e($r['owner_name']); ?></td>
                                    <td class="nowrap"><?php echo e(date('M j', strtotime($r['rental_date']))); ?> → <?php echo e(date('M j, Y', strtotime($r['return_date']))); ?></td>
                                    <td class="num">₱<?php echo e(number_format((float) $r['total_price'], 2)); ?></td>
                                    <td><span class="status-chip status-<?php echo e($class); ?>"><?php echo e($label); ?></span></td>
                                    <td class="nowrap">
                                        <?php if ($r['status'] === 'CANCELLED'): ?>
                                            <small class="muted">—</small>
                                        <?php else: ?>
                                            <span class="tick<?php echo $r['renter_returned_at'] ? ' is-done' : ''; ?>">Renter</span>
                                            <span class="tick<?php echo $r['owner_received_at'] ? ' is-done' : ''; ?>">Owner</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
<?php render_admin_foot();
