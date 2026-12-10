<?php
/**
 * Opens the two connections every page uses and exposes them as globals:
 *   $conn      app data      (App\Database\MySqlConnector)
 *   $authConn  auth tables   (App\Database\AuthConnector)
 *
 * Never dies. A connection that fails is null, and the reason is kept for
 * hub_db_error() (header.php shows it on a "Database not reachable" card).
 * The connector objects stay referenced in $connector / $authConnector so the
 * connections are not closed by garbage collection mid-page.
 */

require_once __DIR__ . '/MySqlConnector.php';
require_once __DIR__ . '/AuthConnector.php';

use App\Database\MySqlConnector;
use App\Database\AuthConnector;

if (!function_exists('hub_db_error')) {
    /** Why the last connection attempt in dbh.inc.php failed, or null when both connected. */
    function hub_db_error(): ?string
    {
        $e = $GLOBALS['hub_db_error'] ?? null;
        return is_string($e) && $e !== '' ? $e : null;
    }
}

$GLOBALS['hub_db_error'] = null;

try {
    $connector = new MySqlConnector();
    $conn = $connector->getMysqli();
} catch (\Throwable $hubDbFailure) {
    $conn = null;
    $GLOBALS['hub_db_error'] = $hubDbFailure->getMessage();
}

if ($conn === null && DB_NAME_AUTH === DB_NAME_APP) {
    // Same server, same database: asking again would only fail again (and wait out a
    // second connect timeout when the host is unreachable).
    $authConn = null;
} else {
    try {
        $authConnector = new AuthConnector();
        $authConn = $authConnector->getMysqli();
    } catch (\Throwable $hubDbFailure) {
        $authConn = null;
        $GLOBALS['hub_db_error'] = $hubDbFailure->getMessage();
    }
}
unset($hubDbFailure);
