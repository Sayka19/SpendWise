<?php
$page_title = 'My Profile';
require_once __DIR__ . '/../includes/auth_check.php';
require_user();
$uid = (int) $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT name,email,password_hash,status,created_at,last_login FROM users WHERE id=?');
$stmt->execute([$uid]);
$account = $stmt->fetch();
if (!$account) { session_unset(); session_destroy(); header('Location: ../auth/login.php'); exit; }
function profile_input($key) { return is_string($_POST[$key] ?? null) ? $_POST[$key] : ''; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Invalid request.'); }
    csrf_verify();
    $action = profile_input('action');
    $error = '';
    if ($action === 'details') {
        $name = trim(profile_input('name'));
        $email = trim(profile_input('email'));
        if ($name === '' || mb_strlen($name) > 100) $error = 'Enter a name of 1–100 characters.';
        elseif (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Enter a valid email address.';
        elseif ($email !== $account['email'] && !password_verify(profile_input('verify_password'), $account['password_hash'])) $error = 'Enter your current password to change your email.';
        else {
            try {
                $stmt = $pdo->prepare('UPDATE users SET name=?, email=? WHERE id=? AND status=\'active\' AND password_hash=?');
                $stmt->execute([$name,$email,$uid,$account['password_hash']]);
                if (!$stmt->rowCount() && ($name !== $account['name'] || $email !== $account['email'])) $error = 'Account changed. Please try again.';
                else { $_SESSION['name'] = $name; set_flash('success','Profile saved successfully.'); }
            } catch (PDOException $ex) {
                if ((int)($ex->errorInfo[1] ?? 0) === 1062) $error = 'This email is already registered.';
                else { error_log($ex->getMessage()); $error = 'Unable to save profile. Please try again.'; }
            }
        }
    } elseif ($action === 'password') {
        $current = profile_input('current_password');
        $new = profile_input('new_password');
        $confirm = profile_input('confirm_password');
        if (!password_verify($current,$account['password_hash'])) $error = 'Current password is incorrect.';
        elseif ($policy = password_policy_errors($new)) $error = implode(' ', $policy);
        elseif ($new !== $confirm) $error = 'New passwords do not match.';
        elseif (password_verify($new,$account['password_hash'])) $error = 'Choose a different password.';
        else {
            $stmt=$pdo->prepare('UPDATE users SET password_hash=? WHERE id=? AND status=\'active\' AND password_hash=?');
            $stmt->execute([password_hash($new,PASSWORD_DEFAULT),$uid,$account['password_hash']]);
            if (!$stmt->rowCount()) $error='Account changed. Please try again.';
            else { session_regenerate_id(true); unset($_SESSION['csrf_token']); set_flash('success','Password updated successfully.'); }
        }
    } elseif ($action === 'export') {
        // Download everything stored about this user as one JSON file
        $get = function ($sql) use ($pdo, $uid) { $s = $pdo->prepare($sql); $s->execute([$uid]); return $s->fetchAll(); };
        $data = [
            'exported_at' => date('c'),
            'account'     => ['name' => $account['name'], 'email' => $account['email'], 'created_at' => $account['created_at'], 'last_login' => $account['last_login']],
            'my_categories' => $get('SELECT name, type, status FROM categories WHERE user_id = ?'),
            'income'      => $get('SELECT c.name AS category, i.amount, i.source, i.income_date, i.note FROM income i JOIN categories c ON c.id = i.category_id WHERE i.user_id = ? ORDER BY i.income_date'),
            'expenses'    => $get('SELECT c.name AS category, e.amount, e.description, e.expense_date FROM expenses e JOIN categories c ON c.id = e.category_id WHERE e.user_id = ? ORDER BY e.expense_date'),
            'budgets'     => $get('SELECT c.name AS category, b.month, b.year, b.limit_amount FROM budgets b JOIN categories c ON c.id = b.category_id WHERE b.user_id = ? ORDER BY b.year, b.month'),
            'savings_goals' => $get('SELECT id, title, target_amount, deadline, status FROM savings_goals WHERE user_id = ?'),
            'goal_contributions' => $get('SELECT g.title AS goal, gc.amount, gc.contribution_date FROM goal_contributions gc JOIN savings_goals g ON g.id = gc.goal_id WHERE g.user_id = ? ORDER BY gc.contribution_date'),
            'notifications' => $get('SELECT message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at'),
        ];
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="spendwise-my-data-' . date('Y-m-d') . '.json"');
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    } elseif ($action === 'delete') {
        // Permanent deletion: needs the password and the word DELETE. Foreign keys remove all of the user's records.
        if (!password_verify(profile_input('delete_password'), $account['password_hash'])) $error = 'Password is incorrect. Your account was not deleted.';
        elseif (profile_input('delete_confirm') !== 'DELETE') $error = 'Type DELETE in capital letters to confirm. Your account was not deleted.';
        else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE ml_logs SET user_id = NULL WHERE user_id = ?')->execute([$uid]);   // keep anonymous model statistics
                $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([mb_strtolower($account['email'])]);
                $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'user'")->execute([$uid]);
                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('account delete failed: ' . $ex->getMessage());
                set_flash('danger', 'Could not delete the account. Please try again.');
                header('Location: profile.php'); exit;
            }
            $_SESSION = [];
            session_regenerate_id(true);
            set_flash('success', 'Your account and all its data have been permanently deleted.');
            header('Location: ../index.php'); exit;
        }
    } else $error='Invalid action.';
    if ($error !== '') set_flash('danger',$error);
    header('Location: profile.php'); exit;
}
$_SESSION['name']=$account['name'];
require __DIR__ . '/../includes/user_header.php';
?>
<div class="mb-4"><h2 class="mb-1">My Profile</h2><p class="text-muted mb-0">Manage your personal information and account security.</p></div>
<div class="card mb-4"><div class="card-body p-4 d-flex align-items-center gap-3 flex-wrap">
<div class="rounded-circle d-grid bg-success-subtle text-success" style="width:64px;height:64px;place-items:center"><i class="bi bi-person-circle fs-2"></i></div>
<div class="flex-grow-1"><h4 class="mb-1"><?= e($account['name']) ?></h4><div class="text-muted text-break"><?= e($account['email']) ?></div></div><span class="badge bg-success-subtle text-success rounded-pill px-3 py-2"><i class="bi bi-check-circle me-1"></i>Active account</span>
</div></div>
<div class="row g-4"><div class="col-xl-6"><div class="card h-100"><div class="card-body p-4"><h5 class="mb-3">Personal information</h5>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="details">
<div class="mb-3"><label for="profile-name" class="form-label">Full name</label><input id="profile-name" class="form-control" name="name" maxlength="100" value="<?= e($account['name']) ?>" required autocomplete="name"></div>
<div class="mb-3"><label for="profile-email" class="form-label">Email address</label><input id="profile-email" class="form-control" type="email" name="email" maxlength="150" value="<?= e($account['email']) ?>" required autocomplete="email"></div>
<div class="mb-3"><label for="verify_password" class="form-label">Current password (required only to change email)</label><div class="input-group"><input id="verify_password" name="verify_password" type="password" autocomplete="current-password" class="form-control"><button type="button" class="btn pw-toggle" data-target="verify_password" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye-slash"></i></button></div></div>
<button class="btn btn-success" type="submit">Save Changes</button></form></div></div></div>
<div class="col-xl-6"><div class="card h-100"><div class="card-body p-4"><h5 class="mb-3">Change password</h5><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="password">
<?php foreach (['current_password'=>'Current password','new_password'=>'New password','confirm_password'=>'Confirm new password'] as $field=>$label): ?>
<div class="mb-3"><label class="form-label" for="<?= e($field) ?>"><?= e($label) ?></label><div class="input-group"><input class="form-control" type="password" id="<?= e($field) ?>" name="<?= e($field) ?>" autocomplete="<?= $field==='current_password'?'current-password':'new-password' ?>" required><button type="button" class="btn pw-toggle" data-target="<?= e($field) ?>" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye-slash"></i></button></div></div>
<?php endforeach; ?><p class="small text-muted">At least 8 characters, including uppercase, lowercase, number and special character (maximum 72 bytes).</p><button class="btn btn-success" type="submit">Update Password</button></form></div></div></div></div>
<div class="card mt-4"><div class="card-body p-4"><h5 class="mb-3">Account information</h5><div class="row g-3"><div class="col-md-4"><div class="text-muted small">Member since</div><?= e(date('d M Y, h:i A',strtotime($account['created_at']))) ?></div><div class="col-md-4"><div class="text-muted small">Last login</div><?= $account['last_login'] ? e(date('d M Y, h:i A',strtotime($account['last_login']))) : 'Not recorded' ?></div><div class="col-md-4"><div class="text-muted small">Account type</div>Personal account</div></div></div></div>
<div class="card mt-4"><div class="card-body p-4"><h5 class="mb-1">Your data</h5>
<p class="text-muted">You own your financial data. Download a copy at any time, or delete your account permanently. See the <a href="../privacy.php">Privacy Policy</a>.</p>
<form method="post" class="mb-4"><?= csrf_field() ?><input type="hidden" name="action" value="export"><button class="btn btn-outline-success" type="submit"><i class="bi bi-download"></i> Download my data (JSON)</button></form>
<div class="border border-danger-subtle rounded p-3"><h6 class="text-danger">Delete account</h6>
<p class="small text-muted mb-3">This permanently deletes your profile, income, expenses, budgets, goals and notifications. It cannot be undone.</p>
<form method="post" class="row g-2 align-items-end"><?= csrf_field() ?><input type="hidden" name="action" value="delete">
<div class="col-md-4"><label class="form-label small" for="delete_password">Password</label><input class="form-control" type="password" id="delete_password" name="delete_password" autocomplete="current-password" required></div>
<div class="col-md-4"><label class="form-label small" for="delete_confirm">Type DELETE to confirm</label><input class="form-control" id="delete_confirm" name="delete_confirm" autocomplete="off" required></div>
<div class="col-md-4"><button class="btn btn-danger w-100" type="submit" data-confirm="Permanently delete your account and all your data?">Delete my account</button></div></form></div>
</div></div>
<?php require __DIR__ . '/../includes/user_footer.php'; ?>
