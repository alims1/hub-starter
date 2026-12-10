<?php
/*
 * Menu Maintenance's AJAX handler (administrators only). Answers JSON.
 *
 * Actions: edit, reorder (single swap), bulk_reorder (drag), move_item (change parent)
 *
 *   menus PK = (p_id)
 *   role_permissions PK = (role_id, p_id)
 * Reorders touch only menus.p_order. Moves ALSO write role_permissions: the
 * destination's ancestor chain is granted to every role holding the moved subtree
 * (see handleMoveItem) so a move can never orphan a granted row.
 */

require_once __DIR__ . '/includes/require_login.inc.php';
header('Content-Type: application/json');

require_once __DIR__ . '/includes/dbh.inc.php';
require_once __DIR__ . '/includes/icons.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/require_admin.inc.php';
require_once __DIR__ . '/includes/menu_tree.inc.php';

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (strpos($contentType, 'application/json') !== false) {
    $jsonBody = json_decode(file_get_contents('php://input'), true);
    if (!is_array($jsonBody)) $jsonBody = [];
    $action = $jsonBody['action'] ?? '';
} else {
    $jsonBody = [];
    $action = $_POST['action'] ?? '';
}

// Every action below writes menus. Send X-CSRF-Token: require_login.inc.php's central
// gate reads only that header and the csrf_token form field, so in the default
// CSRF_MODE=enforce a token that is only in a JSON body is refused before this line.
// The JSON-body token is a fallback for CSRF_MODE=report only.
csrf_check($jsonBody['csrf_token'] ?? null);
hubRequireAdminJson($authConn);

switch ($action) {
    case 'edit':
        handleEdit($authConn);
        break;
    case 'reorder':
        handleReorder($authConn);
        break;
    case 'bulk_reorder':
        handleBulkReorder($authConn, $jsonBody);
        break;
    case 'move_item':
        handleMoveItem($authConn, $jsonBody);
        break;
    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
}

