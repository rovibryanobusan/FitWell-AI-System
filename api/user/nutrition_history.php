<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$user = fitwell_require_user();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    fitwell_json(['ok' => false, 'message' => 'Use GET to retrieve nutrition history.'], 405);
}
$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));
$validDate = static function (string $value): bool {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value;
};
if ($from === '' || !$validDate($from)) $from = (new DateTimeImmutable('today -29 days'))->format('Y-m-d');
if ($to === '' || !$validDate($to)) $to = (new DateTimeImmutable('today'))->format('Y-m-d');
if ($from > $to) fitwell_json(['ok' => false, 'message' => 'Start date must be on or before end date.'], 422);
try {
    $pdo = fitwell_pdo();
    $uid = (int)$user['id'];
    $meals = $pdo->prepare('SELECT id, logged_at AS entry_date, meal_type AS category, food_name AS title, serving_size, calories, protein_g, carbohydrates_g, fats_g, NULL AS amount_ml, \'meal\' AS entry_type FROM nutrition_logs WHERE user_id = :uid AND DATE(logged_at) BETWEEN :from_date AND :to_date');
    $meals->execute([':uid' => $uid, ':from_date' => $from, ':to_date' => $to]);
    $water = $pdo->prepare('SELECT id, consumed_at AS entry_date, \'hydration\' AS category, \'Water intake\' AS title, NULL AS serving_size, NULL AS calories, NULL AS protein_g, NULL AS carbohydrates_g, NULL AS fats_g, amount_ml, \'water\' AS entry_type FROM water_logs WHERE user_id = :uid AND DATE(consumed_at) BETWEEN :from_date AND :to_date');
    $water->execute([':uid' => $uid, ':from_date' => $from, ':to_date' => $to]);
    $entries = array_merge($meals->fetchAll(), $water->fetchAll());
    usort($entries, static fn($a, $b) => strcmp((string)$b['entry_date'], (string)$a['entry_date']) ?: ((int)$b['id'] <=> (int)$a['id']));
    fitwell_json(['ok' => true, 'from' => $from, 'to' => $to, 'entries' => array_slice($entries, 0, 300), 'total' => count($entries)]);
} catch (Throwable $e) { fitwell_safe_db_error($e); }
