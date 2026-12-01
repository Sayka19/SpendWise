<?php
// Friendly, standalone error page (no database or other includes, so it works even when those fail).
$code = (int)($code ?? ($_GET['c'] ?? 500));
if (!in_array($code, [403, 404, 500, 503], true)) $code = 500;
if (!headers_sent()) http_response_code($code);
$base = defined('BASE_URL') ? BASE_URL : '/spendwise';
$msg = [
    403 => ['Access denied', 'You do not have permission to open this page.'],
    404 => ['Page not found', 'The page you are looking for does not exist or has moved.'],
    500 => ['Something went wrong', 'An unexpected error occurred. It has been logged and we will look into it. Please try again in a moment.'],
    503 => ['Temporarily unavailable', 'SpendWise is temporarily unavailable. Please try again in a few minutes.'],
][$code];
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $code ?> | SpendWise</title><meta name="robots" content="noindex">
<link rel="icon" href="<?= $base ?>/assets/img/favicon.svg" type="image/svg+xml">
<style<?= function_exists('csp_nonce') ? ' nonce="' . csp_nonce() . '"' : '' ?>>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f0f5f2;color:#15352b;font:16px system-ui,"Segoe UI",sans-serif}
.box{max-width:460px;margin:24px;padding:36px;background:#fff;border-radius:14px;box-shadow:0 6px 24px #0a2e2318;text-align:center}
.code{font-size:56px;font-weight:700;color:#176047;line-height:1}h1{font-size:22px;margin:14px 0 8px}p{color:#4b6a5f;margin:0 0 22px}
a{display:inline-block;background:#176047;color:#fff;text-decoration:none;padding:10px 20px;border-radius:9px}</style></head>
<body><main class="box"><div class="code"><?= $code ?></div><h1><?= htmlspecialchars($msg[0]) ?></h1><p><?= htmlspecialchars($msg[1]) ?></p>
<a href="<?= htmlspecialchars($base) ?>/index.php">Back to home</a></main></body></html>
