<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../_ai_core.php';

fitwell_require_post();
$user = fitwell_require_user();
fitwell_require_user_csrf();

if ((string)($_POST['consent'] ?? '') !== '1') {
    fitwell_json(['ok' => false, 'message' => 'Please confirm the data-sharing notice before generating an AI insight summary.'], 422);
}

$now = time();
$attempts = $_SESSION['fitwell_ai_generation_times'] ?? [];
$attempts = is_array($attempts)
    ? array_values(array_filter($attempts, static fn($t) => is_int($t) && $t > ($now - 3600)))
    : [];
$maxPerHour = function_exists('fitwell_ai_generation_limit') ? fitwell_ai_generation_limit() : (defined('FITWELL_AI_MAX_GENERATIONS_PER_HOUR') ? max(1, (int)FITWELL_AI_MAX_GENERATIONS_PER_HOUR) : 3);
if (count($attempts) >= $maxPerHour) {
    fitwell_json(['ok' => false, 'message' => 'You have reached the local AI generation limit. Try again later.'], 429);
}

$uid = (int)$user['id'];

/** Only known optional feature tables may be checked by this helper. */
function fitwell_insight_summary_table_exists(PDO $pdo, string $table): bool
{
    $allowed = ['daily_checkins', 'exercise_performance_logs'];
    if (!in_array($table, $allowed, true)) return false;
    $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));
    return (bool)$stmt->fetchColumn();
}

/** Convert a grouped query result into small, typed values for the AI context. */
function fitwell_insight_summary_int(mixed $value): int
{
    return max(0, (int)$value);
}

