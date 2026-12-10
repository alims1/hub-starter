<?php
/**
 * User Management (administrators only): create, edit, deactivate and restore logins,
 * reset a password, give and take roles, and "View as" another user.
 *
 * A new or reset password is temporary (users.must_change_password = 1): the user
 * chooses their own at the next sign-in (change-password.php). With mail set up
 * (includes/smtp_config.php) it is emailed to them; otherwise, or when sending fails,
 * the page shows it once to the administrator to pass on.
 */
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/includes/require_login.inc.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/password_policy.php';
require_once __DIR__ . '/includes/smtp_config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Before any output, so a refused write gets its plain 403.
    csrf_check();
}

require __DIR__ . '/header.php';

// $isAdmin comes from header.php and resolves to the REAL user while an admin is viewing as someone.
if (empty($isAdmin)) {
    echo '<div class="max-w-4xl mx-auto px-4 py-8"><div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">Access denied. Admin privileges required.</div></div>';
    require __DIR__ . '/footer.php';
    exit();
}

/**
 * Email a user their username, temporary password and the sign-in link. True when sent.
 * Call only when SMTP_CONFIGURED. Any failure (not only PHPMailer's own exception) is
 * caught, so the caller still shows the temporary password, and is logged by class only:
 * a stack trace would carry $tempPassword into the log.
 */
function umSendAccountMail(string $toEmail, string $username, string $tempPassword, bool $isReset): bool
{
    require_once __DIR__ . '/PHPMailer/src/Exception.php';
    require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/PHPMailer/src/SMTP.php';

    $link = hub_absolute_url('index.php');

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->Port = SMTP_PORT;
        $mail->SMTPSecure = SMTP_SECURE;
        $mail->SMTPAuth = SMTP_USER !== '';
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASS;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
        $mail->addAddress($toEmail);
        $mail->Subject = 'Your ' . APP_NAME . ' account';
        $mail->Body = ($isReset
                ? 'An administrator reset the password for your ' . APP_NAME . " account.\n\n"
                : 'An account on ' . APP_NAME . " has been created for you.\n\n")
            . "Username: $username\n"
            . "Temporary password: $tempPassword\n\n"
            . "Sign in at:\n$link\n\n"
            . "You will be asked to choose your own password.\n";
        $mail->send();
        return true;
    } catch (\Throwable $e) {
        error_log('account mail not sent: ' . get_class($e));
        return false;
    }
}

/** The once-only notice that hands a temporary password to the administrator (HTML). */
function umShowPassword(string $lead, string $tempPassword): string
{
    return htmlspecialchars($lead) . ' Give this temporary password to the user: <strong class="font-mono">'
        . htmlspecialchars($tempPassword) . '</strong>';
}

/** A PHP value as a JavaScript literal that is safe inside an HTML attribute. */
function umJsAttr($value): string
{
    return htmlspecialchars(json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES);
}

