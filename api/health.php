<?php
declare(strict_types=1);
require_once __DIR__ . '/_init.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    fitwell_json(['ok' => false, 'message' => 'Use GET for this endpoint.'], 405);
}
try {
    $pdo = fitwell_pdo();
    $pdo->query('SELECT 1');
    fitwell_json(['ok' => true, 'message' => 'FitWell API and database connection are ready.']);
} catch (Throwable $e) {
    error_log('[FitWell health] ' . $e->getMessage());
    fitwell_json(['ok' => false, 'message' => 'The API is reachable, but it could not connect to fitwell_db. Check config/database.php and ensure MySQL is running.'], 503);
}
