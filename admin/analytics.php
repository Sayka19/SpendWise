<?php
require __DIR__ . '/includes/bootstrap.php';

// Transactions per month (counts only, never amounts or descriptions): income and expense records merged by month
$rows = $pdo->query(
    "SELECT month_key, SUM(income_count) AS income_count, SUM(expense_count) AS expense_count
     FROM (
         SELECT DATE_FORMAT(income_date, '%Y-%m') month_key, COUNT(*) income_count, 0 expense_count FROM income GROUP BY month_key
         UNION ALL
         SELECT DATE_FORMAT(expense_date, '%Y-%m'), 0, COUNT(*) FROM expenses GROUP BY DATE_FORMAT(expense_date, '%Y-%m')
     ) t
     GROUP BY month_key ORDER BY month_key DESC LIMIT 12"
)->fetchAll();

$growth = $pdo->query(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') month_key, COUNT(*) n
     FROM users WHERE role = 'user' GROUP BY month_key ORDER BY month_key DESC LIMIT 12"
)->fetchAll();

$title = 'Analytics';
include __DIR__ . '/includes/header.php';
?>
<div class="panel">
  <h2>Monthly transaction activity</h2>
  <p class="muted">Counts only; no individual amounts or descriptions.</p>
  <table>
    <thead><tr><th>Month</th><th>Income records</th><th>Expense records</th></tr></thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr><td><?= e($r['month_key']) ?></td><td><?= e($r['income_count']) ?></td><td><?= e($r['expense_count']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="3">No data yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>

<div class="panel">
  <h2>New user registrations</h2>
  <table>
    <thead><tr><th>Month</th><th>New users</th></tr></thead>
    <tbody>
      <?php foreach ($growth as $r): ?>
        <tr><td><?= e($r['month_key']) ?></td><td><?= e($r['n']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$growth): ?><tr><td colspan="2">No data yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
