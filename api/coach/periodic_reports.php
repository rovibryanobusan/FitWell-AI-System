<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../_ai_core.php';

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$coach = fitwell_require_coach();
$coachId = (int)$coach['id'];

function fitwell_periodic_json_decode(?string $json): array
{
    if (!$json) return [];
    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : [];
}

function fitwell_periodic_table_exists(PDO $pdo, string $table): bool
{
    $allowed = ['exercise_performance_logs', 'daily_checkins'];
    if (!in_array($table, $allowed, true)) return false;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table_name');
    $stmt->execute([':table_name' => $table]);
    return (int)$stmt->fetchColumn() > 0;
}

function fitwell_periodic_metrics(PDO $pdo, int $clientId, string $start, string $end): array
{
    $workoutStmt = $pdo->prepare(
        'SELECT COUNT(*) AS entries, COUNT(DISTINCT workout_date) AS workout_days,
                COALESCE(SUM(duration_minutes), 0) AS recorded_minutes
         FROM workout_logs
         WHERE user_id = :client_id AND workout_date BETWEEN :start_date AND :end_date'
    );
    $workoutStmt->execute([':client_id' => $clientId, ':start_date' => $start, ':end_date' => $end]);
    $workout = $workoutStmt->fetch() ?: [];

    $progressStmt = $pdo->prepare(
        'SELECT COUNT(*) AS records, COUNT(weight_kg) AS weight_records,
                MIN(recorded_on) AS first_record_date, MAX(recorded_on) AS latest_record_date
         FROM progress_records
         WHERE user_id = :client_id AND recorded_on BETWEEN :start_date AND :end_date'
    );
    $progressStmt->execute([':client_id' => $clientId, ':start_date' => $start, ':end_date' => $end]);
    $progress = $progressStmt->fetch() ?: [];

    $firstWeightStmt = $pdo->prepare(
        'SELECT weight_kg FROM progress_records
         WHERE user_id = :client_id AND recorded_on BETWEEN :start_date AND :end_date AND weight_kg IS NOT NULL
         ORDER BY recorded_on ASC, id ASC LIMIT 1'
    );
    $firstWeightStmt->execute([':client_id' => $clientId, ':start_date' => $start, ':end_date' => $end]);
    $firstWeight = $firstWeightStmt->fetchColumn();

    $lastWeightStmt = $pdo->prepare(
        'SELECT weight_kg FROM progress_records
         WHERE user_id = :client_id AND recorded_on BETWEEN :start_date AND :end_date AND weight_kg IS NOT NULL
         ORDER BY recorded_on DESC, id DESC LIMIT 1'
    );
    $lastWeightStmt->execute([':client_id' => $clientId, ':start_date' => $start, ':end_date' => $end]);
    $lastWeight = $lastWeightStmt->fetchColumn();

    $exercise = [
        'available' => false, 'entries' => 0, 'logged_days' => 0,
        'completed' => 0, 'partial' => 0, 'skipped' => 0,
    ];
    if (fitwell_periodic_table_exists($pdo, 'exercise_performance_logs')) {
        $exerciseStmt = $pdo->prepare(
            "SELECT COUNT(*) AS entries, COUNT(DISTINCT log_date) AS logged_days,
                    COALESCE(SUM(completion_status = 'completed'), 0) AS completed,
                    COALESCE(SUM(completion_status = 'partial'), 0) AS partial_count,
                    COALESCE(SUM(completion_status = 'skipped'), 0) AS skipped
             FROM exercise_performance_logs
             WHERE user_id = :client_id AND log_date BETWEEN :start_date AND :end_date"
        );
        $exerciseStmt->execute([':client_id' => $clientId, ':start_date' => $start, ':end_date' => $end]);
        $row = $exerciseStmt->fetch() ?: [];
        $exercise = [
            'available' => true,
            'entries' => (int)($row['entries'] ?? 0),
            'logged_days' => (int)($row['logged_days'] ?? 0),
            'completed' => (int)($row['completed'] ?? 0),
            'partial' => (int)($row['partial_count'] ?? 0),
            'skipped' => (int)($row['skipped'] ?? 0),
        ];
    }

    $nutritionStmt = $pdo->prepare(
        'SELECT COUNT(*) AS entries, COUNT(DISTINCT DATE(logged_at)) AS logged_days
         FROM nutrition_logs WHERE user_id = :client_id AND DATE(logged_at) BETWEEN :start_date AND :end_date'
    );
    $nutritionStmt->execute([':client_id' => $clientId, ':start_date' => $start, ':end_date' => $end]);
    $nutrition = $nutritionStmt->fetch() ?: [];

    $waterStmt = $pdo->prepare(
        'SELECT COUNT(*) AS entries, COUNT(DISTINCT DATE(consumed_at)) AS logged_days,
                COALESCE(SUM(amount_ml), 0) AS total_ml
         FROM water_logs WHERE user_id = :client_id AND DATE(consumed_at) BETWEEN :start_date AND :end_date'
    );
    $waterStmt->execute([':client_id' => $clientId, ':start_date' => $start, ':end_date' => $end]);
    $water = $waterStmt->fetch() ?: [];

    $checkins = [
        'available' => false, 'days' => 0, 'workout_completed' => 0,
        'workout_partial' => 0, 'workout_missed' => 0,
    ];
    if (fitwell_periodic_table_exists($pdo, 'daily_checkins')) {
        $checkinStmt = $pdo->prepare(
            "SELECT COUNT(*) AS days,
                    COALESCE(SUM(workout_status = 'completed'), 0) AS workout_completed,
                    COALESCE(SUM(workout_status = 'partial'), 0) AS workout_partial,
                    COALESCE(SUM(workout_status = 'missed'), 0) AS workout_missed
             FROM daily_checkins WHERE user_id = :client_id AND checkin_date BETWEEN :start_date AND :end_date"
        );
        $checkinStmt->execute([':client_id' => $clientId, ':start_date' => $start, ':end_date' => $end]);
        $row = $checkinStmt->fetch() ?: [];
        $checkins = [
            'available' => true,
            'days' => (int)($row['days'] ?? 0),
            'workout_completed' => (int)($row['workout_completed'] ?? 0),
            'workout_partial' => (int)($row['workout_partial'] ?? 0),
            'workout_missed' => (int)($row['workout_missed'] ?? 0),
        ];
    }

    $firstWeightValue = ($firstWeight !== false && $firstWeight !== null) ? round((float)$firstWeight, 1) : null;
    $lastWeightValue = ($lastWeight !== false && $lastWeight !== null) ? round((float)$lastWeight, 1) : null;

    return [
        'workouts' => [
            'entries' => (int)($workout['entries'] ?? 0),
            'workout_days' => (int)($workout['workout_days'] ?? 0),
            'recorded_minutes' => (int)($workout['recorded_minutes'] ?? 0),
        ],
        'exercise_performance' => $exercise,
        'progress' => [
            'records' => (int)($progress['records'] ?? 0),
            'weight_records' => (int)($progress['weight_records'] ?? 0),
            'first_record_date' => $progress['first_record_date'] ?? null,
            'latest_record_date' => $progress['latest_record_date'] ?? null,
            'first_weight_kg' => $firstWeightValue,
            'latest_weight_kg' => $lastWeightValue,
            'weight_change_kg' => ($firstWeightValue !== null && $lastWeightValue !== null)
                ? round($lastWeightValue - $firstWeightValue, 1) : null,
        ],
        'nutrition' => [
            'entries' => (int)($nutrition['entries'] ?? 0),
            'logged_days' => (int)($nutrition['logged_days'] ?? 0),
        ],
        'hydration' => [
            'entries' => (int)($water['entries'] ?? 0),
            'logged_days' => (int)($water['logged_days'] ?? 0),
            'total_ml' => (int)($water['total_ml'] ?? 0),
        ],
        'daily_checkins' => $checkins,
    ];
}

