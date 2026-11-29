<?php
$page_title = 'Dashboard';
require '../includes/user_header.php';

$uid = $_SESSION['user_id'];

$q = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM income WHERE user_id = ?");
$q->execute([$uid]);
$total_income = $q->fetchColumn();

$q = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id = ?");
$q->execute([$uid]);
$total_expense = $q->fetchColumn();

$q = $pdo->prepare(
    "SELECT COALESCE(SUM(amount),0) FROM expenses
     WHERE user_id = ? AND expense_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND expense_date < DATE_FORMAT(CURDATE(), '%Y-%m-01') + INTERVAL 1 MONTH"
);
$q->execute([$uid]);
$month_expense = $q->fetchColumn();

$balance = $total_income - $total_expense;
$has_data = ($total_income > 0 || $total_expense > 0);
$now = new DateTimeImmutable('first day of this month midnight');
$start = $now->format('Y-m-d');
$next = $now->modify('+1 month')->format('Y-m-d');
$first = $now->modify('-5 months')->format('Y-m-d');
function dashboard_rows($pdo, $sql, $params) {
    $stmt = $pdo->prepare($sql); $stmt->execute($params); return $stmt->fetchAll();
}
function dashboard_pct($amount, $limit) { return $limit > 0 ? max(0, (float)$amount / (float)$limit * 100) : 0; }
function dashboard_width($pct) { return number_format(max(0,min(100,$pct)),2,'.',''); }
$months = [];
for ($i=5; $i>=0; $i--) {
    $d=$now->modify("-$i months"); $months[$d->format('Y-m')] = ['label'=>$d->format('M y'),'income'=>0,'expense'=>0];
}
foreach (['income'=>'income_date','expenses'=>'expense_date'] as $table=>$field) {
    $key = $table === 'income' ? 'income' : 'expense';
    foreach (dashboard_rows($pdo,"SELECT DATE_FORMAT($field,'%Y-%m') AS ym, SUM(amount) AS total FROM $table WHERE user_id=? AND $field>=? AND $field<? GROUP BY ym",[$uid,$first,$next]) as $r) {
        $months[$r['ym']][$key]=(float)$r['total'];
    }
}
$current = $months[$now->format('Y-m')];
$month_expense = $current['expense'];
$peak = max(1,...array_column($months,'income'),...array_column($months,'expense'));
$breakdown=dashboard_rows($pdo,"SELECT c.name,SUM(e.amount) AS total FROM expenses e JOIN categories c ON c.id=e.category_id WHERE e.user_id=? AND e.expense_date>=? AND e.expense_date<? GROUP BY c.id,c.name ORDER BY total DESC",[$uid,$start,$next]);
$budgets=dashboard_rows($pdo,"SELECT c.name,b.limit_amount,COALESCE(SUM(e.amount),0) AS spent FROM budgets b JOIN categories c ON c.id=b.category_id LEFT JOIN expenses e ON e.user_id=b.user_id AND e.category_id=b.category_id AND e.expense_date>=? AND e.expense_date<? WHERE b.user_id=? AND b.month=? AND b.year=? GROUP BY b.id,c.name,b.limit_amount ORDER BY c.name",[$start,$next,$uid,$now->format('n'),$now->format('Y')]);
$goals=dashboard_rows($pdo,"SELECT g.title,g.target_amount,g.status,COALESCE(SUM(gc.amount),0) AS saved FROM savings_goals g LEFT JOIN goal_contributions gc ON gc.goal_id=g.id WHERE g.user_id=? GROUP BY g.id,g.title,g.target_amount,g.status ORDER BY g.status='completed',g.id DESC",[$uid]);
$recent=dashboard_rows($pdo,"SELECT * FROM (SELECT i.id,i.income_date AS tx_date,COALESCE(NULLIF(i.source,''),c.name) AS description,c.name AS category,i.amount,'Income' AS kind FROM income i JOIN categories c ON c.id=i.category_id WHERE i.user_id=? UNION ALL SELECT e.id,e.expense_date,e.description,c.name,e.amount,'Expense' FROM expenses e JOIN categories c ON c.id=e.category_id WHERE e.user_id=?) t ORDER BY tx_date DESC,id DESC,kind LIMIT 8",[$uid,$uid]);
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
  <div>
    <h4 class="mb-1">Hello, <?= e($_SESSION['name']) ?> 👋</h4>
    <p class="text-muted mb-0"><?= date('l, d F Y') ?></p>
  </div>
  <div class="mt-2 mt-md-0">
    <a href="income.php?action=add" class="btn btn-success"><i class="bi bi-plus-lg"></i> Add Income</a>
    <a href="expenses.php?action=add" class="btn btn-outline-danger"><i class="bi bi-plus-lg"></i> Add Expense</a>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="card stat-card"><div class="card-body d-flex align-items-center">
      <div class="icon-box bg-success-subtle text-success me-3"><i class="bi bi-arrow-down-circle"></i></div>
      <div><div class="text-muted small">Total Income</div><div class="fs-5 fw-semibold"><?= money($total_income) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="card stat-card"><div class="card-body d-flex align-items-center">
      <div class="icon-box bg-danger-subtle text-danger me-3"><i class="bi bi-arrow-up-circle"></i></div>
      <div><div class="text-muted small">Total Expenses</div><div class="fs-5 fw-semibold"><?= money($total_expense) ?></div></div>
    </div></div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="card stat-card"><div class="card-body d-flex align-items-center">
      <div class="icon-box bg-info-subtle text-info me-3"><i class="bi bi-wallet2"></i></div>
      <div>
        <div class="text-muted small">Current Balance</div>
        <div class="fs-5 fw-semibold <?= $balance < 0 ? 'text-danger' : '' ?>"><?= money($balance) ?></div>
      </div>
    </div></div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="card stat-card"><div class="card-body d-flex align-items-center">
      <div class="icon-box bg-warning-subtle text-warning me-3"><i class="bi bi-calendar-month"></i></div>
      <div><div class="text-muted small">Spent This Month</div><div class="fs-5 fw-semibold"><?= money($month_expense) ?></div></div>
    </div></div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/insights.php'; $fc = insights_forecast($pdo, $uid); ?>
