<?php
/**
 * ReeferON CRM – Shared helper functions
 *
 * This file is used by almost every page.
 * It gives you: URLs, phone helpers, flash messages, IDs, audit logs,
 * pipeline/onboarding helpers, search, pagination, and Excel export.
 *
 * Tip for developers: search for "SECTION:" to jump between parts.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/auth.php';

// =============================================================================
// SECTION: URLs and safe HTML
// =============================================================================

/**
 * Build a full app path, e.g. base_url('login.php') → /CRM/login.php
 * Works even when the page is deep inside /modules/...
 */
function base_url(string $path = ''): string
{
    static $base = null;

    if ($base === null) {
        $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
        $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');

        if ($docRoot && $appRoot && str_starts_with($appRoot, $docRoot)) {
            $base = substr($appRoot, strlen($docRoot));
        } else {
            // CLI / fallback for WAMP folder name
            $base = '/CRM';
        }
        $base = rtrim(str_replace('\\', '/', $base), '/');
        if ($base === '') {
            $base = '/CRM';
        }
    }

    $path = ltrim($path, '/');
    if ($base === '') {
        return '/' . $path;
    }
    return $base . ($path !== '' ? '/' . $path : '');
}

/**
 * Fix stored links so they always open under /CRM.
 * Older demo seeds sometimes saved paths without the /CRM folder.
 */
function app_url(?string $url): string
{
    $url = trim((string) $url);
    if ($url === '') {
        return base_url('index.php');
    }
    if (preg_match('#^https?://#i', $url)) {
        return $url;
    }
    if (str_starts_with($url, '/CRM/') || $url === '/CRM') {
        return $url;
    }
    if (str_starts_with($url, '/modules/') || str_starts_with($url, 'modules/')) {
        return base_url(ltrim($url, '/'));
    }
    if (str_starts_with($url, '/')) {
        return base_url(ltrim($url, '/'));
    }
    return base_url($url);
}

/** Escape text before printing in HTML (stops XSS). */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// =============================================================================
// SECTION: Phone helpers (+91 India, exactly 10 digits)
// =============================================================================

/** Keep only digits; remove leading 91 or 0; max 10 digits. */
function phone_digits(?string $raw): string
{
    $digits = preg_replace('/\D+/', '', (string) $raw) ?? '';
    if (str_starts_with($digits, '91') && strlen($digits) >= 12) {
        $digits = substr($digits, 2);
    }
    if (str_starts_with($digits, '0') && strlen($digits) === 11) {
        $digits = substr($digits, 1);
    }
    return substr($digits, 0, 10);
}

/** Store as +91XXXXXXXXXX (or null if empty) */
function phone_store(?string $raw): ?string
{
    $digits = phone_digits($raw);
    return $digits === '' ? null : ('+91' . $digits);
}

/** Error message or null if OK */
function phone_error(?string $raw, bool $required = false): ?string
{
    $digits = phone_digits($raw);
    if ($digits === '') {
        return $required ? 'Phone number is required.' : null;
    }
    if (!preg_match('/^\d{10}$/', $digits)) {
        return 'Phone number must be exactly 10 digits.';
    }
    return null;
}

/** Normalize GSTIN / PAN to uppercase A–Z / 0–9 only. */
function tax_id_clean(?string $raw): string
{
    $v = strtoupper(trim((string) $raw));
    return preg_replace('/[^A-Z0-9]/', '', $v) ?? '';
}

/** GSTIN: exactly 15 characters (Indian). */
function gstin_error(?string $raw, bool $required = false): ?string
{
    $v = tax_id_clean($raw);
    if ($v === '') {
        return $required ? 'GSTIN is required.' : null;
    }
    if (strlen($v) !== 15) {
        return 'GSTIN must be exactly 15 characters.';
    }
    if (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $v)) {
        return 'GSTIN format is invalid.';
    }
    return null;
}

/** PAN: exactly 10 characters (Indian). */
function pan_error(?string $raw, bool $required = false): ?string
{
    $v = tax_id_clean($raw);
    if ($v === '') {
        return $required ? 'PAN is required.' : null;
    }
    if (strlen($v) !== 10) {
        return 'PAN must be exactly 10 characters.';
    }
    if (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $v)) {
        return 'PAN format is invalid.';
    }
    return null;
}

/** Render +91 phone input (10 digits only) */
function render_phone_input(string $name, ?string $value, bool $required = false, string $placeholder = '10-digit number', string $help = 'Enter 10-digit Indian mobile number'): void
{
    $digits = phone_digits($value);
    $req = $required ? ' required' : '';
    echo '<div class="phone-field">';
    echo '<span class="phone-code">+91</span>';
    echo '<input type="tel" class="js-phone-10" name="' . e($name) . '" value="' . e($digits) . '"'
        . $req . ' maxlength="10" inputmode="numeric" pattern="[0-9]{10}"'
        . ' placeholder="' . e($placeholder) . '" autocomplete="tel-national">';
    echo '</div>';
}

/**
 * Active users (helper kept for reports / future assignment screens).
 * Prospect create uses the logged-in user as salesperson (not a picker).
 */
