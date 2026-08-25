<?php
// CSRF — non-negotiable #1. Every POST calls require_csrf() (or verify_csrf()).

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/** Hidden input for forms. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token = null): bool
{
    $token ??= $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';

    return $expected !== '' && is_string($token) && hash_equals($expected, $token);
}

/** Verify or stop. Answers JSON for AJAX, a 403 page otherwise. */
function require_csrf(): void
{
    if (verify_csrf()) {
        return;
    }

    // 403, not Laravel's 419 — Apache rewrites unknown status codes to 500.
    http_response_code(403);

    if (is_ajax()) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Your session expired. Please reload the page and try again.']);
        exit;
    }

    exit('<h1>403 — Invalid or missing CSRF token</h1><p>Reload the page and try again.</p>');
}
