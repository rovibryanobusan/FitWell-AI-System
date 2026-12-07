<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { header('Allow: GET'); fitwell_json(['ok'=>false,'message'=>'Use GET for this endpoint.'],405); }
$coach = fitwell_require_coach();
try {
    $pdo = fitwell_pdo();
    $cid = (int)$coach['id'];
    $clientsStmt = $pdo->prepare("SELECT cca.id AS assignment_id, u.id AS client_id, u.full_name, u.email, fp.fitness_goal, fp.activity_level,
        (SELECT pr.weight_kg FROM progress_records pr WHERE pr.user_id = u.id AND pr.weight_kg IS NOT NULL ORDER BY pr.recorded_on DESC, pr.id DESC LIMIT 1) AS latest_weight_kg,
        (SELECT pr.recorded_on FROM progress_records pr WHERE pr.user_id = u.id ORDER BY pr.recorded_on DESC, pr.id DESC LIMIT 1) AS latest_progress_date,
        (SELECT COUNT(*) FROM workout_logs wl WHERE wl.user_id = u.id AND wl.workout_date >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) AND wl.workout_date <= CURDATE()) AS workouts_last_30_days
        FROM coach_client_assignments cca INNER JOIN users u ON u.id = cca.client_id LEFT JOIN fitness_profiles fp ON fp.user_id = u.id
        WHERE cca.coach_id = :coach_id AND cca.status = 'active' AND u.role = 'fitness_user' AND u.account_status = 'active'
        ORDER BY u.full_name ASC LIMIT 200");
    $clientsStmt->execute([':coach_id'=>$cid]);
    $clients = $clientsStmt->fetchAll();
    foreach ($clients as &$client) {
        $client['assignment_id'] = (int)$client['assignment_id'];
        $client['client_id'] = (int)$client['client_id'];
        $client['workouts_last_30_days'] = (int)$client['workouts_last_30_days'];
        $client['latest_weight_kg'] = $client['latest_weight_kg'] !== null ? (float)$client['latest_weight_kg'] : null;
    }
    unset($client);

    $stats = [];
    $stats['active_clients'] = count($clients);
    $countPlans = $pdo->prepare("SELECT COUNT(*) FROM coach_training_plans WHERE coach_id = :cid AND status = 'active'");
    $countPlans->execute([':cid'=>$cid]); $stats['active_plans'] = (int)$countPlans->fetchColumn();
    $countWorkouts = $pdo->prepare("SELECT COUNT(*) FROM workout_logs wl INNER JOIN coach_client_assignments cca ON cca.client_id = wl.user_id AND cca.coach_id = :cid AND cca.status = 'active' WHERE wl.workout_date >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) AND wl.workout_date <= CURDATE()");
    $countWorkouts->execute([':cid'=>$cid]); $stats['client_workouts_30d'] = (int)$countWorkouts->fetchColumn();
    $countRequests = $pdo->prepare("SELECT COUNT(*) FROM coach_client_assignments WHERE coach_id = :cid AND status = 'pending'");
    $countRequests->execute([':cid'=>$cid]); $stats['pending_requests'] = (int)$countRequests->fetchColumn();

    $plansStmt = $pdo->prepare("SELECT p.id, p.client_id, u.full_name AS client_name, p.title, p.goal, p.plan_details, p.start_date, p.end_date, p.status, p.created_at, p.updated_at
        FROM coach_training_plans p INNER JOIN users u ON u.id = p.client_id
        WHERE p.coach_id = :cid ORDER BY p.created_at DESC, p.id DESC LIMIT 50");
    $plansStmt->execute([':cid'=>$cid]);
    $plans = $plansStmt->fetchAll();
    foreach ($plans as &$plan) { $plan['id']=(int)$plan['id']; $plan['client_id']=(int)$plan['client_id']; }
    unset($plan);

    $requestsStmt = $pdo->prepare("SELECT cca.id AS assignment_id, cca.status, cca.assigned_at, cca.updated_at, u.id AS client_id, u.full_name, u.email
        FROM coach_client_assignments cca INNER JOIN users u ON u.id = cca.client_id
        WHERE cca.coach_id = :cid ORDER BY CASE cca.status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END, cca.updated_at DESC LIMIT 100");
    $requestsStmt->execute([':cid'=>$cid]);
    $requests = $requestsStmt->fetchAll();
    foreach ($requests as &$r) { $r['assignment_id']=(int)$r['assignment_id']; $r['client_id']=(int)$r['client_id']; }
    unset($r);

    fitwell_json(['ok'=>true, 'csrfToken'=>fitwell_coach_csrf_token(), 'coach'=>['id'=>$cid,'fullName'=>$coach['full_name'],'email'=>$coach['email']], 'stats'=>$stats, 'clients'=>$clients, 'plans'=>$plans, 'clientRequests'=>$requests]);
} catch (Throwable $e) { fitwell_safe_db_error($e); }
