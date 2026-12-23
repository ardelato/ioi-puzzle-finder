<?php

declare(strict_types=1);

require_once __DIR__ . '/radar_widget.php';
require_once dirname(__DIR__) . '/lib/uasset.php';

/**
 * Build-time bake of handmade Crystal Labyrinth layouts.
 *
 * Handmade labyrinths (BP_HandmadeMirrorMaze) carry no cell graph; their walls are level geometry:
 * 500 x 500 x 10 'cube' panels (glass: M_MirrorMaze_Glass_01, solid: MI_MirrorMaze_Wall_*) and
 * 500 x 500 floor tiles, laid on a 500-unit grid in the maze actor's frame. Each maze actor's
 * BoundingVolumes (box components) enclose exactly its own pieces, so they clip one maze from its
 * neighbours. The game streams the levels in a headless run; a driver actor dumps the maze actors,
 * every cube instance and every jump pad into the pass-map URL, which the engine log records.
 * Jump pads are the way up: a pad gets '^' on its floor, as Hub labyrinths mark their links up.
 *
 * A maze of open walkways also stands on scenery that isn't made of panels (the Glass Temple's final
 * labyrinth runs over the temple's stone floors), so the driver traces straight down through every
 * bounding volume on a lattice and dumps each surface it meets; the bake reads the ground from that.
 */
const LABYRINTH_BAKE_VERSION = 10;
const LABYRINTH_BAKE_CELL = 500.0;
/** More untiled cells than this on a walled level above the lowest marks a maze as open walkways. */
const LABYRINTH_BAKE_OPEN_CELLS = 36;
/** Ground traces: one column every STEP units across each bounding volume, from RISE above it to DROP below. */
const LABYRINTH_BAKE_TRACE_STEP = 250.0;
const LABYRINTH_BAKE_TRACE_RISE = 100.0;
const LABYRINTH_BAKE_TRACE_DROP = 150.0;
/** A traced hit this close to a level's height is ground of that level. */
const LABYRINTH_BAKE_GROUND_REACH = 120.0;
const LABYRINTH_BAKE_DONE_MAP = '/Game/SaveStatsBake/SSLabyrinthBakeDone';
const LABYRINTH_BAKE_DRIVER = '/Game/SaveStatsBake/BP_SSLabyrinthBake';
/** One headless run per set: the dump travels in a URL, so a run carries one dungeon's pieces. */
const LABYRINTH_BAKE_LEVELS = [
    // Vault of the Vitric.
    'pyramid' => [
        '/Game/ASophia/Maps/MainMapSubmaps/RainForest/Dungeons/Rainforest_PyramidMirrorMaze',
        '/Game/ASophia/Maps/MainMapSubmaps/RainForest/Dungeons/Rainforest_PyramidMirrorMaze_Puzzles',
    ],
    'tutorial' => [
        '/Game/ASophia/Maps/MainMapSubmaps/RainForest/Dungeons/Rainforest_MazePatternTutorial_Puzzles',
        '/Game/ASophia/Maps/MainMapSubmaps/RainForest/Dungeons/HISM/Rainforest_MazePatternTutorial_HISM',
    ],
    'deluxe' => [
        '/Game/ASophia/Maps/MainMapSubmaps/DeluxeEdition/Deluxe_Part1_Puzzles',
        '/Game/ASophia/Maps/MainMapSubmaps/DeluxeEdition/HISM/Deluxe_Part1_HISM',
    ],
    'redwood' => [
        '/Game/ASophia/Maps/MainMapSubmaps/Redwood/RedwoodZone/Redwood_CampaignObjects',
    ],
];