// Not $message/$error: header.php sets $error from the address bar. $umMessage is HTML, built escaped.
$umMessage = '';
$umError = '';
$field = static fn (string $name): string => is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    // CREATE USER
    if (isset($_POST['create_user'])) {
        $username = $field('username');
        $firstName = $field('first_name');
        $lastName = $field('last_name');
        $email = $field('email');
        $lang = in_array($field('preferred_language'), ['en', 'es'], true) ? $field('preferred_language') : 'en';
        $roleId = intval($_POST['role_id'] ?? 0);
        // Passwords are taken as typed, spaces included.
        $typedPassword = is_string($_POST['temp_password'] ?? null) ? $_POST['temp_password'] : '';
        $policyError = $typedPassword === '' ? null : password_policy_error($typedPassword);

        if ($username === '' || $email === '') {
            $umError = "Username and email are required.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $umError = "Invalid email address.";
        } elseif (!preg_match("/^[a-zA-Z0-9]+$/", $username)) {
            $umError = "Username can only contain letters and numbers.";
        } elseif ($policyError !== null) {
            $umError = $policyError;
        } else {
            // Usernames are unique across all logins, deactivated ones included.
            $checkStmt = mysqli_prepare($authConn, "SELECT deleted_at FROM users WHERE uidUsers = ?");
            mysqli_stmt_bind_param($checkStmt, "s", $username);
            mysqli_stmt_execute($checkStmt);
            $taken = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));

            if ($taken) {
                $umError = $taken['deleted_at'] === null
                    ? "Username is already taken."
                    : "That username belongs to a deactivated user. Restore that user instead.";
            } else {
                $tempPassword = $typedPassword !== '' ? $typedPassword : bin2hex(random_bytes(6));
                $hashedPassword = password_hash($tempPassword, PASSWORD_DEFAULT);
                $createdBy = hubAdminCheckUserId();
                $fn = $firstName !== '' ? $firstName : null;
                $ln = $lastName !== '' ? $lastName : null;

                mysqli_begin_transaction($authConn);
                try {
                    $insertStmt = mysqli_prepare($authConn,
                        "INSERT INTO users (uidUsers, firstNameUsers, lastNameUsers, emailUsers, pwdUsers, must_change_password, preferred_language, created_by)
                         VALUES (?, ?, ?, ?, ?, 1, ?, ?)"
                    );
                    mysqli_stmt_bind_param($insertStmt, "ssssssi", $username, $fn, $ln, $email, $hashedPassword, $lang, $createdBy);
                    mysqli_stmt_execute($insertStmt);
                    $newUserId = mysqli_insert_id($authConn);

                    if ($roleId > 0) {
                        $roleStmt = mysqli_prepare($authConn, "INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)");
                        mysqli_stmt_bind_param($roleStmt, "ii", $newUserId, $roleId);
                        mysqli_stmt_execute($roleStmt);
                    }
                    mysqli_commit($authConn);
                } catch (\mysqli_sql_exception $e) {
                    mysqli_rollback($authConn);
                    throw $e;
                }

                $created = "User '$username' created.";
                if (!SMTP_CONFIGURED) {
                    $umMessage = umShowPassword("$created Email is not set up.", $tempPassword);
                } elseif (!isset($_POST['send_welcome'])) {
                    $umMessage = umShowPassword($created, $tempPassword);
                } elseif (umSendAccountMail($email, $username, $tempPassword, false)) {
                    $umMessage = htmlspecialchars("$created The sign-in details were emailed to $email.");
                } else {
                    $umMessage = umShowPassword("$created The email could not be sent.", $tempPassword);
                }
            }
        }
    }

    // EDIT USER
    if (isset($_POST['edit_user'])) {
        $userId = intval($_POST['user_id'] ?? 0);
        // The username field is named 'edit_username' (not 'username') because
        // Chrome/Edge ignore autocomplete='off' on <input name="username"> and
        // silently autofill the signed-in admin's saved login.
        $newUsername = $field('edit_username');
        $newFirstName = $field('first_name');
        $newLastName = $field('last_name');
        $newEmail = $field('edit_email');
        $newLang = in_array($field('preferred_language'), ['en', 'es'], true) ? $field('preferred_language') : 'en';

        if ($newUsername === '' || $newEmail === '') {
            $umError = "Username and email are required.";
        } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $umError = "Invalid email address.";
        } elseif (!preg_match("/^[a-zA-Z0-9]+$/", $newUsername)) {
            $umError = "Username can only contain letters and numbers.";
        } else {
            // Autofill leak: the posted username equals the admin's own login while
            // editing somebody else, so the browser overwrote the field. Say so,
            // instead of the generic "username already taken".
            $currentUid = (string)($_SESSION['userUid'] ?? '');
            $checkStmt = mysqli_prepare($authConn, "SELECT idUsers FROM users WHERE uidUsers = ? AND idUsers != ?");
            mysqli_stmt_bind_param($checkStmt, "si", $newUsername, $userId);
            mysqli_stmt_execute($checkStmt);
            mysqli_stmt_store_result($checkStmt);

            if ($currentUid !== '' && strcasecmp($newUsername, $currentUid) === 0
                && $userId !== (int)($_SESSION['userId'] ?? 0)) {
                $umError = "The username field auto-filled to your own login. Clear the Username box, retype the user's username, and save again.";
            } elseif (mysqli_stmt_num_rows($checkStmt) > 0) {
                $umError = "Username is already taken by another user.";
            } else {
                $fn = $newFirstName !== '' ? $newFirstName : null;
                $ln = $newLastName !== '' ? $newLastName : null;
                $updateStmt = mysqli_prepare($authConn,
                    "UPDATE users SET uidUsers = ?, firstNameUsers = ?, lastNameUsers = ?, emailUsers = ?, preferred_language = ? WHERE idUsers = ?");
                mysqli_stmt_bind_param($updateStmt, "sssssi", $newUsername, $fn, $ln, $newEmail, $newLang, $userId);
                mysqli_stmt_execute($updateStmt);
                $umMessage = "User updated successfully.";
            }
        }
    }

    // SOFT DELETE USER
    if (isset($_POST['soft_delete_user'])) {
        $userId = intval($_POST['user_id'] ?? 0);

        if ($userId === intval($_SESSION['userId']) || $userId === hubAdminCheckUserId()) {
            $umError = "You cannot deactivate your own account.";
        } else {
            $deleteStmt = mysqli_prepare($authConn, "UPDATE users SET deleted_at = NOW() WHERE idUsers = ? AND deleted_at IS NULL");
            mysqli_stmt_bind_param($deleteStmt, "i", $userId);
            mysqli_stmt_execute($deleteStmt);
            if (mysqli_affected_rows($authConn) > 0) {
                $umMessage = "User deactivated successfully.";
            } else {
                $umError = "Failed to deactivate user.";
            }
        }
    }

    // RESTORE USER
    if (isset($_POST['restore_user'])) {
        $userId = intval($_POST['user_id'] ?? 0);

        $restoreStmt = mysqli_prepare($authConn, "UPDATE users SET deleted_at = NULL WHERE idUsers = ?");
        mysqli_stmt_bind_param($restoreStmt, "i", $userId);
        mysqli_stmt_execute($restoreStmt);
        $umMessage = "User restored successfully.";
    }

    // RESET PASSWORD
    if (isset($_POST['reset_password'])) {
        $userId = intval($_POST['user_id'] ?? 0);

        $userStmt = mysqli_prepare($authConn, "SELECT uidUsers, emailUsers FROM users WHERE idUsers = ?");
        mysqli_stmt_bind_param($userStmt, "i", $userId);
        mysqli_stmt_execute($userStmt);
        $userData = mysqli_fetch_assoc(mysqli_stmt_get_result($userStmt));

        if ($userData) {
            $tempPassword = bin2hex(random_bytes(6));
            $hashedPassword = password_hash($tempPassword, PASSWORD_DEFAULT);

            $pwdStmt = mysqli_prepare($authConn, "UPDATE users SET pwdUsers = ?, must_change_password = 1 WHERE idUsers = ?");
            mysqli_stmt_bind_param($pwdStmt, "si", $hashedPassword, $userId);
            mysqli_stmt_execute($pwdStmt);

            $reset = "Password reset for '{$userData['uidUsers']}'.";
            if (!SMTP_CONFIGURED) {
                $umMessage = umShowPassword("$reset Email is not set up.", $tempPassword);
            } elseif (umSendAccountMail($userData['emailUsers'], $userData['uidUsers'], $tempPassword, true)) {
                $umMessage = htmlspecialchars("$reset The new temporary password was emailed to {$userData['emailUsers']}.");
            } else {
                $umMessage = umShowPassword("$reset The email could not be sent.", $tempPassword);
            }
        } else {
            $umError = "User not found.";
        }
    }

    // ASSIGN ROLE
    if (isset($_POST['assign_role'])) {
        $userId = intval($_POST['user_id'] ?? 0);
        $roleId = intval($_POST['role_id'] ?? 0);

        $checkStmt = mysqli_prepare($authConn, "SELECT 1 FROM user_roles WHERE user_id = ? AND role_id = ?");
        mysqli_stmt_bind_param($checkStmt, "ii", $userId, $roleId);
        mysqli_stmt_execute($checkStmt);
        mysqli_stmt_store_result($checkStmt);

        if (mysqli_stmt_num_rows($checkStmt) > 0) {
            $umError = "User already has this role.";
        } else {
            $insertStmt = mysqli_prepare($authConn, "INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)");
            mysqli_stmt_bind_param($insertStmt, "ii", $userId, $roleId);
            mysqli_stmt_execute($insertStmt);
            $umMessage = "Role assigned successfully.";
        }
    }

    // REMOVE ROLE
    if (isset($_POST['remove_role'])) {
        $userId = intval($_POST['user_id'] ?? 0);
        $roleId = intval($_POST['role_id'] ?? 0);

        $deleteStmt = mysqli_prepare($authConn, "DELETE FROM user_roles WHERE user_id = ? AND role_id = ?");
        mysqli_stmt_bind_param($deleteStmt, "ii", $userId, $roleId);
        mysqli_stmt_execute($deleteStmt);
        $umMessage = "Role removed successfully.";
    }
  } catch (\mysqli_sql_exception $e) {
      error_log('userManagement: ' . $e->getMessage());
      $umMessage = '';
      $umError = 'The change could not be saved.';
  }
}