function active_salespeople(): array
{
    try {
        return db()->query(
            "SELECT id, employee_name
             FROM users
             WHERE status = 'Active'
             ORDER BY employee_name ASC"
        )->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Look up a user as salesperson by id.
 * $anyStatus=true allows Inactive users (e.g. keep existing assignee on edit).
 */
function resolve_salesperson(?int $salespersonId, bool $anyStatus = false): ?array
{
    if (!$salespersonId) {
        return null;
    }
    $sql = $anyStatus
        ? "SELECT id, employee_name FROM users WHERE id = ? LIMIT 1"
        : "SELECT id, employee_name FROM users WHERE id = ? AND status = 'Active' LIMIT 1";
    $stmt = db()->prepare($sql);
    $stmt->execute([$salespersonId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['employee_name'],
    ];
}

/** Built-in Business Type options (editable in Masters → Dropdowns). */
function business_types(): array
{
    return [
        'Frozen',
        'Chiller',
        'Ambient',
        'Multi-Temperature (Frozen + Chiller + Ambient)',
        'Frozen + Chiller',
        'Chiller + Dry',
        'Frozen + Dry',
    ];
}

/** Starting Designation options (editable in Masters → Dropdowns). */
function designation_options(): array
{
    return [
        'CEO – Chief Executive Officer',
        'MD – Managing Director',
        'Director',
        'President',
        'VP – Vice President',
        'GM – General Manager',
        'DGM – Deputy General Manager',
        'AGM – Assistant General Manager',
        'Senior Manager',
        'Manager',
        'Deputy Manager',
        'Assistant Manager',
        'Team Leader',
        'Executive',
        'Assistant / Coordinator',
        'Other',
    ];
}

/** Starting Industry options (editable in Masters → Dropdowns). */
function industry_options(): array
{
    return [
        'FMCG (Fast-Moving Consumer Goods)',
        'Pharmaceuticals',
        'QSR (Quick Service Restaurants)',
        'Quick Commerce',
        'Manufacturing',
        'Food & Beverages',
        'Dairy & Ice Cream',
        'Chocolates & Confectionery',
        'Bakery & Frozen Foods',
        'Retail & Supermarkets',
        'E-commerce',
        'HoReCa (Hotels, Restaurants & Catering)',
        'Food Processing',
        'Agriculture & Fresh Produce',
        'Healthcare',
        '3PL (Third-Party Logistics)',
        'Industrial & Chemicals',
        'Others',
    ];
}

/** Starting Region options (editable in Masters → Dropdowns). */
function region_options(): array
{
    return ['West', 'East', 'South', 'North'];
}

/** Built-in Service Required options (editable in Masters → Dropdowns). */
function service_required_options(): array
{
    return [
        'Transportation',
        'Storage',
        '4PL Services',
        '3PL Services',
        'Supply Chain Consulting',
        'Other',
    ];
}

/** Sub-options shown when Service Requirement = Transportation. */
function transportation_type_options(): array
{
    return [
        'Primary Transportation',
        'Secondary Transportation',
        'Primary and Secondary Transportation',
    ];
}

/** Sub-options shown when Service Requirement = Storage. */
function storage_type_options(): array
{
    return [
        'Frozen Storage',
        'Chiller Storage',
        'Ambient Storage',
        'Frozen + Chiller Storage',
        'Frozen + Dry Storage',
        'Chiller + Dry Storage',
        'Frozen + Chiller + Dry Storage',
    ];
}

/** Ensure prospects + onboarding have transportation_type + storage_type columns. */
function ensure_transportation_type_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $pdo = db();
        foreach (['prospects', 'onboarding'] as $table) {
            $transportCol = $pdo->query("SHOW COLUMNS FROM `$table` LIKE 'transportation_type'")->fetch();
            if (!$transportCol) {
                $pdo->exec(
                    "ALTER TABLE `$table` ADD COLUMN transportation_type VARCHAR(100) DEFAULT NULL
                     AFTER service_required"
                );
            }
            $storageCol = $pdo->query("SHOW COLUMNS FROM `$table` LIKE 'storage_type'")->fetch();
            if (!$storageCol) {
                $hasTransport = (bool) $pdo->query("SHOW COLUMNS FROM `$table` LIKE 'transportation_type'")->fetch();
                $after = $hasTransport ? 'transportation_type' : 'service_required';
                $pdo->exec(
                    "ALTER TABLE `$table` ADD COLUMN storage_type VARCHAR(120) DEFAULT NULL
                     AFTER `$after`"
                );
            }
        }
    } catch (Throwable $e) {
        // Ignore during partial install
    }
}

/**
 * Read transportation_type from POST when service is Transportation.
 * Checkboxes may post as a single value or as transportation_type[].
 */
function parse_transportation_type_post(string $serviceRequired): ?string
{
    if ($serviceRequired !== 'Transportation') {
        return null;
    }
    $raw = $_POST['transportation_type'] ?? null;
    $picked = [];
    if (is_array($raw)) {
        foreach ($raw as $v) {
            $v = sanitize_option_value((string) $v, 100);
            if ($v !== '' && in_array($v, transportation_type_options(), true)) {
                $picked[] = $v;
            }
        }
    } else {
        $v = sanitize_option_value((string) $raw, 100);
        if ($v !== '' && in_array($v, transportation_type_options(), true)) {
            $picked[] = $v;
        }
    }
    $picked = array_values(array_unique($picked));
    if ($picked === []) {
        return null;
    }
    // Prefer the combined option if mixed with Primary/Secondary
    if (in_array('Primary and Secondary Transportation', $picked, true)) {
        return 'Primary and Secondary Transportation';
    }
    if (count($picked) === 2
        && in_array('Primary Transportation', $picked, true)
        && in_array('Secondary Transportation', $picked, true)
    ) {
        return 'Primary and Secondary Transportation';
    }
    return $picked[0];
}

/** Validation error when Transportation is selected but no subtype checkbox is ticked. */
function transportation_type_error(string $serviceRequired, ?string $transportationType): ?string
{
    if ($serviceRequired !== 'Transportation') {
        return null;
    }
    if ($transportationType === null || $transportationType === '') {
        return 'Select a Transportation type (Primary / Secondary / Both).';
    }
    if (!in_array($transportationType, transportation_type_options(), true)) {
        return 'Invalid Transportation type.';
    }
    return null;
}

/**
 * Checkbox panel under Service Requirement (visible only for Transportation).
 *
 * @param list<string>|string|null $selected
 * @param array{service_file_name?:?string,service_file_path?:?string}|null $existingFile
 */
function render_transportation_type_box(string $serviceRequired, $selected = null, ?array $existingFile = null, ?int $prospectPk = null): void
{
    $selectedList = [];
    if (is_array($selected)) {
        $selectedList = array_map('strval', $selected);
    } elseif ($selected !== null && trim((string) $selected) !== '') {
        $selectedList = [trim((string) $selected)];
    }
    $open = $serviceRequired === 'Transportation';
    echo '<div class="form-group full js-transportation-type-box service-sub-box"'
        . ($open ? '' : ' hidden') . '>';
    echo '<label>Transportation Type <span class="required">*</span></label>';
    echo '<div class="service-sub-checks">';
    foreach (transportation_type_options() as $opt) {
        $id = 'transport_type_' . substr(md5($opt), 0, 8);
        $checked = in_array($opt, $selectedList, true) ? ' checked' : '';
        echo '<label class="service-sub-check" for="' . e($id) . '">';
        echo '<input type="checkbox" id="' . e($id) . '" name="transportation_type[]" value="'
            . e($opt) . '" class="js-transportation-type-opt"' . $checked . '>';
        echo '<span>' . e($opt) . '</span>';
        echo '</label>';
    }
    echo '</div>';
    echo '<p class="step-note" style="margin:6px 0 0">Pick one Transportation type.</p>';
    echo '<div class="service-file-upload" data-service="Transportation">';
    echo '<label class="service-file-label">Transportation Requirement Form</label>';
    echo '<p class="step-note" style="margin:4px 0 8px">Download template, fill &amp; upload, and/or use Add More on the Requirement Form.</p>';
    echo '<div class="service-file-actions">';
    echo '<a class="btn btn-secondary btn-sm" href="' . e(base_url('modules/transportation_requirements/template.php')) . '">Download Template</a>';
    if ($prospectPk) {
        echo '<a class="btn btn-sm" href="' . e(base_url('modules/transportation_requirements/form.php?prospect_id=' . (int) $prospectPk)) . '">Open Requirement Form</a>';
    } else {
        echo '<span class="muted">Save the prospect first, then open the Requirement Form from Prospect View.</span>';
    }
    echo '</div>';
    echo '<input type="file" name="service_requirement_file" accept=".csv,.xls,.xlsx,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv">';
    $existingName = trim((string) ($existingFile['service_file_name'] ?? ''));
    $existingPath = trim((string) ($existingFile['service_file_path'] ?? ''));
    if ($existingName !== '' && $existingPath !== '') {
        echo '<p class="step-note" style="margin:8px 0 0">Current file: <strong>'
            . e($existingName) . '</strong>';
        echo ' — <a href="' . e(base_url('modules/prospects/download_service_file.php?path='
            . rawurlencode($existingPath))) . '">Download</a></p>';
    }
    echo '</div></div>';
}

/**
 * Read storage_type from POST when service is Storage.
 *
 * @return string|null
 */
function parse_storage_type_post(string $serviceRequired): ?string
{
    if ($serviceRequired !== 'Storage') {
        return null;
    }
    $raw = $_POST['storage_type'] ?? null;
    $picked = [];
    if (is_array($raw)) {
        foreach ($raw as $v) {
            $v = sanitize_option_value((string) $v, 120);
            if ($v !== '' && in_array($v, storage_type_options(), true)) {
                $picked[] = $v;
            }
        }
    } else {
        $v = sanitize_option_value((string) $raw, 120);
        if ($v !== '' && in_array($v, storage_type_options(), true)) {
            $picked[] = $v;
        }
    }
    $picked = array_values(array_unique($picked));
    return $picked[0] ?? null;
}

/** Validation error when Storage is selected but no subtype checkbox is ticked. */
function storage_type_error(string $serviceRequired, ?string $storageType): ?string
{
    if ($serviceRequired !== 'Storage') {
        return null;
    }
    if ($storageType === null || $storageType === '') {
        return 'Select a Storage & Temperature type.';
    }
    if (!in_array($storageType, storage_type_options(), true)) {
        return 'Invalid Storage type.';
    }
    return null;
}

/**
 * Checkbox panel under Service Requirement (visible only for Storage / Warehousing).
 *
 * @param list<string>|string|null $selected
 * @param array{service_file_name?:?string,service_file_path?:?string}|null $existingFile
 */
function render_storage_type_box(string $serviceRequired, $selected = null, ?array $existingFile = null, ?int $prospectPk = null): void
{
    $selectedList = [];
    if (is_array($selected)) {
        $selectedList = array_map('strval', $selected);
    } elseif ($selected !== null && trim((string) $selected) !== '') {
        $selectedList = [trim((string) $selected)];
    }
    $open = $serviceRequired === 'Storage';
    echo '<div class="form-group full js-storage-type-box service-sub-box"'
        . ($open ? '' : ' hidden') . '>';
    echo '<label>Storage &amp; Temperature <span class="required">*</span></label>';
    echo '<div class="service-sub-checks">';
    foreach (storage_type_options() as $opt) {
        $id = 'storage_type_' . substr(md5($opt), 0, 8);
        $checked = in_array($opt, $selectedList, true) ? ' checked' : '';
        echo '<label class="service-sub-check" for="' . e($id) . '">';
        echo '<input type="checkbox" id="' . e($id) . '" name="storage_type[]" value="'
            . e($opt) . '" class="js-storage-type-opt"' . $checked . '>';
        echo '<span>' . e($opt) . '</span>';
        echo '</label>';
    }
    echo '</div>';
    echo '<p class="step-note" style="margin:6px 0 0">Pick one Storage &amp; Temperature type.</p>';
    echo '<div class="service-file-upload" data-service="Storage">';
    echo '<label class="service-file-label">Storage / Warehousing Requirement Form</label>';
    echo '<p class="step-note" style="margin:4px 0 8px">Download template, fill &amp; upload, and/or use Add More on the Requirement Form.</p>';
    echo '<div class="service-file-actions">';
    echo '<a class="btn btn-secondary btn-sm" href="' . e(base_url('modules/storage_requirements/template.php')) . '">Download Template</a>';
    if ($prospectPk) {
        echo '<a class="btn btn-sm" href="' . e(base_url('modules/storage_requirements/form.php?prospect_id=' . (int) $prospectPk)) . '">Open Requirement Form</a>';
    } else {
        echo '<span class="muted">Save the prospect first, then open the Requirement Form from Prospect View.</span>';
    }
    echo '</div>';
    echo '<input type="file" name="service_requirement_file" accept=".csv,.xls,.xlsx,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv">';
    $existingName = trim((string) ($existingFile['service_file_name'] ?? ''));
    $existingPath = trim((string) ($existingFile['service_file_path'] ?? ''));
    if ($existingName !== '' && $existingPath !== '') {
        echo '<p class="step-note" style="margin:8px 0 0">Current file: <strong>'
            . e($existingName) . '</strong>';
        echo ' — <a href="' . e(base_url('modules/prospects/download_service_file.php?path='
            . rawurlencode($existingPath))) . '">Download</a></p>';
    }
    echo '</div></div>';
}

/** File-name slug for a Service Requirement template. */
function service_requirement_template_slug(string $serviceRequired): string
{
    return match ($serviceRequired) {
        'Transportation' => 'transportation',
        'Storage' => 'storage',
        '4PL Services' => '4pl_services',
        '3PL Services' => '3pl_services',
        'Supply Chain Consulting' => 'supply_chain_consulting',
        'Other' => 'other',
        default => 'other',
    };
}

/**
 * Absolute path to the downloadable template for a service (xlsx preferred, else csv).
 * Put your real templates in /templates/service_requirement/{slug}.xlsx or .csv
 */
function service_requirement_template_file(string $serviceRequired): ?string
{
    $slug = service_requirement_template_slug($serviceRequired);
    $base = dirname(__DIR__) . '/templates/service_requirement/' . $slug;
    foreach (['.xlsx', '.xls', '.csv'] as $ext) {
        $path = $base . $ext;
        if (is_file($path)) {
            return $path;
        }
    }
    return null;
}

/** Public download URL for the template matching the selected service. */
function service_requirement_template_url(string $serviceRequired): string
{
    return base_url(
        'modules/prospects/service_template.php?service=' . rawurlencode($serviceRequired)
    );
}

/** Ensure prospects + onboarding can store the uploaded service Excel/CSV. */
function ensure_service_requirement_file_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    ensure_transportation_type_schema();
    try {
        $pdo = db();
        foreach (['prospects', 'onboarding'] as $table) {
            $cols = [
                'service_file_name' => "VARCHAR(255) DEFAULT NULL",
                'service_file_path' => "VARCHAR(500) DEFAULT NULL",
                'service_file_size' => "INT UNSIGNED DEFAULT NULL",
                'service_file_mime' => "VARCHAR(120) DEFAULT NULL",
            ];
            foreach ($cols as $name => $def) {
                $exists = $pdo->query("SHOW COLUMNS FROM `$table` LIKE " . $pdo->quote($name))->fetch();
                if (!$exists) {
                    $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$name` $def");
                }
            }
        }
    } catch (Throwable $e) {
        // Ignore during partial install
    }
}

/**
 * Validate + move uploaded Excel/CSV for service requirement.
 * Returns [ok, error, meta] where meta has name/path/size/mime when ok.
 *
 * @return array{0:bool,1:?string,2:?array{name:string,path:string,size:int,mime:?string}}
 */
function process_service_requirement_upload(string $folderKey, array $existing = []): array
{
    $field = 'service_requirement_file';
    if (!isset($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        if (!empty($existing['service_file_path'])) {
            return [true, null, [
                'name' => (string) ($existing['service_file_name'] ?? ''),
                'path' => (string) $existing['service_file_path'],
                'size' => (int) ($existing['service_file_size'] ?? 0),
                'mime' => $existing['service_file_mime'] ?? null,
            ]];
        }
        return [true, null, null];
    }

    $file = $_FILES[$field];
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return [false, 'Service file upload failed (error ' . (int) $file['error'] . ').', null];
    }
    $maxBytes = 10 * 1024 * 1024; // 10 MB
    if (($file['size'] ?? 0) > $maxBytes) {
        return [false, 'Service file too large. Max 10 MB.', null];
    }
    $orig = (string) ($file['name'] ?? 'file');
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!in_array($ext, ['csv', 'xls', 'xlsx'], true)) {
        return [false, 'Upload Excel (.xlsx / .xls) or CSV only.', null];
    }

    $safeFolder = preg_replace('/[^A-Za-z0-9\-]/', '', $folderKey) ?: 'tmp';
    $dir = dirname(__DIR__) . '/uploads/service_requirement/' . $safeFolder;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return [false, 'Could not create upload folder.', null];
    }

    $safeBase = preg_replace('/[^A-Za-z0-9_\-]/', '_', pathinfo($orig, PATHINFO_FILENAME));
    $newName = $safeBase . '_' . time() . '.' . $ext;
    $dest = $dir . '/' . $newName;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return [false, 'Could not save uploaded service file.', null];
    }

    // Remove previous file if replaced
    if (!empty($existing['service_file_path'])) {
        $old = dirname(__DIR__) . '/' . ltrim((string) $existing['service_file_path'], '/');
        $root = realpath(dirname(__DIR__) . '/uploads/service_requirement');
        $oldReal = realpath($old);
        if ($root && $oldReal && str_starts_with($oldReal, $root) && is_file($oldReal)) {
            @unlink($oldReal);
        }
    }

    return [true, null, [
        'name' => $orig,
        'path' => 'uploads/service_requirement/' . $safeFolder . '/' . $newName,
        'size' => (int) $file['size'],
        'mime' => $file['type'] ?: null,
    ]];
}

/**
 * Download template + Excel/CSV upload controls (used inside subtype boxes).
 *
 * @param array{service_file_name?:?string,service_file_path?:?string}|null $existing
 */
function render_service_requirement_file_fields(string $serviceRequired, ?array $existing = null): void
{
    $tplUrl = service_requirement_template_url($serviceRequired);
    $hasTpl = service_requirement_template_file($serviceRequired) !== null;
    $existingName = trim((string) ($existing['service_file_name'] ?? ''));
    $existingPath = trim((string) ($existing['service_file_path'] ?? ''));

    $available = [];
    foreach (service_required_options() as $svc) {
        if (service_requirement_template_file($svc) !== null) {
            $available[] = $svc;
        }
    }

    echo '<div class="service-file-upload" data-service="' . e($serviceRequired) . '"'
        . ' data-template-services="' . e(implode('|', $available)) . '">';
    echo '<label class="service-file-label">Upload Excel / CSV</label>';
    echo '<p class="step-note" style="margin:4px 0 8px">Download the template for <strong class="js-service-template-name">'
        . e($serviceRequired) . '</strong>, fill it, then upload (.xlsx / .xls / .csv, max 10 MB).</p>';
    echo '<div class="service-file-actions">';
    // Always keep the link in DOM so JS can update it when Service Requirement changes.
    echo '<a class="btn btn-secondary btn-sm js-service-template-link" href="' . e($tplUrl) . '"'
        . ($hasTpl ? '' : ' hidden') . '>Download Template</a>';
    echo '<span class="muted js-service-template-missing"' . ($hasTpl ? ' hidden' : '') . '>'
        . 'Template not uploaded yet for this service.</span>';
    echo '</div>';
    echo '<input type="file" name="service_requirement_file" accept=".csv,.xls,.xlsx,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv">';
    if ($existingName !== '' && $existingPath !== '') {
        echo '<p class="step-note" style="margin:8px 0 0">Current file: <strong>'
            . e($existingName) . '</strong>';
        echo ' — <a href="' . e(base_url('modules/prospects/download_service_file.php?path='
            . rawurlencode($existingPath))) . '">Download</a></p>';
    }
    echo '</div>';
}

/**
 * Standalone upload box for Service Requirement values other than Transportation / Storage.
 *
 * @param array{service_file_name?:?string,service_file_path?:?string}|null $existing
 */
function render_service_requirement_upload_box(string $serviceRequired, ?array $existing = null): void
{
    $special = in_array($serviceRequired, ['Transportation', 'Storage'], true);
    $open = $serviceRequired !== '' && !$special;
    $forFields = ($serviceRequired !== '' && !$special) ? $serviceRequired : 'Other';
    echo '<div class="form-group full js-service-file-box service-sub-box"'
        . ($open ? '' : ' hidden') . '>';
    echo '<label>Service Requirement File</label>';
    render_service_requirement_file_fields($forFields, $existing);
    echo '</div>';
}

/** Built-in Lead Source options. */
function lead_source_options(): array
{
    return ['Reference', 'Website', 'Direct', 'LinkedIn', 'Other'];
}

/** Built-in temperature bands (editable in Masters → Dropdowns). */
function temperature_options(): array
{
    return [
        'Frozen',
        'Chiller',
        'Controlled Ambient',
        'Ambient',
        'Multi-Temperature',
        'Other',
    ];
}

/** Trim and shorten a posted dropdown option value. */
function sanitize_option_value(?string $value, int $maxLen = 100): string
{
    $v = trim((string) $value);
    $v = preg_replace('/\s+/', ' ', $v) ?? $v;
    if (mb_strlen($v) > $maxLen) {
        $v = mb_substr($v, 0, $maxLen);
    }
    return $v;
}

/** Ensure the dropdown_options table exists (custom values from Masters → Dropdowns). */
function ensure_dropdown_options_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        db()->exec(
            "CREATE TABLE IF NOT EXISTS dropdown_options (
              id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              field_key VARCHAR(80) NOT NULL,
              option_value VARCHAR(100) NOT NULL,
              reason_note VARCHAR(255) DEFAULT NULL,
              created_by INT UNSIGNED DEFAULT NULL,
              created_by_name VARCHAR(150) DEFAULT NULL,
              created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              UNIQUE KEY uq_dropdown_field_value (field_key, option_value),
              KEY idx_dropdown_field (field_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
        // Ignore during partial install
    }
    try {
        seed_dropdown_master_options();
    } catch (Throwable $e) {
        // Forms still fall back to the built-in list until seed succeeds
    }
}

/** Field keys that can store custom options in dropdown_options. */
function dropdown_option_field_keys(): array
{
    return [
        'business_type',
        'designation',
        'industry',
        'region',
        'service_required',
        'lead_source',
        'temperature_requirement',
        'vehicle_requirement',
        'storage_requirement',
        'credit_period',
    ];
}

/** Display labels for Masters → Dropdowns. */
function dropdown_option_field_labels(): array
{
    return [
        'business_type' => 'Business Type',
        'designation' => 'Designation',
        'industry' => 'Industry',
        'region' => 'Region',
        'service_required' => 'Service Requirement',
        'lead_source' => 'Lead Source',
        'temperature_requirement' => 'Temperature Requirement',
        'vehicle_requirement' => 'Vehicle Requirement',
        'storage_requirement' => 'Storage Requirement',
        'credit_period' => 'Credit Period',
    ];
}

/** Standard (built-in) options for a field key. */
function standard_options_for(string $fieldKey): array
{
    return match ($fieldKey) {
        'business_type' => business_types(),
        'designation' => designation_options(),
        'industry' => industry_options(),
        'region' => region_options(),
        'service_required' => service_required_options(),
        'lead_source' => lead_source_options(),
        'temperature_requirement' => temperature_options(),
        'vehicle_requirement' => vehicle_requirements(),
        'storage_requirement' => storage_requirements(),
        'credit_period' => credit_period_options(),
        default => [],
    };
}

/** Custom options saved in DB for one field. */
function custom_dropdown_options(string $fieldKey): array
{
    ensure_dropdown_options_schema();
    if (!in_array($fieldKey, dropdown_option_field_keys(), true)) {
        return [];
    }
    try {
        $stmt = db()->prepare(
            'SELECT option_value FROM dropdown_options WHERE field_key = ? ORDER BY option_value ASC'
        );
        $stmt->execute([$fieldKey]);
        return array_values(array_filter(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN))));
    } catch (Throwable $e) {
        return [];
    }
}

/** Custom option rows (id, value, note) for remove popup. */
function custom_dropdown_option_rows(string $fieldKey): array
{
    ensure_dropdown_options_schema();
    if (!in_array($fieldKey, dropdown_option_field_keys(), true)) {
        return [];
    }
    try {
        $stmt = db()->prepare(
            'SELECT id, option_value, reason_note, created_by_name, created_at
             FROM dropdown_options WHERE field_key = ? ORDER BY option_value ASC'
        );
        $stmt->execute([$fieldKey]);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/** True after the built-in list has been copied into Masters once. */
function dropdown_field_is_seeded(string $fieldKey): bool
{
    if (!in_array($fieldKey, dropdown_option_field_keys(), true)) {
        return false;
    }
    try {
        $stmt = db()->prepare('SELECT 1 FROM dropdown_option_seeds WHERE field_key = ?');
        $stmt->execute([$fieldKey]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Copy each built-in list into dropdown_options one time.
 * After that, Masters is the only list: rename and remove apply to every option.
 */
function seed_dropdown_master_options(): void
{
    $pdo = db();
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS dropdown_option_seeds (
          field_key VARCHAR(80) PRIMARY KEY,
          seeded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $seeded = $pdo->prepare('SELECT 1 FROM dropdown_option_seeds WHERE field_key = ?');
    $mark = $pdo->prepare('INSERT IGNORE INTO dropdown_option_seeds (field_key) VALUES (?)');
    $has = $pdo->prepare('SELECT id FROM dropdown_options WHERE field_key = ? AND option_value = ?');
    $ins = $pdo->prepare(
        'INSERT INTO dropdown_options (field_key, option_value, reason_note) VALUES (?, ?, ?)'
    );
    foreach (dropdown_option_field_keys() as $key) {
        $seeded->execute([$key]);
        if ($seeded->fetchColumn()) {
            continue;
        }
        foreach (standard_options_for($key) as $opt) {
            $has->execute([$key, $opt]);
            if (!$has->fetch()) {
                $ins->execute([$key, $opt, 'Starting option']);
            }
        }
        // Keep free-text values already on prospects so old records still match the list
        if ($key === 'designation' || $key === 'industry' || $key === 'region') {
            try {
                $existing = $pdo->query(
                    "SELECT DISTINCT `$key` AS v FROM prospects
                     WHERE `$key` IS NOT NULL AND TRIM(`$key`) <> ''"
                );
                foreach ($existing ?: [] as $row) {
                    $opt = sanitize_option_value((string) ($row['v'] ?? ''));
                    if ($opt === '') {
                        continue;
                    }
                    $has->execute([$key, $opt]);
                    if (!$has->fetch()) {
                        $ins->execute([$key, $opt, 'From existing prospect']);
                    }
                }
            } catch (Throwable $e) {
                // Prospects table may be missing during install
            }
        }
        $mark->execute([$key]);
    }
}

/** Options shown on forms. Seeded fields use the Masters list only. */
function merged_dropdown_options(string $fieldKey, array $standard = []): array
{
    if (dropdown_field_is_seeded($fieldKey)) {
        return custom_dropdown_options($fieldKey);
    }
    if ($standard === []) {
        $standard = standard_options_for($fieldKey);
    }
    $custom = custom_dropdown_options($fieldKey);
    return array_values(array_unique(array_merge($standard, $custom)));
}

/** Save a custom option (persists after refresh). */
function save_custom_dropdown_option(string $fieldKey, string $value, string $reason): array
{
    ensure_dropdown_options_schema();
    if (!in_array($fieldKey, dropdown_option_field_keys(), true)) {
        return ['ok' => false, 'error' => 'This field does not allow custom options.'];
    }
    $value = sanitize_option_value($value);
    $reason = sanitize_option_value($reason, 250);
    if ($value === '') {
        return ['ok' => false, 'error' => 'Enter the new option.'];
    }
    if ($reason === '') {
        return ['ok' => false, 'error' => 'Add a short note explaining why this option is needed.'];
    }
    $user = current_user();
    try {
        $pdo = db();
        $chk = $pdo->prepare('SELECT id FROM dropdown_options WHERE field_key = ? AND option_value = ?');
        $chk->execute([$fieldKey, $value]);
        if ($chk->fetch()) {
            return ['ok' => true, 'value' => $value, 'exists' => true];
        }
        $ins = $pdo->prepare(
            'INSERT INTO dropdown_options (field_key, option_value, reason_note, created_by, created_by_name)
             VALUES (?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $fieldKey,
            $value,
            $reason,
            $user['id'] ?: null,
            $user['name'] ?: null,
        ]);
        try {
            write_audit('dropdown_options', $fieldKey, 'CREATE', null, $value . ' | ' . $reason);
        } catch (Throwable $auditErr) {
            // Option already saved — do not fail the whole add
        }
        return ['ok' => true, 'value' => $value, 'exists' => false];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not save option: ' . $e->getMessage()];
    }
}

/** Remove any Masters dropdown option by id. */
function delete_custom_dropdown_option(int $id): array
{
    ensure_dropdown_options_schema();
    try {
        $stmt = db()->prepare('SELECT * FROM dropdown_options WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['ok' => false, 'error' => 'Custom option not found.'];
        }
        db()->prepare('DELETE FROM dropdown_options WHERE id = ?')->execute([$id]);
        try {
            write_audit(
                'dropdown_options',
                (string) $row['field_key'],
                'DELETE',
                (string) $row['option_value'],
                (string) ($row['reason_note'] ?? '')
            );
        } catch (Throwable $auditErr) {
            // Option already removed
        }
        return [
            'ok' => true,
            'field_key' => $row['field_key'],
            'value' => $row['option_value'],
        ];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not remove option: ' . $e->getMessage()];
    }
}

/** Rename any Masters dropdown option. */
function update_dropdown_option(int $id, string $value): array
{
    ensure_dropdown_options_schema();
    $value = sanitize_option_value($value);
    if ($value === '') {
        return ['ok' => false, 'error' => 'Enter the option name.'];
    }
    try {
        $stmt = db()->prepare('SELECT * FROM dropdown_options WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['ok' => false, 'error' => 'Option not found.'];
        }
        if ($value === (string) $row['option_value']) {
            return ['ok' => true, 'value' => $value, 'unchanged' => true];
        }
        $dup = db()->prepare(
            'SELECT id FROM dropdown_options WHERE field_key = ? AND option_value = ? AND id <> ?'
        );
        $dup->execute([$row['field_key'], $value, $id]);
        if ($dup->fetch()) {
            return ['ok' => false, 'error' => 'That option already exists.'];
        }
        db()->prepare('UPDATE dropdown_options SET option_value = ? WHERE id = ?')->execute([$value, $id]);
        try {
            write_audit(
                'dropdown_options',
                (string) $row['field_key'],
                'UPDATE',
                (string) $row['option_value'],
                $value
            );
        } catch (Throwable $auditErr) {
            // Name already saved
        }
        return ['ok' => true, 'value' => $value, 'unchanged' => false];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not update option: ' . $e->getMessage()];
    }
}

/**
 * Validate a dropdown value.
 * Accepts: built-in list, previously saved value on the record, or a custom Masters option.
 */
function option_value_error(
    string $value,
    array $standardOptions,
    string $label,
    bool $required = true,
    ?string $previous = null,
    ?string $fieldKey = null
): ?string {
    if ($value === '') {
        return $required ? ($label . ' is required.') : null;
    }
    // Masters list is editable. A removed built-in value is no longer valid,
    // except on the record that already has it.
    if ($fieldKey !== null && dropdown_field_is_seeded($fieldKey)) {
        if ($previous !== null && $value === $previous) {
            return null;
        }
        if (in_array($value, custom_dropdown_options($fieldKey), true)) {
            return null;
        }
        return 'Invalid ' . $label . '.';
    }
    if (in_array($value, $standardOptions, true)) {
        return null;
    }
    if ($previous !== null && $value === $previous) {
        return null;
    }
    if ($fieldKey !== null && in_array($value, custom_dropdown_options($fieldKey), true)) {
        return null;
    }
    return 'Invalid ' . $label . '.';
}

/**
 * Render a form select element.
 * Merges built-in options with custom values from Masters → Dropdowns when field_key is supported.
 * Function name is historical (the old + button on forms was removed).
 *
 * @param array{required?:bool,help?:string,empty?:string|false|null,allow_add?:bool,id?:string,field_key?:string} $attrs
 */
function render_select_with_add(string $name, array $options, ?string $selected = '', array $attrs = []): void
{
    $fieldKey = (string) ($attrs['field_key'] ?? $name);
    $standard = $options;
    if (in_array($fieldKey, dropdown_option_field_keys(), true)) {
        $options = merged_dropdown_options($fieldKey, $standard);
    }

    $selected = trim((string) ($selected ?? ''));
    $options = array_values(array_unique(array_filter(array_map('strval', $options), static fn($o) => $o !== '')));
    if ($selected !== '' && !in_array($selected, $options, true)) {
        $options[] = $selected;
    }

    $required = !empty($attrs['required']);
    $empty = array_key_exists('empty', $attrs) ? $attrs['empty'] : 'Select';
    $id = (string) ($attrs['id'] ?? $name);
    $reqAttr = $required ? ' required' : '';
    $extraAttr = '';
    if (!empty($attrs['data-required-on-submit'])) {
        $extraAttr .= ' data-required-on-submit="1"';
    }

    echo '<select id="' . e($id) . '" name="' . e($name) . '"' . $reqAttr . $extraAttr . '>';
    if ($empty !== false && $empty !== null) {
        echo '<option value="">' . e((string) $empty) . '</option>';
    }
    foreach ($options as $opt) {
        $sel = ($selected === $opt) ? ' selected' : '';
        echo '<option value="' . e($opt) . '"' . $sel . '>' . e($opt) . '</option>';
    }
    echo '</select>';
}

/**
 * Text / number / email / date / textarea with hover/focus help tip.
 *
 * @param array{type?:string,required?:bool,help?:string,placeholder?:string,step?:string,rows?:int,value?:string,readonly?:bool} $attrs
 */
function render_input_with_help(string $name, array $attrs = []): void
{
    $type = (string) ($attrs['type'] ?? 'text');
    $value = (string) ($attrs['value'] ?? '');
    $help = (string) ($attrs['help'] ?? '');
    $placeholder = (string) ($attrs['placeholder'] ?? '');
    $required = !empty($attrs['required']);
    $readonly = !empty($attrs['readonly']);
    $step = (string) ($attrs['step'] ?? '');
    $rows = (int) ($attrs['rows'] ?? 3);

    $phAttr = $placeholder !== '' ? ' placeholder="' . e($placeholder) . '"' : '';
    $reqAttr = $required ? ' required' : '';
    $roAttr = $readonly ? ' readonly' : '';
    $stepAttr = $step !== '' ? ' step="' . e($step) . '"' : '';

    if ($type === 'textarea') {
        echo '<textarea name="' . e($name) . '"' . $reqAttr . $roAttr . $phAttr
            . ' rows="' . max(2, $rows) . '">' . e($value) . '</textarea>';
        return;
    }

    echo '<input type="' . e($type) . '" name="' . e($name) . '" value="' . e($value) . '"'
        . $reqAttr . $roAttr . $phAttr . $stepAttr . '>';
}

// =============================================================================
// SECTION: Right-side filter drawer (Filters button on list pages)
// =============================================================================

/**
 * Start the filter drawer HTML.
 * Optional $liveSearch shows a search box beside the Filters button (types → list filters).
 *
 * @param array{name?:string,value?:string,placeholder?:string}|null $liveSearch
 */
function filter_flip_start(
    string $title = 'Filters',
    bool $active = false,
    string $resetUrl = '',
    string $leadingHtml = '',
    ?array $liveSearch = null
): void {
    static $n = 0;
    $n++;
    $id = 'filterFlip' . $n;
    $activeClass = $active ? ' has-active' : '';
    echo '<div class="filter-flip-bar">';
    echo '<div class="filter-flip-bar-left">' . $leadingHtml . '</div>';
    echo '<div class="filter-flip-bar-right">';
    if ($liveSearch !== null) {
        $sName = $liveSearch['name'] ?? 'q';
        $sVal = (string) ($liveSearch['value'] ?? '');
        $sPh = (string) ($liveSearch['placeholder'] ?? 'Search…');
        echo '<input type="search" class="filter-live-search js-live-search" name="' . e($sName) . '"'
            . ' value="' . e($sVal) . '" placeholder="' . e($sPh) . '"'
            . ' data-param="' . e($sName) . '" autocomplete="off">';
    }
    echo '<button type="button" class="btn btn-secondary js-filter-open' . $activeClass . '" data-filter-target="' . e($id) . '">';
    echo 'Filters' . ($active ? ' •' : '');
    echo '</button>';
    if ($resetUrl !== '') {
        echo ' <a class="btn btn-secondary" href="' . e($resetUrl) . '">Reset</a>';
    }
    echo '</div></div>';
    echo '<div class="filter-flip-backdrop js-filter-backdrop" data-filter-target="' . e($id) . '" hidden></div>';
    echo '<aside class="filter-flip" id="' . e($id) . '" aria-hidden="true">';
    echo '<div class="filter-flip-head">';
    echo '<h3>' . e($title) . '</h3>';
    echo '<button type="button" class="filter-flip-x js-filter-close" data-filter-target="' . e($id) . '" aria-label="Close">&times;</button>';
    echo '</div>';
    echo '<div class="filter-flip-body">';
}

/** Close the filter drawer HTML opened by filter_flip_start(). */
function filter_flip_end(): void
{
    echo '</div></aside>';
}

// =============================================================================
// SECTION: Redirect, flash messages, current logged-in user
// =============================================================================

/** Send the browser to another page and stop this script. */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/**
 * Save a one-time message for the next page.
 *
 * $action (optional): 'create' | 'edit' | 'delete' | 'activate' | 'login'
 * Toast titles: delete → "Inactive", activate → "Active", login → "Welcome".
 * Success + action → top-right toast.
 * $undo (optional): ['entity'=>'prospect|customer|user', 'id'=>N, 'to'=>'Active|Inactive', 'redirect'=>url]
 * When set, toast Undo really reverses soft status.
 */
function flash(string $type, string $message, ?string $action = null, ?array $undo = null): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $action = $action !== null ? strtolower(trim($action)) : null;
    if ($action !== null && !in_array($action, ['create', 'edit', 'delete', 'activate', 'login'], true)) {
        $action = null;
    }
    $payload = [
        'type' => $type,
        'message' => $message,
        'action' => $action,
    ];
    if (is_array($undo) && !empty($undo['entity']) && !empty($undo['id']) && !empty($undo['to'])) {
        $token = bin2hex(random_bytes(16));
        $_SESSION['toast_undo'] = [
            'token' => $token,
            'entity' => (string) $undo['entity'],
            'id' => (int) $undo['id'],
            'to' => (string) $undo['to'],
            'redirect' => (string) ($undo['redirect'] ?? ''),
            'expires' => time() + 120,
        ];
        $payload['undo'] = [
            'token' => $token,
            'api' => base_url('api/toast_undo.php'),
        ];
    } else {
        unset($_SESSION['toast_undo']);
    }
    $_SESSION['flash'] = $payload;
}

/** Read and clear the flash message (show once, then remove). */
function get_flash(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/** Return the logged-in user as a simple array (or Guest if not logged in). */
function current_user(): array
{
    $u = auth_user();
    if ($u) {
        return [
            'id' => (int) $u['id'],
            'name' => (string) $u['employee_name'],
            'user_id' => (string) $u['user_id'],
            'role_name' => (string) ($u['role_name'] ?? ''),
            'department' => (string) ($u['department'] ?? ''),
            'permissions' => $u['permissions'] ?? [],
        ];
    }

    // Not logged in – guest (pages should call require_login)
    return [
        'id' => 0,
        'name' => 'Guest',
        'user_id' => '',
        'role_name' => '',
        'department' => '',
        'permissions' => [],
    ];
}

// =============================================================================
// SECTION: Business IDs and audit log
// =============================================================================

/**
 * Make the next ID like REO-LEAD-0001 or REO-CUS-0001.
 * Uses a DB lock so two users cannot get the same number at the same time.
 */
function next_business_id(string $seqName): string
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare('SELECT prefix, next_number, pad_length FROM id_sequences WHERE seq_name = ? FOR UPDATE');
        $stmt->execute([$seqName]);
        $row = $stmt->fetch();

        if (!$row) {
            throw new RuntimeException('Sequence not found: ' . $seqName);
        }

        $number = (int) $row['next_number'];
        $code = $row['prefix'] . str_pad((string) $number, (int) $row['pad_length'], '0', STR_PAD_LEFT);

        $upd = $pdo->prepare('UPDATE id_sequences SET next_number = next_number + 1 WHERE seq_name = ?');
        $upd->execute([$seqName]);

        $pdo->commit();
        return $code;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Save who did what (shown later in Masters → Logs). */
function write_audit(string $module, string $recordId, string $action, ?string $oldValue, ?string $newValue): void
{
    $user = current_user();
    $stmt = db()->prepare(
        'INSERT INTO audit_logs (module, record_id, action, old_value, new_value, performed_by, performed_by_name)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $module,
        $recordId,
        $action,
        $oldValue,
        $newValue,
        $user['id'],
        $user['name'],
    ]);
}

// =============================================================================
// SECTION: Dropdown lists (stages, docs, statuses)
// =============================================================================

/** Format amount as Indian Rupees, e.g. ₹1,250.00 */
function format_money($amount): string
{
    if ($amount === null || $amount === '') {
        return '-';
    }
    return '₹' . number_format((float) $amount, 2);
}

/** CSS modifier class for status badges (Open / Completed / Hold / Lost / …). */
function status_badge_class(?string $status): string
{
    $key = strtolower(trim((string) $status));
    return match ($key) {
        'open' => 'badge-open',
        'completed' => 'badge-completed',
        'hold', 'on hold' => 'badge-hold',
        'lost' => 'badge-lost',
        'inactive', 'cancelled', 'rejected' => 'badge-inactive',
        'active', 'approved', 'received' => 'badge-active',
        'draft', 'pending', 'submitted', 'in approval' => 'badge-pending',
        default => '',
    };
}

require_once __DIR__ . '/transportation_requirements.php';
require_once __DIR__ . '/storage_requirements.php';

/** Colored status badge HTML. */
function status_badge(?string $status): string
{
    $label = $status !== null && $status !== '' ? $status : '-';
    $mod = status_badge_class($label);
    $class = 'badge' . ($mod !== '' ? ' ' . $mod : '');
    return '<span class="' . e($class) . '">' . e($label) . '</span>';
}

/** Prospect Status options (Open / Completed / Hold / Lost). Soft-delete uses Inactive separately. */
function prospect_statuses(): array
{
    return ['Open', 'Completed', 'Hold', 'Lost'];
}

/** @deprecated Use prospect_statuses() — kept for older call sites. */
function pipeline_stages(): array
{
    return prospect_statuses();
}

/**
 * All values prospects.status may already store (includes legacy Active/stage names).
 * Form dropdowns use prospect_statuses() only (+ Inactive for soft-delete).
 */
function allowed_prospect_statuses(): array
{
    return array_values(array_unique(array_merge(prospect_statuses(), [
        'Inactive',
        'Active',
        'New Prospect',
        'Generate Prospect',
        'Calling',
        'Meeting',
        'Proposal Sent',
        'Negotiation',
        'Commercial Sent',
        'Commercial Approved',
        'Onboarding',
        'Customer Activated',
        'On Hold',
        'Cancelled',
    ])));
}

/** @deprecated Use allowed_prospect_statuses(). */
function allowed_pipeline_stages(): array
{
    return allowed_prospect_statuses();
}

/** Map old pipeline_stage / Active labels onto the new status set. */
function normalize_prospect_status(string $value): string
{
    $v = trim($value);
    if ($v === '' || $v === 'Active' || $v === 'New Prospect' || $v === 'Generate Prospect') {
        return 'Open';
    }
    if ($v === 'On Hold') {
        return 'Hold';
    }
    if (in_array($v, ['Commercial Approved', 'Customer Activated', 'Onboarding'], true)) {
        return 'Completed';
    }
    if (in_array($v, prospect_statuses(), true) || $v === 'Inactive') {
        return $v;
    }
    // Unknown legacy stage → keep as Open so the row stays usable
    return 'Open';
}

/** SQL fragment: prospect row is not soft-deleted. */
function prospect_not_inactive_sql(string $column = 'status'): string
{
    return $column . " <> 'Inactive'";
}

/**
 * Ensure prospects.status stores Open / Completed / Hold / Lost / Inactive
 * and migrate legacy Active + pipeline_stage values into status.
 */
function ensure_prospect_status_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $pdo = db();
        $statusCol = $pdo->query("SHOW COLUMNS FROM prospects LIKE 'status'")->fetch();
        if ($statusCol) {
            $type = strtolower((string) ($statusCol['Type'] ?? ''));
            if (str_starts_with($type, 'enum(') || !str_starts_with($type, 'varchar')) {
                $pdo->exec("ALTER TABLE prospects MODIFY status VARCHAR(50) NOT NULL DEFAULT 'Open'");
            }
        }
        $stageCol = $pdo->query("SHOW COLUMNS FROM prospects LIKE 'pipeline_stage'")->fetch();
        if ($stageCol) {
            $type = strtolower((string) ($stageCol['Type'] ?? ''));
            if (str_starts_with($type, 'enum(')) {
                $pdo->exec("ALTER TABLE prospects MODIFY pipeline_stage VARCHAR(50) NOT NULL DEFAULT 'Open'");
            }
        }
        // One-time style migrate: Active/legacy stage → status from pipeline_stage
        $rows = $pdo->query(
            "SELECT id, status, pipeline_stage FROM prospects
             WHERE status IN ('Active','New Prospect','Generate Prospect','Calling','Meeting','Proposal Sent','Negotiation',
                              'Commercial Sent','Commercial Approved','Onboarding','Customer Activated',
                              'On Hold','Cancelled')
                OR (status NOT IN ('Open','Completed','Hold','Lost','Inactive') AND status <> '')"
        )->fetchAll();
        $upd = $pdo->prepare('UPDATE prospects SET status = ?, pipeline_stage = ? WHERE id = ?');
        foreach ($rows as $r) {
            $raw = (string) $r['status'];
            if ($raw === 'Active' || $raw === '') {
                $raw = (string) ($r['pipeline_stage'] ?? 'Open');
            }
            $norm = normalize_prospect_status($raw);
            $upd->execute([$norm, $norm, (int) $r['id']]);
        }
        // Keep pipeline_stage aligned for non-Inactive rows that already use new statuses
        $pdo->exec(
            "UPDATE prospects SET pipeline_stage = status
             WHERE status IN ('Open','Completed','Hold','Lost')
               AND (pipeline_stage IS NULL OR pipeline_stage <> status)"
        );
    } catch (Throwable $e) {
        // Ignore during partial install
    }
}

/** @deprecated Use ensure_prospect_status_schema(). */
function ensure_prospect_pipeline_schema(): void
{
    ensure_prospect_status_schema();
}

/** How the salesperson contacted the prospect. */
function interaction_types(): array
{
    return ['Phone Call', 'Email', 'Meeting', 'WhatsApp', 'Other'];
}

/** New Stage choices on Lead Progression (stored as status). */
function lead_progression_stages(): array
{
    return ['Open', 'Completed', 'Hold', 'Lost'];
}

/** Documents needed before Admin can approve onboarding. */
function onboarding_doc_types(): array
{
    return [
        'GST Certificate',
        'PAN Card',
        'Customer Agreement',
    ];
}

/** UI label for a document type (DB keeps Customer Agreement). */
function onboarding_doc_label(string $docType): string
{
    return match ($docType) {
        'Customer Agreement' => 'Agreement',
        default => $docType,
    };
}

/** Ensure every required document row exists for an onboarding. */
function ensure_onboarding_documents(int $onboardingPk): void
{
    if ($onboardingPk <= 0) {
        return;
    }
    try {
        $pdo = db();
        $has = $pdo->prepare(
            'SELECT 1 FROM onboarding_documents WHERE onboarding_pk = ? AND doc_type = ? LIMIT 1'
        );
        $ins = $pdo->prepare(
            "INSERT INTO onboarding_documents (onboarding_pk, doc_type, status) VALUES (?, ?, 'Pending')"
        );
        foreach (onboarding_doc_types() as $docType) {
            $has->execute([$onboardingPk, $docType]);
            if (!$has->fetchColumn()) {
                $ins->execute([$onboardingPk, $docType]);
            }
        }
    } catch (Throwable $e) {
        // Ignore during partial install
    }
}

/**
 * Save Agreement file onto the Customer Agreement document row.
 *
 * @return array{0:bool,1:?string}
 */
function process_onboarding_agreement_upload(int $onboardingPk, string $onboardingId, int $userId, string $userName): array
{
    $file = $_FILES['agreement_file'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [true, null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return [false, 'Agreement upload failed (error ' . (int) $file['error'] . ').'];
    }
    $maxBytes = 5 * 1024 * 1024;
    if (($file['size'] ?? 0) > $maxBytes) {
        return [false, 'Agreement file too large (max 5 MB).'];
    }
    $orig = (string) ($file['name'] ?? 'agreement');
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true)) {
        return [false, 'Agreement must be PDF, JPG, PNG, or WEBP.'];
    }

    ensure_onboarding_documents($onboardingPk);
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT id FROM onboarding_documents WHERE onboarding_pk = ? AND doc_type = 'Customer Agreement' LIMIT 1"
    );
    $stmt->execute([$onboardingPk]);
    $docId = (int) ($stmt->fetchColumn() ?: 0);
    if ($docId <= 0) {
        return [false, 'Agreement document row missing.'];
    }

    $safeOnb = preg_replace('/[^A-Za-z0-9\-]/', '', $onboardingId) ?: ('onb' . $onboardingPk);
    $dir = dirname(__DIR__) . '/uploads/documents/' . $safeOnb;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return [false, 'Could not create agreement upload folder.'];
    }
    $safeBase = preg_replace('/[^A-Za-z0-9_\-]/', '_', pathinfo($orig, PATHINFO_FILENAME)) ?: 'agreement';
    $newName = $safeBase . '_' . time() . '.' . $ext;
    $dest = $dir . '/' . $newName;
    if (!move_uploaded_file((string) $file['tmp_name'], $dest)) {
        return [false, 'Could not save agreement file.'];
    }
    $rel = 'uploads/documents/' . $safeOnb . '/' . $newName;

    $pdo->prepare(
        "UPDATE onboarding_documents SET
            file_name = ?, file_path = ?, file_size = ?, mime_type = ?,
            status = 'Received', uploaded_by = ?, uploaded_by_name = ?
         WHERE id = ?"
    )->execute([
        $orig,
        $rel,
        (int) $file['size'],
        $file['type'] ?: null,
        $userId,
        $userName,
        $docId,
    ]);
    write_audit('onboarding_documents', $onboardingId, 'UPLOAD', 'Customer Agreement', 'Received');
    return [true, null];
}

/**
 * Check if all onboarding docs are ready to submit to Admin.
 * Each doc must be "Received" (with file) or "Not Applicable".
 * Returns a list of problems; empty list means OK to submit.
 */
function onboarding_doc_submit_errors(int $onboardingPk): array
{
    $errors = [];
    $stmt = db()->prepare(
        'SELECT doc_type, status, file_path FROM onboarding_documents WHERE onboarding_pk = ? ORDER BY id'
    );
    $stmt->execute([$onboardingPk]);
    $docs = $stmt->fetchAll();

    if (!$docs) {
        return ['Upload required documents before submit (or mark Not Applicable).'];
    }

    $found = [];
    foreach ($docs as $d) {
        $found[$d['doc_type']] = true;
        $type = $d['doc_type'];
        $status = $d['status'];
        $hasFile = !empty($d['file_path']);

        if ($status === 'Not Applicable') {
            continue;
        }
        if ($status === 'Rejected') {
            $errors[] = $type . ' is Rejected — replace the file and set status to Received.';
            continue;
        }
        if ($status === 'Pending' || !$hasFile) {
            $errors[] = $type . ' must be Received (file uploaded) or Not Applicable.';
            continue;
        }
        if ($status === 'Received' && !$hasFile) {
            $errors[] = $type . ' is Received but file is missing — upload again.';
        }
    }

    foreach (onboarding_doc_types() as $requiredType) {
        if (empty($found[$requiredType])) {
            $errors[] = $requiredType . ' row missing — open Documents and refresh onboarding.';
        }
    }

    return $errors;
}

/** Vehicle body types for the prospect form popup. */
function vehicle_type_options(): array
{
    return ['8 Ft', '10 Ft', '14 Ft', '20 Ft'];
}

/** Capacity choices for a prospect vehicle row. */
function vehicle_capacity_options(): array
{
    return ['800 kg', '1.2 Ton', '2.5 Ton', '6 Ton'];
}

/**
 * Click-to-open option popup. Stores the choice in a hidden input.
 *
 * @param array{id?:string,placeholder?:string} $attrs
 */
function render_choice_popup(string $name, string $title, array $options, ?string $selected = '', array $attrs = []): void
{
    $selected = trim((string) ($selected ?? ''));
    $options = array_values(array_unique(array_filter(array_map('strval', $options), static fn($o) => $o !== '')));
    if ($selected !== '' && !in_array($selected, $options, true)) {
        $options[] = $selected;
    }
    $id = (string) ($attrs['id'] ?? $name);
    $placeholder = (string) ($attrs['placeholder'] ?? 'Select');
    $label = $selected !== '' ? $selected : $placeholder;

    echo '<div class="choice-field js-choice-field">';
    echo '<button type="button" class="choice-trigger js-choice-open" id="' . e($id) . '-btn" aria-haspopup="dialog">';
    echo '<span class="js-choice-label">' . e($label) . '</span>';
    echo '</button>';
    echo '<input type="hidden" name="' . e($name) . '" id="' . e($id) . '" value="' . e($selected) . '">';
    echo '<div class="choice-popup-backdrop js-choice-popup" hidden>';
    echo '<div class="choice-popup" role="dialog" aria-modal="true" aria-label="' . e($title) . '">';
    echo '<div class="choice-popup-head"><h2>' . e($title) . '</h2>';
    echo '<button type="button" class="choice-popup-x js-choice-close" aria-label="Close">&times;</button></div>';
    echo '<ul class="choice-popup-list">';
    $clearClass = $selected === '' ? ' is-selected' : '';
    echo '<li><button type="button" class="choice-option js-choice-option' . $clearClass . '" data-value="">' . e($placeholder) . '</button></li>';
    foreach ($options as $opt) {
        $selClass = $selected === $opt ? ' is-selected' : '';
        echo '<li><button type="button" class="choice-option js-choice-option' . $selClass . '" data-value="' . e($opt) . '">' . e($opt) . '</button></li>';
    }
    echo '</ul></div></div></div>';
}

/**
 * Rename Follow-ups → Lead Progression in DB (table, columns, role permissions).
 * Safe to call repeatedly.
 */
function ensure_lead_progression_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $pdo = db();
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $hasFollowups = in_array('followups', $tables, true);
        $hasLead = in_array('lead_progressions', $tables, true);

        if ($hasFollowups && !$hasLead) {
            $pdo->exec('RENAME TABLE followups TO lead_progressions');
            $hasLead = true;
            $hasFollowups = false;
        }

        if ($hasLead) {
            $cols = $pdo->query('SHOW COLUMNS FROM lead_progressions')->fetchAll(PDO::FETCH_COLUMN);
            if (in_array('followup_date', $cols, true) && !in_array('progression_date', $cols, true)) {
                $pdo->exec('ALTER TABLE lead_progressions CHANGE followup_date progression_date DATE NOT NULL');
            }
            if (in_array('next_followup_date', $cols, true) && !in_array('next_progression_date', $cols, true)) {
                $pdo->exec('ALTER TABLE lead_progressions CHANGE next_followup_date next_progression_date DATE DEFAULT NULL');
            }
            // New Stage options: Open, Completed, Hold, Lost (replace Cancelled)
            try {
                $pdo->exec("UPDATE lead_progressions SET status = 'Hold' WHERE status = 'Cancelled'");
            } catch (Throwable $e) {
                // ignore
            }
            $pdo->exec(
                "ALTER TABLE lead_progressions
                 MODIFY status VARCHAR(30) NOT NULL DEFAULT 'Open'"
            );
        } elseif (!$hasFollowups) {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS lead_progressions (
                  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                  prospect_pk INT UNSIGNED NOT NULL,
                  prospect_id VARCHAR(30) NOT NULL,
                  company_name VARCHAR(200) NOT NULL,
                  contact_person VARCHAR(150) NOT NULL,
                  progression_date DATE NOT NULL,
                  interaction_type VARCHAR(100) NOT NULL,
                  discussion_summary TEXT DEFAULT NULL,
                  next_progression_date DATE DEFAULT NULL,
                  remarks TEXT DEFAULT NULL,
                  status VARCHAR(30) NOT NULL DEFAULT 'Open',
                  created_by INT UNSIGNED NOT NULL,
                  created_by_name VARCHAR(150) NOT NULL,
                  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                  KEY idx_lead_prog_prospect (prospect_pk),
                  KEY idx_lead_prog_date (progression_date),
                  KEY idx_lead_prog_status (status),
                  KEY idx_lead_prog_next (next_progression_date),
                  CONSTRAINT fk_lead_prog_prospect FOREIGN KEY (prospect_pk) REFERENCES prospects(id) ON DELETE CASCADE,
                  CONSTRAINT fk_lead_prog_created_by FOREIGN KEY (created_by) REFERENCES users(id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        }

        $pCols = $pdo->query('SHOW COLUMNS FROM prospects')->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('next_followup_date', $pCols, true) && !in_array('next_progression_date', $pCols, true)) {
            $pdo->exec('ALTER TABLE prospects CHANGE next_followup_date next_progression_date DATE DEFAULT NULL');
        }

        // Role permission keys: followups.* → lead_progression.*
        $roles = $pdo->query('SELECT id, permissions_json FROM roles')->fetchAll();
        foreach ($roles as $role) {
            $json = (string) ($role['permissions_json'] ?? '');
            if ($json === '' || (strpos($json, 'followups.') === false && strpos($json, '"followups"') === false)) {
                continue;
            }
            $updated = str_replace(
                ['followups.view', 'followups.create', '"followups"'],
                ['lead_progression.view', 'lead_progression.create', '"lead_progression"'],
                $json
            );
            if ($updated !== $json) {
                $pdo->prepare('UPDATE roles SET permissions_json = ? WHERE id = ?')
                    ->execute([$updated, $role['id']]);
            }
        }

        try {
            $pdo->exec(
                "UPDATE notifications
                 SET related_module = 'lead_progression'
                 WHERE related_module = 'followups'"
            );
            $pdo->exec(
                "UPDATE audit_logs
                 SET module = 'lead_progression'
                 WHERE module = 'followups'"
            );
        } catch (Throwable $e) {
            // Optional tables / columns may differ
        }
    } catch (Throwable $e) {
        // Ignore during partial install
    }
}

/** Add Region and Pincode columns on prospects if missing. */
function ensure_prospect_location_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $pdo = db();
        $cols = $pdo->query('SHOW COLUMNS FROM prospects')->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('region', $cols, true)) {
            $pdo->exec('ALTER TABLE prospects ADD COLUMN region VARCHAR(100) DEFAULT NULL AFTER industry');
        }
        if (!in_array('pincode', $cols, true)) {
            $pdo->exec('ALTER TABLE prospects ADD COLUMN pincode VARCHAR(20) DEFAULT NULL AFTER region');
        }
    } catch (Throwable $e) {
        // Ignore during partial install
    }
}

/** Optional Indian PIN: blank allowed, otherwise 6 digits. */
function pincode_error(?string $raw, bool $required = false): ?string
{
    $pin = trim((string) $raw);
    if ($pin === '') {
        return $required ? 'Pincode is required.' : null;
    }
    if (!preg_match('/^\d{6}$/', $pin)) {
        return 'Pincode must be 6 digits.';
    }
    return null;
}

/** Extra vehicle lines on a prospect (Type, Capacity, Qty). */
function ensure_prospect_vehicles_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    db()->exec(
        "CREATE TABLE IF NOT EXISTS prospect_vehicles (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          prospect_pk INT UNSIGNED NOT NULL,
          vehicle_type VARCHAR(50) DEFAULT NULL,
          vehicle_capacity VARCHAR(50) DEFAULT NULL,
          vehicle_qty INT UNSIGNED DEFAULT NULL,
          sort_order INT UNSIGNED NOT NULL DEFAULT 0,
          added_by INT UNSIGNED DEFAULT NULL,
          added_by_name VARCHAR(150) DEFAULT NULL,
          added_at DATETIME DEFAULT NULL,
          KEY idx_prospect_vehicles_pk (prospect_pk),
          CONSTRAINT fk_prospect_vehicles_prospect FOREIGN KEY (prospect_pk) REFERENCES prospects(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $vehicleCols = db()->query('SHOW COLUMNS FROM prospect_vehicles')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('added_by', $vehicleCols, true)) {
        db()->exec('ALTER TABLE prospect_vehicles ADD COLUMN added_by INT UNSIGNED NULL AFTER sort_order');
    }
    if (!in_array('added_by_name', $vehicleCols, true)) {
        db()->exec('ALTER TABLE prospect_vehicles ADD COLUMN added_by_name VARCHAR(150) NULL AFTER added_by');
    }
    if (!in_array('added_at', $vehicleCols, true)) {
        db()->exec('ALTER TABLE prospect_vehicles ADD COLUMN added_at DATETIME NULL AFTER added_by_name');
    }
    // Copy the older single vehicle columns once, if they exist.
    $cols = db()->query('SHOW COLUMNS FROM prospects')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('vehicle_type', $cols, true)) {
        return;
    }
    db()->exec(
        "INSERT INTO prospect_vehicles (prospect_pk, vehicle_type, vehicle_capacity, vehicle_qty, sort_order)
         SELECT p.id, p.vehicle_type, p.vehicle_capacity, p.vehicle_qty, 0
         FROM prospects p
         WHERE (p.vehicle_type IS NOT NULL OR p.vehicle_capacity IS NOT NULL OR p.vehicle_qty IS NOT NULL)
           AND NOT EXISTS (SELECT 1 FROM prospect_vehicles v WHERE v.prospect_pk = p.id)"
    );
}

/** Rows posted from the Vehicle section, including blank lines. */
function prospect_vehicle_rows_from_post(): array
{
    $types = $_POST['vehicle_type'] ?? [];
    $caps = $_POST['vehicle_capacity'] ?? [];
    $qtys = $_POST['vehicle_qty'] ?? [];
    $ids = $_POST['vehicle_id'] ?? [];
    if (!is_array($types)) {
        $types = [$types];
    }
    if (!is_array($caps)) {
        $caps = [$caps];
    }
    if (!is_array($qtys)) {
        $qtys = [$qtys];
    }
    if (!is_array($ids)) {
        $ids = [$ids];
    }
    $count = max(count($types), count($caps), count($qtys), count($ids), 1);
    $rows = [];
    for ($i = 0; $i < $count; $i++) {
        $rows[] = [
            'vehicle_id' => (int) ($ids[$i] ?? 0),
            'vehicle_type' => sanitize_option_value((string) ($types[$i] ?? ''), 50),
            'vehicle_capacity' => sanitize_option_value((string) ($caps[$i] ?? ''), 50),
            'vehicle_qty' => trim((string) ($qtys[$i] ?? '')),
        ];
    }
    return $rows;
}

/** Drop completely empty vehicle lines before save. */
function prospect_vehicle_rows_to_save(array $rows): array
{
    $kept = [];
    foreach ($rows as $row) {
        if (($row['vehicle_type'] ?? '') === '' && ($row['vehicle_capacity'] ?? '') === '' && ($row['vehicle_qty'] ?? '') === '') {
            continue;
        }
        $kept[] = $row;
    }
    return $kept;
}

/** @return string[] */
function prospect_vehicle_row_errors(array $rows): array
{
    $errors = [];
    $hasType = false;
    foreach ($rows as $row) {
        if (($row['vehicle_type'] ?? '') !== '') {
            $hasType = true;
            break;
        }
    }
    if (!$hasType) {
        $errors[] = 'At least one vehicle is required.';
    }
    $filled = prospect_vehicle_rows_to_save($rows);
    if (count($filled) > 20) {
        $errors[] = 'You can add up to 20 vehicle rows.';
    }
    foreach ($rows as $i => $row) {
        if (($row['vehicle_type'] ?? '') === '' && ($row['vehicle_capacity'] ?? '') === '' && ($row['vehicle_qty'] ?? '') === '') {
            continue;
        }
        $label = 'Vehicle type on row ' . ($i + 1);
        $optErr = option_value_error((string) $row['vehicle_type'], vehicle_type_options(), $label, false);
        if ($optErr) {
            $errors[] = $optErr;
        }
        $capErr = option_value_error((string) $row['vehicle_capacity'], vehicle_capacity_options(), 'Capacity on row ' . ($i + 1), false);
        if ($capErr) {
            $errors[] = $capErr;
        }
        if (($row['vehicle_qty'] ?? '') !== '' && !preg_match('/^\d+$/', (string) $row['vehicle_qty'])) {
            $errors[] = 'Qty on row ' . ($i + 1) . ' must be a whole number.';
        }
    }
    return $errors;
}

function load_prospect_vehicles(int $prospectPk): array
{
    ensure_prospect_vehicles_schema();
    $stmt = db()->prepare(
        'SELECT id, vehicle_type, vehicle_capacity, vehicle_qty, added_by, added_by_name, added_at
         FROM prospect_vehicles WHERE prospect_pk = ? ORDER BY sort_order, id'
    );
    $stmt->execute([$prospectPk]);
    return $stmt->fetchAll() ?: [];
}

function save_prospect_vehicles(PDO $pdo, int $prospectPk, array $rows, int $userId, string $userName): void
{
    // DDL must not run inside an open transaction (MySQL would commit it early).
    if (!$pdo->inTransaction()) {
        ensure_prospect_vehicles_schema();
    }
    $existing = [];
    $prev = $pdo->prepare(
        'SELECT id, added_by, added_by_name, added_at FROM prospect_vehicles WHERE prospect_pk = ?'
    );
    $prev->execute([$prospectPk]);
    foreach ($prev->fetchAll() as $old) {
        $existing[(int) $old['id']] = $old;
    }
    $pdo->prepare('DELETE FROM prospect_vehicles WHERE prospect_pk = ?')->execute([$prospectPk]);
    $ins = $pdo->prepare(
        'INSERT INTO prospect_vehicles
            (prospect_pk, vehicle_type, vehicle_capacity, vehicle_qty, sort_order, added_by, added_by_name, added_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $order = 0;
    $now = date('Y-m-d H:i:s');
    foreach (prospect_vehicle_rows_to_save($rows) as $row) {
        $kept = $existing[(int) ($row['vehicle_id'] ?? 0)] ?? null;
        $ins->execute([
            $prospectPk,
            $row['vehicle_type'] !== '' ? $row['vehicle_type'] : null,
            $row['vehicle_capacity'] !== '' ? $row['vehicle_capacity'] : null,
            $row['vehicle_qty'] !== '' ? (int) $row['vehicle_qty'] : null,
            $order,
            $kept && $kept['added_by'] !== null ? (int) $kept['added_by'] : $userId,
            $kept && ($kept['added_by_name'] ?? '') !== '' ? $kept['added_by_name'] : $userName,
            $kept && ($kept['added_at'] ?? '') !== '' ? $kept['added_at'] : $now,
        ]);
        $order++;
    }
}

function render_prospect_vehicle_row(array $row, string $idSuffix, bool $showRemove = true): void
{
    echo '<div class="vehicle-row js-vehicle-row vehicle-line">';
    echo '<input type="hidden" name="vehicle_id[]" value="' . e((string) ($row['id'] ?? '')) . '">';
    echo '<div class="form-group"><label>Vehicle Type</label>';
    render_select_with_add('vehicle_type[]', vehicle_type_options(), (string) ($row['vehicle_type'] ?? ''), [
        'id' => 'vehicle_type_' . $idSuffix,
        'allow_add' => false,
    ]);
    echo '</div>';
    echo '<div class="form-group"><label>Capacity</label>';
    render_select_with_add('vehicle_capacity[]', vehicle_capacity_options(), (string) ($row['vehicle_capacity'] ?? ''), [
        'id' => 'vehicle_capacity_' . $idSuffix,
        'allow_add' => false,
    ]);
    echo '</div>';
    echo '<div class="form-group"><label>Qty</label>';
    echo '<input type="number" name="vehicle_qty[]" min="0" step="1" value="' . e((string) ($row['vehicle_qty'] ?? '')) . '" placeholder="e.g. 2">';
    echo '</div>';
    echo '<div class="form-group vehicle-remove-cell">';
    echo '<label aria-hidden="true">&nbsp;</label>';
    if ($showRemove) {
        echo '<button type="button" class="btn btn-secondary js-vehicle-remove">Remove</button>';
    } else {
        echo '<button type="button" class="btn btn-secondary vehicle-remove-spacer" tabindex="-1" aria-hidden="true">Remove</button>';
    }
    echo '</div>';
    echo '</div>';
}

/** Repeatable Vehicle block: Type, Capacity, Qty, with + Add Row. */
function render_prospect_vehicle_editor(array $rows): void
{
    if (!$rows) {
        $rows = [['vehicle_type' => '', 'vehicle_capacity' => '', 'vehicle_qty' => '']];
    }
    echo '<div class="vehicle-rows js-vehicle-rows">';
    echo '<div class="js-vehicle-list">';
    foreach (array_values($rows) as $i => $row) {
        render_prospect_vehicle_row($row, 'r' . $i, $i > 0);
    }
    echo '</div>';
    echo '<template class="js-vehicle-template">';
    render_prospect_vehicle_row(['vehicle_type' => '', 'vehicle_capacity' => '', 'vehicle_qty' => ''], 'tpl');
    echo '</template>';
    echo '<div class="form-actions"><button type="button" class="btn btn-secondary js-vehicle-add">+ Add Row</button></div>';
    echo '</div>';
}

/** Billing request types shown before Billing Address on onboarding. */
function billing_request_options(): array
{
    return ['GST Bill', 'RCM Bill', 'EXIM Bill', 'Other'];
}

/** Customer Type on Let's Onboard (after Registered Address). */
function customer_type_options(): array
{
    return ['Direct Customer', 'Third Party', 'Other'];
}

/** POD / Invoice copy requirement options. */
function copy_requirement_options(): array
{
    return ['Soft copy', 'Hard copy'];
}

/** Add Let's Onboard extra columns on onboarding if missing. */
function ensure_onboarding_customer_type_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $pdo = db();
        $cols = $pdo->query('SHOW COLUMNS FROM onboarding')->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('customer_type', $cols, true)) {
            $pdo->exec('ALTER TABLE onboarding ADD COLUMN customer_type VARCHAR(50) DEFAULT NULL AFTER registered_address');
            $cols[] = 'customer_type';
        }
        if (!in_array('customer_type_remark', $cols, true)) {
            $after = in_array('customer_type', $cols, true) ? 'customer_type' : 'registered_address';
            $pdo->exec("ALTER TABLE onboarding ADD COLUMN customer_type_remark VARCHAR(250) DEFAULT NULL AFTER `$after`");
            $cols[] = 'customer_type_remark';
        }
        if (!in_array('pod_requirement', $cols, true)) {
            $after = in_array('billing_request', $cols, true) ? 'billing_request' : 'customer_type_remark';
            $pdo->exec("ALTER TABLE onboarding ADD COLUMN pod_requirement VARCHAR(50) DEFAULT NULL AFTER `$after`");
            $cols[] = 'pod_requirement';
        }
        if (!in_array('invoice_requirement', $cols, true)) {
            $after = in_array('pod_requirement', $cols, true) ? 'pod_requirement' : 'billing_request';
            $pdo->exec("ALTER TABLE onboarding ADD COLUMN invoice_requirement VARCHAR(50) DEFAULT NULL AFTER `$after`");
            $cols[] = 'invoice_requirement';
        }
        if (!in_array('credit_period', $cols, true)) {
            $after = in_array('payment_terms', $cols, true) ? 'payment_terms' : 'commercial_reference';
            $pdo->exec("ALTER TABLE onboarding ADD COLUMN credit_period VARCHAR(50) DEFAULT NULL AFTER `$after`");
        }
    } catch (Throwable $e) {
        // Ignore during partial install
    }
}

/** Starting Credit Period options (editable in Masters → Dropdowns). */
function credit_period_options(): array
{
    return [
        'Advance',
        '100% Advance',
        '80% Advance',
        '15 Days Credit',
        '30 Days Credit',
        '45 Days Credit',
        'Others',
    ];
}

/** Vehicle size options for onboarding forms. */
function vehicle_requirements(): array
{
    return ['Adhoc', 'Dedicate (Fixed Basis)'];
}

/** Storage / temperature options for onboarding forms. */
function storage_requirements(): array
{
    return ['Ambient', 'Chiller', 'Frozen'];
}

/** Overall onboarding workflow statuses. */
function onboarding_statuses(): array
{
    return ['Draft', 'Submitted', 'In Approval', 'Approved', 'Rejected', 'Cancelled'];
}

/** Per-document statuses (upload checklist). */
function doc_statuses(): array
{
    return ['Pending', 'Received', 'Rejected', 'Not Applicable'];
}

/** Who can approve onboarding (Admin only). */
function approval_departments(): array
{
    // Locked decision: direct Admin approval only (details already filled before submit).
    return ['Admin'];
}

/** Customer Master status options. */
function customer_statuses(): array
{
    return ['Active', 'Inactive', 'On Hold'];
}

// =============================================================================
// SECTION: Customer duplicates and Admin approval
// =============================================================================

/**
 * Find customers that may already exist (same GSTIN or same name).
 * We only warn the user — we never auto-merge records.
 */
function find_customer_duplicates(string $customerName, ?string $gstin, ?int $excludeId = null): array
{
    $customerName = trim($customerName);
    $gstin = $gstin !== null ? strtoupper(trim($gstin)) : '';
    if ($customerName === '' && $gstin === '') {
        return [];
    }

    $sql = 'SELECT id, customer_code, customer_name, gstin, mobile, status, source
            FROM customers WHERE (';
    $params = [];
    $parts = [];

    if ($customerName !== '') {
        $parts[] = 'customer_name = ?';
        $params[] = $customerName;
    }
    if ($gstin !== '') {
        $parts[] = 'gstin = ?';
        $params[] = $gstin;
    }
    $sql .= implode(' OR ', $parts) . ')';

    if ($excludeId) {
        $sql .= ' AND id <> ?';
        $params[] = $excludeId;
    }
    $sql .= ' ORDER BY id DESC LIMIT 20';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Admin Approve or Reject one onboarding approval row.
 * On Approve: create Customer Code + Customer Master + activate prospect.
 * On Reject: mark onboarding Rejected so sales can fix and resubmit.
 */
function decide_onboarding_approval(int $approvalId, string $decision, string $remarks): array
{
    if (!in_array($decision, ['Approved', 'Rejected'], true)) {
        throw new InvalidArgumentException('Decision must be Approved or Rejected.');
    }
    if ($remarks === '') {
        throw new InvalidArgumentException('Remarks are required.');
    }

    $pdo = db();
    $user = current_user();

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT a.*, o.id AS onb_id, o.onboarding_id, o.overall_status, o.prospect_pk, o.prospect_id
             FROM onboarding_approvals a
             JOIN onboarding o ON o.id = a.onboarding_pk
             WHERE a.id = ? FOR UPDATE'
        );
        $stmt->execute([$approvalId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Approval row not found.');
        }

        if ($row['department'] !== 'Admin') {
            throw new RuntimeException('Only Admin approval is used. Finance / Ops / Commercial steps are disabled.');
        }

        if (!in_array($row['overall_status'], ['Submitted', 'In Approval'], true)) {
            throw new RuntimeException('Onboarding must be Submitted or In Approval. Current: ' . $row['overall_status']);
        }

        if ($row['status'] !== 'Pending') {
            throw new RuntimeException('This approval is already ' . $row['status'] . '.');
        }

        $upd = $pdo->prepare(
            "UPDATE onboarding_approvals SET
                status = ?, remarks = ?, approver_id = ?, approver_name = ?, decided_at = NOW()
             WHERE id = ?"
        );
        $upd->execute([$decision, $remarks, $user['id'], $user['name'], $approvalId]);

        $onboardingPk = (int) $row['onboarding_pk'];
        $result = [
            'onboarding_pk' => $onboardingPk,
            'onboarding_id' => $row['onboarding_id'],
            'customer_code' => null,
            'message' => '',
        ];

        if ($decision === 'Rejected') {
            $pdo->prepare("UPDATE onboarding SET overall_status = 'Rejected', updated_by = ? WHERE id = ?")
                ->execute([$user['id'], $onboardingPk]);
            write_audit('onboarding', $row['onboarding_id'], 'REJECTED', 'Admin', $remarks);
            $pdo->commit();
            create_notification(
                'Onboarding Rejected',
                'Onboarding Rejected',
                $row['onboarding_id'] . ' was rejected by Admin.',
                base_url('modules/onboarding/view.php?id=' . $onboardingPk),
                'onboarding',
                $row['onboarding_id']
            );
            $result['message'] = 'Admin rejected. Correct details/documents and resubmit.';
            return $result;
        }

        // Admin approved → customer code + Customer Master
        $seq = $pdo->prepare('SELECT prefix, next_number, pad_length FROM id_sequences WHERE seq_name = ? FOR UPDATE');
        $seq->execute(['customer']);
        $s = $seq->fetch();
        if (!$s) {
            throw new RuntimeException('Customer sequence missing.');
        }
        $customerCode = $s['prefix'] . str_pad((string) (int) $s['next_number'], (int) $s['pad_length'], '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE id_sequences SET next_number = next_number + 1 WHERE seq_name = ?')
            ->execute(['customer']);

        $onbStmt = $pdo->prepare('SELECT * FROM onboarding WHERE id = ?');
        $onbStmt->execute([$onboardingPk]);
        $o = $onbStmt->fetch();

        $dup = $pdo->prepare('SELECT customer_code FROM customers WHERE onboarding_pk = ?');
        $dup->execute([$onboardingPk]);
        if ($dup->fetch()) {
            throw new RuntimeException('Customer already created for this onboarding.');
        }

        $ins = $pdo->prepare(
            "INSERT INTO customers (
                customer_code, source, onboarding_pk, prospect_pk,
                customer_name, brand_name, business_type, contact_person, mobile, email, gstin,
                registered_address, billing_address, operating_location, services, temperature_requirement,
                commercial_details, payment_terms, credit_limit, agreement_start_date,
                account_owner_id, account_owner_name, status, created_by
             ) VALUES (
                ?, 'New Onboarding', ?, ?,
                ?, ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, 'Active', ?
             )"
        );
        $ins->execute([
            $customerCode,
            $onboardingPk,
            $o['prospect_pk'],
            $o['customer_name'],
            $o['brand_name'],
            $o['business_type'],
            $o['contact_person'],
            $o['mobile'],
            $o['email'],
            $o['gstin'],
            $o['registered_address'],
            $o['billing_address'],
            null,
            $o['service_required'],
            $o['temperature_requirement'],
            $o['commercial_reference'],
            $o['payment_terms'],
            $o['credit_limit'],
            $o['business_start_date'],
            $user['id'],
            $user['name'],
            $user['id'],
        ]);

        $pdo->prepare("UPDATE onboarding SET overall_status = 'Approved', updated_by = ? WHERE id = ?")
            ->execute([$user['id'], $onboardingPk]);

        write_audit('onboarding', $row['onboarding_id'], 'APPROVED', 'Admin', $remarks);
        write_audit('customers', $customerCode, 'CREATE', $row['onboarding_id'], 'From Admin approval');

        $pdo->commit();

        change_prospect_stage(
            (int) $o['prospect_pk'],
            'Customer Activated',
            'Customer code generated: ' . $customerCode
        );

        create_notification(
            'Customer Code Generated',
            'Customer Code Generated',
            $customerCode . ' created from ' . $row['onboarding_id'],
            base_url('modules/customers/index.php?q=' . urlencode($customerCode)),
            'customers',
            $customerCode
        );
        create_notification(
            'Customer Activated',
            'Customer Activated',
            $o['customer_name'] . ' is now Active (' . $customerCode . ').',
            base_url('modules/customers/index.php?q=' . urlencode($customerCode)),
            'customers',
            $customerCode
        );

        $result['customer_code'] = $customerCode;
        $result['message'] = 'Admin approved. Customer code: ' . $customerCode;
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Put approval rows back to Pending when a rejected onboarding is sent again.
 */
function reset_onboarding_approvals(int $onboardingPk): void
{
    $pdo = db();
    $pdo->prepare(
        "UPDATE onboarding_approvals SET
            status = 'Pending', remarks = NULL, approver_id = NULL, approver_name = NULL, decided_at = NULL
         WHERE onboarding_pk = ?"
    )->execute([$onboardingPk]);
}

// =============================================================================
// SECTION: Inactive / Active soft status (confirm popup)
// =============================================================================

/**
 * True when user typed the required confirm word (default: inactive).
 */
function delete_confirm_ok(?string $typed, string $word = 'inactive'): bool
{
    return strtolower(trim((string) $typed)) === strtolower(trim($word));
}

/**
 * Centered confirm popup — type the word (e.g. inactive / active / clear) to enable the button.
 *
 * @param array{title?:string,message?:string,item_label?:string,cancel_url?:string,confirm_word?:string,confirm_btn?:string,confirm_btn_class?:string,title_class?:string,hidden?:array<string,string|int>} $opts
 */
function render_delete_confirm_modal(array $opts = []): void
{
    $title = $opts['title'] ?? 'Make inactive?';
    $message = $opts['message'] ?? 'Status will become Inactive. Data stays in history.';
    $item = $opts['item_label'] ?? '';
    $cancelUrl = $opts['cancel_url'] ?? '';
    $confirmWord = strtolower(trim((string) ($opts['confirm_word'] ?? 'inactive')));
    if ($confirmWord === '') {
        $confirmWord = 'inactive';
    }
    $confirmBtn = $opts['confirm_btn'] ?? 'Inactive';
    $confirmBtnClass = $opts['confirm_btn_class'] ?? 'btn btn-danger';
    $titleClass = $opts['title_class'] ?? '';
    $hidden = $opts['hidden'] ?? [];
    ?>
<div class="delete-modal-backdrop js-delete-modal"
     aria-hidden="false"
     data-cancel-url="<?= e($cancelUrl) ?>"
     data-confirm-word="<?= e($confirmWord) ?>">
    <div class="delete-modal" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle">
        <div class="delete-modal-head">
            <h2 id="deleteModalTitle" class="<?= e($titleClass) ?>"><?= e($title) ?></h2>
            <button type="button" class="delete-modal-x js-delete-modal-close" aria-label="Close">&times;</button>
        </div>
        <p class="delete-modal-msg"><?= e($message) ?></p>
        <?php if ($item !== ''): ?>
            <p class="delete-modal-item"><?= e($item) ?></p>
        <?php endif; ?>
        <form method="post" action="" class="js-delete-confirm-form js-no-loader">
            <?php foreach ($hidden as $name => $value): ?>
                <input type="hidden" name="<?= e((string) $name) ?>" value="<?= e((string) $value) ?>">
            <?php endforeach; ?>
            <div class="form-group">
                <label>Type <strong><?= e($confirmWord) ?></strong> to confirm</label>
                <input type="text" name="confirm_text" class="js-delete-confirm-input" autocomplete="off"
                       placeholder="<?= e($confirmWord) ?>" autofocus>
            </div>
            <div class="form-group">
                <label>Reason (optional)</label>
                <textarea name="reason" rows="2" placeholder="Optional note"></textarea>
            </div>
            <div class="delete-modal-actions">
                <button type="submit" class="<?= e($confirmBtnClass) ?> js-delete-confirm-btn" disabled><?= e($confirmBtn) ?></button>
                <?php if ($cancelUrl !== ''): ?>
                    <a class="btn btn-secondary js-delete-modal-close" href="<?= e($cancelUrl) ?>">Cancel</a>
                <?php else: ?>
                    <button type="button" class="btn btn-secondary js-delete-modal-close">Cancel</button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
    <?php
}

/**
 * Make prospect Inactive (status only; row kept for history/logs).
 */
function soft_delete_prospect(int $prospectPk, string $reason = ''): void
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, prospect_id, status FROM prospects WHERE id = ?');
    $stmt->execute([$prospectPk]);
    $p = $stmt->fetch();
    if (!$p) {
        throw new RuntimeException('Prospect not found.');
    }
    if ($p['status'] === 'Inactive') {
        throw new RuntimeException('Prospect is already Inactive.');
    }
    $oldStatus = (string) $p['status'];
    $pdo->prepare('UPDATE prospects SET status = ?, updated_by = ? WHERE id = ?')
        ->execute(['Inactive', current_user()['id'], $prospectPk]);
    write_audit('prospects', $p['prospect_id'], 'INACTIVE', $oldStatus, $reason !== '' ? $reason : 'Inactive');
}

/**
 * Make customer Inactive (status only; Customer Code + history kept).
 */
function soft_delete_customer(int $customerPk, string $reason = ''): void
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, customer_code, status FROM customers WHERE id = ?');
    $stmt->execute([$customerPk]);
    $c = $stmt->fetch();
    if (!$c) {
        throw new RuntimeException('Customer not found.');
    }
    if ($c['status'] === 'Inactive') {
        throw new RuntimeException('Customer is already Inactive.');
    }
    $pdo->prepare('UPDATE customers SET status = ?, updated_by = ? WHERE id = ?')
        ->execute(['Inactive', current_user()['id'], $customerPk]);
    write_audit('customers', $c['customer_code'], 'INACTIVE', $c['status'], $reason !== '' ? $reason : 'Inactive');
}

/**
 * Make user Inactive so they cannot log in. Cannot make yourself Inactive.
 */
function soft_delete_user(int $userPk, string $reason = ''): void
{
    $pdo = db();
    $me = current_user();
    if ((int) $me['id'] === $userPk) {
        throw new RuntimeException('You cannot deactivate your own login.');
    }
    $stmt = $pdo->prepare('SELECT id, user_id, employee_name, status FROM users WHERE id = ?');
    $stmt->execute([$userPk]);
    $u = $stmt->fetch();
    if (!$u) {
        throw new RuntimeException('User not found.');
    }
    if ($u['status'] === 'Inactive') {
        throw new RuntimeException('User is already Inactive.');
    }
    $oldStatus = (string) $u['status'];
    $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute(['Inactive', $userPk]);
    write_audit('users', $u['user_id'], 'INACTIVE', $oldStatus, $reason !== '' ? $reason : ('Inactive ' . $u['employee_name']));
}

/** Set prospect status back to Active. */
function soft_activate_prospect(int $prospectPk, string $reason = ''): void
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, prospect_id, status FROM prospects WHERE id = ?');
    $stmt->execute([$prospectPk]);
    $p = $stmt->fetch();
    if (!$p) {
        throw new RuntimeException('Prospect not found.');
    }
    if ($p['status'] !== 'Inactive') {
        throw new RuntimeException('Prospect is already Active.');
    }
    $restore = normalize_prospect_status((string) ($p['pipeline_stage'] ?? 'Open'));
    if ($restore === 'Inactive') {
        $restore = 'Open';
    }
    $pdo->prepare('UPDATE prospects SET status = ?, pipeline_stage = ?, updated_by = ? WHERE id = ?')
        ->execute([$restore, $restore, current_user()['id'], $prospectPk]);
    write_audit('prospects', $p['prospect_id'], 'ACTIVE', $p['status'], $reason !== '' ? $reason : $restore);
}

/** Set customer status back to Active. */
function soft_activate_customer(int $customerPk, string $reason = ''): void
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, customer_code, status FROM customers WHERE id = ?');
    $stmt->execute([$customerPk]);
    $c = $stmt->fetch();
    if (!$c) {
        throw new RuntimeException('Customer not found.');
    }
    if ($c['status'] === 'Active') {
        throw new RuntimeException('Customer is already Active.');
    }
    $pdo->prepare('UPDATE customers SET status = ?, updated_by = ? WHERE id = ?')
        ->execute(['Active', current_user()['id'], $customerPk]);
    write_audit('customers', $c['customer_code'], 'ACTIVE', $c['status'], $reason !== '' ? $reason : 'Active');
}

/** Set user login back to Active. */
function soft_activate_user(int $userPk, string $reason = ''): void
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, user_id, employee_name, status FROM users WHERE id = ?');
    $stmt->execute([$userPk]);
    $u = $stmt->fetch();
    if (!$u) {
        throw new RuntimeException('User not found.');
    }
    if ($u['status'] === 'Active') {
        throw new RuntimeException('User is already Active.');
    }
    $oldStatus = (string) $u['status'];
    $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute(['Active', $userPk]);
    write_audit('users', $u['user_id'], 'ACTIVE', $oldStatus, $reason !== '' ? $reason : ('Active ' . $u['employee_name']));
}

/**
 * Clear an uploaded document file and reset the row to Pending.
 * Does not remove the document checklist row.
 */
function clear_onboarding_document(int $docId): void
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT d.*, o.onboarding_id, o.overall_status
         FROM onboarding_documents d
         JOIN onboarding o ON o.id = d.onboarding_pk
         WHERE d.id = ?'
    );
    $stmt->execute([$docId]);
    $d = $stmt->fetch();
    if (!$d) {
        throw new RuntimeException('Document not found.');
    }
    if (in_array($d['overall_status'], ['Approved'], true)) {
        throw new RuntimeException('Cannot clear documents after onboarding is Approved.');
    }

    if (!empty($d['file_path'])) {
        $appRoot = realpath(__DIR__ . '/..');
        $uploadsRoot = realpath(__DIR__ . '/../uploads');
        $rel = ltrim(str_replace('\\', '/', (string) $d['file_path']), '/');
        $candidate = $appRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $full = realpath($candidate);
        $norm = static fn (?string $p): string => strtolower(str_replace('\\', '/', (string) $p));
        if (
            $full
            && $uploadsRoot
            && is_file($full)
            && str_starts_with($norm($full), $norm($uploadsRoot) . '/')
        ) {
            @unlink($full);
        }
    }

    $pdo->prepare(
        "UPDATE onboarding_documents SET
            file_name = NULL, file_path = NULL, file_size = NULL, mime_type = NULL,
            status = 'Pending', remarks = NULL, uploaded_by = NULL, uploaded_by_name = NULL
         WHERE id = ?"
    )->execute([$docId]);

    write_audit('onboarding_documents', $d['onboarding_id'], 'CLEAR', $d['doc_type'], $d['file_name'] ?? '');
}

// =============================================================================
// SECTION: Pipeline stage change
// =============================================================================

/** True when prospect status is Completed (moved to onboarding) — status cannot go back. */
function prospect_status_locked(?string $status): bool
{
    $s = normalize_prospect_status((string) $status);
    return $s === 'Completed' || $status === 'Commercial Approved';
}

/**
 * Create onboarding from a Completed prospect (idempotent).
 * Copies prospect data + pending docs + Admin approval row.
 *
 * @return array{id:int,onboarding_id:string}|null
 */
function ensure_onboarding_for_completed_prospect(int $prospectPk): ?array
{
    ensure_transportation_type_schema();
    ensure_service_requirement_file_schema();
    ensure_onboarding_customer_type_schema();

    $pdo = db();
    $exist = $pdo->prepare('SELECT id, onboarding_id FROM onboarding WHERE prospect_pk = ?');
    $exist->execute([$prospectPk]);
    $existing = $exist->fetch();
    if ($existing) {
        return [
            'id' => (int) $existing['id'],
            'onboarding_id' => (string) $existing['onboarding_id'],
        ];
    }

    $stmt = $pdo->prepare('SELECT * FROM prospects WHERE id = ?');
    $stmt->execute([$prospectPk]);
    $p = $stmt->fetch();
    if (!$p) {
        throw new RuntimeException('Prospect not found.');
    }
    if (normalize_prospect_status((string) $p['status']) !== 'Completed'
        && !in_array((string) $p['status'], ['Completed', 'Commercial Approved'], true)
    ) {
        return null;
    }

    $user = current_user();
    $onboardingId = next_business_id('onboarding');

    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare(
            "INSERT INTO onboarding (
                onboarding_id, prospect_pk, prospect_id,
                customer_name, business_type, contact_person, mobile, email,
                service_required, transportation_type, storage_type, temperature_requirement,
                service_file_name, service_file_path, service_file_size, service_file_mime,
                overall_status, created_by
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Draft', ?)"
        );
        $ins->execute([
            $onboardingId,
            $p['id'],
            $p['prospect_id'],
            $p['company_name'],
            $p['business_type'],
            $p['contact_person'],
            $p['mobile'],
            $p['email'],
            $p['service_required'],
            $p['transportation_type'] ?? null,
            $p['storage_type'] ?? null,
            $p['temperature_requirement'],
            $p['service_file_name'] ?? null,
            $p['service_file_path'] ?? null,
            $p['service_file_size'] ?? null,
            $p['service_file_mime'] ?? null,
            $user['id'],
        ]);
        $onboardingPk = (int) $pdo->lastInsertId();

        $docIns = $pdo->prepare(
            "INSERT INTO onboarding_documents (onboarding_pk, doc_type, status) VALUES (?, ?, 'Pending')"
        );
        foreach (onboarding_doc_types() as $docType) {
            $docIns->execute([$onboardingPk, $docType]);
        }

        $pdo->prepare(
            "INSERT INTO onboarding_approvals (onboarding_pk, department, status) VALUES (?, 'Admin', 'Pending')"
        )->execute([$onboardingPk]);

        write_audit('onboarding', $onboardingId, 'CREATE', null, 'Auto from Completed prospect ' . $p['prospect_id']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return [
        'id' => $onboardingPk,
        'onboarding_id' => $onboardingId,
    ];
}

/**
 * Move a prospect to a new status (Open / Completed / Hold / Lost).
 * Writes history, audit log. Completed auto-starts Onboarding.
 * pipeline_stage is kept in sync for older reports.
 *
 * @return array{id:int,onboarding_id:string}|null Onboarding created/found when Completed
 */
function change_prospect_status(int $prospectPk, string $toStatus, string $remarks, ?string $nextFollowupDate = null): ?array
{
    ensure_prospect_status_schema();
    $toStatus = normalize_prospect_status($toStatus);
    if (!in_array($toStatus, prospect_statuses(), true)) {
        throw new InvalidArgumentException('Invalid prospect status.');
    }

    $pdo = db();
    $user = current_user();
    $pdo->beginTransaction();
    $onboarding = null;

    try {
        $stmt = $pdo->prepare('SELECT * FROM prospects WHERE id = ? FOR UPDATE');
        $stmt->execute([$prospectPk]);
        $p = $stmt->fetch();
        if (!$p) {
            throw new RuntimeException('Prospect not found.');
        }

        $fromStatus = normalize_prospect_status((string) $p['status']);
        if ($fromStatus === 'Inactive') {
            $fromStatus = normalize_prospect_status((string) ($p['pipeline_stage'] ?? 'Open'));
        }

        if (prospect_status_locked((string) $p['status']) && $toStatus !== 'Completed') {
            throw new RuntimeException(
                'Status is Completed — this prospect is in Onboarding and cannot change to ' . $toStatus . '.'
            );
        }

        $upd = $pdo->prepare(
            'UPDATE prospects SET status = ?, pipeline_stage = ?, next_progression_date = COALESCE(?, next_progression_date), updated_by = ? WHERE id = ?'
        );
        $upd->execute([
            $toStatus,
            $toStatus,
            ($nextFollowupDate !== null && $nextFollowupDate !== '') ? $nextFollowupDate : null,
            $user['id'],
            $prospectPk,
        ]);

        if ($fromStatus !== $toStatus) {
            $hist = $pdo->prepare(
                'INSERT INTO prospect_stage_history
                 (prospect_pk, from_stage, to_stage, remarks, updated_by, updated_by_name)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $hist->execute([
                $prospectPk,
                $fromStatus,
                $toStatus,
                $remarks !== '' ? $remarks : null,
                $user['id'],
                $user['name'],
            ]);

            write_audit('prospects', $p['prospect_id'], 'STATUS_CHANGE', $fromStatus, $toStatus);
        }

        $pdo->commit();

        if ($fromStatus !== $toStatus && $toStatus === 'Completed') {
            $onboarding = ensure_onboarding_for_completed_prospect($prospectPk);
            $link = $onboarding
                ? base_url('modules/onboarding/edit.php?id=' . $onboarding['id'])
                : base_url('modules/prospects/view.php?id=' . $prospectPk);
            create_notification(
                'Moved to Onboarding',
                'Moved to Onboarding',
                $p['prospect_id'] . ' – ' . $p['company_name'] . ' moved to onboarding'
                    . ($onboarding ? ' (' . $onboarding['onboarding_id'] . ')' : '') . '.',
                $link,
                'onboarding',
                $onboarding['onboarding_id'] ?? $p['prospect_id']
            );
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return $onboarding;
}

/** @deprecated Use change_prospect_status(). */
function change_prospect_stage(int $prospectPk, string $toStage, string $remarks, ?string $nextFollowupDate = null): void
{
    change_prospect_status($prospectPk, $toStage, $remarks, $nextFollowupDate);
}

// =============================================================================
// SECTION: In-app notifications
// =============================================================================

/**
 * Create a bell/notification item.
 * user_id NULL means any logged-in user can see it.
 */
function create_notification(
    string $eventType,
    string $title,
    string $message,
    ?string $linkUrl = null,
    ?string $relatedModule = null,
    ?string $relatedId = null,
    ?int $userId = null
): void {
    try {
        // Skip exact duplicate still unread (stops double list spam)
        $dup = db()->prepare(
            'SELECT id FROM notifications
             WHERE event_type = ?
               AND title = ?
               AND message = ?
               AND IFNULL(link_url, \'\') = IFNULL(?, \'\')
               AND IFNULL(related_module, \'\') = IFNULL(?, \'\')
               AND IFNULL(related_id, \'\') = IFNULL(?, \'\')
               AND is_read = 0
             LIMIT 1'
        );
        $dup->execute([
            $eventType,
            $title,
            $message,
            $linkUrl,
            $relatedModule,
            $relatedId,
        ]);
        if ($dup->fetch()) {
            return;
        }

        $stmt = db()->prepare(
            'INSERT INTO notifications
             (user_id, event_type, title, message, link_url, related_module, related_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $eventType,
            $title,
            $message,
            $linkUrl,
            $relatedModule,
            $relatedId,
        ]);
    } catch (Throwable $e) {
        // Do not break main flow if notifications table missing
    }
}

/** Count unread notifications (optional filter by user_id). */
function unread_notifications_count(?int $userId = null): int
{
    try {
        if ($userId) {
            $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE is_read = 0 AND (user_id IS NULL OR user_id = ?)');
            $stmt->execute([$userId]);
            return (int) $stmt->fetchColumn();
        }
        return (int) db()->query('SELECT COUNT(*) FROM notifications WHERE is_read = 0')->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/** How many Admin approvals are still waiting (red dot on menu). */
function pending_approvals_count(): int
{
    try {
        return (int) db()->query(
            "SELECT COUNT(*) FROM onboarding_approvals a
             JOIN onboarding o ON o.id = a.onboarding_pk
             WHERE a.department = 'Admin'
               AND a.status = 'Pending'
               AND o.overall_status IN ('Submitted','In Approval')"
        )->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

// =============================================================================
// SECTION: Excel/CSV export and Global Search
// =============================================================================

/**
 * Excel export must have From + To dates first.
 * Returns error message, or null if OK.
 */
function export_date_range_error(?string $from, ?string $to): ?string
{
    $from = trim((string) $from);
    $to = trim((string) $to);
    if ($from === '' || $to === '') {
        return 'Select From date and To date in Filters, Apply Filters, then click Excel (CSV).';
    }
    $fromDt = DateTime::createFromFormat('Y-m-d', $from);
    $toDt = DateTime::createFromFormat('Y-m-d', $to);
    $fromOk = $fromDt && $fromDt->format('Y-m-d') === $from;
    $toOk = $toDt && $toDt->format('Y-m-d') === $to;
    if (!$fromOk || !$toOk) {
        return 'From / To dates must be valid.';
    }
    if ($from > $to) {
        return 'From date cannot be after To date.';
    }
    return null;
}

/**
 * Download rows as a CSV file that Excel can open.
 */
function export_csv(string $filename, array $headers, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    // UTF-8 BOM for Excel
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

/**
 * Search prospects, onboarding, and customers by ID, name, phone, or GSTIN.
 * Used by Dashboard search and live suggestions.
 */
function global_search(string $q, int $limit = 40): array
{
    $q = trim($q);
    if ($q === '') {
        return ['prospects' => [], 'onboarding' => [], 'customers' => []];
    }
    $like = '%' . $q . '%';
    $pdo = db();

    $p = $pdo->prepare(
        "SELECT id, prospect_id, company_name, contact_person, mobile, pipeline_stage, status
         FROM prospects
         WHERE prospect_id LIKE ? OR company_name LIKE ? OR contact_person LIKE ?
            OR mobile LIKE ? OR email LIKE ?
         ORDER BY id DESC LIMIT ?"
    );
    $p->bindValue(1, $like);
    $p->bindValue(2, $like);
    $p->bindValue(3, $like);
    $p->bindValue(4, $like);
    $p->bindValue(5, $like);
    $p->bindValue(6, $limit, PDO::PARAM_INT);
    $p->execute();

    $o = $pdo->prepare(
        "SELECT id, onboarding_id, prospect_id, customer_name, mobile, gstin, overall_status
         FROM onboarding
         WHERE onboarding_id LIKE ? OR prospect_id LIKE ? OR customer_name LIKE ?
            OR mobile LIKE ? OR gstin LIKE ?
         ORDER BY id DESC LIMIT ?"
    );
    $o->bindValue(1, $like);
    $o->bindValue(2, $like);
    $o->bindValue(3, $like);
    $o->bindValue(4, $like);
    $o->bindValue(5, $like);
    $o->bindValue(6, $limit, PDO::PARAM_INT);
    $o->execute();

    $c = $pdo->prepare(
        "SELECT id, customer_code, customer_name, contact_person, mobile, gstin, status, source
         FROM customers
         WHERE customer_code LIKE ? OR customer_name LIKE ? OR contact_person LIKE ?
            OR mobile LIKE ? OR email LIKE ? OR gstin LIKE ?
         ORDER BY id DESC LIMIT ?"
    );
    $c->bindValue(1, $like);
    $c->bindValue(2, $like);
    $c->bindValue(3, $like);
    $c->bindValue(4, $like);
    $c->bindValue(5, $like);
    $c->bindValue(6, $like);
    $c->bindValue(7, $limit, PDO::PARAM_INT);
    $c->execute();

    return [
        'prospects' => $p->fetchAll(),
        'onboarding' => $o->fetchAll(),
        'customers' => $c->fetchAll(),
    ];
}

// =============================================================================
// SECTION: AJAX helpers and pagination (Prev / Next)
// =============================================================================

/** True when the page was called with ?ajax=1 (JSON list helpers). */
function wants_ajax(): bool
{
    return isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
}

/** Send JSON to the browser and stop (for API / ajax calls). */
function json_response(array $payload, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Default list page size (most tables). */
function page_size_default(): int
{
    return 25;
}

/** Logs list page size. */
function page_size_logs(): int
{
    return 35;
}

/**
 * Build pagination meta from total rows.
 *
 * @return array{page:int,per_page:int,total:int,pages:int,offset:int,from:int,to:int}
 */
function make_pagination(int $total, int $perPage = 25, ?int $page = null): array
{
    $perPage = max(1, $perPage);
    $pages = max(1, (int) ceil($total / $perPage));
    if ($page === null) {
        $page = (int) ($_GET['page'] ?? 1);
    }
    $page = max(1, min($pages, $page));
    $offset = ($page - 1) * $perPage;
    $from = $total === 0 ? 0 : $offset + 1;
    $to = min($total, $offset + $perPage);

    return [
        'page' => $page,
        'per_page' => $perPage,
        'total' => $total,
        'pages' => $pages,
        'offset' => $offset,
        'from' => $from,
        'to' => $to,
    ];
}

/**
 * Run COUNT then SELECT with LIMIT/OFFSET.
 *
 * @return array{0: array<int,array>, 1: array}
 */
function paginate_sql(string $countSql, string $dataSql, array $params, int $perPage = 25): array
{
    $countStmt = db()->prepare($countSql);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();
    $pg = make_pagination($total, $perPage);

    $dataSql .= ' LIMIT ' . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset'];
    $stmt = db()->prepare($dataSql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    return [$rows, $pg];
}

/** Next-page URL for optional AJAX row fetch (?ajax=1). Empty if last page. */
function pagination_next_url(array $pg, array $keepQuery = []): string
{
    if ((int) ($pg['page'] ?? 1) >= (int) ($pg['pages'] ?? 1)) {
        return '';
    }
    $keepQuery = $keepQuery ?: $_GET;
    unset($keepQuery['page'], $keepQuery['ajax']);
    $keepQuery['page'] = (int) $pg['page'] + 1;
    $keepQuery['ajax'] = '1';
    return '?' . http_build_query($keepQuery);
}

/** JSON payload used by optional AJAX list helpers. */
function lazy_ajax_payload(array $pg, string $rowsHtml, array $keepQuery = []): array
{
    $page = (int) $pg['page'];
    $pages = (int) $pg['pages'];
    return [
        'ok' => true,
        'rows_html' => $rowsHtml,
        'page' => $page,
        'pages' => $pages,
        'total' => (int) $pg['total'],
        'per_page' => (int) $pg['per_page'],
        'from' => (int) $pg['from'],
        'to' => (int) $pg['to'],
        'has_more' => $page < $pages,
        'next_url' => pagination_next_url($pg, $keepQuery),
    ];
}

/**
 * Build ?page=N URL while keeping current filters.
 */
function pagination_page_url(array $keepQuery, int $page): string
{
    $q = $keepQuery;
    unset($q['ajax']);
    $q['page'] = max(1, $page);
    return '?' . http_build_query($q);
}

/**
 * Render pagination footer with Prev / Next (+ page numbers).
 */
function render_pagination(array $pg, array $keepQuery = []): void
{
    if (($pg['total'] ?? 0) === 0) {
        return;
    }

    $keepQuery = $keepQuery ?: $_GET;
    unset($keepQuery['page'], $keepQuery['ajax']);

    $page = (int) $pg['page'];
    $pages = (int) $pg['pages'];
    $from = (int) $pg['from'];
    $to = (int) $pg['to'];
    $total = (int) $pg['total'];
    $per = (int) $pg['per_page'];

    $prevPage = $page > 1 ? $page - 1 : 0;
    $nextPage = $page < $pages ? $page + 1 : 0;

    // Show a small window of page numbers around current
    $window = 2;
    $start = max(1, $page - $window);
    $end = min($pages, $page + $window);
    ?>
    <div class="pagination"
         data-page="<?= (int) $page ?>"
         data-pages="<?= (int) $pages ?>"
         data-total="<?= (int) $total ?>"
         data-per-page="<?= (int) $per ?>">
        <div class="pagination-info">
            Showing <?= $from ?>–<?= $to ?> of <?= $total ?>
            (<?= $per ?> per page · page <?= $page ?>/<?= $pages ?>)
        </div>
        <div class="pagination-links">
            <?php if ($prevPage): ?>
                <a class="btn btn-secondary pagination-nav" href="<?= e(pagination_page_url($keepQuery, $prevPage)) ?>">← Prev</a>
            <?php else: ?>
                <span class="pagination-nav is-disabled">← Prev</span>
            <?php endif; ?>

            <?php if ($start > 1): ?>
                <a href="<?= e(pagination_page_url($keepQuery, 1)) ?>">1</a>
                <?php if ($start > 2): ?><span class="pagination-ellipsis">…</span><?php endif; ?>
            <?php endif; ?>

            <?php for ($i = $start; $i <= $end; $i++): ?>
                <?php if ($i === $page): ?>
                    <span class="pagination-current"><?= $i ?></span>
                <?php else: ?>
                    <a href="<?= e(pagination_page_url($keepQuery, $i)) ?>"><?= $i ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($end < $pages): ?>
                <?php if ($end < $pages - 1): ?><span class="pagination-ellipsis">…</span><?php endif; ?>
                <a href="<?= e(pagination_page_url($keepQuery, $pages)) ?>"><?= $pages ?></a>
            <?php endif; ?>

            <?php if ($nextPage): ?>
                <a class="btn btn-secondary pagination-nav" href="<?= e(pagination_page_url($keepQuery, $nextPage)) ?>">Next →</a>
            <?php else: ?>
                <span class="pagination-nav is-disabled">Next →</span>
            <?php endif; ?>
        </div>
    </div>
    <?php
}