function fitwell_periodic_report_alerts(array $current, int $periodDays): array
{
    $alerts = [];
    $add = static function (string $priority, string $title, string $message) use (&$alerts): void {
        $alerts[] = ['priority' => $priority, 'title' => $title, 'message' => $message];
    };

    if (($current['workouts']['entries'] ?? 0) === 0) {
        $add('review', 'No workout logs in this period', 'No workout records appear in the selected reporting window. Missing FitWell records do not establish whether the client exercised elsewhere.');
    } elseif (($current['workouts']['workout_days'] ?? 0) < ($periodDays === 7 ? 2 : 4)) {
        $add('info', 'Limited workout coverage', 'There are relatively few recorded workout dates for this reporting window, so a routine or consistency trend is not yet clear.');
    }
    if (($current['exercise_performance']['entries'] ?? 0) === 0) {
        $add('info', 'Exercise performance not recorded', 'There are no exercise-level performance entries in this reporting window, so exercise-by-exercise progression cannot be compared.');
    }
    if (($current['progress']['records'] ?? 0) < 2) {
        $add('info', 'Limited progress measurements', 'Fewer than two progress records are available in this reporting window, so a within-period measurement trend cannot be assessed.');
    }
    $nutritionThreshold = $periodDays === 7 ? 2 : 5;
    if (($current['nutrition']['logged_days'] ?? 0) < $nutritionThreshold) {
        $add('info', 'Limited nutrition records', 'Nutrition records cover only a small portion of this reporting window. This describes record coverage, not the client’s eating habits.');
    }
    if (($current['hydration']['logged_days'] ?? 0) < $nutritionThreshold) {
        $add('info', 'Limited hydration records', 'Water logs cover only a small portion of this reporting window. Missing logs do not establish hydration status.');
    }
    if (($current['daily_checkins']['days'] ?? 0) === 0) {
        $add('info', 'No daily check-ins recorded', 'No self-reported daily check-ins appear in this reporting window, so those status details are unavailable.');
    }
    return $alerts;
}

