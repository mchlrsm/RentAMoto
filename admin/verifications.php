<?php
/**
 * M2 — admin review queue.
 *
 * Approving an IDENTITY document also activates the account, which is what
 * renter_is_eligible() / owner_is_eligible() check (D-003 #9).
 */
require_once __DIR__ . '/../includes/init.php';

$admin = require_role('ADMIN');

if (is_post()) {
    require_csrf();

    $id       = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
    $decision = $_POST['decision'] ?? '';
    $reason   = trim($_POST['reason'] ?? '');

    if ($id === false || !in_array($decision, ['VERIFIED', 'REJECTED'], true)) {
        json_response(['success' => false, 'message' => 'Invalid request.'], 422);
    }

    if ($decision === 'REJECTED' && $reason === '') {
        json_response(['success' => false, 'message' => 'A rejection needs a reason the user can act on.'], 422);
    }

    $row = fetch_one(
        'SELECT v.id, v.user_id, v.verification_type, v.status, u.name, u.role, u.status AS user_status
         FROM user_verifications v JOIN users u ON u.id = v.user_id
         WHERE v.id = ?',
        [$id]
    );

    if ($row === null) {
        json_response(['success' => false, 'message' => 'That submission no longer exists.'], 404);
    }

    if ($row['status'] === $decision) {
        json_response(['success' => false, 'message' => 'That submission was already reviewed.'], 409);
    }

    transaction(function () use ($row, $decision, $reason, $admin) {
        query(
            'UPDATE user_verifications
             SET status = ?, rejection_reason = ?, reviewed_by = ?, reviewed_at = NOW()
             WHERE id = ?',
            [$decision, $decision === 'REJECTED' ? $reason : null, $admin['id'], $row['id']]
        );

        // A verified ID is what turns a PENDING account into an ACTIVE one...
        if ($decision === 'VERIFIED'
            && $row['verification_type'] === 'IDENTITY'
            && $row['user_status'] === 'PENDING') {
            query("UPDATE users SET status = 'ACTIVE' WHERE id = ?", [$row['user_id']]);
        }

        // ...and revoking it stands the account back down, so users.status never
        // claims ACTIVE for someone whose identity is no longer accepted. SUSPENDED
        // and BANNED are admin decisions of their own and are left alone.
        if ($decision === 'REJECTED'
            && $row['verification_type'] === 'IDENTITY'
            && $row['status'] === 'VERIFIED'
            && $row['user_status'] === 'ACTIVE') {
            query("UPDATE users SET status = 'PENDING' WHERE id = ?", [$row['user_id']]);
        }

        write_admin_action((int) $admin['id'], 'VERIFICATION_' . $decision,
            'user_verification', (int) $row['id'], $reason !== '' ? $reason : null);
    });

    $label = $row['verification_type'] === 'IDENTITY' ? 'identity document' : "driver's licence";

    $wasRevoked = $decision === 'REJECTED'
        && $row['verification_type'] === 'IDENTITY'
        && $row['status'] === 'VERIFIED'
        && $row['user_status'] === 'ACTIVE';

    emit('verification.' . strtolower($decision), [
        'actor_id'    => (int) $admin['id'],
        'target_type' => 'user_verification',
        'target_id'   => (int) $row['id'],
        'description' => $row['name'] . "'s $label " . strtolower($decision),
        'notify'      => [[
            'user_id' => (int) $row['user_id'],
            'title'   => $decision === 'VERIFIED' ? 'Verification approved' : 'Verification rejected',
            'body'    => $decision === 'VERIFIED'
                ? 'Your ' . $label . ' was approved.'
                : 'Your ' . $label . ' was rejected: ' . $reason
                  . ($wasRevoked ? ' Your account is inactive until you resubmit.' : ''),
            'link'    => 'renter/verification.php',
        ]],
    ]);

    json_response([
        'success' => true,
        'message' => $row['name'] . ' — ' . strtolower($label) . ' ' . strtolower($decision) . '.',
        'pending' => (int) fetch_value(
            "SELECT COUNT(*) FROM user_verifications WHERE status IN ('PENDING','UNDER_REVIEW')", [], 0
        ),
    ]);
}

$filter  = $_GET['status'] ?? 'PENDING';
$allowed = ['PENDING', 'VERIFIED', 'REJECTED', 'ALL'];

if (!in_array($filter, $allowed, true)) {
    $filter = 'PENDING';
}

$sql = "SELECT v.id, v.verification_type, v.document_type, v.document_number, v.status,
               v.document_front, v.document_back, v.selfie, v.rejection_reason,
               v.created_at, v.updated_at,
               u.id AS user_id, u.name, u.email, u.role, u.status AS user_status
        FROM user_verifications v
        JOIN users u ON u.id = v.user_id";
