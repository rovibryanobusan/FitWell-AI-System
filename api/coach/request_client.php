<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
fitwell_require_post();
$coach = fitwell_require_coach();
fitwell_require_coach_csrf();
$email = strtolower(fitwell_text($_POST['client_email'] ?? '', 190));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fitwell_json(['ok'=>false,'message'=>'Enter a valid client email address.'],422);
if (hash_equals(strtolower((string)$coach['email']), $email)) fitwell_json(['ok'=>false,'message'=>'You cannot request an assignment to your own coach account.'],422);
try {
    $pdo = fitwell_pdo();
    $find = $pdo->prepare("SELECT id FROM users WHERE email = :email AND role = 'fitness_user' AND account_status = 'active' LIMIT 1");
    $find->execute([':email'=>$email]);
    $clientId = $find->fetchColumn();
    $genericMessage = 'If this email belongs to an active FitWell fitness-user account, the assignment request is now available for administrator review.';
    if (!$clientId) fitwell_json(['ok'=>true,'message'=>$genericMessage],202);
    $clientId = (int)$clientId;
    $coachId = (int)$coach['id'];
    $pdo->beginTransaction();
    $existing = $pdo->prepare('SELECT id, status FROM coach_client_assignments WHERE coach_id = :coach AND client_id = :client LIMIT 1 FOR UPDATE');
    $existing->execute([':coach'=>$coachId,':client'=>$clientId]);
    $row = $existing->fetch();
    if (!$row) {
        $insert = $pdo->prepare("INSERT INTO coach_client_assignments (coach_id, client_id, assigned_by, status) VALUES (:coach, :client, NULL, 'pending')");
        $insert->execute([':coach'=>$coachId, ':client'=>$clientId]);
        $assignmentId = (int)$pdo->lastInsertId();
        $audit = $pdo->prepare('INSERT INTO coach_assignment_audit_logs (assignment_id, reviewer_id, previous_status, new_status, decision_note) VALUES (:id, NULL, NULL, \'pending\', \'Assignment requested by coach.\')');
        $audit->execute([':id'=>$assignmentId]);
    } elseif ($row['status'] === 'inactive') {
        $assignmentId = (int)$row['id'];
        $update = $pdo->prepare("UPDATE coach_client_assignments SET status = 'pending', assigned_by = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $update->execute([':id'=>$assignmentId]);
        $audit = $pdo->prepare("INSERT INTO coach_assignment_audit_logs (assignment_id, reviewer_id, previous_status, new_status, decision_note) VALUES (:id, NULL, 'inactive', 'pending', 'Coach requested assignment again.')");
        $audit->execute([':id'=>$assignmentId]);
    }
    $pdo->commit();
    fitwell_json(['ok'=>true,'message'=>$genericMessage],202);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    fitwell_safe_db_error($e);
}
