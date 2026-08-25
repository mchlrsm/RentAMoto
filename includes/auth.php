<?php
// Authentication + authorization. Capability checks, never role equality (D-003 #10).

function login_user(array $user): void
{
    session_regenerate_id(true);

    $_SESSION['user_id']    = (int) $user['id'];
    $_SESSION['user_name']  = $user['name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role']  = $user['role'];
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
            'SELECT id, name, email, phone, role, status, email_verified_at, created_at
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

    if (in_array($user['status'], ['BANNED', 'SUSPENDED', 'DEACTIVATED'], true)) {
        logout_user();
        session_start();
        flash('error', 'Your account is ' . strtolower($user['status']) . '. Contact the administrator.');
        redirect('login.php');
    }

    return $user;
}

// --- capabilities (D-003 #10) -------------------------------------------------

function can_rent(?array $user = null): bool
{
    $user ??= current_user();

    return $user !== null && in_array($user['role'], ['RENTER', 'OWNER'], true);
}

function can_list(?array $user = null): bool
{
    $user ??= current_user();

    return $user !== null && $user['role'] === 'OWNER';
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
        http_response_code(403);
        exit('<h1>403 — Forbidden</h1><p>You do not have access to this page.</p>');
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

    http_response_code(403);
    exit('<h1>403 — Forbidden</h1><p>This record does not belong to you.</p>');
}

/** Where a role lands after login. */
function home_for_role(string $role): string
{
    return match ($role) {
        'ADMIN' => 'admin/dashboard.php',
        'OWNER' => 'owner/dashboard.php',
        default => 'renter/dashboard.php',
    };
}

// --- eligibility (D-003 #9) ---------------------------------------------------

function has_verification(int $userId, string $type): bool
{
    return (bool) fetch_value(
        'SELECT 1 FROM user_verifications WHERE user_id = ? AND verification_type = ? AND status = ?',
        [$userId, $type, 'VERIFIED'],
        false
    );
}

/** ACTIVE + verified IDENTITY + verified DRIVERS_LICENSE. */
function renter_is_eligible(array $user): bool
{
    return $user['status'] === 'ACTIVE'
        && can_rent($user)
        && has_verification((int) $user['id'], 'IDENTITY')
        && has_verification((int) $user['id'], 'DRIVERS_LICENSE');
}

/** ACTIVE + verified IDENTITY. */
function owner_is_eligible(array $user): bool
{
    return $user['status'] === 'ACTIVE'
        && can_list($user)
        && has_verification((int) $user['id'], 'IDENTITY');
}
