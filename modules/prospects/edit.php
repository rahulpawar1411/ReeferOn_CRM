<?php
/**
 * Edit prospect
 *
 * Update lead details and status. Status changes go into history.
 */
$pageTitle = 'Edit Prospect';
$currentPage = 'prospects';
require_once __DIR__ . '/../../includes/functions.php';
require_perm('prospects.edit');
ensure_prospect_location_schema();
ensure_prospect_status_schema();
ensure_transportation_type_schema();
ensure_service_requirement_file_schema();

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM prospects WHERE id = ?');
$stmt->execute([$id]);
$p = $stmt->fetch();

if (!$p) {
    flash('error', 'Prospect not found.');
    redirect(base_url('modules/prospects/index.php'));
}

$user = current_user();
$errors = [];

// Save prospect edits on form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $company_name = trim($_POST['company_name'] ?? '');
    $contact_person = trim($_POST['contact_person'] ?? '');
    $designation = sanitize_option_value($_POST['designation'] ?? '');
    $mobile = phone_digits($_POST['mobile'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $business_type = sanitize_option_value($_POST['business_type'] ?? '');
    $industry = sanitize_option_value($_POST['industry'] ?? '');
    $region = sanitize_option_value($_POST['region'] ?? '');
    $pincode = trim($_POST['pincode'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $service_required = sanitize_option_value($_POST['service_required'] ?? '');
    $transportation_type = parse_transportation_type_post($service_required);
    $storage_type = parse_storage_type_post($service_required);
    $temperature_requirement = sanitize_option_value($_POST['temperature_requirement'] ?? '', 120);
    $requirement_details = trim($_POST['requirement_details'] ?? '');
    $estimated_monthly_business = trim($_POST['estimated_monthly_business'] ?? '');
    $lead_source = sanitize_option_value($_POST['lead_source'] ?? '');
    $next_progression_date = trim($_POST['next_progression_date'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');
    $status = sanitize_option_value($_POST['status'] ?? ($p['status'] ?? 'Open'), 50);
    $statusChoices = can('prospects.delete')
        ? array_merge(prospect_statuses(), ['Inactive'])
        : prospect_statuses();
    $statusLocked = prospect_status_locked((string) ($p['status'] ?? ''));
    if ($statusLocked) {
        // Completed → Onboarding: do not allow changing away via Edit
        $status = 'Completed';
    }

    if ($company_name === '') $errors[] = 'Company Name is required.';
    if ($contact_person === '') $errors[] = 'Contact Person is required.';
    $phoneErr = phone_error($mobile, true);
    if ($phoneErr) $errors[] = $phoneErr;
    foreach ([
        option_value_error($designation, designation_options(), 'Designation', false, $p['designation'] ?? null, 'designation'),
        option_value_error($business_type, business_types(), 'Business Type', true, $p['business_type'] ?? null, 'business_type'),
        option_value_error($industry, industry_options(), 'Industry', false, $p['industry'] ?? null, 'industry'),
        option_value_error($region, region_options(), 'Region', false, $p['region'] ?? null, 'region'),
        option_value_error($service_required, service_required_options(), 'Service Requirement', true, $p['service_required'] ?? null, 'service_required'),
        option_value_error($temperature_requirement, temperature_options(), 'Temperature Requirement', true, $p['temperature_requirement'] ?? null, 'temperature_requirement'),
        option_value_error($lead_source, lead_source_options(), 'Lead Source', true, $p['lead_source'] ?? null, 'lead_source'),
    ] as $optErr) {
        if ($optErr) $errors[] = $optErr;
    }
    $transportErr = transportation_type_error($service_required, $transportation_type);
    if ($transportErr) $errors[] = $transportErr;
    $storageErr = storage_type_error($service_required, $storage_type);
    if ($storageErr) $errors[] = $storageErr;
    $serviceFileMeta = null;
    if (!$errors) {
        [$upOk, $upErr, $serviceFileMeta] = process_service_requirement_upload(
            (string) $p['prospect_id'],
            [
                'service_file_name' => $p['service_file_name'] ?? null,
                'service_file_path' => $p['service_file_path'] ?? null,
                'service_file_size' => $p['service_file_size'] ?? null,
                'service_file_mime' => $p['service_file_mime'] ?? null,
            ]
        );
        if (!$upOk) {
            $errors[] = $upErr ?: 'Service file upload failed.';
        }
    }
    if (!$statusLocked && !in_array($status, $statusChoices, true) && !in_array($status, allowed_prospect_statuses(), true)) {
        $errors[] = 'Invalid status.';
    }
    if ($statusLocked && normalize_prospect_status($status) !== 'Completed') {
        $errors[] = 'Status is Completed — cannot change after moving to Onboarding.';
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email ID is invalid.';
    $pinErr = pincode_error($pincode, false);
    if ($pinErr) $errors[] = $pinErr;
    if ($estimated_monthly_business !== '' && !is_numeric($estimated_monthly_business)) {
        $errors[] = 'Estimated Monthly Business must be a number.';
    }

    if (!$errors) {
        try {
            $pdo = db();
            $pdo->beginTransaction();

            $oldStatus = normalize_prospect_status((string) $p['status']);
            $pipelineSync = $status === 'Inactive'
                ? normalize_prospect_status((string) ($p['pipeline_stage'] ?? $oldStatus))
                : normalize_prospect_status($status);

            $upd = $pdo->prepare(
                "UPDATE prospects SET
                    company_name = ?, contact_person = ?, designation = ?, mobile = ?, email = ?,
                    business_type = ?, industry = ?, region = ?, pincode = ?, city = ?, service_required = ?,
                    transportation_type = ?, storage_type = ?, temperature_requirement = ?, requirement_details = ?, estimated_monthly_business = ?,
                    lead_source = ?, pipeline_stage = ?, next_progression_date = ?, remarks = ?,
                    service_file_name = ?, service_file_path = ?, service_file_size = ?, service_file_mime = ?,
                    status = ?, updated_by = ?
                 WHERE id = ?"
            );

            $upd->execute([
                $company_name,
                $contact_person,
                $designation !== '' ? $designation : null,
                $mobile,
                $email !== '' ? $email : null,
                $business_type,
                $industry !== '' ? $industry : null,
                $region !== '' ? $region : null,
                $pincode !== '' ? $pincode : null,
                $city !== '' ? $city : null,
                $service_required,
                $transportation_type,
                $storage_type,
                $temperature_requirement,
                $requirement_details !== '' ? $requirement_details : null,
                $estimated_monthly_business !== '' ? $estimated_monthly_business : null,
                $lead_source,
                $pipelineSync,
                $next_progression_date !== '' ? $next_progression_date : null,
                $remarks !== '' ? $remarks : null,
                $serviceFileMeta['name'] ?? null,
                $serviceFileMeta['path'] ?? null,
                $serviceFileMeta['size'] ?? null,
                $serviceFileMeta['mime'] ?? null,
                $status,
                $user['id'],
                $id,
            ]);

            if ($oldStatus !== $status) {
                $hist = $pdo->prepare(
                    "INSERT INTO prospect_stage_history
                     (prospect_pk, from_stage, to_stage, remarks, updated_by, updated_by_name)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                $hist->execute([
                    $id,
                    $oldStatus,
                    $status,
                    $remarks !== '' ? $remarks : 'Status updated from edit form',
                    $user['id'],
                    $user['name'],
                ]);
            }

            write_audit('prospects', $p['prospect_id'], 'UPDATE', $oldStatus, $status);

            $pdo->commit();

            if ($oldStatus !== $status && normalize_prospect_status($status) === 'Completed') {
                $onb = ensure_onboarding_for_completed_prospect($id);
                if ($onb) {
                    flash(
                        'success',
                        'Prospect updated & moved to Onboarding ' . $onb['onboarding_id'] . '.',
                        'edit'
                    );
                    redirect(base_url('modules/onboarding/edit.php?id=' . $onb['id']));
                }
            }

            flash('success', 'Prospect updated: ' . $p['prospect_id'], 'edit');
            redirect(base_url('modules/prospects/view.php?id=' . $id));
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            $errors[] = 'Could not update: ' . $e->getMessage();
        }
    }

    // Keep posted values on error
    $p = array_merge($p, $_POST);
}

$pageTitle = 'Edit ' . $p['prospect_id'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <h2>Edit Prospect</h2>
    <p class="step-note"><strong>Edit Lead:</strong> Update company and contact details. Prospect ID <strong><?= e($p['prospect_id']) ?></strong> cannot be changed. Prefer <em>Change Status</em> for Open / Completed / Hold / Lost (saves remarks in history).</p>

    <?php if ($errors): ?>
        <div class="alert alert-error">
            <?php foreach ($errors as $err): ?>
                <div><?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="" enctype="multipart/form-data">
        <div class="form-grid">
            <div class="form-group">
                <!-- Set at create time from the creator's profile; not editable here -->
                <label>Salesperson Name</label>
                <input type="text" value="<?= e($p['salesperson_name'] ?? '') ?>" readonly>
            </div>
            <div class="form-group">
                <label>Company Name <span class="required">*</span></label>
                <input type="text" name="company_name" required value="<?= e($p['company_name']) ?>">
            </div>
            <div class="form-group">
                <label>Contact Person <span class="required">*</span></label>
                <input type="text" name="contact_person" required value="<?= e($p['contact_person']) ?>">
            </div>

            <div class="form-group">
                <label>Designation</label>
                <?php render_select_with_add('designation', designation_options(), $p['designation'] ?? '', [
                    'help' => 'Options are managed in Masters ? Dropdowns',
                ]); ?>
            </div>
            <div class="form-group">
                <label>Phone number <span class="required">*</span></label>
                <?php render_phone_input('mobile', $p['mobile'] ?? '', true); ?>
            </div>

            <div class="form-group">
                <label>Email ID</label>
                <input type="email" name="email" value="<?= e($p['email'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Business Type <span class="required">*</span></label>
                <?php render_select_with_add('business_type', business_types(), $p['business_type'], [
                    'required' => true,
                    'help' => 'Options are managed in Masters ? Dropdowns',
                ]); ?>
            </div>

            <div class="form-group">
                <label>Industry</label>
                <?php render_select_with_add('industry', industry_options(), $p['industry'] ?? '', [
                    'help' => 'Options are managed in Masters ? Dropdowns',
                ]); ?>
            </div>
            <div class="form-group">
                <label>Region</label>
                <?php render_select_with_add('region', region_options(), $p['region'] ?? '', [
                    'help' => 'Options are managed in Masters ? Dropdowns',
                ]); ?>
            </div>
            <div class="form-group">
                <label>Pincode</label>
                <?php render_input_with_help('pincode', [
                    'value' => $p['pincode'] ?? '',
                    'help' => '6-digit PIN code',
                    'placeholder' => 'e.g. 411001',
                ]); ?>
            </div>
            <div class="form-group">
                <label>City</label>
                <?php render_input_with_help('city', [
                    'value' => $p['city'] ?? '',
                    'help' => 'City where the customer operates',
                ]); ?>
            </div>

            <div class="form-group">
                <label>Service Requirement <span class="required">*</span></label>
                <?php render_select_with_add('service_required', service_required_options(), $p['service_required'], [
                    'required' => true,
                    'help' => 'Main service needed',
                ]); ?>
            </div>
            <?php
            $existingServiceFile = [
                'service_file_name' => $p['service_file_name'] ?? null,
                'service_file_path' => $p['service_file_path'] ?? null,
            ];
            render_transportation_type_box(
                (string) ($p['service_required'] ?? ''),
                $_POST['transportation_type'] ?? ($p['transportation_type'] ?? null),
                $existingServiceFile,
                (int) $p['id']
            );
            render_storage_type_box(
                (string) ($p['service_required'] ?? ''),
                $_POST['storage_type'] ?? ($p['storage_type'] ?? null),
                $existingServiceFile,
                (int) $p['id']
            );
            render_service_requirement_upload_box(
                (string) ($p['service_required'] ?? ''),
                $existingServiceFile
            );
            ?>
            <div class="form-group js-temp-next-row">
                <label>Temperature Requirement <span class="required">*</span></label>
                <?php render_select_with_add('temperature_requirement', temperature_options(), $p['temperature_requirement'], [
                    'required' => true,
                    'help' => 'Cold-chain temperature band',
                ]); ?>
            </div>

            <div class="form-group">
                <label>Estimated Monthly Business (?)</label>
                <?php render_input_with_help('estimated_monthly_business', [
                    'type' => 'number',
                    'step' => '0.01',
                    'value' => (string) ($p['estimated_monthly_business'] ?? ''),
                    'help' => 'Expected monthly revenue in rupees',
                ]); ?>
            </div>
            <div class="form-group">
                <label>Lead Source <span class="required">*</span></label>
                <?php render_select_with_add('lead_source', lead_source_options(), $p['lead_source'], [
                    'required' => true,
                    'help' => 'How this lead came in',
                ]); ?>
            </div>

            <div class="form-group">
                <label>Next Progression Date</label>
                <?php render_input_with_help('next_progression_date', [
                    'type' => 'date',
                    'value' => $p['next_progression_date'] ?? '',
                    'help' => 'When sales should call or meet next',
                ]); ?>
            </div>

            <div class="form-group">
                <label>Status</label>
                <?php if (prospect_status_locked((string) ($p['status'] ?? ''))): ?>
                    <input type="hidden" name="status" value="Completed">
                    <input type="text" value="Completed" readonly>
                    <small class="step-note">Locked — prospect is in Onboarding.</small>
                <?php else:
                    $editStatusOptions = can('prospects.delete')
                        ? array_merge(prospect_statuses(), ['Inactive'])
                        : prospect_statuses();
                    render_select_with_add('status', $editStatusOptions, $p['status'], [
                        'allow_add' => false,
                        'empty' => false,
                        'field_key' => '_prospect_status',
                        'help' => 'Open, Completed, Hold, or Lost' . (can('prospects.delete') ? ' (Inactive = soft delete)' : ''),
                    ]);
                endif; ?>
            </div>

            <div class="form-group full">
                <label>Requirement Details</label>
                <textarea name="requirement_details"><?= e($p['requirement_details'] ?? '') ?></textarea>
            </div>
            <div class="form-group full">
                <label>Remarks</label>
                <textarea name="remarks"><?= e($p['remarks'] ?? '') ?></textarea>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn">Update Prospect</button>
            <a class="btn btn-secondary" href="<?= e(base_url('modules/prospects/view.php?id=' . $id)) ?>">Cancel</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
