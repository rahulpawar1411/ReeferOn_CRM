<?php
/**
 * Transportation Requirement Form – helpers, schema, template, import.
 */

/** Dropdown / field option lists for Transportation Requirements. */
function tr_vehicle_type_options(): array
{
    return ['8 Ft', '10 Ft', '14 Ft', '20 Ft', '32 Ft', 'Trailer', 'Other'];
}

function tr_temperature_type_options(): array
{
    return [
        'Frozen -18°C to -25°C',
        'Chiller - 0°C to +8°C',
        'Controlled Ambient - +15°C to +25°C',
        'Ambient - Normal Room Temperature',
        'Multi-Temperature - Combination of Frozen, Chiller & Ambient',
        'Other',
    ];
}

function tr_requirement_type_options(): array
{
    return transportation_type_options();
}

function tr_capacity_unit_options(): array
{
    return ['MT', 'KG'];
}

function tr_route_type_options(): array
{
    return ['One Way', 'Round Trip', 'Multi-Stop', 'Other'];
}

function tr_trip_frequency_options(): array
{
    return ['Daily', 'Weekly', 'Monthly', 'Adhoc', 'Other'];
}

function tr_gps_tracking_options(): array
{
    return ['Yes', 'No'];
}

function tr_contract_duration_options(): array
{
    return ['3 Months', '6 Months', '12 Months', '24 Months', 'Open / Ongoing', 'Other'];
}

/** Column headers for form / Excel (exact labels, * = mandatory). */
function tr_field_definitions(): array
{
    return [
        'customer_name' => ['label' => 'Customer Name', 'required' => true],
        'requirement_id' => ['label' => 'Requirement ID', 'required' => false],
        'vehicle_type' => ['label' => 'Vehicle Type', 'required' => true, 'options' => 'tr_vehicle_type_options'],
        'temperature_type' => ['label' => 'Temperature Type', 'required' => true, 'options' => 'tr_temperature_type_options'],
        'requirement_type' => ['label' => 'Requirement Type', 'required' => true, 'options' => 'tr_requirement_type_options'],
        'vehicle_quantity' => ['label' => 'Vehicle Quantity', 'required' => true],
        'vehicle_capacity' => ['label' => 'Vehicle Capacity (MT/KG)', 'required' => false],
        'capacity_unit' => ['label' => 'Capacity Unit', 'required' => false, 'options' => 'tr_capacity_unit_options'],
        'pickup_location' => ['label' => 'Pickup Location', 'required' => true],
        'delivery_location' => ['label' => 'Delivery Location', 'required' => true],
        'route_type' => ['label' => 'Route Type', 'required' => false, 'options' => 'tr_route_type_options'],
        'distance_km' => ['label' => 'Distance (KM)', 'required' => false],
        'trip_frequency' => ['label' => 'Trip Frequency', 'required' => true, 'options' => 'tr_trip_frequency_options'],
        'estimated_trips_month' => ['label' => 'Estimated Trips / Month', 'required' => false],
        'operating_hours' => ['label' => 'Operating Hours', 'required' => false],
        'reporting_time' => ['label' => 'Reporting Time', 'required' => false],
        'temperature_range' => ['label' => 'Temperature Range (°C)', 'required' => false],
        'gps_tracking' => ['label' => 'GPS Tracking', 'required' => false, 'options' => 'tr_gps_tracking_options'],
        'expected_start_date' => ['label' => 'Expected Start Date', 'required' => false],
        'contract_duration' => ['label' => 'Contract Duration', 'required' => false, 'options' => 'tr_contract_duration_options'],
        'expected_monthly_value' => ['label' => 'Expected Monthly Value (INR)', 'required' => false],
        'special_requirements' => ['label' => 'Special Requirements / Remarks', 'required' => false],
    ];
}

function tr_excel_headers(): array
{
    $headers = [];
    foreach (tr_field_definitions() as $def) {
        $headers[] = $def['label'] . (!empty($def['required']) ? ' *' : '');
    }
    return $headers;
}

