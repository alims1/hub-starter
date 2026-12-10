<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/password_policy.php';

final class PasswordPolicyTest extends TestCase
{
    public function test_nine_characters_is_refused(): void
    {
        $this->assertSame('Password must be at least 10 characters.', password_policy_error('123456789'));
    }

    public function test_ten_characters_is_accepted(): void
    {
        $this->assertNull(password_policy_error('1234567890'));
    }

    public function test_length_counts_characters_not_bytes(): void
    {
        // Nine characters, eighteen bytes.
        $this->assertNotNull(password_policy_error(str_repeat('é', 9)));
        $this->assertNull(password_policy_error(str_repeat('é', 10)));
    }
}