<div class="card mb-4"><div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
  <div class="d-flex align-items-center">
    <div class="icon-box bg-success-subtle text-success me-3"><i class="bi bi-stars"></i></div>
    <div>
      <div class="text-muted small">Predicted expenses for <?= e(date('F Y', strtotime(($fc['target_month'] ?? date('Y-m', strtotime('first day of next month'))) . '-01'))) ?></div>
      <?php if (!empty($fc['enough_data'])): ?>
        <div class="fs-5 fw-semibold"><?= money($fc['prediction']) ?> <span class="text-muted fs-6 fw-normal">(illustrative range <?= money($fc['low']) ?> – <?= money($fc['high']) ?>)</span></div>
      <?php else: ?>
        <div class="fw-semibold">Not enough history yet <span class="text-muted fw-normal">(needs 3 full months of expenses)</span></div>
      <?php endif; ?>
    </div>
  </div>
  <a href="insights.php" class="btn btn-outline-success btn-sm">View AI insights</a>
</div></div>
<div class="dashboard-details">
<div class="row g-3 mb-3">
  <div class="col-xl-8"><section class="card h-100"><div class="card-body p-4">
    <h5>Income vs. expenses</h5><p class="text-muted small">Last six calendar months · BDT</p>
    <div class="d-flex gap-3 small mb-3"><span class="text-success">● Income</span><span class="text-danger">● Expenses</span></div>
    <?php if (!array_sum(array_column($months,'income')) && !array_sum(array_column($months,'expense'))): ?><p class="text-muted">No transactions in this period.</p><?php endif; ?>
    <div class="sw-chart" role="img" aria-label="Six-month income and expense comparison; exact figures in table below">
      <?php foreach ($months as $m): ?><div class="sw-month"><div class="sw-bars">
      <div class="sw-bar bg-success" style="height:<?= dashboard_width($m['income']/$peak*100) ?>%" title="Income <?= e(money($m['income'])) ?>"></div>
      <div class="sw-bar bg-danger" style="height:<?= dashboard_width($m['expense']/$peak*100) ?>%" title="Expenses <?= e(money($m['expense'])) ?>"></div>
      </div><small><?= e($m['label']) ?></small></div><?php endforeach; ?>
    </div>
    <details class="mt-3"><summary>View exact monthly amounts</summary><div class="table-responsive"><table class="table table-sm mt-2"><thead><tr><th>Month</th><th>Income</th><th>Expenses</th></tr></thead><tbody><?php foreach($months as $m): ?><tr><td><?= e($m['label']) ?></td><td><?= money($m['income']) ?></td><td><?= money($m['expense']) ?></td></tr><?php endforeach; ?></tbody></table></div></details>
  </div></section></div>
  <div class="col-xl-4"><section class="card h-100"><div class="card-body p-4"><h5>Expense breakdown</h5><p class="text-muted small"><?= e($now->format('F Y')) ?> · <?= money($month_expense) ?></p>
  <?php if (!$breakdown): ?><p class="text-muted">No expenses this month.</p><?php endif; ?>
  <?php foreach($breakdown as $r): $pct=dashboard_pct($r['total'],$month_expense); ?><div class="mb-3"><div class="d-flex justify-content-between gap-2 small mb-1"><span><?= e($r['name']) ?></span><strong><?= money($r['total']) ?></strong></div><div class="progress sw-progress" role="progressbar" aria-label="<?= e($r['name']) ?>" aria-valuenow="<?= dashboard_width($pct) ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-success" style="width:<?= dashboard_width($pct) ?>%"></div></div><small class="text-muted"><?= number_format($pct,1) ?>%</small></div><?php endforeach; ?>
  </div></section></div>
