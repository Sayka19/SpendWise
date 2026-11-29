<?php
$page_title = 'Savings Goals';
require_once __DIR__ . '/../includes/auth_check.php';
require_user();

$uid = $_SESSION['user_id'];

/* ---------- Helpers ---------- */
// Recalculate whether a goal is ongoing or completed. Returns the new status.
function sync_goal_status($pdo, $gid, $uid) {
    $st = $pdo->prepare(
        "SELECT g.target_amount, g.title,
                COALESCE((SELECT SUM(amount) FROM goal_contributions WHERE goal_id = g.id), 0) AS saved
         FROM savings_goals g WHERE g.id = ? AND g.user_id = ?"
    );
    $st->execute([$gid, $uid]);
    $g = $st->fetch();
    if (!$g) return null;
    $status = ($g['saved'] >= $g['target_amount']) ? 'completed' : 'ongoing';
    $pdo->prepare("UPDATE savings_goals SET status = ? WHERE id = ? AND user_id = ?")
        ->execute([$status, $gid, $uid]);
    return $status;
}

function valid_date($date) {
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

/* ---------- Handle actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    /* Delete goal (its contributions are deleted automatically) */
    if ($action === 'delete') {
        $pdo->prepare("DELETE FROM savings_goals WHERE id = ? AND user_id = ?")
            ->execute([(int)($_POST['id'] ?? 0), $uid]);
        set_flash('success', 'Savings goal deleted.');
    }

    /* Create / edit goal */
    if ($action === 'save') {
        $id       = (int)($_POST['id'] ?? 0);
        $title    = trim($_POST['title'] ?? '');
        $target   = trim($_POST['target_amount'] ?? '');
        $deadline = trim($_POST['deadline'] ?? '');

        $errors = [];
        if ($title === '' || mb_strlen($title) > 100) $errors[] = 'Goal title is required (max 100 characters).';
        if (!valid_money($target)) $errors[] = 'Enter a valid target amount greater than 0 (up to 2 decimal places).';
        if (!valid_date($deadline)) {
            $errors[] = 'Enter a valid deadline.';
        } elseif ($id === 0 && $deadline < date('Y-m-d')) {
            $errors[] = 'Deadline cannot be in the past.';
        }

        if ($errors) {
            set_flash('danger', implode(' ', $errors));
        } elseif ($id > 0) {
            $pdo->prepare("UPDATE savings_goals SET title=?, target_amount=?, deadline=? WHERE id=? AND user_id=?")
                ->execute([$title, $target, $deadline, $id, $uid]);
            sync_goal_status($pdo, $id, $uid);
            set_flash('success', 'Goal updated.');
        } else {
            $pdo->prepare("INSERT INTO savings_goals (user_id, title, target_amount, deadline) VALUES (?, ?, ?, ?)")
                ->execute([$uid, $title, $target, $deadline]);
            set_flash('success', 'Savings goal created.');
        }
    }

    /* Add money to a goal */
    if ($action === 'contribute') {
        $gid    = (int)($_POST['goal_id'] ?? 0);
        $amount = trim($_POST['amount'] ?? '');
        $date   = trim($_POST['contribution_date'] ?? '');

        $pdo->beginTransaction();
        $st = $pdo->prepare(
            "SELECT g.*, COALESCE((SELECT SUM(amount) FROM goal_contributions WHERE goal_id = g.id), 0) AS saved
             FROM savings_goals g WHERE g.id = ? AND g.user_id = ? AND g.status = 'ongoing' FOR UPDATE"
        );
        $st->execute([$gid, $uid]);
        $g = $st->fetch();

        $errors = [];
        if (!$g) {
            $errors[] = 'Goal not found or already completed.';
        } else {
            $remaining = $g['target_amount'] - $g['saved'];
            if (!valid_money($amount)) {
                $errors[] = 'Enter a valid amount greater than 0 (up to 2 decimal places).';
            } elseif ($amount > $remaining) {
                $errors[] = 'Amount is more than the remaining ' . money($remaining) . '.';
            }
            if (!valid_date($date)) {
                $errors[] = 'Enter a valid date.';
            } elseif ($date > date('Y-m-d')) {
                $errors[] = 'Date cannot be in the future.';
            }
        }

        if ($errors) {
            $pdo->rollBack();
            set_flash('danger', implode(' ', $errors));
        } else {
            $pdo->prepare("INSERT INTO goal_contributions (goal_id, amount, contribution_date) VALUES (?, ?, ?)")
                ->execute([$gid, $amount, $date]);
            if (sync_goal_status($pdo, $gid, $uid) === 'completed') {
                $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)")
                    ->execute([$uid, 'Goal achieved: "' . $g['title'] . '" reached its target of ' . money($g['target_amount']) . '. Congratulations!']);
                set_flash('success', 'Congratulations! You reached your goal "' . $g['title'] . '".');
            } else {
                // Savings progress notifications when a 50% or 75% milestone is crossed
                $before = $g['target_amount'] > 0 ? $g['saved'] / $g['target_amount'] * 100 : 0;
                $after  = $g['target_amount'] > 0 ? ($g['saved'] + $amount) / $g['target_amount'] * 100 : 0;
                $hit = null;
                foreach ([50, 75] as $mark) { if ($before < $mark && $after >= $mark) $hit = $mark; }
                if ($hit) {
                    $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)")
                        ->execute([$uid, 'Savings progress: "' . $g['title'] . '" is ' . $hit . '% complete (' . money($g['saved'] + $amount) . ' of ' . money($g['target_amount']) . ').']);
                }
                set_flash('success', 'Contribution added.');
            }
            $pdo->commit();
        }
    }

    header('Location: goals.php' . (!empty($_POST['view']) ? '?view=' . urlencode($_POST['view']) : ''));
    exit;
}

