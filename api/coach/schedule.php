<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$coach=fitwell_require_coach(); $coachId=(int)$coach['id'];
try {
 $pdo=fitwell_pdo();
 if($_SERVER['REQUEST_METHOD']==='GET'){
  $q=$pdo->prepare("SELECT e.id,e.client_id,COALESCE(u.full_name,'') AS client_name,e.title,e.session_date,e.start_time,e.end_time,e.location,e.details,e.status FROM coach_schedule_events e LEFT JOIN users u ON u.id=e.client_id WHERE e.coach_id=:coach ORDER BY e.session_date DESC,e.start_time DESC LIMIT 250");$q->execute([':coach'=>$coachId]);fitwell_json(['ok'=>true,'events'=>$q->fetchAll()]);
 }
 if($_SERVER['REQUEST_METHOD']==='POST'){
  fitwell_require_coach_csrf();
  $action=trim((string)($_POST['action']??''));
  if($action==='complete'){
   $id=(int)($_POST['id']??0);
   if($id<1)fitwell_json(['ok'=>false,'message'=>'Invalid schedule entry.'],422);
   $u=$pdo->prepare("UPDATE coach_schedule_events SET status='completed' WHERE id=:id AND coach_id=:coach AND status='scheduled'");
   $u->execute([':id'=>$id,':coach'=>$coachId]);
   fitwell_json(['ok'=>true,'message'=>$u->rowCount()?'Session marked as completed.':'Scheduled session not found or already updated.']);
  }
  $id=(int)($_POST['id']??0);
  $clientId=(int)($_POST['client_id']??0);$clientId=$clientId>0?$clientId:null;
  $title=trim((string)($_POST['title']??''));$date=trim((string)($_POST['session_date']??''));$start=trim((string)($_POST['start_time']??''));$end=trim((string)($_POST['end_time']??''));$location=trim((string)($_POST['location']??''));$details=trim((string)($_POST['details']??''));
  if($title===''||mb_strlen($title)>160||!fitwell_valid_date($date)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$start)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$end)||$end<=$start||mb_strlen($location)>500||mb_strlen($details)>3000)fitwell_json(['ok'=>false,'message'=>'Enter a title, valid date, and end time later than the start time.'],422);
  if($clientId!==null){$a=$pdo->prepare("SELECT 1 FROM coach_client_assignments WHERE coach_id=:coach AND client_id=:client AND status='active' LIMIT 1");$a->execute([':coach'=>$coachId,':client'=>$clientId]);if(!$a->fetchColumn())fitwell_json(['ok'=>false,'message'=>'Choose a client currently assigned to you.'],403);}
  if($id>0){
   $owned=$pdo->prepare("SELECT id FROM coach_schedule_events WHERE id=:id AND coach_id=:coach AND status='scheduled' LIMIT 1");
   $owned->execute([':id'=>$id,':coach'=>$coachId]);
   if(!$owned->fetchColumn())fitwell_json(['ok'=>false,'message'=>'Only your scheduled sessions can be edited.'],404);
   $over=$pdo->prepare("SELECT COUNT(*) FROM coach_schedule_events WHERE coach_id=:coach AND id<>:id AND session_date=:date AND status='scheduled' AND start_time < :end AND end_time > :start");
   $over->execute([':coach'=>$coachId,':id'=>$id,':date'=>$date,':start'=>$start.':00',':end'=>$end.':00']);
   if((int)$over->fetchColumn()>0)fitwell_json(['ok'=>false,'message'=>'This time overlaps another scheduled session.'],409);
   $u=$pdo->prepare("UPDATE coach_schedule_events SET client_id=:client,title=:title,session_date=:date,start_time=:start,end_time=:end,location=:location,details=:details WHERE id=:id AND coach_id=:coach AND status='scheduled'");
   $u->execute([':client'=>$clientId,':title'=>$title,':date'=>$date,':start'=>$start.':00',':end'=>$end.':00',':location'=>$location?:null,':details'=>$details?:null,':id'=>$id,':coach'=>$coachId]);
   fitwell_json(['ok'=>true,'message'=>'Session updated.','id'=>$id]);
  }
  $over=$pdo->prepare("SELECT COUNT(*) FROM coach_schedule_events WHERE coach_id=:coach AND session_date=:date AND status='scheduled' AND start_time < :end AND end_time > :start");$over->execute([':coach'=>$coachId,':date'=>$date,':start'=>$start.':00',':end'=>$end.':00']);if((int)$over->fetchColumn()>0)fitwell_json(['ok'=>false,'message'=>'This time overlaps another scheduled session.'],409);
  $i=$pdo->prepare("INSERT INTO coach_schedule_events(coach_id,client_id,title,session_date,start_time,end_time,location,details) VALUES(:coach,:client,:title,:date,:start,:end,:location,:details)");$i->execute([':coach'=>$coachId,':client'=>$clientId,':title'=>$title,':date'=>$date,':start'=>$start.':00',':end'=>$end.':00',':location'=>$location?:null,':details'=>$details?:null]);fitwell_json(['ok'=>true,'message'=>'Session scheduled.','id'=>(int)$pdo->lastInsertId()],201);
 }
 if($_SERVER['REQUEST_METHOD']==='DELETE'){
  fitwell_require_coach_csrf();parse_str(file_get_contents('php://input'),$input);$id=(int)($input['id']??0);if($id<1)fitwell_json(['ok'=>false,'message'=>'Invalid schedule entry.'],422);
  $u=$pdo->prepare("UPDATE coach_schedule_events SET status='cancelled' WHERE id=:id AND coach_id=:coach AND status='scheduled'");$u->execute([':id'=>$id,':coach'=>$coachId]);fitwell_json(['ok'=>true,'message'=>$u->rowCount()?'Session cancelled.':'Scheduled session not found.']);
 }
 fitwell_json(['ok'=>false,'message'=>'Method not allowed.'],405);
}catch(Throwable $e){fitwell_safe_db_error($e);}
