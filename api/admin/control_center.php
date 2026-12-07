<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../config/ai.php';
$admin = fitwell_require_admin();
$pdo = fitwell_pdo();

function fitwell_admin_audit(PDO $pdo, array $admin, string $action, string $target, ?int $targetId, string $description, array $metadata = []): void
{
    $stmt = $pdo->prepare('INSERT INTO admin_action_audit_logs (admin_id, action_type, target_type, target_id, description, metadata_json) VALUES (:admin, :action, :target, :target_id, :description, :metadata)');
    $stmt->execute([
        ':admin' => (int)$admin['id'],
        ':action' => $action,
        ':target' => $target,
        ':target_id' => $targetId,
        ':description' => substr($description, 0, 1000),
        ':metadata' => $metadata ? json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
    ]);
}

function fitwell_admin_bool(mixed $value): int
{
    return in_array((string)$value, ['1', 'true', 'on', 'yes'], true) ? 1 : 0;
}

function fitwell_admin_nullable_number(mixed $raw, float $max = 100000): ?float
{
    $raw = trim((string)($raw ?? ''));
    if ($raw === '') return null;
    if (!is_numeric($raw)) return null;
    $number = (float)$raw;
    if (!is_finite($number) || $number < 0 || $number > $max) return null;
    return round($number, 2);
}

