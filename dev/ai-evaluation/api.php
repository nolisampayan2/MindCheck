<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__.'/lib.php';
enforceDevelopmentIsolation();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['error'=>'POST required.']); exit; }
$input = json_decode(file_get_contents('php://input') ?: '',true);
$journal = is_array($input) ? trim((string)($input['journal'] ?? '')) : '';
$caseId = is_array($input) && is_string($input['case_id'] ?? null) ? $input['case_id'] : null;
$caseSet = is_array($input) && ($input['case_set'] ?? null) === 'blind' ? 'blind' : 'original';
$retryCount = is_array($input) ? min(2,max(0,(int)($input['retry_count'] ?? 0))) : 0;
if ($journal === '' || mb_strlen($journal) > 5000) { http_response_code(422); echo json_encode(['error'=>'Journal text must contain 1–5000 characters.']); exit; }
$expected = null; $metadata = null;
if ($caseId !== null) {
    $caseFile = $caseSet === 'blind' ? __DIR__.'/blind_cases.php' : __DIR__.'/cases.php';
    foreach (require $caseFile as $case) if ($case['id'] === $caseId && hash_equals($case['text'],$journal)) { $expected=$case['emotion']; $metadata=['evaluation_set'=>$caseSet,'case_id'=>$case['id'],'language'=>$case['language'],'tags'=>$case['tags'],'reviewer_notes'=>$case['notes']]; break; }
}
try {
    $result = callGroq($journal); $outcome = classifyOutcome($expected,$result);
    $error = $outcome === 'ERROR' ? ['type'=>'SCHEMA_VALIDATION_ERROR','message'=>'AI response failed local contract validation.','provider_status'=>null] : null;
    $record = ['timestamp'=>gmdate('c'),'model'=>GROQ_MODEL,'case'=>$metadata,'journal'=>$journal,'expected_emotion'=>$expected,'output'=>$result['output'],'classification_result'=>$outcome,'validation'=>$result['validation'],'provider_error'=>$error,'retry_count'=>$retryCount,'latency_ms'=>$result['latency_ms']];
    recordResult($record); echo json_encode($record,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
} catch (EvaluationException $e) {
    $record=['timestamp'=>gmdate('c'),'model'=>GROQ_MODEL,'case'=>$metadata,'journal'=>$journal,'expected_emotion'=>$expected,'output'=>null,'classification_result'=>'ERROR','validation'=>['valid'=>false,'errors'=>[]],'provider_error'=>['type'=>$e->errorType,'message'=>$e->getMessage(),'provider_status'=>$e->providerStatus],'retry_count'=>$retryCount,'latency_ms'=>$e->latencyMs];
    recordResult($record); http_response_code($e->providerStatus === 429 ? 429 : 502); echo json_encode(['error_type'=>$e->errorType,'message'=>$e->getMessage(),'retry_after_seconds'=>$e->retryAfterSeconds,'record'=>$record],JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $record=['timestamp'=>gmdate('c'),'model'=>GROQ_MODEL,'case'=>$metadata,'journal'=>$journal,'expected_emotion'=>$expected,'output'=>null,'classification_result'=>'ERROR','validation'=>['valid'=>false,'errors'=>[]],'provider_error'=>['type'=>'PROVIDER_ERROR','message'=>'Evaluation request failed.','provider_status'=>null],'retry_count'=>$retryCount,'latency_ms'=>null];
    try { recordResult($record); } catch (Throwable $ignored) {} http_response_code(502); echo json_encode(['error_type'=>'PROVIDER_ERROR','message'=>'Evaluation request failed.','record'=>$record]);
}
