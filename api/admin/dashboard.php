<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    fitwell_json(['ok' => false, 'message' => 'Use GET for this endpoint.'], 405);
}
fitwell_require_admin();
try {
    $pdo = fitwell_pdo();
    $counts = ['pending' => 0, 'needs_info' => 0, 'verified' => 0, 'rejected' => 0];
    foreach ($pdo->query('SELECT status, COUNT(*) AS total FROM coach_verifications GROUP BY status') as $row) {
        if (array_key_exists($row['status'], $counts)) $counts[$row['status']] = (int)$row['total'];
    }
    $q = trim((string)($_GET['q'] ?? ''));
    if (strlen($q) > 100) $q = substr($q, 0, 100);
    $status = (string)($_GET['status'] ?? 'all');
    $validStatuses = ['pending', 'needs_info', 'verified', 'rejected'];
    $where = [];
    $params = [];
    if (in_array($status, $validStatuses, true)) {
        $where[] = 'cv.status = :status';
        $params[':status'] = $status;
    }
    if ($q !== '') {
        $where[] = '(u.full_name LIKE :name_q OR u.email LIKE :email_q OR cv.credential_name LIKE :credential_q OR cv.credential_number LIKE :number_q OR cv.issuing_organization LIKE :issuer_q)';
        $like = '%' . $q . '%';
        $params[':name_q'] = $like;
        $params[':email_q'] = $like;
        $params[':credential_q'] = $like;
        $params[':number_q'] = $like;
        $params[':issuer_q'] = $like;
    }
    $sql = 'SELECT cv.id, cv.user_id, u.full_name, u.email, cv.specialization, cv.experience_years, cv.credential_name, cv.credential_number, cv.issuing_organization, cv.status, cv.submitted_at, cv.reviewed_at, cv.review_notes FROM coach_verifications cv INNER JOIN users u ON u.id = cv.user_id';
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= " ORDER BY CASE cv.status WHEN 'pending' THEN 1 WHEN 'needs_info' THEN 2 WHEN 'verified' THEN 3 WHEN 'rejected' THEN 4 ELSE 5 END, cv.submitted_at DESC LIMIT 250";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $applications = $stmt->fetchAll();
    foreach ($applications as &$item) {
        $item['id'] = (int)$item['id'];
        $item['user_id'] = (int)$item['user_id'];
    }
    unset($item);
    fitwell_json(['ok' => true, 'admin' => ['fullName' => $_SESSION['fitwell_user']['full_name']], 'csrfToken' => fitwell_admin_csrf_token(), 'counts' => $counts, 'applications' => $applications]);
} catch (Throwable $e) {
    fitwell_safe_db_error($e);
}
