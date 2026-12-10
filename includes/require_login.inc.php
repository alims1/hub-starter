<?php
/**
 * Require Login Include File
 *
 * Include this file at the top of any page that requires authentication.
 * It will redirect to the sign-in page (hub_url('index.php')) if the user is
 * not logged in, or answer JSON for a script's request.
 *
 * Usage:
 *   require 'includes/require_login.inc.php';
 *
 * For files in subfolders:
 *   require '../includes/require_login.inc.php';
 */

require_once __DIR__ . '/config.php';

// Start the session (the hub's own cookie; see hub_session_start() in config.php)
hub_session_start();

// Ensure a CSRF token exists for every authenticated session
require_once __DIR__ . '/csrf.php';
csrf_token(); // generates + stores token if not already set

// The signed-out answer (JSON for a script, a redirect to hub_url('index.php') otherwise) and the deactivated-login recheck.
require_once __DIR__ . '/require_login_recheck.php';

// Check if user is logged in
if (!isset($_SESSION['userId'])) {
    requireLoginRespondSignedOut();
}

// A login switched off in User Management (users.deleted_at) is signed out here: the auth database is asked again at
// most once a minute, about the real person (the admin while viewing as someone). A failed lookup lets the request through.
if (!requireLoginStillActive($_SESSION, 'requireLoginLookupDeletedAt', time())) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_unset();
        session_destroy();
    }
    requireLoginRespondSignedOut();
}

// Who is an administrator is known from the first request after sign-in, not only once header.php has drawn a page.
requireLoginSeedAdmin($_SESSION, 'requireLoginLookupIsAdmin');

// Signed in. A write (POST/PUT/PATCH/DELETE) must carry the session's CSRF token: the X-CSRF-Token
// header or the csrf_token field, which header.php's includes/csrf-shim.js adds to every same-origin
// write a page makes. See csrf_enforce_post() for the report/enforce modes and the exemption.
csrf_enforce_post();
?>