function tr_header_to_key_map(): array
{
    $map = [];
    foreach (tr_field_definitions() as $key => $def) {
        $map[strtolower(trim($def['label']))] = $key;
        $map[strtolower(trim($def['label'] . ' *'))] = $key;
        $map[strtolower($key)] = $key;
    }
    return $map;
}

/** Ensure table + ID sequence exist. */
function ensure_transportation_requirements_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $pdo = db();
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS transportation_requirements (
              id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              prospect_pk INT UNSIGNED NOT NULL,
              requirement_id VARCHAR(30) NOT NULL,
              customer_name VARCHAR(200) NOT NULL,
              vehicle_type VARCHAR(100) NOT NULL,
              temperature_type VARCHAR(120) NOT NULL,
              requirement_type VARCHAR(100) NOT NULL,
              vehicle_quantity INT UNSIGNED NOT NULL DEFAULT 1,
              vehicle_capacity VARCHAR(50) DEFAULT NULL,
              capacity_unit VARCHAR(10) DEFAULT NULL,
              pickup_location VARCHAR(250) NOT NULL,
              delivery_location VARCHAR(250) NOT NULL,
              route_type VARCHAR(50) DEFAULT NULL,
              distance_km DECIMAL(10,2) DEFAULT NULL,
              trip_frequency VARCHAR(50) NOT NULL,
              estimated_trips_month INT UNSIGNED DEFAULT NULL,
              operating_hours VARCHAR(100) DEFAULT NULL,
              reporting_time VARCHAR(50) DEFAULT NULL,
              temperature_range VARCHAR(100) DEFAULT NULL,
              gps_tracking VARCHAR(10) DEFAULT NULL,
              expected_start_date DATE DEFAULT NULL,
              contract_duration VARCHAR(50) DEFAULT NULL,
              expected_monthly_value DECIMAL(14,2) DEFAULT NULL,
              special_requirements TEXT DEFAULT NULL,
              status VARCHAR(20) NOT NULL DEFAULT 'Draft',
              sort_order INT UNSIGNED NOT NULL DEFAULT 0,
              created_by INT UNSIGNED NOT NULL,
              updated_by INT UNSIGNED DEFAULT NULL,
              created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
              UNIQUE KEY uq_tr_requirement_id (requirement_id),
              KEY idx_tr_prospect (prospect_pk),
              KEY idx_tr_status (status),
              CONSTRAINT fk_tr_prospect FOREIGN KEY (prospect_pk) REFERENCES prospects(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->prepare(
            "INSERT INTO id_sequences (seq_name, prefix, next_number, pad_length)
             VALUES ('transportation_requirement', 'REO-TR-', 1, 4)
             ON DUPLICATE KEY UPDATE prefix = VALUES(prefix)"
        )->execute();
    } catch (Throwable $e) {
        // Ignore during partial install
    }
}

function tr_empty_row(string $customerName = ''): array
{
    $row = [];
    foreach (array_keys(tr_field_definitions()) as $key) {
        $row[$key] = '';
    }
    $row['customer_name'] = $customerName;
    $row['vehicle_quantity'] = '1';
    $row['gps_tracking'] = 'Yes';
    $row['id'] = '';
    $row['status'] = 'Draft';
    return $row;
}

function tr_rows_for_prospect(int $prospectPk): array
{
    ensure_transportation_requirements_schema();
    $stmt = db()->prepare(
        'SELECT * FROM transportation_requirements WHERE prospect_pk = ? ORDER BY sort_order ASC, id ASC'
    );
    $stmt->execute([$prospectPk]);
    return $stmt->fetchAll() ?: [];
}

/**
 * Normalize one requirement array from POST / import.
 */
