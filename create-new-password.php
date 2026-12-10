<?php
/**
 * The page a reset email links to (?selector=...&validator=...). Posts the new
 * password to includes/reset-password.inc.php, which checks the link again.
 */
require_once __DIR__ . '/includes/password_policy.php';

// Explained on the page itself, so the header does not also show its generic error toast.
$newPasswordError = '';
if (($_GET['error'] ?? '') === 'weakpwd') {
    // The rule's own message for an empty password names what is required.
    $newPasswordError = (string) password_policy_error('');
    unset($_GET['error']);
}

require 'header.php';

// Get tokens from URL
$selector = is_string($_GET['selector'] ?? null) ? $_GET['selector'] : '';
$validator = is_string($_GET['validator'] ?? null) ? $_GET['validator'] : '';
$validTokens = $selector !== '' && $validator !== '' && ctype_xdigit($selector) && ctype_xdigit($validator);
?>

<div class="max-w-md mx-auto px-4 py-12">
    <div class="bg-white rounded-2xl shadow-xl p-8">
        <!-- Header -->
        <div class="text-center mb-8">
            <div class="w-16 h-16 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                </svg>
            </div>
            <h1 class="text-2xl font-bold text-gray-800">Create New Password</h1>
            <p class="text-gray-500 mt-2">Enter your new password below</p>
        </div>

        <?php if ($validTokens): ?>
            <?php if ($newPasswordError !== ''): ?>
                <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6 text-center">
                    <p class="text-red-700"><?= htmlspecialchars($newPasswordError) ?></p>
                </div>
            <?php endif; ?>

            <!-- Password Reset Form -->
            <form action="<?= htmlspecialchars(hub_url('includes/reset-password.inc.php')) ?>" method="post" class="space-y-5">
                <input type="hidden" name="selector" value="<?php echo htmlspecialchars($selector); ?>">
                <input type="hidden" name="validator" value="<?php echo htmlspecialchars($validator); ?>">

                <div>
                    <label for="pwd" class="block text-sm font-medium text-gray-700 mb-1">New Password</label>
                    <input
                        type="password"
                        id="pwd"
                        name="pwd"
                        placeholder="Enter new password"
                        required
                        minlength="10"
                        autocomplete="new-password"
                        class="w-full px-4 py-3 rounded-lg border border-gray-300 focus:ring-2 focus:ring-blue-500 focus:border-transparent transition"
                    >
                    <p class="text-xs text-gray-400 mt-1">Minimum 10 characters</p>
                </div>

                <div>
                    <label for="pwd-repeat" class="block text-sm font-medium text-gray-700 mb-1">Confirm Password</label>
                    <input
                        type="password"
                        id="pwd-repeat"
                        name="pwd-repeat"
                        placeholder="Repeat new password"
                        required
                        minlength="10"
                        autocomplete="new-password"
                        class="w-full px-4 py-3 rounded-lg border border-gray-300 focus:ring-2 focus:ring-blue-500 focus:border-transparent transition"
                    >
                </div>

                <button
                    type="submit"
                    name="reset-password-submit"
                    class="w-full bg-accent hover:bg-blue-600 text-white py-3 rounded-lg font-semibold transition shadow-md hover:shadow-lg"
                >
                    Reset Password
                </button>
            </form>
        <?php else: ?>
            <!-- Invalid Token Error -->
            <div class="bg-red-50 border border-red-200 rounded-lg p-6 text-center">
                <svg class="w-12 h-12 mx-auto text-red-500 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <h3 class="text-lg font-semibold text-red-800 mb-2">Invalid Reset Link</h3>
                <p class="text-red-600 mb-4">This password reset link is invalid or has expired.</p>
                <a href="<?= htmlspecialchars(hub_url('reset-password.php')) ?>" class="inline-block bg-red-500 hover:bg-red-600 text-white px-6 py-2 rounded-lg font-medium transition">
                    Request New Link
                </a>
            </div>
        <?php endif; ?>

        <!-- Back Link -->
        <div class="mt-6 text-center">
            <a href="<?= htmlspecialchars(hub_url('index.php')) ?>" class="text-gray-500 hover:text-gray-700 text-sm">
                &larr; Back to Login
            </a>
        </div>
    </div>
</div>

<?php
require 'footer.php';
?>
