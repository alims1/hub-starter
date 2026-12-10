<?php
/**
 * The "Forgot your password?" form's handler: reset-password.php posts email and
 * reset-request-submit here. Without mail set up (includes/smtp_config.php) it only
 * says so. Otherwise, for an address that belongs to an active login, it stores a
 * one-time token in pwdReset and emails a link to create-new-password.php that
 * works for 30 minutes.
 *
 * The link carries a selector (to find the pwdReset row) and a validator (checked
 * against the SHA-256 kept in the row), so the database never holds a usable token.
 */
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/smtp_config.php';

if (!SMTP_CONFIGURED) {
    header('Location: ' . hub_url('reset-password.php?error=nomail'));
    exit;
}

if (!isset($_POST['reset-request-submit'])) {
    header('Location: ' . hub_url('index.php'));
    exit;
}

$userEmail = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
if (filter_var($userEmail, FILTER_VALIDATE_EMAIL) === false) {
    header('Location: ' . hub_url('reset-password.php?error=invalidmail'));
    exit;
}

require_once __DIR__ . '/dbh.inc.php';

// Without a working database, reset-password.php says what is wrong.
if (!($authConn instanceof mysqli)) {
    header('Location: ' . hub_url('reset-password.php'));
    exit;
}

try {
    $stmt = $authConn->prepare('SELECT 1 FROM users WHERE emailUsers = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('s', $userEmail);
    $stmt->execute();
    $known = $stmt->get_result()->fetch_row() !== null;
    $stmt->close();

    // The same redirect whether or not the address has an account. (The time taken, and a mailfail when mail is down,
    // still differ for a real account.)
    if (!$known) {
        header('Location: ' . hub_url('reset-password.php?reset=success'));
        exit;
    }

    $stmt = $authConn->prepare('DELETE FROM pwdReset WHERE pwdResetEmail = ?');
    $stmt->bind_param('s', $userEmail);
    $stmt->execute();
    $stmt->close();

    $selector = bin2hex(random_bytes(8));
    $token = random_bytes(32);
    $expires = (string) (time() + 1800);
    $hashedToken = hash('sha256', $token);
    $stmt = $authConn->prepare('INSERT INTO pwdReset (pwdResetEmail, pwdResetSelector, pwdResetToken, pwdResetExpires) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('ssss', $userEmail, $selector, $hashedToken, $expires);
    $stmt->execute();
    $stmt->close();
} catch (\mysqli_sql_exception $e) {
    header('Location: ' . hub_url('reset-password.php'));
    exit;
}

require_once __DIR__ . '/../PHPMailer/src/Exception.php';
require_once __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../PHPMailer/src/SMTP.php';

$link = hub_absolute_url('create-new-password.php?selector=' . $selector . '&validator=' . bin2hex($token));

try {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = SMTP_HOST;
    $mail->Port = SMTP_PORT;
    $mail->SMTPSecure = SMTP_SECURE;
    $mail->SMTPAuth = SMTP_USER !== '';
    $mail->Username = SMTP_USER;
    $mail->Password = SMTP_PASS;
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
    $mail->addAddress($userEmail);
    $mail->Subject = 'Reset your ' . APP_NAME . ' password';
    $mail->Body = "Someone asked to reset the password for your " . APP_NAME . " account.\n\n"
        . "Open this link within 30 minutes to choose a new password:\n"
        . $link . "\n\n"
        . "If you did not ask for this, ignore this email. Your password stays the same.\n";
    $mail->send();
} catch (Exception $e) {
    error_log('password reset mail not sent: ' . get_class($e));
    header('Location: ' . hub_url('reset-password.php?error=mailfail'));
    exit;
}

header('Location: ' . hub_url('reset-password.php?reset=success'));
exit;