function tr_normalize_row(array $raw): array
{
    $out = tr_empty_row();
    foreach (array_keys(tr_field_definitions()) as $key) {
        if (!array_key_exists($key, $raw)) {
            continue;
        }
        $val = is_string($raw[$key]) ? trim($raw[$key]) : $raw[$key];
        if (is_string($val)) {
            $val = preg_replace('/\s+/', ' ', $val) ?? $val;
        }
        $out[$key] = $val === null ? '' : (string) $val;
    }
    $out['id'] = (string) ($raw['id'] ?? '');
    $out['status'] = (string) ($raw['status'] ?? 'Draft');
    return $out;
}

/** @return list<string> */
function tr_validate_row(array $row, int $index = 0): array
{
    $errors = [];
    $labelPrefix = 'Row ' . ($index + 1) . ': ';
    $defs = tr_field_definitions();

    foreach ($defs as $key => $def) {
        $val = trim((string) ($row[$key] ?? ''));
        if (!empty($def['required']) && $key !== 'requirement_id' && $val === '') {
            $errors[] = $labelPrefix . $def['label'] . ' is required.';
        }
        if ($val !== '' && !empty($def['options']) && is_callable($def['options'])) {
            $opts = call_user_func($def['options']);
            if (!in_array($val, $opts, true)) {
                $errors[] = $labelPrefix . $def['label'] . ' has an invalid value.';
            }
        }
    }

    $qty = trim((string) ($row['vehicle_quantity'] ?? ''));
    if ($qty !== '' && !preg_match('/^\d+$/', $qty)) {
        $errors[] = $labelPrefix . 'Vehicle Quantity must be a whole number.';
    }
    $dist = trim((string) ($row['distance_km'] ?? ''));
    if ($dist !== '' && !is_numeric($dist)) {
        $errors[] = $labelPrefix . 'Distance (KM) must be a number.';
    }
    $trips = trim((string) ($row['estimated_trips_month'] ?? ''));
    if ($trips !== '' && !preg_match('/^\d+$/', $trips)) {
        $errors[] = $labelPrefix . 'Estimated Trips / Month must be a whole number.';
    }
    $value = trim((string) ($row['expected_monthly_value'] ?? ''));
    if ($value !== '' && !is_numeric($value)) {
        $errors[] = $labelPrefix . 'Expected Monthly Value must be a number.';
    }
    $date = trim((string) ($row['expected_start_date'] ?? ''));
    if ($date !== '') {
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) {
            // Also accept d/m/Y from Excel
            $dt2 = DateTime::createFromFormat('d/m/Y', $date)
                ?: DateTime::createFromFormat('d-m-Y', $date)
                ?: DateTime::createFromFormat('m/d/Y', $date);
            if (!$dt2) {
                $errors[] = $labelPrefix . 'Expected Start Date must be YYYY-MM-DD.';
            }
        }
    }

    return $errors;
}

function tr_parse_date_to_sql(?string $date): ?string
{
    $date = trim((string) $date);
    if ($date === '') {
        return null;
    }
    foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y'] as $fmt) {
        $dt = DateTime::createFromFormat($fmt, $date);
        if ($dt && $dt->format($fmt) === $date) {
            return $dt->format('Y-m-d');
        }
    }
    if (is_numeric($date)) {
        // Excel serial date
        $unix = ((int) $date - 25569) * 86400;
        return gmdate('Y-m-d', $unix);
    }
    return null;
}

/**
 * Save rows for a prospect. $status = Draft|Submitted.
 * Replaces existing set for this prospect (keeps IDs when provided).
 *
 * @param list<array> $rows
 */
