<?php
declare(strict_types=1);
require_once __DIR__ . '/../_init.php';
fitwell_require_post();

$email = strtolower(fitwell_text($_POST['email'] ?? '', 190));
$password = (string)($_POST['password'] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    fitwell_json(['ok' => false, 'message' => 'Enter your email and password.'], 422);
}

try {
    $pdo = fitwell_pdo();
    $stmt = $pdo->prepare('SELECT id, full_name, email, password_hash, role, account_status, email_verified_at FROM users WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        fitwell_json(['ok' => false, 'message' => 'The email or password is incorrect.'], 401);
    }
    if ($user['account_status'] !== 'active') {
        fitwell_json(['ok' => false, 'message' => 'This account is not currently active. Please contact the administrator.'], 403);
    }

    if (empty($user['email_verified_at'])) {
        fitwell_json(['ok' => false, 'message' => 'Please verify your email address before signing in. Use the Resend verification option if you need a new link.', 'code' => 'EMAIL_NOT_VERIFIED'], 403);
    }

    $verificationStatus = null;
    if ($user['role'] === 'coach') {
        $verify = $pdo->prepare('SELECT status FROM coach_verifications WHERE user_id = :user_id LIMIT 1');
        $verify->execute([':user_id' => $user['id']]);
        $verificationStatus = $verify->fetchColumn() ?: 'pending';
    }

    session_regenerate_id(true);
    $_SESSION['fitwell_user'] = [
        'id' => (int)$user['id'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'verification_status' => $verificationStatus,
    ];

    $message = 'Sign-in successful.';
    if ($user['role'] === 'coach' && $verificationStatus !== 'verified') {
        $message = 'Sign-in successful. Your coach verification is ' . strtoupper((string)$verificationStatus) . '. Verified coach privileges remain restricted until an administrator approves your credentials.';
    } else {
        $message .= ' Redirecting to your workspace.';
    }

    fitwell_json([
        'ok' => true,
        'message' => $message,
        'user' => [
            'id' => (int)$user['id'],
            'fullName' => $user['full_name'],
            'email' => $user['email'],
            'role' => $user['role'],
            'verificationStatus' => $verificationStatus,
        ],
    ]);
} catch (Throwable $e) {
    fitwell_safe_db_error($e);
}
