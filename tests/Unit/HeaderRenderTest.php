<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\HeaderRenderer;

/**
 * header.php and the page gate with the database unreachable (nothing listens on port 1),
 * installed under /hub; and header.php served outside the folder HUB_BASE names.
 */
final class HeaderRenderTest extends TestCase
{
    private static ?string $output = null;
    private static int $status = 0;

    private static function dbDownOutput(): string
    {
        if (self::$output === null) {
            [self::$output, , self::$status] = HeaderRenderer::render(
                ['HUB_BASE' => '/hub', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_USER' => 'hub', 'DB_PASS' => 'secretpass', 'DB_NAME' => 'hub'],
                ['session' => ['userId' => 1, 'userUid' => 'admin']]
            );
        }
        return self::$output;
    }

    public function test_db_down_renders_card(): void
    {
        $out = self::dbDownOutput();
        $this->assertStringContainsString('Database not reachable', $out);
        $this->assertStringContainsString('php bin/doctor.php', $out);
        $this->assertStringNotContainsString('secretpass', $out);
        $this->assertStringNotContainsString('page body', $out, 'the card ends the request');
        $this->assertStringNotContainsString('Fatal error', $out);
        $this->assertSame(503, self::$status);
    }

    public function test_a_wrong_hub_base_says_so_instead_of_a_blank_page(): void
    {
        [$out, , $status] = HeaderRenderer::render(
            ['HUB_BASE' => '/hub', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1'],
            ['server' => ['SCRIPT_NAME' => '/index.php', 'PHP_SELF' => '/index.php', 'REQUEST_URI' => '/index.php']]
        );
        $this->assertSame(503, $status);
        $this->assertStringContainsString('Base path mismatch', $out);
        $this->assertStringContainsString('This page is served at /index.php but HUB_BASE is &#039;/hub&#039;.', $out);
        $this->assertStringContainsString('includes/secrets.php', $out);
        $this->assertStringNotContainsString('page body', $out, 'the card ends the request');
        $this->assertStringNotContainsString('Database not reachable', $out, 'the base is reported first');
    }

    public function test_the_page_gate_answers_503_without_a_database(): void
    {
        $env = ['HUB_BASE' => '/hub', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_PASS' => 'secretpass'];
        $server = ['SCRIPT_NAME' => '/hub/examples/hello.php', 'PHP_SELF' => '/hub/examples/hello.php', 'REQUEST_URI' => '/hub/examples/hello.php'];
        // A signed-in user whose recheck is fresh, so the only database call is the page's own.
        $session = ['userId' => 2, 'userUid' => 'alice', 'isAdmin' => false, 'auth_checked_at' => time()];

        [$out, , $status] = HeaderRenderer::render($env, ['page' => 'examples/hello.php', 'session' => $session, 'server' => $server]);
        $this->assertSame(503, $status);
        $this->assertStringContainsString('<h1 style="margin-top: 0;">Database not reachable</h1>', $out);
        $this->assertStringContainsString('php bin/doctor.php', $out);
        $this->assertStringNotContainsString('secretpass', $out);
        $this->assertStringNotContainsString('hello-roles', $out, 'the page itself never runs');
        $this->assertStringNotContainsString('gated by its menu row', $out);

        [$out, , $status] = HeaderRenderer::render($env, ['page' => 'examples/hello.php', 'session' => $session,
            'server' => $server + ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']]);
        $this->assertSame(503, $status);
        $this->assertSame(['success' => false, 'error' => 'Database not reachable'], json_decode(trim($out), true));
    }

    public function test_no_cdn_and_base_applied(): void
    {
        $out = self::dbDownOutput();
        $this->assertDoesNotMatchRegularExpression('#\b(src|href)\s*=\s*["\']?(https?:)?//#i', $out);
        $this->assertStringContainsString('/hub/assets/lib/tailwindcss/3.4.17/tailwind.js', $out);
        $this->assertStringContainsString('data-hub-base="/hub"', $out);
    }
}
