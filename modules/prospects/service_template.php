<?php
/**
 * Download Service Requirement Excel/CSV template
 *
 * Templates live in /templates/service_requirement/{slug}.xlsx|.xls|.csv
 */
require_once __DIR__ . '/../../includes/functions.php';
require_login();

$service = sanitize_option_value($_GET['service'] ?? '', 100);
if ($service === '' || !in_array($service, service_required_options(), true)) {
    flash('error', 'Unknown Service Requirement for template.');
    redirect(base_url('modules/prospects/index.php'));
}

$path = service_requirement_template_file($service);
if ($path === null) {
    flash('error', 'Template file not found for: ' . $service . '. Place it under templates/service_requirement/.');
    redirect(base_url('modules/prospects/create.php'));
}

$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = match ($ext) {
    'csv' => 'text/csv',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    default => 'application/octet-stream',
};
$downloadName = service_requirement_template_slug($service) . '_template.' . $ext;

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . (string) filesize($path));
header('Cache-Control: private, max-age=0, must-revalidate');
readfile($path);
exit;
