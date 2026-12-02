<?php

declare(strict_types=1);

/*
 * Live random-spot pins. Random-spot (container) Hub puzzles have no fixed location:
 * the game picks a site for each one when it spawns. SophiaGameState.sandboxZones holds
 * one SandboxZone per zone, and each zone's spawnedPuzzles lists the live puzzle actors.
 * A budgeted pass walks those actors, keeps the ones whose KrakenId is a random-spot Hub
 * puzzle, and gives each the nearest site that allows its type within RADAR_SITE_MATCH_CM.
 * Sites then show (radar and map) only while such a puzzle stands on them.
 *
 * Proven on 2026-11-24 with an isolated copy of the game in the offline world: 486 of
 * 486 spawned random-spot puzzles matched 486 distinct sites.
 */

const RADAR_LIVE_SITE_BUDGET = 128;
/** Compass ticks (0.1 s) a pass that found no change rests before the next one. */
const RADAR_LIVE_SITE_REST_TICKS = 30;
/**
 * How far a Sightseer's photo must be from where its pin stands for the pin to follow it.
 * Seen in game on 2026-12-01: a daily Sightseer's photo stood 9 to 181 m from the spot it is
 * solved from, on a different spot each launch (128 of 128 out had one).
 */
const RADAR_SIGHT_MOVE_CM = 300;

/**
 * Direct lookup tables, so a pass does no linear searches: by puzzle ID, the random-spot
 * type plus one (0 for none); by site cell key, the cell's first lookup slot plus one.
 */
function RadarLiveSiteTables(array $index): array
{
    $byId = [];
    if ($index['liveIds'] !== []) {
        $byId = array_fill(0, max($index['liveIds']) + 1, 0);
        foreach ($index['liveIds'] as $k => $pid) { $byId[$pid] = $index['liveTypes'][$k] + 1; }
    }
    $cellStart = array_fill(0, $index['siteWidth'] * $index['siteHeight'], 0);
    foreach ($index['siteLookupKeys'] as $slot => $key) { if ($cellStart[$key] === 0) { $cellStart[$key] = $slot + 1; } }
    return [$byId, $cellStart];
}

function AddRadarLiveSiteFields(RadarWidgetBuilder $b, array $index): void
{
    foreach (['SophiaGameState', 'SandboxZone', 'ViewfinderCamera'] as $class) {
        $b->native[$class] = OverlayImport($b->asset, $class, $b->native['IslandsofInsight'], '/Script/CoreUObject', 'Class');
    }
    $sites = count($index['siteX']);
    $zeros = array_fill(0, $sites, 0);
    [$liveTypeById, $siteCellStart] = RadarLiveSiteTables($index);
    foreach (['SSRadarSiteNumbers' => $index['siteNumbers'], 'SSRadarSiteTypeBits' => $index['siteTypeBits'],
        'SSRadarSiteLookupKeys' => $index['siteLookupKeys'], 'SSRadarSiteLookupNumbers' => $index['siteLookupNumbers'],
        'SSRadarLiveTypeById' => $liveTypeById, 'SSRadarSiteCellStart' => $siteCellStart, 'SSRadarSiteZeros' => $zeros,
        'SSRadarSiteOccupant' => $zeros, 'SSRadarSiteOccupantType' => $zeros, 'SSRadarSiteWork' => $zeros, 'SSRadarSiteWorkType' => $zeros] as $name => $values) {
        $b->arrayField('Int', $name, $values);
    }
    foreach (['X', 'Y', 'Z'] as $axis) { $b->arrayField('Float', 'SSRadarSite' . $axis, $index['site' . $axis]); }
    // Each radar type's map icon number, so a site pin can wear the icon of the puzzle on it.
    $catalog = GetOverlayTypes();
    $b->arrayField('Int', 'SSRadarTypeIconNumbers', array_map(static fn(string $key): int => OverlayPinIconNumber($catalog[$key]['iconAsset']), $index['typeKeys']));
    $b->arrayField('Object', 'SSRadarSiteActors', []);
    $b->class->LoadedProperties[array_key_last($b->class->LoadedProperties)]->Inner->PropertyClass = $b->native['PuzzleBase'];
    $b->objectField('SSRadarSiteState', $b->native['SophiaGameState']);
    foreach (['SSRadarSiteZoneCursor' => -1, 'SSRadarSiteActorCursor' => 0, 'SSRadarSiteRest' => 0] as $name => $value) { $b->scalar('Int', $name, $value); }
    $b->scalar('Bool', 'SSRadarSitesReady', 0);
}