try {
    $pdo = fitwell_pdo();

    $profileStmt = $pdo->prepare(
        'SELECT fitness_goal, activity_level, training_experience, preferred_workout_days,
                preferred_session_minutes, work_activity_context, target_weight_kg
         FROM fitness_profiles WHERE user_id = :uid LIMIT 1'
    );
    $profileStmt->execute([':uid' => $uid]);
    $profile = $profileStmt->fetch() ?: null;
    if (!$profile || trim((string)($profile['fitness_goal'] ?? '')) === '' || trim((string)($profile['activity_level'] ?? '')) === '') {
        fitwell_json(['ok' => false, 'message' => 'Complete your fitness goal and activity level in Fitness profile before generating personalized insights.'], 422);
    }

    $workoutStmt = $pdo->prepare(
        'SELECT workout_date, COUNT(*) AS entry_count,
                COALESCE(SUM(duration_minutes), 0) AS recorded_minutes
         FROM workout_logs
         WHERE user_id = :uid
           AND workout_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
           AND workout_date <= CURDATE()
         GROUP BY workout_date ORDER BY workout_date ASC'
    );
    $workoutStmt->execute([':uid' => $uid]);
    $workoutDays = array_map(static fn($row) => [
        'date' => (string)$row['workout_date'],
        'entries' => fitwell_insight_summary_int($row['entry_count']),
        'recorded_minutes' => fitwell_insight_summary_int($row['recorded_minutes']),
    ], $workoutStmt->fetchAll());

    $exercisePerformance = [
        'table_available' => false,
        'entries' => 0,
        'distinct_dates' => 0,
        'completed' => 0,
        'partial' => 0,
        'skipped' => 0,
    ];
    if (fitwell_insight_summary_table_exists($pdo, 'exercise_performance_logs')) {
        $exerciseStmt = $pdo->prepare(
            "SELECT COUNT(*) AS entries,
                    COUNT(DISTINCT log_date) AS distinct_dates,
                    SUM(completion_status = 'completed') AS completed,
                    SUM(completion_status = 'partial') AS partial_count,
                    SUM(completion_status = 'skipped') AS skipped
             FROM exercise_performance_logs
             WHERE user_id = :uid
               AND log_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
               AND log_date <= CURDATE()"
        );
        $exerciseStmt->execute([':uid' => $uid]);
        $row = $exerciseStmt->fetch() ?: [];
        $exercisePerformance = [
            'table_available' => true,
            'entries' => fitwell_insight_summary_int($row['entries'] ?? 0),
            'distinct_dates' => fitwell_insight_summary_int($row['distinct_dates'] ?? 0),
            'completed' => fitwell_insight_summary_int($row['completed'] ?? 0),
            'partial' => fitwell_insight_summary_int($row['partial_count'] ?? 0),
            'skipped' => fitwell_insight_summary_int($row['skipped'] ?? 0),
        ];
    }

    $nutritionStmt = $pdo->prepare(
        'SELECT DATE(logged_at) AS logged_date, COUNT(*) AS meal_entries,
                COALESCE(SUM(calories), 0) AS recorded_calories,
                COALESCE(SUM(protein_g), 0) AS recorded_protein_g,
                COALESCE(SUM(carbohydrates_g), 0) AS recorded_carbohydrates_g,
                COALESCE(SUM(fats_g), 0) AS recorded_fats_g
         FROM nutrition_logs
         WHERE user_id = :uid AND logged_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
         GROUP BY DATE(logged_at) ORDER BY logged_date ASC'
    );
    $nutritionStmt->execute([':uid' => $uid]);
    $nutritionDays = array_map(static fn($row) => [
        'date' => (string)$row['logged_date'],
        'meal_entries' => fitwell_insight_summary_int($row['meal_entries']),
        'recorded_calories' => round((float)$row['recorded_calories'], 1),
        'recorded_protein_g' => round((float)$row['recorded_protein_g'], 1),
        'recorded_carbohydrates_g' => round((float)$row['recorded_carbohydrates_g'], 1),
        'recorded_fats_g' => round((float)$row['recorded_fats_g'], 1),
    ], $nutritionStmt->fetchAll());

    $waterStmt = $pdo->prepare(
        'SELECT DATE(consumed_at) AS logged_date, SUM(amount_ml) AS recorded_amount_ml
         FROM water_logs
         WHERE user_id = :uid AND consumed_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
         GROUP BY DATE(consumed_at) ORDER BY logged_date ASC'
    );
    $waterStmt->execute([':uid' => $uid]);
    $waterDays = array_map(static fn($row) => [
        'date' => (string)$row['logged_date'],
        'recorded_amount_ml' => fitwell_insight_summary_int($row['recorded_amount_ml']),
    ], $waterStmt->fetchAll());

    $progressStmt = $pdo->prepare(
        'SELECT recorded_on, weight_kg, body_fat_percent, waist_cm, hip_cm, chest_cm
         FROM progress_records
         WHERE user_id = :uid AND recorded_on >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)
         ORDER BY recorded_on ASC, id ASC LIMIT 20'
    );
    $progressStmt->execute([':uid' => $uid]);
    $progressRecords = array_map(static fn($row) => [
        'date' => (string)$row['recorded_on'],
        'weight_kg' => $row['weight_kg'] !== null ? (float)$row['weight_kg'] : null,
        'body_fat_percent' => $row['body_fat_percent'] !== null ? (float)$row['body_fat_percent'] : null,
        'waist_cm' => $row['waist_cm'] !== null ? (float)$row['waist_cm'] : null,
        'hip_cm' => $row['hip_cm'] !== null ? (float)$row['hip_cm'] : null,
        'chest_cm' => $row['chest_cm'] !== null ? (float)$row['chest_cm'] : null,
    ], $progressStmt->fetchAll());

    $checkinSummary = [
        'table_available' => false,
        'dated_checkins' => 0,
        'workout_statuses' => ['completed' => 0, 'partial' => 0, 'missed' => 0, 'rest_day' => 0, 'not_scheduled' => 0],
        'nutrition_statuses' => ['on_track' => 0, 'partly' => 0, 'missed' => 0, 'not_tracked' => 0],
        'hydration_statuses' => ['on_track' => 0, 'partly' => 0, 'missed' => 0, 'not_tracked' => 0],
    ];
    if (fitwell_insight_summary_table_exists($pdo, 'daily_checkins')) {
        $checkinStmt = $pdo->prepare(
            'SELECT workout_status, nutrition_status, hydration_status, COUNT(*) AS status_count
             FROM daily_checkins
             WHERE user_id = :uid
               AND checkin_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
               AND checkin_date <= CURDATE()
             GROUP BY workout_status, nutrition_status, hydration_status'
        );
        $checkinStmt->execute([':uid' => $uid]);
        $checkins = $checkinStmt->fetchAll();
        $checkinSummary['table_available'] = true;
        foreach ($checkins as $row) {
            $count = fitwell_insight_summary_int($row['status_count'] ?? 0);
            $checkinSummary['dated_checkins'] += $count;
            foreach ([
                'workout_statuses' => 'workout_status',
                'nutrition_statuses' => 'nutrition_status',
                'hydration_statuses' => 'hydration_status',
            ] as $target => $source) {
                $status = (string)($row[$source] ?? '');
                if (array_key_exists($status, $checkinSummary[$target])) {
                    $checkinSummary[$target][$status] += $count;
                }
            }
        }
    }

    $weightDates = array_values(array_filter(array_map(
        static fn($row) => $row['weight_kg'] !== null ? $row['date'] : null,
        $progressRecords
    )));
    $weightSpanDays = count($weightDates) >= 2
        ? (int)(new DateTimeImmutable(min($weightDates)))->diff(new DateTimeImmutable(max($weightDates)))->days
        : 0;

    $context = [
        'profile' => [
            'fitness_goal' => (string)$profile['fitness_goal'],
            'activity_level' => (string)$profile['activity_level'],
            'training_experience' => $profile['training_experience'],
            'preferred_workout_days_per_week' => $profile['preferred_workout_days'] !== null ? (int)$profile['preferred_workout_days'] : null,
            'preferred_session_minutes' => $profile['preferred_session_minutes'] !== null ? (int)$profile['preferred_session_minutes'] : null,
            'work_activity_context' => $profile['work_activity_context'],
            'target_weight_kg' => $profile['target_weight_kg'] !== null ? (float)$profile['target_weight_kg'] : null,
        ],
        'workout_activity_last_30_days' => [
            'days_with_workout_logs' => count($workoutDays),
            'workout_entries' => array_sum(array_column($workoutDays, 'entries')),
            'recorded_days' => $workoutDays,
        ],
        'exercise_performance_last_60_days' => $exercisePerformance,
        'nutrition_logging_last_14_days' => [
            'days_with_meal_entries' => count($nutritionDays),
            'meal_entries' => array_sum(array_column($nutritionDays, 'meal_entries')),
            'daily_recorded_totals' => $nutritionDays,
            'interpretation_note' => 'These are only values attached to logged meal entries. They may represent partial days and must not be treated as complete daily intake.',
        ],
        'hydration_logging_last_14_days' => [
            'days_with_water_entries' => count($waterDays),
            'daily_recorded_totals' => $waterDays,
            'interpretation_note' => 'These are amounts recorded in FitWell, not necessarily all fluids consumed that day and not a prescribed hydration target.',
        ],
        'progress_records_last_120_days' => [
            'records' => count($progressRecords),
            'weight_readings' => count($weightDates),
            'weight_history_span_days' => $weightSpanDays,
            'dated_measurements' => $progressRecords,
        ],
        'daily_checkins_last_30_days' => $checkinSummary,
        'analysis_rules' => [
            'missing_logs_mean_unknown_not_missed',
            'do_not_claim_adherence_from_missing_records',
            'do_not_diagnose_or_provide_treatment',
            'do_not_make_predictions_or_plateau_claims_in_this_summary',
            'do_not_infer_complete_daily_nutrition_or_hydration_from_partial_logs',
        ],
    ];

    $schema = [
        'type' => 'object',
        'additionalProperties' => false,
        'properties' => [
            'overall_summary' => ['type' => 'string', 'minLength' => 40, 'maxLength' => 750],
            'positive_signals' => [
                'type' => 'array', 'minItems' => 0, 'maxItems' => 3,
                'items' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 220],
            ],
            'areas_to_review' => [
                'type' => 'array', 'minItems' => 0, 'maxItems' => 4,
                'items' => [
                    'type' => 'object', 'additionalProperties' => false,
                    'properties' => [
                        'area' => ['type' => 'string', 'enum' => ['Workout', 'Exercise performance', 'Nutrition', 'Hydration', 'Progress tracking', 'Consistency']],
                        'observation' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 240],
                        'suggested_action' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 240],
                    ],
                    'required' => ['area', 'observation', 'suggested_action'],
                ],
            ],
            'next_steps' => [
                'type' => 'array', 'minItems' => 2, 'maxItems' => 4,
                'items' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 220],
            ],
            'data_limitations' => [
                'type' => 'array', 'minItems' => 0, 'maxItems' => 4,
                'items' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 220],
            ],
        ],
        'required' => ['overall_summary', 'positive_signals', 'areas_to_review', 'next_steps', 'data_limitations'],
    ];

    $instructions = <<<'PROMPT'
