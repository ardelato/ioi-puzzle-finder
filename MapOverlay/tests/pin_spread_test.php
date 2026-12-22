<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/pin_pool.php';

function SpreadCheck(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

// Three pins on one spot, one 50 units from them, and two far off that stand just far enough apart.
$xs = [0.0, 0.0, 0.0, 30.0, 5000.0, 5000.0 + OVERLAY_PIN_APART];
$ys = [0.0, 0.0, 0.0, 40.0, 0.0, 0.0];
[$spreadX, $spreadY] = OverlaySpreadPins($xs, $ys);
$closest = INF;
$furthest = 0.0;
foreach ($spreadX as $pin => $x) {
    foreach ($spreadX as $other => $otherX) {
        if ($other > $pin) { $closest = min($closest, hypot($otherX - $x, $spreadY[$other] - $spreadY[$pin])); }
    }
    $furthest = max($furthest, hypot($x - $xs[$pin], $spreadY[$pin] - $ys[$pin]));
}
SpreadCheck($closest >= OVERLAY_PIN_APART, 'Pins on one spot or close together must be drawn apart.');
SpreadCheck($furthest < 2 * OVERLAY_PIN_APART, 'Spread pins must stay near their place.');
SpreadCheck(array_slice($spreadX, 4) === array_slice($xs, 4) && array_slice($spreadY, 4) === array_slice($ys, 4), 'Pins far enough apart must not move.');
SpreadCheck(OverlaySpreadPins($xs, $ys) === [$spreadX, $spreadY], 'Spreading must give the same result every time.');
SpreadCheck(OverlaySpreadPins([], []) === [[], []], 'No pins must spread to no pins.');

echo "Pin spreading same-spot, close-pair, untouched-pin and repeatability checks passed.\n";
