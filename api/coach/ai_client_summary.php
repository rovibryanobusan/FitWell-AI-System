<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../_ai_core.php';

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$coach = fitwell_require_coach();
$coachId = (int)$coach['id'];

function fitwell_coach_table_exists(PDO $pdo, string $table): bool
{
    $allowed = ['daily_checkins', 'exercise_performance_logs'];
    if (!in_array($table, $allowed, true)) return false;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table_name');
    $stmt->execute([':table_name' => $table]);
    return (int)$stmt->fetchColumn() > 0;
}

function fitwell_coach_days_since(?string $date): ?int
{
    if (!$date) return null;
    try {
        $d = new DateTimeImmutable($date);
        $today = new DateTimeImmutable('today');
        return max(0, (int)$d->diff($today)->format('%r%a'));
    } catch (Throwable $e) {
        return null;
    }
}

function fitwell_coach_goal_category(?string $goal): string
{
    $value = strtolower(trim((string)$goal));
    if ($value === '') return 'not_specified';
    if (str_contains($value, 'strength')) return 'strength';
    if (str_contains($value, 'weight')) return 'weight_management';
    if (str_contains($value, 'endurance')) return 'endurance';
    if (str_contains($value, 'muscle')) return 'muscle_development';
    if (str_contains($value, 'fitness')) return 'general_fitness';
    return 'other_fitness_goal';
}

function fitwell_coach_decode_json(?string $json): array
{
    if (!$json) return [];
    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : [];
}

function fitwell_coach_text_limit(string $value, int $limit): string
{
    return function_exists('mb_substr') ? mb_substr($value, 0, $limit) : substr($value, 0, $limit);
}

if ($method === 'GET') {
    try {
        $pdo = fitwell_pdo();
        $clientId = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT);
        $sql = "SELECT s.id, s.client_id, u.full_name AS client_name, s.summary_json, s.alerts_json,
                       s.metrics_json, s.client_authorization_confirmed_at, s.created_at
                FROM coach_ai_client_summaries s
                INNER JOIN users u ON u.id = s.client_id
                INNER JOIN coach_client_assignments cca
                  ON cca.coach_id = s.coach_id AND cca.client_id = s.client_id AND cca.status = 'active'
                WHERE s.coach_id = :coach_id AND u.role = 'fitness_user' AND u.account_status = 'active'";
        $params = [':coach_id' => $coachId];
        if ($clientId && $clientId > 0) {
            $sql .= ' AND s.client_id = :client_id';
            $params[':client_id'] = $clientId;
        }
        $sql .= ' ORDER BY s.created_at DESC, s.id DESC LIMIT 30';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        $reports = [];
        foreach ($rows as $row) {
            $reports[] = [
                'id' => (int)$row['id'],
                'client_id' => (int)$row['client_id'],
                'client_name' => (string)$row['client_name'],
                'summary' => fitwell_coach_decode_json((string)$row['summary_json']),
                'alerts' => fitwell_coach_decode_json((string)$row['alerts_json']),
                'metrics' => fitwell_coach_decode_json((string)$row['metrics_json']),
                'created_at' => (string)$row['created_at'],
                'authorization_confirmed_at' => (string)$row['client_authorization_confirmed_at'],
            ];
        }
        fitwell_json(['ok' => true, 'reports' => $reports]);
    } catch (Throwable $e) {
        fitwell_safe_db_error($e);
    }
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    fitwell_json(['ok' => false, 'message' => 'Use GET to view report history or POST to generate a client summary.'], 405);
}

fitwell_require_coach_csrf();
if ((string)($_POST['consent'] ?? '') !== '1') {
    fitwell_json(['ok' => false, 'message' => 'Confirm that the client has been informed and authorized this de-identified AI review.'], 422);
}
$clientId = filter_var($_POST['client_id'] ?? null, FILTER_VALIDATE_INT);
if (!$clientId || $clientId < 1) {
    fitwell_json(['ok' => false, 'message' => 'Choose a valid active client.'], 422);
}

$now = time();
$attempts = $_SESSION['fitwell_coach_ai_summary_attempts'] ?? [];
$attempts = is_array($attempts)
    ? array_values(array_filter($attempts, static fn($t) => is_int($t) && $t > ($now - 3600)))
    : [];
