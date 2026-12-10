<?php
require_once __DIR__ . '/AuthConnector.php';

/**
 * @param bool $asViewedUser  header.php keeps $_SESSION['isAdmin'] pointed at
 *   the REAL admin during "View as", so by default an admin viewing-as anyone
 *   still passes here. That is right for admin tooling and wrong for anything
 *   whose question is "what does THIS person see" -- pass true and, while
 *   impersonating, the admin bypass is skipped and the viewed user's own
 *   grants decide. Default false keeps every existing caller unchanged.
 */
function userHasMenuAccess(string $pathFragment, bool $asViewedUser = false): bool {
    if (empty($_SESSION['userId'])) return false;
    $impersonating = !empty($_SESSION['impersonate_real_userId']);
    if (!empty($_SESSION['isAdmin']) && !($asViewedUser && $impersonating)) return true;

    static $connector = null;
    if ($connector === null) $connector = new \App\Database\AuthConnector();
    $authConn = $connector->getMysqli();
    $stmt = $authConn->prepare("
        SELECT 1
        FROM role_permissions rp
        INNER JOIN user_roles ur ON rp.role_id = ur.role_id
        INNER JOIN menus m ON m.p_id = rp.p_id
        WHERE ur.user_id = ? AND m.p_dynamic_address LIKE ?
        LIMIT 1
    ");
    $uid = (int) $_SESSION['userId'];
    // Escape LIKE metacharacters. '_' matches ANY single character and is common in
    // file names ('admin/user_list.php'), so unescaped the check would be looser
    // than it reads, and every new menu row another chance for an accidental
    // match. '%' and the escape character itself get the same treatment.
    $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $pathFragment);
    $like = '%' . $escaped . '%';
    $stmt->bind_param('is', $uid, $like);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result && $result->num_rows > 0;
}
