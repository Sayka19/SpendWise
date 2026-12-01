<?php require __DIR__.'/includes/bootstrap.php';

admin_post('settings.php', function () {
    global $pdo;
    $warn = filter_var($_POST['budget_warning_pct'] ?? null, FILTER_VALIDATE_INT);
    if ($warn === false || $warn < 50 || $warn > 99) {
        throw new DomainException('Budget warning threshold must be a whole number between 50 and 99.');
    }
    $open = (($_POST['registration_open'] ?? '') === '1') ? '1' : '0';

    $ai = (($_POST['ai_chat_enabled'] ?? '') === '1') ? '1' : '0';

    $new = ['budget_warning_pct' => (string)$warn, 'registration_open' => $open, 'ai_chat_enabled' => $ai];
    $changes = [];
    foreach ($new as $key => $value) {
        $old = (string)get_setting($pdo, $key, '');
        if ($old === $value) continue;
        $st = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        $st->execute([$key, $value]);
        $changes[] = $key.': '.($old === '' ? '(unset)' : $old).' -> '.$value;
    }
    if ($changes) audit('Settings updated', implode('; ', $changes));
});

$warn = budget_warning_pct($pdo);
$open = get_setting($pdo, 'registration_open', '1') === '1';
$aiOn = get_setting($pdo, 'ai_chat_enabled', '1') === '1';
$title = 'Settings';
include __DIR__.'/includes/header.php'; ?>
<div class="panel">
  <h2>System configuration</h2>
  <p class="muted">These settings apply to the whole application.</p>
  <form method="post">
    <?= csrf_field() ?>
    <p>
      <label for="budget_warning_pct"><strong>Budget warning threshold (%)</strong></label><br>
      <input type="number" id="budget_warning_pct" name="budget_warning_pct" min="50" max="99" step="1" value="<?= e($warn) ?>" required>
      <br><small class="muted">Users get a warning when spending reaches this share of a budget (50–99). A second alert is always sent at 100%.</small>
    </p>
    <p>
      <label><input type="checkbox" name="registration_open" value="1" <?= $open ? 'checked' : '' ?>> <strong>Allow new user registrations</strong></label>
      <br><small class="muted">When off, the registration form rejects new sign-ups. Existing users are not affected.</small>
    </p>
    <p>
      <label><input type="checkbox" name="ai_chat_enabled" value="1" <?= $aiOn ? 'checked' : '' ?>> <strong>Enable the AI chat assistant</strong></label>
      <br><small class="muted">When off, the "Ask SpendWise" page stops answering. Users must also opt in themselves, and the Groq key is set in config/ai.local.php.</small>
    </p>
    <p><label><strong>Currency</strong></label><br><input value="Bangladeshi Taka (BDT, ৳)" disabled><br><small class="muted">The system currency is fixed to BDT.</small></p>
    <button type="submit">Save settings</button>
  </form>
</div>
<?php include __DIR__.'/includes/footer.php'; ?>