</div>
<div class="row g-3 mb-3">
  <div class="col-lg-6"><section class="card h-100"><div class="card-body p-4"><div class="d-flex justify-content-between align-items-center gap-2 mb-3"><h5 class="mb-0">Budget overview</h5><a href="budgets.php" class="small">View all</a></div><p class="text-muted small"><?= e($now->format('F Y')) ?></p>
  <?php if (!$budgets): ?><p class="text-muted">No budgets for this month.</p><a href="budgets.php" class="btn btn-outline-success btn-sm">Set a budget</a><?php endif; ?>
  <?php foreach($budgets as $r): $pct=dashboard_pct($r['spent'],$r['limit_amount']); $color=$pct>=100?'danger':($pct>=budget_warning_pct($pdo)?'warning':'success'); ?><div class="mb-3"><div class="d-flex justify-content-between gap-2"><strong><?= e($r['name']) ?></strong><span class="text-<?= $color ?>"><?= number_format($pct,1) ?>%</span></div><div class="progress sw-progress my-2" role="progressbar" aria-label="Budget used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= dashboard_width($pct) ?>"><div class="progress-bar bg-<?= $color ?>" style="width:<?= dashboard_width($pct) ?>%"></div></div><small class="text-muted"><?= money($r['spent']) ?> of <?= money($r['limit_amount']) ?></small><?php if($pct>100): ?><div class="small text-danger">Exceeded by <?= money($r['spent']-$r['limit_amount']) ?></div><?php elseif($pct>=80): ?><div class="small text-<?= $color ?>"><?= $pct>=100?'Limit reached':'Approaching limit' ?></div><?php endif; ?></div><?php endforeach; ?>
  </div></section></div>
  <div class="col-lg-6"><section class="card h-100"><div class="card-body p-4"><div class="d-flex justify-content-between align-items-center gap-2 mb-3"><h5 class="mb-0">Savings goals</h5><a href="goals.php" class="small">View all</a></div>
  <?php if (!$goals): ?><p class="text-muted">No savings goals yet.</p><a href="goals.php" class="btn btn-outline-success btn-sm">Create a goal</a><?php endif; ?>
  <?php foreach($goals as $r): $pct=dashboard_pct($r['saved'],$r['target_amount']); ?><div class="mb-3"><div class="d-flex justify-content-between gap-2"><strong><?= e($r['title']) ?></strong><span class="text-success"><?= number_format($pct,1) ?>%</span></div><div class="progress sw-progress my-2" role="progressbar" aria-label="Savings progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= dashboard_width($pct) ?>"><div class="progress-bar bg-success" style="width:<?= dashboard_width($pct) ?>%"></div></div><small class="text-muted"><?= money($r['saved']) ?> of <?= money($r['target_amount']) ?> · <?= e(ucfirst($r['status'])) ?></small></div><?php endforeach; ?>
  </div></section></div>
</div>
<section class="card"><div class="card-body p-4"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h5 class="mb-0">Recent transactions</h5><div class="d-flex gap-3 small"><a href="income.php">View income</a><a href="expenses.php">View expenses</a></div></div>
<?php if (!$recent): ?><p class="text-muted">No transactions yet. Add income or expenses to get started.</p><?php else: ?><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Date</th><th>Description</th><th>Category</th><th>Type</th><th class="text-end">Amount</th></tr></thead><tbody><?php foreach($recent as $r): ?><tr><td><?= e(date('d M Y',strtotime($r['tx_date']))) ?></td><td><?= e($r['description']) ?></td><td><?= e($r['category']) ?></td><td><?= e($r['kind']) ?></td><td class="text-end text-nowrap text-<?= $r['kind']==='Income'?'success':'danger' ?>"><?= $r['kind']==='Income'?'+':'−' ?><?= money($r['amount']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div></section></div>
<?php require '../includes/user_footer.php'; ?>
