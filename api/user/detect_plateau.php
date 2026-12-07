<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../_ai_core.php';

$user = fitwell_require_user();
$uid = (int)$user['id'];
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

function fitwell_plateau_table_exists(PDO $pdo, string $table): bool
{
    if ($table !== 'exercise_performance_logs') return false;
    $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));
    return (bool)$stmt->fetchColumn();
}

function fitwell_plateau_days_between(string $first, string $last): int
{
    return (int)(new DateTimeImmutable($first))->diff(new DateTimeImmutable($last))->days;
}

function fitwell_plateau_linear_weekly_change(array $samples): ?float
{
    if (count($samples) < 2) return null;
    $origin = new DateTimeImmutable((string)$samples[0]['date']);
    $xs = [];
    $ys = [];
    foreach ($samples as $sample) {
        $date = new DateTimeImmutable((string)$sample['date']);
        $xs[] = (float)$origin->diff($date)->days;
        $ys[] = (float)$sample['value'];
    }
    $meanX = array_sum($xs) / count($xs);
    $meanY = array_sum($ys) / count($ys);
    $numerator = 0.0;
    $denominator = 0.0;
    foreach ($xs as $i => $x) {
        $numerator += ($x - $meanX) * ($ys[$i] - $meanY);
        $denominator += ($x - $meanX) ** 2;
    }
    if ($denominator <= 0) return null;
    return ($numerator / $denominator) * 7.0;
}

function fitwell_plateau_goal_type(?string $goal, ?float $targetWeight, ?float $latestWeight): string
{
    if ($targetWeight !== null && $latestWeight !== null) {
        if ($targetWeight < $latestWeight - 0.5) return 'weight_loss';
        if ($targetWeight > $latestWeight + 0.5) return 'weight_gain';
        return 'weight_maintenance';
    }
    $value = strtolower(trim((string)$goal));
    if (preg_match('/\b(lose|loss|fat loss|cutting|reduce weight|weight reduction)\b/', $value)) return 'weight_loss';
    if (preg_match('/\b(gain|bulking|bulk|weight gain|increase weight)\b/', $value)) return 'weight_gain';
    if (preg_match('/\b(maintain|maintenance|manage weight)\b/', $value)) return 'weight_maintenance';
    if (preg_match('/\b(strength|muscle|endurance|performance|power)\b/', $value)) return 'performance';
    return 'general';
}

