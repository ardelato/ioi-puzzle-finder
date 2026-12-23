<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/labyrinth_bake.php';

/** Synthetic labyrinth bake checks: log transport, piece ownership, floors, wall kinds and holes. */
function LabyrinthBakeAssert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException('Labyrinth bake test failed: ' . $message); }
}

// A maze at (10000, 0, 1000) turned 90 degrees, grid offset 0; local +X maps to world +Y. Its volume
// hugs the 2 x 2 room (local 0..1000), as the game's volumes hug their floors.
$maze = ['x' => 10000, 'y' => 0, 'z' => 1000, 'yaw' => 90];
$world = static fn(float $lx, float $ly): array => [10000 - $ly, $lx];
$tokens = ['ready=1', 'tries=0', 'mazes=1', 'M' . 'BP_HandmadeMirrorMaze9,10000,0,1000,90', 'B9500,500,1500,90,500,500,1000'];
$pieces = 0;
$wall = static function (float $lx, float $ly, bool $alongX, float $bottom, string $material) use (&$tokens, &$pieces, $world): void {
    [$wx, $wy] = $world($lx, $ly);
    // Upright 500 x 500 x 10 panel: long axis horizontal, one axis vertical.
    $long = $alongX ? [0, 500, 0] : [-500, 0, 0];
    $thin = $alongX ? [-10, 0, 0] : [0, 10, 0];
    $tokens[] = 'C' . 'cube^' . $material;
    $tokens[] = sprintf('I%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d', $wx, $wy, $bottom + 250, ...$long, ...$thin, ...[0, 0, 500]);
    $pieces++;
};
$tile = static function (float $lx, float $ly, float $top) use (&$tokens, &$pieces, $world): void {
    [$wx, $wy] = $world($lx, $ly);
    $tokens[] = 'Ccube^M_MirrorMaze_Floor';
    $tokens[] = sprintf('I%d,%d,%d,0,500,0,-500,0,0,0,0,10', $wx, $wy, $top);
    $pieces++;
};
// Floor 1 (z 1000): a 2 x 2 room, 8 boundary walls (6 glass, 2 solid), tiled but for cell (0, 0),
// which stands on ground that isn't a tile.
foreach ([0, 1] as $c) {
    $wall($c * 500 + 250, 0, true, 1000, 'M_MirrorMaze_Glass_01');
    $wall($c * 500 + 250, 1000, true, 1000, $c === 0 ? 'MI_MirrorMaze_Wall_05' : 'M_MirrorMaze_Glass_01');
    $wall(0, $c * 500 + 250, false, 1000, 'M_MirrorMaze_Glass_01');
    $wall(1000, $c * 500 + 250, false, 1000, $c === 0 ? 'MI_MirrorMaze_Wall_Color1' : 'M_MirrorMaze_Glass_01');
    foreach ([0, 1] as $r) { if ($c !== 0 || $r !== 0) { $tile($c * 500 + 250, $r * 500 + 250, 1000); } }
}
// Floor 2 (z 1500): same room, one tile missing at local cell (1, 1): a drop.
foreach ([0, 1] as $c) {
    $wall($c * 500 + 250, 0, true, 1500, 'M_MirrorMaze_Glass_01');
    $wall($c * 500 + 250, 1000, true, 1500, 'M_MirrorMaze_Glass_01');
    $wall(0, $c * 500 + 250, false, 1500, 'M_MirrorMaze_Glass_01');
    $wall(1000, $c * 500 + 250, false, 1500, 'M_MirrorMaze_Glass_01');
    foreach ([0, 1] as $r) { if ($c !== 1 || $r !== 1) { $tile($c * 500 + 250, $r * 500 + 250, 1500); } }
}
// Level 2000: a one-cell shaft with four walls is not a floor.
$wall(250, 0, true, 2000, 'M_MirrorMaze_Glass_01'); $wall(250, 500, true, 2000, 'M_MirrorMaze_Glass_01');
$wall(0, 250, false, 2000, 'M_MirrorMaze_Glass_01'); $wall(500, 250, false, 2000, 'M_MirrorMaze_Glass_01');
// A Pattern Grid board standing in the room is not a wall.
$wall(500, 250, false, 1000, 'MI_MirrorMaze_MazePatternSeek5');
// Jump pads: one on the lower floor under the drop, one outside every maze (ignored).
[$px, $py] = $world(750, 750);
$tokens[] = sprintf('P%d,%d,%d', $px, $py, 1015);
$tokens[] = 'P30000,30000,1015';
// A cube far outside the volume belongs to no maze; a non-cube mesh is never a piece.
$tokens[] = 'Ccube^M_MirrorMaze_Glass_01'; $tokens[] = 'I30000,30000,1250,500,0,0,0,10,0,0,0,500'; $pieces++;
$tokens[] = 'cubes=' . $pieces; $tokens[] = 'pads=2'; $tokens[] = 'ground=0'; $tokens[] = 'end=1';
$log = "[0]LogLoad: LoadMap: " . LABYRINTH_BAKE_DONE_MAP . "??game=/Script/Engine.GameModeBase?bake=level0=1;" . implode(';', $tokens) . "\n";

