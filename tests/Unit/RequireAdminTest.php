<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/require_admin.inc.php';

final class RequireAdminTest extends TestCase
{
    private mixed $savedSession = null;

    protected function setUp(): void
    {
        $this->savedSession = $_SESSION ?? null;
        $_SESSION = ['userId' => 5];
    }

    protected function tearDown(): void
    {
        if ($this->savedSession === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $this->savedSession;
        }
    }

    public function test_no_connection_is_not_admin(): void
    {
        $this->assertFalse(hubIsAdmin(null));
        $this->assertFalse(hubIsAdmin('not a connection'));
    }

    public function test_signed_out_is_not_admin(): void
    {
        $_SESSION = [];
        $this->assertFalse(hubIsAdmin(null));
    }
}
