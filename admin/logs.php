<?php
require __DIR__ . '/includes/bootstrap.php';

const LOGS_PER_PAGE = 50;

$total = (int)$pdo->query('SELECT COUNT(*) FROM admin_logs')->fetchColumn();
[$page, $pages, $offset] = admin_page_window($total, LOGS_PER_PAGE);

$rows = $pdo->query(
    'SELECT l.action, l.description, l.created_at, l.ip, u.name
     FROM admin_logs l JOIN users u ON u.id = l.admin_id
     ORDER BY l.id DESC LIMIT ' . LOGS_PER_PAGE . ' OFFSET ' . $offset
)->fetchAll();

$title = 'Activity logs';
include __DIR__ . '/includes/header.php';
?>
<div class="panel">
  <h2>Recent administrative actions</h2>
  <?php if ($total > 0): ?>
    <p class="muted" role="status">Showing <?= $offset + 1 ?>&ndash;<?= $offset + count($rows) ?> of <?= $total ?> actions, newest first.</p>
  <?php endif; ?>
  <table>
    <thead><tr><th>Time</th><th>Admin</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= e($r['created_at']) ?></td>
          <td><?= e($r['name']) ?></td>
          <td><?= e($r['action']) ?></td>
          <td><?= e($r['description']) ?></td>
          <td><?= e($r['ip'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="5">No actions recorded yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
  <?php admin_pager($page, $pages); ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
