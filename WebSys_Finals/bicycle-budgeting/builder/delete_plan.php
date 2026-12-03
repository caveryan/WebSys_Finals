<?php
require_once __DIR__ . '/../includes/functions.php';
require_login(true);
header('Content-Type: application/json; charset=utf-8');

function delete_reply($data, $status = 200)
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') delete_reply(['success'=>false,'message'=>'Invalid request method.'],405);
$data = json_decode(file_get_contents('php://input'),true);
if (!is_array($data) || !verify_csrf_token(isset($data['csrfToken']) ? $data['csrfToken'] : null)) delete_reply(['success'=>false,'message'=>'Session expired or invalid request.'],403);
$projectId=(int)(isset($data['projectId']) ? $data['projectId'] : 0); $userId=current_user_id();
if ($projectId<1) delete_reply(['success'=>false,'message'=>'Invalid build plan.'],422);
$pdo=require __DIR__.'/../config/database.php';
ensure_savings_budget_schema($pdo);
ensure_build_plan_history_schema($pdo);
try {
    $pdo->beginTransaction();
    $stmt=$pdo->prepare('SELECT bicycle_id,project_name,budget_amount FROM projects WHERE project_id=? AND user_id=? FOR UPDATE');
    $stmt->execute([$projectId,$userId]); $project=$stmt->fetch();
    if (!$project) { $pdo->rollBack(); delete_reply(['success'=>false,'message'=>'Build plan not found.'],404); }
    $bicycleId=(int)(isset($project['bicycle_id']) ? $project['bicycle_id'] : 0);
    record_build_plan_history($pdo,$userId,$projectId,'deleted',$project['project_name'],'Bike plan deleted from the Bicycle Builder.',null,(float)$project['budget_amount'],null);
    $stmt=$pdo->prepare('DELETE FROM projects WHERE project_id=? AND user_id=?'); $stmt->execute([$projectId,$userId]);
    if ($bicycleId>0) {
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM projects WHERE bicycle_id=?'); $stmt->execute([$bicycleId]);
        if ((int)$stmt->fetchColumn()===0) { $stmt=$pdo->prepare('DELETE FROM bicycles WHERE bicycle_id=? AND user_id=?'); $stmt->execute([$bicycleId,$userId]); }
    }
    $pdo->commit(); delete_reply(['success'=>true,'message'=>'Build plan deleted.']);
} catch(Exception $error) {
    if($pdo->inTransaction()) $pdo->rollBack();
    error_log('Builder delete: '.$error->getMessage());
    delete_reply(['success'=>false,'message'=>'Unable to delete this plan.'],500);
}
