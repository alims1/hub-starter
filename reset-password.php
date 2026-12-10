<?php
/**
 * "Forgot your password?": asks for an email address and posts it to
 * includes/reset-request.inc.php, which mails a reset link when mail is set up
 * (includes/smtp_config.php).
 */
// These answers are explained on the page itself, so the header does not also show its generic error toast.
$resetErrors = [
    'nomail'   => 'Password reset by email is not set up. Ask your administrator to reset your password.',
    'mailfail' => 'The reset email could not be sent. Ask your administrator.',
    'expired'  => 'This password reset link is invalid or has expired. Ask for a new one below.',
];
$resetError = $resetErrors[is_string($_GET['error'] ?? null) ? $_GET['error'] : ''] ?? '';
if ($resetError !== '') {
    unset($_GET['error']);
}

require 'header.php';
$resetSuccess = ($_GET['reset'] ?? '') === 'success';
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
            <h1 class="text-2xl font-bold text-gray-800">Reset Password</h1>
            <p class="text-gray-500 mt-2">Enter your email to receive reset instructions</p>
        </div>

        <?php if ($resetSuccess): ?>
            <!-- Success Message -->
            <div class="bg-green-50 border border-green-200 rounded-lg p-6 text-center">
                <svg class="w-12 h-12 mx-auto text-green-500 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                </svg>
                <h3 class="text-lg font-semibold text-green-800 mb-2">Check Your Email</h3>
                <p class="text-green-600">If that address belongs to an account, we've sent password reset instructions to it.</p>
                <a href="<?= htmlspecialchars(hub_url('index.php')) ?>" class="inline-block mt-4 text-accent hover:text-blue-700 font-medium">
                    &larr; Back to Login
                </a>
            </div>
        <?php else: ?>
            <?php if ($resetError !== ''): ?>
                <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6 text-center">
                    <p class="text-red-700"><?= htmlspecialchars($resetError) ?></p>
                </div>
            <?php endif; ?>

            <!-- Reset Form -->
            <form action="<?= htmlspecialchars(hub_url('includes/reset-request.inc.php')) ?>" method="post" class="space-y-5">
                <div>
                    <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Enter your email address"
                        required
                        class="w-full px-4 py-3 rounded-lg border border-gray-300 focus:ring-2 focus:ring-blue-500 focus:border-transparent transition"
                    >
                </div>

                <button
                    type="submit"
                    name="reset-request-submit"
                    class="w-full bg-accent hover:bg-blue-600 text-white py-3 rounded-lg font-semibold transition shadow-md hover:shadow-lg"
                >
                    Send Reset Link
                </button>
            </form>

            <!-- Back Link -->
            <div class="mt-6 text-center">
                <a href="<?= htmlspecialchars(hub_url('index.php')) ?>" class="text-gray-500 hover:text-gray-700 text-sm">
                    &larr; Back to Login
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
require 'footer.php';
?>
