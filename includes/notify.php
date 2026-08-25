<?php
// Writes notification rows. Called by event subscribers, not by page code directly.

function notify(int $userId, string $type, string $title, ?string $body = null, ?string $link = null): int
{
    return insert_returning_id(
        'INSERT INTO notifications (user_id, type, title, body, link) VALUES (?, ?, ?, ?, ?)',
        [$userId, $type, $title, $body, $link]
    );
}

function unread_notification_count(int $userId): int
{
    return (int) fetch_value(
        'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL',
        [$userId],
        0
    );
}

function recent_notifications(int $userId, int $limit = 10): array
{
    return fetch_all(
        'SELECT id, type, title, body, link, read_at, created_at
         FROM notifications WHERE user_id = ?
         ORDER BY created_at DESC LIMIT ' . (int) $limit,
        [$userId]
    );
}

function mark_notification_read(int $notificationId, int $userId): bool
{
    // Object-level authorization: the WHERE clause pins the row to its owner.
    return query(
        'UPDATE notifications SET read_at = NOW() WHERE id = ? AND user_id = ? AND read_at IS NULL',
        [$notificationId, $userId]
    )->rowCount() > 0;
}

function mark_all_notifications_read(int $userId): int
{
    return query(
        'UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL',
        [$userId]
    )->rowCount();
}
