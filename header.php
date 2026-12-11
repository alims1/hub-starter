<?php
/**
 * The page shell: <head>, the left rail, the top bar, and the opening <main>.
 * A page requires this before its own markup and footer.php after it. A page
 * that needs a signed-in user requires includes/require_login.inc.php first.
 *
 * A page may set, before the require:
 *   $hubEmbed           true: the head only (theme, CSS, fonts), no rail, top bar or footer
 *                       -- for a page shown inside another page's popup
 *   $isSignInPage       true: the signed-out sign-in layout (.ds-auth); defaults to true for the
 *                       app's own index.php (hub_url('index.php'))
 *   $themeKeepsAddress  query keys the theme toggle keeps, for a page whose address is its state
 *
 * It leaves for the page: $UI ('v2'), $isAdmin, $isImpersonating, $menuTree,
 * $useV2Shell, $useV2Login, $hubEmbed, $error, $success, and $conn / $authConn
 * from includes/dbh.inc.php.
 *
 * When HUB_BASE is set but the page is not served under it, it draws a "Base path
 * mismatch" card (otherwise every link and stylesheet would miss and the page would be
 * blank). Without a database connection it draws a "Database not reachable" card. With a
 * connection but no tables (a fresh install; checked on every request, signed in
 * or not), or when a query fails for a signed-in user, it draws a "Database not
 * ready" card. Every card answers 503 and ends the request.
 */
require_once __DIR__ . '/includes/config.php';
hub_session_start();
require_once __DIR__ . '/includes/dbh.inc.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/require_admin.inc.php';
require_once __DIR__ . '/includes/rail.php';
require_once __DIR__ . '/includes/menu_search.php';

// Get error/success messages from URL params
$error = $_GET['error'] ?? '';
$success = $_GET['login'] ?? $_GET['newpwd'] ?? '';

// The EN | ES toggle in the top bar and the drawer footer (hidden below until translations are wired).
if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'es'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
}

if (!function_exists('makeAbsolutePath')) {
    /**
     * A menu address as a link. Another site's URL stays as it is; a full URL to this
     * site keeps only its path and query; an address starting with / is used as it is;
     * anything else is relative to the app (hub_url()).
     */
    function makeAbsolutePath($path) {
        if (empty($path)) return hub_url('');
        if (strpos($path, 'http') === 0) {
            $parsed = parse_url($path);
            $host = $parsed['host'] ?? '';
            if ($host && $host !== ($_SERVER['HTTP_HOST'] ?? '')) return $path;
            $path = ($parsed['path'] ?? hub_url('')) . (isset($parsed['query']) ? '?' . $parsed['query'] : '');
        }
        if (strpos($path, '/') === 0) return $path;
        return hub_url($path);
    }
}

if (!function_exists('fetchMenuTree')) {
    /**
     * Load every menu row visible to $userId in a single query and index by parent_id.
     * Returns an array keyed by p_parent_id; each value is an ordered list of menu rows.
     */
    function fetchMenuTree($authConn, $userId, $showAll) {
        // search_keywords feeds the menu search (menu_search.php).
        $cols = 'm.p_id, m.p_order, m.p_parent_id, m.p_title, m.p_dynamic_address, m.open_new_tab, m.icon, m.search_keywords';
        if ($showAll) {
            $sql = "SELECT $cols
                    FROM menus m
                    ORDER BY m.p_parent_id, m.p_order";
            $result = mysqli_query($authConn, $sql);
        } else {
            $uid = intval($userId);
            $sql = "SELECT DISTINCT $cols
                    FROM menus m
                    INNER JOIN role_permissions rp ON m.p_id = rp.p_id
                    INNER JOIN user_roles ur ON rp.role_id = ur.role_id
                    WHERE ur.user_id = $uid
                    ORDER BY m.p_parent_id, m.p_order";
            $result = mysqli_query($authConn, $sql);
        }
        $tree = [];
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $tree[(int)$row['p_parent_id']][] = $row;
            }
        }
        // A page's own permission rows (orders/index.php#price ...) are grants, not menu entries.
        require_once __DIR__ . '/includes/menu_tree.inc.php';
        return menuHidePagePermissionRows($tree);
    }
}

