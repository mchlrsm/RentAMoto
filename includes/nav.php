<?php
/**
 * Sidebar navigation, defined once per role.
 *
 * A link whose page does not exist yet renders as "Soon" instead of a dead link —
 * milestones light their own entries up as they land. Nothing in this app should
 * ever hand a user a 404.
 */
function nav_for(array $user, array $counts = []): array
{
    $items = match ($user['role']) {
        'ADMIN' => [
            'overview'      => ['label' => 'Overview',      'href' => 'admin/dashboard.php'],
            'users'         => ['label' => 'Users',         'href' => 'admin/users.php'],
            'verifications' => ['label' => 'Verifications', 'href' => 'admin/verifications.php',
                                'badge' => $counts['verifications'] ?? 0],
            'motorcycles'   => ['label' => 'Motorcycles',   'href' => 'admin/motorcycles.php',
                                'badge' => $counts['listings'] ?? 0],
            'bookings'      => ['label' => 'Bookings',      'href' => 'admin/bookings.php'],
            'payments'      => ['label' => 'Payments',      'href' => 'admin/payments.php'],
            'disputes'      => ['label' => 'Disputes',      'href' => 'admin/disputes.php',
                                'badge' => $counts['disputes'] ?? 0],
            'audit'         => ['label' => 'Audit log',     'href' => 'admin/audit.php'],
        ],
        'OWNER' => [
            'overview'     => ['label' => 'Overview',         'href' => 'owner/dashboard.php'],
            'motorcycles'  => ['label' => 'My motorcycles',   'href' => 'owner/motorcycles.php'],
            'requests'     => ['label' => 'Booking requests', 'href' => 'owner/requests.php',
                               'badge' => $counts['requests'] ?? 0],
            'rentals'      => ['label' => 'Rentals',          'href' => 'owner/rentals.php'],
            'earnings'     => ['label' => 'Earnings',         'href' => 'owner/earnings.php'],
            'browse'       => ['label' => 'Browse',           'href' => 'renter/browse.php'],
            'verification' => ['label' => 'Verification',     'href' => 'renter/verification.php'],
            'profile'      => ['label' => 'Profile',          'href' => 'renter/profile.php'],
        ],
        default => [
            'overview'     => ['label' => 'Overview',     'href' => 'renter/dashboard.php'],
            'browse'       => ['label' => 'Browse',       'href' => 'renter/browse.php'],
            'bookings'     => ['label' => 'My bookings',  'href' => 'renter/bookings.php'],
            'verification' => ['label' => 'Verification', 'href' => 'renter/verification.php'],
            'profile'      => ['label' => 'Profile',      'href' => 'renter/profile.php'],
        ],
    };

    foreach ($items as $key => $item) {
        $items[$key]['ready'] = is_file(__DIR__ . '/../' . $item['href']);
    }

    return $items;
}

/** True when a page has actually been built. */
function page_ready(string $path): bool
{
    return is_file(__DIR__ . '/../' . strtok($path, '?'));
}

/**
 * A call-to-action that degrades honestly: a real link when the page exists,
 * a disabled "Soon" chip when it does not. Never a 404.
 */
function action_link(string $path, string $label, bool $primary = false): string
{
    $class = $primary ? 'button' : 'button secondary';

    if (page_ready($path)) {
        return '<a class="' . $class . '" href="' . e(url($path)) . '">' . e($label) . '</a>';
    }

    return '<span class="' . $class . ' is-soon-btn" aria-disabled="true">'
         . e($label) . ' <span class="soon-tag">Soon</span></span>';
}
