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
        $this->assertFalse(doctor_secrets_verdict('owner', 0100640)['ok'], "the editor's own group");
        $this->assertFalse(doctor_secrets_verdict('www-data', 0100600)['ok'], 'the right group, but the group cannot read');
        $this->assertFalse(doctor_secrets_verdict('owner', 0100600)['ok'], 'the wrong group, and the group cannot read');
        $warn = doctor_secrets_verdict('owner', 0100640);
        $this->assertSame('secrets.php readable by the web server', $warn['name']);
        $this->assertStringContainsString('group owner, mode 640', $warn['detail']);
        $this->assertStringContainsString('sudo chgrp www-data includes/secrets.php && sudo chmod 640 includes/secrets.php', $warn['detail']);
    }

    public function test_a_secrets_php_every_account_can_read_warns(): void
    {
        foreach ([['owner', 0100644], ['www-data', 0100644], ['www-data', 0100664], ['owner', 0100664], ['apache', 0100604]] as [$group, $perms]) {
            $v = doctor_secrets_verdict($group, $perms);
            $label = sprintf('group %s, mode %o', $group, $perms & 0777);
            $this->assertFalse($v['ok'], $label);
            $this->assertSame('secrets.php readable by the web server', $v['name'], $label);
            $this->assertStringContainsString($label, $v['detail']);
            $this->assertStringContainsString('every account on this machine can read it: run the permission lines', $v['detail'], $label);
        }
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

    /** A fresh folder in the system temp folder; removed by rmTree(). */
    private function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/doctor-' . bin2hex(random_bytes(6));
        mkdir($dir, 0700);
        return $dir;
    }

    private function rmTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $f) {
            if ($f !== '.' && $f !== '..') {
                $p = $dir . '/' . $f;
                is_dir($p) ? $this->rmTree($p) : @unlink($p);
            }
        }
        @rmdir($dir);
    }

    public function test_secrets_php_on_disk_by_mode(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Windows has no file groups: the check is skipped there');
        }
        $dir = $this->tempDir();
        try {
            $file = $dir . '/secrets.php';
            file_put_contents($file, '<?php return [];');
            $webGroup = in_array(doctor_group_name((int) filegroup($file)), ['www-data', 'apache'], true);
            foreach ([0644 => 'every account', 0664 => 'every account', 0600 => 'Apache cannot read it'] as $mode => $why) {
                chmod($file, $mode);
                $check = doctor_secrets_check($file, 'Linux');
                $this->assertNotNull($check);
                $this->assertFalse($check['ok'], sprintf('mode %o', $mode));
                $this->assertStringContainsString($why, $check['detail'], sprintf('mode %o', $mode));
            }
            chmod($file, 0640);
            $this->assertSame($webGroup, doctor_secrets_check($file, 'Linux')['ok'],
                'mode 640 is ok only in the web server group (the test runs in its own group)');
        } finally {
            $this->rmTree($dir);
        }
    }

    public function test_includes_check_is_skipped_on_windows(): void
    {
        $this->assertNull(doctor_includes_check(__DIR__, 'Windows'));
    }

    public function test_includes_verdict_for_the_folder(): void
    {
        $ok = doctor_includes_verdict('www-data', 0042755);
        $this->assertTrue($ok['ok'], 'the permission lines: setgid, no group write');
        $this->assertSame('includes/ not writable by the web server', $ok['name']);
        $this->assertSame('group www-data, mode 2755', $ok['detail']);
        $this->assertTrue(doctor_includes_verdict('owner', 0040775)['ok'], "group write for the owner's own group only");
        $this->assertTrue(doctor_includes_verdict('apache', 0040755)['ok']);

        foreach ([['www-data', 0042775], ['apache', 0040775], ['owner', 0040777], ['www-data', 0040757]] as [$group, $perms]) {
            $v = doctor_includes_verdict($group, $perms);
            $label = sprintf('group %s, mode %o', $group, $perms & 07777);
            $this->assertFalse($v['ok'], $label);
            $this->assertSame('includes/ writable by the web server', $v['name'], $label);
            $this->assertStringContainsString($label, $v['detail']);
            $this->assertStringContainsString('run the permission lines', $v['detail']);
        }
    }

    public function test_includes_verdict_for_what_is_in_the_folder(): void
    {
        $closed = ['config.php' => ['www-data', 0100644], 'secrets.php' => ['www-data', 0100640], 'lang' => ['owner', 0040775]];
        $this->assertTrue(doctor_includes_verdict('www-data', 0042755, $closed)['ok']);

        $v = doctor_includes_verdict('www-data', 0042755, $closed + ['theme.css' => ['www-data', 0100664]]);
        $this->assertFalse($v['ok'], 'a file git rewrote with group write');
        $this->assertSame('includes/ writable by the web server', $v['name']);
        $this->assertStringContainsString('theme.css (group www-data, mode 664)', $v['detail']);
        $this->assertStringNotContainsString('config.php', $v['detail']);

        $this->assertFalse(doctor_includes_verdict('www-data', 0042755, ['ui.js' => ['owner', 0100666]])['ok'], 'every account may write');
        $this->assertTrue(doctor_includes_verdict('www-data', 0042755, ['ui.js' => ['owner', 0100664]])['ok'], "the owner's own group");

        $many = [];
        foreach (['a.php', 'b.php', 'c.php', 'd.php', 'e.php'] as $f) {
            $many[$f] = ['www-data', 0100664];
        }
        $this->assertStringContainsString('and 2 more', doctor_includes_verdict('www-data', 0042755, $many)['detail']);
    }

    public function test_includes_on_disk(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Windows has no file groups: the check is skipped there');
        }
        $dir = $this->tempDir();
        try {
            file_put_contents($dir . '/config.php', '<?php');
            chmod($dir . '/config.php', 0644);
            chmod($dir, 0755);
            $this->assertTrue(doctor_includes_check($dir, 'Linux')['ok']);

            chmod($dir, 0777);
            $v = doctor_includes_check($dir, 'Linux');
            $this->assertFalse($v['ok'], 'every account may write to the folder');
            $this->assertStringContainsString('the folder', $v['detail']);

            chmod($dir, 0755);
            chmod($dir . '/config.php', 0666);
            $v = doctor_includes_check($dir, 'Linux');
            $this->assertFalse($v['ok'], 'every account may write to a file in it');
            $this->assertStringContainsString('config.php', $v['detail']);

            chmod($dir . '/config.php', 0644);
            mkdir($dir . '/lang/extra', 0755, true);
            chmod($dir . '/lang', 0755);
            chmod($dir . '/lang/extra', 0755);
            file_put_contents($dir . '/lang/extra/common.xx.php', '<?php');
            chmod($dir . '/lang/extra/common.xx.php', 0644);
            $this->assertTrue(doctor_includes_check($dir, 'Linux')['ok'], 'a closed subfolder');

            chmod($dir . '/lang/extra/common.xx.php', 0666);
            $v = doctor_includes_check($dir, 'Linux');
            $this->assertFalse($v['ok'], 'every account may write to a file two folders down');
            $this->assertStringContainsString('lang/extra/common.xx.php (', $v['detail']);

            chmod($dir . '/lang/extra/common.xx.php', 0644);
            chmod($dir . '/lang/extra', 0777);
            $v = doctor_includes_check($dir, 'Linux');
            $this->assertFalse($v['ok'], 'every account may write to a subfolder');
            $this->assertStringContainsString('lang/extra (', $v['detail']);

            chmod($dir . '/lang/extra', 0755);
            file_put_contents($dir . '/.hidden', '');
            chmod($dir . '/.hidden', 0666);
            mkdir($dir . '/.cache', 0777);
            chmod($dir . '/.cache', 0777);
            file_put_contents($dir . '/.cache/x.php', '');
            chmod($dir . '/.cache/x.php', 0666);
            $this->assertTrue(doctor_includes_check($dir, 'Linux')['ok'], 'dot files and dot folders are skipped');
        } finally {
            $this->rmTree($dir);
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
