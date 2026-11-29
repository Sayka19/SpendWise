<?php require __DIR__.'/includes/bootstrap.php';
require_once __DIR__.'/../includes/ml.php';

/* System usage report: COUNTS ONLY. No amounts, descriptions, names or e-mails of users appear here. */
$users    = ['total' => (int)scalar("SELECT COUNT(*) FROM users WHERE role='user'"),
             'active' => (int)scalar("SELECT COUNT(*) FROM users WHERE role='user' AND status='active'"),
             'inactive' => (int)scalar("SELECT COUNT(*) FROM users WHERE role='user' AND status='inactive'"),
             'new_30' => (int)scalar("SELECT COUNT(*) FROM users WHERE role='user' AND created_at >= (NOW() - INTERVAL 30 DAY)")];
$growth   = $pdo->query("SELECT DATE_FORMAT(created_at,'%Y-%m') m, COUNT(*) n FROM users WHERE role='user' GROUP BY m ORDER BY m DESC LIMIT 12")->fetchAll();
$activity = $pdo->query("SELECT m, SUM(i) income_records, SUM(e) expense_records FROM (
                           SELECT DATE_FORMAT(income_date,'%Y-%m') m, COUNT(*) i, 0 e FROM income GROUP BY m
                           UNION ALL SELECT DATE_FORMAT(expense_date,'%Y-%m'), 0, COUNT(*) FROM expenses GROUP BY 1) t
                         GROUP BY m ORDER BY m DESC LIMIT 12")->fetchAll();
$goalsOngoing   = (int)scalar("SELECT COUNT(*) FROM savings_goals WHERE status='ongoing'");
$goalsCompleted = (int)scalar("SELECT COUNT(*) FROM savings_goals WHERE status='completed'");
$cats = $pdo->query("SELECT type, SUM(user_id IS NULL AND status='active') defaults_active, SUM(user_id IS NULL AND status='inactive') defaults_inactive, SUM(user_id IS NOT NULL) custom FROM categories GROUP BY type")->fetchAll();
$mlTotal   = (int)scalar('SELECT COUNT(*) FROM ml_logs');
$mlCorrect = (int)scalar('SELECT COUNT(*) FROM ml_logs WHERE was_correct=1');
$info = ml_model_info(); $eval = ml_evaluation();
$title = 'Usage report';
include __DIR__.'/includes/header.php'; ?>
<link rel="stylesheet" href="../assets/css/admin-report.css">
<div class="report-actions"><button type="button" data-print>Print report</button> <span class="muted">Counts only; no individual financial records or user details are included.</span></div>
<div class="report-head"><h1 style="margin:0">SpendWise System Usage Report</h1><div>Generated <?= e(date('d M Y, h:i A')) ?> by <?= e($_SESSION['name']) ?></div></div>

<div class="panel"><h2>Users</h2>
  <div class="metrics"><?php metric('Registered users', $users['total']); metric('Active', $users['active']); metric('Deactivated', $users['inactive']); metric('New (30 days)', $users['new_30']); ?></div>
  <table><thead><tr><th>Month</th><th>New users</th></tr></thead><tbody>
  <?php foreach ($growth as $r): ?><tr><td><?= e($r['m']) ?></td><td><?= e($r['n']) ?></td></tr><?php endforeach; if (!$growth): ?><tr><td colspan="2">No data yet.</td></tr><?php endif; ?></tbody></table>
</div>

<div class="panel"><h2>Activity</h2>
  <div class="metrics"><?php metric('Income records', scalar('SELECT COUNT(*) FROM income')); metric('Expense records', scalar('SELECT COUNT(*) FROM expenses')); metric('Budgets', scalar('SELECT COUNT(*) FROM budgets')); metric('Savings goals', $goalsOngoing + $goalsCompleted); ?></div>
  <p class="muted">Goals: <?= $goalsOngoing ?> ongoing, <?= $goalsCompleted ?> completed.</p>
  <table><thead><tr><th>Month</th><th>Income records</th><th>Expense records</th></tr></thead><tbody>
  <?php foreach ($activity as $r): ?><tr><td><?= e($r['m']) ?></td><td><?= e($r['income_records']) ?></td><td><?= e($r['expense_records']) ?></td></tr><?php endforeach; if (!$activity): ?><tr><td colspan="3">No data yet.</td></tr><?php endif; ?></tbody></table>
</div>

<div class="panel"><h2>Categories</h2>
  <table><thead><tr><th>Type</th><th>Default (active)</th><th>Default (deactivated)</th><th>Created by users</th></tr></thead><tbody>
  <?php foreach ($cats as $r): ?><tr><td><?= e(ucfirst($r['type'])) ?></td><td><?= e($r['defaults_active']) ?></td><td><?= e($r['defaults_inactive']) ?></td><td><?= e($r['custom']) ?></td></tr><?php endforeach; ?></tbody></table>
</div>

<div class="panel"><h2>AI category suggestions</h2>
  <div class="metrics"><?php metric('Model version', $info['model_version'] ?? 'none'); metric('Held-out accuracy', $eval ? number_format(100*$eval['accuracy'], 1).'%' : 'N/A'); metric('Suggestions logged', $mlTotal); metric('Accepted by users', $mlTotal ? number_format(100*$mlCorrect/$mlTotal, 1).'%' : 'N/A'); ?></div>
  <p class="muted">Held-out accuracy comes from synthetic test data and is not real-world accuracy.</p>
</div>

<div class="panel"><h2>System settings</h2>
  <table><tbody>
    <tr><td>Budget warning threshold</td><td><?= e(budget_warning_pct($pdo)) ?>%</td></tr>
    <tr><td>New registrations</td><td><?= get_setting($pdo, 'registration_open', '1') === '1' ? 'Open' : 'Closed' ?></td></tr>
    <tr><td>Currency</td><td>BDT</td></tr>
  </tbody></table>
</div>
<?php include __DIR__.'/includes/footer.php'; ?>
