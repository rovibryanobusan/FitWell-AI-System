<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../_ai_core.php';

$user = fitwell_require_user();
$uid = (int)$user['id'];
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

/** Check optional tables so older local databases can still receive a limited analysis. */
function fitwell_progress_analyzer_table_exists(PDO $pdo, string $table): bool
{
    $allowed = ['exercise_performance_logs', 'daily_checkins'];
    if (!in_array($table, $allowed, true)) {
        return false;
    }
    $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));
    return (bool)$stmt->fetchColumn();
}

/** Build a de-identified, structured summary from this user's own fitness records. */
function fitwell_progress_analyzer_context(PDO $pdo, int $uid): array
{
    $profileStmt = $pdo->prepare(
        'SELECT fitness_goal, activity_level, target_weight_kg, height_cm,
                preferred_workout_days, training_experience
         FROM fitness_profiles WHERE user_id = :uid LIMIT 1'
    );
    $profileStmt->execute([':uid' => $uid]);
    $profile = $profileStmt->fetch() ?: [];

    $progressStmt = $pdo->prepare(
        'SELECT recorded_on, weight_kg, body_fat_percent, waist_cm, hip_cm, chest_cm
         FROM progress_records
         WHERE user_id = :uid AND recorded_on >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)
         ORDER BY recorded_on DESC, id DESC LIMIT 30'
    );
    $progressStmt->execute([':uid' => $uid]);
    $progress = array_reverse($progressStmt->fetchAll());

    $workoutStmt = $pdo->prepare(
        'SELECT workout_date, exercise_name, sets_count, reps_per_set, duration_minutes, weight_kg, difficulty
         FROM workout_logs
         WHERE user_id = :uid AND workout_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
         ORDER BY workout_date DESC, id DESC LIMIT 60'
    );
    $workoutStmt->execute([':uid' => $uid]);
    $workouts = array_reverse($workoutStmt->fetchAll());

    $exercisePerformance = [];
    if (fitwell_progress_analyzer_table_exists($pdo, 'exercise_performance_logs')) {
        $performanceStmt = $pdo->prepare(
            'SELECT log_date, catalog_id, exercise_name, completion_status,
                    planned_sets, planned_reps, actual_sets, actual_reps, weight_kg, effort
             FROM exercise_performance_logs
             WHERE user_id = :uid AND log_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
             ORDER BY log_date DESC, id DESC LIMIT 100'
        );
        $performanceStmt->execute([':uid' => $uid]);
        $exercisePerformance = array_reverse($performanceStmt->fetchAll());
    }

    $dailyCheckins = [];
    if (fitwell_progress_analyzer_table_exists($pdo, 'daily_checkins')) {
        $checkinStmt = $pdo->prepare(
            'SELECT checkin_date, workout_status, nutrition_status, hydration_status,
                    energy_level, recovery_status
             FROM daily_checkins
             WHERE user_id = :uid
               AND checkin_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
               AND checkin_date <= CURDATE()
             ORDER BY checkin_date ASC, id ASC LIMIT 40'
        );
        $checkinStmt->execute([':uid' => $uid]);
        $dailyCheckins = $checkinStmt->fetchAll();
    }

    $nutritionStmt = $pdo->prepare(
        'SELECT DATE(logged_at) AS logged_date, COUNT(*) AS entry_count,
                SUM(calories) AS calories, SUM(protein_g) AS protein_g,
                SUM(carbohydrates_g) AS carbohydrates_g, SUM(fats_g) AS fats_g
         FROM nutrition_logs
         WHERE user_id = :uid AND logged_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
         GROUP BY DATE(logged_at) ORDER BY logged_date ASC'
    );
    $nutritionStmt->execute([':uid' => $uid]);
    $nutritionDays = $nutritionStmt->fetchAll();

    $waterStmt = $pdo->prepare(
        'SELECT DATE(consumed_at) AS logged_date, SUM(amount_ml) AS amount_ml
         FROM water_logs
         WHERE user_id = :uid AND consumed_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
         GROUP BY DATE(consumed_at) ORDER BY logged_date ASC'
    );
    $waterStmt->execute([':uid' => $uid]);
    $waterDays = $waterStmt->fetchAll();

    $weightPoints = array_values(array_filter($progress, static fn($row) => $row['weight_kg'] !== null));
    $weightDates = array_values(array_unique(array_map(static fn($row) => (string)$row['recorded_on'], $weightPoints)));
    $progressDates = array_values(array_unique(array_map(static fn($row) => (string)$row['recorded_on'], $progress)));
    $progressSpanDays = count($progressDates) >= 2
        ? (int)(new DateTimeImmutable(min($progressDates)))->diff(new DateTimeImmutable(max($progressDates)))->days
        : 0;
    $weightSpanDays = count($weightDates) >= 2
        ? (int)(new DateTimeImmutable(min($weightDates)))->diff(new DateTimeImmutable(max($weightDates)))->days
        : 0;

    $workoutDates = array_values(array_unique(array_map(static fn($row) => (string)$row['workout_date'], $workouts)));
    $performanceDates = array_values(array_unique(array_map(static fn($row) => (string)$row['log_date'], $exercisePerformance)));
    $completedPerformance = count(array_filter($exercisePerformance, static fn($row) => (string)$row['completion_status'] === 'completed'));
    $partialPerformance = count(array_filter($exercisePerformance, static fn($row) => (string)$row['completion_status'] === 'partial'));
    $skippedPerformance = count(array_filter($exercisePerformance, static fn($row) => (string)$row['completion_status'] === 'skipped'));

    $workoutStatusCounts = ['completed' => 0, 'partial' => 0, 'missed' => 0, 'rest_day' => 0, 'not_scheduled' => 0];
    $nutritionStatusCounts = ['on_track' => 0, 'partly' => 0, 'missed' => 0, 'not_tracked' => 0];
    $hydrationStatusCounts = ['on_track' => 0, 'partly' => 0, 'missed' => 0, 'not_tracked' => 0];
    foreach ($dailyCheckins as $row) {
        $workoutStatus = (string)($row['workout_status'] ?? '');
        $nutritionStatus = (string)($row['nutrition_status'] ?? '');
        $hydrationStatus = (string)($row['hydration_status'] ?? '');
        if (isset($workoutStatusCounts[$workoutStatus])) $workoutStatusCounts[$workoutStatus]++;
        if (isset($nutritionStatusCounts[$nutritionStatus])) $nutritionStatusCounts[$nutritionStatus]++;
        if (isset($hydrationStatusCounts[$hydrationStatus])) $hydrationStatusCounts[$hydrationStatus]++;
    }

    $latestWeight = null;
    $earliestWeight = null;
    foreach ($weightPoints as $row) {
        $value = (float)$row['weight_kg'];
        if ($earliestWeight === null) $earliestWeight = ['date' => (string)$row['recorded_on'], 'value_kg' => $value];
        $latestWeight = ['date' => (string)$row['recorded_on'], 'value_kg' => $value];
    }

    $readiness = [
        'hasAnyRecords' => (count($progress) + count($workouts) + count($exercisePerformance) + count($dailyCheckins) + count($nutritionDays)) > 0,
        'progressRecords' => count($progress),
        'weightRecords' => count($weightPoints),
        'weightSpanDays' => $weightSpanDays,
        'weightTrendReady' => count($weightPoints) >= 3 && $weightSpanDays >= 14,
        'workoutEntries' => count($workouts),
        'workoutDays' => count($workoutDates),
        'exercisePerformanceEntries' => count($exercisePerformance),
        'exercisePerformanceDays' => count($performanceDates),
        'dailyCheckins' => count($dailyCheckins),
        'nutritionLogDays' => count($nutritionDays),
        'nutritionEntries' => array_sum(array_map(static fn($row) => (int)$row['entry_count'], $nutritionDays)),
        'waterLogDays' => count($waterDays),
        'progressSpanDays' => $progressSpanDays,
    ];

    $context = [
        'analysis_periods' => [
            'body_measurements_days' => 120,
            'workout_and_nutrition_days' => 30,
            'exercise_performance_days' => 60,
        ],
        'fitness_profile' => [
            'goal' => $profile['fitness_goal'] ?? null,
            'activity_level' => $profile['activity_level'] ?? null,
            'target_weight_kg' => isset($profile['target_weight_kg']) ? (float)$profile['target_weight_kg'] : null,
            'height_cm' => isset($profile['height_cm']) ? (float)$profile['height_cm'] : null,
            'preferred_workout_days_per_week' => isset($profile['preferred_workout_days']) ? (int)$profile['preferred_workout_days'] : null,
            'training_experience' => $profile['training_experience'] ?? null,
        ],
        'data_coverage' => $readiness,
        'body_measurement_history' => array_map(static fn($row) => [
            'date' => (string)$row['recorded_on'],
            'weight_kg' => $row['weight_kg'] !== null ? (float)$row['weight_kg'] : null,
            'body_fat_percent' => $row['body_fat_percent'] !== null ? (float)$row['body_fat_percent'] : null,
            'waist_cm' => $row['waist_cm'] !== null ? (float)$row['waist_cm'] : null,
            'hip_cm' => $row['hip_cm'] !== null ? (float)$row['hip_cm'] : null,
            'chest_cm' => $row['chest_cm'] !== null ? (float)$row['chest_cm'] : null,
        ], $progress),
        'weight_comparison' => [
            'earliest_record' => $earliestWeight,
            'latest_record' => $latestWeight,
            'change_kg' => ($earliestWeight !== null && $latestWeight !== null)
                ? round($latestWeight['value_kg'] - $earliestWeight['value_kg'], 2)
                : null,
            'records_span_days' => $weightSpanDays,
        ],
        'workout_history_last_30_days' => array_map(static fn($row) => [
            'date' => (string)$row['workout_date'],
            'exercise' => (string)$row['exercise_name'],
            'sets' => $row['sets_count'] !== null ? (int)$row['sets_count'] : null,
            'reps' => $row['reps_per_set'],
            'duration_minutes' => $row['duration_minutes'] !== null ? (int)$row['duration_minutes'] : null,
            'weight_kg' => $row['weight_kg'] !== null ? (float)$row['weight_kg'] : null,
            'difficulty' => $row['difficulty'],
        ], $workouts),
        'exercise_performance_last_60_days' => array_map(static fn($row) => [
            'date' => (string)$row['log_date'],
            'catalog_id' => (string)$row['catalog_id'],
            'exercise' => (string)$row['exercise_name'],
            'completion_status' => (string)$row['completion_status'],
            'planned_sets' => $row['planned_sets'] !== null ? (int)$row['planned_sets'] : null,
            'planned_reps' => $row['planned_reps'],
            'actual_sets' => $row['actual_sets'] !== null ? (int)$row['actual_sets'] : null,
            'actual_reps' => $row['actual_reps'],
            'weight_kg' => $row['weight_kg'] !== null ? (float)$row['weight_kg'] : null,
            'effort' => $row['effort'],
        ], $exercisePerformance),
        'daily_checkins_last_30_days' => array_map(static fn($row) => [
            'date' => (string)$row['checkin_date'],
            'workout_status' => (string)$row['workout_status'],
            'nutrition_status' => (string)$row['nutrition_status'],
            'hydration_status' => (string)$row['hydration_status'],
            'energy_level' => (string)$row['energy_level'],
            'recovery_status' => (string)$row['recovery_status'],
        ], $dailyCheckins),
        'daily_checkin_status_counts' => [
            'workout' => $workoutStatusCounts,
            'nutrition' => $nutritionStatusCounts,
            'hydration' => $hydrationStatusCounts,
        ],
        'nutrition_logged_days_last_30_days' => array_map(static fn($row) => [
            'date' => (string)$row['logged_date'],
            'entries' => (int)$row['entry_count'],
            'calories_total_kcal' => $row['calories'] !== null ? (float)$row['calories'] : null,
            'protein_total_g' => $row['protein_g'] !== null ? (float)$row['protein_g'] : null,
            'carbohydrates_total_g' => $row['carbohydrates_g'] !== null ? (float)$row['carbohydrates_g'] : null,
            'fats_total_g' => $row['fats_g'] !== null ? (float)$row['fats_g'] : null,
        ], $nutritionDays),
        'water_logged_days_last_30_days' => array_map(static fn($row) => [
            'date' => (string)$row['logged_date'],
            'amount_ml' => (int)$row['amount_ml'],
        ], $waterDays),
        'analysis_rules' => [
            'weight_trend_and_plateau' => count($weightPoints) >= 3 && $weightSpanDays >= 14
                ? 'Sufficient dated weight history for a cautious trend assessment; do not claim certainty.'
                : 'Insufficient dated weight history. Do not infer a weight plateau or make a weight prediction.',
            'adherence' => count($dailyCheckins) > 0
                ? 'Discuss adherence only from explicit daily check-in statuses. Missing check-ins are unknown, not missed days.'
                : 'No daily check-ins are available. Do not estimate workout, nutrition, or hydration adherence from missing logs.',
            'nutrition' => count($nutritionDays) > 0
                ? 'Nutrition log dates show tracking activity, not necessarily dietary adherence or diet quality.'
                : 'No nutrition logs are available. Do not infer nutrition adherence.',
            'exercise_performance' => count($exercisePerformance) > 0
                ? 'Compare only repeated records for the same exercise; do not treat partial or skipped entries as completed performance.'
                : 'No exercise-by-exercise performance records are available.',
        ],
    ];

    return ['context' => $context, 'readiness' => $readiness];
}

