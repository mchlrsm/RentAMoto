<?php
// Writes audit_logs rows (Blueprint module 19). Driven by the event subscribers in events.php.

function write_audit(
    string $action,
    ?string $targetType = null,
    ?int $targetId = null,
    ?string $description = null,
    ?int $userId = null
): void {
    query(
        'INSERT INTO audit_logs (user_id, action, target_type, target_id, description, ip_address, user_agent)
         VALUES (?, ?, ?, ?, ?, ?, ?)',
        [
            $userId ?? current_user_id(),
            strtoupper($action),
            $targetType,
            $targetId,
            $description,
            $_SERVER['REMOTE_ADDR'] ?? null,
            substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
        ]
    );
}

/** Admin-initiated actions are recorded separately for the admin activity report. */
function write_admin_action(int $adminId, string $action, string $targetType, ?int $targetId, ?string $reason = null): void
{
    query(
        'INSERT INTO admin_actions (admin_id, action, target_type, target_id, reason) VALUES (?, ?, ?, ?, ?)',
        [$adminId, strtoupper($action), $targetType, $targetId, $reason]
    );
}
