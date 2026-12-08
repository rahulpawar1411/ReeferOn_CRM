<?php
/**
 * One-time / safe migrate: followups → lead_progressions
 * Run: php sql/migrate_lead_progression.php
 */
require_once __DIR__ . '/../includes/functions.php';
ensure_lead_progression_schema();

$pdo = db();
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
echo in_array('lead_progressions', $tables, true) ? "OK table lead_progressions\n" : "MISSING lead_progressions\n";
echo in_array('followups', $tables, true) ? "WARN old followups still exists\n" : "OK old followups gone\n";

$pCols = $pdo->query('SHOW COLUMNS FROM prospects')->fetchAll(PDO::FETCH_COLUMN);
echo in_array('next_progression_date', $pCols, true) ? "OK prospects.next_progression_date\n" : "MISSING next_progression_date\n";
echo in_array('next_followup_date', $pCols, true) ? "WARN next_followup_date still exists\n" : "OK next_followup_date gone\n";

if (in_array('lead_progressions', $tables, true)) {
    $cols = $pdo->query('SHOW COLUMNS FROM lead_progressions')->fetchAll(PDO::FETCH_COLUMN);
    echo in_array('progression_date', $cols, true) ? "OK progression_date\n" : "MISSING progression_date\n";
}

$roles = $pdo->query('SELECT name, permissions_json FROM roles')->fetchAll();
foreach ($roles as $r) {
    $hasOld = str_contains((string) $r['permissions_json'], 'followups.');
    $hasNew = str_contains((string) $r['permissions_json'], 'lead_progression.');
    echo $r['name'] . ': new=' . ($hasNew ? 'yes' : 'no') . ' old=' . ($hasOld ? 'yes' : 'no') . "\n";
}
echo "DONE\n";
