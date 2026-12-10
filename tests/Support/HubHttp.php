<?php
declare(strict_types=1);

namespace Tests\Support;

/**
 * Real HTTP against the app, for integration tests: PHP's built-in server runs the repo
 * under /hub against a scratch database, and each curl handle is one browser with its
 * own in-memory cookie jar.
 *
 * The test sets $this->env (config values for the server: HUB_BASE, DB_HOST, ...) and
 * $this->dir (a scratch folder for the router, the sessions and the server log) before
 * startServer(), and calls stopServer() in tearDown().
 */
trait HubHttp
{
    /** @var resource|null */
    private $server = null;
    private string $dir = '';
    private string $url = '';
    private array $env = [];

    private function stopServer(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        $this->server = null;
    }

    /** Built-in server on a free port, reading $secrets; a router serves /hub/<file>.php from the repo root. */
    private function startServer(string $secrets): void
    {
        $repo = dirname(__DIR__, 2);
        $router = $this->dir . DIRECTORY_SEPARATOR . 'router.php';
        file_put_contents($router, '<?php
$full = (string) parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
$path = $full;
$info = "";
if (preg_match("#^(/hub/.*?\\.php)(/.*)?$#", $full, $m)) {
    $path = $m[1];
    $info = $m[2] ?? "";
}
$file = ' . var_export($repo, true) . ' . substr($path, 4);
if (strpos($path, "/hub/") !== 0 || substr($path, -4) !== ".php" || !is_file($file)) {
    http_response_code(404);
    return true;
}
$_SERVER["SCRIPT_NAME"] = $path;
$_SERVER["PHP_SELF"] = $full;
$_SERVER["SCRIPT_FILENAME"] = $file;
if ($info !== "") {
    $_SERVER["PATH_INFO"] = $info;
}
chdir(dirname($file));
require $file;
return true;
');

        $sock = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($sock, false), ':'), 1);
        fclose($sock);

        $configEnv = ['HUB_BASE', 'APP_NAME', 'APP_TZ', 'DB_HOST', 'DB_PORT', 'DB_USER', 'DB_PASS', 'DB_NAME', 'HUB_SECRETS_FILE'];
        $childEnv = array_diff_key(getenv(), array_flip($configEnv));
        $childEnv['HUB_SECRETS_FILE'] = $secrets;
        foreach ($this->env as $k => $v) {
            $childEnv[$k] = $v;
        }
        $log = $this->dir . DIRECTORY_SEPARATOR . 'server.log';
        $this->server = proc_open(
            [PHP_BINARY, '-d', 'session.save_path=' . $this->dir, '-d', 'opcache.enable=0', '-d', 'display_errors=1', '-d', 'error_reporting=-1',
             '-S', '127.0.0.1:' . $port, $router],
            [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes, $repo, $childEnv
        );
        fclose($pipes[0]);
        $this->url = 'http://127.0.0.1:' . $port;
        for ($i = 0; $i < 100; $i++) {
            $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($fp) {
                fclose($fp);
                return;
            }
            usleep(50000);
        }
        $this->fail('the built-in server did not start: ' . @file_get_contents($log));
    }

    /** A fresh browser: its own in-memory cookie jar. */
    private function browser(): \CurlHandle
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEFILE => '',
            CURLOPT_TIMEOUT => 30,
        ]);
        return $ch;
    }

    /**
     * GET $path, or POST $post: an array is sent as a form, a string as the raw body.
     *
     * @param list<string> $headers extra request headers, e.g. 'X-Requested-With: XMLHttpRequest'
     * @return array{status:int, location:?string, body:string}
     */
    private function send(\CurlHandle $b, string $path, array|string|null $post = null, array $headers = []): array
    {
        curl_setopt($b, CURLOPT_URL, $this->url . $path);
        curl_setopt($b, CURLOPT_HTTPHEADER, $headers);
        if ($post === null) {
            curl_setopt($b, CURLOPT_HTTPGET, true);
        } else {
            curl_setopt($b, CURLOPT_POST, true);
            curl_setopt($b, CURLOPT_POSTFIELDS, is_array($post) ? http_build_query($post) : $post);
        }
        $raw = (string) curl_exec($b);
        $headerSize = (int) curl_getinfo($b, CURLINFO_HEADER_SIZE);
        $head = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);
        foreach (['Fatal error', 'Warning:', 'Notice:', 'Deprecated:', 'Stack trace'] as $bad) {
            $this->assertStringNotContainsString($bad, $body, "$path printed a PHP error");
        }
        return [
            'status' => (int) curl_getinfo($b, CURLINFO_RESPONSE_CODE),
            'location' => preg_match('/^Location:\s*(\S+)\s*$/mi', $head, $m) ? $m[1] : null,
            'body' => $body,
        ];
    }

    /** Open the sign-in page, as a person does, and post its form with the page's token. */
    private function signIn(\CurlHandle $b, string $who, string $pwd, array $extra = []): array
    {
        $token = $this->csrfFrom($this->send($b, '/hub/index.php')['body']);
        return $this->send($b, '/hub/includes/login.inc.php', ['mailuid' => $who, 'pwd' => $pwd, 'login-submit' => '', 'csrf_token' => $token] + $extra);
    }

    private function csrfFrom(string $html): string
    {
        $this->assertSame(1, preg_match('/name="csrf_token" value="([0-9a-f]+)"/', $html, $m), 'no CSRF field on the page');
        return $m[1];
    }
}
