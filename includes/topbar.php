<?php
// Shared header for the signed-in app: wallet, messages, and the Renter/Owner view switch.

/** $root is the relative path back to the site root: '' for top-level pages, '../' for owner/ and admin/. */
function render_topbar(?array $user, string $root = ''): void
{
    $view = $_SESSION['view'] ?? 'renter';
    $hosting = $user && ($user['role'] ?? '') === 'OWNER' && $view === 'owner';
    $page = str_replace('\\', '/', ltrim((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/'));
    $is = static fn (string $suffix): bool => str_ends_with($page, $suffix);
    $link = static fn (string $path, string $label, bool $active, string $extra = ''): string =>
        '<a class="public-link' . ($active ? ' is-current' : '') . '" href="' . e($root . $path) . '"'
        . ($active ? ' aria-current="page"' : '') . '>' . e($label) . $extra . '</a>';
    ?>
    <header class="public-bar<?php echo $hosting ? ' is-hosting' : ''; ?>">
        <a class="public-brand" href="<?php echo e($root . ($hosting ? 'owner/dashboard.php' : (is_admin($user) ? 'admin/motorcycles.php' : 'index.php'))); ?>">RentAMoto</a>
        <nav class="public-nav">
            <?php if ($user): ?>
                <?php if ($hosting): ?>
                    <?php echo $link('owner/dashboard.php', 'Dashboard', $is('owner/dashboard.php')); ?>
                    <?php echo $link('index.php', 'Marketplace', $is('/index.php') || $page === 'index.php'); ?>
                <?php elseif (!is_admin($user)): ?>
                    <?php echo $link('index.php', 'Browse', $is('/index.php') || $page === 'index.php'); ?>
                <?php endif; ?>
                <?php if (!is_admin($user)): ?>
                    <?php echo $link('my_rentals.php', $hosting ? 'My trips' : 'My rentals', $is('my_rentals.php')); ?>
                <?php endif; ?>
                <?php if (!is_admin($user)): ?>
                    <?php echo $link('chat.php', 'Messages', $is('chat.php')); ?>
                    <a class="public-link<?php echo $is('wallet.php') ? ' is-current' : ''; ?>" href="<?php echo e($root); ?>wallet.php">
                        Wallet <span class="wallet-chip" data-wallet-balance>₱<?php echo e(number_format(wallet_balance((int) $user['id']), 2)); ?></span>
                    </a>
                <?php endif; ?>

                <?php if (is_admin($user)): ?>
                    <?php echo $link('admin/motorcycles.php', 'Admin console', str_contains($page, 'admin/')); ?>
                <?php elseif ($user['role'] !== 'OWNER'): ?>
                    <form method="POST" action="<?php echo e($root); ?>account.php" class="switch-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="become_owner">
                        <button type="submit" class="button secondary compact">Become an owner</button>
                    </form>
                <?php else: ?>
                    <form method="POST" action="<?php echo e($root); ?>account.php" class="switch-form mode-switch" aria-label="Switch between renting and hosting">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="switch_view">
                        <button type="submit" name="view" value="renter" class="<?php echo !$hosting ? 'is-on' : ''; ?>"<?php echo !$hosting ? ' aria-pressed="true"' : ''; ?>>Renting</button>
                        <button type="submit" name="view" value="owner" class="<?php echo $hosting ? 'is-on' : ''; ?>"<?php echo $hosting ? ' aria-pressed="true"' : ''; ?>>Hosting</button>
                    </form>
                <?php endif; ?>

                <span class="public-user" title="<?php echo e($user['name']); ?>"><?php echo e($user['name']); ?></span>
                <a class="button secondary compact" href="<?php echo e($root); ?>logout.php">Log out</a>
            <?php else: ?>
                <a class="public-link" href="<?php echo e($root); ?>login.php">Log in</a>
                <a class="button compact" href="<?php echo e($root); ?>register.php">Create account</a>
            <?php endif; ?>
        </nav>
    </header>
    <?php
}

/** Small line icons for dashboard stat cards and empty states (inline SVG, inherits currentColor). */
function dash_icon(string $name): string
{
    $paths = [
        'wallet'  => '<path d="M3 7.5A2.5 2.5 0 0 1 5.5 5H18a1 1 0 0 1 1 1v2"/><path d="M3 7.5V17a2 2 0 0 0 2 2h14a1 1 0 0 0 1-1v-9a1 1 0 0 0-1-1H5.5A2.5 2.5 0 0 1 3 7.5Z"/><circle cx="16" cy="13.5" r="1.2"/>',
        'trend'   => '<path d="M4 16l5-5 4 4 7-8"/><path d="M15 7h5v5"/>',
        'bike'    => '<circle cx="6" cy="16" r="3.2"/><circle cx="18" cy="16" r="3.2"/><path d="M6 16l4-7h5l3 7M10 9L8.5 6H6M13 9l1.5 4"/>',
        'key'     => '<circle cx="8" cy="15" r="3.5"/><path d="M10.5 12.5L19 4M16 7l2.5 2.5M13.5 9.5L15.5 11.5"/>',
        'people'  => '<circle cx="9" cy="8" r="3"/><path d="M3.5 19a5.5 5.5 0 0 1 11 0"/><path d="M16 5.5a3 3 0 0 1 0 5.5M17.5 14a5.5 5.5 0 0 1 3 5"/>',
        'peso'    => '<path d="M8 20V5h5a3.5 3.5 0 0 1 0 7H8M6 9h10M6 12h10"/>',
        'calendar'=> '<rect x="4" y="5.5" width="16" height="14" rx="2"/><path d="M4 10h16M8.5 3.5v4M15.5 3.5v4"/>',
    ];

    return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" '
        . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}
