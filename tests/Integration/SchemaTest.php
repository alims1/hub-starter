<?php
use PHPUnit\Framework\TestCase;

final class SchemaTest extends TestCase
{
    private ?mysqli $root = null;
    private array $dsn = [];

    protected function setUp(): void
    {
        $raw = getenv('HUB_TEST_DSN');
        if ($raw === false || $raw === '') {
            $this->markTestSkipped('HUB_TEST_DSN (host:port:user:pass) not set');
        }
        $p = explode(':', $raw, 4);
        $this->dsn = ['host' => $p[0], 'port' => (int) ($p[1] ?? 3306), 'user' => $p[2] ?? 'root', 'pass' => $p[3] ?? ''];
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->root = new mysqli($this->dsn['host'], $this->dsn['user'], $this->dsn['pass'], '', $this->dsn['port']);
        $this->root->set_charset('utf8mb4');
        $this->root->query('DROP DATABASE IF EXISTS hub_test');
        $this->root->query('CREATE DATABASE hub_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->root->select_db('hub_test');
    }

    protected function tearDown(): void
    {
        if ($this->root) {
            $this->root->query('DROP DATABASE IF EXISTS hub_test');
            $this->root->close();
        }
    }

    private function runFile(string $file): void
    {
        $sql = file_get_contents(__DIR__ . '/../../sql/' . $file);
        $this->root->multi_query($sql);
        do {
            if ($r = $this->root->store_result()) {
                $r->free();
            }
        } while ($this->root->more_results() && $this->root->next_result());
    }

    private function n(string $sql): int
    {
        return (int) $this->root->query($sql)->fetch_row()[0];
    }

    private function seedAdmin(string ...$args): array
    {
        return $this->seedAdminWith([], ...$args);
    }

    /** @param array<string,string> $override config values that replace the scratch database's */
    private function seedAdminWith(array $override, string ...$args): array
    {
        $env = $override + [
            'DB_HOST' => $this->dsn['host'], 'DB_PORT' => (string) $this->dsn['port'],
            'DB_USER' => $this->dsn['user'], 'DB_PASS' => $this->dsn['pass'], 'DB_NAME' => 'hub_test',
            'HUB_SECRETS_FILE' => realpath(__DIR__ . '/../fixtures/empty_secrets.php'),
        ];
        $cmd = array_merge([PHP_BINARY, realpath(__DIR__ . '/../../bin/seed_admin.php')], $args);
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, array_merge(getenv(), $env));
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($proc), trim($out)];
    }

    public function test_schema_seed_and_admin(): void
    {
        $this->runFile('schema.sql');
        $this->runFile('seed.sql');
        $this->runFile('seed.sql'); // idempotent

        $this->assertSame(7, $this->n("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='hub_test'"));
        $this->assertSame(1, $this->n('SELECT COUNT(*) FROM roles'));
        $this->assertSame(7, $this->n('SELECT COUNT(*) FROM menus'));
        $this->assertSame(7, $this->n('SELECT COUNT(*) FROM role_permissions'));

        [$code, $out] = $this->seedAdmin('--user=boss', '--email=boss@example.com', '--password=correct-horse-9');
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString("Admin 'boss' ready. Sign in at the hub's address in your browser.", $out);
        [$code] = $this->seedAdmin('--user=boss', '--email=boss@example.com', '--password=another-pass-12');
        $this->assertSame(0, $code);
        $this->assertSame(1, $this->n('SELECT COUNT(*) FROM users'));
        $this->assertSame(1, $this->n('SELECT COUNT(*) FROM user_roles'));
        $hash = $this->root->query("SELECT pwdUsers FROM users WHERE uidUsers='boss'")->fetch_row()[0];
        $this->assertTrue(password_verify('another-pass-12', $hash));

        [$code, $out] = $this->seedAdmin('--user=weak', '--email=w@example.com', '--password=short');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('10 characters', $out);
        $this->assertSame(1, $this->n('SELECT COUNT(*) FROM users'));
    }

    public function test_seed_admin_says_what_is_missing(): void
    {
        $args = ['--user=boss', '--email=boss@example.com', '--password=correct-horse-9'];

        [$code, $out] = $this->seedAdmin(...$args);
        $this->assertSame(1, $code);
        $this->assertSame('The database has no tables yet. Run sql/schema.sql and then sql/seed.sql first.', $out);

        $this->runFile('schema.sql');
        [$code, $out] = $this->seedAdmin(...$args);
        $this->assertSame(1, $code);
        $this->assertSame('The Administrators role is missing. Run sql/seed.sql first.', $out);
        $this->assertSame(0, $this->n('SELECT COUNT(*) FROM users'), 'no account without the role');

        [$code, $out] = $this->seedAdminWith(['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_USER' => 'hub', 'DB_PASS' => 'secretpass'], ...$args);
        $this->assertSame(1, $code);
        $this->assertStringStartsWith('Could not connect to the database at 127.0.0.1:1 as hub: ', $out);
        $this->assertStringEndsWith('. Check includes/secrets.php.', $out);
        $this->assertStringNotContainsString('secretpass', $out);
        $this->assertStringNotContainsString('Fatal error', $out);
    }
}
