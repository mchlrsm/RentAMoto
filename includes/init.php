<?php
// Single entry point: every page starts with `require_once .../includes/init.php`.
// Boots the session, timezone, and error handling, then loads the shared helpers.

require_once __DIR__ . '/config.php';

date_default_timezone_set(APP_TIMEZONE);

if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '0');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

// ---------------------------------------------------------------- tiny helpers

/** Escape for HTML output — non-negotiable #3. Used on every echoed value. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function is_ajax(): bool
{
    return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function url(string $path = ''): string
{
    return APP_BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)));
    exit;
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    exit;
}

/**
 * Asset URL with a cache-busting version stamp, so an edited stylesheet or script
 * is never served stale from the browser cache.
 */
function asset(string $path): string
{
    $file = __DIR__ . '/../' . ltrim($path, '/');

    return url($path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}

function old(string $field, string $default = ''): string
{
    return e($_POST[$field] ?? $default);
}

/** One-shot messages across a redirect. */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);

    return $flashes;
}

function format_datetime(?string $value, string $format = 'M j, Y g:i A'): string
{
    return $value ? date($format, strtotime($value)) : '—';
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validate.php';
require_once __DIR__ . '/money.php';
require_once __DIR__ . '/upload.php';
require_once __DIR__ . '/nav.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/notify.php';
require_once __DIR__ . '/events.php';   // must load last — it subscribes using the two above
