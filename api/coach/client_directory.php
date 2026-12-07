<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    fitwell_json(['ok' => false, 'message' => 'Use GET for this endpoint.'], 405);
}
$coach = fitwell_require_coach();
try {
    $pdo = fitwell_pdo();
    $stmt = $pdo->prepare("SELECT u.id AS client_id, u.full_name, u.email,
            fp.fitness_goal, fp.activity_level,
            COALESCE((SELECT cca.status FROM coach_client_assignments cca
                WHERE cca.coach_id = :coach_id AND cca.client_id = u.id
                ORDER BY CASE cca.status WHEN 'active' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END,
                         cca.updated_at DESC, cca.id DESC LIMIT 1), 'none') AS assignment_status
        FROM users u
        LEFT JOIN fitness_profiles fp ON fp.user_id = u.id
        WHERE u.role = 'fitness_user' AND u.account_status = 'active'
        ORDER BY u.full_name ASC
        LIMIT 500");
    $stmt->execute([':coach_id' => (int)$coach['id']]);
    $clients = $stmt->fetchAll();
    foreach ($clients as &$client) {
        $client['client_id'] = (int)$client['client_id'];
    }
    unset($client);
    fitwell_json(['ok' => true, 'clients' => $clients]);
} catch (Throwable $e) {
    fitwell_safe_db_error($e);
}