function fitwell_periodic_has_data(array $metrics): bool
{
    return ($metrics['workouts']['entries'] ?? 0) > 0
        || ($metrics['exercise_performance']['entries'] ?? 0) > 0
        || ($metrics['progress']['records'] ?? 0) > 0
        || ($metrics['nutrition']['entries'] ?? 0) > 0
        || ($metrics['hydration']['entries'] ?? 0) > 0
        || ($metrics['daily_checkins']['days'] ?? 0) > 0;
}

function fitwell_periodic_decode_row(array $row): array
{
    return [
        'id' => (int)$row['id'],
        'client_id' => (int)$row['client_id'],
        'client_name' => (string)$row['client_name'],
        'period_type' => (string)$row['period_type'],
        'period_label' => (string)$row['period_label'],
        'period_start' => (string)$row['period_start'],
        'period_end' => (string)$row['period_end'],
        'summary' => fitwell_periodic_json_decode((string)$row['summary_json']),
        'alerts' => fitwell_periodic_json_decode((string)$row['alerts_json']),
        'metrics' => fitwell_periodic_json_decode((string)$row['metrics_json']),
        'created_at' => (string)$row['created_at'],
        'authorization_confirmed_at' => (string)$row['client_authorization_confirmed_at'],
    ];
}

if ($method === 'GET') {
    try {
        $pdo = fitwell_pdo();
        $clientId = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT);
        $periodType = (string)($_GET['period_type'] ?? '');
        $sql = "SELECT r.*, u.full_name AS client_name
                FROM coach_ai_periodic_reports r
                INNER JOIN users u ON u.id = r.client_id
                INNER JOIN coach_client_assignments cca
                  ON cca.coach_id = r.coach_id AND cca.client_id = r.client_id AND cca.status = 'active'
                WHERE r.coach_id = :coach_id AND u.role = 'fitness_user' AND u.account_status = 'active'";
        $params = [':coach_id' => $coachId];
        if ($clientId && $clientId > 0) {
            $sql .= ' AND r.client_id = :client_id';
            $params[':client_id'] = $clientId;
        }
        if (in_array($periodType, ['weekly', 'monthly'], true)) {
            $sql .= ' AND r.period_type = :period_type';
            $params[':period_type'] = $periodType;
        }
        $sql .= ' ORDER BY r.created_at DESC, r.id DESC LIMIT 40';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $reports = array_map('fitwell_periodic_decode_row', $stmt->fetchAll());
        fitwell_json(['ok' => true, 'reports' => $reports]);
    } catch (Throwable $e) {
        fitwell_safe_db_error($e);
    }
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    fitwell_json(['ok' => false, 'message' => 'Use GET to view report history or POST to generate a weekly or monthly coach report.'], 405);
}

