<?php
/**
 * Page access gate: put this on the first line of every page that has a menu row.
 *
 *   <?php
 *   require_once __DIR__ . '/includes/require_page_access.inc.php';   // pages in a subfolder: '/../includes/...'
 *   require __DIR__ . '/header.php';
 *
 * Include this file at the top of the page file itself, at file scope (not inside a function or a
 * shared bootstrap include). A gated page must be opened directly by its own URL; a page that
 * `require`s another gated page is judged only by its own menu row.
 *
 * What it does, in plain words:
 *   1. Signs the visitor in first (it includes require_login.inc.php), so you never need both.
 *   2. Works out which page this is from the script file the web server runs (not from the URL), e.g. examples/hello.php.
 *   3. Looks in the menus table for a row whose address is exactly that.
 *   4. If there is no such row, any signed-in person may open the page ("login only").
 *   5. If there is a row, the person may open the page only when one of their roles has been
 *      granted that row (Role Permissions page), or when they are an administrator.
 *   6. Anyone else gets a 403 "Not allowed" card, or {"success":false,"error":"Forbidden"} when
 *      the request comes from a script (the same test require_login uses).
 *
 * The rule to remember: a page is protected by giving it a menu row, and opened by granting
 * that row to a role. Add the row on the Menu Maintenance page (or with menu_add_row() in
 * includes/menu_add_lib.php). Be careful with the address, because a mismatch means the page
 * is NOT protected:
 *   - the address must be the page's path inside the app exactly as the file sits on disk,
 *     e.g. examples/hello.php (a leading / or the sub-folder prefix, e.g. /hub/examples/hello.php,
 *     is also accepted);
 *   - an address with a query string (page.php?x=1) does not gate anything;
 *   - a page with no row is open to every signed-in user;
 *   - administrators always pass, except while viewing as someone else.
 *
 * "View as": while an administrator views the app as someone else, that person's grants decide,
 * not the administrator's own bypass. That is what lets the administrator check a role's access.
 *
 * If the script file is missing or not inside the app folder the gate refuses it (it cannot tell which page it is).
 * If the database is really unreachable (hub_db_error() has a message) the gate answers 503 itself,
 * even for a page or endpoint that never loads header.php: a "Database not reachable" card, or
 * {"success":false,"error":"Database not reachable"} for a script's request. If there is no
 * database handle and no error, the file was included from inside a function: the gate refuses and logs it.
 */

require_once __DIR__ . '/require_login.inc.php';
require_once __DIR__ . '/dbh.inc.php';
require_once __DIR__ . '/page_access.php';

(static function (): void {
    global $authConn;
    // A script's request (the same test require_login uses) gets JSON instead of a card.
    $isAjax = (
        (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
        (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'multipart/form-data') !== false && $_SERVER['REQUEST_METHOD'] === 'POST') ||
        (isset($_POST['action']))
    );
    $noHandle = false;
    if (!($authConn instanceof \mysqli)) {
        $dbError = hub_db_error();
        if ($dbError !== null) {
            // Unknown access is no access: answer here, so a page or endpoint that never loads header.php cannot run.
            http_response_code(503);
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Database not reachable']);
                exit;
            }
            ?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Database not reachable - <?= htmlspecialchars(APP_NAME) ?></title></head>
<body style="font-family: system-ui, sans-serif; background: #f4f5f7; margin: 0;">
<div role="alert" style="max-width: 480px; margin: 15vh auto; padding: 28px 32px; background: #fff; border: 1px solid #d8dbe0; border-radius: 8px;">
<h1 style="margin-top: 0;">Database not reachable</h1>
<p><?= htmlspecialchars($dbError) ?></p>
<p>Run <code>php bin/doctor.php</code> on the server.</p>
</div></body></html>
<?php
            exit;
        }
        error_log('require_page_access: no database handle in scope - include the gate at file scope');
        $noHandle = true;
    }

    $rel = page_access_script_rel((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''), (string) realpath(__DIR__ . '/..'));
    $viewingAs = !empty($_SESSION['impersonate_real_userId']);
    $isAdmin = !empty($_SESSION['isAdmin']) && !$viewingAs;

    $allowed = false;
    if ($rel !== null && !$noHandle) {
        $rows = [];
        $granted = [];
        if (!$isAdmin) {
            $forms = [$rel, '/' . $rel, HUB_BASE . '/' . $rel];
            $stmt = $authConn->prepare("SELECT p_id FROM menus WHERE p_dynamic_address IS NOT NULL AND p_dynamic_address NOT IN ('', '#') AND p_dynamic_address IN (?, ?, ?)");
            $stmt->bind_param('sss', $forms[0], $forms[1], $forms[2]);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            if ($rows !== []) {
                $uid = (int) $_SESSION['userId'];
                $stmt = $authConn->prepare('SELECT rp.p_id FROM role_permissions rp JOIN user_roles ur ON ur.role_id = rp.role_id WHERE ur.user_id = ?');
                $stmt->bind_param('i', $uid);
                $stmt->execute();
                $granted = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'p_id');
                $stmt->close();
            }
        }
        $allowed = page_access_decision($rows, $granted, $isAdmin);
    }
    if ($allowed) {
        return;
    }

    http_response_code(403);
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Forbidden']);
        exit;
    }
    ?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Not allowed - <?= htmlspecialchars(APP_NAME) ?></title></head>
<body style="font-family: system-ui, sans-serif; background: #f4f5f7; margin: 0;">
<div style="max-width: 480px; margin: 15vh auto; padding: 28px 32px; background: #fff; border: 1px solid #d8dbe0; border-radius: 8px;">
<h1 style="margin-top: 0;">Not allowed</h1>
<p>Your role has no access to this page. Ask an administrator to grant it.</p>
<p><a href="<?= htmlspecialchars(hub_url('index.php')) ?>">Back to <?= htmlspecialchars(APP_NAME) ?></a></p>
</div></body></html>
<?php
    exit;
})();
