<?php
/**
 * Storage / Warehousing Requirement Form – helpers, schema, save.
 * (Storage = Warehousing; same form.)
 */

function sr_storage_type_options(): array
{
    return storage_type_options();
}

function sr_requirement_type_options(): array
{
    return [
        'Dedicated Warehousing',
        'Shared Warehousing',
        'Bonded Storage',
        'Cross Dock',
        'Overflow / Seasonal',
        'Other',
    ];
}

function sr_capacity_unit_options(): array
{
    return ['Pallets', 'MT', 'CBM', 'Sq Ft', 'Positions', 'Other'];
}

function sr_pallet_type_options(): array
{
    return ['Standard', 'Euro', 'Plastic', 'Chep', 'Other'];
}

function sr_pallet_size_options(): array
{
    return ['1200x1000', '1200x800', '1100x1100', 'Other'];
}

function sr_storage_configuration_options(): array
{
    return [
        'Floor Stack',
        'Selective Rack',
        'Drive-In',
        'Push Back',
        'Pallet Shuttle',
        'Mezzanine',
        'Other',
    ];
}

function sr_storage_duration_options(): array
{
    return ['Short Term', 'Long Term', 'Seasonal', 'Open / Ongoing', 'Other'];
}

function sr_volume_unit_options(): array
{
    return ['Pallets', 'Cases', 'MT', 'CBM', 'Units', 'Other'];
}

function sr_handling_requirement_options(): array
{
    return ['Manual', 'Semi-Automated', 'Fully Automated', 'Other'];
}

function sr_value_added_services_options(): array
{
    return ['None', 'Labeling', 'Kitting', 'Repacking', 'Sorting', 'Other'];
}

function sr_inventory_management_options(): array
{
    return ['FIFO', 'FEFO', 'LIFO', 'Batch / Lot', 'Other'];
}

function sr_wms_requirement_options(): array
{
    return ['Yes', 'No'];
}

function sr_contract_duration_options(): array
{
    return ['3 Months', '6 Months', '12 Months', '24 Months', 'Open / Ongoing', 'Other'];
}

/** Column / form field definitions (* = mandatory). */
function sr_field_definitions(): array
{
    return [
        'customer_name' => ['label' => 'Customer Name', 'required' => true],
        'requirement_id' => ['label' => 'Requirement ID', 'required' => false],
        'storage_type' => ['label' => 'Storage Type', 'required' => true, 'options' => 'sr_storage_type_options'],
        'requirement_type' => ['label' => 'Requirement Type', 'required' => true, 'options' => 'sr_requirement_type_options'],
        'location_city' => ['label' => 'Location / City', 'required' => true],
        'pincode' => ['label' => 'Pincode', 'required' => false],
        'required_capacity' => ['label' => 'Required Capacity', 'required' => true],
        'capacity_unit' => ['label' => 'Capacity Unit', 'required' => true, 'options' => 'sr_capacity_unit_options'],
        'average_stock_holding' => ['label' => 'Average Stock Holding', 'required' => false],
        'peak_storage_capacity' => ['label' => 'Peak Storage Capacity', 'required' => false],
        'number_of_skus' => ['label' => 'Number of SKUs', 'required' => false],
        'pallet_type' => ['label' => 'Pallet Type', 'required' => false, 'options' => 'sr_pallet_type_options'],
        'pallet_size' => ['label' => 'Pallet Size', 'required' => false, 'options' => 'sr_pallet_size_options'],
        'storage_configuration' => ['label' => 'Storage Configuration', 'required' => false, 'options' => 'sr_storage_configuration_options'],
        'storage_duration' => ['label' => 'Storage Duration', 'required' => false, 'options' => 'sr_storage_duration_options'],
        'inbound_volume' => ['label' => 'Inbound Volume', 'required' => false],
        'inbound_unit' => ['label' => 'Inbound Unit', 'required' => false, 'options' => 'sr_volume_unit_options'],
        'outbound_volume' => ['label' => 'Outbound Volume', 'required' => false],
        'outbound_unit' => ['label' => 'Outbound Unit', 'required' => false, 'options' => 'sr_volume_unit_options'],
        'handling_requirement' => ['label' => 'Handling Requirement', 'required' => false, 'options' => 'sr_handling_requirement_options'],
        'value_added_services' => ['label' => 'Value Added Services', 'required' => false, 'options' => 'sr_value_added_services_options'],
        'inventory_management' => ['label' => 'Inventory Management', 'required' => false, 'options' => 'sr_inventory_management_options'],
        'wms_requirement' => ['label' => 'WMS Requirement', 'required' => false, 'options' => 'sr_wms_requirement_options'],
        'operating_hours' => ['label' => 'Operating Hours', 'required' => false],
        'manpower_equipment' => ['label' => 'Manpower / Equipment Requirement', 'required' => false],
        'expected_start_date' => ['label' => 'Expected Start Date', 'required' => false],
        'contract_duration' => ['label' => 'Contract Duration', 'required' => false, 'options' => 'sr_contract_duration_options'],
        'expected_monthly_value' => ['label' => 'Expected Monthly Value (INR)', 'required' => false],
        'special_requirements' => ['label' => 'Special Requirements / Remarks', 'required' => false],
    ];
}