function fitwell_plateau_build(PDO $pdo, int $uid): array
{
    $profileStmt = $pdo->prepare(
        'SELECT fitness_goal, target_weight_kg FROM fitness_profiles WHERE user_id = :uid LIMIT 1'
    );
    $profileStmt->execute([':uid' => $uid]);
    $profile = $profileStmt->fetch() ?: [];

    $weightStmt = $pdo->prepare(
        'SELECT recorded_on, weight_kg FROM progress_records
         WHERE user_id = :uid AND weight_kg IS NOT NULL
           AND recorded_on >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)
         ORDER BY recorded_on ASC, id ASC LIMIT 60'
    );
    $weightStmt->execute([':uid' => $uid]);
    $weightRows = $weightStmt->fetchAll();

    // Use only one (latest) reading per date, avoiding duplicate same-day entries overweighting the trend.
    $byDate = [];
    foreach ($weightRows as $row) {
        $byDate[(string)$row['recorded_on']] = (float)$row['weight_kg'];
    }
    $weightSamples = [];
    foreach ($byDate as $date => $value) $weightSamples[] = ['date' => $date, 'value' => $value];
    $latestWeight = $weightSamples ? (float)$weightSamples[count($weightSamples) - 1]['value'] : null;
    $goalType = fitwell_plateau_goal_type(
        isset($profile['fitness_goal']) ? (string)$profile['fitness_goal'] : null,
        isset($profile['target_weight_kg']) ? (float)$profile['target_weight_kg'] : null,
        $latestWeight
    );
    $weightSpan = count($weightSamples) >= 2
        ? fitwell_plateau_days_between($weightSamples[0]['date'], $weightSamples[count($weightSamples) - 1]['date'])
        : 0;
    $weightReady = count($weightSamples) >= 4 && $weightSpan >= 28 && in_array($goalType, ['weight_loss', 'weight_gain'], true);
    $weightSignal = null;
    if ($weightReady) {
        $weeklyChange = fitwell_plateau_linear_weekly_change($weightSamples);
        if ($weeklyChange !== null) {
            $towardGoal = $goalType === 'weight_loss' ? ($weeklyChange < -0.20) : ($weeklyChange > 0.20);
            $awayFromGoal = $goalType === 'weight_loss' ? ($weeklyChange > 0.20) : ($weeklyChange < -0.20);
            $weightSignal = [
                'type' => 'weight_trend',
                'status' => abs($weeklyChange) <= 0.20 ? 'possible_plateau' : ($awayFromGoal ? 'review_needed' : 'no_clear_plateau'),
                'goal_direction' => $goalType,
                'records' => count($weightSamples),
                'first_date' => $weightSamples[0]['date'],
                'last_date' => $weightSamples[count($weightSamples) - 1]['date'],
                'span_days' => $weightSpan,
                'weekly_change_kg' => round($weeklyChange, 3),
                'total_change_kg' => round($latestWeight - (float)$weightSamples[0]['value'], 2),
                'improving_toward_goal' => $towardGoal,
                'rule' => 'A cautious weight plateau signal is considered only with at least four distinct dated weight readings over at least 28 days. A linear trend within +/-0.20 kg per week is flagged for review, not diagnosis.',
            ];
        }
    }

    $exerciseRows = [];
    $exerciseAvailable = fitwell_plateau_table_exists($pdo, 'exercise_performance_logs');
    if ($exerciseAvailable) {
        $performanceStmt = $pdo->prepare(
            "SELECT log_date, catalog_id, exercise_name, completion_status, actual_sets, actual_reps, weight_kg, effort
             FROM exercise_performance_logs
             WHERE user_id = :uid AND log_date >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)
             ORDER BY log_date ASC, id ASC LIMIT 240"
        );
        $performanceStmt->execute([':uid' => $uid]);
        $exerciseRows = $performanceStmt->fetchAll();
    }

    $groups = [];
    foreach ($exerciseRows as $row) {
        if ((string)$row['completion_status'] !== 'completed') continue;
        $catalogId = trim((string)$row['catalog_id']);
        $sets = (int)($row['actual_sets'] ?? 0);
        $repsText = trim((string)($row['actual_reps'] ?? ''));
        // The tracker currently records reps per set as a single whole number; reject ranges/free-form values.
        if ($catalogId === '' || $sets < 1 || !preg_match('/^\d{1,3}$/', $repsText)) continue;
        $reps = (int)$repsText;
        if ($reps < 1 || $reps > 300) continue;
        $load = $row['weight_kg'] !== null ? (float)$row['weight_kg'] : 0.0;
        $hasExternalLoad = $load > 0;
        $groups[$catalogId][] = [
            'date' => (string)$row['log_date'],
            'name' => (string)$row['exercise_name'],
            'sets' => $sets,
            'reps' => $reps,
            'load' => $load,
            'loaded' => $hasExternalLoad,
            'effort' => (string)($row['effort'] ?? ''),
            'score' => (float)($sets * $reps) * ($hasExternalLoad ? $load : 1.0),
        ];
    }

    $exerciseSignals = [];
    foreach ($groups as $catalogId => $items) {
        // Same exercise only; consolidate repeated same-day entries by keeping the last record.
        $daily = [];
        foreach ($items as $item) $daily[$item['date']] = $item;
        $items = array_values($daily);
        if (count($items) < 4) continue;
        $span = fitwell_plateau_days_between($items[0]['date'], $items[count($items) - 1]['date']);
        if ($span < 21) continue;
        $loadModes = array_values(array_unique(array_map(static fn($item) => $item['loaded'] ? 'loaded' : 'bodyweight_or_unloaded', $items)));
        if (count($loadModes) !== 1) continue;
        $firstAverage = ($items[0]['score'] + $items[1]['score']) / 2;
        $lastAverage = ($items[count($items) - 2]['score'] + $items[count($items) - 1]['score']) / 2;
        if ($firstAverage <= 0) continue;
        $changePercent = (($lastAverage - $firstAverage) / $firstAverage) * 100;
        $status = abs($changePercent) <= 5.0 ? 'possible_plateau' : ($changePercent < -5.0 ? 'review_needed' : 'no_clear_plateau');
        $exerciseSignals[] = [
            'type' => 'exercise_performance',
            'status' => $status,
            'catalog_id' => (string)$catalogId,
            'exercise' => (string)$items[count($items) - 1]['name'],
            'records' => count($items),
            'first_date' => $items[0]['date'],
            'last_date' => $items[count($items) - 1]['date'],
            'span_days' => $span,
            'comparison_basis' => $loadModes[0] === 'loaded' ? 'sets × reps × recorded load' : 'sets × reps (no external load recorded)',
            'comparison_change_percent' => round($changePercent, 1),
            'rule' => 'Compare the average of the first two and latest two completed entries for the same exercise. A change within +/-5% across at least four entries over 21 days is flagged for review, not diagnosis.',
        ];
    }

    $exerciseCandidates = count($exerciseSignals);
    $eligibleSignals = [];
    if ($weightSignal !== null) $eligibleSignals[] = $weightSignal;
    if (in_array($goalType, ['performance', 'general'], true)) {
        foreach ($exerciseSignals as $signal) $eligibleSignals[] = $signal;
    }
    if (in_array($goalType, ['weight_loss', 'weight_gain'], true)) {
        // Weight is the primary goal signal; retain exercise signals as supporting context only.
        foreach ($exerciseSignals as $signal) $eligibleSignals[] = $signal;
    }

    $status = 'not_assessed';
    if ($eligibleSignals) {
        $statuses = array_column($eligibleSignals, 'status');
        if (in_array('possible_plateau', $statuses, true)) $status = 'possible_plateau';
        elseif (in_array('review_needed', $statuses, true)) $status = 'review_needed';
        else $status = 'no_clear_plateau';
    }

    $weightRequirement = in_array($goalType, ['weight_loss', 'weight_gain'], true)
        ? (count($weightSamples) >= 4 && $weightSpan >= 28 ? 'Weight history meets the minimum coverage rule.' : 'For a cautious weight plateau assessment, record at least 4 weight measurements on different dates spanning 28 days or more.')
        : 'Weight stability is not treated as a plateau for this saved goal; FitWell prioritizes performance records or the goal-relevant measure.';
    $exerciseRequirement = $exerciseAvailable
        ? ($exerciseCandidates > 0 ? 'At least one exercise has enough repeated completed entries for comparison.' : 'For an exercise-specific plateau assessment, record the same exercise at least 4 times on different dates spanning 21 days or more. Partial and skipped entries are not counted.')
        : 'Exercise-by-exercise history is not available yet. Install migration 008 to enable this assessment.';

    return [
        'goal' => (string)($profile['fitness_goal'] ?? ''),
        'goalType' => $goalType,
        'status' => $status,
        'signals' => $eligibleSignals,
        'allExerciseSignals' => $exerciseSignals,
        'readiness' => [
            'weightRecords' => count($weightSamples),
            'weightSpanDays' => $weightSpan,
            'weightReady' => $weightReady,
            'exercisePerformanceEntries' => count($exerciseRows),
            'exerciseComparisonsReady' => $exerciseCandidates,
            'exerciseTableAvailable' => $exerciseAvailable,
            'hasAssessableEvidence' => count($eligibleSignals) > 0,
        ],
        'requirements' => [
            'weight' => $weightRequirement,
            'exercise' => $exerciseRequirement,
        ],
        'localMessage' => count($eligibleSignals) === 0
            ? 'Not enough repeated, comparable records are available to assess a possible plateau. Keep recording measurements or completed performance for the same exercises; missing records are treated as unknown.'
            : ($status === 'possible_plateau'
                ? 'A possible plateau signal was found in the available records. This is a prompt for review, not a diagnosis or proof that your plan has stopped working.'
                : ($status === 'review_needed'
                    ? 'A change moving away from the selected goal or a decline in a repeated exercise measure was observed. Review the records and consider discussing the plan with a qualified coach.'
                    : 'The available repeated records do not currently show a clear plateau under FitWell’s conservative comparison rules.')),
    ];
}

