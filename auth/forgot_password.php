<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/mail.php';
redirect_if_logged_in();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $error = 'Enter a valid email address.';
    } else {
        // Answer first, work afterwards. Looking the account up, hashing the code and sending the e-mail take noticeably
        // longer for a registered address, so doing them before the reply would let anyone find out who has an account
        // by timing this page. The visitor gets the same instant redirect either way.
        $_SESSION['reset_email'] = $email;
        reply_then_continue('reset_password.php?sent=1');

        try {
            $st = $pdo->prepare("SELECT id, name FROM users WHERE email = ? AND status = 'active'");
            $st->execute([$email]);
            $user = $st->fetch();

            if ($user) {
                // At most OTP_MAX_PER_HOUR codes per account per hour (the counter restarts once the hour is over)
                $st = $pdo->prepare("SELECT sent_count FROM password_otps WHERE user_id = ? AND window_start > (NOW() - INTERVAL 1 HOUR)");
                $st->execute([$user['id']]);
                $sent = (int)$st->fetchColumn();

                if ($sent < OTP_MAX_PER_HOUR) {
                    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    // The sent_count assignment must stay before window_start: MySQL applies them left to right
                    $pdo->prepare(
                        "INSERT INTO password_otps (user_id, otp_hash, expires_at, attempts, sent_count, window_start)
                         VALUES (?, ?, NOW() + INTERVAL " . OTP_MINUTES . " MINUTE, 0, 1, NOW())
                         ON DUPLICATE KEY UPDATE otp_hash = VALUES(otp_hash), expires_at = VALUES(expires_at), attempts = 0,
                             sent_count = IF(window_start > (NOW() - INTERVAL 1 HOUR), sent_count + 1, 1),
                             window_start = IF(window_start > (NOW() - INTERVAL 1 HOUR), window_start, NOW())"
                    )->execute([$user['id'], password_hash($otp, PASSWORD_DEFAULT)]);

                    $body = "Hello " . $user['name'] . ",\r\n\r\nYour SpendWise password reset code is:\r\n\r\n    $otp\r\n\r\n"
                          . "It works once and expires in " . OTP_MINUTES . " minutes. If you did not ask for this, ignore this email; your password stays the same.\r\n";
                    if (!send_mail($email, 'Your SpendWise reset code', $body, $mail_error)) {
                        error_log('Password reset code could not be e-mailed: ' . $mail_error);
                    }
                }
            }
        } catch (Throwable $ex) {
            error_log('forgot_password: ' . $ex->getMessage());
        }
        exit;
    }
}

include '../includes/header.php';
?>

<div class="auth-shell">
  <div class="auth-card">
    <div class="auth-head">
      <span class="brand-logo auth-logo"><i class="bi bi-key"></i></span>
      <h1 class="auth-title">Forgot your password?</h1>
      <p class="auth-sub">Enter your account email and we will send you a 6-digit code.</p>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-danger py-2"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">
      <?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label" for="email">Email</label>
        <input type="email" name="email" id="email" class="form-control" autocomplete="email" maxlength="150" required autofocus>
      </div>
      <button type="submit" class="btn btn-success w-100">Send code</button>
    </form>

    <div class="auth-links">
      <p><a href="reset_password.php">I already have a code</a></p>
      <p><a href="login.php">Back to log in</a></p>
    </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>
