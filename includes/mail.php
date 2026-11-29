<?php
/* Sends e-mail through Gmail's SMTP server (smtp.gmail.com, port 587, STARTTLS) using PHPMailer.
 *
 * Credentials are NOT stored in code. Provide them in ONE of these ways:
 *   1) copy config/mail.example.php to config/mail.local.php and fill it in (that folder is closed to browsers), or
 *   2) set the environment variables SPENDWISE_SMTP_USER and SPENDWISE_SMTP_PASS.
 * The password must be a Google "App Password" (16 characters), not the normal Gmail password.
 *
 * If nothing is configured, send_mail() falls back to PHP's mail() (which only works on servers that have a mail setup).
 */
require_once __DIR__ . '/vendor/phpmailer/Exception.php';
require_once __DIR__ . '/vendor/phpmailer/PHPMailer.php';
require_once __DIR__ . '/vendor/phpmailer/SMTP.php';

function mail_config() {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $cfg = [
        'username'  => (string)getenv('SPENDWISE_SMTP_USER'),
        'password'  => (string)getenv('SPENDWISE_SMTP_PASS'),
        'from_name' => 'SpendWise',
    ];
    $file = __DIR__ . '/../config/mail.local.php';
    if (is_file($file)) {
        $local = require $file;
        if (is_array($local)) {
            foreach (['username', 'password', 'from_name'] as $k) {
                if (isset($local[$k]) && is_string($local[$k]) && $local[$k] !== '') $cfg[$k] = $local[$k];
            }
        }
    }
    $cfg['password'] = preg_replace('/\s+/', '', $cfg['password']);   // Google shows App Passwords in groups of 4: spaces are harmless
    return $cfg;
}

function mail_configured() {
    $c = mail_config();
    return $c['username'] !== '' && $c['password'] !== '';
}

/* Returns true when the message was handed to the mail server. On failure returns false and fills $error with a
 * short reason for the server log (never shown to visitors, never contains the password). */
function send_mail($to, $subject, $body, &$error = null) {
    $error = null;
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $error = 'invalid recipient'; return false; }

    if (!mail_configured()) {
        $ok = @mail($to, $subject, $body, "Content-Type: text/plain; charset=UTF-8\r\n");
        if (!$ok) $error = 'mail is not configured (see config/mail.example.php)';
        return $ok;
    }

    $c = mail_config();
    try {
        $m = new PHPMailer\PHPMailer\PHPMailer(true);
        $m->isSMTP();
        $m->Host       = 'smtp.gmail.com';
        $m->Port       = 587;
        $m->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $m->SMTPAuth   = true;
        $m->Username   = $c['username'];
        $m->Password   = $c['password'];
        $m->Timeout    = 10;
        $m->CharSet    = 'UTF-8';
        $m->setFrom($c['username'], $c['from_name']);
        $m->addAddress($to);
        $m->Subject = $subject;
        $m->Body    = $body;
        $m->isHTML(false);
        $m->send();
        return true;
    } catch (Throwable $e) {
        $error = get_class($e) . ': ' . str_replace($c['password'], '***', $e->getMessage());
        return false;
    }
}