// Get filter
$filter = in_array($_GET['filter'] ?? '', ['active', 'deleted', 'all'], true) ? $_GET['filter'] : 'active';

// Get all roles for dropdowns
$rolesResult = mysqli_query($authConn, "SELECT role_id, role_name, is_admin FROM roles ORDER BY is_admin DESC, role_name");
$roles = [];
if ($rolesResult) {
    while ($row = mysqli_fetch_assoc($rolesResult)) {
        $roles[] = ['role_id' => (int)$row['role_id'], 'role_name' => $row['role_name'], 'is_admin' => (int)$row['is_admin']];
    }
}

// Build user query based on filter
if ($filter === 'deleted') {
    $whereClause = 'WHERE u.deleted_at IS NOT NULL';
} elseif ($filter === 'all') {
    $whereClause = '';
} else {
    $whereClause = 'WHERE u.deleted_at IS NULL';
}

$usersQuery = "
    SELECT u.idUsers, u.uidUsers, u.firstNameUsers, u.lastNameUsers, u.emailUsers, u.deleted_at, u.created_at,
           u.must_change_password, u.preferred_language,
           GROUP_CONCAT(DISTINCT r.role_name ORDER BY r.is_admin DESC, r.role_name SEPARATOR ', ') as roles,
           GROUP_CONCAT(DISTINCT r.role_id) as role_ids,
           MAX(r.is_admin) as is_admin
    FROM users u
    LEFT JOIN user_roles ur ON u.idUsers = ur.user_id
    LEFT JOIN roles r ON ur.role_id = r.role_id
    $whereClause
    GROUP BY u.idUsers, u.uidUsers, u.firstNameUsers, u.lastNameUsers, u.emailUsers, u.deleted_at, u.created_at, u.must_change_password, u.preferred_language
    ORDER BY u.uidUsers";
