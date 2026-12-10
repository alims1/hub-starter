<?php
/**
 * The one password rule, used wherever a password is set: change-password.php,
 * includes/reset-password.inc.php, userManagement.php and bin/seed_admin.php.
 * Change the rule here and every form follows (forms also carry minlength="10"
 * for the browser).
 */
if (!function_exists('password_policy_error')) {
    /** Why $pwd is not acceptable, or null when it is. */
    function password_policy_error(string $pwd): ?string
    {
        if (mb_strlen($pwd) >= 10) {
            return null;
        }
        return 'Password must be at least 10 characters.';
    }
}
