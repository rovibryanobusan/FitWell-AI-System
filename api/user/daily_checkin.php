<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../_daily_checkin.php';

$user = fitwell_require_user();
$uid = (int)$user['id'];
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$appTimezone = new DateTimeZone('Asia/Manila');
$today = (new DateTimeImmutable('now', $appTimezone))->format('Y-m-d');

function fitwell_daily_fetch_recent(PDO $pdo, int $uid, string $today): array
{
    $stmt = $pdo->prepare(
        'SELECT id, checkin_date, workout_status, nutrition_status, hydration_status,
                energy_level, recovery_status, miss_reason, created_at, updated_at
         FROM daily_checkins
         WHERE user_id = :uid
           AND checkin_date >= DATE_SUB(:today, INTERVAL 6 DAY)
           AND checkin_date <= :today2
         ORDER BY checkin_date DESC, id DESC
         LIMIT 7'
    );
    $stmt->execute([':uid' => $uid, ':today' => $today, ':today2' => $today]);
    return $stmt->fetchAll();
}

function fitwell_daily_response_summary(array $recent): array
{
    $completed = 0;
    $partialOrMissed = 0;
    $rest = 0;
    foreach ($recent as $row) {
        $status = (string)($row['workout_status'] ?? '');
        if ($status === 'completed') $completed++;
        if (in_array($status, ['partial', 'missed'], true)) $partialOrMissed++;
        if ($status === 'rest_day') $rest++;
    }
    return [
        'checkins' => count($recent),
        'completed_workouts' => $completed,
        'partial_or_missed_workouts' => $partialOrMissed,
        'rest_days' => $rest,
        'period_days' => 7,
    ];
}

try {
    $pdo = fitwell_pdo();

    if ($method === 'GET') {
        $todayStmt = $pdo->prepare(
            'SELECT id, checkin_date, workout_status, nutrition_status, hydration_status,
                    energy_level, recovery_status, miss_reason, created_at, updated_at
             FROM daily_checkins WHERE user_id = :uid AND checkin_date = :today LIMIT 1'
        );
        $todayStmt->execute([':uid' => $uid, ':today' => $today]);
        $todayRow = $todayStmt->fetch() ?: null;
        $recent = fitwell_daily_fetch_recent($pdo, $uid, $today);

        fitwell_json([
            'ok' => true,
            'csrfToken' => fitwell_user_csrf_token(),
            'todayDate' => $today,
            'today' => $todayRow,
            'recent' => $recent,
            'summary' => fitwell_daily_response_summary($recent),
            'guidance' => $todayRow ? fitwell_daily_checkin_guidance($todayRow, $recent) : null,
        ]);
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        fitwell_json(['ok' => false, 'message' => 'Use GET to view or POST to save your daily check-in.'], 405);
    }

    fitwell_require_post();
    fitwell_require_user_csrf();

    $workoutStatus = fitwell_text($_POST['workout_status'] ?? '', 20);
    $nutritionStatus = fitwell_text($_POST['nutrition_status'] ?? '', 20);
    $hydrationStatus = fitwell_text($_POST['hydration_status'] ?? '', 20);
    $energyLevel = fitwell_text($_POST['energy_level'] ?? '', 20);
    $recoveryStatus = fitwell_text($_POST['recovery_status'] ?? '', 20);
    $missReason = fitwell_text($_POST['miss_reason'] ?? 'not_applicable', 30);

    if (!in_array($workoutStatus, ['completed', 'partial', 'missed', 'rest_day', 'not_scheduled'], true)) {
        fitwell_json(['ok' => false, 'message' => 'Choose a valid workout status.'], 422);
    }
    if (!in_array($nutritionStatus, ['on_track', 'partly', 'missed', 'not_tracked'], true)) {
        fitwell_json(['ok' => false, 'message' => 'Choose a valid nutrition status.'], 422);
    }
    if (!in_array($hydrationStatus, ['on_track', 'partly', 'missed', 'not_tracked'], true)) {
        fitwell_json(['ok' => false, 'message' => 'Choose a valid hydration status.'], 422);
    }
    if (!in_array($energyLevel, ['low', 'normal', 'high'], true)) {
        fitwell_json(['ok' => false, 'message' => 'Choose how your energy felt today.'], 422);
    }
    if (!in_array($recoveryStatus, ['fine', 'mild_soreness', 'high_soreness', 'unwell'], true)) {
        fitwell_json(['ok' => false, 'message' => 'Choose a valid recovery status.'], 422);
    }
    if (!in_array($missReason, ['not_applicable', 'busy', 'low_energy', 'soreness', 'unwell', 'no_equipment', 'forgot', 'other'], true)) {
        fitwell_json(['ok' => false, 'message' => 'Choose a valid reason or select Not applicable.'], 422);
    }
    if ($workoutStatus === 'missed' && $missReason === 'not_applicable') {
        fitwell_json(['ok' => false, 'message' => 'Choose what got in the way of the missed workout.'], 422);
    }

    $save = $pdo->prepare(
        'INSERT INTO daily_checkins
          (user_id, checkin_date, workout_status, nutrition_status, hydration_status,
           energy_level, recovery_status, miss_reason)
         VALUES
          (:uid, :checkin_date, :workout_status, :nutrition_status, :hydration_status,
           :energy_level, :recovery_status, :miss_reason)
         ON DUPLICATE KEY UPDATE
           workout_status = VALUES(workout_status),
           nutrition_status = VALUES(nutrition_status),
           hydration_status = VALUES(hydration_status),
           energy_level = VALUES(energy_level),
           recovery_status = VALUES(recovery_status),
           miss_reason = VALUES(miss_reason),
           updated_at = CURRENT_TIMESTAMP'
    );
    $save->execute([
        ':uid' => $uid,
        ':checkin_date' => $today,
        ':workout_status' => $workoutStatus,
        ':nutrition_status' => $nutritionStatus,
        ':hydration_status' => $hydrationStatus,
        ':energy_level' => $energyLevel,
        ':recovery_status' => $recoveryStatus,
        ':miss_reason' => $missReason,
    ]);

    $todayStmt = $pdo->prepare(
        'SELECT id, checkin_date, workout_status, nutrition_status, hydration_status,
                energy_level, recovery_status, miss_reason, created_at, updated_at
         FROM daily_checkins WHERE user_id = :uid AND checkin_date = :today LIMIT 1'
    );
    $todayStmt->execute([':uid' => $uid, ':today' => $today]);
    $todayRow = $todayStmt->fetch() ?: null;
    $recent = fitwell_daily_fetch_recent($pdo, $uid, $today);
    $guidance = $todayRow ? fitwell_daily_checkin_guidance($todayRow, $recent) : null;

    fitwell_json([
        'ok' => true,
        'message' => 'Daily check-in saved. A missed goal does not count as failure, and FitWell will not add make-up workouts automatically.',
        'todayDate' => $today,
        'today' => $todayRow,
        'recent' => $recent,
        'summary' => fitwell_daily_response_summary($recent),
        'guidance' => $guidance,
    ], 201);
} catch (Throwable $e) {
    fitwell_safe_db_error($e);
}
