<?php

declare(strict_types=1);

/**
 * Map pins as data, shown through emitters that exist only while the map is open.
 *
 * The game spends frame time on every MarkerEmitter that exists, hidden or not, and a level
 * full of pin actors costs load time, memory and world searches. So pins are parallel arrays
 * in the map widget, one index per pin, and the level holds no emitters at all, only one
 * empty host actor at the world origin (inject_markers.php). Showing a pin takes a free
 * emitter, or creates one on the host, and sets its icon, hover label and map offset from
 * the arrays; an emitter stays with its pin until the next full refresh frees them all.
 * The compass tells the map when the map has closed (SSOverlayDropPins), and the map then
 * destroys every emitter, so none is left to cost anything during play. Pins are grouped by
 * type and zone, so a refresh walks only the selected types' pins in the zone on screen.
 */

const OVERLAY_PIN_ZONES = 17;
/** The return beacon's pin: its texture, and the name the map shows for it. */
const OVERLAY_BEACON_ICON = 'SSBeacon0';
const OVERLAY_BEACON_NAME = 'Return Beacon';
/** What a Sightseer's pin is called while its photo is held and the pin marks where to solve it. */
const OVERLAY_SIGHT_HELD_NAME = 'Sightseer - solve it from here';

/**
 * How far apart, in world units (cm), any two pins are drawn. The game's map folds markers
 * that stand close together into one entry, so one pin took its neighbour's icon and the
 * neighbour had no pin of its own. Seen in game for pins up to 141 units apart, and not
 * from 200 on.
 */
const OVERLAY_PIN_APART = 200.0;

/**
 * Moves pins that would be drawn closer than OVERLAY_PIN_APART away from each other, each pair
 * along the line between them, until none is; pins on the same spot fan out around it. Returns
 * the new [xs, ys]. Only where a pin is drawn changes: the compass keeps every puzzle's true
 * position.
 */
function OverlaySpreadPins(array $xs, array $ys): array
{
    $count = count($xs);
    $cellOf = static fn(float $v): int => (int)floor($v / OVERLAY_PIN_APART);
    for ($round = 0; $round < 1000; $round++) {
        $cells = [];
        for ($pin = 0; $pin < $count; $pin++) { $cells[$cellOf($xs[$pin]) . ':' . $cellOf($ys[$pin])][] = $pin; }
        $moved = false;
        for ($pin = 0; $pin < $count; $pin++) {
            // The cells are as the round began. A pair that a move in this round brought close
            // without the cells showing it is found by the next round.
            $cellX = $cellOf($xs[$pin]);
            $cellY = $cellOf($ys[$pin]);
            for ($dx = -1; $dx <= 1; $dx++) {
                for ($dy = -1; $dy <= 1; $dy++) {
                    foreach ($cells[($cellX + $dx) . ':' . ($cellY + $dy)] ?? [] as $other) {
                        if ($other <= $pin) { continue; }
                        $ux = $xs[$other] - $xs[$pin];
                        $uy = $ys[$other] - $ys[$pin];
                        $distance = hypot($ux, $uy);
                        if ($distance >= OVERLAY_PIN_APART) { continue; }
                        // Pins on one spot have no line between them: each pair takes its own
                        // direction, a golden angle on from the last.
                        if ($distance < 0.01) { $ux = cos(2.399963 * ($pin + $other)); $uy = sin(2.399963 * ($pin + $other)); }
                        else { $ux /= $distance; $uy /= $distance; }
                        // Half the shortfall each, and a little over so rounding can't leave them short.
                        $push = (OVERLAY_PIN_APART - $distance) / 2 + 0.5;
                        $xs[$pin] -= $ux * $push;
                        $ys[$pin] -= $uy * $push;
                        $xs[$other] += $ux * $push;
                        $ys[$other] += $uy * $push;
                        $moved = true;
                    }
                }
            }
        }
        if (!$moved) { return [$xs, $ys]; }
    }
    throw new RuntimeException('Pins could not be spread apart.');
}

/** Per-pin arrays and the type-and-zone grouping, from the render manifest's points. */
function OverlayPinData(array $renderPoints, array $typeKeys): array
{
    $slotOf = array_flip($typeKeys);
    $pins = ['x' => [], 'y' => [], 'z' => [], 'puzzle' => [], 'site' => [], 'hubZone' => [], 'relic' => [], 'sight' => [], 'source' => [], 'icon' => [], 'label' => []];
    $groups = array_fill(0, count($typeKeys) * OVERLAY_PIN_ZONES, []);
    foreach (array_values($renderPoints) as $pin => $point) {
        $point = (object)$point;
        $tags = $point->tags;
        $tagNumber = static function (string $prefix) use ($tags): int {
            foreach ($tags as $tag) {
                if (str_starts_with($tag, $prefix) && ctype_digit(substr($tag, strlen($prefix)))) { return (int)substr($tag, strlen($prefix)); }
            }
            return 0;
        };
        // Labels are baked as strings; the asset serializer rewrites '|' and mangles non-ASCII.
        if (str_contains($point->label, '|') || preg_match('/[^\x20-\x7e]/', $point->label)) {
            throw new RuntimeException("Pin label must be printable ASCII without '|': {$point->label}");
        }
        $pins['x'][] = (float)$point->x;
        $pins['y'][] = (float)$point->y;
        $pins['z'][] = (float)$point->z;
        $pins['puzzle'][] = $tagNumber('SaveStats.Puzzle.');
        $pins['site'][] = $tagNumber('SaveStats.Site.');
        $pins['hubZone'][] = $tagNumber('SaveStats.HubZone.');
        $pins['relic'][] = $tagNumber('SaveStats.PentadRelic.');
        // A Sightseer's pin follows its photo, and the photo the player holds (SSRadarSightState).
        $pins['sight'][] = in_array('SaveStats.Type.viewfinder', $tags, true) && $tagNumber('SaveStats.Puzzle.') > 0 ? 1 : 0;
        $pins['source'][] = match (true) {
            in_array('SaveStats.Source.static', $tags, true) => 0, in_array('SaveStats.Source.hub', $tags, true) => 1,
            in_array('SaveStats.Source.spawn', $tags, true) => 2, in_array('SaveStats.Source.cluster', $tags, true) => 4, default => 3,
        };
        $pins['icon'][] = OverlayPinIconNumber($point->iconAsset);
        $pins['label'][] = $point->label;
        // A pin joins its type's group in its zone; without a zone it is found only when the
        // map's zone is unknown.
        foreach ($tags as $tag) {
            if (!str_starts_with($tag, 'SaveStats.Type.')) { continue; }
            $type = substr($tag, strlen('SaveStats.Type.'));
            if (!isset($slotOf[$type])) { continue; }
            $zone = 0;
            foreach ($tags as $zoneTag) {
                if (str_starts_with($zoneTag, 'SaveStats.TypeZone.' . $type . '.')) { $zone = (int)substr($zoneTag, strlen('SaveStats.TypeZone.' . $type . '.')); }
            }
            if ($zone < 0 || $zone >= OVERLAY_PIN_ZONES) { throw new RuntimeException("Pin zone {$zone} is out of range."); }
            $groups[$slotOf[$type] * OVERLAY_PIN_ZONES + $zone][] = $pin;
        }
    }
    $members = [];
    $groupStart = [];
    foreach ($groups as $group) { $groupStart[] = count($members); array_push($members, ...$group); }
    $groupStart[] = count($members);
    [$pins['x'], $pins['y']] = OverlaySpreadPins($pins['x'], $pins['y']);
    return $pins + ['members' => $members, 'groupStart' => $groupStart];
}

