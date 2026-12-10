<?php
/**
 * Admin check helpers for the administration pages and endpoints (menus, roles,
 * permissions, users). Including this file enforces nothing: call hubIsAdmin()
 * or hubRequireAdminJson() where a page must be admin-only. A signed-in user
 * who is not an administrator must not be able to add, rename, re-parent or
 * delete menus -- the delete cascade takes the matching role_permissions rows
 * with it, and menus.p_id is what access is granted by.
 *
 * Requires an already-started session and a live $authConn (includes/dbh.inc.php).
 */

if (!function_exists('hubAdminCheckUserId')) {

    /**
     * The user id an admin check should run against. While an admin is
     * impersonating someone, privilege still belongs to the REAL user --
     * header.php asks hubIsAdmin() the same way.
     */
    function hubAdminCheckUserId(): int {
        if (!empty($_SESSION['impersonate_real_userId'])) {
            return (int) $_SESSION['impersonate_real_userId'];
        }
        return (int) ($_SESSION['userId'] ?? 0);
    }

    /** True when the effective user holds a role with is_admin = 1. False without a live connection. */
    function hubIsAdmin($authConn): bool {
        $uid = hubAdminCheckUserId();
        if ($uid <= 0 || !($authConn instanceof \mysqli)) return false;
        $stmt = mysqli_prepare($authConn,
            "SELECT 1 FROM user_roles ur
             INNER JOIN roles r ON r.role_id = ur.role_id
             WHERE ur.user_id = ? AND r.is_admin = 1 LIMIT 1");
        if (!$stmt) return false;
        mysqli_stmt_bind_param($stmt, 'i', $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $ok  = $res && mysqli_num_rows($res) > 0;
        mysqli_stmt_close($stmt);
        return $ok;
    }

    /** JSON endpoints: answer 403 with the error and exit unless the caller is an admin. */
    function hubRequireAdminJson($authConn): void {
        if (!hubIsAdmin($authConn)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Admin privileges required']);
            exit;
        }
    }
}
