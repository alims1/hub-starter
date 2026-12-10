<?php
require_once __DIR__ . '/../includes/config.php';

/** True when the requested path sits under the configured base folder. */
function doctor_base_ok(string $hubBase, string $requestPath): bool
{
    return $requestPath === '' || str_starts_with($requestPath, $hubBase . '/');
}

/**
 * What the base-path check says. On the command line there is no request to compare, so a
 * set HUB_BASE comes with a reminder to check it in the browser.
 */
function doctor_base_detail(string $hubBase, string $requestPath): string
{
    if (!doctor_base_ok($hubBase, $requestPath)) {
        return "this page was requested at $requestPath but HUB_BASE is '$hubBase' - fix HUB_BASE in includes/secrets.php";
    }
    if ($requestPath === '' && $hubBase !== '') {
        return "HUB_BASE is '$hubBase' (verify in the browser: the sign-in page must load with styling)";
    }
    return "HUB_BASE '$hubBase'";
}

/**
 * @param string|null $connectError why the connection failed (the server's message), shown after "no connection"
 * @return list<array{name:string,ok:bool,detail:string}>
 */
function doctor_checks(?\mysqli $c, string $requestPath = '', ?string $connectError = null): array
{
    $out = [];
    $add = static function (string $name, bool $ok, string $detail) use (&$out): void {
        $out[] = ['name' => $name, 'ok' => $ok, 'detail' => $detail];
    };

    $add('PHP version', PHP_VERSION_ID >= 80100, PHP_VERSION . (PHP_VERSION_ID >= 80100 ? '' : ' - PHP 8.1 or newer is required'));
    foreach (['mysqli', 'mbstring', 'openssl', 'json'] as $ext) {
        $ok = extension_loaded($ext);
        $add("Extension $ext", $ok, $ok ? 'loaded' : "enable the $ext extension in php.ini");
    }

    if ($c === null) {
        $add('Database', false, $connectError !== null && $connectError !== '' ? 'no connection: ' . $connectError : 'no connection');
    } else {
        $add('Database', true, 'connected');
        foreach (['users', 'roles', 'user_roles', 'menus', 'role_permissions', 'user_menu_favorites', 'pwdReset'] as $t) {
            $r = $c->query("SHOW TABLES LIKE '" . $c->real_escape_string($t) . "'");
            $ok = $r && $r->num_rows > 0;
            $add("Table $t", $ok, $ok ? 'present' : 'missing - run sql/schema.sql');
        }
    }

    $dir = __DIR__ . '/../uploads';
    if (!is_dir($dir)) {
        $add('uploads/ writable', false, 'create uploads/ and make it writable');
    } else {
        $ok = is_writable($dir);
        $add('uploads/ writable', $ok, $ok ? 'writable' : 'create uploads/ and make it writable');
    }

    $add('Base path', doctor_base_ok(HUB_BASE, $requestPath), doctor_base_detail(HUB_BASE, $requestPath));

    return $out;
}
