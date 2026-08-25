<?php
/**
 * Async endpoint behind the notification bell.
 *
 * GET  → { count, notifications[] }
 * POST → mark one (id) or all (all=1) as read. CSRF verified like any other POST.
 *
 * Every response is JSON so the browser can update in place instead of reloading —
 * that is what makes the interface event-driven rather than request/response.
 */
require_once __DIR__ . '/../includes/init.php';

$user = current_user();

if ($user === null) {
    json_response(['success' => false, 'message' => 'Not signed in.'], 401);
}

if (is_post()) {
    require_csrf();

    if (!empty($_POST['all'])) {
        $changed = mark_all_notifications_read((int) $user['id']);
    } else {
        $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);

        if ($id === false) {
            json_response(['success' => false, 'message' => 'A notification id is required.'], 422);
        }

        // mark_notification_read() pins the row to its owner in the WHERE clause,
        // so another user's id changes nothing (non-negotiable #4).
        $changed = mark_notification_read($id, (int) $user['id']) ? 1 : 0;
    }

    json_response([
        'success' => true,
        'changed' => $changed,
        'count'   => unread_notification_count((int) $user['id']),
    ]);
}

$notifications = array_map(static fn (array $row) => [
    'id'      => (int) $row['id'],
    'title'   => $row['title'],
    'body'    => $row['body'],
    'link'    => $row['link'] ? url($row['link']) : null,
    'unread'  => $row['read_at'] === null,
    'when'    => format_datetime($row['created_at']),
], recent_notifications((int) $user['id']));

json_response([
    'success'       => true,
    'count'         => unread_notification_count((int) $user['id']),
    'notifications' => $notifications,
]);
