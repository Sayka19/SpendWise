<?php
require_once __DIR__.'/../../includes/auth_check.php';
require_admin();
function scalar($sql) { global $pdo; return $pdo->query($sql)->fetchColumn(); }
ensure_admin_log_ip($pdo);
function audit($action,$description) { global $pdo; log_admin_event($pdo,$_SESSION['user_id'],$action,$description); }
function redirect_admin($page) { header('Location: '.$page); exit; }
function admin_post($page,$fn) {
 global $pdo;
 if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
 csrf_verify();
 try { $pdo->beginTransaction(); $fn(); $pdo->commit(); set_flash('success','Changes saved.'); }
 catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log($ex->getMessage()); set_flash('danger',$ex instanceof DomainException ? $ex->getMessage() : 'Unable to save changes. Check database setup.'); }
 redirect_admin($page);
}
function metric($label,$value) { echo '<div class="metric"><span>'.e($label).'</span><strong>'.e($value).'</strong></div>'; }
