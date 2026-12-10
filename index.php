<?php
require "header.php";
require_once __DIR__ . '/includes/menu_permission.php';

$signedIn = !empty($_SESSION['userId']);
$welcomeName = '';
if ($signedIn) {
    $welcomeName = (string) ($_SESSION['userUid'] ?? '');
    $stmt = $authConn->prepare('SELECT firstNameUsers, uidUsers FROM users WHERE idUsers = ?');
    $uid = (int) $_SESSION['userId'];
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    if ($row = $stmt->get_result()->fetch_assoc()) {
        $welcomeName = trim((string) $row['firstNameUsers']) !== '' ? trim((string) $row['firstNameUsers']) : (string) $row['uidUsers'];
    }
    $stmt->close();
}
?>
<?php if ($signedIn): ?>
<style>
html[data-ui="v2"] .hub-welcome {
    max-width: 640px;
    margin: 32px auto;
    padding: 28px 32px;
    background: var(--ds-surface);
    border: 1px solid var(--ds-border);
    border-radius: var(--ds-radius);
    color: var(--ds-text);
}
html[data-ui="v2"] .hub-welcome h1 {
    margin: 0 0 12px;
    font-family: var(--ds-font-head);
    font-size: 24px;
    font-weight: 700;
}
html[data-ui="v2"] .hub-welcome p { margin: 0 0 16px; }
html[data-ui="v2"] .hub-welcome a { margin-right: 16px; font-weight: 600; }
</style>
<div class="hub-welcome">
    <h1>Welcome to <?= htmlspecialchars(APP_NAME) ?>, <?= htmlspecialchars($welcomeName) ?>.</h1>
    <p>This is your blank dashboard. Add pages and menus, then grant them to roles.</p>
    <a href="<?= htmlspecialchars(hub_url('docs/building-pages.md')) ?>" target="_blank">Build your first page (opens the Markdown file)</a>
    <?php if (userHasMenuAccess('examples/hello.php')): ?>
        <a href="<?= htmlspecialchars(hub_url('examples/hello.php')) ?>">Open the example page</a>
    <?php endif; ?>
</div>
<?php elseif ($useV2Login ?? false): ?>
    <div class="ds-auth-brand">
        <span class="ds-auth-wordmark"><img src="<?= htmlspecialchars(hub_url('img/logo.svg')) ?>" alt="<?= htmlspecialchars(APP_NAME) ?>"></span>
        <span class="ds-auth-sub"><?= htmlspecialchars(APP_NAME) ?></span>
    </div>

    <div class="ds-auth-card">
        <h1 class="ds-auth-title">Sign in</h1>
        <p class="ds-auth-lede">Enter your username or email and your password.</p>
        <form class="ds-auth-form" action="<?= htmlspecialchars(hub_url('includes/login.inc.php')) ?>" method="post">
            <?= csrf_field() ?>
            <label class="ds-auth-label" for="mailuid">Username or email</label>
            <input class="ds-auth-input" type="text" name="mailuid" id="mailuid" autocomplete="username" autocapitalize="none" spellcheck="false">

            <label class="ds-auth-label" for="pwd">Password</label>
            <input class="ds-auth-input" type="password" name="pwd" id="pwd" autocomplete="current-password">

            <button class="ds-auth-submit" type="submit" name="login-submit">Sign in</button>
        </form>

        <a class="ds-auth-link" href="<?= htmlspecialchars(hub_url('reset-password.php')) ?>">Forgot your password?</a>
    </div>
    <p class="ds-auth-foot">&copy; <?= date('Y') ?> <?= htmlspecialchars(APP_NAME) ?></p>
<?php endif; ?>

<?php
require "footer.php";
?>
