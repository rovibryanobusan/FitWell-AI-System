<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$admin = fitwell_require_admin();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    $pdo = fitwell_pdo();
    if ($method === 'GET') {
        $stmt = $pdo->query("SELECT cca.id AS assignment_id, cca.status, cca.assigned_at, cca.updated_at, coach.full_name AS coach_name, coach.email AS coach_email, cv.status AS coach_verification_status, client.full_name AS client_name, client.email AS client_email FROM coach_client_assignments cca INNER JOIN users coach ON coach.id = cca.coach_id INNER JOIN users client ON client.id = cca.client_id LEFT JOIN coach_verifications cv ON cv.user_id = coach.id ORDER BY CASE cca.status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END, cca.updated_at DESC LIMIT 250");
        $items = $stmt->fetchAll();
        $counts = ['pending'=>0,'active'=>0,'inactive'=>0];
        foreach ($pdo->query('SELECT status, COUNT(*) AS total FROM coach_client_assignments GROUP BY status') as $row) if (isset($counts[$row['status']])) $counts[$row['status']] = (int)$row['total'];
        foreach($items as &$item) $item['assignment_id']=(int)$item['assignment_id']; unset($item);
        fitwell_json(['ok'=>true,'csrfToken'=>fitwell_admin_csrf_token(),'admin'=>['fullName'=>$admin['full_name']],'counts'=>$counts,'assignments'=>$items]);
    }
    fitwell_require_post(); fitwell_require_admin_csrf();
    $assignmentId=filter_var($_POST['assignment_id']??null,FILTER_VALIDATE_INT);
    $decision=fitwell_text($_POST['decision']??'',20);
    $note=fitwell_text($_POST['note']??'',1000);
    if(!$assignmentId||!in_array($decision,['approve','reject'],true)) fitwell_json(['ok'=>false,'message'=>'Choose a valid assignment and decision.'],422);
    $pdo->beginTransaction();
    $q=$pdo->prepare('SELECT id, coach_id, client_id, status FROM coach_client_assignments WHERE id = :id LIMIT 1 FOR UPDATE'); $q->execute([':id'=>$assignmentId]); $item=$q->fetch();
    if(!$item){$pdo->rollBack();fitwell_json(['ok'=>false,'message'=>'Assignment request not found.'],404);}
    if($item['status']!=='pending'){$pdo->rollBack();fitwell_json(['ok'=>false,'message'=>'Only pending requests can be reviewed.'],409);}
    if($decision==='approve'){
        $check=$pdo->prepare("SELECT COUNT(*) FROM users u INNER JOIN coach_verifications cv ON cv.user_id=u.id WHERE u.id=:coach AND u.role='coach' AND u.account_status='active' AND cv.status='verified'");$check->execute([':coach'=>(int)$item['coach_id']]);
        $clientCheck=$pdo->prepare("SELECT COUNT(*) FROM users WHERE id=:client AND role='fitness_user' AND account_status='active'");$clientCheck->execute([':client'=>(int)$item['client_id']]);
        if((int)$check->fetchColumn()!==1||(int)$clientCheck->fetchColumn()!==1){$pdo->rollBack();fitwell_json(['ok'=>false,'message'=>'This assignment cannot be approved because the coach or client account is no longer eligible.'],409);}
    }
    $newStatus=$decision==='approve'?'active':'inactive';
    $update=$pdo->prepare('UPDATE coach_client_assignments SET status=:status, assigned_by=:admin, updated_at=CURRENT_TIMESTAMP WHERE id=:id');$update->execute([':status'=>$newStatus,':admin'=>(int)$admin['id'],':id'=>$assignmentId]);
    $audit=$pdo->prepare('INSERT INTO coach_assignment_audit_logs (assignment_id, reviewer_id, previous_status, new_status, decision_note) VALUES (:id, :reviewer, \'pending\', :new_status, :note)');$audit->execute([':id'=>$assignmentId,':reviewer'=>(int)$admin['id'],':new_status'=>$newStatus,':note'=>$note!==''?$note:($decision==='approve'?'Assignment approved by administrator.':'Assignment request declined by administrator.')]);
    $pdo->commit();
    fitwell_json(['ok'=>true,'message'=>$decision==='approve'?'Client assignment approved. The client is now available to the coach.':'Client assignment request declined.']);
} catch (Throwable $e) { if(isset($pdo)&&$pdo instanceof PDO&&$pdo->inTransaction())$pdo->rollBack(); fitwell_safe_db_error($e); }
