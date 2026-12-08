<?php
/**
 * Seed prospects ready for Initiate Customer Onboarding
 * (status = Completed, no onboarding row yet).
 *
 * Run: php sql/seed_onboarding_ready_demo.php
 */
require_once __DIR__ . '/../includes/functions.php';

ensure_auth_schema();
ensure_prospect_location_schema();
ensure_dropdown_options_schema();

$pdo = db();
$userId = (int) $pdo->query("SELECT id FROM users WHERE user_id = 'system' LIMIT 1")->fetchColumn();
$userName = 'System User';
if (!$userId) {
    $row = $pdo->query('SELECT id, employee_name FROM users ORDER BY id ASC LIMIT 1')->fetch();
    if (!$row) {
        fwrite(STDERR, "No users found. Seed auth first.\n");
        exit(1);
    }
    $userId = (int) $row['id'];
    $userName = (string) ($row['employee_name'] ?: 'Demo User');
}

$demos = [
    [
        'company' => 'Arctic Dairy Logistics Demo',
        'contact' => 'Amit Verma',
        'designation' => 'Manager',
        'mobile' => '9988776655',
        'email' => 'amit@arcticdairy.demo',
        'business_type' => 'Frozen',
        'industry' => 'Dairy & Ice Cream',
        'region' => 'West',
        'pincode' => '411001',
        'city' => 'Pune',
        'service' => 'Transportation',
        'temp' => 'Chiller - 0°C to +8°C',
        'details' => 'Daily chiller runs Pune ↔ Mumbai. Ready for onboarding demo.',
        'monthly' => 220000,
        'lead_source' => 'Direct',
        'marker' => 'DEMO-ONB-READY-1',
    ],
    [
        'company' => 'SnowPeak Pharma Demo',
        'contact' => 'Neha Kapoor',
        'designation' => 'Senior Manager',
        'mobile' => '9876501234',
        'email' => 'neha@snowpeak.demo',
        'business_type' => 'Chiller',
        'industry' => 'Pharmaceuticals',
        'region' => 'North',
        'pincode' => '110001',
        'city' => 'Delhi',
        'service' => '3PL Services',
        'temp' => 'Frozen -18°C to -25°C',
        'details' => 'Frozen pharma lanes. Commercial approved — ready to onboard.',
        'monthly' => 350000,
        'lead_source' => 'Reference',
        'marker' => 'DEMO-ONB-READY-2',
    ],
];

foreach ($demos as $d) {
    $exists = $pdo->prepare("SELECT id, prospect_id, status, pipeline_stage FROM prospects WHERE remarks = ? LIMIT 1");
    $exists->execute([$d['marker']]);
    $row = $exists->fetch();
    if ($row) {
        $onb = $pdo->prepare('SELECT id, onboarding_id FROM onboarding WHERE prospect_pk = ?');
        $onb->execute([(int) $row['id']]);
        $onboarding = $onb->fetch();
        if ($onboarding) {
            echo "exists {$d['marker']} {$row['prospect_id']} (already has onboarding {$onboarding['onboarding_id']})\n";
        } else {
            // Keep stage ready if somehow changed
            if ($row['status'] !== 'Completed') {
                $pdo->prepare("UPDATE prospects SET status = 'Completed', pipeline_stage = 'Completed' WHERE id = ?")
                    ->execute([(int) $row['id']]);
            }
            echo "ready {$d['marker']} {$row['prospect_id']} – open prospect and Initiate Customer Onboarding\n";
        }
        continue;
    }

    try {
        $prospectId = next_business_id('prospect');
        $pdo->beginTransaction();

        $ins = $pdo->prepare(
            "INSERT INTO prospects (
                prospect_id, lead_creation_date, company_name, contact_person, designation,
                mobile, email, business_type, industry, region, pincode, city,
                service_required, temperature_requirement, requirement_details,
                estimated_monthly_business, lead_source, salesperson_id, salesperson_name,
                pipeline_stage, next_progression_date, remarks, status, created_by
             ) VALUES (
                ?, CURDATE(), ?, ?, ?,
                ?, ?, ?, ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?, ?,
                'Completed', DATE_ADD(CURDATE(), INTERVAL 3 DAY), ?, 'Completed', ?
             )"
        );
        $ins->execute([
            $prospectId,
            $d['company'],
            $d['contact'],
            $d['designation'],
            $d['mobile'],
            $d['email'],
            $d['business_type'],
            $d['industry'],
            $d['region'],
            $d['pincode'],
            $d['city'],
            $d['service'],
            $d['temp'],
            $d['details'],
            $d['monthly'],
            $d['lead_source'],
            $userId,
            $userName,
            $d['marker'],
            $userId,
        ]);
        $pk = (int) $pdo->lastInsertId();

        $hist = $pdo->prepare(
            "INSERT INTO prospect_stage_history
             (prospect_pk, from_stage, to_stage, remarks, updated_by, updated_by_name)
             VALUES (?, NULL, 'Open', 'Demo prospect created', ?, ?),
                    (?, 'Open', 'Completed', 'Rates accepted – ready for onboarding', ?, ?)"
        );
        $hist->execute([
            $pk, $userId, $userName,
            $pk, $userId, $userName,
        ]);

        // Also show on Lead Progression → Today
        $pdo->prepare(
            "INSERT INTO lead_progressions
             (prospect_pk, prospect_id, company_name, contact_person, progression_date,
              interaction_type, discussion_summary, next_progression_date, remarks,
              status, created_by, created_by_name)
             VALUES (?, ?, ?, ?, CURDATE(), 'Phone Call', ?, DATE_ADD(CURDATE(), INTERVAL 2 DAY),
                     'DEMO-ONB-READY-LP', 'Open', ?, ?)"
        )->execute([
            $pk,
            $prospectId,
            $d['company'],
            $d['contact'],
            'Demo call – completed, ready to initiate onboarding.',
            $userId,
            $userName,
        ]);

        $pdo->commit();
        echo "created {$prospectId} id={$pk} – {$d['company']} (Completed)\n";
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        fwrite(STDERR, 'FAIL ' . $d['company'] . ': ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
}

$ready = (int) $pdo->query(
    "SELECT COUNT(*) FROM prospects p
     LEFT JOIN onboarding o ON o.prospect_pk = p.id
     WHERE p.status = 'Completed'
       AND o.id IS NULL"
)->fetchColumn();

echo "completed_without_onboarding={$ready}\n";
echo "OK – open a Completed prospect and click Initiate Customer Onboarding\n";
