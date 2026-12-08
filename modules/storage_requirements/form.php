<?php
/**
 * Storage / Warehousing Requirement Form
 *
 * Multi-row form (Add More) with Save / Submit.
 * Linked to a prospect (Service Requirement = Storage).
 */
$pageTitle = 'Storage Requirements';
$currentPage = 'prospects';
require_once __DIR__ . '/../../includes/functions.php';
require_perm('prospects.edit');
ensure_storage_requirements_schema();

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

$existing = sr_rows_for_prospect($prospectPk);
$rows = $existing ?: [sr_empty_row($defaultCustomer)];

if (!$existing && !empty($prospect['storage_type'])) {
    $rows[0]['storage_type'] = (string) $prospect['storage_type'];
}
if (!$existing && !empty($prospect['city'])) {
    $rows[0]['location_city'] = (string) $prospect['city'];
}
if (!$existing && !empty($prospect['pincode'])) {
    $rows[0]['pincode'] = (string) $prospect['pincode'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['form_action'] ?? '');

    if ($action === 'save' || $action === 'submit') {
        $posted = $_POST['sr'] ?? [];
        $rows = [];
        if (is_array($posted)) {
            foreach (array_values($posted) as $raw) {
                $rows[] = sr_normalize_row(is_array($raw) ? $raw : []);
            }
        }
        if (!$rows) {
            $rows = [sr_empty_row($defaultCustomer)];
            $errors[] = 'Add at least one requirement.';
        }
        foreach ($rows as $i => $r) {
            $errors = array_merge($errors, sr_validate_row($r, $i));
        }
        $status = $action === 'submit' ? 'Submitted' : 'Draft';
        if (!$errors) {
            try {
                sr_save_rows($prospectPk, $rows, $status, (int) $user['id']);
                write_audit(
                    'storage_requirements',
                    $prospect['prospect_id'],
                    strtoupper($action),
                    null,
                    count($rows) . ' row(s) → ' . $status
                );
                flash('success', 'Storage requirements ' . ($action === 'submit' ? 'submitted' : 'saved') . '.');
                redirect(base_url('modules/storage_requirements/form.php?prospect_id=' . $prospectPk));
            } catch (Throwable $e) {
                $errors[] = 'Could not save: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Storage Requirements – ' . $prospect['prospect_id'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <h2>Storage / Warehousing Requirement Form</h2>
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

    <form method="post" action="" id="sr-manual-form">
        <input type="hidden" name="prospect_id" value="<?= (int) $prospectPk ?>">
        <div class="js-sr-list">
            <?php foreach ($rows as $i => $row): ?>
                <?php
                if (!isset($row['customer_name']) || $row['customer_name'] === '') {
                    $row['customer_name'] = $defaultCustomer;
                }
                render_sr_requirement_card($row, (int) $i, $i > 0);
                ?>
            <?php endforeach; ?>
        </div>

        <template id="js-sr-template">
            <?php render_sr_requirement_card(sr_empty_row($defaultCustomer), 99, true); ?>
        </template>

        <div class="form-actions" style="margin-top:12px">
            <button type="button" class="btn btn-secondary js-sr-add">+ Add More</button>
            <button type="submit" class="btn" name="form_action" value="save">Save</button>
            <button type="submit" class="btn" name="form_action" value="submit">Submit</button>
            <a class="btn btn-secondary" href="<?= e(base_url('modules/storage_requirements/template.php')) ?>">Download Template</a>
            <a class="btn btn-secondary" href="<?= e(base_url('modules/prospects/view.php?id=' . $prospectPk)) ?>">Back to Prospect</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
