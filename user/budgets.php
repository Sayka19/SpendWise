<?php
$page_title = 'Budgets';
require_once __DIR__ . '/../includes/auth_check.php';
require_user();

$uid = $_SESSION['user_id'];

/* ---------- Selected month ---------- */
$period = $_GET['period'] ?? ($_POST['period'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) { $period = date('Y-m'); }
[$year, $month] = array_map('intval', explode('-', $period));

/* ---------- Expense categories ---------- */
$st = $pdo->prepare(
    "SELECT id, name, status FROM categories
     WHERE type = 'expense' AND (user_id IS NULL OR user_id = ?) ORDER BY name"
);
$st->execute([$uid]);
$categories = $st->fetchAll();
$valid_cat_ids = array_column(array_filter($categories, fn($c) => $c['status'] === 'active'), 'id');

/* ---------- Save / delete ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $bid = (int)($_POST['id'] ?? 0);
        $old = $pdo->prepare("SELECT category_id, year, month FROM budgets WHERE id = ? AND user_id = ?");
        $old->execute([$bid, $uid]);
        $old = $old->fetch();
        $pdo->prepare("DELETE FROM budgets WHERE id = ? AND user_id = ?")->execute([$bid, $uid]);
        if ($old) check_budget_alerts($pdo, $uid, (int)$old['category_id'], sprintf('%04d-%02d-01', $old['year'], $old['month']));
        set_flash('success', 'Budget removed.');
    }

    if ($action === 'copy_previous') {
        // Copies last month's limits for active categories that have no budget yet this month (existing ones are never overwritten)
        $prev = (new DateTime(sprintf('%04d-%02d-01', $year, $month)))->modify('-1 month');
        $copy = $pdo->prepare(
            "INSERT IGNORE INTO budgets (user_id, category_id, month, year, limit_amount)
             SELECT b.user_id, b.category_id, ?, ?, b.limit_amount
             FROM budgets b JOIN categories c ON c.id = b.category_id
             WHERE b.user_id = ? AND b.month = ? AND b.year = ? AND c.status = 'active'"
        );
        $copy->execute([$month, $year, $uid, (int)$prev->format('n'), (int)$prev->format('Y')]);
        $n = $copy->rowCount();
        if ($n > 0) {
            $cats = $pdo->prepare("SELECT category_id FROM budgets WHERE user_id = ? AND month = ? AND year = ?");
            $cats->execute([$uid, $month, $year]);
            foreach ($cats->fetchAll(PDO::FETCH_COLUMN) as $cid) {
                check_budget_alerts($pdo, $uid, (int)$cid, sprintf('%04d-%02d-01', $year, $month));
            }
            set_flash('success', $n . ' budget' . ($n === 1 ? '' : 's') . ' copied from ' . $prev->format('F Y') . '.');
        } else {
            set_flash('info', 'Nothing to copy: ' . $prev->format('F Y') . ' has no budgets, or they already exist for this month.');
        }
    }

    if ($action === 'save') {
        $category_id = (int)($_POST['category_id'] ?? 0);
        $limit = trim($_POST['limit_amount'] ?? '');
        $errors = [];
        $keep_archived = false;
        if (!in_array($category_id, $valid_cat_ids)) {
            $check = $pdo->prepare("SELECT COUNT(*) FROM budgets WHERE user_id=? AND category_id=? AND month=? AND year=? AND id=?");
            $check->execute([$uid,$category_id,$month,$year,(int)($_POST['edit_id'] ?? 0)]);
            $keep_archived = (bool)$check->fetchColumn();
        }
        if (!in_array($category_id, $valid_cat_ids) && !$keep_archived) $errors[] = 'Please select a valid category.';
        if (!valid_money($limit)) $errors[] = 'Enter a valid budget amount greater than 0 (up to 2 decimal places).';

        if ($errors) {
            set_flash('danger', implode(' ', $errors));
        } else {
            // One budget per category per month: add, or update if it exists
            $pdo->prepare(
                "INSERT INTO budgets (user_id, category_id, month, year, limit_amount)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE limit_amount = VALUES(limit_amount)"
            )->execute([$uid, $category_id, $month, $year, $limit]);
            check_budget_alerts($pdo, $uid, $category_id, sprintf('%04d-%02d-01', $year, $month));
            set_flash('success', 'Budget saved.');
        }
    }
    header('Location: budgets.php?period=' . $period);
    exit;
}

/* ---------- Budgets with spending ---------- */
$st = $pdo->prepare(
    "SELECT b.*, c.name AS category,
        COALESCE((SELECT SUM(e.amount) FROM expenses e
                  WHERE e.user_id = b.user_id AND e.category_id = b.category_id
                    AND e.expense_date >= DATE_ADD(MAKEDATE(b.year, 1), INTERVAL b.month - 1 MONTH)
                    AND e.expense_date <  DATE_ADD(MAKEDATE(b.year, 1), INTERVAL b.month MONTH)), 0) AS spent
     FROM budgets b JOIN categories c ON c.id = b.category_id
     WHERE b.user_id = ? AND b.month = ? AND b.year = ?
     ORDER BY c.name"
);
$st->execute([$uid, $month, $year]);
$rows = $st->fetchAll();

$total_limit = array_sum(array_column($rows, 'limit_amount'));
$total_spent = array_sum(array_column($rows, 'spent'));
$month_label = date('F Y', mktime(0, 0, 0, $month, 1, $year));
require __DIR__ . '/../includes/user_header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
  <div>
    <h4 class="mb-0">Budgets</h4>
    <small class="text-muted">Set monthly spending limits per category</small>
  </div>
  <div class="d-flex gap-2 mt-2 mt-md-0">
    <form method="GET" class="d-flex gap-2">
      <input type="month" name="period" class="form-control" value="<?= e($period) ?>" data-autosubmit>
    </form>
    <form method="POST" data-confirm="Copy last month's budget limits into this month? Budgets you already set are kept.">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="copy_previous">
      <input type="hidden" name="period" value="<?= e($period) ?>">
      <button class="btn btn-outline-success" type="submit" title="Copy last month's limits"><i class="bi bi-copy"></i> Copy last month</button>
    </form>
    <button class="btn btn-success" id="addBtn"><i class="bi bi-plus-lg"></i> Set Budget</button>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-md-4">
    <div class="card stat-card"><div class="card-body">
      <div class="text-muted small">Total Budget &middot; <?= e($month_label) ?></div>
      <div class="fs-4 fw-semibold"><?= money($total_limit) ?></div>
    </div></div>
  </div>
  <div class="col-md-4">
    <div class="card stat-card"><div class="card-body">
      <div class="text-muted small">Spent (budgeted categories)</div>
      <div class="fs-4 fw-semibold"><?= money($total_spent) ?></div>
    </div></div>
  </div>
  <div class="col-md-4">
    <div class="card stat-card"><div class="card-body">
      <div class="text-muted small"><?= $total_spent > $total_limit ? 'Over budget by' : 'Remaining' ?></div>
      <div class="fs-4 fw-semibold <?= $total_spent > $total_limit ? 'text-danger' : 'text-success' ?>">
        <?= money(abs($total_limit - $total_spent)) ?>
      </div>
    </div></div>
  </div>
</div>

<?php if (!$rows): ?>
  <div class="card"><div class="card-body text-center py-5 text-muted">
    <i class="bi bi-pie-chart fs-1 d-block mb-2"></i>
    No budgets for <?= e($month_label) ?>. Click "Set Budget" to create one.
  </div></div>
<?php endif; ?>

<div class="row g-3">
<?php foreach ($rows as $r):
    $pct   = $r['limit_amount'] > 0 ? $r['spent'] / $r['limit_amount'] * 100 : 0;
    $color = $pct >= 100 ? 'danger' : ($pct >= budget_warning_pct($pdo) ? 'warning' : 'success');
    $left  = $r['limit_amount'] - $r['spent'];
?>
  <div class="col-md-6 col-xl-4">
    <div class="card h-100"><div class="card-body">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <h6 class="mb-0"><?= e($r['category']) ?></h6>
        <div class="text-nowrap">
          <button class="btn btn-sm btn-outline-primary editBtn"
                  data-id="<?= $r['id'] ?>" data-category="<?= $r['category_id'] ?>" data-limit="<?= e($r['limit_amount']) ?>" title="Edit">
            <i class="bi bi-pencil"></i></button>
          <button class="btn btn-sm btn-outline-danger deleteBtn"
                  data-id="<?= $r['id'] ?>" data-info="<?= e($r['category']) ?> - <?= e($month_label) ?>" title="Delete">
            <i class="bi bi-trash"></i></button>
        </div>
      </div>
      <div class="progress mb-2" style="height:10px">
        <div class="progress-bar bg-<?= $color ?>" style="width: <?= min(100, round($pct)) ?>%"></div>
      </div>
      <div class="d-flex justify-content-between small">
        <span><?= money($r['spent']) ?> of <?= money($r['limit_amount']) ?></span>
        <span class="fw-semibold text-<?= $color ?>"><?= round($pct) ?>%</span>
      </div>
      <div class="small mt-1 <?= $left < 0 ? 'text-danger' : 'text-muted' ?>">
        <?= $left < 0 ? 'Over by ' . money(-$left) : money($left) . ' remaining' ?>
      </div>
    </div></div>
  </div>
<?php endforeach; ?>
</div>

<!-- Set / edit budget -->
<div class="modal fade" id="budgetModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="period" value="<?= e($period) ?>">
      <div class="modal-header">
        <h5 class="modal-title">Set Budget &middot; <?= e($month_label) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Category <span class="text-danger">*</span></label>
          <input type="hidden" name="edit_id" id="f_edit_id" value="0"><select name="category_id" id="f_category" class="form-select" required>
            <option value="">Select category</option>
            <?php foreach ($categories as $c): if ($c['status'] !== 'active') continue; ?>
              <option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">If this category already has a budget this month, it will be updated.</div>
        </div>
        <div class="mb-3">
          <label class="form-label">Monthly Limit (৳) <span class="text-danger">*</span></label>
          <input type="number" name="limit_amount" id="f_limit" class="form-control" step="any" min="0.01" required>
          <div class="form-text">You will get a warning at <?= budget_warning_pct($pdo) ?>% of this limit and an alert at 100%.</div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-success">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- Delete confirmation -->
<div class="modal fade" id="deleteModal" tabindex="-1">
  <div class="modal-dialog modal-sm modal-dialog-centered">
    <form method="POST" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="period" value="<?= e($period) ?>">
      <input type="hidden" name="id" id="del_id">
      <div class="modal-body text-center py-4">
        <i class="bi bi-exclamation-triangle text-danger fs-1"></i>
        <h5 class="mt-2">Remove this budget?</h5>
        <p class="text-muted mb-0" id="del_info"></p>
        <small class="text-muted">Your expenses are not affected.</small>
      </div>
      <div class="modal-footer justify-content-center">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-danger">Remove</button>
      </div>
    </form>
  </div>
</div>

<script nonce="<?= csp_nonce() ?>">
document.addEventListener('DOMContentLoaded', function () {
  const archivedCategories = <?= json_encode(array_column(array_filter($categories, fn($c) => $c['status'] === 'inactive'), 'name', 'id'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  function selectCategory(id) {
    const select = document.getElementById('f_category');
    select.querySelectorAll('[data-archived]').forEach(option => option.remove());
    if (id && Object.prototype.hasOwnProperty.call(archivedCategories, id)) {
      const option = new Option(archivedCategories[id] + ' (inactive)', id);
      option.dataset.archived = '1';
      select.add(option);
    }
    select.value = id || '';
  }

  var budgetModal = new bootstrap.Modal(document.getElementById('budgetModal'));
  var deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));

  document.getElementById('addBtn').addEventListener('click', function () {
    selectCategory('');
    document.getElementById('f_edit_id').value = 0;
    document.getElementById('f_limit').value = '';
    budgetModal.show();
  });
  document.querySelectorAll('.editBtn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      selectCategory(btn.dataset.category);
      document.getElementById('f_edit_id').value = btn.dataset.id;
      document.getElementById('f_limit').value = btn.dataset.limit;
      budgetModal.show();
    });
  });
  document.querySelectorAll('.deleteBtn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('del_id').value = btn.dataset.id;
      document.getElementById('del_info').textContent = btn.dataset.info;
      deleteModal.show();
    });
  });
});
</script>

<?php require '../includes/user_footer.php'; ?>