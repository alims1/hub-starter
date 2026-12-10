<?php
/**
 * The new-password form's handler: create-new-password.php posts selector,
 * validator, pwd, pwd-repeat and reset-password-submit here. A link that is
 * unknown, already used or more than 30 minutes old is refused. A good one sets
 * the password of the active login with the address it was sent to, and every
 * reset link for that address is then deleted.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/password_policy.php';

if (!isset($_POST['reset-password-submit'])) {
    header('Location: ' . hub_url('index.php'));
    exit;
}

$field = static fn (string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
$selector = $field('selector');
$validator = $field('validator');
$password = $field('pwd');
$passwordRepeat = $field('pwd-repeat');

$expired = static function (): never {
    header('Location: ' . hub_url('reset-password.php?error=expired'));
    exit;
};
if (!preg_match('/^[0-9a-f]{16}$/', $selector) || !preg_match('/^[0-9a-f]{64}$/', $validator)) {
    $expired();
}

// Back to the form, link intact, with the reason.
$retry = static function (string $error) use ($selector, $validator): never {
    header('Location: ' . hub_url('create-new-password.php?selector=' . $selector . '&validator=' . $validator . '&error=' . $error));
    exit;
};
if ($password === '' || $passwordRepeat === '') {
    $retry('emptyfields');
}
if (password_policy_error($password) !== null) {
    $retry('weakpwd');
}
if ($password !== $passwordRepeat) {
    $retry('passwordcheck');
}

require_once __DIR__ . '/dbh.inc.php';

// Without a working database, reset-password.php says what is wrong.
if (!($authConn instanceof mysqli)) {
    header('Location: ' . hub_url('reset-password.php'));
    exit;
}

try {
    $now = time();
    $stmt = $authConn->prepare('SELECT pwdResetEmail, pwdResetToken FROM pwdReset WHERE pwdResetSelector = ? AND pwdResetExpires >= ?');
    $stmt->bind_param('si', $selector, $now);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row || !hash_equals((string) $row['pwdResetToken'], hash('sha256', (string) hex2bin($validator)))) {
        $expired();
    }
    $tokenEmail = (string) $row['pwdResetEmail'];

    // The owner chose this password, so it is no longer a temporary one.
    $newPwdHash = password_hash($password, PASSWORD_DEFAULT);
    // One login only, as sign-in picks it: the first active one with that address.
    $stmt = $authConn->prepare('UPDATE users SET pwdUsers = ?, must_change_password = 0 WHERE emailUsers = ? AND deleted_at IS NULL ORDER BY idUsers LIMIT 1');
    $stmt->bind_param('ss', $newPwdHash, $tokenEmail);
    $stmt->execute();
    $updated = $stmt->affected_rows;
    $stmt->close();

    $stmt = $authConn->prepare('DELETE FROM pwdReset WHERE pwdResetEmail = ?');
    $stmt->bind_param('s', $tokenEmail);
    $stmt->execute();
    $stmt->close();
} catch (\mysqli_sql_exception $e) {
    header('Location: ' . hub_url('reset-password.php'));
    exit;
}

// The login was switched off after the link was sent.
if ($updated < 1) {
    $expired();
}

header('Location: ' . hub_url('index.php?newpwd=success'));
exit;
