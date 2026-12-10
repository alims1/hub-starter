<?php
/**
 * Generates the app icons img/icon-192-light.png and img/icon-512-light.png (used by
 * manifest.json and sw.js): a rounded square in one colour with one letter centred on it.
 *
 *   php bin/make_icons.php [--color=#334155] [--letter=H] [--font=/path/to/Bold.ttf] [--out=img]
 *
 *   --color   background, #rrggbb (default #334155). The letter is white or near-black,
 *             whichever reads better on it.
 *   --letter  one character, upper-cased (default H). Use the organisation's initial.
 *   --font    a TrueType font for the letter. Without it a bold system font is looked for
 *             (DejaVu Sans, Liberation Sans, Arial); with none found, or no FreeType in GD,
 *             a scaled-up built-in bitmap letter is used.
 *   --out     folder to write to (default: the img/ folder next to bin/).
 *
 * Needs the GD extension. Exit codes: 0 written, 1 GD missing, 2 bad option.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function icons_fail(string $msg, int $code): never
{
    fwrite(STDERR, "make_icons: $msg\n");
    exit($code);
}

/** WCAG relative luminance of an [r, g, b] colour. */
function icons_luminance(array $rgb): float
{
    $lin = static function (int $c): float {
        $s = $c / 255;
        return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * $lin($rgb[0]) + 0.7152 * $lin($rgb[1]) + 0.0722 * $lin($rgb[2]);
}

/** White or near-black, whichever has the higher contrast against $bg. */
function icons_letter_colour(array $bg): array
{
    $l = icons_luminance($bg);
    $dark = [17, 24, 39];
    $onWhite = 1.05 / ($l + 0.05);
    $onDark = ($l + 0.05) / (icons_luminance($dark) + 0.05);
    return $onWhite >= $onDark ? [255, 255, 255] : $dark;
}

function icons_find_font(?string $given): ?string
{
    if (!function_exists('imagettftext')) {
        return null;
    }
    if ($given !== null && $given !== '') {
        return is_file($given) ? $given : icons_fail("font not found: $given", 2);
    }
    $win = rtrim((string) (getenv('WINDIR') ?: 'C:/Windows'), '\\/') . '/Fonts/';
    foreach ([
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        '/usr/share/fonts/liberation-sans/LiberationSans-Bold.ttf',
        '/System/Library/Fonts/Supplemental/Arial Bold.ttf',
        '/Library/Fonts/Arial Bold.ttf',
        $win . 'arialbd.ttf',
        $win . 'segoeuib.ttf',
    ] as $f) {
        if (is_file($f)) {
            return $f;
        }
    }
    return null;
}

/** One icon, drawn 4x larger and scaled down for smooth edges. */
function icons_render(int $size, array $bg, string $letter, ?string $font): \GdImage
{
    $ss = 4;
    $big = $size * $ss;
    $im = imagecreatetruecolor($big, $big);
    imagealphablending($im, false);
    imagefilledrectangle($im, 0, 0, $big - 1, $big - 1, imagecolorallocatealpha($im, 0, 0, 0, 127));
    imagealphablending($im, true);

    $fill = imagecolorallocate($im, $bg[0], $bg[1], $bg[2]);
    $r = (int) round($big * 0.18);
    imagefilledrectangle($im, $r, 0, $big - 1 - $r, $big - 1, $fill);
    imagefilledrectangle($im, 0, $r, $big - 1, $big - 1 - $r, $fill);
    foreach ([[$r, $r], [$big - 1 - $r, $r], [$r, $big - 1 - $r], [$big - 1 - $r, $big - 1 - $r]] as [$cx, $cy]) {
        imagefilledellipse($im, $cx, $cy, 2 * $r, 2 * $r, $fill);
    }

    $fg = icons_letter_colour($bg);
    $ink = imagecolorallocate($im, $fg[0], $fg[1], $fg[2]);
    if ($font !== null) {
        // Measure at a trial size, then scale so the glyph is half the icon tall and at most 60% wide.
        $trial = 100.0;
        $b = imagettfbbox($trial, 0, $font, $letter);
        $w = max($b[2], $b[4]) - min($b[0], $b[6]);
        $h = max($b[1], $b[3]) - min($b[5], $b[7]);
        $pt = $trial * min(($big * 0.5) / max($h, 1), ($big * 0.6) / max($w, 1));
        $b = imagettfbbox($pt, 0, $font, $letter);
        $minX = min($b[0], $b[6]);
        $minY = min($b[5], $b[7]);
        $w = max($b[2], $b[4]) - $minX;
        $h = max($b[1], $b[3]) - $minY;
        imagettftext($im, $pt, 0, (int) round(($big - $w) / 2 - $minX), (int) round(($big - $h) / 2 - $minY), $ink, $font, $letter);
    } else {
        $fw = imagefontwidth(5);
        $fh = imagefontheight(5);
        $glyph = imagecreatetruecolor($fw, $fh);
        imagealphablending($glyph, false);
        imagefilledrectangle($glyph, 0, 0, $fw - 1, $fh - 1, imagecolorallocatealpha($glyph, 0, 0, 0, 127));
        imagestring($glyph, 5, 0, 0, $letter, imagecolorallocate($glyph, $fg[0], $fg[1], $fg[2]));
        $th = (int) round($big * 0.6);
        $tw = (int) round($th * $fw / $fh);
        imagecopyresized($im, $glyph, (int) (($big - $tw) / 2), (int) (($big - $th) / 2), 0, 0, $tw, $th, $fw, $fh);
    }

    $out = imagecreatetruecolor($size, $size);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagefilledrectangle($out, 0, 0, $size - 1, $size - 1, imagecolorallocatealpha($out, 0, 0, 0, 127));
    imagecopyresampled($out, $im, 0, 0, 0, 0, $size, $size, $big, $big);
    return $out;
}

if (!function_exists('imagecreatetruecolor')) {
    icons_fail('the GD extension is not loaded; enable it in php.ini', 1);
}

$opt = getopt('', ['color:', 'letter:', 'font:', 'out:']);
$color = (string) ($opt['color'] ?? '#334155');
if (!preg_match('/^#?([0-9a-fA-F]{6})$/', $color, $m)) {
    icons_fail("--color must look like #334155, got '$color'", 2);
}
$bg = array_map('hexdec', str_split($m[1], 2));
$letter = trim((string) ($opt['letter'] ?? 'H'));
$letter = function_exists('mb_substr') ? mb_strtoupper(mb_substr($letter, 0, 1)) : strtoupper(substr($letter, 0, 1));
if ($letter === '') {
    icons_fail('--letter must be one character', 2);
}
$outDir = rtrim((string) ($opt['out'] ?? dirname(__DIR__) . '/img'), '\\/');
if (!is_dir($outDir) || !is_writable($outDir)) {
    icons_fail("cannot write to $outDir", 2);
}
$font = icons_find_font(isset($opt['font']) ? (string) $opt['font'] : null);
if ($font === null) {
    fwrite(STDERR, "make_icons: no TrueType font found; using a built-in bitmap letter (pass --font=... for a smoother one)\n");
}

foreach ([192, 512] as $size) {
    $file = "$outDir/icon-$size-light.png";
    if (!imagepng(icons_render($size, $bg, $letter, $font), $file, 9)) {
        icons_fail("could not write $file", 1);
    }
    echo "wrote $file\n";
}