if (count($attempts) >= 4) {
    fitwell_json(['ok' => false, 'message' => 'You have reached the coach AI-summary limit (4 attempts per hour). Try again later.'], 429);
}
$attempts[] = $now;
$_SESSION['fitwell_coach_ai_summary_attempts'] = $attempts;

try {
    $pdo = fitwell_pdo();

    $assignment = $pdo->prepare(
        "SELECT u.id, fp.fitness_goal, fp.activity_level, fp.preferred_workout_days, fp.preferred_session_minutes
         FROM coach_client_assignments cca
         INNER JOIN users u ON u.id = cca.client_id
         LEFT JOIN fitness_profiles fp ON fp.user_id = u.id
         WHERE cca.coach_id = :coach_id AND cca.client_id = :client_id
           AND cca.status = 'active' AND u.role = 'fitness_user' AND u.account_status = 'active'
         LIMIT 1"
    );
    $assignment->execute([':coach_id' => $coachId, ':client_id' => $clientId]);
    $profile = $assignment->fetch();
    if (!$profile) {
        fitwell_json(['ok' => false, 'message' => 'This client is not actively assigned to your coach account.'], 403);
    }

    $workoutStmt = $pdo->prepare(
        'SELECT COUNT(*) AS entries, COUNT(DISTINCT workout_date) AS workout_days,
                COALESCE(SUM(duration_minutes), 0) AS recorded_minutes,
                MAX(workout_date) AS latest_date
         FROM workout_logs
         WHERE user_id = :client_id
           AND workout_date >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
           AND workout_date <= CURDATE()'
    );
    $workoutStmt->execute([':client_id' => $clientId]);
    $workout = $workoutStmt->fetch() ?: [];

    $progressStmt = $pdo->prepare(
        'SELECT COUNT(*) AS records, COUNT(weight_kg) AS weight_records,
                MAX(recorded_on) AS latest_date, MIN(recorded_on) AS earliest_date
         FROM progress_records
         WHERE user_id = :client_id AND recorded_on >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)
           AND recorded_on <= CURDATE()'
    );
    $progressStmt->execute([':client_id' => $clientId]);
    $progress = $progressStmt->fetch() ?: [];

    $latestWeightStmt = $pdo->prepare('SELECT weight_kg FROM progress_records WHERE user_id = :client_id AND weight_kg IS NOT NULL AND recorded_on >= DATE_SUB(CURDATE(), INTERVAL 120 DAY) AND recorded_on <= CURDATE() ORDER BY recorded_on DESC, id DESC LIMIT 1');
    $latestWeightStmt->execute([':client_id' => $clientId]);
    $latestWeight = $latestWeightStmt->fetchColumn();
    $earliestWeightStmt = $pdo->prepare('SELECT weight_kg FROM progress_records WHERE user_id = :client_id AND weight_kg IS NOT NULL AND recorded_on >= DATE_SUB(CURDATE(), INTERVAL 120 DAY) AND recorded_on <= CURDATE() ORDER BY recorded_on ASC, id ASC LIMIT 1');
    $earliestWeightStmt->execute([':client_id' => $clientId]);
    $earliestWeight = $earliestWeightStmt->fetchColumn();

    $exercise = ['available' => false, 'entries' => 0, 'distinct_dates' => 0, 'completed' => 0, 'partial' => 0, 'skipped' => 0, 'distinct_exercises' => 0];
    if (fitwell_coach_table_exists($pdo, 'exercise_performance_logs')) {
        $exerciseStmt = $pdo->prepare(
            "SELECT COUNT(*) AS entries, COUNT(DISTINCT log_date) AS distinct_dates,
                    COUNT(DISTINCT catalog_id) AS distinct_exercises,
                    COALESCE(SUM(completion_status = 'completed'), 0) AS completed,
                    COALESCE(SUM(completion_status = 'partial'), 0) AS partial_count,
                    COALESCE(SUM(completion_status = 'skipped'), 0) AS skipped
             FROM exercise_performance_logs
             WHERE user_id = :client_id AND log_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
               AND log_date <= CURDATE()"
        );
        $exerciseStmt->execute([':client_id' => $clientId]);
        $row = $exerciseStmt->fetch() ?: [];
        $exercise = [
            'available' => true,
            'entries' => (int)($row['entries'] ?? 0),
            'distinct_dates' => (int)($row['distinct_dates'] ?? 0),
            'completed' => (int)($row['completed'] ?? 0),
            'partial' => (int)($row['partial_count'] ?? 0),
            'skipped' => (int)($row['skipped'] ?? 0),
            'distinct_exercises' => (int)($row['distinct_exercises'] ?? 0),
        ];
    }

    $nutritionStmt = $pdo->prepare(
        'SELECT COUNT(*) AS entries, COUNT(DISTINCT DATE(logged_at)) AS logged_days,
                MAX(DATE(logged_at)) AS latest_date
         FROM nutrition_logs
         WHERE user_id = :client_id AND logged_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)'
    );
    $nutritionStmt->execute([':client_id' => $clientId]);
    $nutrition = $nutritionStmt->fetch() ?: [];

    $waterStmt = $pdo->prepare(
        'SELECT COUNT(*) AS entries, COUNT(DISTINCT DATE(consumed_at)) AS logged_days,
                MAX(DATE(consumed_at)) AS latest_date
         FROM water_logs
         WHERE user_id = :client_id AND consumed_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)'
    );
    $waterStmt->execute([':client_id' => $clientId]);
    $water = $waterStmt->fetch() ?: [];

    $checkins = ['available' => false, 'days' => 0, 'workout_completed' => 0, 'workout_partial' => 0, 'workout_missed' => 0, 'nutrition_tracked' => 0, 'hydration_tracked' => 0];
    if (fitwell_coach_table_exists($pdo, 'daily_checkins')) {
        $checkinStmt = $pdo->prepare(
            "SELECT COUNT(*) AS days,
                    COALESCE(SUM(workout_status = 'completed'), 0) AS workout_completed,
                    COALESCE(SUM(workout_status = 'partial'), 0) AS workout_partial,
                    COALESCE(SUM(workout_status = 'missed'), 0) AS workout_missed,
                    COALESCE(SUM(nutrition_status IN ('on_track','partly')), 0) AS nutrition_tracked,
                    COALESCE(SUM(hydration_status IN ('on_track','partly')), 0) AS hydration_tracked
             FROM daily_checkins
             WHERE user_id = :client_id AND checkin_date >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
               AND checkin_date <= CURDATE()"
        );
        $checkinStmt->execute([':client_id' => $clientId]);
        $row = $checkinStmt->fetch() ?: [];
        $checkins = [
            'available' => true,
            'days' => (int)($row['days'] ?? 0),
            'workout_completed' => (int)($row['workout_completed'] ?? 0),
            'workout_partial' => (int)($row['workout_partial'] ?? 0),
            'workout_missed' => (int)($row['workout_missed'] ?? 0),
            'nutrition_tracked' => (int)($row['nutrition_tracked'] ?? 0),
            'hydration_tracked' => (int)($row['hydration_tracked'] ?? 0),
        ];
    }

    $metrics = [
        'profile' => [
            'fitness_goal_category' => fitwell_coach_goal_category($profile['fitness_goal'] ?? null),
            'activity_level' => (string)($profile['activity_level'] ?? 'not_specified'),
            'preferred_workout_days_per_week' => $profile['preferred_workout_days'] !== null ? (int)$profile['preferred_workout_days'] : null,
            'preferred_session_minutes' => $profile['preferred_session_minutes'] !== null ? (int)$profile['preferred_session_minutes'] : null,
        ],
        'workouts_last_30_days' => [
            'entries' => (int)($workout['entries'] ?? 0),
            'workout_days' => (int)($workout['workout_days'] ?? 0),
            'recorded_minutes' => (int)($workout['recorded_minutes'] ?? 0),
            'days_since_latest_log' => fitwell_coach_days_since($workout['latest_date'] ?? null),
        ],
        'progress_last_120_days' => [
            'records' => (int)($progress['records'] ?? 0),
            'weight_records' => (int)($progress['weight_records'] ?? 0),
            'days_since_latest_record' => fitwell_coach_days_since($progress['latest_date'] ?? null),
            'latest_weight_kg' => $latestWeight !== false && $latestWeight !== null ? round((float)$latestWeight, 1) : null,
            'earliest_weight_kg' => $earliestWeight !== false && $earliestWeight !== null ? round((float)$earliestWeight, 1) : null,
            'weight_change_kg' => ($latestWeight !== false && $latestWeight !== null && $earliestWeight !== false && $earliestWeight !== null)
                ? round((float)$latestWeight - (float)$earliestWeight, 1) : null,
        ],
        'exercise_performance_last_60_days' => $exercise,
        'nutrition_last_14_days' => [
            'entries' => (int)($nutrition['entries'] ?? 0),
            'logged_days' => (int)($nutrition['logged_days'] ?? 0),
            'days_since_latest_log' => fitwell_coach_days_since($nutrition['latest_date'] ?? null),
        ],
        'hydration_last_14_days' => [
            'entries' => (int)($water['entries'] ?? 0),
            'logged_days' => (int)($water['logged_days'] ?? 0),
            'days_since_latest_log' => fitwell_coach_days_since($water['latest_date'] ?? null),
        ],
        'daily_checkins_last_30_days' => $checkins,
    ];

    $hasRecordedData =
        $metrics['workouts_last_30_days']['entries'] > 0 ||
        $metrics['progress_last_120_days']['records'] > 0 ||
        $metrics['exercise_performance_last_60_days']['entries'] > 0 ||
        $metrics['nutrition_last_14_days']['entries'] > 0 ||
        $metrics['hydration_last_14_days']['entries'] > 0 ||
        $metrics['daily_checkins_last_30_days']['days'] > 0;
    if (!$hasRecordedData) {
        fitwell_json(['ok' => false, 'message' => 'This client does not yet have recorded fitness activity to summarize. No external AI request was sent.'], 422);
    }

    $alerts = [];
    $addAlert = static function (string $priority, string $category, string $title, string $message) use (&$alerts): void {
        $alerts[] = ['priority' => $priority, 'category' => $category, 'title' => $title, 'message' => $message];
    };

    if ($metrics['workouts_last_30_days']['entries'] === 0) {
        $addAlert('review', 'workout_records', 'No recent workout logs', 'No workout logs appear in the last 30 days. Missing records do not establish whether the client exercised outside FitWell.');
    } elseif ($metrics['workouts_last_30_days']['workout_days'] < 3) {
        $addAlert('info', 'workout_records', 'Limited workout history', 'Fewer than three workout dates are recorded in the last 30 days, so consistency trends are not yet clear.');
    }
    if ($metrics['exercise_performance_last_60_days']['entries'] === 0) {
        $addAlert('info', 'exercise_performance', 'Exercise performance not recorded', 'There are no exercise-level performance entries in the last 60 days, so exercise progression cannot be compared.');
    }
    if ($metrics['progress_last_120_days']['records'] === 0) {
        $addAlert('info', 'progress_measurements', 'No recent progress measurements', 'There are no progress measurements in the last 120 days. A measurement trend cannot be assessed.');
    } elseif (($metrics['progress_last_120_days']['days_since_latest_record'] ?? 999) > 30) {
        $addAlert('info', 'progress_measurements', 'Progress measurements may be outdated', 'The latest progress measurement is more than 30 days old. Consider asking whether the client wants to update it.');
    }
    if ($metrics['nutrition_last_14_days']['logged_days'] < 3) {
        $addAlert('info', 'nutrition_records', 'Limited nutrition records', 'Fewer than three days contain nutrition logs in the last 14 days. This is a records-coverage observation, not a judgement about eating habits.');
    }
    if ($metrics['hydration_last_14_days']['logged_days'] < 3) {
        $addAlert('info', 'hydration_records', 'Limited hydration records', 'Fewer than three days contain water logs in the last 14 days. Missing logs do not establish hydration status.');
    }
    if ($metrics['daily_checkins_last_30_days']['days'] === 0) {
        $addAlert('info', 'daily_checkins', 'No daily check-ins recorded', 'No daily check-ins appear in the last 30 days, so self-reported workout, nutrition, and hydration statuses are unavailable.');
    }

    $schema = [
        'type' => 'object',
        'properties' => [
            'overall_summary' => ['type' => 'string'],
            'positive_signals' => ['type' => 'array', 'items' => ['type' => 'string']],
            'areas_to_review' => ['type' => 'array', 'items' => ['type' => 'string']],
            'coach_actions' => ['type' => 'array', 'items' => ['type' => 'string']],
            'client_conversation_prompts' => ['type' => 'array', 'items' => ['type' => 'string']],
            'data_limitations' => ['type' => 'array', 'items' => ['type' => 'string']],
        ],
        'required' => ['overall_summary', 'positive_signals', 'areas_to_review', 'coach_actions', 'client_conversation_prompts', 'data_limitations'],
        'additionalProperties' => false,
    ];

    $instructions = "You are FitWell's coach-support assistant. Summarize the supplied aggregated, de-identified fitness records for a verified coach. Use respectful, neutral language. Do not diagnose, assess medical risk, prescribe treatment, or make claims that missing logs mean the client did not exercise, eat, or drink water. Never invent facts or numbers. Clearly distinguish recorded evidence from missing information. Suggest that the coach discusses context with the client. Do not make or publish changes to training, nutrition, or hydration plans. Keep each list concise and practical. Return only the required JSON object.";
    $input = [
        'purpose' => 'Coach review of an actively assigned client. The coach confirmed that the client was informed and authorized this limited de-identified AI review.',
        'reporting_windows' => ['workouts' => 'last 30 days', 'exercise performance' => 'last 60 days', 'progress measurements' => 'last 120 days', 'nutrition and hydration' => 'last 14 days', 'daily check-ins' => 'last 30 days'],
        'aggregated_client_metrics' => $metrics,
        'locally_generated_coach_alerts' => $alerts,
    ];

    $ai = fitwell_ai_generate_json(
        $instructions,
        json_encode($input, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        $schema,
        'fitwell_coach_client_summary',
        1800
    );

    $requiredKeys = ['overall_summary', 'positive_signals', 'areas_to_review', 'coach_actions', 'client_conversation_prompts', 'data_limitations'];
    foreach ($requiredKeys as $key) {
        if (!array_key_exists($key, $ai)) {
            throw new FitWellAiException('The AI returned an incomplete coach summary. Please try again.', 502);
        }
    }
    foreach ($requiredKeys as $key) {
        if ($key === 'overall_summary') {
            $ai[$key] = fitwell_coach_text_limit(trim((string)$ai[$key]), 1000);
        } else {
            $ai[$key] = array_slice(array_map(static fn($v) => fitwell_coach_text_limit(trim((string)$v), 300), is_array($ai[$key]) ? $ai[$key] : []), 0, 5);
        }
    }
    if ($ai['overall_summary'] === '') {
        throw new FitWellAiException('The AI returned an empty coach summary. Please try again.', 502);
    }

    $summaryJson = json_encode($ai, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $alertsJson = json_encode($alerts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $metricsJson = json_encode($metrics, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $insert = $pdo->prepare(
        'INSERT INTO coach_ai_client_summaries (coach_id, client_id, summary_json, alerts_json, metrics_json)
         VALUES (:coach_id, :client_id, :summary_json, :alerts_json, :metrics_json)'
    );
    $insert->execute([
        ':coach_id' => $coachId,
        ':client_id' => $clientId,
        ':summary_json' => $summaryJson,
        ':alerts_json' => $alertsJson,
        ':metrics_json' => $metricsJson,
    ]);

    $nameStmt = $pdo->prepare('SELECT full_name FROM users WHERE id = :client_id LIMIT 1');
    $nameStmt->execute([':client_id' => $clientId]);
    $clientName = (string)($nameStmt->fetchColumn() ?: 'Client');
    fitwell_json([
        'ok' => true,
        'message' => 'AI client summary generated and saved for coach review.',
        'report' => [
            'id' => (int)$pdo->lastInsertId(),
            'client_id' => (int)$clientId,
            'client_name' => $clientName,
            'summary' => $ai,
            'alerts' => $alerts,
            'metrics' => $metrics,
            'created_at' => date('Y-m-d H:i:s'),
            'authorization_confirmed_at' => date('Y-m-d H:i:s'),
        ],
    ]);
} catch (FitWellAiException $e) {
    fitwell_json(['ok' => false, 'message' => $e->getMessage()], $e->httpStatus());
} catch (Throwable $e) {
    fitwell_safe_db_error($e);
}
