<?php
require_once __DIR__ . '/../includes/auth_check.php';
redirect_if_logged_in();
ensure_password_otps_table($pdo);

$errors = [];
$email  = is_string($_SESSION['reset_email'] ?? null) ? $_SESSION['reset_email'] : '';
$sent   = isset($_GET['sent']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email    = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $otp      = is_string($_POST['otp'] ?? null) ? preg_replace('/\s+/', '', $_POST['otp']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm  = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

    // Check the form first, so a weak password never uses up one of the code's guesses
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) $errors[] = 'Enter the email you used.';
    if (!preg_match('/^\d{6}$/', $otp)) $errors[] = 'Enter the 6-digit code from the email.';
    $errors = array_merge($errors, password_policy_errors($password));
    if ($password !== $confirm) $errors[] = 'Passwords do not match.';

    if (!$errors) {
        $st = $pdo->prepare("SELECT id, email FROM users WHERE email = ? AND status = 'active'");
        $st->execute([$email]);
        $user = $st->fetch();
        $valid = false;
        $hash = null;

        if ($user) {
            // Every guess is counted before it is checked, so a code allows OTP_MAX_ATTEMPTS tries and no more
            $pdo->prepare("UPDATE password_otps SET attempts = attempts + 1 WHERE user_id = ?")->execute([$user['id']]);
            $st = $pdo->prepare("SELECT otp_hash FROM password_otps WHERE user_id = ? AND expires_at > NOW() AND attempts <= ?");
            $st->execute([$user['id'], OTP_MAX_ATTEMPTS]);
            $hash = $st->fetchColumn() ?: null;
        }
        // Always do one password_verify, so the response time does not reveal whether the account exists
        $valid = password_verify($otp, $hash ?: password_hash('no-such-code', PASSWORD_DEFAULT)) && $hash !== null;

        if ($valid) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                $pdo->prepare("DELETE FROM password_otps WHERE user_id = ?")->execute([$user['id']]);                   // the code works once
                $pdo->prepare("DELETE FROM login_attempts WHERE email = ?")->execute([mb_strtolower($user['email'])]);  // lift any login lock
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            unset($_SESSION['reset_email']);
            header('Location: login.php?reset=1');
            exit;
        }
        $errors[] = 'That code is wrong or has expired. Check the email, or request a new code.';
    }
}

include '../includes/header.php';
?>

<div class="auth-shell">
  <div class="auth-card">
    <div class="auth-head">
      <span class="brand-logo auth-logo"><i class="bi bi-key"></i></span>
      <h1 class="auth-title">Enter your code</h1>
      <p class="auth-sub">Type the 6-digit code from the email and choose a new password.</p>
    </div>

    <?php if ($sent && !$errors): ?>
      <div class="alert alert-success py-2">If that email belongs to an active account, a 6-digit code has been sent. It expires in <?= OTP_MINUTES ?> minutes.</div>
    <?php endif; ?>
    <?php foreach ($errors as $err): ?>
      <div class="alert alert-danger py-2"><?= e($err) ?></div>
    <?php endforeach; ?>

    <form method="POST" autocomplete="off">
      <?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label" for="email">Email</label>
        <input type="email" name="email" id="email" class="form-control" value="<?= e($email) ?>" autocomplete="email" maxlength="150" required>
      </div>
      <div class="mb-3">
        <label class="form-label" for="otp">6-digit code</label>
        <input type="text" name="otp" id="otp" class="form-control" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" required <?= $email !== '' ? 'autofocus' : '' ?>>
      </div>
      <div class="mb-3">
        <label class="form-label" for="password">New password</label>
        <div class="input-group">
          <input type="password" name="password" id="password" class="form-control" autocomplete="new-password" required>
          <button type="button" class="btn pw-toggle" data-target="password" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye-slash"></i></button>
        </div>
        <div class="form-text">At least 8 characters with an uppercase letter, a lowercase letter, a number and a special character.</div>
      </div>
      <div class="mb-3">
        <label class="form-label" for="confirm_password">Confirm new password</label>
        <div class="input-group">
          <input type="password" name="confirm_password" id="confirm_password" class="form-control" autocomplete="new-password" required>
          <button type="button" class="btn pw-toggle" data-target="confirm_password" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye-slash"></i></button>
        </div>
      </div>
      <button type="submit" class="btn btn-success w-100">Change password</button>
    </form>

    <div class="auth-links">
      <p><a href="forgot_password.php">Send a new code</a></p>
      <p><a href="login.php">Back to log in</a></p>
    </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>
