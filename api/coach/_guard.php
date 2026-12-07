<?php
declare(strict_types=1);
require_once __DIR__ . '/../_init.php';

function fitwell_require_coach(): array
{
    $sessionUser = $_SESSION['fitwell_user'] ?? null;
    if (!$sessionUser || empty($sessionUser['id'])) {
        fitwell_json(['ok' => false, 'message' => 'Please sign in as a coach.'], 401);
    }
    try {
        $pdo = fitwell_pdo();
        $stmt = $pdo->prepare('SELECT id, full_name, email, role, account_status FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int)$sessionUser['id']]);
        $user = $stmt->fetch();
        if (!$user || $user['account_status'] !== 'active') {
            unset($_SESSION['fitwell_user']);
            fitwell_json(['ok' => false, 'message' => 'Your account is not active. Please sign in again or contact the administrator.'], 403);
        }
        if ($user['role'] !== 'coach') {
            fitwell_json(['ok' => false, 'message' => 'This workspace is available to coach accounts only.'], 403);
        }
        $verify = $pdo->prepare('SELECT status FROM coach_verifications WHERE user_id = :id LIMIT 1');
        $verify->execute([':id' => (int)$user['id']]);
        $verificationStatus = $verify->fetchColumn() ?: 'pending';
        if ($verificationStatus !== 'verified') {
            fitwell_json([
                'ok' => false,
                'message' => 'Coach verification is ' . str_replace('_', ' ', (string)$verificationStatus) . '. Verified coach access is restricted until approval.',
                'verificationStatus' => $verificationStatus,
            ], 403);
        }
        $_SESSION['fitwell_user'] = [
            'id' => (int)$user['id'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'role' => 'coach',
            'verification_status' => 'verified',
        ];
        return $user;
    } catch (Throwable $e) {
        fitwell_safe_db_error($e);
    }
}

function fitwell_coach_csrf_token(): string
{
    if (empty($_SESSION['fitwell_csrf'])) {
        $_SESSION['fitwell_csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['fitwell_csrf'];
}

function fitwell_require_coach_csrf(): void
{
    $provided = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '');
    $expected = (string)($_SESSION['fitwell_csrf'] ?? '');
    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        fitwell_json(['ok' => false, 'message' => 'The security token expired or was invalid. Refresh the dashboard and try again.'], 403);
    }
}

function fitwell_valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) && $date->format('Y-m-d') === $value;
}
