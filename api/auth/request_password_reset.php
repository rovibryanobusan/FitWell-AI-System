<?php
declare(strict_types=1);
require_once __DIR__ . '/../_init.php';
require_once __DIR__ . '/../_mail.php';
fitwell_require_post();
$email = strtolower(fitwell_text($_POST['email'] ?? '', 190));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fitwell_json(['ok'=>false,'message'=>'Enter a valid email address.'], 422);
try {
    $pdo = fitwell_pdo();
    $stmt = $pdo->prepare("SELECT id, full_name FROM users WHERE email = :email AND account_status = 'active' LIMIT 1");
    $stmt->execute([':email'=>$email]);
    $account = $stmt->fetch();
    if ($account) {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :uid OR expires_at < NOW()')->execute([':uid'=>(int)$account['id']]);
        $insert = $pdo->prepare('INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (:uid,:hash,DATE_ADD(NOW(), INTERVAL 30 MINUTE))');
        $insert->execute([':uid'=>(int)$account['id'], ':hash'=>$hash]);
        try { fitwell_send_password_reset_email($email, (string)$account['full_name'], $token); }
        catch (Throwable $mailError) {
            $pdo->prepare('DELETE FROM password_reset_tokens WHERE token_hash = :hash')->execute([':hash'=>$hash]);
            error_log('[FitWell password reset mail] '.$mailError->getMessage());
            fitwell_json(['ok'=>false,'message'=>'The reset email could not be sent. Check config/mail.php and your Gmail App Password.'], 500);
        }
    }
    fitwell_json(['ok'=>true,'message'=>'If an active account matches that email, a password reset link has been sent. Check your inbox.']);
} catch (Throwable $e) { fitwell_safe_db_error($e); }
