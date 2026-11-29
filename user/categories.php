<?php
$page_title = 'My Categories';
require_once __DIR__ . '/../includes/auth_check.php';
require_user();
$uid = (int)$_SESSION['user_id'];
const MAX_CUSTOM_CATEGORIES = 50;

/* Does a visible category (admin default or the user's own) already use this name? */
function category_name_taken($pdo, $uid, $type, $name, $exclude_id = 0) {
    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM categories
         WHERE type = ? AND name = ? AND id <> ? AND (user_id IS NULL OR user_id = ?) AND status = 'active'"
    );
    $st->execute([$type, $name, $exclude_id, $uid]);
    return $st->fetchColumn() > 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $name   = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
    $type   = is_string($_POST['type'] ?? null) ? $_POST['type'] : '';
    $id     = (int)($_POST['id'] ?? 0);
    $error  = '';

    try {
        if ($action === 'add') {
            if ($name === '' || mb_strlen($name) > 60) $error = 'Enter a category name of 1–60 characters.';
            elseif (!in_array($type, ['expense', 'income'], true)) $error = 'Choose a valid category type.';
            else {
                $cnt = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE user_id = ?");
                $cnt->execute([$uid]);
                if ($cnt->fetchColumn() >= MAX_CUSTOM_CATEGORIES) $error = 'You have reached the limit of ' . MAX_CUSTOM_CATEGORIES . ' custom categories.';
                elseif (category_name_taken($pdo, $uid, $type, $name)) $error = 'A ' . $type . ' category with this name already exists.';
                else {
                    $pdo->prepare("INSERT INTO categories (name, type, user_id) VALUES (?, ?, ?)")->execute([$name, $type, $uid]);
                    set_flash('success', 'Category added.');
                }
            }
        } else {
            // Every other action targets one of the user's OWN categories
            $st = $pdo->prepare("SELECT id, name, type, status FROM categories WHERE id = ? AND user_id = ?");
            $st->execute([$id, $uid]);
            $cat = $st->fetch();
            if (!$cat) {
                $error = 'Category not found.';
            } elseif ($action === 'rename') {
                if ($name === '' || mb_strlen($name) > 60) $error = 'Enter a category name of 1–60 characters.';
                elseif (category_name_taken($pdo, $uid, $cat['type'], $name, $id)) $error = 'A ' . $cat['type'] . ' category with this name already exists.';
                else {
                    $pdo->prepare("UPDATE categories SET name = ? WHERE id = ? AND user_id = ?")->execute([$name, $id, $uid]);
                    set_flash('success', 'Category renamed.');
                }
            } elseif ($action === 'deactivate') {
                $pdo->prepare("UPDATE categories SET status = 'inactive' WHERE id = ? AND user_id = ?")->execute([$id, $uid]);
                set_flash('success', 'Category deactivated. Existing records keep it, but it is hidden from new entries.');
            } elseif ($action === 'restore') {
                if (category_name_taken($pdo, $uid, $cat['type'], $cat['name'], $id)) $error = 'Another active ' . $cat['type'] . ' category already uses this name.';
                else {
                    $pdo->prepare("UPDATE categories SET status = 'active' WHERE id = ? AND user_id = ?")->execute([$id, $uid]);
                    set_flash('success', 'Category restored.');
                }
            } elseif ($action === 'delete') {
                $use = $pdo->prepare(
                    "SELECT (SELECT COUNT(*) FROM expenses WHERE category_id = :c1 AND user_id = :u1)
                          + (SELECT COUNT(*) FROM income   WHERE category_id = :c2 AND user_id = :u2)
                          + (SELECT COUNT(*) FROM budgets  WHERE category_id = :c3 AND user_id = :u3)"
                );
                $use->execute([':c1' => $id, ':u1' => $uid, ':c2' => $id, ':u2' => $uid, ':c3' => $id, ':u3' => $uid]);
                if ($use->fetchColumn() > 0) $error = 'This category is used by existing records. Deactivate it instead.';
                else {
                    $pdo->prepare("DELETE FROM categories WHERE id = ? AND user_id = ?")->execute([$id, $uid]);
                    set_flash('success', 'Category deleted.');
                }
            } else {
                $error = 'Invalid action.';
            }
        }
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $error = 'Unable to save the category. Please try again.';
    }
    if ($error !== '') set_flash('danger', $error);
    header('Location: categories.php');
    exit;
}

