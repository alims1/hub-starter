<?php
/**
 * Menu Maintenance (administrators only): add, rename, reorder, move and delete the menu rows
 * the rail is drawn from. Adding and deleting post to menuAdd.php; the rest goes through
 * menuUpdate_AJAX.php. Who may see a row is set on rolePermissions.php.
 */
require_once __DIR__ . '/includes/require_login.inc.php';
require __DIR__ . '/header.php';
require_once __DIR__ . '/includes/icons.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/menu_tree.inc.php';

// Admin-only: this screen re-parents and deletes menu rows, and menus.p_id is
// what role_permissions grants hang off. $isAdmin comes from header.php and
// already resolves to the REAL user when an admin is impersonating.
if (empty($isAdmin)) {
    echo '<div class="max-w-4xl mx-auto px-4 py-8"><div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">Access denied. Admin privileges required.</div></div>';
    require __DIR__ . '/footer.php';
    exit();
}

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';
?>

<!-- Saving Indicator -->
<div id="savingIndicator" class="fixed top-4 right-4 bg-indigo-600 text-white px-4 py-2 rounded-lg shadow-lg z-50 hidden">
    <span class="flex items-center gap-2">
        <svg class="animate-spin h-4 w-4" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <span id="savingText">Saving...</span>
    </span>
</div>