function tr_save_rows(int $prospectPk, array $rows, string $status, int $userId): void
{
    ensure_transportation_requirements_schema();
    $pdo = db();
    $keepIds = [];

    $upd = $pdo->prepare(
        "UPDATE transportation_requirements SET
            customer_name=?, vehicle_type=?, temperature_type=?, requirement_type=?,
            vehicle_quantity=?, vehicle_capacity=?, capacity_unit=?,
            pickup_location=?, delivery_location=?, route_type=?, distance_km=?,
            trip_frequency=?, estimated_trips_month=?, operating_hours=?, reporting_time=?,
            temperature_range=?, gps_tracking=?, expected_start_date=?, contract_duration=?,
            expected_monthly_value=?, special_requirements=?, status=?, sort_order=?, updated_by=?
         WHERE id=? AND prospect_pk=?"
    );
    $ins = $pdo->prepare(
        "INSERT INTO transportation_requirements (
            prospect_pk, requirement_id, customer_name, vehicle_type, temperature_type, requirement_type,
            vehicle_quantity, vehicle_capacity, capacity_unit, pickup_location, delivery_location,
            route_type, distance_km, trip_frequency, estimated_trips_month, operating_hours, reporting_time,
            temperature_range, gps_tracking, expected_start_date, contract_duration, expected_monthly_value,
            special_requirements, status, sort_order, created_by
         ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
    );

    $sort = 0;
    foreach ($rows as $row) {
        $row = tr_normalize_row($row);
        $id = (int) ($row['id'] ?? 0);
        $qty = (int) ($row['vehicle_quantity'] !== '' ? $row['vehicle_quantity'] : 1);
        $dist = $row['distance_km'] !== '' ? (float) $row['distance_km'] : null;
        $trips = $row['estimated_trips_month'] !== '' ? (int) $row['estimated_trips_month'] : null;
        $money = $row['expected_monthly_value'] !== '' ? (float) $row['expected_monthly_value'] : null;
        $start = tr_parse_date_to_sql($row['expected_start_date']);

        if ($id > 0) {
            $upd->execute([
                $row['customer_name'], $row['vehicle_type'], $row['temperature_type'], $row['requirement_type'],
                $qty,
                $row['vehicle_capacity'] !== '' ? $row['vehicle_capacity'] : null,
                $row['capacity_unit'] !== '' ? $row['capacity_unit'] : null,
                $row['pickup_location'], $row['delivery_location'],
                $row['route_type'] !== '' ? $row['route_type'] : null,
                $dist,
                $row['trip_frequency'],
                $trips,
                $row['operating_hours'] !== '' ? $row['operating_hours'] : null,
                $row['reporting_time'] !== '' ? $row['reporting_time'] : null,
                $row['temperature_range'] !== '' ? $row['temperature_range'] : null,
                $row['gps_tracking'] !== '' ? $row['gps_tracking'] : null,
                $start,
                $row['contract_duration'] !== '' ? $row['contract_duration'] : null,
                $money,
                $row['special_requirements'] !== '' ? $row['special_requirements'] : null,
                $status,
                $sort,
                $userId,
                $id,
                $prospectPk,
            ]);
            $keepIds[] = $id;
        } else {
            $reqId = next_business_id('transportation_requirement');
            $ins->execute([
                $prospectPk, $reqId,
                $row['customer_name'], $row['vehicle_type'], $row['temperature_type'], $row['requirement_type'],
                $qty,
                $row['vehicle_capacity'] !== '' ? $row['vehicle_capacity'] : null,
                $row['capacity_unit'] !== '' ? $row['capacity_unit'] : null,
                $row['pickup_location'], $row['delivery_location'],
                $row['route_type'] !== '' ? $row['route_type'] : null,
                $dist,
                $row['trip_frequency'],
                $trips,
                $row['operating_hours'] !== '' ? $row['operating_hours'] : null,
                $row['reporting_time'] !== '' ? $row['reporting_time'] : null,
                $row['temperature_range'] !== '' ? $row['temperature_range'] : null,
                $row['gps_tracking'] !== '' ? $row['gps_tracking'] : null,
                $start,
                $row['contract_duration'] !== '' ? $row['contract_duration'] : null,
                $money,
                $row['special_requirements'] !== '' ? $row['special_requirements'] : null,
                $status,
                $sort,
                $userId,
            ]);
            $keepIds[] = (int) $pdo->lastInsertId();
        }
        $sort++;
    }

    if ($keepIds) {
        $in = implode(',', array_fill(0, count($keepIds), '?'));
        $params = $keepIds;
        array_unshift($params, $prospectPk);
        $pdo->prepare("DELETE FROM transportation_requirements WHERE prospect_pk = ? AND id NOT IN ($in)")
            ->execute($params);
    } else {
        $pdo->prepare('DELETE FROM transportation_requirements WHERE prospect_pk = ?')->execute([$prospectPk]);
    }
}

