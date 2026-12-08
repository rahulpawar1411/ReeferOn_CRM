<?php
/**
 * Add lead progression
 *
 * Log a call/meeting against a prospect and optional next progression date.
 */
$pageTitle = 'Add Lead Progression';
$currentPage = 'lead_progression';
require_once __DIR__ . '/../../includes/functions.php';
require_perm('lead_progression.create');
ensure_lead_progression_schema();

$user = current_user();
$errors = [];
$prospectPk = (int) ($_GET['prospect_id'] ?? $_POST['prospect_pk'] ?? 0);

ensure_prospect_status_schema();
$prospects = db()->query(
    "SELECT id, prospect_id, company_name, contact_person, next_progression_date
     FROM prospects
     WHERE status <> 'Inactive'
     ORDER BY company_name ASC"
)->fetchAll();

$selected = null;
foreach ($prospects as $row) {
    if ((int) $row['id'] === $prospectPk) {
        $selected = $row;
        break;
    }
}

// Save lead progression on form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $prospectPk = (int) ($_POST['prospect_pk'] ?? 0);
    $progression_date = trim($_POST['progression_date'] ?? '');
    $interaction_type = sanitize_option_value($_POST['interaction_type'] ?? '');
    $new_stage = sanitize_option_value($_POST['new_stage'] ?? '', 30);
    $discussion_summary = trim($_POST['discussion_summary'] ?? '');
    $next_progression_date = trim($_POST['next_progression_date'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');

    $selected = null;
    foreach ($prospects as $row) {
        if ((int) $row['id'] === $prospectPk) {
            $selected = $row;
            break;
        }
    }

    if (!$selected) {
        $errors[] = 'Please select a prospect.';
    }
    if ($progression_date === '') {
        $errors[] = 'Progression Date is required.';
    }
    $optErr = option_value_error($interaction_type, interaction_types(), 'Interaction Type', true, null, 'interaction_type');
    if ($optErr) {
        $errors[] = $optErr;
    }
    if (!in_array($new_stage, lead_progression_stages(), true)) {
        $errors[] = 'Status is required.';
    }
    if ($discussion_summary === '') {
        $errors[] = 'Discussion Summary is required.';
    }

    if (!$errors) {
        try {
            $pdo = db();
            $pdo->beginTransaction();

            $ins = $pdo->prepare(
                "INSERT INTO lead_progressions
                 (prospect_pk, prospect_id, company_name, contact_person, progression_date,
                  interaction_type, discussion_summary, next_progression_date, remarks,
                  status, created_by, created_by_name)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $ins->execute([
                $selected['id'],
                $selected['prospect_id'],
                $selected['company_name'],
                $selected['contact_person'],
                $progression_date,
                $interaction_type,
                $discussion_summary,
                $next_progression_date !== '' ? $next_progression_date : null,
                $remarks !== '' ? $remarks : null,
                $new_stage,
                $user['id'],
                $user['name'],
            ]);

            if ($next_progression_date !== '') {
                $upd = $pdo->prepare(
                    'UPDATE prospects SET next_progression_date = ?, updated_by = ? WHERE id = ?'
                );
                $upd->execute([$next_progression_date, $user['id'], $selected['id']]);
            }

            write_audit(
                'lead_progression',
                $selected['prospect_id'],
                'CREATE',
                null,
                $interaction_type . ' / ' . $new_stage . ' on ' . $progression_date
            );

            $pdo->commit();

            // Map Hold / Lost onto the prospect pipeline after the progression row is saved
            if ($new_stage === 'Lost' || $new_stage === 'Hold') {
                $pipelineStage = $new_stage; // Lost or Hold
                $stageNote = $remarks !== '' ? $remarks : ('Lead Progression set to ' . $new_stage);
                try {
                    change_prospect_stage((int) $selected['id'], $pipelineStage, $stageNote, $next_progression_date !== '' ? $next_progression_date : null);
                } catch (Throwable $stageErr) {
                    // Progression row already saved; pipeline update is best-effort
                }
            }

            flash('success', 'Lead progression saved for ' . $selected['prospect_id']);
            redirect(base_url('modules/prospects/view.php?id=' . $selected['id']));
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            $errors[] = 'Could not save lead progression: ' . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <h2>Add Lead Progression</h2>
    <p class="step-note"><strong>Step 2b – Lead Progression:</strong> Save a call, meeting, or WhatsApp note for this lead, plus the next progression date. Lead Progression is used before commercial confirmation too.</p>

    <?php if ($errors): ?>
        <div class="alert alert-error">
            <?php foreach ($errors as $err): ?>
                <div><?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!$prospects): ?>
        <div class="empty">No active prospects. Create a prospect first.</div>
    <?php else: ?>
        <form method="post" action="">
            <div class="form-grid">
                <div class="form-group full">
                    <label>Prospect <span class="required">*</span></label>
                    <select name="prospect_pk" required>
                        <option value="">-- Select --</option>
                        <?php foreach ($prospects as $row): ?>
                            <option value="<?= (int) $row['id'] ?>" <?= ($selected && (int) $selected['id'] === (int) $row['id']) ? 'selected' : '' ?>>
                                <?= e($row['prospect_id'] . ' – ' . $row['company_name'] . ' (' . $row['contact_person'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Progression Date <span class="required">*</span></label>
                    <input type="date" name="progression_date" required
                           value="<?= e($_POST['progression_date'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="form-group">
                    <label>Interaction Type <span class="required">*</span></label>
                    <?php render_select_with_add('interaction_type', interaction_types(), $_POST['interaction_type'] ?? '', [
                        'required' => true,
                        'help' => 'Call / meeting type',
                    ]); ?>
                </div>

                <div class="form-group">
                    <label>Status <span class="required">*</span></label>
                    <?php render_select_with_add('new_stage', lead_progression_stages(), $_POST['new_stage'] ?? '', [
                        'required' => true,
                        'allow_add' => false,
                        'field_key' => '_lead_progression_stage',
                        'help' => 'Open, Completed, Hold, or Lost',
                    ]); ?>
                </div>

                <div class="form-group">
                    <label>Next Progression Date</label>
                    <input type="date" name="next_progression_date"
                           value="<?= e($_POST['next_progression_date'] ?? ($selected['next_progression_date'] ?? '')) ?>">
                </div>

                <div class="form-group full">
                    <label>Discussion Summary <span class="required">*</span></label>
                    <textarea name="discussion_summary" required><?= e($_POST['discussion_summary'] ?? '') ?></textarea>
                </div>
                <div class="form-group full">
                    <label>Remarks</label>
                    <textarea name="remarks"><?= e($_POST['remarks'] ?? '') ?></textarea>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn">Save Lead Progression</button>
                <a class="btn btn-secondary" href="<?= e(base_url('modules/lead_progression/index.php')) ?>">Cancel</a>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
