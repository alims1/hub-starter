<?php
/**
 * Save the drag-reordered rail favourites for the signed-in user.
 * POST order[] (p_ids in display order) with the session's token (X-CSRF-Token header
 * or csrf_token field). Rewrites user_menu_favorites.sort_order to match. Answers JSON.
 * footer.php calls this when a favourite is dropped in a new place.
 */
require_once __DIR__ . '/includes/require_login.inc.php';
header('Content-Type: application/json');
require_once __DIR__ . '/includes/dbh.inc.php';
require_once __DIR__ . '/includes/csrf.php';

csrf_check(); // 403 + exit on failure

$uid   = (int)$_SESSION['userId'];
$order = $_POST['order'] ?? [];
if (!is_array($order) || empty($order)) {
    echo json_encode(['success' => false, 'error' => 'No order provided']);
    exit;
}

$stmt = mysqli_prepare($authConn, "UPDATE user_menu_favorites SET sort_order = ? WHERE user_id = ? AND p_id = ?");
$pos = 0;
foreach ($order as $pid) {
    $pid = (int)$pid;
    if ($pid <= 0) continue;
    $pos++;
    mysqli_stmt_bind_param($stmt, 'iii', $pos, $uid, $pid);
    mysqli_stmt_execute($stmt);
}
mysqli_stmt_close($stmt);

echo json_encode(['success' => true]);
exit;
