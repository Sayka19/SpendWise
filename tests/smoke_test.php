<?php
/* SpendWise smoke test: exercises the running site over HTTP and prints PASS / FAIL for each check.
 *
 *   C:\xampp\php\php.exe tests\smoke_test.php [http://localhost/spendwise]
 *
 * It creates one temporary user, uses it, then deletes it (even if a check fails).
 * It needs Apache and MySQL running. It does not need Python.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!function_exists('curl_init')) { fwrite(STDERR, "PHP curl extension is required.\n"); exit(2); }

require __DIR__ . '/../config/db.php';

$base  = rtrim($argv[1] ?? 'http://localhost/spendwise', '/');
$jar   = tempnam(sys_get_temp_dir(), 'swjar');
$email = 'smoke_' . bin2hex(random_bytes(4)) . '@example.com';
$pass  = 'Smoke@' . bin2hex(random_bytes(4)) . 'Aa1';
$pass_count = 0; $fail_count = 0;

function req($method, $path, $data = null, $follow = false, $cookies = true) {
    global $base, $jar;
    $ch = curl_init(str_starts_with($path, 'http') ? $path : $base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 60]);
    if ($cookies) curl_setopt_array($ch, [CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar]);
    if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data ?? [])); }
    $raw = curl_exec($ch);
    $size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $r = ['code' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'headers' => substr((string)$raw, 0, $size), 'body' => substr((string)$raw, $size), 'location' => curl_getinfo($ch, CURLINFO_REDIRECT_URL)];
    curl_close($ch);
    return $r;
}
function token($path) { preg_match('/name="csrf_token" value="([^"]+)"/', req('GET', $path)['body'], $m); return $m[1] ?? ''; }
function check($name, $ok, $detail = '') {
    global $pass_count, $fail_count;
    if ($ok) { $pass_count++; echo "  PASS  $name\n"; } else { $fail_count++; echo "  FAIL  $name" . ($detail ? "  ($detail)" : '') . "\n"; }
}
function clean_page($r) { return $r['code'] === 200 && !preg_match('/(Fatal error|Warning:|Notice:|Deprecated:|Parse error)/', $r['body']); }
function section($t) { echo "\n$t\n"; }

try {
    section('Public pages and server hardening');
    foreach (['/index.php', '/features.php', '/about.php', '/privacy.php', '/terms.php', '/auth/login.php', '/auth/register.php'] as $p) {
        check("guest can open $p", clean_page(req('GET', $p, null, false, false)));
    }
    $h = req('GET', '/index.php', null, false, false)['headers'];
    foreach (['X-Content-Type-Options', 'X-Frame-Options', 'Content-Security-Policy', 'Referrer-Policy'] as $hdr) check("security header $hdr", stripos($h, $hdr . ':') !== false);
    foreach (['/includes/auth_check.php', '/config/db.php', '/ml/server.py', '/ml/models/category_model.joblib', '/database/install.sql', '/tests/smoke_test.php', '/assets/'] as $p) {
        check("blocked from web: $p", req('GET', $p, null, false, false)['code'] === 403);
    }
    check('unknown page shows friendly 404', ($r = req('GET', '/no-such-page.php', null, false, false))['code'] === 404 && str_contains($r['body'], 'Page not found'));

    section('Guest is kept out of private areas');
    foreach (['/user/dashboard.php', '/user/expenses.php', '/user/reports.php', '/admin/dashboard.php'] as $p) {
        $r = req('GET', $p, null, false, false);
        check("guest redirected from $p", $r['code'] === 302 && str_contains($r['location'], '/auth/login.php'));
    }
    check('prediction endpoint refuses guests', req('POST', '/user/predict.php', ['description' => 'lunch'], false, false)['code'] === 401);

    section('Registration and login');
    $t = token('/auth/register.php');
    $r = req('POST', '/auth/register.php', ['csrf_token' => $t, 'name' => 'Smoke Test', 'email' => $email, 'password' => $pass, 'confirm_password' => $pass]);
    check('registration without accepting the terms is refused', str_contains($r['body'], 'must accept') && $r['code'] === 200);
    $r = req('POST', '/auth/register.php', ['csrf_token' => $t, 'name' => 'Smoke Test', 'email' => $email, 'password' => $pass, 'confirm_password' => $pass, 'accept_terms' => '1']);
    check('registration succeeds', $r['code'] === 302 && str_contains($r['location'], 'registered=1'));
    $r = req('POST', '/auth/login.php', ['csrf_token' => token('/auth/login.php'), 'email' => $email, 'password' => 'wrong-password']);
    check('wrong password is rejected', str_contains($r['body'], 'Invalid email or password'));
    $r = req('POST', '/auth/login.php', ['email' => $email, 'password' => $pass]);
    check('login without CSRF token is rejected', $r['code'] === 403);
    $r = req('POST', '/auth/login.php', ['csrf_token' => token('/auth/login.php'), 'email' => $email, 'password' => $pass]);
    check('login succeeds', $r['code'] === 302 && str_contains($r['location'], '/user/dashboard.php'));
    check('signed-in user is redirected away from the login page', req('GET', '/auth/login.php')['code'] === 302);

    section('Signed-in user pages');
    foreach (['dashboard', 'income', 'expenses', 'budgets', 'goals', 'categories', 'reports', 'insights', 'notifications', 'profile'] as $p) {
        check("user page /user/$p.php loads cleanly", clean_page(req('GET', "/user/$p.php")));
    }
    foreach (['?period=week', '?period=month', '?from=2026-01-01&to=2026-12-31'] as $q) check("report $q loads cleanly", clean_page(req('GET', "/user/reports.php$q")));
    check('admin area is closed to normal users', ($r = req('GET', '/admin/dashboard.php'))['code'] === 302 && str_contains($r['location'], '/user/dashboard.php'));

    section('Core features (add, edit, validate)');
    $t = token('/user/expenses.php');
    $r = req('POST', '/user/expenses.php', ['csrf_token' => $t, 'action' => 'save', 'id' => 0, 'category_id' => 1, 'amount' => '-5', 'description' => 'bad', 'expense_date' => date('Y-m-d')]);
    $uid = (int)$pdo->query("SELECT id FROM users WHERE email = " . $pdo->quote($email))->fetchColumn();
    $n = (int)$pdo->query("SELECT COUNT(*) FROM expenses WHERE user_id = $uid")->fetchColumn();
    check('negative expense amount is rejected', $n === 0);
    req('POST', '/user/expenses.php', ['csrf_token' => $t, 'action' => 'save', 'id' => 0, 'category_id' => 1, 'amount' => '120.50', 'description' => '<b>Lunch</b>', 'expense_date' => date('Y-m-d')]);
    check('valid expense is saved', (int)$pdo->query("SELECT COUNT(*) FROM expenses WHERE user_id = $uid")->fetchColumn() === 1);
    check('expense text is escaped on screen', !str_contains(req('GET', '/user/expenses.php')['body'], '<b>Lunch</b>'));
    $r = req('POST', '/user/expenses.php', ['csrf_token' => $t, 'action' => 'save', 'id' => 0, 'category_id' => 1, 'amount' => '10', 'description' => 'future', 'expense_date' => date('Y-m-d', strtotime('+3 days'))]);
    check('future-dated expense is rejected', (int)$pdo->query("SELECT COUNT(*) FROM expenses WHERE user_id = $uid")->fetchColumn() === 1);
    req('POST', '/user/categories.php', ['csrf_token' => token('/user/categories.php'), 'action' => 'add', 'name' => 'Smoke Pets', 'type' => 'expense']);
    check('custom category can be created', (int)$pdo->query("SELECT COUNT(*) FROM categories WHERE user_id = $uid")->fetchColumn() === 1);
    check('prediction endpoint rejects a missing CSRF token', req('POST', '/user/predict.php', ['description' => 'lunch'])['code'] === 403);

    section('Other users cannot touch your data');
    $other = (int)$pdo->query("SELECT id FROM users WHERE role = 'user' AND id <> $uid ORDER BY id LIMIT 1")->fetchColumn();
    if ($other) {
        $eid = (int)$pdo->query("SELECT id FROM expenses WHERE user_id = $other LIMIT 1")->fetchColumn();
        if ($eid) {
            req('POST', '/user/expenses.php', ['csrf_token' => $t, 'action' => 'delete', 'id' => $eid]);
            check('deleting another user\'s expense does nothing', (int)$pdo->query("SELECT COUNT(*) FROM expenses WHERE id = $eid")->fetchColumn() === 1);
        } else { echo "  skip  (no other user has expenses to test against)\n"; }
    } else { echo "  skip  (no other user exists)\n"; }

    section('Session and logout');
    check('GET logout does not sign the user out', req('GET', '/auth/logout.php')['code'] === 302 && req('GET', '/user/dashboard.php')['code'] === 200);
    check('POST logout without token does not sign out', (req('POST', '/auth/logout.php', [])['code'] === 302) && req('GET', '/user/dashboard.php')['code'] === 200);
    req('POST', '/auth/logout.php', ['csrf_token' => token('/user/dashboard.php')]);
    check('POST logout with token signs out', ($r = req('GET', '/user/dashboard.php'))['code'] === 302 && str_contains($r['location'], '/auth/login.php'));

    section('Brute-force protection');
    $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);
    $locked = false;
    for ($i = 0; $i < 7; $i++) {
        $r = req('POST', '/auth/login.php', ['csrf_token' => token('/auth/login.php'), 'email' => $email, 'password' => 'bad' . $i]);
        if (str_contains($r['body'], 'Too many failed login attempts')) { $locked = true; break; }
    }
    check('repeated failures lock the login', $locked);
    $r = req('POST', '/auth/login.php', ['csrf_token' => token('/auth/login.php'), 'email' => $email, 'password' => $pass]);
    check('correct password is refused while locked', str_contains($r['body'], 'Too many failed login attempts'));
    $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);

    section('Privacy: export and delete');
    req('POST', '/auth/login.php', ['csrf_token' => token('/auth/login.php'), 'email' => $email, 'password' => $pass]);
    $t = token('/user/profile.php');
    $r = req('POST', '/user/profile.php', ['csrf_token' => $t, 'action' => 'export']);
    $j = json_decode($r['body'], true);
    check('data export returns the user\'s records', is_array($j) && count($j['expenses'] ?? []) === 1 && !str_contains($r['body'], 'password'));
    req('POST', '/user/profile.php', ['csrf_token' => $t, 'action' => 'delete', 'delete_password' => 'wrong', 'delete_confirm' => 'DELETE']);
    check('account is kept when the password is wrong', (int)$pdo->query("SELECT COUNT(*) FROM users WHERE id = $uid")->fetchColumn() === 1);
    req('POST', '/user/profile.php', ['csrf_token' => $t, 'action' => 'delete', 'delete_password' => $pass, 'delete_confirm' => 'DELETE']);
    check('account and all its records are deleted', (int)$pdo->query("SELECT COUNT(*) FROM users WHERE id = $uid")->fetchColumn() === 0
        && (int)$pdo->query("SELECT COUNT(*) FROM expenses WHERE user_id = $uid")->fetchColumn() === 0
        && (int)$pdo->query("SELECT COUNT(*) FROM categories WHERE user_id = $uid")->fetchColumn() === 0);
} finally {
    // always remove the temporary user, whatever happened above
    $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);
    $st = $pdo->prepare('SELECT id FROM users WHERE email = ?'); $st->execute([$email]);
    if ($id = $st->fetchColumn()) { $pdo->prepare('UPDATE ml_logs SET user_id = NULL WHERE user_id = ?')->execute([$id]); $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]); }
    @unlink($jar);
}

echo "\n$pass_count passed, $fail_count failed\n";
exit($fail_count ? 1 : 0);
