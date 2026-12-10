<?php
/**
 * Change your password. A user with a temporary password (users.must_change_password)
 * is sent here by header.php and sets a new one without typing the old one; anyone
 * else signed in confirms their current password first.
 */
require_once __DIR__ . '/includes/require_login.inc.php';
require_once __DIR__ . '/includes/password_policy.php';

$submitted = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change-password-submit']);
// While an administrator views the app as someone, that person's password is not theirs to change.
$viewingAs = !empty($_SESSION['impersonate_real_userId']);
if ($submitted) {
    // Before any output, so a refused write gets its plain 403.
    csrf_check();
}

require 'header.php';

$changeMessage = '';
$changeError = '';
$mustChange = !empty($_SESSION['must_change_password']);

if ($submitted && $viewingAs) {
    $changeError = 'You are viewing as another user. Stop viewing-as to change settings.';
} elseif ($submitted) {
    $field = static fn (string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
    $currentPassword = $field('current_pwd');
    $newPassword = $field('new_pwd');
    $confirmPassword = $field('confirm_pwd');
    $policyError = password_policy_error($newPassword);

    if ($newPassword === '' || $confirmPassword === '') {
        $changeError = 'Please fill in all password fields.';
    } elseif ($policyError !== null) {
        $changeError = $policyError;
    } elseif ($newPassword !== $confirmPassword) {
        $changeError = 'New passwords do not match.';
    } else {
        $userId = (int) $_SESSION['userId'];
        $stmt = mysqli_prepare($authConn, 'SELECT pwdUsers, must_change_password FROM users WHERE idUsers = ?');
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$user) {
            $changeError = 'User not found.';
        } else {
            // A temporary password is not asked for again.
            $requireCurrentPwd = !$user['must_change_password'];

            if ($requireCurrentPwd && $currentPassword === '') {
                $changeError = 'Current password is required.';
            } elseif ($requireCurrentPwd && !password_verify($currentPassword, $user['pwdUsers'])) {
                $changeError = 'Current password is incorrect.';
            } else {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $updateStmt = mysqli_prepare($authConn, 'UPDATE users SET pwdUsers = ?, must_change_password = 0 WHERE idUsers = ?');
                mysqli_stmt_bind_param($updateStmt, 'si', $newHash, $userId);

                if (mysqli_stmt_execute($updateStmt)) {
                    unset($_SESSION['must_change_password']);
                    $changeMessage = 'Password changed successfully!';
                    $mustChange = false;
                } else {
                    $changeError = 'Failed to update password. Please try again.';
                }
            }
        }
    }
}
?>

<div class="max-w-md mx-auto px-4 py-12">
    <div class="bg-white rounded-2xl shadow-xl p-8">
        <div class="text-center mb-8">
            <div class="w-16 h-16 bg-yellow-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 text-yellow-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                </svg>
            </div>
            <h1 class="text-2xl font-bold text-gray-800">
                <?= $mustChange ? 'Set Your Password' : 'Change Password' ?>
            </h1>
            <?php if ($mustChange): ?>
                <p class="text-gray-500 mt-2">You must set a new password before continuing.</p>
            <?php else: ?>
                <p class="text-gray-500 mt-2">Update your account password</p>
            <?php endif; ?>
        </div>

        <?php if ($changeMessage): ?>
            <div class="bg-green-50 border border-green-200 rounded-lg p-4 mb-6 text-center">
                <p class="text-green-700 font-medium"><?= htmlspecialchars($changeMessage) ?></p>
                <a href="<?= htmlspecialchars(hub_url('index.php')) ?>" class="inline-block mt-3 text-green-600 hover:text-green-700 font-medium">
                    Continue to Dashboard &rarr;
                </a>
            </div>
        <?php else: ?>

            <?php if ($changeError): ?>
                <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6 text-center">
                    <p class="text-red-700"><?= htmlspecialchars($changeError) ?></p>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= htmlspecialchars(hub_url('change-password.php')) ?>" class="space-y-5">
                <?= csrf_field() ?>
                <?php if (!$mustChange): ?>
                <div>
                    <label for="current_pwd" class="block text-sm font-medium text-gray-700 mb-1">Current Password</label>
                    <input type="password" id="current_pwd" name="current_pwd" required autocomplete="current-password"
                           class="w-full px-4 py-3 rounded-lg border border-gray-300 focus:ring-2 focus:ring-primary focus:border-transparent transition">
                </div>
                <?php endif; ?>

                <div>
                    <label for="new_pwd" class="block text-sm font-medium text-gray-700 mb-1">New Password</label>
                    <input type="password" id="new_pwd" name="new_pwd" required minlength="10" autocomplete="new-password"
                           class="w-full px-4 py-3 rounded-lg border border-gray-300 focus:ring-2 focus:ring-primary focus:border-transparent transition">
                    <p class="text-xs text-gray-400 mt-1">Minimum 10 characters</p>
                </div>

                <div>
                    <label for="confirm_pwd" class="block text-sm font-medium text-gray-700 mb-1">Confirm New Password</label>
                    <input type="password" id="confirm_pwd" name="confirm_pwd" required minlength="10" autocomplete="new-password"
                           class="w-full px-4 py-3 rounded-lg border border-gray-300 focus:ring-2 focus:ring-primary focus:border-transparent transition">
                </div>

                <button type="submit" name="change-password-submit"
                        class="w-full bg-primary hover:bg-primary-dark text-white py-3 rounded-lg font-semibold transition shadow-md hover:shadow-lg">
                    <?= $mustChange ? 'Set Password' : 'Change Password' ?>
                </button>
            </form>

            <?php if (!$mustChange): ?>
            <div class="mt-6 text-center">
                <a href="<?= htmlspecialchars(hub_url('index.php')) ?>" class="text-sm text-gray-500 hover:text-gray-700">Cancel</a>
            </div>
            <?php endif; ?>

        <?php endif; ?>
    </div>
</div>

<?php require 'footer.php'; ?>