try {
    $pdo = fitwell_pdo();
    if ($method === 'GET') {
        $built = fitwell_plateau_build($pdo, $uid);
        $latestStmt = $pdo->prepare(
            "SELECT id, title, content, created_at FROM ai_insights
             WHERE user_id = :uid AND insight_type = 'plateau_alert'
               AND review_status IN ('not_required','approved')
             ORDER BY created_at DESC, id DESC LIMIT 1"
        );
        $latestStmt->execute([':uid' => $uid]);
        fitwell_json(['ok' => true, 'assessment' => $built, 'latestAlert' => $latestStmt->fetch() ?: null]);
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        fitwell_json(['ok' => false, 'message' => 'Use GET to view plateau assessment or POST to request a new assessment.'], 405);
    }

    fitwell_require_post();
    fitwell_require_user_csrf();
    if ((string)($_POST['consent'] ?? '') !== '1') {
        fitwell_json(['ok' => false, 'message' => 'Please confirm the data-sharing notice before requesting a plateau assessment.'], 422);
    }

    $built = fitwell_plateau_build($pdo, $uid);
    if (empty($built['readiness']['hasAssessableEvidence'])) {
        fitwell_json([
            'ok' => true,
            'assessed' => false,
            'message' => 'No external AI request was sent because there is not enough repeated, comparable data yet.',
            'assessment' => $built,
            'content' => "Plateau assessment: Not assessed\n\n" . $built['localMessage'] . "\n\nData needed\n• " . $built['requirements']['weight'] . "\n• " . $built['requirements']['exercise'] . "\n\nMissing records are unknown, not evidence of missed activity. This feature is informational and is not medical advice.",
        ]);
    }

    $now = time();
    $attempts = $_SESSION['fitwell_plateau_detection_times'] ?? [];
    $attempts = is_array($attempts)
        ? array_values(array_filter($attempts, static fn($time) => is_int($time) && $time > ($now - 3600)))
        : [];
    if (count($attempts) >= 2) {
        fitwell_json(['ok' => false, 'message' => 'You have reached the plateau-assessment limit (2 requests per hour). Please try again later.'], 429);
    }

    $schema = [
        'type' => 'object',
        'additionalProperties' => false,
        'properties' => [
            'summary' => ['type' => 'string', 'minLength' => 40, 'maxLength' => 700],
            'evidence_interpretation' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 500],
            'review_steps' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 5, 'items' => ['type' => 'string', 'minLength' => 10, 'maxLength' => 240]],
            'coach_review_recommended' => ['type' => 'boolean'],
        ],
        'required' => ['summary', 'evidence_interpretation', 'review_steps', 'coach_review_recommended'],
    ];

    $instructions = <<<'PROMPT'