You are FitWell's AI Insight Generator. Turn the supplied de-identified, structured fitness records into a clear, respectful, practical summary for the user.

GROUNDING AND DATA LIMITS:
- Every observation must be directly supported by the supplied data. Do not invent entries, targets, habits, goals, symptoms, or progress.
- A recorded entry proves only that the entry was recorded. It does not prove that unlogged activity did not happen.
- Missing logs mean unknown, not missed, failed, non-adherent, or inactive.
- Nutrition totals may describe partial logged meals, not full-day intake. Do not label the user's diet deficient or excessive from incomplete logs.
- Water entries are recorded amounts, not necessarily all fluid consumed and not a prescribed daily target. Do not label hydration inadequate from incomplete logs.
- Do not announce a plateau or make a future prediction. Dedicated FitWell modules handle those only when their separate evidence requirements are met.
- Avoid calculating calorie prescriptions, weight-loss rates, body-fat judgments, or medical conclusions.

OUTPUT:
- Write in plain, encouraging language that a general user can understand.
- The overall summary should briefly explain what the current records do and do not show.
- Positive signals may only mention documented actions or usable records; do not manufacture praise.
- Areas to review should identify a grounded observation and one simple, optional action. Prefer practical logging improvements when data are sparse.
- Next steps should be specific, achievable, and non-judgmental.
- Mention data limitations transparently and distinguish evidence from uncertainty.
- Do not recommend supplements, medication, extreme dieting, dehydration, or exercising through pain.
- Do not claim to replace a coach or healthcare professional. Do not provide diagnosis or treatment.
Return only the JSON object required by the schema.
PROMPT;

    $decoded = fitwell_ai_generate_json(
        $instructions,
        "Create a FitWell insight summary from this limited, de-identified structured record set. The signed-in user explicitly consented to this external AI analysis.\n\n" . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        $schema,
        'fitwell_ai_insight_summary_v1',
        1800
    );

    $summary = [
        'overall_summary' => trim((string)($decoded['overall_summary'] ?? '')),
        'positive_signals' => is_array($decoded['positive_signals'] ?? null) ? array_slice($decoded['positive_signals'], 0, 3) : [],
        'areas_to_review' => is_array($decoded['areas_to_review'] ?? null) ? array_slice($decoded['areas_to_review'], 0, 4) : [],
        'next_steps' => is_array($decoded['next_steps'] ?? null) ? array_slice($decoded['next_steps'], 0, 4) : [],
        'data_limitations' => is_array($decoded['data_limitations'] ?? null) ? array_slice($decoded['data_limitations'], 0, 4) : [],
    ];
    if (mb_strlen($summary['overall_summary']) < 40 || count($summary['next_steps']) < 2) {
        throw new FitWellAiException('The AI returned an incomplete insight summary. Please try again.', 502);
    }

    $content = [];
    $content[] = 'Overall summary';
    $content[] = $summary['overall_summary'];
    if ($summary['positive_signals']) {
        $content[] = '';
        $content[] = 'Positive signals';
        foreach ($summary['positive_signals'] as $item) $content[] = '• ' . trim((string)$item);
    }
    if ($summary['areas_to_review']) {
        $content[] = '';
        $content[] = 'Areas to review';
        foreach ($summary['areas_to_review'] as $item) {
            if (!is_array($item)) continue;
            $content[] = trim((string)($item['area'] ?? 'Area')) . ': ' . trim((string)($item['observation'] ?? ''));
            $content[] = 'Suggested action: ' . trim((string)($item['suggested_action'] ?? ''));
        }
    }
    $content[] = '';
    $content[] = 'Suggested next steps';
    foreach ($summary['next_steps'] as $item) $content[] = '• ' . trim((string)$item);
    if ($summary['data_limitations']) {
        $content[] = '';
        $content[] = 'Data limitations';
        foreach ($summary['data_limitations'] as $item) $content[] = '• ' . trim((string)$item);
    }
    $content[] = '';
    $content[] = 'This AI-generated summary is informational, may be incomplete, and is not medical advice.';
    $contentText = trim(implode("\n", $content));
    if (mb_strlen($contentText) > 6000) {
        throw new FitWellAiException('The generated insight summary was longer than expected. Please try again.', 502);
    }

    $title = 'Personalized AI Wellness Insight Summary';
    $pdo->beginTransaction();
    $insert = $pdo->prepare(
        "INSERT INTO ai_insights (user_id, insight_type, title, content, review_status)
         VALUES (:uid, 'progress_analysis', :title, :content, 'not_required')"
    );
    $insert->execute([':uid' => $uid, ':title' => $title, ':content' => $contentText]);
    $insightId = (int)$pdo->lastInsertId();
    $pdo->commit();

    $attempts[] = $now;
    $_SESSION['fitwell_ai_generation_times'] = $attempts;

    fitwell_json([
        'ok' => true,
        'message' => 'Your personalized AI insight summary has been generated and saved to AI insights.',
        'insight' => [
            'id' => $insightId,
            'insight_type' => 'progress_analysis',
            'title' => $title,
            'content' => $contentText,
            'created_at' => date('Y-m-d H:i:s'),
        ],
        'summary' => $summary,
    ]);
} catch (FitWellAiException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    fitwell_json(['ok' => false, 'message' => $e->getMessage()], $e->httpStatus());
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    fitwell_safe_db_error($e);
}
