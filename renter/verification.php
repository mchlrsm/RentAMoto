<?php
/**
 * M2 — identity and driver's-license verification.
 *
 * A renter needs both VERIFIED to book; an owner needs IDENTITY to list (D-003 #9).
 * Uploads go through includes/upload.php: real MIME check, size cap, our filename.
 */
require_once __DIR__ . '/../includes/init.php';

$user = require_login();

const VERIFICATION_TYPES = [
    'IDENTITY' => [
        'title'     => 'Proof of identity',
        'blurb'     => 'A government-issued ID — national ID, passport, or postal ID.',
        'subdir'    => 'ids',
        'documents' => ['NATIONAL_ID' => 'National ID', 'PASSPORT' => 'Passport',
                        'POSTAL_ID' => 'Postal ID', 'UMID' => 'UMID', 'OTHER' => 'Other'],
    ],
    'DRIVERS_LICENSE' => [
        'title'     => "Driver's licence",
        'blurb'     => 'Your LTO licence. Required before you can book a motorcycle.',
        'subdir'    => 'licenses',
        'documents' => ['LTO_LICENSE' => 'LTO driver\'s licence',
                        'STUDENT_PERMIT' => 'Student permit', 'OTHER' => 'Other'],
    ],
];

if (is_post()) {
    require_csrf();

    $type = $_POST['verification_type'] ?? '';

    if (!isset(VERIFICATION_TYPES[$type])) {
        flash('error', 'Unknown verification type.');
        redirect('renter/verification.php');
    }

    $config   = VERIFICATION_TYPES[$type];
    $existing = fetch_one(
        'SELECT id, status, document_front, document_back, selfie
         FROM user_verifications WHERE user_id = ? AND verification_type = ?',
        [$user['id'], $type]
    );

    // Re-submitting is only allowed while it is not already approved.
    if ($existing && $existing['status'] === 'VERIFIED') {
        flash('error', 'That document is already verified.');
        redirect('renter/verification.php');
    }

    $documentType   = $_POST['document_type'] ?? '';
    $documentNumber = trim($_POST['document_number'] ?? '');

    $errors = collect_errors([
        'document_type'   => v_in($documentType, array_keys($config['documents']), 'Document type'),
        'document_number' => v_required($documentNumber, 'Document number')
                             ?? v_length($documentNumber, 4, 100, 'Document number'),
        'front'           => has_upload('document_front') || ($existing['document_front'] ?? null)
                             ? null : 'The front of the document is required.',
    ]);

    if ($errors) {
        flash('error', reset($errors));
        redirect('renter/verification.php');
    }

    $paths    = [
        'document_front' => $existing['document_front'] ?? null,
        'document_back'  => $existing['document_back'] ?? null,
        'selfie'         => $existing['selfie'] ?? null,
    ];
    $superseded = [];   // old files, deleted only once the new row is safely written
    $written    = [];   // new files, cleaned up if anything below fails

    try {
        foreach (array_keys($paths) as $field) {
            if (has_upload($field)) {
                $stored = store_upload($_FILES[$field], $config['subdir'], strtolower($type));
                $written[] = $stored;

                if ($paths[$field]) {
                    $superseded[] = $paths[$field];
                }

                $paths[$field] = $stored;
            }
        }
    } catch (UploadError $e) {
        // One file failed, so keep the submission exactly as it was.
        foreach ($written as $orphan) {
            delete_upload($orphan);
        }

        flash('error', $e->getMessage());
        redirect('renter/verification.php');
    }

    query(
        'INSERT INTO user_verifications
            (user_id, verification_type, document_type, document_number,
             document_front, document_back, selfie, status, rejection_reason, reviewed_by, reviewed_at)
         VALUES (:user_id, :type, :doc_type, :doc_number, :front, :back, :selfie, :status, NULL, NULL, NULL)
         ON DUPLICATE KEY UPDATE
            document_type = VALUES(document_type), document_number = VALUES(document_number),
            document_front = VALUES(document_front), document_back = VALUES(document_back),
            selfie = VALUES(selfie), status = VALUES(status),
            rejection_reason = NULL, reviewed_by = NULL, reviewed_at = NULL',
        [
            'user_id'    => $user['id'],
            'type'       => $type,
            'doc_type'   => $documentType,
            'doc_number' => $documentNumber,
            'front'      => $paths['document_front'],
            'back'       => $paths['document_back'],
            'selfie'     => $paths['selfie'],
            'status'     => 'PENDING',
        ]
    );

    // The row is written, so the files it replaced are safe to remove.
    foreach ($superseded as $old) {
        delete_upload($old);
    }

    // Tell every admin there is something to review.
    $admins = fetch_all("SELECT id FROM users WHERE role = 'ADMIN' AND status = 'ACTIVE'");

    emit('verification.submitted', [
        'actor_id'    => (int) $user['id'],
        'target_type' => 'user_verification',
        'target_id'   => (int) $user['id'],
        'description' => $user['name'] . ' submitted ' . $config['title'],
        'notify'      => array_map(static fn ($admin) => [
            'user_id' => (int) $admin['id'],
            'title'   => 'New verification to review',
            'body'    => $user['name'] . ' submitted ' . strtolower($config['title']) . '.',
            'link'    => 'admin/verifications.php',
        ], $admins),
    ]);

    flash('success', $config['title'] . ' submitted. An admin will review it shortly.');
    redirect('renter/verification.php');
}

