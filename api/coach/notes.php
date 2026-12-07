<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$coach = fitwell_require_coach();
$coachId = (int)$coach['id'];
try {
    $pdo = fitwell_pdo();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $q = $pdo->prepare("SELECT n.id,n.client_id,u.full_name AS client_name,n.note_date,n.title,n.body,n.visibility,n.created_at FROM coach_client_notes n INNER JOIN users u ON u.id=n.client_id INNER JOIN coach_client_assignments a ON a.coach_id=n.coach_id AND a.client_id=n.client_id AND a.status='active' WHERE n.coach_id=:coach ORDER BY n.note_date DESC,n.id DESC LIMIT 200");
        $q->execute([':coach'=>$coachId]);
        fitwell_json(['ok'=>true,'notes'=>$q->fetchAll()]);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        fitwell_require_coach_csrf();
        $clientId=(int)($_POST['client_id']??0); $date=trim((string)($_POST['note_date']??''));
        $title=trim((string)($_POST['title']??'')); $body=trim((string)($_POST['body']??'')); $visibility=(($_POST['visibility']??'private')==='shared')?'shared':'private';
        if($clientId<1 || !fitwell_valid_date($date) || $title==='' || mb_strlen($title)>160 || $body==='' || mb_strlen($body)>5000) fitwell_json(['ok'=>false,'message'=>'Complete the client, valid date, title, and note (maximum 5,000 characters).'],422);
        $a=$pdo->prepare("SELECT 1 FROM coach_client_assignments WHERE coach_id=:coach AND client_id=:client AND status='active' LIMIT 1");$a->execute([':coach'=>$coachId,':client'=>$clientId]);
        if(!$a->fetchColumn()) fitwell_json(['ok'=>false,'message'=>'You can only write notes for clients currently assigned to you.'],403);
        $i=$pdo->prepare('INSERT INTO coach_client_notes (coach_id,client_id,note_date,title,body,visibility) VALUES (:coach,:client,:date,:title,:body,:visibility)');$i->execute([':coach'=>$coachId,':client'=>$clientId,':date'=>$date,':title'=>$title,':body'=>$body,':visibility'=>$visibility]);
        fitwell_json(['ok'=>true,'message'=>'Coaching note saved.','id'=>(int)$pdo->lastInsertId()],201);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        fitwell_require_coach_csrf(); parse_str(file_get_contents('php://input'),$input); $id=(int)($input['id']??0);
        if($id<1) fitwell_json(['ok'=>false,'message'=>'Invalid note.'],422);
        $d=$pdo->prepare('DELETE FROM coach_client_notes WHERE id=:id AND coach_id=:coach');$d->execute([':id'=>$id,':coach'=>$coachId]);
        fitwell_json(['ok'=>true,'message'=>$d->rowCount()?'Note deleted.':'Note not found.']);
    }
    fitwell_json(['ok'=>false,'message'=>'Method not allowed.'],405);
} catch(Throwable $e){fitwell_safe_db_error($e);}