$st = $pdo->prepare(
    "SELECT c.id, c.name, c.type, c.status,
            (SELECT COUNT(*) FROM expenses WHERE category_id = c.id AND user_id = c.user_id)
          + (SELECT COUNT(*) FROM income   WHERE category_id = c.id AND user_id = c.user_id)
          + (SELECT COUNT(*) FROM budgets  WHERE category_id = c.id AND user_id = c.user_id) AS usage_count
     FROM categories c WHERE c.user_id = ? ORDER BY c.type, c.name"
);
$st->execute([$uid]);
$mine = $st->fetchAll();

$st = $pdo->query("SELECT name, type FROM categories WHERE user_id IS NULL AND status = 'active' ORDER BY type, name");
$defaults = ['expense' => [], 'income' => []];
foreach ($st->fetchAll() as $d) $defaults[$d['type']][] = $d['name'];

require __DIR__ . '/../includes/user_header.php';
?>
<div class="mb-4"><h4>My Categories</h4><p class="text-muted mb-0">Create your own income and expense categories. Default categories are managed by the administrator.</p></div>

<div class="card mb-4"><div class="card-body p-4">
  <h5 class="mb-3">Add a category</h5>
  <form method="post" class="row g-2 align-items-end">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="col-md-6"><label class="form-label" for="cat_name">Name</label>
      <input type="text" id="cat_name" name="name" class="form-control" maxlength="60" required></div>
    <div class="col-md-3"><label class="form-label" for="cat_type">Type</label>
      <select id="cat_type" name="type" class="form-select"><option value="expense">Expense</option><option value="income">Income</option></select></div>
    <div class="col-md-3"><button class="btn btn-success w-100"><i class="bi bi-plus-lg"></i> Add category</button></div>
  </form>
</div></div>

<div class="card mb-4"><div class="card-body p-4">
  <h5 class="mb-3">Your categories</h5>
  <?php if (!$mine): ?>
    <p class="text-muted mb-0">You have not created any categories yet.</p>
  <?php else: ?>
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Name</th><th>Type</th><th>Used by</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($mine as $c): ?>
      <tr>
        <td>
          <form method="post" class="d-flex gap-2">
            <?= csrf_field() ?><input type="hidden" name="action" value="rename"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <input type="text" name="name" value="<?= e($c['name']) ?>" maxlength="60" required class="form-control form-control-sm" aria-label="Category name">
            <button class="btn btn-sm btn-outline-success">Rename</button>
          </form>
        </td>
        <td><?= e(ucfirst($c['type'])) ?></td>
        <td><?= (int)$c['usage_count'] ?> record<?= (int)$c['usage_count'] === 1 ? '' : 's' ?></td>
        <td><span class="badge <?= $c['status'] === 'active' ? 'bg-success' : 'bg-secondary' ?>"><?= e(ucfirst($c['status'])) ?></span></td>
        <td class="text-end">
          <form method="post" class="d-inline">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <?php if ($c['status'] === 'active'): ?>
              <button name="action" value="deactivate" class="btn btn-sm btn-outline-secondary">Deactivate</button>
            <?php else: ?>
              <button name="action" value="restore" class="btn btn-sm btn-outline-success">Restore</button>
            <?php endif; ?>
            <?php if ((int)$c['usage_count'] === 0): ?>
              <button name="action" value="delete" class="btn btn-sm btn-outline-danger" data-confirm="Delete this category?">Delete</button>
            <?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div></div>

<div class="card"><div class="card-body p-4">
  <h5 class="mb-3">Default categories</h5>
  <div class="row">
    <?php foreach ($defaults as $type => $names): ?>
      <div class="col-md-6"><h6 class="text-muted text-uppercase small"><?= e(ucfirst($type)) ?></h6>
        <p><?php foreach ($names as $n): ?><span class="badge bg-light text-dark border me-1 mb-1"><?= e($n) ?></span><?php endforeach; ?></p></div>
    <?php endforeach; ?>
  </div>
</div></div>
<?php require __DIR__ . '/../includes/user_footer.php'; ?>