$rows = fetch_all(
    'SELECT verification_type, document_type, document_number, status, rejection_reason,
            document_front, document_back, selfie, reviewed_at, updated_at
     FROM user_verifications WHERE user_id = ?',
    [$user['id']]
);

$byType   = array_column($rows, null, 'verification_type');
$eligible = renter_is_eligible($user);

$pageTitle   = 'Verification';
$pageEyebrow = ucfirst(strtolower($user['role']));
$pageHeading = 'Verification';
$activeNav   = 'verification';
$navItems    = nav_for($user);

require __DIR__ . '/../includes/layout_top.php';
?>
<div class="stack">
    <?php if ($eligible): ?>
        <div class="alert alert-success">
            <strong>You're verified.</strong> You can book any available motorcycle.
        </div>
    <?php elseif ($user['status'] !== 'ACTIVE'): ?>
        <div class="alert alert-warning">
            Your account is <strong><?php echo e(strtolower($user['status'])); ?></strong>.
            It becomes active once an admin approves your identity document.
        </div>
    <?php endif; ?>

    <?php foreach (VERIFICATION_TYPES as $type => $config): ?>
        <?php
        $row    = $byType[$type] ?? null;
        $status = $row['status'] ?? null;
        $locked = $status === 'VERIFIED';
        ?>
        <section class="panel doc-panel">
            <div class="doc-head">
                <div>
                    <h2><?php echo e($config['title']); ?></h2>
                    <p class="muted"><?php echo e($config['blurb']); ?></p>
                </div>
                <span class="status-chip status-<?php echo e(strtolower($status ?? 'none')); ?>">
                    <?php echo e($status ? ucfirst(strtolower($status)) : 'Not submitted'); ?>
                </span>
            </div>

            <?php if ($status === 'REJECTED' && $row['rejection_reason']): ?>
                <div class="alert alert-error">
                    <strong>Rejected:</strong> <?php echo e($row['rejection_reason']); ?>
                    Correct it and submit again.
                </div>
            <?php endif; ?>

            <?php if ($locked): ?>
                <dl class="detail-list">
                    <div><dt>Document</dt><dd><?php echo e($config['documents'][$row['document_type']] ?? $row['document_type']); ?></dd></div>
                    <div><dt>Number</dt><dd><?php echo e($row['document_number']); ?></dd></div>
                    <div><dt>Approved</dt><dd><?php echo e(format_datetime($row['reviewed_at'])); ?></dd></div>
                </dl>
            <?php else: ?>
                <form method="POST" action="<?php echo e(url('renter/verification.php')); ?>"
                      class="login-form doc-form" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="verification_type" value="<?php echo e($type); ?>">

                    <div class="field-row">
                        <div class="field-group">
                            <label for="<?php echo e($type); ?>-doc">Document type</label>
                            <select id="<?php echo e($type); ?>-doc" name="document_type" required>
                                <?php foreach ($config['documents'] as $value => $label): ?>
                                    <option value="<?php echo e($value); ?>"
                                        <?php echo ($row['document_type'] ?? '') === $value ? 'selected' : ''; ?>>
                                        <?php echo e($label); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field-group">
                            <label for="<?php echo e($type); ?>-num">Document number</label>
                            <input id="<?php echo e($type); ?>-num" name="document_number" type="text"
                                   value="<?php echo e($row['document_number'] ?? ''); ?>"
                                   placeholder="As printed on the document" required>
                        </div>
                    </div>

                    <div class="field-row">
                        <?php foreach ([
                            'document_front' => 'Front of document',
                            'document_back'  => 'Back (optional)',
                            'selfie'         => 'Selfie holding it (optional)',
                        ] as $field => $label): ?>
                            <div class="field-group">
                                <label for="<?php echo e($type . '-' . $field); ?>"><?php echo e($label); ?></label>
                                <input id="<?php echo e($type . '-' . $field); ?>" name="<?php echo e($field); ?>"
                                       type="file" accept="image/jpeg,image/png,application/pdf"
                                       class="file-input">
                                <?php if (!empty($row[$field])): ?>
                                    <small class="muted">On file — choose a new file to replace it.</small>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <p class="muted small">JPG, PNG, or PDF · up to <?php echo e(round(UPLOAD_MAX_BYTES / 1048576)); ?> MB each.</p>

                    <button type="submit"><?php echo $row ? 'Resubmit' : 'Submit for review'; ?></button>
                </form>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/layout_bottom.php'; ?>