$usersResult = mysqli_query($authConn, $usersQuery);
$users = [];
if ($usersResult) {
    while ($row = mysqli_fetch_assoc($usersResult)) {
        $users[] = $row;
    }
}

// Count for tabs
$countAll = (int) mysqli_fetch_assoc(mysqli_query($authConn, "SELECT COUNT(*) as cnt FROM users"))['cnt'];
$countActive = (int) mysqli_fetch_assoc(mysqli_query($authConn, "SELECT COUNT(*) as cnt FROM users WHERE deleted_at IS NULL"))['cnt'];
$countDeleted = $countAll - $countActive;
?>

<div class="max-w-7xl mx-auto px-4 py-8">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">User Management</h1>
            <p class="text-gray-500 mt-1">Create, edit, and manage user accounts</p>
        </div>
        <div class="flex gap-3">
            <a href="<?= htmlspecialchars(hub_url('rolesMaintenance.php')) ?>" class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-4 py-2 rounded-lg font-medium transition-colors">
                Manage Roles
            </a>
            <button onclick="document.getElementById('createModal').classList.remove('hidden')"
                    class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded-lg font-medium transition-colors">
                + New User
            </button>
        </div>
    </div>

    <?php if ($umMessage): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4"><?= $umMessage ?></div>
    <?php endif; ?>

    <?php if ($umError): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4"><?= htmlspecialchars($umError) ?></div>
    <?php endif; ?>

    <!-- Filter Tabs -->
    <div class="flex gap-1 mb-6 bg-gray-100 rounded-lg p-1 w-fit">
        <a href="?filter=active" class="px-4 py-2 rounded-md text-sm font-medium transition-colors <?= $filter === 'active' ? 'bg-white text-gray-800 shadow-sm' : 'text-gray-600 hover:text-gray-800' ?>">
            Active <span class="ml-1 text-xs bg-green-100 text-green-700 px-2 py-0.5 rounded-full"><?= $countActive ?></span>
        </a>
        <a href="?filter=deleted" class="px-4 py-2 rounded-md text-sm font-medium transition-colors <?= $filter === 'deleted' ? 'bg-white text-gray-800 shadow-sm' : 'text-gray-600 hover:text-gray-800' ?>">
            Deactivated <span class="ml-1 text-xs bg-red-100 text-red-700 px-2 py-0.5 rounded-full"><?= $countDeleted ?></span>
        </a>
        <a href="?filter=all" class="px-4 py-2 rounded-md text-sm font-medium transition-colors <?= $filter === 'all' ? 'bg-white text-gray-800 shadow-sm' : 'text-gray-600 hover:text-gray-800' ?>">
            All <span class="ml-1 text-xs bg-gray-200 text-gray-700 px-2 py-0.5 rounded-full"><?= $countAll ?></span>
        </a>
    </div>

    <!-- Users Table -->
    <div class="bg-white rounded-lg shadow-md overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="bg-gray-50 border-b">
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">User</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Roles</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Created</th>
                        <th class="px-6 py-3 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php if (empty($users)): ?>
                        <tr><td colspan="5" class="px-6 py-8 text-center text-gray-500">No users found.</td></tr>
                    <?php endif; ?>

                    <?php foreach ($users as $user):
                        $userId = (int)$user['idUsers'];
                        $isDeleted = !empty($user['deleted_at']);
                        $isSelf = $userId === (int)$_SESSION['userId'];
                        $userRoleIds = $user['role_ids'] ? array_map('intval', explode(',', $user['role_ids'])) : [];
                    ?>
                    <tr class="hover:bg-gray-50 <?= $isDeleted ? 'opacity-60' : '' ?>">
                        <td class="px-6 py-4">
                            <div class="font-medium text-gray-900">
                                <?php
                                $fullName = trim(($user['firstNameUsers'] ?? '') . ' ' . ($user['lastNameUsers'] ?? ''));
                                echo htmlspecialchars($fullName ?: $user['uidUsers']);
                                ?>
                                <?php if ($isSelf): ?>
                                    <span class="ml-1 text-xs text-gray-400">(you)</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($fullName): ?>
                                <div class="text-xs text-gray-400"><?= htmlspecialchars($user['uidUsers']) ?></div>
                            <?php endif; ?>
                            <div class="text-sm text-gray-500"><?= htmlspecialchars($user['emailUsers']) ?></div>
                        </td>
                        <td class="px-6 py-4">
                            <?php if ($user['roles']): ?>
                                <?php foreach (explode(', ', $user['roles']) as $roleName): ?>
                                    <span class="inline-block px-2 py-1 text-xs rounded-full mb-1 <?= $user['is_admin'] ? 'bg-red-100 text-red-800' : 'bg-blue-100 text-blue-800' ?>">
                                        <?= htmlspecialchars($roleName) ?>
                                    </span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span class="text-gray-400 text-sm">No roles</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4">
                            <?php if ($isDeleted): ?>
                                <span class="px-2 py-1 text-xs bg-red-100 text-red-800 rounded-full">Deactivated</span>
                                <div class="text-xs text-gray-400 mt-1"><?= date('M j, Y', strtotime($user['deleted_at'])) ?></div>
                            <?php elseif ($user['must_change_password']): ?>
                                <span class="px-2 py-1 text-xs bg-yellow-100 text-yellow-800 rounded-full">Pending Setup</span>
                            <?php else: ?>
                                <span class="px-2 py-1 text-xs bg-green-100 text-green-800 rounded-full">Active</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-500">
                            <?= $user['created_at'] ? date('M j, Y', strtotime($user['created_at'])) : '-' ?>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <?php if (!$isDeleted): ?>
                                    <!-- Edit -->
                                    <button onclick="openEditModal(<?= $userId ?>, <?= umJsAttr($user['uidUsers']) ?>, <?= umJsAttr($user['firstNameUsers'] ?? '') ?>, <?= umJsAttr($user['lastNameUsers'] ?? '') ?>, <?= umJsAttr($user['emailUsers']) ?>, <?= umJsAttr($user['preferred_language'] ?? 'en') ?>)"
                                            class="text-gray-500 hover:text-blue-600 p-1" title="Edit user">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                    </button>

                                    <!-- Reset Password -->
                                    <form method="POST" class="inline" onsubmit="return confirm(<?= umJsAttr(SMTP_CONFIGURED
                                        ? 'Reset password for this user? They will receive a new temporary password by email.'
                                        : 'Reset password for this user? You will see the new temporary password once, to pass on.') ?>)">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="user_id" value="<?= $userId ?>">
                                        <button type="submit" name="reset_password" class="text-gray-500 hover:text-yellow-600 p-1" title="Reset password">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                                            </svg>
                                        </button>
                                    </form>

                                    <!-- Manage Roles -->
                                    <button onclick="openRolesModal(<?= $userId ?>, <?= umJsAttr($user['uidUsers']) ?>, <?= umJsAttr($userRoleIds) ?>)"
                                            class="text-gray-500 hover:text-purple-600 p-1" title="Manage roles">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        </svg>
                                    </button>

                                    <?php if (!$isSelf): ?>
                                    <!-- View as: header.php switches users on this POST (with the session's token) -->
                                    <form method="post" action="<?= htmlspecialchars(hub_url('index.php')) ?>" class="inline" onsubmit="return confirm(<?= umJsAttr('View the site as ' . $user['uidUsers'] . '? You will see their menu access.') ?>)"><?= csrf_field() ?><input type="hidden" name="impersonate" value="<?= $userId ?>">
                                        <button type="submit" class="text-gray-500 hover:text-green-600 p-1" title="View site as this user">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                            </svg>
                                        </button>
                                    </form>

                                    <!-- Deactivate -->
                                    <form method="POST" class="inline" onsubmit="return confirm('Deactivate this user? They will no longer be able to sign in.')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="user_id" value="<?= $userId ?>">
                                        <button type="submit" name="soft_delete_user" class="text-gray-500 hover:text-red-600 p-1" title="Deactivate user">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                                            </svg>
                                        </button>
                                    </form>
                                    <?php endif; ?>

                                <?php else: ?>
                                    <!-- Restore -->
                                    <form method="POST" class="inline" onsubmit="return confirm('Restore this user? They will be able to sign in again.')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="user_id" value="<?= $userId ?>">
                                        <button type="submit" name="restore_user" class="text-green-600 hover:text-green-800 p-1 font-medium text-sm" title="Restore user">
                                            Restore
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Create User Modal -->
<div id="createModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black bg-opacity-50" onclick="document.getElementById('createModal').classList.add('hidden')"></div>
    <div class="bg-white rounded-2xl shadow-2xl p-6 w-full max-w-md relative z-10">
        <h2 class="text-xl font-bold text-gray-800 mb-4">Create New User</h2>
        <form method="POST" class="space-y-4" autocomplete="off">
            <?= csrf_field() ?>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">First Name</label>
                    <input type="text" name="first_name" placeholder="Jane" autocomplete="off" maxlength="100"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Last Name</label>
                    <input type="text" name="last_name" placeholder="Doe" autocomplete="off" maxlength="100"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Username</label>
                <input type="text" name="username" required placeholder="e.g. jdoe" autocomplete="off" maxlength="128"
                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                <input type="email" name="email" required placeholder="user@example.com" autocomplete="off" maxlength="255"
                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Language</label>
                    <select name="preferred_language"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
                        <option value="en">English</option>
                        <option value="es">Español</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Initial Role</label>
                    <select name="role_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
                        <option value="0">-- No role --</option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= $role['role_id'] ?>"><?= htmlspecialchars($role['role_name']) ?><?= $role['is_admin'] ? ' (Admin)' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Temporary password <span class="text-gray-400 font-normal">(optional)</span></label>
                <input type="text" name="temp_password" minlength="10" autocomplete="new-password" placeholder="Leave blank to generate one"
                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
                <p class="text-xs text-gray-500 mt-1">At least 10 characters. The user chooses their own at the first sign-in.</p>
            </div>
            <?php if (SMTP_CONFIGURED): ?>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="send_welcome" value="1" checked class="rounded text-primary">
                    Email the username and temporary password to the user
                </label>
            <?php else: ?>
                <p class="text-sm text-gray-500">Email is not set up, so you will see the temporary password once, to pass on to the user.</p>
            <?php endif; ?>
            <div class="flex gap-3 pt-2">
                <button type="submit" name="create_user" class="flex-1 bg-primary hover:bg-primary-dark text-white py-2 px-4 rounded-lg font-medium transition-colors">
                    Create User
                </button>
                <button type="button" onclick="document.getElementById('createModal').classList.add('hidden')"
                        class="flex-1 bg-gray-100 hover:bg-gray-200 text-gray-700 py-2 px-4 rounded-lg font-medium transition-colors">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit User Modal -->
<div id="editModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black bg-opacity-50" onclick="document.getElementById('editModal').classList.add('hidden')"></div>
    <div class="bg-white rounded-2xl shadow-2xl p-6 w-full max-w-md relative z-10">
        <h2 class="text-xl font-bold text-gray-800 mb-4">Edit User</h2>
        <!-- autocomplete="off" + per-input autocomplete keep Chrome/Edge from autofilling
             the admin's saved login over openEditModal()'s values. -->
        <form method="POST" class="space-y-4" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="user_id" id="editUserId">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">First Name</label>
                    <input type="text" name="first_name" id="editFirstName" autocomplete="off" maxlength="100"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Last Name</label>
                    <input type="text" name="last_name" id="editLastName" autocomplete="off" maxlength="100"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
                </div>
            </div>
            <!-- Honeypot fields catch Chrome/Edge autofill BEFORE the real fields: the
                 browser matches name="username"/"email" against saved credentials, and
                 sending it to hidden inputs keeps the admin's login out of the real ones. -->
            <input type="text"  name="username"  tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
            <input type="email" name="email"     tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Username</label>
                <input type="text" name="edit_username" id="editUsername" required autocomplete="off" maxlength="128"
                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                <input type="email" name="edit_email" id="editEmail" required autocomplete="off" maxlength="255"
                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Language</label>
                <select name="preferred_language" id="editLang"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent">
                    <option value="en">English</option>
                    <option value="es">Español</option>
                </select>
            </div>
            <div class="flex gap-3 pt-2">
                <button type="submit" name="edit_user" class="flex-1 bg-primary hover:bg-primary-dark text-white py-2 px-4 rounded-lg font-medium transition-colors">
                    Save Changes
                </button>
                <button type="button" onclick="document.getElementById('editModal').classList.add('hidden')"
                        class="flex-1 bg-gray-100 hover:bg-gray-200 text-gray-700 py-2 px-4 rounded-lg font-medium transition-colors">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Manage Roles Modal -->
<div id="rolesModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black bg-opacity-50" onclick="document.getElementById('rolesModal').classList.add('hidden')"></div>
    <div class="bg-white rounded-2xl shadow-2xl p-6 w-full max-w-md relative z-10">
        <h2 class="text-xl font-bold text-gray-800 mb-2">Manage Roles</h2>
        <p class="text-sm text-gray-500 mb-4">User: <span id="rolesUsername" class="font-medium text-gray-700"></span></p>

        <div id="rolesContent" class="space-y-3">
            <!-- Current roles with remove buttons -->
            <div id="currentRoles"></div>

            <!-- Add role form -->
            <form method="POST" class="flex gap-2 pt-3 border-t">
                <?= csrf_field() ?>
                <input type="hidden" name="user_id" id="rolesUserId">
                <select name="role_id" id="rolesSelect" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <?php foreach ($roles as $role): ?>
                        <option value="<?= $role['role_id'] ?>"><?= htmlspecialchars($role['role_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" name="assign_role" class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg text-sm font-medium">
                    Add
                </button>
            </form>
        </div>

        <div class="mt-4 pt-3 border-t">
            <button type="button" onclick="document.getElementById('rolesModal').classList.add('hidden')"
                    class="w-full bg-gray-100 hover:bg-gray-200 text-gray-700 py-2 px-4 rounded-lg font-medium transition-colors">
                Close
            </button>
        </div>
    </div>
</div>

<script>
const UM_CSRF = <?= json_encode(csrf_token()) ?>;
const UM_ROLES = <?= json_encode($roles, JSON_HEX_TAG | JSON_HEX_AMP) ?>;

function openEditModal(userId, username, firstName, lastName, email, lang) {
    document.getElementById('editUserId').value = userId;
    document.getElementById('editFirstName').value = firstName || '';
    document.getElementById('editLastName').value = lastName || '';
    document.getElementById('editUsername').value = username;
    document.getElementById('editEmail').value = email;
    document.getElementById('editLang').value = lang || 'en';
    document.getElementById('editModal').classList.remove('hidden');
}

function openRolesModal(userId, username, currentRoleIds) {
    document.getElementById('rolesUserId').value = userId;
    document.getElementById('rolesUsername').textContent = username;

    // Current roles, each with a remove form. Built with DOM calls so a role name is text, never markup.
    const container = document.getElementById('currentRoles');
    container.textContent = '';
    const userRoles = UM_ROLES.filter(r => currentRoleIds.includes(r.role_id));

    if (userRoles.length === 0) {
        const none = document.createElement('p');
        none.className = 'text-sm text-gray-400';
        none.textContent = 'No roles assigned';
        container.appendChild(none);
    } else {
        userRoles.forEach(role => {
            const row = document.createElement('div');
            row.className = 'flex items-center justify-between p-2 bg-gray-50 rounded-lg';
            const name = document.createElement('span');
            name.className = 'text-sm font-medium ' + (role.is_admin ? 'text-red-600' : 'text-gray-700');
            name.textContent = role.role_name;
            const form = document.createElement('form');
            form.method = 'POST';
            form.className = 'inline';
            [['csrf_token', UM_CSRF], ['user_id', userId], ['role_id', role.role_id]].forEach(([n, v]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = n;
                input.value = v;
                form.appendChild(input);
            });
            const btn = document.createElement('button');
            btn.type = 'submit';
            btn.name = 'remove_role';
            btn.className = 'text-red-500 hover:text-red-700 text-lg font-bold';
            btn.title = 'Remove role';
            btn.textContent = '×';
            form.appendChild(btn);
            row.appendChild(name);
            row.appendChild(form);
            container.appendChild(row);
        });
    }

    document.getElementById('rolesModal').classList.remove('hidden');
}
</script>

<?php require __DIR__ . '/footer.php'; ?>
