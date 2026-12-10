<?php
/**
 * Helpers for includes/require_login.inc.php: the signed-out answer, and the once-a-minute recheck that ends the
 * session of a login switched off in User Management (users.deleted_at set).
 *
 * Without the recheck a deactivated login would keep working until its session ran out. A signed-in request asks the
 * auth database again, at most once every 60 seconds per session ($_SESSION['auth_checked_at']), about the REAL
 * person: the admin while they "View as" someone (impersonate_real_userId), else userId. A deleted_at, or no users row
 * at all, ends the session and the request gets the same answer as a signed-out one.
 *
 * The include guards every page, so a failure must never lock anyone out: a lookup that throws (the auth database
 * unreachable, say) lets the request through, logs only the exception's class (its message can name a host or a user),
 * and does not start a new minute, so the next request asks again.
 *
 * require_login.inc.php may be included with plain `require` and load more than once per request, so it loads this
 * file with require_once and every function here is also guarded with function_exists. Nothing at the top level runs
 * or outputs anything, so a test can load this file on its own.
 */
if (!function_exists('requireLoginStillActive')) {
    /**
     * Is the signed-in session's real user still an active login?
     *
     * $lookupDeletedAt(int $userId) answers ['found' => bool, 'deleted_at' => ?string]: found false when there is no
     * users row; deleted_at the column's value. Any other shape counts as a failed lookup.
     *
     * Returns false only for a found row with a non-null deleted_at, or no row. Returns true without asking when the
     * last active answer is less than 60 s old, and true when the lookup fails (fail open, logged by class only).
     * $session['auth_checked_at'] is set to $now only after a lookup that answered "active".
     *
     * @param array<string,mixed> $session $_SESSION, by reference
     */
    function requireLoginStillActive(array &$session, callable $lookupDeletedAt, int $now): bool
    {
        $checkedAt = $session['auth_checked_at'] ?? null;
        if (is_int($checkedAt)) {
            $elapsed = $now - $checkedAt;
            if ($elapsed >= 0 && $elapsed < 60) {
                return true;
            }
        }

        // The real person: while an admin views as someone, their own login is the one that must still be active.
        $userId = (int) (!empty($session['impersonate_real_userId']) ? $session['impersonate_real_userId'] : ($session['userId'] ?? 0));

        try {
            $answer = $lookupDeletedAt($userId);
            if (!is_array($answer) || !is_bool($answer['found'] ?? null) || !array_key_exists('deleted_at', $answer)) {
                throw new \UnexpectedValueException('the deleted_at lookup answered in the wrong shape');
            }
        } catch (\Throwable $e) {
            error_log('require_login recheck: ' . get_class($e));
            return true;
        }

        if (!$answer['found'] || $answer['deleted_at'] !== null) {
            return false;
        }
        $session['auth_checked_at'] = $now;
        return true;
    }
}

if (!function_exists('requireLoginLookupDeletedAt')) {
    /**
     * The real lookup for requireLoginStillActive(): users.deleted_at for one idUsers (the primary key), from the auth
     * database. Answers ['found' => false, 'deleted_at' => null] when there is no row, else ['found' => true,
     * 'deleted_at' => ?string]. Throws when the database cannot be reached or the query fails.
     *
     * The connector is held in a variable until the answer is read (a temporary one is garbage-collected and closes its
     * connection), then closed. AuthConnector::connect() sets mysqli_report() for the whole request; the mode the page
     * had is put back, so this check changes nothing a page sees.
     *
     * @return array{found: bool, deleted_at: ?string}
     */
    function requireLoginLookupDeletedAt(int $userId): array
    {
        $reportMode = class_exists('mysqli_driver', false) ? (new \mysqli_driver())->report_mode : null;
        $connector = null;
        try {
            require_once __DIR__ . '/AuthConnector.php';
            $connector = new \App\Database\AuthConnector();
            $db = $connector->getMysqli();
            $stmt = $db->prepare('SELECT deleted_at FROM users WHERE idUsers = ?');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!is_array($row)) {
                return ['found' => false, 'deleted_at' => null];
            }
            return ['found' => true, 'deleted_at' => $row['deleted_at'] === null ? null : (string) $row['deleted_at']];
        } finally {
            if ($connector !== null) {
                $connector->close();
            }
            if ($reportMode !== null) {
                mysqli_report($reportMode);
            }
        }
    }
}

