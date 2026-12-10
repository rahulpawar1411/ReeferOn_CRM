<?php
/**
 * View prospect
 *
 * Lead summary with stage history, lead progression, and onboarding links.
 * Toolbar: Edit, Change Status, Lead Progression, Inactive / Active (if allowed).
 */
$pageTitle = 'View Prospect';
$currentPage = 'prospects';
require_once __DIR__ . '/../../includes/functions.php';
require_perm('prospects.view');
ensure_prospect_location_schema();
ensure_prospect_status_schema();
ensure_transportation_type_schema();
ensure_service_requirement_file_schema();
ensure_transportation_requirements_schema();
ensure_storage_requirements_schema();

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM prospects WHERE id = ?');
$stmt->execute([$id]);
$p = $stmt->fetch();

if (!$p) {
    flash('error', 'Prospect not found.');
    redirect(base_url('modules/prospects/index.php'));
}

$histStmt = db()->prepare(
    'SELECT * FROM prospect_stage_history WHERE prospect_pk = ? ORDER BY id DESC'
);
$histStmt->execute([$id]);
$history = $histStmt->fetchAll();

$fuStmt = db()->prepare(
    'SELECT * FROM lead_progressions WHERE prospect_pk = ? ORDER BY progression_date DESC, id DESC LIMIT 20'
);
$fuStmt->execute([$id]);
$leadProgressions = $fuStmt->fetchAll();

$onb = null;
try {
    $onbStmt = db()->prepare('SELECT id, onboarding_id, overall_status FROM onboarding WHERE prospect_pk = ?');
    $onbStmt->execute([$id]);
    $onb = $onbStmt->fetch() ?: null;
} catch (Throwable $e) {
    $onb = null;
}

