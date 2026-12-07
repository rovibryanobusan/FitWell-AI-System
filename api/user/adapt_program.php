<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../_ai_core.php';
require_once __DIR__ . '/../_exercise_catalog.php';
require_once __DIR__ . '/../_performance_progression.php';

$user = fitwell_require_user();
$uid = (int)$user['id'];
$appToday = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

/**
 * FitWell AI Core V2 — user-requested adaptive review.
 * Reads recent records, compares them to the current published AI program, and
 * publishes only evidence-supported updates. An assigned coach may optionally
 * edit a published recommendation. This endpoint never edits workout, meal,
 * water, or progress logs.
 */
function fitwell_adapt_evidence_summary(array $evidence): string
{
    $parts = [];
    foreach (['workout', 'nutrition', 'hydration', 'progress'] as $key) {
        $item = $evidence[$key] ?? [];
        $label = ucfirst($key);
        $parts[] = $label . ': ' . (string)($item['status'] ?? 'limited') . ' (' . (string)($item['note'] ?? 'Not enough records') . ')';
    }
    return implode("\n", $parts);
}

if ($method === 'GET') {
    try {
        $pdo = fitwell_pdo();
        $stmt = $pdo->prepare(
            'SELECT id, decision, summary, evidence_json, items_created, created_at
             FROM ai_adaptation_runs WHERE user_id = :uid
             ORDER BY id DESC LIMIT 5'
        );
        $stmt->execute([':uid' => $uid]);
        $runs = $stmt->fetchAll();
        foreach ($runs as &$run) {
            $run['id'] = (int)$run['id'];
            $run['items_created'] = (int)$run['items_created'];
            $run['evidence'] = json_decode((string)$run['evidence_json'], true) ?: [];
            unset($run['evidence_json']);
            $itemsStmt = $pdo->prepare(
                'SELECT ai.id, ai.insight_type, ai.title, ai.review_status, ai.created_at
                 FROM ai_adaptation_run_items ri
                 INNER JOIN ai_insights ai ON ai.id = ri.insight_id
                 WHERE ri.run_id = :run_id
                 ORDER BY FIELD(ri.component, \'workout\', \'nutrition\', \'hydration\', \'progress\'), ai.id ASC'
            );
            $itemsStmt->execute([':run_id' => $run['id']]);
            $run['items'] = $itemsStmt->fetchAll();
            foreach ($run['items'] as &$item) $item['id'] = (int)$item['id'];
            unset($item);
        }
        unset($run);
        fitwell_json(['ok' => true, 'runs' => $runs]);
    } catch (Throwable $e) {
        fitwell_safe_db_error($e);
    }
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    fitwell_json(['ok' => false, 'message' => 'Use GET to view adaptation history or POST to review progress.'], 405);
}

fitwell_require_post();
fitwell_require_user_csrf();
if ((string)($_POST['consent'] ?? '') !== '1') {
    fitwell_json(['ok' => false, 'message' => 'Please confirm the AI data-sharing notice before requesting an adaptive review.'], 422);
}

try {
    $pdo = fitwell_pdo();

    // Keep API usage predictable: at most two user-requested adaptations per hour.
    $limitStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM ai_adaptation_runs
         WHERE user_id = :uid AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)'
    );
    $limitStmt->execute([':uid' => $uid]);
    if ((int)$limitStmt->fetchColumn() >= 2) {
        fitwell_json(['ok' => false, 'message' => 'You have reached the adaptive review limit (2 per hour). Please try again later.'], 429);
    }

    $profileStmt = $pdo->prepare(
        'SELECT fitness_goal, activity_level, available_equipment, preferred_workout_days,
                preferred_session_minutes, height_cm, target_weight_kg, training_experience,
                preferred_workout_time, dietary_preferences, food_allergies, work_activity_context
         FROM fitness_profiles WHERE user_id = :uid LIMIT 1'
    );
    $profileStmt->execute([':uid' => $uid]);
    $profile = $profileStmt->fetch() ?: null;
    if (!$profile || empty($profile['fitness_goal']) || empty($profile['activity_level'])) {
        fitwell_json(['ok' => false, 'message' => 'Complete your fitness goal and activity level in Fitness profile before requesting an adaptive review.'], 422);
    }

    // Adaptive workout updates are restricted to locally demonstrable exercises.
    $exerciseCatalog = fitwell_exercise_catalog_for_profile(
        is_string($profile['available_equipment'] ?? null) ? $profile['available_equipment'] : null,
        is_string($profile['training_experience'] ?? null) ? $profile['training_experience'] : null,
        120
    );
    $exerciseCatalogChoices = $exerciseCatalog['choices'];
    $exerciseCatalogById = $exerciseCatalog['by_id'];
    $exerciseCatalogIds = fitwell_exercise_catalog_schema_ids($exerciseCatalogChoices);

    // The adaptive engine must have a published baseline for all three program areas.
    $currentStmt = $pdo->prepare(
        "SELECT id, insight_type, title, content, review_status, created_at
         FROM ai_insights
         WHERE user_id = :uid
           AND insight_type IN ('recommendation','nutrition_guidance','hydration_guidance')
           AND review_status IN ('approved','not_required')
         ORDER BY created_at DESC, id DESC LIMIT 30"
    );
    $currentStmt->execute([':uid' => $uid]);
    $currentRows = $currentStmt->fetchAll();
    $current = [];
    foreach ($currentRows as $row) {
        $type = (string)$row['insight_type'];
        if (!isset($current[$type])) $current[$type] = $row;
    }
    $requiredTypes = ['recommendation', 'nutrition_guidance', 'hydration_guidance'];
    foreach ($requiredTypes as $type) {
        if (!isset($current[$type])) {
            fitwell_json(['ok' => false, 'message' => 'Generate your initial AI fitness program before requesting an adaptive update.'], 422);
        }
    }

    // Parse the active workout baseline using exact local catalog names/aliases.
    $fullExerciseCatalog = fitwell_exercise_catalog_load();
    $currentWorkoutSessions = fitwell_performance_parse_workout((string)$current['recommendation']['content'], $fullExerciseCatalog);
    $currentWorkoutById = [];
    foreach ($currentWorkoutSessions as $session) {
        foreach (($session['exercises'] ?? []) as $exercise) {
            if (!is_array($exercise) || empty($exercise['catalog_id'])) continue;
            $catalogId = (string)$exercise['catalog_id'];
            if (!isset($currentWorkoutById[$catalogId])) {
                $currentWorkoutById[$catalogId] = $exercise;
                continue;
            }
            // Use the highest current prescription and shortest current rest as a conservative baseline.
            $currentWorkoutById[$catalogId]['planned_sets'] = max(
                (int)$currentWorkoutById[$catalogId]['planned_sets'],
                (int)$exercise['planned_sets']
            );
            $oldRepHigh = fitwell_performance_rep_upper_bound((string)$currentWorkoutById[$catalogId]['planned_reps']);
            $newRepHigh = fitwell_performance_rep_upper_bound((string)$exercise['planned_reps']);
            if ($newRepHigh !== null && ($oldRepHigh === null || $newRepHigh > $oldRepHigh)) {
                $currentWorkoutById[$catalogId]['planned_reps'] = (string)$exercise['planned_reps'];
            }
            if ($exercise['rest_seconds'] !== null) {
                $oldRest = $currentWorkoutById[$catalogId]['rest_seconds'];
                $currentWorkoutById[$catalogId]['rest_seconds'] = $oldRest === null
                    ? (int)$exercise['rest_seconds']
                    : min((int)$oldRest, (int)$exercise['rest_seconds']);
            }
        }
    }

    $identityStmt = $pdo->prepare("SELECT birth_date FROM users WHERE id = :uid AND role = 'fitness_user' LIMIT 1");
    $identityStmt->execute([':uid' => $uid]);
    $birthDate = $identityStmt->fetchColumn();
    $age = null;
    if (is_string($birthDate) && $birthDate !== '') {
        try { $age = (int)(new DateTimeImmutable($birthDate))->diff(new DateTimeImmutable('today'))->y; }
        catch (Throwable $ignored) { $age = null; }
    }

    $workoutStmt = $pdo->prepare(
        'SELECT workout_date, exercise_name, sets_count, reps_per_set, duration_minutes, weight_kg, difficulty
         FROM workout_logs
         WHERE user_id = :uid AND workout_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
         ORDER BY workout_date DESC, id DESC LIMIT 60'
    );
    $workoutStmt->execute([':uid' => $uid]);
    $workouts = $workoutStmt->fetchAll();

    // V4 progression uses explicit exercise-by-exercise results, not generic activity entries.
    // Skipped and partial entries are retained as evidence and are never counted as completed work.
    $exercisePerformanceStmt = $pdo->prepare(
        'SELECT log_date, session_label, catalog_id, exercise_name, completion_status,
                planned_sets, planned_reps, actual_sets, actual_reps, weight_kg, effort
         FROM exercise_performance_logs
         WHERE user_id = :uid AND log_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
         ORDER BY log_date DESC, id DESC LIMIT 80'
    );
    $exercisePerformanceStmt->execute([':uid' => $uid]);
    $exercisePerformance = $exercisePerformanceStmt->fetchAll();

    // Daily check-ins are self-reported and only enter this AI payload after the user
    // explicitly requests an adaptive review with the existing data-sharing consent.
    $dailyCheckinStmt = $pdo->prepare(
        'SELECT checkin_date, workout_status, nutrition_status, hydration_status,
                energy_level, recovery_status, miss_reason
         FROM daily_checkins
         WHERE user_id = :uid
           AND checkin_date >= DATE_SUB(:checkin_today, INTERVAL 6 DAY)
           AND checkin_date <= :checkin_today_end
         ORDER BY checkin_date DESC LIMIT 14'
    );
    $dailyCheckinStmt->execute([':uid' => $uid, ':checkin_today' => $appToday, ':checkin_today_end' => $appToday]);
    $dailyCheckins = $dailyCheckinStmt->fetchAll();

    $mealStmt = $pdo->prepare(
        'SELECT DATE(logged_at) AS logged_date, meal_type, food_name, serving_size, calories,
                protein_g, carbohydrates_g, fats_g
         FROM nutrition_logs
         WHERE user_id = :uid AND logged_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
         ORDER BY logged_at DESC, id DESC LIMIT 42'
    );
    $mealStmt->execute([':uid' => $uid]);
    $meals = $mealStmt->fetchAll();

    $waterStmt = $pdo->prepare(
        'SELECT DATE(consumed_at) AS logged_date, SUM(amount_ml) AS amount_ml
         FROM water_logs
         WHERE user_id = :uid AND consumed_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
         GROUP BY DATE(consumed_at) ORDER BY logged_date DESC'
    );
    $waterStmt->execute([':uid' => $uid]);
    $water = $waterStmt->fetchAll();

    $progressStmt = $pdo->prepare(
        'SELECT recorded_on, weight_kg, body_fat_percent, waist_cm, hip_cm, chest_cm
         FROM progress_records
         WHERE user_id = :uid AND recorded_on >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)
         ORDER BY recorded_on DESC, id DESC LIMIT 12'
    );
    $progressStmt->execute([':uid' => $uid]);
    $progress = $progressStmt->fetchAll();

    $legacyWorkoutDates = array_values(array_unique(array_map(static fn($r) => (string)$r['workout_date'], $workouts)));
    $performanceDates = array_values(array_unique(array_map(static fn($r) => (string)$r['log_date'], $exercisePerformance)));
    $performanceCompleted = count(array_filter($exercisePerformance, static fn($r) => (string)$r['completion_status'] === 'completed'));
    $performancePartial = count(array_filter($exercisePerformance, static fn($r) => (string)$r['completion_status'] === 'partial'));
    $performanceSkipped = count(array_filter($exercisePerformance, static fn($r) => (string)$r['completion_status'] === 'skipped'));
    $workoutPerformanceEligible = count($performanceDates) >= 2 && count($exercisePerformance) >= 3;
    $dailyCheckinDates = array_values(array_unique(array_map(static fn($r) => (string)$r['checkin_date'], $dailyCheckins)));
    $dailyMissedOrPartialDates = [];
    foreach ($dailyCheckins as $dailyRow) {
        if (in_array((string)$dailyRow['workout_status'], ['missed', 'partial'], true)) {
            $dailyMissedOrPartialDates[(string)$dailyRow['checkin_date']] = true;
        }
    }
    // Repeated missed/partial check-ins can justify a schedule/volume simplification,
    // but never unlock a positive workload progression by themselves.
    $dailyRoutinePatternEligible = count($dailyMissedOrPartialDates) >= 2;
    $workoutReviewEligible = $workoutPerformanceEligible || $dailyRoutinePatternEligible;
    $progressionReadyCatalogIds = fitwell_performance_progression_ready_catalog_ids($exercisePerformance);
    $mealDates = array_values(array_unique(array_map(static fn($r) => (string)$r['logged_date'], $meals)));
    $waterDates = array_values(array_unique(array_map(static fn($r) => (string)$r['logged_date'], $water)));
    $progressDates = array_values(array_filter(array_map(static fn($r) => (string)($r['recorded_on'] ?? ''), $progress)));
    $progressSpanDays = 0;
    if (count($progressDates) >= 2) {
        $progressSpanDays = (int)(new DateTimeImmutable(min($progressDates)))->diff(new DateTimeImmutable(max($progressDates)))->days;
    }

    // Evidence thresholds are intentionally modest but require repeated dated records.
    // Missing records never imply poor adherence or a health problem.
    $evidence = [
        'workout' => [
            'eligible' => $workoutReviewEligible,
            'status' => $workoutReviewEligible ? 'sufficient' : 'limited',
            'note' => count($exercisePerformance) . ' exercise-performance entries across ' . count($performanceDates) . ' dates in the last 60 days (' . $performanceCompleted . ' completed, ' . $performancePartial . ' partial, ' . $performanceSkipped . ' skipped); at least 3 entries across 2 dates are required for a positive exercise progression. Daily check-ins: ' . count($dailyCheckins) . ' across ' . count($dailyCheckinDates) . ' dates, with ' . count($dailyMissedOrPartialDates) . ' distinct missed/partial workout dates; repeated check-ins may support session simplification or volume reduction only, never a workload increase. ' . count($workouts) . ' older-style workout log entries across ' . count($legacyWorkoutDates) . ' dates are supporting context only.',
        ],
        'nutrition' => [
            'eligible' => count($mealDates) >= 2 && count($meals) >= 3,
            'status' => count($mealDates) >= 2 && count($meals) >= 3 ? 'sufficient' : 'limited',
            'note' => count($mealDates) . ' meal-log dates and ' . count($meals) . ' entries in the last 14 days; at least 2 dates and 3 entries are needed for a food-guidance adjustment.',
        ],
        'hydration' => [
            'eligible' => count($waterDates) >= 3,
            'status' => count($waterDates) >= 3 ? 'sufficient' : 'limited',
            'note' => count($waterDates) . ' water-log dates in the last 14 days; at least 3 dates are needed for a hydration-habit adjustment.',
        ],
        'progress' => [
            'eligible' => count($progress) >= 3 && $progressSpanDays >= 14,
            'status' => count($progress) >= 3 && $progressSpanDays >= 14 ? 'sufficient' : 'limited',
            'note' => count($progress) . ' progress records spanning ' . $progressSpanDays . ' days; at least 3 records across 14 days are needed before describing a longitudinal trend.',
        ],
    ];

    $latestWeight = null;
    foreach ($progress as $record) {
        if ($record['weight_kg'] !== null) { $latestWeight = (float)$record['weight_kg']; break; }
    }

    $context = [
        'user_context' => [
            'age_years' => ($age !== null && $age >= 18 && $age <= 30) ? $age : null,
            'height_cm' => $profile['height_cm'] !== null ? (float)$profile['height_cm'] : null,
            'current_weight_kg' => $latestWeight,
            'target_weight_kg' => $profile['target_weight_kg'] !== null ? (float)$profile['target_weight_kg'] : null,
        ],
        'fitness_profile' => [
            'goal' => (string)$profile['fitness_goal'],
            'activity_level' => (string)$profile['activity_level'],
            'available_equipment' => $profile['available_equipment'],
            'training_experience' => $profile['training_experience'],
            'preferred_workout_days_per_week' => $profile['preferred_workout_days'] !== null ? (int)$profile['preferred_workout_days'] : null,
            'preferred_session_minutes' => $profile['preferred_session_minutes'] !== null ? (int)$profile['preferred_session_minutes'] : null,
            'preferred_workout_time' => $profile['preferred_workout_time'],
            'work_activity_context' => $profile['work_activity_context'],
            'dietary_preferences' => $profile['dietary_preferences'],
            'food_allergies_to_avoid' => $profile['food_allergies'],
        ],
        'available_exercise_catalog' => $exerciseCatalogChoices,
        'catalog_selection_rules' => [
            'allowed_equipment' => $exerciseCatalog['allowed_equipment'],
            'allowed_difficulty' => $exerciseCatalog['allowed_difficulty'],
            'rule' => 'Select replacement workout exercises only by an exact catalog ID from available_exercise_catalog. Do not invent exercise names or equipment variations.',
        ],
        'current_approved_program' => [
            'workout' => ['title' => $current['recommendation']['title'], 'content' => mb_substr((string)$current['recommendation']['content'], 0, 2600)],
            'nutrition' => ['title' => $current['nutrition_guidance']['title'], 'content' => mb_substr((string)$current['nutrition_guidance']['content'], 0, 1800)],
            'hydration' => ['title' => $current['hydration_guidance']['title'], 'content' => mb_substr((string)$current['hydration_guidance']['content'], 0, 1400)],
        ],
        'evidence_gates' => $evidence,
        'current_workout_prescriptions_by_catalog_id' => array_values($currentWorkoutById),
        'catalog_ids_with_repeated_target_meeting_easy_or_moderate_logs' => array_values(array_map('strval', array_keys($progressionReadyCatalogIds))),
        'recent_workout_records_last_30_days' => array_map(static fn($r) => [
            'date' => $r['workout_date'], 'exercise' => $r['exercise_name'],
            'sets' => $r['sets_count'] !== null ? (int)$r['sets_count'] : null,
            'reps' => $r['reps_per_set'],
            'duration_minutes' => $r['duration_minutes'] !== null ? (int)$r['duration_minutes'] : null,
            'weight_kg' => $r['weight_kg'] !== null ? (float)$r['weight_kg'] : null,
            'difficulty' => $r['difficulty'],
        ], $workouts),
        'exercise_performance_history_last_60_days' => array_map(static fn($r) => [
            'date' => $r['log_date'],
            'session' => $r['session_label'],
            'catalog_id' => (string)$r['catalog_id'],
            'exercise' => $r['exercise_name'],
            'completion_status' => $r['completion_status'],
            'planned_sets' => $r['planned_sets'] !== null ? (int)$r['planned_sets'] : null,
            'planned_reps' => $r['planned_reps'],
            'actual_sets' => $r['actual_sets'] !== null ? (int)$r['actual_sets'] : null,
            'actual_reps' => $r['actual_reps'],
            'weight_kg' => $r['weight_kg'] !== null ? (float)$r['weight_kg'] : null,
            'effort' => $r['effort'],
        ], $exercisePerformance),
        'daily_checkins_last_7_days' => array_map(static fn($r) => [
            'date' => $r['checkin_date'],
            'workout_status' => $r['workout_status'],
            'nutrition_status' => $r['nutrition_status'],
            'hydration_status' => $r['hydration_status'],
            'energy_level' => $r['energy_level'],
            'recovery_status' => $r['recovery_status'],
            'miss_reason' => $r['miss_reason'],
        ], $dailyCheckins),
        'daily_checkin_summary' => [
            'checkins' => count($dailyCheckins),
            'distinct_dates' => count($dailyCheckinDates),
            'missed_or_partial_workout_dates' => count($dailyMissedOrPartialDates),
            'routine_review_pattern_eligible' => $dailyRoutinePatternEligible,
        ],
        'recent_meal_records_last_14_days' => array_map(static fn($r) => [
            'date' => $r['logged_date'], 'meal_type' => $r['meal_type'], 'food_name' => $r['food_name'],
            'serving_size' => $r['serving_size'],
            'calories' => $r['calories'] !== null ? (float)$r['calories'] : null,
            'protein_g' => $r['protein_g'] !== null ? (float)$r['protein_g'] : null,
            'carbohydrates_g' => $r['carbohydrates_g'] !== null ? (float)$r['carbohydrates_g'] : null,
            'fats_g' => $r['fats_g'] !== null ? (float)$r['fats_g'] : null,
        ], $meals),
        'water_intake_by_day_last_14_days' => array_map(static fn($r) => [
            'date' => $r['logged_date'], 'amount_ml' => (int)$r['amount_ml'],
        ], $water),
        'progress_records_last_120_days' => array_map(static fn($r) => [
            'date' => $r['recorded_on'],
            'weight_kg' => $r['weight_kg'] !== null ? (float)$r['weight_kg'] : null,
            'body_fat_percent' => $r['body_fat_percent'] !== null ? (float)$r['body_fat_percent'] : null,
            'waist_cm' => $r['waist_cm'] !== null ? (float)$r['waist_cm'] : null,
            'hip_cm' => $r['hip_cm'] !== null ? (float)$r['hip_cm'] : null,
            'chest_cm' => $r['chest_cm'] !== null ? (float)$r['chest_cm'] : null,
        ], $progress),
    ];

    $anyEvidence = $evidence['workout']['eligible'] || $evidence['nutrition']['eligible'] || $evidence['hydration']['eligible'];
    $decoded = null;

    if ($anyEvidence) {
        $adaptExerciseSchema = [
            'type' => 'object', 'additionalProperties' => false,
            'properties' => [
                'catalog_id' => ['type' => 'string', 'enum' => $exerciseCatalogIds],
                'sets' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
                'reps_or_duration' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 50],
                'rest_seconds' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 300],
                'coaching_cues' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 300],
            ],
            'required' => ['catalog_id', 'sets', 'reps_or_duration', 'rest_seconds', 'coaching_cues'],
        ];
        $changeSchema = [
            'type' => 'object', 'additionalProperties' => false,
            'properties' => [
                'change' => ['type' => 'boolean'],
                'title' => ['type' => 'string', 'minLength' => 0, 'maxLength' => 180],
                'content' => ['type' => 'string', 'minLength' => 0, 'maxLength' => 3500],
                'exercises' => ['type' => 'array', 'minItems' => 0, 'maxItems' => 5, 'items' => $adaptExerciseSchema],
            ],
            'required' => ['change', 'title', 'content', 'exercises'],
        ];
        $schema = [
            'type' => 'object', 'additionalProperties' => false,
            'properties' => [
                'decision' => ['type' => 'string', 'enum' => ['maintain', 'adjust', 'insufficient_data']],
                'summary' => ['type' => 'string', 'minLength' => 30, 'maxLength' => 700],
                'workout_change' => $changeSchema,
                'nutrition_change' => $changeSchema,
                'hydration_change' => $changeSchema,
            ],
            'required' => ['decision', 'summary', 'workout_change', 'nutrition_change', 'hydration_change'],
        ];

        $instructions = <<<'PROMPT'
