<?php
// Server-side publish/subscribe. Code that *does* something publishes an event; separate subscribers
// react to it. save_rental() never touches wallets or availability itself — it publishes
// `rental:confirmed` and the subscribers registered in simple_app.php do the rest, inside the
// caller's database transaction, so one failing subscriber rolls the whole thing back.

/** @return array<string, list<callable>> */
function &event_handlers(): array
{
    static $handlers = [];

    return $handlers;
}

function subscribe(string $event, callable $handler): void
{
    $handlers = &event_handlers();
    $handlers[$event][] = $handler;
}

/**
 * Publish an event. Subscribers of that event run in registration order, then any `*` subscribers
 * (the audit log). The first exception stops the chain.
 */
function publish(string $event, array $payload = []): void
{
    $handlers = event_handlers();

    foreach (array_merge($handlers[$event] ?? [], $handlers['*'] ?? []) as $handler) {
        $handler($payload, $event);
    }
}
