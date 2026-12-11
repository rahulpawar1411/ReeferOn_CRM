<?php
/**
 * Edit onboarding
 *
 * Fill GST/PAN/addresses and submit for Admin approval when ready.
 */
$pageTitle = "Let's Onboard";
$currentPage = 'onboarding';
require_once __DIR__ . '/../../includes/functions.php';
require_perm('onboarding.edit');
ensure_onboarding_customer_type_schema();
ensure_transportation_type_schema();
ensure_service_requirement_file_schema();
ensure_dropdown_options_schema();

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM onboarding WHERE id = ?');
$stmt->execute([$id]);
$o = $stmt->fetch();

if (!$o) {
    flash('error', 'Onboarding not found.');
    redirect(base_url('modules/onboarding/index.php'));
}

ensure_onboarding_documents($id);

$user = current_user();
$errors = [];

// Save draft or submit for Admin approval
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customer_name = trim($_POST['customer_name'] ?? '');
    $brand_name = trim($_POST['brand_name'] ?? '');
    $business_type = sanitize_option_value($_POST['business_type'] ?? '');
    $contact_person = trim($_POST['contact_person'] ?? '');
    $mobile = phone_digits($_POST['mobile'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $registered_address = trim($_POST['registered_address'] ?? '');
    $customer_type = sanitize_option_value($_POST['customer_type'] ?? '', 50);
    $customer_type_remark = trim($_POST['customer_type_remark'] ?? '');
    $billing_request = sanitize_option_value($_POST['billing_request'] ?? '', 50);
    $pod_requirement = sanitize_option_value($_POST['pod_requirement'] ?? '', 50);
    $invoice_requirement = sanitize_option_value($_POST['invoice_requirement'] ?? '', 50);
    $billing_remark = trim($_POST['billing_remark'] ?? '');
    $billing_address = trim($_POST['billing_address'] ?? '');
    $gstin = tax_id_clean($_POST['gstin'] ?? '');
    $pan = tax_id_clean($_POST['pan'] ?? '');
    // Service Requirement lives on Prospect only (copied at initiate; not edited here).
    $service_required = (string) ($o['service_required'] ?? '');
    $transportation_type = $o['transportation_type'] ?? null;
    $storage_type = $o['storage_type'] ?? null;
    $temperature_requirement = sanitize_option_value($_POST['temperature_requirement'] ?? '', 120);
    $vehicle_requirement = sanitize_option_value($_POST['vehicle_requirement'] ?? '', 50);
    $storage_requirement = sanitize_option_value($_POST['storage_requirement'] ?? '', 50);
    $origin = trim($_POST['origin'] ?? '');
    $destination = trim($_POST['destination'] ?? '');
    $estimated_monthly_volume = trim($_POST['estimated_monthly_volume'] ?? '');
    $business_start_date = trim($_POST['business_start_date'] ?? '');
    $commercial_reference = trim($_POST['commercial_reference'] ?? '');
    $payment_terms = trim($_POST['payment_terms'] ?? '');
    $credit_period = sanitize_option_value($_POST['credit_period'] ?? '', 50);
    $credit_limit = trim($_POST['credit_limit'] ?? '');
    $action = $_POST['action'] ?? 'save';
    // Approved / Rejected / In Approval only via Approvals — never from this form
    if ($action === 'submit') {
        $overall_status = 'Submitted';
    } elseif (in_array($o['overall_status'], ['Draft', 'Rejected', 'Cancelled'], true)) {
        $postedStatus = $_POST['overall_status'] ?? 'Draft';
        if (!in_array($postedStatus, ['Draft', 'Cancelled'], true)) {
            $errors[] = 'Invalid status.';
            $overall_status = $o['overall_status'];
        } else {
            $overall_status = $postedStatus;
        }
    } else {
        $overall_status = $o['overall_status'];
    }

    if ($customer_name === '') $errors[] = 'Customer Name is required.';
    if ($contact_person === '') $errors[] = 'Contact Person is required.';
    $phoneErr = phone_error($mobile, true);
    if ($phoneErr) $errors[] = $phoneErr;
    foreach ([
        option_value_error($business_type, business_types(), 'Business Type', true, $o['business_type'] ?? null, 'business_type'),
        option_value_error($temperature_requirement, temperature_options(), 'Temperature', true, $o['temperature_requirement'] ?? null, 'temperature_requirement'),
        option_value_error($vehicle_requirement, vehicle_requirements(), 'Vehicle Requirement', false, $o['vehicle_requirement'] ?? null, 'vehicle_requirement'),
        option_value_error($storage_requirement, storage_requirements(), 'Storage Requirement', false, $o['storage_requirement'] ?? null, 'storage_requirement'),
        option_value_error($credit_period, credit_period_options(), 'Credit Period', false, $o['credit_period'] ?? null, 'credit_period'),
        option_value_error($customer_type, customer_type_options(), 'Customer Type', false, $o['customer_type'] ?? null),
        option_value_error($billing_request, billing_request_options(), 'Billing Request', false, $o['billing_request'] ?? null),
        option_value_error($pod_requirement, copy_requirement_options(), 'POD Requirement', false, $o['pod_requirement'] ?? null),
        option_value_error($invoice_requirement, copy_requirement_options(), 'Invoice Requirement', false, $o['invoice_requirement'] ?? null),
    ] as $optErr) {
        if ($optErr) $errors[] = $optErr;
    }
    $serviceFileMeta = [
        'name' => $o['service_file_name'] ?? null,
        'path' => $o['service_file_path'] ?? null,
        'size' => $o['service_file_size'] ?? null,
        'mime' => $o['service_file_mime'] ?? null,
    ];
    if ($customer_type !== 'Other') {
        $customer_type_remark = '';
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email.';
    if ($credit_limit !== '' && !is_numeric($credit_limit)) $errors[] = 'Credit limit must be a number.';
    $gstinDraftErr = gstin_error($gstin, false);
    if ($gstinDraftErr) $errors[] = $gstinDraftErr;
    $panDraftErr = pan_error($pan, false);
    if ($panDraftErr) $errors[] = $panDraftErr;
    if (!$errors) {
        [$agrOk, $agrErr] = process_onboarding_agreement_upload(
            $id,
            (string) $o['onboarding_id'],
            (int) $user['id'],
            (string) ($user['name'] ?? '')
        );
        if (!$agrOk) {
            $errors[] = $agrErr ?: 'Agreement upload failed.';
        }
    }

    if ($action === 'submit') {
        if (!in_array($o['overall_status'], ['Draft', 'Rejected', 'Cancelled'], true)) {
            $errors[] = 'This onboarding cannot be submitted from its current status.';
        }
        if ($gstin === '') $errors[] = 'GSTIN is required.';
        if ($registered_address === '') $errors[] = 'Registered Address is required before submit.';
        if ($customer_type === '') $errors[] = 'Customer Type is required before submit.';
        if ($customer_type === 'Other' && $customer_type_remark === '') {
            $errors[] = 'Enter a remark for Customer Type Other before submit.';
        }
        if ($billing_request === '') $errors[] = 'Billing Request is required before submit.';
        if ($pod_requirement === '') $errors[] = 'POD Requirement is required before submit.';
        if ($invoice_requirement === '') $errors[] = 'Invoice Requirement is required before submit.';
        if ($pan === '') $errors[] = 'PAN is required.';
        // Every document must be Received (with file) or Not Applicable
        foreach (onboarding_doc_submit_errors($id) as $docErr) {
            $errors[] = $docErr;
        }
    }

    if (!$errors) {
        try {
            $wasRejected = ($o['overall_status'] === 'Rejected');

            $upd = db()->prepare(
                "UPDATE onboarding SET
                    customer_name=?, brand_name=?, business_type=?, contact_person=?, mobile=?, email=?,
                    registered_address=?, customer_type=?, customer_type_remark=?, billing_request=?, pod_requirement=?, invoice_requirement=?, billing_remark=?, billing_address=?, gstin=?, pan=?,
                    service_required=?, transportation_type=?, storage_type=?, temperature_requirement=?, vehicle_requirement=?, storage_requirement=?,
                    origin=?, destination=?, estimated_monthly_volume=?, business_start_date=?,
                    commercial_reference=?, payment_terms=?, credit_period=?, credit_limit=?,
                    service_file_name=?, service_file_path=?, service_file_size=?, service_file_mime=?,
                    overall_status=?, updated_by=?
                 WHERE id=?"
            );
            $upd->execute([
                $customer_name,
                $brand_name !== '' ? $brand_name : null,
                $business_type,
                $contact_person,
                $mobile,
                $email !== '' ? $email : null,
                $registered_address !== '' ? $registered_address : null,
                $customer_type !== '' ? $customer_type : null,
                $customer_type_remark !== '' ? $customer_type_remark : null,
                $billing_request !== '' ? $billing_request : null,
                $pod_requirement !== '' ? $pod_requirement : null,
                $invoice_requirement !== '' ? $invoice_requirement : null,
                $billing_remark !== '' ? $billing_remark : null,
                $billing_address !== '' ? $billing_address : null,
                $gstin !== '' ? $gstin : null,
                $pan !== '' ? $pan : null,
                $service_required,
                $transportation_type,
                $storage_type,
                $temperature_requirement,
                $vehicle_requirement !== '' ? $vehicle_requirement : null,
                $storage_requirement !== '' ? $storage_requirement : null,
                $origin !== '' ? $origin : null,
                $destination !== '' ? $destination : null,
                $estimated_monthly_volume !== '' ? $estimated_monthly_volume : null,
                $business_start_date !== '' ? $business_start_date : null,
                $commercial_reference !== '' ? $commercial_reference : null,
                $payment_terms !== '' ? $payment_terms : null,
                $credit_period !== '' ? $credit_period : null,
                $credit_limit !== '' ? $credit_limit : null,
                $serviceFileMeta['name'] ?? null,
                $serviceFileMeta['path'] ?? null,
                $serviceFileMeta['size'] ?? null,
                $serviceFileMeta['mime'] ?? null,
                $overall_status,
                $user['id'],
                $id,
            ]);

            if ($action === 'submit' && $wasRejected) {
                reset_onboarding_approvals($id);
            }

            write_audit('onboarding', $o['onboarding_id'], $action === 'submit' ? 'SUBMIT' : 'UPDATE', $o['overall_status'], $overall_status);

            if ($action === 'submit') {
                create_notification(
                    'Admin Approval Pending',
                    'Admin Approval Pending',
                    $o['onboarding_id'] . ' – ' . $customer_name . ' submitted for approval.',
                    base_url('modules/approvals/index.php'),
                    'onboarding',
                    $o['onboarding_id']
                );
            }

            flash(
                'success',
                $action === 'submit'
                    ? 'Onboarding submitted for Admin approval.'
                    : 'Onboarding saved.',
                'edit'
            );
            redirect(base_url('modules/onboarding/view.php?id=' . $id));
        } catch (Throwable $e) {
            $errors[] = 'Could not save: ' . $e->getMessage();
        }
    }

    $o = array_merge($o, $_POST);
}

$docStmt = db()->prepare('SELECT * FROM onboarding_documents WHERE onboarding_pk = ? ORDER BY id');
$docStmt->execute([$id]);
$documents = $docStmt->fetchAll();
$agreementDoc = null;
foreach ($documents as $d) {
    if (($d['doc_type'] ?? '') === 'Customer Agreement') {
        $agreementDoc = $d;
        break;
    }
}

$pageTitle = "Let's Onboard – " . $o['onboarding_id'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <h2>Let's Onboard</h2>
    <p class="step-note"><strong>Step 3 – Let's Onboard:</strong> Fill GST, PAN, addresses and other details. Upload documents in the <em>Documents</em> section below. Every document must be <strong>Received</strong> (file uploaded) or <strong>Not Applicable</strong> before <em>Submit for Admin Approval</em>.</p>
    <p>
        ID <strong><?= e($o['onboarding_id']) ?></strong> |
        Prospect <a href="<?= e(base_url('modules/prospects/view.php?id=' . $o['prospect_pk'])) ?>"><?= e($o['prospect_id']) ?></a>
    </p>

    <?php if ($errors): ?>
        <div class="alert alert-error">
            <?php foreach ($errors as $err): ?>
                <div><?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="" enctype="multipart/form-data">
        <h3>Customer Information</h3>
        <div class="form-grid">
            <div class="form-group">
                <label>Customer Name <span class="required">*</span></label>
                <input type="text" name="customer_name" required value="<?= e($o['customer_name']) ?>">
            </div>
            <div class="form-group">
                <label>Brand Name</label>
                <input type="text" name="brand_name" value="<?= e($o['brand_name'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Business Type <span class="required">*</span></label>
                <?php render_select_with_add('business_type', business_types(), $o['business_type'], [
                    'required' => true,
                    'help' => 'Options are managed in Masters → Dropdowns',
                ]); ?>
            </div>
            <div class="form-group">
                <label>Contact Person <span class="required">*</span></label>
                <input type="text" name="contact_person" required value="<?= e($o['contact_person']) ?>">
            </div>
            <div class="form-group">
                <label>Phone number <span class="required">*</span></label>
                <?php render_phone_input('mobile', $o['mobile'] ?? '', true); ?>
            </div>
            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" value="<?= e($o['email'] ?? '') ?>">
            </div>
            <div class="form-group full">
                <label>Registered Address <span class="required">*</span></label>
                <textarea name="registered_address" data-required-on-submit="1"><?= e($o['registered_address'] ?? '') ?></textarea>
            </div>
            <div class="form-group">
                <label>Customer Type <span class="required">*</span></label>
                <?php
                $customerTypeVal = (string) ($o['customer_type'] ?? '');
                render_select_with_add('customer_type', customer_type_options(), $customerTypeVal, [
                    'allow_add' => false,
                    'field_key' => '_customer_type',
                    'id' => 'customer_type',
                    'data-required-on-submit' => true,
                ]);
                ?>
            </div>
            <div class="form-group js-customer-type-remark" <?= $customerTypeVal === 'Other' ? '' : 'hidden' ?>>
                <label>Customer Type Remark <span class="required">*</span></label>
                <input type="text" name="customer_type_remark" maxlength="250"
                       data-required-on-submit-if="customer_type=Other"
                       value="<?= e($o['customer_type_remark'] ?? '') ?>"
                       placeholder="Type customer type remark">
            </div>
            <div class="form-group">
                <label>Billing Request <span class="required">*</span></label>
                <?php render_select_with_add('billing_request', billing_request_options(), $o['billing_request'] ?? '', [
                    'allow_add' => false,
                    'data-required-on-submit' => true,
                ]); ?>
            </div>
            <div class="form-group">
                <label>POD Requirement <span class="required">*</span></label>
                <?php render_select_with_add('pod_requirement', copy_requirement_options(), $o['pod_requirement'] ?? '', [
                    'allow_add' => false,
                    'field_key' => '_pod_requirement',
                    'data-required-on-submit' => true,
                ]); ?>
            </div>
            <div class="form-group">
                <label>Invoice Requirement <span class="required">*</span></label>
                <?php render_select_with_add('invoice_requirement', copy_requirement_options(), $o['invoice_requirement'] ?? '', [
                    'allow_add' => false,
                    'field_key' => '_invoice_requirement',
                    'data-required-on-submit' => true,
                ]); ?>
            </div>
            <div class="form-group">
                <label>Billing Remark</label>
                <input type="text" name="billing_remark" maxlength="250" value="<?= e($o['billing_remark'] ?? '') ?>" placeholder="Short remark">
            </div>
            <div class="form-group full">
                <label>Billing Address</label>
                <textarea name="billing_address"><?= e($o['billing_address'] ?? '') ?></textarea>
            </div>
            <div class="form-group">
                <label>GSTIN <span class="required">*</span></label>
                <input type="text" name="gstin" class="js-gstin" maxlength="15" minlength="15" size="15"
                       data-required-on-submit="1"
                       pattern="[0-9]{2}[A-Za-z]{5}[0-9]{4}[A-Za-z][0-9A-Za-z]Z[0-9A-Za-z]"
                       title="2 digits, 5 letters, 4 digits, letter, alphanumeric, Z, alphanumeric"
                       value="<?= e($o['gstin'] ?? '') ?>" autocomplete="off" style="text-transform:uppercase"
                       placeholder="22AAAAA0000A1Z5">
            </div>
            <div class="form-group">
                <label>PAN <span class="required">*</span></label>
                <input type="text" name="pan" class="js-pan" maxlength="10" minlength="10" size="10"
                       data-required-on-submit="1"
                       pattern="[A-Za-z]{5}[0-9]{4}[A-Za-z]" title="5 letters, 4 digits, 1 letter"
                       value="<?= e($o['pan'] ?? '') ?>" autocomplete="off" style="text-transform:uppercase"
                       placeholder="AAAAA9999A">
            </div>
        </div>

        <h3>Business / Service</h3>
        <div class="form-grid">
            <div class="form-group js-temp-next-row">
                <label>Temperature Requirement <span class="required">*</span></label>
                <?php render_select_with_add('temperature_requirement', temperature_options(), $o['temperature_requirement'], [
                    'required' => true,
                    'help' => 'Cold-chain temperature',
                ]); ?>
            </div>
            <div class="form-group">
                <label>Agreement <span class="muted">(PDF / JPG / PNG, max 5 MB)</span></label>
                <input type="file" name="agreement_file" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*">
                <?php if ($agreementDoc && !empty($agreementDoc['file_path'])): ?>
                    <div class="service-file-actions" style="margin-top:8px;align-items:center;gap:8px;flex-wrap:wrap">
                        <span class="badge"><?= e((string) ($agreementDoc['status'] ?? 'Pending')) ?></span>
                        <strong style="max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= e((string) ($agreementDoc['file_name'] ?? '')) ?>">
                            <?= e((string) ($agreementDoc['file_name'] ?? 'Agreement')) ?>
                        </strong>
                        <a class="btn btn-secondary btn-sm" href="<?= e(base_url('modules/onboarding/download.php?id=' . (int) $agreementDoc['id'])) ?>" target="_blank" rel="noopener">View</a>
                        <a class="btn btn-secondary btn-sm" href="<?= e(base_url('modules/onboarding/download.php?id=' . (int) $agreementDoc['id'] . '&mode=download')) ?>">Download</a>
                    </div>
                <?php endif; ?>
            </div>
            <div class="form-group">
                <label>Vehicle Requirement</label>
                <?php render_select_with_add('vehicle_requirement', vehicle_requirements(), $o['vehicle_requirement'] ?? '', [
                    'help' => 'Adhoc or Dedicate (Fixed Basis)',
                ]); ?>
            </div>
            <div class="form-group">
                <label>Storage Requirement</label>
                <?php render_select_with_add('storage_requirement', storage_requirements(), $o['storage_requirement'] ?? '', [
                    'help' => 'Storage type',
                ]); ?>
            </div>
            <div class="form-group">
                <label>Origin</label>
                <input type="text" name="origin" value="<?= e($o['origin'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Destination</label>
                <input type="text" name="destination" value="<?= e($o['destination'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Estimated Monthly Volume</label>
                <input type="text" name="estimated_monthly_volume" value="<?= e($o['estimated_monthly_volume'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Business Start Date</label>
                <input type="date" name="business_start_date" value="<?= e($o['business_start_date'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Commercial Reference</label>
                <input type="text" name="commercial_reference" value="<?= e($o['commercial_reference'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Payment Terms</label>
                <input type="text" name="payment_terms" placeholder="e.g. 30 days" value="<?= e($o['payment_terms'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Credit Period</label>
                <?php render_select_with_add('credit_period', credit_period_options(), $o['credit_period'] ?? '', [
                    'help' => 'Options are managed in Masters → Dropdowns',
                ]); ?>
            </div>
            <div class="form-group">
                <label>Credit Limit (₹)</label>
                <input type="number" step="0.01" name="credit_limit" value="<?= e($o['credit_limit'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Status</label>
                <?php if (in_array($o['overall_status'], ['Draft', 'Rejected', 'Cancelled'], true)): ?>
                    <select name="overall_status">
                        <?php foreach (['Draft', 'Cancelled'] as $s): ?>
                            <option value="<?= e($s) ?>" <?= ($o['overall_status'] === $s || ($o['overall_status'] === 'Rejected' && $s === 'Draft')) ? 'selected' : '' ?>><?= e($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($o['overall_status'] === 'Rejected'): ?>
                        <small class="step-note">Currently Rejected — save as Draft or Cancelled, or submit again.</small>
                    <?php endif; ?>
                <?php else: ?>
                    <input type="text" value="<?= e($o['overall_status']) ?>" disabled>
                    <small class="step-note">Approval statuses change only from Approvals.</small>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" name="action" value="save" class="btn">Save Draft</button>
            <button type="submit" name="action" value="submit" class="btn">Submit for Admin Approval</button>
            <a class="btn btn-secondary" href="<?= e(base_url('modules/onboarding/view.php?id=' . $id)) ?>">Cancel</a>
        </div>
    </form>
</div>

<div class="card">
    <h2>Documents</h2>
    <p class="step-note">Upload or update GST, PAN, and Agreement here (PDF/JPG, max 5 MB). Set each to <strong>Received</strong> or <strong>Not Applicable</strong> before submit.</p>
    <?php if (!$documents): ?>
        <div class="empty">No document rows yet.</div>
    <?php else: ?>
        <table class="data">
            <thead>
            <tr>
                <th>Document</th>
                <th>Status</th>
                <th>File</th>
                <th>Uploaded</th>
                <th>Action</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($documents as $d): ?>
                <tr>
                    <td><?= e(onboarding_doc_label((string) $d['doc_type'])) ?></td>
                    <td><span class="badge"><?= e($d['status']) ?></span></td>
                    <td>
                        <?php if (!empty($d['file_path'])): ?>
                            <?= e($d['file_name']) ?>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                    <td><?= e($d['uploaded_by_name'] ?? '-') ?><?= !empty($d['updated_at']) ? ' / ' . e($d['updated_at']) : '' ?></td>
                    <td>
                        <?php if (!empty($d['file_path'])): ?>
                            <a href="<?= e(base_url('modules/onboarding/download.php?id=' . $d['id'])) ?>" target="_blank" rel="noopener">View</a>
                            ·
                            <a href="<?= e(base_url('modules/onboarding/download.php?id=' . $d['id'] . '&mode=download')) ?>">Download</a>
                            ·
                        <?php endif; ?>
                        <a href="<?= e(base_url('modules/onboarding/upload.php?id=' . $d['id'])) ?>">Upload / Update</a>
                        <?php if (can('onboarding.delete_docs') && !empty($d['file_path']) && $o['overall_status'] !== 'Approved'): ?>
                            ·
                            <a class="link-danger" href="<?= e(base_url('modules/onboarding/delete_doc.php?id=' . $d['id'])) ?>">Clear</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
