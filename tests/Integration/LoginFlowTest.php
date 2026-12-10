<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Tests\Support\HubHttp;

/**
 * Sign-in, the forced password change and the password reset, over real HTTP: PHP's
 * built-in server runs the app under /hub against a scratch database, and curl keeps
 * each "browser"'s session cookie (tests/Support/HubHttp.php). Mail is not set up (an empty secrets file).
 */
final class LoginFlowTest extends TestCase
{
    use HubHttp;

    private const DB = 'hub_test_login';
    private const GOOD_PASS = 'correct-horse-battery';

    private ?mysqli $root = null;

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
        $hash = password_hash(self::GOOD_PASS, PASSWORD_BCRYPT);
        $this->root->query("INSERT INTO users (idUsers, uidUsers, emailUsers, pwdUsers, deleted_at, must_change_password) VALUES
            (1, 'boss', 'boss@example.com', '$hash', NULL, 0),
            (2, 'gone', 'gone@example.com', '$hash', NOW(), 0),
            (3, 'newbie', 'newbie@example.com', '$hash', NULL, 1)");
        $this->root->query('INSERT INTO user_roles (user_id, role_id) SELECT 1, role_id FROM roles WHERE is_admin = 1');

        $this->env = [
            'HUB_BASE' => '/hub', 'DB_HOST' => $dsn['host'], 'DB_PORT' => (string) $dsn['port'],
            'DB_USER' => $dsn['user'], 'DB_PASS' => $dsn['pass'], 'DB_NAME' => self::DB,
        ];
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hub-login-' . bin2hex(random_bytes(6));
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

    /** A pwdReset row for $email expiring at $expires. @return array{0:string,1:string} selector, validator */
    private function resetRow(string $email, int $expires): array
    {
        $selector = bin2hex(random_bytes(8));
        $token = random_bytes(32);
        $hashed = hash('sha256', $token);
        $exp = (string) $expires;
        $stmt = $this->root->prepare('INSERT INTO pwdReset (pwdResetEmail, pwdResetSelector, pwdResetToken, pwdResetExpires) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('ssss', $email, $selector, $hashed, $exp);
        $stmt->execute();
        $stmt->close();
        return [$selector, bin2hex($token)];
    }

    private function scalar(string $sql): mixed
    {
        return $this->root->query($sql)->fetch_row()[0] ?? null;
    }

    public function test_good_login_lands_on_the_dashboard(): void
    {
        foreach (['boss', 'boss@example.com'] as $who) {
            $b = $this->browser();
            $r = $this->signIn($b, $who, self::GOOD_PASS);
            $this->assertSame(302, $r['status'], $who);
            $this->assertSame('/hub/index.php?login=success', $r['location'], $who);

            $r = $this->send($b, '/hub/index.php?login=success');
            $this->assertSame(200, $r['status'], $who);
            $this->assertStringContainsString('class="hub-welcome"', $r['body'], $who);
        }
    }

    public function test_sign_in_needs_the_page_token_and_gets_a_new_one(): void
    {
        $b = $this->browser();
        $r = $this->send($b, '/hub/includes/login.inc.php', ['mailuid' => 'boss', 'pwd' => self::GOOD_PASS, 'login-submit' => '']);
        $this->assertSame(302, $r['status']);
        $this->assertSame('/hub/index.php?error=formexpired', $r['location']);
        $r = $this->send($b, '/hub/index.php?error=formexpired');
        $this->assertStringContainsString('name="login-submit"', $r['body'], 'a post without the token signs nobody in');
        $this->assertStringContainsString('Your sign-in page had expired. Please try again.', $r['body']);

        $r = $this->send($b, '/hub/includes/login.inc.php', ['mailuid' => 'boss', 'pwd' => self::GOOD_PASS, 'login-submit' => '', 'csrf_token' => str_repeat('0', 64)]);
        $this->assertSame('/hub/index.php?error=formexpired', $r['location'], 'a wrong token is refused too');

        $before = $this->csrfFrom($this->send($b, '/hub/index.php')['body']);
        $r = $this->send($b, '/hub/includes/login.inc.php', ['mailuid' => 'boss', 'pwd' => self::GOOD_PASS, 'login-submit' => '', 'csrf_token' => $before]);
        $this->assertSame('/hub/index.php?login=success', $r['location']);
        $after = $this->csrfFrom($this->send($b, '/hub/change-password.php')['body']);
        $this->assertNotSame($before, $after, 'the signed-out page token does not carry into the signed-in session');
    }

    public function test_deleted_user_is_refused(): void
    {
        $b = $this->browser();
        $r = $this->signIn($b, 'gone', self::GOOD_PASS);
        $this->assertSame('/hub/index.php?error=nouser', $r['location']);

        $r = $this->send($b, '/hub/index.php');
        $this->assertStringContainsString('name="login-submit"', $r['body'], 'the refused user is not signed in');
    }

    public function test_wrong_password_unknown_user_and_empty_fields_are_refused(): void
    {
        $this->assertSame('/hub/index.php?error=wrongpwd', $this->signIn($this->browser(), 'boss', 'not-the-password')['location']);
        $this->assertSame('/hub/index.php?error=nouser', $this->signIn($this->browser(), 'nobody', self::GOOD_PASS)['location']);
        $this->assertSame('/hub/index.php?error=emptyfields', $this->signIn($this->browser(), 'boss', '')['location']);
        $this->assertSame('/hub/index.php', $this->send($this->browser(), '/hub/includes/login.inc.php')['location'], 'a GET goes to the sign-in page');
    }

    public function test_return_url_is_kept_only_inside_the_app(): void
    {
        $cases = [
            '/hub/userManagement.php?tab=roles' => '/hub/userManagement.php?tab=roles&login=success',
            'https://evil.example/hub/index.php' => '/hub/index.php?login=success',
            '//evil.example/hub/index.php' => '/hub/index.php?login=success',
            '/elsewhere/index.php' => '/hub/index.php?login=success',
        ];
        foreach ($cases as $returnUrl => $expected) {
            $r = $this->signIn($this->browser(), 'boss', self::GOOD_PASS, ['return_url' => $returnUrl]);
            $this->assertSame($expected, $r['location'], $returnUrl);
        }
    }

    public function test_must_change_user_sets_a_password_before_anything_else(): void
    {
        $b = $this->browser();
        $r = $this->signIn($b, 'newbie', self::GOOD_PASS);
        $this->assertSame('/hub/index.php?login=success', $r['location']);

        $r = $this->send($b, '/hub/index.php');
        $this->assertSame(302, $r['status']);
        $this->assertSame('/hub/change-password.php', $r['location']);

        $r = $this->send($b, '/hub/change-password.php');
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('Set Your Password', $r['body']);
        $this->assertStringContainsString('minlength="10"', $r['body']);
        $this->assertStringNotContainsString('name="current_pwd"', $r['body'], 'a temporary password is not asked for again');
        $token = $this->csrfFrom($r['body']);

        $short = ['new_pwd' => 'short-pwd', 'confirm_pwd' => 'short-pwd', 'change-password-submit' => '', 'csrf_token' => $token];
        $r = $this->send($b, '/hub/change-password.php', $short);
        $this->assertStringContainsString('Password must be at least 10 characters.', $r['body']);
        $this->assertSame('1', (string) $this->scalar('SELECT must_change_password FROM users WHERE idUsers = 3'));

        $new = 'a-brand-new-password';
        $r = $this->send($b, '/hub/change-password.php', ['new_pwd' => $new, 'confirm_pwd' => $new, 'change-password-submit' => '', 'csrf_token' => $token]);
        $this->assertStringContainsString('Password changed successfully', $r['body']);
        $this->assertSame('0', (string) $this->scalar('SELECT must_change_password FROM users WHERE idUsers = 3'));
        $this->assertTrue(password_verify($new, (string) $this->scalar('SELECT pwdUsers FROM users WHERE idUsers = 3')));

        $r = $this->send($b, '/hub/index.php');
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('class="hub-welcome"', $r['body']);
    }

    public function test_change_password_needs_the_current_one_and_a_token(): void
    {
        $b = $this->browser();
        $this->signIn($b, 'boss', self::GOOD_PASS);
        $r = $this->send($b, '/hub/change-password.php');
        $this->assertStringContainsString('name="current_pwd"', $r['body']);
        $token = $this->csrfFrom($r['body']);
        $new = 'another-good-password';

        $r = $this->send($b, '/hub/change-password.php', ['current_pwd' => self::GOOD_PASS, 'new_pwd' => $new, 'confirm_pwd' => $new, 'change-password-submit' => '']);
        $this->assertSame(403, $r['status'], 'no token, no change');

        $r = $this->send($b, '/hub/change-password.php', ['current_pwd' => 'wrong-password', 'new_pwd' => $new, 'confirm_pwd' => $new, 'change-password-submit' => '', 'csrf_token' => $token]);
        $this->assertStringContainsString('Current password is incorrect.', $r['body']);
        $this->assertTrue(password_verify(self::GOOD_PASS, (string) $this->scalar('SELECT pwdUsers FROM users WHERE idUsers = 1')));

        $r = $this->send($b, '/hub/change-password.php', ['current_pwd' => self::GOOD_PASS, 'new_pwd' => $new, 'confirm_pwd' => $new, 'change-password-submit' => '', 'csrf_token' => $token]);
        $this->assertStringContainsString('Password changed successfully', $r['body']);
        $this->assertTrue(password_verify($new, (string) $this->scalar('SELECT pwdUsers FROM users WHERE idUsers = 1')));
    }

    public function test_signed_out_change_password_goes_to_sign_in(): void
    {
        $r = $this->send($this->browser(), '/hub/change-password.php');
        $this->assertSame('/hub/index.php', $r['location']);
    }

    public function test_reset_request_without_mail_set_up_says_so(): void
    {
        $b = $this->browser();
        $r = $this->send($b, '/hub/includes/reset-request.inc.php', ['email' => 'boss@example.com', 'reset-request-submit' => '']);
        $this->assertSame(302, $r['status']);
        $this->assertSame('/hub/reset-password.php?error=nomail', $r['location']);
        $this->assertSame('0', (string) $this->scalar('SELECT COUNT(*) FROM pwdReset'));

        $r = $this->send($b, '/hub/reset-password.php?error=nomail');
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('Password reset by email is not set up. Ask your administrator to reset your password.', $r['body']);
        $this->assertStringNotContainsString('An error occurred', $r['body']);
        $this->assertStringContainsString('<main class="hub-plain">', $r['body']);
    }

    public function test_reset_request_with_an_unreachable_mail_server_says_so(): void
    {
        // A port nothing listens on.
        $sock = stream_socket_server('tcp://127.0.0.1:0');
        $deadPort = (int) substr((string) strrchr((string) stream_socket_get_name($sock, false), ':'), 1);
        fclose($sock);
        $secrets = $this->dir . DIRECTORY_SEPARATOR . 'secrets.php';
        file_put_contents($secrets, '<?php return ' . var_export(['SMTP' => [
            'host' => '127.0.0.1', 'port' => $deadPort, 'secure' => '', 'from' => 'hub@example.com',
        ]], true) . ';');
        $this->stopServer();
        $this->startServer($secrets);

        $b = $this->browser();
        $r = $this->send($b, '/hub/includes/reset-request.inc.php', ['email' => 'nobody@example.com', 'reset-request-submit' => '']);
        $this->assertSame('/hub/reset-password.php?reset=success', $r['location'], 'an unknown address gets the same answer');
        $this->assertSame('0', (string) $this->scalar('SELECT COUNT(*) FROM pwdReset'), 'and no token');

        $r = $this->send($b, '/hub/includes/reset-request.inc.php', ['email' => 'gone@example.com', 'reset-request-submit' => '']);
        $this->assertSame('/hub/reset-password.php?reset=success', $r['location']);
        $this->assertSame('0', (string) $this->scalar('SELECT COUNT(*) FROM pwdReset'), 'a switched-off login gets no token');

        $r = $this->send($b, '/hub/includes/reset-request.inc.php', ['email' => 'not-an-address', 'reset-request-submit' => '']);
        $this->assertSame('/hub/reset-password.php?error=invalidmail', $r['location']);

        $r = $this->send($b, '/hub/includes/reset-request.inc.php', ['email' => 'boss@example.com', 'reset-request-submit' => '']);
        $this->assertSame('/hub/reset-password.php?error=mailfail', $r['location']);
        $this->assertSame('1', (string) $this->scalar("SELECT COUNT(*) FROM pwdReset WHERE pwdResetEmail = 'boss@example.com' AND pwdResetToken REGEXP '^[0-9a-f]{64}$'"));

        $r = $this->send($b, '/hub/reset-password.php?error=mailfail');
        $this->assertStringContainsString('The reset email could not be sent. Ask your administrator.', $r['body']);
        $this->assertStringNotContainsString('An error occurred', $r['body']);
    }

    public function test_reset_link_sets_a_new_password_once(): void
    {
        // A second active login that shares the address keeps its own password.
        $twinHash = password_hash('the-twin-password', PASSWORD_BCRYPT);
        $this->root->query("INSERT INTO users (idUsers, uidUsers, emailUsers, pwdUsers) VALUES (4, 'twin', 'boss@example.com', '$twinHash')");
        [$selector, $validator] = $this->resetRow('boss@example.com', time() + 600);
        $q = '?selector=' . $selector . '&validator=' . $validator;

        $b = $this->browser();
        $r = $this->send($b, '/hub/create-new-password.php' . $q);
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('name="reset-password-submit"', $r['body']);
        $this->assertStringContainsString('minlength="10"', $r['body']);
        $this->assertStringContainsString('action="/hub/includes/reset-password.inc.php"', $r['body']);

        $form = ['selector' => $selector, 'validator' => $validator, 'reset-password-submit' => ''];
        $r = $this->send($b, '/hub/includes/reset-password.inc.php', $form + ['pwd' => 'too-short', 'pwd-repeat' => 'too-short']);
        $this->assertSame('/hub/create-new-password.php' . $q . '&error=weakpwd', $r['location']);
        $r = $this->send($b, $r['location']);
        $this->assertStringContainsString('Password must be at least 10 characters.', $r['body']);

        $new = 'reset-to-this-one';
        $r = $this->send($b, '/hub/includes/reset-password.inc.php', $form + ['pwd' => $new, 'pwd-repeat' => $new]);
        $this->assertSame('/hub/index.php?newpwd=success', $r['location']);
        $this->assertTrue(password_verify($new, (string) $this->scalar('SELECT pwdUsers FROM users WHERE idUsers = 1')));
        $this->assertTrue(password_verify('the-twin-password', (string) $this->scalar('SELECT pwdUsers FROM users WHERE idUsers = 4')));
        $this->assertSame('0', (string) $this->scalar('SELECT COUNT(*) FROM pwdReset'));

        $r = $this->send($b, '/hub/includes/reset-password.inc.php', $form + ['pwd' => 'yet-another-password', 'pwd-repeat' => 'yet-another-password']);
        $this->assertSame('/hub/reset-password.php?error=expired', $r['location'], 'a used link does not work twice');
        $this->assertTrue(password_verify($new, (string) $this->scalar('SELECT pwdUsers FROM users WHERE idUsers = 1')));
    }

    public function test_a_wrong_or_expired_reset_link_changes_nothing(): void
    {
        $new = 'should-not-be-set';
        $form = ['reset-password-submit' => '', 'pwd' => $new, 'pwd-repeat' => $new];

        // A live selector with one validator digit changed.
        [$selector, $validator] = $this->resetRow('boss@example.com', time() + 600);
        $validator[0] = $validator[0] === 'a' ? 'b' : 'a';
        $r = $this->send($this->browser(), '/hub/includes/reset-password.inc.php', $form + ['selector' => $selector, 'validator' => $validator]);
        $this->assertSame('/hub/reset-password.php?error=expired', $r['location'], 'wrong validator');
        $this->assertTrue(password_verify(self::GOOD_PASS, (string) $this->scalar('SELECT pwdUsers FROM users WHERE idUsers = 1')));

        // A right validator one second past its expiry.
        $this->root->query('DELETE FROM pwdReset');
        [$selector, $validator] = $this->resetRow('boss@example.com', time() - 1);
        $r = $this->send($this->browser(), '/hub/includes/reset-password.inc.php', $form + ['selector' => $selector, 'validator' => $validator]);
        $this->assertSame('/hub/reset-password.php?error=expired', $r['location'], 'expired link');
        $this->assertTrue(password_verify(self::GOOD_PASS, (string) $this->scalar('SELECT pwdUsers FROM users WHERE idUsers = 1')));
    }
}
