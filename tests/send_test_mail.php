<?php
/* Checks the e-mail setup from the command line:
 *
 *   C:\xampp\php\php.exe tests\send_test_mail.php            -> checks the connection to Gmail and the login
 *   C:\xampp\php\php.exe tests\send_test_mail.php you@example.com   -> also sends a real test message to that address
 *
 * It prints the exact reason if something is wrong. The password is never printed.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/mail.php';

echo "Mail settings\n";
$c = mail_config();
echo '  username  : ' . ($c['username'] !== '' ? $c['username'] : '(not set)') . "\n";
echo '  password  : ' . ($c['password'] !== '' ? 'set (' . strlen($c['password']) . ' characters' . (strlen($c['password']) === 16 ? '' : ' - an App Password has 16') . ')' : '(not set)') . "\n";
if (!mail_configured()) { echo "\nNot configured. Copy config/mail.example.php to config/mail.local.php and fill it in.\n"; exit(1); }
if (!extension_loaded('openssl')) { echo "\nThe PHP openssl extension is not enabled (php.ini: extension=openssl).\n"; exit(1); }

echo "\nConnecting to smtp.gmail.com:587 and logging in...\n";
$smtp = new PHPMailer\PHPMailer\SMTP();
$smtp->Timeout = 10;
try {
    if (!$smtp->connect('smtp.gmail.com', 587)) throw new Exception('could not connect (no internet, or port 587 blocked by a firewall/network)');
    if (!$smtp->hello(gethostname() ?: 'localhost')) throw new Exception('server did not answer EHLO');
    if (!$smtp->startTLS()) throw new Exception('encryption (STARTTLS) failed - check openssl.cafile in php.ini');
    if (!$smtp->hello(gethostname() ?: 'localhost')) throw new Exception('EHLO after TLS failed');
    if (!$smtp->authenticate($c['username'], $c['password'])) throw new Exception('Google refused the login - wrong Gmail address, or not an App Password');
    echo "  OK: connected, encrypted and logged in.\n";
    $smtp->quit();
} catch (Throwable $e) {
    echo '  FAILED: ' . str_replace($c['password'], '***', $e->getMessage()) . "\n";
    exit(1);
}

$to = $argv[1] ?? '';
if ($to !== '') {
    echo "\nSending a test message to $to ...\n";
    $ok = send_mail($to, 'SpendWise test e-mail', "If you can read this, SpendWise can send e-mail.\r\n", $err);
    echo $ok ? "  Sent. Check the inbox (and the spam folder).\n" : "  FAILED: $err\n";
    exit($ok ? 0 : 1);
}
echo "\nTip: add an address to also send a real message.\n";
