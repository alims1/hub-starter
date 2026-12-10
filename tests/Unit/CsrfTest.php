<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/csrf.php';

/** csrf_check() answers false, never a TypeError, for a token that is not a string. */
final class CsrfTest extends TestCase
{
    private const TOKEN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private array $saved = [];

    protected function setUp(): void
    {
        $this->saved = [$_SESSION ?? null, $_POST, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null];
        $_SESSION = ['csrf_token' => self::TOKEN];
        $_POST = [];
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
    }

    protected function tearDown(): void
    {
        [$session, $_POST, $header] = $this->saved;
        if ($session === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $session;
        }
        if ($header === null) {
            unset($_SERVER['HTTP_X_CSRF_TOKEN']);
        } else {
            $_SERVER['HTTP_X_CSRF_TOKEN'] = $header;
        }
    }

    public function test_the_session_token_passes(): void
    {
        $this->assertTrue(csrf_check(self::TOKEN, false));
        $_POST['csrf_token'] = self::TOKEN;
        $this->assertTrue(csrf_check(null, false));
    }

    public function test_an_array_token_from_a_json_body_is_refused(): void
    {
        $this->assertFalse(csrf_check(['a'], false));
        $this->assertFalse(csrf_check([self::TOKEN], false));
    }

    public function test_a_number_token_from_a_json_body_is_refused(): void
    {
        $this->assertFalse(csrf_check(123, false));
    }

    public function test_an_array_posted_as_csrf_token_brackets_is_refused(): void
    {
        $_POST['csrf_token'] = [self::TOKEN];
        $this->assertFalse(csrf_check(null, false));
    }

    public function test_no_token_is_refused(): void
    {
        $this->assertFalse(csrf_check(null, false));
        $this->assertFalse(csrf_check('', false));
    }
}