$dump = ParseLabyrinthBakeLog($log);
LabyrinthBakeAssert(count($dump['mazes']) === 1 && count($dump['mazes'][0]['boxes']) === 1, 'one maze with its volume');
LabyrinthBakeAssert(count($dump['pieces']) === $pieces, 'every piece transported');
$layouts = BuildLabyrinthLayouts($dump, ['777' => ['ptype' => 'mirrorMaze', 'x' => 10000.4, 'y' => -0.3, 'z' => 1000.2], '778' => ['ptype' => 'logicGrid', 'x' => 10000, 'y' => 0, 'z' => 1000]]);
LabyrinthBakeAssert(count($layouts) === 1, 'one layout');
$layout = $layouts[0];
LabyrinthBakeAssert($layout['pid'] === 777, 'catalogue puzzle matched by position and type');
LabyrinthBakeAssert(count($layout['floors']) === 2, 'two floors; the one-cell shaft is not a floor');
[$lower, $upper] = $layout['floors'];
LabyrinthBakeAssert(abs($lower['z'] - 1000) < 1 && abs($upper['z'] - 1500) < 1, 'floor heights');
LabyrinthBakeAssert(count($lower['walls']) === 8 && count($upper['walls']) === 8, 'eight walls per floor; the outside cube is excluded');
LabyrinthBakeAssert(array_sum(array_column($lower['walls'], 4)) === 2, 'solid walls by material, glass otherwise');
// Floor cells come as strips along the maze's X axis: [centre x, centre y, cells long].
$strips = static function (array $floor) use ($world): array {
    $found = [];
    foreach ($floor['cells'] as [$x, $y, $long]) {
        foreach ([[500, 250, 2], [500, 750, 2], [250, 250, 1], [250, 750, 1], [750, 250, 1], [750, 750, 1]] as [$lx, $ly, $cells]) {
            [$ex, $ey] = $world($lx, $ly);
            if ($long === $cells && abs($x - $ex) < 1 && abs($y - $ey) < 1) { $found[] = "$lx,$ly,$cells"; }
        }
    }
    sort($found);
    return $found;
};
LabyrinthBakeAssert($strips($lower) === ['500,250,2', '500,750,2'] && count($lower['cells']) === 2, 'the lowest floor of a walled maze is floor throughout, untiled ground included');
LabyrinthBakeAssert($strips($upper) === ['250,750,1', '500,250,2'] && count($upper['cells']) === 2, 'an upper floor is its tiles; the missing tile is a drop');
LabyrinthBakeAssert(count($dump['pads']) === 2, 'jump pads transported');
LabyrinthBakeAssert(count($lower['marks']) === 1 && $lower['marks'][0][2] === 1, 'up marker on the pad\'s floor');
LabyrinthBakeAssert(abs($lower['marks'][0][0] - $px) < 1 && abs($lower['marks'][0][1] - $py) < 1, 'up marker at the pad');
LabyrinthBakeAssert($upper['marks'] === [], 'no marker on the floor above the pad');
$w = $lower['walls'][0];
LabyrinthBakeAssert(abs(hypot($w[2] - $w[0], $w[3] - $w[1]) - 500) < 1, 'walls are one cell long');
// Radar tables flatten the layout consistently.
$tables = RadarLabyrinthTables($layouts);
LabyrinthBakeAssert($tables['MazeFloorStart'] === [0] && $tables['MazeFloorEnd'] === [2] && count($tables['WallAX']) === 16 && count($tables['TileX']) === 4 && $tables['TileLen'] === [2, 2, 2, 1], 'radar tables');
LabyrinthBakeAssert($tables['FloorWallStart'] === [0, 8] && $tables['FloorTileStart'] === [0, 2] && $tables['FloorTileEnd'] === [2, 4], 'radar table ranges');
LabyrinthBakeAssert($tables['FloorMarkStart'] === [0, 1] && $tables['FloorMarkEnd'] === [1, 1] && $tables['MarkKind'] === [1], 'radar marker tables');
// The view circle of a floor: the room's centre, its half-diagonal and the margin.
[$ex, $ey] = $world(500, 500);
LabyrinthBakeAssert(abs($tables['FloorCX'][0] - $ex) < 1 && abs($tables['FloorCY'][0] - $ey) < 1 && abs($tables['FloorFit'][0] - (750 + RADAR_LABYRINTH_FIT_MARGIN)) < 1, 'radar view circle');

