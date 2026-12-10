<?php
/**
 * My Profile: self-service page for any signed-in user.
 * Theme (auto / light / dark) and password. The language choice is hidden until
 * translations are wired (its handler and users.preferred_language stay).
 */
require_once __DIR__ . '/includes/require_login.inc.php';
require_once __DIR__ . '/includes/dbh.inc.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/password_policy.php';

// Not $message/$error: header.php sets $error from the address bar.
$profileMessage = '';
$profileError = '';
$uid = (int)$_SESSION['userId'];
$me = null;

/** The signed-in user's row, or null without a database (header.php then shows the database card). */
$loadMe = static function () use ($authConn, $uid): ?array {
    if (!($authConn instanceof \mysqli)) return null;
    try {
        $stmt = mysqli_prepare($authConn, "SELECT uidUsers, emailUsers, preferred_language, ui_theme FROM users WHERE idUsers = ?");
        mysqli_stmt_bind_param($stmt, 'i', $uid);
        mysqli_stmt_execute($stmt);
        return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
    } catch (\mysqli_sql_exception $e) {
        return null;
    }
};
$me = $loadMe();

// While an administrator views the app as someone, that person's settings are look-only.
$viewingAs = !empty($_SESSION['impersonate_real_userId']);

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $viewingAs) {
    csrf_check();
    $profileError = 'You are viewing as another user. Stop viewing-as to change settings.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $me !== null) {
    // Before any output, so a refused write gets its plain 403.
    csrf_check();
    $field = static fn (string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';

    // UPDATE LANGUAGE
    if (isset($_POST['update_language'])) {
        $lang = in_array($field('preferred_language'), ['en', 'es'], true) ? $field('preferred_language') : 'en';
        $stmt = mysqli_prepare($authConn, "UPDATE users SET preferred_language = ? WHERE idUsers = ?");
        mysqli_stmt_bind_param($stmt, 'si', $lang, $uid);
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['lang'] = $lang;
            $profileMessage = 'Language updated.';
        } else {
            $profileError = 'Failed to update language.';
        }
    }

    // UPDATE THEME: auto = follow the device, light/dark = explicit.
    // The account row is the source of truth (header.php re-reads it on this
    // same request); clear any session-scoped pick so it can't shadow it.
    if (isset($_POST['update_ui_theme'])) {
        $uiTh = in_array($field('ui_theme'), ['auto', 'light', 'dark'], true) ? $field('ui_theme') : 'auto';
        $stmt = mysqli_prepare($authConn, "UPDATE users SET ui_theme = ? WHERE idUsers = ?");
        mysqli_stmt_bind_param($stmt, 'si', $uiTh, $uid);
        if (mysqli_stmt_execute($stmt)) {
            unset($_SESSION['ui_theme']);
            $profileMessage = 'Theme updated.';
        } else {
            $profileError = 'Failed to update theme.';
        }
    }

    // CHANGE PASSWORD (the current one is always asked for here; a temporary
    // password is replaced on change-password.php instead)
    if (isset($_POST['change_password'])) {
        $current = $field('current_password');
        $newPwd  = $field('new_password');
        $confirm = $field('confirm_password');
        $policyError = password_policy_error($newPwd);

        if ($current === '' || $newPwd === '' || $confirm === '') {
            $profileError = 'All password fields are required.';
        } elseif ($policyError !== null) {
            $profileError = $policyError;
        } elseif ($newPwd !== $confirm) {
            $profileError = 'New passwords do not match.';
        } else {
            $stmt = mysqli_prepare($authConn, "SELECT pwdUsers FROM users WHERE idUsers = ?");
            mysqli_stmt_bind_param($stmt, 'i', $uid);
            mysqli_stmt_execute($stmt);
            $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

            if (!$row || !password_verify($current, $row['pwdUsers'])) {
                $profileError = 'Current password is incorrect.';
            } else {
                $hashed = password_hash($newPwd, PASSWORD_DEFAULT);
                $stmt = mysqli_prepare($authConn, "UPDATE users SET pwdUsers = ?, must_change_password = 0 WHERE idUsers = ?");
                mysqli_stmt_bind_param($stmt, 'si', $hashed, $uid);
                if (mysqli_stmt_execute($stmt)) {
                    $profileMessage = 'Password changed successfully.';
                    unset($_SESSION['must_change_password']);
                } else {
                    $profileError = 'Failed to change password.';
                }
            }
        }
    }
    $me = $loadMe() ?? $me;
}

require __DIR__ . '/header.php';

