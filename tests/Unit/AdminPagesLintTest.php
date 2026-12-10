<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The user, role, permission, menu and profile pages: present, valid PHP, behind the
 * sign-in, with their admin and CSRF gates in place, and no "View as" by GET anywhere.
 */
final class AdminPagesLintTest extends TestCase
{
    private const PAGES = [
        'userManagement.php', 'rolesMaintenance.php', 'rolePermissions.php', 'menuMaintenance.php',
        'menuAdd.php', 'menuUpdate_AJAX.php', 'profile.php', 'fav_toggle.php', 'fav_reorder.php',
    ];

    /** Pages that change who may see what: each checks the token and an admin gate itself. */
    private const ADMIN_WRITERS = [
        'userManagement.php', 'rolesMaintenance.php', 'rolePermissions.php', 'menuAdd.php', 'menuUpdate_AJAX.php',
    ];

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function source(string $file): string
    {
        return (string) file_get_contents(self::root() . '/' . $file);
    }

    public function test_each_page_lints_and_requires_sign_in(): void
    {
        foreach (self::PAGES as $page) {
            $path = self::root() . '/' . $page;
            $this->assertFileExists($path);
            exec(escapeshellarg(PHP_BINARY) . ' -n -l ' . escapeshellarg($path) . ' 2>&1', $out, $code);
            $this->assertSame(0, $code, "$page: " . implode("\n", $out));
            $out = [];
            $src = self::source($page);
            $this->assertTrue(
                str_contains($src, 'require_login') || str_contains($src, 'header.php'),
                "$page neither requires includes/require_login.inc.php nor header.php"
            );
        }
    }

    public function test_admin_writers_keep_their_token_and_admin_checks(): void
    {
        foreach (self::ADMIN_WRITERS as $page) {
            $src = self::source($page);
            $this->assertStringContainsString('csrf_check(', $src, $page);
            $this->assertMatchesRegularExpression('/hubIsAdmin\(|hubRequireAdminJson\(|\$isAdmin\b/', $src, $page);
        }
        foreach (['fav_toggle.php', 'fav_reorder.php', 'profile.php'] as $page) {
            $this->assertStringContainsString('csrf_check(', self::source($page), $page);
        }
    }

    public function test_user_mail_uses_the_bundled_mailer_and_its_settings(): void
    {
        $src = self::source('userManagement.php');
        $this->assertStringContainsString('use PHPMailer\PHPMailer\PHPMailer;', $src);
        $this->assertStringContainsString('SMTP_CONFIGURED', $src);
        $this->assertStringNotContainsString('PHPMailerAutoload', $src);
        $this->assertStringNotContainsString('vendor/autoload', $src);
        $this->assertStringContainsString('user@example.com', $src);
        // Any failure while mailing is caught (the user row is already saved and the password must still be shown),
        // and logged by class only.
        $this->assertMatchesRegularExpression('/catch \(\\\\Throwable \$e\) \{\s*error_log\(\'account mail not sent: \' \. get_class\(\$e\)\);/', $src);
    }

    public function test_no_php_file_switches_users_by_get(): void
    {
        // Built in two parts so this file does not match itself.
        $needle = '?' . 'impersonate=';
        $root = str_replace('\\', '/', self::root());
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $scanned = 0;
        foreach ($it as $fi) {
            if (!$fi->isFile() || strtolower($fi->getExtension()) !== 'php') {
                continue;
            }
            $rel = ltrim(substr(str_replace('\\', '/', $fi->getPathname()), strlen($root)), '/');
            if (str_starts_with($rel, 'vendor/') || str_starts_with($rel, '.git/')) {
                continue;
            }
            $this->assertStringNotContainsString($needle, (string) file_get_contents($fi->getPathname()), $rel);
            $scanned++;
        }
        $this->assertGreaterThan(20, $scanned);
    }
}
