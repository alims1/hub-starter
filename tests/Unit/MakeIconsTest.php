<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class MakeIconsTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        if (!function_exists('imagecreatefrompng')) {
            $this->markTestSkipped('GD is not available');
        }
        $this->tmp = sys_get_temp_dir() . '/icons_' . uniqid();
        mkdir($this->tmp);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tmp . '/*') ?: [] as $f) {
            unlink($f);
        }
        @rmdir($this->tmp);
    }

    /** @return array{0:int,1:string} exit code and combined output */
    private function runScript(array $args): array
    {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/make_icons.php');
        foreach ($args as $a) {
            $cmd .= ' ' . escapeshellarg($a);
        }
        exec($cmd . ' 2>&1', $out, $code);
        return [$code, implode("\n", $out)];
    }

    /** @return array{0:int,1:int,2:int,3:int} r, g, b, GD alpha (0 opaque .. 127 transparent) */
    private static function px(\GdImage $im, int $x, int $y): array
    {
        $c = imagecolorat($im, $x, $y);
        return [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF, ($c >> 24) & 0x7F];
    }

    /** Rounded square in $rgb with transparent corners and a letter in the middle. */
    private function assertIcon(string $file, int $size, array $rgb): void
    {
        $this->assertFileExists($file);
        [$w, $h] = getimagesize($file);
        $this->assertSame([$size, $size], [$w, $h]);
        $im = imagecreatefrompng($file);
        $this->assertSame(127, self::px($im, 0, 0)[3], 'corner is transparent');
        $bg = self::px($im, (int) ($size * 0.10), (int) ($size * 0.5));
        $this->assertSame([$rgb[0], $rgb[1], $rgb[2], 0], $bg, 'background colour at the left edge');
        $letter = 0;
        for ($y = (int) ($size * 0.2); $y < $size * 0.8; $y += 2) {
            for ($x = (int) ($size * 0.2); $x < $size * 0.8; $x += 2) {
                $p = self::px($im, $x, $y);
                if (abs($p[0] - $rgb[0]) + abs($p[1] - $rgb[1]) + abs($p[2] - $rgb[2]) > 200) {
                    $letter++;
                }
            }
        }
        $this->assertGreaterThan(50, $letter, 'a letter is drawn in a contrasting colour');
    }

    public function test_default_icons(): void
    {
        [$code, $out] = $this->runScript(['--out=' . $this->tmp]);
        $this->assertSame(0, $code, $out);
        $this->assertIcon($this->tmp . '/icon-192-light.png', 192, [0x0f, 0x4c, 0x66]);
        $this->assertIcon($this->tmp . '/icon-512-light.png', 512, [0x0f, 0x4c, 0x66]);
    }

    public function test_color_and_letter_options(): void
    {
        [$code, $out] = $this->runScript(['--out=' . $this->tmp, '--color=#f5c400', '--letter=q']);
        $this->assertSame(0, $code, $out);
        $this->assertIcon($this->tmp . '/icon-192-light.png', 192, [0xF5, 0xC4, 0x00]);
    }

    public function test_bad_color_is_refused(): void
    {
        [$code] = $this->runScript(['--out=' . $this->tmp, '--color=blue']);
        $this->assertNotSame(0, $code);
        $this->assertSame([], glob($this->tmp . '/*') ?: []);
    }

    public function test_shipped_icons_are_generated_placeholders(): void
    {
        $img = dirname(__DIR__, 2) . '/img/';
        $this->assertIcon($img . 'icon-192-light.png', 192, [0x0f, 0x4c, 0x66]);
        $this->assertIcon($img . 'icon-512-light.png', 512, [0x0f, 0x4c, 0x66]);
    }
}