You are FitWell's cautious plateau-review assistant. The server has already calculated the eligible signals and the overall status. Treat the server's status and numbers as fixed; do not change, upgrade, or contradict the classification.

Explain only the supplied evidence. A possible plateau is a review signal, not a diagnosis or proof that a fitness plan has failed. Do not prescribe extreme dieting, medication, supplements, or unsafe exercise. Do not invent causes or missing records. Missing logs mean unknown, not missed activity. Give modest steps such as continuing consistent tracking, checking measurement conditions, reviewing exercise technique and recovery, or discussing the records with a qualified coach. Predictions and guaranteed outcomes are not requested.

Return concise, non-judgmental JSON matching the schema. If the evidence is limited or the finding is uncertain, say so clearly.
PROMPT;

    $input = [
        'goal_category' => $built['goalType'],
        'server_assessment_status' => $built['status'],
        'server_calculated_signals' => $built['signals'],
        'assessment_requirements' => $built['requirements'],
    ];
    $ai = fitwell_ai_generate_json(
        $instructions,
        "Explain this de-identified FitWell plateau review. The status is authoritative and must remain unchanged.\n\n" . json_encode($input, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        $schema,
        'fitwell_plateau_review_v1',
        1800
    );

    $statusLabel = [
        'possible_plateau' => 'Possible plateau — review needed',
        'review_needed' => 'Trend needs review',
        'no_clear_plateau' => 'No clear plateau observed',
        'not_assessed' => 'Not assessed',
    ][$built['status']] ?? 'Not assessed';
    $lines = [
        'Plateau assessment: ' . $statusLabel,
        '',
        'AI summary', trim((string)$ai['summary']),
        '',
        'Evidence interpretation', trim((string)$ai['evidence_interpretation']),
        '',
        'Server-calculated evidence',
    ];
    foreach ($built['signals'] as $signal) {
        if ($signal['type'] === 'weight_trend') {
            $lines[] = 'Weight trend: ' . number_format((float)$signal['weekly_change_kg'], 2) . ' kg per week; ' . (int)$signal['records'] . ' readings across ' . (int)$signal['span_days'] . ' days (' . $signal['first_date'] . ' to ' . $signal['last_date'] . ').';
        } else {
            $lines[] = $signal['exercise'] . ': ' . number_format((float)$signal['comparison_change_percent'], 1) . '% change in comparable exercise volume across ' . (int)$signal['records'] . ' completed entries over ' . (int)$signal['span_days'] . ' days.';
        }
    }
    $lines[] = '';
    $lines[] = 'Suggested review steps';
    foreach ($ai['review_steps'] as $step) $lines[] = '• ' . trim((string)$step);
    $lines[] = '';
    $lines[] = 'Coach review: ' . (!empty($ai['coach_review_recommended']) ? 'Consider discussing these records with a qualified coach.' : 'No specific coach review was flagged by this response; users may still consult a coach.');
    $lines[] = '';
    $lines[] = 'This is informational only, not medical advice or a diagnosis. It does not guarantee fitness outcomes.';
    $content = implode("\n", $lines);

    $insert = $pdo->prepare(
        "INSERT INTO ai_insights (user_id, insight_type, title, content, review_status)
         VALUES (:uid, 'plateau_alert', 'AI Plateau Detection', :content, 'not_required')"
    );
    $insert->execute([':uid' => $uid, ':content' => $content]);
    $attempts[] = $now;
    $_SESSION['fitwell_plateau_detection_times'] = $attempts;

    fitwell_json([
        'ok' => true,
        'assessed' => true,
        'message' => 'Your plateau review is ready.',
        'assessment' => $built,
        'content' => $content,
        'createdAt' => date('Y-m-d H:i:s'),
        'alertId' => (int)$pdo->lastInsertId(),
    ]);
} catch (FitWellAiException $e) {
    fitwell_json(['ok' => false, 'message' => $e->getMessage()], $e->httpStatus());
} catch (Throwable $e) {
    fitwell_safe_db_error($e);
}
