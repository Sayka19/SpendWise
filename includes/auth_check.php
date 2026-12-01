<?php
/* URL path of the app (e.g. /spendwise). Worked out from where this folder sits under the web root, so renaming the folder
 * or installing at the site root needs no code change. To force a value, set the environment variable SPENDWISE_BASE_URL
 * (use an empty value for the site root). The ErrorDocument lines in .htaccess are the only other place that names the path. */
function spendwise_base_url() {
    $env = getenv('SPENDWISE_BASE_URL');
    if ($env !== false) return rtrim($env, '/');
    $norm = fn($p) => strtolower(rtrim(str_replace('\\', '/', (string)$p), '/'));
    $docroot = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
    $root = $docroot === '' ? '' : $norm(realpath($docroot) ?: '');   // realpath('') would mean "current folder"
    $dir  = $norm(realpath(__DIR__ . '/..') ?: '');
    if ($root !== '' && $dir === $root) return '';
    if ($root !== '' && strpos($dir, $root . '/') === 0) {
        // keep the folder's real capitalisation for the URL
        return '/' . substr(str_replace('\\', '/', realpath(__DIR__ . '/..')), strlen($root) + 1);
    }
    return '/spendwise';
}
define('BASE_URL', spendwise_base_url());
date_default_timezone_set('Asia/Dhaka');

/* ---------- Production-safe error handling ----------
 * Errors are logged, never shown to visitors. Set the environment variable SPENDWISE_DEBUG=1 to see them while developing. */
const SESSION_IDLE_SECONDS = 1800;      // sign out after 30 minutes without activity
const SESSION_MAX_SECONDS  = 28800;     // and always after 8 hours
if (getenv('SPENDWISE_DEBUG') !== '1') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}
set_exception_handler(function (Throwable $e) {
    error_log('Uncaught ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) http_response_code(500);
    if (substr($_SERVER['SCRIPT_NAME'] ?? '', -11) === 'predict.php') {
        header('Content-Type: application/json');
        echo '{"ok":false,"error":"server"}';
    } else {
        $code = 500;
        include __DIR__ . '/../error.php';
    }
    exit;
});

/* ---------- Security headers (sent on every page) ---------- */
// Every inline script block must carry this per-request nonce (echo csp_nonce() in its nonce attribute).
function csp_nonce() {
    static $nonce = null;
    if ($nonce === null) $nonce = bin2hex(random_bytes(16));
    return $nonce;
}
/* Content-Security-Policy. Everything (fonts, styles, scripts, icons) is served from this site, so nothing external is allowed.
 * <style> blocks and scripts need the per-request nonce. style="..." attributes (progress-bar widths and similar) stay allowed.
 * $relax_styles = true also lets unnonced <style> elements run. Only the Reports page needs that: the PDF export library
 * (html2canvas) injects its own <style> element into a cloned frame. Call it before any output, e.g. at the top of that page. */
function send_csp($relax_styles = false) {
    if (headers_sent()) return;
    $n = csp_nonce();
    $style = $relax_styles ? "style-src 'self' 'unsafe-inline'" : "style-src 'self' 'nonce-$n'; style-src-attr 'unsafe-inline'";
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; $style; script-src 'self' 'nonce-$n'; font-src 'self'; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'", true);
}
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    send_csp();
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') header('Strict-Transport-Security: max-age=31536000');
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', (string)SESSION_MAX_SECONDS);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params(['path' => BASE_URL === '' ? '/' : BASE_URL, 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
}

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';

// Pages of a signed-in user must not be cached (so the Back button after logout shows nothing private)
if (isset($_SESSION['user_id']) && !headers_sent()) {
    header('Cache-Control: no-store, private');
}

/* ---------- Access control ---------- */

// Any logged-in, active account
function require_login() {
    global $pdo;
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }
    // Idle and absolute session limits
    $now = time();
    $started = $_SESSION['session_started'] ?? ($_SESSION['session_started'] = $now);
    if ($now - ($_SESSION['last_activity'] ?? $now) > SESSION_IDLE_SECONDS || $now - $started > SESSION_MAX_SECONDS) {
        session_unset();
        session_destroy();
        header('Location: ' . BASE_URL . '/auth/login.php?expired=1');
        exit;
    }
    $_SESSION['last_activity'] = $now;
    // Re-check the account on every page (catches deactivation by admin)
    $stmt = $pdo->prepare("SELECT status, role FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $u = $stmt->fetch();
    if (!$u || $u['status'] !== 'active') {
        session_unset();
        session_destroy();
        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }
    $_SESSION['role'] = $u['role'];
}

// Admin-only pages
function require_admin() {
    require_login();
    if ($_SESSION['role'] !== 'admin') {
        header('Location: ' . BASE_URL . '/user/dashboard.php');
        exit;
    }
}

