<?php
use PHPUnit\Framework\TestCase;

final class DoctorTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/../../bin/doctor_lib.php';
    }

    private function byName(array $checks, string $name): ?array
    {
        foreach ($checks as $c) {
            if ($c['name'] === $name) {
                return $c;
            }
        }
        return null;
    }

    public function test_missing_tables_reported(): void
    {
        $checks = doctor_checks(null);
        $db = $this->byName($checks, 'Database');
        $this->assertNotNull($db);
        $this->assertFalse($db['ok']);
        $this->assertSame('no connection', $db['detail']);
        foreach ($checks as $c) {
            $this->assertStringStartsNotWith('Table ', $c['name'], 'no table checks without a connection');
        }
    }

    public function test_the_connection_reason_is_shown(): void
    {
        $db = $this->byName(doctor_checks(null, '', "Access denied for user 'hub'@'localhost' (using password: YES)"), 'Database');
        $this->assertFalse($db['ok']);
        $this->assertSame("no connection: Access denied for user 'hub'@'localhost' (using password: YES)", $db['detail']);
    }

    public function test_the_command_line_prints_the_reason_but_never_the_password(): void
    {
        $root = dirname(__DIR__, 2);
        $env = array_diff_key(getenv(), array_flip(['HUB_BASE', 'APP_NAME', 'APP_TZ', 'DB_HOST', 'DB_PORT', 'DB_USER', 'DB_PASS', 'DB_NAME', 'APP_URL']));
        $env = ['HUB_SECRETS_FILE' => realpath($root . '/tests/fixtures/empty_secrets.php'),
            'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_USER' => 'hub', 'DB_PASS' => 'secretpass'] + $env;
        $proc = proc_open([PHP_BINARY, $root . '/bin/doctor.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(1, proc_close($proc));
        $this->assertMatchesRegularExpression('/^\[FAIL\] Database - no connection: \S/m', $out);
        $this->assertStringNotContainsString('secretpass', $out);
    }

    public function test_base_mismatch(): void
    {
        $this->assertFalse(doctor_base_ok('/hub', '/index.php'));
        $this->assertTrue(doctor_base_ok('/hub', '/hub/index.php'));
        $this->assertTrue(doctor_base_ok('', '/hub/index.php'));
        $this->assertTrue(doctor_base_ok('/hub', ''));
    }

    public function test_base_detail_on_the_command_line_asks_for_a_browser_check(): void
    {
        $this->assertSame("HUB_BASE is '/hub' (verify in the browser: the sign-in page must load with styling)", doctor_base_detail('/hub', ''));
        $this->assertSame("HUB_BASE ''", doctor_base_detail('', ''));
        $this->assertSame("HUB_BASE '/hub'", doctor_base_detail('/hub', '/hub/bin/doctor.php'));
        $this->assertStringContainsString('fix HUB_BASE in includes/secrets.php', doctor_base_detail('/hub', '/bin/doctor.php'));
    }

    public function test_secrets_check_is_skipped_on_windows(): void
    {
        $this->assertNull(doctor_secrets_check(__FILE__, 'Windows'));
    }

    public function test_secrets_check_is_skipped_before_secrets_php_exists(): void
    {
        $this->assertNull(doctor_secrets_check(__DIR__ . '/no-such-secrets.php', 'Linux'));
    }

    public function test_secrets_verdict_by_group_and_mode(): void
    {
        $this->assertTrue(doctor_secrets_verdict('www-data', 0100640)['ok']);
        $this->assertTrue(doctor_secrets_verdict('apache', 0100640)['ok']);
        $this->assertTrue(doctor_secrets_verdict('owner', 0100644)['ok'], 'readable by every account');
        $this->assertFalse(doctor_secrets_verdict('owner', 0100640)['ok'], "the editor's own group");
        $this->assertFalse(doctor_secrets_verdict('www-data', 0100600)['ok'], 'the right group, but the group cannot read');
        $warn = doctor_secrets_verdict('owner', 0100640);
        $this->assertSame('secrets.php readable by the web server', $warn['name']);
        $this->assertStringContainsString('group owner, mode 640', $warn['detail']);
        $this->assertStringContainsString('sudo chgrp www-data includes/secrets.php && chmod 640 includes/secrets.php', $warn['detail']);
    }

    public function test_a_secrets_file_outside_the_web_server_group_warns(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'sec');
        try {
            chmod($file, 0640);
            $check = doctor_secrets_check($file);
            if (PHP_OS_FAMILY === 'Windows') {
                $this->assertNull($check, 'Windows has no file groups: the check is skipped');
                return;
            }
            $group = function_exists('posix_getgrgid') ? (posix_getgrgid(filegroup($file))['name'] ?? '') : '';
            if (in_array($group, ['www-data', 'apache'], true)) {
                $this->markTestSkipped('the test runs in the web server group');
            }
            $this->assertNotNull($check);
            $this->assertFalse($check['ok']);
            $this->assertStringContainsString('sudo chgrp www-data includes/secrets.php', $check['detail']);
        } finally {
            @unlink($file);
        }
    }

    public function test_core_checks_present(): void
    {
        $names = array_column(doctor_checks(null), 'name');
        foreach (['PHP version', 'Extension mysqli', 'Extension mbstring', 'Extension openssl', 'Extension json', 'uploads/ writable', 'Base path'] as $n) {
            $this->assertContains($n, $names);
        }
    }
}