fitwell_require_coach_csrf();
if ((string)($_POST['consent'] ?? '') !== '1') {
    fitwell_json(['ok' => false, 'message' => 'Confirm that the client has been informed and authorized this limited, de-identified AI report.'], 422);
}
$clientId = filter_var($_POST['client_id'] ?? null, FILTER_VALIDATE_INT);
$periodType = (string)($_POST['period_type'] ?? '');
if (!$clientId || $clientId < 1 || !in_array($periodType, ['weekly', 'monthly'], true)) {
    fitwell_json(['ok' => false, 'message' => 'Choose an active assigned client and a valid reporting period.'], 422);
}

$now = time();
$attempts = $_SESSION['fitwell_coach_periodic_report_attempts'] ?? [];
$attempts = is_array($attempts)
    ? array_values(array_filter($attempts, static fn($t) => is_int($t) && $t > ($now - 3600)))
    : [];
if (count($attempts) >= 4) {
    fitwell_json(['ok' => false, 'message' => 'You have reached the coach report limit (4 attempts per hour). Try again later.'], 429);
}
$attempts[] = $now;
$_SESSION['fitwell_coach_periodic_report_attempts'] = $attempts;

try {
    $pdo = fitwell_pdo();
    $assignment = $pdo->prepare(
        "SELECT u.id, fp.fitness_goal
         FROM coach_client_assignments cca
         INNER JOIN users u ON u.id = cca.client_id
         LEFT JOIN fitness_profiles fp ON fp.user_id = u.id
         WHERE cca.coach_id = :coach_id AND cca.client_id = :client_id
           AND cca.status = 'active' AND u.role = 'fitness_user' AND u.account_status = 'active'
         LIMIT 1"
    );
    $assignment->execute([':coach_id' => $coachId, ':client_id' => $clientId]);
    $client = $assignment->fetch();
    if (!$client) {
        fitwell_json(['ok' => false, 'message' => 'This client is not actively assigned to your coach account.'], 403);
    }

    $today = (string)$pdo->query('SELECT CURDATE()')->fetchColumn();
    $periodDays = $periodType === 'weekly' ? 7 : 30;
    $endDate = DateTimeImmutable::createFromFormat('!Y-m-d', $today);
    if (!$endDate) {
        throw new RuntimeException('Could not determine the database reporting date.');
    }
    $startDate = $endDate->modify('-' . ($periodDays - 1) . ' days');
    $previousEnd = $startDate->modify('-1 day');
    $previousStart = $previousEnd->modify('-' . ($periodDays - 1) . ' days');
    $start = $startDate->format('Y-m-d');
    $end = $endDate->format('Y-m-d');
    $prevStart = $previousStart->format('Y-m-d');
    $prevEnd = $previousEnd->format('Y-m-d');
    $periodLabel = $periodType === 'weekly' ? 'Rolling 7-day report' : 'Rolling 30-day report';

    $currentMetrics = fitwell_periodic_metrics($pdo, (int)$clientId, $start, $end);
    $previousMetrics = fitwell_periodic_metrics($pdo, (int)$clientId, $prevStart, $prevEnd);
    if (!fitwell_periodic_has_data($currentMetrics) && !fitwell_periodic_has_data($previousMetrics)) {
        fitwell_json(['ok' => false, 'message' => 'There are no recorded fitness entries in this period or the immediately preceding comparison period. No AI request was sent.'], 422);
    }

    $comparisons = [];
    $comparisonPairs = [
        'workout_days' => [$currentMetrics['workouts']['workout_days'], $previousMetrics['workouts']['workout_days']],
        'workout_minutes' => [$currentMetrics['workouts']['recorded_minutes'], $previousMetrics['workouts']['recorded_minutes']],
        'exercise_entries' => [$currentMetrics['exercise_performance']['entries'], $previousMetrics['exercise_performance']['entries']],
        'progress_records' => [$currentMetrics['progress']['records'], $previousMetrics['progress']['records']],
        'nutrition_days' => [$currentMetrics['nutrition']['logged_days'], $previousMetrics['nutrition']['logged_days']],
        'hydration_days' => [$currentMetrics['hydration']['logged_days'], $previousMetrics['hydration']['logged_days']],
        'checkin_days' => [$currentMetrics['daily_checkins']['days'], $previousMetrics['daily_checkins']['days']],
    ];
    foreach ($comparisonPairs as $key => [$currentValue, $previousValue]) {
        $comparisons[$key] = [
            'current' => (int)$currentValue,
            'previous' => (int)$previousValue,
            'change' => (int)$currentValue - (int)$previousValue,
        ];
    }

    $alerts = fitwell_periodic_report_alerts($currentMetrics, $periodDays);
    $metrics = [
        'period_days' => $periodDays,
        'current_period' => ['start' => $start, 'end' => $end, 'data' => $currentMetrics],
        'previous_period' => ['start' => $prevStart, 'end' => $prevEnd, 'data' => $previousMetrics],
        'comparisons' => $comparisons,
    ];

    $schema = [
        'type' => 'object',
        'properties' => [
            'overall_summary' => ['type' => 'string'],
            'highlights' => ['type' => 'array', 'items' => ['type' => 'string']],
            'areas_to_review' => ['type' => 'array', 'items' => ['type' => 'string']],
            'suggested_coach_actions' => ['type' => 'array', 'items' => ['type' => 'string']],
            'client_conversation_prompts' => ['type' => 'array', 'items' => ['type' => 'string']],
            'data_limitations' => ['type' => 'array', 'items' => ['type' => 'string']],
        ],
        'required' => ['overall_summary', 'highlights', 'areas_to_review', 'suggested_coach_actions', 'client_conversation_prompts', 'data_limitations'],
        'additionalProperties' => false,
    ];

    $instructions = "You are FitWell's coach-report assistant. Prepare a concise " . $periodLabel . " for a verified coach using only the supplied aggregated, de-identified metrics. Compare the current reporting window with the immediately preceding window of equal length. Never invent facts, numbers, trends, client circumstances, or reasons for missing records. Distinguish recorded activity from missing information; absence of FitWell logs does not prove the client did not exercise, eat, or drink water. Do not diagnose, assess medical risk, prescribe treatment, or automatically change any training, nutrition, or hydration plan. Keep the language neutral, respectful, and practical. Mention when evidence is insufficient. Suggest discussion with the client before changing a plan. Return only the required JSON object.";
    $input = [
        'report_type' => $periodType,
        'period_label' => $periodLabel,
        'current_window' => ['start' => $start, 'end' => $end],
        'comparison_window' => ['start' => $prevStart, 'end' => $prevEnd],
        'fitness_goal_category' => (function (string $goal): string {
            $v = strtolower(trim($goal));
            if (str_contains($v, 'strength')) return 'strength';
            if (str_contains($v, 'weight')) return 'weight_management';
            if (str_contains($v, 'endurance')) return 'endurance';
            if (str_contains($v, 'muscle')) return 'muscle_development';
            if (str_contains($v, 'fitness')) return 'general_fitness';
            return 'not_specified_or_other';
        })((string)($client['fitness_goal'] ?? '')),
        'aggregated_metrics' => $metrics,
        'locally_generated_record_alerts' => $alerts,
    ];

    $ai = fitwell_ai_generate_json(
        $instructions,
        json_encode($input, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        $schema,
        'fitwell_coach_periodic_report',
        2200
    );
    $required = ['overall_summary', 'highlights', 'areas_to_review', 'suggested_coach_actions', 'client_conversation_prompts', 'data_limitations'];
    foreach ($required as $key) {
        if (!array_key_exists($key, $ai)) {
            throw new FitWellAiException('The AI returned an incomplete periodic report. Please try again.', 502);
        }
    }
    foreach ($required as $key) {
        if ($key === 'overall_summary') {
            $ai[$key] = function_exists('mb_substr') ? mb_substr(trim((string)$ai[$key]), 0, 1200) : substr(trim((string)$ai[$key]), 0, 1200);
        } else {
            $items = is_array($ai[$key]) ? $ai[$key] : [];
            $ai[$key] = array_slice(array_map(static function ($value): string {
                $value = trim((string)$value);
                return function_exists('mb_substr') ? mb_substr($value, 0, 350) : substr($value, 0, 350);
            }, $items), 0, 6);
        }
    }
    if ($ai['overall_summary'] === '') {
        throw new FitWellAiException('The AI returned an empty periodic report. Please try again.', 502);
    }

    // Recheck assignment after the external request before persisting sensitive coach/client report data.
    $stillAssigned = $pdo->prepare("SELECT COUNT(*) FROM coach_client_assignments WHERE coach_id = :coach_id AND client_id = :client_id AND status = 'active'");
    $stillAssigned->execute([':coach_id' => $coachId, ':client_id' => $clientId]);
    if ((int)$stillAssigned->fetchColumn() !== 1) {
        fitwell_json(['ok' => false, 'message' => 'The client assignment is no longer active. The report was not saved.'], 403);
    }

    $insert = $pdo->prepare(
        'INSERT INTO coach_ai_periodic_reports
         (coach_id, client_id, period_type, period_label, period_start, period_end, summary_json, alerts_json, metrics_json, client_authorization_confirmed_at)
         VALUES (:coach_id, :client_id, :period_type, :period_label, :period_start, :period_end, :summary_json, :alerts_json, :metrics_json, NOW())'
    );
    $insert->execute([
        ':coach_id' => $coachId,
        ':client_id' => $clientId,
        ':period_type' => $periodType,
        ':period_label' => $periodLabel,
        ':period_start' => $start,
        ':period_end' => $end,
        ':summary_json' => json_encode($ai, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ':alerts_json' => json_encode($alerts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ':metrics_json' => json_encode($metrics, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
    ]);

    $nameStmt = $pdo->prepare('SELECT full_name FROM users WHERE id = :client_id LIMIT 1');
    $nameStmt->execute([':client_id' => $clientId]);
    $clientName = (string)($nameStmt->fetchColumn() ?: 'Client');
    fitwell_json([
        'ok' => true,
        'message' => ucfirst($periodType) . ' coach report generated and saved.',
        'report' => [
            'id' => (int)$pdo->lastInsertId(),
            'client_id' => (int)$clientId,
            'client_name' => $clientName,
            'period_type' => $periodType,
            'period_label' => $periodLabel,
            'period_start' => $start,
            'period_end' => $end,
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
