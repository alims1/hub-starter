<?php
/**
 * CSRF Protection Helper
 *
 * Usage:
 *   Server-side validation: csrf_check() — exits with 403 on failure
 *   Token for HTML forms:   csrf_field() — returns a hidden input element
 *   Token for JS:           csrf_token() — returns the raw token string
 */

/**
 * What a refused write says, from the central gate and from a page's own csrf_check() alike. The usual cause is a tab
 * left open across a sign-out and back in: it still holds the old token. So the sentence says what to do, not
 * "Invalid CSRF token".
 */
const CSRF_REFUSED_TEXT = 'This page has expired. Reload the page and try again.';

/** The 403 for a refused write: JSON for a script's fetch, the plain sentence for a page or form. Exits. */
function csrf_refuse(bool $json): never {
    http_response_code(403);
    if ($json) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'ok' => false, 'error' => CSRF_REFUSED_TEXT]);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo CSRF_REFUSED_TEXT;
    }
    exit;
}

/**
 * Return (and create if necessary) the current session CSRF token.
 */
function csrf_token(): string {
    // Don't re-open a session that was deliberately closed (an API that releases the session
    // lock after auth: re-opening here would re-serialize every POST behind the slowest
    // request). $_SESSION stays readable after session_write_close();
    // only a genuinely session-less request (empty superglobal) needs a start to mint the
    // token. A closed session with no token can't persist a new one anyway — its requests
    // would fail validation regardless (the client never had a token to send).
    if (session_status() === PHP_SESSION_NONE && empty($_SESSION)) {
        require_once __DIR__ . '/config.php';
        hub_session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate the token supplied by the request.
 * Checks $_POST['csrf_token'] and the X-CSRF-Token header.
 * For JSON bodies, the caller can pass the token explicitly.
 * A token that is not a string (csrf_token[]=x in a form, an array or a number in a JSON
 * body) counts as empty: the check fails cleanly instead of hash_equals() throwing.
 *
 * @param mixed $token  Override: token extracted from JSON body (null = read the request).
 * @param bool  $die    If true (default), emit 403 and exit on failure.
 * @return bool
 */
function csrf_check(mixed $token = null, bool $die = true): bool {
    $expected = csrf_token();

    // JSON body token passed by caller
    if ($token === null) {
        // X-CSRF-Token header (AJAX)
        $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        // Regular POST field (form)
        $post   = $_POST['csrf_token'] ?? null;
        $token  = $header ?? $post;
    }
    if ($token !== null && !is_string($token)) {
        $token = '';
    }

    $valid = $token !== null && hash_equals($expected, $token);

    if (!$valid && $die) {
        csrf_refuse(!empty($_SERVER['HTTP_X_REQUESTED_WITH']));
    }

    return $valid;
}

/**
 * Return an HTML hidden input carrying the CSRF token.
 */
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}

/**
 * How the central gate (csrf_enforce_post) treats a state-changing request that carries no
 * valid token: 'enforce' answers 403, 'report' logs one line and lets it through.
 *
 * Set it with 'CSRF_MODE' => 'report' | 'enforce' in includes/secrets.php; anything else (or
 * nothing) means 'enforce'. require_login.inc.php gates every signed-in write, and header.php
 * attaches the token to every same-origin write a page makes (includes/csrf-shim.js), so
 * 'enforce' is safe for pages built from the kit. Use 'report' only while bringing over old
 * pages that post in ways the shim does not reach: each missing token is logged instead of
 * refused, so you can find and fix them before switching back to 'enforce'.
 */
function csrf_mode(): string {
    static $mode = null;
    if ($mode !== null) {
        return $mode;
    }
    require_once __DIR__ . '/config.php';
    $m = strtolower(trim((string) (hub_secrets()['CSRF_MODE'] ?? 'enforce')));
    $mode = $m === 'report' ? 'report' : 'enforce';
    return $mode;
}

/** POST, PUT, PATCH and DELETE change state; GET, HEAD and OPTIONS never may. */
function csrf_request_is_write(): bool {
    return in_array(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
}

/** Does this caller expect a JSON answer? Mirrors how the app's endpoints are called. */
function csrf_wants_json(): bool {
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $ctype  = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        || strpos($accept, 'json') !== false
        || strpos($ctype, 'json') !== false
        || isset($_POST['action'])
        || preg_match('#/api/|/ajax|_api\.php$|_ajax|/api_#', $script) === 1;
}

/**
 * The central gate. Call once the session is known to belong to a signed-in person: a write
 * that carries no valid token is logged (report) or refused with 403 (enforce). Returns quietly
 * for reads, for a request with no signed-in session (the login gate answers those), for a
 * handler that declared `define('HUB_CSRF_EXEMPT', '<why>')` before including it, and for a
 * valid token. Runs at most once per request.
 */
function csrf_enforce_post(): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    if (!csrf_request_is_write() || defined('HUB_CSRF_EXEMPT') || empty($_SESSION['userId'])) {
        return;
    }
    if (csrf_check(null, false)) {
        return;
    }
    $mode = csrf_mode();
    error_log(sprintf('csrf-missing mode=%s method=%s script=%s referer=%s user=%s ua=%s',
        $mode,
        (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
        (string) ($_SERVER['SCRIPT_NAME'] ?? ''),
        (string) ($_SERVER['HTTP_REFERER'] ?? '-'),
        (string) $_SESSION['userId'],
        substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? '-'), 0, 80)));
    if ($mode !== 'enforce') {
        return;
    }
    csrf_refuse(csrf_wants_json());
}
