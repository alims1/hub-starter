<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The rail leaves out a folder (an address of '#', '', '0' or '/') with no page under it at
 * every level, so an empty folder never shows as an entry that leads home.
 */
final class RailRenderTest extends TestCase
{
    /** renderRailMenu() output for $tree, from a child PHP process (rail.php needs makeAbsolutePath() from header.php). */
    private static function render(array $tree, bool $compact): string
    {
        $root = str_replace('\\', '/', dirname(__DIR__, 2));
        $script = sys_get_temp_dir() . '/rail_' . bin2hex(random_bytes(6)) . '.php';
        file_put_contents($script, '<?php
putenv(' . var_export('HUB_SECRETS_FILE=' . $root . '/tests/fixtures/empty_secrets.php', true) . ');
putenv("HUB_BASE=");
$_SERVER["PHP_SELF"] = "/index.php";
$_SERVER["HTTP_HOST"] = "localhost";
require ' . var_export($root . '/includes/config.php', true) . ';
function makeAbsolutePath($path) { return hub_url((string) $path); }
require ' . var_export($root . '/includes/rail.php', true) . ';
renderRailMenu(' . var_export($tree, true) . ', [], 0, ' . var_export($compact, true) . ');
');
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $out, $code);
        unlink($script);
        $html = implode("\n", $out);
        self::assertSame(0, $code, $html);
        return $html;
    }

    private static function tree(): array
    {
        $row = static fn (int $id, string $title, string $addr): array => ['p_id' => $id, 'p_title' => $title, 'p_dynamic_address' => $addr];
        return [
            0 => [
                $row(1, 'Empty Top', '#'),
                $row(2, 'Sales', '#'),
                $row(5, 'Only Folders', '#'),
                $row(9, 'Quick Page', 'quick.php'),
            ],
            2 => [
                $row(3, 'Open Orders', 'sales/open.php'),
                $row(4, 'Empty Sub', '#'),
                $row(7, 'Reports', '#'),
            ],
            5 => [
                $row(6, 'Empty Inner', ''),
            ],
            7 => [
                $row(8, 'Monthly', 'sales/monthly.php'),
                $row(10, 'Placeholder Leaf', '#'),
            ],
        ];
    }

    public function test_folders_without_a_page_are_left_out_at_every_level(): void
    {
        foreach ([false, true] as $compact) {
            $html = self::render(self::tree(), $compact);
            foreach (['Quick Page', 'Sales', 'Open Orders', 'Monthly'] as $shown) {
                $this->assertStringContainsString($shown, $html, ($compact ? 'compact' : 'full') . " rail shows $shown");
            }
            foreach (['Empty', 'Only', 'Placeholder'] as $hidden) {
                $this->assertStringNotContainsString($hidden, $html, ($compact ? 'compact' : 'full') . " rail hides $hidden");
            }
        }
    }
}
