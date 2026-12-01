<?php
require __DIR__ . '/includes/bootstrap.php';

/* Hide (delete) or restore a default category. Nothing is removed, so old records keep their category. */
function category_change_status($pdo, $action) {
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) throw new DomainException('Invalid category.');

    $st = $pdo->prepare('SELECT name, type, status FROM categories WHERE id = ? AND user_id IS NULL FOR UPDATE');
    $st->execute([$id]);
    $old = $st->fetch();
    if (!$old) throw new DomainException('Default category not found.');

    $status = $action === 'delete' ? 'inactive' : 'active';
    if ($old['status'] === $status) return;

    $st = $pdo->prepare('UPDATE categories SET status = ? WHERE id = ? AND user_id IS NULL');
    $st->execute([$status, $id]);
    audit($action === 'delete' ? 'Category deactivated' : 'Category restored', 'Category #' . $id . ' ' . $old['type'] . ': ' . $old['name']);
}

/* Create a default category, or rename one that nobody has used yet. */
function category_save($pdo) {
    $name = trim($_POST['name'] ?? '');
    $type = $_POST['type'] ?? '';
    if ($name === '' || mb_strlen($name) > 60 || !in_array($type, ['income', 'expense'], true)) {
        throw new DomainException('Enter a category name (1–60 characters) and valid type.');
    }
    $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;

    $st = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE user_id IS NULL AND name = ? AND type = ? AND id <> ?');
    $st->execute([$name, $type, $id]);
    if ($st->fetchColumn()) throw new DomainException('This category already exists.');

    if (!$id) {
        $st = $pdo->prepare('INSERT INTO categories (name, type, user_id) VALUES (?, ?, NULL)');
        $st->execute([$name, $type]);
        audit('Category created', $type . ': ' . $name);
        return;
    }

    $st = $pdo->prepare('SELECT name, type FROM categories WHERE id = ? AND user_id IS NULL FOR UPDATE');
    $st->execute([$id]);
    $old = $st->fetch();
    if (!$old || $old['type'] !== $type) throw new DomainException('Invalid category.');

    $st = $pdo->prepare(
        'SELECT (SELECT COUNT(*) FROM expenses WHERE category_id = ?)
              + (SELECT COUNT(*) FROM income WHERE category_id = ?)
              + (SELECT COUNT(*) FROM budgets WHERE category_id = ?)
              + (SELECT COUNT(*) FROM ml_logs WHERE predicted_category = ? OR final_category = ?)'
    );
    $st->execute([$id, $id, $id, $old['name'], $old['name']]);
    if ($st->fetchColumn()) throw new DomainException('Categories already used in transactions, budgets or ML logs cannot be renamed.');

    $st = $pdo->prepare('UPDATE categories SET name = ? WHERE id = ? AND user_id IS NULL');
    $st->execute([$name, $id]);
    audit('Category renamed', 'Category #' . $id . ' to ' . $name);
}

admin_post('categories.php', function () {
    global $pdo;
    $action = $_POST['action'] ?? '';
    if (in_array($action, ['delete', 'restore'], true)) {
        category_change_status($pdo, $action);
    } else {
        category_save($pdo);
    }
});

$rows = $pdo->query(
    'SELECT c.id, c.name, c.type, c.status,
            ((SELECT COUNT(*) FROM expenses WHERE category_id = c.id)
           + (SELECT COUNT(*) FROM income WHERE category_id = c.id)
           + (SELECT COUNT(*) FROM budgets WHERE category_id = c.id)
           + (SELECT COUNT(*) FROM ml_logs WHERE predicted_category = c.name OR final_category = c.name)) AS usage_count
     FROM categories c WHERE c.user_id IS NULL ORDER BY c.type, c.name'
)->fetchAll();

$title = 'Categories';
include __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="../assets/css/admin-categories.css">

<div class="panel">
  <h2>Add default category</h2>
  <form method="post" class="inline">
    <?= csrf_field() ?>
    <input name="name" maxlength="60" required placeholder="Category name">
    <select name="type">
      <option value="expense">Expense</option>
      <option value="income">Income</option>
    </select>
    <button>Add category</button>
  </form>
  <p class="muted">Delete hides a category from new entries without removing historical records. Restore makes it available again. Only unused categories can be renamed.</p>
</div>

<div class="panel panel-open">
  <div class="sw-search-block">
    <div class="sw-search-wrap">
      <input type="search" id="category-search" class="sw-search" placeholder="Search Category" aria-label="Search Category" autocomplete="off"
             role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="category-suggestions">
      <div id="category-suggestions" class="sw-suggestions" role="listbox" hidden></div>
    </div>
    <p id="category-search-count" class="muted" role="status" aria-live="polite"></p>
  </div>
  <table>
    <thead>
      <tr><th>SL</th><th>Name</th><th>Type</th><th>Status</th><th>Rename</th><th>Actions</th></tr>
    </thead>
    <tbody id="category-search-rows">
      <?php foreach ($rows as $index => $r): ?>
        <tr data-category="<?= e($r['name']) ?>">
          <td><?= $index + 1 ?></td>
          <td><?= e($r['name']) ?></td>
          <td><?= e($r['type']) ?></td>
          <td><?= e(ucfirst($r['status'])) ?></td>
          <td>
            <form class="inline" method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= e($r['id']) ?>">
              <input type="hidden" name="type" value="<?= e($r['type']) ?>">
              <input name="name" maxlength="60" required value="<?= e($r['name']) ?>">
              <button>Rename</button>
            </form>
          </td>
          <td>
            <?php if ($r['status'] === 'active'): ?>
              <form method="post" data-confirm="Hide this category from new entries? Existing records will be kept.">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                <button type="submit" class="btn-danger">Delete</button>
              </form>
            <?php else: ?>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="restore">
                <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                <button type="submit">Restore</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <tr id="category-no-results" hidden><td colspan="6">No matching categories found.</td></tr>
    </tbody>
  </table>
</div>
<script src="../assets/js/admin-categories.js"></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
