<?php
/* Creates an administrator account from the command line, so no default admin login ever ships with the app.
 *
 *   php database/create_admin.php
 *   php database/create_admin.php "Full Name" admin@yourdomain.com
 *
 * (XAMPP: C:\xampp\php\php.exe database\create_admin.php)
 * The password is typed when asked (it is visible on screen in a plain terminal) and must be 12-72 characters
 * with upper-case, lower-case, a number and a special character. It is stored only as a hash.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../config/db.php';

function ask($prompt) { echo $prompt; return trim((string)fgets(STDIN)); }

$name  = $argv[1] ?? ask('Full name: ');
$email = $argv[2] ?? ask('Email: ');
$pass  = ask('Password (min 12 chars, upper+lower+number+symbol): ');

$problems = [];
if ($name === '' || mb_strlen($name) > 100) $problems[] = 'Name must be 1-100 characters.';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) $problems[] = 'Enter a valid email (max 150 characters).';
if (strlen($pass) < 12 || strlen($pass) > 72) $problems[] = 'Password must be 12-72 characters.';
if (!preg_match('/[A-Z]/', $pass) || !preg_match('/[a-z]/', $pass) || !preg_match('/[0-9]/', $pass) || !preg_match('/[^A-Za-z0-9]/', $pass)) {
    $problems[] = 'Password needs an upper-case letter, a lower-case letter, a number and a special character.';
}
if ($problems) { fwrite(STDERR, "Not created:\n - " . implode("\n - ", $problems) . "\n"); exit(1); }

$st = $pdo->prepare('SELECT id FROM users WHERE email = ?');
$st->execute([$email]);
if ($st->fetch()) { fwrite(STDERR, "An account with that email already exists.\n"); exit(1); }

$pdo->prepare("INSERT INTO users (name, email, password_hash, role, status) VALUES (?, ?, ?, 'admin', 'active')")
    ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
echo "Administrator created: $email\nLog in at /spendwise/auth/login.php\n";
