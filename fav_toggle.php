<?php
/**
 * Pin or unpin a rail menu favourite for the signed-in user.
 * POST p_id (int) with the session's token (X-CSRF-Token header or csrf_token field).
 * Answers JSON {success, pinned}. Rows live in user_menu_favorites (user_id, p_id).
 * footer.php calls this from the rail's star buttons.
 */
require_once __DIR__ . '/includes/require_login.inc.php';
header('Content-Type: application/json');
require_once __DIR__ . '/includes/dbh.inc.php';
require_once __DIR__ . '/includes/csrf.php';

csrf_check(); // emits 403 + exits on failure

$pId = (int)($_POST['p_id'] ?? 0);
if ($pId <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid menu id']);
    exit;
}
$uid = (int)$_SESSION['userId'];

// Toggle: present -> delete (unpin); absent -> insert (pin).
$chk = mysqli_prepare($authConn, "SELECT 1 FROM user_menu_favorites WHERE user_id = ? AND p_id = ?");
mysqli_stmt_bind_param($chk, 'ii', $uid, $pId);
mysqli_stmt_execute($chk);
$exists = mysqli_stmt_get_result($chk)->num_rows > 0;
mysqli_stmt_close($chk);

if ($exists) {
    $stmt = mysqli_prepare($authConn, "DELETE FROM user_menu_favorites WHERE user_id = ? AND p_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $uid, $pId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    echo json_encode($ok ? ['success' => true, 'pinned' => false] : ['success' => false, 'error' => 'unpin failed']);
} else {
    // New pins go to the end of the list.
    $nx = mysqli_prepare($authConn, "SELECT COALESCE(MAX(sort_order),0)+1 AS nxt FROM user_menu_favorites WHERE user_id = ?");
    mysqli_stmt_bind_param($nx, 'i', $uid);
    mysqli_stmt_execute($nx);
    $nxt = (int)(mysqli_stmt_get_result($nx)->fetch_assoc()['nxt'] ?? 1);
    mysqli_stmt_close($nx);
    $stmt = mysqli_prepare($authConn, "INSERT IGNORE INTO user_menu_favorites (user_id, p_id, sort_order) VALUES (?, ?, ?)");
    mysqli_stmt_bind_param($stmt, 'iii', $uid, $pId, $nxt);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    echo json_encode($ok ? ['success' => true, 'pinned' => true] : ['success' => false, 'error' => 'pin failed']);
}
exit;