// A maze without volumes is left out and named. A maze of open walkways is drawn from its tiles alone.
$open = ['ready=1', 'tries=0', 'mazes=2', 'MBP_HandmadeMirrorMaze_NoVolumes,50000,0,1000,0', 'MBP_HandmadeMirrorMaze_Open,0,0,1000,0', 'B5000,5000,1750,0,5000,5000,1000'];
$openPieces = 0;
foreach ([1000, 1500] as $bottom) {
    // Six scattered walls and a three-tile walkway per level: walkways in a hall, not rooms.
    for ($c = 0; $c < 6; $c++) {
        $open[] = 'Ccube^M_MirrorMaze_Glass_01';
        $open[] = sprintf('I%d,%d,%d,500,0,0,0,10,0,0,0,500', $c * 500 + 250, $c * 1000, $bottom + 250);
        $openPieces++;
    }
    foreach ([0, 1, 2] as $c) {
        $open[] = 'Ccube^M_MirrorMaze_Floor';
        $open[] = sprintf('I%d,%d,%d,0,500,0,-500,0,0,0,0,10', $c * 500 + 250, 250, $bottom);
        $openPieces++;
    }
}
// Ground traces through the volume (lattice 125 + 250 i, heights above 600). The cell next to the
// walkway has stone under three of its four traces on the lower level and one hit at the upper level.
// Two cells on, one trace of four met stone and the rest fell through: columns the dump leaves out.
array_push($open, 'G100000,0', 'g6,0,400', 'g6,1,410', 'g7,0,395', 'g7,1,900', 'g10,0,400');
array_push($open, 'cubes=' . $openPieces, 'pads=0', 'ground=5', 'end=1');
$skipped = [];
$none = BuildLabyrinthLayouts(ParseLabyrinthBakeLog('LoadMap: ' . LABYRINTH_BAKE_DONE_MAP . '?bake=' . implode(';', $open) . "\n"), [], $skipped);
LabyrinthBakeAssert($skipped === ['BP_HandmadeMirrorMaze_NoVolumes' => 'no bounding volumes'], 'a maze without volumes is named');
LabyrinthBakeAssert(count($none) === 1 && count($none[0]['floors']) === 2, 'a maze of open walkways is drawn');
LabyrinthBakeAssert($none[0]['floors'][0]['cells'][0][2] === 4 && $none[0]['floors'][1]['cells'][0][2] === 3, 'traced ground under at least half of a cell makes it floor, on that level only; one hit among traces through open air does not');
foreach ($none[0]['floors'] as $floor) {
    LabyrinthBakeAssert(count($floor['cells']) === 1, 'an open maze has only its tiles and traced ground as floor, on the lowest level too');
    LabyrinthBakeAssert(count($floor['walls']) === 6, 'an open maze keeps every wall, also those over open air');
}
$skipped = [];
BuildLabyrinthLayouts($dump, [], $skipped);
LabyrinthBakeAssert($skipped === [], 'a walled, tiled maze is not skipped');
LabyrinthBakeAssert(array_keys(LABYRINTH_BAKE_LEVELS) === ['pyramid', 'tutorial', 'deluxe', 'redwood'] && !in_array([], LABYRINTH_BAKE_LEVELS, true), 'every level set names its levels');

