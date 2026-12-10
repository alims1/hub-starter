<?php
/**
 * Shared menu-tree geometry: the depth ceiling and the walks that enforce it.
 *
 * Lives here rather than in menuUpdate_AJAX.php because three callers need the
 * same answer: the AJAX move handler, menuAdd.php (which parent may a new row
 * take?) and menuMaintenance.php (which parents may the picker offer?). One
 * ceiling, one definition of depth.
 *
 * Every walk carries a visited-set: nothing in the schema forbids a p_parent_id
 * cycle, and an unguarded walk spins until PHP dies.
 */

require_once __DIR__ . '/config.php';

/**
 * Menu depth cap, in levels. 3 = top-level -> child -> grandchild.
 * The v2 rail renders all three: renderRailMenu() handles the first two and
 * hands a level-2 row with children to renderRailSubGroup() (includes/rail.php).
 * The rail is non-recursive and does NOT read this constant -- its depth stop is
 * structural, so raising the ceiling here needs a matching change there.
 * Enforcement lives in menuAdd.php (create) and menuUpdate_AJAX.php (move).
 */
if (!defined('MENU_MAX_DEPTH')) define('MENU_MAX_DEPTH', 3);

/**
 * Depth of $pId measured from the root: a top-level row is 0. Returns null if
 * the parent chain is cyclic or implausibly long.
 */
function menuDepth($authConn, int $pId): ?int {
    $depth = 0;
    $seen  = [];
    $cur   = $pId;
    while ($cur > 0) {
        if (isset($seen[$cur])) return null;
        $seen[$cur] = true;
        $stmt = mysqli_prepare($authConn, "SELECT p_parent_id FROM menus WHERE p_id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $cur);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        // No row = the id does not exist. Returning a depth here would make a
        // bogus parent look top-level, and the child would land in a $tree
        // bucket no renderer ever reads -- invisible, with no error anywhere.
        if (!$row) return null;
        $cur = (int)$row['p_parent_id'];
        if ($cur > 0) $depth++;
        if ($depth > 64) return null;
    }
    return $depth;
}

/** True when $candidate is $itemId itself or sits inside $itemId's subtree. */
function menuIsDescendant($authConn, int $candidate, int $itemId): bool {
    $cur  = $candidate;
    $seen = [];
    while ($cur > 0) {
        if ($cur === $itemId) return true;
        if (isset($seen[$cur])) return true;   // already cyclic: treat as unsafe
        $seen[$cur] = true;
        $stmt = mysqli_prepare($authConn, "SELECT p_parent_id FROM menus WHERE p_id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $cur);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$row) return false;
        $cur = (int)$row['p_parent_id'];
    }
    return false;
}

/** Height of $rootId's subtree: 0 for a leaf, 1 if it has children, etc. */
function menuSubtreeHeight($authConn, int $rootId): int {
    $height   = 0;
    $seen     = [$rootId => true];
    $frontier = [$rootId];
    while (!empty($frontier)) {
        $ph    = implode(',', array_fill(0, count($frontier), '?'));
        $types = str_repeat('i', count($frontier));
        $stmt  = mysqli_prepare($authConn, "SELECT p_id FROM menus WHERE p_parent_id IN ($ph)");
        mysqli_stmt_bind_param($stmt, $types, ...$frontier);
        mysqli_stmt_execute($stmt);
        $res  = mysqli_stmt_get_result($stmt);
        $next = [];
        while ($row = mysqli_fetch_assoc($res)) {
            $pid = (int)$row['p_id'];
            if (isset($seen[$pid])) continue;   // cycle guard
            $seen[$pid] = true;
            $next[] = $pid;
        }
        mysqli_stmt_close($stmt);
        if (!empty($next)) $height++;
        $frontier = $next;
    }
    return $height;
}

/**
 * Every ancestor of $pid, nearest first. Visited-guarded.
 *
 * The nav needs the WHOLE chain granted: fetchMenuTree (header.php) joins
 * role_permissions per row and buckets by p_parent_id, so a row whose parent was
 * not granted lands in a bucket no renderer ever reads. It vanishes, while
 * rolePermissions.php still shows its toggle ticked.
 */
function menuAncestorIds($authConn, int $pid): array {
    $out  = [];
    $seen = [$pid => true];
    $cur  = $pid;
    while ($cur > 0) {
        $stmt = mysqli_prepare($authConn, "SELECT p_parent_id FROM menus WHERE p_id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $cur);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$row) break;
        $cur = (int)$row['p_parent_id'];
        if ($cur <= 0 || isset($seen[$cur])) break;
        $seen[$cur] = true;
        $out[] = $cur;
    }
    return $out;
}

/** $rootId plus every descendant at any depth. Visited-guarded. */
function menuSubtreeIds($authConn, int $rootId): array {
    $all      = [$rootId];
    $seen     = [$rootId => true];
    $frontier = [$rootId];
    while (!empty($frontier)) {
        $ph    = implode(',', array_fill(0, count($frontier), '?'));
        $types = str_repeat('i', count($frontier));
        $stmt  = mysqli_prepare($authConn, "SELECT p_id FROM menus WHERE p_parent_id IN ($ph)");
        mysqli_stmt_bind_param($stmt, $types, ...$frontier);
        mysqli_stmt_execute($stmt);
        $res  = mysqli_stmt_get_result($stmt);
        $next = [];
        while ($row = mysqli_fetch_assoc($res)) {
            $pid = (int)$row['p_id'];
            if (isset($seen[$pid])) continue;
            $seen[$pid] = true;
            $next[] = $pid;
            $all[]  = $pid;
        }
        mysqli_stmt_close($stmt);
        $frontier = $next;
    }
    return $all;
}

/**
 * Menu ids that gate a real PAGE, not just a nav link.
 *
 * Revoking one of these takes away access, not just a shortcut -- and because a
 * revoke cascades to descendants, unticking a top-level menu can remove one
 * without the label you clicked saying so. Role Permissions and Menu Maintenance
 * read this list (through menuGatedIds()) to warn about that and to refuse to
 * nest rows under a gated id.
 *
 * Empty in the starter kit. When a page checks a grant by a fixed p_id (for
 * example a kiosk that asks "does this person hold menu 42?"), add that id here
 * so the admin pages treat it as a gate.
 */
function menuGatedPageIds(): array {
    return [];
}

/**
 * Menu ADDRESSES that gate something real, for gates whose p_id is not known in
 * advance (a migration that takes MAX(p_id)+1 at apply time, say). The page
 * checks the grant by address (userHasMenuAccess()), so the address is the
 * stable name, e.g. 'orders/index.php#delete' for a "may delete orders" grant.
 * Every caller that must not hand a gate out by accident reads menuGatedIds(),
 * which adds the rows at these addresses to menuGatedPageIds().
 *
 * Empty in the starter kit; add an address here when you add such a gate.
 */
function menuGatedAddresses(): array {
    return [];
}

/**
 * The LIKE pattern for an address fragment: escaped (\, %, _) and unanchored on
 * both sides -- the same match userHasMenuAccess() makes, so a gate is found by
 * exactly the rows that grant it, relative or absolute (base-folder prefixed).
 */
function menuAddressLike(string $fragment): string {
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $fragment) . '%';
}

/**
 * Every menu id that gates something: menuGatedPageIds() plus the rows at
 * menuGatedAddresses(). Read once per connection per request. A failed read
 * throws (mysqli strict mode), so a caller never grants a gate it could not see.
 */
function menuGatedIds($authConn): array {
    static $cache = null;
    $cache ??= new \WeakMap();
    if (isset($cache[$authConn])) return $cache[$authConn];
    $ids = menuGatedPageIds();
    foreach (menuGatedAddresses() as $address) {
        $like = menuAddressLike($address);
        $stmt = $authConn->prepare("SELECT p_id FROM menus WHERE p_dynamic_address LIKE ?");
        if ($stmt === false) {
            throw new \RuntimeException('menuGatedIds: could not prepare the gated-address read');
        }
        $stmt->bind_param('s', $like);
        $res = $stmt->execute() ? $stmt->get_result() : false;
        if ($res === false) {
            throw new \RuntimeException('menuGatedIds: could not read the gated addresses');
        }
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int)$row['p_id'];
        }
        $stmt->close();
    }
    $ids = array_values(array_unique($ids));
    $cache[$authConn] = $ids;
    return $ids;
}

