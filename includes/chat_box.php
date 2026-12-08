<?php
// Shared pieces of the renter <-> owner messenger: used by chat.php (full page) and rental_result.php (inside a rental).

/** A message row as the browser receives it. */
function format_message(array $m): array
{
    return [
        'id' => (int) $m['id'],
        'sender_id' => (int) $m['sender_id'],
        'body' => $m['body'],
        'time' => date('M j, g:i A', strtotime($m['created_at'])),
    ];
}

/** Messages of one (motorcycle, renter) thread after a given id, oldest first. */
function load_thread_messages(int $motorcycleId, int $renterId, int $after = 0): array
{
    return array_map('format_message', fetch_all(
        'SELECT id, sender_id, body, created_at FROM messages
         WHERE motorcycle_id = ? AND renter_id = ? AND id > ? ORDER BY id LIMIT 200',
        [$motorcycleId, $renterId, $after]
    ));
}

/** Prints the live chat for one thread. chat.js (with events.js before it) brings it to life. */
function render_chat_box(int $userId, int $motorcycleId, int $renterId, array $messages, string $root = ''): void
{
    $lastId = $messages ? (int) end($messages)['id'] : 0;
    ?>
    <section class="chat" data-chat data-me="<?php echo e((string) $userId); ?>"
             data-last-id="<?php echo e((string) $lastId); ?>"
             data-endpoint="<?php echo e($root); ?>chat.php?b=<?php echo e((string) $motorcycleId); ?>&r=<?php echo e((string) $renterId); ?>">
        <ul class="chat-log" data-chat-log>
            <?php foreach ($messages as $m): ?>
                <li class="msg<?php echo $m['sender_id'] === $userId ? ' mine' : ''; ?>" data-id="<?php echo e((string) $m['id']); ?>">
                    <p><?php echo e($m['body']); ?></p>
                    <small><?php echo e($m['time']); ?></small>
                </li>
            <?php endforeach; ?>
        </ul>

        <form class="chat-form" data-chat-form method="POST">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="b" value="<?php echo e((string) $motorcycleId); ?>">
            <input type="hidden" name="r" value="<?php echo e((string) $renterId); ?>">
            <input name="body" type="text" maxlength="1000" placeholder="Write a message…" autocomplete="off" required>
            <button type="submit" class="button">Send</button>
        </form>
        <p class="field-error" data-chat-error></p>
    </section>
    <?php
}
