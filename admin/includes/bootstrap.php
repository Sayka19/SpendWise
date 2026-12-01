<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_admin();

function scalar($sql) {
    global $pdo;
    return $pdo->query($sql)->fetchColumn();
}

function audit($action, $description) {
    global $pdo;
    log_admin_event($pdo, $_SESSION['user_id'], $action, $description);
}

function redirect_admin($page) {
    header('Location: ' . $page);
    exit;
}

/* Runs $fn inside a transaction when the page was submitted (POST + CSRF), then redirects to $page.
 * A DomainException message is shown to the admin; any other error is logged and a generic message is shown. */
function admin_post($page, $fn) {
    global $pdo;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    csrf_verify();
    try {
        $pdo->beginTransaction();
        $fn();
        $pdo->commit();
        set_flash('success', 'Changes saved.');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($ex->getMessage());
        set_flash('danger', $ex instanceof DomainException ? $ex->getMessage() : 'Unable to save changes. Check database setup.');
    }
    redirect_admin($page);
}

function metric($label, $value) {
    echo '<div class="metric"><span>' . e($label) . '</span><strong>' . e($value) . '</strong></div>';
}

/* ---------- Pagination for long lists ---------- */

// Works out which page to show. ?page= is clamped into range, so a bad or stale value never shows an empty page.
// Returns [page, pages, offset].
function admin_page_window($total, $per_page) {
    $pages = max(1, (int)ceil($total / $per_page));
    $page  = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]]);
    $page  = min($page, $pages);
    return [$page, $pages, ($page - 1) * $per_page];
}

// Previous / Next links that keep the other filters in the URL ($query = the filters, without "page").
function admin_pager($page, $pages, array $query = []) {
    if ($pages <= 1) return;
    $link = function ($target, $label) use ($query) {
        return '<a href="?' . e(http_build_query($query + ['page' => $target])) . '">' . $label . '</a>';
    };
    echo '<nav class="pager" aria-label="Pages">';
    echo $page > 1 ? $link(1, 'First') . $link($page - 1, 'Previous') : '<span class="off">First</span><span class="off">Previous</span>';
    echo '<span class="current">Page ' . (int)$page . ' of ' . (int)$pages . '</span>';
    echo $page < $pages ? $link($page + 1, 'Next') . $link($pages, 'Last') : '<span class="off">Next</span><span class="off">Last</span>';
    echo '</nav>';
}