$UI = 'v2';
$isImpersonating = isset($_SESSION['impersonate_real_userId']);
$isAdmin = false;
$menuTree = [];
$menuFavorites = [];
$showAllMenus = false;
$impersonateOptions = '';

// The rail shell only renders when signed in: there is no menu without a session.
// Signed out, the sign-in page (index.php, or a page that sets $isSignInPage) gets
// the centred sign-in layout, and any other page a plain <main> with no chrome.
$useV2Shell = isset($_SESSION['userId']);
$isSignInPage = $isSignInPage ?? (($_SERVER['SCRIPT_NAME'] ?? '') === hub_url('index.php'));
$useV2Login = (!isset($_SESSION['userId']) && $isSignInPage);
// Embedded in another page's popup: the page sets $hubEmbed = true before requiring
// this file and gets the head -- theme, CSS, fonts -- without the menu, the top bar or
// the footer, the way the sign-in page goes without them.
$hubEmbed = !empty($hubEmbed);
if ($hubEmbed) {
    $useV2Shell = false;
    $useV2Login = false;
}

// Why the shell cannot be drawn, shown on a card after <body> opens: a HUB_BASE that does not
// match, no connection, no tables yet, or a query that failed. Null while all is well. The advice is HTML.
$hubDbProblemTitle = 'Database not reachable';
$hubDbProblem = ($authConn instanceof \mysqli) ? null : (hub_db_error() ?? 'unknown error');
$hubDbAdvice = 'Run <code>php bin/doctor.php</code> on the server.';
$hubDbNotReadyAdvice = 'Apply <code>sql/schema.sql</code> and <code>sql/seed.sql</code>, then run <code>php bin/doctor.php</code>.';

// A HUB_BASE that is not the folder this page is served from would point every link, script and
// stylesheet somewhere else and leave a blank page, so say so first. Only a set HUB_BASE can be checked.
$hubScriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
if (HUB_BASE !== '' && strpos($hubScriptName, HUB_BASE . '/') !== 0) {
    $hubDbProblemTitle = 'Base path mismatch';
    $hubDbProblem = 'This page is served at ' . $hubScriptName . " but HUB_BASE is '" . HUB_BASE . "'.";
    $hubDbAdvice = 'Set <code>HUB_BASE</code> in <code>includes/secrets.php</code> to the folder the hub is served from, or <code>\'\'</code> for the web root.';
}
unset($hubScriptName);

// A fresh install has the database but not the tables, and then nobody can be signed in, so
// this one cheap check runs on every request -- otherwise the visitor would get the sign-in form.
if ($hubDbProblem === null) {
    try {
        $hubTables = mysqli_query($authConn, "SHOW TABLES LIKE 'users'");
        if (!$hubTables || mysqli_num_rows($hubTables) === 0) {
            $hubDbProblemTitle = 'Database not ready';
            $hubDbProblem = 'The database has no tables yet.';
            $hubDbAdvice = $hubDbNotReadyAdvice;
        }
    } catch (\mysqli_sql_exception $hubDbFailure) {
        $hubDbProblemTitle = 'Database not ready';
        $hubDbProblem = $hubDbFailure->getMessage();
        $hubDbAdvice = $hubDbNotReadyAdvice;
    }
    unset($hubTables, $hubDbFailure);
}

