<?php
$page_title = 'Expenses';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/ml.php';
require_user();

$uid = $_SESSION['user_id'];

/* ---------- Expense categories (system + this user's own) ---------- */
$st = $pdo->prepare(
    "SELECT id, name, status FROM categories
     WHERE type = 'expense' AND (user_id IS NULL OR user_id = ?) ORDER BY name"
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
        $old = $pdo->prepare("SELECT category_id, expense_date FROM expenses WHERE id = ? AND user_id = ?");
        $old->execute([$id, $uid]);
        $old = $old->fetch();
        $del = $pdo->prepare("DELETE FROM expenses WHERE id = ? AND user_id = ?");
        $del->execute([$id, $uid]);
        if ($old) check_budget_alerts($pdo, $uid, (int)$old['category_id'], $old['expense_date']);
        set_flash('success', 'Expense deleted.');
        header('Location: expenses.php');
        exit;
    }

    if ($action === 'save') {
        $id          = (int)($_POST['id'] ?? 0);
        $category_id = (int)($_POST['category_id'] ?? 0);
        $amount      = trim($_POST['amount'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $date        = trim($_POST['expense_date'] ?? '');

        $errors = [];
        $keep_archived = false;
        if ($id > 0 && !in_array($category_id, $valid_cat_ids)) {
            $check = $pdo->prepare("SELECT COUNT(*) FROM expenses WHERE id=? AND user_id=? AND category_id=?");
            $check->execute([$id,$uid,$category_id]);
            $keep_archived = (bool)$check->fetchColumn();
        }
        if (!in_array($category_id, $valid_cat_ids) && !$keep_archived) {
            $errors[] = 'Please select a valid category.';
        }
        if (!valid_money($amount)) {
            $errors[] = 'Enter a valid amount greater than 0 (up to 2 decimal places).';
        }
        if ($description === '') {
            $errors[] = 'Description is required.';
        } elseif (mb_strlen($description) > 255) {
            $errors[] = 'Description is too long (max 255 characters).';
        }
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            $errors[] = 'Enter a valid date.';
        } elseif ($date > date('Y-m-d')) {
            $errors[] = 'Date cannot be in the future.';
        }

        if ($errors) {
            set_flash('danger', implode(' ', $errors));
        } elseif ($id > 0) {
            $up = $pdo->prepare(
                "UPDATE expenses SET category_id=?, amount=?, description=?, expense_date=?
                 WHERE id=? AND user_id=?"
            );
            $old = $pdo->prepare("SELECT category_id, expense_date FROM expenses WHERE id = ? AND user_id = ?");
            $old->execute([$id, $uid]);
            $old = $old->fetch();
            // Editing revokes eligibility of the old description/category for future training.
            $pdo->beginTransaction();
            try {
                $pdo->prepare('UPDATE ml_logs SET expense_id=NULL WHERE expense_id=? AND user_id=?')->execute([$id, $uid]);
                $up->execute([$category_id, $amount, $description, $date, $id, $uid]);
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            check_budget_alerts($pdo, $uid, $category_id, $date);
            // The old category/month may have dropped below a level: re-evaluate it too
            if ($old && ((int)$old['category_id'] !== $category_id || substr($old['expense_date'], 0, 7) !== substr($date, 0, 7))) {
                check_budget_alerts($pdo, $uid, (int)$old['category_id'], $old['expense_date']);
            }
            set_flash('success', 'Expense updated.');
        } else {
            $ins = $pdo->prepare(
                "INSERT INTO expenses (user_id, category_id, amount, description, expense_date)
                 VALUES (?, ?, ?, ?, ?)"
            );
            $ins->execute([$uid, $category_id, $amount, $description, $date]);
            $expense_id = (int)$pdo->lastInsertId();
            $final_name = '';
            foreach ($categories as $c) { if ((int)$c['id'] === $category_id) { $final_name = $c['name']; break; } }
            ml_log_feedback($pdo, $uid, $final_name, $expense_id, $description);
            check_budget_alerts($pdo, $uid, $category_id, $date);
            set_flash('success', 'Expense added successfully.');
        }
        header('Location: expenses.php');
        exit;
    }
}

/* ---------- Filters ---------- */
$q      = trim($_GET['q'] ?? '');
$from   = $_GET['from'] ?? '';
$to     = $_GET['to'] ?? '';
$cat    = (int)($_GET['category'] ?? 0);
$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 10;

$where  = "WHERE e.user_id = ?";
$params = [$uid];
if ($q !== '')    { $where .= " AND e.description LIKE ?"; $params[] = '%' . $q . '%'; }
if ($from !== '') { $where .= " AND e.expense_date >= ?";  $params[] = $from; }
if ($to !== '')   { $where .= " AND e.expense_date <= ?";  $params[] = $to; }
if ($cat > 0)     { $where .= " AND e.category_id = ?";    $params[] = $cat; }

$st = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(e.amount),0) FROM expenses e $where");
$st->execute($params);
[$total_rows, $total_amount] = $st->fetch(PDO::FETCH_NUM);