try {
    $pdo = fitwell_pdo();

    if ($method === 'GET') {
        $built = fitwell_progress_analyzer_context($pdo, $uid);
        $latestStmt = $pdo->prepare(
            "SELECT id, title, content, created_at FROM ai_insights
             WHERE user_id = :uid AND insight_type = 'progress_analysis' AND review_status IN ('not_required','approved')
             ORDER BY created_at DESC, id DESC LIMIT 1"
        );
        $latestStmt->execute([':uid' => $uid]);
        fitwell_json([
            'ok' => true,
            'readiness' => $built['readiness'],
            'latestAnalysis' => $latestStmt->fetch() ?: null,
        ]);
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        fitwell_json(['ok' => false, 'message' => 'Use GET to load analysis history or POST to request a new analysis.'], 405);
    }

    fitwell_require_post();
    fitwell_require_user_csrf();
    if ((string)($_POST['consent'] ?? '') !== '1') {
        fitwell_json(['ok' => false, 'message' => 'Please confirm the data-sharing notice before analyzing your progress.'], 422);
    }

    $now = time();
    $attempts = $_SESSION['fitwell_progress_analysis_times'] ?? [];
    $attempts = is_array($attempts)
        ? array_values(array_filter($attempts, static fn($time) => is_int($time) && $time > ($now - 3600)))
        : [];
    if (count($attempts) >= 2) {
        fitwell_json(['ok' => false, 'message' => 'You have reached the progress-analysis limit (2 requests per hour). Please try again later.'], 429);
    }

    $built = fitwell_progress_analyzer_context($pdo, $uid);
    if (empty($built['readiness']['hasAnyRecords'])) {
        fitwell_json(['ok' => false, 'message' => 'Add at least one progress, workout, exercise-performance, daily check-in, or nutrition record before requesting an analysis.'], 422);
    }

    $schema = [
        'type' => 'object',
        'additionalProperties' => false,
        'properties' => [
            'overall_status' => ['type' => 'string', 'enum' => ['insufficient_data', 'early_progress', 'steady_progress', 'mixed_progress', 'needs_attention']],
            'overall_summary' => ['type' => 'string', 'minLength' => 40, 'maxLength' => 800],
            'goal_progress' => ['type' => 'string', 'minLength' => 15, 'maxLength' => 500],
            'plateau_assessment' => [
                'type' => 'object', 'additionalProperties' => false,
                'properties' => [
                    'status' => ['type' => 'string', 'enum' => ['not_assessed', 'no_clear_plateau', 'possible_plateau']],
                    'message' => ['type' => 'string', 'minLength' => 15, 'maxLength' => 500],
                ],
                'required' => ['status', 'message'],
            ],
            'highlights' => [
                'type' => 'array', 'minItems' => 1, 'maxItems' => 6,
                'items' => [
                    'type' => 'object', 'additionalProperties' => false,
                    'properties' => [
                        'area' => ['type' => 'string', 'enum' => ['body_measurements', 'exercise_performance', 'workout_consistency', 'nutrition_consistency', 'training_frequency', 'goal_alignment', 'data_coverage']],
                        'observation' => ['type' => 'string', 'minLength' => 15, 'maxLength' => 350],
                        'evidence' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 220],
                        'confidence' => ['type' => 'string', 'enum' => ['limited', 'moderate', 'high']],
                    ],
                    'required' => ['area', 'observation', 'evidence', 'confidence'],
                ],
            ],
            'next_steps' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 5, 'items' => ['type' => 'string', 'minLength' => 10, 'maxLength' => 260]],
        ],
        'required' => ['overall_status', 'overall_summary', 'goal_progress', 'plateau_assessment', 'highlights', 'next_steps'],
    ];

    $instructions = <<<'PROMPT'
