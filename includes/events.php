<?php
/**
 * Server-side notification center — the PHP half of the event model.
 *
 * Business code publishes a domain event and never touches notifications, audit
 * rows, or emails directly:
 *
 *     emit('booking.approved', ['booking' => $booking, 'actor_id' => $user['id']]);
 *
 * Subscribers registered below react to it. Adding a reaction means adding a
 * subscriber, not editing the booking code — the same loose coupling the browser
 * side gets from RAM.subscribe().
 */

/** Register a subscriber. Wildcard `*` receives every event. */
function on_event(string $eventName, callable $subscriber): void
{
    global $EVENT_SUBSCRIBERS;

    $EVENT_SUBSCRIBERS[$eventName][] = $subscriber;
}

/** Publish a domain event to every subscriber. Never lets a subscriber break the request. */
function emit(string $eventName, array $payload = []): void
{
    global $EVENT_SUBSCRIBERS;

    $payload['event'] = $eventName;
    $payload['at']  ??= date('Y-m-d H:i:s');

    foreach (array_merge($EVENT_SUBSCRIBERS[$eventName] ?? [], $EVENT_SUBSCRIBERS['*'] ?? []) as $subscriber) {
        try {
            $subscriber($payload, $eventName);
        } catch (Throwable $e) {
            error_log("event subscriber for \"$eventName\" failed: " . $e->getMessage());
        }
    }
}

$EVENT_SUBSCRIBERS = [];

// ---------------------------------------------------------------- default subscribers

// Every domain event leaves an audit trail (Blueprint module 19).
on_event('*', static function (array $payload, string $eventName): void {
    write_audit(
        $eventName,
        $payload['target_type'] ?? null,
        isset($payload['target_id']) ? (int) $payload['target_id'] : null,
        $payload['description'] ?? null,
        isset($payload['actor_id']) ? (int) $payload['actor_id'] : null
    );
});

// Events carrying a `notify` block become in-app notifications (Blueprint module 16).
on_event('*', static function (array $payload): void {
    if (empty($payload['notify'])) {
        return;
    }

    foreach ($payload['notify'] as $notification) {
        notify(
            (int) $notification['user_id'],
            $payload['event'],
            $notification['title'],
            $notification['body'] ?? null,
            $notification['link'] ?? null
        );
    }
});
