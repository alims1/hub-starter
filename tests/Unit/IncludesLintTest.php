<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../bin/gate_lib.php';

final class IncludesLintTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return list<string> absolute paths of every *.php outside vendor/ and .git/ */
    private static function phpFiles(): array
    {
        $root = str_replace('\\', '/', self::root());
        $out = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $fi) {
            if (!$fi->isFile() || strtolower($fi->getExtension()) !== 'php') {
                continue;
            }
            $path = str_replace('\\', '/', $fi->getPathname());
            $rel = ltrim(substr($path, strlen($root)), '/');
            if (str_starts_with($rel, 'vendor/') || str_starts_with($rel, '.git/')) {
                continue;
            }
            $out[] = $path;
        }
        sort($out);
        return $out;
    }

    public function test_include_layer_is_present(): void
    {
        $root = self::root() . '/';
        $includes = [
            'MySqlConnector.php', 'AuthConnector.php', 'dbh.inc.php', 'require_login.inc.php',
            'require_login_recheck.php', 'require_admin.inc.php', 'csrf.php', 'csrf_head.php', 'csrf-shim.js',
            'menu_tree.inc.php', 'rail.php', 'menu_search.php', 'icons.php', 'menu_permission.php',
            'logout.inc.php', 'smtp_config.php', 'lang/common.en.php', 'lang/common.es.php', 'theme.css',
            'ui.css', 'ui-v2.css', 'ui.js', 'hub_grid.php', 'hub-grid.js', 'hub-grid.css',
        ];
        $others = [
            'assets/lib/tailwindcss/3.4.17/tailwind.js', 'assets/lib/SOURCES.md',
            'PHPMailer/src/PHPMailer.php', 'PHPMailer/src/SMTP.php', 'PHPMailer/src/Exception.php',
            'PHPMailer/src/OAuthTokenProvider.php', 'PHPMailer/LICENSE', 'PHPMailer/README.md',
            'sw.js', 'manifest.json', 'img/icon-192-light.png', 'img/icon-512-light.png',
        ];
        foreach (array_merge(array_map(static fn (string $f): string => 'includes/' . $f, $includes), $others) as $f) {
            $this->assertFileExists($root . $f);
        }
    }

    public function test_font_stylesheets_reference_only_shipped_files(): void
    {
        $dir = self::root() . '/assets/lib/fonts/';
        $count = 0;
        foreach (['inter.css', 'jetbrains-mono.css', 'saira-semi-condensed.css'] as $css) {
            $this->assertFileExists($dir . $css);
            preg_match_all('#url\((files/[^)]+\.woff2)\)#', (string) file_get_contents($dir . $css), $m);
            $this->assertNotEmpty($m[1], "$css references no woff2 files");
            foreach (array_unique($m[1]) as $woff) {
                $this->assertFileExists($dir . $woff);
                $count++;
            }
        }
        $this->assertCount($count, glob($dir . 'files/*.woff2') ?: [], 'fonts/files/ holds a woff2 no stylesheet uses');
    }

    public function test_every_php_file_lints(): void
    {
        $files = self::phpFiles();
        $this->assertNotEmpty($files);
        $failed = [];
        foreach ($files as $f) {
            $cmd = escapeshellarg(PHP_BINARY) . ' -n -l ' . escapeshellarg($f);
            exec($cmd . ' 2>&1', $output, $code);
            if ($code !== 0) {
                $failed[] = substr($f, strlen(str_replace('\\', '/', self::root())) + 1);
            }
            $output = [];
        }
        $this->assertSame([], $failed, 'php -l failed for: ' . implode(', ', $failed));
    }

    public function test_gate_passes(): void
    {
        $hits = gate_scan(self::root());
        $lines = array_map(static fn (array $h): string => "{$h['file']}:{$h['line']}: {$h['match']}", $hits);
        $this->assertSame([], $lines, "gate hits:\n" . implode("\n", $lines));
    }
}