if ($hubDbProblem === null) {
    try {
        // "View as": an administrator sees the app as another user, and switches back.
        // POST only, with the session's CSRF token, so a link or an image cannot do it.
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_SESSION['userId'], $_POST['impersonate']) && csrf_check(null, false)) {
            $targetUserId = intval($_POST['impersonate']);
            // Only the real user's admin role counts (hubIsAdmin asks about the admin while viewing as someone).
            if ($targetUserId > 0 && hubIsAdmin($authConn)) {
                $targetQuery = mysqli_prepare($authConn, "SELECT idUsers, uidUsers FROM users WHERE idUsers = ? AND deleted_at IS NULL");
                mysqli_stmt_bind_param($targetQuery, "i", $targetUserId);
                mysqli_stmt_execute($targetQuery);
                $targetUser = mysqli_fetch_assoc(mysqli_stmt_get_result($targetQuery));
                // Only a real switch to someone else saves the admin and changes the session, so a
                // failed "View as" (no such user, or yourself) never leaves the admin viewing as themselves.
                if ($targetUser && (int)$targetUser['idUsers'] !== (int)$_SESSION['userId']) {
                    if (!isset($_SESSION['impersonate_real_userId'])) {
                        $_SESSION['impersonate_real_userId'] = $_SESSION['userId'];
                        $_SESSION['impersonate_real_userUid'] = $_SESSION['userUid'] ?? '';
                    }
                    $_SESSION['userId'] = $targetUser['idUsers'];
                    $_SESSION['userUid'] = $targetUser['uidUsers'];
                }
            }
            header('Location: ' . hub_url('index.php'));
            exit();
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['stop_impersonate'], $_SESSION['impersonate_real_userId']) && csrf_check(null, false)) {
            $_SESSION['userId'] = $_SESSION['impersonate_real_userId'];
            $_SESSION['userUid'] = $_SESSION['impersonate_real_userUid'];
            unset($_SESSION['impersonate_real_userId'], $_SESSION['impersonate_real_userUid']);
            header('Location: ' . hub_url('index.php'));
            exit();
        }

        if (isset($_SESSION['userId'])) {
            // Admin status belongs to the REAL user while impersonating; menu visibility
            // follows the impersonated user.
            $isAdmin = hubIsAdmin($authConn);
            $_SESSION['isAdmin'] = $isAdmin; // Cache in session for other pages

            // Force password change for users with temporary passwords (skip when impersonating)
            if (!$isImpersonating && !empty($_SESSION['must_change_password'])) {
                $currentScript = $_SERVER['SCRIPT_NAME'] ?? '';
                if ($currentScript !== hub_url('change-password.php') && $currentScript !== hub_url('includes/logout.inc.php')) {
                    header('Location: ' . hub_url('change-password.php'));
                    exit();
                }
            }
        }

        if ($useV2Shell) {
            // Admin sees everything; an impersonated session uses the target user's grants.
            $showAllMenus = $isAdmin && !$isImpersonating;
            $menuTree = fetchMenuTree($authConn, $_SESSION['userId'], $showAllMenus);
            $menuFavorites = fetchUserFavorites($authConn, $_SESSION['userId'], $menuTree);
            // "View as" options, built once for the top-bar select and the drawer-footer select.
            if ($isAdmin && !$isImpersonating) {
                $impersonateOptions = '<option value="">View as&hellip;</option>';
                $impUsers = mysqli_query($authConn, "SELECT idUsers, uidUsers FROM users WHERE deleted_at IS NULL AND idUsers != " . intval($_SESSION['userId']) . " ORDER BY uidUsers");
                if ($impUsers) { while ($iu = mysqli_fetch_assoc($impUsers)) {
                    $impersonateOptions .= '<option value="' . (int)$iu['idUsers'] . '">' . htmlspecialchars($iu['uidUsers']) . '</option>';
                } }
            }
        }
    } catch (\mysqli_sql_exception $hubDbFailure) {
        $hubDbProblemTitle = 'Database not ready';
        $hubDbProblem = $hubDbFailure->getMessage();
        $hubDbAdvice = $hubDbNotReadyAdvice;
    }
    unset($hubDbFailure);
}
unset($hubDbNotReadyAdvice);

