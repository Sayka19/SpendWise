<?php
require_once __DIR__ . '/../includes/auth_check.php';

// Only a POST with a valid CSRF token ends the session. A plain link or an image on another site does nothing.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && is_string($_POST['csrf_token'] ?? null)
    && hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'domain' => $p['domain'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    }
    session_destroy();
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

// Anything else: stay signed in and go back to the right home page
header('Location: ' . BASE_URL . (isset($_SESSION['user_id']) ? (($_SESSION['role'] ?? '') === 'admin' ? '/admin/dashboard.php' : '/user/dashboard.php') : '/index.php'));
exit;
