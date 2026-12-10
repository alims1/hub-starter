<?php
/** Create (or reset) the first administrator. CLI only. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/password_policy.php';

$opts = getopt('', ['user:', 'email:', 'password:']);
$ask = static function (string $label) {
    echo $label . ': ';
    $line = fgets(STDIN);
    return $line === false ? '' : trim($line);
};
$user = isset($opts['user']) ? (string) $opts['user'] : $ask('Username');
$email = isset($opts['email']) ? (string) $opts['email'] : $ask('Email');
$pass = isset($opts['password']) ? (string) $opts['password'] : $ask('Password (min 10 characters)');

if ($user === '' || $email === '') {
    fwrite(STDERR, "Username and email are required.\n");
    exit(1);
}
$policyError = password_policy_error($pass);
if ($policyError !== null) {
    fwrite(STDERR, $policyError . "\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $c = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME_AUTH, DB_PORT);
    $c->set_charset('utf8mb4');
} catch (\mysqli_sql_exception $e) {
    fwrite(STDERR, 'Could not connect to the database at ' . DB_HOST . ':' . DB_PORT . ' as ' . DB_USER . ': '
        . $e->getMessage() . ". Check includes/secrets.php.\n");
    exit(1);
}

// The role comes from sql/seed.sql; without it the account would be made with no rights.
try {
    $hasAdminRole = $c->query("SELECT 1 FROM roles WHERE role_name = 'Administrators'")->num_rows > 0;
} catch (\mysqli_sql_exception $e) {
    fwrite(STDERR, "The database has no tables yet. Run sql/schema.sql and then sql/seed.sql first.\n");
    exit(1);
}
if (!$hasAdminRole) {
    fwrite(STDERR, "The Administrators role is missing. Run sql/seed.sql first.\n");
    exit(1);
}

$hash = password_hash($pass, PASSWORD_BCRYPT);
$st = $c->prepare(
    'INSERT INTO users (uidUsers, emailUsers, pwdUsers, must_change_password) VALUES (?, ?, ?, 0)
     ON DUPLICATE KEY UPDATE pwdUsers=VALUES(pwdUsers), emailUsers=VALUES(emailUsers), deleted_at=NULL, must_change_password=0'
);
$st->bind_param('sss', $user, $email, $hash);
$st->execute();
$st->close();

$st = $c->prepare(
    "INSERT IGNORE INTO user_roles (user_id, role_id)
     SELECT u.idUsers, r.role_id FROM users u JOIN roles r ON r.role_name = 'Administrators' WHERE u.uidUsers = ?"
);
$st->bind_param('s', $user);
$st->execute();
$st->close();

echo "Admin '$user' ready. Sign in at the hub's address in your browser.\n";
