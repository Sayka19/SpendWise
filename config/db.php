<?php
// Database settings. Defaults suit a local XAMPP install; on a real server set these environment variables
// (Apache: SetEnv in the virtual host) instead of editing this file, and use a dedicated user with a strong password.
$host     = getenv('SPENDWISE_DB_HOST') ?: 'localhost';
$dbname   = getenv('SPENDWISE_DB_NAME') ?: 'spendwise';
$username = getenv('SPENDWISE_DB_USER') ?: 'root';
$password = getenv('SPENDWISE_DB_PASS') !== false ? getenv('SPENDWISE_DB_PASS') : '';

// Safety net: the XAMPP defaults (root, no password) are fine on your own computer, but must never reach a real server.
// Visitors from other machines get "unavailable" until a dedicated user is configured (or SPENDWISE_DEBUG=1 is set on purpose).
$local_visitor = PHP_SAPI === 'cli' || in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
if ($username === 'root' && $password === '' && getenv('SPENDWISE_DEBUG') !== '1' && !$local_visitor) {
    error_log('SpendWise refused to start: the database user is "root" without a password. Set SPENDWISE_DB_USER and SPENDWISE_DB_PASS.');
    http_response_code(503);
    exit("SpendWise is temporarily unavailable. Please try again in a few minutes.");
}

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            // Same clock as PHP (Asia/Dhaka), so NOW()/CURDATE() and timestamps agree on any server
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '" . (new DateTime('now', new DateTimeZone('Asia/Dhaka')))->format('P') . "'"
        ]
    );
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(503);
    exit("SpendWise is temporarily unavailable. Please try again in a few minutes.");
}