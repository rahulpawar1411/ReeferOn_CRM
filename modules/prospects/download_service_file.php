<?php
/**
 * Download an uploaded Service Requirement Excel/CSV for a prospect.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_login();
require_perm('prospects.view');

$rel = str_replace('\\', '/', (string) ($_GET['path'] ?? ''));
$rel = ltrim($rel, '/');
if ($rel === '' || str_contains($rel, '..') || !str_starts_with($rel, 'uploads/service_requirement/')) {
    flash('error', 'Invalid service file path.');
    redirect(base_url('modules/prospects/index.php'));
}

$full = realpath(__DIR__ . '/../../' . $rel);
$root = realpath(__DIR__ . '/../../uploads/service_requirement');
if (!$full || !$root || !is_file($full) || !str_starts_with($full, $root)) {
    flash('error', 'Service file not found.');
    redirect(base_url('modules/prospects/index.php'));
}

$ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
$mime = match ($ext) {
    'csv' => 'text/csv',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    default => 'application/octet-stream',
};

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . basename($full) . '"');
header('Content-Length: ' . (string) filesize($full));
readfile($full);
exit;
