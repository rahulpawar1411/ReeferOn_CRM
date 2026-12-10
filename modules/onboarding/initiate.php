<?php
/**
 * Initiate onboarding (fallback)
 *
 * Preferred flow: set Prospect status to Completed — onboarding starts automatically.
 * This page remains for Completed prospects that somehow have no onboarding yet.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_perm('onboarding.edit');
ensure_prospect_status_schema();

$prospectPk = (int) ($_GET['prospect_id'] ?? 0);

$stmt = db()->prepare('SELECT * FROM prospects WHERE id = ?');
$stmt->execute([$prospectPk]);
$p = $stmt->fetch();

if (!$p) {
    flash('error', 'Prospect not found.');
    redirect(base_url('modules/prospects/index.php'));
}

if (!in_array($p['status'], ['Completed', 'Commercial Approved'], true)
    && normalize_prospect_status((string) $p['status']) !== 'Completed'
) {
    flash('error', 'Set prospect status to Completed to move into Onboarding. Current: ' . $p['status']);
    redirect(base_url('modules/prospects/view.php?id=' . $prospectPk));
}

try {
    // Ensure status is Completed first (Commercial Approved → Completed)
    if (normalize_prospect_status((string) $p['status']) !== 'Completed') {
        change_prospect_status($prospectPk, 'Completed', 'Moved to onboarding');
    }
    $onb = ensure_onboarding_for_completed_prospect($prospectPk);
    if (!$onb) {
        throw new RuntimeException('Could not start onboarding.');
    }
    flash('success', 'Onboarding ready: ' . $onb['onboarding_id'] . '. Continue with details.', 'create');
    redirect(base_url('modules/onboarding/edit.php?id=' . $onb['id']));
} catch (Throwable $e) {
    flash('error', 'Could not start onboarding: ' . $e->getMessage());
    redirect(base_url('modules/prospects/view.php?id=' . $prospectPk));
}
