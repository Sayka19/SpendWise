<?php
$page_title = 'Income';
require_once __DIR__ . '/../includes/auth_check.php';
require_user();

$uid = $_SESSION['user_id'];

/* ---------- Income categories (system + this user's own) ---------- */
$st = $pdo->prepare(
    "SELECT id, name, status FROM categories
     WHERE type = 'income' AND (user_id IS NULL OR user_id = ?) ORDER BY name"
);
$st->execute([$uid]);
$categories = $st->fetchAll();
$valid_cat_ids = array_column(array_filter($categories, fn($c) => $c['status'] === 'active'), 'id');

/* ---------- Handle add / edit / delete ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM income WHERE id = ? AND user_id = ?");
        $del->execute([$id, $uid]);
        set_flash('success', 'Income record deleted.');
        header('Location: income.php');
        exit;
    }

    if ($action === 'save') {
        $id          = (int)($_POST['id'] ?? 0);
        $category_id = (int)($_POST['category_id'] ?? 0);
        $amount      = trim($_POST['amount'] ?? '');
        $source      = trim($_POST['source'] ?? '');
        $date        = trim($_POST['income_date'] ?? '');
        $note        = trim($_POST['note'] ?? '');

        $errors = [];
        $keep_archived = false;
        if ($id > 0 && !in_array($category_id, $valid_cat_ids)) {
            $check = $pdo->prepare("SELECT COUNT(*) FROM income WHERE id=? AND user_id=? AND category_id=?");
            $check->execute([$id,$uid,$category_id]);
            $keep_archived = (bool)$check->fetchColumn();
        }
        if (!in_array($category_id, $valid_cat_ids) && !$keep_archived) {
            $errors[] = 'Please select a valid category.';
        }
        if (!valid_money($amount)) {
            $errors[] = 'Enter a valid amount greater than 0 (up to 2 decimal places).';
        }
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            $errors[] = 'Enter a valid date.';
        } elseif ($date > date('Y-m-d')) {
            $errors[] = 'Date cannot be in the future.';
        }
        if (mb_strlen($source) > 100) { $errors[] = 'Source is too long (max 100 characters).'; }
        if (mb_strlen($note) > 255)   { $errors[] = 'Note is too long (max 255 characters).'; }

        if ($errors) {
            set_flash('danger', implode(' ', $errors));
        } elseif ($id > 0) {
            $up = $pdo->prepare(
                "UPDATE income SET category_id=?, amount=?, source=?, income_date=?, note=?
                 WHERE id=? AND user_id=?"
            );
            $up->execute([$category_id, $amount, $source, $date, $note, $id, $uid]);
            set_flash('success', 'Income record updated.');
        } else {
            $ins = $pdo->prepare(
                "INSERT INTO income (user_id, category_id, amount, source, income_date, note)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $ins->execute([$uid, $category_id, $amount, $source, $date, $note]);
            set_flash('success', 'Income added successfully.');
        }
        header('Location: income.php');
        exit;
    }
}

/* ---------- Filters ---------- */
$from   = $_GET['from'] ?? '';
$to     = $_GET['to'] ?? '';
$cat    = (int)($_GET['category'] ?? 0);
$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 10;

$where  = "WHERE i.user_id = ?";
$params = [$uid];
if ($from !== '') { $where .= " AND i.income_date >= ?"; $params[] = $from; }
if ($to !== '')   { $where .= " AND i.income_date <= ?"; $params[] = $to; }
if ($cat > 0)     { $where .= " AND i.category_id = ?";  $params[] = $cat; }

/* Totals for the filtered result */
$st = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(i.amount),0) FROM income i $where");
$st->execute($params);
[$total_rows, $total_amount] = $st->fetch(PDO::FETCH_NUM);

$total_pages = max(1, (int)ceil($total_rows / $per));
$page   = min($page, $total_pages);
$offset = ($page - 1) * $per;

/* The rows for this page */
$st = $pdo->prepare(
    "SELECT i.*, c.name AS category
     FROM income i JOIN categories c ON c.id = i.category_id
     $where
     ORDER BY i.income_date DESC, i.id DESC
     LIMIT $per OFFSET $offset"
);
$st->execute($params);
$rows = $st->fetchAll();

$filters = array_filter(['from' => $from, 'to' => $to, 'category' => $cat ?: '']);
$filtered = !empty($filters);
require __DIR__ . '/../includes/user_header.php';
?>

<!-- Header row -->
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
  <div>
    <h4 class="mb-0">Income</h4>
    <small class="text-muted">Record and manage all your income sources</small>
  </div>
  <button class="btn btn-success mt-2 mt-md-0" id="addBtn">
    <i class="bi bi-plus-lg"></i> Add Income
  </button>
</div>

<!-- Filters -->
<div class="card mb-3">
  <div class="card-body">
    <form method="GET" class="row g-2 align-items-end">
      <div class="col-6 col-md-3">
        <label class="form-label small mb-1">From</label>
        <input type="date" name="from" class="form-control" value="<?= e($from) ?>">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small mb-1">To</label>
        <input type="date" name="to" class="form-control" value="<?= e($to) ?>">
      </div>
      <div class="col-12 col-md-3">
        <label class="form-label small mb-1">Category</label>
        <select name="category" class="form-select">
          <option value="0">All categories</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= $c['id'] ?>" <?= $cat == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-3 d-flex gap-2">
        <button class="btn btn-dark flex-fill"><i class="bi bi-funnel"></i> Filter</button>
        <a href="income.php" class="btn btn-outline-secondary flex-fill">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Summary -->
