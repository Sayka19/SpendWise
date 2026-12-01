<?php
require __DIR__ . '/includes/bootstrap.php';

admin_post('profile.php', function () {
    global $pdo;
    $old = $_POST['old'] ?? '';
    $new = $_POST['new'] ?? '';
    if (strlen($new) < 12 || strlen($new) > 72 || $new !== ($_POST['confirm'] ?? '')) {
        throw new DomainException('Use 12–72 bytes and matching passwords.');
    }

    $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? FOR UPDATE');
    $st->execute([$_SESSION['user_id']]);
    if (!password_verify($old, $st->fetchColumn())) throw new DomainException('Current password is incorrect.');

    $st = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
    $st->execute([password_hash($new, PASSWORD_DEFAULT), $_SESSION['user_id']]);
    audit('Password changed', 'Admin changed own password');
});

$st = $pdo->prepare('SELECT name, email FROM users WHERE id = ?');
$st->execute([$_SESSION['user_id']]);
$r = $st->fetch();

$title = 'Profile';
include __DIR__ . '/includes/header.php';
?>
<div class="panel">
  <h2><?= e($r['name']) ?></h2>
  <p><?= e($r['email']) ?></p>
</div>

<div class="panel">
  <h2>Change password</h2>
  <form method="post">
    <?= csrf_field() ?>
    <label>Current password</label>
    <input type="password" name="old" required autocomplete="current-password">
    <label>New password</label>
    <input type="password" name="new" required minlength="12" autocomplete="new-password">
    <label>Confirm password</label>
    <input type="password" name="confirm" required autocomplete="new-password">
    <p><button>Change password</button></p>
  </form>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
