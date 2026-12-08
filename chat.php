<?php
// Renter <-> Owner messenger. One thread per (motorcycle, renter); the page and its JSON endpoints live here.
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/simple_app.php';

$user = require_login();
if (is_admin($user)) {
    redirect('admin/rentals.php'); // admins can read a rental but do not join renter/owner conversations
}
ensure_simple_tables();

$userId = (int) $user['id'];
$bikeId = (int) ($_GET['b'] ?? $_POST['b'] ?? 0);
$bike = $partner = null;
$renterId = 0;

if ($bikeId) {
    $bike = fetch_one(
        'SELECT m.id, m.owner_id, m.brand, m.model, owner.name AS owner_name
         FROM motorcycles m JOIN users owner ON owner.id = m.owner_id WHERE m.id = ?',
        [$bikeId]
    );

    if ($bike) {
        $isOwner = (int) $bike['owner_id'] === $userId;
        $renterId = $isOwner ? (int) ($_GET['r'] ?? $_POST['r'] ?? 0) : $userId;
        $renter = $renterId && $renterId !== (int) $bike['owner_id']
            ? fetch_one('SELECT id, name FROM users WHERE id = ?', [$renterId])
            : null;
        // An owner talks to renters who wrote to them or booked this motorcycle - not to arbitrary users.
        if ($isOwner && $renter
            && !fetch_value('SELECT 1 FROM messages WHERE motorcycle_id = ? AND renter_id = ? LIMIT 1', [$bikeId, $renterId], false)
            && !fetch_value('SELECT 1 FROM rentals WHERE motorcycle_id = ? AND renter_id = ? LIMIT 1', [$bikeId, $renterId], false)) {
            $renter = null;
        }
        $partner = $isOwner ? ($renter['name'] ?? null) : $bike['owner_name'];
    }

    // Only the two people in the thread may read or write it.
    if (!$bike || !$partner) {
        if (is_ajax()) {
            json_response(['success' => false, 'message' => 'Conversation not found.'], 404);
        }
        flash('error', 'That conversation is not available.');
        redirect('chat.php');
    }

    if (is_post()) {
        require_csrf();
        $body = trim($_POST['body'] ?? '');

        if ($body === '' || mb_strlen($body) > 1000) {
            json_response(['success' => false, 'message' => 'Write a message up to 1,000 characters.'], 422);
        }

        $id = insert_returning_id(
            'INSERT INTO messages (motorcycle_id, renter_id, owner_id, sender_id, body) VALUES (?, ?, ?, ?, ?)',
            [$bikeId, $renterId, $bike['owner_id'], $userId, $body]
        );
        json_response(['success' => true, 'message' => format_message(fetch_one('SELECT * FROM messages WHERE id = ?', [$id]))]);
    }

    $after = (int) ($_GET['after'] ?? 0);
    $messages = load_thread_messages($bikeId, $renterId, $after);

    if (isset($_GET['poll'])) {
        json_response(['success' => true, 'messages' => $messages]);
    }
} else {
    $threads = fetch_all(
        'SELECT t.motorcycle_id, t.renter_id, b.brand, b.model, b.owner_id,
                ru.name AS renter_name, ou.name AS owner_name, msg.body, msg.created_at
         FROM (SELECT motorcycle_id, renter_id, MAX(id) AS last_id FROM messages
               WHERE renter_id = ? OR owner_id = ? GROUP BY motorcycle_id, renter_id) t
         JOIN messages msg ON msg.id = t.last_id
         JOIN motorcycles b ON b.id = t.motorcycle_id
         JOIN users ru ON ru.id = t.renter_id
         JOIN users ou ON ou.id = b.owner_id
         ORDER BY t.last_id DESC',
        [$userId, $userId]
    );
}

$flashes = take_flashes();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages — RentAMoto</title>
    <link rel="icon" type="image/svg+xml" href="<?php echo e(asset('assets/favicon.svg')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/style.css')); ?>">
</head>
<body class="public-body">
    <?php render_topbar($user); ?>

    <main class="public-main">
        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?php echo e($flash['type'] === 'error' ? 'error' : 'success'); ?>"><?php echo e($flash['message']); ?></div>
        <?php endforeach; ?>

        <?php if ($bike): ?>
            <div class="section-head">
                <h1><?php echo e($partner); ?></h1>
                <span class="section-count"><?php echo e($bike['brand'] . ' ' . $bike['model']); ?> · <a href="chat.php">All messages</a></span>
            </div>

            <?php render_chat_box($userId, $bikeId, $renterId, $messages); ?>
        <?php else: ?>
            <div class="section-head"><h1>Messages</h1></div>

            <?php if (!$threads): ?>
                <p class="empty">No conversations yet. Open a motorcycle and choose “Message owner” to start one.</p>
            <?php else: ?>
                <div class="panel">
                <ul class="booking-list">
                    <?php foreach ($threads as $t): ?>
                        <?php $mine = (int) $t['owner_id'] === $userId; ?>
                        <li>
                            <a href="chat.php?b=<?php echo e((string) $t['motorcycle_id']); ?>&r=<?php echo e((string) $t['renter_id']); ?>" class="thread-link">
                                <span>
                                    <?php echo e($mine ? $t['renter_name'] : $t['owner_name']); ?> · <?php echo e($t['brand'] . ' ' . $t['model']); ?>
                                    <small><?php echo e($t['body']); ?></small>
                                </span>
                            </a>
                            <small><?php echo e(format_datetime($t['created_at'], 'M j, g:i A')); ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <?php if ($bike): ?>
        <script src="<?php echo e(asset('assets/events.js')); ?>" defer></script>
        <script src="<?php echo e(asset('assets/chat.js')); ?>" defer></script>
    <?php endif; ?>
</body>
</html>
