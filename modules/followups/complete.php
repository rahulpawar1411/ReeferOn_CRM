<?php
require_once __DIR__ . '/../../includes/functions.php';
$qs = $_SERVER['QUERY_STRING'] ?? '';
redirect(base_url('modules/lead_progression/complete.php' . ($qs !== '' ? '?' . $qs : '')));
