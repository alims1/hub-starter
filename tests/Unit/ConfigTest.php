<?php
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    private const KEYS = ['HUB_BASE', 'APP_NAME', 'APP_TZ', 'DB_HOST', 'DB_PORT', 'DB_USER', 'DB_PASS', 'DB_NAME', 'APP_URL'];

    protected function setUp(): void
    {
        require_once __DIR__ . '/../../includes/config.php';
    }

    /**
     * Run code in a fresh PHP process with a clean config environment and an
     * empty secrets fixture. $env is a list of 'KEY=value' overrides.
     */
    private function child(array $env, string $code): string
    {
        $cfg = var_export(realpath(__DIR__ . '/../../includes/config.php'), true);
        $fixture = var_export(realpath(__DIR__ . '/../fixtures/empty_secrets.php'), true);
        $script = '';
        foreach (self::KEYS as $k) {
            $script .= "putenv('$k');";
        }
        $script .= "putenv('HUB_SECRETS_FILE=' . $fixture);";
        foreach ($env as $e) {
            $script .= "putenv('$e');";
        }
        $script .= "require $cfg; $code";
        return trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script)));
    }

    public function test_hub_url_root(): void
    {
        $this->assertSame('|/index.php|/index.php|/', $this->child([], "echo HUB_BASE,'|',hub_url('index.php'),'|',hub_url('/index.php'),'|',hub_url('');"));
    }

    public function test_hub_url_subfolder(): void
    {
        $this->assertSame('/hub/index.php|/hub/', $this->child(['HUB_BASE=/hub'], "echo hub_url('index.php'),'|',hub_url('');"));
    }

    public function test_hub_base_is_normalised(): void
    {
        $this->assertSame('/hub', $this->child(['HUB_BASE=/hub/'], 'echo HUB_BASE;'));
        $this->assertSame('/hub', $this->child(['HUB_BASE=hub'], 'echo HUB_BASE;'));
        $this->assertSame('', $this->child(['HUB_BASE=/'], 'echo HUB_BASE;'));
    }

    public function test_defaults_without_secrets_or_env(): void
    {
        $this->assertSame('Hub|UTC|127.0.0.1|3306|hub|hub|hub', $this->child([], "echo implode('|',[APP_NAME,APP_TZ,DB_HOST,DB_PORT,DB_USER,DB_NAME_APP,DB_NAME_AUTH]);"));
    }

    public function test_app_tz_from_env_sets_php_zone(): void
    {
        $this->assertSame('Europe/Paris|Europe/Paris', $this->child(['APP_TZ=Europe/Paris'], "echo APP_TZ,'|',date_default_timezone_get();"));
    }

    public function test_app_tz_from_secrets_file(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'sec');
        file_put_contents($file, "<?php return ['APP_TZ'=>'Asia/Tokyo'];");
        try {
            $this->assertSame('Asia/Tokyo', $this->child(['HUB_SECRETS_FILE=' . $file], 'echo APP_TZ;'));
        } finally {
            unlink($file);
        }
    }

    public function test_invalid_app_tz_falls_back_to_utc(): void
    {
        $this->assertSame('UTC|UTC', $this->child(['APP_TZ=Not/AZone'], "echo APP_TZ,'|',date_default_timezone_get();"));
    }

    public function test_include_twice_is_safe(): void
    {
        $cfg = var_export(realpath(__DIR__ . '/../../includes/config.php'), true);
        $this->assertSame('ok', $this->child([], "require $cfg; include $cfg; echo 'ok';"));
    }

    public function test_env_overrides_file(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'sec');
        file_put_contents($file, "<?php return ['DB_USER'=>'fileuser','DB_NAME'=>'filedb','APP_NAME'=>'Acme Hub'];");
        try {
            $got = hub_read_secrets($file, ['DB_USER' => 'envuser']);
            $this->assertSame('envuser', $got['DB_USER']);
            $this->assertSame('filedb', $got['DB_NAME']);
            $this->assertSame('Acme Hub', $got['APP_NAME']);
        } finally {
            unlink($file);
        }
    }

    public function test_missing_secrets_file_is_empty(): void
    {
        $this->assertSame([], hub_read_secrets('/nonexistent/secrets.php', []));
    }

    public function test_session_cookie_is_per_install_and_scoped_to_the_base(): void
    {
        $code = 'session_save_path(sys_get_temp_dir()); hub_session_start(); hub_session_start();'
            . ' $p = session_get_cookie_params();'
            . ' echo json_encode([session_name(), session_status() === PHP_SESSION_ACTIVE, $p[\'lifetime\'], $p[\'path\'], $p[\'secure\'], $p[\'httponly\'], $p[\'samesite\']]);'
            . ' session_destroy();';
        $name = 'HUB_' . substr(sha1((string) realpath(__DIR__ . '/../..')), 0, 12);

        $this->assertSame([$name, true, 0, '/hub/', false, true, 'Lax'], json_decode($this->child(['HUB_BASE=/hub'], $code), true));
        $this->assertSame([$name, true, 0, '/hub/', true, true, 'Lax'],
            json_decode($this->child(['HUB_BASE=/hub'], '$_SERVER[\'HTTPS\'] = \'on\'; ' . $code), true));
        $this->assertSame([$name, true, 0, '/', false, true, 'Lax'], json_decode($this->child([], $code), true));
    }

    public function test_absolute_url_uses_app_url_when_set(): void
    {
        $this->assertSame(
            'https://hub.example.com/hub/create-new-password.php',
            $this->child(['HUB_BASE=/hub', 'APP_URL=https://hub.example.com'], "echo hub_absolute_url('create-new-password.php');")
        );
    }

    public function test_absolute_url_falls_back_to_the_request_host(): void
    {
        $this->assertSame(
            'http://localhost:8080/hub/create-new-password.php',
            $this->child(['HUB_BASE=/hub'], "\$_SERVER['HTTP_HOST'] = 'localhost:8080'; echo hub_absolute_url('create-new-password.php');")
        );
        $this->assertSame(
            'https://hub.test/index.php',
            $this->child([], "\$_SERVER['HTTP_HOST'] = 'hub.test'; \$_SERVER['HTTPS'] = 'on'; echo hub_absolute_url('index.php');")
        );
    }
}
