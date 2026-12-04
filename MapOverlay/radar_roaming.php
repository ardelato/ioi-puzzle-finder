<?php

declare(strict_types=1);

/*
 * Roaming puzzles. The game puts some puzzles in the world that no data file lists a place
 * for, and that its sandbox zones' spawnedPuzzles leave out too:
 *  - Skydrops spawned by the zones' spawn volumes: Rosary actors with automaticallySpawned
 *    set and no KrakenId. Each lasts about an hour, then others appear elsewhere. A solve is
 *    saved under the actor's PuzzleLocalId.
 *  - Armillary Rings from the sandbox pool: GyroPuzzle actors with a KrakenId the catalog
 *    has no pin for. They solve by KrakenId like any other puzzle.
 * A budgeted pass walks the actors of those two classes, keeps the unsolved ones and
 * publishes them as extra points behind the indexed ones, at the actors' own positions.
 * The compass, the map and the counts treat them as daily puzzles.
 *
 * Seen on 2026-12-01 in the offline world: 110 such Skydrops and 131 such Armillary Rings.
 */

const RADAR_ROAM_BUDGET = 40;
/** Compass ticks (0.1 s) between two passes. */
const RADAR_ROAM_REST_TICKS = 30;
const RADAR_ROAM_ZONE_CELL_CM = 4000;
/** A roaming point's availability zone: daily, but outside the Hub zones the game is asked about. */
const RADAR_ROAM_AVAILABILITY = 99;

/** The roaming classes whose type this radar indexes: native class, type key, how a solve is read. */
function RadarRoamingKinds(array $index): array
{
    $kinds = [];
    foreach ([['Rosary', 'rosary', 'key'], ['GyroPuzzle', 'gyroRing', 'id']] as [$class, $key, $solve]) {
        $type = array_search($key, $index['typeKeys'], true);
        if ($type !== false) { $kinds[] = ['class' => $class, 'key' => $key, 'solve' => $solve, 'type' => $type]; }
    }
    return $kinds;
}

/**
 * A coarse map from position to zone, for puzzles that come without one: each cell takes the
 * zone most indexed points in it have, or else that of the nearest cells that have any.
 */
function RadarRoamingZoneGrid(array $index): array
{
    $cell = RADAR_ROAM_ZONE_CELL_CM;
    // The index's cells need not be a whole number of these: cover its whole extent.
    $scale = $index['cellSizeCm'] / $cell;
    $originX = (int)floor($index['originCellX'] * $scale);
    $originY = (int)floor($index['originCellY'] * $scale);
    $width = (int)ceil(($index['originCellX'] + $index['width']) * $scale) - $originX;
    $height = (int)ceil(($index['originCellY'] + $index['height']) * $scale) - $originY;
    $votes = [];
    foreach ($index['positions'] as $point => $position) {
        $zone = $index['zones'][$point] ?? 0;
        if ($zone <= 0 || $zone >= 16) { continue; }
        $position = (array)$position;
        $x = (int)floor($position['x'] / $cell) - $originX;
        $y = (int)floor($position['y'] / $cell) - $originY;
        if ($x < 0 || $x >= $width || $y < 0 || $y >= $height) { continue; }
        $votes[$y * $width + $x][$zone] = ($votes[$y * $width + $x][$zone] ?? 0) + 1;
    }
    $winner = static function (array $tally): int {
        if ($tally === []) { return 0; }
        ksort($tally, SORT_NUMERIC);
        return (int)array_search(max($tally), $tally, true);
    };
    $zones = array_fill(0, $width * $height, 0);
    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            $tally = $votes[$y * $width + $x] ?? [];
            for ($reach = 1; $tally === [] && $reach <= 6; $reach++) {
                for ($dy = -$reach; $dy <= $reach; $dy++) {
                    for ($dx = -$reach; $dx <= $reach; $dx++) {
                        if (max(abs($dx), abs($dy)) !== $reach) { continue; }
                        $nx = $x + $dx; $ny = $y + $dy;
                        if ($nx < 0 || $nx >= $width || $ny < 0 || $ny >= $height) { continue; }
                        foreach ($votes[$ny * $width + $nx] ?? [] as $zone => $count) { $tally[$zone] = ($tally[$zone] ?? 0) + $count; }
                    }
                }
            }
            $zones[$y * $width + $x] = $winner($tally);
        }
    }
    return ['zones' => $zones, 'width' => $width, 'height' => $height, 'originX' => $originX, 'originY' => $originY, 'cellCm' => $cell];
}