/** Write the driver class and the Login (driver) and done maps as UAssetAPI JSON. */
function BuildLabyrinthBakeAssets(object $baseWidget, object $baselineWorld, array $levels, string $outputDir): array
{
    $b = new RadarWidgetBuilder($baseWidget);
    $b->asset->Exports = [$b->class, $b->default];
    $actor = $b->native['Actor'];
    $bp = OverlayImport($b->asset, 'BlueprintGeneratedClass', $b->native['Engine'], '/Script/CoreUObject', 'Class');
    $bpDefault = OverlayImport($b->asset, 'Default__BlueprintGeneratedClass', $b->native['Engine'], '/Script/Engine', 'BlueprintGeneratedClass');
    $actorDefault = OverlayImport($b->asset, 'Default__Actor', $b->native['Engine'], '/Script/Engine', 'Actor');
    $b->class->ObjectName = 'BP_SSLabyrinthBake_C';
    $b->class->ClassIndex = $bp;
    $b->class->TemplateIndex = $bpDefault;
    $b->class->ClassFlags = 'CLASS_Parsed, CLASS_ReplicationDataIsSetUp, CLASS_CompiledFromBlueprint';
    $b->class->SuperStruct = $b->class->SuperIndex = $actor;
    $b->class->LoadedProperties = $b->class->Data = [];
    $b->class->SerializationBeforeSerializationDependencies = [$actor];
    $b->class->CreateBeforeSerializationDependencies = [];
    $b->class->SerializationBeforeCreateDependencies = [$bp, $bpDefault];
    $b->class->CreateBeforeCreateDependencies = [$actor];
    $b->default->ObjectName = 'Default__BP_SSLabyrinthBake_C';
    $b->default->TemplateIndex = $actorDefault;
    $b->default->Data = [];
    $b->default->SerializationBeforeCreateDependencies = [1, $actorDefault];
    $b->native['HitResult'] = OverlayImport($b->asset, 'HitResult', $b->native['Engine'], '/Script/CoreUObject', 'ScriptStruct');
    foreach (['KismetStringLibrary', 'InstancedStaticMeshComponent', 'LevelStreamingDynamic', 'LevelStreaming', 'StaticMeshComponent', 'ActorComponent', 'SceneComponent', 'BoxComponent', 'PrimitiveComponent'] as $type) {
        $b->native[$type] = OverlayImport($b->asset, $type, $b->native['Engine'], '/Script/CoreUObject', 'Class');
    }
    $b->native['MirrorMazePuzzle'] = OverlayImport($b->asset, 'MirrorMazePuzzle', $b->native['IslandsofInsight'], '/Script/CoreUObject', 'Class');
    $b->native['Transform'] = OverlayImport($b->asset, 'Transform', $b->native['CoreUObject'], '/Script/CoreUObject', 'ScriptStruct');
    $b->objectField('Maze', $b->native['MirrorMazePuzzle']);
    $b->scalar('Str', 'Out', '?game=/Script/Engine.GameModeBase?bake=');
    foreach (['Tries' => 0, 'Entries' => 0, 'Pads' => 0, 'Columns' => 0] as $n => $v) { $b->scalar('Int', $n, $v); }
    $b->scalar('Bool', 'Settled', false);
    foreach (['Found', 'Actors', 'Comps', 'Ignore'] as $n) { $b->arrayField('Object', $n, []); }
    foreach ($b->class->LoadedProperties as $p) {
        if (in_array($p->Name, ['Found', 'Actors', 'Ignore'], true)) { $p->Inner->PropertyClass = $actor; }
        if ($p->Name === 'Comps') { $p->Inner->PropertyClass = $b->native['ActorComponent']; }
    }
    foreach (array_keys($levels) as $k) { $b->objectField('Stream' . $k, $b->native['LevelStreamingDynamic']); }
    foreach (['ReceiveBeginPlay', 'DumpMazes', 'DumpCubes', 'Verify', 'Finish'] as $fn) { $b->reserve($fn); }

    $s = static fn(string $name): object => FilterVariable(1, $name, true);
    $set = static fn(string $name, object $value): object => FilterExpr('Let', ['Value' => FilterPointer(1, $name), 'Variable' => $s($name), 'Expression' => $value]);
    $i = static fn(int $n): object => FilterExpr('IntConst', ['Value' => $n]);
    $f = static fn(float $n): object => FilterExpr('FloatConst', ['Value' => $n]);
    $str = static fn(string $v): object => FilterExpr('StringConst', ['Value' => $v]);
    $truth = static fn(bool $v): object => FilterExpr($v ? 'True' : 'False');
    $math = static fn(string $fn, object ...$args): object => $b->call('KismetMathLibrary', $fn, $args);
    $array = static fn(string $fn, object ...$args): object => $b->call('KismetArrayLibrary', $fn, $args);
    $text = static fn(string $fn, object ...$args): object => $b->call('KismetStringLibrary', $fn, $args);
    $valid = static fn(object $v): object => $b->call('KismetSystemLibrary', 'IsValid', [$v]);
    $vec = static fn(float $x, float $y, float $z): object => $math('MakeVector', $f($x), $f($y), $f($z));
    $property = static fn(object $obj, string $owner, string $name): object => RadarContext($obj, FilterVariable($b->native[$owner], $name, true), FilterPointer($b->native[$owner], $name));
    $member = static fn(string $struct, string $name, object $of): object => FilterExpr('StructMemberContext', ['StructMemberExpression' => FilterPointer($b->native[$struct], $name), 'StructExpression' => $of]);
    $jump = static fn(string $target): object => FilterExpr('Jump', ['CodeOffset' => 0, '__target' => $target]);
    $unless = static fn(object $condition, string $target): object => FilterExpr('JumpIfNot', ['CodeOffset' => 0, '__target' => $target, 'BooleanExpression' => $condition]);
    $return = static fn(): object => FilterExpr('Return', ['ReturnExpression' => FilterExpr('Nothing')]);
    $timer = static function (string $owner, string $callback, float $delay) use ($b, $f, $truth): object {
        $fn = $b->functions[$owner];
        return FilterExpr('Let', ['Value' => FilterPointer($fn, 'Timer'), 'Variable' => FilterVariable($fn, 'Timer'), 'Expression' => $b->call('KismetSystemLibrary', 'K2_SetTimer', [FilterExpr('Self'), FilterExpr('StringConst', ['Value' => $callback]), $f($delay), $truth(false), $f(0), $f(0)])]);
    };
    $append = static function (object ...$parts) use ($set, $s, $text): object {
        $tail = array_pop($parts);
        while ($parts !== []) { $tail = $text('Concat_StrStr', array_pop($parts), $tail); }
        return $set('Out', $text('Concat_StrStr', $s('Out'), $tail));
    };
    $int = static fn(object $v): object => $text('Conv_IntToString', $v);
    $round = static fn(object $v): object => $int($math('Round', $v));
    $vector = static fn(object $v): array => [$round($member('Vector', 'X', $v)), $str(','), $round($member('Vector', 'Y', $v)), $str(','), $round($member('Vector', 'Z', $v))];

    // Maze records: ;M name,x,y,z,yaw  then one ;B x,y,z,yaw,ex,ey,ez per bounding volume, each followed
    // by its ground traces: ;G cos,sin (of the volume's yaw, x 100000) and one ;g i,j,h,h... per lattice
    // column that met a surface, h being the height above the trace's lowest point.
    $fn = $b->functions['DumpMazes'];
    $l = static fn(string $name): object => FilterVariable($fn, $name);
    $let = static fn(string $name, object $value): object => FilterExpr('Let', ['Value' => FilterPointer($fn, $name), 'Variable' => $l($name), 'Expression' => $value]);
    $volumes = $property($s('Maze'), 'MirrorMazePuzzle', 'BoundingVolumes');
    $mul = static fn(object $a, object $c): object => $math('Multiply_FloatFloat', $a, $c);
    $add = static fn(object $a, object $c): object => $math('Add_FloatFloat', $a, $c);
    $sub = static fn(object $a, object $c): object => $math('Subtract_FloatFloat', $a, $c);
    $lattice = static fn(string $index, string $axis): object => $add($sub($f(LABYRINTH_BAKE_TRACE_STEP / 2), $member('Vector', $axis, $l('Ext'))), $mul($math('Conv_IntToFloat', $l($index)), $f(LABYRINTH_BAKE_TRACE_STEP)));
    $black = $math('MakeColor', $f(0), $f(0), $f(0), $f(0));
    $ground = [
        $let('Cos', $math('DegCos', $member('Rotator', 'Yaw', $l('Rot')))), $let('Sin', $math('DegSin', $member('Rotator', 'Yaw', $l('Rot')))),
        $append($str(';G'), $round($mul($l('Cos'), $f(100000))), $str(','), $round($mul($l('Sin'), $f(100000)))),
        $let('NI', $math('FFloor', $math('Divide_FloatFloat', $member('Vector', 'X', $l('Ext')), $f(LABYRINTH_BAKE_TRACE_STEP / 2)))),
        $let('NJ', $math('FFloor', $math('Divide_FloatFloat', $member('Vector', 'Y', $l('Ext')), $f(LABYRINTH_BAKE_TRACE_STEP / 2)))),
        $let('Bot', $sub($sub($member('Vector', 'Z', $l('Loc')), $member('Vector', 'Z', $l('Ext'))), $f(LABYRINTH_BAKE_TRACE_DROP))),
        $let('GI', $i(0)), ['label' => 'GILoop'],
        $unless($math('Less_IntInt', $l('GI'), $l('NI')), 'BoxNext'),
        $let('GJ', $i(0)), ['label' => 'GJLoop'],
        $unless($math('Less_IntInt', $l('GJ'), $l('NJ')), 'GINext'),
        $let('PX', $add($member('Vector', 'X', $l('Loc')), $sub($mul($lattice('GI', 'X'), $l('Cos')), $mul($lattice('GJ', 'Y'), $l('Sin'))))),
        $let('PY', $add($member('Vector', 'Y', $l('Loc')), $add($mul($lattice('GI', 'X'), $l('Sin')), $mul($lattice('GJ', 'Y'), $l('Cos'))))),
        $let('Zs', $add($add($member('Vector', 'Z', $l('Loc')), $member('Vector', 'Z', $l('Ext'))), $f(LABYRINTH_BAKE_TRACE_RISE))),
        $let('Col', $str('')), $let('N', $i(0)), ['label' => 'HitLoop'],
        $unless($math('BooleanAND', $math('Less_IntInt', $l('N'), $i(24)), $math('Greater_FloatFloat', $l('Zs'), $add($l('Bot'), $f(10)))), 'HitDone'),
        $let('N', $math('Add_IntInt', $l('N'), $i(1))),
        $let('Was', $b->call('KismetSystemLibrary', 'LineTraceSingle', [FilterExpr('Self'), $math('MakeVector', $l('PX'), $l('PY'), $l('Zs')), $math('MakeVector', $l('PX'), $l('PY'), $l('Bot')),
            FilterExpr('ByteConst', ['Value' => 0]), $truth(false), $s('Ignore'), FilterExpr('ByteConst', ['Value' => 0]), $l('Hit'), $truth(true), $black, unserialize(serialize($black)), $f(0)])),
        $unless($l('Was'), 'HitDone'),
        $let('HZ', $sub($l('Zs'), $mul($member('HitResult', 'Time', $l('Hit')), $sub($l('Zs'), $l('Bot'))))),
        // A trace that starts inside a solid reports a hit at its start: step down without recording it.
        $unless($math('Greater_FloatFloat', $sub($l('Zs'), $l('HZ')), $f(1)), 'Stepped'),
        $let('Col', $text('Concat_StrStr', $l('Col'), $text('Concat_StrStr', $str(','), $round($sub($l('HZ'), $l('Bot')))))),
        ['label' => 'Stepped'], $let('Zs', $sub($l('HZ'), $f(60))), $jump('HitLoop'),
        ['label' => 'HitDone'],
        $unless($math('Greater_IntInt', $text('Len', $l('Col')), $i(0)), 'GJNext'),
        $append($str(';g'), $int($l('GI')), $str(','), $int($l('GJ')), $l('Col')), $set('Columns', $math('Add_IntInt', $s('Columns'), $i(1))),
        ['label' => 'GJNext'], $let('GJ', $math('Add_IntInt', $l('GJ'), $i(1))), $jump('GJLoop'),
        ['label' => 'GINext'], $let('GI', $math('Add_IntInt', $l('GI'), $i(1))), $jump('GILoop'),
    ];
    $b->define('DumpMazes', [], ['I' => 'Int', 'K' => 'Int', 'Count' => 'Int', 'Item' => 'Object', 'Box' => 'Object', 'Loc' => 'Struct', 'Rot' => 'Struct', 'Ext' => 'Struct',
        'NI' => 'Int', 'NJ' => 'Int', 'GI' => 'Int', 'GJ' => 'Int', 'N' => 'Int', 'Cos' => 'Float', 'Sin' => 'Float', 'PX' => 'Float', 'PY' => 'Float', 'Zs' => 'Float', 'Bot' => 'Float', 'HZ' => 'Float',
        'Was' => 'Bool', 'Col' => 'Str', 'Hit' => 'Struct'], [
        $b->call('GameplayStatics', 'GetAllActorsOfClass', [FilterExpr('Self'), FilterExpr('ObjectConst', ['Value' => $b->native['MirrorMazePuzzle']]), $s('Found')]),
        $append($str(';mazes='), $int($array('Array_Length', $s('Found')))),
        $let('I', $i(0)), ['label' => 'MazeLoop'],
        $unless($math('Less_IntInt', $l('I'), $array('Array_Length', $s('Found'))), 'MazeDone'),
        $array('Array_Get', $s('Found'), $l('I'), $l('Item')),
        $set('Maze', FilterExpr('DynamicCast', ['ClassPtr' => $b->native['MirrorMazePuzzle'], 'TargetExpression' => $l('Item')])),
        $unless($valid($s('Maze')), 'MazeNext'),
        $let('Loc', $b->method($s('Maze'), 'Actor', 'K2_GetActorLocation', [], FilterPointer($fn, 'Loc'))),
        $let('Rot', $b->method($s('Maze'), 'Actor', 'K2_GetActorRotation', [], FilterPointer($fn, 'Rot'))),
        $append($str(';M'), $b->call('KismetSystemLibrary', 'GetObjectName', [$s('Maze')]), $str(','), ...[...$vector($l('Loc')), $str(','), $round($member('Rotator', 'Yaw', $l('Rot')))]),
        $let('Count', $array('Array_Length', $volumes)),
        $let('K', $i(0)), ['label' => 'BoxLoop'],
        $unless($math('Less_IntInt', $l('K'), $l('Count')), 'MazeNext'),
        $array('Array_Get', unserialize(serialize($volumes)), $l('K'), $l('Item')),
        $let('Box', FilterExpr('DynamicCast', ['ClassPtr' => $b->native['BoxComponent'], 'TargetExpression' => $l('Item')])),
        $unless($valid($l('Box')), 'BoxNext'),
        $let('Loc', $b->method($l('Box'), 'SceneComponent', 'K2_GetComponentLocation', [], FilterPointer($fn, 'Loc'))),
        $let('Rot', $b->method($l('Box'), 'SceneComponent', 'K2_GetComponentRotation', [], FilterPointer($fn, 'Rot'))),
        $let('Ext', $b->method($l('Box'), 'BoxComponent', 'GetScaledBoxExtent', [], FilterPointer($fn, 'Ext'))),
        $append($str(';B'), ...[...$vector($l('Loc')), $str(','), $round($member('Rotator', 'Yaw', $l('Rot'))), $str(','), ...$vector($l('Ext'))]),
        ...$ground,
        ['label' => 'BoxNext'], $let('K', $math('Add_IntInt', $l('K'), $i(1))), $jump('BoxLoop'),
        ['label' => 'MazeNext'], $let('I', $math('Add_IntInt', $l('I'), $i(1))), $jump('MazeLoop'), ['label' => 'MazeDone'],
        $append($str(';ground='), $int($s('Columns'))),
    ]);
    foreach ($b->asset->Exports[$fn - 1]->LoadedProperties as $p) {
        if ($p->Name === 'Item') { $p->PropertyClass = $actor; }
        if ($p->Name === 'Box') { $p->PropertyClass = $b->native['BoxComponent']; }
        if ($p->Name === 'Rot') { $p->Struct = $b->native['Rotator']; }
        if ($p->Name === 'Hit') { $p->Struct = $b->native['HitResult']; $p->ElementSize = 136; }
    }

    // Cube pieces: ;C mesh^material per component, then ;I origin,xaxis,yaxis,zaxis (100-unit axes) per instance.
    $fn = $b->functions['DumpCubes'];
    $l = static fn(string $name): object => FilterVariable($fn, $name);
    $let = static fn(string $name, object $value): object => FilterExpr('Let', ['Value' => FilterPointer($fn, $name), 'Variable' => $l($name), 'Expression' => $value]);
    $axis = static fn(float $x, float $y, float $z): array => [
        $let('Ext', $math('Subtract_VectorVector', $math('TransformLocation', $l('Xf'), $vec($x, $y, $z)), $l('Origin'))), $append($str(','), ...$vector($l('Ext')))];
    $b->define('DumpCubes', [], ['NA' => 'Int', 'A' => 'Int', 'NC' => 'Int', 'C' => 'Int', 'K' => 'Int', 'Count' => 'Int', 'Ok' => 'Bool', 'Act' => 'Object', 'Item' => 'Object', 'Comp' => 'Object', 'Ism' => 'Object',
        'Mesh' => 'Object', 'Mat' => 'Object', 'Name' => 'Str', 'MatName' => 'Str', 'Xf' => 'Struct', 'Origin' => 'Struct', 'Ext' => 'Struct'], [
        $b->call('GameplayStatics', 'GetAllActorsOfClass', [FilterExpr('Self'), FilterExpr('ObjectConst', ['Value' => $actor]), $s('Actors')]),
        $let('NA', $array('Array_Length', $s('Actors'))),
        $let('A', $i(0)), ['label' => 'ActorLoop'],
        $unless($math('Less_IntInt', $l('A'), $l('NA')), 'ActorDone'),
        $array('Array_Get', $s('Actors'), $l('A'), $l('Act')),
        $set('Comps', $b->method($l('Act'), 'Actor', 'K2_GetComponentsByClass', [FilterExpr('ObjectConst', ['Value' => $b->native['StaticMeshComponent']])], FilterPointer(1, 'Comps'))),
        $let('NC', $array('Array_Length', $s('Comps'))),
        $let('C', $i(0)), ['label' => 'CompLoop'],
        $unless($math('Less_IntInt', $l('C'), $l('NC')), 'CompDone'),
        $array('Array_Get', $s('Comps'), $l('C'), $l('Item')),
        $let('Comp', FilterExpr('DynamicCast', ['ClassPtr' => $b->native['StaticMeshComponent'], 'TargetExpression' => $l('Item')])),
        $unless($valid($l('Comp')), 'CompNext'),
        $let('Mesh', $property($l('Comp'), 'StaticMeshComponent', 'StaticMesh')),
        $unless($valid($l('Mesh')), 'CompNext'),
        $let('Name', $b->call('KismetSystemLibrary', 'GetObjectName', [$l('Mesh')])),
        // Jump pads: position only.
        $unless($b->call('KismetStringLibrary', 'EqualEqual_StriStri', [$l('Name'), $str('SM_JumpPad_Base')]), 'NotPad'),
        $let('Origin', $b->method($l('Comp'), 'SceneComponent', 'K2_GetComponentLocation', [], FilterPointer($fn, 'Origin'))),
        $append($str(';P'), ...$vector($l('Origin'))), $set('Pads', $math('Add_IntInt', $s('Pads'), $i(1))), $jump('CompNext'),
        ['label' => 'NotPad'],
        // The maze pieces use the engine's plain 'cube' mesh; everything else is scenery.
        $unless($b->call('KismetStringLibrary', 'EqualEqual_StriStri', [$l('Name'), $str('cube')]), 'CompNext'),
        $let('MatName', $str('')),
        $let('Mat', $b->method($l('Comp'), 'PrimitiveComponent', 'GetMaterial', [$i(0)], FilterPointer($fn, 'Mat'))),
        $unless($valid($l('Mat')), 'Named'),
        $let('MatName', $b->call('KismetSystemLibrary', 'GetObjectName', [$l('Mat')])),
        ['label' => 'Named'],
        $append($str(';C'), $l('Name'), $str('^'), $l('MatName')),
        $let('Count', $i(1)),
        $let('Ism', FilterExpr('DynamicCast', ['ClassPtr' => $b->native['InstancedStaticMeshComponent'], 'TargetExpression' => $l('Comp')])),
        $unless($valid($l('Ism')), 'Counted'),
        $let('Count', $b->method($l('Ism'), 'InstancedStaticMeshComponent', 'GetInstanceCount', [], FilterPointer($fn, 'Count'))),
        ['label' => 'Counted'],
        $let('K', $i(0)), ['label' => 'InstLoop'],
        $unless($math('Less_IntInt', $l('K'), $l('Count')), 'CompNext'),
        $unless($valid($l('Ism')), 'Single'),
        $let('Ok', $b->method($l('Ism'), 'InstancedStaticMeshComponent', 'GetInstanceTransform', [$l('K'), $l('Xf'), $truth(true)], FilterPointer($fn, 'Ok'))),
        $jump('HaveXf'), ['label' => 'Single'],
        $let('Xf', $b->method($l('Comp'), 'SceneComponent', 'K2_GetComponentToWorld', [], FilterPointer($fn, 'Xf'))),
        ['label' => 'HaveXf'],
        $let('Origin', $math('TransformLocation', $l('Xf'), $vec(0, 0, 0))), $append($str(';I'), ...$vector($l('Origin'))),
        ...$axis(100, 0, 0), ...$axis(0, 100, 0), ...$axis(0, 0, 100),
        $set('Entries', $math('Add_IntInt', $s('Entries'), $i(1))),
        $let('K', $math('Add_IntInt', $l('K'), $i(1))), $jump('InstLoop'),
        ['label' => 'CompNext'], $let('C', $math('Add_IntInt', $l('C'), $i(1))), $jump('CompLoop'),
        ['label' => 'CompDone'], $let('A', $math('Add_IntInt', $l('A'), $i(1))), $jump('ActorLoop'),
        ['label' => 'ActorDone'], $append($str(';cubes='), $int($s('Entries')), $str(';pads='), $int($s('Pads'))),
    ]);
    $classes = ['Act' => $actor, 'Item' => $b->native['ActorComponent'], 'Comp' => $b->native['StaticMeshComponent'], 'Ism' => $b->native['InstancedStaticMeshComponent']];
    foreach ($b->asset->Exports[$fn - 1]->LoadedProperties as $p) {
        if (isset($classes[$p->Name])) { $p->PropertyClass = $classes[$p->Name]; }
        if ($p->Name === 'Xf') { $p->Struct = $b->native['Transform']; $p->ElementSize = 48; }
    }

    $bf = $b->functions['ReceiveBeginPlay'];
    $begin = [];
    foreach ($levels as $k => $path) {
        array_push($begin,
            $set('Stream' . $k, $b->call('LevelStreamingDynamic', 'LoadLevelInstance', [FilterExpr('Self'), $str($path), $vec(0, 0, 0), $math('MakeRotator', $f(0), $f(0), $f(0)), FilterVariable($bf, 'Loaded')])),
            $append($str('level' . $k . '='), $int($math('Conv_BoolToInt', FilterVariable($bf, 'Loaded'))), $str(';')));
    }
    $begin[] = $timer('ReceiveBeginPlay', 'Verify', 2.0);
    $b->define('ReceiveBeginPlay', [], ['Timer' => 'Struct', 'Loaded' => 'Bool'], $begin);
    $receive = $b->asset->Exports[$bf - 1];
    $receive->SuperStruct = $receive->SuperIndex = OverlayImport($b->asset, 'ReceiveBeginPlay', $actor, '/Script/CoreUObject', 'Function');
    $receive->FunctionFlags = 'FUNC_Event, FUNC_Public, FUNC_BlueprintEvent';
    $receive->SerializationBeforeSerializationDependencies = [$receive->SuperStruct];

    $fn = $b->functions['Verify'];
    $l = static fn(string $name): object => FilterVariable($fn, $name);
    $let = static fn(string $name, object $value): object => FilterExpr('Let', ['Value' => FilterPointer($fn, $name), 'Variable' => $l($name), 'Expression' => $value]);
    $ready = [$let('Ready', $truth(true))];
    foreach (array_keys($levels) as $k) {
        array_push($ready, $unless($valid($s('Stream' . $k)), 'NotReady'),
            $let('Visible', $b->method($s('Stream' . $k), 'LevelStreaming', 'IsLevelVisible', [], FilterPointer($fn, 'Visible'))),
            $let('Ready', $math('BooleanAND', $l('Ready'), $l('Visible'))));
    }
    $b->define('Verify', [], ['Ready' => 'Bool', 'Visible' => 'Bool', 'Timer' => 'Struct'], [
        // Streaming is asynchronous: poll until every level is visible, then one more round for BeginPlay.
        ...$ready, $jump('Checked'), ['label' => 'NotReady'], $let('Ready', $truth(false)), ['label' => 'Checked'],
        $unless($math('BooleanAND', $math('Not_PreBool', $l('Ready')), $math('Less_IntInt', $s('Tries'), $i(90))), 'Present'),
        $set('Tries', $math('Add_IntInt', $s('Tries'), $i(1))), $timer('Verify', 'Verify', 2.0), $return(),
        ['label' => 'Present'],
        $unless($math('Not_PreBool', $s('Settled')), 'Settled'),
        FilterExpr('LetBool', ['VariableExpression' => $s('Settled'), 'AssignmentExpression' => $truth(true)]), $timer('Verify', 'Verify', 3.0), $return(),
        ['label' => 'Settled'],
        $append($str('ready='), $int($math('Conv_BoolToInt', $l('Ready'))), $str(';tries='), $int($s('Tries'))),
        FilterCall($b->functions['DumpMazes'], [], 'LocalFinalFunction'),
        FilterCall($b->functions['DumpCubes'], [], 'LocalFinalFunction'),
        $append($str(';end=1')),
        $timer('Verify', 'Finish', 0.2),
    ]);
    $b->define('Finish', [], [], [$b->call('GameplayStatics', 'OpenLevel', [FilterExpr('Self'), FilterExpr('NameConst', ['Value' => LABYRINTH_BAKE_DONE_MAP]), $truth(true), $s('Out')])]);
    foreach ([LABYRINTH_BAKE_DRIVER, LABYRINTH_BAKE_DONE_MAP, '/Game/ASophia/Maps/Login'] as $name) { $b->name($name); }
    $driver = $b->finish();
    file_put_contents($outputDir . '/BP_SSLabyrinthBake.json', json_encode($driver, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

    // Maps: the base mod's own RRMod_Objects world with only its settings, plus the driver on Login.
    $world = unserialize(serialize($baselineWorld));
    $engine = OverlayImport($world, '/Script/Engine', 0, '/Script/CoreUObject', 'Package');
    $mode = OverlayImport($world, 'GameModeBase', $engine, '/Script/CoreUObject', 'Class');
    $package = OverlayImport($world, LABYRINTH_BAKE_DRIVER, 0, '/Script/CoreUObject', 'Package');
    $driverClass = OverlayImport($world, 'BP_SSLabyrinthBake_C', $package, '/Script/Engine', 'BlueprintGeneratedClass');
    $driverDefault = OverlayImport($world, 'Default__BP_SSLabyrinthBake_C', $package, LABYRINTH_BAKE_DRIVER, 'BP_SSLabyrinthBake_C');
    $level = $settings = $template = null;
    foreach ($world->Exports as $n => $e) {
        if ($e->ObjectName === 'PersistentLevel') { $level = $e; $levelIndex = $n + 1; }
        if ($e->ObjectName === 'WorldSettings_0') { $settings = $e; $settingsIndex = $n + 1; }
        if (($e->{'$type'} ?? '') === 'UAssetAPI.ExportTypes.NormalExport, UAssetAPI') { $template ??= $e; }
    }
    if ($level === null || $settings === null || $template === null) { throw new RuntimeException('Labyrinth bake needs the base RRMod_Objects world with a level and world settings.'); }
    $driverIndex = count($world->Exports) + 1;
    $world->Exports[] = OverlayExport($template, $driverIndex, 'SSLabyrinthBakeDriver', $levelIndex, $driverClass, $driverDefault, []);
    $world->Exports[array_key_last($world->Exports)]->Extras = '';
    $settings->Data = array_values(array_filter($settings->Data, static fn($p): bool => $p->Name !== 'DefaultGameMode'));
    $settings->Data[] = OverlayProperty('Object', 'DefaultGameMode', $mode);
    $settings->CreateBeforeSerializationDependencies[] = $mode;
    $world->NameMap = array_values(array_unique(array_merge($world->NameMap, ['Login', 'SSLabyrinthBakeDone', 'SSLabyrinthBakeDriver', 'DefaultGameMode',
        '/Game/ASophia/Maps/Login', LABYRINTH_BAKE_DONE_MAP, LABYRINTH_BAKE_DRIVER, 'BP_SSLabyrinthBake_C', 'Default__BP_SSLabyrinthBake_C', 'GameModeBase'])));
    foreach (['Login' => '/Game/ASophia/Maps/Login', 'SSLabyrinthBakeDone' => LABYRINTH_BAKE_DONE_MAP] as $name => $path) {
        $copy = unserialize(serialize($world));
        foreach ($copy->Exports as $e) {
            if (($e->{'$type'} ?? '') === 'UAssetAPI.ExportTypes.WorldExport, UAssetAPI' || $e->ObjectName === 'RRMod_Objects') { $e->ObjectName = $name; }
            if ($e->ObjectName === 'PersistentLevel') {
                $e->URL->Map = $path;
                $e->Actors = $name === 'Login' ? [$settingsIndex, $driverIndex] : [$settingsIndex];
                $e->CreateBeforeSerializationDependencies = [$level->Model, ...$e->Actors];
            }
        }
        // An orphan actor export can still be registered by level loading, so drop it from the done map.
        if ($name !== 'Login') { array_pop($copy->Exports); }
        SaveCompressedDecodedUasset($outputDir . '/' . $name . '.json', $copy, ['bakeAllIndices' => true, 'verbose' => false]);
    }
    AssertNoContextCallArguments($driver, 'labyrinth bake driver');
    return ['driver' => 'BP_SSLabyrinthBake', 'maps' => ['Login', 'SSLabyrinthBakeDone'], 'levels' => $levels, 'doneMap' => LABYRINTH_BAKE_DONE_MAP,
        'pak' => ['BP_SSLabyrinthBake' => 'SaveStatsBake/BP_SSLabyrinthBake.uasset', 'Login' => 'ASophia/Maps/Login.umap', 'SSLabyrinthBakeDone' => 'SaveStatsBake/SSLabyrinthBakeDone.umap']];
}

/** Read the driver's dump back from the engine log's LoadMap line. */
function ParseLabyrinthBakeLog(string $log): array
{
    if (!preg_match('/LoadMap: ' . preg_quote(LABYRINTH_BAKE_DONE_MAP, '/') . '\S*\?bake=(\S*)/', $log, $m)) { throw new RuntimeException('The labyrinth bake run did not reach its done map.'); }
    $mazes = $pieces = $pads = [];
    $material = $mesh = $place = null;
    $columns = 0;
    $fields = [];
    foreach (explode(';', $m[1]) as $token) {
        if ($token === '') { continue; }
        $tag = $token[0];
        if ($tag === 'M' && preg_match('/^M([^,]+),(-?\d+),(-?\d+),(-?\d+),(-?\d+)$/', $token, $x)) {
            $place = null;
            $mazes[] = ['name' => $x[1], 'x' => (int)$x[2], 'y' => (int)$x[3], 'z' => (int)$x[4], 'yaw' => (int)$x[5], 'boxes' => [], 'ground' => []];
        } elseif ($tag === 'B' && preg_match('/^B' . str_repeat('(-?\d+),', 6) . '(-?\d+)$/', $token, $x) && $mazes !== []) {
            $v = array_map('intval', array_slice($x, 1));
            $place = null;
            $mazes[array_key_last($mazes)]['boxes'][] = ['x' => $v[0], 'y' => $v[1], 'z' => $v[2], 'yaw' => $v[3], 'ex' => $v[4], 'ey' => $v[5], 'ez' => $v[6]];
        } elseif ($tag === 'G' && preg_match('/^G(-?\d+),(-?\d+)$/', $token, $x) && $mazes !== [] && end($mazes)['boxes'] !== []) {
            // The driver leaves out columns that met nothing; they still count as traces over open air.
            $maze = array_key_last($mazes);
            $box = end($mazes[$maze]['boxes']);
            $turn = [(int)$x[1] / 100000, (int)$x[2] / 100000];
            $column = [];
            $place = static function (int $i, int $j) use (&$mazes, &$column, $maze, $box, $turn): int {
                if (!isset($column["$i,$j"])) {
                    $lx = LABYRINTH_BAKE_TRACE_STEP / 2 - $box['ex'] + $i * LABYRINTH_BAKE_TRACE_STEP;
                    $ly = LABYRINTH_BAKE_TRACE_STEP / 2 - $box['ey'] + $j * LABYRINTH_BAKE_TRACE_STEP;
                    $mazes[$maze]['ground'][] = [$box['x'] + $lx * $turn[0] - $ly * $turn[1], $box['y'] + $lx * $turn[1] + $ly * $turn[0], []];
                    $column["$i,$j"] = array_key_last($mazes[$maze]['ground']);
                }
                return $column["$i,$j"];
            };
            for ($i = 0; $i < (int)floor($box['ex'] * 2 / LABYRINTH_BAKE_TRACE_STEP); $i++) {
                for ($j = 0; $j < (int)floor($box['ey'] * 2 / LABYRINTH_BAKE_TRACE_STEP); $j++) { $place($i, $j); }
            }
        } elseif ($tag === 'g' && preg_match('/^g(\d+),(\d+)((?:,\d+)+)$/', $token, $x) && $place !== null) {
            $base = $box['z'] - $box['ez'] - LABYRINTH_BAKE_TRACE_DROP;
            $mazes[$maze]['ground'][$place((int)$x[1], (int)$x[2])][2] = array_map(static fn(string $h): float => $base + (int)$h, explode(',', ltrim($x[3], ',')));
            $columns++;
        } elseif ($tag === 'C' && preg_match('/^C([^\^]*)\^(.*)$/', $token, $x)) {
            [$mesh, $material] = [$x[1], $x[2]];
        } elseif ($tag === 'I' && preg_match('/^I' . str_repeat('(-?\d+),', 11) . '(-?\d+)$/', $token, $x)) {
            $v = array_map('intval', array_slice($x, 1));
            $pieces[] = ['mesh' => $mesh, 'material' => $material, 'o' => array_slice($v, 0, 3), 'x' => array_slice($v, 3, 3), 'y' => array_slice($v, 6, 3), 'z' => array_slice($v, 9, 3)];
        } elseif ($tag === 'P' && preg_match('/^P(-?\d+),(-?\d+),(-?\d+)$/', $token, $x)) {
            $pads[] = array_map('intval', array_slice($x, 1));
        } elseif (preg_match('/^([a-z0-9]+)=(.*)$/', $token, $x)) {
            $fields[$x[1]] = $x[2];
        }
    }
    if (($fields['end'] ?? '') !== '1' || ($fields['ready'] ?? '') !== '1') { throw new RuntimeException('The labyrinth bake dump is incomplete (levels not ready or output cut short).'); }
    if ((int)($fields['cubes'] ?? -1) !== count($pieces) || (int)($fields['pads'] ?? -1) !== count($pads)) { throw new RuntimeException('The labyrinth bake dump lost pieces in transport.'); }
    if ((int)($fields['ground'] ?? -1) !== $columns) { throw new RuntimeException('The labyrinth bake dump lost ground traces in transport.'); }
    return ['mazes' => $mazes, 'pieces' => $pieces, 'pads' => $pads];
}

/** Point inside an oriented bounding volume, with a tolerance in each axis. */
function LabyrinthInBox(array $p, array $box, array $margin = [40, 40, 60]): bool
{
    $a = deg2rad(-$box['yaw']);
    $dx = $p[0] - $box['x']; $dy = $p[1] - $box['y'];
    $lx = $dx * cos($a) - $dy * sin($a); $ly = $dx * sin($a) + $dy * cos($a);
    return abs($lx) <= $box['ex'] + $margin[0] && abs($ly) <= $box['ey'] + $margin[1] && abs($p[2] - $box['z']) <= $box['ez'] + $margin[2];
}

/**
 * Turn a dump into per-maze floor layouts in world space. A floor is a cluster of piece heights with
 * at least six walls or six tiled cells (shafts and exit caps are not floors). Each floor lists its
 * walls and the cells a player can stand on; a cell that isn't listed is a drop.
 *
 * The floor cells are the level's tiles. The lowest level of a walled maze can stand on ground that
 * isn't made of tiles, so its whole extent inside the maze's volumes counts as floor. An open maze
 * (walkways over a drop rather than walled, tiled rooms) gets no such fill: its floor is its tiles
 * and the ground its traces met, and it keeps every wall, also those standing over open air.
 *
 * $skipped names the mazes left out and why. A maze without bounding volumes owns no pieces.
 */
function BuildLabyrinthLayouts(array $dump, array $markers = [], array &$skipped = []): array
{
    $cell = LABYRINTH_BAKE_CELL;
    $layouts = [];
    foreach ($dump['mazes'] as $maze) {
        if ($maze['boxes'] === []) { $skipped[$maze['name']] = 'no bounding volumes'; continue; }
        // The dump rounds the maze's yaw to whole degrees; the walls give the exact one. Without it the
        // floor cells drift off the walls by up to a tenth of a cell across a large maze.
        $pieces = static function (float $degrees) use ($maze, $dump): array {
            $yaw = deg2rad($degrees);
            [$c, $s] = [cos(-$yaw), sin(-$yaw)];
            $local = static fn(array $p): array => [($p[0] - $maze['x']) * $c - ($p[1] - $maze['y']) * $s, ($p[0] - $maze['x']) * $s + ($p[1] - $maze['y']) * $c, $p[2] - $maze['z']];
            $turn = static fn(array $v): array => [$v[0] * $c - $v[1] * $s, $v[0] * $s + $v[1] * $c, $v[2]];
            $walls = $tiles = [];
            foreach ($dump['pieces'] as $piece) {
                if (strcasecmp((string)$piece['mesh'], 'cube') !== 0) { continue; }
                $inside = false;
                foreach ($maze['boxes'] as $box) { if (LabyrinthInBox($piece['o'], $box)) { $inside = true; break; } }
                if (!$inside) { continue; }
                $axes = [$piece['x'], $piece['y'], $piece['z']];
                $lengths = array_map(static fn(array $v): float => sqrt($v[0] ** 2 + $v[1] ** 2 + $v[2] ** 2), $axes);
                $vertical = 0; $best = -1.0;
                foreach ($axes as $k => $v) { $r = $lengths[$k] > 0 ? abs($v[2]) / $lengths[$k] : 0; if ($r > $best) { $best = $r; $vertical = $k; } }
                $horizontal = array_values(array_diff([0, 1, 2], [$vertical]));
                $o = $local($piece['o']);
                if ($lengths[$vertical] < 50) {
                    $a1 = $turn($axes[$horizontal[0]]); $a2 = $turn($axes[$horizontal[1]]);
                    $tiles[] = ['o' => $o, 'hx' => (abs($a1[0]) + abs($a2[0])) / 2, 'hy' => (abs($a1[1]) + abs($a2[1])) / 2];
                    continue;
                }
                // Pattern Grid boards (MazePatternSeek material) stand inside a maze's volume but aren't its walls.
                if (stripos((string)$piece['material'], 'MazePattern') !== false) { continue; }
                $long = $lengths[$horizontal[0]] >= $lengths[$horizontal[1]] ? $horizontal[0] : $horizontal[1];
                if ($lengths[$long] < 300) { continue; }
                $d = $turn($axes[$long]);
                $walls[] = ['a' => [$o[0] - $d[0] / 2, $o[1] - $d[1] / 2], 'b' => [$o[0] + $d[0] / 2, $o[1] + $d[1] / 2], 'bottom' => $o[2] - $lengths[$vertical] / 2,
                    'kind' => stripos((string)$piece['material'], 'Glass') !== false ? 0 : 1];
            }
            return [$walls, $tiles];
        };
        [$walls] = $pieces((float)$maze['yaw']);
        if ($walls === []) { $skipped[$maze['name']] = 'no wall pieces in its volumes'; continue; }
        $offsets = array_map(static fn(array $w): float => fmod(rad2deg(atan2($w['b'][1] - $w['a'][1], $w['b'][0] - $w['a'][0])) + 405, 90) - 45, $walls);
        sort($offsets);
        $degrees = round($maze['yaw'] + $offsets[intdiv(count($offsets), 2)], 3);
        [$walls, $tiles] = $pieces($degrees);
        $yaw = deg2rad($degrees);
        $local = static fn(array $p): array => [($p[0] - $maze['x']) * cos(-$yaw) - ($p[1] - $maze['y']) * sin(-$yaw), ($p[0] - $maze['x']) * sin(-$yaw) + ($p[1] - $maze['y']) * cos(-$yaw)];
        $world = static fn(float $x, float $y): array => [$maze['x'] + $x * cos($yaw) - $y * sin($yaw), $maze['y'] + $x * sin($yaw) + $y * cos($yaw)];
        // Grid offset: wall endpoints lie on cell corners.
        $mode = static function (array $values) use ($cell): float {
            $counts = [];
            foreach ($values as $v) { $k = (int)round(fmod(fmod($v, $cell) + $cell, $cell)); $counts[$k] = ($counts[$k] ?? 0) + 1; }
            arsort($counts);
            return (float)array_key_first($counts);
        };
        $gx = $mode(array_merge(...array_map(static fn(array $w): array => [$w['a'][0], $w['b'][0]], $walls)));
        $gy = $mode(array_merge(...array_map(static fn(array $w): array => [$w['a'][1], $w['b'][1]], $walls)));
        // Heights: cluster wall bottoms and tile tops within 150 units.
        $heights = array_merge(array_column($walls, 'bottom'), array_map(static fn(array $t): float => $t['o'][2], $tiles));
        sort($heights);
        $groups = [];
        foreach ($heights as $h) {
            if ($groups !== [] && $h - end($groups)[count(end($groups)) - 1] <= 150) { $groups[array_key_last($groups)][] = $h; } else { $groups[] = [$h]; }
        }
        $levels = array_map(static fn(array $g): float => array_sum($g) / count($g), $groups);
        $nearest = static function (float $z) use ($levels): int {
            $best = 0;
            foreach ($levels as $k => $level) { if (abs($level - $z) < abs($levels[$best] - $z)) { $best = $k; } }
            return $best;
        };
        $byLevel = array_fill(0, count($levels), ['walls' => [], 'tiles' => []]);
        foreach ($walls as $w) { $byLevel[$nearest($w['bottom'])]['walls'][] = $w; }
        foreach ($tiles as $t) {
            $k = $nearest($t['o'][2]);
            for ($x = (int)floor(($t['o'][0] - $t['hx'] - $gx) / $cell + 0.5); $x < (int)ceil(($t['o'][0] + $t['hx'] - $gx) / $cell - 0.5); $x++) {
                for ($y = (int)floor(($t['o'][1] - $t['hy'] - $gy) / $cell + 0.5); $y < (int)ceil(($t['o'][1] + $t['hy'] - $gy) / $cell - 0.5); $y++) { $byLevel[$k]['tiles']["$x,$y"] = true; }
            }
        }
        // Open maze: above its lowest level, more of the walls' extent is air than LABYRINTH_BAKE_OPEN_CELLS.
        $extent = static function (array $walls, int $margin) use ($cell, $gx, $gy): array {
            $xs = $ys = [];
            foreach ($walls as $w) { foreach ([$w['a'], $w['b']] as $p) { $xs[] = (int)round(($p[0] - $gx) / $cell); $ys[] = (int)round(($p[1] - $gy) / $cell); } }
            $cells = [];
            for ($x = min($xs) - $margin; $x < max($xs) + $margin; $x++) { for ($y = min($ys) - $margin; $y < max($ys) + $margin; $y++) { $cells[] = [$x, $y]; } }
            return $cells;
        };
        $inVolume = static function (int $x, int $y, float $level) use ($maze, $world, $cell, $gx, $gy): bool {
            [$wx, $wy] = $world($gx + ($x + 0.5) * $cell, $gy + ($y + 0.5) * $cell);
            foreach ($maze['boxes'] as $box) { if (LabyrinthInBox([$wx, $wy, $maze['z'] + $level + 250], $box, [0, 0, 0])) { return true; } }
            return false;
        };
        $isFloor = static fn(array $level): bool => count($level['walls']) >= 6 || count($level['tiles']) >= 6;
        $open = false; $lowest = null;
        foreach ($levels as $k => $level) {
            if (!$isFloor($byLevel[$k])) { continue; }
            if ($lowest === null) { $lowest = $k; continue; }
            if (count($byLevel[$k]['walls']) < 6) { continue; }
            $air = 0;
            foreach ($extent($byLevel[$k]['walls'], 2) as [$x, $y]) { if (!isset($byLevel[$k]['tiles']["$x,$y"]) && $inVolume($x, $y, $level)) { $air++; } }
            $open = $open || $air > LABYRINTH_BAKE_OPEN_CELLS;
        }
        $floors = [];
        foreach ($levels as $k => $level) {
            if (!$isFloor($byLevel[$k])) { continue; }
            $tiles = $byLevel[$k]['tiles'];
            // The lowest level of a walled maze may stand on ground that isn't tiles: its whole extent is floor.
            if ($k === $lowest && !$open && $byLevel[$k]['walls'] !== []) {
                foreach ($extent($byLevel[$k]['walls'], 0) as [$x, $y]) { if ($inVolume($x, $y, $level)) { $tiles["$x,$y"] = true; } }
            }
            // An open maze also stands on scenery: a cell is floor when at least half of the traces that
            // fall well inside it met a surface at this level's height.
            if ($open) {
                $met = [];
                foreach ($maze['ground'] ?? [] as [$wx, $wy, $heights]) {
                    [$lx, $ly] = $local([$wx, $wy, 0]);
                    [$fx, $fy] = [($lx - $gx) / $cell, ($ly - $gy) / $cell];
                    if (min($fx - floor($fx), ceil($fx) - $fx, $fy - floor($fy), ceil($fy) - $fy) * $cell < 60) { continue; }
                    $key = (int)floor($fx) . ',' . (int)floor($fy);
                    $on = false;
                    foreach ($heights as $h) { $on = $on || abs($h - $maze['z'] - $level) <= LABYRINTH_BAKE_GROUND_REACH; }
                    $met[$key] = [($met[$key][0] ?? 0) + 1, ($met[$key][1] ?? 0) + ($on ? 1 : 0)];
                }
                foreach ($met as $key => [$traces, $hits]) { if ($hits > 0 && $hits * 2 >= $traces) { $tiles[$key] = true; } }
            }
            if ($tiles === []) { continue; }
            $floor = ['z' => round($maze['z'] + $level, 1), 'walls' => [], 'cells' => [], 'marks' => []];
            foreach ($byLevel[$k]['walls'] as $w) {
                [$ax, $ay] = $world($w['a'][0], $w['a'][1]); [$bx, $by] = $world($w['b'][0], $w['b'][1]);
                $floor['walls'][] = [round($ax, 1), round($ay, 1), round($bx, 1), round($by, 1), $w['kind']];
            }
            // Floor cells as strips along the maze's X axis: [centre x, centre y, cells long].
            $rows = [];
            foreach (array_keys($tiles) as $key) { [$x, $y] = array_map('intval', explode(',', (string)$key)); $rows[$y][] = $x; }
            ksort($rows);
            foreach ($rows as $y => $xs) {
                sort($xs);
                $start = $prev = $xs[0];
                foreach ([...array_slice($xs, 1), null] as $x) {
                    if ($x !== null && $x === $prev + 1) { $prev = $x; continue; }
                    [$wx, $wy] = $world($gx + ($start + $prev + 1) / 2 * $cell, $gy + ($y + 0.5) * $cell);
                    $floor['cells'][] = [round($wx, 1), round($wy, 1), $prev - $start + 1];
                    $start = $prev = $x;
                }
            }
            $floors[] = $floor;
        }
        if ($floors === []) { $skipped[$maze['name']] = 'no floor with walls or tiles'; continue; }
        // Jump pads inside this maze: '^' on the floor they stand on.
        foreach ($dump['pads'] ?? [] as $pad) {
            $inside = false;
            foreach ($maze['boxes'] as $box) { if (LabyrinthInBox($pad, $box)) { $inside = true; break; } }
            if (!$inside) { continue; }
            $on = null;
            foreach ($floors as $k => $floor) { if ($floor['z'] <= $pad[2] + 60) { $on = $k; } }
            if ($on !== null) { $floors[$on]['marks'][] = [(float)$pad[0], (float)$pad[1], 1]; }
        }
        // Identify the catalogue puzzle by position (handmade actors sit exactly on their records).
        $pid = 0;
        foreach ($markers as $id => $marker) {
            if (($marker['ptype'] ?? '') === 'mirrorMaze' && abs($marker['x'] - $maze['x']) < 5 && abs($marker['y'] - $maze['y']) < 5 && abs($marker['z'] - $maze['z']) < 5) { $pid = (int)$id; }
        }
        $layouts[] = ['pid' => $pid, 'name' => $maze['name'], 'x' => $maze['x'], 'y' => $maze['y'], 'z' => $maze['z'], 'yaw' => $degrees, 'cell' => $cell,
            'boxes' => $maze['boxes'], 'floors' => $floors];
    }
    usort($layouts, static fn(array $a, array $b): int => [$a['pid'], $a['name']] <=> [$b['pid'], $b['name']]);
    return $layouts;
}

function LabyrinthBakeMain(array $argv): int
{
    $options = getopt('', ['mode:', 'base-widget:', 'baseline-world:', 'output-dir:', 'set:', 'log:', 'markers:', 'output:']);
    $command = $options['mode'] ?? '';
    if ($command === 'sets') {
        echo implode("\n", array_keys(LABYRINTH_BAKE_LEVELS)) . "\n";
        return 0;
    }
    if ($command === 'assets') {
        foreach (['base-widget', 'baseline-world', 'output-dir'] as $o) { if (!isset($options[$o])) { throw new InvalidArgumentException("assets requires --$o"); } }
        $levels = LABYRINTH_BAKE_LEVELS[$options['set'] ?? 'pyramid'] ?? throw new InvalidArgumentException('Unknown labyrinth set.');
        $result = BuildLabyrinthBakeAssets(json_decode(file_get_contents($options['base-widget']), false, 512, JSON_THROW_ON_ERROR),
            json_decode(file_get_contents($options['baseline-world']), false, 512, JSON_THROW_ON_ERROR), $levels, $options['output-dir']);
        echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
        return 0;
    }
    if ($command === 'layouts') {
        foreach (['log', 'output'] as $o) { if (!isset($options[$o])) { throw new InvalidArgumentException("layouts requires --$o"); } }
        $markers = isset($options['markers']) ? (json_decode(file_get_contents($options['markers']), true, 512, JSON_THROW_ON_ERROR)['markers'] ?? []) : [];
        // One log per set; a maze only owns pieces inside its own volumes, so the dumps simply add up.
        $dump = ['mazes' => [], 'pieces' => [], 'pads' => []];
        foreach ((array)$options['log'] as $log) {
            foreach (ParseLabyrinthBakeLog((string)file_get_contents($log)) as $part => $rows) { array_push($dump[$part], ...$rows); }
        }
        $skipped = [];
        $layouts = BuildLabyrinthLayouts($dump, $markers, $skipped);
        file_put_contents($options['output'], json_encode(['version' => LABYRINTH_BAKE_VERSION, 'labyrinths' => $layouts, 'skipped' => (object)$skipped], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        echo json_encode(['labyrinths' => count($layouts), 'floors' => array_sum(array_map(static fn(array $l): int => count($l['floors']), $layouts)),
            'walls' => array_sum(array_map(static fn(array $l): int => array_sum(array_map(static fn(array $f): int => count($f['walls']), $l['floors'])), $layouts)),
            'skipped' => (object)$skipped], JSON_THROW_ON_ERROR) . "\n";
        return 0;
    }
    throw new InvalidArgumentException('Usage: php labyrinth_bake.php --mode sets | --mode assets --base-widget F --baseline-world F --output-dir D [--set pyramid] | --mode layouts --log F [--log F ...] --output F [--markers F]');
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try { exit(LabyrinthBakeMain($argv)); }
    catch (Throwable $error) { fwrite(STDERR, $error->getMessage() . "\n"); exit(1); }
}