/** Parse uploaded CSV/XLSX into rows keyed by field names. */
function tr_parse_upload_file(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed.');
    }
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, ['csv', 'xlsx', 'xls'], true)) {
        throw new RuntimeException('Upload Excel (.xlsx) or CSV only.');
    }
    if (($file['size'] ?? 0) > 10 * 1024 * 1024) {
        throw new RuntimeException('File too large (max 10 MB).');
    }

    $tmp = (string) $file['tmp_name'];
    if ($ext === 'csv' || $ext === 'xls') {
        // .xls saved as CSV-compatible text also handled here if plain
        return tr_parse_csv_path($tmp);
    }
    return tr_parse_xlsx_path($tmp);
}

function tr_parse_csv_path(string $path): array
{
    $fh = fopen($path, 'rb');
    if (!$fh) {
        throw new RuntimeException('Could not read CSV.');
    }
    $bom = fread($fh, 3);
    if ($bom !== "\xEF\xBB\xBF") {
        rewind($fh);
    }
    $rows = [];
    $headers = null;
    $map = tr_header_to_key_map();
    while (($data = fgetcsv($fh)) !== false) {
        if ($data === [null] || $data === false) {
            continue;
        }
        $first = trim((string) ($data[0] ?? ''));
        if ($first === '' || str_starts_with($first, 'INSTRUCTION') || str_starts_with($first, 'Instructions')) {
            continue;
        }
        if ($headers === null) {
            $headers = [];
            foreach ($data as $i => $h) {
                $h = strtolower(trim((string) $h));
                $headers[$i] = $map[$h] ?? null;
            }
            continue;
        }
        $row = tr_empty_row();
        $any = false;
        foreach ($data as $i => $cell) {
            $key = $headers[$i] ?? null;
            if (!$key) {
                continue;
            }
            $cell = trim((string) $cell);
            if ($cell !== '') {
                $any = true;
            }
            $row[$key] = $cell;
        }
        if ($any && !str_starts_with(strtoupper((string) ($row['customer_name'] ?? '')), 'SAMPLE')) {
            $rows[] = $row;
        }
    }
    fclose($fh);
    return $rows;
}