// --- THEME: 'auto' follows the device, 'light'/'dark' are explicit.
// The account column users.ui_theme is the single source of truth so a
// change made anywhere (toggle or Profile, any device) applies everywhere.
// $_SESSION['ui_theme'] exists ONLY as a scoped fallback for two cases:
//   - impersonation: a toggle click while viewing-as must never rewrite the
//     target user's durable preference, so it stays session-local and is
//     swept when impersonation ends
//   - no column: users.ui_theme is missing (try/catch below -- mysqli
//     strict reporting throws at prepare time), session-only behavior
$uiThemeAccount = 'auto';
$uiThemeColExists = false;
if ($hubDbProblem === null && isset($_SESSION['userId'])) {
    try {
        $thStmt = mysqli_prepare($authConn, "SELECT ui_theme FROM users WHERE idUsers = ?");
        if ($thStmt) {
            $thUid = (int)$_SESSION['userId'];
            mysqli_stmt_bind_param($thStmt, 'i', $thUid);
            mysqli_stmt_execute($thStmt);
            $thRow = mysqli_fetch_assoc(mysqli_stmt_get_result($thStmt));
            $uiThemeColExists = true;
            if ($thRow && in_array($thRow['ui_theme'] ?? 'auto', ['auto', 'light', 'dark'], true)) {
                $uiThemeAccount = $thRow['ui_theme'];
            }
        }
    } catch (\Throwable $hubThemeErr) { /* no ui_theme column -- stay on 'auto' */ }
}
// A GET that saves the theme: another site could flip someone's theme with a link, a nuisance only, so it stays a plain link.
if (isset($_GET['theme']) && in_array($_GET['theme'], ['light', 'dark', 'auto'], true)) {
    $themePick = $_GET['theme'];
    $themePersisted = false;
    if ($uiThemeColExists && !$isImpersonating) {
        try {
            $thUpd = mysqli_prepare($authConn, "UPDATE users SET ui_theme = ? WHERE idUsers = ?");
            if ($thUpd) {
                $thUid = (int)$_SESSION['userId'];
                mysqli_stmt_bind_param($thUpd, 'si', $themePick, $thUid);
                mysqli_stmt_execute($thUpd);
                $uiThemeAccount = $themePick;
                $themePersisted = true;
            }
        } catch (\Throwable $hubThemeErr) { /* fall through to session-scoped */ }
    }
    if (!$themePersisted) {
        // Impersonating, no column, or write failure: session-scoped only.
        if ($themePick === 'auto') { unset($_SESSION['ui_theme']); }
        else                       { $_SESSION['ui_theme'] = $themePick; }
    }
}
unset($hubThemeErr);
// Outside impersonation the account owns the pref -- sweep any session value
// (persisted clicks don't set one; this clears view-as leftovers after
// stop_impersonate).
if ($uiThemeColExists && !$isImpersonating && isset($_SESSION['ui_theme'])) {
    unset($_SESSION['ui_theme']);
}
// Effective mode: scoped session pick (impersonation/fallback) > account > auto.
$uiThemeMode = (isset($_SESSION['ui_theme']) && in_array($_SESSION['ui_theme'], ['light', 'dark'], true))
    ? $_SESSION['ui_theme'] : $uiThemeAccount;
// Server paints light for 'auto'; the head script below swaps to the device
// preference before first paint and tracks live OS changes.
$uiTheme = ($uiThemeMode === 'dark') ? 'dark' : 'light';
// Toggle cycle: Auto (follow the OS) -> the opposite of what's on screen ->
// ... -> back to Auto. Under 'auto' the head script re-points the link at the
// opposite of the EFFECTIVE theme; explicit light -> dark, dark -> Auto.
$themeNext = $uiThemeMode === 'auto'
    ? ($uiTheme === 'dark' ? 'light' : 'dark')
    : ($uiThemeMode === 'light' ? 'dark' : 'auto');
$themeNextLabel = ['auto' => 'Auto', 'light' => 'Light', 'dark' => 'Dark'][$themeNext];
$themeTitle = 'Theme: ' . ($uiThemeMode === 'auto' ? 'Auto — follows your system setting' : ucfirst($uiThemeMode))
            . ' · click for ' . $themeNextLabel;
