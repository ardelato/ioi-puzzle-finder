<?php

declare(strict_types=1);

/** Draw at 4x and downsample to keep the small circular HUD edges smooth. */
function DrawRadarArt(string $asset): GdImage
{
    $scale = 4;
    $large = imagecreatetruecolor(256 * $scale, 256 * $scale);
    imagealphablending($large, false);
    imagesavealpha($large, true);
    imagefill($large, 0, 0, imagecolorallocatealpha($large, 0, 0, 0, 127));
    $color = static fn(int $r, int $g, int $b, int $alpha): int => imagecolorallocatealpha($large, $r, $g, $b, $alpha);
    if ($asset === 'SSRadRing') {
        $disk = $color(9, 24, 30, 35);
        $gold = $color(220, 181, 99, 8);
        $subtle = $color(199, 164, 91, 100);
        $cross = $color(143, 178, 176, 114);
        imagefilledellipse($large, 128 * $scale, 128 * $scale, 252 * $scale, 252 * $scale, $disk);
        imagesetthickness($large, $scale);
        foreach ([[8, 128, 248, 128], [128, 8, 128, 248]] as [$x1, $y1, $x2, $y2]) {
            imageline($large, $x1 * $scale, $y1 * $scale, $x2 * $scale, $y2 * $scale, $cross);
        }
        imageellipse($large, 128 * $scale, 128 * $scale, 96 * $scale, 96 * $scale, $cross);
        imageellipse($large, 128 * $scale, 128 * $scale, 228 * $scale, 228 * $scale, $subtle);
        imagesetthickness($large, 2 * $scale);
        imageellipse($large, 128 * $scale, 128 * $scale, 252 * $scale, 252 * $scale, $gold);
        foreach ([0, 90, 180, 270] as $angle) {
            $radians = deg2rad($angle);
            imageline($large, (int)((128 + 118 * cos($radians)) * $scale), (int)((128 + 118 * sin($radians)) * $scale),
                (int)((128 + 125 * cos($radians)) * $scale), (int)((128 + 125 * sin($radians)) * $scale), $gold);
        }
    } elseif ($asset === 'SSRadHead' || $asset === 'SSBeaconA') {
        // The texture fills the template; the widget renders it at 18px. The heading arrow is
        // cyan; the return beacon's rim arrow is the same shape in the beacon's orange, as its
        // own texture because a tint only darkens the cyan one.
        [$outline, $body, $highlight] = $asset === 'SSRadHead'
            ? [$color(5, 35, 43, 0), $color(73, 226, 235, 0), $color(195, 255, 255, 8)]
            : [$color(43, 22, 5, 0), $color(255, 150, 40, 0), $color(255, 226, 180, 8)];
        imagefilledpolygon($large, [128 * $scale, 20 * $scale, 222 * $scale, 228 * $scale,
            128 * $scale, 182 * $scale, 34 * $scale, 228 * $scale], $outline);
        imagefilledpolygon($large, [128 * $scale, 33 * $scale, 209 * $scale, 214 * $scale,
            128 * $scale, 174 * $scale, 47 * $scale, 214 * $scale], $body);
        imagesetthickness($large, 3 * $scale);
        imageline($large, 128 * $scale, 42 * $scale, 128 * $scale, 164 * $scale, $highlight);
    } elseif (in_array($asset, ['SSButtonN', 'SSButtonH', 'SSButtonP'], true)) {
        $fill = match ($asset) { 'SSButtonN' => $color(12, 24, 30, 20), 'SSButtonH' => $color(28, 46, 54, 12), default => $color(70, 58, 30, 10) };
        imagefilledrectangle($large, 6 * $scale, 6 * $scale, 250 * $scale - 1, 250 * $scale - 1, $fill);
        imagesetthickness($large, 8 * $scale);
        imagerectangle($large, 6 * $scale, 6 * $scale, 250 * $scale - 1, 250 * $scale - 1, $color(220, 181, 99, $asset === 'SSButtonN' ? 40 : 0));
    } elseif ($asset === 'SSToggle0' || $asset === 'SSToggle1') {
        $on = $asset === 'SSToggle1';
        $s = static fn(float $v): int => (int)round($v * $scale);
        // Horizontal units are halved: the widget stretches the texture to twice its height.
        $track = $on ? $color(120, 96, 48, 10) : $color(12, 24, 30, 15);
        $edge = $color(220, 181, 99, $on ? 0 : 50);
        imagefilledellipse($large, $s(64), $s(128), $s(120), $s(232), $edge);
        imagefilledellipse($large, $s(192), $s(128), $s(120), $s(232), $edge);
        imagefilledrectangle($large, $s(64), $s(12), $s(192), $s(244), $edge);
        imagefilledellipse($large, $s(64), $s(128), $s(104), $s(208), $track);
        imagefilledellipse($large, $s(192), $s(128), $s(104), $s(208), $track);
        imagefilledrectangle($large, $s(64), $s(24), $s(192), $s(232), $track);
        imagefilledellipse($large, $s($on ? 186 : 70), $s(128), $s(84), $s(168), $on ? $color(240, 215, 154, 0) : $color(150, 160, 160, 0));
    } elseif (in_array($asset, ['SSCheckNo', 'SSCheckOn', 'SSCheckHf'], true)) {
        // Map filter checkboxes in the game's gold-diamond style.
        $gold = $color(220, 181, 99, 0);
        $fill = $color(9, 24, 30, 30);
        $diamond = static fn(int $r): array => [128 * $scale, (128 - $r) * $scale, (128 + $r) * $scale, 128 * $scale, 128 * $scale, (128 + $r) * $scale, (128 - $r) * $scale, 128 * $scale];
        imagefilledpolygon($large, $diamond(104), $fill);
        imagesetthickness($large, 14 * $scale);
        imagepolygon($large, $diamond(100), $gold);
        if ($asset === 'SSCheckOn') { imagefilledpolygon($large, $diamond(58), $gold); }
        // Some of a category's types: the lower half of the filled diamond.
        if ($asset === 'SSCheckHf') { imagefilledpolygon($large, [(128 - 58) * $scale, 128 * $scale, (128 + 58) * $scale, 128 * $scale, 128 * $scale, (128 + 58) * $scale], $gold); }
    } elseif ($asset === 'SSArrowRt' || $asset === 'SSArrowDn') {
        // A category's open/close arrow: pointing right when shut, down when open.
        $gold = $color(220, 181, 99, 0);
        $points = $asset === 'SSArrowRt' ? [84, 44, 196, 128, 84, 212] : [44, 84, 212, 84, 128, 196];
        imagefilledpolygon($large, array_map(static fn(int $v): int => $v * $scale, $points), $gold);
    } elseif ($asset === 'SSFoldTUp' || $asset === 'SSFoldTDn') {
        // The map menu's fold tab: a gold plate with pointed ends, like the game's Expand tab,
        // with a dark arrow. Horizontal units are quartered: the widget draws it four times as
        // wide as it is tall.
        $s = static fn(float $v): int => (int)round($v * $scale);
        imagefilledpolygon($large, [$s(28), $s(8), $s(228), $s(8), $s(252), $s(128), $s(228), $s(248), $s(28), $s(248), $s(4), $s(128)], $color(220, 181, 99, 0));
        $arrow = $asset === 'SSFoldTUp' ? [$s(128), $s(60), $s(150), $s(190), $s(106), $s(190)] : [$s(106), $s(66), $s(150), $s(66), $s(128), $s(196)];
        imagefilledpolygon($large, $arrow, $color(20, 36, 46, 0));
    } else {
        throw new InvalidArgumentException('Unknown radar artwork: ' . $asset);
    }
    $canvas = imagecreatetruecolor(256, 256);
    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);
    imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
    imagecopyresampled($canvas, $large, 0, 0, 0, 0, 256, 256, 256 * $scale, 256 * $scale);
    imagedestroy($large);
    return $canvas;
}

