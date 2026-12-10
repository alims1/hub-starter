<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Tests\Support\HubHttp;

/**
 * The user, role, permission, menu and profile pages over real HTTP under /hub
 * (tests/Support/HubHttp.php), with mail not set up: an administrator can use them,
 * anyone else is refused, and every write needs the session's token.
 */
final class AdminPagesHttpTest extends TestCase
{
    use HubHttp;

    private const DB = 'hub_test_admin_pages';
    private const PASS = 'correct-horse-battery';
    private const PAGES = ['userManagement.php', 'rolesMaintenance.php', 'rolePermissions.php', 'menuMaintenance.php', 'profile.php'];

    private ?mysqli $root = null;
    private int $staffRole = 0;

    protected function setUp(): void
    {
        $raw = getenv('HUB_TEST_DSN');
        if ($raw === false || $raw === '') {
            $this->markTestSkipped('HUB_TEST_DSN (host:port:user:pass) not set');
        }
        if (!function_exists('curl_init')) {
            $this->markTestSkipped('ext-curl not loaded');
        }
        $p = explode(':', $raw, 4);
        $dsn = ['host' => $p[0], 'port' => (int) ($p[1] ?? 3306), 'user' => $p[2] ?? 'root', 'pass' => $p[3] ?? ''];
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->root = new mysqli($dsn['host'], $dsn['user'], $dsn['pass'], '', $dsn['port']);
        $this->root->set_charset('utf8mb4');
        $this->root->query('DROP DATABASE IF EXISTS ' . self::DB);
        $this->root->query('CREATE DATABASE ' . self::DB . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->root->select_db(self::DB);
        foreach (['schema.sql', 'seed.sql'] as $file) {
            $this->root->multi_query((string) file_get_contents(__DIR__ . '/../../sql/' . $file));
            do {
                if ($r = $this->root->store_result()) {
                    $r->free();
                }
            } while ($this->root->more_results() && $this->root->next_result());
        }
        $hash = password_hash(self::PASS, PASSWORD_BCRYPT);
        $this->root->query("INSERT INTO users (idUsers, uidUsers, emailUsers, pwdUsers) VALUES
            (1, 'boss', 'boss@example.com', '$hash'), (2, 'alice', 'alice@example.com', '$hash')");
        $this->root->query('INSERT INTO user_roles (user_id, role_id) SELECT 1, role_id FROM roles WHERE is_admin = 1');
        $this->root->query("INSERT INTO roles (role_name, role_description, is_admin) VALUES ('Staff', 'Everyone else', 0)");
        $this->staffRole = (int) $this->root->insert_id;

        $this->env = [
            'HUB_BASE' => '/hub', 'DB_HOST' => $dsn['host'], 'DB_PORT' => (string) $dsn['port'],
            'DB_USER' => $dsn['user'], 'DB_PASS' => $dsn['pass'], 'DB_NAME' => self::DB,
        ];
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hub-admin-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->startServer(realpath(__DIR__ . '/../fixtures/empty_secrets.php'));
    }

    protected function tearDown(): void
    {
        $this->stopServer();
        if ($this->dir !== '' && is_dir($this->dir)) {
            foreach (glob($this->dir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($this->dir);
        }
        if ($this->root) {
            $this->root->query('DROP DATABASE IF EXISTS ' . self::DB);
            $this->root->close();
        }
    }

    private function scalar(string $sql): mixed
    {
        return $this->root->query($sql)->fetch_row()[0] ?? null;
    }

    /** A signed-in browser and the token its pages carry. @return array{0:\CurlHandle,1:string} */
    private function as(string $who): array
    {
        $b = $this->browser();
        $this->assertSame('/hub/index.php?login=success', $this->signIn($b, $who, self::PASS)['location'], $who);
        return [$b, $this->csrfFrom($this->send($b, '/hub/profile.php')['body'])];
    }

    private const AJAX = ['X-Requested-With: XMLHttpRequest'];

    /** @return list<string> every match of $re in $html */
    private function allMatches(string $re, string $html): array
    {
        preg_match_all($re, $html, $m);
        return $m[0];
    }

    private function json(array $r): array
    {
        $data = json_decode($r['body'], true);
        $this->assertIsArray($data, 'not JSON: ' . substr($r['body'], 0, 300));
        return $data;
    }

    public function test_admin_pages_render_under_the_base_and_view_as_is_a_post_form(): void
    {
        [$b] = $this->as('boss');
        foreach (self::PAGES as $page) {
            $r = $this->send($b, "/hub/$page");
            $body = $r['body'];
            $this->assertSame(200, $r['status'], $page);
            $this->assertStringContainsString('class="ds-shell"', $body, $page);
            $this->assertStringNotContainsString('Admin privileges required', $body, $page);
            $this->assertStringNotContainsString('?' . 'impersonate=', $body, $page);
            $this->assertSame([], $this->allMatches('#\b(src|href|action)\s*=\s*["\']/(?!hub/).{0,40}#', $body), "$page: a root-relative URL that skips the base");
            $this->assertSame([], $this->allMatches('#\b(src|href|action)\s*=\s*["\'](?![/?\#"\']|https?:|javascript:|mailto:|data:|about:).{0,40}#i', $body), "$page: a relative URL");
            $this->assertSame([], $this->allMatches('#\b(fetch\(|\.action\s*=)\s*["\'](?!/hub/).{0,40}#', $body), "$page: a script URL that skips the base");
        }

        $users = $this->send($b, '/hub/userManagement.php')['body'];
        $this->assertMatchesRegularExpression(
            '#<form method="post" action="/hub/index.php"[^>]*>\s*<input type="hidden" name="csrf_token" value="[0-9a-f]{64}">\s*<input type="hidden" name="impersonate" value="2">#',
            $users
        );
        $this->assertStringNotContainsString('name="impersonate" value="1"', $users, 'no "View as" yourself');

        $menus = $this->send($b, '/hub/menuMaintenance.php')['body'];
        $this->assertStringContainsString('src="/hub/assets/lib/sortablejs/1.15.6/Sortable.min.js"', $menus);
        $this->assertFileExists(dirname(__DIR__, 2) . '/assets/lib/sortablejs/1.15.6/Sortable.min.js');

        $perms = $this->send($b, '/hub/rolePermissions.php?role_id=' . $this->staffRole)['body'];
        $this->assertStringContainsString('data-p-id="7"', $perms);
    }

    public function test_someone_who_is_not_an_admin_is_refused(): void
    {
        [$b, $token] = $this->as('alice');
        foreach (['userManagement.php', 'rolesMaintenance.php', 'rolePermissions.php', 'menuMaintenance.php'] as $page) {
            $r = $this->send($b, "/hub/$page");
            $this->assertStringContainsString('Admin privileges required', $r['body'], $page);
        }
        $this->assertStringNotContainsString('name="create_user"', $this->send($b, '/hub/userManagement.php')['body']);

        $r = $this->send($b, '/hub/userManagement.php', ['create_user' => '', 'username' => 'mallory', 'email' => 'm@example.com', 'csrf_token' => $token]);
        $this->assertStringContainsString('Admin privileges required', $r['body']);
        $this->assertSame('0', (string) $this->scalar("SELECT COUNT(*) FROM users WHERE uidUsers = 'mallory'"));

        $r = $this->send($b, '/hub/menuAdd.php', ['addMenu' => '', 'menuTitle' => 'X', 'parentMenu' => '0', 'csrf_token' => $token]);
        $this->assertSame('/hub/menuMaintenance.php?error=notadmin', $r['location']);

        $r = $this->send($b, '/hub/menuAdd.php', ['action' => 'delete', 'p_id' => '2', 'csrf_token' => $token]);
        $this->assertSame('/hub/menuMaintenance.php?error=notadmin', $r['location']);
        $this->assertSame('7', (string) $this->scalar('SELECT COUNT(*) FROM menus'));

        $r = $this->send($b, '/hub/menuUpdate_AJAX.php', ['action' => 'edit', 'p_id' => '3', 'title' => 'Changed', 'link' => 'x.php', 'csrf_token' => $token], self::AJAX);
        $this->assertSame(['success' => false, 'error' => 'Admin privileges required'], $this->json($r));
        $this->assertSame(403, $r['status']);
        $this->assertSame('Users', $this->scalar('SELECT p_title FROM menus WHERE p_id = 3'));

        $r = $this->send($b, '/hub/rolesMaintenance.php', json_encode(['action' => 'add_role', 'role_name' => 'Mine', 'csrf_token' => $token]),
            array_merge(self::AJAX, ['Content-Type: application/json', 'X-CSRF-Token: ' . $token]));
        $this->assertSame('Admin privileges required', $this->json($r)['error']);
        $this->assertSame(403, $r['status']);
        $this->assertSame('2', (string) $this->scalar('SELECT COUNT(*) FROM roles'));

        $r = $this->send($b, '/hub/rolePermissions.php', json_encode(['action' => 'grant_all', 'role_id' => $this->staffRole, 'csrf_token' => $token]),
            array_merge(self::AJAX, ['Content-Type: application/json', 'X-CSRF-Token: ' . $token]));
        $this->assertSame('Admin privileges required', $this->json($r)['error']);
        $this->assertSame(403, $r['status']);
        $this->assertSame('0', (string) $this->scalar("SELECT COUNT(*) FROM role_permissions WHERE role_id = {$this->staffRole}"));
    }

    public function test_users_are_created_reset_edited_and_switched_off_without_mail(): void
    {
        [$b, $token] = $this->as('boss');
        $page = $this->send($b, '/hub/userManagement.php')['body'];
        $this->assertStringNotContainsString('name="send_welcome"', $page, 'no mail option while mail is not set up');
        $this->assertStringContainsString('placeholder="user@example.com"', $page);
        $this->assertStringContainsString('minlength="10"', $page);

        $form = ['create_user' => '', 'username' => 'carol', 'first_name' => 'Carol', 'last_name' => '', 'email' => 'carol@example.com',
            'role_id' => (string) $this->staffRole, 'temp_password' => '', 'csrf_token' => $token];
        $r = $this->send($b, '/hub/userManagement.php', $form);
        $this->assertSame(1, preg_match('#Email is not set up\. Give this temporary password to the user:\s*(?:<[^>]+>\s*)*([0-9a-f]{12})\b#', $r['body'], $m), 'temporary password shown');
        $temp = $m[1];
        $carol = $this->root->query("SELECT * FROM users WHERE uidUsers = 'carol'")->fetch_assoc();
        $this->assertTrue(password_verify($temp, $carol['pwdUsers']));
        $this->assertSame(['1', '1', 'en', 'Carol'], [$carol['must_change_password'], $carol['created_by'], $carol['preferred_language'], $carol['firstNameUsers']]);
        $this->assertNull($carol['lastNameUsers']);
        $carolId = (int) $carol['idUsers'];
        $this->assertSame((string) $this->staffRole, (string) $this->scalar("SELECT role_id FROM user_roles WHERE user_id = $carolId"));
        $this->assertStringNotContainsString($temp, $this->send($b, '/hub/userManagement.php')['body'], 'shown once');

        $r = $this->send($b, '/hub/userManagement.php', ['username' => 'carol', 'email' => 'carol9@example.com'] + $form);
        $this->assertStringContainsString('Username is already taken.', $r['body']);

        $r = $this->send($b, '/hub/userManagement.php', ['username' => 'dave', 'email' => 'dave@example.com', 'temp_password' => 'too-short'] + $form);
        $this->assertStringContainsString('Password must be at least 10 characters.', $r['body']);
        $this->assertSame('0', (string) $this->scalar("SELECT COUNT(*) FROM users WHERE uidUsers = 'dave'"));
        $r = $this->send($b, '/hub/userManagement.php', ['username' => 'dave', 'email' => 'dave@example.com', 'temp_password' => 'typed-by-admin'] + $form);
        $this->assertStringContainsString('typed-by-admin', $r['body']);
        $this->assertTrue(password_verify('typed-by-admin', (string) $this->scalar("SELECT pwdUsers FROM users WHERE uidUsers = 'dave'")));

        // The new user signs in with the temporary password and is sent to set their own.
        $c = $this->browser();
        $this->assertSame('/hub/index.php?login=success', $this->signIn($c, 'carol', $temp)['location']);
        $this->assertSame('/hub/change-password.php', $this->send($c, '/hub/index.php')['location']);

        $r = $this->send($b, '/hub/userManagement.php', ['reset_password' => '', 'user_id' => (string) $carolId, 'csrf_token' => $token]);
        $this->assertSame(1, preg_match('#Email is not set up\. Give this temporary password to the user:\s*(?:<[^>]+>\s*)*([0-9a-f]{12})\b#', $r['body'], $m));
        $this->assertNotSame($temp, $m[1]);
        $this->assertTrue(password_verify($m[1], (string) $this->scalar("SELECT pwdUsers FROM users WHERE idUsers = $carolId")));

        $r = $this->send($b, '/hub/userManagement.php', ['edit_user' => '', 'user_id' => (string) $carolId, 'edit_username' => 'carol',
            'first_name' => 'Carol', 'last_name' => 'Jones', 'edit_email' => 'carol.jones@example.com', 'preferred_language' => 'es', 'csrf_token' => $token]);
        $this->assertStringContainsString('User updated successfully.', $r['body']);
        $row = $this->root->query("SELECT lastNameUsers, emailUsers, preferred_language FROM users WHERE idUsers = $carolId")->fetch_row();
        $this->assertSame(['Jones', 'carol.jones@example.com', 'es'], $row);

        $r = $this->send($b, '/hub/userManagement.php', ['soft_delete_user' => '', 'user_id' => (string) $carolId, 'csrf_token' => $token]);
        $this->assertStringContainsString('User deactivated successfully.', $r['body']);
        $this->assertNotNull($this->scalar("SELECT deleted_at FROM users WHERE idUsers = $carolId"));
        $r = $this->send($b, '/hub/userManagement.php', ['restore_user' => '', 'user_id' => (string) $carolId, 'csrf_token' => $token]);
        $this->assertStringContainsString('User restored successfully.', $r['body']);
        $this->assertNull($this->scalar("SELECT deleted_at FROM users WHERE idUsers = $carolId"));

        $r = $this->send($b, '/hub/userManagement.php', ['soft_delete_user' => '', 'user_id' => (string) $carolId]);
        $this->assertSame(403, $r['status'], 'no token, no change');
        $this->assertNull($this->scalar("SELECT deleted_at FROM users WHERE idUsers = $carolId"));
    }

    public function test_menus_are_added_edited_and_deleted_through_the_page(): void
    {
        [$b, $token] = $this->as('boss');
        $page = $this->send($b, '/hub/menuMaintenance.php')['body'];
        $this->assertStringContainsString('action="/hub/menuAdd.php"', $page);
        $this->assertStringContainsString('<option value="2">Administration</option>', $page);
        $this->assertStringContainsString("pickIcon('dashboard')", $page);
        $this->assertStringNotContainsString("pickIcon('bed')", $page);

        $add = ['addMenu' => '', 'menuTitle' => 'Reports', 'parentMenu' => '2', 'menuLink' => 'reports.php', 'menuIcon' => 'bars',
            'menuKeywords' => 'figures numbers', 'csrf_token' => $token];
        $r = $this->send($b, '/hub/menuAdd.php', $add);
        $this->assertSame('/hub/menuMaintenance.php?success=added', $r['location']);
        $row = $this->root->query('SELECT p_parent_id, p_order, p_title, icon, search_keywords FROM menus WHERE p_id = 8')->fetch_row();
        $this->assertSame(['2', '6', 'Reports', 'bars', 'figures numbers'], array_map('strval', $row));
        $this->assertSame('1', (string) $this->scalar('SELECT COUNT(*) FROM role_permissions WHERE p_id = 8'));

        $this->assertSame(403, $this->send($b, '/hub/menuAdd.php', ['csrf_token' => ''] + $add)['status'], 'no token, no row');
        $this->assertSame('/hub/menuMaintenance.php?error=toodeep', $this->send($b, '/hub/menuAdd.php', ['parentMenu' => '999'] + $add)['location']);
        $this->assertSame('/hub/menuMaintenance.php?error=emptyfields', $this->send($b, '/hub/menuAdd.php', ['menuTitle' => ' '] + $add)['location']);
        $this->assertSame('8', (string) $this->scalar('SELECT COUNT(*) FROM menus'));

        // In the default CSRF_MODE=enforce a token only inside a JSON body is refused by the central gate:
        // the JSON handlers' body-token fallback is for CSRF_MODE=report only, so callers send X-CSRF-Token.
        $json = ['Content-Type: application/json', 'X-Requested-With: XMLHttpRequest'];
        $body = ['action' => 'bulk_reorder', 'parent_id' => 2, 'order' => [['p_id' => 8, 'p_order' => 1]], 'csrf_token' => $token];
        $this->assertSame(403, $this->send($b, '/hub/menuUpdate_AJAX.php', json_encode($body), $json)['status']);
        $this->assertSame('6', (string) $this->scalar('SELECT p_order FROM menus WHERE p_id = 8'));
        $this->assertSame(403, $this->send($b, '/hub/rolesMaintenance.php', json_encode(['action' => 'add_role', 'role_name' => 'BodyOnly', 'csrf_token' => $token]), $json)['status']);
        $this->assertSame('0', (string) $this->scalar("SELECT COUNT(*) FROM roles WHERE role_name = 'BodyOnly'"));
        $r = $this->send($b, '/hub/menuUpdate_AJAX.php', json_encode($body), array_merge($json, ['X-CSRF-Token: ' . $token]));
        $this->assertTrue($this->json($r)['success'], 'the same request with the header goes through');
        $this->assertSame('1', (string) $this->scalar('SELECT p_order FROM menus WHERE p_id = 8'));

        $r = $this->send($b, '/hub/menuUpdate_AJAX.php', ['action' => 'edit', 'p_id' => '8', 'title' => 'Figures', 'link' => 'figures.php',
            'icon' => 'list', 'keywords' => '', 'csrf_token' => $token], self::AJAX);
        $this->assertTrue($this->json($r)['success']);
        $row = $this->root->query('SELECT p_title, p_dynamic_address, icon, search_keywords FROM menus WHERE p_id = 8')->fetch_row();
        $this->assertSame(['Figures', 'figures.php', 'list', null], $row);

        $r = $this->send($b, '/hub/menuAdd.php', ['action' => 'delete', 'p_id' => '8', 'csrf_token' => $token]);
        $this->assertSame('/hub/menuMaintenance.php?success=deleted', $r['location']);
        $this->assertSame('0', (string) $this->scalar('SELECT COUNT(*) FROM menus WHERE p_id = 8'));
        $this->assertSame('0', (string) $this->scalar('SELECT COUNT(*) FROM role_permissions WHERE p_id = 8'));
    }

    public function test_profile_saves_language_theme_and_password(): void
    {
        [$b, $token] = $this->as('boss');
        $page = $this->send($b, '/hub/profile.php')['body'];
        $this->assertStringContainsString('minlength="10"', $page);
        $this->assertStringNotContainsString('ui_version', $page);
        $this->assertStringContainsString('name="update_ui_theme"', $page);
        $this->assertStringNotContainsString('name="update_language"', $page, 'the language choice is hidden until translations are wired');
        $this->assertStringNotContainsString('class="ds-lang"', $page, 'and so is the EN | ES toggle');

        $r = $this->send($b, '/hub/profile.php', ['update_language' => '', 'preferred_language' => 'es', 'csrf_token' => $token]);
        $this->assertStringContainsString('Language updated.', $r['body']);
        $this->assertSame('es', $this->scalar('SELECT preferred_language FROM users WHERE idUsers = 1'));

        $r = $this->send($b, '/hub/profile.php', ['update_ui_theme' => '', 'ui_theme' => 'dark', 'csrf_token' => $token]);
        $this->assertStringContainsString('Theme updated.', $r['body']);
        $this->assertStringContainsString('data-theme-mode="dark"', $r['body']);
        $this->assertSame('dark', $this->scalar('SELECT ui_theme FROM users WHERE idUsers = 1'));

        $pwd = ['change_password' => '', 'current_password' => self::PASS, 'new_password' => 'a-new-good-one', 'confirm_password' => 'a-new-good-one', 'csrf_token' => $token];
        $this->assertSame(403, $this->send($b, '/hub/profile.php', ['csrf_token' => ''] + $pwd)['status']);
        $this->assertStringContainsString('Current password is incorrect.', $this->send($b, '/hub/profile.php', ['current_password' => 'wrong-one-here'] + $pwd)['body']);
        $this->assertStringContainsString('Password must be at least 10 characters.',
            $this->send($b, '/hub/profile.php', ['new_password' => 'short', 'confirm_password' => 'short'] + $pwd)['body']);
        $this->assertStringContainsString('New passwords do not match.', $this->send($b, '/hub/profile.php', ['confirm_password' => 'something-else'] + $pwd)['body']);
        $this->assertTrue(password_verify(self::PASS, (string) $this->scalar('SELECT pwdUsers FROM users WHERE idUsers = 1')));

        $this->assertStringContainsString('Password changed successfully.', $this->send($b, '/hub/profile.php', $pwd)['body']);
        $this->assertTrue(password_verify('a-new-good-one', (string) $this->scalar('SELECT pwdUsers FROM users WHERE idUsers = 1')));
    }

    public function test_viewing_as_someone_cannot_change_their_settings(): void
    {
        [$b, $token] = $this->as('boss');
        $this->send($b, '/hub/index.php', ['impersonate' => '2', 'csrf_token' => $token]);
        $this->assertStringContainsString('Viewing as', $this->send($b, '/hub/profile.php')['body']);
        $refused = 'You are viewing as another user. Stop viewing-as to change settings.';

        $r = $this->send($b, '/hub/profile.php', ['update_ui_theme' => '', 'ui_theme' => 'dark', 'csrf_token' => $token]);
        $this->assertStringContainsString($refused, $r['body']);
        $this->assertSame('auto', $this->scalar('SELECT ui_theme FROM users WHERE idUsers = 2'));

        $new = 'not-alice-choice';
        $r = $this->send($b, '/hub/change-password.php', ['current_pwd' => self::PASS, 'new_pwd' => $new, 'confirm_pwd' => $new, 'change-password-submit' => '', 'csrf_token' => $token]);
        $this->assertStringContainsString($refused, $r['body']);
        $this->assertTrue(password_verify(self::PASS, (string) $this->scalar('SELECT pwdUsers FROM users WHERE idUsers = 2')));
    }

    public function test_logout_needs_a_post_with_the_token(): void
    {
        [$b, $token] = $this->as('boss');
        $this->assertSame(2, substr_count($this->send($b, '/hub/index.php')['body'], 'logout.inc.php" method="post"'), 'both Logout buttons are POST forms');

        $this->assertSame('/hub/index.php', $this->send($b, '/hub/includes/logout.inc.php')['location']);
        $this->assertSame(200, $this->send($b, '/hub/profile.php')['status'], 'a GET signs nobody out');
        $this->send($b, '/hub/includes/logout.inc.php', ['logout-submit' => '']);
        $this->assertSame(200, $this->send($b, '/hub/profile.php')['status'], 'a POST without the token signs nobody out');

        $r = $this->send($b, '/hub/includes/logout.inc.php', ['logout-submit' => '', 'csrf_token' => $token]);
        $this->assertSame('/hub/index.php', $r['location']);
        $this->assertSame('/hub/index.php', $this->send($b, '/hub/profile.php')['location'], 'signed out');
    }

    public function test_favourites_pin_unpin_and_reorder(): void
    {
        [$b, $token] = $this->as('boss');
        $this->assertSame(['success' => true, 'pinned' => true], $this->json($this->send($b, '/hub/fav_toggle.php', ['p_id' => '3', 'csrf_token' => $token])));
        $this->assertSame(['success' => true, 'pinned' => false], $this->json($this->send($b, '/hub/fav_toggle.php', ['p_id' => '3', 'csrf_token' => $token])));
        $this->json($this->send($b, '/hub/fav_toggle.php', ['p_id' => '3', 'csrf_token' => $token]));
        $this->json($this->send($b, '/hub/fav_toggle.php', ['p_id' => '4', 'csrf_token' => $token]));

        $r = $this->send($b, '/hub/fav_reorder.php', 'order%5B%5D=4&order%5B%5D=3&csrf_token=' . $token);
        $this->assertSame(['success' => true], $this->json($r));
        $order = $this->root->query('SELECT p_id FROM user_menu_favorites WHERE user_id = 1 ORDER BY sort_order')->fetch_all();
        $this->assertSame([['4'], ['3']], array_map(static fn (array $row): array => array_map('strval', $row), $order));

        $this->assertSame(403, $this->send($b, '/hub/fav_toggle.php', ['p_id' => '5'])['status']);
        $this->assertSame('0', (string) $this->scalar('SELECT COUNT(*) FROM user_menu_favorites WHERE p_id = 5'));
    }
}
