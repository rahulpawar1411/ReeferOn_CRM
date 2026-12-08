<?php
/**
 * Complete lead progression
 *
 * Marks an open lead progression item as Completed, then returns to the list.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_perm('lead_progression.create');
ensure_lead_progression_schema();

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM lead_progressions WHERE id = ?');
$stmt->execute([$id]);
$f = $stmt->fetch();

if (!$f) {
    flash('error', 'Lead progression item not found.');
    redirect(base_url('modules/lead_progression/index.php'));
}

if ($f['status'] !== 'Open') {
    flash('error', 'Lead progression is already ' . $f['status'] . '.');
    redirect(base_url('modules/lead_progression/index.php'));
}

$user = current_user();

// Mark this lead progression item completed
try {
    $upd = db()->prepare("UPDATE lead_progressions SET status = 'Completed' WHERE id = ?");
    $upd->execute([$id]);
    write_audit('lead_progression', $f['prospect_id'], 'COMPLETE', 'Open', 'Completed');
    flash('success', 'Lead progression marked completed.');
} catch (Throwable $e) {
    flash('error', 'Could not complete: ' . $e->getMessage());
}

$tab = $_GET['tab'] ?? 'today';
redirect(base_url('modules/lead_progression/index.php?tab=' . urlencode($tab)));
