<?php
/* "Ask SpendWise": chat page (GET) and its JSON endpoint (POST action=send).
 * Needs includes/ai.php, config/ai.local.php (Groq key) and database/migrations/001_ai_chat.sql. */
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/ai.php';

function chat_reply($status, array $body) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- JSON endpoint: send one message ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'send') {
    if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'user') chat_reply(401, ['ok' => false, 'error' => 'login']);
    if (!is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) chat_reply(403, ['ok' => false, 'error' => 'csrf']);
    require_user();                                   // idle timeout, deactivated accounts
    $uid = (int)$_SESSION['user_id'];

    $now = microtime(true);
    if ($now - (float)($_SESSION['ai_last'] ?? 0) < 2) chat_reply(429, ['ok' => false, 'error' => 'slow_down']);
    $_SESSION['ai_last'] = $now;

    if (!ai_chat_enabled($pdo)) chat_reply(200, ['ok' => false, 'error' => 'disabled']);
    if (!ai_configured())       chat_reply(200, ['ok' => false, 'error' => 'not_configured']);
    try {
        $st = $pdo->prepare('SELECT ai_chat_consent FROM users WHERE id = ?');
        $st->execute([$uid]);
        if ((int)$st->fetchColumn() !== 1) chat_reply(200, ['ok' => false, 'error' => 'consent']);
    } catch (PDOException $e) {
        error_log('chat: ' . $e->getMessage());       // migration not run yet
        chat_reply(200, ['ok' => false, 'error' => 'not_configured']);
    }

    $question = is_string($_POST['message'] ?? null) ? trim($_POST['message']) : '';
    if ($question === '' || mb_strlen($question) > AI_MAX_MESSAGE_CHARS) chat_reply(200, ['ok' => false, 'error' => 'bad_message']);
    $history = ai_sanitize_history(json_decode(is_string($_POST['history'] ?? null) ? $_POST['history'] : '[]', true));

    $limit = ai_config()['daily_limit'];
    if (!ai_usage_take($pdo, $uid, $limit)) chat_reply(200, ['ok' => false, 'error' => 'daily_limit', 'limit' => $limit]);

    session_write_close();                            // do not lock the session while waiting for the provider
    $res = ai_chat($pdo, $uid, $history, $question);
    if ($res['ok']) chat_reply(200, ['ok' => true, 'reply' => $res['reply'], 'remaining' => max(0, $limit - ai_usage_today($pdo, $uid))]);

    ai_usage_refund($pdo, $uid);                      // a failed call does not use up the allowance
    chat_reply(200, ['ok' => true, 'fallback' => true, 'reply' => ai_fallback_reply($pdo, $uid), 'remaining' => max(0, $limit - ai_usage_today($pdo, $uid))]);
}

/* ---------- Page ---------- */
$page_title = 'Ask SpendWise';
require_user();
$uid = (int)$_SESSION['user_id'];

$schema_ok = true;
$consent = false;
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'consent') {
        csrf_verify();
        $on = ($_POST['value'] ?? '') === '1' ? 1 : 0;
        $pdo->prepare('UPDATE users SET ai_chat_consent = ? WHERE id = ?')->execute([$on, $uid]);
        set_flash('success', $on ? 'AI assistant turned on.' : 'AI assistant turned off.');
        header('Location: chat.php');
        exit;
    }
    $st = $pdo->prepare('SELECT ai_chat_consent FROM users WHERE id = ?');
    $st->execute([$uid]);
    $consent = (int)$st->fetchColumn() === 1;
} catch (PDOException $e) {
    error_log('chat page: ' . $e->getMessage());
    $schema_ok = false;
}

$enabled    = ai_chat_enabled($pdo);
$configured = ai_configured();
$limit      = ai_config()['daily_limit'];
$remaining  = $schema_ok ? max(0, $limit - ai_usage_today($pdo, $uid)) : 0;

require __DIR__ . '/../includes/user_header.php';
?>
<div class="mb-4">
  <h4>Ask SpendWise</h4>
  <p class="text-muted mb-0">Ask questions about your own income, expenses, budgets and goals. The assistant can read your data but never change it.</p>
</div>

<?php if (!$schema_ok): ?>
  <div class="alert alert-warning">The AI assistant needs a database update. Ask the administrator to run <code>database/migrations/001_ai_chat.sql</code>.</div>
<?php elseif (!$enabled): ?>
  <div class="alert alert-info">The AI assistant is switched off by the administrator.</div>
<?php elseif (!$configured): ?>
  <div class="alert alert-info">The AI assistant is not set up yet. The administrator needs to add an API key in <code>config/ai.local.php</code> (see <code>config/ai.example.php</code>).</div>
<?php elseif (!$consent): ?>
  <div class="card"><div class="card-body p-4">
    <h5><i class="bi bi-shield-check me-1"></i> Before you start</h5>
    <p>To answer a question, SpendWise sends a <strong>small summary</strong> of the relevant figures (for example your category totals or budget percentages) and your question to an outside AI service.</p>
    <ul class="text-muted">
      <li>Your name, e-mail address and account details are never sent.</li>
      <li>Recent expense descriptions may be sent when you ask about specific purchases.</li>
      <li>Chats are not saved by SpendWise. They disappear when you close this page.</li>
      <li>You can turn this off at any time. Read the <a href="../privacy.php">Privacy Policy</a>.</li>
    </ul>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="consent"><input type="hidden" name="value" value="1">
      <button class="btn btn-success" type="submit">I understand, turn on the assistant</button>
    </form>
  </div></div>
<?php else: ?>
  <div class="card chat-card"><div class="card-body p-0">
    <div id="chat-log" class="chat-log" aria-live="polite">
      <div class="chat-msg bot">Hi! Ask me about your spending, budgets or savings goals. You can write in English or বাংলা.</div>
    </div>
    <div class="chat-chips px-3 pb-2">
      <button type="button" class="btn btn-sm btn-outline-secondary chat-chip">Where did I spend the most this month?</button>
      <button type="button" class="btn btn-sm btn-outline-secondary chat-chip">How are my budgets doing?</button>
      <button type="button" class="btn btn-sm btn-outline-secondary chat-chip">Predict next month's expenses</button>
      <button type="button" class="btn btn-sm btn-outline-secondary chat-chip">How can I save more?</button>
    </div>
    <form id="chat-form" class="chat-form" autocomplete="off"
          data-url="<?= e(BASE_URL) ?>/user/chat.php" data-csrf="<?= e(csrf_token()) ?>">
      <input id="chat-input" class="form-control" maxlength="<?= AI_MAX_MESSAGE_CHARS ?>" placeholder="Type your question..." aria-label="Your question" required>
      <button class="btn btn-success" type="submit" id="chat-send"><i class="bi bi-send"></i><span class="visually-hidden">Send</span></button>
    </form>
    <div class="small text-muted px-3 pb-3"><span id="chat-remaining"><?= (int)$remaining ?></span> of <?= (int)$limit ?> messages left today. AI answers can be wrong; this is not financial advice.</div>
  </div></div>
  <form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="action" value="consent"><input type="hidden" name="value" value="0">
    <button class="btn btn-sm btn-link text-muted p-0" type="submit">Turn the assistant off</button>
  </form>
  <script src="<?= asset_url('js/chat.js') ?>"></script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/user_footer.php'; ?>
