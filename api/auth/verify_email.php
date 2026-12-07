<?php
declare(strict_types=1);
require_once __DIR__ . '/../_init.php';

$token = trim((string)($_GET['token'] ?? ''));
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    http_response_code(400); exit('Invalid or expired verification link.');
}
try {
    $pdo = fitwell_pdo();
    $stmt = $pdo->prepare('SELECT id, user_id FROM email_verification_tokens WHERE token_hash = :hash AND expires_at > NOW() LIMIT 1');
    $stmt->execute([':hash' => hash('sha256', $token)]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) { http_response_code(400); exit('This verification link is invalid or has expired. Request a new verification email from FitWell.'); }
    $pdo->beginTransaction();
    $update = $pdo->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = :uid');
    $update->execute([':uid' => (int)$row['user_id']]);
    $delete = $pdo->prepare('DELETE FROM email_verification_tokens WHERE user_id = :uid');
    $delete->execute([':uid' => (int)$row['user_id']]);
    $pdo->commit();
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><title>Email verified · FitWell</title><main style="font:16px Arial;max-width:520px;margin:12vh auto;padding:32px;color:#17332a;background:#f4f8f6;border-radius:18px"><h1>Email verified!</h1><p>Your FitWell email address is now verified. You can return to FitWell and sign in.</p><a href="../../" style="display:inline-block;padding:12px 18px;background:#10b981;color:#063b2c;border-radius:8px;text-decoration:none">Go to FitWell</a></main>';
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    fitwell_safe_db_error($e);
}