/**
 * Adds the pin arrays and SSOverlayHidePins(), SSOverlaySetPin(Pin, Visible) and
 * SSOverlayPinVisible(Pin) to the map widget class; returns their export indices.
 */
function AddOverlayPinPool(object $asset, object $class, object $default, int $owner, object $functionTemplate, array $templates, array &$native, array $pinData): array
{
    $engine = OverlayImport($asset, '/Script/Engine', 0, '/Script/CoreUObject', 'Package');
    foreach (['Array_Add', 'Array_Set', 'Array_Resize', 'Array_Append'] as $method) {
        $native[$method] ??= OverlayImport($asset, $method, $native['KismetArrayLibrary'], '/Script/CoreUObject', 'Function');
    }
    foreach (['GreaterEqual_IntInt', 'MakeVector', 'Subtract_IntInt', 'Greater_IntInt', 'Not_PreBool', 'NotEqual_ObjectObject'] as $method) {
        $native[$method] ??= OverlayImport($asset, $method, $native['KismetMathLibrary'], '/Script/CoreUObject', 'Function');
    }
    $native['Conv_StringToText'] ??= OverlayImport($asset, 'Conv_StringToText', $native['KismetTextLibrary'], '/Script/CoreUObject', 'Function');
    $native['Texture2D'] ??= OverlayImport($asset, 'Texture2D', $engine, '/Script/CoreUObject', 'Class');
    // Emitters are created on the host actor and destroyed again at run time.
    foreach (['AddComponentByClass', 'FinishAddComponent'] as $method) { $native[$method] ??= OverlayImport($asset, $method, $native['Actor'], '/Script/CoreUObject', 'Function'); }
    $native['K2_DestroyComponent'] ??= OverlayImport($asset, 'K2_DestroyComponent', $native['ActorComponent'], '/Script/CoreUObject', 'Function');
    $native['Conv_VectorToTransform'] ??= OverlayImport($asset, 'Conv_VectorToTransform', $native['KismetMathLibrary'], '/Script/CoreUObject', 'Function');
    array_push($asset->NameMap, 'AddComponentByClass', 'FinishAddComponent', 'K2_DestroyComponent', 'Conv_VectorToTransform',
        'VisibleOnScreen', 'DrawNameOnMap', 'HideCompletionIcon', 'ShowInfoPanel', 'SupportsFastTravel', 'SizeMultiplier');
    // The return beacon (see the beacon functions below).
    $game = OverlayImport($asset, '/Script/IslandsofInsight', 0, '/Script/CoreUObject', 'Package');
    $core = OverlayImport($asset, '/Script/CoreUObject', 0, '/Script/CoreUObject', 'Package');
    foreach (['PersonalTeleportEgg', 'GoddessBeacon'] as $name) { $native[$name] = OverlayImport($asset, $name, $game, '/Script/CoreUObject', 'Class'); }
    $native['Vector'] = OverlayImport($asset, 'Vector', $core, '/Script/CoreUObject', 'ScriptStruct');
    $native['ChildActorComponent'] = OverlayImport($asset, 'ChildActorComponent', $engine, '/Script/CoreUObject', 'Class');
    foreach (['GetAllActorsOfClass' => 'GameplayStatics', 'BeginDeferredActorSpawnFromClass' => 'GameplayStatics', 'FinishSpawningActor' => 'GameplayStatics',
        'K2_DestroyActor' => 'Actor', 'K2_GetActorLocation' => 'Actor', 'SetActorHiddenInGame' => 'Actor', 'SetActorEnableCollision' => 'Actor', 'GetComponentByClass' => 'Actor',
        'K2_TeleportTo' => 'Actor', 'Add_VectorVector' => 'KismetMathLibrary', 'Subtract_VectorVector' => 'KismetMathLibrary', 'MakeRotator' => 'KismetMathLibrary'] as $method => $ownerClass) {
        $native[$method] ??= OverlayImport($asset, $method, $native[$ownerClass], '/Script/CoreUObject', 'Function');
    }
    $pearlPackage = OverlayImport($asset, '/Game/ASophia/GameObjects/Core/BP_Core', 0, '/Script/CoreUObject', 'Package');
    $pearlClass = OverlayImport($asset, 'BP_Core_C', $pearlPackage, '/Script/Engine', 'BlueprintGeneratedClass');
    $beaconPackage = OverlayImport($asset, '/Game/ASophia/UI/HUD/Markers/Textures/' . OVERLAY_BEACON_ICON, 0, '/Script/CoreUObject', 'Package');
    $beaconIcon = OverlayImport($asset, OVERLAY_BEACON_ICON, $beaconPackage, '/Script/Engine', 'Texture2D');
    // Every type icon, indexed by its number (SSIcon012 is entry 12).
    $icons = [];
    foreach (GetOverlayTypes() as $info) {
        $number = OverlayPinIconNumber($info['iconAsset']);
        $package = OverlayImport($asset, '/Game/ASophia/UI/HUD/Markers/Textures/' . $info['iconAsset'], 0, '/Script/CoreUObject', 'Package');
        $icons[$number] = OverlayImport($asset, $info['iconAsset'], $package, '/Script/Engine', 'Texture2D');
        array_push($asset->NameMap, '/Game/ASophia/UI/HUD/Markers/Textures/' . $info['iconAsset'], $info['iconAsset']);
    }
    ksort($icons);
    if (array_keys($icons) !== range(0, count($icons) - 1)) { throw new RuntimeException('Pin icon numbers must run from 0 without gaps.'); }
    // Then each type's map pin: entry count + n is the teal-rim (daily) pin of entry n,
    // twice the count + n its gold-rim (static) pin.
    $typeIcons = count($icons);
    foreach (GetOverlayTypes() as $info) {
        foreach ([1 => OverlayDailyIconAsset($info['iconAsset']), 2 => OverlayStaticIconAsset($info['iconAsset'])] as $set => $pinAsset) {
            $package = OverlayImport($asset, '/Game/ASophia/UI/HUD/Markers/Textures/' . $pinAsset, 0, '/Script/CoreUObject', 'Package');
            $icons[$set * $typeIcons + OverlayPinIconNumber($info['iconAsset'])] = OverlayImport($asset, $pinAsset, $package, '/Script/Engine', 'Texture2D');
            array_push($asset->NameMap, '/Game/ASophia/UI/HUD/Markers/Textures/' . $pinAsset, $pinAsset);
        }
    }
    ksort($icons);

    $field = static function (string $kind, string $name, string $flags = 'CPF_None', ?int $class = null) use ($asset, $templates): object {
        $template = match ($kind) { 'Bool' => $templates['BoolProperty'], 'Object', 'Array' => $templates[$kind . 'Property'], default => $templates['IntProperty'] };
        $p = FilterField($template, $name, $flags);
        if (in_array($kind, ['Str', 'Float'], true)) { $p->SerializedType = $kind . 'Property'; $p->ElementSize = ['Str' => 16, 'Float' => 4][$kind]; }
        if ($kind === 'Object') { $p->PropertyClass = $class; }
        $asset->NameMap[] = $name;
        $asset->NameMap[] = $p->SerializedType;
        return $p;
    };
    // A class array with baked values: Int, Float, Str or Object (with its class).
    $arrayField = static function (string $kind, string $name, array $values, ?int $innerClass = null) use ($asset, $class, $default, $field, $templates): void {
        $p = FilterField($templates['ArrayProperty'], $name);
        $p->Inner = $field($kind, $name, 'CPF_None', $innerClass);
        $class->LoadedProperties[] = $p;
        $asset->NameMap[] = $name;
        if ($values === []) { return; }
        $data = OverlayProperty('Array', $name, array_map(static fn(mixed $v): object => OverlayProperty($kind, '0', $v), $values));
        $data->ArrayType = $kind . 'Property';
        $default->Data[] = $data;
    };
    $s = static fn(string $name): object => FilterVariable($owner, $name, true);
    $setState = static fn(string $name, object $v): object => FilterExpr('Let', ['Value' => FilterPointer($owner, $name), 'Variable' => $s($name), 'Expression' => $v]);
    $int = static fn(int $v): object => FilterExpr('IntConst', ['Value' => $v]);
    $jump = static fn(string $label): object => FilterExpr('Jump', ['CodeOffset' => 0, '__target' => $label]);
    $unless = static fn(object $condition, string $label): object => FilterExpr('JumpIfNot', ['CodeOffset' => 0, '__target' => $label, 'BooleanExpression' => $condition]);
    $call = static fn(string $fn, array $args): object => FilterCall($native[$fn], $args);
    $radar = static fn(string $fn, array $args, int $fnIndex, string $result = 'ReturnValue'): object => FilterContext($s('SSOverlayRadarState'),
        FilterExpr('VirtualFunction', ['VirtualFunctionName' => $fn, 'Parameters' => $args]), FilterPointer($fnIndex, $result));

    // The pins, one index each, and their grouping by type and zone.
    foreach (['X' => 'x', 'Y' => 'y', 'Z' => 'z'] as $axis => $key) { $arrayField('Float', 'SSOverlayPin' . $axis, $pinData[$key]); }
    foreach (['Puzzle' => 'puzzle', 'Site' => 'site', 'HubZone' => 'hubZone', 'Relic' => 'relic', 'Sight' => 'sight', 'Source' => 'source', 'Icon' => 'icon'] as $name => $key) {
        $arrayField('Int', 'SSOverlayPin' . $name, $pinData[$key]);
    }
    $arrayField('Str', 'SSOverlayPinLabel', $pinData['label']);
    $arrayField('Int', 'SSOverlayPinMembers', $pinData['members']);
    $arrayField('Int', 'SSOverlayPinGroupStart', $pinData['groupStart']);
    // Per pin, its emitter's slot plus one (0 for none); the pin in each used slot; the emitters by slot.
    $arrayField('Int', 'SSOverlayPinSlot', array_fill(0, count($pinData['x']), 0));
    $arrayField('Int', 'SSOverlayPinOwners', []);
    $arrayField('Object', 'SSOverlayPinSlots', [], $native['MarkerEmitter']);
    $arrayField('Object', 'SSOverlayPinIcons', array_values($icons), $native['Texture2D']);
    // Type names by icon number, for a random-spot site's label once its puzzle is known. A
    // cluster's reads as the game names its landmark ("Ascension Cluster").
    $names = [];
    foreach (GetOverlayTypes() as $info) { $names[OverlayPinIconNumber($info['iconAsset'])] = $info['name'] . (($info['cluster'] ?? false) ? ' Cluster' : ' - Daily'); }
    ksort($names);
    $arrayField('Str', 'SSOverlayPinIconNames', array_values($names));
    $arrayField('Object', 'SSOverlayPinHosts', [], $native['Actor']);
    $class->LoadedProperties[] = $field('Int', 'SSOverlayPinUsed');
    $class->LoadedProperties[] = $field('Bool', 'SSOverlayPinsReady');
    $class->LoadedProperties[] = $field('Object', 'SSOverlayPinHost', 'CPF_None', $native['Actor']);
    $arrayField('Object', 'SSOverlayBeaconEggs', [], $native['Actor']);
    $class->LoadedProperties[] = $field('Object', 'SSOverlayBeaconPoint', 'CPF_None', $native['Actor']);
    $structField = static function (string $name, string $struct, int $size) use ($asset, $templates, $native): object {
        $p = FilterField($templates['StructProperty'], $name);
        $p->Struct = $native[$struct];
        $p->ElementSize = $size;
        return $p;
    };

    $append = static function (string $name, array $locals, array $code) use ($asset, $class, $owner, $functionTemplate): int {
        $index = count($asset->Exports) + 1;
        $function = FilterFunction($functionTemplate, $index, $owner, $name, $locals, FilterCompileCode($code));
        foreach ($locals as $property) {
            if (str_contains($property->PropertyFlags, 'CPF_ReturnParm')) { $function->FunctionFlags .= ', FUNC_HasOutParms'; break; }
        }
        $asset->Exports[] = $function;
        $class->FuncMap[] = [$name, $index];
        array_unshift($class->Children, $index);
        $asset->NameMap[] = $name;
        return $index;
    };
    $markerOf = static fn(object $emitter): object => FilterContext($emitter, FilterVariable($native['MarkerEmitter'], 'Marker', true), FilterPointer($native['MarkerEmitter'], 'Marker'));
    $member = static fn(object $emitter, string $name): object => FilterExpr('StructMemberContext', ['StructMemberExpression' => FilterPointer($native['LocationMarkerData'], $name), 'StructExpression' => $markerOf($emitter)]);
    $setMember = static fn(object $emitter, string $name, object $v): object => FilterExpr('Let', ['Value' => FilterPointer($native['LocationMarkerData'], $name), 'Variable' => $member($emitter, $name), 'Expression' => $v]);

    // SSOverlayLandmarksRefresh(Hide): the game draws its own map icons over every pin and has
    // no draw order to change, so "Hide landmarks" hides every map marker the world shows
    // (Enclaves, Trials, Pillars, Monoliths, Great Pearls and the rest) and remembers which, so
    // they can be shown again exactly. The world is searched once, when the hiding starts, and
    // only while the pins' own emitters are hidden, so it never takes one of them. The icons
    // come back when the switch goes off and when the map closes: the list lives in this
    // widget, and nothing may stay hidden that a later widget could not put back.
    $arrayField('Object', 'SSOverlayLandmarks', [], $native['MarkerEmitter']);
    $class->LoadedProperties[] = $field('Bool', 'SSOverlayLandmarksHidden');
    $fn = count($asset->Exports) + 1;
    $l = static fn(string $n): object => FilterVariable($fn, $n);
    $let = static fn(string $n, object $v): object => FilterExpr('Let', ['Value' => FilterPointer($fn, $n), 'Variable' => $l($n), 'Expression' => $v]);
    $setVisible = static fn(bool $v): object => FilterExpr('LetBool', ['VariableExpression' => $member($l('Emitter'), 'VisibleOnMap'), 'AssignmentExpression' => FilterExpr($v ? 'True' : 'False')]);
    $landmarksHidden = static fn(bool $v): object => FilterExpr('LetBool', ['VariableExpression' => $s('SSOverlayLandmarksHidden'), 'AssignmentExpression' => FilterExpr($v ? 'True' : 'False')]);
    $landmarks = $append('SSOverlayLandmarksRefresh', [$field('Bool', 'Hide', 'CPF_Parm'), $field('Int', 'Index'), $field('Object', 'Other', 'CPF_None', $native['Actor']), $field('Object', 'Emitter', 'CPF_None', $native['MarkerEmitter'])], [
        $let('Index', $int(0)),
        $unless($l('Hide'), 'Show'),
        $unless($call('Not_PreBool', [$s('SSOverlayLandmarksHidden')]), 'Done'),
        $landmarksHidden(true),
        $call('GetAllActorsOfClass', [FilterExpr('Self'), FilterExpr('ObjectConst', ['Value' => $native['Actor']]), $s('SSOverlayPinHosts')]),
        ['label' => 'Loop'],
        $unless($call('Less_IntInt', [$l('Index'), $call('Array_Length', [$s('SSOverlayPinHosts')])]), 'Hidden'),
        $call('Array_Get', [$s('SSOverlayPinHosts'), $l('Index'), $l('Other')]),
        $unless($call('IsValid', [$l('Other')]), 'Next'),
        // The return beacon's pin is the player's own, not a landmark.
        $unless($call('NotEqual_ObjectObject', [$l('Other'), $s('SSOverlayBeaconPoint')]), 'Next'),
        $let('Emitter', FilterContext($l('Other'), FilterCall($native['GetComponentByClass'], [FilterExpr('ObjectConst', ['Value' => $native['MarkerEmitter']])], 'FinalFunction'), FilterPointer($fn, 'Emitter'))),
        $unless($call('IsValid', [$l('Emitter')]), 'Next'),
        $unless($member($l('Emitter'), 'VisibleOnMap'), 'Next'),
        $setVisible(false),
        $call('Array_Add', [$s('SSOverlayLandmarks'), $l('Emitter')]),
        ['label' => 'Next'], $let('Index', $call('Add_IntInt', [$l('Index'), $int(1)])), $jump('Loop'),
        ['label' => 'Hidden'], $call('Array_Clear', [$s('SSOverlayPinHosts')]), $jump('Done'),
        ['label' => 'Show'],
        $unless($s('SSOverlayLandmarksHidden'), 'Done'),
        ['label' => 'ShowLoop'],
        $unless($call('Less_IntInt', [$l('Index'), $call('Array_Length', [$s('SSOverlayLandmarks')])]), 'Shown'),
        $call('Array_Get', [$s('SSOverlayLandmarks'), $l('Index'), $l('Emitter')]),
        $unless($call('IsValid', [$l('Emitter')]), 'ShowNext'),
        $setVisible(true),
        ['label' => 'ShowNext'], $let('Index', $call('Add_IntInt', [$l('Index'), $int(1)])), $jump('ShowLoop'),
        ['label' => 'Shown'], $call('Array_Clear', [$s('SSOverlayLandmarks')]), $landmarksHidden(false),
        ['label' => 'Done'], ...FilterReturn(),
    ]);

    // SSOverlayRepaintLandmarks: the game's map draws from its own list of marker copies
    // (MapWidget.CurrentMarkers), rebuilt whenever a marker shows or hides, and while building
    // it folds markers that stand close together into one entry that can carry one marker's
    // name and another's icon. With pins on the map that gave landmarks a pin's icon at their
    // own size (an enclave drawn as a big Hidden Archway pin), or a pin's name. An entry made
    // from a landmark still names the landmark's actor, so every frame each such entry gets
    // its icon and name back from that actor's own marker. Pins name no actor and are left
    // alone, as are Great Pearls, whose entries name none either.
    $mapClass = OverlayImport($asset, 'LargeMapViewWidget', $game, '/Script/CoreUObject', 'Class');
    $fn = count($asset->Exports) + 1;
    $l = static fn(string $n): object => FilterVariable($fn, $n);
    $let = static fn(string $n, object $v): object => FilterExpr('Let', ['Value' => FilterPointer($fn, $n), 'Variable' => $l($n), 'Expression' => $v]);
    $map = static fn(): object => FilterVariable($mapClass, 'Map', true);
    $markers = static fn(): object => FilterContext($map(), FilterVariable($native['MapWidget'], 'CurrentMarkers', true), FilterPointer($native['MapWidget'], 'CurrentMarkers'));
    // The entry itself, not a copy of it: its fields are read and written in place.
    $entry = static fn(string $name): object => FilterExpr('StructMemberContext', ['StructMemberExpression' => FilterPointer($native['LocationMarkerData'], $name),
        'StructExpression' => FilterExpr('ArrayGetByRef', ['ArrayVariable' => $markers(), 'ArrayIndex' => $l('Index')])]);
    $restore = static fn(string $name): object => FilterExpr('Let', ['Value' => FilterPointer($native['LocationMarkerData'], $name), 'Variable' => $entry($name), 'Expression' => $member($l('Emitter'), $name)]);
    $repaint = $append('SSOverlayRepaintLandmarks', [$field('Int', 'Index'), $field('Object', 'Owner', 'CPF_None', $native['Actor']), $field('Object', 'Emitter', 'CPF_None', $native['MarkerEmitter'])], [
        $unless($call('IsValid', [$map()]), 'Done'),
        $let('Index', $int(0)),
        ['label' => 'Loop'],
        $unless($call('Less_IntInt', [$l('Index'), $call('Array_Length', [$markers()])]), 'Done'),
        $let('Owner', $entry('AssociatedActor')),
        $unless($call('IsValid', [$l('Owner')]), 'Next'),
        $let('Emitter', FilterContext($l('Owner'), FilterCall($native['GetComponentByClass'], [FilterExpr('ObjectConst', ['Value' => $native['MarkerEmitter']])], 'FinalFunction'), FilterPointer($fn, 'Emitter'))),
        $unless($call('IsValid', [$l('Emitter')]), 'Next'),
        $restore('mapTex'), $restore('MarkerName'),
        ['label' => 'Next'], $let('Index', $call('Add_IntInt', [$l('Index'), $int(1)])), $jump('Loop'),
        ['label' => 'Done'], ...FilterReturn(),
    ]);
    array_push($asset->NameMap, 'CurrentMarkers', 'AssociatedActor');

    // Roaming puzzles (radar_roaming.php) have no baked pin: the compass lists them, and each
    // full refresh copies its list and puts one pin per entry behind the baked ones. A pin at
    // or past $roamFirst is a roaming one: daily, with its type's name for a label.
    $roamFirst = count($pinData['x']);
    foreach (['X', 'Y', 'Z'] as $axis) { $arrayField('Float', 'SSOverlayRoam' . $axis, []); }
    foreach (['Id', 'Icon', 'Zone'] as $name) { $arrayField('Int', 'SSOverlayRoam' . $name, []); }
    $fn = count($asset->Exports) + 1;
    $roamFields = ['X', 'Y', 'Z', 'Id', 'Icon', 'Zone'];
    $roamRadar = static fn(string $name): object => FilterContext($s('SSOverlayRadarState'), FilterVariable($native['RadarClass'], $name, true), FilterPointer($native['RadarClass'], $name));
    $roamExtend = [];
    foreach (['X' => 'X', 'Y' => 'Y', 'Z' => 'Z', 'Puzzle' => 'Id', 'Icon' => 'Icon'] as $pinArray => $roamArray) {
        array_push($roamExtend, $call('Array_Resize', [$s('SSOverlayPin' . $pinArray), $int($roamFirst)]), $call('Array_Append', [$s('SSOverlayPin' . $pinArray), $s('SSOverlayRoam' . $roamArray)]));
    }
    // Read for every pin, and empty for a roaming one.
    foreach (['Slot', 'Label', 'Sight'] as $pinArray) {
        array_push($roamExtend, $call('Array_Resize', [$s('SSOverlayPin' . $pinArray), $int($roamFirst)]),
            $call('Array_Resize', [$s('SSOverlayPin' . $pinArray), $call('Add_IntInt', [$int($roamFirst), $call('Array_Length', [$s('SSOverlayRoamX')])])]));
    }
    // Called only right after SSOverlayHidePins, while no pin holds an emitter.
    $syncRoam = $append('SSOverlaySyncRoam', [], [
        $unless($call('IsValid', [$s('SSOverlayRadarState')]), 'None'),
        ...array_map(static fn(string $name): object => $setState('SSOverlayRoam' . $name, $roamRadar('SSRadarRoam' . $name)), $roamFields),
        $jump('Extend'),
        ['label' => 'None'], ...array_map(static fn(string $name): object => $call('Array_Clear', [$s('SSOverlayRoam' . $name)]), $roamFields),
        ['label' => 'Extend'], ...$roamExtend, ...FilterReturn(),
    ]);

    // SSOverlayHidePins: hide every used emitter and free them all.
    $fn = count($asset->Exports) + 1;
    $l = static fn(string $n): object => FilterVariable($fn, $n);
    $let = static fn(string $n, object $v): object => FilterExpr('Let', ['Value' => FilterPointer($fn, $n), 'Variable' => $l($n), 'Expression' => $v]);
    $hide = $append('SSOverlayHidePins', [$field('Int', 'Index'), $field('Int', 'Pin'), $field('Int', 'Zero'), $field('Object', 'Emitter', 'CPF_None', $native['MarkerEmitter'])], [
        $let('Zero', $int(0)), $let('Index', $int(0)), ['label' => 'Loop'],
        $unless($call('Less_IntInt', [$l('Index'), $s('SSOverlayPinUsed')]), 'Done'),
        $call('Array_Get', [$s('SSOverlayPinSlots'), $l('Index'), $l('Emitter')]),
        $unless($call('IsValid', [$l('Emitter')]), 'Freed'),
        FilterExpr('LetBool', ['VariableExpression' => $member($l('Emitter'), 'VisibleOnMap'), 'AssignmentExpression' => FilterExpr('False')]),
        ['label' => 'Freed'],
        // Array_Set reads its item through MostRecentPropertyAddress: pass plain locals only.
        $call('Array_Get', [$s('SSOverlayPinOwners'), $l('Index'), $l('Pin')]),
        $call('Array_Set', [$s('SSOverlayPinSlot'), $l('Pin'), $l('Zero'), FilterExpr('False')]),
        $let('Index', $call('Add_IntInt', [$l('Index'), $int(1)])), $jump('Loop'),
        ['label' => 'Done'], $call('Array_Clear', [$s('SSOverlayPinOwners')]), $setState('SSOverlayPinUsed', $int(0)),
        FilterCall($landmarks, [FilterVariable($owner, 'SSOverlayView_hideLandmarks', true)], 'LocalFinalFunction'),
        // A host that has gone (another level) is looked for again.
        $unless($call('Not_PreBool', [$call('IsValid', [$s('SSOverlayPinHost')])]), 'Hosted'),
        FilterExpr('LetBool', ['VariableExpression' => $s('SSOverlayPinsReady'), 'AssignmentExpression' => FilterExpr('False')]),
        ['label' => 'Hosted'], ...FilterReturn(),
    ]);

    // SSOverlayDropPins: the map has closed. Hide every pin and destroy the emitters; the next
    // refresh creates the ones it needs. Hidden landmarks are shown again. A component is destroyed through its owner, the host.
    $fn = count($asset->Exports) + 1;
    $l = static fn(string $n): object => FilterVariable($fn, $n);
    $let = static fn(string $n, object $v): object => FilterExpr('Let', ['Value' => FilterPointer($fn, $n), 'Variable' => $l($n), 'Expression' => $v]);
    $append('SSOverlayDropPins', [$field('Int', 'Index'), $field('Object', 'Emitter', 'CPF_None', $native['MarkerEmitter'])], [
        // The return beacon's hidden pearl goes with the map too.
        $unless($call('IsValid', [$s('SSOverlayBeaconPoint')]), 'NoBeacon'),
        FilterContext($s('SSOverlayBeaconPoint'), FilterCall($native['K2_DestroyActor'], [], 'FinalFunction'), FilterVoidPointer()),
        ['label' => 'NoBeacon'],
        $unless($call('Greater_IntInt', [$call('Array_Length', [$s('SSOverlayPinSlots')]), $int(0)]), 'Destroyed'),
        FilterCall($hide, [], 'LocalFinalFunction'),
        $let('Index', $int(0)), ['label' => 'Destroy'],
        $unless($call('Less_IntInt', [$l('Index'), $call('Array_Length', [$s('SSOverlayPinSlots')])]), 'Cleared'),
        $call('Array_Get', [$s('SSOverlayPinSlots'), $l('Index'), $l('Emitter')]),
        $unless($call('IsValid', [$l('Emitter')]), 'DestroyNext'),
        FilterContext($l('Emitter'), FilterCall($native['K2_DestroyComponent'], [$s('SSOverlayPinHost')], 'FinalFunction'), FilterVoidPointer()),
        ['label' => 'DestroyNext'], $let('Index', $call('Add_IntInt', [$l('Index'), $int(1)])), $jump('Destroy'),
        ['label' => 'Cleared'], $call('Array_Clear', [$s('SSOverlayPinSlots')]),
        ['label' => 'Destroyed'], FilterCall($landmarks, [FilterExpr('False')], 'LocalFinalFunction'), ...FilterReturn(),
    ]);

    // SSOverlayPinVisible: whether a pin shows, by its kind, progress, Pentad focus and availability.
    $fn = count($asset->Exports) + 1;
    $l = static fn(string $n): object => FilterVariable($fn, $n);
    $let = static fn(string $n, object $v): object => FilterExpr('Let', ['Value' => FilterPointer($fn, $n), 'Variable' => $l($n), 'Expression' => $v]);
    $get = static fn(string $array, string $local): object => $call('Array_Get', [$s('SSOverlayPin' . $array), $l('Pin'), $l($local)]);
    $return = static fn(object $v): object => FilterExpr('Return', ['ReturnExpression' => $v]);
    $visible = $append('SSOverlayPinVisible', [
        $field('Int', 'Pin', 'CPF_Parm'), $field('Bool', 'ReturnValue', 'CPF_Parm, CPF_OutParm, CPF_ReturnParm'),
        $field('Int', 'Source'), $field('Int', 'Site'), $field('Int', 'Puzzle'), $field('Int', 'Relic'), $field('Int', 'Zone'), $field('Int', 'FocusId'), $field('Int', 'Sight'),
    ], [
        // A roaming puzzle is daily, and listed only while unsolved. A ring's solve hides it at
        // once; a Skydrop has no ID to ask about and goes with the compass's next pass.
        $unless($call('GreaterEqual_IntInt', [$l('Pin'), $int($roamFirst)]), 'Baked'),
        $unless($s('SSOverlaySource_spawn'), 'Hidden'),
        $unless($call('IsValid', [$s('SSOverlayRadarState')]), 'Hidden'),
        $get('Puzzle', 'Puzzle'),
        $return($call('Not_PreBool', [$radar('SSRadarIsSolved', [$l('Puzzle')], $fn)])),
        ['label' => 'Baked'],
        $get('Source', 'Source'),
        // Random-spot sites show only while daily puzzles are on; a cluster's spots have no switch.
        $unless($call('EqualEqual_IntInt', [$l('Source'), $int(4)]), 'NotCluster'), $jump('Kind'),
        ['label' => 'NotCluster'],
        $unless($call('Less_IntInt', [$l('Source'), $int(3)]), 'Hidden'),
        $unless($call('EqualEqual_IntInt', [$l('Source'), $int(2)]), 'Kind'),
        $unless($s('SSOverlaySource_spawn'), 'Hidden'),
        ['label' => 'Kind'], $unless($call('IsValid', [$s('SSOverlayRadarState')]), 'NoRadar'),
        // A site shows only while the compass has seen a live puzzle standing on it.
        $get('Site', 'Site'),
        $unless($call('Greater_IntInt', [$l('Site'), $int(0)]), 'Puzzle'),
        $return($radar('SSRadarIsSiteLive', [$l('Site')], $fn)),
        ['label' => 'Puzzle'], $get('Puzzle', 'Puzzle'),
        $unless($call('Greater_IntInt', [$l('Puzzle'), $int(0)]), 'Visible'),
        $unless($call('Not_PreBool', [$radar('SSRadarIsSolved', [$l('Puzzle')], $fn)]), 'Hidden'),
        // A Sightseer shows at its photo, or, while its photo is held, alone where it is solved from.
        $get('Sight', 'Sight'),
        $unless($call('Greater_IntInt', [$l('Sight'), $int(0)]), 'Relics'),
        $let('Sight', $radar('SSRadarSightState', [$l('Puzzle')], $fn, 'Sight')),
        $unless($call('Greater_IntInt', [$l('Sight'), $int(0)]), 'Hidden'),
        $jump('Hub'),
        // A Pentad's relics show only while that Pentad is the one being solved.
        ['label' => 'Relics'], $get('Relic', 'Relic'),
        $unless($call('Greater_IntInt', [$l('Relic'), $int(0)]), 'Hub'),
        $let('FocusId', FilterContext($s('SSOverlayRadarState'), FilterVariable($native['RadarClass'], 'SSRadarFocusPuzzleId', true), FilterPointer($native['RadarClass'], 'SSRadarFocusPuzzleId'))),
        $unless($call('Greater_IntInt', [$l('FocusId'), $int(0)]), 'Hidden'),
        $return($radar('SSRadarIsPentadRelicVisible', [$l('Puzzle'), $l('Relic')], $fn)),
        // A daily (Hub) puzzle shows only while daily puzzles are on and the game has it out.
        ['label' => 'Hub'], $get('HubZone', 'Zone'),
        $unless($call('Greater_IntInt', [$l('Zone'), $int(0)]), 'Visible'),
        $unless($s('SSOverlaySource_spawn'), 'Hidden'),
        $return($radar('SSRadarIsPuzzleAvailable', [$l('Puzzle'), $l('Zone')], $fn)),
        // Without the compass nothing is known: sites, daily puzzles and relics hide, the rest show.
        ['label' => 'NoRadar'], $get('Site', 'Site'), $unless($call('Greater_IntInt', [$l('Site'), $int(0)]), 'NoRadarDaily'), $jump('Hidden'),
        ['label' => 'NoRadarDaily'], $get('HubZone', 'Zone'), $unless($call('Greater_IntInt', [$l('Zone'), $int(0)]), 'NoRadarRelic'), $jump('Hidden'),
        ['label' => 'NoRadarRelic'], $get('Relic', 'Relic'), $unless($call('Greater_IntInt', [$l('Relic'), $int(0)]), 'Visible'), $jump('Hidden'),
        ['label' => 'Visible'], $return(FilterExpr('True')),
        ['label' => 'Hidden'], $return(FilterExpr('False')), FilterExpr('EndOfScript'),
    ]);

    // SSOverlaySetPin: show or hide one pin, taking an emitter the first time it shows.
    $fn = count($asset->Exports) + 1;
    $l = static fn(string $n): object => FilterVariable($fn, $n);
    $let = static fn(string $n, object $v): object => FilterExpr('Let', ['Value' => FilterPointer($fn, $n), 'Variable' => $l($n), 'Expression' => $v]);
    $get = static fn(string $array, string $local): object => $call('Array_Get', [$s('SSOverlayPin' . $array), $l('Pin'), $l($local)]);
    $bool = static fn(bool $v): object => FilterExpr($v ? 'True' : 'False');
    $origin = static fn(): object => $call('Conv_VectorToTransform', [$call('MakeVector', [FilterExpr('FloatConst', ['Value' => 0.0]), FilterExpr('FloatConst', ['Value' => 0.0]), FilterExpr('FloatConst', ['Value' => 0.0])])]);
    $set = $append('SSOverlaySetPin', [
        $field('Int', 'Pin', 'CPF_Parm'), $field('Bool', 'Visible', 'CPF_Parm'),
        $field('Int', 'Slot'), $field('Int', 'Icon'), $field('Object', 'Emitter', 'CPF_None', $native['MarkerEmitter']),
        $field('Object', 'Texture', 'CPF_None', $native['Texture2D']),
        $field('Str', 'Label'), $field('Float', 'X'), $field('Float', 'Y'), $field('Float', 'Z'),
        $field('Int', 'Zone'), $field('Int', 'Site'), $field('Int', 'SiteIcon'), $field('Int', 'ReturnValue'), $field('Str', 'SiteName'),
        $field('Int', 'Sight'), $field('Int', 'Puzzle'),
    ], [
        $unless($call('BooleanAND', [$call('GreaterEqual_IntInt', [$l('Pin'), $int(0)]), $call('Less_IntInt', [$l('Pin'), $call('Array_Length', [$s('SSOverlayPinSlot')])])]), 'Done'),
        // The host actor is found once, the first time any pin is set.
        $unless($call('Not_PreBool', [$s('SSOverlayPinsReady')]), 'Ready'),
        FilterExpr('LetBool', ['VariableExpression' => $s('SSOverlayPinsReady'), 'AssignmentExpression' => FilterExpr('True')]),
        $call('GetAllActorsWithTag', [FilterExpr('Self'), FilterExpr('NameConst', ['Value' => OVERLAY_PIN_HOST]), $s('SSOverlayPinHosts')]),
        $unless($call('Greater_IntInt', [$call('Array_Length', [$s('SSOverlayPinHosts')]), $int(0)]), 'Ready'),
        $call('Array_Get', [$s('SSOverlayPinHosts'), $int(0), $s('SSOverlayPinHost')]),
        $call('Array_Clear', [$s('SSOverlayPinHosts')]),
        ['label' => 'Ready'],
        $get('Slot', 'Slot'),
        $unless($call('Greater_IntInt', [$l('Slot'), $int(0)]), 'Unplaced'),
        $call('Array_Get', [$s('SSOverlayPinSlots'), $call('Subtract_IntInt', [$l('Slot'), $int(1)]), $l('Emitter')]), $jump('Apply'),
        // A hidden pin without an emitter needs none; a shown one takes the next free emitter.
        ['label' => 'Unplaced'], $unless($l('Visible'), 'Done'),
        // With none free, one is created on the host: configured first, then registered, so the
        // game only ever sees it hidden, map-only, with its hover label on.
        $unless($call('GreaterEqual_IntInt', [$s('SSOverlayPinUsed'), $call('Array_Length', [$s('SSOverlayPinSlots')])]), 'HaveSlot'),
        $unless($call('IsValid', [$s('SSOverlayPinHost')]), 'Done'),
        $let('Emitter', FilterExpr('DynamicCast', ['ClassPtr' => $native['MarkerEmitter'], 'TargetExpression' => FilterContext($s('SSOverlayPinHost'),
            FilterCall($native['AddComponentByClass'], [FilterExpr('ObjectConst', ['Value' => $native['MarkerEmitter']]), $bool(false), $origin(), $bool(true)], 'FinalFunction'), FilterPointer($fn, 'Emitter'))])),
        $unless($call('IsValid', [$l('Emitter')]), 'Done'),
        ...array_map(static fn(array $f): object => FilterExpr('LetBool', ['VariableExpression' => $member($l('Emitter'), $f[0]), 'AssignmentExpression' => $bool($f[1])]),
            [['VisibleOnScreen', false], ['VisibleOnMap', false], ['DrawNameOnMap', false], ['HideCompletionIcon', true], ['ShowInfoPanel', true], ['SupportsFastTravel', false]]),
        $setMember($l('Emitter'), 'SizeMultiplier', FilterExpr('FloatConst', ['Value' => 0.6])),
        FilterContext($s('SSOverlayPinHost'), FilterCall($native['FinishAddComponent'], [$l('Emitter'), $bool(false), $origin()], 'FinalFunction'), FilterVoidPointer()),
        $call('Array_Add', [$s('SSOverlayPinSlots'), $l('Emitter')]),
        ['label' => 'HaveSlot'],
        $call('Array_Get', [$s('SSOverlayPinSlots'), $s('SSOverlayPinUsed'), $l('Emitter')]),
        $unless($call('IsValid', [$l('Emitter')]), 'Done'),
        $get('Icon', 'Icon'),
        // A roaming pin is daily: the teal rim, named by its type.
        $unless($call('GreaterEqual_IntInt', [$l('Pin'), $int($roamFirst)]), 'BakedPin'),
        $call('Array_Get', [$s('SSOverlayPinIconNames'), $l('Icon'), $l('SiteName')]),
        $let('Icon', $call('Add_IntInt', [$l('Icon'), $int($typeIcons)])), $jump('SiteDone'),
        ['label' => 'BakedPin'],
        // A daily (Hub) pin takes its type's teal-rim pin, any other the gold-rim one.
        $get('HubZone', 'Zone'),
        $unless($call('Greater_IntInt', [$l('Zone'), $int(0)]), 'StaticPin'),
        $let('Icon', $call('Add_IntInt', [$l('Icon'), $int($typeIcons)])), $jump('PinSet'),
        ['label' => 'StaticPin'], $let('Icon', $call('Add_IntInt', [$l('Icon'), $int(2 * $typeIcons)])),
        ['label' => 'PinSet'],
        // A random-spot site takes the teal-rim pin of the puzzle the compass found standing on it.
        $get('Site', 'Site'),
        $unless($call('Greater_IntInt', [$l('Site'), $int(0)]), 'SiteDone'),
        // A site is daily: until its type is known it wears the teal-rim "?".
        $let('Icon', $call('Add_IntInt', [$l('Icon'), $int(-$typeIcons)])),
        $unless($call('IsValid', [$s('SSOverlayRadarState')]), 'SiteDone'),
        $let('SiteIcon', $radar('SSRadarSiteIcon', [$l('Site')], $fn)),
        $unless($call('GreaterEqual_IntInt', [$l('SiteIcon'), $int(0)]), 'SiteDone'),
        $let('Icon', $call('Add_IntInt', [$l('SiteIcon'), $int($typeIcons)])),
        $call('Array_Get', [$s('SSOverlayPinIconNames'), $l('SiteIcon'), $l('SiteName')]),
        ['label' => 'SiteDone'],
        $unless($call('BooleanAND', [$call('GreaterEqual_IntInt', [$l('Icon'), $int(0)]), $call('Less_IntInt', [$l('Icon'), $call('Array_Length', [$s('SSOverlayPinIcons')])])]), 'Labelled'),
        $call('Array_Get', [$s('SSOverlayPinIcons'), $l('Icon'), $l('Texture')]),
        $setMember($l('Emitter'), 'mapTex', $l('Texture')),
        ['label' => 'Labelled'], $get('Label', 'Label'),
        $unless($call('Greater_IntInt', [$call('Len', [$l('SiteName')]), $int(0)]), 'Named'), $let('Label', $l('SiteName')), ['label' => 'Named'],
        $get('X', 'X'), $get('Y', 'Y'), $get('Z', 'Z'),
        // A Sightseer's pin stands where the compass last saw its photo; with the photo held, where
        // it is solved from, and says so.
        $get('Sight', 'Sight'),
        $unless($call('Greater_IntInt', [$l('Sight'), $int(0)]), 'Placed'),
        $unless($call('IsValid', [$s('SSOverlayRadarState')]), 'Placed'),
        $get('Puzzle', 'Puzzle'),
        ...array_map(static fn(int $axis, string $name): object => $let($name, $radar('SSRadarSightCoord', [$l('Puzzle'), $int($axis), $l($name)], $fn, $name)), [0, 1, 2], ['X', 'Y', 'Z']),
        $let('Sight', $radar('SSRadarSightState', [$l('Puzzle')], $fn, 'Sight')),
        $unless($call('EqualEqual_IntInt', [$l('Sight'), $int(2)]), 'Placed'),
        $let('Label', FilterExpr('StringConst', ['Value' => OVERLAY_SIGHT_HELD_NAME])),
        ['label' => 'Placed'],
        $setMember($l('Emitter'), 'MarkerName', $call('Conv_StringToText', [$l('Label')])),
        $setMember($l('Emitter'), 'MapWorldPositionOffset', $call('MakeVector', [$l('X'), $l('Y'), $l('Z')])),
        $call('Array_Add', [$s('SSOverlayPinOwners'), $l('Pin')]),
        $setState('SSOverlayPinUsed', $call('Add_IntInt', [$s('SSOverlayPinUsed'), $int(1)])),
        $let('Slot', $s('SSOverlayPinUsed')),
        $call('Array_Set', [$s('SSOverlayPinSlot'), $l('Pin'), $l('Slot'), FilterExpr('False')]),
        ['label' => 'Apply'],
        FilterExpr('LetBool', ['VariableExpression' => $member($l('Emitter'), 'VisibleOnMap'), 'AssignmentExpression' => $l('Visible')]),
        ['label' => 'Done'], ...FilterReturn(),
    ]);

    // The return beacon. The game keeps the player's one beacon as a PersonalTeleportEgg actor
    // with no map marker, and its map only fast travels to a marker that belongs to one of its
    // own travel points (a hold on any other marker crashes the game). So while the map is open
    // and a beacon is out, the map keeps one hidden, silent Great Pearl (BP_Core) whose arrival
    // spot is the beacon, and shows that pearl's own marker as the beacon's pin. The game then
    // does the travel itself. A pearl arrives the player at a spot away from its centre, so the
    // pearl stands that far from the beacon, while its pin is put on the beacon itself.
    // The map keeps a list of the markers it has seen, and a marker that goes away while the map
    // is open crashes it: the pearl is only ever moved or hidden here, and destroyed (with the
    // pin emitters, in SSOverlayDropPins) once the map has closed.
    $fn = count($asset->Exports) + 1;
    $l = static fn(string $n): object => FilterVariable($fn, $n);
    $let = static fn(string $n, object $v): object => FilterExpr('Let', ['Value' => FilterPointer($fn, $n), 'Variable' => $l($n), 'Expression' => $v]);
    $float = static fn(float $v): object => FilterExpr('FloatConst', ['Value' => $v]);
    $on = static fn(object $object, string $method, array $args = [], ?object $result = null): object =>
        FilterContext($object, FilterCall($native[$method], $args, 'FinalFunction'), $result ?? FilterVoidPointer());
    $point = static fn(): object => $s('SSOverlayBeaconPoint');
    $pointEmitter = static fn(): object => $let('Emitter', FilterContext($point(), FilterVariable($native['GoddessBeacon'], 'MarkerEmitter', true), FilterPointer($native['GoddessBeacon'], 'MarkerEmitter')));
    $beacon = $append('SSOverlayBeacon', [
        $field('Object', 'Egg', 'CPF_None', $native['Actor']), $field('Object', 'Sound', 'CPF_None', $native['ActorComponent']),
        $field('Object', 'Emitter', 'CPF_None', $native['MarkerEmitter']),
        $structField('Target', 'Vector', 12), $structField('Arrival', 'Vector', 12), $structField('Centre', 'Vector', 12), $structField('Reach', 'Vector', 12),
    ], [
        $call('GetAllActorsOfClass', [FilterExpr('Self'), FilterExpr('ObjectConst', ['Value' => $native['PersonalTeleportEgg']]), $s('SSOverlayBeaconEggs')]),
        $unless($call('Greater_IntInt', [$call('Array_Length', [$s('SSOverlayBeaconEggs')]), $int(0)]), 'Gone'),
        $call('Array_Get', [$s('SSOverlayBeaconEggs'), $int(0), $l('Egg')]),
        $call('Array_Clear', [$s('SSOverlayBeaconEggs')]),
        $unless($call('IsValid', [$l('Egg')]), 'Gone'),
        $unless($call('Not_PreBool', [$call('IsValid', [$point()])]), 'Place'),
        $setState('SSOverlayBeaconPoint', $call('BeginDeferredActorSpawnFromClass', [FilterExpr('Self'), FilterExpr('ObjectConst', ['Value' => $pearlClass]), $origin(),
            FilterExpr('ByteConst', ['Value' => 1]), FilterExpr('NoObject')])),
        $unless($call('IsValid', [$point()]), 'Done'),
        $call('FinishSpawningActor', [$point(), $origin()]),
        // Nothing of the pearl is seen, heard or touched: only its marker is used.
        $on($point(), 'SetActorHiddenInGame', [$bool(true)]),
        $on($point(), 'SetActorEnableCollision', [$bool(false)]),
        $let('Sound', $on($point(), 'GetComponentByClass', [FilterExpr('ObjectConst', ['Value' => $native['ChildActorComponent']])], FilterPointer($fn, 'Sound'))),
        $unless($call('IsValid', [$l('Sound')]), 'Silent'),
        $on($l('Sound'), 'K2_DestroyComponent', [$point()]),
        ['label' => 'Silent'],
        $pointEmitter(),
        $unless($call('IsValid', [$l('Emitter')]), 'Done'),
        // A pearl's marker already is a travel point shown in every zone; only its look changes.
        $setMember($l('Emitter'), 'SizeMultiplier', $float(1.0)),
        $setMember($l('Emitter'), 'mapTex', FilterExpr('ObjectConst', ['Value' => $beaconIcon])),
        $setMember($l('Emitter'), 'MarkerName', $call('Conv_StringToText', [FilterExpr('StringConst', ['Value' => OVERLAY_BEACON_NAME])])),
        ['label' => 'Place'],
        // Reach is how far from its centre the pearl arrives the player. The pearl moves so that
        // spot is a little above the beacon (the player lands on the ground rather than in it).
        $let('Centre', $on($point(), 'K2_GetActorLocation', [], FilterPointer($fn, 'Centre'))),
        $let('Arrival', FilterContext($point(), FilterExpr('VirtualFunction', ['VirtualFunctionName' => 'BP_GetDestination', 'Parameters' => []]), FilterPointer($fn, 'Arrival'))),
        $let('Reach', $call('Subtract_VectorVector', [$l('Arrival'), $l('Centre')])),
        $let('Target', $on($l('Egg'), 'K2_GetActorLocation', [], FilterPointer($fn, 'Target'))),
        $on($point(), 'K2_TeleportTo', [
            $call('Subtract_VectorVector', [$call('Add_VectorVector', [$l('Target'), $call('MakeVector', [$float(0.0), $float(0.0), $float(100.0)])]), $l('Reach')]),
            $call('MakeRotator', [$float(0.0), $float(0.0), $float(0.0)])]),
        $pointEmitter(),
        $unless($call('IsValid', [$l('Emitter')]), 'Done'),
        // A marker keeps the position its actor had when it registered, so the pin is given the
        // beacon's position outright.
        $setMember($l('Emitter'), 'position', $l('Target')),
        FilterExpr('LetBool', ['VariableExpression' => $member($l('Emitter'), 'VisibleOnMap'), 'AssignmentExpression' => $bool(true)]),
        $jump('Done'),
        // No beacon out: the pearl, if the map has one, keeps its pin hidden.
        ['label' => 'Gone'], $unless($call('IsValid', [$point()]), 'Done'),
        $pointEmitter(),
        $unless($call('IsValid', [$l('Emitter')]), 'Done'),
        FilterExpr('LetBool', ['VariableExpression' => $member($l('Emitter'), 'VisibleOnMap'), 'AssignmentExpression' => $bool(false)]),
        ['label' => 'Done'], ...FilterReturn(),
    ]);
    $asset->NameMap = array_merge($asset->NameMap, [OVERLAY_PIN_HOST, 'MapWorldPositionOffset', 'Marker', 'VisibleOnMap', 'mapTex', 'MarkerName',
        'Array_Add', 'Array_Set', 'MakeVector', 'SSRadarIsSiteLive', 'SSRadarSiteIcon', 'SSRadarIsSolved', 'SSRadarIsPentadRelicVisible', 'SSRadarIsPuzzleAvailable', 'SSRadarFocusPuzzleId', 'SSRadarSightState', 'SSRadarSightCoord',
        'Array_Resize', 'Array_Append', ...array_map(static fn(string $name): string => 'SSRadarRoam' . $name, $roamFields)]);
    return ['SetPin' => $set, 'HidePins' => $hide, 'PinVisible' => $visible, 'Beacon' => $beacon, 'SyncRoam' => $syncRoam, 'RoamFirst' => $roamFirst, 'RepaintLandmarks' => $repaint];
}
