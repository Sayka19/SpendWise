<?php
$page_title = 'Notifications';
require_once __DIR__ . '/../includes/auth_check.php';
require_user();
$uid = (int) $_SESSION['user_id'];
$allowed = ['all', 'unread', 'read'];
$filter = $_GET['filter'] ?? 'all';
if (!in_array($filter, $allowed, true)) $filter = 'all';

// Process changes before the shared header sends HTML.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $return = $_POST['filter'] ?? 'all';
    if (!in_array($return, $allowed, true)) $return = 'all';
    if ($action === 'mark_all') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')->execute([$uid]);
        set_flash('success', 'All notifications marked as read.');
    } elseif ($action === 'clear_all') {
        $pdo->prepare('DELETE FROM notifications WHERE user_id = ?')->execute([$uid]);
        set_flash('success', 'All notifications cleared.');
    } elseif (($action === 'read' || $action === 'delete') && $id !== false) {
        $sql = $action === 'read'
            ? 'UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ? AND is_read = 0'
            : 'DELETE FROM notifications WHERE id = ? AND user_id = ?';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$id, $uid]);
        if ($stmt->rowCount()) set_flash('success', $action === 'read' ? 'Notification marked as read.' : 'Notification deleted.');
        else set_flash('info', 'No notification changed.');
    } else {
        set_flash('danger', 'Invalid notification action.');
    }
    header('Location: notifications.php?filter=' . $return);
    exit;
}
$stmt = $pdo->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END), 0) AS unread_count FROM notifications WHERE user_id = ?');
$stmt->execute([$uid]);
$counts = $stmt->fetch();
$total = (int)$counts['total'];
$unreadCount = (int)$counts['unread_count'];
$readCount = $total - $unreadCount;
$where = $filter === 'unread' ? ' AND is_read = 0' : ($filter === 'read' ? ' AND is_read = 1' : '');
$matching = $filter === 'unread' ? $unreadCount : ($filter === 'read' ? $readCount : $total);
$pageSize = 50;
$pages = max(1, (int)ceil($matching / $pageSize));
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 1;
$page = min($page, $pages);
$offset = ($page - 1) * $pageSize;
$stmt = $pdo->prepare('SELECT id, message, is_read, created_at FROM notifications WHERE user_id = ?' . $where . ' ORDER BY created_at DESC, id DESC LIMIT 50 OFFSET ' . $offset);
$stmt->execute([$uid]);
$notifications = $stmt->fetchAll();
require __DIR__ . '/../includes/user_header.php';
?>
<style nonce="<?= csp_nonce() ?>">
.notification-list .notification-unread {background:#edf8f2;border-left:4px solid #087c58;}
.notification-list .notification-read {border-left:4px solid transparent;}
.notification-list .notification-message {overflow-wrap:anywhere;min-width:0;}
.notification-list .notification-icon {width:38px;height:38px;border-radius:10px;background:#fff;display:grid;place-items:center;flex-shrink:0;}
</style>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div><h2 class="mb-1">Notifications</h2><p class="text-muted mb-0">Stay updated on your budgets, savings goals and financial activity.</p></div>
  <?php if ($unreadCount > 0): ?>
  <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="filter" value="<?= e($filter) ?>"><button class="btn btn-outline-success" name="action" value="mark_all"><i class="bi bi-check2-all me-1"></i>Mark all as read</button></form>
  <?php endif; ?>
</div>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
  <nav class="nav nav-pills gap-2" aria-label="Notification filter">
    <?php foreach (['all'=>['All',$total],'unread'=>['Unread',$unreadCount],'read'=>['Read',$readCount]] as $key=>$tab): ?>
    <a href="notifications.php?filter=<?= e($key) ?>" class="btn <?= $filter === $key ? 'btn-success' : 'btn-outline-success' ?>" <?= $filter === $key ? 'aria-current="page"' : '' ?>><?= e($tab[0]) ?> (<?= $tab[1] ?>)</a>
    <?php endforeach; ?>
  </nav>
  <span class="text-muted"><?= $unreadCount ?> unread notification<?= $unreadCount === 1 ? '' : 's' ?></span>
</div>
<?php if (!$notifications): ?>
<div class="card text-center p-5"><i class="bi bi-bell-slash fs-1 text-muted"></i><h5 class="mt-3">No <?= $filter === 'all' ? '' : e($filter).' ' ?>notifications</h5><p class="text-muted mb-0"><?= $filter === 'all' ? 'Your budget alerts and savings updates will appear here.' : 'There are no notifications matching this filter.' ?></p></div>
<?php else: ?>
<div class="card notification-list"><div class="list-group list-group-flush rounded-3 overflow-hidden">
<?php foreach ($notifications as $item):
    $isRead = (bool)$item['is_read'];
    $msg = $item['message'];
    $icon = stripos($msg, 'Goal achieved') !== false ? 'bi-trophy text-success' : (stripos($msg, 'exceeded') !== false ? 'bi-exclamation-octagon text-danger' : (stripos($msg,'warning') !== false ? 'bi-exclamation-triangle text-warning' : 'bi-bell text-success'));
?>
<div class="list-group-item p-3 <?= $isRead ? 'notification-read' : 'notification-unread' ?>">
  <div class="d-flex flex-wrap flex-sm-nowrap align-items-start gap-3">
    <span class="notification-icon"><i class="bi <?= $icon ?> fs-5" aria-hidden="true"></i></span>
    <div class="notification-message flex-grow-1">
      <p class="mb-1 <?= $isRead ? '' : 'fw-semibold' ?>"><?= e($msg) ?></p>
      <small class="text-muted"><?= e(date('d M Y, h:i A', strtotime($item['created_at']))) ?></small>
      <span class="badge <?= $isRead ? 'bg-light text-secondary border' : 'bg-success' ?> ms-2"><?= $isRead ? 'Read' : 'Unread' ?></span>
    </div>
    <form method="post" class="d-flex gap-2 ms-auto m-0"><?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="filter" value="<?= e($filter) ?>">
      <?php if (!$isRead): ?><button class="btn btn-sm btn-outline-success" name="action" value="read" title="Mark as read" aria-label="Mark as read"><i class="bi bi-check2"></i></button><?php endif; ?>
      <button class="btn btn-sm btn-outline-danger" name="action" value="delete" title="Delete notification" aria-label="Delete notification" data-confirm="Delete this notification?"><i class="bi bi-trash"></i></button>
    </form>
  </div>
</div>
<?php endforeach; ?>
</div></div>
<?php endif; ?>
<?php if ($pages > 1): ?>
<nav class="d-flex align-items-center gap-3 mt-3" aria-label="Notification pages">
<?php if ($page > 1): ?><a class="btn btn-outline-secondary btn-sm" href="?filter=<?= e($filter) ?>&amp;page=<?= $page-1 ?>">Previous</a><?php endif; ?>
<span>Page <?= $page ?> of <?= $pages ?></span>
<?php if ($page < $pages): ?><a class="btn btn-outline-secondary btn-sm" href="?filter=<?= e($filter) ?>&amp;page=<?= $page+1 ?>">Next</a><?php endif; ?>
</nav>
<?php endif; ?>
<?php if ($total > 0): ?>
<form method="post" class="mt-3" data-confirm="Clear all notifications, including those outside the current filter?">
<?= csrf_field() ?><input type="hidden" name="filter" value="<?= e($filter) ?>"><button class="btn btn-outline-danger" name="action" value="clear_all"><i class="bi bi-trash me-1"></i>Clear all notifications</button>
</form>
<?php endif; ?>
<?php require __DIR__ . '/../includes/user_footer.php'; ?>
