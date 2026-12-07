<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$user = fitwell_require_user();
try {
    $pdo = fitwell_pdo();
    $q = $pdo->prepare("SELECT n.id,n.note_date,n.title,n.body,n.created_at,c.full_name AS coach_name
        FROM coach_client_notes n
        INNER JOIN coach_client_assignments a ON a.coach_id=n.coach_id AND a.client_id=n.client_id AND a.status='active'
        INNER JOIN users c ON c.id=n.coach_id
        WHERE n.client_id=:client AND n.visibility='shared'
        ORDER BY n.note_date DESC,n.id DESC LIMIT 100");
    $q->execute([':client'=>(int)$user['id']]);
    fitwell_json(['ok'=>true,'notes'=>$q->fetchAll()]);
} catch (Throwable $e) { fitwell_safe_db_error($e); }
