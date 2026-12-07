<?php
declare(strict_types=1);
require_once __DIR__ . '/../_init.php';
require_once __DIR__ . '/../_mail.php';
fitwell_require_post();
$email = strtolower(fitwell_text($_POST['email'] ?? '', 190));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fitwell_json(['ok'=>false,'message'=>'Enter a valid email address.'],422);
try {
    $pdo = fitwell_pdo();
    $stmt = $pdo->prepare('SELECT id, full_name, email, email_verified_at FROM users WHERE email = :email AND account_status = "active" LIMIT 1');
    $stmt->execute([':email'=>$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user && empty($user['email_verified_at'])) {
        $token = bin2hex(random_bytes(32));
        $pdo->prepare('DELETE FROM email_verification_tokens WHERE user_id = :uid')->execute([':uid'=>(int)$user['id']]);
        $pdo->prepare('INSERT INTO email_verification_tokens (user_id, token_hash, expires_at) VALUES (:uid,:hash,DATE_ADD(NOW(), INTERVAL 30 MINUTE))')
            ->execute([':uid'=>(int)$user['id'],':hash'=>hash('sha256',$token)]);
        fitwell_send_verification_email($email, (string)$user['full_name'], $token);
    }
    fitwell_json(['ok'=>true,'message'=>'If this address belongs to an unverified active account, a new verification email has been sent.']);
} catch (Throwable $e) {
    error_log('[FitWell resend verification] '.$e->getMessage());
    fitwell_json(['ok'=>false,'message'=>'The verification email could not be sent. Check the Gmail SMTP configuration and PHP error log.'],500);
}