// Registered-user pages (admins must not see private finance data)
function require_user() {
    require_login();
    if ($_SESSION['role'] === 'admin') {
        header('Location: ' . BASE_URL . '/admin/dashboard.php');
        exit;
    }
}

/* ---------- Helpers ---------- */

// Safe output
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Money in Bangladeshi Taka
function money($amount) {
    return '৳ ' . number_format((float)$amount, 2);
}

// URL of a file under /assets with a version stamp, so browsers reload it when it changes
function asset_url($path) {
    return BASE_URL . '/assets/' . $path . '?v=' . (@filemtime(__DIR__ . '/../assets/' . $path) ?: 1);
}

/* ---------- CSRF protection ---------- */

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function csrf_verify() {
    if (!is_string($_POST['csrf_token'] ?? null) || empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        http_response_code(403);
        die('Invalid request. Please go back and try again.');
    }
}

/* ---------- Logout (POST + CSRF, so another site cannot log a user out) ---------- */
function logout_form($button_class, $inner_html) {
    return '<form method="post" action="' . BASE_URL . '/auth/logout.php" class="logout-form" style="display:inline;margin:0">'
         . csrf_field() . '<button type="submit" class="' . e($button_class) . '">' . $inner_html . '</button></form>';
}

/* ---------- Flash messages ---------- */

function set_flash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function show_flash() {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<div class="alert alert-' . e($f['type']) . ' alert-dismissible fade show" role="alert">'
           . e($f['message'])
           . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
}

/* ---------- Login brute-force protection ---------- */
// 5 failed logins per (email + IP), or 20 per IP, within 15 minutes lock further attempts for the rest of that window.
// Attempts made while locked are not recorded, so the lock always ends 15 minutes after the first counted failure.
const LOGIN_MAX_PER_EMAIL = 5;
const LOGIN_MAX_PER_IP    = 20;
const LOGIN_WINDOW_MIN    = 15;

function login_client_ip() {
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

// Minutes the visitor must still wait (0 = not locked). If the table is missing, protection is skipped.
function login_lock_minutes($pdo, $email) {
    try {
        $ip = login_client_ip();
        $wait = 0;
        foreach ([['email = ? AND ip = ?', [$email, $ip], LOGIN_MAX_PER_EMAIL], ['ip = ?', [$ip], LOGIN_MAX_PER_IP]] as [$where, $args, $max]) {
            $st = $pdo->prepare("SELECT COUNT(*) n, TIMESTAMPDIFF(SECOND, NOW(), MIN(attempted_at) + INTERVAL " . LOGIN_WINDOW_MIN . " MINUTE) secs
                                 FROM login_attempts WHERE $where AND attempted_at > (NOW() - INTERVAL " . LOGIN_WINDOW_MIN . " MINUTE)");
            $st->execute($args);
            $r = $st->fetch();
            if ((int)$r['n'] >= $max) $wait = max($wait, (int)ceil(max(1, (int)$r['secs']) / 60));
        }
        return $wait;
    } catch (PDOException $e) {
        error_log('login_lock_minutes: ' . $e->getMessage());
        return 0;
    }
}

function login_record_failure($pdo, $email) {
    try {
        $pdo->prepare("INSERT INTO login_attempts (email, ip) VALUES (?, ?)")->execute([$email, login_client_ip()]);
        $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)");
    } catch (PDOException $e) {
        error_log('login_record_failure: ' . $e->getMessage());
    }
}

function login_clear_failures($pdo, $email) {
    try {
        $pdo->prepare("DELETE FROM login_attempts WHERE email = ? AND ip = ?")->execute([$email, login_client_ip()]);
    } catch (PDOException $e) {
        error_log('login_clear_failures: ' . $e->getMessage());
    }
}

/* ---------- System settings (managed by admin) ---------- */
function get_setting($pdo, $key, $default) {
    try {
        $st = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? $default : $v;
    } catch (PDOException $e) {
        return $default; // settings table not installed yet
    }
}

function budget_warning_pct($pdo) {
    $v = (int)get_setting($pdo, 'budget_warning_pct', 80);
    return ($v >= 50 && $v <= 99) ? $v : 80;
}

function registration_open($pdo) {
    return get_setting($pdo, 'registration_open', '1') === '1';
}

// Sends a redirect to the browser right now and lets the script keep running afterwards (e-mail sending, slow work).
// The session is saved and released first, so the visitor's next request is not held up by it.
function reply_then_continue($location) {
    session_write_close();
    ignore_user_abort(true);
    set_time_limit(60);
    http_response_code(302);
    header('Location: ' . $location);
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); return; }
    header('Connection: close');
    header('Content-Length: 0');
    while (ob_get_level() > 0) ob_end_flush();
    flush();
}

// Guest-only pages (login / register): send signed-in users to their dashboard
function redirect_if_logged_in() {
    if (isset($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . (($_SESSION['role'] ?? '') === 'admin' ? '/admin/dashboard.php' : '/user/dashboard.php'));
        exit;
    }
}

