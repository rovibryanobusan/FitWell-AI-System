<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';

$coach = fitwell_require_coach();
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$actionableTypes = "'recommendation','nutrition_guidance','hydration_guidance'";

if ($method === 'GET') {
    try {
        $pdo = fitwell_pdo();
        $coachId = (int)$coach['id'];
        $baseJoin = " FROM ai_insights ai
            INNER JOIN users u ON u.id = ai.user_id
                AND u.role = 'fitness_user' AND u.account_status = 'active'
            INNER JOIN coach_client_assignments cca ON cca.client_id = ai.user_id
                AND cca.coach_id = :coach_id AND cca.status = 'active'
            WHERE ai.insight_type IN ($actionableTypes) ";
        $pendingStmt = $pdo->prepare(
            "SELECT ai.id, ai.user_id AS client_id, u.full_name AS client_name,
                    u.email AS client_email, ai.insight_type, ai.title, ai.content,
                    ai.review_status, ai.created_at, ai.reviewed_at
             $baseJoin AND ai.review_status = 'pending_review'
             ORDER BY ai.created_at ASC, ai.id ASC LIMIT 100"
        );
        $pendingStmt->execute([':coach_id'=>$coachId]);
        $pending = $pendingStmt->fetchAll();

        $publishedStmt = $pdo->prepare(
            "SELECT ai.id, ai.user_id AS client_id, u.full_name AS client_name,
                    u.email AS client_email, ai.insight_type, ai.title, ai.content,
                    ai.review_status, ai.created_at, ai.reviewed_at
             $baseJoin AND ai.review_status IN ('not_required','approved')
               AND ai.id = (
                 SELECT MAX(latest_ai.id) FROM ai_insights latest_ai
                 WHERE latest_ai.user_id = ai.user_id
                   AND latest_ai.insight_type = ai.insight_type
                   AND latest_ai.review_status IN ('not_required','approved')
               )
             ORDER BY ai.created_at DESC, ai.id DESC LIMIT 100"
        );
        $publishedStmt->execute([':coach_id'=>$coachId]);
        $published = $publishedStmt->fetchAll();
        foreach ([$pending,$published] as &$items) {
            foreach ($items as &$item) {
                $item['id']=(int)$item['id']; $item['client_id']=(int)$item['client_id'];
            }
            unset($item);
        }
        unset($items);
        fitwell_json(['ok'=>true,'pending'=>$pending,'published'=>$published,
            'counts'=>['pending'=>count($pending),'published'=>count($published)]]);
    } catch (Throwable $e) { fitwell_safe_db_error($e); }
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    fitwell_json(['ok'=>false,'message'=>'Use GET to list recommendations or POST to review one.'],405);
}
fitwell_require_post();
fitwell_require_coach_csrf();
$id=filter_var($_POST['recommendation_id']??null,FILTER_VALIDATE_INT);
$action=trim((string)($_POST['action']??''));
$title=trim((string)($_POST['title']??''));
$content=trim((string)($_POST['content']??''));
if (!$id || $id<1) fitwell_json(['ok'=>false,'message'=>'Choose a valid recommendation.'],422);
if (in_array($action,['approve','reject','update_pending','update'],true)===false)
    fitwell_json(['ok'=>false,'message'=>'Unsupported recommendation action.'],422);