<div class="w-full px-4 py-8">
    <div class="bg-white rounded-2xl shadow-xl p-8">
        <!-- Header -->
        <div class="text-center mb-8">
            <div class="w-16 h-16 bg-indigo-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"/>
                </svg>
            </div>
            <h1 class="text-2xl font-bold text-gray-800">Menu Management</h1>
            <p class="text-gray-500 mt-2">Create and manage navigation menus</p>
        </div>

        <!-- Success/Error Messages -->
        <?php if ($success === 'added'): ?>
            <div class="bg-green-50 border border-green-200 rounded-lg p-4 mb-6 flex items-center gap-3">
                <svg class="w-5 h-5 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                <span class="text-green-700">Menu item added successfully!</span>
            </div>
        <?php endif; ?>

        <?php if ($success === 'deleted'): ?>
            <div class="bg-green-50 border border-green-200 rounded-lg p-4 mb-6 flex items-center gap-3">
                <svg class="w-5 h-5 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                <span class="text-green-700">Menu item deleted successfully!</span>
            </div>
        <?php endif; ?>

        <?php if ($success === 'edited'): ?>
            <div class="bg-green-50 border border-green-200 rounded-lg p-4 mb-6 flex items-center gap-3">
                <svg class="w-5 h-5 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                <span class="text-green-700">Menu item updated successfully!</span>
            </div>
        <?php endif; ?>

        <?php if ($error === 'emptyfields'): ?>
            <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6 flex items-center gap-3">
                <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span class="text-red-700">Please fill in all required fields!</span>
            </div>
        <?php endif; ?>

        <?php if ($error === 'toodeep' || $error === 'gatedparent' || $error === 'dberror' || $error === 'notadmin'): ?>
            <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6 flex items-center gap-3">
                <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span class="text-red-700"><?php
                    echo $error === 'toodeep'  ? 'That parent is already at the deepest level — menus nest ' . MENU_MAX_DEPTH . ' levels.'
                       : ($error === 'gatedparent' ? 'That menu gates page access and cannot contain other menus. Nothing was added.'
                       : ($error === 'notadmin' ? 'Admin privileges are required to change menus.'
                       : 'Could not save the menu. Nothing was changed.'));
                ?></span>
            </div>
        <?php endif; ?>

        <!-- Add New Menu Section -->
        <div class="mb-8">
            <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
                <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                </svg>
                Add New Menu Item
            </h2>

            <form action="<?= htmlspecialchars(hub_url('menuAdd.php')) ?>" method="post" class="bg-gray-50 rounded-lg p-6 space-y-4">
                <?= csrf_field() ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <!-- Menu Title -->
                    <div>
                        <label for="menuTitle" class="block text-sm font-medium text-gray-700 mb-1">Menu Title *</label>
                        <input
                            type="text"
                            id="menuTitle"
                            name="menuTitle"
                            placeholder="e.g., Reports"
                            required
                            class="w-full px-4 py-2 rounded-lg border border-gray-300 focus:ring-2 focus:ring-indigo-500 focus:border-transparent"
                        >
                    </div>

                    <!-- Parent Menu -->
                    <div>
                        <label for="parentMenu" class="block text-sm font-medium text-gray-700 mb-1">Parent Menu</label>
                        <select
                            id="parentMenu"
                            name="parentMenu"
                            class="w-full px-4 py-2 rounded-lg border border-gray-300 focus:ring-2 focus:ring-indigo-500 focus:border-transparent"
                        >
                            <option value="0">-- Top Level Menu --</option>
                            <?php
                            // Offer the whole tree, not just top-level rows. Anything at
                            // depth MENU_MAX_DEPTH-1 is omitted: it cannot take a child
                            // without breaching the ceiling, and menuAdd.php refuses it
                            // server-side anyway.
                            $pickRes = mysqli_query($authConn, "SELECT p_id, p_parent_id, p_title FROM menus ORDER BY p_parent_id, p_order");
                            $pickByParent = [];
                            while ($r = mysqli_fetch_assoc($pickRes)) { $pickByParent[(int)$r['p_parent_id']][] = $r; }
                            $gatedIds = menuGatedIds($authConn);   // gated pages and gated addresses: never containers
                            $emitParentOptions = function ($parentId, $level) use (&$emitParentOptions, $pickByParent, $gatedIds) {
                                if ($level > MENU_MAX_DEPTH - 2) return;   // deeper rows cannot be parents
                                foreach ($pickByParent[$parentId] ?? [] as $row) {
                                    if (in_array((int)$row['p_id'], $gatedIds, true)) continue;  // a gated page is not a container
                                    echo '<option value="' . (int)$row['p_id'] . '">'
                                       . str_repeat('&nbsp;&nbsp;&nbsp;', $level)
                                       . ($level > 0 ? '&#8627; ' : '')
                                       . htmlspecialchars($row['p_title']) . '</option>';
                                    $emitParentOptions((int)$row['p_id'], $level + 1);
                                }
                            };
                            $emitParentOptions(0, 0);
                            ?>
                        </select>
                        <p class="text-xs text-gray-500 mt-1">Leave as "Top Level" to create a new dropdown menu</p>
                    </div>
                </div>

                <!-- Link URL -->
                <div>
                    <label for="menuLink" class="block text-sm font-medium text-gray-700 mb-1">Link URL</label>
                    <input
                        type="text"
                        id="menuLink"
                        name="menuLink"
                        placeholder="e.g., reports/sales.php or # for dropdown parent"
                        class="w-full px-4 py-2 rounded-lg border border-gray-300 focus:ring-2 focus:ring-indigo-500 focus:border-transparent"
                    >
                    <p class="text-xs text-gray-500 mt-1">Use # for dropdown parents, or enter the page path (e.g., reports/sales.php)</p>
                </div>

                <!-- Open in New Tab -->
                <div class="flex items-center gap-2">
                    <input
                        type="checkbox"
                        id="openNewTab"
                        name="openNewTab"
                        value="1"
                        class="w-4 h-4 text-indigo-600 rounded focus:ring-indigo-500"
                    >
                    <label for="openNewTab" class="text-sm text-gray-700">Open in new tab (for external links)</label>
                </div>

                <!-- Search keywords -->
                <div>
                    <label for="menuKeywords" class="block text-sm font-medium text-gray-700 mb-1">Search keywords <span class="text-gray-400 font-normal">(optional)</span></label>
                    <input
                        type="text"
                        id="menuKeywords"
                        name="menuKeywords"
                        maxlength="255"
                        placeholder="e.g., figures numbers"
                        class="w-full px-4 py-2 rounded-lg border border-gray-300 focus:ring-2 focus:ring-indigo-500 focus:border-transparent"
                    >
                    <p class="text-xs text-gray-500 mt-1">Extra words the Ctrl+K search matches for this item: synonyms, other spellings.</p>
                </div>

                <!-- Icon (rail) -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Icon <span class="text-gray-400 font-normal">(shown in the rail)</span></label>
                    <div class="flex items-center gap-3">
                        <span id="addIconPreview" class="icon-prev w-8 h-8 flex items-center justify-center text-gray-600 border border-gray-300 rounded-lg"></span>
                        <button type="button" onclick="openIconPicker('addIconInput','addIconPreview')" class="px-3 py-1.5 text-sm border border-gray-300 rounded-lg hover:bg-gray-100">Choose icon…</button>
                        <input type="hidden" name="menuIcon" id="addIconInput" value="">
                    </div>
                    <p class="text-xs text-gray-500 mt-1">Optional — if blank, the rail auto-picks one from the title.</p>
                </div>

                <button
                    type="submit"
                    name="addMenu"
                    class="bg-indigo-500 hover:bg-indigo-600 text-white px-6 py-2 rounded-lg font-medium transition"
                >
                    Add Menu Item
                </button>
            </form>
        </div>

        <!-- Current Menu Structure -->
        <div>
            <h2 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
                <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>
                </svg>
                Current Menu Structure
            </h2>

            <?php
            // Build the full menu tree in one query, indexed by parent_id
            $menusByParent = [];
            $allMenusResult = mysqli_query($authConn, "SELECT * FROM menus ORDER BY p_parent_id, p_order");
            while ($row = mysqli_fetch_assoc($allMenusResult)) {
                $menusByParent[(int)$row['p_parent_id']][] = $row;
            }
            $topMenus = $menusByParent[0] ?? [];

            // Legal "Move under…" destinations, precomputed per row from the tree we
            // already loaded. Dragging a row from one end of a long page to the other
            // is miserable, so every row gets a dropdown -- not just top-level ones.
            $menuHeight = function ($pid) use (&$menuHeight, $menusByParent) {
                $h = 0;
                foreach ($menusByParent[$pid] ?? [] as $c) { $h = max($h, 1 + $menuHeight((int)$c['p_id'])); }
                return $h;
            };
            $menuDescendants = function ($pid) use (&$menuDescendants, $menusByParent) {
                $out = [];
                foreach ($menusByParent[$pid] ?? [] as $c) {
                    $out[(int)$c['p_id']] = true;
                    $out += $menuDescendants((int)$c['p_id']);
                }
                return $out;
            };
            $menuFlat = [];
            $flattenMenus = function ($parentId, $depth) use (&$flattenMenus, $menusByParent, &$menuFlat) {
                foreach ($menusByParent[$parentId] ?? [] as $r) {
                    $menuFlat[] = ['p_id' => (int)$r['p_id'], 'title' => $r['p_title'], 'depth' => $depth];
                    $flattenMenus((int)$r['p_id'], $depth + 1);
                }
            };
            $flattenMenus(0, 0);

            $moveOptions = [];
            foreach ($menuFlat as $row) {
                $pidX    = $row['p_id'];
                $heightX = $menuHeight($pidX);
                $descX   = $menuDescendants($pidX);
                $parentX = 0;
                foreach ($menusByParent as $par => $kids) {
                    foreach ($kids as $k) { if ((int)$k['p_id'] === $pidX) { $parentX = (int)$par; break 2; } }
                }
                $html = '';
                // Promotion to top level: only if the subtree still fits.
                if ($parentX !== 0 && $heightX <= MENU_MAX_DEPTH - 1) {
                    $html .= '<option value="0">— Top level —</option>';
                }
                foreach ($menuFlat as $dest) {
                    if ($dest['p_id'] === $pidX || isset($descX[$dest['p_id']])) continue;  // self / own subtree
                    if ($dest['p_id'] === $parentX) continue;                                // already there
                    if ($dest['depth'] + 1 + $heightX > MENU_MAX_DEPTH - 1) continue;        // would breach the cap
                    if (in_array($dest['p_id'], menuGatedIds($authConn), true)) continue;    // a gated page is not a container
                    $html .= '<option value="' . $dest['p_id'] . '">'
                           . str_repeat('&nbsp;&nbsp;', $dest['depth'])
                           . ($dest['depth'] > 0 ? '&#8627; ' : '')
                           . htmlspecialchars($dest['title']) . '</option>';
                }
                $moveOptions[$pidX] = $html;
            }

            // Recursive renderer. Top-level rows get the bordered card look; nested
            // rows are indented progressively. Every parent renders a .subList
            // container (even when empty) so SortableJS has a drop target.
            function renderMenuItem($menu, $menusByParent, $level, $topMenus, $moveOptions = []) {
                global $authConn;   // menuGatedIds() below (read once per request)
                $pid = (int)$menu['p_id'];
                $children = $menusByParent[$pid] ?? [];
                $hasChildren = !empty($children);
                $isTopLevel = ($level === 0);
                // Position among siblings (for the up/down move arrows). Siblings are
                // already ordered by p_order in $menusByParent.
                $siblings = $menusByParent[(int)$menu['p_parent_id']] ?? [];
                $sibCount = count($siblings);
                $isFirst  = $sibCount > 0 && (int)$siblings[0]['p_id'] === $pid;
                $isLast   = $sibCount > 0 && (int)$siblings[$sibCount - 1]['p_id'] === $pid;
                $pOrderV  = (int)$menu['p_order'];
                $pParentV = (int)$menu['p_parent_id'];
                $wrapperClass = $isTopLevel
                    ? 'border border-gray-200 rounded-lg overflow-hidden sortable-item'
                    : 'sortable-item';
                $displayClass = $isTopLevel ? 'bg-gray-100' : 'hover:bg-gray-50';
                $titleClass   = $isTopLevel ? 'font-semibold text-gray-700 menu-title' : 'text-gray-600 menu-title';
                $indent       = $level * 20;
                ?>
                <div class="<?= $wrapperClass ?>" data-p-id="<?= $pid ?>" id="menu-<?= $pid ?>">
                    <div class="menu-display <?= $displayClass ?> px-4 py-3 flex items-center justify-between" id="display-<?= $pid ?>">
                        <div class="flex items-center gap-3" style="padding-left: <?= $indent ?>px">
                            <div class="drag-handle cursor-grab active:cursor-grabbing p-1 text-gray-400 hover:text-indigo-500" title="Drag to reorder">
                                <svg class="<?= $isTopLevel ? 'w-5 h-5' : 'w-4 h-4' ?>" viewBox="0 0 20 20" fill="currentColor">
                                    <circle cx="7" cy="4" r="1.5"/><circle cx="13" cy="4" r="1.5"/>
                                    <circle cx="7" cy="10" r="1.5"/><circle cx="13" cy="10" r="1.5"/>
                                    <circle cx="7" cy="16" r="1.5"/><circle cx="13" cy="16" r="1.5"/>
                                </svg>
                            </div>
                            <span class="text-xs font-mono text-gray-400 border border-gray-200 rounded px-1 leading-5"
                                  title="Level <?= $level + 1 ?> of <?= MENU_MAX_DEPTH ?>">L<?= $level + 1 ?></span>
                            <span class="menu-icon-display"><?= dsIconSvg($menu['icon'] ?: dsIconNameForTitle($menu['p_title'])) ?></span>
                            <span class="<?= $titleClass ?>"><?= htmlspecialchars($menu['p_title']) ?></span>
                            <?php if ($hasChildren): ?>
                                <span class="text-xs text-gray-500 bg-gray-100 rounded-full px-2 leading-5"
                                      title="<?= count($children) ?> item<?= count($children) === 1 ? '' : 's' ?> under this menu"><?= count($children) ?></span>
                            <?php endif; ?>
                            <span class="text-xs text-gray-400 menu-link"><?= htmlspecialchars($menu['p_dynamic_address'] ?: 'No link') ?></span>
                        </div>
                        <div class="flex items-center gap-2">
                            <?php if ($sibCount > 1): ?>
                                <div class="flex flex-col -space-y-1" title="Reorder">
                                    <button type="button" onclick="moveMenu(<?= $pid ?>, <?= $pOrderV ?>, <?= $pParentV ?>, 'up')"
                                            <?= $isFirst ? 'disabled' : '' ?>
                                            class="p-0.5 text-gray-400 hover:text-indigo-600 <?= $isFirst ? 'opacity-30 cursor-not-allowed' : '' ?>" title="Move up">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 15l7-7 7 7"/></svg>
                                    </button>
                                    <button type="button" onclick="moveMenu(<?= $pid ?>, <?= $pOrderV ?>, <?= $pParentV ?>, 'down')"
                                            <?= $isLast ? 'disabled' : '' ?>
                                            class="p-0.5 text-gray-400 hover:text-indigo-600 <?= $isLast ? 'opacity-30 cursor-not-allowed' : '' ?>" title="Move down">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($moveOptions[$pid])): ?>
                                <select onchange="moveUnder(<?= $pid ?>, <?= $pParentV ?>, this)"
                                        class="text-xs border border-gray-300 rounded px-1 py-0.5 text-gray-600 bg-white hover:border-indigo-400"
                                        title="Move this menu somewhere else — no dragging required">
                                    <option value="">Move under…</option>
                                    <?= $moveOptions[$pid] ?>
                                </select>
                            <?php endif; ?>
                            <button onclick="showEditForm(<?= $pid ?>)" class="text-indigo-500 hover:text-indigo-700 text-sm">Edit</button>
                            <?php
                                // Delete cascades role_permissions for the whole subtree; if that
                                // subtree holds a page-gating id, say so by name -- the revoke
                                // cascade warns, and delete is strictly more destructive.
                                $gatedInSub = [];
                                $stack = [$pid];
                                while ($stack) {
                                    $cur = array_pop($stack);
                                    if (in_array($cur, menuGatedIds($authConn), true)) {
                                        foreach ($menusByParent as $kids) foreach ($kids as $k) {
                                            if ((int)$k['p_id'] === $cur) { $gatedInSub[] = $k['p_title']; break 2; }
                                        }
                                    }
                                    foreach ($menusByParent[$cur] ?? [] as $c) { $stack[] = (int)$c['p_id']; }
                                }
                            ?>
                            <button type="button"
                                    onclick="deleteMenu(<?= $pid ?>, <?= $hasChildren ? 'true' : 'false' ?>, <?= htmlspecialchars(json_encode(array_values($gatedInSub)), ENT_QUOTES) ?>)"
                                    class="text-red-500 hover:text-red-700 text-sm">Delete</button>
                        </div>
                    </div>

                    <div class="menu-edit bg-indigo-50 px-4 py-3 hidden" id="edit-<?= $pid ?>">
                        <div class="flex flex-wrap items-center gap-3" style="padding-left: <?= $indent + 24 ?>px">
                            <input type="text" class="edit-title px-3 py-1 rounded border border-gray-300 focus:ring-2 focus:ring-indigo-500 focus:border-transparent text-sm"
                                   value="<?= htmlspecialchars($menu['p_title']) ?>" placeholder="Title">
                            <input type="text" class="edit-link px-3 py-1 rounded border border-gray-300 focus:ring-2 focus:ring-indigo-500 focus:border-transparent text-sm flex-1"
                                   value="<?= htmlspecialchars($menu['p_dynamic_address']) ?>" placeholder="Link URL (e.g., # or page.php)">
                            <?php if (!$hasChildren): /* containers are never search destinations, so keywords on them can match nothing */ ?>
                            <input type="text" class="edit-keywords px-3 py-1 rounded border border-gray-300 focus:ring-2 focus:ring-indigo-500 focus:border-transparent text-sm"
                                   value="<?= htmlspecialchars($menu['search_keywords'] ?? '') ?>" maxlength="255"
                                   placeholder="Search keywords (synonyms)" title="Extra words Ctrl+K search matches for this item -- synonyms, other spellings">
                            <?php endif; ?>
                            <input type="hidden" class="edit-icon" id="edit-icon-<?= $pid ?>" value="<?= htmlspecialchars($menu['icon'] ?? '') ?>">
                            <button type="button" onclick="openIconPicker('edit-icon-<?= $pid ?>','edit-iconprev-<?= $pid ?>')" class="flex items-center gap-1 bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 px-3 py-1 rounded text-sm">
                                <span id="edit-iconprev-<?= $pid ?>" class="icon-prev"><?= dsIconSvg($menu['icon'] ?: '') ?></span> Icon
                            </button>
                            <button onclick="saveEdit(<?= $pid ?>)" class="bg-indigo-500 hover:bg-indigo-600 text-white px-3 py-1 rounded text-sm">Save</button>
                            <button onclick="cancelEdit(<?= $pid ?>)" class="bg-gray-300 hover:bg-gray-400 text-gray-700 px-3 py-1 rounded text-sm">Cancel</button>
                        </div>
                    </div>

                    <?php if ($hasChildren && $level <= MENU_MAX_DEPTH - 2): ?>
                        <?php /* Only rows that already have children are drop targets.
                                 An empty drop zone under every childless row means that
                                 dragging "onto a folder" lands in one of its leaves' lists
                                 and makes a row a level deeper than meant. Giving
                                 a childless row its first child is the "Move under…"
                                 dropdown's job, which names the destination explicitly. */ ?>
                        <div class="divide-y divide-gray-100 subList" data-parent-id="<?= $pid ?>" data-depth="<?= $level + 1 ?>">
                            <?php foreach ($children as $child) {
                                renderMenuItem($child, $menusByParent, $level + 1, $topMenus, $moveOptions);
                            } ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php
            }
            ?>

            <div id="parentList" class="space-y-3">
                <?php if (empty($topMenus)): ?>
                    <p class="text-gray-500 text-center py-8">No menus created yet. Add your first menu above!</p>
                <?php else: foreach ($topMenus as $menu) {
                    renderMenuItem($menu, $menusByParent, 0, $topMenus, $moveOptions);
                } endif; ?>
            </div>
        </div>

        <!-- Help Section -->
        <div class="mt-8 bg-blue-50 border border-blue-200 rounded-lg p-4">
            <h3 class="font-semibold text-blue-800 mb-2">How Menus Work</h3>
            <ul class="text-sm text-blue-700 space-y-1">
                <li>• <strong>Top Level Menus</strong> appear in the left rail</li>
                <li>• <strong>Sub Menus</strong> appear as dropdowns under their parent</li>
                <li>• Menus may nest <strong><?= MENU_MAX_DEPTH ?> levels</strong> deep. Drag a sub-menu onto another sub-menu to nest it a level further; the deepest level accepts no children.</li>
                <li>• Use <strong>#</strong> as the link for dropdown parents (menus that only contain sub-items)</li>
                <li>• A folder appears in the rail once it has at least one page under it.</li>
                <li>• After adding menus, go to <a href="<?= htmlspecialchars(hub_url('rolePermissions.php')) ?>" class="underline">Role Permissions</a> to assign menu access to roles</li>
            </ul>
        </div>
    </div>