You are the FitWell AI adaptive fitness and wellness engine. Compare the user's current published AI program with the supplied recent logs and evidence gates. Decide whether to maintain the current program or propose a careful update.

ADAPTATION RULES:
- Change only the program areas whose evidence_gates.<area>.eligible value is true. If false, set that area's change=false and title/content to empty strings.
- Do not change a plan just to appear active. If the current plan remains suitable, use change=false and decision=maintain.
- V4 EXERCISE PROGRESSION: use exercise_performance_history_last_60_days as the primary workout evidence. Each entry states whether the prescribed exercise was completed, partially completed, or skipped, plus actual sets/reps, logged weight, and perceived effort. A skipped entry is not a completed set; a partial entry is not full adherence.
- Do not progress an individual exercise from a single log. Consider a small progression only when the same catalog_id has at least two completed logs on separate dates, the actual work meets the prescribed sets/reps, and effort is easy or moderate on both records. Change only one variable at a time (for example, add a small number of reps OR one set, not both). Do not invent a load target; keep resistance user-selected and logged.
- If an exercise is repeatedly hard, partially completed, or skipped, do not increase it. Prefer maintaining, simplifying, or reducing volume/rest demand where supported by the available catalog. Missing logs are not proof that a workout was skipped.
- DAILY CHECK-INS: treat daily_checkins_last_14_days as self-reported context, not a pass/fail score or clinical record. One missed or partial day never justifies a program change by itself. If at least two distinct dates in the last 7 days show missed/partial workouts, you may consider a shorter or more manageable workout session, but do not stack missed workouts, remove recovery days, increase weekly frequency, or increase any exercise workload based on check-ins alone.
- If a check-in reports high_soreness or unwell, prioritize recovery and do not encourage training through symptoms. Do not diagnose or infer an injury. If energy is low, be conservative and preserve rest.
- A missed or partial nutrition check-in must never lead to fasting, skipping meals, punishment, or restrictive compensation. A missed hydration check-in must never lead to rapidly drinking excessive water.
- Never increase weekly frequency beyond the user's preference. Do not infer injury or diagnosis from effort or skipped records.
- CATALOG RULE: when workout_change.change=true, provide 2–5 structured exercises in workout_change.exercises. Choose each one only by an exact catalog_id from available_exercise_catalog. Never invent exercise names, IDs, or equipment variations. FitWell will convert each selected catalog ID to its canonical name and attach its matching video, movement steps, posture cues, and common mistakes.
- Keep sets, reps/time, rest, and brief technique cues consistent with the user's level and available equipment. Do not repeat a catalog_id within the replacement workout session. Make any progression traceable to repeated logs for that same catalog_id; otherwise maintain its current prescription.
- For nutrition_change and hydration_change, exercises must be an empty array. For any change=false object, exercises must be an empty array.
- Nutrition guidance must remain balanced and practical. Do not prescribe calorie deficits, strict calorie or macro targets, fasting, supplements, or aggressive weight changes. Treat missing meal logs as missing data, not poor diet.
- Hydration guidance must use habits and reminders, not a fixed personal milliliter target. Do not infer dehydration from missing logs. Anyone with clinician-directed fluid restrictions should follow their clinician's advice.
- Use progress records cautiously. Only refer to a longitudinal trend if the progress evidence gate is eligible. Do not predict guaranteed results or diagnose a plateau.
- Respect listed food allergies and dietary preferences. Never suggest a listed allergen.
- Do not invent measurements, activity, adherence, motivation, recovery, or outcomes. No diagnosis or treatment advice.