You are FitWell's fitness progress analysis assistant. Analyze only the supplied structured records and explain what they do and do not show.

CORE RULES:
- Use only evidence present in the supplied data. Never invent measurements, dates, targets, adherence rates, or outcomes.
- Missing logs and missing check-ins mean unknown or not recorded; they do not prove that a person skipped workouts, ate poorly, or failed a goal.
- Distinguish exercise-performance records from general workout logs. Compare repeated performance only for the same exercise. Partial and skipped entries are not completed performance.
- Nutrition logging shows recording activity, not whether the person's diet was healthy or followed a target.
- Discuss workout, nutrition, and hydration adherence only when supported by explicit daily check-in statuses.
- Assess a weight trend or possible plateau only when the server's rules say the dated weight history is sufficient. Otherwise set plateau_assessment.status to not_assessed and explain the missing evidence.
- A possible plateau is only a cautious observation, never a diagnosis or a definitive conclusion. Normal short-term fluctuations are possible.
- If target weight is absent, do not invent a numeric goal distance. Explain goal progress using available records only.
- Be encouraging, specific, and non-judgmental. Avoid shaming language.
- Do not provide diagnosis, treatment, medication advice, extreme dieting, unsafe exercise, or guaranteed outcomes. If records mention pain or unusual symptoms, recommend pausing the activity and seeking qualified professional guidance; do not diagnose.
- Keep recommendations practical and modest. Coaches and users remain responsible for reviewing changes.
- If data is limited, make that explicit and prioritize better tracking over speculative conclusions.
Return only the JSON object required by the schema.
PROMPT;

    $decoded = fitwell_ai_generate_json(
        $instructions,
        "Analyze this user's de-identified FitWell progress data. Do not identify the user.\n\n" . json_encode($built['context'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        $schema,
        'fitwell_progress_analysis_v1',
        2600
    );

    // Enforce the dated-weight evidence gate on the server, even if the model ignores the prompt.
    if (empty($built['readiness']['weightTrendReady'])) {
        $decoded['plateau_assessment']['status'] = 'not_assessed';
        $decoded['plateau_assessment']['message'] = 'There are not yet at least three dated weight records spanning 14 or more days. Continue recording measurements before drawing conclusions about a possible plateau.';
    }

    $statusLabels = [
        'insufficient_data' => 'Insufficient data',
        'early_progress' => 'Early progress',
        'steady_progress' => 'Steady progress',
        'mixed_progress' => 'Mixed progress',
        'needs_attention' => 'Needs attention',
    ];
    $plateauLabels = [
        'not_assessed' => 'Not assessed',
        'no_clear_plateau' => 'No clear plateau observed',
        'possible_plateau' => 'Possible plateau — review needed',
    ];
    $lines = [
        'Overall status: ' . ($statusLabels[(string)$decoded['overall_status']] ?? 'Insufficient data'),
        '',
        'Overall summary',
        trim((string)$decoded['overall_summary']),
        '',
        'Goal progress',
        trim((string)$decoded['goal_progress']),
        '',
        'Plateau assessment: ' . ($plateauLabels[(string)$decoded['plateau_assessment']['status']] ?? 'Not assessed'),
        trim((string)$decoded['plateau_assessment']['message']),
        '',
        'Key findings',
    ];
    foreach ($decoded['highlights'] as $item) {
        if (!is_array($item)) continue;
        $area = ucwords(str_replace('_', ' ', (string)($item['area'] ?? 'progress')));
        $confidence = ucfirst((string)($item['confidence'] ?? 'limited')) . ' confidence';
        $lines[] = $area . ' (' . $confidence . '): ' . trim((string)($item['observation'] ?? ''));
        $lines[] = 'Evidence: ' . trim((string)($item['evidence'] ?? ''));
    }
    $lines[] = '';
    $lines[] = 'Suggested next steps';
    foreach ($decoded['next_steps'] as $step) {
        $step = trim((string)$step);
        if ($step !== '') $lines[] = '• ' . $step;
    }
    $lines[] = '';
    $lines[] = 'This AI analysis is informational and may be incomplete when records are limited. It is not medical advice and does not guarantee fitness outcomes.';
    $content = trim(implode("\n", $lines));
    $title = 'AI Progress Analysis';

    $insert = $pdo->prepare(
        "INSERT INTO ai_insights (user_id, insight_type, title, content, review_status)
         VALUES (:uid, 'progress_analysis', :title, :content, 'not_required')"
    );
    $insert->execute([':uid' => $uid, ':title' => $title, ':content' => $content]);
    $analysisId = (int)$pdo->lastInsertId();

    $attempts[] = $now;
    $_SESSION['fitwell_progress_analysis_times'] = $attempts;

    fitwell_json([
        'ok' => true,
        'message' => 'Your progress analysis is ready.',
        'analysisId' => $analysisId,
        'analysis' => $decoded,
        'content' => $content,
        'createdAt' => date('Y-m-d H:i:s'),
        'readiness' => $built['readiness'],
    ]);
} catch (FitWellAiException $e) {
    fitwell_json(['ok' => false, 'message' => $e->getMessage()], $e->httpStatus());
} catch (Throwable $e) {
    fitwell_safe_db_error($e);
}