function sr_excel_headers(): array
{
    $headers = [];
    foreach (sr_field_definitions() as $def) {
        $headers[] = $def['label'] . (!empty($def['required']) ? ' *' : '');
    }
    return $headers;
}

function sr_xlsx_col(int $n): string
{
    $s = '';
    while ($n > 0) {
        $n--;
        $s = chr(65 + ($n % 26)) . $s;
        $n = intdiv($n, 26);
    }
    return $s;
}

/** Build downloadable XLSX matching Storage Requirement Form fields. */
function sr_build_xlsx_template(): string
{
    $headers = sr_excel_headers();
    $lists = [
        'A' => sr_storage_type_options(),
        'B' => sr_requirement_type_options(),
        'C' => sr_capacity_unit_options(),
        'D' => sr_pallet_type_options(),
        'E' => sr_pallet_size_options(),
        'F' => sr_storage_configuration_options(),
        'G' => sr_storage_duration_options(),
        'H' => sr_volume_unit_options(),
        'I' => sr_handling_requirement_options(),
        'J' => sr_value_added_services_options(),
        'K' => sr_inventory_management_options(),
        'L' => sr_wms_requirement_options(),
        'M' => sr_contract_duration_options(),
    ];

    $tmp = tempnam(sys_get_temp_dir(), 'srx');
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
    <sheet name="Storage Requirements" sheetId="1" r:id="rId1"/>
    <sheet name="Lists" sheetId="2" r:id="rId2"/>
  </sheets>
</workbook>');

    $strings = [];
    $stringIndex = static function (string $s) use (&$strings): int {
        $strings[] = $s;
        return count($strings) - 1;
    };

    $instr = 'INSTRUCTION: Columns marked * are mandatory. Use dropdowns where provided (Lists sheet). Requirement ID is auto-generated on Save — leave blank. Dates use YYYY-MM-DD.';
    $instrIdx = $stringIndex($instr);
    $headerIdx = [];
    foreach ($headers as $h) {
        $headerIdx[] = $stringIndex($h);
    }
    foreach ($lists as $opts) {
        foreach ($opts as $o) {
            $stringIndex($o);
        }
    }

    $ssXml = '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'
        . count($strings) . '" uniqueCount="' . count($strings) . '">';
    foreach ($strings as $s) {
        $ssXml .= '<si><t>' . htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></si>';
    }
    $ssXml .= '</sst>';
    $zip->addFromString('xl/sharedStrings.xml', $ssXml);

    $find = static function (string $needle) use ($strings): int {
        $i = array_search($needle, $strings, true);
        return $i === false ? 0 : (int) $i;
    };

    $sheet1 = '<?xml version="1.0" encoding="UTF-8"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <sheetData>';
    $sheet1 .= '<row r="1"><c r="A1" t="s"><v>' . $instrIdx . '</v></c></row>';
    $sheet1 .= '<row r="2">';
    foreach ($headerIdx as $i => $idx) {
        $col = sr_xlsx_col($i + 1);
        $sheet1 .= '<c r="' . $col . '2" t="s"><v>' . $idx . '</v></c>';
    }
    $sheet1 .= '</row></sheetData>';

    // C=Storage Type(3), D=Req Type(4), H=Capacity Unit(8), L=Pallet Type(12), M=Pallet Size(13),
    // N=Config(14), O=Duration(15), Q=Inbound Unit(17), S=Outbound Unit(19), T=Handling(20),
    // U=VAS(21), V=Inventory(22), W=WMS(23), AA=Contract(27)
    $validations = [
        ['sqref' => 'C3:C500', 'formula' => 'Lists!$A$1:$A$' . count(sr_storage_type_options())],
        ['sqref' => 'D3:D500', 'formula' => 'Lists!$B$1:$B$' . count(sr_requirement_type_options())],
        ['sqref' => 'H3:H500', 'formula' => 'Lists!$C$1:$C$' . count(sr_capacity_unit_options())],
        ['sqref' => 'L3:L500', 'formula' => 'Lists!$D$1:$D$' . count(sr_pallet_type_options())],
        ['sqref' => 'M3:M500', 'formula' => 'Lists!$E$1:$E$' . count(sr_pallet_size_options())],
        ['sqref' => 'N3:N500', 'formula' => 'Lists!$F$1:$F$' . count(sr_storage_configuration_options())],
        ['sqref' => 'O3:O500', 'formula' => 'Lists!$G$1:$G$' . count(sr_storage_duration_options())],
        ['sqref' => 'Q3:Q500', 'formula' => 'Lists!$H$1:$H$' . count(sr_volume_unit_options())],
        ['sqref' => 'S3:S500', 'formula' => 'Lists!$H$1:$H$' . count(sr_volume_unit_options())],
        ['sqref' => 'T3:T500', 'formula' => 'Lists!$I$1:$I$' . count(sr_handling_requirement_options())],
        ['sqref' => 'U3:U500', 'formula' => 'Lists!$J$1:$J$' . count(sr_value_added_services_options())],
        ['sqref' => 'V3:V500', 'formula' => 'Lists!$K$1:$K$' . count(sr_inventory_management_options())],
        ['sqref' => 'W3:W500', 'formula' => 'Lists!$L$1:$L$' . count(sr_wms_requirement_options())],
        ['sqref' => 'AA3:AA500', 'formula' => 'Lists!$M$1:$M$' . count(sr_contract_duration_options())],
    ];
    $sheet1 .= '<dataValidations count="' . count($validations) . '">';
    foreach ($validations as $v) {
        $sheet1 .= '<dataValidation type="list" allowBlank="1" showErrorMessage="1" sqref="'
            . $v['sqref'] . '"><formula1>' . $v['formula'] . '</formula1></dataValidation>';
    }
    $sheet1 .= '</dataValidations></worksheet>';
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1);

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

