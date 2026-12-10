<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Tests\Support\HubHttp;

/** examples/hello.php behind the page gate, over real HTTP under /hub (tests/Support/HubHttp.php). */
final class PageAccessHttpTest extends TestCase
{
    use HubHttp;

    private const DB = 'hub_test_page_access';
    private const PASS = 'correct-horse-battery';

    private ?mysqli $root = null;
    private int $staffRole = 0;
    private int $pageId = 0;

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
        $this->root->query("INSERT INTO user_roles (user_id, role_id) VALUES (2, {$this->staffRole})");

        // The page's menu row, under Administration (p_id 2); menu_add_row() grants it to Administrators only.
        require_once __DIR__ . '/../../includes/menu_add_lib.php';
        $this->pageId = menu_add_row($this->root, 2, 'Hello', 'examples/hello.php', null, null, false);

        $this->env = [
            'HUB_BASE' => '/hub', 'DB_HOST' => $dsn['host'], 'DB_PORT' => (string) $dsn['port'],
            'DB_USER' => $dsn['user'], 'DB_PASS' => $dsn['pass'], 'DB_NAME' => self::DB,
        ];
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hub-access-' . bin2hex(random_bytes(6));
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

    private function as(string $who): \CurlHandle
    {
        $b = $this->browser();
        $this->assertSame('/hub/index.php?login=success', $this->signIn($b, $who, self::PASS)['location'], $who);
        return $b;
    }

    public function test_a_role_without_the_grant_is_refused_then_let_in_once_granted(): void
    {
        $b = $this->as('alice');
        $r = $this->send($b, '/hub/examples/hello.php');
        $this->assertSame(403, $r['status']);
        $this->assertStringContainsString('Not allowed', $r['body']);
        $this->assertStringNotContainsString('class="ds-shell"', $r['body'], 'the refusal card does not need the header');

        $this->root->query("INSERT INTO role_permissions (role_id, p_id) VALUES ({$this->staffRole}, {$this->pageId})");
        $r = $this->send($b, '/hub/examples/hello.php');
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('Administrators', $r['body']);
    }

    public function test_an_admin_passes(): void
    {
        $r = $this->send($this->as('boss'), '/hub/examples/hello.php');
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('Administrators', $r['body']);
    }

    public function test_signed_out_goes_to_the_sign_in_page(): void
    {
        $r = $this->send($this->browser(), '/hub/examples/hello.php');
        $this->assertSame(302, $r['status']);
        $this->assertStringContainsString('/hub/index.php', (string) $r['location']);
    }

    public function test_a_script_request_gets_json(): void
    {
        $r = $this->send($this->as('alice'), '/hub/examples/hello.php', null, ['X-Requested-With: XMLHttpRequest']);
        $this->assertSame(403, $r['status']);
        $this->assertSame(['success' => false, 'error' => 'Forbidden'], json_decode($r['body'], true));
    }

    public function test_path_info_does_not_slip_past_the_gate(): void
    {
        $r = $this->send($this->as('alice'), '/hub/examples/hello.php/extra');
        // The harness router strips the extra path and runs the page with PATH_INFO set, as Apache/nginx do.
        $this->assertSame(403, $r['status']);
        $this->assertStringNotContainsString('Administrators', $r['body']);
    }

    public function test_an_admin_viewing_as_an_ungranted_user_is_judged_by_that_user(): void
    {
        $b = $this->as('boss');
        $token = $this->csrfFrom($this->send($b, '/hub/index.php')['body']);
        $this->send($b, '/hub/index.php', ['impersonate' => '2', 'csrf_token' => $token]);
        $this->assertSame(403, $this->send($b, '/hub/examples/hello.php')['status']);

        $token = $this->csrfFrom($this->send($b, '/hub/index.php')['body']);
        $this->send($b, '/hub/index.php', ['stop_impersonate' => '1', 'csrf_token' => $token]);
        $this->assertSame(200, $this->send($b, '/hub/examples/hello.php')['status']);
    }

    public function test_a_granted_user_is_let_in_on_the_path_info_url(): void
    {
        $this->root->query("INSERT INTO role_permissions (role_id, p_id) VALUES ({$this->staffRole}, {$this->pageId})");
        $r = $this->send($this->as('alice'), '/hub/examples/hello.php/extra');
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('Administrators', $r['body']);
    }

    public function test_the_gate_included_inside_a_function_refuses_even_an_admin_and_says_why(): void
    {
        $r = $this->send($this->as('boss'), '/hub/tests/fixtures/gate_in_function.php');
        $this->assertSame(403, $r['status']);
        $this->assertStringNotContainsString('LEAKED', $r['body']);
        $this->assertStringContainsString('include the gate at file scope', (string) file_get_contents($this->dir . DIRECTORY_SEPARATOR . 'server.log'));
    }
}
