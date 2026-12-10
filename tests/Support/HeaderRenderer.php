<?php
declare(strict_types=1);

namespace Tests\Support;

/**
 * Runs header.php, a one-line page body and footer.php in a child PHP process, the
 * way a page includes them, and hands back what the request printed, the session
 * it left behind and the HTTP status it set. The child gets an empty secrets file and only the config values
 * the test names, so a developer's own secrets.php or environment never leaks in.
 */
final class HeaderRenderer
{
    private const CONFIG_ENV = ['HUB_BASE', 'APP_NAME', 'APP_TZ', 'DB_HOST', 'DB_PORT', 'DB_USER', 'DB_PASS', 'DB_NAME', 'HUB_SECRETS_FILE'];
    private const STATE_MARK = "\n@@STATE@@";

    /**
     * @param array<string,string> $env     config values for the child (HUB_BASE, DB_HOST, ...)
     * @param array{session?:array,server?:array,get?:array,post?:array,page?:string} $request
     *        page: a file under the repo root to run instead of the one-line body (it includes header.php and footer.php itself)
     * @return array{0:string,1:array,2:int} the output, the session as the request left it, and the
     *         status code (200 when the request set none)
     */
    public static function render(array $env, array $request = []): array
    {
        $root = dirname(__DIR__, 2);
        $base = rtrim($env['HUB_BASE'] ?? '', '/');
        $request += ['session' => [], 'server' => [], 'get' => [], 'post' => [], 'page' => ''];
        $request['server'] += [
            'REQUEST_METHOD' => 'GET',
            'SCRIPT_NAME'    => $base . '/index.php',
            'PHP_SELF'       => $base . '/index.php',
            'REQUEST_URI'    => $base . '/index.php',
            'HTTP_HOST'      => 'localhost',
        ];

        $sessionDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hub-header-' . bin2hex(random_bytes(6));
        mkdir($sessionDir);
        $runner = $sessionDir . DIRECTORY_SEPARATOR . 'runner.php';
        file_put_contents($runner, '<?php
$request = ' . var_export($request, true) . ';
$_SERVER = array_merge($_SERVER, $request["server"]);
$_GET = $request["get"];
$_POST = $request["post"];
session_save_path(' . var_export($sessionDir, true) . ');
session_start();
$_SESSION = $request["session"];
register_shutdown_function(static function () {
    echo ' . var_export(self::STATE_MARK, true) . ', json_encode(["session" => $_SESSION ?? [], "status" => http_response_code() ?: 200]);
    if (session_status() === PHP_SESSION_ACTIVE) { session_destroy(); }
});
' . ($request['page'] !== ''
            ? 'require ' . var_export($root . '/' . $request['page'], true) . ';'
            : 'require ' . var_export($root . '/header.php', true) . ';
echo "\n<p>page body</p>\n";
require ' . var_export($root . '/footer.php', true) . ';') . '
');

        $childEnv = array_diff_key(getenv(), array_flip(self::CONFIG_ENV));
        $childEnv['HUB_SECRETS_FILE'] = realpath($root . '/tests/fixtures/empty_secrets.php');
        foreach ($env as $k => $v) {
            $childEnv[$k] = (string) $v;
        }

        $proc = proc_open([PHP_BINARY, $runner], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $childEnv);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);

        foreach (glob($sessionDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
            unlink($f);
        }
        rmdir($sessionDir);

        $session = [];
        $status = 0;
        $at = strrpos($out, self::STATE_MARK);
        if ($at !== false) {
            $state = json_decode(substr($out, $at + strlen(self::STATE_MARK)), true) ?: [];
            $session = $state['session'] ?? [];
            $status = (int) ($state['status'] ?? 0);
            $out = substr($out, 0, $at);
        }
        return [$out, $session, $status];
    }
}
