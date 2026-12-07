<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
fitwell_require_post();
$admin = fitwell_require_admin();
fitwell_require_admin_csrf();
$verificationIdRaw = trim((string)($_POST['verification_id'] ?? ''));
$verificationId = filter_var($verificationIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$newStatus = trim((string)($_POST['status'] ?? ''));
$notes = trim((string)($_POST['review_notes'] ?? ''));
if (!$verificationId || !in_array($newStatus, ['verified', 'rejected', 'needs_info'], true)) {
    fitwell_json(['ok' => false, 'message' => 'A valid application and review decision are required.'], 422);
}
if (strlen($notes) > 2000) {
    fitwell_json(['ok' => false, 'message' => 'Review notes must not exceed 2,000 characters.'], 422);
}
if (in_array($newStatus, ['rejected', 'needs_info'], true) && $notes === '') {
    fitwell_json(['ok' => false, 'message' => 'A reason is required for rejection or an information request.'], 422);
}
try {
    $pdo = fitwell_pdo();
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT id, user_id, status FROM coach_verifications WHERE id = :id LIMIT 1 FOR UPDATE');
    $stmt->execute([':id' => (int)$verificationId]);
    $verification = $stmt->fetch();
    if (!$verification) {
        $pdo->rollBack();
        fitwell_json(['ok' => false, 'message' => 'The coach application could not be found.'], 404);
    }
    if (!in_array($verification['status'], ['pending', 'needs_info'], true)) {
        $pdo->rollBack();
        fitwell_json(['ok' => false, 'message' => 'This application has already reached a final decision. Refresh the dashboard.'], 409);
    }
    $previousStatus = (string)$verification['status'];
    $update = $pdo->prepare('UPDATE coach_verifications SET status = :status, reviewed_by = :reviewer, reviewed_at = NOW(), review_notes = :notes WHERE id = :id');
    $update->execute([
        ':status' => $newStatus,
        ':reviewer' => (int)$admin['id'],
        ':notes' => $notes !== '' ? $notes : null,
        ':id' => (int)$verificationId,
    ]);
    $audit = $pdo->prepare('INSERT INTO coach_verification_audit_logs (verification_id, reviewer_id, previous_status, new_status, decision_note) VALUES (:verification_id, :reviewer_id, :previous_status, :new_status, :note)');
    $audit->execute([
        ':verification_id' => (int)$verificationId,
        ':reviewer_id' => (int)$admin['id'],
        ':previous_status' => $previousStatus,
        ':new_status' => $newStatus,
        ':note' => $notes !== '' ? $notes : null,
    ]);
    $pdo->commit();
    $messages = [
        'verified' => 'Coach credentials approved. The account now has verified status.',
        'rejected' => 'Coach application rejected. The decision and reason were recorded.',
        'needs_info' => 'Additional information requested. The note was recorded.',
    ];
    fitwell_json(['ok' => true, 'message' => $messages[$newStatus], 'status' => $newStatus]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    fitwell_safe_db_error($e);
}
