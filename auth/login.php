<?php
require_once __DIR__ . '/../includes/auth_check.php';
redirect_if_logged_in();

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    foreach ($_POST as $value) { if (!is_string($value)) { http_response_code(400); exit('Invalid form input.'); } }
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $lockKey = mb_strtolower(mb_substr($email, 0, 150));

    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    $locked = login_lock_minutes($pdo, $lockKey);
    if ($locked > 0) {
        $error = 'Too many failed login attempts. Please try again in about ' . $locked . ' minute' . ($locked === 1 ? '' : 's') . '.';
    } elseif (!$user || !password_verify($password, $user['password_hash'])) {
        login_record_failure($pdo, $lockKey);
        if ($user && $user['role'] === 'admin') {
            try { log_admin_event($pdo, $user['id'], 'Failed admin login', 'Wrong password'); } catch (Throwable $ex) { error_log('admin log: ' . $ex->getMessage()); }
        }
        $error = 'Invalid email or password.';
    } elseif ($user['status'] === 'inactive') {
        $error = 'Your account has been deactivated. Contact the administrator.';
    } else {
        login_clear_failures($pdo, $lockKey);
        session_regenerate_id(true);
        unset($_SESSION['csrf_token']);
        $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
        $_SESSION['session_started'] = $_SESSION['last_activity'] = time();
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['name'] = $user['name'];
        $_SESSION['role'] = $user['role'];

        if ($user['role'] === 'admin') {
            header('Location: ../admin/dashboard.php');
        } else {
            header('Location: ../user/dashboard.php');
        }
        exit;
    }
}

include '../includes/header.php';
?>

<div class="auth-shell">
  <div class="auth-card">
        <div class="auth-head">
          <span class="brand-logo auth-logo"><i class="bi bi-wallet2"></i></span>
          <h1 class="auth-title">Welcome back</h1>
          <p class="auth-sub">Log in to continue to your SpendWise dashboard.</p>
        </div>

        <?php if (isset($_GET['reset'])): ?>
          <div class="alert alert-success py-2">Your password was changed. Please log in with the new password.</div>
        <?php endif; ?>
        <?php if (isset($_GET['expired'])): ?>
          <div class="alert alert-info py-2">Your session expired for security. Please log in again.</div>
        <?php endif; ?>

        <?php if (isset($_GET['registered'])): ?>
          <div class="alert alert-success py-2">Registration successful. Please log in.</div>
        <?php endif; ?>

        <?php if ($error): ?>
          <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label" for="email">Email</label>
            <input type="email" name="email" id="email" class="form-control" value="<?= htmlspecialchars($email) ?>" autocomplete="username" required autofocus>
          </div>
          <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <div class="input-group">
              <input type="password" name="password" id="password" class="form-control" autocomplete="current-password" required>
              <button type="button" class="btn pw-toggle" data-target="password" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye-slash"></i></button>
            </div>
          </div>
          <button type="submit" class="btn btn-success w-100">Log in</button>
          <div class="text-center mt-3"><a href="forgot_password.php">Forgot your password?</a></div>
        </form>

        <div class="auth-links">
          <?php if (registration_open($pdo)): ?><p>New to SpendWise? <a href="register.php">Create an account</a></p><?php endif; ?>
          <a class="auth-home" href="../index.php"><i class="bi bi-arrow-left"></i> Back to home</a>
        </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>