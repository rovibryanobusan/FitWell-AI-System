<?php
declare(strict_types=1);
require_once __DIR__ . '/../_init.php';

$sessionUser = $_SESSION['fitwell_user'] ?? null;
if (!$sessionUser || empty($sessionUser['id'])) {
    fitwell_json(['ok' => true, 'authenticated' => false, 'user' => null]);
}

try {
    $pdo = fitwell_pdo();
    $stmt = $pdo->prepare('SELECT id, full_name, email, role, account_status FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int)$sessionUser['id']]);
    $user = $stmt->fetch();
    if (!$user || $user['account_status'] !== 'active') {
        unset($_SESSION['fitwell_user']);
        fitwell_json(['ok' => true, 'authenticated' => false, 'user' => null]);
    }
    $status = null;
    if ($user['role'] === 'coach') {
        $verify = $pdo->prepare('SELECT status FROM coach_verifications WHERE user_id = :id LIMIT 1');
        $verify->execute([':id' => (int)$user['id']]);
        $status = $verify->fetchColumn() ?: 'pending';
    }
    fitwell_json(['ok' => true, 'authenticated' => true, 'user' => [
        'id' => (int)$user['id'],
        'fullName' => $user['full_name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'verificationStatus' => $status,
    ]]);
} catch (Throwable $e) {
    fitwell_safe_db_error($e);
}
