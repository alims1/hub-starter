<?php
/**
 * The two <head> lines that let a page's writes pass the CSRF gate: a meta tag
 * with the session's token and includes/csrf-shim.js, which attaches it to every
 * same-origin fetch(), XMLHttpRequest, sendBeacon and POST form the page makes.
 * header.php emits this for every page; a signed-in page that renders its own
 * <head> echoes csrf_head_html() itself.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/csrf.php';

function csrf_head_html(): string {
    // Only a signed-in session has a token to bind to. On a signed-out page (the sign-in form, a
    // logged-out tablet shell) there is nothing to emit, and csrf_token() must not start a
    // session here: <head> is already being output, so Set-Cookie could no longer be sent.
    if (empty($_SESSION['userId'])) {
        return '';
    }
    $v = (int) @filemtime(__DIR__ . '/csrf-shim.js');
    return '<meta name="csrf-token" content="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">' . "\n"
         . '    <script src="' . htmlspecialchars(hub_url('includes/csrf-shim.js'), ENT_QUOTES) . '?v=' . $v . '"></script>' . "\n";
}
