<?php
$page_title = 'AI Insights';
require __DIR__ . '/../includes/user_header.php';
require_once __DIR__ . '/../includes/insights.php';

$uid      = (int)$_SESSION['user_id'];
$forecast = insights_forecast($pdo, $uid);
$items    = insights_build($pdo, $uid);
$months   = $forecast['months'] ?? [];
$target = $forecast['target_month'] ?? date('Y-m', strtotime('first day of next month'));
$nextLabel = date('F Y', strtotime($target . '-01'));
$currentMonth = date('Y-m');
$currentTotal = (float)insights_one($pdo, 'SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id=? AND expense_date>=? AND expense_date<=?', [$uid, date('Y-m-01'), date('Y-m-d')]);
$chartMonths = array_merge($months, [[$currentMonth, $currentTotal]]);
$peak     = max(array_merge([1], array_column($chartMonths, 1), !empty($forecast['enough_data']) ? [$forecast['high']] : []));
$typeClass = ['success' => 'success', 'warning' => 'warning', 'info' => 'info'];
?>
<div class="mb-4"><h4>AI Insights</h4><p class="text-muted mb-0">Predictions and tips calculated from your own income, expenses and budgets. Only you can see them.</p></div>

<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <section class="card h-100"><div class="card-body p-4">
      <div class="text-muted small mb-1"><i class="bi bi-stars"></i> Predicted expenses for <?= e($nextLabel) ?></div>
      <?php if (!empty($forecast['enough_data'])): ?>
        <div class="display-6 fw-semibold"><?= money($forecast['prediction']) ?></div>
        <div class="text-muted">Illustrative range <?= money($forecast['low']) ?> – <?= money($forecast['high']) ?></div>
        <?php $lastTotal = $months ? end($months)[1] : 0; if ($lastTotal > 0): $chg = ($forecast['prediction'] - $lastTotal) / $lastTotal * 100; ?>
          <p class="mt-3 mb-1"><?= $chg >= 0 ? 'About ' . round(abs($chg)) . '% higher' : 'About ' . round(abs($chg)) . '% lower' ?> than last completed month (<?= money($lastTotal) ?>).</p>
        <?php endif; ?>
        <p class="small text-muted mb-0">Based on your last <?= (int)$forecast['months_used'] ?> full months using <?= e($forecast['method']) ?>. The current month is excluded from training. The range uses historical spending variability, not a validated prediction interval.</p>
      <?php else: ?>
        <div class="fs-5 fw-semibold">Not enough history yet</div>
        <p class="text-muted mb-0">The prediction needs expenses from at least 3 full months. You have <?= (int)$forecast['months_used'] ?> so far. Keep recording your expenses and it will appear automatically.</p>
      <?php endif; ?>
    </div></section>
  </div>
  <div class="col-lg-7">
    <section class="card h-100"><div class="card-body p-4">
      <h5 class="mb-3">Monthly spending</h5>
      <?php if (!$chartMonths): ?>
        <p class="text-muted mb-0">Totals for completed months will appear here.</p>
      <?php else: foreach ($chartMonths as [$ym, $total]): ?>
        <div class="d-flex justify-content-between small"><span><?= e(date('M Y', strtotime($ym . '-01'))) ?><?= $ym === $currentMonth ? ' (to date)' : '' ?></span><span><?= money($total) ?></span></div>
        <div class="progress mb-2" style="height:8px"><div class="progress-bar <?= $ym === $currentMonth ? 'bg-warning' : 'bg-danger' ?>" style="width:<?= $peak > 0 ? round($total / $peak * 100, 1) : 0 ?>%"></div></div>
      <?php endforeach; if (!empty($forecast['enough_data'])): ?>
        <div class="d-flex justify-content-between small fw-semibold"><span><?= e(date('M Y', strtotime($target . '-01'))) ?> (predicted)</span><span><?= money($forecast['prediction']) ?></span></div>
        <div class="progress" style="height:8px"><div class="progress-bar bg-success progress-bar-striped" style="width:<?= round($forecast['prediction'] / $peak * 100, 1) ?>%"></div></div>
      <?php endif; endif; ?>
    </div></section>
  </div>
</div>

<h5 class="mb-3">Your spending insights</h5>
<div class="row g-3">
  <?php foreach ($items as [$type, $icon, $title, $text]): $c = $typeClass[$type] ?? 'primary'; ?>
    <div class="col-md-6">
      <div class="card h-100"><div class="card-body d-flex gap-3">
        <div class="icon-box bg-<?= $c ?>-subtle text-<?= $c ?> flex-shrink-0"><i class="bi <?= e($icon) ?>"></i></div>
        <div><div class="fw-semibold"><?= e($title) ?></div><div class="text-muted"><?= e($text) ?></div></div>
      </div></div>
    </div>
  <?php endforeach; ?>
</div>
<p class="small text-muted mt-4"><strong>Not financial advice.</strong> Insights use only your own records. The category suggestion on the Expenses page and this forecast are produced by machine-learning models trained for SpendWise.</p>
<?php require __DIR__ . '/../includes/user_footer.php'; ?>