/**
 * The return beacon's pin: the game's own custom map marker, read out of the texture template,
 * with its colour turned to the beacon beam's orange and a dark edge so it holds on any ground.
 */
function DrawBeaconArt(string $template): GdImage
{
    $uexp = @file_get_contents($template . '.uexp');
    $headerSize = 285;
    if ($uexp === false || strlen($uexp) < $headerSize + 256 * 256 * 4) { throw new RuntimeException('Invalid or truncated MapMarker texture template.'); }
    $marker = imagecreatetruecolor(256, 256);
    imagealphablending($marker, false);
    imagesavealpha($marker, true);
    $opacity = [];
    // The template's pixels are BGRA, transposed by column (see InjectIcon).
    for ($x = 0; $x < 256; $x++) {
        for ($y = 0; $y < 256; $y++) {
            $at = $headerSize + ($x * 256 + $y) * 4;
            [$b, $g, $r, $a] = [ord($uexp[$at]), ord($uexp[$at + 1]), ord($uexp[$at + 2]), ord($uexp[$at + 3])];
            // Coloured pixels turn the beam's orange; the marker's white parts stay white.
            $max = max($r, $g, $b); $min = min($r, $g, $b);
            $grey = ($max + $min) / 2;
            $tint = min(1.0, ($max - $min) / 255 * 3);
            $rgb = array_map(static fn(int $orange): int => (int)round((1 - $tint) * $grey + $tint * $orange), [255, 150, 40]);
            $opacity[$x][$y] = $a;
            imagesetpixel($marker, $y, $x, imagecolorallocatealpha($marker, $rgb[0], $rgb[1], $rgb[2], 127 - intdiv($a, 2)));
        }
    }
    // The dark edge: every pixel within reach of the marker, as opaque as the nearest part of it.
    $canvas = imagecreatetruecolor(256, 256);
    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);
    imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
    $reach = 6;
    for ($y = 0; $y < 256; $y++) {
        for ($x = 0; $x < 256; $x++) {
            $edge = 0;
            for ($dy = -$reach; $dy <= $reach; $dy++) {
                for ($dx = -$reach; $dx <= $reach; $dx++) {
                    if ($dx * $dx + $dy * $dy > $reach * $reach) { continue; }
                    $edge = max($edge, $opacity[$y + $dy][$x + $dx] ?? 0);
                }
            }
            if ($edge > 0) { imagesetpixel($canvas, $x, $y, imagecolorallocatealpha($canvas, 20, 16, 10, 127 - intdiv($edge, 2))); }
        }
    }
    imagealphablending($canvas, true);
    imagecopy($canvas, $marker, 0, 0, 0, 0, 256, 256);
    imagealphablending($canvas, false);
    return $canvas;
}

