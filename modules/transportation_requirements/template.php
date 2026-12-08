<?php
/**
 * Download Transportation Requirement template.
 * Prefers user file in templates/service_requirement/, else generates from form fields.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_login();

$path = service_requirement_template_file('Transportation');
if ($path !== null) {
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $mime = match ($ext) {
        'csv' => 'text/csv',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        default => 'application/octet-stream',
    };
    $filename = 'transportation_requirement_template.' . $ext;
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . (string) filesize($path));
    header('Cache-Control: private, max-age=0, must-revalidate');
    readfile($path);
    exit;
}

$bytes = tr_build_xlsx_template();
$filename = 'transportation_requirement_template.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . (string) strlen($bytes));
header('Cache-Control: private, max-age=0, must-revalidate');
echo $bytes;
exit;