if (in_array($action,['update_pending','update'],true)) {
    if (mb_strlen($title)<3 || mb_strlen($title)>180) fitwell_json(['ok'=>false,'message'=>'Title must be 3–180 characters.'],422);
    if (mb_strlen($content)<20 || mb_strlen($content)>8000) fitwell_json(['ok'=>false,'message'=>'Details must be 20–8,000 characters.'],422);
}
try {
    $pdo=fitwell_pdo(); $coachId=(int)$coach['id']; $pdo->beginTransaction();
    $find=$pdo->prepare(
        "SELECT ai.id, ai.user_id, ai.insight_type, ai.title, ai.content, ai.review_status
         FROM ai_insights ai
         INNER JOIN users u ON u.id=ai.user_id AND u.role='fitness_user' AND u.account_status='active'
         INNER JOIN coach_client_assignments cca ON cca.client_id=ai.user_id
            AND cca.coach_id=:coach_id AND cca.status='active'
         WHERE ai.id=:id AND ai.insight_type IN ($actionableTypes)
         LIMIT 1 FOR UPDATE"
    );
    $find->execute([':coach_id'=>$coachId,':id'=>$id]); $current=$find->fetch();
    if (!$current) { $pdo->rollBack(); fitwell_json(['ok'=>false,'message'=>'Recommendation not found under your active client assignments.'],404); }
    $status=(string)$current['review_status'];
    if ($action==='approve' && $status!=='pending_review') {
        $pdo->rollBack(); fitwell_json(['ok'=>false,'message'=>'Only pending recommendations can be approved.'],409);
    }
    if ($action==='reject' && $status!=='pending_review') {
        $pdo->rollBack(); fitwell_json(['ok'=>false,'message'=>'Only pending recommendations can be rejected.'],409);
    }
    if ($action==='update_pending' && $status!=='pending_review') {
        $pdo->rollBack(); fitwell_json(['ok'=>false,'message'=>'This recommendation is no longer awaiting review.'],409);
    }
    if ($action==='update' && !in_array($status,['approved','not_required'],true)) {
        $pdo->rollBack(); fitwell_json(['ok'=>false,'message'=>'Only published recommendations can be edited here.'],409);
    }
    $oldTitle=(string)$current['title']; $oldContent=(string)$current['content'];
    $newTitle=$action==='approve' || $action==='reject' ? $oldTitle : $title;
    $newContent=$action==='approve' || $action==='reject' ? $oldContent : $content;
    $historyAction=match($action) {
        'approve'=>'approved', 'reject'=>'dismissed', 'update_pending','update'=>'edited'
    };
    $history=$pdo->prepare(
        "INSERT INTO ai_insight_review_history
         (insight_id,coach_id,action,previous_title,previous_content,new_title,new_content)
         VALUES (:insight_id,:coach_id,:action,:pt,:pc,:nt,:nc)"
    );
    $history->execute([':insight_id'=>$id,':coach_id'=>$coachId,':action'=>$historyAction,
        ':pt'=>$oldTitle,':pc'=>$oldContent,':nt'=>$newTitle,':nc'=>$newContent]);

    if ($action==='approve') {
        // Only retire the prior published item after the coach approves its replacement.
        $retire=$pdo->prepare(
            "UPDATE ai_insights SET review_status='superseded'
             WHERE user_id=:uid AND insight_type=:type AND id<>:id
               AND review_status IN ('approved','not_required')"
        );
        $retire->execute([':uid'=>(int)$current['user_id'],':type'=>$current['insight_type'],':id'=>$id]);
        $update=$pdo->prepare("UPDATE ai_insights SET review_status='approved',reviewed_by=:coach_id,reviewed_at=CURRENT_TIMESTAMP WHERE id=:id AND review_status='pending_review'");
        $update->execute([':coach_id'=>$coachId,':id'=>$id]);
        $message='Recommendation approved and published to the client.';
    } elseif ($action==='reject') {
        $update=$pdo->prepare("UPDATE ai_insights SET review_status='dismissed',reviewed_by=:coach_id,reviewed_at=CURRENT_TIMESTAMP WHERE id=:id AND review_status='pending_review'");
        $update->execute([':coach_id'=>$coachId,':id'=>$id]);
        $message='Recommendation rejected. It will not be shown to the client.';
    } else {
        $nextStatus=$action==='update_pending'?'pending_review':'not_required';
        $update=$pdo->prepare("UPDATE ai_insights SET title=:title,content=:content,review_status=:status,reviewed_by=:coach_id,reviewed_at=CURRENT_TIMESTAMP WHERE id=:id");
        $update->execute([':title'=>$newTitle,':content'=>$newContent,':status'=>$nextStatus,':coach_id'=>$coachId,':id'=>$id]);
        $message=$action==='update_pending'?'Changes saved. Recommendation remains pending approval.':'Published recommendation updated.';
    }
    $pdo->commit();
    fitwell_json(['ok'=>true,'message'=>$message]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    fitwell_safe_db_error($e);
}