/** Minimal XLSX reader (first sheet, shared strings). */
function tr_parse_xlsx_path(string $path): array
{
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('Could not open Excel file.');
    }
    $shared = [];
    $ss = $zip->getFromName('xl/sharedStrings.xml');
    if ($ss !== false) {
        $sx = @simplexml_load_string($ss);
        if ($sx) {
            foreach ($sx->si as $si) {
                if (isset($si->t)) {
                    $shared[] = (string) $si->t;
                } else {
                    $text = '';
                    foreach ($si->r as $r) {
                        $text .= (string) $r->t;
                    }
                    $shared[] = $text;
                }
            }
        }
    }
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheet === false) {
        throw new RuntimeException('Excel sheet not found.');
    }
    $sx = @simplexml_load_string($sheet);
    if (!$sx) {
        throw new RuntimeException('Invalid Excel sheet.');
    }
    $sx->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $grid = [];
    foreach ($sx->sheetData->row as $row) {
        $rIdx = (int) $row['r'] - 1;
        foreach ($row->c as $c) {
            $ref = (string) $c['r'];
            if (!preg_match('/^([A-Z]+)(\d+)$/', $ref, $m)) {
                continue;
            }
            $col = 0;
            $letters = $m[1];
            for ($i = 0; $i < strlen($letters); $i++) {
                $col = $col * 26 + (ord($letters[$i]) - 64);
            }
            $col--;
            $type = (string) ($c['t'] ?? '');
            $val = isset($c->v) ? (string) $c->v : '';
            if ($type === 's') {
                $val = $shared[(int) $val] ?? '';
            } elseif ($type === 'inlineStr') {
                $val = isset($c->is->t) ? (string) $c->is->t : '';
            }
            $grid[$rIdx][$col] = $val;
        }
    }
    if (!$grid) {
        return [];
    }
    ksort($grid);
    $map = tr_header_to_key_map();
    $headers = null;
    $out = [];
    foreach ($grid as $rowCells) {
        ksort($rowCells);
        $max = max(array_keys($rowCells));
        $data = [];
        for ($i = 0; $i <= $max; $i++) {
            $data[$i] = trim((string) ($rowCells[$i] ?? ''));
        }
        $first = $data[0] ?? '';
        if ($first === '' || str_starts_with($first, 'INSTRUCTION') || str_starts_with($first, 'Instructions')) {
            continue;
        }
        if ($headers === null) {
            $headers = [];
            foreach ($data as $i => $h) {
                $headers[$i] = $map[strtolower($h)] ?? null;
            }
            continue;
        }
        $row = tr_empty_row();
        $any = false;
        foreach ($data as $i => $cell) {
            $key = $headers[$i] ?? null;
            if (!$key) {
                continue;
            }
            if ($cell !== '') {
                $any = true;
            }
            $row[$key] = $cell;
        }
        if ($any && !str_starts_with(strtoupper((string) ($row['customer_name'] ?? '')), 'SAMPLE')) {
            $out[] = $row;
        }
    }
    return $out;
}

/** Build downloadable XLSX (Data + Lists sheets, dropdowns, sample row). */
function tr_build_xlsx_template(): string
{
    $headers = tr_excel_headers();
    $sample = [
        'SAMPLE – replace with real customer',
        '(auto on save)',
        '14 Ft',
        'Chiller - 0°C to +8°C',
        'Primary Transportation',
        '2',
        '2.5',
        'MT',
        'Pune Warehouse',
        'Mumbai Hub',
        'Round Trip',
        '160',
        'Daily',
        '26',
        '06:00-22:00',
        '06:00',
        '0 to +8',
        'Yes',
        date('Y-m-d', strtotime('+7 days')),
        '12 Months',
        '250000',
        'Driver with PPE; night unloading allowed',
    ];

    $lists = [
        'A' => tr_vehicle_type_options(),
        'B' => tr_temperature_type_options(),
        'C' => tr_requirement_type_options(),
        'D' => tr_capacity_unit_options(),
        'E' => tr_route_type_options(),
        'F' => tr_trip_frequency_options(),
        'G' => tr_gps_tracking_options(),
        'H' => tr_contract_duration_options(),
    ];

    $tmp = tempnam(sys_get_temp_dir(), 'trx');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);

    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
</Types>');

    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');

    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>
  <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
</Relationships>');

    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
 xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="Transportation Requirements" sheetId="1" r:id="rId1"/>
    <sheet name="Lists" sheetId="2" r:id="rId2"/>
  </sheets>
