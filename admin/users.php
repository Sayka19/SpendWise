<?php
require __DIR__ . '/includes/bootstrap.php';

const USERS_PER_PAGE = 25;

// Search text, status filter and page number come from the URL, so a filtered list can be reloaded or bookmarked.
$search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
$status_filter = in_array($_GET['status'] ?? '', ['active', 'inactive'], true) ? $_GET['status'] : '';
$filters = array_filter(['q' => $search, 'status' => $status_filter], fn($v) => $v !== '');

$where = "role = 'user'";
$args = [];
if ($search !== '') {
    // addcslashes makes a typed % or _ match itself instead of acting as a wildcard
    $like = '%' . addcslashes($search, '\\%_') . '%';
    $where .= ' AND (name LIKE ? OR email LIKE ?)';
    array_push($args, $like, $like);
}
if ($status_filter !== '') {
    $where .= ' AND status = ?';
    $args[] = $status_filter;
}

$st = $pdo->prepare("SELECT COUNT(*) FROM users WHERE $where");
$st->execute($args);
$total = (int)$st->fetchColumn();
[$page, $pages, $offset] = admin_page_window($total, USERS_PER_PAGE);

// After activating or deactivating an account, come back to the same filtered page
$return_url = 'users.php' . ($filters || $page > 1 ? '?' . http_build_query($filters + ($page > 1 ? ['page' => $page] : [])) : '');

admin_post($return_url, function () {
    global $pdo;
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    $status = $_POST['status'] ?? '';
    if (!$id || !in_array($status, ['active', 'inactive'], true)) {
        throw new DomainException('Invalid account or status.');
    }
    $st = $pdo->prepare("UPDATE users SET status = ? WHERE id = ? AND role = 'user' AND status <> ?");
    $st->execute([$status, $id, $status]);
    if (!$st->rowCount()) throw new DomainException('No eligible account changed.');
    audit('User status changed', 'User #' . $id . ' set to ' . $status);
});

$st = $pdo->prepare("SELECT id, name, email, status, created_at, last_login FROM users WHERE $where ORDER BY id DESC LIMIT " . USERS_PER_PAGE . " OFFSET $offset");
$st->execute($args);
$rows = $st->fetchAll();

function user_date($value) {
    return $value ? date('d M Y, h:i A', strtotime($value)) : 'Not recorded';
}

$title = 'Users';
include __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="../assets/css/admin-users.css">

<div class="panel">
  <form method="get" class="sw-user-tools">
    <div class="sw-search-wrap">
      <input type="search" name="q" value="<?= e($search) ?>" class="sw-search" placeholder="Search by name or email" aria-label="Search users" maxlength="100">
    </div>
    <select name="status" class="sw-user-status" aria-label="Filter account status" data-autosubmit>
      <option value="">All statuses</option>
      <option value="active" <?= $status_filter === 'active' ? 'selected' : '' ?>>Active</option>
      <option value="inactive" <?= $status_filter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
    </select>
    <button type="submit">Search</button>
    <?php if ($filters): ?><a href="users.php">Clear</a><?php endif; ?>
  </form>
  <p class="muted" role="status">
    <?php if ($total === 0): ?>No matching users found.
    <?php else: ?>Showing <?= $offset + 1 ?>&ndash;<?= $offset + count($rows) ?> of <?= $total ?> users<?php endif; ?>
  </p>
</div>

<div class="panel">
  <table>
    <thead>
      <tr><th>SL</th><th>Name</th><th>Email</th><th>Status</th><th>Joined</th><th>Last login</th><th>Action</th></tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $index => $r): $active = $r['status'] === 'active'; ?>
        <tr>
          <td><?= $offset + $index + 1 ?></td>
          <td><?= e($r['name']) ?></td>
          <td><?= e($r['email']) ?></td>
          <td><span class="user-state <?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
          <td><?= e(user_date($r['created_at'])) ?></td>
          <td><?= e(user_date($r['last_login'])) ?></td>
          <td>
            <form method="post" action="<?= e($return_url) ?>"
                  data-confirm="<?= $active ? 'Deactivate this account? The user will lose access until reactivated.' : 'Activate this account?' ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= e($r['id']) ?>">
              <input type="hidden" name="status" value="<?= $active ? 'inactive' : 'active' ?>">
              <button type="submit" class="<?= $active ? 'user-deactivate' : '' ?>"><?= $active ? 'Deactivate' : 'Activate' ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="7">No matching users found.</td></tr><?php endif; ?>
    </tbody>
  </table>
  <?php admin_pager($page, $pages, $filters); ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