/**
 * Why a NEW row may not go under $parentId, as menuMaintenance.php's ?error= code, or null when it may.
 * $parentDepth is menuDepth() of the parent (null = missing row or broken chain); $gatedIds is menuGatedIds().
 * A gated id is never a container (the same rule menuUpdate_AJAX.php applies to a move): a child under it makes
 * rolePermissions.php's upward closure hand out the gate, and rail.php stops drawing the gated page as a link.
 */
function menuParentRefusal(int $parentId, ?int $parentDepth, array $gatedIds): ?string {
    if ($parentId === 0) return null;
    if (in_array($parentId, $gatedIds, true)) return 'gatedparent';
    if ($parentDepth === null || $parentDepth > MENU_MAX_DEPTH - 2) return 'toodeep';
    return null;
}

/**
 * Drops a page's own permission rows from a menu tree (rows keyed by p_parent_id, as header.php's fetchMenuTree() builds
 * it). A permission row is a child whose address is its parent page's address plus a '#fragment', such as
 * orders/index.php#delete under orders/index.php: a grant the page checks, not a place to go. Left in, it would make
 * the page a folder that could not be clicked ("Orders >" opening "Delete orders" ...). A row under a '#' folder is a
 * real entry and stays, and so does a row whose parent is not in the tree. Addresses are compared with the HUB_BASE
 * folder stripped, so a relative and a base-prefixed address name the same page.
 * Only the drawn menu changes: rolePermissions.php and menuMaintenance.php read the menus table themselves.
 *
 * @param array<int, list<array<string,mixed>>> $tree
 * @return array<int, list<array<string,mixed>>>
 */
function menuHidePagePermissionRows(array $tree): array {
    $base = ltrim(HUB_BASE, '/');
    $norm = static fn(string $a): string => ltrim(
        ($base === '' ? trim($a) : preg_replace('#^/?' . preg_quote($base, '#') . '/#', '', trim($a))) ?? '',
        '/'
    );
    $pageOf = [];
    foreach ($tree as $rows) {
        foreach ($rows as $row) {
            $pageOf[(int)$row['p_id']] = $norm((string)($row['p_dynamic_address'] ?? ''));
        }
    }
    foreach ($tree as $parentId => $rows) {
        $page = $pageOf[(int)$parentId] ?? '';
        if ($page === '' || $page === '#') continue;
        $kept = array_values(array_filter($rows, static function (array $row) use ($norm, $page): bool {
            $address = $norm((string)($row['p_dynamic_address'] ?? ''));
            $hash = strpos($address, '#');
            return !($hash !== false && $hash > 0 && $hash < strlen($address) - 1 && substr($address, 0, $hash) === $page);
        }));
        if ($kept === []) {
            unset($tree[$parentId]);
        } else {
            $tree[$parentId] = $kept;
        }
    }
    return $tree;
}