// A page whose address is its state (a tab, a search, filters) names those keys in $themeKeepsAddress
// before requiring this file, so the toggle keeps them. Only those: a one-time key such as login=success
// would show its message again.
$themeQS = array_intersect_key($_GET, array_flip((array) ($themeKeepsAddress ?? [])));
$themeQS['theme'] = $themeNext;
$themeHref = '?' . http_build_query($themeQS);
// The database cards (after <body> opens) answer 503; the status has to be set before any output.
if ($hubDbProblem !== null) {
    http_response_code(503);
}
?>
<!DOCTYPE html>
<html lang="en" data-ui="<?= $UI ?>" data-theme="<?= htmlspecialchars($uiTheme) ?>" data-theme-mode="<?= htmlspecialchars($uiThemeMode) ?>" data-hub-base="<?= htmlspecialchars(HUB_BASE) ?>">
<head>
    <meta charset="UTF-8">
    <script>
    /* Theme mode 'auto' resolves to the DEVICE preference before first paint
       (this runs ahead of the stylesheets, so no flash) and follows live OS
       light/dark switches. Explicit light/dark modes are left untouched. */
    (function () {
        var h = document.documentElement;
        if (h.getAttribute('data-theme-mode') !== 'auto') return;
        var mq = window.matchMedia('(prefers-color-scheme: dark)');
        var apply = function () {
            h.setAttribute('data-theme', mq.matches ? 'dark' : 'light');
            /* Under 'auto' the server rendered the toggle against its light
               fallback — repoint it at the opposite of the EFFECTIVE theme. */
            var target = mq.matches ? 'light' : 'dark';
            var href = '?theme=' + target;
            <?php if (!empty($themeKeepsAddress)): ?>
            var now = new URLSearchParams(window.location.search), qs = new URLSearchParams();
            <?= json_encode(array_values((array) $themeKeepsAddress)) ?>.forEach(function (k) { if (now.has(k)) qs.set(k, now.get(k)); });
            qs.set('theme', target);
            href = '?' + qs.toString();
            <?php endif; ?>
            document.querySelectorAll('a[data-theme-toggle]').forEach(function (a) {
                a.setAttribute('href', href);
                var s = a.querySelector('span');
                if (s) { s.textContent = target === 'dark' ? 'Dark' : 'Light'; }
            });
        };
        apply();
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', apply);
        }
        if (mq.addEventListener) { mq.addEventListener('change', apply); }
        else if (mq.addListener) { mq.addListener(apply); } /* Safari <14 / older WebKit browsers */
    })();
    </script>
    <?php if (!empty($themeKeepsAddress) && isset($_GET['theme'])): ?>
    <script>
    /* The pick is saved. Out of the address, so a reload cannot save it again over one made since. */
    (function () { try { var u = new URL(location.href); u.searchParams.delete('theme'); history.replaceState(null, '', u.href); } catch (e) {} })();
    </script>
    <?php endif; ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= htmlspecialchars(APP_NAME) ?>">
    <meta name="theme-color" content="#0f4c66">
    <?php require_once __DIR__ . '/includes/csrf_head.php'; echo csrf_head_html(); ?>

    <title><?= htmlspecialchars(APP_NAME) ?></title>

    <!-- PWA Manifest -->
    <link rel="manifest" href="<?= htmlspecialchars(hub_url('manifest.json')) ?>">
    <link rel="apple-touch-icon" href="<?= htmlspecialchars(hub_url('img/icon-192-light.png')) ?>">

    <!-- Tailwind CSS (vendored under assets/lib, runs in the browser) -->
    <script src="<?= htmlspecialchars(hub_url('assets/lib/tailwindcss/3.4.17/tailwind.js')) ?>"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#0f4c66',
                        'primary-dark': '#0a3547',
                        accent: '#3b82f6',
                    }
                }
            }
        }
    </script>

    <!-- Shared UI primitives (modal, search-box, autocomplete) + showToast() -->
    <link rel="stylesheet" href="<?= htmlspecialchars(hub_url('includes/ui.css')) ?>">
    <script src="<?= htmlspecialchars(hub_url('includes/ui.js')) ?>"></script>

    <?php /* Shared data grid (sort/filter/search/group/export) — see includes/hub_grid.php.
             filemtime cache-bust for the same reason as the theme below. */ ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(hub_url('includes/hub-grid.css')) ?>?v=<?= (int)@filemtime(__DIR__ . '/includes/hub-grid.css') ?>">
    <script src="<?= htmlspecialchars(hub_url('includes/hub-grid.js')) ?>?v=<?= (int)@filemtime(__DIR__ . '/includes/hub-grid.js') ?>" defer></script>

    <!-- v2 "Instrument" skin: fonts + token layer + components -->
    <link rel="stylesheet" href="<?= htmlspecialchars(hub_url('assets/lib/fonts/inter.css')) ?>"> <link rel="stylesheet" href="<?= htmlspecialchars(hub_url('assets/lib/fonts/jetbrains-mono.css')) ?>"> <link rel="stylesheet" href="<?= htmlspecialchars(hub_url('assets/lib/fonts/saira-semi-condensed.css')) ?>">
    <?php /* filemtime cache-bust: theme fixes must land on the next page load,
             not whenever the browser's heuristic cache expires. */ ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(hub_url('includes/theme.css')) ?>?v=<?= (int)@filemtime(__DIR__ . '/includes/theme.css') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(hub_url('includes/ui-v2.css')) ?>?v=<?= (int)@filemtime(__DIR__ . '/includes/ui-v2.css') ?>">

    <!-- Custom styles -->
    <style>
        /* Toast animations */
        .toast {
            animation: slideIn 0.3s ease;
        }
        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }

        /* Focus styles */
        input:focus, button:focus {
            outline: none;
            ring: 2px;
        }
    </style>
