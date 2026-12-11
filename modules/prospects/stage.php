<?php
/**
 * Change prospect status
 *
 * Moves a lead to Open / Completed / Hold / Lost and saves remarks + history.
 */
$pageTitle = 'Update Status';
$currentPage = 'prospects';
require_once __DIR__ . '/../../includes/functions.php';
require_perm('prospects.stage');
ensure_prospect_status_schema();

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM prospects WHERE id = ?');
$stmt->execute([$id]);
$p = $stmt->fetch();

if (!$p) {
    flash('error', 'Prospect not found.');
    redirect(base_url('modules/prospects/index.php'));
}

$errors = [];
$currentStatus = normalize_prospect_status((string) $p['status']);
$statusLocked = prospect_status_locked((string) $p['status']);

// Save status change on form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($statusLocked) {
        $errors[] = 'Status is Completed — prospect is in Onboarding and cannot be changed.';
    }
    $toStatus = sanitize_option_value($_POST['status'] ?? '', 50);
    $remarks = trim($_POST['remarks'] ?? '');
    $nextFollowup = trim($_POST['next_progression_date'] ?? '');

    if (!$statusLocked && !in_array($toStatus, prospect_statuses(), true)) {
        $errors[] = 'Invalid status.';
    }
    if (!$statusLocked && $remarks === '') {
        $errors[] = 'Remarks are required when changing status.';
    }
    if (!$statusLocked && $toStatus === $currentStatus) {
        $errors[] = 'Select a different status than the current one.';
    }

    if (!$errors) {
        try {
            $onb = change_prospect_status($id, $toStatus, $remarks, $nextFollowup !== '' ? $nextFollowup : null);
            if ($toStatus === 'Completed' && $onb) {
                flash(
                    'success',
                    'Status Completed — prospect moved to Onboarding ' . $onb['onboarding_id'] . '. Continue with details.'
                );
                redirect(base_url('modules/onboarding/edit.php?id=' . $onb['id']));
            }
            flash('success', 'Status updated to: ' . $toStatus);
            redirect(base_url('modules/prospects/view.php?id=' . $id));
        } catch (Throwable $e) {
            $errors[] = 'Could not update status: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Status – ' . $p['prospect_id'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <h2>Update Prospect Status</h2>
    <p class="step-note"><strong>Simple flow:</strong> <strong>Open</strong> = working lead · <strong>Completed</strong> = move to Onboarding (locked) · <strong>Hold</strong> / <strong>Lost</strong> = pause or close.</p>
    <p>
        <strong><?= e($p['company_name']) ?></strong>
        (<?= e($p['prospect_id']) ?>) —
        Current status: <?= status_badge($currentStatus) ?>
    </p>

    <?php if ($errors): ?>
        <div class="alert alert-error">
            <?php foreach ($errors as $err): ?>
                <div><?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($statusLocked): ?>
        <div class="alert alert-success">
            Status is <strong>Completed</strong> — this prospect moved to Onboarding and cannot change back.
            Continue from the <strong>Onboarding</strong> menu.
        </div>
        <div class="form-actions">
            <a class="btn btn-secondary" href="<?= e(base_url('modules/prospects/view.php?id=' . $id)) ?>">Back to Prospect</a>
            <?php if (can('onboarding.view')): ?>
                <a class="btn" href="<?= e(base_url('modules/onboarding/index.php')) ?>">Go to Onboarding</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
    <form method="post" action="">
        <div class="form-grid">
            <div class="form-group">
                <label>New Status <span class="required">*</span></label>
                <select name="status" required>
                    <option value="">Select</option>
                    <?php foreach (prospect_statuses() as $s): ?>
                        <option value="<?= e($s) ?>" <?= (($_POST['status'] ?? '') === $s) ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Next Progression Date</label>
                <input type="date" name="next_progression_date" value="<?= e($_POST['next_progression_date'] ?? ($p['next_progression_date'] ?? '')) ?>">
            </div>
            <div class="form-group full">
                <label>Remarks <span class="required">*</span></label>
                <textarea name="remarks" required placeholder="Why is the status changing?"><?= e($_POST['remarks'] ?? '') ?></textarea>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn">Save Status Change</button>
            <a class="btn btn-secondary" href="<?= e(base_url('modules/prospects/view.php?id=' . $id)) ?>">Cancel</a>
        </div>
    </form>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
