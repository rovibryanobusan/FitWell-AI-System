<?php
declare(strict_types=1);
require_once __DIR__ . '/../_init.php';
require_once __DIR__ . '/../_mail.php';
fitwell_require_post();

// Respect the administrator registration switch when the control-center migration is installed.
try {
    $registrationSetting = fitwell_pdo()->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'registration_enabled' LIMIT 1");
    $registrationSetting->execute();
    if ((string)$registrationSetting->fetchColumn() === '0') {
        fitwell_json(['ok' => false, 'message' => 'New registrations are temporarily disabled by the FitWell administrator.'], 403);
    }
} catch (Throwable $ignored) {
    // Older installations without the optional settings table keep the existing registration behavior.
}

$kind = fitwell_text($_POST['kind'] ?? '', 20);
$fullName = fitwell_text($_POST['fullName'] ?? '', 120);
$email = strtolower(fitwell_text($_POST['email'] ?? '', 190));
$password = (string)($_POST['password'] ?? '');
$confirmPassword = (string)($_POST['confirmPassword'] ?? '');

if (!in_array($kind, ['user', 'coach'], true)) {
    fitwell_json(['ok' => false, 'message' => 'Choose a valid account type.'], 422);
}
if ($fullName === '' || strlen($fullName) < 2) {
    fitwell_json(['ok' => false, 'message' => 'Enter your full name.'], 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fitwell_json(['ok' => false, 'message' => 'Enter a valid email address.'], 422);
}
if (strlen($password) < 8 || strlen($password) > 200) {
    fitwell_json(['ok' => false, 'message' => 'Your password must be at least 8 characters long.'], 422);
}
if (!hash_equals($password, $confirmPassword)) {
    fitwell_json(['ok' => false, 'message' => 'The passwords do not match.'], 422);
}

/*
 * Fitness-user eligibility fields.
 * Coaches do not need DOB/sex for their existing credential-registration flow.
 */
$birthDate = null;
$sex = null;

if ($kind === 'user') {
    $birthDateInput = trim((string)($_POST['birthDate'] ?? ''));
    $sexInput = strtolower(trim((string)($_POST['sex'] ?? '')));

    if ($birthDateInput === '') {
        fitwell_json(['ok' => false, 'message' => 'Enter your date of birth.'], 422);
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDateInput);
    $dateErrors = DateTimeImmutable::getLastErrors();

    if (
        !$date ||
        ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) ||
        $date->format('Y-m-d') !== $birthDateInput
    ) {
        fitwell_json(['ok' => false, 'message' => 'Enter a valid date of birth.'], 422);
    }

    $today = new DateTimeImmutable('today');
    if ($date > $today) {
        fitwell_json(['ok' => false, 'message' => 'Date of birth cannot be in the future.'], 422);
    }

    $age = $date->diff($today)->y;
    if ($age < 18 || $age > 30) {
        fitwell_json(['ok' => false, 'message' => 'FitWell registration is available only to users aged 18 to 30.'], 422);
    }

    if (!in_array($sexInput, ['male', 'female'], true)) {
        fitwell_json(['ok' => false, 'message' => 'Choose your sex to calculate nutrition estimates.'], 422);
    }

    $birthDate = $date->format('Y-m-d');
    $sex = $sexInput;
}

$goal = '';
$activityMap = [
    'Beginner / low activity' => 'lightly_active',
    'Moderately active' => 'moderately_active',
    'Very active' => 'very_active',
];

$activity = null;
$specialty = null;
$credentialName = null;
$credentialNumber = null;
$credentialIssuer = null;
$storedRelativePath = null;
$storedAbsolutePath = null;

if ($kind === 'user') {
    $goal = fitwell_text($_POST['goal'] ?? '', 255);
    $activityInput = fitwell_text($_POST['activityLevel'] ?? '', 80);
    if ($goal === '' || !isset($activityMap[$activityInput])) {
        fitwell_json(['ok' => false, 'message' => 'Choose a fitness goal and activity level.'], 422);
    }
    $activity = $activityMap[$activityInput];
} else {
    $specialty = fitwell_text($_POST['specialty'] ?? '', 120);
    $credentialName = fitwell_text($_POST['credentialName'] ?? '', 180);
    $credentialNumber = fitwell_text($_POST['credentialNumber'] ?? '', 120);
    $credentialIssuer = fitwell_text($_POST['credentialIssuer'] ?? '', 180);
    if ($specialty === '' || $credentialName === '' || $credentialNumber === '' || $credentialIssuer === '') {
        fitwell_json(['ok' => false, 'message' => 'Complete all coach credential fields.'], 422);
    }

    $file = $_FILES['credentialFile'] ?? null;
    if (!$file || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        fitwell_json(['ok' => false, 'message' => 'Upload your credential document (PDF, PNG, or JPG).'], 422);
    }
    if (!is_uploaded_file($file['tmp_name']) || (int)$file['size'] <= 0 || (int)$file['size'] > 8 * 1024 * 1024) {
        fitwell_json(['ok' => false, 'message' => 'The document must be a valid upload and no larger than 8 MB.'], 422);
    }

    $originalName = (string)($file['name'] ?? 'credential');
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'pdf' => 'application/pdf',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
    ];
    if (!isset($allowed[$extension]) || $allowed[$extension] !== $mime) {
        fitwell_json(['ok' => false, 'message' => 'The document type could not be verified. Choose a valid PDF, PNG, or JPG.'], 422);
    }

    $uploadDir = dirname(__DIR__, 2) . '/private_uploads/coach_credentials';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0750, true) && !is_dir($uploadDir)) {
        fitwell_json(['ok' => false, 'message' => 'The private upload folder could not be created.'], 500);
    }
    $randomName = bin2hex(random_bytes(20)) . '.' . $extension;
    $storedAbsolutePath = $uploadDir . '/' . $randomName;
    $storedRelativePath = 'private_uploads/coach_credentials/' . $randomName;
}

