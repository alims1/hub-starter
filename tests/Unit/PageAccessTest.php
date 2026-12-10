<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PageAccessTest extends TestCase
{
    private string $tmp = '';

    protected function setUp(): void
    {
        require_once __DIR__ . '/../../includes/page_access.php';
    }

    public function test_an_admin_always_passes(): void
    {
        $this->assertTrue(page_access_decision([['p_id' => 9]], [], true));
    }

    public function test_a_page_with_no_menu_row_is_login_only(): void
    {
        $this->assertTrue(page_access_decision([], [], false));
    }

    public function test_a_granted_row_passes(): void
    {
        $this->assertTrue(page_access_decision([['p_id' => 9]], [9], false));
    }

    public function test_an_ungranted_row_is_refused(): void
    {
        $this->assertFalse(page_access_decision([['p_id' => 9]], [3], false));
    }

    protected function tearDown(): void
    {
        if ($this->tmp !== '') {
            foreach (['hub/examples/hello.php', 'other/examples/hello.php', 'hub2/hello.php'] as $f) {
                @unlink($this->tmp . '/' . $f);
            }
            foreach (['hub/examples', 'hub', 'other/examples', 'other', 'hub2'] as $d) {
                @rmdir($this->tmp . '/' . $d);
            }
            @rmdir($this->tmp);
        }
    }

    private function tree(): string
    {
        $this->tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pa-' . bin2hex(random_bytes(5));
        foreach (['hub/examples/hello.php', 'other/examples/hello.php', 'hub2/hello.php'] as $f) {
            mkdir(dirname($this->tmp . '/' . $f), 0777, true);
            file_put_contents($this->tmp . '/' . $f, '<?php');
        }
        return $this->tmp;
    }

    public function test_script_rel_is_the_path_inside_the_root(): void
    {
        $t = $this->tree();
        $this->assertSame('examples/hello.php', page_access_script_rel($t . '/hub/examples/hello.php', $t . '/hub'));
        $this->assertSame('examples/hello.php', page_access_script_rel($t . '/hub/examples/hello.php', $t . '/hub/'));
    }

    public function test_script_rel_normalises_mixed_separators(): void
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            $this->markTestSkipped('a backslash is a path separator on Windows only');
        }
        $t = $this->tree();
        $mixed = str_replace('/', '\\', $t) . '\\hub/examples\\hello.php';
        $this->assertSame('examples/hello.php', page_access_script_rel($mixed, $t . '/hub'));
    }

    public function test_script_rel_outside_the_root_is_null(): void
    {
        $t = $this->tree();
        $this->assertNull(page_access_script_rel($t . '/other/examples/hello.php', $t . '/hub'));
        $this->assertNull(page_access_script_rel($t . '/hub2/hello.php', $t . '/hub'));
    }

    public function test_script_rel_denies_empty_and_unresolvable(): void
    {
        $t = $this->tree();
        $this->assertNull(page_access_script_rel('', $t . '/hub'));
        $this->assertNull(page_access_script_rel($t . '/hub/examples/hello.php', ''));
        $this->assertNull(page_access_script_rel($t . '/hub/examples/missing.php', $t . '/hub'));
        $this->assertNull(page_access_script_rel("/x/hub/examples/hello.php(3) : eval()'d code", $t . '/hub'));
    }
}