/** The per-point arrays a roaming point extends, and where each one's values come from. */
function RadarRoamingPointArrays(): array
{
    return ['SSRadarX' => 'SSRadarRoamX', 'SSRadarY' => 'SSRadarRoamY', 'SSRadarZ' => 'SSRadarRoamZ', 'SSRadarPuzzleIds' => 'SSRadarRoamId',
        'SSRadarPointTypes' => 'SSRadarRoamType', 'SSRadarHubAvailabilityZones' => 'SSRadarRoamAvail'];
}

function AddRadarRoamingFields(RadarWidgetBuilder $b, array $index): void
{
    foreach (['Rosary', 'GyroPuzzle'] as $class) {
        $b->native[$class] = OverlayImport($b->asset, $class, $b->native['IslandsofInsight'], '/Script/CoreUObject', 'Class');
    }
    // Published points (X, Y, Z, puzzle ID, radar type, availability, zone, catalog slot, map
    // icon number) and the pass's work copies.
    foreach (['', 'Work'] as $set) {
        foreach (['X', 'Y', 'Z'] as $axis) { $b->arrayField('Float', 'SSRadarRoam' . $set . $axis, []); }
        foreach (['Id', 'Type', 'Avail', 'Zone', 'Slot', 'Icon'] as $name) { $b->arrayField('Int', 'SSRadarRoam' . $set . $name, []); }
    }
    $grid = RadarRoamingZoneGrid($index);
    $b->arrayField('Int', 'SSRadarRoamCellZone', $grid['zones']);
    foreach (RadarRoamingKinds($index) as $kind) {
        if ($kind['solve'] !== 'id') { continue; }
        // The puzzles of this type the catalog already pins.
        $first = $index['offsets'][$kind['type'] * $index['width'] * $index['height']];
        $end = $index['offsets'][($kind['type'] + 1) * $index['width'] * $index['height']];
        $known = array_values(array_unique(array_filter(array_slice($index['puzzleIds'], $first, $end - $first), static fn(int $pid): bool => $pid > 0)));
        sort($known, SORT_NUMERIC);
        $b->arrayField('Int', 'SSRadarRoamKnown' . $kind['class'], $known);
    }
    $b->arrayField('Object', 'SSRadarRoamActors', []);
    $b->class->LoadedProperties[array_key_last($b->class->LoadedProperties)]->Inner->PropertyClass = $b->native['Actor'];
    foreach (['SSRadarRoamStage' => 0, 'SSRadarRoamCursor' => 0, 'SSRadarRoamRest' => 0] as $name => $value) { $b->scalar('Int', $name, $value); }
    $b->scalar('Bool', 'SSRadarRoamReady', 0);
}