$total_pages = max(1, (int)ceil($total_rows / $per));
$page   = min($page, $total_pages);
$offset = ($page - 1) * $per;

$st = $pdo->prepare(
    "SELECT e.*, c.name AS category
     FROM expenses e JOIN categories c ON c.id = e.category_id
     $where
     ORDER BY e.expense_date DESC, e.id DESC
     LIMIT $per OFFSET $offset"
);
$st->execute($params);
$rows = $st->fetchAll();

$filters  = array_filter(['q' => $q, 'from' => $from, 'to' => $to, 'category' => $cat ?: '']);
$filtered = !empty($filters);
require __DIR__ . '/../includes/user_header.php';
?>

<!-- Header row -->
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
  <div>
    <h4 class="mb-0">Expenses</h4>
    <small class="text-muted">Track your daily spending</small>
  </div>
  <button class="btn btn-danger mt-2 mt-md-0" id="addBtn">
    <i class="bi bi-plus-lg"></i> Add Expense
  </button>
</div>

<!-- Filters -->
<div class="card mb-3">
  <div class="card-body">
    <form method="GET" class="row g-2 align-items-end">
      <div class="col-12 col-md-3">
        <label class="form-label small mb-1">Search</label>
        <input type="text" name="q" class="form-control" placeholder="Search description" value="<?= e($q) ?>">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1">From</label>
        <input type="date" name="from" class="form-control" value="<?= e($from) ?>">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1">To</label>
        <input type="date" name="to" class="form-control" value="<?= e($to) ?>">
      </div>
      <div class="col-12 col-md-2">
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
        <a href="expenses.php" class="btn btn-outline-secondary flex-fill">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Summary -->