// The dump carries a maze's yaw in whole degrees; the bake takes the exact one from the walls, so the
// floor cells stay on the walls. A six-cell corridor turned 30.4 degrees, dumped as 30.
$turned = ['ready=1', 'tries=0', 'mazes=1', 'MBP_HandmadeMirrorMaze_Turned,0,0,1000,30', 'B0,0,1250,30,6000,6000,500'];
[$tc, $ts] = [cos(deg2rad(30.4)), sin(deg2rad(30.4))];
foreach ([0, 500] as $ly) {
    for ($c = 0; $c < 6; $c++) {
        $lx = $c * 500 + 250;
        $turned[] = 'Ccube^M_MirrorMaze_Glass_01';
        $turned[] = sprintf('I%d,%d,1250,%d,%d,0,%d,%d,0,0,0,500', round($lx * $tc - $ly * $ts), round($lx * $ts + $ly * $tc), round(500 * $tc), round(500 * $ts), round(-10 * $ts), round(10 * $tc));
    }
}
array_push($turned, 'cubes=12', 'pads=0', 'ground=0', 'end=1');
$turnedLayout = BuildLabyrinthLayouts(ParseLabyrinthBakeLog('LoadMap: ' . LABYRINTH_BAKE_DONE_MAP . '?bake=' . implode(';', $turned) . "\n"))[0];
LabyrinthBakeAssert(abs($turnedLayout['yaw'] - 30.4) < 0.05, 'the exact yaw comes from the walls');
[$sx, $sy, $long] = $turnedLayout['floors'][0]['cells'][0];
LabyrinthBakeAssert(count($turnedLayout['floors'][0]['cells']) === 1 && $long === 6 && abs($sx - (1500 * $tc - 250 * $ts)) < 3 && abs($sy - (1500 * $ts + 250 * $tc)) < 3, 'floor cells sit between the turned walls');

// Transport failures are reported, never silently baked.
foreach (['end=1' => 'end=0', 'cubes=' . $pieces => 'cubes=' . ($pieces + 1), 'ready=1' => 'ready=0', 'pads=2' => 'pads=3', 'ground=0' => 'ground=1'] as $from => $to) {
    $failed = false;
    try { ParseLabyrinthBakeLog(str_replace($from, $to, $log)); } catch (RuntimeException) { $failed = true; }
    LabyrinthBakeAssert($failed, 'rejects a dump with ' . $to);
}
$failed = false;
try { ParseLabyrinthBakeLog('no bake here'); } catch (RuntimeException) { $failed = true; }
LabyrinthBakeAssert($failed, 'rejects a log without the done map');
echo "Labyrinth bake transport, ownership, floor, wall-kind, floor-cell, jump-pad marker, skipped-maze and radar table checks passed.\n";