</head>
<body class="bg-gray-50 min-h-screen">
<?php if ($hubDbProblem !== null): ?>
    <main class="ds-auth">
        <div class="ds-auth-card" role="alert">
            <h1 class="ds-auth-title"><?= htmlspecialchars($hubDbProblemTitle) ?></h1>
            <p class="ds-auth-lede"><?= htmlspecialchars($hubDbProblem) ?></p>
            <p class="ds-auth-lede"><?= $hubDbAdvice ?></p>
        </div>
    </main>
</body>
</html>
<?php
    exit;
endif;
?>
    <?php if ($isImpersonating && !$hubEmbed): ?>
    <div id="impersonate-banner" class="bg-yellow-400 text-yellow-900 text-center py-2 px-4 text-sm font-medium fixed top-0 left-0 right-0 z-[100] shadow-md flex items-center justify-center gap-3">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
        Viewing as <strong class="mx-1"><?= htmlspecialchars($_SESSION['userUid'] ?? '') ?></strong>
        <form method="post" action="<?= htmlspecialchars(hub_url('index.php')) ?>" class="m-0">
            <?= csrf_field() ?>
            <input type="hidden" name="stop_impersonate" value="1">
            <button type="submit" class="ml-2 bg-yellow-900 text-yellow-100 px-3 py-0.5 rounded text-xs font-bold hover:bg-yellow-800 transition-colors">
                Stop Impersonating
            </button>
        </form>
    </div>
    <?php endif; ?>
    <!-- Toast Container -->
    <div id="toast-container" class="fixed top-4 right-4 z-50 space-y-2">
        <?php if ($error): ?>
            <div class="toast bg-red-500 text-white px-6 py-3 rounded-lg shadow-lg flex items-center gap-3">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>
                    <?php
                    switch($error) {
                        case 'wrongpwd': echo 'Incorrect password'; break;
                        case 'nouser': echo 'Invalid username or email'; break;
                        case 'invalidmail': echo 'Invalid email address'; break;
                        case 'emptyfields': echo 'Please fill in all fields'; break;
                        case 'passwordcheck': echo 'Passwords do not match'; break;
                        case 'formexpired': echo 'Your sign-in page had expired. Please try again.'; break;
                        default: echo 'An error occurred';
                    }
                    ?>
                </span>
                <button onclick="this.parentElement.remove()" class="ml-2 hover:text-red-200">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        <?php endif; ?>

        <?php if ($success === 'success'): ?>
            <div class="toast bg-green-500 text-white px-6 py-3 rounded-lg shadow-lg flex items-center gap-3">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                <span>Success!</span>
                <button onclick="this.parentElement.remove()" class="ml-2 hover:text-green-200">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($hubEmbed): /* ===== embedded in a popup: no rail, no top bar, no footer ===== */ ?>
    <main class="hub-embed">
    <?php elseif ($useV2Login): /* ===== sign-in: no rail, no top bar ===== */ ?>
    <main class="ds-auth">
    <?php elseif (!$useV2Shell): /* ===== signed out, not the sign-in page (password reset, a wall screen): no chrome ===== */ ?>
    <main class="hub-plain">
    <?php else: /* ===== the shell (left rail + top bar) ===== */ ?>
    <?php
      // ---- top-bar / drawer-footer shared data (computed once) ----
      $hubCurLang   = $_SESSION['lang'] ?? 'en';
      $hubOtherLang = ($hubCurLang === 'es') ? 'en' : 'es';
      $hubLangQS    = $_GET; $hubLangQS['lang'] = $hubOtherLang;
      $hubLangUrl   = strtok($_SERVER['REQUEST_URI'] ?? '', '?') . '?' . http_build_query($hubLangQS);
      $hubUserUid   = (string)($_SESSION['userUid'] ?? '');
      // The "View as" select posts to index.php, which handles it (above) before any output.
      $hubImpersonateForm = static function (string $class) use ($impersonateOptions): string {
          return '<form method="post" action="' . htmlspecialchars(hub_url('index.php')) . '" style="margin:0">' . csrf_field()
              . '<select name="impersonate" class="' . $class . '" title="View as another user"'
              . ' onchange="if(this.value){ if(confirm(\'View site as \' + this.options[this.selectedIndex].text + \'?\')) this.form.submit(); else this.value=\'\'; }">'
              . $impersonateOptions . '</select></form>';
      };
    ?>
    <div class="ds-shell" id="ds-shell">
      <aside class="ds-rail" id="ds-rail" role="navigation" aria-label="Main menu">
        <div class="ds-rail-brand">
          <div class="ds-rail-mark" onclick="dsToggleMini()" title="Expand / collapse menu"><img src="<?= htmlspecialchars(hub_url('img/mark.svg')) ?>" alt="" class="ds-rail-logo"></div>
          <a class="ds-rail-brandtext" href="<?= htmlspecialchars(hub_url('index.php')) ?>" title="Home"><div class="ds-rail-name"><?= htmlspecialchars(APP_NAME) ?></div></a>
          <button type="button" class="ds-rail-collapse" onclick="dsToggleMini()" title="Collapse menu" aria-label="Collapse menu"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 6l-6 6 6 6"/></svg></button>
        </div>
        <nav class="ds-rail-nav">
          <?php renderRailMenu($menuTree, $menuFavorites, 0, !$showAllMenus); ?>
        </nav>
        <div class="ds-rail-foot">
          <div class="ds-foot-id">
            <a class="ds-foot-user" href="<?= htmlspecialchars(hub_url('profile.php')) ?>">
              <span class="ds-avatar"><?= htmlspecialchars(strtoupper(substr($hubUserUid, 0, 2))) ?></span>
              <span class="ds-foot-uid"><?= htmlspecialchars($hubUserUid) ?></span>
            </a>
          </div>
          <div class="ds-foot-row">
            <?php /* EN | ES hidden: translations are not wired yet (includes/lang/ is the hook; nothing reads it).
            <a class="ds-foot-btn" href="<?= htmlspecialchars($hubLangUrl) ?>" title="Switch to <?= strtoupper($hubOtherLang) ?>"><span<?= $hubCurLang === 'en' ? ' class="on"' : '' ?>>EN</span><span class="sep">|</span><span<?= $hubCurLang === 'es' ? ' class="on"' : '' ?>>ES</span></a>
            */ ?>
            <a class="ds-foot-btn" data-theme-toggle="1" href="<?= htmlspecialchars($themeHref) ?>" title="<?= htmlspecialchars($themeTitle) ?>"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg><span><?= $themeNextLabel ?></span></a>
          </div>
          <?php if ($impersonateOptions !== ''): ?>
          <?= $hubImpersonateForm('ds-impersonate ds-foot-imp') ?>
          <?php endif; ?>
          <form action="<?= htmlspecialchars(hub_url('includes/logout.inc.php')) ?>" method="post" class="ds-foot-logout"><?= csrf_field() ?><button type="submit" name="logout-submit" class="ds-logout">Logout</button></form>
        </div>
        <script>window.DS_CSRF = <?= json_encode(csrf_token()) ?>;</script>
      </aside>
      <div class="ds-overlay" id="ds-overlay" onclick="dsCloseDrawer()" aria-hidden="true"></div>
      <div class="ds-content">
        <header class="ds-topbar">
          <button class="ds-hamburger" onclick="dsOpenDrawer()" aria-label="Menu" aria-controls="ds-rail" aria-expanded="false"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
          <a class="ds-topbar-logo" href="<?= htmlspecialchars(hub_url('index.php')) ?>" title="Home"><img src="<?= htmlspecialchars(hub_url('img/logo.svg')) ?>" alt="<?= htmlspecialchars(APP_NAME) ?>"></a>
          <?php
            // Menu search. $menuTree was built above for the rail, so this costs
            // no extra queries and inherits the same permission + impersonation
            // filtering. This emits ONLY the trigger button; the overlay is rendered
            // at body level by footer.php (see renderMenuSearch's docblock for why).
            renderMenuSearch($menuTree);
          ?>
          <div class="ds-topbar-spacer"></div>
          <?php /* EN | ES hidden: translations are not wired yet (includes/lang/ is the hook; nothing reads it).
          <a class="ds-lang" href="<?= htmlspecialchars($hubLangUrl) ?>" title="Switch to <?= strtoupper($hubOtherLang) ?>"><span<?= $hubCurLang === 'en' ? ' class="on"' : '' ?>>EN</span><span class="sep">|</span><span<?= $hubCurLang === 'es' ? ' class="on"' : '' ?>>ES</span></a>
          */ ?>
          <?php if ($impersonateOptions !== ''): ?>
          <?= $hubImpersonateForm('ds-impersonate') ?>
          <?php endif; ?>
          <a class="ds-iconbtn" data-theme-toggle="1" href="<?= htmlspecialchars($themeHref) ?>" title="<?= htmlspecialchars($themeTitle) ?>"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg></a>
          <a class="ds-user" href="<?= htmlspecialchars(hub_url('profile.php')) ?>"><span><?= htmlspecialchars($hubUserUid) ?></span><span class="ds-avatar"><?= htmlspecialchars(strtoupper(substr($hubUserUid, 0, 2))) ?></span></a>
          <form action="<?= htmlspecialchars(hub_url('includes/logout.inc.php')) ?>" method="post" style="margin:0"><?= csrf_field() ?><button type="submit" name="logout-submit" class="ds-logout">Logout</button></form>
        </header>
        <main class="ui2-main">
    <?php endif; ?>

    <script>
        // Auto-dismiss toasts after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.toast').forEach(toast => toast.remove());
        }, 5000);

        // Focus on username field
        document.getElementById('mailuid')?.focus();
    </script>