/* ---------- Load goals ---------- */
$view = $_GET['view'] ?? 'all';
if (!in_array($view, ['all', 'ongoing', 'completed'])) $view = 'all';

$sql = "SELECT g.*,
          COALESCE((SELECT SUM(amount) FROM goal_contributions WHERE goal_id = g.id), 0) AS saved
        FROM savings_goals g WHERE g.user_id = ?";
$params = [$uid];
if ($view !== 'all') { $sql .= " AND g.status = ?"; $params[] = $view; }
$sql .= " ORDER BY g.status ASC, g.deadline ASC";
$st = $pdo->prepare($sql);
$st->execute($params);
$goals = $st->fetchAll();

/* Contribution history for all shown goals (one query) */
$history = [];
if ($goals) {
    $ids = array_column($goals, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT * FROM goal_contributions WHERE goal_id IN ($in) ORDER BY contribution_date DESC, id DESC");
    $st->execute($ids);
    foreach ($st->fetchAll() as $c) { $history[$c['goal_id']][] = $c; }
}

/* Summary numbers (all goals) */
$st = $pdo->prepare(
    "SELECT COUNT(*) AS total,
            SUM(status = 'completed') AS done,
            COALESCE(SUM((SELECT SUM(amount) FROM goal_contributions WHERE goal_id = g.id)), 0) AS saved
     FROM savings_goals g WHERE user_id = ?"
);
$st->execute([$uid]);
$sum = $st->fetch();

$today = new DateTime('today');
require __DIR__ . '/../includes/user_header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
  <div>
    <h4 class="mb-0">Savings Goals</h4>
    <small class="text-muted">Plan for what matters and track your progress</small>
  </div>
  <button class="btn btn-success mt-2 mt-md-0" id="addBtn"><i class="bi bi-plus-lg"></i> New Goal</button>
</div>

<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card stat-card"><div class="card-body">
    <div class="text-muted small">Total Saved</div>
    <div class="fs-4 fw-semibold"><?= money($sum['saved']) ?></div>
  </div></div></div>
  <div class="col-md-4"><div class="card stat-card"><div class="card-body">
    <div class="text-muted small">Ongoing Goals</div>
    <div class="fs-4 fw-semibold"><?= (int)$sum['total'] - (int)$sum['done'] ?></div>
  </div></div></div>
  <div class="col-md-4"><div class="card stat-card"><div class="card-body">
    <div class="text-muted small">Completed Goals</div>
    <div class="fs-4 fw-semibold"><?= (int)$sum['done'] ?></div>
  </div></div></div>
</div>

<ul class="nav nav-pills mb-3">
  <?php foreach (['all' => 'All', 'ongoing' => 'Ongoing', 'completed' => 'Completed'] as $k => $label): ?>
    <li class="nav-item">
      <a class="nav-link <?= $view === $k ? 'active bg-success' : 'text-success' ?>" href="?view=<?= $k ?>"><?= $label ?></a>
    </li>
  <?php endforeach; ?>
</ul>

<?php if (!$goals): ?>
  <div class="card"><div class="card-body text-center py-5 text-muted">
    <i class="bi bi-bullseye fs-1 d-block mb-2"></i>
    <?= $view === 'all' ? 'No savings goals yet. Click "New Goal" to create your first one.' : 'No ' . e($view) . ' goals.' ?>
  </div></div>
<?php endif; ?>

<div class="row g-3">
<?php foreach ($goals as $g):
    $pct       = $g['target_amount'] > 0 ? min(100, $g['saved'] / $g['target_amount'] * 100) : 0;
    $remaining = max(0, $g['target_amount'] - $g['saved']);
    $done      = $g['status'] === 'completed';
    $dl        = new DateTime($g['deadline']);
    $days      = (int)$today->diff($dl)->format('%r%a');
    $overdue   = !$done && $days < 0;
    $color     = $done ? 'success' : ($overdue ? 'danger' : 'primary');
    $months    = max(1, (int)ceil($days / 30));
?>
  <div class="col-md-6 col-xl-4">
    <div class="card h-100"><div class="card-body d-flex flex-column">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <div>
          <h6 class="mb-1"><?= e($g['title']) ?></h6>
          <?php if ($done): ?>
            <span class="badge text-bg-success"><i class="bi bi-check-circle"></i> Completed</span>
          <?php elseif ($overdue): ?>
            <span class="badge text-bg-danger">Overdue by <?= abs($days) ?> day(s)</span>
          <?php else: ?>
            <span class="badge text-bg-light border"><?= $days === 0 ? 'Due today' : $days . ' day(s) left' ?></span>
          <?php endif; ?>
        </div>
        <div class="text-nowrap">
          <button class="btn btn-sm btn-outline-primary editBtn"
                  data-id="<?= $g['id'] ?>" data-title="<?= e($g['title']) ?>"
                  data-target="<?= e($g['target_amount']) ?>" data-deadline="<?= e($g['deadline']) ?>" title="Edit">
            <i class="bi bi-pencil"></i></button>
          <button class="btn btn-sm btn-outline-danger deleteBtn"
                  data-id="<?= $g['id'] ?>" data-info="<?= e($g['title']) ?>" title="Delete">
            <i class="bi bi-trash"></i></button>
        </div>
      </div>

      <div class="progress mb-2" style="height:10px">
        <div class="progress-bar bg-<?= $color ?>" style="width: <?= round($pct) ?>%"></div>
      </div>
      <div class="d-flex justify-content-between small">
        <span><?= money($g['saved']) ?> of <?= money($g['target_amount']) ?></span>
        <span class="fw-semibold text-<?= $color ?>"><?= floor($pct) ?>%</span>
      </div>
      <div class="small text-muted mt-1">Deadline: <?= date('d M Y', strtotime($g['deadline'])) ?></div>

      <?php if (!$done): ?>
        <div class="small mt-1"><?= money($remaining) ?> to go
          <?php if (!$overdue): ?>&middot; save about <strong><?= money($remaining / $months) ?></strong>/month<?php endif; ?>
        </div>
      <?php endif; ?>

      <div class="mt-auto pt-3 d-flex gap-2">
        <?php if (!$done): ?>
          <button class="btn btn-sm btn-success flex-fill contributeBtn"
                  data-id="<?= $g['id'] ?>" data-title="<?= e($g['title']) ?>"
                  data-remaining="<?= e($remaining) ?>">
            <i class="bi bi-plus-circle"></i> Add Money</button>
        <?php endif; ?>
        <?php if (!empty($history[$g['id']])): ?>
          <button class="btn btn-sm btn-outline-secondary flex-fill" data-bs-toggle="collapse"
                  data-bs-target="#hist<?= $g['id'] ?>"><i class="bi bi-clock-history"></i> History</button>
        <?php endif; ?>
      </div>

      <?php if (!empty($history[$g['id']])): ?>
      <div class="collapse mt-2" id="hist<?= $g['id'] ?>">
        <ul class="list-group list-group-flush small">
          <?php foreach ($history[$g['id']] as $c): ?>
            <li class="list-group-item d-flex justify-content-between px-0">
              <span><?= date('d M Y', strtotime($c['contribution_date'])) ?></span>
              <span class="text-success fw-semibold">+ <?= money($c['amount']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endif; ?>
    </div></div>
  </div>
<?php endforeach; ?>
</div>

<!-- Create / edit goal -->
<div class="modal fade" id="goalModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="view" value="<?= e($view) ?>">
      <input type="hidden" name="id" id="f_id" value="0">
      <div class="modal-header">
        <h5 class="modal-title" id="goalTitle">New Savings Goal</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Goal Title <span class="text-danger">*</span></label>
          <input type="text" name="title" id="f_title" class="form-control" maxlength="100"
                 placeholder="e.g. New laptop, Emergency fund, Cox's Bazar trip" required>
        </div>
        <div class="mb-3">
          <label class="form-label">Target Amount (৳) <span class="text-danger">*</span></label>
          <input type="number" name="target_amount" id="f_target" class="form-control" step="any" min="0.01" required>
        </div>
        <div class="mb-3">
          <label class="form-label">Deadline <span class="text-danger">*</span></label>
          <input type="date" name="deadline" id="f_deadline" class="form-control" min="<?= date('Y-m-d') ?>" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-success">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- Add money -->
<div class="modal fade" id="contributeModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="contribute">
      <input type="hidden" name="view" value="<?= e($view) ?>">
      <input type="hidden" name="goal_id" id="c_goal">
      <div class="modal-header">
        <h5 class="modal-title">Add Money &middot; <span id="c_title"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Amount (৳) <span class="text-danger">*</span></label>
          <input type="number" name="amount" id="c_amount" class="form-control" step="any" min="0.01" required>
          <div class="form-text" id="c_hint"></div>
        </div>
        <div class="mb-3">
          <label class="form-label">Date <span class="text-danger">*</span></label>
          <input type="date" name="contribution_date" id="c_date" class="form-control" max="<?= date('Y-m-d') ?>" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-success">Add</button>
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
      <input type="hidden" name="view" value="<?= e($view) ?>">
      <input type="hidden" name="id" id="del_id">
      <div class="modal-body text-center py-4">
        <i class="bi bi-exclamation-triangle text-danger fs-1"></i>
        <h5 class="mt-2">Delete this goal?</h5>
        <p class="text-muted mb-0" id="del_info"></p>
        <small class="text-muted">Its contribution history will also be deleted.</small>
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
  var goalModal = new bootstrap.Modal(document.getElementById('goalModal'));
  var contributeModal = new bootstrap.Modal(document.getElementById('contributeModal'));
  var deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
  var today = '<?= date('Y-m-d') ?>';

  document.getElementById('addBtn').addEventListener('click', function () {
    document.getElementById('goalTitle').textContent = 'New Savings Goal';
    document.getElementById('f_id').value = 0;
    document.getElementById('f_title').value = '';
    document.getElementById('f_target').value = '';
    document.getElementById('f_deadline').value = '';
    document.getElementById('f_deadline').min = today;
    goalModal.show();
  });

  document.querySelectorAll('.editBtn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('goalTitle').textContent = 'Edit Goal';
      document.getElementById('f_id').value = btn.dataset.id;
      document.getElementById('f_title').value = btn.dataset.title;
      document.getElementById('f_target').value = btn.dataset.target;
      document.getElementById('f_deadline').removeAttribute('min');
      document.getElementById('f_deadline').value = btn.dataset.deadline;
      goalModal.show();
    });
  });

  document.querySelectorAll('.contributeBtn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var remaining = parseFloat(btn.dataset.remaining);
      document.getElementById('c_goal').value = btn.dataset.id;
      document.getElementById('c_title').textContent = btn.dataset.title;
      document.getElementById('c_amount').value = '';
      document.getElementById('c_amount').max = remaining;
      document.getElementById('c_hint').textContent = 'Remaining to reach the goal: ৳ ' + remaining.toLocaleString('en-US', {minimumFractionDigits: 2});
      document.getElementById('c_date').value = today;
      contributeModal.show();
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