OUTPUT:
- summary explains what the evidence supports and why the current program should be maintained or changed.
- For each area with change=true, provide a complete replacement recommendation (not merely a delta), including a brief reason grounded in supplied records and practical next steps. Workout replacements must include 2–5 structured catalog exercises in workout_change.exercises; non-workout components must return an empty exercises array.
- For unchanged or evidence-limited areas, set change=false and use empty title, content, and exercises array.
- Ensure all three components remain coordinated and safe.
PROMPT;

        $decoded = fitwell_ai_generate_json(
            $instructions,
            "Review the user's current program and recent records. Keep unchanged program components unchanged. Return only the required JSON object.\n\n" . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $schema,
            'fitwell_ai_adaptation_v2',
            5800
        );
    }

    $summary = $anyEvidence
        ? trim((string)($decoded['summary'] ?? 'The current program was reviewed against recent activity.'))
        : 'There is not enough repeated activity data yet to make a responsible program adjustment. Keep recording workouts, meals, and water intake so FitWell can evaluate patterns during your next review.';
    if (mb_strlen($summary) < 20) $summary = 'The available records do not support a reliable program change yet. Continue recording activity and review again when more dated entries are available.';

    $proposalMap = [
        'workout' => ['type' => 'recommendation', 'value' => $decoded['workout_change'] ?? null, 'eligible' => (bool)$evidence['workout']['eligible']],
        'nutrition' => ['type' => 'nutrition_guidance', 'value' => $decoded['nutrition_change'] ?? null, 'eligible' => (bool)$evidence['nutrition']['eligible']],
        'hydration' => ['type' => 'hydration_guidance', 'value' => $decoded['hydration_change'] ?? null, 'eligible' => (bool)$evidence['hydration']['eligible']],
    ];
    $proposals = [];
    foreach ($proposalMap as $component => $entry) {
        $candidate = $entry['value'];
        if (!$anyEvidence || !$entry['eligible'] || !is_array($candidate) || empty($candidate['change'])) continue;
        $title = trim((string)($candidate['title'] ?? ''));
        $content = trim((string)($candidate['content'] ?? ''));
        if (mb_strlen($title) < 3 || mb_strlen($title) > 180 || mb_strlen($content) < 30 || mb_strlen($content) > 3500) {
            error_log('[FitWell AI Adaptation] Invalid proposed ' . $component . ' update was ignored.');
            continue;
        }

        if ($component === 'workout') {
            $candidateExercises = is_array($candidate['exercises'] ?? null) ? $candidate['exercises'] : [];
            if (!fitwell_performance_adaptive_workout_is_safe($candidateExercises, $currentWorkoutById, $progressionReadyCatalogIds)) {
                error_log('[FitWell AI Adaptation] Workout proposal attempted an unsupported progression; the workout update was not published.');
                continue;
            }
            $exerciseLines = fitwell_exercise_catalog_format_adaptive_exercises(
                $candidateExercises,
                $exerciseCatalogById
            );
            if ($exerciseLines === null) {
                error_log('[FitWell AI Adaptation] Workout update omitted or contained invalid catalog exercises; proposal was not published.');
                continue;
            }
            $content .= "\n\nExercises in the updated workout:\n" . implode("\n", $exerciseLines);
        } elseif (!empty($candidate['exercises'])) {
            error_log('[FitWell AI Adaptation] Non-workout proposal contained exercise IDs; proposal was ignored.');
            continue;
        }

        if (mb_strlen($content) > 5000) {
            error_log('[FitWell AI Adaptation] Proposed ' . $component . ' content exceeded the safe length after catalog details were attached.');
            continue;
        }
        $proposals[] = ['component' => $component, 'type' => $entry['type'], 'title' => mb_substr('Adaptive update: ' . $title, 0, 180), 'content' => $content];
    }

    $decision = count($proposals) > 0 ? 'adjust' : ($anyEvidence ? 'maintain' : 'insufficient_data');
    $evidenceJson = json_encode($evidence, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    // All evidence-supported AI updates are published immediately.
    // A verified assigned coach may optionally edit them after publication.
    $reviewStatus = 'not_required';

    $pdo->beginTransaction();
    $runInsert = $pdo->prepare(
        'INSERT INTO ai_adaptation_runs (user_id, decision, summary, evidence_json, items_created)
         VALUES (:uid, :decision, :summary, :evidence, :items_created)'
    );
    $runInsert->execute([
        ':uid' => $uid,
        ':decision' => $decision,
        ':summary' => $summary,
        ':evidence' => $evidenceJson,
        ':items_created' => count($proposals),
    ]);
    $runId = (int)$pdo->lastInsertId();

    // An informational review summary is saved separately from actionable items.
    $progressTitle = 'AI adaptive progress review';
    $progressContent = $summary . "\n\nEvidence review:\n" . fitwell_adapt_evidence_summary($evidence);
    $progressInsert = $pdo->prepare(
        "INSERT INTO ai_insights (user_id, insight_type, title, content, review_status)
         VALUES (:uid, 'progress_analysis', :title, :content, 'not_required')"
    );
    $progressInsert->execute([':uid' => $uid, ':title' => $progressTitle, ':content' => mb_substr($progressContent, 0, 6000)]);
    $progressInsightId = (int)$pdo->lastInsertId();

    $linkInsert = $pdo->prepare(
        'INSERT INTO ai_adaptation_run_items (run_id, insight_id, component) VALUES (:run_id, :insight_id, :component)'
    );
    $linkInsert->execute([':run_id' => $runId, ':insight_id' => $progressInsightId, ':component' => 'progress']);

    $actionInsert = $pdo->prepare(
        'INSERT INTO ai_insights (user_id, insight_type, title, content, review_status)
         VALUES (:uid, :type, :title, :content, :status)'
    );
    $savedItems = [];
    foreach ($proposals as $proposal) {
        // Retire the previous published version only after the replacement
        // proposal has passed evidence gates and is ready to be inserted.
        $retire = $pdo->prepare(
            "UPDATE ai_insights SET review_status = 'superseded'
             WHERE user_id = :uid AND insight_type = :type
               AND review_status IN ('approved','not_required')"
        );
        $retire->execute([':uid' => $uid, ':type' => $proposal['type']]);
        $actionInsert->execute([
            ':uid' => $uid,
            ':type' => $proposal['type'],
            ':title' => $proposal['title'],
            ':content' => $proposal['content'],
            ':status' => $reviewStatus,
        ]);
        $insightId = (int)$pdo->lastInsertId();
        $linkInsert->execute([':run_id' => $runId, ':insight_id' => $insightId, ':component' => $proposal['component']]);
        $savedItems[] = [
            'id' => $insightId,
            'component' => $proposal['component'],
            'insight_type' => $proposal['type'],
            'title' => $proposal['title'],
            'review_status' => $reviewStatus,
        ];
    }
    $pdo->commit();

    $message = $decision === 'adjust'
        ? count($proposals) . ' evidence-supported program update(s) created and published in your AI fitness program. Your assigned coach can optionally edit them if needed.'
        : ($decision === 'maintain'
            ? 'FitWell reviewed your recent records. Your current program remains appropriate based on the available evidence; no changes were made.'
            : 'FitWell saved a progress check-in, but there is not enough repeated data yet to recommend a change.');

    fitwell_json([
        'ok' => true,
        'message' => $message,
        'run' => [
            'id' => $runId,
            'decision' => $decision,
            'summary' => $summary,
            'evidence' => $evidence,
            'items' => $savedItems,
            'created_at' => date('Y-m-d H:i:s'),
        ],
    ]);
} catch (FitWellAiException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    fitwell_json(['ok' => false, 'message' => $e->getMessage()], $e->httpStatus());
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    fitwell_safe_db_error($e);
}
