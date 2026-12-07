<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { header('Allow: GET'); fitwell_json(['ok'=>false,'message'=>'Use GET for this endpoint.'],405); }
$coach = fitwell_require_coach();
$clientId = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT);
if (!$clientId || $clientId < 1) fitwell_json(['ok'=>false,'message'=>'Choose a valid client.'],422);
try {
    $pdo = fitwell_pdo();
    $assigned = $pdo->prepare("SELECT u.id, u.full_name, u.email, fp.fitness_goal, fp.activity_level, fp.height_cm, fp.available_equipment, fp.preferred_workout_days, fp.preferred_session_minutes, fp.target_weight_kg FROM coach_client_assignments cca INNER JOIN users u ON u.id = cca.client_id LEFT JOIN fitness_profiles fp ON fp.user_id = u.id WHERE cca.coach_id = :coach AND cca.client_id = :client AND cca.status = 'active' AND u.role = 'fitness_user' AND u.account_status = 'active' LIMIT 1");
    $assigned->execute([':coach'=>(int)$coach['id'], ':client'=>$clientId]);
    $client = $assigned->fetch();
    if (!$client) fitwell_json(['ok'=>false,'message'=>'This client is not actively assigned to your account.'],403);

    $workouts = $pdo->prepare('SELECT workout_date, exercise_name, sets_count, reps_per_set, duration_minutes, weight_kg, difficulty FROM workout_logs WHERE user_id = :uid ORDER BY workout_date DESC, id DESC LIMIT 10');
    $workouts->execute([':uid'=>$clientId]);

    $exercisePerformance = $pdo->prepare(
        "SELECT epl.log_date, epl.session_label, epl.exercise_name,
                epl.completion_status, epl.planned_sets, epl.planned_reps,
                epl.actual_sets, epl.actual_reps, epl.weight_kg, epl.effort, epl.notes
         FROM exercise_performance_logs epl
         INNER JOIN coach_client_assignments cca
           ON cca.client_id = epl.user_id
          AND cca.coach_id = :coach_id
          AND cca.status = 'active'
         WHERE epl.user_id = :client_id
           AND epl.log_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
         ORDER BY epl.log_date DESC, epl.id DESC
         LIMIT 60"
    );
    $exercisePerformance->execute([
        ':coach_id' => (int)$coach['id'],
        ':client_id' => $clientId
    ]);
    $exercisePerformanceRows = $exercisePerformance->fetchAll();

    $progress = $pdo->prepare('SELECT recorded_on, weight_kg, body_fat_percent, waist_cm, hip_cm, chest_cm FROM progress_records WHERE user_id = :uid ORDER BY recorded_on DESC, id DESC LIMIT 8');
    $progress->execute([':uid'=>$clientId]);
    $meals = $pdo->prepare('SELECT logged_at, DATE(logged_at) AS logged_date, meal_type, food_name, serving_size, calories, protein_g, carbohydrates_g, fats_g FROM nutrition_logs WHERE user_id = :uid AND logged_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY logged_at DESC, id DESC LIMIT 40');
    $meals->execute([':uid'=>$clientId]);

    $nutritionDaily = $pdo->prepare(
        'SELECT DATE(logged_at) AS logged_date, COUNT(*) AS meal_count,
                COALESCE(SUM(calories),0) AS calories,
                COALESCE(SUM(protein_g),0) AS protein_g,
                COALESCE(SUM(carbohydrates_g),0) AS carbohydrates_g,
                COALESCE(SUM(fats_g),0) AS fats_g,
                SUM(CASE WHEN calories IS NOT NULL OR protein_g IS NOT NULL OR carbohydrates_g IS NOT NULL OR fats_g IS NOT NULL THEN 1 ELSE 0 END) AS nutrition_data_count
         FROM nutrition_logs
         WHERE user_id = :uid AND logged_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
         GROUP BY DATE(logged_at) ORDER BY logged_date ASC'
    );
    $nutritionDaily->execute([':uid'=>$clientId]);

    // Reuse the same estimate method shown in the client's Nutrition & Water page.
    $identityStmt = $pdo->prepare("SELECT birth_date, sex FROM users WHERE id = :uid AND role = 'fitness_user' LIMIT 1");
    $identityStmt->execute([':uid'=>$clientId]);
    $identity = $identityStmt->fetch() ?: ['birth_date'=>null, 'sex'=>null];
    $age = null;
    if (!empty($identity['birth_date'])) {
        try { $age = (int)(new DateTimeImmutable((string)$identity['birth_date']))->diff(new DateTimeImmutable('today'))->y; }
        catch (Throwable $ignored) { $age = null; }
    }
    $latestWeightStmt = $pdo->prepare('SELECT weight_kg FROM progress_records WHERE user_id = :uid AND weight_kg IS NOT NULL ORDER BY recorded_on DESC, id DESC LIMIT 1');
    $latestWeightStmt->execute([':uid'=>$clientId]);
    $latestWeightValue = $latestWeightStmt->fetchColumn();
    $latestWeight = $latestWeightValue !== false ? (float)$latestWeightValue : null;
    $nutritionTargets = [
        'ready'=>false,
        'reason'=>'Estimated targets are unavailable because the required age, sex, height, latest weight, or activity profile details are incomplete.',
        'calories'=>null, 'protein_g'=>null, 'carbohydrates_g'=>null, 'fats_g'=>null
    ];
    $activityFactors = ['sedentary'=>1.20,'lightly_active'=>1.375,'moderately_active'=>1.55,'very_active'=>1.725,'extremely_active'=>1.90];
    // Normalize legacy/display-form values so older records such as 'Male' or 'Lightly active' remain usable.
    $sex = strtolower(trim((string)($identity['sex'] ?? '')));
    $activityLevel = strtolower(trim((string)($client['activity_level'] ?? '')));
    $activityLevel = str_replace([' ', '-'], '_', $activityLevel);
    $heightCm = (float)($client['height_cm'] ?? 0);
    if ($age !== null && $age >= 18 && $age <= 30 && in_array($sex,['male','female'],true)
        && $latestWeight !== null && $latestWeight >= 30 && $latestWeight <= 300
        && $heightCm >= 120 && $heightCm <= 230 && isset($activityFactors[$activityLevel])) {
        $bmr = (10*$latestWeight)+(6.25*$heightCm)-(5*$age)+($sex==='male'?5:-161);
        $maintenance = $bmr*$activityFactors[$activityLevel];
        $goalText = strtolower((string)($client['fitness_goal'] ?? ''));
        $adjustment = 0;
        if (preg_match('/\b(weight loss|lose weight|fat loss|lose fat)\b/',$goalText)) $adjustment = -200;
        elseif (preg_match('/\b(gain weight|muscle gain|build muscle|bulk)\b/',$goalText)) $adjustment = 150;
        $calories = (int)(round(($maintenance+$adjustment)/50)*50);
        $protein = (int)round($latestWeight*1.4);
        $fat = (int)round(($calories*0.30)/9);
        $carbs = (int)round(max(0,($calories-($protein*4)-($fat*9))/4));
        $nutritionTargets = ['ready'=>true,'reason'=>null,'calories'=>$calories,'protein_g'=>$protein,'carbohydrates_g'=>$carbs,'fats_g'=>$fat];
    }

    $dailyCheckins = [];
    $checkinTable = $pdo->query("SHOW TABLES LIKE 'daily_checkins'");
    if ($checkinTable->fetchColumn()) {
        $checkinStmt = $pdo->prepare(
            'SELECT checkin_date, workout_status, nutrition_status, hydration_status
             FROM daily_checkins
             WHERE user_id = :uid AND checkin_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
             ORDER BY checkin_date ASC, id ASC'
        );
        $checkinStmt->execute([':uid'=>$clientId]);
        $dailyCheckins = $checkinStmt->fetchAll();
    }

    $planProgress = $pdo->prepare(
        "SELECT pp.id, pp.training_plan_id, pp.session_title, pp.completed_on,
                pp.duration_minutes, pp.difficulty, pp.feedback,
                pp.coach_review_status, pp.reviewed_at, pp.created_at,
                p.title AS plan_title
         FROM coach_training_plan_progress pp
         INNER JOIN coach_training_plans p ON p.id = pp.training_plan_id
         INNER JOIN coach_client_assignments cca
           ON cca.coach_id = pp.coach_id
          AND cca.client_id = pp.client_id
          AND cca.status = 'active'
         WHERE pp.coach_id = :coach_id
           AND pp.client_id = :client_id
         ORDER BY pp.completed_on DESC, pp.id DESC
         LIMIT 30"
    );
    $planProgress->execute([':coach_id'=>(int)$coach['id'], ':client_id'=>$clientId]);
    $planProgressRows = $planProgress->fetchAll();
    foreach ($planProgressRows as &$row) {
        $row['id'] = (int)$row['id'];
        $row['training_plan_id'] = (int)$row['training_plan_id'];
        if ($row['duration_minutes'] !== null) $row['duration_minutes'] = (int)$row['duration_minutes'];
    }
    unset($row);

    fitwell_json(['ok'=>true, 'client'=>$client, 'profileCheck'=>['age'=>$age, 'sex'=>$sex, 'heightCm'=>$heightCm, 'latestWeightKg'=>$latestWeight, 'activityLevel'=>$activityLevel], 'workouts'=>$workouts->fetchAll(), 'exercisePerformance'=>$exercisePerformanceRows, 'progress'=>$progress->fetchAll(), 'recentNutrition'=>$meals->fetchAll(), 'nutritionDaily'=>$nutritionDaily->fetchAll(), 'nutritionTargets'=>$nutritionTargets, 'dailyCheckins'=>$dailyCheckins, 'planProgress'=>$planProgressRows]);
} catch (Throwable $e) { fitwell_safe_db_error($e); }
