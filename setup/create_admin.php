<?php
declare(strict_types=1);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('session.use_strict_mode', '1');

$allowedLocalAddresses = ['127.0.0.1', '::1'];
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', $allowedLocalAddresses, true)) {
    http_response_code(403);
    exit('This setup page is available only from the local computer.');
}

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$isHttps,'httponly'=>true,'samesite'=>'Lax']);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/../config/database.php';

$error = '';
$success = '';
$hasAdmin = false;
try {
    $pdo = fitwell_pdo();
    $hasAdmin = (bool)$pdo->query("SELECT EXISTS(SELECT 1 FROM users WHERE role='admin')")->fetchColumn();
} catch (Throwable $e) {
    error_log('[FitWell create admin] ' . $e->getMessage());
    $error = 'Could not connect to fitwell_db. Ensure MySQL is running and review config/database.php.';
}
if (empty($_SESSION['admin_setup_csrf'])) {
    $_SESSION['admin_setup_csrf'] = bin2hex(random_bytes(32));
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !$error && !$hasAdmin) {
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals((string)$_SESSION['admin_setup_csrf'], $token)) {
        $error = 'The form expired. Refresh this page and try again.';
    } else {
        $name = trim((string)($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if (strlen($name) < 2 || strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid full name and email address.';
        } elseif (strlen($password) < 12 || strlen($password) > 200) {
            $error = 'For the first admin account, use a password with at least 12 characters.';
        } elseif (!hash_equals($password, $confirm)) {
            $error = 'The passwords do not match.';
        } else {
            try {
                // Recheck in the transaction to reduce the chance of two first admins being created concurrently.
                $pdo->beginTransaction();
                $check = $pdo->query("SELECT id FROM users WHERE role='admin' LIMIT 1 FOR UPDATE")->fetch();
                if ($check) {
                    $pdo->rollBack();
                    $hasAdmin = true;
                } else {
                    $insert = $pdo->prepare("INSERT INTO users (full_name,email,password_hash,role,account_status) VALUES (:name,:email,:hash,'admin','active')");
                    $insert->execute([':name'=>$name, ':email'=>$email, ':hash'=>password_hash($password, PASSWORD_DEFAULT)]);
                    $pdo->commit();
                    $hasAdmin = true;
                    $success = 'The first FitWell administrator account has been created. Save these login details securely, then remove or rename the setup folder after confirming you can log in.';
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('[FitWell create admin] ' . $e->getMessage());
                $error = ($e instanceof PDOException && $e->getCode() === '23000')
                    ? 'That email address is already in use. Choose another email address.'
                    : 'Could not create the admin account. Check the database connection and PHP error log.';
            }
        }
    }
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>FitWell · Initial Admin Setup</title>
<style>
:root{font-family:Arial,sans-serif;color:#15251d;background:#f3f7f4}*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px}.panel{width:min(520px,100%);background:#fff;border:1px solid #dbe7de;border-radius:18px;padding:30px;box-shadow:0 20px 55px #102a1b12}.brand{color:#087849;font-size:22px;font-weight:800;margin-bottom:8px}.sub{color:#64776a;line-height:1.6;font-size:14px}label{display:block;font-size:13px;font-weight:700;margin:15px 0 6px}input{width:100%;height:44px;padding:0 12px;border:1px solid #d8e4dc;border-radius:8px;font-size:14px}button{width:100%;height:46px;background:#087849;color:white;border:0;border-radius:8px;font-weight:700;margin-top:20px;cursor:pointer}.message{padding:12px;border-radius:8px;margin:16px 0;line-height:1.5;font-size:13px;background:#fcecec;color:#a52a32}.success{background:#e8f7ee;color:#16643b}.warning{font-size:12px;color:#87622a;line-height:1.5;margin-top:18px}.back{display:inline-block;color:#087849;margin-top:18px;font-size:13px}
</style></head><body><main class="panel"><div class="brand">FitWell · Admin Setup</div><h1>Create the first administrator</h1><p class="sub">This one-time setup page only works from the local computer. It is disabled after an admin account exists.</p>
<?php if ($error): ?><div class="message"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
<?php if ($success): ?><div class="message success"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div><a class="back" href="../">Open FitWell website</a>
<?php elseif ($hasAdmin): ?><div class="message success">An administrator account already exists. First-admin setup is disabled.</div><a class="back" href="../">Open FitWell website</a>
<?php elseif (!$error || ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'): ?><form method="post" autocomplete="off"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['admin_setup_csrf'], ENT_QUOTES, 'UTF-8') ?>"><label for="full_name">Full name</label><input id="full_name" name="full_name" maxlength="120" required><label for="email">Admin email</label><input id="email" type="email" name="email" maxlength="190" required><label for="password">Password (minimum 12 characters)</label><input id="password" type="password" name="password" minlength="12" maxlength="200" required><label for="confirm_password">Confirm password</label><input id="confirm_password" type="password" name="confirm_password" minlength="12" maxlength="200" required><button type="submit">Create first admin account</button></form><?php endif; ?>
<p class="warning">Keep this page local-only. Once you have successfully logged in with the new admin account, delete or rename the <code>setup</code> folder.</p></main></body></html>
