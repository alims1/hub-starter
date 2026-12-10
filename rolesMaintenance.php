<?php
/**
 * Roles Maintenance (administrators only): create and delete roles, and give users roles.
 * The page's buttons post JSON back to this file (X-Requested-With), handled before any
 * HTML output.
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
    require_once __DIR__ . '/includes/require_admin.inc.php';
    // The REAL user while an administrator is viewing as someone else, as header.php asks.
    hubRequireAdminJson($authConn);

    $action = $input['action'] ?? '';

    if ($action === 'add_role') {
        $roleName = trim((string)($input['role_name'] ?? ''));
        $roleDesc = trim((string)($input['role_description'] ?? ''));
        $isAdminRole = !empty($input['is_admin_role']) ? 1 : 0;

        if ($roleName === '') {
            echo json_encode(['success' => false, 'error' => 'Role name is required']);
            exit;
        }

        try {
            $insertStmt = mysqli_prepare($authConn, "INSERT INTO roles (role_name, role_description, is_admin) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($insertStmt, "ssi", $roleName, $roleDesc, $isAdminRole);
            mysqli_stmt_execute($insertStmt);
            echo json_encode(['success' => true, 'role_id' => mysqli_insert_id($authConn)]);
            mysqli_stmt_close($insertStmt);
        } catch (\mysqli_sql_exception $e) {
            echo json_encode(['success' => false, 'error' => 'Failed to create role. Name may already exist.']);
        }
        exit;
    }

    if ($action === 'delete_role') {
        $roleId = intval($input['role_id'] ?? 0);

        $countStmt = mysqli_prepare($authConn, "SELECT COUNT(*) as cnt FROM user_roles WHERE role_id = ?");
        mysqli_stmt_bind_param($countStmt, "i", $roleId);
        mysqli_stmt_execute($countStmt);
        $countResult = mysqli_stmt_get_result($countStmt);
        $countRow = mysqli_fetch_assoc($countResult);

        if ($countRow['cnt'] > 0) {
            echo json_encode(['success' => false, 'error' => "Cannot delete: {$countRow['cnt']} user(s) still assigned"]);
            exit;
        }

        $delPermsStmt = mysqli_prepare($authConn, "DELETE FROM role_permissions WHERE role_id = ?");
        mysqli_stmt_bind_param($delPermsStmt, "i", $roleId);
        mysqli_stmt_execute($delPermsStmt);

        $delRoleStmt = mysqli_prepare($authConn, "DELETE FROM roles WHERE role_id = ?");
        mysqli_stmt_bind_param($delRoleStmt, "i", $roleId);
        if (mysqli_stmt_execute($delRoleStmt)) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to delete role']);
        }
        exit;
    }

    if ($action === 'assign_role') {
        $userId = intval($input['user_id'] ?? 0);
        $roleId = intval($input['role_id'] ?? 0);

        $checkStmt = mysqli_prepare($authConn, "SELECT 1 FROM user_roles WHERE user_id = ? AND role_id = ?");
        mysqli_stmt_bind_param($checkStmt, "ii", $userId, $roleId);
        mysqli_stmt_execute($checkStmt);
        mysqli_stmt_store_result($checkStmt);

        if (mysqli_stmt_num_rows($checkStmt) > 0) {
            echo json_encode(['success' => false, 'error' => 'User already has this role']);
            exit;
        }

        try {
            $insertStmt = mysqli_prepare($authConn, "INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)");
            mysqli_stmt_bind_param($insertStmt, "ii", $userId, $roleId);
            mysqli_stmt_execute($insertStmt);
            echo json_encode(['success' => true]);
        } catch (\mysqli_sql_exception $e) {
            echo json_encode(['success' => false, 'error' => 'Failed to assign role']);
        }
        exit;
    }

    if ($action === 'remove_role') {
        $userId = intval($input['user_id'] ?? 0);
        $roleId = intval($input['role_id'] ?? 0);

        $deleteStmt = mysqli_prepare($authConn, "DELETE FROM user_roles WHERE user_id = ? AND role_id = ?");
        mysqli_stmt_bind_param($deleteStmt, "ii", $userId, $roleId);
        if (mysqli_stmt_execute($deleteStmt)) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to remove role']);
        }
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

/** A PHP value as a JavaScript literal that is safe inside an HTML attribute. */
$jsAttr = static fn ($v): string => htmlspecialchars(json_encode($v, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES);

// Get all roles with user counts
$rolesQuery = "SELECT r.*, COUNT(ur.user_id) as user_count
               FROM roles r
               LEFT JOIN user_roles ur ON r.role_id = ur.role_id
               GROUP BY r.role_id
               ORDER BY r.is_admin DESC, r.role_name";
$rolesResult = mysqli_query($authConn, $rolesQuery);
$roles = [];
if ($rolesResult) {
    while ($row = mysqli_fetch_assoc($rolesResult)) {
        $roles[] = $row;
    }
}

// Get all active users with their roles
$usersQuery = "
    SELECT u.idUsers, u.uidUsers, u.emailUsers,
           GROUP_CONCAT(r.role_name ORDER BY r.is_admin DESC, r.role_id SEPARATOR ', ') as roles,
           GROUP_CONCAT(r.role_id ORDER BY r.is_admin DESC, r.role_id) as role_ids,
           MAX(r.is_admin) as is_admin
    FROM users u
    LEFT JOIN user_roles ur ON u.idUsers = ur.user_id
    LEFT JOIN roles r ON ur.role_id = r.role_id
    WHERE u.deleted_at IS NULL
    GROUP BY u.idUsers, u.uidUsers, u.emailUsers
    ORDER BY u.uidUsers";
$usersResult = mysqli_query($authConn, $usersQuery);
$users = [];
if ($usersResult) {
    while ($row = mysqli_fetch_assoc($usersResult)) {
        $users[] = $row;
    }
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
            <h1 class="text-3xl font-bold text-gray-800">Roles Management</h1>
            <p class="text-gray-500 mt-1">Create roles and assign them to users</p>
        </div>
        <div class="flex gap-3">
            <a href="<?= htmlspecialchars(hub_url('userManagement.php')) ?>" class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-4 py-2 rounded-lg font-medium transition-colors">
                User Management
            </a>
            <a href="<?= htmlspecialchars(hub_url('rolePermissions.php')) ?>" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded-lg font-medium transition-colors">
                Role Permissions &rarr;
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

        <!-- Roles Panel -->
        <div class="lg:col-span-1">
            <div class="bg-white rounded-xl shadow-md overflow-hidden">
                <div class="px-6 py-4 bg-gray-50 border-b">
                    <h2 class="text-lg font-semibold text-gray-800">Roles</h2>
                </div>

                <div id="rolesList" class="divide-y divide-gray-100">
                    <?php foreach ($roles as $role): ?>
                    <div class="px-6 py-4 flex items-center justify-between group" id="role-<?= (int)$role['role_id'] ?>">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="font-medium text-gray-800"><?= htmlspecialchars($role['role_name']) ?></span>
                                <?php if ($role['is_admin']): ?>
                                    <span class="px-2 py-0.5 text-xs bg-red-100 text-red-700 rounded-full">Admin</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($role['role_description']): ?>
                                <p class="text-sm text-gray-500 truncate"><?= htmlspecialchars($role['role_description']) ?></p>
                            <?php endif; ?>
                            <span class="text-xs text-gray-400"><?= (int)$role['user_count'] ?> user<?= $role['user_count'] != 1 ? 's' : '' ?></span>
                        </div>
                        <button onclick="deleteRole(<?= (int)$role['role_id'] ?>, <?= $jsAttr($role['role_name']) ?>, <?= (int)$role['user_count'] ?>)"
                                class="text-gray-300 hover:text-red-500 opacity-0 group-hover:opacity-100 transition-all p-1" title="Delete role">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                            </svg>
                        </button>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Add Role Form -->
                <div class="px-6 py-4 bg-gray-50 border-t">
                    <form id="addRoleForm" onsubmit="return addRole(event)">
                        <div class="space-y-3">
                            <input type="text" name="role_name" id="roleName" placeholder="New role name" required maxlength="100"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                            <input type="text" name="role_description" id="roleDesc" placeholder="Description (optional)" maxlength="500"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary focus:border-transparent">
                            <label class="flex items-center gap-2">
                                <input type="checkbox" name="is_admin_role" id="isAdminRole" class="rounded text-primary">
                                <span class="text-xs text-gray-600">Admin privileges (full menu access)</span>
                            </label>
                            <button type="submit" class="w-full bg-primary hover:bg-primary-dark text-white py-2 px-4 rounded-lg text-sm font-medium transition-colors">
                                Add Role
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- User Assignments Panel -->
        <div class="lg:col-span-2">
            <div class="bg-white rounded-xl shadow-md overflow-hidden">
                <div class="px-6 py-4 bg-gray-50 border-b">
                    <h2 class="text-lg font-semibold text-gray-800">User Assignments</h2>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="border-b border-gray-100">
                                <th class="px-6 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">User</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Roles</th>
                                <th class="px-6 py-3 text-right text-xs font-semibold text-gray-500 uppercase tracking-wider">Assign</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <?php foreach ($users as $user):
                                $uid = (int)$user['idUsers'];
                            ?>
                            <tr class="hover:bg-gray-50" id="user-row-<?= $uid ?>">
                                <td class="px-6 py-4">
                                    <div class="font-medium text-gray-800"><?= htmlspecialchars($user['uidUsers']) ?></div>
                                    <div class="text-xs text-gray-400"><?= htmlspecialchars($user['emailUsers']) ?></div>
                                </td>
                                <td class="px-6 py-4" id="user-roles-<?= $uid ?>">
                                    <?php if ($user['roles']): ?>
                                        <?php
                                        $roleNames = explode(', ', $user['roles']);
                                        $roleIdList = explode(',', $user['role_ids']);
                                        foreach ($roleNames as $idx => $roleName):
                                            $rid = isset($roleIdList[$idx]) ? intval($roleIdList[$idx]) : 0;
                                            $isAdminRole = false;
                                            foreach ($roles as $r) {
                                                if ($r['role_id'] == $rid && $r['is_admin']) $isAdminRole = true;
                                            }
                                        ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-1 text-xs rounded-full mb-1 <?= $isAdminRole ? 'bg-red-100 text-red-700' : 'bg-blue-100 text-blue-700' ?>">
                                                <?= htmlspecialchars($roleName) ?>
                                                <button onclick="removeRole(<?= $uid ?>, <?= $rid ?>, <?= $jsAttr($user['uidUsers']) ?>, <?= $jsAttr($roleName) ?>)"
                                                        class="hover:text-red-900 ml-0.5" title="Remove role">&times;</button>
                                            </span>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span class="text-gray-300 text-sm">No roles</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        <select id="role-select-<?= $uid ?>" class="text-sm border border-gray-200 rounded-lg px-2 py-1.5 focus:ring-2 focus:ring-primary focus:border-transparent">
                                            <?php foreach ($roles as $role): ?>
                                            <option value="<?= (int)$role['role_id'] ?>"><?= htmlspecialchars($role['role_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button onclick="assignRole(<?= $uid ?>, <?= $jsAttr($user['uidUsers']) ?>)"
                                                class="bg-green-500 hover:bg-green-600 text-white px-3 py-1.5 rounded-lg text-xs font-medium transition-colors">
                                            Add
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
const ROLES_URL = <?= json_encode(hub_url('rolesMaintenance.php'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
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
    requestAnimationFrame(() => {
        toast.classList.remove('translate-x-full');
    });

    setTimeout(() => {
        toast.classList.add('translate-x-full');
        setTimeout(() => toast.classList.add('hidden'), 300);
    }, 3000);
}

function ajaxPost(action, data) {
    return fetch(ROLES_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': CSRF_TOKEN },
        body: JSON.stringify(Object.assign({ action: action, csrf_token: CSRF_TOKEN }, data))
    }).then(r => r.json());
}

function addRole(e) {
    e.preventDefault();
    const name = document.getElementById('roleName').value.trim();
    const desc = document.getElementById('roleDesc').value.trim();
    const isAdmin = document.getElementById('isAdminRole').checked;

    if (!name) return;

    ajaxPost('add_role', { role_name: name, role_description: desc, is_admin_role: isAdmin })
        .then(data => {
            if (data.success) {
                showToast('Role "' + name + '" created');
                setTimeout(() => location.reload(), 500);
            } else {
                showToast(data.error || 'Failed to create role', 'error');
            }
        })
        .catch(() => showToast('Failed to create role', 'error'));
}

function deleteRole(roleId, roleName, userCount) {
    if (userCount > 0) {
        showToast('Cannot delete: ' + userCount + ' user(s) still assigned', 'error');
        return;
    }
    if (!confirm('Delete role "' + roleName + '"? This cannot be undone.')) return;

    ajaxPost('delete_role', { role_id: roleId })
        .then(data => {
            if (data.success) {
                showToast('Role "' + roleName + '" deleted');
                const el = document.getElementById('role-' + roleId);
                if (el) {
                    el.style.transition = 'all 0.3s';
                    el.style.opacity = '0';
                    el.style.maxHeight = '0';
                    el.style.overflow = 'hidden';
                    setTimeout(() => el.remove(), 300);
                }
            } else {
                showToast(data.error || 'Failed to delete role', 'error');
            }
        })
        .catch(() => showToast('Failed to delete role', 'error'));
}

function assignRole(userId, username) {
    const select = document.getElementById('role-select-' + userId);
    const roleId = parseInt(select.value);
    const roleName = select.options[select.selectedIndex].text;

    ajaxPost('assign_role', { user_id: userId, role_id: roleId })
        .then(data => {
            if (data.success) {
                showToast(roleName + ' assigned to ' + username);
                setTimeout(() => location.reload(), 500);
            } else {
                showToast(data.error || 'Failed to assign role', 'error');
            }
        })
        .catch(() => showToast('Failed to assign role', 'error'));
}

function removeRole(userId, roleId, username, roleName) {
    ajaxPost('remove_role', { user_id: userId, role_id: roleId })
        .then(data => {
            if (data.success) {
                showToast(roleName + ' removed from ' + username);
                setTimeout(() => location.reload(), 500);
            } else {
                showToast(data.error || 'Failed to remove role', 'error');
            }
        })
        .catch(() => showToast('Failed to remove role', 'error'));
}
</script>

<?php require __DIR__ . '/footer.php'; ?>
