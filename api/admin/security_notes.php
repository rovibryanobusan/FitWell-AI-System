<?php

require_once __DIR__ . '/_guard.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    fitwell_json([
        'ok' => false,
        'message' => 'Only GET requests are allowed.'
    ], 405);
}

$admin = fitwell_require_admin();

try {
    $pdo = fitwell_pdo();

    $sql = "
        SELECT *
        FROM (
            SELECT
                'verification' AS log_type,
                al.id AS log_id,
                al.verification_id AS reference_id,
                al.reviewer_id,
                reviewer.full_name AS reviewer_name,
                al.previous_status,
                al.new_status,
                al.decision_note,
                al.created_at
            FROM coach_verification_audit_logs al
            LEFT JOIN users reviewer
                ON reviewer.id = al.reviewer_id

            UNION ALL

            SELECT
                'assignment' AS log_type,
                al.id AS log_id,
                al.assignment_id AS reference_id,
                al.reviewer_id,
                reviewer.full_name AS reviewer_name,
                al.previous_status,
                al.new_status,
                al.decision_note,
                al.created_at
            FROM coach_assignment_audit_logs al
            LEFT JOIN users reviewer
                ON reviewer.id = al.reviewer_id
        ) audit_logs
        ORDER BY created_at DESC, log_id DESC
        LIMIT 250
    ";

    $stmt = $pdo->query($sql);
    $logs = $stmt->fetchAll();

    foreach ($logs as &$log) {
        $log['log_id'] = (int)$log['log_id'];
        $log['reference_id'] = (int)$log['reference_id'];
        $log['reviewer_id'] = $log['reviewer_id'] !== null
            ? (int)$log['reviewer_id']
            : null;
    }
    unset($log);

    fitwell_json([
        'ok' => true,
        'csrfToken' => fitwell_admin_csrf_token(),
        'admin' => [
            'fullName' => (string)$admin['full_name']
        ],
        'logs' => $logs
    ]);

} catch (Throwable $e) {
    fitwell_safe_db_error($e);
}