$params = [];

if ($filter === 'PENDING') {
    $sql .= " WHERE v.status IN ('PENDING','UNDER_REVIEW')";
} elseif ($filter !== 'ALL') {
    $sql .= ' WHERE v.status = :status';
    $params['status'] = $filter;
}

$sql .= ' ORDER BY v.updated_at DESC LIMIT 100';
$queue = fetch_all($sql, $params);

$pendingCount = (int) fetch_value(
    "SELECT COUNT(*) FROM user_verifications WHERE status IN ('PENDING','UNDER_REVIEW')", [], 0
);

$pageTitle   = 'Verifications';
$pageEyebrow = 'Administrator';
$pageHeading = 'Verifications';
$activeNav   = 'verifications';
$navItems    = nav_for($admin, ['verifications' => $pendingCount]);

require __DIR__ . '/../includes/layout_top.php';
?>
<div class="filter-row">
    <?php foreach (['PENDING' => 'Awaiting review', 'VERIFIED' => 'Approved',
                    'REJECTED' => 'Rejected', 'ALL' => 'All'] as $value => $label): ?>
        <a class="area-chip<?php echo $filter === $value ? ' is-active' : ''; ?>"
           href="<?php echo e(url('admin/verifications.php?status=' . $value)); ?>">
            <?php echo e($label); ?>
            <?php if ($value === 'PENDING' && $pendingCount > 0): ?>
                <span><?php echo e($pendingCount); ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>

<?php if (!$queue): ?>
    <div class="panel">
        <p class="empty">Nothing here. The queue is clear.</p>
    </div>
<?php else: ?>
    <div class="stack" data-review-queue>
        <?php foreach ($queue as $row): ?>
            <article class="panel review-card" data-review-id="<?php echo e($row['id']); ?>">
                <div class="review-head">
                    <div>
                        <h2><?php echo e($row['name']); ?></h2>
                        <p class="muted">
                            <?php echo e($row['email']); ?> ·
                            <?php echo e(ucfirst(strtolower($row['role']))); ?> ·
                            account <?php echo e(strtolower($row['user_status'])); ?>
                        </p>
                    </div>
                    <span class="status-chip status-<?php echo e(strtolower($row['status'])); ?>">
                        <?php echo e(ucfirst(strtolower($row['status']))); ?>
                    </span>
                </div>

                <dl class="detail-list">
                    <div>
                        <dt>Type</dt>
                        <dd><?php echo e($row['verification_type'] === 'IDENTITY' ? 'Identity' : "Driver's licence"); ?></dd>
                    </div>
                    <div><dt>Document</dt><dd><?php echo e(str_replace('_', ' ', $row['document_type'])); ?></dd></div>
                    <div><dt>Number</dt><dd><?php echo e($row['document_number']); ?></dd></div>
                    <div><dt>Submitted</dt><dd><?php echo e(format_datetime($row['updated_at'])); ?></dd></div>
                </dl>

                <div class="doc-thumbs">
                    <?php foreach (['document_front' => 'Front', 'document_back' => 'Back', 'selfie' => 'Selfie'] as $field => $label): ?>
                        <?php if (!empty($row[$field]) && is_file(__DIR__ . '/../' . $row[$field])): ?>
                            <a class="doc-thumb" href="<?php echo e(url($row[$field])); ?>" target="_blank" rel="noopener">
                                <?php if (str_ends_with($row[$field], '.pdf')): ?>
                                    <span class="doc-thumb-pdf">PDF</span>
                                <?php else: ?>
                                    <img src="<?php echo e(url($row[$field])); ?>" alt="<?php echo e($label); ?>" loading="lazy">
                                <?php endif; ?>
                                <span><?php echo e($label); ?></span>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <?php if ($row['status'] === 'REJECTED' && $row['rejection_reason']): ?>
                    <p class="muted small">Reason given: <?php echo e($row['rejection_reason']); ?></p>
                <?php endif; ?>

                <?php if (in_array($row['status'], ['PENDING', 'UNDER_REVIEW'], true)): ?>
                    <div class="review-actions">
                        <button type="button" class="button" data-action="verification:approve"
                                data-id="<?php echo e($row['id']); ?>">Approve</button>
                        <button type="button" class="button secondary" data-action="verification:reject"
                                data-id="<?php echo e($row['id']); ?>">Reject…</button>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php
$pageScripts = ['assets/verifications.js'];
require __DIR__ . '/../includes/layout_bottom.php';
?>