/** @param array $invalidate code that drops the radar's pins and tells the map to recheck */
function AddRadarLiveSiteFunctions(RadarWidgetBuilder $b, array $index, array $invalidate): array
{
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
    $patch = static function (int $fn, array $types) use ($b): void {
        foreach ($b->asset->Exports[$fn - 1]->LoadedProperties as $p) {
            $type = $types[$p->Name] ?? null;
            if ($type === null) { continue; }
            if (is_array($type)) { $p->Inner = $b->field('Object', $p->Name); $p->Inner->PropertyClass = $b->native[$type[0]]; }
            else { $p->PropertyClass = $b->native[$type]; }
        }
    };
    $radius = (float)$index['siteMatchCm'];
    $cell = (float)$index['siteCellCm'];

    $fn = $b->functions['SSRadarRefreshSites'];
    $l = static fn(string $n): object => FilterVariable($fn, $n);
    $let = static fn(string $n, object $v): object => FilterExpr('Let', ['Value' => FilterPointer($fn, $n), 'Variable' => $l($n), 'Expression' => $v]);
    $resetPass = [$set('SSRadarSiteWork', $state('SSRadarSiteZeros')), $set('SSRadarSiteWorkType', $state('SSRadarSiteZeros')),
        $set('SSRadarSiteZoneCursor', $i(-1)), $set('SSRadarSiteActorCursor', $i(0)), $array('Array_Clear', $state('SSRadarSiteActors'))];
    $code = [
        // Off: forget everything, so turning sites back on never shows an old assignment.
        $unless($state('SSRadarIncludeSites'), 'Lost'),
        $let('State', FilterExpr('DynamicCast', ['ClassPtr' => $b->native['SophiaGameState'], 'TargetExpression' => $b->call('GameplayStatics', 'GetGameState', [FilterExpr('Self')])])),
        $unless($valid($l('State')), 'Lost'),
        $unless($math('EqualEqual_ObjectObject', $l('State'), $state('SSRadarSiteState')), 'NewWorld'), $jump('Work'),
        ['label' => 'NewWorld'], $unless($state('SSRadarSitesReady'), 'Adopt'),
        $setBool('SSRadarSitesReady', $bool(false)), $set('SSRadarSiteOccupant', $state('SSRadarSiteZeros')), $set('SSRadarSiteOccupantType', $state('SSRadarSiteZeros')),
        $set('SSRadarSightLocated', $state('SSRadarSightLocatedStart')), ...$invalidate,
        ['label' => 'Adopt'], $set('SSRadarSiteState', $l('State')), ...$resetPass, $set('SSRadarSiteRest', $i(0)),
        // A pass that changed nothing rests a few seconds: spawned puzzles rarely move.
        ['label' => 'Work'], $unless($math('Greater_IntInt', $state('SSRadarSiteRest'), $i(0)), 'Busy'),
        $set('SSRadarSiteRest', $math('Subtract_IntInt', $state('SSRadarSiteRest'), $i(1))), $jump('Done'),
        ['label' => 'Busy'], $let('Budget', $i(0)),
        ['label' => 'Loop'], $unless($math('Less_IntInt', $l('Budget'), $i(RADAR_LIVE_SITE_BUDGET)), 'Done'),
        $let('Budget', $math('Add_IntInt', $l('Budget'), $i(1))),
        $unless($math('Less_IntInt', $state('SSRadarSiteActorCursor'), $array('Array_Length', $state('SSRadarSiteActors'))), 'NextZone'),
        $array('Array_Get', $state('SSRadarSiteActors'), $state('SSRadarSiteActorCursor'), $l('Actor')),
        $set('SSRadarSiteActorCursor', $math('Add_IntInt', $state('SSRadarSiteActorCursor'), $i(1))),
        $unless($valid($l('Actor')), 'Loop'),
        $let('PuzzleId', $field($l('Actor'), 'PuzzleBase', 'KrakenId')),
        $unless($math('GreaterEqual_IntInt', $l('PuzzleId'), $i(0)), 'Loop'),
        // A Sightseer: its point moves to where its photo floats now. The photo drifts about its
        // spot, so only a move of more than RADAR_SIGHT_MOVE_CM counts.
        $unless($math('Less_IntInt', $l('PuzzleId'), $array('Array_Length', $state('SSRadarSightPointById'))), 'NotSight'),
        $array('Array_Get', $state('SSRadarSightPointById'), $l('PuzzleId'), $l('Point')),
        $unless($math('Greater_IntInt', $l('Point'), $i(0)), 'NotSight'),
        $let('Point', $math('Subtract_IntInt', $l('Point'), $i(1))),
        $let('Camera', FilterExpr('DynamicCast', ['ClassPtr' => $b->native['ViewfinderCamera'], 'TargetExpression' => $l('Actor')])),
        $unless($valid($l('Camera')), 'Loop'),
        $let('Photo', $field($l('Camera'), 'ViewfinderCamera', 'ViewfinderImage')),
        $unless($valid($l('Photo')), 'Loop'),
        $let('SiteLocation', $b->method($l('Photo'), 'Actor', 'K2_GetActorLocation', [], FilterPointer($fn, 'SiteLocation'))),
        $let('X', $member($l('SiteLocation'), 'X')), $let('Y', $member($l('SiteLocation'), 'Y')), $let('Z', $member($l('SiteLocation'), 'Z')),
        $array('Array_Get', $state('SSRadarSightLocated'), $l('Point'), $l('Known')),
        $unless($math('Greater_IntInt', $l('Known'), $i(0)), 'SightMove'),
        $array('Array_Get', $state('SSRadarX'), $l('Point'), $l('SiteX')), $array('Array_Get', $state('SSRadarY'), $l('Point'), $l('SiteY')), $array('Array_Get', $state('SSRadarZ'), $l('Point'), $l('SiteZ')),
        $let('DX', $math('Subtract_FloatFloat', $l('SiteX'), $l('X'))), $let('DY', $math('Subtract_FloatFloat', $l('SiteY'), $l('Y'))), $let('DZ', $math('Subtract_FloatFloat', $l('SiteZ'), $l('Z'))),
        $unless($math('Greater_FloatFloat', $math('Add_FloatFloat', $math('Add_FloatFloat', $math('Multiply_FloatFloat', $l('DX'), $l('DX')), $math('Multiply_FloatFloat', $l('DY'), $l('DY'))), $math('Multiply_FloatFloat', $l('DZ'), $l('DZ'))),
            $f(RADAR_SIGHT_MOVE_CM * RADAR_SIGHT_MOVE_CM)), 'Loop'),
        ['label' => 'SightMove'],
        // Array_Set reads its item through MostRecentPropertyAddress: pass plain locals only.
        $let('Known', $i(1)),
        $array('Array_Set', $state('SSRadarX'), $l('Point'), $l('X'), $bool(false)),
        $array('Array_Set', $state('SSRadarY'), $l('Point'), $l('Y'), $bool(false)),
        $array('Array_Set', $state('SSRadarZ'), $l('Point'), $l('Z'), $bool(false)),
        $array('Array_Set', $state('SSRadarSightLocated'), $l('Point'), $l('Known'), $bool(false)),
        $setBool('SSRadarSightMoved', $bool(true)),
        $jump('Loop'),
        ['label' => 'NotSight'],
        $unless($math('Less_IntInt', $l('PuzzleId'), $array('Array_Length', $state('SSRadarLiveTypeById'))), 'Loop'),
        $array('Array_Get', $state('SSRadarLiveTypeById'), $l('PuzzleId'), $l('Type')),
        $unless($math('Greater_IntInt', $l('Type'), $i(0)), 'Loop'),
        $let('Type', $math('Subtract_IntInt', $l('Type'), $i(1))),
        $array('Array_Get', $state('SSRadarTypeBits'), $l('Type'), $l('Bit')),
        $let('SiteLocation', $b->method($l('Actor'), 'Actor', 'K2_GetActorLocation', [], FilterPointer($fn, 'SiteLocation'))),
        $let('X', $member($l('SiteLocation'), 'X')), $let('Y', $member($l('SiteLocation'), 'Y')), $let('Z', $member($l('SiteLocation'), 'Z')),
        $let('Best', $i(0)), $let('BestDistance', $f($radius * $radius)),
        $let('Key0', $i(-1)), $let('Key1', $i(-1)), $let('Key2', $i(-1))];
    // The match circle spans at most 2x2 lookup cells; check each corner's cell.
    foreach ([[-1, -1], [-1, 1], [1, -1], [1, 1]] as $corner => [$sx, $sy]) {
        $c = 'Corner' . $corner;
        $code = [...$code,
            $let('CellX', $math('Subtract_IntInt', $math('FFloor', $math('Divide_FloatFloat', $math('Add_FloatFloat', $l('X'), $f($sx * $radius)), $f($cell))), $i($index['siteOriginCellX']))),
            $let('CellY', $math('Subtract_IntInt', $math('FFloor', $math('Divide_FloatFloat', $math('Add_FloatFloat', $l('Y'), $f($sy * $radius)), $f($cell))), $i($index['siteOriginCellY']))),
            $unless($math('BooleanAND', $math('BooleanAND', $math('GreaterEqual_IntInt', $l('CellX'), $i(0)), $math('Less_IntInt', $l('CellX'), $i($index['siteWidth']))),
                $math('BooleanAND', $math('GreaterEqual_IntInt', $l('CellY'), $i(0)), $math('Less_IntInt', $l('CellY'), $i($index['siteHeight'])))), $c . 'Done'),
            $let('Key', $math('Add_IntInt', $math('Multiply_IntInt', $l('CellX'), $i($index['siteHeight'])), $l('CellY'))),
            // Corners in the same cell are checked once.
            ...array_map(static fn(int $earlier): object => $unless($math('NotEqual_IntInt', $l('Key'), $l('Key' . $earlier)), $c . 'Done'), $corner > 0 ? range(0, $corner - 1) : []),
            ...($corner < 3 ? [$let('Key' . $corner, $l('Key'))] : []),
            $array('Array_Get', $state('SSRadarSiteCellStart'), $l('Key'), $l('Slot')),
            $let('Slot', $math('Subtract_IntInt', $l('Slot'), $i(1))),
            ['label' => $c . 'Loop'],
            $unless($math('BooleanAND', $math('GreaterEqual_IntInt', $l('Slot'), $i(0)), $math('Less_IntInt', $l('Slot'), $array('Array_Length', $state('SSRadarSiteLookupKeys')))), $c . 'Done'),
            $array('Array_Get', $state('SSRadarSiteLookupKeys'), $l('Slot'), $l('LookupKey')),
            $unless($math('EqualEqual_IntInt', $l('LookupKey'), $l('Key')), $c . 'Done'),
            $array('Array_Get', $state('SSRadarSiteLookupNumbers'), $l('Slot'), $l('Site')),
            $let('Slot', $math('Add_IntInt', $l('Slot'), $i(1))),
            $array('Array_Get', $state('SSRadarSiteTypeBits'), $l('Site'), $l('Mask')),
            $unless($math('NotEqual_IntInt', $math('And_IntInt', $l('Mask'), $l('Bit')), $i(0)), $c . 'Loop'),
            $array('Array_Get', $state('SSRadarSiteX'), $l('Site'), $l('SiteX')), $array('Array_Get', $state('SSRadarSiteY'), $l('Site'), $l('SiteY')), $array('Array_Get', $state('SSRadarSiteZ'), $l('Site'), $l('SiteZ')),
            $let('DX', $math('Subtract_FloatFloat', $l('SiteX'), $l('X'))), $let('DY', $math('Subtract_FloatFloat', $l('SiteY'), $l('Y'))), $let('DZ', $math('Subtract_FloatFloat', $l('SiteZ'), $l('Z'))),
            $let('Distance', $math('Add_FloatFloat', $math('Add_FloatFloat', $math('Multiply_FloatFloat', $l('DX'), $l('DX')), $math('Multiply_FloatFloat', $l('DY'), $l('DY'))), $math('Multiply_FloatFloat', $l('DZ'), $l('DZ')))),
            $unless($math('Less_FloatFloat', $l('Distance'), $l('BestDistance')), $c . 'Loop'),
            $let('BestDistance', $l('Distance')), $let('Best', $l('Site')), $jump($c . 'Loop'),
            ['label' => $c . 'Done']];
    }
    $code = [...$code,
        $unless($math('Greater_IntInt', $l('Best'), $i(0)), 'Loop'),
        // Array_Set reads its item through MostRecentPropertyAddress: pass plain locals only.
        $array('Array_Set', $state('SSRadarSiteWork'), $l('Best'), $l('PuzzleId'), $bool(false)),
        $array('Array_Set', $state('SSRadarSiteWorkType'), $l('Best'), $l('Type'), $bool(false)),
        $jump('Loop'),
        ['label' => 'NextZone'],
        $set('SSRadarSiteZoneCursor', $math('Add_IntInt', $state('SSRadarSiteZoneCursor'), $i(1))),
        $array('Array_Clear', $state('SSRadarSiteActors')), $set('SSRadarSiteActorCursor', $i(0)),
        $let('Zones', $field($state('SSRadarSiteState'), 'SophiaGameState', 'sandboxZones')),
        $unless($math('Less_IntInt', $state('SSRadarSiteZoneCursor'), $array('Array_Length', $l('Zones'))), 'Publish'),
        $array('Array_Get', $l('Zones'), $state('SSRadarSiteZoneCursor'), $l('Zone')),
        $unless($valid($l('Zone')), 'Loop'),
        $set('SSRadarSiteActors', $field($l('Zone'), 'SandboxZone', 'spawnedPuzzles')),
        $jump('Loop'),
        // A whole pass is in: publish only a real change, then start the next pass.
        ['label' => 'Publish'],
        $unless($math('BooleanAND', $math('BooleanAND', $state('SSRadarSitesReady'), $math('Not_PreBool', $state('SSRadarSightMoved'))), $math('BooleanAND', $array('Array_Identical', $state('SSRadarSiteWork'), $state('SSRadarSiteOccupant')),
            $array('Array_Identical', $state('SSRadarSiteWorkType'), $state('SSRadarSiteOccupantType')))), 'Changed'),
        $set('SSRadarSiteRest', $i(RADAR_LIVE_SITE_REST_TICKS)), $jump('NextPass'),
        ['label' => 'Changed'], $set('SSRadarSiteOccupant', $state('SSRadarSiteWork')), $set('SSRadarSiteOccupantType', $state('SSRadarSiteWorkType')),
        $setBool('SSRadarSitesReady', $bool(true)), $setBool('SSRadarSightMoved', $bool(false)), ...$invalidate,
        ['label' => 'NextPass'], ...$resetPass, $jump('Done'),
        // No game state (or sites off): nothing is known, so no site may show.
        ['label' => 'Lost'], $unless($state('SSRadarSitesReady'), 'Forget'),
        $setBool('SSRadarSitesReady', $bool(false)), $set('SSRadarSiteOccupant', $state('SSRadarSiteZeros')), $set('SSRadarSiteOccupantType', $state('SSRadarSiteZeros')),
        $set('SSRadarSightLocated', $state('SSRadarSightLocatedStart')), ...$invalidate,
        // Already forgotten: the work tables are clean, so skip the per-tick reset.
        ['label' => 'Forget'], $unless($valid($state('SSRadarSiteState')), 'Done'),
        $set('SSRadarSiteState', FilterExpr('ObjectConst', ['Value' => 0])), ...$resetPass,
        ['label' => 'Done']];
    $b->define('SSRadarRefreshSites', [], ['State' => 'Object', 'Zones' => 'Array', 'Zone' => 'Object', 'Actor' => 'Object', 'Camera' => 'Object', 'Photo' => 'Object', 'SiteLocation' => 'Struct',
        'Budget' => 'Int', 'Point' => 'Int', 'Known' => 'Int', 'PuzzleId' => 'Int', 'Type' => 'Int', 'Bit' => 'Int', 'Best' => 'Int', 'CellX' => 'Int', 'CellY' => 'Int',
        'Key' => 'Int', 'Key0' => 'Int', 'Key1' => 'Int', 'Key2' => 'Int', 'Slot' => 'Int', 'LookupKey' => 'Int', 'Site' => 'Int', 'Mask' => 'Int',
        'X' => 'Float', 'Y' => 'Float', 'Z' => 'Float', 'SiteX' => 'Float', 'SiteY' => 'Float', 'SiteZ' => 'Float',
        'DX' => 'Float', 'DY' => 'Float', 'DZ' => 'Float', 'Distance' => 'Float', 'BestDistance' => 'Float'], $code);
    $patch($fn, ['State' => 'SophiaGameState', 'Zones' => ['SandboxZone'], 'Zone' => 'SandboxZone', 'Actor' => 'PuzzleBase', 'Camera' => 'ViewfinderCamera', 'Photo' => 'Actor']);

    // Radar: the puzzle standing on a site point, if it is the point's own type; zero otherwise.
    $fn = $b->functions['SSRadarSitePuzzle'];
    $l = static fn(string $n): object => FilterVariable($fn, $n);
    $b->define('SSRadarSitePuzzle', ['Point' => 'Int'], ['Site' => 'Int', 'PuzzleId' => 'Int', 'Type' => 'Int', 'PointType' => 'Int'], [
        $unless($state('SSRadarSitesReady'), 'None'),
        $array('Array_Get', $state('SSRadarSiteNumbers'), $l('Point'), $l('Site')),
        $unless($math('Greater_IntInt', $l('Site'), $i(0)), 'None'),
        $array('Array_Get', $state('SSRadarSiteOccupant'), $l('Site'), $l('PuzzleId')),
        $unless($math('Greater_IntInt', $l('PuzzleId'), $i(0)), 'None'),
        $array('Array_Get', $state('SSRadarSiteOccupantType'), $l('Site'), $l('Type')),
        $array('Array_Get', $state('SSRadarPointTypes'), $l('Point'), $l('PointType')),
        $unless($math('EqualEqual_IntInt', $l('Type'), $l('PointType')), 'None'),
        FilterExpr('Return', ['ReturnExpression' => $l('PuzzleId')]),
        ['label' => 'None'], FilterExpr('Return', ['ReturnExpression' => $i(0)])], null, 'Int');

    // Map: a site marker shows while an unsolved puzzle of a selected type stands on it.
    $fn = $b->functions['SSRadarIsSiteLive'];
    $l = static fn(string $n): object => FilterVariable($fn, $n);
    $b->define('SSRadarIsSiteLive', ['Site' => 'Int'], ['PuzzleId' => 'Int', 'Type' => 'Int', 'Bit' => 'Int'], [
        $unless($state('SSRadarSitesReady'), 'Hidden'),
        $unless($math('BooleanAND', $math('Greater_IntInt', $l('Site'), $i(0)), $math('Less_IntInt', $l('Site'), $array('Array_Length', $state('SSRadarSiteOccupant')))), 'Hidden'),
        $array('Array_Get', $state('SSRadarSiteOccupant'), $l('Site'), $l('PuzzleId')),
        $unless($math('Greater_IntInt', $l('PuzzleId'), $i(0)), 'Hidden'),
        $array('Array_Get', $state('SSRadarSiteOccupantType'), $l('Site'), $l('Type')),
        $array('Array_Get', $state('SSRadarTypeBits'), $l('Type'), $l('Bit')),
        $unless($math('NotEqual_IntInt', $math('And_IntInt', $state('SSRadarSelectedMask'), $l('Bit')), $i(0)), 'Hidden'),
        FilterExpr('Return', ['ReturnExpression' => $math('Not_PreBool', $localCall('SSRadarIsSolved', [$l('PuzzleId')]))]),
        ['label' => 'Hidden'], FilterExpr('Return', ['ReturnExpression' => $bool(false)])], null, 'Bool');

    // Map: the icon number of the puzzle standing on a site; -1 while none is known.
    $fn = $b->functions['SSRadarSiteIcon'];
    $l = static fn(string $n): object => FilterVariable($fn, $n);
    $b->define('SSRadarSiteIcon', ['Site' => 'Int'], ['PuzzleId' => 'Int', 'Type' => 'Int', 'Icon' => 'Int'], [
        $unless($state('SSRadarSitesReady'), 'None'),
        $unless($math('BooleanAND', $math('Greater_IntInt', $l('Site'), $i(0)), $math('Less_IntInt', $l('Site'), $array('Array_Length', $state('SSRadarSiteOccupant')))), 'None'),
        $array('Array_Get', $state('SSRadarSiteOccupant'), $l('Site'), $l('PuzzleId')),
        $unless($math('Greater_IntInt', $l('PuzzleId'), $i(0)), 'None'),
        $array('Array_Get', $state('SSRadarSiteOccupantType'), $l('Site'), $l('Type')),
        $unless($math('BooleanAND', $math('GreaterEqual_IntInt', $l('Type'), $i(0)), $math('Less_IntInt', $l('Type'), $array('Array_Length', $state('SSRadarTypeIconNumbers')))), 'None'),
        $array('Array_Get', $state('SSRadarTypeIconNumbers'), $l('Type'), $l('Icon')),
        FilterExpr('Return', ['ReturnExpression' => $l('Icon')]),
        ['label' => 'None'], FilterExpr('Return', ['ReturnExpression' => $i(-1)])], null, 'Int');

    return ['refreshFunction' => 'SSRadarRefreshSites', 'iconQuery' => 'SSRadarSiteIcon(Site)', 'radarQuery' => 'SSRadarSitePuzzle(Point)', 'mapQuery' => 'SSRadarIsSiteLive(Site)',
        'authority' => 'GameplayStatics.GetGameState as SophiaGameState -> sandboxZones[] (SandboxZone) -> spawnedPuzzles[] (PuzzleBase): KrakenId, K2_GetActorLocation',
        'actorsPerRefresh' => RADAR_LIVE_SITE_BUDGET, 'matchRadiusCm' => $index['siteMatchCm'], 'lookupCellCm' => $index['siteCellCm'],
        'sites' => count($index['siteX']) - 1, 'randomSpotHubIds' => count($index['liveIds']), 'siteTag' => 'SaveStats.Site.',
        'rule' => 'a site shows only while a spawned random-spot puzzle of the pin type stands on it; nearest allowed site wins',
        'unreadyHidesSites' => true, 'publishOnlyOnChange' => true, 'runsOnlyWhileSitesOn' => true,
        'runtimeEvidence' => 'isolated offline game 2026-11-24: 486/486 spawned random-spot puzzles matched distinct sites within 3.7 m'];
}
