<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';

$coach = fitwell_require_coach();
$pdo = fitwell_pdo();
$coachId = (int)$coach['id'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {

    /*
    |--------------------------------------------------------------------------
    | GET TRAINING PLANS
    |--------------------------------------------------------------------------
    */

    if ($method === 'GET') {

        $stmt = $pdo->prepare("
            SELECT
                p.id,
                p.client_id,
                u.full_name AS client_name,
                p.title,
                p.goal,
                p.plan_details,
                p.exercises_json,
                p.start_date,
                p.end_date,
                p.status,
                p.created_at,
                p.updated_at
            FROM coach_training_plans p
            INNER JOIN users u
                ON u.id = p.client_id
            WHERE p.coach_id = :coach
            ORDER BY p.created_at DESC, p.id DESC
            LIMIT 100
        ");

        $stmt->execute([
            ':coach' => $coachId
        ]);

        $plans = $stmt->fetchAll();

        foreach ($plans as &$p) {

            $p['id'] = (int)$p['id'];
            $p['client_id'] = (int)$p['client_id'];

            $decoded = json_decode(
                (string)($p['exercises_json'] ?? ''),
                true
            );

            $p['exercises'] = is_array($decoded)
                ? $decoded
                : [];

        }

        unset($p);

        fitwell_json([
            'ok' => true,
            'plans' => $plans
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | POST REQUEST
    |--------------------------------------------------------------------------
    */

    fitwell_require_post();
    fitwell_require_coach_csrf();

    $action = fitwell_text(
        $_POST['action'] ?? 'create',
        30
    );

    /*
    |--------------------------------------------------------------------------
    | UPDATE PLAN STATUS
    |--------------------------------------------------------------------------
    */

    if ($action === 'status') {

        $planId = filter_var(
            $_POST['plan_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $status = fitwell_text(
            $_POST['status'] ?? '',
            20
        );

        if (
            !$planId ||
            !in_array(
                $status,
                ['draft', 'active', 'completed', 'archived'],
                true
            )
        ) {

            fitwell_json([
                'ok' => false,
                'message' => 'Choose a valid plan and status.'
            ], 422);

        }

        $stmt = $pdo->prepare("
            UPDATE coach_training_plans p

            INNER JOIN coach_client_assignments cca
                ON cca.coach_id = p.coach_id
                AND cca.client_id = p.client_id
                AND cca.status = 'active'

            SET
                p.status = :status,
                p.updated_at = CURRENT_TIMESTAMP

            WHERE
                p.id = :id
                AND p.coach_id = :coach
        ");

        $stmt->execute([
            ':status' => $status,
            ':id' => $planId,
            ':coach' => $coachId
        ]);

        if ($stmt->rowCount() < 1) {

            fitwell_json([
                'ok' => false,
                'message' => 'The plan was not found or the client is no longer actively assigned.'
            ], 404);

        }

        fitwell_json([
            'ok' => true,
            'message' => 'Training plan status updated.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | CREATE TRAINING PLAN
    |--------------------------------------------------------------------------
    */

    if (!in_array($action, ['create', 'edit'], true)) {
        fitwell_json([
            'ok' => false,
            'message' => 'Unsupported training plan action.'
        ], 422);
    }

    $planId = $action === 'edit'
        ? filter_var($_POST['plan_id'] ?? null, FILTER_VALIDATE_INT)
        : null;

    if ($action === 'edit' && (!$planId || $planId < 1)) {
        fitwell_json(['ok' => false, 'message' => 'Choose a valid training plan to edit.'], 422);
    }

    $clientId = filter_var(
        $_POST['client_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $title = fitwell_text(
        $_POST['title'] ?? '',
        160
    );

    $goal = fitwell_text(
        $_POST['goal'] ?? '',
        255
    );

    $details = trim(
        (string)($_POST['plan_details'] ?? '')
    );

    $exerciseData = trim(
        (string)($_POST['exercise_data'] ?? '')
    );

    $startDate = fitwell_text(
        $_POST['start_date'] ?? date('Y-m-d'),
        10
    );

    $endDate = fitwell_text(
        $_POST['end_date'] ?? '',
        10
    );

    $status = fitwell_text(
        $_POST['status'] ?? 'draft',
        20
    );

    /*
    |--------------------------------------------------------------------------
    | VALIDATE BASIC FIELDS
    |--------------------------------------------------------------------------
    */

    if (!$clientId || $clientId < 1) {

        fitwell_json([
            'ok' => false,
            'message' => 'Choose an assigned client.'
        ], 422);

    }

    if ($title === '' || strlen($title) < 3) {

        fitwell_json([
            'ok' => false,
            'message' => 'Enter a plan title of at least 3 characters.'
        ], 422);

    }

    if ($goal === '') {

        fitwell_json([
            'ok' => false,
            'message' => 'Enter the main goal for this plan.'
        ], 422);

    }

    if (
        strlen($details) < 10 ||
        strlen($details) > 6000
    ) {

        fitwell_json([
            'ok' => false,
            'message' => 'Plan details must be between 10 and 6000 characters.'
        ], 422);

    }

    if (
        !fitwell_valid_date($startDate) ||
        ($endDate !== '' && !fitwell_valid_date($endDate))
    ) {

        fitwell_json([
            'ok' => false,
            'message' => 'Enter valid start and end dates.'
        ], 422);

    }

    if (
        $endDate !== '' &&
        $endDate < $startDate
    ) {

        fitwell_json([
            'ok' => false,
            'message' => 'The end date cannot be earlier than the start date.'
        ], 422);

    }

    if (!in_array($status, ['draft', 'active'], true)) {

        fitwell_json([
            'ok' => false,
            'message' => 'New plans must be Draft or Active.'
        ], 422);

    }

    if ($action === 'edit') {
        $ownedPlan = $pdo->prepare("SELECT client_id FROM coach_training_plans WHERE id = :id AND coach_id = :coach LIMIT 1");
        $ownedPlan->execute([':id' => $planId, ':coach' => $coachId]);
        $existingClientId = $ownedPlan->fetchColumn();
        if (!$existingClientId) {
            fitwell_json(['ok' => false, 'message' => 'Training plan not found or you do not have permission to edit it.'], 404);
        }
        $clientId = (int)$existingClientId;
        // Existing plans retain their current status through this editor; status has its own guarded control.
        $currentStatus = $pdo->prepare("SELECT status FROM coach_training_plans WHERE id = :id AND coach_id = :coach LIMIT 1");
        $currentStatus->execute([':id' => $planId, ':coach' => $coachId]);
        $status = (string)$currentStatus->fetchColumn();
    }

    /*
    |--------------------------------------------------------------------------
    | VERIFY ACTIVE CLIENT ASSIGNMENT
    |--------------------------------------------------------------------------
    */

    $assignment = $pdo->prepare("
        SELECT id
        FROM coach_client_assignments
        WHERE
            coach_id = :coach
            AND client_id = :client
            AND status = 'active'
        LIMIT 1
    ");

    $assignment->execute([
        ':coach' => $coachId,
        ':client' => $clientId
    ]);

    if (!$assignment->fetchColumn()) {

        fitwell_json([
            'ok' => false,
            'message' => 'You can create plans only for clients actively assigned to you.'
        ], 403);

    }

    /*
    |--------------------------------------------------------------------------
    | PARSE EXERCISE GUIDE
    |--------------------------------------------------------------------------
    |
    | Format:
    | Exercise name | Sets | Reps or duration | Rest in seconds
    |
    */

    $exercises = [];

    if ($exerciseData !== '') {

        $lines = preg_split(
            '/\r\n|\r|\n/',
            $exerciseData
        );

        foreach ($lines as $line) {

            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $parts = array_map(
                'trim',
                explode('|', $line)
            );

            if (count($parts) !== 4) {

                fitwell_json([
                    'ok' => false,
                    'message' => 'Invalid exercise format. Use: Exercise name | Sets | Reps or duration | Rest in seconds.'
                ], 422);

            }

            [$name, $sets, $reps, $rest] = $parts;

            if ($name === '') {

                fitwell_json([
                    'ok' => false,
                    'message' => 'Every exercise must have a name.'
                ], 422);

            }

            if (
                !ctype_digit($sets) ||
                (int)$sets < 1 ||
                (int)$sets > 99
            ) {

                fitwell_json([
                    'ok' => false,
                    'message' => 'Exercise sets must be a number between 1 and 99.'
                ], 422);

            }

            if (
                $reps === '' ||
                strlen($reps) > 60
            ) {

                fitwell_json([
                    'ok' => false,
                    'message' => 'Enter valid exercise reps or duration.'
                ], 422);

            }

            if (
                !ctype_digit($rest) ||
                (int)$rest > 600
            ) {

                fitwell_json([
                    'ok' => false,
                    'message' => 'Rest must be between 0 and 600 seconds.'
                ], 422);

            }

            $exercises[] = [
                'name' => $name,
                'sets' => (int)$sets,
                'reps' => $reps,
                'rest_seconds' => (int)$rest
            ];

            if (count($exercises) > 30) {

                fitwell_json([
                    'ok' => false,
                    'message' => 'You can add a maximum of 30 exercises per training plan.'
                ], 422);

            }

        }

    }

    /*
    |--------------------------------------------------------------------------
    | SAVE EXERCISES AS JSON
    |--------------------------------------------------------------------------
    */

    $exercisesJson = json_encode(
        $exercises,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    if ($exercisesJson === false) {

        fitwell_json([
            'ok' => false,
            'message' => 'Could not process the exercise guide.'
        ], 422);

    }

    /*
    |--------------------------------------------------------------------------
    | SAVE TRAINING PLAN
    |--------------------------------------------------------------------------
    */

    if ($action === 'edit') {
        $save = $pdo->prepare("UPDATE coach_training_plans SET title = :title, goal = :goal, plan_details = :details, exercises_json = :exercises, start_date = :start_date, end_date = :end_date, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND coach_id = :coach AND client_id = :client");
        $save->execute([
            ':title' => $title,
            ':goal' => $goal,
            ':details' => $details,
            ':exercises' => $exercisesJson,
            ':start_date' => $startDate,
            ':end_date' => $endDate !== '' ? $endDate : null,
            ':id' => $planId,
            ':coach' => $coachId,
            ':client' => $clientId
        ]);
        $savedId = (int)$planId;
        $message = 'Training plan updated. Existing client progress was preserved.';
    } else {
        $insert = $pdo->prepare("INSERT INTO coach_training_plans (coach_id, client_id, title, goal, plan_details, exercises_json, start_date, end_date, status) VALUES (:coach, :client, :title, :goal, :details, :exercises, :start_date, :end_date, :status)");
        $insert->execute([
            ':coach' => $coachId,
            ':client' => $clientId,
            ':title' => $title,
            ':goal' => $goal,
            ':details' => $details,
            ':exercises' => $exercisesJson,
            ':start_date' => $startDate,
            ':end_date' => $endDate !== '' ? $endDate : null,
            ':status' => $status
        ]);
        $savedId = (int)$pdo->lastInsertId();
        $message = 'Training plan and exercise guide saved.';
    }

    fitwell_json([
        'ok' => true,
        'message' => $message,
        'id' => $savedId
    ], 201);

} catch (Throwable $e) {

    fitwell_safe_db_error($e);

}
