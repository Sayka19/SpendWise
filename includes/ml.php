<?php
/* Bridge between PHP and the Python ML scripts in /ml.
 *
 * Only the scripts listed in ML_SCRIPTS can be started, input is passed on
 * stdin (never on the command line) and no shell is involved, so user text
 * cannot inject commands.
 *
 * If Python is not found, change ML_PYTHON to the full path of python.exe,
 * e.g. 'C:\\Python312\\python.exe'. Every caller handles a null result.
 */
const ML_PYTHON = 'python';
const ML_SCRIPTS = ['predict_cli.py', 'forecast.py'];

/* At most ML_MAX_PROCESSES Python processes run at once (each loads scikit-learn, which is heavy).
 * $wait=false: return null at once if all slots are busy (callers then use their fallback);
 * $wait=true : queue until a slot is free. */
const ML_MAX_PROCESSES = 2;

function ml_acquire_slot($wait) {
    $deadline = microtime(true) + 20;
    do {
        for ($i = 0; $i < ML_MAX_PROCESSES; $i++) {
            $fh = @fopen(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'spendwise_ml_slot' . $i . '.lock', 'c');
            if ($fh && flock($fh, LOCK_EX | LOCK_NB)) return $fh;
            if ($fh) fclose($fh);
        }
        if (!$wait) return null;
        usleep(100000);
    } while (microtime(true) < $deadline);
    return null;
}

/* Optional fast path: ml/server.py keeps the model in memory (start it with ml/start_ml_service.bat).
 * Returns the decoded JSON, or null when the service is not running / answers badly. */
const ML_SERVICE_PORT = 5055;
const ML_SERVICE_ROUTES = ['predict_cli.py' => '/predict', 'forecast.py' => '/forecast'];

function ml_service_up() {
    $fp = @fsockopen('127.0.0.1', ML_SERVICE_PORT, $errno, $errstr, 0.2);
    if (!$fp) return false;
    fclose($fp);
    return is_file(__DIR__ . '/../ml/service_token.txt');
}

function ml_service_call($script, $body) {
    $route = ML_SERVICE_ROUTES[$script] ?? null;
    $token = is_file(__DIR__ . '/../ml/service_token.txt') ? trim((string)file_get_contents(__DIR__ . '/../ml/service_token.txt')) : '';
    if (!$route || $token === '') return null;
    $fp = @fsockopen('127.0.0.1', ML_SERVICE_PORT, $errno, $errstr, 0.2);
    if (!$fp) return null;
    stream_set_timeout($fp, 10);
    fwrite($fp, "POST $route HTTP/1.1\r\nHost: 127.0.0.1\r\nX-SpendWise-Token: $token\r\nContent-Type: application/octet-stream\r\nContent-Length: " . strlen($body) . "\r\nConnection: close\r\n\r\n" . $body);
    $resp = stream_get_contents($fp);
    fclose($fp);
    if (!is_string($resp) || strpos($resp, "\r\n\r\n") === false) return null;
    [$head, $payload] = explode("\r\n\r\n", $resp, 2);
    if (!preg_match('#^HTTP/1\.[01] 200#', $head)) return null;
    $json = json_decode($payload, true);
    return is_array($json) ? $json : null;
}

/* Starts ml/server.py in the background when it is not running, so nobody has to remember to double-click the .bat file.
 * Windows only, local use. The command is built from constants (no user input) and is tried at most once a minute.
 * The request that triggers it is answered by the slower per-request fallback; later requests use the service. */
function ml_autostart_service() {
    if (stripos(PHP_OS, 'WIN') !== 0 || !function_exists('popen')) return;
    $fp = @fsockopen('127.0.0.1', ML_SERVICE_PORT, $errno, $errstr, 0.2);
    if ($fp) { fclose($fp); return; }                      // already running
    $lock = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'spendwise_ml_autostart.lock';
    if (is_file($lock) && time() - (int)@filemtime($lock) < 60) return;
    @touch($lock);
    $server = realpath(__DIR__ . '/../ml/server.py');
    if (!$server) return;
    $h = @popen('cmd /c start "" /B "' . ML_PYTHON . '" "' . $server . '" >NUL 2>&1 <NUL', 'r');
    if ($h) pclose($h);
}

