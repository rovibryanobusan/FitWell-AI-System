<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../_performance_progression.php';

$user = fitwell_require_user();
$uid = (int)$user['id'];
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

try {
    $pdo = fitwell_pdo();
    $catalog = fitwell_performance_load_catalog();

    $programStmt = $pdo->prepare(
        "SELECT id, title, content, created_at
         FROM ai_insights
         WHERE user_id = :uid
           AND insight_type = 'recommendation'
           AND review_status IN ('approved','not_required')
         ORDER BY id DESC
         LIMIT 1"
    );
    $programStmt->execute([':uid' => $uid]);
    $program = $programStmt->fetch() ?: null;
    $sessions = $program ? fitwell_performance_parse_workout((string)$program['content'], $catalog) : [];

    if ($method === 'GET') {
        $logsStmt = $pdo->prepare(
            'SELECT id, source_insight_id, log_date, session_label, catalog_id, exercise_name,
                    completion_status, planned_sets, planned_reps, actual_sets, actual_reps,
                    weight_kg, effort, created_at
             FROM exercise_performance_logs
             WHERE user_id = :uid
               AND log_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
             ORDER BY log_date DESC, id DESC
             LIMIT 80'
        );
        $logsStmt->execute([':uid' => $uid]);
        $logs = $logsStmt->fetchAll();
        foreach ($logs as &$log) {
            $log['id'] = (int)$log['id'];
            $log['source_insight_id'] = $log['source_insight_id'] !== null ? (int)$log['source_insight_id'] : null;
            $log['planned_sets'] = $log['planned_sets'] !== null ? (int)$log['planned_sets'] : null;
            $log['actual_sets'] = $log['actual_sets'] !== null ? (int)$log['actual_sets'] : null;
            $log['weight_kg'] = $log['weight_kg'] !== null ? (float)$log['weight_kg'] : null;
        }
        unset($log);

        $dateCountStmt = $pdo->prepare(
            'SELECT COUNT(DISTINCT log_date)
             FROM exercise_performance_logs
             WHERE user_id = :uid AND log_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)'
        );
        $dateCountStmt->execute([':uid' => $uid]);
        $dateCount = (int)$dateCountStmt->fetchColumn();
        $progressionReadyIds = fitwell_performance_progression_ready_catalog_ids($logs);
        $currentProgramCatalogIds = [];
        foreach ($sessions as $session) {
            foreach (($session['exercises'] ?? []) as $exercise) {
                if (is_array($exercise) && !empty($exercise['catalog_id'])) {
                    $currentProgramCatalogIds[(string)$exercise['catalog_id']] = true;
                }
            }
        }
        $progressionReadyCurrent = array_intersect_key($progressionReadyIds, $currentProgramCatalogIds);

        fitwell_json([
            'ok' => true,
            'csrfToken' => fitwell_user_csrf_token(),
            'program' => $program ? [
                'id' => (int)$program['id'],
                'title' => (string)$program['title'],
                'created_at' => (string)$program['created_at'],
                'sessions' => $sessions,
            ] : null,
            'recentLogs' => $logs,
            'progressEvidence' => [
                'entries' => count($logs),
                'dates' => $dateCount,
                'progressionReadyExercises' => count($progressionReadyCurrent),
                'readyForWorkoutReview' => count($logs) >= 3 && $dateCount >= 2,
                'message' => count($logs) >= 3 && $dateCount >= 2
                    ? 'There is enough overall history for a workout review. A specific exercise is progressed only after at least two completed, target-meeting entries for that same movement on different dates with easy or moderate effort.'
                    : 'Record at least 3 exercise results across 2 different dates before FitWell can consider a workout adjustment. A specific exercise also needs repeated completed results before it can be progressed.',
            ],
        ]);
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        fitwell_json(['ok' => false, 'message' => 'Use GET to view your exercise tracker or POST to save a performance entry.'], 405);
    }

    fitwell_require_post();
    fitwell_require_user_csrf();

    if (!$program) fitwell_json(['ok' => false, 'message' => 'Generate an AI workout program before logging exercise-by-exercise performance.'], 422);

    $sourceInsightId = filter_var($_POST['source_insight_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$sourceInsightId || (int)$sourceInsightId !== (int)$program['id']) {
        fitwell_json(['ok' => false, 'message' => 'Your workout program has changed. Refresh the tracker and log against the current program.'], 409);
    }

    $catalogId = fitwell_text($_POST['catalog_id'] ?? '', 100);
    $sessionLabel = fitwell_text($_POST['session_label'] ?? '', 80);
    $exerciseMatch = fitwell_performance_find_exercise($sessions, $catalogId, $sessionLabel);
    if ($catalogId === '' || !$exerciseMatch) {
        fitwell_json(['ok' => false, 'message' => 'This exercise is not part of your current published AI workout. Refresh the tracker and try again.'], 422);
    }

    $logDate = fitwell_user_date(fitwell_text($_POST['log_date'] ?? date('Y-m-d'), 10));
    if ($logDate === null) fitwell_json(['ok' => false, 'message' => 'Choose a valid exercise date that is not in the future.'], 422);

    $status = fitwell_text($_POST['completion_status'] ?? '', 20);
    if (!in_array($status, ['completed', 'partial', 'skipped'], true)) {
        fitwell_json(['ok' => false, 'message' => 'Choose completed, partially completed, or skipped.'], 422);
    }

    $actualSetsRaw = trim((string)($_POST['actual_sets'] ?? ''));
    $actualSets = null;
    if ($actualSetsRaw !== '') {
        if (!ctype_digit($actualSetsRaw) || (int)$actualSetsRaw < 1 || (int)$actualSetsRaw > 30) {
            fitwell_json(['ok' => false, 'message' => 'Actual sets must be between 1 and 30.'], 422);
        }
        $actualSets = (int)$actualSetsRaw;
    }
    $actualReps = fitwell_text($_POST['actual_reps'] ?? '', 50);
    $weightRaw = trim((string)($_POST['weight_kg'] ?? ''));
    $weight = null;
    if ($weightRaw !== '') {
        $weight = fitwell_nullable_number($weightRaw, 0, 1000);
        if ($weight === null) fitwell_json(['ok' => false, 'message' => 'Weight must be between 0 and 1000 kg.'], 422);
    }
    $effort = fitwell_text($_POST['effort'] ?? '', 10);
    if ($effort !== '' && !in_array($effort, ['easy', 'moderate', 'hard'], true)) {
        fitwell_json(['ok' => false, 'message' => 'Choose an effort level of easy, moderate, or hard.'], 422);
    }
    $notes = fitwell_text($_POST['notes'] ?? '', 500);

    if ($status === 'completed' && ($actualSets === null || $actualReps === '' || $effort === '')) {
        fitwell_json(['ok' => false, 'message' => 'For a completed exercise, enter actual sets, actual reps, and how difficult it felt.'], 422);
    }
    if ($status === 'partial' && ($actualSets === null || $actualReps === '' || $effort === '')) {
        fitwell_json(['ok' => false, 'message' => 'For a partially completed exercise, enter the sets and reps you actually completed and how difficult it felt.'], 422);
    }
    if ($status === 'skipped') {
        $actualSets = null;
        $actualReps = '';
        $weight = null;
        $effort = '';
    }

    $exercise = $exerciseMatch['exercise'];
    $insert = $pdo->prepare(
        'INSERT INTO exercise_performance_logs
          (user_id, source_insight_id, log_date, session_label, catalog_id, exercise_name,
           completion_status, planned_sets, planned_reps, actual_sets, actual_reps,
           weight_kg, effort, notes)
         VALUES
          (:uid, :source_insight_id, :log_date, :session_label, :catalog_id, :exercise_name,
           :completion_status, :planned_sets, :planned_reps, :actual_sets, :actual_reps,
           :weight_kg, :effort, :notes)'
    );
    $insert->execute([
        ':uid' => $uid,
        ':source_insight_id' => (int)$program['id'],
        ':log_date' => $logDate,
        ':session_label' => $sessionLabel,
        ':catalog_id' => (string)$exercise['catalog_id'],
        ':exercise_name' => (string)$exercise['name'],
        ':completion_status' => $status,
        ':planned_sets' => (int)$exercise['planned_sets'],
        ':planned_reps' => (string)$exercise['planned_reps'],
        ':actual_sets' => $actualSets,
        ':actual_reps' => $actualReps !== '' ? $actualReps : null,
        ':weight_kg' => $weight,
        ':effort' => $effort !== '' ? $effort : null,
        ':notes' => $notes !== '' ? $notes : null,
    ]);

    fitwell_json([
        'ok' => true,
        'message' => $status === 'skipped'
            ? 'Skipped exercise recorded. FitWell will not treat it as a completed set.'
            : 'Exercise performance saved. FitWell will use repeated entries—not a single workout—to assess future progression.',
        'id' => (int)$pdo->lastInsertId(),
    ], 201);
} catch (Throwable $e) {
    fitwell_safe_db_error($e);
}
