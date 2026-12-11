<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/icons.php';
/**
 * Left nav rail. Draws the $menuTree header.php builds with fetchMenuTree().
 * Top-level parents -> collapsible groups; their children -> items. Single
 * top-level links (no children) render under a leading "Quick" group, and the
 * user's pinned Favorites render in a section above everything.
 *
 * Item mark: an admin-chosen icon (menus.icon) via the shared registry
 * (icons.php), falling back to the keyword heuristic, then a lettered monogram.
 * Each item carries a star to pin/unpin it from Favorites (fav_toggle.php).
 *
 * Compact groups: a user who can see only a few items in a top-level group gets
 * that group's sub-group items drawn straight under it, without the sub-group
 * headings, so light users stay one click from their pages. Admins viewing every
 * row keep the full structure (header.php passes $compactSmallGroups = false).
 *
 * Counts: $GLOBALS['dsRailCounts'] maps a menu address (trimmed) to an open count
 * (fill it before header.php draws the rail, e.g. the number of items waiting on a
 * work-queue page). An item with a count above 0 shows it after its label, and
 * each group and sub-group button the sum of its items' counts. With the map empty
 * or missing, not one byte of the rail changes.
 */
if (!defined('RAIL_COMPACT_MAX_ITEMS')) {
    define('RAIL_COMPACT_MAX_ITEMS', 8);
}
if (!function_exists('renderRailMenu')) {

    /** Items a group shows, counting the items inside its sub-groups. */
    function railGroupLeafCount(array $children, array $tree) {
        $count = 0;
        foreach ($children as $child) {
            $grandChildren = $tree[(int)$child['p_id']] ?? [];
            $count += !empty($grandChildren) ? count($grandChildren) : 1;
        }
        return $count;
    }

    function railShouldFlatten($leafCount, $compactSmallGroups) {
        return $compactSmallGroups && $leafCount <= RAIL_COMPACT_MAX_ITEMS;
    }

    /** The open count of one item, by its trimmed address in $GLOBALS['dsRailCounts']; 0 when it has none. */
    function railItemCount($m) {
        $n = (int)($GLOBALS['dsRailCounts'][trim((string)($m['p_dynamic_address'] ?? ''))] ?? 0);
        return $n > 0 ? $n : 0;
    }

    /** The sum of the counts of the items a group shows, the items inside its sub-groups included. */
    function railCountSum(array $rows, array $tree) {
        $sum = 0;
        foreach ($rows as $row) {
            $children = $tree[(int)$row['p_id']] ?? [];
            $sum += !empty($children) ? railCountSum($children, $tree) : railItemCount($row);
        }
        return $sum;
    }

    /** The count badge; nothing at all for 0, so a rail with no counts is the rail as it always was. */
    function railCountBadge($n) {
        return $n > 0 ? '<span class="ds-rail-count">' . (int)$n . '</span>' : '';
    }

    /** A placeholder address ('#', '', '0' or '/'): a folder's, never a page of its own. */
    function railIsPlaceholder(array $row) {
        $addr = trim((string)($row['p_dynamic_address'] ?? ''));
        return $addr === '' || $addr === '#' || $addr === '0' || $addr === '/';
    }

    /**
     * True when the row is a page, or has a page somewhere under it. A folder with no page
     * under it is left out of the rail at every level: drawn as an item, its placeholder
     * address would resolve to hub_url('#'), an entry that leads home.
     */
    function railHasPage(array $row, array $tree) {
        $children = $tree[(int)$row['p_id']] ?? [];
        if (empty($children)) return !railIsPlaceholder($row);
        foreach ($children as $child) {
            if (railHasPage($child, $tree)) return true;
        }
        return false;
    }

    function railItemIsActive($m) {
        // Match the FULL page path (query string ignored), not just the filename — many
        // menu items point to a ".../index.php", so a filename-only match lit every one of
        // them whenever you were on any index.php page.
        // An address with a fragment (settings.php#colors) opens one part of a shared
        // page. The server never receives the fragment, so it cannot tell which of those
        // items is open; marking none beats lighting all of them.
        $fragment = parse_url((string)$m['p_dynamic_address'], PHP_URL_FRAGMENT);
        if ($fragment !== null && $fragment !== false && $fragment !== '') return false;
        // A permission row (orders/index.php?can=release, "Release an order") names an action on a page, not a page
        // of its own: on that page it would light up beside the page's own item. Never active, like a fragment.
        $query = parse_url((string)$m['p_dynamic_address'], PHP_URL_QUERY);
        if (is_string($query) && $query !== '') {
            parse_str($query, $params);
            if (array_key_exists('can', $params)) return false;
        }
        $itemPath = rtrim(parse_url(makeAbsolutePath($m['p_dynamic_address']), PHP_URL_PATH) ?: '', '/');
        $selfPath = rtrim(parse_url($_SERVER['PHP_SELF'] ?? '', PHP_URL_PATH) ?: '', '/');
        return ($itemPath !== '' && $itemPath !== rtrim(hub_url(''), '/') && $itemPath === $selfPath);
    }

    /**
     * The user's pinned favorites as full menu rows, filtered to menus they can
     * currently see (present in $tree), in the order the user arranged them.
     */
    function fetchUserFavorites($authConn, $userId, $tree) {
        $visible = [];
        foreach ($tree as $rows) {
            foreach ($rows as $r) { $visible[(int)$r['p_id']] = true; }
        }
        $sql = "SELECT m.p_id, m.p_title, m.p_dynamic_address, m.open_new_tab, m.icon
                FROM user_menu_favorites f INNER JOIN menus m ON m.p_id = f.p_id
                WHERE f.user_id = ? ORDER BY f.sort_order, f.created_at, f.p_id";
        $stmt = mysqli_prepare($authConn, $sql);
        if (!$stmt) return [];
        $uid = (int)$userId;
        mysqli_stmt_bind_param($stmt, 'i', $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = [];
        while ($row = mysqli_fetch_assoc($res)) {
            if (isset($visible[(int)$row['p_id']])) { $out[] = $row; }
        }
        mysqli_stmt_close($stmt);
        return $out;
    }

    function renderRailMenu($tree, $favRows = [], $parentId = 0, $compactSmallGroups = false) {
        $favSet = [];
        foreach ($favRows as $f) { $favSet[(int)$f['p_id']] = true; }

        // Favorites section, pinned at the very top.
        if ($parentId === 0) {
            echo '<div class="ds-rail-section ds-fav-section" data-group="__fav">';
            echo '<button type="button" class="ds-rail-group" onclick="dsToggleGroup(this)">';
            echo '<svg class="ds-fav-mark" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l2.9 6.3 6.9.6-5.2 4.6 1.6 6.8L12 17.3 5.8 20.9l1.6-6.8L2.2 8.9l6.9-.6z"/></svg>';
            echo '<span>Favorites</span>';
            echo '<svg class="ds-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 9l6 6 6-6"/></svg>';
            echo '</button>';
            echo '<div class="ds-rail-items" id="ds-fav-items">';
            foreach ($favRows as $m) { renderRailItem($m, $favSet, true); }
            echo '</div>';
            echo '<div class="ds-fav-empty"' . (!empty($favRows) ? ' style="display:none"' : '') . '>Hover a menu item and tap the star to pin it here.</div>';
            echo '</div>';
        }

        if (empty($tree[$parentId])) return;

        $singles = [];
        foreach ($tree[$parentId] as $top) {
            if (!empty($tree[(int)$top['p_id']])) continue;
            // A container granted without any of its children has no list to open.
            // Its address is a placeholder, and makeAbsolutePath('#') resolves to
            // hub_url('#') -- so rendering it in "Quick" would make a link that
            // navigates home (a dead "Admin" entry). Skip it; a childless row with
            // a REAL address is a genuine quick link and stays.
            if (railIsPlaceholder($top)) continue;
            $singles[] = $top;
        }
        if ($singles) {
            echo '<div class="ds-rail-section ds-pinned">';
            echo '<div class="ds-rail-group ds-rail-group-static">Quick</div>';
            echo '<div class="ds-rail-items">';
            foreach ($singles as $m) { renderRailItem($m, $favSet); }
            echo '</div></div>';
        }

        foreach ($tree[$parentId] as $top) {
            if (empty($tree[(int)$top['p_id']])) continue;
            if (!railHasPage($top, $tree)) continue;   // only empty folders under it
            $children = $tree[(int)$top['p_id']];
            $collapsed = ' ds-collapsed';   // always start collapsed; opening a group lasts only until reload
            $slug = preg_replace('/[^a-z0-9]+/i', '-', $top['p_title']);
            echo '<div class="ds-rail-section' . $collapsed . '" data-group="' . htmlspecialchars($slug) . '">';
            echo '<button type="button" class="ds-rail-group" onclick="dsToggleGroup(this)">';
            echo '<span>' . htmlspecialchars($top['p_title']) . '</span>';
            echo railCountBadge(railCountSum($children, $tree));
            echo '<svg class="ds-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 9l6 6 6-6"/></svg>';
            echo '</button>';
            echo '<div class="ds-rail-items">';
            $flatten = railShouldFlatten(railGroupLeafCount($children, $tree), $compactSmallGroups);
            foreach ($children as $child) {
                // An empty folder (no page under it) is left out, as at the top level.
                if (!railHasPage($child, $tree)) continue;
                // A level-2 row that has children of its own becomes a sub-group
                // toggle. Before this, renderRailItem drew it as an ordinary link
                // and its children were never rendered at all -- and since a
                // container's p_dynamic_address is '#', makeAbsolutePath() turned
                // it into hub_url('#'), a rail entry that navigated home.
                $grandChildren = $tree[(int)$child['p_id']] ?? [];
                if (!empty($grandChildren) && $flatten) {
                    foreach ($grandChildren as $grandChild) {
                        if (!railIsPlaceholder($grandChild)) renderRailItem($grandChild, $favSet);
                    }
                } elseif (!empty($grandChildren)) {
                    renderRailSubGroup($child, $grandChildren, $favSet);
                } else {
                    renderRailItem($child, $favSet);
                }
            }
            echo '</div></div>';
        }
    }

    /**
     * Third level: a level-2 container plus its children, as a nested accordion.
     * A fly-out is not an option here -- .ds-rail-nav has overflow-y:auto, which
     * makes overflow-x compute to auto as well, so a side panel would raise a
     * scrollbar rather than escape; and in the mobile drawer .ds-rail carries a
     * transform, which captures position:fixed descendants too.
     *
     * Deliberately NOT reusing .ds-collapsed / .ds-chev: those are descendant
     * selectors, so an outer group's collapsed state would rotate this chevron.
     *
     * Depth stops here, matching MENU_MAX_DEPTH (menuUpdate_AJAX.php), which
     * refuses any move that would nest a fourth level.
     */
    function renderRailSubGroup($m, $children, $favSet = []) {
        $title = trim($m['p_title']);
        $slug  = preg_replace('/[^a-z0-9]+/i', '-', $title);
        $iconName = !empty($m['icon']) ? $m['icon'] : dsIconNameForTitle($title);
        $icon = dsIconSvg($iconName);
        // Open when the current page lives inside, so a deep item doesn't leave
        // you looking at a collapsed row with no cue that you're in it.
        $open = false;
        foreach ($children as $c) { if (railItemIsActive($c)) { $open = true; break; } }
        echo '<div class="ds-rail-subsection' . ($open ? '' : ' ds-subcollapsed') . '" data-subgroup="' . htmlspecialchars($slug) . '">';
        echo '<button type="button" class="ds-rail-subgroup" onclick="dsToggleSub(this)"'
           . ' aria-expanded="' . ($open ? 'true' : 'false') . '" title="' . htmlspecialchars($title) . '">';
        if ($icon !== null) {
            echo '<span class="ds-rail-ico ds-rail-ico-svg">' . $icon . '</span>';
        } else {
            $initial = function_exists('mb_substr')
                ? mb_strtoupper(mb_substr($title, 0, 1))
                : strtoupper(substr($title, 0, 1));
            echo '<span class="ds-rail-ico">' . htmlspecialchars($initial) . '</span>';
        }
        echo '<span class="ds-rail-lbl">' . htmlspecialchars($title) . '</span>';
        echo railCountBadge(railCountSum($children, []));
        echo '<svg class="ds-subchev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 9l6 6 6-6"/></svg>';
        echo '</button>';
        echo '<div class="ds-rail-subitems">';
        foreach ($children as $child) {
            // Level 3 is the deepest, so a placeholder here is an empty folder: leave it out.
            if (!railIsPlaceholder($child)) renderRailItem($child, $favSet);
        }
        echo '</div></div>';
    }

    function renderRailItem($m, $favSet = [], $inFav = false) {
        $pid = (int)$m['p_id'];
        $url = makeAbsolutePath($m['p_dynamic_address']);
        $newTab = !empty($m['open_new_tab']) ? ' target="_blank" rel="noopener noreferrer"' : '';
        $active = railItemIsActive($m) ? ' active' : '';
        $title = trim($m['p_title']);
        $iconName = !empty($m['icon']) ? $m['icon'] : dsIconNameForTitle($title);
        $icon = dsIconSvg($iconName);
        $isFav = isset($favSet[$pid]);
        $drag = $inFav ? ' draggable="true"' : '';
        echo '<a href="' . htmlspecialchars($url) . '"' . $newTab . ' class="ds-rail-item' . $active . '" data-pid="' . $pid . '"' . $drag . ' title="' . htmlspecialchars($title) . '">';
        if ($icon !== null) {
            echo '<span class="ds-rail-ico ds-rail-ico-svg">' . $icon . '</span>';
        } else {
            $initial = function_exists('mb_substr')
                ? mb_strtoupper(mb_substr($title, 0, 1))
                : strtoupper(substr($title, 0, 1));
            echo '<span class="ds-rail-ico">' . htmlspecialchars($initial) . '</span>';
        }
        echo '<span class="ds-rail-lbl">' . htmlspecialchars($title) . '</span>';
        echo railCountBadge(railItemCount($m));
        echo '<button type="button" class="ds-star' . ($isFav ? ' on' : '') . '" data-pid="' . $pid . '"'
            . ' title="' . ($isFav ? 'Unpin from Favorites' : 'Pin to Favorites') . '"'
            . ' onclick="dsToggleFav(event, ' . $pid . ')" aria-label="Toggle favorite">'
            . '<svg viewBox="0 0 24 24"><path d="M12 2l2.9 6.3 6.9.6-5.2 4.6 1.6 6.8L12 17.3 5.8 20.9l1.6-6.8L2.2 8.9l6.9-.6z"/></svg>'
            . '</button>';
        echo '</a>';
    }
}
?>