function ensure_storage_requirements_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $pdo = db();
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS storage_requirements (
              id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              prospect_pk INT UNSIGNED NOT NULL,
              requirement_id VARCHAR(30) NOT NULL,
              customer_name VARCHAR(200) NOT NULL,
              storage_type VARCHAR(120) NOT NULL,
              requirement_type VARCHAR(100) NOT NULL,
              location_city VARCHAR(150) NOT NULL,
              pincode VARCHAR(20) DEFAULT NULL,
              required_capacity VARCHAR(50) NOT NULL,
              capacity_unit VARCHAR(30) NOT NULL,
              average_stock_holding VARCHAR(50) DEFAULT NULL,
              peak_storage_capacity VARCHAR(50) DEFAULT NULL,
              number_of_skus INT UNSIGNED DEFAULT NULL,
              pallet_type VARCHAR(50) DEFAULT NULL,
              pallet_size VARCHAR(50) DEFAULT NULL,
              storage_configuration VARCHAR(80) DEFAULT NULL,
              storage_duration VARCHAR(50) DEFAULT NULL,
              inbound_volume VARCHAR(50) DEFAULT NULL,
              inbound_unit VARCHAR(30) DEFAULT NULL,
              outbound_volume VARCHAR(50) DEFAULT NULL,
              outbound_unit VARCHAR(30) DEFAULT NULL,
              handling_requirement VARCHAR(50) DEFAULT NULL,
              value_added_services VARCHAR(80) DEFAULT NULL,
              inventory_management VARCHAR(50) DEFAULT NULL,
              wms_requirement VARCHAR(10) DEFAULT NULL,
              operating_hours VARCHAR(100) DEFAULT NULL,
              manpower_equipment TEXT DEFAULT NULL,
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
              UNIQUE KEY uq_sr_requirement_id (requirement_id),
              KEY idx_sr_prospect (prospect_pk),
              KEY idx_sr_status (status),
              CONSTRAINT fk_sr_prospect FOREIGN KEY (prospect_pk) REFERENCES prospects(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->prepare(
            "INSERT INTO id_sequences (seq_name, prefix, next_number, pad_length)
             VALUES ('storage_requirement', 'REO-SR-', 1, 4)
             ON DUPLICATE KEY UPDATE prefix = VALUES(prefix)"
        )->execute();
    } catch (Throwable $e) {
        // Ignore during partial install
    }
}

function sr_empty_row(string $customerName = ''): array
{
    $row = [];
    foreach (array_keys(sr_field_definitions()) as $key) {
        $row[$key] = '';
    }
    $row['customer_name'] = $customerName;
    $row['wms_requirement'] = 'Yes';
    $row['id'] = '';
    $row['status'] = 'Draft';
    return $row;
}

