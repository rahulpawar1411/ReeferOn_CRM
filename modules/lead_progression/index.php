<?php
/**
 * Lead Progression list
 *
 * Tabs for today / completed / all call & meeting tasks.
 */
$pageTitle = 'Lead Progression';
$currentPage = 'lead_progression';
require_once __DIR__ . '/../../includes/functions.php';
require_perm('lead_progression.view');
ensure_lead_progression_schema();

$tab = $_GET['tab'] ?? 'today';
$allowedTabs = ['today', 'completed', 'all'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'today';
}

$today = date('Y-m-d');

// Filter rows by selected tab
switch ($tab) {
    case 'today':
        $where = " WHERE status = 'Open' AND progression_date = ?";
        $order = ' ORDER BY id DESC';
        $params = [$today];
        break;
    case 'completed':
        $where = " WHERE status = 'Completed'";
        $order = ' ORDER BY updated_at DESC, id DESC';
        $params = [];
        break;
    default:
        $where = '';
        $order = ' ORDER BY progression_date DESC, id DESC';
        $params = [];
}

[$rows, $pg] = paginate_sql(
    'SELECT COUNT(*) FROM lead_progressions' . $where,
    'SELECT * FROM lead_progressions' . $where . $order,
    $params,
    page_size_default()
);

$keepQuery = ['tab' => $tab];
$renderLeadProgressionRows = static function (array $rows): string {
    ob_start();
    foreach ($rows as $r): ?>
                <tr>
                    <td><?= e($r['progression_date']) ?></td>
                    <td>
                        <a href="<?= e(base_url('modules/prospects/view.php?id=' . $r['prospect_pk'])) ?>">
                            <?= e($r['prospect_id']) ?>
                        </a>
                    </td>
                    <td><?= e($r['company_name']) ?></td>
                    <td><?= e($r['contact_person']) ?></td>
                    <td><?= e($r['interaction_type']) ?></td>
                    <td><?= e($r['next_progression_date'] ?? '-') ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                    <td><?= e($r['created_by_name']) ?></td>
                    <td>
                        <?php if ($r['status'] === 'Open' && can('lead_progression.create')): ?>
                            <a href="<?= e(base_url('modules/lead_progression/complete.php?id=' . $r['id'])) ?>">Complete</a>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                </tr>
    <?php endforeach;
    return (string) ob_get_clean();
};

if (wants_ajax()) {
    json_response(lazy_ajax_payload($pg, $renderLeadProgressionRows($rows), $keepQuery));
}

// Counts for tabs
$countStmt = db()->prepare("SELECT
    SUM(CASE WHEN status='Open' AND progression_date = CURDATE() THEN 1 ELSE 0 END) AS today_c,
    SUM(CASE WHEN status='Completed' THEN 1 ELSE 0 END) AS completed_c,
    COUNT(*) AS all_c
  FROM lead_progressions");
$countStmt->execute();
$counts = $countStmt->fetch() ?: [
    'today_c' => 0, 'completed_c' => 0, 'all_c' => 0,
];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="toolbar">
    <?php if (can('lead_progression.create')): ?>
        <a class="btn" href="<?= e(base_url('modules/lead_progression/create.php')) ?>">Add Lead Progression</a>
    <?php endif; ?>
</div>

<div class="tabs">
    <a class="<?= $tab === 'today' ? 'active' : '' ?>" href="?tab=today">Today (<?= (int) $counts['today_c'] ?>)</a>
    <a class="<?= $tab === 'completed' ? 'active' : '' ?>" href="?tab=completed">Completed (<?= (int) $counts['completed_c'] ?>)</a>
    <a class="<?= $tab === 'all' ? 'active' : '' ?>" href="?tab=all">All (<?= (int) $counts['all_c'] ?>)</a>
</div>

<div class="card">
    <h2>Lead Progression List</h2>
    <p class="step-note"><strong>Lead Progression:</strong> Check Today items and mark done with <em>Complete</em>. This is your sales chase list before onboarding.</p>
    <?php if (!$rows): ?>
        <div class="empty">No lead progression items in this tab.</div>
    <?php else: ?>
        <table class="data" data-lazy="1">
            <thead>
            <tr>
                <th>Date</th>
                <th>Prospect</th>
                <th>Company</th>
                <th>Contact</th>
                <th>Type</th>
                <th>Next</th>
                <th>Status</th>
                <th>By</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?= $renderLeadProgressionRows($rows) ?>
            </tbody>
        </table>
        <?php render_pagination($pg, $keepQuery); ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