</div>

<!-- Icon Picker (shared modal) -->
<style>
    .icon-prev svg, .icon-choice svg, .menu-icon-display svg { width: 20px; height: 20px; }
    .menu-icon-display { width: 20px; height: 20px; display: inline-flex; align-items: center; justify-content: center; color: #64748b; flex: 0 0 20px; }
    #iconPicker.flex { display: flex; }
</style>
<div id="iconPicker" class="fixed inset-0 bg-black/40 z-[60] hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl p-5 w-full max-w-lg max-h-[80vh] overflow-auto" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between mb-3">
            <h3 class="font-semibold text-gray-800">Choose an icon</h3>
            <button type="button" onclick="closeIconPicker()" class="text-gray-400 hover:text-gray-700 text-2xl leading-none">&times;</button>
        </div>
        <div class="grid grid-cols-6 gap-2">
            <button type="button" onclick="pickIcon('')" class="icon-choice flex flex-col items-center gap-1 p-2 rounded-lg hover:bg-indigo-50" title="No icon">
                <span class="w-6 h-6 flex items-center justify-center text-gray-300">&mdash;</span>
                <span class="text-[9px] text-gray-400">none</span>
            </button>
            <?php foreach (dsIconNames() as $nm): ?>
            <button type="button" onclick="pickIcon('<?= $nm ?>')" class="icon-choice flex flex-col items-center gap-1 p-2 rounded-lg hover:bg-indigo-50 text-gray-700" title="<?= htmlspecialchars($nm) ?>">
                <span class="w-6 h-6 flex items-center justify-center"><?= dsIconSvg($nm) ?></span>
                <span class="text-[9px] text-gray-500 truncate w-full text-center"><?= htmlspecialchars($nm) ?></span>
            </button>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<script>
// CSRF token for every write on this page (menuAdd.php + menuUpdate_AJAX.php).
const MENU_CSRF = <?= json_encode(csrf_token()) ?>;
const MENU_ADD_URL = <?= json_encode(hub_url('menuAdd.php'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
const MENU_AJAX_URL = <?= json_encode(hub_url('menuUpdate_AJAX.php'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;

// Delete posts a form rather than following a link: the handler cascades through
// the whole subtree, so it must not be reachable by a prefetcher or scanner.
function deleteMenu(pId, hasChildren, gatedNames) {
    var msg = 'Delete this menu' + (hasChildren ? ' and all its sub-menus' : '') + '?';
    if (gatedNames && gatedNames.length) {
        msg += ' This also removes access to these pages, not just their menu links: ' + gatedNames.join(', ') + '.';
    }
    if (!confirm(msg)) return;
    const f = document.createElement('form');
    f.method = 'POST';
    f.action = MENU_ADD_URL;
    [['action','delete'], ['p_id', pId], ['csrf_token', MENU_CSRF]].forEach(function (kv) {
        const i = document.createElement('input');
        i.type = 'hidden'; i.name = kv[0]; i.value = kv[1];
        f.appendChild(i);
    });
    document.body.appendChild(f);
    f.submit();
}
const ICON_SVGS = <?= json_encode(array_combine(dsIconNames(), array_map('dsIconSvg', dsIconNames())), JSON_UNESCAPED_SLASHES) ?>;
let _iconInput = null, _iconPrev = null;
function openIconPicker(inputId, prevId){
    _iconInput = document.getElementById(inputId);
    _iconPrev  = prevId ? document.getElementById(prevId) : null;
    const m = document.getElementById('iconPicker');
    m.classList.remove('hidden'); m.classList.add('flex');
}
function closeIconPicker(){
    const m = document.getElementById('iconPicker');
    m.classList.add('hidden'); m.classList.remove('flex');
}
function pickIcon(name){
    if (_iconInput) _iconInput.value = name;
    if (_iconPrev)  _iconPrev.innerHTML = name ? (ICON_SVGS[name] || '') : '';
    closeIconPicker();
}
document.getElementById('iconPicker').addEventListener('click', function(e){ if (e.target === this) closeIconPicker(); });
</script>
<script src="<?= htmlspecialchars(hub_url('assets/lib/sortablejs/1.15.6/Sortable.min.js')) ?>"></script>
<style>
    .sortable-ghost { opacity: 0.4; }
    .sortable-chosen { box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
    .sortable-drag { opacity: 0.9; }
</style>
<script>
// Show edit form and hide display
function showEditForm(pId) {
    const displayEl = document.getElementById('display-' + pId);
    const editEl = document.getElementById('edit-' + pId);
    if (displayEl && editEl) {
        displayEl.classList.add('hidden');
        editEl.classList.remove('hidden');
        editEl.querySelector('.edit-title').focus();
    }
}

// Cancel edit and show display
function cancelEdit(pId) {
    const displayEl = document.getElementById('display-' + pId);
    const editEl = document.getElementById('edit-' + pId);
    if (displayEl && editEl) {
        editEl.classList.add('hidden');
        displayEl.classList.remove('hidden');
    }
}

// Save edit via AJAX
function saveEdit(pId) {
    const editEl = document.getElementById('edit-' + pId);
    const displayEl = document.getElementById('display-' + pId);

    const title = editEl.querySelector('.edit-title').value.trim();
    const link = editEl.querySelector('.edit-link').value.trim();
    const iconEl = editEl.querySelector('.edit-icon');
    const icon = iconEl ? iconEl.value : '';
    const kwEl = editEl.querySelector('.edit-keywords');
    const keywords = kwEl ? kwEl.value.trim() : '';

    if (!title) {
        alert('Title is required');
        return;
    }

    showSaving('Saving...');

    const formData = new FormData();
    formData.append('action', 'edit');
    formData.append('p_id', pId);
    formData.append('title', title);
    formData.append('link', link);
    formData.append('icon', icon);
    formData.append('keywords', keywords);

    fetch(MENU_AJAX_URL, {
        method: 'POST',
        headers: { 'X-CSRF-Token': MENU_CSRF, 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            displayEl.querySelector('.menu-title').textContent = title;
            displayEl.querySelector('.menu-link').textContent = link || 'No link';
            const dispIcon = displayEl.querySelector('.menu-icon-display');
            if (dispIcon && icon) dispIcon.innerHTML = ICON_SVGS[icon] || '';

            editEl.classList.add('hidden');
            displayEl.classList.remove('hidden');

            showSaving('Saved!', true);
        } else {
            alert('Error: ' + (data.error || 'Unknown error'));
            hideSaving();
        }
    })
    .catch(error => {
        alert('Error saving: ' + error.message);
        hideSaving();
    });
}

// Save new order after drag-and-drop
function saveSortOrder(container, parentId) {
    const items = container.querySelectorAll(':scope > .sortable-item');
    const order = [];
    items.forEach((item, index) => {
        order.push({ p_id: parseInt(item.dataset.pId), p_order: index + 1 });
    });

    showSaving('Saving order...');

    fetch(MENU_AJAX_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': MENU_CSRF, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'bulk_reorder', parent_id: parentId, order: order })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showSaving('Saved!', true);
        } else {
            alert('Error: ' + (data.error || 'Unknown error'));
            hideSaving();
        }
    })
    .catch(error => {
        alert('Error saving order: ' + error.message);
        hideSaving();
    });
}

// parentList drag handles top-level peer reordering only. Re-parenting is done via
// the "Move under…" dropdown (moveUnder()) rather than drag — a shared SortableJS
// group between parentList and the nested .subLists prevents the top-level drag
// from initiating.
//
// With SortableJS 1.15.6, sharing the group stops BOTH top-level and sub-list drags
// from starting at all. Do not try it without a way to test the drag interaction
// itself -- lint and static checks cannot see it.
// Cross-level moves belong to the dropdown; drag is for ordering within a list.
const parentList = document.getElementById('parentList');
if (parentList) {
    new Sortable(parentList, {
        handle: '.drag-handle',
        draggable: ':scope > .sortable-item',
        animation: 200,
        scroll: true,
        scrollSensitivity: 110,
        scrollSpeed: 18,
        bubbleScroll: true,
        ghostClass: 'sortable-ghost',
        chosenClass: 'sortable-chosen',
        dragClass: 'sortable-drag',
        onEnd: function() {
            saveSortOrder(parentList, 0);
        }
    });
}

// Sub-menu lists share the 'submenus' group so items can move between parents.
document.querySelectorAll('.subList').forEach(function(subList) {
    new Sortable(subList, {
        group: 'submenus',
        handle: '.drag-handle',
        animation: 200,
        scroll: true,
        scrollSensitivity: 110,
        scrollSpeed: 18,
        bubbleScroll: true,
        ghostClass: 'sortable-ghost',
        chosenClass: 'sortable-chosen',
        dragClass: 'sortable-drag',
        emptyInsertThreshold: 20,
        onEnd: function(evt) {
            if (evt.from !== evt.to) {
                // Sub-menu moved between parents
                const movedItem = evt.item;
                const itemId = parseInt(movedItem.dataset.pId);
                const oldParentId = parseInt(evt.from.dataset.parentId);
                const newParentId = parseInt(evt.to.dataset.parentId);

                const newOrder = [];
                evt.to.querySelectorAll(':scope > .sortable-item').forEach(function(item, index) {
                    newOrder.push({ p_id: parseInt(item.dataset.pId), p_order: index + 1 });
                });

                const oldOrder = [];
                evt.from.querySelectorAll(':scope > .sortable-item').forEach(function(item, index) {
                    oldOrder.push({ p_id: parseInt(item.dataset.pId), p_order: index + 1 });
                });

                saveMoveItem(itemId, oldParentId, newParentId, newOrder, oldOrder);
            } else {
                saveSortOrder(evt.to, parseInt(evt.to.dataset.parentId));
            }
        }
    });
});

// "Move under…" dropdown, on every row. Dragging across a long page is painful
// (you have to grab, scroll, drop, repeat), so this is the primary way to
// re-parent; drag still works for nudging things within a list. The server
// re-validates depth and cycles regardless of what the dropdown offered.
function moveUnder(itemId, oldParentId, selectEl) {
    if (selectEl.value === '') return;
    const newParentId = parseInt(selectEl.value, 10);
    const label = selectEl.options[selectEl.selectedIndex].textContent.trim();
    const itemTitle = document.getElementById('menu-' + itemId)?.querySelector('.menu-title')?.textContent?.trim() || 'this menu';

    if (!confirm('Move "' + itemTitle + '" under "' + label + '"?')) {
        selectEl.value = '';
        return;
    }

    const listFor = function (parentId) {
        return parentId === 0
            ? document.getElementById('parentList')
            : document.querySelector('.subList[data-parent-id="' + parentId + '"]');
    };

    // Destination: existing children, then the moved item appended.
    const newOrder = [];
    const target = listFor(newParentId);
    if (target) {
        target.querySelectorAll(':scope > .sortable-item').forEach(function (item) {
            const pid = parseInt(item.dataset.pId, 10);
            if (pid !== itemId) newOrder.push({ p_id: pid, p_order: newOrder.length + 1 });
        });
    }
    newOrder.push({ p_id: itemId, p_order: newOrder.length + 1 });

    // Source: what's left, renumbered to close the gap.
    const oldOrder = [];
    const source = listFor(oldParentId);
    if (source) {
        source.querySelectorAll(':scope > .sortable-item').forEach(function (item) {
            const pid = parseInt(item.dataset.pId, 10);
            if (pid !== itemId) oldOrder.push({ p_id: pid, p_order: oldOrder.length + 1 });
        });
    }

    saveMoveItem(itemId, oldParentId, newParentId, newOrder, oldOrder, true);
}

// Save when a submenu is moved to a different parent
function saveMoveItem(itemId, oldParentId, newParentId, newOrder, oldOrder, reloadOnSuccess = false) {
    showSaving('Moving item...');

    fetch(MENU_AJAX_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': MENU_CSRF, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({
            action: 'move_item',
            item_id: itemId,
            old_parent_id: oldParentId,
            new_parent_id: newParentId,
            new_order: newOrder,
            old_order: oldOrder
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            if (reloadOnSuccess) {
                location.reload();
            } else {
                showSaving('Saved!', true);
            }
        } else {
            alert('Error: ' + (data.error || 'Unknown error'));
            location.reload();
        }
    })
    .catch(error => {
        alert('Error moving item: ' + error.message);
        location.reload();
    });
}

// Move a menu item up/down one slot among its siblings (uses the existing 'reorder' swap).
function moveMenu(pId, pOrder, parentId, direction) {
    showSaving('Moving…');
    const params = new URLSearchParams();
    params.append('action', 'reorder');
    params.append('p_id', pId);
    params.append('p_order', pOrder);
    params.append('p_parent_id', parentId);
    params.append('direction', direction);
    fetch(MENU_AJAX_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': MENU_CSRF, 'X-Requested-With': 'XMLHttpRequest' },
        body: params.toString()
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            hideSaving();
            // Hitting the top/bottom edge is harmless; only surface real errors.
            if (data.error && data.error.indexOf('further') === -1) {
                alert('Error: ' + data.error);
            }
        }
    })
    .catch(err => { hideSaving(); alert('Error moving item: ' + err.message); });
}

// Show saving indicator
function showSaving(text, autoHide = false) {
    const indicator = document.getElementById('savingIndicator');
    const textEl = document.getElementById('savingText');

    textEl.textContent = text;
    indicator.classList.remove('hidden');

    if (autoHide) {
        setTimeout(hideSaving, 1500);
    }
}

// Hide saving indicator
function hideSaving() {
    document.getElementById('savingIndicator').classList.add('hidden');
}
</script>

<?php
require __DIR__ . '/footer.php';
?>