</workbook>');

    // Shared strings
    $strings = [];
    $stringIndex = static function (string $s) use (&$strings): int {
        $strings[] = $s;
        return count($strings) - 1;
    };

    $instr = 'INSTRUCTION: Columns marked * are mandatory. Use dropdowns where provided (Lists sheet). Requirement ID is auto-generated on Save — leave blank or keep sample text. Delete the sample row before import. Dates use YYYY-MM-DD.';
    $instrIdx = $stringIndex($instr);
    $headerIdx = [];
    foreach ($headers as $h) {
        $headerIdx[] = $stringIndex($h);
    }
    $sampleIdx = [];
    foreach ($sample as $v) {
        $sampleIdx[] = $stringIndex((string) $v);
    }
    foreach ($lists as $opts) {
        foreach ($opts as $o) {
            $stringIndex($o);
        }
    }

    // Rebuild string map properly (unique would break indices) — keep sequential as added
    $ssXml = '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'
        . count($strings) . '" uniqueCount="' . count($strings) . '">';
    foreach ($strings as $s) {
        $ssXml .= '<si><t>' . htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></si>';
    }
    $ssXml .= '</sst>';
    $zip->addFromString('xl/sharedStrings.xml', $ssXml);

    // Remap list indices after all strings known — rebuild list string indexes from $strings search
    $find = static function (string $needle) use ($strings): int {
        $i = array_search($needle, $strings, true);
        return $i === false ? 0 : (int) $i;
    };

    $sheet1 = '<?xml version="1.0" encoding="UTF-8"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <sheetData>';
    // Row 1 instruction
    $sheet1 .= '<row r="1"><c r="A1" t="s"><v>' . $instrIdx . '</v></c></row>';
    // Row 2 headers
    $sheet1 .= '<row r="2">';
    foreach ($headerIdx as $i => $idx) {
        $col = tr_xlsx_col($i + 1);
        $sheet1 .= '<c r="' . $col . '2" t="s"><v>' . $idx . '</v></c>';
    }
    $sheet1 .= '</row>';
    // Row 3 sample
    $sheet1 .= '<row r="3">';
    foreach ($sampleIdx as $i => $idx) {
        $col = tr_xlsx_col($i + 1);
        $sheet1 .= '<c r="' . $col . '3" t="s"><v>' . $idx . '</v></c>';
    }
    $sheet1 .= '</row></sheetData>';

    // Dropdowns: C=Vehicle Type(3), D=Temp(4), E=Req Type(5), H=Unit(8), K=Route(11), M=Freq(13), R=GPS(18), T=Contract(20)
    $validations = [
        ['sqref' => 'C3:C500', 'formula' => 'Lists!$A$1:$A$' . count(tr_vehicle_type_options())],
        ['sqref' => 'D3:D500', 'formula' => 'Lists!$B$1:$B$' . count(tr_temperature_type_options())],
        ['sqref' => 'E3:E500', 'formula' => 'Lists!$C$1:$C$' . count(tr_requirement_type_options())],
        ['sqref' => 'H3:H500', 'formula' => 'Lists!$D$1:$D$' . count(tr_capacity_unit_options())],
        ['sqref' => 'K3:K500', 'formula' => 'Lists!$E$1:$E$' . count(tr_route_type_options())],
        ['sqref' => 'M3:M500', 'formula' => 'Lists!$F$1:$F$' . count(tr_trip_frequency_options())],
        ['sqref' => 'R3:R500', 'formula' => 'Lists!$G$1:$G$' . count(tr_gps_tracking_options())],
        ['sqref' => 'T3:T500', 'formula' => 'Lists!$H$1:$H$' . count(tr_contract_duration_options())],
    ];
    $sheet1 .= '<dataValidations count="' . count($validations) . '">';
    foreach ($validations as $v) {
        $sheet1 .= '<dataValidation type="list" allowBlank="1" showErrorMessage="1" sqref="'
            . $v['sqref'] . '"><formula1>' . $v['formula'] . '</formula1></dataValidation>';
    }
    $sheet1 .= '</dataValidations></worksheet>';
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1);

    // Lists sheet
    $maxRows = max(array_map('count', $lists));
    $sheet2 = '<?xml version="1.0" encoding="UTF-8"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    $colLetters = array_keys($lists);
    for ($r = 0; $r < $maxRows; $r++) {
        $sheet2 .= '<row r="' . ($r + 1) . '">';
        foreach ($colLetters as $colLetter) {
            $opts = $lists[$colLetter];
            if (!isset($opts[$r])) {
                continue;
            }
            $idx = $find($opts[$r]);
            $sheet2 .= '<c r="' . $colLetter . ($r + 1) . '" t="s"><v>' . $idx . '</v></c>';
        }
        $sheet2 .= '</row>';
    }
    $sheet2 .= '</sheetData></worksheet>';
    $zip->addFromString('xl/worksheets/sheet2.xml', $sheet2);

    $zip->close();
    $bytes = (string) file_get_contents($tmp);
    @unlink($tmp);
    return $bytes;
}

