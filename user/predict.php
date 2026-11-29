<?php
/* JSON endpoint: suggest an expense category from a description.
 * POST description=...&csrf_token=...   ->   {"ok":true,"category":"Food","confidence":0.81,"model_version":"..."}
 * "category" is null when the model is not confident enough or ML is unavailable;
 * the page then falls back to its keyword matcher.
 */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/ml.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function predict_reply($status, array $body) {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') predict_reply(405, ['ok' => false, 'error' => 'method']);
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'user') predict_reply(401, ['ok' => false, 'error' => 'login']);
if (!is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) predict_reply(403, ['ok' => false, 'error' => 'csrf']);

if (time() - (int)($_SESSION['last_activity'] ?? 0) > SESSION_IDLE_SECONDS) predict_reply(401, ['ok' => false, 'error' => 'login']);
$_SESSION['last_activity'] = time();

// Re-check that the account is still active
$st = $pdo->prepare("SELECT status FROM users WHERE id = ?");
$st->execute([$_SESSION['user_id']]);
if ($st->fetchColumn() !== 'active') predict_reply(401, ['ok' => false, 'error' => 'login']);

// Simple per-session throttle: at most one prediction every 400 ms
$now = microtime(true);
if ($now - (float)($_SESSION['predict_last'] ?? 0) < 0.4) predict_reply(429, ['ok' => false, 'error' => 'slow_down']);
$_SESSION['predict_last'] = $now;
session_write_close(); // do not keep the session locked while Python runs

$description = is_string($_POST['description'] ?? null) ? trim($_POST['description']) : '';
if ($description === '' || mb_strlen($description) > 255) predict_reply(200, ['ok' => true, 'category' => null]);

$res = ml_predict_category($description);
if (!$res) predict_reply(200, ['ok' => true, 'category' => null, 'unavailable' => true]);

predict_reply(200, [
    'ok'            => true,
    'category'      => $res['suggest'] ? $res['category'] : null,
    'confidence'    => $res['confidence'],
    'model_version' => $res['model_version'],
]);
