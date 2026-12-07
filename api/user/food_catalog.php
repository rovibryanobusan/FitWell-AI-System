<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { header('Allow: GET'); fitwell_json(['ok'=>false,'message'=>'Use GET for the food catalog.'],405); }
$user=fitwell_require_user();
try {
    $pdo=fitwell_pdo();
    $stmt=$pdo->query('SELECT id,food_name,serving_size,category,calories,protein_g,carbohydrates_g,fats_g FROM nutrition_food_catalog WHERE is_active=1 ORDER BY food_name LIMIT 500');
    fitwell_json(['ok'=>true,'foods'=>$stmt->fetchAll()]);
} catch (Throwable $e) { fitwell_safe_db_error($e); }