$pdo = null;
try {
    $pdo = fitwell_pdo();
    $pdo->beginTransaction();

    if ($kind === 'user') {
        $stmt = $pdo->prepare(
            'INSERT INTO users (full_name, birth_date, sex, email, password_hash, role, account_status)
             VALUES (:name, :birth_date, :sex, :email, :password_hash, :role, \'active\')'
        );
        $stmt->execute([
            ':name' => $fullName,
            ':birth_date' => $birthDate,
            ':sex' => $sex,
            ':email' => $email,
            ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ':role' => 'fitness_user',
        ]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, account_status)
             VALUES (:name, :email, :password_hash, :role, \'active\')'
        );
        $stmt->execute([
            ':name' => $fullName,
            ':email' => $email,
            ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ':role' => 'coach',
        ]);
    }

    $userId = (int)$pdo->lastInsertId();

    $verificationToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $verificationToken);
    $tokenStmt = $pdo->prepare('INSERT INTO email_verification_tokens (user_id, token_hash, expires_at) VALUES (:uid, :hash, DATE_ADD(NOW(), INTERVAL 30 MINUTE))');
    $tokenStmt->execute([':uid' => $userId, ':hash' => $tokenHash]);

    if ($kind === 'user') {
        $profile = $pdo->prepare(
            'INSERT INTO fitness_profiles (user_id, fitness_goal, activity_level)
             VALUES (:user_id, :goal, :activity)'
        );
        $profile->execute([
            ':user_id' => $userId,
            ':goal' => $goal,
            ':activity' => $activity,
        ]);
    } else {
        if (!move_uploaded_file($_FILES['credentialFile']['tmp_name'], $storedAbsolutePath)) {
            throw new RuntimeException('Unable to store the credential upload.');
        }
        @chmod($storedAbsolutePath, 0640);

        $verification = $pdo->prepare(
            'INSERT INTO coach_verifications
             (user_id, specialization, credential_name, credential_number, issuing_organization, credential_document_path, status)
             VALUES (:user_id, :specialization, :credential_name, :credential_number, :issuer, :document_path, \'pending\')'
        );
        $verification->execute([
            ':user_id' => $userId,
            ':specialization' => $specialty,
            ':credential_name' => $credentialName,
            ':credential_number' => $credentialNumber,
            ':issuer' => $credentialIssuer,
            ':document_path' => $storedRelativePath,
        ]);
    }

    $pdo->commit();

    $mailSent = false;
    try {
        fitwell_send_verification_email($email, $fullName, $verificationToken);
        $mailSent = true;
    } catch (Throwable $mailError) {
        error_log('[FitWell mail] ' . $mailError->getMessage());
    }

    fitwell_json([
        'ok' => true,
        'message' => $mailSent
            ? 'Your account was created. We sent a verification link to ' . $email . '. Verify your email before logging in.'
            : 'Your account was created, but the verification email could not be sent. Use Resend verification after configuring Gmail SMTP.',
        'verificationEmailSent' => $mailSent,
        'email' => $email,
        'role' => $kind === 'coach' ? 'coach' : 'fitness_user',
        'verificationStatus' => $kind === 'coach' ? 'pending' : null,
    ], 201);
} catch (PDOException $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($storedAbsolutePath && is_file($storedAbsolutePath)) {
        @unlink($storedAbsolutePath);
    }
    if ($e->getCode() === '23000') {
        fitwell_json(['ok' => false, 'message' => 'An account with this email address already exists. Please log in or use a different email.'], 409);
    }
    fitwell_safe_db_error($e);
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($storedAbsolutePath && is_file($storedAbsolutePath)) {
        @unlink($storedAbsolutePath);
    }
    fitwell_safe_db_error($e);
}