<div class="card stat-card mb-3">
  <div class="card-body d-flex align-items-center">
    <div class="icon-box bg-danger-subtle text-danger me-3"><i class="bi bi-receipt"></i></div>
    <div>
      <div class="text-muted small"><?= $filtered ? 'Total (filtered)' : 'Total Expenses' ?> &middot; <?= (int)$total_rows ?> record(s)</div>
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
          <th>Date</th><th>Description</th><th>Category</th>
          <th class="text-end">Amount</th><th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr>
          <td colspan="5" class="text-center text-muted py-5">
            <i class="bi bi-inbox fs-1 d-block mb-2"></i>
            <?= $filtered ? 'No expenses match your filters.' : 'No expenses recorded yet. Click "Add Expense" to start.' ?>
          </td>
        </tr>
      <?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td data-label="Date"><?= date('d M Y', strtotime($r['expense_date'])) ?></td>
          <td data-label="Description"><?= e($r['description']) ?></td>
          <td data-label="Category"><span class="cat-pill cat-pill-expense"><?= e($r['category']) ?></span></td>
          <td data-label="Amount" class="text-end fw-semibold text-danger"><?= money($r['amount']) ?></td>
          <td class="text-end text-nowrap actions">
            <button class="btn btn-sm btn-outline-primary editBtn"
                    data-id="<?= $r['id'] ?>"
                    data-category="<?= $r['category_id'] ?>"
                    data-amount="<?= e($r['amount']) ?>"
                    data-description="<?= e($r['description']) ?>"
                    data-date="<?= e($r['expense_date']) ?>"
                    title="Edit"><i class="bi bi-pencil"></i></button>
            <button class="btn btn-sm btn-outline-danger deleteBtn"
                    data-id="<?= $r['id'] ?>"
                    data-info="<?= e($r['description'] . ' - ' . money($r['amount'])) ?>"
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
<div class="modal fade" id="expenseModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="f_id" value="0">
      <input type="hidden" name="ml_predicted" id="ml_predicted" value="">
      <input type="hidden" name="ml_confidence" id="ml_confidence" value="">
      <input type="hidden" name="ml_version" id="ml_version" value="">
      <div class="modal-header">
        <h5 class="modal-title" id="modalTitle">Add Expense</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Description <span class="text-danger">*</span></label>
          <input type="text" name="description" id="f_description" class="form-control" maxlength="255"
                 placeholder="e.g. Uber ride to office, lunch at Star Kabab" required>
        </div>
        <div class="mb-3">
          <label class="form-label">Category <span class="text-danger">*</span></label>
          <select name="category_id" id="f_category" class="form-select" required>
            <option value="">Select category</option>
            <?php foreach ($categories as $c): if ($c['status'] !== 'active') continue; ?>
              <option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-text text-success d-none" id="suggestHint">
            <i class="bi bi-stars"></i> <span id="suggestText"></span>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label">Amount (৳) <span class="text-danger">*</span></label>
          <input type="number" name="amount" id="f_amount" class="form-control" step="any" min="0.01" required>
        </div>
        <div class="mb-3">
          <label class="form-label">Date <span class="text-danger">*</span></label>
          <input type="date" name="expense_date" id="f_date" class="form-control" max="<?= date('Y-m-d') ?>" required>
        </div>
      </div>
      <div class="px-3 pb-3" id="trainingConsentBox">
        <div class="form-check">
          <input type="checkbox" class="form-check-input" name="ml_training_consent" id="ml_training_consent" value="1">
          <label class="form-check-label" for="ml_training_consent">Allow this description and selected category to be considered for future shared model training (optional).</label>
        </div>
        <small class="text-muted">Leave unchecked for private use only. Avoid personal details. Editing or deleting this expense removes its eligibility for future training.</small>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-danger">Save</button>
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
        <h5 class="mt-2">Delete this expense?</h5>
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

  var expenseModal = new bootstrap.Modal(document.getElementById('expenseModal'));
  var deleteModal  = new bootstrap.Modal(document.getElementById('deleteModal'));
  var today = '<?= date('Y-m-d') ?>';

  var descInput = document.getElementById('f_description');
  var catSelect = document.getElementById('f_category');
  var hint      = document.getElementById('suggestHint');
  var hintText  = document.getElementById('suggestText');
  var userPickedCategory = false;

  /* Temporary keyword-based suggestion (will be replaced by the ML model) */
  var keywords = {
    'Food': ['lunch','dinner','breakfast','food','restaurant','biryani','kacchi','burger','pizza','tea','coffee','grocery','bazar','market','snack','fuchka','foodpanda','pathao food'],
    'Transport': ['uber','pathao','rickshaw','bus','cng','taxi','fuel','petrol','octane','train','metro','fare','ride'],
    'Bills': ['bill','electricity','gas','wifi','internet','recharge','bkash','nagad','rent','water','mobile','sim','dish'],
    'Shopping': ['shirt','shoes','dress','clothes','shopping','mall','gift','bag','watch','phone case'],
    'Education': ['book','tuition','course','exam','fee','semester','stationery','pen','notebook','coaching','udemy'],
    'Health': ['doctor','medicine','pharmacy','hospital','test','checkup','dental','vitamin','clinic'],
    'Entertainment': ['movie','cinema','netflix','game','concert','party','hangout','spotify','youtube','trip','tour']
  };

  function suggest(text) {
    text = text.toLowerCase();
    for (var name in keywords) {
      for (var i = 0; i < keywords[name].length; i++) {
        if (text.indexOf(keywords[name][i]) !== -1) { return name; }
      }
    }
    return null;
  }

  /* ML suggestion: ask the server model shortly after the user stops typing */
  var mlPred = document.getElementById('ml_predicted');
  var mlConf = document.getElementById('ml_confidence');
  var mlVer  = document.getElementById('ml_version');
  var csrf   = document.querySelector('#expenseModal input[name="csrf_token"]').value;
  var predictTimer = null, predictSeq = 0;

  function clearMl() { mlPred.value = ''; mlConf.value = ''; mlVer.value = ''; }

  function applySuggestion(name, message) {
    for (var i = 0; i < catSelect.options.length; i++) {
      if (catSelect.options[i].text === name) {
        catSelect.value = catSelect.options[i].value;
        hintText.textContent = message;
        hint.classList.remove('d-none');
        return true;
      }
    }
    return false;
  }

  function askModel(text, seq) {
    fetch('predict.php', {
      method: 'POST', credentials: 'same-origin', headers: {'Accept': 'application/json'},
      body: new URLSearchParams({description: text, csrf_token: csrf})
    })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (res) {
        if (!res || seq !== predictSeq || userPickedCategory || !res.category) { return; }
        var msg = 'AI suggested category: ' + res.category + ' (' + Math.round(res.confidence * 100) + '% sure). You can change it.';
        if (applySuggestion(res.category, msg)) {
          mlPred.value = res.category; mlConf.value = res.confidence; mlVer.value = res.model_version || '';
        }
      })
      .catch(function () { /* model unavailable: the keyword suggestion stays */ });
  }

  descInput.addEventListener('input', function () {
    clearMl(); predictSeq++; clearTimeout(predictTimer);
    if (userPickedCategory) { hint.classList.add('d-none'); return; }
    var text = descInput.value.trim();
    hint.classList.add('d-none');
    var found = suggest(text);                       // instant keyword suggestion (fallback)
    if (found) { applySuggestion(found, 'Suggested category: ' + found + ' (you can change it)'); }
    if (text.length >= 3) {
      var seq = predictSeq;
      predictTimer = setTimeout(function () { askModel(text, seq); }, 600);
    }
  });

  catSelect.addEventListener('change', function () {
    userPickedCategory = true;   // user's choice always wins
    hint.classList.add('d-none');
  });

  function openAdd() {
    userPickedCategory = false;
    document.getElementById('trainingConsentBox').classList.remove('d-none');
    document.getElementById('ml_training_consent').checked = false;
    clearMl(); predictSeq++; clearTimeout(predictTimer);
    hint.classList.add('d-none');
    document.getElementById('modalTitle').textContent = 'Add Expense';
    document.getElementById('f_id').value = 0;
    descInput.value = '';
    selectCategory('');
    document.getElementById('f_amount').value = '';
    document.getElementById('f_date').value = today;
    expenseModal.show();
  }

  document.getElementById('addBtn').addEventListener('click', openAdd);

  document.querySelectorAll('.editBtn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      userPickedCategory = true;
      document.getElementById('trainingConsentBox').classList.add('d-none');
      document.getElementById('ml_training_consent').checked = false;
      clearMl(); predictSeq++; clearTimeout(predictTimer);
      hint.classList.add('d-none');
      document.getElementById('modalTitle').textContent = 'Edit Expense';
      document.getElementById('f_id').value = btn.dataset.id;
      descInput.value = btn.dataset.description;
      selectCategory(btn.dataset.category);
      document.getElementById('f_amount').value = btn.dataset.amount;
      document.getElementById('f_date').value = btn.dataset.date;
      expenseModal.show();
    });
  });

  document.querySelectorAll('.deleteBtn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('del_id').value = btn.dataset.id;
      document.getElementById('del_info').textContent = btn.dataset.info;
      deleteModal.show();
    });
  });

  if (new URLSearchParams(window.location.search).get('action') === 'add') {
    openAdd();
  }
});
</script>

<?php require '../includes/user_footer.php'; ?>