function handleEdit($authConn) {
    $p_id  = intval($_POST['p_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $link  = trim($_POST['link'] ?? '');
    $icon  = trim($_POST['icon'] ?? '');
    if ($icon !== '' && !in_array($icon, dsIconNames(), true)) $icon = '';
    $iconParam = ($icon === '') ? null : $icon;

    if ($p_id === 0 || $title === '') {
        echo json_encode(['success' => false, 'error' => 'Missing required fields']);
        return;
    }

    // Only touch keywords when the field was actually POSTed: a caller that does not
    // send 'keywords' must not wipe a value someone else just saved.
    $kwPosted = isset($_POST['keywords']);
    $keywords = trim($_POST['keywords'] ?? '');
    if (function_exists('mb_substr')) { $keywords = mb_substr($keywords, 0, 255); }
    else { $keywords = substr($keywords, 0, 255); }
    $kwParam = ($keywords === '') ? null : $keywords;

    $set   = ['p_title = ?', 'p_dynamic_address = ?', 'icon = ?'];
    $types = 'sss';
    $vals  = [$title, $link, $iconParam];
    if ($kwPosted) { $set[] = 'search_keywords = ?'; $types .= 's'; $vals[] = $kwParam; }
    $types .= 'i';
    $vals[] = $p_id;
    $stmt = mysqli_prepare($authConn, "UPDATE menus SET " . implode(', ', $set) . " WHERE p_id = ?");
    mysqli_stmt_bind_param($stmt, $types, ...$vals);
    $ok = mysqli_stmt_execute($stmt);
    if ($ok) {
        echo json_encode(['success' => true, 'message' => 'Menu updated']);
    } else {
        echo json_encode(['success' => false, 'error' => 'Update failed: ' . mysqli_stmt_error($stmt)]);
    }
    mysqli_stmt_close($stmt);
}

/**
 * Swap a single item up/down with its neighbor under the same parent.
 */
function handleReorder($authConn) {
    $p_id        = intval($_POST['p_id'] ?? 0);
    $p_order     = intval($_POST['p_order'] ?? 0);
    $p_parent_id = intval($_POST['p_parent_id'] ?? 0);
    $direction   = $_POST['direction'] ?? '';

    if ($p_id === 0 || !in_array($direction, ['up', 'down'])) {
        echo json_encode(['success' => false, 'error' => 'Missing required fields']);
        return;
    }

    $sqlComp = ($direction === 'up') ? '<' : '>';
    $sqlOrd  = ($direction === 'up') ? 'DESC' : 'ASC';
    $sql = "SELECT p_id, p_order FROM menus
            WHERE p_parent_id = ? AND p_order $sqlComp ?
            ORDER BY p_order $sqlOrd LIMIT 1";
    $stmt = mysqli_prepare($authConn, $sql);
    mysqli_stmt_bind_param($stmt, "ii", $p_parent_id, $p_order);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $adjacent = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    if (!$adjacent) {
        echo json_encode(['success' => false, 'error' => 'Cannot move further in that direction']);
        return;
    }

    $adjacentId    = (int)$adjacent['p_id'];
    $adjacentOrder = (int)$adjacent['p_order'];

    $upd = mysqli_prepare($authConn, "UPDATE menus SET p_order = ? WHERE p_id = ?");
    mysqli_stmt_bind_param($upd, "ii", $adjacentOrder, $p_id);
    mysqli_stmt_execute($upd);
    mysqli_stmt_bind_param($upd, "ii", $p_order, $adjacentId);
    mysqli_stmt_execute($upd);
    mysqli_stmt_close($upd);

    echo json_encode([
        'success' => true,
        'new_order' => $adjacentOrder,
        'swapped_with' => $adjacentId,
    ]);
}

/**
 * Drag-and-drop reorder within one parent. Each item gets its new sort position.
 */
function handleBulkReorder($authConn, $data) {
    $parentId = intval($data['parent_id'] ?? -1);
    $order    = $data['order'] ?? [];

    if ($parentId < 0 || empty($order) || !is_array($order)) {
        echo json_encode(['success' => false, 'error' => 'Missing required fields']);
        return;
    }

    mysqli_begin_transaction($authConn);
    try {
        $stmt = mysqli_prepare($authConn,
            "UPDATE menus SET p_order = ? WHERE p_id = ? AND p_parent_id = ?"
        );
        foreach ($order as $item) {
            $pId = intval($item['p_id'] ?? 0);
            $newOrder = intval($item['p_order'] ?? 0);
            mysqli_stmt_bind_param($stmt, "iii", $newOrder, $pId, $parentId);
            mysqli_stmt_execute($stmt);
        }
        mysqli_stmt_close($stmt);
        mysqli_commit($authConn);
        echo json_encode(['success' => true, 'message' => 'Order updated']);
    } catch (\Throwable $e) {
        mysqli_rollback($authConn);
        echo json_encode(['success' => false, 'error' => 'Reorder failed: ' . $e->getMessage()]);
    }
}

/**
 * Move a menu item to a different parent (any depth), then reorder source + destination.
 *
 * role_permissions IS touched, deliberately: every role that holds anything in the
 * moved subtree gets the destination's ancestor chain granted, in the same
 * transaction. Without that, moving a row under a parent the role does not hold
 * orphans it -- fetchMenuTree buckets by p_parent_id, so the row lands in a bucket
 * no renderer reads: invisible in the rail while Role Permissions shows it ticked.
 * This mirrors what rolePermissions.php's toggle does on grant.
 */
function handleMoveItem($authConn, $data) {
    $itemId      = intval($data['item_id'] ?? 0);
    $oldParentId = intval($data['old_parent_id'] ?? -1);
    $newParentId = intval($data['new_parent_id'] ?? -1);
    $newOrder    = is_array($data['new_order'] ?? null) ? $data['new_order'] : [];
    $oldOrder    = is_array($data['old_order'] ?? null) ? $data['old_order'] : [];

    if ($itemId === 0 || $oldParentId < 0 || $newParentId < 0) {
        echo json_encode(['success' => false, 'error' => 'Missing required fields']);
        return;
    }

    // A gated row (menuGatedIds: a page or a permission that access is checked by)
    // is never a legal parent. Two invariants hang on this: the ancestor-chain grant
    // below stays containers-only (moving under a gate must not hand the gate to every
    // role holding the moved row), and rolePermissions.php's upward closure assumes
    // gated ids are leaves.
    if (in_array($newParentId, menuGatedIds($authConn), true)) {
        echo json_encode(['success' => false,
            'error' => 'That menu gates page access and cannot contain other menus']);
        return;
    }

    // A move onto yourself or into your own subtree makes p_parent_id cyclic.
    // Nothing in the schema forbids it, and every tree walker would then spin
    // until PHP dies.
    if ($newParentId === $itemId || menuIsDescendant($authConn, $newParentId, $itemId)) {
        echo json_encode(['success' => false, 'error' => 'Cannot move a menu inside itself']);
        return;
    }

    // Depth cap. Depth is 0-indexed: a top-level row is 0, its child 1.
    // The moved item's own subtree travels with it, so measure its height too.
    $parentDepth = ($newParentId === 0) ? -1 : menuDepth($authConn, $newParentId);
    if ($parentDepth === null) {
        echo json_encode(['success' => false, 'error' => 'Destination menu has a broken parent chain']);
        return;
    }
    $deepest = ($parentDepth + 1) + menuSubtreeHeight($authConn, $itemId);
    if ($deepest > MENU_MAX_DEPTH - 1) {
        echo json_encode(['success' => false,
            'error' => 'That would nest deeper than ' . MENU_MAX_DEPTH . ' levels']);
        return;
    }

    mysqli_begin_transaction($authConn);
    try {
        // Re-parent the moved item
        $stmt = mysqli_prepare($authConn,
            "UPDATE menus SET p_parent_id = ? WHERE p_id = ?"
        );
        mysqli_stmt_bind_param($stmt, "ii", $newParentId, $itemId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        // Close the permission chain for the new location. Every role holding
        // anything in the moved subtree gets the destination ancestors granted;
        // otherwise the move orphans the row for those roles (granted, ticked in
        // Role Permissions, absent from the rail). Chain is at most 2 ids under
        // MENU_MAX_DEPTH = 3, and containers only: ancestors proper cannot be gated
        // (gates are leaves), and a gated $newParentId was refused above.
        if ($newParentId > 0) {
            $chain   = array_unique(array_merge([$newParentId], menuAncestorIds($authConn, $newParentId)));
            $subtree = menuSubtreeIds($authConn, $itemId);
            $ph      = implode(',', array_fill(0, count($subtree), '?'));
            $types   = str_repeat('i', count($subtree));
            foreach ($chain as $chainId) {
                $g = mysqli_prepare($authConn,
                    "INSERT IGNORE INTO role_permissions (role_id, p_id)
                     SELECT DISTINCT rp.role_id, ? FROM role_permissions rp WHERE rp.p_id IN ($ph)");
                mysqli_stmt_bind_param($g, 'i' . $types, $chainId, ...$subtree);
                mysqli_stmt_execute($g);
                mysqli_stmt_close($g);
            }
        }

        // Apply new sort positions in both lists
        $stmt = mysqli_prepare($authConn,
            "UPDATE menus SET p_order = ? WHERE p_id = ? AND p_parent_id = ?"
        );
        foreach ($newOrder as $item) {
            $pId = intval($item['p_id'] ?? 0);
            $pOrder = intval($item['p_order'] ?? 0);
            mysqli_stmt_bind_param($stmt, "iii", $pOrder, $pId, $newParentId);
            mysqli_stmt_execute($stmt);
        }
        foreach ($oldOrder as $item) {
            $pId = intval($item['p_id'] ?? 0);
            $pOrder = intval($item['p_order'] ?? 0);
            mysqli_stmt_bind_param($stmt, "iii", $pOrder, $pId, $oldParentId);
            mysqli_stmt_execute($stmt);
        }
        mysqli_stmt_close($stmt);

        mysqli_commit($authConn);
        echo json_encode(['success' => true, 'message' => 'Item moved']);
    } catch (\Throwable $e) {
        mysqli_rollback($authConn);
        echo json_encode(['success' => false, 'error' => 'Move failed: ' . $e->getMessage()]);
    }
}
