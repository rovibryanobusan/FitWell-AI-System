<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed.');
}
fitwell_require_admin();
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(400); exit('Invalid application ID.'); }
try {
    $pdo = fitwell_pdo();
    $stmt = $pdo->prepare('SELECT credential_document_path FROM coach_verifications WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int)$id]);
    $relative = $stmt->fetchColumn();
    if (!$relative || !is_string($relative) || !str_starts_with($relative, 'private_uploads/coach_credentials/')) {
        http_response_code(404); exit('Credential document not found.');
    }
    if (str_contains($relative, '..') || str_contains($relative, "\\")) {
        http_response_code(400); exit('Invalid credential path.');
    }
    $projectRoot = dirname(__DIR__, 2);
    $allowedRoot = realpath($projectRoot . DIRECTORY_SEPARATOR . 'private_uploads' . DIRECTORY_SEPARATOR . 'coach_credentials');
    $absolutePath = realpath($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative));
    if (!$allowedRoot || !$absolutePath || !is_file($absolutePath) || !str_starts_with($absolutePath, $allowedRoot . DIRECTORY_SEPARATOR)) {
        http_response_code(404); exit('Credential document is unavailable.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($absolutePath);
    $allowedMimes = ['application/pdf', 'image/jpeg', 'image/png'];
    if (!in_array($mime, $allowedMimes, true)) { http_response_code(415); exit('This credential file type cannot be previewed.'); }
    $extension = $mime === 'application/pdf' ? 'pdf' : ($mime === 'image/png' ? 'png' : 'jpg');
    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="coach-credential.' . $extension . '"');
    header('Content-Length: ' . (string)filesize($absolutePath));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    readfile($absolutePath);
    exit;
} catch (Throwable $e) {
    error_log('[FitWell credential preview] ' . $e->getMessage());
    http_response_code(500); exit('Could not open the credential document.');
}
