<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$user = fitwell_require_user();
try {
    $pdo = fitwell_pdo();
    $uid = (int)$user['id'];

    $profileStmt = $pdo->prepare('SELECT fp.fitness_goal, fp.activity_level, fp.available_equipment, fp.preferred_workout_days, fp.preferred_session_minutes, fp.height_cm, (SELECT pr.weight_kg FROM progress_records pr WHERE pr.user_id = fp.user_id AND pr.weight_kg IS NOT NULL ORDER BY pr.recorded_on DESC, pr.id DESC LIMIT 1) AS current_weight_kg, fp.target_weight_kg, fp.training_experience, fp.preferred_workout_time, fp.preferred_workout_clock, fp.dietary_preferences, fp.food_allergies, fp.work_activity_context FROM fitness_profiles fp WHERE fp.user_id = :uid LIMIT 1');
    $profileStmt->execute([':uid' => $uid]);
    $profile = $profileStmt->fetch() ?: [
        'fitness_goal' => null, 'activity_level' => null, 'available_equipment' => null,
        'preferred_workout_days' => null, 'preferred_session_minutes' => null, 'height_cm' => null, 'current_weight_kg' => null,
        'target_weight_kg' => null, 'training_experience' => null, 'preferred_workout_time' => null, 'preferred_workout_clock' => null,
        'dietary_preferences' => null, 'food_allergies' => null, 'work_activity_context' => null,
    ];

    $countToday = $pdo->prepare('SELECT COUNT(*) FROM workout_logs WHERE user_id = :uid AND workout_date = CURDATE()');
    $countToday->execute([':uid' => $uid]);
    $workoutsToday = (int)$countToday->fetchColumn();
    $weekStats = $pdo->prepare('SELECT COUNT(*) AS workout_count, COALESCE(SUM(duration_minutes),0) AS minutes FROM workout_logs WHERE user_id = :uid AND workout_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) AND workout_date <= CURDATE()');
    $weekStats->execute([':uid' => $uid]);
    $week = $weekStats->fetch() ?: ['workout_count' => 0, 'minutes' => 0];
    $nutritionTotalsStmt = $pdo->prepare('SELECT COALESCE(SUM(calories),0) AS calories, COALESCE(SUM(protein_g),0) AS protein_g, COALESCE(SUM(carbohydrates_g),0) AS carbohydrates_g, COALESCE(SUM(fats_g),0) AS fats_g FROM nutrition_logs WHERE user_id = :uid AND DATE(logged_at) = CURDATE()');
    $nutritionTotalsStmt->execute([':uid' => $uid]);
    $nutritionToday = $nutritionTotalsStmt->fetch() ?: ['calories' => 0, 'protein_g' => 0, 'carbohydrates_g' => 0, 'fats_g' => 0];
    $caloriesToday = (float)$nutritionToday['calories'];
    $waterStmt = $pdo->prepare('SELECT COALESCE(SUM(amount_ml),0) FROM water_logs WHERE user_id = :uid AND DATE(consumed_at) = CURDATE()');
    $waterStmt->execute([':uid' => $uid]);
    $waterToday = (int)$waterStmt->fetchColumn();
    $waterHistoryStmt = $pdo->prepare('SELECT id, amount_ml, consumed_at FROM water_logs WHERE user_id = :uid ORDER BY consumed_at DESC, id DESC LIMIT 8');
    $waterHistoryStmt->execute([':uid' => $uid]);
    $waterLogs = $waterHistoryStmt->fetchAll();

    $workoutsStmt = $pdo->prepare('SELECT id, workout_date, exercise_name, sets_count, reps_per_set, duration_minutes, weight_kg, difficulty, notes FROM workout_logs WHERE user_id = :uid ORDER BY workout_date DESC, id DESC LIMIT 8');
    $workoutsStmt->execute([':uid' => $uid]);
    $workouts = $workoutsStmt->fetchAll();

    $mealsStmt = $pdo->prepare('SELECT id, logged_at, meal_type, food_name, serving_size, calories, protein_g, carbohydrates_g, fats_g FROM nutrition_logs WHERE user_id = :uid ORDER BY logged_at DESC, id DESC LIMIT 8');
    $mealsStmt->execute([':uid' => $uid]);
    $meals = $mealsStmt->fetchAll();

    $progressStmt = $pdo->prepare('SELECT id, recorded_on, weight_kg, body_fat_percent, waist_cm, hip_cm, chest_cm, notes FROM progress_records WHERE user_id = :uid ORDER BY recorded_on DESC, id DESC LIMIT 8');
    $progressStmt->execute([':uid' => $uid]);
    $progress = $progressStmt->fetchAll();
    $weightStmt = $pdo->prepare('SELECT weight_kg FROM progress_records WHERE user_id = :uid AND weight_kg IS NOT NULL ORDER BY recorded_on DESC, id DESC LIMIT 2');
    $weightStmt->execute([':uid' => $uid]);
    $weights = $weightStmt->fetchAll(PDO::FETCH_COLUMN);
    $latestWeight = isset($weights[0]) ? (float)$weights[0] : null;
    $weightChange = (isset($weights[0], $weights[1])) ? round((float)$weights[0] - (float)$weights[1], 2) : null;

    // Nutrition and hydration targets are estimates, not medical prescriptions.
    // They are shown only when the account has complete adult profile inputs.
    $identityStmt = $pdo->prepare("SELECT birth_date, sex FROM users WHERE id = :uid AND role = 'fitness_user' LIMIT 1");
    $identityStmt->execute([':uid' => $uid]);
    $identity = $identityStmt->fetch() ?: ['birth_date' => null, 'sex' => null];
    $age = null;
    if (!empty($identity['birth_date'])) {
        try { $age = (int)(new DateTimeImmutable((string)$identity['birth_date']))->diff(new DateTimeImmutable('today'))->y; }
        catch (Throwable $ignored) { $age = null; }
    }
    $heightCm = isset($profile['height_cm']) ? (float)$profile['height_cm'] : 0.0;
    $activityFactors = [
        'sedentary' => 1.20,
        'lightly_active' => 1.375,
        'moderately_active' => 1.55,
        'very_active' => 1.725,
        'extremely_active' => 1.90,
    ];
    $waterReady = $latestWeight !== null && $latestWeight >= 30 && $latestWeight <= 300;
    $waterEstimate = $waterReady ? (int)(round(($latestWeight * 30) / 250) * 250) : null;
    $nutritionTargets = [
        'ready' => false,
        'water_ready' => $waterReady,
        'reason' => 'Complete your birth date and sex during registration, save your height in Fitness Profile, and record your current weight in Progress Tracking to see estimated nutrition targets.',
        'calories' => null, 'protein_g' => null, 'carbohydrates_g' => null,
        'fats_g' => null, 'water_ml' => $waterEstimate,
        'water_basis' => $waterReady ? 'A general hydration estimate based on your latest recorded weight (about 30 ml per kg). Your needs vary; do not force fluids.' : 'Record a current weight between 30 and 300 kg to calculate a general hydration estimate.',
        'basis' => 'Personalized estimates use your saved profile.',
    ];
    $sex = (string)($identity['sex'] ?? '');
    $activityLevel = (string)($profile['activity_level'] ?? '');
    if ($age !== null && $age >= 18 && $age <= 30 && in_array($sex, ['male', 'female'], true)
        && $latestWeight !== null && $latestWeight >= 30 && $latestWeight <= 300
        && $heightCm >= 120 && $heightCm <= 230 && isset($activityFactors[$activityLevel])) {
        $bmr = (10 * $latestWeight) + (6.25 * $heightCm) - (5 * $age) + ($sex === 'male' ? 5 : -161);
        $maintenance = $bmr * $activityFactors[$activityLevel];
        $goalText = strtolower((string)($profile['fitness_goal'] ?? ''));
        $goalAdjustment = 0;
        if (preg_match('/\b(weight loss|lose weight|fat loss|lose fat)\b/', $goalText)) $goalAdjustment = -200;
        elseif (preg_match('/\b(gain weight|muscle gain|build muscle|bulk)\b/', $goalText)) $goalAdjustment = 150;
        $calorieEstimate = (int)(round(($maintenance + $goalAdjustment) / 50) * 50);
        $proteinEstimate = (int)round($latestWeight * 1.4);
        $fatEstimate = (int)round(($calorieEstimate * 0.30) / 9);
        $carbEstimate = (int)round(max(0, ($calorieEstimate - ($proteinEstimate * 4) - ($fatEstimate * 9)) / 4));
        $nutritionTargets = [
            'ready' => true, 'water_ready' => true, 'reason' => null,
            'calories' => $calorieEstimate, 'protein_g' => $proteinEstimate,
            'carbohydrates_g' => $carbEstimate, 'fats_g' => $fatEstimate,
            'water_ml' => $waterEstimate,
            'water_basis' => 'A general hydration estimate based on your latest recorded weight (about 30 ml per kg). Your needs vary; do not force fluids.',
            'basis' => 'Estimated from your age, sex, height, latest recorded weight, activity level, and stated fitness goal.',
        ];
    }

    $insightsStmt = $pdo->prepare("SELECT id, insight_type, title, content, created_at FROM ai_insights WHERE user_id = :uid AND review_status IN ('not_required','approved') ORDER BY created_at DESC, id DESC LIMIT 10");
    $insightsStmt->execute([':uid' => $uid]);
    $insights = $insightsStmt->fetchAll();

    $pendingRecommendationsStmt = $pdo->prepare("SELECT COUNT(*) FROM ai_insights WHERE user_id = :uid AND review_status = 'pending_review' AND insight_type IN ('recommendation','nutrition_guidance','hydration_guidance')");
    $pendingRecommendationsStmt->execute([':uid' => $uid]);
    $pendingRecommendationCount = (int)$pendingRecommendationsStmt->fetchColumn();

    $chartStmt = $pdo->prepare('SELECT workout_date, COUNT(*) AS count, COALESCE(SUM(duration_minutes),0) AS minutes FROM workout_logs WHERE user_id = :uid AND workout_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) AND workout_date <= CURDATE() GROUP BY workout_date ORDER BY workout_date ASC');
    $chartStmt->execute([':uid' => $uid]);
    $chartRaw = $chartStmt->fetchAll();
    $chartMap = [];
    foreach ($chartRaw as $row) $chartMap[$row['workout_date']] = ['count' => (int)$row['count'], 'minutes' => (int)$row['minutes']];
    $weeklyActivity = [];
    $today = new DateTimeImmutable('today');
    for ($i = 6; $i >= 0; $i--) {
        $d = $today->modify('-' . $i . ' days');
        $key = $d->format('Y-m-d');
        $weeklyActivity[] = ['date' => $key, 'label' => $d->format('D'), 'count' => $chartMap[$key]['count'] ?? 0, 'minutes' => $chartMap[$key]['minutes'] ?? 0];
    }

    fitwell_json([
        'ok' => true,
        'csrfToken' => fitwell_user_csrf_token(),
        'user' => ['id' => $uid, 'fullName' => $user['full_name'], 'email' => $user['email'], 'birthDate' => $identity['birth_date'] ?? null, 'age' => $age, 'sex' => $identity['sex'] ?? null],
        'profile' => $profile,
        'nutritionTargets' => $nutritionTargets,
        'stats' => [
            'workoutsToday' => $workoutsToday,
            'workoutsThisWeek' => (int)$week['workout_count'],
            'minutesThisWeek' => (int)$week['minutes'],
            'caloriesToday' => round($caloriesToday),
            'waterMlToday' => $waterToday,
            'proteinToday' => round((float)$nutritionToday['protein_g'], 1),
            'carbohydratesToday' => round((float)$nutritionToday['carbohydrates_g'], 1),
            'fatsToday' => round((float)$nutritionToday['fats_g'], 1),
            'latestWeightKg' => $latestWeight,
            'weightChangeKg' => $weightChange,
        ],
        'weeklyActivity' => $weeklyActivity,
        'workouts' => $workouts,
        'meals' => $meals,
        'waterLogs' => $waterLogs,
        'progress' => $progress,
        'insights' => $insights,
        'pendingRecommendationCount' => $pendingRecommendationCount,
    ]);
} catch (Throwable $e) {
    fitwell_safe_db_error($e);
}
