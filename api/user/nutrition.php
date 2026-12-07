<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
fitwell_require_post();
$user=fitwell_require_user(); fitwell_require_user_csrf();
$meal=fitwell_text($_POST['meal_type']??'other',20); $food=fitwell_text($_POST['food_name']??'',180); $serving=fitwell_text($_POST['serving_size']??'',100); $notes=fitwell_text($_POST['notes']??'',2000);
if(!in_array($meal,['breakfast','lunch','dinner','snack','other'],true))fitwell_json(['ok'=>false,'message'=>'Choose a valid meal type.'],422);
if($food==='')fitwell_json(['ok'=>false,'message'=>'Enter the food or meal name.'],422);
$fields=[]; foreach(['calories'=>0,'protein_g'=>0,'carbohydrates_g'=>0,'fats_g'=>0] as $key=>$min){$raw=trim((string)($_POST[$key]??''));$fields[$key]=null;if($raw!==''){$n=fitwell_nullable_number($raw,0,100000);if($n===null)fitwell_json(['ok'=>false,'message'=>'Nutrition values must be valid non-negative numbers.'],422);$fields[$key]=$n;}}
try{$pdo=fitwell_pdo();$stmt=$pdo->prepare('INSERT INTO nutrition_logs (user_id,meal_type,food_name,serving_size,calories,protein_g,carbohydrates_g,fats_g,notes) VALUES (:uid,:meal,:food,:serving,:calories,:protein,:carbs,:fats,:notes)');$stmt->execute([':uid'=>(int)$user['id'],':meal'=>$meal,':food'=>$food,':serving'=>$serving!==''?$serving:null,':calories'=>$fields['calories'],':protein'=>$fields['protein_g'],':carbs'=>$fields['carbohydrates_g'],':fats'=>$fields['fats_g'],':notes'=>$notes!==''?$notes:null]);fitwell_json(['ok'=>true,'message'=>'Nutrition record added.','id'=>(int)$pdo->lastInsertId()],201);}catch(Throwable $e){fitwell_safe_db_error($e);}
