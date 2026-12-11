<?php
/** Install health check. CLI prints lines; web mode (admin only) renders a table. */
require_once __DIR__ . '/doctor_lib.php';

/** The auth database, or null with the server's reason in $error (it never contains the password). */
function doctor_connect(?string &$error = null): ?\mysqli
{
    mysqli_report(MYSQLI_REPORT_OFF);
    $c = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME_AUTH, DB_PORT);
    if ($c->connect_errno) {
        $error = (string) $c->connect_error;
        return null;
    }
    $c->set_charset('utf8mb4');
    return $c;
}

if (PHP_SAPI === 'cli') {
    $c = doctor_connect($connectError);
    $failed = false;
    foreach (doctor_checks($c, '', $connectError) as $r) {
        echo ($r['ok'] ? '[ok]' : '[FAIL]') . " {$r['name']} - {$r['detail']}\n";
        $failed = $failed || !$r['ok'];
    }
    // Warnings, not failures: doctor's own checks pass either way. The secrets.php line stays
    // last, because the docs point the person at doctor's last line.
    foreach ([doctor_includes_check(__DIR__ . '/../includes'), doctor_secrets_check(doctor_secrets_file())] as $s) {
        if ($s !== null) {
            echo ($s['ok'] ? '[ok]' : '[WARN]') . " {$s['name']} - {$s['detail']}\n";
        }
    }
    exit($failed ? 1 : 0);
}

$inc = __DIR__ . '/../includes/';
require_once $inc . 'require_login.inc.php';
require_once $inc . 'dbh.inc.php';
require_once $inc . 'require_admin.inc.php';
if (!($authConn instanceof \mysqli) || !hubIsAdmin($authConn)) { http_response_code(403); echo 'Forbidden'; exit; }

$rows = doctor_checks($authConn,(string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
?><!doctype html>
<meta charset="utf-8"><title>Doctor</title>
<table border="1" cellpadding="6">
<?php foreach ($rows as $r): ?>
<tr><td><?= $r['ok'] ? 'ok' : 'FAIL' ?></td><td><?= htmlspecialchars($r['name']) ?></td><td><?= htmlspecialchars($r['detail']) ?></td></tr>
<?php endforeach; ?>
</table>
