<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Tests\Support\HeaderRenderer;

/**
 * header.php + footer.php against a real database: the signed-in shell under /hub,
 * "View as" only by POST with the session's token, and a database without tables.
 */
final class HeaderShellTest extends TestCase
{
    private const DB = 'hub_test_header';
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
    }

    protected function tearDown(): void
    {
        if ($this->root) {
            $this->root->query('DROP DATABASE IF EXISTS ' . self::DB);
            $this->root->close();
        }
    }

    private function runFile(string $file): void
    {
        $this->root->multi_query((string) file_get_contents(__DIR__ . '/../../sql/' . $file));
        do {
            if ($r = $this->root->store_result()) {
                $r->free();
            }
        } while ($this->root->more_results() && $this->root->next_result());
    }

    /** Schema + seed, an administrator (id 1) and a user with no role (id 2). */
    private function seed(): void
    {
        $this->runFile('schema.sql');
        $this->runFile('seed.sql');
        $hash = password_hash('irrelevant-pass', PASSWORD_DEFAULT);
        $this->root->query("INSERT INTO users (idUsers, uidUsers, emailUsers, pwdUsers) VALUES
            (1, 'boss', 'boss@example.com', '$hash'), (2, 'alice', 'alice@example.com', '$hash')");
        $this->root->query("INSERT INTO user_roles (user_id, role_id) SELECT 1, role_id FROM roles WHERE is_admin = 1");
    }

    private const ADMIN = ['userId' => 1, 'userUid' => 'boss', 'csrf_token' => 'tok'];

    private function assertClean(string $out): void
    {
        foreach (['Fatal error', 'Warning:', 'Notice:', 'Deprecated:', 'Stack trace'] as $bad) {
            $this->assertStringNotContainsString($bad, $out);
        }
    }

    public function test_signed_in_shell_renders_under_base(): void
    {
        $this->seed();
        [$out, , $status] = HeaderRenderer::render($this->env, ['session' => self::ADMIN]);
        $this->assertClean($out);
        $this->assertSame(200, $status);
        $this->assertStringContainsString('class="ds-shell"', $out);
        $this->assertStringContainsString('href="/hub/userManagement.php"', $out);
        $this->assertStringContainsString('src="/hub/img/logo.svg"', $out);
        $this->assertStringContainsString('data-hub-base="/hub"', $out);
        $this->assertStringContainsString('fetch("/hub/fav_toggle.php"', $out);
        $this->assertStringContainsString('fetch("/hub/fav_reorder.php"', $out);
        $this->assertStringContainsString('register("/hub/sw.js")', $out);
        $this->assertStringContainsString('page body', $out);
        $this->assertDoesNotMatchRegularExpression('#\b(src|href|action)\s*=\s*["\']?(https?:)?//#i', $out);
        $this->assertDoesNotMatchRegularExpression('#\b(src|href|action)\s*=\s*["\']/(?!hub/)#', $out, 'a root-relative URL that skips the base');
        $this->assertStringNotContainsString('Database not', $out);
    }

    public function test_signed_out_layouts(): void
    {
        $this->seed();
        [$out] = HeaderRenderer::render($this->env);
        $this->assertClean($out);
        $this->assertStringContainsString('<main class="ds-auth">', $out);
        $this->assertStringNotContainsString('ds-shell', $out);

        $page = '/hub/reset-password.php';
        [$out] = HeaderRenderer::render($this->env, ['server' => ['SCRIPT_NAME' => $page, 'PHP_SELF' => $page, 'REQUEST_URI' => $page]]);
        $this->assertClean($out);
        $this->assertStringContainsString('<main class="hub-plain">', $out);
        $this->assertStringContainsString('page body', $out);
    }

    public function test_view_as_needs_post_with_token(): void
    {
        $this->seed();

        [, $s] = HeaderRenderer::render($this->env, ['session' => self::ADMIN, 'get' => ['impersonate' => '2']]);
        $this->assertSame(1, $s['userId'], 'a GET link must not switch users');

        $post = ['REQUEST_METHOD' => 'POST'];
        [, $s] = HeaderRenderer::render($this->env, ['session' => self::ADMIN, 'server' => $post, 'post' => ['impersonate' => '2']]);
        $this->assertSame(1, $s['userId'], 'a POST without the token must not switch users');

        // A failed "View as" (no such user, or yourself) leaves the admin as they were, not viewing as themselves.
        foreach (['99', '1'] as $target) {
            [, $s] = HeaderRenderer::render($this->env, ['session' => self::ADMIN, 'server' => $post, 'post' => ['impersonate' => $target, 'csrf_token' => 'tok']]);
            $this->assertSame(1, $s['userId']);
            $this->assertArrayNotHasKey('impersonate_real_userId', $s, "View as $target");
        }

        [, $s] = HeaderRenderer::render($this->env, ['session' => self::ADMIN, 'server' => $post, 'post' => ['impersonate' => '2', 'csrf_token' => 'tok']]);
        $this->assertSame(2, $s['userId']);
        $this->assertSame('alice', $s['userUid']);
        $this->assertSame(1, $s['impersonate_real_userId']);

        [$out] = HeaderRenderer::render($this->env, ['session' => $s]);
        $this->assertClean($out);
        $this->assertStringContainsString('name="stop_impersonate"', $out);

        [, $s] = HeaderRenderer::render($this->env, ['session' => $s, 'server' => $post, 'post' => ['stop_impersonate' => '1', 'csrf_token' => 'tok']]);
        $this->assertSame(1, $s['userId']);
        $this->assertArrayNotHasKey('impersonate_real_userId', $s);
    }

    public function test_non_admin_cannot_view_as(): void
    {
        $this->seed();
        $alice = ['userId' => 2, 'userUid' => 'alice', 'csrf_token' => 'tok'];
        [, $s] = HeaderRenderer::render($this->env, ['session' => $alice, 'server' => ['REQUEST_METHOD' => 'POST'], 'post' => ['impersonate' => '1', 'csrf_token' => 'tok']]);
        $this->assertSame(2, $s['userId']);
    }

    /** A fresh install: the database exists, the tables do not. Signed out is the real case (nobody can sign in yet). */
    public function test_missing_tables_renders_card(): void
    {
        foreach (['signed out' => [], 'signed in' => self::ADMIN] as $who => $session) {
            [$out, , $status] = HeaderRenderer::render($this->env, ['session' => $session]);
            $this->assertClean($out);
            $this->assertStringContainsString('Database not ready', $out, $who);
            $text = preg_replace('/\s+/', ' ', strip_tags(substr($out, (int) strpos($out, '<body'))));
            $this->assertStringContainsString('The database has no tables yet. Apply sql/schema.sql and sql/seed.sql, then run php bin/doctor.php.', $text, $who);
            $this->assertStringNotContainsString('page body', $out, $who);
            $this->assertSame(503, $status, $who);
        }
    }
}