function ml_run($script, $stdin, $wait = false) {
    if (!in_array($script, ML_SCRIPTS, true)) return null;
    $fast = ml_service_call($script, $stdin);
    if ($fast !== null) return $fast;                      // service answered: no Python process needed
    ml_autostart_service();                                // not running: start it for the next request
    if (!function_exists('proc_open')) return null;
    $slot = ml_acquire_slot($wait);
    if (!$slot) return null;
    try {
        return ml_run_unlocked($script, $stdin);
    } finally {
        flock($slot, LOCK_UN);
        fclose($slot);
    }
}

function ml_run_unlocked($script, $stdin) {
    $dir  = realpath(__DIR__ . '/../ml');
    $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $env  = array_merge(getenv(), ['PYTHONIOENCODING' => 'utf-8', 'PYTHONUTF8' => '1']);
    $proc = @proc_open([ML_PYTHON, $dir . DIRECTORY_SEPARATOR . $script], $spec, $pipes, $dir, $env, ['bypass_shell' => true]);
    if (!is_resource($proc)) return null;
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    if ($code !== 0 || !is_string($out)) return null;
    $json = json_decode(trim($out), true);
    return is_array($json) ? $json : null;
}

/* Suggest a category for an expense description. Returns the script's array or null. */
function ml_predict_category($description) {
    $description = trim((string)$description);
    if ($description === '' || mb_strlen($description) > 255) return null;
    $res = ml_run('predict_cli.py', $description);
    return ($res && !empty($res['ok'])) ? $res : null;
}

/* Predict next month's expenses from [['2026-06', 1200.5], ...] (completed months, oldest first). */
function ml_forecast(array $months, ?string $target = null) {
    $res = ml_run('forecast.py', json_encode(['months' => array_values($months), 'target_month' => $target]), true);
    return ($res && !empty($res['ok'])) ? $res : null;
}

/* Verify submitted prediction against the current server model. Only opt-in
 * expenses with a supported system category may be linked for future training. */
function ml_log_feedback($pdo, $uid, $final_name, $expense_id = 0, $description = '') {
    $pred = $_POST['ml_predicted'] ?? '';
    $ver = $_POST['ml_version'] ?? '';
    if (!is_string($pred) || !is_string($ver) || $pred === '' || $final_name === '' || !$expense_id) return;
    try {
        $actual = ml_predict_category($description);
        if (!$actual || empty($actual['suggest']) || ($actual['category'] ?? '') !== $pred || ($actual['model_version'] ?? '') !== $ver) return;
        $conf = $actual['confidence'] ?? null;
        if (!is_numeric($conf) || $conf < 0 || $conf > 1 || !preg_match('/^[A-Za-z0-9._-]{1,50}$/', $ver)) return;
        $link = null;
        $info = ml_model_info();
        if (($_POST['ml_training_consent'] ?? '') === '1' && in_array($final_name, $info['classes'] ?? [], true)) {
            $st = $pdo->prepare("SELECT e.id FROM expenses e JOIN categories c ON c.id=e.category_id WHERE e.id=? AND e.user_id=? AND c.user_id IS NULL AND c.type='expense' AND c.name=?");
            $st->execute([$expense_id, $uid, $final_name]);
            if ($st->fetchColumn()) $link = $expense_id;
        }
        $pdo->prepare('INSERT INTO ml_logs (predicted_category, final_category, was_correct, user_id, confidence, model_version, expense_id) VALUES (?,?,?,?,?,?,?)')
            ->execute([$pred, mb_substr($final_name, 0, 60), $pred === $final_name ? 1 : 0, $uid, $conf, $ver, $link]);
    } catch (Throwable $e) {
        error_log('ml_log_feedback: ' . $e->getMessage());
    }
}

/* Trained-model facts (no Python needed). */
function ml_model_info() {
    $f = __DIR__ . '/../ml/models/model_info.json';
    $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($j) ? $j : null;
}

function ml_evaluation() {
    $f = __DIR__ . '/../ml/models/evaluation.json';
    $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($j) ? $j : null;
}
