<?php
// The two-sided return: the renter confirms "I returned it", the owner confirms "I got it back".
// The rental closes (COMPLETED) only when both have, and only from the return date on. See confirm_return().

/** Short label for the confirm button, from the point of view of whoever is looking. */
function return_button_label(string $role): string
{
    return $role === 'owner' ? 'Got it back' : 'I returned it';
}

/**
 * The control a person sees for one rental: a small note before the return date, the confirm button once it is
 * due, or "Waiting for the other person" after they confirmed. Prints nothing for finished/cancelled rentals.
 * $postTo is the page that handles `action=return` (empty = the current page).
 */
function render_return_controls(array $rental, int $userId, string $postTo = ''): void
{
    $progress = return_progress($rental, $userId);
    $role = $progress['role'];

    if ($progress['stage'] === 'not_due') {
        $started = $rental['rental_date'] <= date('Y-m-d');
        echo '<small class="muted">', e($started
            ? 'Due back ' . date('M j', strtotime($rental['return_date']))
            : 'Pickup ' . date('M j', strtotime($rental['rental_date']))), '</small>';
    } elseif ($progress['stage'] === 'waiting') {
        echo '<small class="muted">Waiting for the ', $role === 'owner' ? 'renter' : 'owner', '</small>';
    } elseif ($progress['stage'] === 'can_confirm') {
        $other = $role === 'owner' ? 'the renter' : 'the owner';
        $ask = $role === 'owner'
            ? 'Confirm the motorcycle is back with you? The rental closes once the renter confirms too.'
            : 'Confirm you returned the motorcycle? The rental closes once the owner confirms too.';
        ?>
        <form method="POST" action="<?php echo e($postTo); ?>" class="inline-form" data-event="rental:return-requested"
              data-confirm="<?php echo e($ask); ?>">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="return">
            <input type="hidden" name="rental_id" value="<?php echo e((string) $rental['id']); ?>">
            <button type="submit" class="button compact" <?php echo $progress['other_confirmed'] ? 'title="' . e(ucfirst($other)) . ' already confirmed"' : ''; ?>><?php echo e(return_button_label($role)); ?></button>
        </form>
        <?php
    }
}
