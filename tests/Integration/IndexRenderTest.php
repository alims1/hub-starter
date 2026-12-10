<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Tests\Support\HeaderRenderer;

/** index.php against a real database: the sign-in form when signed out, the welcome card when signed in. */
final class IndexRenderTest extends TestCase
{
    private const DB = 'hub_test_index';
    private ?mysqli $root = null;
    private array $env = [];

    protected function setUp(): void
    {
        $raw = getenv('HUB_TEST_DSN');
        if ($raw === false || $raw === '') {
            $this->markTestSkipped('HUB_TEST_DSN (host:port:user:pass) not set');
        }
        $p = explode(':', $raw, 4);
        $dsn = ['host' => $p[0], 'port' => (int) ($p[1] ?? 3306), 'user' => $p[2] ?? 'root', 'pass' => $p[3] ?? ''];
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->root = new mysqli($dsn['host'], $dsn['user'], $dsn['pass'], '', $dsn['port']);
        $this->root->set_charset('utf8mb4');
        $this->root->query('DROP DATABASE IF EXISTS ' . self::DB);
        $this->root->query('CREATE DATABASE ' . self::DB . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->root->select_db(self::DB);
        $this->env = [
            'HUB_BASE' => '/hub', 'DB_HOST' => $dsn['host'], 'DB_PORT' => (string) $dsn['port'],
            'DB_USER' => $dsn['user'], 'DB_PASS' => $dsn['pass'], 'DB_NAME' => self::DB,
        ];
        foreach (['schema.sql', 'seed.sql'] as $file) {
            $this->root->multi_query((string) file_get_contents(__DIR__ . '/../../sql/' . $file));
            do {
                if ($r = $this->root->store_result()) {
                    $r->free();
                }
            } while ($this->root->more_results() && $this->root->next_result());
        }
        $hash = password_hash('irrelevant-pass', PASSWORD_DEFAULT);
        $this->root->query("INSERT INTO users (idUsers, uidUsers, firstNameUsers, emailUsers, pwdUsers) VALUES
            (1, 'boss', 'Pat', 'boss@example.com', '$hash'), (2, 'alice', NULL, 'alice@example.com', '$hash')");
        $this->root->query('INSERT INTO user_roles (user_id, role_id) SELECT 1, role_id FROM roles WHERE is_admin = 1');
    }

    protected function tearDown(): void
    {
        if ($this->root) {
            $this->root->query('DROP DATABASE IF EXISTS ' . self::DB);
            $this->root->close();
        }
    }

    /** @return string the page body for a request to index.php */
    private function page(array $session = []): string
    {
        [$out, , $status] = HeaderRenderer::render($this->env, ['session' => $session, 'page' => 'index.php']);
        foreach (['Fatal error', 'Warning:', 'Notice:', 'Deprecated:', 'Stack trace'] as $bad) {
            $this->assertStringNotContainsString($bad, $out);
        }
        $this->assertSame(200, $status);
        return $out;
    }

    public function test_signed_out_shows_the_password_form_only(): void
    {
        $out = $this->page();
        $this->assertStringContainsString('name="login-submit"', $out);
        $this->assertStringContainsString('action="/hub/includes/login.inc.php"', $out);
        $this->assertStringContainsString('name="mailuid"', $out);
        $this->assertStringContainsString('href="/hub/reset-password.php"', $out);
        $this->assertStringContainsString('src="/hub/img/logo.svg"', $out);
        $this->assertStringNotContainsString('hub-welcome', $out);
        foreach (['ent' . 'ra', 'micro' . 'soft', 'ss' . 'o'] as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $out);
        }
    }

    public function test_signed_in_greets_by_first_name_then_username(): void
    {
        $out = $this->page(['userId' => 1, 'userUid' => 'boss', 'csrf_token' => 'tok']);
        $this->assertStringContainsString('class="hub-welcome"', $out);
        $this->assertMatchesRegularExpression('#Welcome to [^<]+, Pat\.#', $out);
        $this->assertStringContainsString('href="/hub/docs/building-pages.md"', $out);
        $this->assertStringNotContainsString('name="login-submit"', $out);

        $out = $this->page(['userId' => 2, 'userUid' => 'alice', 'csrf_token' => 'tok']);
        $this->assertMatchesRegularExpression('#Welcome to [^<]+, alice\.#', $out);
    }

    public function test_example_link_follows_the_grant(): void
    {
        $this->root->query("INSERT INTO menus (p_id, p_order, p_parent_id, p_title, p_dynamic_address) VALUES (20, 1, 0, 'Example', 'examples/hello.php')");
        $admin = ['userId' => 1, 'userUid' => 'boss', 'csrf_token' => 'tok'];
        $alice = ['userId' => 2, 'userUid' => 'alice', 'csrf_token' => 'tok'];

        $this->assertStringContainsString('href="/hub/examples/hello.php"', $this->page($admin));
        $this->assertStringNotContainsString('Open the example page', $this->page($alice));

        $this->root->query("INSERT INTO roles (role_id, role_name, is_admin) VALUES (50, 'Readers', 0)");
        $this->root->query('INSERT INTO user_roles (user_id, role_id) VALUES (2, 50)');
        $this->root->query('INSERT INTO role_permissions (role_id, p_id) VALUES (50, 20)');
        $this->assertStringContainsString('Open the example page', $this->page($alice));
    }
}