function fitwell_admin_table_exists(PDO $pdo, string $table): bool
{
    $allowed = ['users','fitness_profiles','workout_logs','nutrition_logs','water_logs','progress_records','coach_verifications','coach_client_assignments','daily_checkins','exercise_performance_logs','coach_ai_client_summaries','coach_ai_periodic_reports','coach_training_plans','coach_training_plan_progress','coach_assignment_audit_logs','coach_verification_audit_logs','subscription_plans','user_subscriptions','nutrition_food_catalog','exercise_catalog_overrides','system_settings','admin_action_audit_logs'];
    if (!in_array($table, $allowed, true)) return false;
    $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));
    return (bool)$stmt->fetchColumn();
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    if ($method === 'GET') {
        $action = fitwell_text($_GET['action'] ?? 'overview', 40);
        if ($action === 'overview') {
            $counts = [];
            $counts['total_users'] = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            $counts['fitness_users'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='fitness_user'")->fetchColumn();
            $counts['coaches'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='coach'")->fetchColumn();
            $counts['active_accounts'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE account_status='active'")->fetchColumn();
            $counts['suspended_accounts'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE account_status='suspended'")->fetchColumn();
            $counts['pending_coaches'] = (int)$pdo->query("SELECT COUNT(*) FROM coach_verifications WHERE status IN ('pending','needs_info')")->fetchColumn();
            $counts['active_assignments'] = (int)$pdo->query("SELECT COUNT(*) FROM coach_client_assignments WHERE status='active'")->fetchColumn();
            $counts['workouts_30d'] = (int)$pdo->query('SELECT COUNT(*) FROM workout_logs WHERE workout_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)')->fetchColumn();
            $counts['nutrition_days_30d'] = (int)$pdo->query('SELECT COUNT(DISTINCT DATE(logged_at)) FROM nutrition_logs WHERE logged_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)')->fetchColumn();
            $counts['active_subscriptions'] = fitwell_admin_table_exists($pdo, 'user_subscriptions') ? (int)$pdo->query("SELECT COUNT(*) FROM user_subscriptions WHERE status IN ('active','trial') AND (end_date IS NULL OR end_date >= CURDATE())")->fetchColumn() : 0;
            $recent = $pdo->query("SELECT id, full_name, email, role, account_status, created_at FROM users ORDER BY created_at DESC, id DESC LIMIT 8")->fetchAll();
            $byRole = $pdo->query("SELECT role, COUNT(*) AS total FROM users GROUP BY role ORDER BY role")->fetchAll();
            $byStatus = $pdo->query("SELECT account_status, COUNT(*) AS total FROM users GROUP BY account_status ORDER BY account_status")->fetchAll();
            fitwell_json(['ok'=>true,'csrfToken'=>fitwell_admin_csrf_token(),'counts'=>$counts,'users_by_role'=>$byRole,'users_by_status'=>$byStatus,'recent_users'=>$recent]);
        }


        if ($action === 'analytics') {
            $daily = $pdo->query("
                SELECT d.day,
                    (SELECT COUNT(*) FROM users u WHERE DATE(u.created_at)=d.day) AS registrations,
                    (SELECT COUNT(*) FROM workout_logs w WHERE DATE(w.workout_date)=d.day) AS workouts,
                    (SELECT COUNT(*) FROM nutrition_logs n WHERE DATE(n.logged_at)=d.day) AS meal_entries,
                    (SELECT COUNT(*) FROM water_logs wl WHERE DATE(wl.consumed_at)=d.day) AS water_entries
                FROM (
                    SELECT DATE_SUB(CURDATE(), INTERVAL seq DAY) AS day
                    FROM (
                        SELECT 0 AS seq UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                        UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                        UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
                        UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
                        UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
                        UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
                    ) days
                ) d ORDER BY d.day ASC
            ")->fetchAll();
            $totals = [
                'registrations_30d' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn(),
                'workouts_30d' => (int)$pdo->query("SELECT COUNT(*) FROM workout_logs WHERE workout_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")->fetchColumn(),
                'meal_entries_30d' => (int)$pdo->query("SELECT COUNT(*) FROM nutrition_logs WHERE logged_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn(),
                'water_entries_30d' => (int)$pdo->query("SELECT COUNT(*) FROM water_logs WHERE consumed_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn(),
                'active_users_30d' => (int)$pdo->query("SELECT COUNT(DISTINCT user_id) FROM workout_logs WHERE workout_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")->fetchColumn()
            ];
            $goals = $pdo->query("SELECT COALESCE(NULLIF(fp.fitness_goal,''),'Not specified') AS goal, COUNT(*) AS total FROM fitness_profiles fp GROUP BY fp.fitness_goal ORDER BY total DESC LIMIT 8")->fetchAll();
            fitwell_json(['ok'=>true,'totals'=>$totals,'daily'=>$daily,'goals'=>$goals]);
        }

        if ($action === 'users') {
            $q = fitwell_text($_GET['q'] ?? '', 100);
            $role = fitwell_text($_GET['role'] ?? 'all', 30);
            $status = fitwell_text($_GET['status'] ?? 'all', 30);
            $where = [];
            $params = [];
            if (in_array($role, ['fitness_user','coach','admin'], true)) { $where[] = 'u.role = :role'; $params[':role']=$role; }
            if (in_array($status, ['active','suspended','disabled'], true)) { $where[] = 'u.account_status = :status'; $params[':status']=$status; }
            if ($q !== '') { $where[]='(u.full_name LIKE :name_q OR u.email LIKE :email_q)'; $params[':name_q']='%'.$q.'%'; $params[':email_q']='%'.$q.'%'; }
            $sql = "SELECT u.id,u.full_name,u.email,u.role,u.account_status,u.email_verified_at,u.created_at, fp.fitness_goal, cv.status AS coach_verification_status FROM users u LEFT JOIN fitness_profiles fp ON fp.user_id=u.id LEFT JOIN coach_verifications cv ON cv.user_id=u.id";
            if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
            $sql .= ' ORDER BY u.created_at DESC,u.id DESC LIMIT 300';
            $stmt=$pdo->prepare($sql);$stmt->execute($params);$rows=$stmt->fetchAll();
            fitwell_json(['ok'=>true,'users'=>$rows]);
        }

        if ($action === 'coaches') {
            $q=fitwell_text($_GET['q']??'',100);$where="u.role='coach'";$params=[];
            if($q!==''){$where.=' AND (u.full_name LIKE :q1 OR u.email LIKE :q2 OR cv.specialization LIKE :q3)';$like='%'.$q.'%';$params=[':q1'=>$like,':q2'=>$like,':q3'=>$like];}
            $stmt=$pdo->prepare("SELECT u.id,u.full_name,u.email,u.account_status,u.created_at,cv.status AS verification_status,cv.specialization,cv.experience_years,cv.credential_name,cv.issuing_organization, (SELECT COUNT(*) FROM coach_client_assignments cca WHERE cca.coach_id=u.id AND cca.status='active') AS active_clients, (SELECT COUNT(*) FROM coach_training_plans ctp WHERE ctp.coach_id=u.id) AS training_plans FROM users u LEFT JOIN coach_verifications cv ON cv.user_id=u.id WHERE $where ORDER BY u.created_at DESC LIMIT 250");
            $stmt->execute($params);fitwell_json(['ok'=>true,'coaches'=>$stmt->fetchAll()]);
        }

        if ($action === 'plans') {
            $rows=$pdo->query('SELECT p.*, (SELECT COUNT(*) FROM user_subscriptions s WHERE s.plan_id=p.id) AS subscription_count FROM subscription_plans p ORDER BY p.is_active DESC,p.plan_name')->fetchAll();
            fitwell_json(['ok'=>true,'plans'=>$rows]);
        }

        if ($action === 'subscriptions') {
            $rows=$pdo->query("SELECT s.id,s.user_id,s.plan_id,s.status,s.start_date,s.end_date,s.admin_notes,s.created_at,u.full_name,u.email,p.plan_name,p.price,p.billing_cycle FROM user_subscriptions s INNER JOIN users u ON u.id=s.user_id INNER JOIN subscription_plans p ON p.id=s.plan_id ORDER BY s.created_at DESC LIMIT 250")->fetchAll();
            $users=$pdo->query("SELECT id,full_name,email FROM users WHERE role='fitness_user' ORDER BY full_name LIMIT 500")->fetchAll();
            $plans=$pdo->query('SELECT id,plan_name,price,billing_cycle FROM subscription_plans WHERE is_active=1 ORDER BY plan_name')->fetchAll();
            fitwell_json(['ok'=>true,'subscriptions'=>$rows,'users'=>$users,'plans'=>$plans]);
        }

        if ($action === 'exercises') {
            $path=dirname(__DIR__,2).'/private_uploads/exercise_library/exercises.json';
            if(!is_file($path)||!is_readable($path)) fitwell_json(['ok'=>false,'message'=>'The local exercise catalog is not available.'],503);
            $data=json_decode((string)file_get_contents($path),true);
            if(!is_array($data)||count($data)<100) fitwell_json(['ok'=>false,'message'=>'The local exercise catalog is incomplete or invalid.'],503);
            $q=fitwell_text($_GET['q']??'',100);$stmt=$pdo->query('SELECT exercise_id,is_enabled,admin_note FROM exercise_catalog_overrides');$overrides=[];
            foreach($stmt->fetchAll() as $r)$overrides[(string)$r['exercise_id']]=$r;
            $items=[];
            foreach($data as $item){if(!is_array($item)||empty($item['id'])||empty($item['name']))continue;$id=(string)$item['id'];$name=(string)$item['name'];if($q!==''&&stripos($name,$q)===false)continue;$ov=$overrides[$id]??null;$items[]=['id'=>$id,'name'=>$name,'equipment'=>(string)($item['equipment']??''),'body_part'=>(string)($item['bodyPart']??''),'target'=>(string)($item['target']??''),'difficulty'=>(string)($item['difficulty']??''),'is_enabled'=>$ov?(int)$ov['is_enabled']:1,'admin_note'=>$ov?(string)($ov['admin_note']??''):'' ];}
            usort($items,static fn($a,$b)=>strcasecmp($a['name'],$b['name']));
            fitwell_json(['ok'=>true,'total'=>count($items),'exercises'=>array_slice($items,0,400)]);
        }

        if ($action === 'foods') {
            $q=fitwell_text($_GET['q']??'',100);$where='1=1';$params=[];
            if($q!==''){$where='(food_name LIKE :name OR category LIKE :category)';$params=[':name'=>'%'.$q.'%',':category'=>'%'.$q.'%'];}
            $stmt=$pdo->prepare("SELECT id,food_name,serving_size,category,calories,protein_g,carbohydrates_g,fats_g,is_active,updated_at FROM nutrition_food_catalog WHERE $where ORDER BY is_active DESC,food_name LIMIT 300");$stmt->execute($params);
            fitwell_json(['ok'=>true,'foods'=>$stmt->fetchAll()]);
        }

        if ($action === 'settings') {
            $rows=$pdo->query('SELECT setting_key,setting_value,updated_at FROM system_settings')->fetchAll();$settings=[];foreach($rows as $row)$settings[$row['setting_key']]=$row['setting_value'];
            $settings['configured_model']=defined('FITWELL_AI_MODEL')?FITWELL_AI_MODEL:'Not configured';
            $settings['api_key_configured']=defined('FITWELL_AI_API_KEY') && trim((string)FITWELL_AI_API_KEY)!=='' && FITWELL_AI_API_KEY!=='PASTE_API_KEY_HERE';
            fitwell_json(['ok'=>true,'settings'=>$settings]);
        }

        if ($action === 'audit') {
            $q=fitwell_text($_GET['q']??'',100);$params=[];$where='1=1';
            if($q!==''){$where='(a.description LIKE :q1 OR a.action_type LIKE :q2 OR a.target_type LIKE :q3 OR a.admin_name LIKE :q4)';$like='%'.$q.'%';$params=[':q1'=>$like,':q2'=>$like,':q3'=>$like,':q4'=>$like];}
            $union = "SELECT a.id,a.action_type,a.target_type,a.target_id,a.description,a.created_at,u.full_name AS admin_name FROM admin_action_audit_logs a LEFT JOIN users u ON u.id=a.admin_id
                UNION ALL
                SELECT al.id,CONCAT('coach_verification_',al.new_status) AS action_type,'coach_verification' AS target_type,al.verification_id AS target_id,CONCAT('Coach ',COALESCE(c.full_name,'(account unavailable)'),': ',COALESCE(al.previous_status,'new'),' → ',al.new_status,IF(al.decision_note IS NULL OR al.decision_note='','',CONCAT(' · ',al.decision_note))) AS description,al.created_at,r.full_name AS admin_name FROM coach_verification_audit_logs al LEFT JOIN coach_verifications cv ON cv.id=al.verification_id LEFT JOIN users c ON c.id=cv.user_id LEFT JOIN users r ON r.id=al.reviewer_id
                UNION ALL
                SELECT al.id,CONCAT('client_assignment_',al.new_status) AS action_type,'client_assignment' AS target_type,al.assignment_id AS target_id,CONCAT('Client assignment ',al.assignment_id,': ',COALESCE(al.previous_status,'new'),' → ',al.new_status,IF(al.decision_note IS NULL OR al.decision_note='','',CONCAT(' · ',al.decision_note))) AS description,al.created_at,r.full_name AS admin_name FROM coach_assignment_audit_logs al LEFT JOIN users r ON r.id=al.reviewer_id";
            $stmt=$pdo->prepare("SELECT * FROM ($union) a WHERE $where ORDER BY a.created_at DESC,a.id DESC LIMIT 300");$stmt->execute($params);
            fitwell_json(['ok'=>true,'logs'=>$stmt->fetchAll()]);
        }

        if ($action === 'system') {
            $required=['users','fitness_profiles','workout_logs','nutrition_logs','water_logs','progress_records','daily_checkins','exercise_performance_logs','coach_verifications','coach_client_assignments','coach_ai_client_summaries','coach_ai_periodic_reports','coach_training_plans','coach_training_plan_progress','coach_assignment_audit_logs','coach_verification_audit_logs','subscription_plans','user_subscriptions','nutrition_food_catalog','exercise_catalog_overrides','system_settings','admin_action_audit_logs'];
            $tables=[];foreach($required as $table)$tables[]=['name'=>$table,'available'=>fitwell_admin_table_exists($pdo,$table)];
            $dbVersion=(string)$pdo->query('SELECT VERSION()')->fetchColumn();
            $root=dirname(__DIR__,2);$upload=$root.'/private_uploads';
            fitwell_json(['ok'=>true,'checks'=>[
                ['name'=>'Database connection','status'=>'ok','detail'=>'Connected to fitwell_db'],
                ['name'=>'Database server','status'=>'ok','detail'=>$dbVersion],
                ['name'=>'PHP runtime','status'=>'ok','detail'=>PHP_VERSION],
                ['name'=>'PHP cURL extension','status'=>extension_loaded('curl')?'ok':'warning','detail'=>extension_loaded('curl')?'Available':'Not enabled; AI calls require cURL'],
                ['name'=>'Private uploads folder','status'=>is_dir($upload)&&is_writable($upload)?'ok':'warning','detail'=>is_dir($upload)?(is_writable($upload)?'Present and writable':'Present but not writable'):'Missing'],
                ['name'=>'Exercise catalog','status'=>is_file($upload.'/exercise_library/exercises.json')?'ok':'warning','detail'=>is_file($upload.'/exercise_library/exercises.json')?'Local exercise dataset found':'Local exercise dataset missing'],
            ],'tables'=>$tables]);
        }

        fitwell_json(['ok'=>false,'message'=>'Unknown administrator data request.'],404);
    }

    if ($method !== 'POST') { header('Allow: GET, POST'); fitwell_json(['ok'=>false,'message'=>'Use GET or POST.'],405); }
    fitwell_require_post();fitwell_require_admin_csrf();
    $action=fitwell_text($_POST['action']??'',50);

    if($action==='set_user_status'){
        $id=filter_var($_POST['user_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$status=fitwell_text($_POST['account_status']??'',20);
        if(!$id||!in_array($status,['active','suspended','disabled'],true))fitwell_json(['ok'=>false,'message'=>'Choose a valid account and status.'],422);
        if((int)$id===(int)$admin['id'])fitwell_json(['ok'=>false,'message'=>'You cannot change your own administrator account status here.'],409);
        $q=$pdo->prepare("SELECT id,role,account_status FROM users WHERE id=:id LIMIT 1 FOR UPDATE");$pdo->beginTransaction();$q->execute([':id'=>$id]);$target=$q->fetch();
        if(!$target){$pdo->rollBack();fitwell_json(['ok'=>false,'message'=>'Account not found.'],404);}if($target['role']==='admin'){$pdo->rollBack();fitwell_json(['ok'=>false,'message'=>'Administrator accounts cannot be modified from this screen.'],403);}
        $up=$pdo->prepare('UPDATE users SET account_status=:status WHERE id=:id');$up->execute([':status'=>$status,':id'=>$id]);fitwell_admin_audit($pdo,$admin,'account_status_changed','user',(int)$id,'Changed account status from '.$target['account_status'].' to '.$status,['role'=>$target['role']]);$pdo->commit();fitwell_json(['ok'=>true,'message'=>'Account status updated.']);
    }

    if($action==='save_plan'){
        $id=filter_var($_POST['id']??0,FILTER_VALIDATE_INT);$name=fitwell_text($_POST['plan_name']??'',120);$description=fitwell_text($_POST['description']??'',500);$price=fitwell_admin_nullable_number($_POST['price']??'0',99999999);$cycle=fitwell_text($_POST['billing_cycle']??'monthly',20);$features=fitwell_text($_POST['features_text']??'',5000);
        if($name===''||$price===null||!in_array($cycle,['weekly','monthly','yearly','one_time'],true))fitwell_json(['ok'=>false,'message'=>'Enter a valid plan name, non-negative price and billing cycle.'],422);
        if($id>0){$q=$pdo->prepare('UPDATE subscription_plans SET plan_name=:name,description=:description,price=:price,billing_cycle=:cycle,features_text=:features WHERE id=:id');$q->execute([':name'=>$name,':description'=>$description?:null,':price'=>$price,':cycle'=>$cycle,':features'=>$features?:null,':id'=>$id]);$targetId=(int)$id;$verb='updated';}
        else{$q=$pdo->prepare('INSERT INTO subscription_plans (plan_name,description,price,billing_cycle,features_text,created_by) VALUES (:name,:description,:price,:cycle,:features,:admin)');$q->execute([':name'=>$name,':description'=>$description?:null,':price'=>$price,':cycle'=>$cycle,':features'=>$features?:null,':admin'=>(int)$admin['id']]);$targetId=(int)$pdo->lastInsertId();$verb='created';}
        fitwell_admin_audit($pdo,$admin,'subscription_plan_'.$verb,'subscription_plan',$targetId,'Subscription plan '.$verb.': '.$name,['price'=>$price,'billing_cycle'=>$cycle]);fitwell_json(['ok'=>true,'message'=>'Subscription plan '.$verb.'.']);
    }

    if($action==='toggle_plan'){
        $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$enabled=fitwell_admin_bool($_POST['is_active']??'0');if(!$id)fitwell_json(['ok'=>false,'message'=>'Choose a valid plan.'],422);
        $q=$pdo->prepare('UPDATE subscription_plans SET is_active=:active WHERE id=:id');$q->execute([':active'=>$enabled,':id'=>$id]);if(!$q->rowCount()&&$q->rowCount()===0){$exists=$pdo->prepare('SELECT id FROM subscription_plans WHERE id=:id');$exists->execute([':id'=>$id]);if(!$exists->fetchColumn())fitwell_json(['ok'=>false,'message'=>'Subscription plan not found.'],404);}
        fitwell_admin_audit($pdo,$admin,'subscription_plan_toggled','subscription_plan',(int)$id,$enabled?'Activated subscription plan.':'Deactivated subscription plan.');fitwell_json(['ok'=>true,'message'=>'Plan status updated.']);
    }

    if($action==='assign_subscription'){
        $userId=filter_var($_POST['user_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$planId=filter_var($_POST['plan_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$start=fitwell_text($_POST['start_date']??date('Y-m-d'),10);$end=fitwell_text($_POST['end_date']??'',10);$notes=fitwell_text($_POST['admin_notes']??'',1000);
        $validDate=static function(string $v):bool{$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);return $d&&$d->format('Y-m-d')===$v;};
        if(!$userId||!$planId||!$validDate($start)||($end!==''&&!$validDate($end))||($end!==''&&$end<$start))fitwell_json(['ok'=>false,'message'=>'Choose a client, plan and valid date range.'],422);
        $userCheck=$pdo->prepare("SELECT id FROM users WHERE id=:id AND role='fitness_user' AND account_status='active'");$userCheck->execute([':id'=>$userId]);$planCheck=$pdo->prepare('SELECT id FROM subscription_plans WHERE id=:id AND is_active=1');$planCheck->execute([':id'=>$planId]);if(!$userCheck->fetchColumn()||!$planCheck->fetchColumn())fitwell_json(['ok'=>false,'message'=>'The client or active subscription plan could not be found.'],404);
        $pdo->beginTransaction();$pdo->prepare("UPDATE user_subscriptions SET status='expired',updated_at=CURRENT_TIMESTAMP WHERE user_id=:uid AND status IN ('active','trial')")->execute([':uid'=>$userId]);$ins=$pdo->prepare("INSERT INTO user_subscriptions (user_id,plan_id,status,start_date,end_date,admin_notes,created_by) VALUES (:uid,:pid,'active',:start,:end,:notes,:admin)");$ins->execute([':uid'=>$userId,':pid'=>$planId,':start'=>$start,':end'=>$end!==''?$end:null,':notes'=>$notes?:null,':admin'=>(int)$admin['id']]);$subId=(int)$pdo->lastInsertId();fitwell_admin_audit($pdo,$admin,'subscription_assigned','subscription',$subId,'Assigned a subscription plan to a fitness user.',['user_id'=>$userId,'plan_id'=>$planId]);$pdo->commit();fitwell_json(['ok'=>true,'message'=>'Subscription assigned. No payment was processed.']);
    }

    if($action==='set_subscription_status'){
        $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$status=fitwell_text($_POST['status']??'',20);if(!$id||!in_array($status,['trial','active','past_due','cancelled','expired'],true))fitwell_json(['ok'=>false,'message'=>'Choose a valid subscription and status.'],422);
        $q=$pdo->prepare('UPDATE user_subscriptions SET status=:status WHERE id=:id');$q->execute([':status'=>$status,':id'=>$id]);$check=$pdo->prepare('SELECT id FROM user_subscriptions WHERE id=:id');$check->execute([':id'=>$id]);if(!$check->fetchColumn())fitwell_json(['ok'=>false,'message'=>'Subscription not found.'],404);fitwell_admin_audit($pdo,$admin,'subscription_status_changed','subscription',(int)$id,'Changed subscription status to '.$status);fitwell_json(['ok'=>true,'message'=>'Subscription status updated.']);
    }

    if($action==='toggle_exercise'){
        $id=fitwell_text($_POST['exercise_id']??'',120);$enabled=fitwell_admin_bool($_POST['is_enabled']??'0');$note=fitwell_text($_POST['admin_note']??'',500);if($id==='')fitwell_json(['ok'=>false,'message'=>'Exercise ID is required.'],422);
        $path=dirname(__DIR__,2).'/private_uploads/exercise_library/exercises.json';$data=is_file($path)?json_decode((string)file_get_contents($path),true):null;$exists=false;if(is_array($data))foreach($data as $item)if((string)($item['id']??'')===$id){$exists=true;break;}if(!$exists)fitwell_json(['ok'=>false,'message'=>'Exercise is not part of the installed local catalog.'],404);
        $q=$pdo->prepare('INSERT INTO exercise_catalog_overrides (exercise_id,is_enabled,admin_note,updated_by) VALUES (:id,:enabled,:note,:admin) ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled),admin_note=VALUES(admin_note),updated_by=VALUES(updated_by)');$q->execute([':id'=>$id,':enabled'=>$enabled,':note'=>$note?:null,':admin'=>(int)$admin['id']]);fitwell_admin_audit($pdo,$admin,'exercise_visibility_changed','exercise',null,($enabled?'Enabled':'Disabled').' exercise catalog item.',['exercise_id'=>$id]);fitwell_json(['ok'=>true,'message'=>'Exercise availability updated.']);
    }

    if($action==='save_food'){
        $id=filter_var($_POST['id']??0,FILTER_VALIDATE_INT);$name=fitwell_text($_POST['food_name']??'',180);$serving=fitwell_text($_POST['serving_size']??'',100);$category=fitwell_text($_POST['category']??'',80);$cal=fitwell_admin_nullable_number($_POST['calories']??'',100000);$protein=fitwell_admin_nullable_number($_POST['protein_g']??'',10000);$carbs=fitwell_admin_nullable_number($_POST['carbohydrates_g']??'',10000);$fats=fitwell_admin_nullable_number($_POST['fats_g']??'',10000);
        foreach([['raw'=>$_POST['calories']??'','value'=>$cal],['raw'=>$_POST['protein_g']??'','value'=>$protein],['raw'=>$_POST['carbohydrates_g']??'','value'=>$carbs],['raw'=>$_POST['fats_g']??'','value'=>$fats]] as $field){if(trim((string)$field['raw'])!==''&&$field['value']===null)fitwell_json(['ok'=>false,'message'=>'Nutrition values must be non-negative numbers.'],422);}
        if($name===''||$serving==='')fitwell_json(['ok'=>false,'message'=>'Food name and serving size are required.'],422);
        if($id>0){$q=$pdo->prepare('UPDATE nutrition_food_catalog SET food_name=:name,serving_size=:serving,category=:category,calories=:cal,protein_g=:protein,carbohydrates_g=:carbs,fats_g=:fats WHERE id=:id');$q->execute([':name'=>$name,':serving'=>$serving,':category'=>$category?:null,':cal'=>$cal,':protein'=>$protein,':carbs'=>$carbs,':fats'=>$fats,':id'=>$id]);$foodId=(int)$id;$verb='updated';}
        else{$q=$pdo->prepare('INSERT INTO nutrition_food_catalog (food_name,serving_size,category,calories,protein_g,carbohydrates_g,fats_g,created_by) VALUES (:name,:serving,:category,:cal,:protein,:carbs,:fats,:admin)');$q->execute([':name'=>$name,':serving'=>$serving,':category'=>$category?:null,':cal'=>$cal,':protein'=>$protein,':carbs'=>$carbs,':fats'=>$fats,':admin'=>(int)$admin['id']]);$foodId=(int)$pdo->lastInsertId();$verb='created';}
        fitwell_admin_audit($pdo,$admin,'nutrition_food_'.$verb,'nutrition_food',$foodId,'Nutrition catalog entry '.$verb.': '.$name);fitwell_json(['ok'=>true,'message'=>'Nutrition catalog entry '.$verb.'.']);
    }

    if($action==='toggle_food'){
        $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$enabled=fitwell_admin_bool($_POST['is_active']??'0');if(!$id)fitwell_json(['ok'=>false,'message'=>'Choose a valid food item.'],422);$q=$pdo->prepare('UPDATE nutrition_food_catalog SET is_active=:active WHERE id=:id');$q->execute([':active'=>$enabled,':id'=>$id]);$check=$pdo->prepare('SELECT id FROM nutrition_food_catalog WHERE id=:id');$check->execute([':id'=>$id]);if(!$check->fetchColumn())fitwell_json(['ok'=>false,'message'=>'Nutrition catalog item not found.'],404);fitwell_admin_audit($pdo,$admin,'nutrition_food_toggled','nutrition_food',(int)$id,$enabled?'Activated nutrition item.':'Deactivated nutrition item.');fitwell_json(['ok'=>true,'message'=>'Nutrition item status updated.']);
    }

    if($action==='save_settings'){
        $site=fitwell_text($_POST['site_name']??'FitWell',80);$registration=fitwell_admin_bool($_POST['registration_enabled']??'0');$ai=fitwell_admin_bool($_POST['ai_enabled']??'0');$limit=filter_var($_POST['ai_generation_limit_per_hour']??3,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>20]]);
        if($site===''||$limit===false)fitwell_json(['ok'=>false,'message'=>'Enter a site name and an AI limit from 1 to 20.'],422);
        $settings=['site_name'=>$site,'registration_enabled'=>(string)$registration,'ai_enabled'=>(string)$ai,'ai_generation_limit_per_hour'=>(string)$limit];
        foreach($settings as $key=>$value){$q=$pdo->prepare('INSERT INTO system_settings (setting_key,setting_value,updated_by) VALUES (:key,:value,:admin) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)');$q->execute([':key'=>$key,':value'=>$value,':admin'=>(int)$admin['id']]);}
        fitwell_admin_audit($pdo,$admin,'system_settings_updated','system',null,'Updated FitWell site, registration and AI generation settings.',['registration_enabled'=>$registration,'ai_enabled'=>$ai,'ai_generation_limit_per_hour'=>$limit]);fitwell_json(['ok'=>true,'message'=>'System settings saved.']);
    }

    fitwell_json(['ok'=>false,'message'=>'Unknown administrator action.'],404);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    fitwell_safe_db_error($e);
}
