<?php
/**
 * Role Permissions (administrators only): which menus each role may see. Every toggle
 * saves at once; the page posts JSON back to this file (X-Requested-With), handled
 * before any HTML output. Administrator roles see everything and are not edited here.
 */
require_once __DIR__ . '/includes/require_login.inc.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json');

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) $input = [];

    // Send X-CSRF-Token: require_login.inc.php's central gate reads only that header and the
    // csrf_token form field, so in the default CSRF_MODE=enforce a token that is only in the
    // JSON body is refused before this line. The body token is a fallback for CSRF_MODE=report only.
    require_once __DIR__ . '/includes/csrf.php';
    csrf_check($input['csrf_token'] ?? null);

    require_once __DIR__ . '/includes/dbh.inc.php';
    require_once __DIR__ . '/includes/menu_tree.inc.php';
    require_once __DIR__ . '/includes/require_admin.inc.php';

    // Impersonation-aware: while an admin is viewing as someone, $_SESSION['userId']
    // is the other person, and the page's own gate (header.php) asks about the REAL
    // user. hubRequireAdminJson() asks the same way, so the toggles the page draws work.
    hubRequireAdminJson($authConn);
    $action = $input['action'] ?? '';
    $roleId = intval($input['role_id'] ?? 0);

    // Verify not admin role
    $roleCheck = mysqli_query($authConn, "SELECT is_admin FROM roles WHERE role_id = $roleId");
    $roleData = mysqli_fetch_assoc($roleCheck);
    if ($roleData && $roleData['is_admin'] == 1) {
        echo json_encode(['success' => false, 'error' => 'Cannot modify admin role permissions']);
        exit;
    }

    if ($action === 'toggle') {
        $pId = intval($input['p_id'] ?? 0);
        $checked = !empty($input['checked']);
        if ($pId <= 0) { echo json_encode(['success' => false, 'error' => 'Invalid menu id']); exit; }

        // The chain is closed HERE, in one transaction, not by the browser firing a
        // request per ancestor: a partial write would leave a broken chain behind a
        // whole-looking page -- the grant looks applied and the user still cannot see it.
        //
        // Grant closes BOTH ways. Upward, because the rail needs every ancestor granted
        // or the row lands in a $tree bucket no renderer reads. Downward, because a
        // granted folder with no granted children is not an empty dropdown -- the rail
        // shows it as a plain link, and a folder with a real address then turns up in
        // search as a destination.
        //
        // The gated ids (menuGatedIds: rows that a page checks access by) are EXCLUDED
        // from the downward pass: ticking a folder must not silently hand out a gate
        // inside it. Gates are ticked deliberately, one at a time; ticking a gated row
        // itself still grants it.
        // Revoke closes downward only: descendants left granted under a revoked parent
        // would be orphans again.
        $ids = $checked
            ? array_merge(
                  [$pId],
                  menuAncestorIds($authConn, $pId),
                  array_diff(menuSubtreeIds($authConn, $pId), menuGatedIds($authConn))
              )
            : menuSubtreeIds($authConn, $pId);
        $ids = array_values(array_unique(array_map('intval', $ids)));

        // A revoke that cascades onto a gated id removes ACCESS, not just a link, and
        // the row the admin clicked does not say so -- unticking a folder would take the
        // gates inside it too. Ask once, naming them. Ordinary links cascade silently.
        if (!$checked && empty($input['confirmed'])) {
            $gated = array_values(array_intersect($ids, menuGatedIds($authConn)));
            $gated = array_values(array_diff($gated, [$pId]));   // the clicked row is not a surprise
            if ($gated) {
                // Only warn about pages this role actually holds -- naming ones it never
                // had is a false alarm, and false alarms teach admins to click through.
                $ph  = implode(',', array_fill(0, count($gated), '?'));
                $st  = mysqli_prepare($authConn,
                        "SELECT m.p_title FROM menus m
                          JOIN role_permissions rp ON rp.p_id = m.p_id AND rp.role_id = ?
                         WHERE m.p_id IN ($ph) ORDER BY m.p_title");
                mysqli_stmt_bind_param($st, 'i' . str_repeat('i', count($gated)), $roleId, ...$gated);
                mysqli_stmt_execute($st);
                $res = mysqli_stmt_get_result($st);
                $names = [];
                while ($row = mysqli_fetch_assoc($res)) { $names[] = $row['p_title']; }
                mysqli_stmt_close($st);
                echo json_encode(['success' => false, 'needs_confirm' => true, 'gated' => $names]);
                exit;
            }
        }

        mysqli_begin_transaction($authConn);
        try {
            $ph    = implode(',', array_fill(0, count($ids), '?'));
            $types = str_repeat('i', count($ids));
            if ($checked) {
                $sql = "INSERT IGNORE INTO role_permissions (role_id, p_id) VALUES "
                     . implode(',', array_fill(0, count($ids), '(?,?)'));
                $args = [];
                foreach ($ids as $id) { $args[] = $roleId; $args[] = $id; }
                $stmt = mysqli_prepare($authConn, $sql);
                mysqli_stmt_bind_param($stmt, str_repeat('ii', count($ids)), ...$args);
            } else {
                $stmt = mysqli_prepare($authConn, "DELETE FROM role_permissions WHERE role_id = ? AND p_id IN ($ph)");
                mysqli_stmt_bind_param($stmt, 'i' . $types, $roleId, ...$ids);
            }
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            mysqli_commit($authConn);
        } catch (\Throwable $e) {
            mysqli_rollback($authConn);
            echo json_encode(['success' => false, 'error' => 'Save failed']);
            exit;
        }

        // Hand back what actually changed so the UI syncs from the server's answer
        // rather than guessing and issuing more requests.
        echo json_encode(['success' => true, 'checked' => $checked, 'affected' => $ids]);
        exit;
    }

    if ($action === 'grant_all') {
        // Transactional: unwrapped, a failed INSERT after the DELETE left the role
        // with zero permissions rather than the ones it started with.
        mysqli_begin_transaction($authConn);
        try {
            $del = mysqli_prepare($authConn, "DELETE FROM role_permissions WHERE role_id = ?");
            mysqli_stmt_bind_param($del, 'i', $roleId);
            mysqli_stmt_execute($del);
            mysqli_stmt_close($del);
            $ins = mysqli_prepare($authConn, "INSERT INTO role_permissions (role_id, p_id) SELECT ?, p_id FROM menus");
            mysqli_stmt_bind_param($ins, 'i', $roleId);
            mysqli_stmt_execute($ins);
            mysqli_stmt_close($ins);
            mysqli_commit($authConn);
        } catch (\Throwable $e) {
            mysqli_rollback($authConn);
            echo json_encode(['success' => false, 'error' => 'Grant all failed']);
            exit;
        }
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'revoke_all') {
        $ok = mysqli_query($authConn, "DELETE FROM role_permissions WHERE role_id = $roleId");
        echo json_encode(['success' => (bool)$ok]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Invalid action']);
    exit;
}

require __DIR__ . '/header.php';
require_once __DIR__ . '/includes/csrf.php';

// $isAdmin comes from header.php and resolves to the REAL user while an admin is viewing as someone.
if (empty($isAdmin)) {
    echo '<div class="max-w-4xl mx-auto px-4 py-8"><div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">Access denied. Admin privileges required.</div></div>';
    require __DIR__ . '/footer.php';
    exit();
}

// Get selected role
$selectedRoleId = isset($_GET['role_id']) ? intval($_GET['role_id']) : 0;

// Get all roles
$rolesQuery = "SELECT * FROM roles ORDER BY is_admin DESC, role_name";
$rolesResult = mysqli_query($authConn, $rolesQuery);
$roles = [];
if ($rolesResult) {
    while ($row = mysqli_fetch_assoc($rolesResult)) {
        $roles[] = $row;
    }
}

// If no role selected, pick the first non-admin role
if ($selectedRoleId === 0) {
    foreach ($roles as $role) {
        if ($role['is_admin'] == 0) {
            $selectedRoleId = $role['role_id'];
            break;
        }
    }
}

// Get selected role details
$selectedRole = null;
foreach ($roles as $role) {
    if ($role['role_id'] == $selectedRoleId) {
        $selectedRole = $role;
        break;
    }
}

// Build menu tree, indexed by parent_id
$menusByParent = [];
$totalMenuItems = 0;
$menusResult = mysqli_query($authConn, "SELECT * FROM menus ORDER BY p_parent_id, p_order");
if ($menusResult) {
    while ($menu = mysqli_fetch_assoc($menusResult)) {
        $menusByParent[(int)$menu['p_parent_id']][] = $menu;
        $totalMenuItems++;
    }
}

// Current grants for the selected role, keyed by p_id
$currentPerms = [];
if ($selectedRoleId > 0 && $selectedRole && $selectedRole['is_admin'] == 0) {
    $permsResult = mysqli_query($authConn, "SELECT p_id FROM role_permissions WHERE role_id = $selectedRoleId");
    if ($permsResult) {
        while ($perm = mysqli_fetch_assoc($permsResult)) {
            $currentPerms[(int)$perm['p_id']] = true;
        }
    }
}
$grantedCount = count($currentPerms);

// Users who hold the selected role (left-column card). Soft-deleted users
// are excluded — they can't log in, so listing them just confuses audits.
$roleMembers = [];
if ($selectedRoleId > 0) {
    $memStmt = mysqli_prepare($authConn,
        "SELECT u.idUsers, u.uidUsers, u.emailUsers
           FROM user_roles ur
           INNER JOIN users u ON u.idUsers = ur.user_id
          WHERE ur.role_id = ? AND u.deleted_at IS NULL
          ORDER BY u.uidUsers");
    mysqli_stmt_bind_param($memStmt, 'i', $selectedRoleId);
    mysqli_stmt_execute($memStmt);
    $memRes = mysqli_stmt_get_result($memStmt);
    while ($m = mysqli_fetch_assoc($memRes)) {
        $roleMembers[] = $m;
    }
}

// Recursive permission row renderer
function renderPermissionRow($menu, $menusByParent, $currentPerms, $level) {
    $pid = (int)$menu['p_id'];
    $children = $menusByParent[$pid] ?? [];
    $hasChildren = !empty($children);
    $checked = isset($currentPerms[$pid]);
    $padLeft = 24 + ($level * 32); // px
    $titleClass = ($level === 0)
        ? 'font-medium text-gray-800'
        : 'text-gray-700';
    $rowBg = ($level === 0) ? 'bg-gray-50/50' : 'hover:bg-gray-50';
    ?>
    <div class="menu-group" data-p-id="<?= $pid ?>">
        <div class="py-2.5 pr-6 flex items-center gap-4 <?= $rowBg ?> transition-colors" style="padding-left: <?= $padLeft ?>px">
            <label class="relative inline-flex items-center cursor-pointer">
                <input type="checkbox"
                       class="sr-only peer menu-toggle"
                       data-p-id="<?= $pid ?>"
                       <?= $checked ? 'checked' : '' ?>
                       onchange="togglePermission(this)">
                <div class="w-9 h-5 bg-gray-300 peer-checked:bg-primary rounded-full after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-full"></div>
            </label>
            <span class="<?= $titleClass ?> flex-1"><?= htmlspecialchars($menu['p_title']) ?></span>
            <?php if (!$hasChildren && !empty($menu['p_dynamic_address']) && $menu['p_dynamic_address'] !== '#'): ?>
                <span class="text-xs text-gray-300"><?= htmlspecialchars($menu['p_dynamic_address']) ?></span>
            <?php endif; ?>
        </div>
        <?php foreach ($children as $child) {
            renderPermissionRow($child, $menusByParent, $currentPerms, $level + 1);
        } ?>
    </div>
    <?php
}
?>

<!-- Toast notification -->
<div id="toast" class="fixed top-4 right-4 z-50 hidden transition-all duration-300 transform translate-x-full">
    <div class="flex items-center gap-3 px-4 py-3 rounded-lg shadow-lg text-white min-w-[280px]" id="toastInner">
        <span id="toastIcon"></span>
        <span id="toastText" class="text-sm font-medium"></span>
    </div>
</div>

<div class="max-w-6xl mx-auto px-4 py-8">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">Role Permissions</h1>
            <p class="text-gray-500 mt-1">Toggle menu access — changes save automatically</p>
        </div>
        <a href="<?= htmlspecialchars(hub_url('rolesMaintenance.php')) ?>" class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-4 py-2 rounded-lg font-medium transition-colors">
            &larr; Manage Roles
        </a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">

        <!-- Role Selector -->
        <div class="lg:col-span-1">
            <div class="bg-white rounded-xl shadow-md overflow-hidden sticky top-4">
                <div class="px-5 py-4 bg-gray-50 border-b">
                    <h2 class="text-sm font-semibold text-gray-600 uppercase tracking-wider">Select Role</h2>
                </div>
                <div class="divide-y divide-gray-100">
                    <?php foreach ($roles as $role): ?>
                        <a href="?role_id=<?= (int)$role['role_id'] ?>"
                           class="block px-5 py-3 transition-colors <?= $role['role_id'] == $selectedRoleId ? 'bg-primary/10 border-l-4 border-primary' : 'hover:bg-gray-50 border-l-4 border-transparent' ?>">
                            <div class="flex items-center justify-between">
                                <span class="font-medium <?= $role['role_id'] == $selectedRoleId ? 'text-primary' : 'text-gray-700' ?>"><?= htmlspecialchars($role['role_name']) ?></span>
                                <?php if ($role['is_admin']): ?>
                                    <span class="px-2 py-0.5 text-xs bg-red-100 text-red-600 rounded-full">All</span>
                                <?php endif; ?>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>

                <!-- Users holding the selected role -->
                <?php if ($selectedRole): ?>
                <div class="px-5 py-4 bg-gray-50 border-b border-t">
                    <h2 class="text-sm font-semibold text-gray-600 uppercase tracking-wider">
                        Users in <?= htmlspecialchars($selectedRole['role_name']) ?>
                        <span class="ml-1 text-gray-400 font-normal">(<?= count($roleMembers) ?>)</span>
                    </h2>
                </div>
                <div class="divide-y divide-gray-100 max-h-80 overflow-y-auto">
                    <?php if (empty($roleMembers)): ?>
                        <div class="px-5 py-4 text-sm text-gray-400 italic">No users have this role.</div>
                    <?php else: foreach ($roleMembers as $m): ?>
                        <div class="px-5 py-2.5 flex items-center gap-3">
                            <div class="w-7 h-7 rounded-full bg-primary/10 text-primary flex items-center justify-center text-xs font-bold flex-shrink-0">
                                <?= htmlspecialchars(strtoupper(substr($m['uidUsers'], 0, 1))) ?>
                            </div>
                            <div class="min-w-0">
                                <div class="text-sm font-medium text-gray-700 truncate"><?= htmlspecialchars($m['uidUsers']) ?></div>
                                <?php if (!empty($m['emailUsers'])): ?>
                                    <div class="text-xs text-gray-400 truncate"><?= htmlspecialchars($m['emailUsers']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Permissions Panel -->
        <div class="lg:col-span-3">
            <?php if ($selectedRole): ?>
                <div class="bg-white rounded-xl shadow-md overflow-hidden">
                    <!-- Header -->
                    <div class="px-6 py-4 bg-gray-50 border-b flex items-center justify-between">
                        <div>
                            <h2 class="text-lg font-semibold text-gray-800"><?= htmlspecialchars($selectedRole['role_name']) ?></h2>
                            <?php if ($selectedRole['role_description']): ?>
                                <p class="text-sm text-gray-500"><?= htmlspecialchars($selectedRole['role_description']) ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if (!$selectedRole['is_admin']): ?>
                            <div class="flex items-center gap-3">
                                <span class="text-sm text-gray-500" id="permCount"><?= $grantedCount ?> / <?= $totalMenuItems ?></span>
                                <button onclick="bulkPermission('grant_all')"
                                        class="px-3 py-1.5 bg-green-500 hover:bg-green-600 text-white text-xs font-medium rounded-lg transition-colors">
                                    Grant All
                                </button>
                                <button onclick="bulkPermission('revoke_all')"
                                        class="px-3 py-1.5 bg-gray-200 hover:bg-red-100 text-gray-600 hover:text-red-600 text-xs font-medium rounded-lg transition-colors">
                                    Revoke All
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($selectedRole['is_admin']): ?>
                        <div class="px-6 py-8 text-center">
                            <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-3">
                                <svg class="w-6 h-6 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                                </svg>
                            </div>
                            <p class="text-gray-600 font-medium">Admin roles have full access to all menus.</p>
                            <p class="text-sm text-gray-400 mt-1">No configuration needed.</p>
                        </div>
                    <?php else: ?>
                        <div class="divide-y divide-gray-100">
                            <?php foreach (($menusByParent[0] ?? []) as $topMenu) {
                                renderPermissionRow($topMenu, $menusByParent, $currentPerms, 0);
                            } ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="bg-white rounded-xl shadow-md p-8 text-center text-gray-400">
                    Select a role to manage its permissions.
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
const ROLE_ID = <?= (int)$selectedRoleId ?>;
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
const PERMS_URL = <?= json_encode(hub_url('rolePermissions.php'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;

function showToast(message, type = 'success') {
    const toast = document.getElementById('toast');
    const inner = document.getElementById('toastInner');
    const icon = document.getElementById('toastIcon');
    const text = document.getElementById('toastText');

    inner.className = 'flex items-center gap-3 px-4 py-3 rounded-lg shadow-lg text-white min-w-[280px] ' +
        (type === 'success' ? 'bg-green-600' : 'bg-red-600');
    icon.innerHTML = type === 'success'
        ? '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>'
        : '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>';
    text.textContent = message;

    toast.classList.remove('hidden');
    requestAnimationFrame(() => toast.classList.remove('translate-x-full'));

    setTimeout(() => {
        toast.classList.add('translate-x-full');
        setTimeout(() => toast.classList.add('hidden'), 300);
    }, 2000);
}

function togglePermission(checkbox) {
    // One request. The server closes the chain -- ancestors on grant, descendants on
    // revoke -- inside a transaction, and returns every p_id it touched.
    saveToggle(parseInt(checkbox.dataset.pId), checkbox.checked);
}

function saveToggle(pId, checked, confirmed) {
    fetch(PERMS_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': CSRF_TOKEN },
        body: JSON.stringify({
            action: 'toggle',
            role_id: ROLE_ID,
            p_id: pId,
            checked: checked,
            confirmed: !!confirmed,
            csrf_token: CSRF_TOKEN
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.needs_confirm) {
            // Removing this menu also removes access to a page, not just a link.
            var list = (data.gated || []).join(', ');
            if (confirm('This also removes access to these pages, not just their menu links: ' + list + '. Continue?')) {
                saveToggle(pId, checked, true);
            } else {
                var back = document.querySelector('.menu-toggle[data-p-id="' + pId + '"]');
                if (back) back.checked = true;
                updatePermCount();
            }
            return;
        }
        if (!data.success) {
            // Put the checkbox back: leaving it in the state the user clicked would
            // show a permission that was never saved.
            const cb = document.querySelector('.menu-toggle[data-p-id="' + pId + '"]');
            if (cb) cb.checked = !checked;
            updatePermCount();
            showToast(data.error || 'Failed to save', 'error');
            return;
        }
        (data.affected || []).forEach(function (id) {
            const cb = document.querySelector('.menu-toggle[data-p-id="' + id + '"]');
            if (cb) cb.checked = !!data.checked;
        });
        updatePermCount();
    })
    .catch(() => {
        const cb = document.querySelector('.menu-toggle[data-p-id="' + pId + '"]');
        if (cb) cb.checked = !checked;
        updatePermCount();
        showToast('Failed to save', 'error');
    });
}

function bulkPermission(action) {
    if (action === 'revoke_all' && !confirm('Revoke all permissions from this role?')) return;

    fetch(PERMS_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': CSRF_TOKEN },
        body: JSON.stringify({ action: action, role_id: ROLE_ID, csrf_token: CSRF_TOKEN })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const checked = (action === 'grant_all');
            document.querySelectorAll('.menu-toggle').forEach(cb => cb.checked = checked);
            updatePermCount();
            showToast(checked ? 'All permissions granted' : 'All permissions revoked');
        } else {
            showToast(data.error || 'Failed', 'error');
        }
    })
    .catch(() => showToast('Request failed', 'error'));
}

function updatePermCount() {
    const all = document.querySelectorAll('.menu-toggle');
    const checked = document.querySelectorAll('.menu-toggle:checked');
    const counter = document.getElementById('permCount');
    if (counter) counter.textContent = checked.length + ' / ' + all.length;
}
</script>

<?php require __DIR__ . '/footer.php'; ?>
