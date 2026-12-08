<?php
/**
 * Report data helpers
 *
 * Shared SQL for each report type. Returns [headers, rows, title].
 * Used by view.php and export.php.
 */
function report_dataset(string $type): array
{
    $pdo = db();

    // Pick the SQL + column headers for this report type
    switch ($type) {
        case 'prospects':
            $rows = $pdo->query(
                "SELECT prospect_id, company_name, contact_person, mobile, city, business_type,
                        service_required, salesperson_name, status, lead_creation_date
                 FROM prospects ORDER BY id DESC"
            )->fetchAll(PDO::FETCH_NUM);
            return [
                ['Prospect ID', 'Company', 'Contact', 'Mobile', 'City', 'Business Type', 'Service', 'Salesperson', 'Status', 'Created'],
                $rows,
                'Prospect Report',
            ];

        case 'pipeline':
            $rows = $pdo->query(
                "SELECT status, COUNT(*) AS cnt
                 FROM prospects WHERE status <> 'Inactive'
                 GROUP BY status ORDER BY cnt DESC"
            )->fetchAll(PDO::FETCH_NUM);
            return [['Status', 'Count'], $rows, 'Prospect Status Report'];

        case 'salesperson':
            $rows = $pdo->query(
                "SELECT salesperson_name,
                        COUNT(*) AS total,
                        SUM(status = 'Completed') AS converted,
                        SUM(status = 'Lost') AS lost,
                        SUM(status = 'Open') AS open_count
                 FROM prospects
                 WHERE status <> 'Inactive'
                 GROUP BY salesperson_name
                 ORDER BY total DESC"
            )->fetchAll(PDO::FETCH_NUM);
            return [
                ['Salesperson', 'Total Prospects', 'Completed', 'Lost', 'Open'],
                $rows,
                'Salesperson Performance Report',
            ];

        case 'lead_progression':
        case 'followups': // legacy report key
            $rows = $pdo->query(
                "SELECT f.progression_date, f.interaction_type, f.status, f.discussion_summary,
                        f.prospect_id, f.company_name, f.created_by_name
                 FROM lead_progressions f
                 ORDER BY f.progression_date DESC, f.id DESC"
            )->fetchAll(PDO::FETCH_NUM);
            return [
                ['Progression Date', 'Type', 'Status', 'Discussion', 'Prospect ID', 'Company', 'Created By'],
                $rows,
                'Lead Progression Report',
            ];

        case 'commercial_approval':
            $rows = $pdo->query(
                "SELECT p.prospect_id, p.company_name, p.contact_person, p.mobile, p.business_type,
                        p.status, p.salesperson_name, p.updated_at,
                        o.onboarding_id, o.commercial_reference, o.overall_status AS onboarding_status
                 FROM prospects p
                 LEFT JOIN onboarding o ON o.prospect_pk = p.id
                 WHERE p.status = 'Completed'
                 ORDER BY p.id DESC"
            )->fetchAll(PDO::FETCH_NUM);
            return [
                [
                    'Prospect ID', 'Company', 'Contact', 'Mobile', 'Business Type',
                    'Status', 'Salesperson', 'Updated',
                    'Onboarding ID', 'Commercial Reference', 'Onboarding Status',
                ],
                $rows,
                'Completed Prospects Report',
            ];

        case 'onboarding':
            $rows = $pdo->query(
                "SELECT onboarding_id, prospect_id, customer_name, gstin, overall_status,
                        service_required, created_at
                 FROM onboarding ORDER BY id DESC"
            )->fetchAll(PDO::FETCH_NUM);
            return [
                ['Onboarding ID', 'Prospect ID', 'Customer', 'GSTIN', 'Status', 'Service', 'Created'],
                $rows,
                'Onboarding Report',
            ];

        case 'pending_approvals':
            $rows = $pdo->query(
                "SELECT o.onboarding_id, o.customer_name, o.gstin, o.overall_status,
                        a.department, a.status, a.created_at
                 FROM onboarding_approvals a
                 JOIN onboarding o ON o.id = a.onboarding_pk
                 WHERE a.status = 'Pending' AND o.overall_status IN ('Submitted','In Approval')
                 ORDER BY a.id"
            )->fetchAll(PDO::FETCH_NUM);
            return [
                ['Onboarding ID', 'Customer', 'GSTIN', 'Onboarding Status', 'Department', 'Approval', 'Created'],
                $rows,
                'Pending Approval Report',
            ];

        case 'customers':
            $rows = $pdo->query(
                "SELECT customer_code, customer_name, contact_person, mobile, gstin,
                        business_type, source, status, created_at
                 FROM customers ORDER BY id DESC"
            )->fetchAll(PDO::FETCH_NUM);
            return [
                ['Customer Code', 'Name', 'Contact', 'Mobile', 'GSTIN', 'Business Type', 'Source', 'Status', 'Created'],
                $rows,
                'Customer Master Report',
            ];

        case 'customers_status':
            $rows = $pdo->query(
                "SELECT status, COUNT(*) AS cnt FROM customers GROUP BY status ORDER BY status"
            )->fetchAll(PDO::FETCH_NUM);
            $detail = $pdo->query(
                "SELECT customer_code, customer_name, status, source, mobile
                 FROM customers ORDER BY status, customer_name"
            )->fetchAll(PDO::FETCH_NUM);
            // Prefer detail sheet for export usefulness
            return [
                ['Customer Code', 'Name', 'Status', 'Source', 'Mobile'],
                $detail,
                'Active / Inactive Customer Report',
            ];

        default:
            throw new InvalidArgumentException('Unknown report type.');
    }
}

function report_types(): array
{
    return [
        'prospects',
        'pipeline',
        'salesperson',
        'lead_progression',
        'commercial_approval',
        'onboarding',
        'pending_approvals',
        'customers',
        'customers_status',
    ];
}
