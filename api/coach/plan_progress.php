<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$coach = fitwell_require_coach();
fitwell_require_post();
fitwell_require_coach_csrf();

$progressId = filter_var($_POST['progress_id'] ?? null, FILTER_VALIDATE_INT);
$clientId = filter_var($_POST['client_id'] ?? null, FILTER_VALIDATE_INT);
if (!$progressId || $progressId < 1 || !$clientId || $clientId < 1) {
    fitwell_json(['ok' => false, 'message' => 'Choose a valid progress entry and client.'], 422);
}

try {
    $pdo = fitwell_pdo();
    $check = $pdo->prepare(
        "SELECT pp.id
         FROM coach_training_plan_progress pp
         INNER JOIN coach_client_assignments cca
           ON cca.coach_id = pp.coach_id
          AND cca.client_id = pp.client_id
          AND cca.status = 'active'
         WHERE pp.id = :progress_id
           AND pp.coach_id = :coach_id
           AND pp.client_id = :client_id
         LIMIT 1"
    );
    $check->execute([
        ':progress_id' => $progressId,
        ':coach_id' => (int)$coach['id'],
        ':client_id' => $clientId,
    ]);
    if (!$check->fetchColumn()) {
        fitwell_json(['ok' => false, 'message' => 'This progress entry is not available for your active client assignment.'], 403);
    }

    $update = $pdo->prepare(
        "UPDATE coach_training_plan_progress
         SET coach_review_status = 'reviewed', reviewed_at = CURRENT_TIMESTAMP
         WHERE id = :progress_id AND coach_id = :coach_id AND client_id = :client_id"
    );
    $update->execute([
        ':progress_id' => $progressId,
        ':coach_id' => (int)$coach['id'],
        ':client_id' => $clientId,
    ]);

    fitwell_json(['ok' => true, 'message' => 'Session progress marked as reviewed.']);
} catch (Throwable $e) {
    fitwell_safe_db_error($e);
}
