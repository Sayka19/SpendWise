<?php
require_once __DIR__ . '/../includes/auth_check.php';
redirect_if_logged_in();

$errors = [];
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (get_setting($pdo, 'registration_open', '1') !== '1') {
        $errors[] = 'New registrations are currently closed. Please try again later.';
    }
    foreach ($_POST as $value) { if (!is_string($value)) { http_response_code(400); exit('Invalid form input.'); } }
    $name = trim(($_POST['name'] ?? ''));
    $email = trim(($_POST['email'] ?? ''));
    $password = ($_POST['password'] ?? '');
    $confirm = ($_POST['confirm_password'] ?? '');

    if ($name === '' || $email === '' || $password === '') {
        $errors[] = 'All fields are required.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }

    if (strlen($name) > 400 || mb_strlen($name) > 100 || strlen($email) > 150) { $errors[] = 'Name or email is too long.'; }
    $errors = array_merge($errors, password_policy_errors($password));

    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }
    if (empty($_POST['accept_terms'])) {
        $errors[] = 'You must accept the Terms of Use and Privacy Policy to create an account.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors[] = 'This email is already registered.';
        }
    }

    if (empty($errors)) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare(
            "INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)"
        );
        try { $stmt->execute([$name, $email, $hash]); } catch (PDOException $ex) { if ((int)($ex->errorInfo[1] ?? 0) === 1062) { http_response_code(409); exit('Email already registered. Return to registration.'); } throw $ex; }
        header('Location: login.php?registered=1');
        exit;
    }
}

include '../includes/header.php';
?>

<div class="auth-shell">
  <div class="auth-card">
        <div class="auth-head">
          <span class="brand-logo auth-logo"><i class="bi bi-wallet2"></i></span>
          <h1 class="auth-title">Create your account</h1>
          <p class="auth-sub">Free to use. Takes less than a minute.</p>
        </div>

        <?php foreach ($errors as $e): ?>
          <div class="alert alert-danger py-2"><?= htmlspecialchars($e) ?></div>
        <?php endforeach; ?>

        <form method="POST">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label" for="name">Full name</label>
            <input type="text" name="name" id="name" class="form-control" value="<?= htmlspecialchars($name) ?>" autocomplete="name" required autofocus>
          </div>
          <div class="mb-3">
            <label class="form-label" for="email">Email</label>
            <input type="email" name="email" id="email" class="form-control" value="<?= htmlspecialchars($email) ?>" autocomplete="email" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <div class="input-group">
              <input type="password" name="password" id="password" class="form-control" autocomplete="new-password" aria-describedby="pwRules" required>
              <button type="button" class="btn pw-toggle" data-target="password" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye-slash"></i></button>
            </div>
            <div class="pw-checklist" id="pwRules">
              <div class="pw-check-title">Minimum 8 characters with:</div>
              <ul>
                <li data-rule="upper"><i class="bi bi-circle"></i> Uppercase letter (A&ndash;Z)</li>
                <li data-rule="lower"><i class="bi bi-circle"></i> Lowercase letter (a&ndash;z)</li>
                <li data-rule="num"><i class="bi bi-circle"></i> A number (0&ndash;9)</li>
                <li data-rule="sym"><i class="bi bi-circle"></i> A special character (@ # $ !)</li>
              </ul>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="confirm_password">Confirm password</label>
            <div class="input-group">
              <input type="password" name="confirm_password" id="confirm_password" class="form-control" autocomplete="new-password" aria-describedby="pwMatch" required>
              <button type="button" class="btn pw-toggle" data-target="confirm_password" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye-slash"></i></button>
            </div>
            <div class="pw-match" id="pwMatch" aria-live="polite"></div>
          </div>
          <div class="form-check auth-consent">
            <input class="form-check-input" type="checkbox" name="accept_terms" id="accept_terms" value="1" required>
            <label class="form-check-label" for="accept_terms">I agree to the <a href="../terms.php" target="_blank" rel="noopener">Terms of Use</a> and <a href="../privacy.php" target="_blank" rel="noopener">Privacy Policy</a>.</label>
          </div>
          <button type="submit" class="btn btn-success w-100">Create account</button>
        </form>

        <div class="auth-links">
          <p>Already have an account? <a href="login.php">Log in</a></p>
          <p class="auth-note"><i class="bi bi-shield-check"></i> Your records stay private to you.</p>
          <a class="auth-home" href="../index.php"><i class="bi bi-arrow-left"></i> Back to home</a>
        </div>
  </div>
</div>

<script nonce="<?= csp_nonce() ?>">
/* Ticks off the password requirements while typing and says whether the two passwords match
   (the server checks every rule again when the form is submitted) */
(function () {
  var pw = document.getElementById('password'), cf = document.getElementById('confirm_password'), msg = document.getElementById('pwMatch');
  var rules = {
    len:   function (v) { return v.length >= 8; },
    upper: function (v) { return /[A-Z]/.test(v); },
    lower: function (v) { return /[a-z]/.test(v); },
    num:   function (v) { return /[0-9]/.test(v); },
    sym:   function (v) { return /[^A-Za-z0-9]/.test(v); }
  };
  function checkRules() {
    document.querySelectorAll('#pwRules [data-rule]').forEach(function (row) {
      var ok = rules[row.dataset.rule](pw.value);
      row.classList.toggle('ok', ok);
      row.querySelector('i').className = 'bi ' + (ok ? 'bi-check-circle-fill' : 'bi-circle');
    });
  }
  function checkMatch() {
    if (!cf.value) { msg.textContent = ''; msg.className = 'pw-match'; return; }
    var same = cf.value === pw.value;
    msg.textContent = same ? 'Passwords match' : 'Passwords do not match yet';
    msg.className = 'pw-match ' + (same ? 'ok' : 'bad');
  }
  pw.addEventListener('input', function () { checkRules(); checkMatch(); });
  cf.addEventListener('input', checkMatch);
})();
</script>

<?php include '../includes/footer.php'; ?>