function sr_rows_for_prospect(int $prospectPk): array
{
    ensure_storage_requirements_schema();
    $stmt = db()->prepare(
        'SELECT * FROM storage_requirements WHERE prospect_pk = ? ORDER BY sort_order ASC, id ASC'
    );
    $stmt->execute([$prospectPk]);
    return $stmt->fetchAll() ?: [];
}

function sr_normalize_row(array $raw): array
{
    $out = sr_empty_row();
    foreach (array_keys(sr_field_definitions()) as $key) {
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
function sr_validate_row(array $row, int $index = 0): array
{
    $errors = [];
    $labelPrefix = 'Row ' . ($index + 1) . ': ';
    $defs = sr_field_definitions();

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

    $pin = trim((string) ($row['pincode'] ?? ''));
    if ($pin !== '' && !preg_match('/^\d{4,10}$/', $pin)) {
        $errors[] = $labelPrefix . 'Pincode must be 4–10 digits.';
    }
    $skus = trim((string) ($row['number_of_skus'] ?? ''));
    if ($skus !== '' && !preg_match('/^\d+$/', $skus)) {
        $errors[] = $labelPrefix . 'Number of SKUs must be a whole number.';
    }
    $value = trim((string) ($row['expected_monthly_value'] ?? ''));
    if ($value !== '' && !is_numeric($value)) {
        $errors[] = $labelPrefix . 'Expected Monthly Value must be a number.';
    }
    $date = trim((string) ($row['expected_start_date'] ?? ''));
    if ($date !== '') {
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) {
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

function sr_parse_date_to_sql(?string $date): ?string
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
        $unix = ((int) $date - 25569) * 86400;
        return gmdate('Y-m-d', $unix);
    }
    return null;
}

/**
 * @param list<array> $rows
 */
function sr_save_rows(int $prospectPk, array $rows, string $status, int $userId): void
{
    ensure_storage_requirements_schema();
    $pdo = db();
    $keepIds = [];

    $upd = $pdo->prepare(
        "UPDATE storage_requirements SET
            customer_name=?, storage_type=?, requirement_type=?, location_city=?, pincode=?,
            required_capacity=?, capacity_unit=?, average_stock_holding=?, peak_storage_capacity=?,
            number_of_skus=?, pallet_type=?, pallet_size=?, storage_configuration=?, storage_duration=?,
            inbound_volume=?, inbound_unit=?, outbound_volume=?, outbound_unit=?,
            handling_requirement=?, value_added_services=?, inventory_management=?, wms_requirement=?,
            operating_hours=?, manpower_equipment=?, expected_start_date=?, contract_duration=?,
            expected_monthly_value=?, special_requirements=?, status=?, sort_order=?, updated_by=?
         WHERE id=? AND prospect_pk=?"
    );
    $ins = $pdo->prepare(
        "INSERT INTO storage_requirements (
            prospect_pk, requirement_id, customer_name, storage_type, requirement_type, location_city, pincode,
            required_capacity, capacity_unit, average_stock_holding, peak_storage_capacity, number_of_skus,
            pallet_type, pallet_size, storage_configuration, storage_duration,
            inbound_volume, inbound_unit, outbound_volume, outbound_unit,
            handling_requirement, value_added_services, inventory_management, wms_requirement,
            operating_hours, manpower_equipment, expected_start_date, contract_duration,
            expected_monthly_value, special_requirements, status, sort_order, created_by
         ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
    );

    $nullIfEmpty = static function (string $v): ?string {
        return $v !== '' ? $v : null;
    };

    $sort = 0;
    foreach ($rows as $row) {
        $row = sr_normalize_row($row);
        $id = (int) ($row['id'] ?? 0);
        $skus = $row['number_of_skus'] !== '' ? (int) $row['number_of_skus'] : null;
        $money = $row['expected_monthly_value'] !== '' ? (float) $row['expected_monthly_value'] : null;
        $start = sr_parse_date_to_sql($row['expected_start_date']);

        $common = [
            $row['customer_name'],
            $row['storage_type'],
            $row['requirement_type'],
            $row['location_city'],
            $nullIfEmpty($row['pincode']),
            $row['required_capacity'],
            $row['capacity_unit'],
            $nullIfEmpty($row['average_stock_holding']),
            $nullIfEmpty($row['peak_storage_capacity']),
            $skus,
            $nullIfEmpty($row['pallet_type']),
            $nullIfEmpty($row['pallet_size']),
            $nullIfEmpty($row['storage_configuration']),
            $nullIfEmpty($row['storage_duration']),
            $nullIfEmpty($row['inbound_volume']),
            $nullIfEmpty($row['inbound_unit']),
            $nullIfEmpty($row['outbound_volume']),
            $nullIfEmpty($row['outbound_unit']),
            $nullIfEmpty($row['handling_requirement']),
            $nullIfEmpty($row['value_added_services']),
            $nullIfEmpty($row['inventory_management']),
            $nullIfEmpty($row['wms_requirement']),
            $nullIfEmpty($row['operating_hours']),
            $nullIfEmpty($row['manpower_equipment']),
            $start,
            $nullIfEmpty($row['contract_duration']),
            $money,
            $nullIfEmpty($row['special_requirements']),
            $status,
            $sort,
        ];

        if ($id > 0) {
            $upd->execute(array_merge($common, [$userId, $id, $prospectPk]));
            $keepIds[] = $id;
        } else {
            $reqId = next_business_id('storage_requirement');
            $ins->execute(array_merge([$prospectPk, $reqId], $common, [$userId]));
            $keepIds[] = (int) $pdo->lastInsertId();
        }
        $sort++;
    }

    if ($keepIds) {
        $in = implode(',', array_fill(0, count($keepIds), '?'));
        $params = $keepIds;
        array_unshift($params, $prospectPk);
        $pdo->prepare("DELETE FROM storage_requirements WHERE prospect_pk = ? AND id NOT IN ($in)")
            ->execute($params);
    } else {
        $pdo->prepare('DELETE FROM storage_requirements WHERE prospect_pk = ?')->execute([$prospectPk]);
    }
}

/**
 * @param array<string,mixed> $row
 */
function render_sr_requirement_card(array $row, int $index, bool $canRemove): void
{
    $row = sr_normalize_row($row);
    $defs = sr_field_definitions();
    echo '<div class="tr-card js-sr-card" data-index="' . (int) $index . '">';
    echo '<div class="tr-card-head">';
    echo '<strong>Requirement #' . ($index + 1) . '</strong>';
    if (!empty($row['requirement_id'])) {
        echo ' <span class="badge">' . e((string) $row['requirement_id']) . '</span>';
    }
    if (!empty($row['status'])) {
        echo ' ' . status_badge((string) $row['status']);
    }
    if ($canRemove) {
        echo '<button type="button" class="btn btn-secondary btn-sm js-sr-remove">Remove</button>';
    }
    echo '</div>';
    echo '<input type="hidden" name="sr[' . $index . '][id]" value="' . e((string) ($row['id'] ?? '')) . '">';
    echo '<input type="hidden" name="sr[' . $index . '][requirement_id]" value="' . e((string) ($row['requirement_id'] ?? '')) . '">';
    echo '<div class="form-grid">';

    $fullKeys = ['special_requirements', 'manpower_equipment', 'location_city'];
    $numberKeys = ['number_of_skus'];
    $decimalKeys = ['expected_monthly_value', 'required_capacity', 'average_stock_holding', 'peak_storage_capacity', 'inbound_volume', 'outbound_volume'];

    foreach ($defs as $key => $def) {
        if ($key === 'requirement_id') {
            echo '<div class="form-group">';
            echo '<label>' . e($def['label']) . '</label>';
            echo '<input type="text" value="' . e((string) ($row['requirement_id'] !== '' ? $row['requirement_id'] : '(auto on save)')) . '" readonly>';
            echo '</div>';
            continue;
        }
        $req = !empty($def['required']) ? ' <span class="required">*</span>' : '';
        $name = 'sr[' . $index . '][' . $key . ']';
        $val = (string) ($row[$key] ?? '');
        $full = in_array($key, $fullKeys, true) ? ' full' : '';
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
        } elseif (in_array($key, ['special_requirements', 'manpower_equipment'], true)) {
            echo '<textarea name="' . e($name) . '" rows="2">' . e($val) . '</textarea>';
        } elseif ($key === 'expected_start_date') {
            echo '<input type="date" name="' . e($name) . '" value="' . e($val) . '">';
        } elseif (in_array($key, $numberKeys, true)) {
            echo '<input type="number" min="0" step="1" name="' . e($name) . '" value="' . e($val) . '">';
        } elseif (in_array($key, $decimalKeys, true)) {
            echo '<input type="number" min="0" step="0.01" name="' . e($name) . '" value="' . e($val) . '"'
                . (!empty($def['required']) ? ' required' : '') . '>';
        } else {
            echo '<input type="text" name="' . e($name) . '" value="' . e($val) . '"'
                . (!empty($def['required']) ? ' required' : '') . '>';
        }
        echo '</div>';
    }
    echo '</div></div>';
}