function BuildRadarArtMain(array $argv): int
{
    $options = getopt('', ['output-dir:', 'template:'], $next);
    if ($next !== count($argv) || !isset($options['output-dir'], $options['template']) || !is_string($options['output-dir']) || $options['output-dir'] === '' || !is_string($options['template']) || $options['template'] === '') {
        throw new InvalidArgumentException('Usage: php build_radar_art.php --output-dir DIR --template PATHSTEM');
    }
    $output = realpath($options['output-dir']);
    if ($output === false || !is_dir($output)) { throw new InvalidArgumentException('Output directory must exist.'); }
    require_once __DIR__ . '/../lib/icon_texture.php';
    $template = $options['template'];
    $manifest = [];
    foreach (['SSRadRing', 'SSRadHead', 'SSCheckNo', 'SSCheckOn', 'SSCheckHf', 'SSArrowRt', 'SSArrowDn', 'SSFoldTUp', 'SSFoldTDn', 'SSButtonN', 'SSButtonH', 'SSButtonP', 'SSToggle0', 'SSToggle1', 'SSBeacon0', 'SSBeaconA'] as $asset) {
        $pngPath = $output . DIRECTORY_SEPARATOR . $asset . '.png';
        $image = $asset === 'SSBeacon0' ? DrawBeaconArt($template) : DrawRadarArt($asset);
        try { if (!imagepng($image, $pngPath)) { throw new RuntimeException('Cannot write radar artwork.'); } }
        finally { imagedestroy($image); }
        InjectIcon($template, $pngPath, $output . DIRECTORY_SEPARATOR . $asset);
        $manifest[$asset] = ['asset' => $asset, 'pngSha256' => hash_file('sha256', $pngPath),
            'package' => '/Game/ASophia/UI/HUD/Markers/Textures/' . $asset];
    }
    $json = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    if (file_put_contents($output . DIRECTORY_SEPARATOR . 'radar-art.json', $json) !== strlen($json)) {
        throw new RuntimeException('Cannot write radar artwork manifest.');
    }
    echo "Packed eleven radar and map HUD textures.\n";
    return 0;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try { exit(BuildRadarArtMain($argv)); }
    catch (Throwable $error) { fwrite(STDERR, $error->getMessage() . "\n"); exit(1); }
}
