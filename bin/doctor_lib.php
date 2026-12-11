<?php
require_once __DIR__ . '/../includes/config.php';

/** The web server's group: www-data on Debian and Ubuntu, apache on Red Hat. */
const DOCTOR_WEB_GROUPS = ['www-data', 'apache'];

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

/** The secrets file the hub reads: HUB_SECRETS_FILE when set, else includes/secrets.php. */
function doctor_secrets_file(): string
{
    $file = getenv('HUB_SECRETS_FILE');
    return $file !== false && $file !== '' ? $file : __DIR__ . '/../includes/secrets.php';
}

/**
 * Whether Apache, and no other account, can read secrets.php (Linux; the command line only).
 * An editor that writes a new file can give it the editor's group, so Apache can no longer
 * read it and every page says "Database not reachable" while doctor, run as the owner, still
 * connects; or a mode every account can read, which nothing on the page shows.
 *
 * @return array{name:string,ok:bool,detail:string}|null null = skipped: Windows has no file
 *         groups, and before step 3 there is no secrets.php yet
 */
function doctor_secrets_check(string $file, string $osFamily = PHP_OS_FAMILY): ?array
{
    if ($osFamily === 'Windows' || !is_file($file)) {
        return null;
    }
    clearstatcache(true, $file);
    $gid = @filegroup($file);
    $perms = @fileperms($file);
    if ($gid === false || $perms === false) {
        return null;
    }
    return doctor_secrets_verdict(doctor_group_name($gid), $perms);
}

/**
 * The verdict for a file group and its permission bits: ok when the web server's group can
 * read it and other accounts cannot. A file every account can read is a warning too: an
 * editor that saves a new file, or a plain `cp`, leaves it that way, and the hub still works.
 *
 * @return array{name:string,ok:bool,detail:string}
 */
function doctor_secrets_verdict(string $group, int $perms): array
{
    $name = 'secrets.php readable by the web server';
    $mode = sprintf('%03o', $perms & 0777);
    if ($perms & 0004) {
        return ['name' => $name, 'ok' => false, 'detail' => "group $group, mode $mode, so every account on this machine"
            . ' can read it: run the permission lines (install guide, section 4)'];
    }
    if (in_array($group, DOCTOR_WEB_GROUPS, true) && ($perms & 0040)) {
        return ['name' => $name, 'ok' => true, 'detail' => "group $group, mode $mode"];
    }
    return ['name' => $name, 'ok' => false, 'detail' => "group $group, mode $mode: Apache cannot read it, so every page says"
        . ' "Database not reachable". In the clone folder run:'
        . ' sudo chgrp www-data includes/secrets.php && sudo chmod 640 includes/secrets.php'];
}

/**
 * Whether the web server can change the hub's code in includes/ (Linux; the command line
 * only). Ubuntu's umask gives new and git-updated files group write, so in a folder that
 * belongs to the web server's group, Apache could rewrite the PHP every page runs. Looks at
 * the folder and everything under it, subfolders included, as the permission lines'
 * `chmod -R g-w includes` does; names starting with a dot are skipped.
 *
 * @return array{name:string,ok:bool,detail:string}|null null = skipped: Windows has no file groups
 */
function doctor_includes_check(string $dir, string $osFamily = PHP_OS_FAMILY): ?array
{
    if ($osFamily === 'Windows' || !is_dir($dir)) {
        return null;
    }
    clearstatcache();
    $groupNames = [];
    $stat = static function (string $path) use (&$groupNames): ?array {
        $gid = @filegroup($path);
        $perms = @fileperms($path);
        if ($gid === false || $perms === false) {
            return null;
        }
        $groupNames[$gid] ??= doctor_group_name($gid);
        return [$groupNames[$gid], $perms];
    };
    $folder = $stat($dir);
    if ($folder === null) {
        return null;
    }
    $entries = [];
    $walk = static function (string $path, string $rel) use (&$walk, &$entries, $stat): void {
        foreach (scandir($path) ?: [] as $f) {
            if ($f[0] === '.') {
                continue;   // also skips . and ..; the kit ships no dot files in includes/
            }
            $p = $path . '/' . $f;
            $e = $stat($p);
            if ($e !== null) {
                $entries[$rel . $f] = $e;
            }
            if (is_dir($p) && !is_link($p)) {
                $walk($p, $rel . $f . '/');
            }
        }
    };
    $walk($dir, '');
    return doctor_includes_verdict($folder[0], $folder[1], $entries);
}

/** True when the web server may write: group write in the web server's group, or write for every account. */
function doctor_web_writable(string $group, int $perms): bool
{
    return ($perms & 0002) !== 0 || (in_array($group, DOCTOR_WEB_GROUPS, true) && ($perms & 0020) !== 0);
}

/**
 * The verdict for includes/ and what is under it.
 *
 * @param array<string, array{0:string,1:int}> $entries path inside includes/ => [group, permission bits]
 * @return array{name:string,ok:bool,detail:string}
 */
function doctor_includes_verdict(string $group, int $perms, array $entries = []): array
{
    $writable = [];
    if (doctor_web_writable($group, $perms)) {
        $writable[] = sprintf('the folder (group %s, mode %o)', $group, $perms & 07777);
    }
    foreach ($entries as $name => [$g, $p]) {
        if (doctor_web_writable($g, $p)) {
            $writable[] = sprintf('%s (group %s, mode %o)', $name, $g, $p & 07777);
        }
    }
    if ($writable === []) {
        return ['name' => 'includes/ not writable by the web server', 'ok' => true,
            'detail' => sprintf('group %s, mode %o', $group, $perms & 07777)];
    }
    $more = count($writable) > 3 ? ' and ' . (count($writable) - 3) . ' more' : '';
    return ['name' => 'includes/ writable by the web server', 'ok' => false,
        'detail' => implode(', ', array_slice($writable, 0, 3)) . $more
            . ': Apache could rewrite the code every page runs. In the clone folder run the permission lines'
            . ' (install guide, section 4)'];
}

/** A group id's name, or the id itself when the name cannot be found. */
function doctor_group_name(int $gid): string
{
    if (function_exists('posix_getgrgid')) {
        $g = posix_getgrgid($gid);
        if (is_array($g) && isset($g['name'])) {
            return (string) $g['name'];
        }
    }
    foreach (@file('/etc/group', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $f = explode(':', $line);
        if (isset($f[2]) && $f[2] === (string) $gid) {
            return $f[0];
        }
    }
    return (string) $gid;
}
