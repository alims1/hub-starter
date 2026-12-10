<?php
/**
 * Single configuration file. Safe to include more than once; starts no
 * session and prints nothing (hub_session_start() starts the session when called).
 *
 * Values come from includes/secrets.php (gitignored) and may be overridden
 * by environment variables: HUB_BASE, APP_NAME, APP_TZ, DB_HOST, DB_PORT,
 * DB_USER, DB_PASS, DB_NAME, APP_URL. HUB_SECRETS_FILE (env) points at a different
 * secrets file.
 */
if (!defined('HUB_BASE')) {

    function hub_env_keys(): array
    {
        return ['HUB_BASE', 'APP_NAME', 'APP_TZ', 'DB_HOST', 'DB_PORT', 'DB_USER', 'DB_PASS', 'DB_NAME', 'APP_URL'];
    }

    /** Merge a secrets file (if present) with env overrides. Pure apart from reading $file. */
    function hub_read_secrets(string $file, array $env): array
    {
        $values = [];
        if (is_file($file)) {
            $loaded = (static fn () => include $file)();
            if (is_array($loaded)) {
                $values = $loaded;
            }
        }
        foreach (hub_env_keys() as $key) {
            if (array_key_exists($key, $env)) {
                $values[$key] = $env[$key];
            }
        }
        return $values;
    }

    /** Secrets file plus real environment overrides, read once per request. */
    function hub_secrets(): array
    {
        static $secrets = null;
        if ($secrets === null) {
            $env = [];
            foreach (hub_env_keys() as $key) {
                $v = getenv($key);
                if ($v !== false) {
                    $env[$key] = $v;
                }
            }
            $file = getenv('HUB_SECRETS_FILE');
            $secrets = hub_read_secrets($file !== false && $file !== '' ? $file : __DIR__ . '/secrets.php', $env);
        }
        return $secrets;
    }

    /** URL for an app-relative path, honouring the subfolder base. hub_url('') is the root. */
    function hub_url(string $path = ''): string
    {
        return HUB_BASE . '/' . ltrim($path, '/');
    }

    /** Full address (scheme, host, base, path) for links that leave the app, such as e-mails. APP_URL wins when set. */
    function hub_absolute_url(string $path = ''): string
    {
        if (APP_URL !== '') {
            return APP_URL . hub_url($path);
        }
        $https = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
        return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . hub_url($path);
    }

    /**
     * Start the session, once, with the hub's own cookie: its name is unique to this
     * install (two hubs on one host keep separate sign-ins), its path is the hub's folder,
     * and it is HttpOnly, SameSite=Lax, and Secure under HTTPS. Every session start in the
     * kit goes through here. Does nothing when a session is already active.
     */
    function hub_session_start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('HUB_' . substr(sha1((string) realpath(__DIR__ . '/..')), 0, 12));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => HUB_BASE === '' ? '/' : HUB_BASE . '/',
            'secure'   => !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    (static function (): void {
        $s = hub_secrets();
        $base = rtrim(trim((string) ($s['HUB_BASE'] ?? '')), '/');
        if ($base !== '' && $base[0] !== '/') {
            $base = '/' . $base;
        }
        define('HUB_BASE', $base);
        define('APP_NAME', (string) ($s['APP_NAME'] ?? 'Hub'));
        // Optional absolute origin for links in e-mails, e.g. 'https://hub.example.com' (no trailing slash); '' = use the request's host.
        define('APP_URL', rtrim(trim((string) ($s['APP_URL'] ?? '')), '/'));
        // A time-zone name PHP knows ('Europe/London', 'America/New_York'); unset or unknown means UTC.
        $tz = trim((string) ($s['APP_TZ'] ?? ''));
        define('APP_TZ', in_array($tz, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true) ? $tz : 'UTC');
        define('DB_HOST', (string) ($s['DB_HOST'] ?? '127.0.0.1'));
        define('DB_PORT', (int) ($s['DB_PORT'] ?? 3306));
        define('DB_USER', (string) ($s['DB_USER'] ?? 'hub'));
        define('DB_PASS', (string) ($s['DB_PASS'] ?? ''));
        define('DB_NAME_APP', (string) ($s['DB_NAME'] ?? 'hub'));
        define('DB_NAME_AUTH', (string) ($s['DB_NAME'] ?? 'hub'));
        date_default_timezone_set(APP_TZ);
    })();
}