/* ---------- Password rules (one place, used by register, profile and reset) ---------- */
function password_policy_errors($pw) {
    $e = [];
    if (strlen($pw) > 72 || strpos($pw, "\0") !== false) $e[] = 'Password must not exceed 72 bytes or contain null bytes.';
    if (strlen($pw) < 8)               $e[] = 'Password must be at least 8 characters.';
    if (!preg_match('/[A-Z]/', $pw))   $e[] = 'Password must contain an uppercase letter.';
    if (!preg_match('/[a-z]/', $pw))   $e[] = 'Password must contain a lowercase letter.';
    if (!preg_match('/[0-9]/', $pw))   $e[] = 'Password must contain a number.';
    if (!preg_match('/[^A-Za-z0-9]/', $pw)) $e[] = 'Password must contain a special character (e.g. @, #, $, !).';
    return $e;
}

/* ---------- Admin activity log (with the IP address it came from) ---------- */
function log_admin_event($pdo, $admin_id, $action, $description) {
    $pdo->prepare('INSERT INTO admin_logs (admin_id, action, description, ip) VALUES (?,?,?,?)')
        ->execute([$admin_id, $action, $description, login_client_ip()]);
}

/* ---------- Password reset by e-mailed one-time code (OTP) ---------- */
const OTP_MINUTES      = 10;   // how long a code works
const OTP_MAX_ATTEMPTS = 5;    // wrong guesses allowed per code
const OTP_MAX_PER_HOUR = 3;    // codes that can be requested per account per hour

// Table: password_otps (database/install.sql). One row per user; only a hash of the code is stored, so a copy of the
// database cannot be used to reset a password.

/* ---------- Money validation ---------- */
// Positive amount, at most 10 whole digits and 2 decimals (e.g. 250 or 1250.50). Rejects 1e5, "0x1A", " 5", etc.
function valid_money($v) {
    return is_string($v) && preg_match('/^\d{1,10}(\.\d{1,2})?$/', $v) && (float)$v > 0;
}

/* ---------- Budget alerts ---------- */
// One row per (user, category, month, level) that has already been announced, so clearing notifications
// or re-saving an expense never repeats an alert. Level 1 = warning, 2 = budget exceeded.
// Table: budget_alert_log (database/install.sql).

// Re-evaluates one category/month. Call it after anything that changes spending or the limit
// (add, edit - for both the old and new category/date - delete, budget save/delete).
// Only the highest level reached is announced, and a level that is no longer reached can fire again later.
function check_budget_alerts($pdo, $uid, $category_id, $date) {
    $m = (int)date('n', strtotime($date));
    $y = (int)date('Y', strtotime($date));
    $start = sprintf('%04d-%02d-01', $y, $m);
    $end   = date('Y-m-d', strtotime($start . ' +1 month'));

    $forget = function ($above) use ($pdo, $uid, $category_id, $y, $m) {
        $pdo->prepare("DELETE FROM budget_alert_log WHERE user_id=? AND category_id=? AND year=? AND month=? AND level>?")
            ->execute([$uid, $category_id, $y, $m, $above]);
    };

    $st = $pdo->prepare(
        "SELECT b.limit_amount, c.name FROM budgets b
         JOIN categories c ON c.id = b.category_id
         WHERE b.user_id = ? AND b.category_id = ? AND b.month = ? AND b.year = ?"
    );
    $st->execute([$uid, $category_id, $m, $y]);
    $b = $st->fetch();
    if (!$b || $b['limit_amount'] <= 0) { $forget(0); return; }

    $st = $pdo->prepare(
        "SELECT COALESCE(SUM(amount),0) FROM expenses
         WHERE user_id = ? AND category_id = ? AND expense_date >= ? AND expense_date < ?"
    );
    $st->execute([$uid, $category_id, $start, $end]);
    $spent = (float)$st->fetchColumn();
    $pct = $spent / $b['limit_amount'] * 100;

    $warn = budget_warning_pct($pdo);
    $level = $pct >= 100 ? 2 : ($pct >= $warn ? 1 : 0);
    $forget($level);
    if ($level === 0) return;

    $label = date('M Y', mktime(0, 0, 0, $m, 1, $y));
    $msg = $level === 2
        ? "Budget exceeded: {$b['name']} ($label) - spent " . money($spent) . " of " . money($b['limit_amount']) . "."
        : "Warning: {$b['name']} ($label) has reached {$warn}% of its budget - spent " . money($spent) . " of " . money($b['limit_amount']) . ".";
    $ins = $pdo->prepare("INSERT IGNORE INTO budget_alert_log (user_id, category_id, year, month, level) VALUES (?,?,?,?,?)");
    $ins->execute([$uid, $category_id, $y, $m, $level]);
    if ($ins->rowCount() === 1) {
        $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)")->execute([$uid, $msg]);
    }
}