$pageTitle = 'Prospect ' . $p['prospect_id'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="toolbar">
    <?php if (can('prospects.edit')): ?>
        <a class="btn" href="<?= e(base_url('modules/prospects/edit.php?id=' . $p['id'])) ?>">Edit</a>
    <?php endif; ?>
    <?php if (can('prospects.stage') && $p['status'] !== 'Inactive'): ?>
        <a class="btn" href="<?= e(base_url('modules/prospects/stage.php?id=' . $p['id'])) ?>">Change Status</a>
    <?php endif; ?>
    <?php if (can('lead_progression.create')): ?>
        <a class="btn" href="<?= e(base_url('modules/lead_progression/create.php?prospect_id=' . $p['id'])) ?>">Add Lead Progression</a>
    <?php endif; ?>
    <?php if (($p['service_required'] ?? '') === 'Transportation' && can('prospects.edit')): ?>
        <a class="btn btn-secondary" href="<?= e(base_url('modules/transportation_requirements/template.php')) ?>">Download Template</a>
        <a class="btn" href="<?= e(base_url('modules/transportation_requirements/form.php?prospect_id=' . $p['id'])) ?>">Transportation Requirements</a>
    <?php endif; ?>
    <?php if (($p['service_required'] ?? '') === 'Storage' && can('prospects.edit')): ?>
        <a class="btn btn-secondary" href="<?= e(base_url('modules/storage_requirements/template.php')) ?>">Download Template</a>
        <a class="btn" href="<?= e(base_url('modules/storage_requirements/form.php?prospect_id=' . $p['id'])) ?>">Storage Requirements</a>
    <?php endif; ?>
    <?php
    $svc = (string) ($p['service_required'] ?? '');
    if ($svc !== '' && !in_array($svc, ['Transportation', 'Storage'], true) && service_requirement_template_file($svc) !== null):
    ?>
        <a class="btn btn-secondary" href="<?= e(service_requirement_template_url($svc)) ?>">Download Template</a>
    <?php endif; ?>
    <?php if ($onb && can('onboarding.view')): ?>
        <a class="btn" href="<?= e(base_url('modules/onboarding/view.php?id=' . $onb['id'])) ?>">Open Onboarding (<?= e($onb['onboarding_id']) ?>)</a>
    <?php elseif (in_array($p['status'], ['Completed', 'Commercial Approved'], true) && can('onboarding.edit')): ?>
        <a class="btn" href="<?= e(base_url('modules/onboarding/initiate.php?prospect_id=' . $p['id'])) ?>">Continue to Onboarding</a>
    <?php endif; ?>
    <?php if (can('prospects.delete') && $p['status'] !== 'Inactive'): ?>
        <a class="btn btn-danger" href="<?= e(base_url('modules/prospects/delete.php?id=' . $p['id'])) ?>">Inactive</a>
    <?php elseif (can('prospects.delete') && $p['status'] === 'Inactive'): ?>
        <a class="btn btn-success" href="<?= e(base_url('modules/prospects/activate.php?id=' . $p['id'])) ?>">Active</a>
    <?php endif; ?>
    <a class="btn btn-secondary btn-back-list" href="<?= e(base_url('modules/prospects/index.php')) ?>">Back to List</a>
</div>

<?php if ($onb): ?>
    <div class="alert alert-success">
        This prospect is in Onboarding: <strong><?= e($onb['onboarding_id']) ?></strong> (<?= e($onb['overall_status']) ?>).
        Open Onboarding to continue GST / documents / approval.
    </div>
<?php elseif (in_array($p['status'], ['Completed', 'Commercial Approved'], true)): ?>
    <div class="alert alert-success">
        Status <strong>Completed</strong> — click <strong>Continue to Onboarding</strong> to finish moving this lead.
    </div>
<?php endif; ?>

<div class="card">
    <h2>Prospect Details</h2>
    <p class="step-note"><strong>Simple flow:</strong> Work the lead while <strong>Open</strong> → set status <strong>Completed</strong> to move into Onboarding → fill details / documents → Admin approval. Use Hold / Lost if paused or closed.</p>
    <dl class="dl-grid">
        <dt>Prospect ID</dt><dd><?= e($p['prospect_id']) ?></dd>
        <dt>Lead Creation Date</dt><dd><?= e($p['lead_creation_date']) ?></dd>
        <dt>Company Name</dt><dd><?= e($p['company_name']) ?></dd>
        <dt>Contact Person</dt><dd><?= e($p['contact_person']) ?></dd>
        <dt>Designation</dt><dd><?= e($p['designation'] ?? '-') ?></dd>
        <dt>Phone</dt><dd><?= e($p['mobile']) ?></dd>
        <dt>Email</dt><dd><?= e($p['email'] ?? '-') ?></dd>
        <dt>Business Type</dt><dd><?= e($p['business_type']) ?></dd>
        <dt>Industry</dt><dd><?= e($p['industry'] ?? '-') ?></dd>
        <dt>Region</dt><dd><?= e($p['region'] ?? '-') ?></dd>
        <dt>Pincode</dt><dd><?= e($p['pincode'] ?? '-') ?></dd>
        <dt>City</dt><dd><?= e($p['city'] ?? '-') ?></dd>
        <dt>Service Requirement</dt><dd><?= e($p['service_required']) ?></dd>
        <?php if (($p['service_required'] ?? '') === 'Transportation'): ?>
            <dt>Transportation Type</dt><dd><?= e($p['transportation_type'] ?? '-') ?></dd>
        <?php endif; ?>
        <?php if (($p['service_required'] ?? '') === 'Storage'): ?>
            <dt>Storage &amp; Temperature</dt><dd><?= e($p['storage_type'] ?? '-') ?></dd>
        <?php endif; ?>
        <dt>Service File</dt>
        <dd>
            <?php if (!empty($p['service_file_path'])): ?>
                <a href="<?= e(base_url('modules/prospects/download_service_file.php?path=' . rawurlencode((string) $p['service_file_path']))) ?>">
                    <?= e($p['service_file_name'] ?? 'Download') ?>
                </a>
            <?php else: ?>
                -
            <?php endif; ?>
        </dd>
        <dt>Temperature</dt><dd><?= e($p['temperature_requirement']) ?></dd>
        <dt>Est. Monthly Business</dt><dd><?= e(format_money($p['estimated_monthly_business'])) ?></dd>
        <dt>Lead Source</dt><dd><?= e($p['lead_source']) ?></dd>
        <dt>Salesperson</dt><dd><?= e($p['salesperson_name']) ?></dd>
        <dt>Status</dt><dd><?= status_badge($p['status']) ?></dd>
        <dt>Next Progression</dt><dd><?= e($p['next_progression_date'] ?? '-') ?></dd>
        <dt>Requirement Details</dt><dd><?= nl2br(e($p['requirement_details'] ?? '-')) ?></dd>
        <dt>Remarks</dt><dd><?= nl2br(e($p['remarks'] ?? '-')) ?></dd>
        <dt>Created At</dt><dd><?= e($p['created_at']) ?></dd>
        <dt>Updated At</dt><dd><?= e($p['updated_at'] ?? '-') ?></dd>
    </dl>
</div>

<?php if (($p['service_required'] ?? '') === 'Transportation'): ?>
    <?php $trRows = tr_rows_for_prospect((int) $p['id']); ?>
    <div class="card">
        <h2>Transportation Requirements</h2>
        <?php if (!$trRows): ?>
            <div class="empty">
                No requirements yet.
                <?php if (can('prospects.edit')): ?>
                    <a href="<?= e(base_url('modules/transportation_requirements/form.php?prospect_id=' . $p['id'])) ?>">Add Transportation Requirements</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <table class="data">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Vehicle</th>
                    <th>Type</th>
                    <th>Pickup → Delivery</th>
                    <th>Frequency</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($trRows as $tr): ?>
                    <tr>
                        <td><?= e($tr['requirement_id']) ?></td>
                        <td><?= e($tr['vehicle_type']) ?> × <?= e((string) $tr['vehicle_quantity']) ?></td>
                        <td><?= e($tr['requirement_type']) ?></td>
                        <td><?= e($tr['pickup_location']) ?> → <?= e($tr['delivery_location']) ?></td>
                        <td><?= e($tr['trip_frequency']) ?></td>
                        <td><?= status_badge($tr['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (can('prospects.edit')): ?>
                <p style="margin-top:10px">
                    <a class="btn btn-secondary" href="<?= e(base_url('modules/transportation_requirements/form.php?prospect_id=' . $p['id'])) ?>">Edit Requirements</a>
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if (($p['service_required'] ?? '') === 'Storage'): ?>
    <?php $srRows = sr_rows_for_prospect((int) $p['id']); ?>
    <div class="card">
        <h2>Storage / Warehousing Requirements</h2>
        <?php if (!$srRows): ?>
            <div class="empty">
                No requirements yet.
                <?php if (can('prospects.edit')): ?>
                    <a href="<?= e(base_url('modules/storage_requirements/form.php?prospect_id=' . $p['id'])) ?>">Add Storage Requirements</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <table class="data">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Storage Type</th>
                    <th>Requirement Type</th>
                    <th>Location</th>
                    <th>Capacity</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($srRows as $sr): ?>
                    <tr>
                        <td><?= e($sr['requirement_id']) ?></td>
                        <td><?= e($sr['storage_type']) ?></td>
                        <td><?= e($sr['requirement_type']) ?></td>
                        <td><?= e($sr['location_city']) ?></td>
                        <td><?= e((string) $sr['required_capacity']) ?> <?= e((string) $sr['capacity_unit']) ?></td>
                        <td><?= status_badge($sr['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (can('prospects.edit')): ?>
                <p style="margin-top:10px">
                    <a class="btn btn-secondary" href="<?= e(base_url('modules/storage_requirements/form.php?prospect_id=' . $p['id'])) ?>">Edit Requirements</a>
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="card">
    <h2>Lead Progression</h2>
    <?php if (!$leadProgressions): ?>
        <div class="empty">No lead progression yet. <a href="<?= e(base_url('modules/lead_progression/create.php?prospect_id=' . $p['id'])) ?>">Add one</a>.</div>
    <?php else: ?>
        <table class="data">
            <thead>
            <tr>
                <th>Date</th>
                <th>Type</th>
                <th>Summary</th>
                <th>Next</th>
                <th>Status</th>
                <th>By</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($leadProgressions as $f): ?>
                <tr>
                    <td><?= e($f['progression_date']) ?></td>
                    <td><?= e($f['interaction_type']) ?></td>
                    <td><?= e($f['discussion_summary'] ?? '-') ?></td>
                    <td><?= e($f['next_progression_date'] ?? '-') ?></td>
                    <td><?= status_badge($f['status']) ?></td>
                    <td><?= e($f['created_by_name']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Status History</h2>
    <?php if (!$history): ?>
        <div class="empty">No history yet.</div>
    <?php else: ?>
        <table class="data">
            <thead>
            <tr>
                <th>Date/Time</th>
                <th>From</th>
                <th>To</th>
                <th>By</th>
                <th>Remarks</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($history as $h): ?>
                <tr>
                    <td><?= e($h['created_at']) ?></td>
                    <td><?= e($h['from_stage'] ?? '-') ?></td>
                    <td><?= e($h['to_stage']) ?></td>
                    <td><?= e($h['updated_by_name']) ?></td>
                    <td><?= e($h['remarks'] ?? '-') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
