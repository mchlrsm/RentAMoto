<?php
// Authentication and the single admin permission used by the demo.

function login_user(array $user): void
{
    session_regenerate_id(true);

    $_SESSION['user_id']    = (int) $user['id'];
    $_SESSION['user_name']  = $user['name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role']  = $user['role'];
    $_SESSION['view']       = 'renter'; // owners switch to 'owner' via account.php
}

function logout_user(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }

    session_destroy();
}

function is_logged_in(): bool
{
    return isset($_SESSION['user_id']);
}

/** The logged-in user row, re-read once per request so role/status changes take effect. */
function current_user(): ?array
{
    static $user = null;

    if (!is_logged_in()) {
        return null;
    }

    if ($user === null) {
        $user = fetch_one(
            'SELECT id, name, email, phone, role, status, created_at
             FROM users WHERE id = ?',
            [$_SESSION['user_id']]
        );

        // Account deleted mid-session.
        if ($user === null) {
            logout_user();
        }
    }

    return $user;
}

function current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

function require_login(): array
{
    $user = current_user();

    if ($user === null) {
        flash('error', 'Please log in to continue.');
        redirect('login.php');
    }

    if ($user['status'] !== 'ACTIVE') {
        logout_user();
        session_start();
        flash('error', 'Your account is ' . strtolower($user['status']) . '. Contact the administrator.');
        redirect('login.php');
    }

    return $user;
}

function is_admin(?array $user = null): bool
{
    $user ??= current_user();

    return $user !== null && $user['role'] === 'ADMIN';
}

/** Gate a page on one or more roles. Admins are not implicitly granted other roles. */
function require_role(string ...$roles): array
{
    $user = require_login();

    if (!in_array($user['role'], $roles, true)) {
        forbidden('You do not have access to this page.');
    }

    return $user;
}

/**
 * Object-level authorization — non-negotiable #4.
 * Call with the row's owning user id(s); admins pass.
 */
function require_owns(int ...$ownerIds): void
{
    $user = require_login();

    if (is_admin($user) || in_array((int) $user['id'], array_map('intval', $ownerIds), true)) {
        return;
    }

    forbidden('This record does not belong to you.');
}

/** A friendly 403 page (still a real 403 status) instead of two bare lines of text. */
function forbidden(string $message): never
{
    http_response_code(403);
    $home = e(url('index.php'));
    $css = e(asset('assets/style.css'));
    $icon = e(asset('assets/favicon.svg'));
    $message = e($message);
    exit(<<<HTML
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>No access — RentAMoto</title>
    <link rel="icon" type="image/svg+xml" href="{$icon}">
    <link rel="stylesheet" href="{$css}">
</head>
<body>
    <main class="login-page">
        <section class="login-card">
            <a class="card-brand" href="{$home}">RentAMoto</a>
            <div class="brand">
                <h1>403 — No access</h1>
                <p>{$message}</p>
            </div>
            <a class="button" href="{$home}">Back to the marketplace</a>
        </section>
    </main>
</body>
</html>
HTML);
}

function home_for_role(string $role): string
{
    return match ($role) {
        'ADMIN' => 'admin/motorcycles.php',
        default => 'index.php', // owners land in renter view and can switch
    };
}

