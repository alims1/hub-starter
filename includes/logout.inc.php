<?php
/**
 * Sign out. Only a POST that carries the session's CSRF token signs out (the Logout
 * buttons in header.php are such forms), so a link or an image on another site cannot
 * sign anyone out. Any other request goes to the start page and changes nothing.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/csrf.php';
hub_session_start();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && csrf_check(null, false)) {
    session_unset();
    session_destroy();
}
header('Location: ' . hub_url('index.php'));
exit;