$myLang  = $me['preferred_language'] ?? 'en';
$myTheme = in_array($me['ui_theme'] ?? 'auto', ['auto', 'light', 'dark'], true) ? $me['ui_theme'] : 'auto';
?>

<div class="max-w-lg mx-auto px-4 py-8">

    <h1 class="text-2xl font-bold text-gray-800 mb-6">My Profile</h1>

    <?php if ($profileMessage): ?>
        <div class="bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-lg mb-4"><?= htmlspecialchars($profileMessage) ?></div>
    <?php endif; ?>
    <?php if ($profileError): ?>
        <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg mb-4"><?= htmlspecialchars($profileError) ?></div>
    <?php endif; ?>

    <!-- Account Info (read-only) -->
    <div class="bg-white rounded-xl shadow-sm border p-6 mb-6">
        <h2 class="text-sm font-bold text-gray-500 uppercase tracking-wide mb-3">Account</h2>
        <div class="space-y-2 text-sm">
            <div class="flex justify-between">
                <span class="text-gray-500">Username</span>
                <span class="font-medium text-gray-800"><?= htmlspecialchars($me['uidUsers'] ?? '') ?></span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">Email</span>
                <span class="font-medium text-gray-800"><?= htmlspecialchars($me['emailUsers'] ?? '') ?></span>
            </div>
        </div>
    </div>

    <?php /* Language choice hidden: translations are not wired yet (includes/lang/ is the hook; nothing reads it).
    <div class="bg-white rounded-xl shadow-sm border p-6 mb-6">
        <h2 class="text-sm font-bold text-gray-500 uppercase tracking-wide mb-3">Language / Idioma</h2>
        <form method="POST">
            <?= csrf_field() ?>
            <div class="flex items-center gap-4">
                <select name="preferred_language"
                        class="flex-1 px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent text-sm">
                    <option value="en" <?= $myLang === 'en' ? 'selected' : '' ?>>English</option>
                    <option value="es" <?= $myLang === 'es' ? 'selected' : '' ?>>Español</option>
                </select>
                <button type="submit" name="update_language"
                        class="bg-primary hover:bg-primary-dark text-white px-6 py-2 rounded-lg text-sm font-medium transition">
                    Save
                </button>
            </div>
        </form>
    </div>
    */ ?>

    <!-- Theme (light/dark) -->
    <div class="bg-white rounded-xl shadow-sm border p-6 mb-6">
        <h2 class="text-sm font-bold text-gray-500 uppercase tracking-wide mb-3">Theme</h2>
        <form method="POST">
            <?= csrf_field() ?>
            <div class="flex items-center gap-4">
                <select name="ui_theme"
                        class="flex-1 px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent text-sm">
                    <option value="auto" <?= $myTheme === 'auto' ? 'selected' : '' ?>>Auto (match my device)</option>
                    <option value="light" <?= $myTheme === 'light' ? 'selected' : '' ?>>Light</option>
                    <option value="dark" <?= $myTheme === 'dark' ? 'selected' : '' ?>>Dark</option>
                </select>
                <button type="submit" name="update_ui_theme"
                        class="bg-primary hover:bg-primary-dark text-white px-6 py-2 rounded-lg text-sm font-medium transition">
                    Save
                </button>
            </div>
            <p class="text-xs text-gray-400 mt-2">The sun/moon button in the top bar also sets Light or Dark; pick Auto here to go back to following your device.</p>
        </form>
    </div>

    <!-- Change Password -->
    <div class="bg-white rounded-xl shadow-sm border p-6">
        <h2 class="text-sm font-bold text-gray-500 uppercase tracking-wide mb-3">Change Password</h2>
        <form method="POST" class="space-y-4">
            <?= csrf_field() ?>
            <div>
                <label class="block text-sm text-gray-600 mb-1">Current Password</label>
                <input type="password" name="current_password" required autocomplete="current-password"
                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent text-sm">
            </div>
            <div>
                <label class="block text-sm text-gray-600 mb-1">New Password</label>
                <input type="password" name="new_password" required minlength="10" autocomplete="new-password"
                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent text-sm">
            </div>
            <div>
                <label class="block text-sm text-gray-600 mb-1">Confirm New Password</label>
                <input type="password" name="confirm_password" required minlength="10" autocomplete="new-password"
                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary focus:border-transparent text-sm">
            </div>
            <p class="text-xs text-gray-400">At least 10 characters.</p>
            <button type="submit" name="change_password"
                    class="w-full bg-primary hover:bg-primary-dark text-white py-2 px-4 rounded-lg text-sm font-medium transition">
                Change Password
            </button>
        </form>
    </div>

</div>

<?php require __DIR__ . '/footer.php'; ?>