/** @param array $invalidate code that drops the radar's pins and tells the map to recheck */
function AddRadarRoamingFunctions(RadarWidgetBuilder $b, array $index, array $invalidate): array
{
    $catalog = GetOverlayTypes();
    $kinds = RadarRoamingKinds($index);
    $grid = RadarRoamingZoneGrid($index);
    $points = count($index['positions']);
    $f = static fn(float $n): object => FilterExpr('FloatConst', ['Value' => $n]);
    $i = static fn(int $n): object => FilterExpr('IntConst', ['Value' => $n]);
    $bool = static fn(bool $v): object => FilterExpr($v ? 'True' : 'False');
    $state = static fn(string $n): object => FilterVariable(1, $n, true);
    $math = static fn(string $fn, object ...$args): object => $b->call('KismetMathLibrary', $fn, $args);
    $array = static fn(string $fn, object ...$args): object => $b->call('KismetArrayLibrary', $fn, $args);
    $set = static fn(string $n, object $v): object => FilterExpr('Let', ['Value' => FilterPointer(1, $n), 'Variable' => $state($n), 'Expression' => $v]);
    $setBool = static fn(string $n, object $v): object => FilterExpr('LetBool', ['VariableExpression' => $state($n), 'AssignmentExpression' => $v]);
    $jump = static fn(string $label): object => FilterExpr('Jump', ['CodeOffset' => 0, '__target' => $label]);
    $unless = static fn(object $condition, string $label): object => FilterExpr('JumpIfNot', ['CodeOffset' => 0, '__target' => $label, 'BooleanExpression' => $condition]);
    $valid = static fn(object $v): object => $b->call('KismetSystemLibrary', 'IsValid', [$v]);
    $localCall = static fn(string $fn, array $args = []): object => FilterCall($b->functions[$fn], $args, 'LocalFinalFunction');
    $field = static fn(object $object, string $owner, string $name): object => RadarContext($object, FilterVariable($b->native[$owner], $name, true), FilterPointer($b->native[$owner], $name));
    $member = static fn(object $of, string $name): object => FilterExpr('StructMemberContext', ['StructMemberExpression' => FilterPointer($b->native['Vector'], $name), 'StructExpression' => $of]);

    $fn = $b->functions['SSRadarRefreshRoam'];
    $l = static fn(string $n): object => FilterVariable($fn, $n);
    $let = static fn(string $n, object $v): object => FilterExpr('Let', ['Value' => FilterPointer($fn, $n), 'Variable' => $l($n), 'Expression' => $v]);
    $sets = ['X', 'Y', 'Z', 'Id', 'Type', 'Avail', 'Zone', 'Slot', 'Icon'];
    $clearWork = array_map(static fn(string $name): object => $array('Array_Clear', $state('SSRadarRoamWork' . $name)), $sets);
    // The indexed arrays keep their own points and take the published ones behind them.
    $extend = [];
    foreach (RadarRoamingPointArrays() as $target => $source) {
        array_push($extend, $array('Array_Resize', $state($target), $i($points)), $array('Array_Append', $state($target), $state($source)));
    }
    foreach (['SSRadarSpawn', 'SSRadarRanks'] as $target) {
        array_push($extend, $array('Array_Resize', $state($target), $i($points)),
            $array('Array_Resize', $state($target), $math('Add_IntInt', $i($points), $array('Array_Length', $state('SSRadarRoamX')))));
    }
    $publish = [...array_map(static fn(string $name): object => $set('SSRadarRoam' . $name, $state('SSRadarRoamWork' . $name)), $sets), ...$extend, ...$invalidate];
    $forget = [...array_map(static fn(string $name): object => $array('Array_Clear', $state('SSRadarRoam' . $name)), $sets), ...$extend, ...$invalidate];
    $restart = [$set('SSRadarRoamStage', $i(0)), $set('SSRadarRoamCursor', $i(0)), $array('Array_Clear', $state('SSRadarRoamActors')), ...$clearWork];
    // One kept actor's position, in Location, becomes a work point of the kind.
    $keep = static fn(array $kind): array => [
        $let('X', $member($l('Location'), 'X')), $let('Y', $member($l('Location'), 'Y')), $let('Z', $member($l('Location'), 'Z')),
        // An actor still at the world origin has not been placed.
        $unless($math('BooleanOR', $math('NotEqual_FloatFloat', $l('X'), $f(0)), $math('NotEqual_FloatFloat', $l('Y'), $f(0))), 'Loop'),
        $let('Zone', $i(0)),
        $let('CellX', $math('Subtract_IntInt', $math('FFloor', $math('Divide_FloatFloat', $l('X'), $f($grid['cellCm']))), $i($grid['originX']))),
        $let('CellY', $math('Subtract_IntInt', $math('FFloor', $math('Divide_FloatFloat', $l('Y'), $f($grid['cellCm']))), $i($grid['originY']))),
        $unless($math('BooleanAND', $math('BooleanAND', $math('GreaterEqual_IntInt', $l('CellX'), $i(0)), $math('Less_IntInt', $l('CellX'), $i($grid['width']))),
            $math('BooleanAND', $math('GreaterEqual_IntInt', $l('CellY'), $i(0)), $math('Less_IntInt', $l('CellY'), $i($grid['height'])))), 'Zoned' . $kind['class']),
        $array('Array_Get', $state('SSRadarRoamCellZone'), $math('Add_IntInt', $math('Multiply_IntInt', $l('CellY'), $i($grid['width'])), $l('CellX')), $l('Zone')),
        ['label' => 'Zoned' . $kind['class']],
        // Array_Add reads its item through MostRecentPropertyAddress: pass plain locals only.
        $let('Type', $i($kind['type'])), $let('Avail', $i(RADAR_ROAM_AVAILABILITY)),
        $let('Slot', $i(OverlayCatalogSlot($kind['key']))), $let('Icon', $i(OverlayPinIconNumber($catalog[$kind['key']]['iconAsset']))),
        $array('Array_Add', $state('SSRadarRoamWorkX'), $l('X')), $array('Array_Add', $state('SSRadarRoamWorkY'), $l('Y')), $array('Array_Add', $state('SSRadarRoamWorkZ'), $l('Z')),
        $array('Array_Add', $state('SSRadarRoamWorkId'), $l('PuzzleId')), $array('Array_Add', $state('SSRadarRoamWorkType'), $l('Type')),
        $array('Array_Add', $state('SSRadarRoamWorkAvail'), $l('Avail')), $array('Array_Add', $state('SSRadarRoamWorkZone'), $l('Zone')),
        $array('Array_Add', $state('SSRadarRoamWorkSlot'), $l('Slot')), $array('Array_Add', $state('SSRadarRoamWorkIcon'), $l('Icon')),
        $jump('Loop')];
    $code = [
        // Daily puzzles off: forget everything, so turning them back on never shows an old point.
        $unless($state('SSRadarIncludeSites'), 'Off'),
        $unless($math('Greater_IntInt', $state('SSRadarRoamRest'), $i(0)), 'Busy'),
        $set('SSRadarRoamRest', $math('Subtract_IntInt', $state('SSRadarRoamRest'), $i(1))), $jump('Done'),
        ['label' => 'Busy'],
        $let('Source', FilterExpr('DynamicCast', ['ClassPtr' => $b->native['GISProgression'], 'TargetExpression' => $b->call('SubsystemBlueprintLibrary', 'GetGameInstanceSubsystem', [FilterExpr('Self'), FilterExpr('ObjectConst', ['Value' => $b->native['GISProgression']])])])),
        $let('Player', FilterExpr('DynamicCast', ['ClassPtr' => $b->native['SophiaCharacter'], 'TargetExpression' => $b->call('GameplayStatics', 'GetPlayerCharacter', [FilterExpr('Self'), $i(0)])])),
        // Without the player's progress nothing can be told solved from unsolved: wait.
        $unless($math('BooleanAND', $valid($l('Source')), $valid($l('Player'))), 'Done'),
        $let('Budget', $i(0)),
        ['label' => 'Loop'], $unless($math('Less_IntInt', $l('Budget'), $i(RADAR_ROAM_BUDGET)), 'Done'),
        $let('Budget', $math('Add_IntInt', $l('Budget'), $i(1))),
        $unless($math('Less_IntInt', $state('SSRadarRoamCursor'), $array('Array_Length', $state('SSRadarRoamActors'))), 'NextStage'),
        $array('Array_Get', $state('SSRadarRoamActors'), $state('SSRadarRoamCursor'), $l('Actor')),
        $set('SSRadarRoamCursor', $math('Add_IntInt', $state('SSRadarRoamCursor'), $i(1))),
        $let('Puzzle', FilterExpr('DynamicCast', ['ClassPtr' => $b->native['PuzzleBase'], 'TargetExpression' => $l('Actor')])),
        $unless($valid($l('Puzzle')), 'Loop'),
        $let('Location', $b->method($l('Puzzle'), 'Actor', 'K2_GetActorLocation', [], FilterPointer($fn, 'Location')))];
    foreach ($kinds as $stage => $kind) {
        $next = 'Kind' . ($stage + 1);
        $code[] = $unless($math('EqualEqual_IntInt', $state('SSRadarRoamStage'), $i($stage + 1)), $next);
        if ($kind['solve'] === 'key') {
            $code = [...$code,
                $let('Skydrop', FilterExpr('DynamicCast', ['ClassPtr' => $b->native['Rosary'], 'TargetExpression' => $l('Puzzle')])),
                // Placed Skydrops are in the catalog already; only the spawn volumes' own count here.
                $unless($field($l('Skydrop'), 'Rosary', 'automaticallySpawned'), 'Loop'),
                $let('Key', $field($l('Puzzle'), 'PuzzleBase', 'PuzzleLocalId')),
                // A solve is saved under the actor's own name, read like the catalog's save-key puzzles.
                $let('PuzzleStatus', $b->method($l('Source'), 'GISProgression', 'GetPuzzleSolveStatus', [$l('Player'), $i(0), FilterExpr('StringConst', ['Value' => '']), $l('Key')], FilterPointer($fn, 'PuzzleStatus'))),
                $unless($math('Not_PreBool', FilterExpr('StructMemberContext', ['StructMemberExpression' => FilterPointer($b->native['PuzzleSolveData'], 'bSolved'), 'StructExpression' => $l('PuzzleStatus')])), 'Loop'),
                $let('PuzzleId', $i(0)),
                ...$keep($kind)];
        } else {
            $code = [...$code,
                $let('PuzzleId', $field($l('Puzzle'), 'PuzzleBase', 'KrakenId')),
                $unless($math('Greater_IntInt', $l('PuzzleId'), $i(0)), 'Loop'),
                $unless($math('Not_PreBool', $array('Array_Contains', $state('SSRadarRoamKnown' . $kind['class']), $l('PuzzleId'))), 'Loop'),
                $unless($math('Not_PreBool', $localCall('SSRadarIsSolved', [$l('PuzzleId')])), 'Loop'),
                ...$keep($kind)];
        }
        $code[] = ['label' => $next];
    }
    $code = [...$code, $jump('Loop'),
        // The stage's actors are done: list the next class's, or publish after the last.
        ['label' => 'NextStage'],
        $set('SSRadarRoamStage', $math('Add_IntInt', $state('SSRadarRoamStage'), $i(1))), $set('SSRadarRoamCursor', $i(0))];
    foreach ($kinds as $stage => $kind) {
        $code = [...$code, $unless($math('EqualEqual_IntInt', $state('SSRadarRoamStage'), $i($stage + 1)), 'List' . ($stage + 1)),
            $b->call('GameplayStatics', 'GetAllActorsOfClass', [FilterExpr('Self'), FilterExpr('ObjectConst', ['Value' => $b->native[$kind['class']]]), $state('SSRadarRoamActors')]),
            $jump('Done'), ['label' => 'List' . ($stage + 1)]];
    }
    $same = $state('SSRadarRoamReady');
    foreach (['X', 'Y', 'Z', 'Id', 'Type'] as $name) { $same = $math('BooleanAND', $same, $array('Array_Identical', $state('SSRadarRoamWork' . $name), $state('SSRadarRoam' . $name))); }
    $code = [...$code,
        // A whole pass is in: publish only a real change, then rest before the next pass.
        $unless($math('Not_PreBool', $same), 'Rest'),
        $setBool('SSRadarRoamReady', $bool(true)), ...$publish,
        ['label' => 'Rest'], ...$restart, $set('SSRadarRoamRest', $i(RADAR_ROAM_REST_TICKS)), $jump('Done'),
        ['label' => 'Off'], $unless($state('SSRadarRoamReady'), 'Done'),
        $setBool('SSRadarRoamReady', $bool(false)), ...$restart, $set('SSRadarRoamRest', $i(0)), ...$forget,
        ['label' => 'Done']];
    $b->define('SSRadarRefreshRoam', [], ['Source' => 'Object', 'Player' => 'Object', 'Actor' => 'Object', 'Puzzle' => 'Object', 'Skydrop' => 'Object',
        'Location' => 'Struct', 'PuzzleStatus' => 'Struct', 'Key' => 'Str', 'Budget' => 'Int', 'PuzzleId' => 'Int', 'Zone' => 'Int', 'CellX' => 'Int', 'CellY' => 'Int',
        'Type' => 'Int', 'Avail' => 'Int', 'Slot' => 'Int', 'Icon' => 'Int', 'X' => 'Float', 'Y' => 'Float', 'Z' => 'Float'], $kinds === [] ? [] : $code);
    foreach ($b->asset->Exports[$fn - 1]->LoadedProperties as $property) {
        $type = ['Source' => 'GISProgression', 'Player' => 'SophiaCharacter', 'Actor' => 'Actor', 'Puzzle' => 'PuzzleBase', 'Skydrop' => 'Rosary'][$property->Name] ?? null;
        if ($type !== null) { $property->PropertyClass = $b->native[$type]; }
    }
    return ['refreshFunction' => 'SSRadarRefreshRoam', 'firstPoint' => $points,
        'kinds' => array_map(static fn(array $kind): array => ['class' => $kind['class'], 'type' => $kind['key'], 'solvedBy' => $kind['solve'] === 'key' ? 'PuzzleLocalId save key' : 'KrakenId'], $kinds),
        'authority' => 'GameplayStatics.GetAllActorsOfClass(Rosary | GyroPuzzle): automaticallySpawned, PuzzleLocalId, KrakenId, K2_GetActorLocation',
        'actorsPerRefresh' => RADAR_ROAM_BUDGET, 'restTicks' => RADAR_ROAM_REST_TICKS, 'availabilityZone' => RADAR_ROAM_AVAILABILITY,
        'zoneGrid' => ['cellCm' => $grid['cellCm'], 'width' => $grid['width'], 'height' => $grid['height']],
        'rule' => 'an unsolved spawn-volume Skydrop or uncatalogued Armillary Ring is a daily point at its actor position',
        'publishOnlyOnChange' => true, 'runsOnlyWhileDailyOn' => true,
        'runtimeEvidence' => 'offline game 2026-12-01: 110 spawn-volume Skydrops and 131 uncatalogued Armillary Rings live, none in spawnedPuzzles'];
}
