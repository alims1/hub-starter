<?php
/**
 * Menu Maintenance's add and delete form handler (POST only, administrators only).
 * The work is done by includes/menu_add_lib.php; this file checks who is asking and
 * sends the browser back to menuMaintenance.php with ?success= or ?error=.
 */
require_once __DIR__ . '/includes/require_login.inc.php';
require_once __DIR__ . '/includes/dbh.inc.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/require_admin.inc.php';
require_once __DIR__ . '/includes/menu_add_lib.php';

$back = static function (string $query = ''): never {
    header('Location: ' . hub_url('menuMaintenance.php' . ($query === '' ? '' : '?' . $query)));
    exit();
};

// Menu rows carry role_permissions grants, so every writer here is admin-only.
if (!hubIsAdmin($authConn)) {
    $back('error=notadmin');
}

// ---- DELETE -----------------------------------------------------------------
// POST + CSRF, never GET: this cascades through the whole subtree and its grants,
// so it must not be reachable by a link prefetcher, a scanner or a stray <img src>.
if (($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $pId = intval($_POST['p_id'] ?? 0);
    if ($pId <= 0) {
        $back();
    }
    try {
        menu_delete_subtree($authConn, $pId);
    } catch (\mysqli_sql_exception $e) {
        $back('error=dberror');
    }
    $back('success=deleted');
}

// ---- ADD --------------------------------------------------------------------
if (isset($_POST['addMenu'])) {
    csrf_check();
    $field = static fn (string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
    try {
        // The picker offers only legal parents; menu_add_row() refuses a hand-posted
        // parent that is too deep, missing, or a gate.
        menu_add_row(
            $authConn,
            intval($_POST['parentMenu'] ?? 0),
            $field('menuTitle'),
            $field('menuLink'),
            $field('menuIcon'),
            $field('menuKeywords'),
            isset($_POST['openNewTab'])
        );
    } catch (\InvalidArgumentException $e) {
        $back('error=' . rawurlencode($e->getMessage()));
    } catch (\mysqli_sql_exception $e) {
        $back('error=dberror');
    }
    $back('success=added');
}

$back();
