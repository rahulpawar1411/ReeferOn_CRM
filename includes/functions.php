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

/** Built-in Business Type options (extra values come from Masters → Dropdowns). */
function business_types(): array
{
    return ['QSR', 'FMCG', 'Ice Cream', 'Retail', 'Other'];
}

/** Built-in Service Required options. */
function service_required_options(): array
{
    return ['Transportation', 'Warehousing', 'EV', 'Integrated Supply Chain', 'Other'];
}

/** Built-in Lead Source options. */
function lead_source_options(): array
{
    return ['Reference', 'Website', 'Direct', 'LinkedIn', 'Other'];
}

/** Built-in temperature bands. */
function temperature_options(): array
{
    return ['Ambient', 'Chiller', 'Frozen'];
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
        'service_required',
        'lead_source',
        'temperature_requirement',
        'vehicle_requirement',
        'storage_requirement',
        'interaction_type',
    ];
}

/** Display labels for Masters → Dropdowns. */
function dropdown_option_field_labels(): array
{
    return [
        'business_type' => 'Business Type',
        'service_required' => 'Service Required',
        'lead_source' => 'Lead Source',
        'temperature_requirement' => 'Temperature Requirement',
        'vehicle_requirement' => 'Vehicle Requirement',
        'storage_requirement' => 'Storage Requirement',
        'interaction_type' => 'Interaction Type (Follow-ups)',
    ];
}

/** Standard (built-in) options for a field key. */
function standard_options_for(string $fieldKey): array
{
    return match ($fieldKey) {
        'business_type' => business_types(),
        'service_required' => service_required_options(),
        'lead_source' => lead_source_options(),
        'temperature_requirement' => temperature_options(),
        'vehicle_requirement' => vehicle_requirements(),
        'storage_requirement' => storage_requirements(),
        'interaction_type' => interaction_types(),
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

    echo '<select id="' . e($id) . '" name="' . e($name) . '"' . $reqAttr . '>';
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

/** Sales pipeline stages – order matters for the sales journey. */
function pipeline_stages(): array
{
    return [
        'New Prospect',
        'Calling',
        'Meeting',
        'Proposal Sent',
        'Negotiation',
        'Commercial Sent',
        'Commercial Approved',
        'Onboarding',
        'Customer Activated',
        'Lost',
        'On Hold',
        'Cancelled',
    ];
}

/** How the salesperson contacted the prospect. */
function interaction_types(): array
{
    return ['Phone Call', 'Email', 'Meeting', 'WhatsApp', 'Other'];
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
    if ($p['status'] === 'Active') {
        throw new RuntimeException('Prospect is already Active.');
    }
    $pdo->prepare('UPDATE prospects SET status = ?, updated_by = ? WHERE id = ?')
        ->execute(['Active', current_user()['id'], $prospectPk]);
    write_audit('prospects', $p['prospect_id'], 'ACTIVE', $p['status'], $reason !== '' ? $reason : 'Active');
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

/**
 * Move a prospect to a new pipeline stage.
 * Also writes stage history, audit log, and a notification.
 */
function change_prospect_stage(int $prospectPk, string $toStage, string $remarks, ?string $nextFollowupDate = null): void
{
    if (!in_array($toStage, pipeline_stages(), true)) {
        throw new InvalidArgumentException('Invalid pipeline stage.');
    }

    $pdo = db();
    $user = current_user();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare('SELECT * FROM prospects WHERE id = ? FOR UPDATE');
        $stmt->execute([$prospectPk]);
        $p = $stmt->fetch();
        if (!$p) {
            throw new RuntimeException('Prospect not found.');
        }

        $fromStage = $p['pipeline_stage'];

        $upd = $pdo->prepare(
            'UPDATE prospects SET pipeline_stage = ?, next_followup_date = COALESCE(?, next_followup_date), updated_by = ? WHERE id = ?'
        );
        $upd->execute([
            $toStage,
            ($nextFollowupDate !== null && $nextFollowupDate !== '') ? $nextFollowupDate : null,
            $user['id'],
            $prospectPk,
        ]);

        if ($fromStage !== $toStage) {
            $hist = $pdo->prepare(
                'INSERT INTO prospect_stage_history
                 (prospect_pk, from_stage, to_stage, remarks, updated_by, updated_by_name)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $hist->execute([
                $prospectPk,
                $fromStage,
                $toStage,
                $remarks !== '' ? $remarks : null,
                $user['id'],
                $user['name'],
            ]);

            write_audit('prospects', $p['prospect_id'], 'STAGE_CHANGE', $fromStage, $toStage);
        }

        $pdo->commit();

        if ($fromStage !== $toStage && $toStage === 'Commercial Approved') {
            create_notification(
                'Commercial Approved',
                'Commercial Approved',
                $p['prospect_id'] . ' – ' . $p['company_name'] . ' ready for onboarding.',
                base_url('modules/prospects/view.php?id=' . $prospectPk),
                'prospects',
                $p['prospect_id']
            );
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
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