<div class="card stat-card mb-3">
  <div class="card-body d-flex align-items-center">
    <div class="icon-box bg-success-subtle text-success me-3"><i class="bi bi-cash-stack"></i></div>
    <div>
      <div class="text-muted small"><?= $filtered ? 'Total (filtered)' : 'Total Income' ?> &middot; <?= (int)$total_rows ?> record(s)</div>
      <div class="fs-4 fw-semibold"><?= money($total_amount) ?></div>
    </div>
  </div>
</div>

<!-- Table -->
<div class="card">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 table-stack">
      <thead class="table-light">
        <tr>
          <th>Date</th><th>Category</th><th>Source</th>
          <th class="text-end">Amount</th><th>Note</th><th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr>
          <td colspan="6" class="text-center text-muted py-5">
            <i class="bi bi-inbox fs-1 d-block mb-2"></i>
            <?= $filtered ? 'No records match your filters.' : 'No income recorded yet. Click "Add Income" to start.' ?>
          </td>
        </tr>
      <?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td data-label="Date"><?= date('d M Y', strtotime($r['income_date'])) ?></td>
          <td data-label="Category"><span class="cat-pill cat-pill-income"><?= e($r['category']) ?></span></td>
          <td data-label="Source"><?= e($r['source'] ?: '-') ?></td>
          <td data-label="Amount" class="text-end fw-semibold text-success"><?= money($r['amount']) ?></td>
          <td data-label="Note" class="text-muted small"><?= e($r['note'] ?: '-') ?></td>
          <td class="text-end text-nowrap actions">
            <button class="btn btn-sm btn-outline-primary editBtn"
                    data-id="<?= $r['id'] ?>"
                    data-category="<?= $r['category_id'] ?>"
                    data-amount="<?= e($r['amount']) ?>"
                    data-source="<?= e($r['source']) ?>"
                    data-date="<?= e($r['income_date']) ?>"
                    data-note="<?= e($r['note']) ?>"
                    title="Edit"><i class="bi bi-pencil"></i></button>
            <button class="btn btn-sm btn-outline-danger deleteBtn"
                    data-id="<?= $r['id'] ?>"
                    data-info="<?= e($r['category'] . ' - ' . money($r['amount'])) ?>"
                    title="Delete"><i class="bi bi-trash"></i></button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($total_pages > 1): ?>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center">
    <small class="text-muted">Page <?= $page ?> of <?= $total_pages ?></small>
    <ul class="pagination pagination-sm mb-0">
      <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
        <a class="page-link" href="?<?= http_build_query($filters + ['page' => $page - 1]) ?>">Previous</a>
      </li>
      <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
        <a class="page-link" href="?<?= http_build_query($filters + ['page' => $page + 1]) ?>">Next</a>
      </li>
    </ul>
  </div>
  <?php endif; ?>
</div>

<!-- Add / Edit modal -->
<div class="modal fade" id="incomeModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="f_id" value="0">
      <div class="modal-header">
        <h5 class="modal-title" id="modalTitle">Add Income</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Category <span class="text-danger">*</span></label>
          <select name="category_id" id="f_category" class="form-select" required>
            <option value="">Select category</option>
            <?php foreach ($categories as $c): if ($c['status'] !== 'active') continue; ?>
              <option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label">Amount (৳) <span class="text-danger">*</span></label>
          <input type="number" name="amount" id="f_amount" class="form-control" step="any" min="0.01" required>
        </div>
        <div class="mb-3">
          <label class="form-label">Source</label>
          <input type="text" name="source" id="f_source" class="form-control" maxlength="100"
                 placeholder="e.g. ABC Company, Client name">
        </div>
        <div class="mb-3">
          <label class="form-label">Date <span class="text-danger">*</span></label>
          <input type="date" name="income_date" id="f_date" class="form-control" max="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="mb-3">
          <label class="form-label">Note</label>
          <input type="text" name="note" id="f_note" class="form-control" maxlength="255">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-success">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- Delete confirmation modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
  <div class="modal-dialog modal-sm modal-dialog-centered">
    <form method="POST" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" id="del_id">
      <div class="modal-body text-center py-4">
        <i class="bi bi-exclamation-triangle text-danger fs-1"></i>
        <h5 class="mt-2">Delete this record?</h5>
        <p class="text-muted mb-0" id="del_info"></p>
        <small class="text-muted">This cannot be undone.</small>
      </div>
      <div class="modal-footer justify-content-center">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-danger">Delete</button>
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

  var incomeModal = new bootstrap.Modal(document.getElementById('incomeModal'));
  var deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
  var today = '<?= date('Y-m-d') ?>';

  function openAdd() {
    document.getElementById('modalTitle').textContent = 'Add Income';
    document.getElementById('f_id').value = 0;
    selectCategory('');
    document.getElementById('f_amount').value = '';
    document.getElementById('f_source').value = '';
    document.getElementById('f_date').value = today;
    document.getElementById('f_note').value = '';
    incomeModal.show();
  }

  document.getElementById('addBtn').addEventListener('click', openAdd);

  document.querySelectorAll('.editBtn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('modalTitle').textContent = 'Edit Income';
      document.getElementById('f_id').value = btn.dataset.id;
      selectCategory(btn.dataset.category);
      document.getElementById('f_amount').value = btn.dataset.amount;
      document.getElementById('f_source').value = btn.dataset.source;
      document.getElementById('f_date').value = btn.dataset.date;
      document.getElementById('f_note').value = btn.dataset.note;
      incomeModal.show();
    });
  });

  document.querySelectorAll('.deleteBtn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('del_id').value = btn.dataset.id;
      document.getElementById('del_info').textContent = btn.dataset.info;
      deleteModal.show();
    });
  });

  // Dashboard's "Add Income" button links here with ?action=add
  if (new URLSearchParams(window.location.search).get('action') === 'add') {
    openAdd();
  }
});
</script>

<?php require '../includes/user_footer.php'; ?>