<?php
declare(strict_types=1);
require_once __DIR__ . '/../_init.php';

function fitwell_require_admin(): array
{
    $sessionUser = $_SESSION['fitwell_user'] ?? null;
    if (!$sessionUser || empty($sessionUser['id'])) {
        fitwell_json(['ok' => false, 'message' => 'Please sign in as an administrator.'], 401);
    }
    if (($sessionUser['role'] ?? '') !== 'admin') {
        fitwell_json(['ok' => false, 'message' => 'Administrator access is required.'], 403);
    }
    try {
        $pdo = fitwell_pdo();
        $stmt = $pdo->prepare("SELECT id, full_name, email, role, account_status FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => (int)$sessionUser['id']]);
        $user = $stmt->fetch();
        if (!$user || $user['role'] !== 'admin' || $user['account_status'] !== 'active') {
            unset($_SESSION['fitwell_user']);
            fitwell_json(['ok' => false, 'message' => 'Administrator access is no longer active. Please sign in again.'], 403);
        }
        $_SESSION['fitwell_user'] = [
            'id' => (int)$user['id'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'role' => 'admin',
            'verification_status' => null,
        ];
        return $user;
    } catch (Throwable $e) {
        fitwell_safe_db_error($e);
    }
}

function fitwell_admin_csrf_token(): string
{
    if (empty($_SESSION['fitwell_csrf'])) {
        $_SESSION['fitwell_csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['fitwell_csrf'];
}

function fitwell_require_admin_csrf(): void
{
    $provided = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '');
    $expected = (string)($_SESSION['fitwell_csrf'] ?? '');
    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        fitwell_json(['ok' => false, 'message' => 'The security token expired or was invalid. Refresh the dashboard and try again.'], 403);
    }
}
