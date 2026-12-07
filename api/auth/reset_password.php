<?php
declare(strict_types=1);
require_once __DIR__ . '/../_init.php';
fitwell_require_post();
$token = trim((string)($_POST['token'] ?? ''));
$password = (string)($_POST['password'] ?? '');
$confirm = (string)($_POST['confirm_password'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $token)) fitwell_json(['ok'=>false,'message'=>'This reset link is invalid. Request a new one.'], 422);
if (strlen($password) < 8 || strlen($password) > 200) fitwell_json(['ok'=>false,'message'=>'Use a password between 8 and 200 characters.'], 422);
if (!hash_equals($password, $confirm)) fitwell_json(['ok'=>false,'message'=>'The passwords do not match.'], 422);
try {
    $pdo = fitwell_pdo();
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT id, user_id FROM password_reset_tokens WHERE token_hash = :hash AND expires_at > NOW() LIMIT 1 FOR UPDATE');
    $stmt->execute([':hash'=>hash('sha256',$token)]);
    $row = $stmt->fetch();
    if (!$row) { $pdo->rollBack(); fitwell_json(['ok'=>false,'message'=>'This reset link has expired or was already used. Request a new one.'], 422); }
    $update = $pdo->prepare('UPDATE users SET password_hash = :password WHERE id = :uid');
    $update->execute([':password'=>password_hash($password, PASSWORD_DEFAULT), ':uid'=>(int)$row['user_id']]);
    $delete = $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :uid');
    $delete->execute([':uid'=>(int)$row['user_id']]);
    $pdo->commit();
    fitwell_json(['ok'=>true,'message'=>'Your password has been reset. You can now log in with your new password.']);
} catch (Throwable $e) { if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack(); fitwell_safe_db_error($e); }