if (!function_exists('requireLoginSeedAdmin')) {
    /**
     * Write $session['isAdmin'] when the session does not say yet who is an administrator.
     *
     * header.php writes that key on every page it draws, but a page that asks before it loads header.php (anything that
     * calls userHasMenuAccess() early) would answer an administrator "no" in the first request after sign-in, and "yes"
     * from the next one on. This only fills the gap before header.php's first run, and never replaces an answer that is
     * there.
     *
     * The question is about the REAL person (the admin while they "View as" someone), as header.php asks it.
     * $lookupIsAdmin(int $userId) answers a bool; anything else, or a throw, is a failed lookup: nothing is written, the
     * class is logged, and the next request asks again. Nothing is asked until the recheck above has had an answer from
     * the login database in this session ($session['auth_checked_at']), so a database that is down is tried once per
     * request, not twice.
     *
     * @param array<string,mixed> $session $_SESSION, by reference
     */
    function requireLoginSeedAdmin(array &$session, callable $lookupIsAdmin): void
    {
        if (array_key_exists('isAdmin', $session) || !is_int($session['auth_checked_at'] ?? null)) {
            return;
        }
        $userId = (int) (!empty($session['impersonate_real_userId']) ? $session['impersonate_real_userId'] : ($session['userId'] ?? 0));
        if ($userId <= 0) {
            return;
        }
        try {
            $answer = $lookupIsAdmin($userId);
            if (!is_bool($answer)) {
                throw new \UnexpectedValueException('the administrator lookup did not answer yes or no');
            }
        } catch (\Throwable $e) {
            error_log('require_login admin: ' . get_class($e));
            return;
        }
        $session['isAdmin'] = $answer;
    }
}

if (!function_exists('requireLoginLookupIsAdmin')) {
    /**
     * The real lookup for requireLoginSeedAdmin(): does this user hold a role with is_admin = 1? The same question
     * header.php and hubIsAdmin() ask. Throws when the database cannot be reached or the query fails. The connector is
     * held until the answer is read and the page's mysqli_report() mode is put back, as in requireLoginLookupDeletedAt().
     */
    function requireLoginLookupIsAdmin(int $userId): bool
    {
        $reportMode = class_exists('mysqli_driver', false) ? (new \mysqli_driver())->report_mode : null;
        $connector = null;
        try {
            require_once __DIR__ . '/AuthConnector.php';
            $connector = new \App\Database\AuthConnector();
            $db = $connector->getMysqli();
            $stmt = $db->prepare(
                'SELECT 1 FROM user_roles ur
                 INNER JOIN roles r ON r.role_id = ur.role_id
                 WHERE ur.user_id = ? AND r.is_admin = 1 LIMIT 1'
            );
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_row();
            $stmt->close();
            return is_array($row);
        } finally {
            if ($connector !== null) {
                $connector->close();
            }
            if ($reportMode !== null) {
                mysqli_report($reportMode);
            }
        }
    }
}

if (!function_exists('requireLoginForgetLastUser')) {
    /**
     * For a sign-in that keeps the session's contents (the password form): drop what the session says about the LAST
     * person's administrator rights before the new person is named. Signing in over a session that is still alive (a
     * second tab, a shared PC nobody signed out of) otherwise hands the new person the last one's administrator answer
     * until header.php runs, and the last one's "View as" keys for good.
     *
     * The same goes for the last person's forced password change, and for the CSRF token: the signed-out page's token
     * is not carried into the signed-in session (the next csrf_token() call mints a new one). Each sign-in writes the
     * new person's own values AFTER this call, so call it before any of them is set.
     *
     * @param array<string,mixed> $session $_SESSION, by reference
     */
    function requireLoginForgetLastUser(array &$session): void
    {
        unset(
            $session['isAdmin'], $session['impersonate_real_userId'], $session['impersonate_real_userUid'],
            $session['must_change_password'], $session['csrf_token']
        );
    }
}

if (!function_exists('requireLoginRespondSignedOut')) {
    /**
     * The answer for a request with no signed-in session, and for one whose login was just found deactivated: JSON for
     * a script's request, else a redirect to the sign-in page. Exits.
     */
    function requireLoginRespondSignedOut(): never
    {
        // A script's request (AJAX, a multipart POST, a posted action) gets JSON instead of a redirect.
        $isAjax = (
            (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
            (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'multipart/form-data') !== false && $_SERVER['REQUEST_METHOD'] === 'POST') ||
            (isset($_POST['action']))
        );

        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Session expired - please refresh the page and log in again']);
            exit();
        }

        // Everyone else goes to the sign-in page, under the configured base folder.
        require_once __DIR__ . '/config.php';
        header('Location: ' . hub_url('index.php'));
        exit();
    }
}