function tr_xlsx_col(int $n): string
{
    $s = '';
    while ($n > 0) {
        $n--;
        $s = chr(65 + ($n % 26)) . $s;
        $n = intdiv($n, 26);
    }
    return $s;
}

/**
 * Render one requirement card (for Add More).
 *
 * @param array<string,mixed> $row
 */
function render_tr_requirement_card(array $row, int $index, bool $canRemove): void
{
    $row = tr_normalize_row($row);
    $defs = tr_field_definitions();
    echo '<div class="tr-card js-tr-card" data-index="' . (int) $index . '">';
    echo '<div class="tr-card-head">';
    echo '<strong>Requirement #' . ($index + 1) . '</strong>';
    if (!empty($row['requirement_id'])) {
        echo ' <span class="badge">' . e((string) $row['requirement_id']) . '</span>';
    }
    if (!empty($row['status'])) {
        echo ' ' . status_badge((string) $row['status']);
    }
    if ($canRemove) {
        echo '<button type="button" class="btn btn-secondary btn-sm js-tr-remove">Remove</button>';
    }
    echo '</div>';
    echo '<input type="hidden" name="tr[' . $index . '][id]" value="' . e((string) ($row['id'] ?? '')) . '">';
    echo '<input type="hidden" name="tr[' . $index . '][requirement_id]" value="' . e((string) ($row['requirement_id'] ?? '')) . '">';
    echo '<div class="form-grid">';

    foreach ($defs as $key => $def) {
        if ($key === 'requirement_id') {
            echo '<div class="form-group">';
            echo '<label>' . e($def['label']) . '</label>';
            echo '<input type="text" value="' . e((string) ($row['requirement_id'] !== '' ? $row['requirement_id'] : '(auto on save)')) . '" readonly>';
            echo '</div>';
            continue;
        }
        $req = !empty($def['required']) ? ' <span class="required">*</span>' : '';
        $name = 'tr[' . $index . '][' . $key . ']';
        $val = (string) ($row[$key] ?? '');
        $full = in_array($key, ['special_requirements', 'pickup_location', 'delivery_location'], true) ? ' full' : '';
        echo '<div class="form-group' . $full . '">';
        echo '<label>' . e($def['label']) . $req . '</label>';
        if (!empty($def['options']) && is_callable($def['options'])) {
            $opts = call_user_func($def['options']);
            echo '<select name="' . e($name) . '"' . (!empty($def['required']) ? ' required' : '') . '>';
            echo '<option value="">Select</option>';
            foreach ($opts as $opt) {
                $sel = ($val === $opt) ? ' selected' : '';
                echo '<option value="' . e($opt) . '"' . $sel . '>' . e($opt) . '</option>';
            }
            echo '</select>';
        } elseif ($key === 'special_requirements') {
            echo '<textarea name="' . e($name) . '" rows="2">' . e($val) . '</textarea>';
        } elseif ($key === 'expected_start_date') {
            echo '<input type="date" name="' . e($name) . '" value="' . e($val) . '">';
        } elseif (in_array($key, ['vehicle_quantity', 'estimated_trips_month'], true)) {
            echo '<input type="number" min="0" step="1" name="' . e($name) . '" value="' . e($val) . '"'
                . (!empty($def['required']) ? ' required' : '') . '>';
        } elseif (in_array($key, ['distance_km', 'expected_monthly_value', 'vehicle_capacity'], true)) {
            echo '<input type="number" min="0" step="0.01" name="' . e($name) . '" value="' . e($val) . '">';
        } else {
            echo '<input type="text" name="' . e($name) . '" value="' . e($val) . '"'
                . (!empty($def['required']) ? ' required' : '') . '>';
        }
        echo '</div>';
    }
    echo '</div></div>';
}
