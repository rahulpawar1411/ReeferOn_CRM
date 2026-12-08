<?php
/**
 * Transportation Requirement Form
 *
 * Multi-row form (Add More) with Save / Submit.
 * Linked to a prospect (Service Requirement = Transportation).
 */
$pageTitle = 'Transportation Requirements';
$currentPage = 'prospects';
require_once __DIR__ . '/../../includes/functions.php';
require_perm('prospects.edit');
ensure_transportation_requirements_schema();

$prospectPk = (int) ($_GET['prospect_id'] ?? $_POST['prospect_id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM prospects WHERE id = ?');
$stmt->execute([$prospectPk]);
$prospect = $stmt->fetch();

if (!$prospect) {
    flash('error', 'Prospect not found.');
    redirect(base_url('modules/prospects/index.php'));
}

$user = current_user();
$errors = [];

$defaultCustomer = (string) ($prospect['company_name'] ?? '');

$existing = tr_rows_for_prospect($prospectPk);
$rows = $existing ?: [tr_empty_row($defaultCustomer)];

if (!$existing && !empty($prospect['transportation_type'])) {
    $rows[0]['requirement_type'] = (string) $prospect['transportation_type'];
}
if (!$existing && !empty($prospect['temperature_requirement'])) {
    $rows[0]['temperature_type'] = (string) $prospect['temperature_requirement'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['form_action'] ?? '');

    if ($action === 'save' || $action === 'submit') {
        $posted = $_POST['tr'] ?? [];
        $rows = [];
        if (is_array($posted)) {
            foreach (array_values($posted) as $i => $raw) {
                $rows[] = tr_normalize_row(is_array($raw) ? $raw : []);
            }
        }
        if (!$rows) {
            $rows = [tr_empty_row($defaultCustomer)];
            $errors[] = 'Add at least one requirement.';
        }
        foreach ($rows as $i => $r) {
            $errors = array_merge($errors, tr_validate_row($r, $i));
        }
        $status = $action === 'submit' ? 'Submitted' : 'Draft';
        if (!$errors) {
            try {
                tr_save_rows($prospectPk, $rows, $status, (int) $user['id']);
                write_audit(
                    'transportation_requirements',
                    $prospect['prospect_id'],
                    strtoupper($action),
                    null,
                    count($rows) . ' row(s) → ' . $status
                );
                flash('success', 'Transportation requirements ' . ($action === 'submit' ? 'submitted' : 'saved') . '.');
                redirect(base_url('modules/transportation_requirements/form.php?prospect_id=' . $prospectPk));
            } catch (Throwable $e) {
                $errors[] = 'Could not save: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Transportation Requirements – ' . $prospect['prospect_id'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <h2>Transportation Requirement Form</h2>
    <p class="step-note">
        Prospect <a href="<?= e(base_url('modules/prospects/view.php?id=' . $prospectPk)) ?>"><?= e($prospect['prospect_id']) ?></a>
        — <?= e($prospect['company_name']) ?>.
        Add one or more requirements with <strong>+ Add More</strong>. <em>Save</em> keeps Draft; <em>Submit</em> marks Submitted.
    </p>

    <?php if ($errors): ?>
        <div class="alert alert-error">
            <?php foreach ($errors as $err): ?>
                <div><?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="" id="tr-manual-form">
        <input type="hidden" name="prospect_id" value="<?= (int) $prospectPk ?>">
        <div class="js-tr-list">
            <?php foreach ($rows as $i => $row): ?>
                <?php
                if (!isset($row['customer_name']) || $row['customer_name'] === '') {
                    $row['customer_name'] = $defaultCustomer;
                }
                render_tr_requirement_card($row, (int) $i, $i > 0);
                ?>
            <?php endforeach; ?>
        </div>

        <template id="js-tr-template">
            <?php render_tr_requirement_card(tr_empty_row($defaultCustomer), 99, true); ?>
        </template>

        <div class="form-actions" style="margin-top:12px">
            <button type="button" class="btn btn-secondary js-tr-add">+ Add More</button>
            <button type="submit" class="btn" name="form_action" value="save">Save</button>
            <button type="submit" class="btn" name="form_action" value="submit">Submit</button>
            <a class="btn btn-secondary" href="<?= e(base_url('modules/transportation_requirements/template.php')) ?>">Download Template</a>
            <a class="btn btn-secondary" href="<?= e(base_url('modules/prospects/view.php?id=' . $prospectPk)) ?>">Back to Prospect</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
