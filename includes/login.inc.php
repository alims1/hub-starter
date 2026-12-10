<?php
/**
 * The sign-in form's handler: index.php posts mailuid (username or email), pwd,
 * login-submit and the page's csrf_token here. A login switched off in User
 * Management (users.deleted_at) is refused. A user with a temporary password
 * (users.must_change_password) is flagged in the session, and header.php then
 * sends them to change-password.php.
 *
 * A form may also post return_url: a path inside the app to land on after a good
 * sign-in. Anything else lands on index.php.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/csrf.php';

hub_session_start();

if (!isset($_POST['login-submit'])) {
    header('Location: ' . hub_url('index.php'));
    exit();
}

// The sign-in page's token (header.php started its session): another site cannot post this
// form and sign the visitor's browser in to an account of its choosing.
if (!csrf_check(null, false)) {
    header('Location: ' . hub_url('index.php?error=formexpired'));
    exit();
}

require_once __DIR__ . '/dbh.inc.php';
require_once __DIR__ . '/require_login_recheck.php';

$mailuid = is_string($_POST['mailuid'] ?? null) ? $_POST['mailuid'] : '';
$password = is_string($_POST['pwd'] ?? null) ? $_POST['pwd'] : '';

$returnUrl = hub_url('index.php');
if (!empty($_POST['return_url']) && is_string($_POST['return_url'])) {
    $parsed = parse_url($_POST['return_url']);
    $path = is_array($parsed) ? (string) ($parsed['path'] ?? '') : '';
    // A path under the app's base only: no host, and no "//" or "\" a browser could take for one.
    if (!isset($parsed['host']) && strpos($path, HUB_BASE . '/') === 0
        && strpos($path, '//') !== 0 && strpos($path, '\\') === false) {
        $returnUrl = $path . (!empty($parsed['query']) ? '?' . $parsed['query'] : '');
    }
}

$loginFail = static function (string $error): never {
    header('Location: ' . hub_url('index.php?error=' . rawurlencode($error)));
    exit();
};

if ($mailuid === '' || $password === '') {
    $loginFail('emptyfields');
}

// Without a working database the sign-in page itself says what is wrong.
if (!($authConn instanceof mysqli)) {
    header('Location: ' . hub_url('index.php'));
    exit();
}
try {
    // An active login wins over a switched-off one that shares its email.
    $stmt = $authConn->prepare(
        'SELECT idUsers, uidUsers, pwdUsers, deleted_at, must_change_password FROM users
         WHERE uidUsers = ? OR emailUsers = ?
         ORDER BY deleted_at IS NOT NULL, idUsers LIMIT 1'
    );
    $stmt->bind_param('ss', $mailuid, $mailuid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} catch (\mysqli_sql_exception $e) {
    header('Location: ' . hub_url('index.php'));
    exit();
}

if (!$row || $row['deleted_at'] !== null) {
    $loginFail('nouser');
}
if (!password_verify($password, (string) $row['pwdUsers'])) {
    $loginFail('wrongpwd');
}

session_regenerate_id(true);
// A session that was still alive must not hand this person the last one's administrator answer.
requireLoginForgetLastUser($_SESSION);
$_SESSION['userId'] = (int) $row['idUsers'];
$_SESSION['userUid'] = $row['uidUsers'];
if (!empty($row['must_change_password'])) {
    $_SESSION['must_change_password'] = true;
}

header('Location: ' . $returnUrl . (strpos($returnUrl, '?') !== false ? '&' : '?') . 'login=success');
exit();
