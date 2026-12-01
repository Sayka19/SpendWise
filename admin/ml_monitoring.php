<?php require __DIR__.'/includes/bootstrap.php';
require_once __DIR__.'/../includes/ml.php';

/* "Test prediction engine" button: runs one fixed sample through Python and reports the result. */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $t = microtime(true);
    $res = ml_predict_category('Lunch at a restaurant');
    if ($res) {
        set_flash('success', sprintf('Prediction engine is working: sample "Lunch at a restaurant" -> %s (%d%% confidence), %.1f s.', $res['category'], round($res['confidence'] * 100), microtime(true) - $t));
    } else {
        set_flash('danger', 'Prediction engine is not responding. Check that Python and the packages in ml/requirements.txt are installed (see ML_PYTHON in includes/ml.php, or set SPENDWISE_PYTHON). Users still get keyword suggestions.');
    }
    redirect_admin('ml_monitoring.php');
}

$info = ml_model_info();
$eval = ml_evaluation();

$total   = (int)scalar('SELECT COUNT(*) FROM ml_logs');
$correct = (int)scalar('SELECT COUNT(*) FROM ml_logs WHERE was_correct=1');
$wrong   = $total - $correct;
$byCat   = $pdo->query('SELECT predicted_category, COUNT(*) n, SUM(was_correct=1) ok, AVG(confidence) conf FROM ml_logs GROUP BY predicted_category ORDER BY n DESC')->fetchAll();
$fixes   = $pdo->query('SELECT predicted_category, final_category, COUNT(*) n FROM ml_logs WHERE was_correct=0 GROUP BY predicted_category, final_category ORDER BY n DESC LIMIT 8')->fetchAll();
$byVer   = $pdo->query('SELECT COALESCE(model_version,"unknown") v, COUNT(*) n, SUM(was_correct=1) ok FROM ml_logs GROUP BY v ORDER BY MAX(created_at) DESC LIMIT 5')->fetchAll();
$recent  = (int)scalar("SELECT COUNT(*) FROM ml_logs WHERE created_at >= (NOW() - INTERVAL 30 DAY)");
$title = 'ML monitoring';
include __DIR__.'/includes/header.php'; ?>
<p class="muted">Aggregated model performance only. Individual descriptions and users are never shown.</p>

<div class="panel">
  <h2>Category prediction model</h2>
  <?php if (!$info || !$eval): ?>
    <p>No trained model found. Run <code>python ml/training/train_category.py</code> to create one.</p>
  <?php else: ?>
    <div class="metrics">
      <?php metric('Version', $info['model_version'] ?? '-'); metric('Algorithm', $info['algorithm'] ?? '-'); metric('Held-out accuracy', number_format(100*($eval['accuracy'] ?? 0), 1).'%'); metric('Macro F1', number_format(100*($eval['macro_f1'] ?? 0), 1).'%'); ?>
    </div>
    <p class="muted">Suggestions are shown only at <?= e(number_format(100*($info['min_confidence'] ?? 0))) ?>% confidence or higher
      (about <?= e(number_format(100*($eval['held_out_coverage_at_min_confidence'] ?? 0))) ?>% of held-out items qualified; <?= e(number_format(100*($eval['held_out_accuracy_at_min_confidence'] ?? 0))) ?>% of those were correct).
      Trained <?= e(str_replace('T', ' ', $info['trained_at'] ?? '')) ?> on <?= e($eval['items'] ?? '?') ?> distinct items.</p>
    <p class="muted"><?= e($eval['note'] ?? '') ?></p>
    <table><thead><tr><th>Category</th><th>Precision</th><th>Recall</th><th>F1</th><th>Test rows</th></tr></thead><tbody>
    <?php foreach (($eval['report'] ?? []) as $name => $r): if (!is_array($r) || in_array($name, ['macro avg', 'weighted avg'], true)) continue; ?>
      <tr><td><?= e($name) ?></td><td><?= e(number_format($r['precision'] ?? 0, 2)) ?></td><td><?= e(number_format($r['recall'] ?? 0, 2)) ?></td><td><?= e(number_format($r['f1-score'] ?? 0, 2)) ?></td><td><?= e((int)($r['support'] ?? 0)) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
  <?php endif; ?>
  <p class="muted" style="margin-top:1rem">Fast prediction service: <strong><?= ml_service_up() ? 'running (replies in milliseconds)' : 'not running' ?></strong><?php if (!ml_service_up()): ?> &mdash; optional. Double-click <code>ml/start_ml_service.bat</code> to start it; otherwise each suggestion takes a few seconds.<?php endif; ?></p>
  <form method="post" style="margin-top:1rem"><?= csrf_field() ?><button type="submit">Test prediction engine</button></form>
</div>

<h2 style="margin:1.2rem 0 .4rem">Live feedback from users</h2>
<p class="muted">Compares the suggested category with the category users finally saved. Agreement is not independent test accuracy.</p>
<div class="metrics"><?php metric('Suggestions logged', $total); metric('Accepted as suggested', $correct); metric('Corrected by user', $wrong); metric('Agreement', $total ? number_format(100*$correct/$total, 1).'%' : 'N/A'); metric('Last 30 days', $recent); ?></div>

<div class="panel"><h2>Performance by predicted category</h2>
<?php if (!$total): ?><p>No feedback yet. Entries appear when users save a new expense after an AI category suggestion.</p><?php else: ?>
<table><thead><tr><th>Predicted category</th><th>Count</th><th>Accepted</th><th>Agreement</th><th>Avg confidence</th></tr></thead><tbody>
<?php foreach ($byCat as $r): ?><tr><td><?= e($r['predicted_category']) ?></td><td><?= e($r['n']) ?></td><td><?= e($r['ok']) ?></td><td><?= e(number_format(100*$r['ok']/$r['n'], 1)) ?>%</td><td><?= $r['conf'] !== null ? e(number_format(100*$r['conf'], 0)).'%' : '-' ?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?></div>

<?php if ($fixes): ?><div class="panel"><h2>Most common corrections</h2>
<table><thead><tr><th>Suggested</th><th>User chose</th><th>Times</th></tr></thead><tbody>
<?php foreach ($fixes as $r): ?><tr><td><?= e($r['predicted_category']) ?></td><td><?= e($r['final_category']) ?></td><td><?= e($r['n']) ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>

<?php if ($byVer): ?><div class="panel"><h2>By model version</h2>
<table><thead><tr><th>Version</th><th>Suggestions</th><th>Agreement</th></tr></thead><tbody>
<?php foreach ($byVer as $r): ?><tr><td><?= e($r['v']) ?></td><td><?= e($r['n']) ?></td><td><?= e(number_format(100*$r['ok']/$r['n'], 1)) ?>%</td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<?php include __DIR__.'/includes/footer.php'; ?>
