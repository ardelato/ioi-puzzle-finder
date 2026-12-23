<?php

declare(strict_types=1);

require_once __DIR__ . '/paths.php';

require_once dirname(__DIR__) . '/filter_widget.php';

function CheckFilter(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

function RunFilterCli(array $arguments): array
{
    $pipes = [];
    $process = proc_open(array_merge([PHP_BINARY, dirname(__DIR__) . '/filter_widget.php'], $arguments),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    CheckFilter(is_resource($process), 'Cannot start filter CLI.');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($process), $stdout, $stderr];
}

$directory = __DIR__ . '/.filter-test-' . bin2hex(random_bytes(5));
mkdir($directory);
try {
    $input = $directory . '/base.json';
    $snapshot = $directory . '/markers.json';
    $output = $directory . '/widget.json';
    $manifest = $directory . '/manifest.json';
    copy(OverlayTestDataPath('BaseJsons/WBP_LargeMap.json'), $input);
    file_put_contents($snapshot, json_encode((object)[
        // One cluster spot, so the cluster rows, switch and pin rule are generated against real data.
        'schemaVersion' => 2, 'spawnSites' => (object)['site-cccccccccccccccc' => (object)['siteId' => 'site-cccccccccccccccc', 'ptype' => 'spawnSite', 'iconKey' => 'spawnSite', 'group' => 'spawn',
            'cluster' => 'clusterMyopia', 'label' => 'Myopia cluster spot', 'zoneIndex' => 6, 'allowedTypes' => ['clusterMyopia'], 'geometry' => 'point', 'x' => 1.0, 'y' => 2.0, 'z' => 3.0,
            'locations' => [(object)['index' => 0, 'role' => 'possibleSpawn', 'label' => '', 'x' => 1.0, 'y' => 2.0, 'z' => 3.0]]]],
        'clusterPuzzles' => (object)['26' => (object)['pid' => 26, 'ptype' => 'clusterMyopia', 'pool' => 'myopia', 'zoneIndex' => 6]], 'markers' => (object)array_map(static fn(array $m): object => (object)[
            'pid' => $m[0], 'ptype' => $m[1], 'iconKey' => $m[1], 'group' => $m[2], 'label' => GetOverlayTypes()[$m[1]]['name'] . ' #' . $m[0], 'geometry' => 'point',
            'x' => 100.0 * $m[0], 'y' => 0.0, 'z' => 0.0, 'locations' => [(object)['index' => 0, 'role' => 'anchor', 'label' => '', 'x' => 100.0 * $m[0], 'y' => 0.0, 'z' => 0.0]]],
            ['100' => [100, 'hiddenRing', 'static'], '200' => [200, 'matchbox', 'static']]),
        'counts' => (object)['static' => (object)['remaining' => 3], 'hub' => (object)['remaining' => 5, 'unlocated' => 2], 'spawn' => (object)['sites' => 4]],
    ], JSON_THROW_ON_ERROR));
    $inputBytes = file_get_contents($input);
    $snapshotBytes = file_get_contents($snapshot);
    $arguments = ['--base-widget', $input, '--markers', $snapshot, '--output', $output];
    foreach ([$input, $snapshot, $output, $directory . '/./widget.json'] as $collision) {
        file_put_contents($output, 'previous widget');
        [$code, $stdout, $stderr] = RunFilterCli([...$arguments, '--manifest', $collision]);
        CheckFilter($code !== 0, 'CLI accepted a manifest/input-or-output alias.');
        CheckFilter(file_get_contents($input) === $inputBytes && file_get_contents($snapshot) === $snapshotBytes, 'Rejected manifest alias changed an input.');
        CheckFilter(file_get_contents($output) === 'previous widget', 'Rejected manifest alias changed existing output.');
    }
    if (PHP_OS_FAMILY === 'Windows') {
        [$code] = RunFilterCli([...$arguments, '--manifest', strtoupper($snapshot)]);
        CheckFilter($code !== 0 && file_get_contents($snapshot) === $snapshotBytes, 'Windows case alias was not rejected.');
    }
    [$code] = RunFilterCli([...$arguments, '--output', $output]);
    CheckFilter($code !== 0 && file_get_contents($output) === 'previous widget', 'Repeated option was accepted or changed output.');
    [$code] = RunFilterCli([...$arguments, '--manifest', $directory . '/missing/manifest.json']);
    CheckFilter($code !== 0 && file_get_contents($output) === 'previous widget', 'Missing manifest parent changed existing output.');
    [$code] = RunFilterCli([...$arguments, '--manifest', $directory]);
    CheckFilter($code !== 0 && file_get_contents($output) === 'previous widget', 'A directory manifest target was accepted.');

    [$code, $stdout, $stderr] = RunFilterCli([...$arguments, '--manifest', $manifest]);
    CheckFilter($code === 0 && $stderr === '', "Valid filter CLI failed: $stdout $stderr");
    $generated = json_decode(file_get_contents($output), false, 512, JSON_THROW_ON_ERROR);
    $details = json_decode(file_get_contents($manifest), false, 512, JSON_THROW_ON_ERROR);
    $generatedText = file_get_contents($output);
    CheckFilter(str_contains($generatedText, 'SSRadarIsSiteLive') && str_contains($generatedText, 'Show daily puzzles') && !str_contains($generatedText, 'Show possible sites'), 'Map site markers must ask the radar whether a random-spot puzzle stands on them.');
    CheckFilter(count($details->functionNames) === 115 && count($details->checkboxNames) === 84, 'Filter manifest lost functions or controls.');
    // The return beacon: a hidden Great Pearl whose own marker is the beacon's pin.
    $generatedExports = array_column($generated->Exports, null, 'ObjectName');
    $generatedImport = static function (string $name) use ($generated): ?object {
        foreach ($generated->Imports as $import) { if ($import->ObjectName === $name) { return $import; } }
        return null;
    };
    CheckFilter($details->returnBeacon->function === 'SSOverlayBeacon' && isset($generatedExports['SSOverlayBeacon']) && $generatedImport('PersonalTeleportEgg') !== null
        && $generatedImport('BP_Core_C')?->ClassName === 'BlueprintGeneratedClass' && $generatedImport('SSBeacon0')?->ClassName === 'Texture2D', 'The map must find the return beacon and give it a travel point and its own icon.');
    $beaconCode = json_encode($generatedExports['SSOverlayBeacon']->ScriptBytecode, JSON_THROW_ON_ERROR);
    foreach (['position', 'mapTex', 'MarkerName', 'VisibleOnMap'] as $member) {
        CheckFilter(str_contains($beaconCode, '"Path":["' . $member . '"]'), "The beacon pin must set {$member}.");
    }
    CheckFilter(str_contains($beaconCode, '"VirtualFunctionName":"BP_GetDestination"') && str_contains($beaconCode, '"Value":"Return Beacon"'), 'The travel point must arrive at the beacon and carry its name.');
    $nameOfCall = static fn(object $call): string => $generated->Imports[-1 - $call->StackNode]->ObjectName;
    $callsIn = static function (array $code) use ($nameOfCall): array {
        $names = [];
        $walk = static function (mixed $value) use (&$walk, &$names, $nameOfCall): void {
            if (is_object($value)) {
                if (isset($value->StackNode) && is_int($value->StackNode) && $value->StackNode < 0) { $names[] = $nameOfCall($value); }
                foreach ((array)$value as $child) { $walk($child); }
            } elseif (is_array($value)) { foreach ($value as $child) { $walk($child); } }
        };
        $walk($code);
        return $names;
    };
    // A marker that goes away while the map is open crashes the game.
    CheckFilter(!in_array('K2_DestroyActor', $callsIn($generatedExports['SSOverlayBeacon']->ScriptBytecode), true)
        && in_array('K2_DestroyActor', $callsIn($generatedExports['SSOverlayDropPins']->ScriptBytecode), true), 'The travel point may only be destroyed once the map has closed.');
    $legendBeacon = array_column($generatedExports['SSOverlayLegendBeacon']->Data ?? [], null, 'Name');
    CheckFilter(($legendBeacon['IconName']->CultureInvariantString ?? '') === 'RETURN BEACON (FAST TRAVEL)' && $generated->Imports[-1 - $legendBeacon['IconTexture']->Value]->ObjectName === 'SSBeacon0', 'The Legend must name the return beacon pin.');
    CheckFilter($details->liveProgressFunction === 'SSOverlayRefreshProgress' && $details->liveProgressBudget === 64 && $details->liveProgressIntervalSeconds === 0.25, 'Live map progress must use bounded selected-type checks.');
    CheckFilter($details->initializationFunction === 'OnInitialized' && in_array('OnInitialized', $details->functionNames, true), 'Fresh widgets must reconcile marker visibility with their displayed defaults.');
    CheckFilter($details->selectionMode === 'any-or-none' && $details->selectionMask === 'SSRadarSelectedMask' && $details->buttonNames === ['SSOverlayButtonAll', 'SSOverlayButtonNone', 'SSOverlayRadarRange0', 'SSOverlayRadarRange1', 'SSOverlayRadarRange2', 'SSOverlayRadarRange3', 'SSOverlayRadarSize0', 'SSOverlayRadarSize1', 'SSOverlayRadarSize2', 'SSOverlayKeysReset'] && in_array('SSOverlayTypesAll', $details->functionNames, true), 'Selector must provide multi-type selection, tick-all, clearing and radar view controls.');
    // A Sightseer's pin asks the compass whether it shows and where: at its photo, or at its solve spot while the photo is held.
    $pinCode = static fn(string $fn): string => json_encode($generatedExports[$fn]->ScriptBytecode, JSON_THROW_ON_ERROR);
    CheckFilter(str_contains($pinCode('SSOverlayPinVisible'), '"VirtualFunctionName":"SSRadarSightState"') && str_contains($pinCode('SSOverlayPinVisible'), '"SSOverlayPinSight"'),
        'A Sightseer pin\'s visibility must come from the compass\'s Sightseer state.');
    CheckFilter(substr_count($pinCode('SSOverlaySetPin'), '"VirtualFunctionName":"SSRadarSightCoord"') === 3 && str_contains($pinCode('SSOverlaySetPin'), '"Value":"' . OVERLAY_SIGHT_HELD_NAME . '"'),
        'A Sightseer pin must take its three coordinates from the compass and name the solve spot while its photo is held.');
    AssertNoContextCallArguments($generated, 'Map widget');
    $exports = array_column($generated->Exports, null, 'ObjectName');
    foreach ($details->typeBits as $type => $bit) {
        CheckFilter($bit === OverlayTypeBit($type), 'Map selection bits must match the shared catalog order.');
        $handler = json_encode($exports['SSOverlayChanged_type_' . $type]->ScriptBytecode, JSON_THROW_ON_ERROR);
        CheckFilter(!str_contains($handler, '"StackNode":' . (array_search($exports['SSOverlayClearTypes'], $generated->Exports, true) + 1) . ','), 'Selecting a type must not clear the other selected types.');
    }
    // Category rows: every type sits under at least one, a repeated type has a row in each, and
    // all of a type's rows share its handler and are redrawn from its one switch.
    $functionIndex = static fn(string $name): int => array_search($exports[$name], $generated->Exports, true) + 1;
    $rowBindings = [];
    foreach ($exports['ComponentDelegateBinding_0']->Data[0]->Value as $binding) {
        $values = array_column($binding->Value, 'Value', 'Name');
        $rowBindings[$values['ComponentPropertyName']] = $values['FunctionNameToBind'];
    }
    $syncChecks = json_encode($exports['SSOverlaySyncTypeChecks']->ScriptBytecode, JSON_THROW_ON_ERROR);
    $zoneRows = json_encode($exports['SSOverlayRefreshZone']->ScriptBytecode, JSON_THROW_ON_ERROR);
    $categoryCounts = json_encode($exports['SSOverlayRefreshCounts']->ScriptBytecode, JSON_THROW_ON_ERROR);
    $categories = (array)$details->categories;
    CheckFilter(array_column($categories, 'name') === ['Wall Slabs', 'Floor Slabs', 'Perspective', 'Environment', 'Spherical', 'Hidden Objects', 'Shiny', 'Interaction', 'Airborne', 'Movement',
        'Enigmatic', 'Discreet', 'Covert', 'Unspecified', 'Cubic', 'Puzzle Box', 'Clusters', 'Other'], 'The Puzzles tab must list the players\' categories, then Clusters, then Other.');
    CheckFilter($categories['cluster']->types === array_keys(GetOverlayClusters()), 'The Clusters category must hold the five clusters and nothing else.');
    $listed = [];
    foreach ($categories as $categoryKey => $category) {
        $box = 'SSOverlayCat_' . $categoryKey;
        CheckFilter(isset($exports[$box], $exports[$box . '_Arrow'], $exports[$box . '_Count']) && ($rowBindings[$box] ?? null) === 'SSOverlayCatChanged_' . $categoryKey
            && ($rowBindings[$box . '_Arrow'] ?? null) === 'SSOverlayCatToggle_' . $categoryKey, 'Every category needs a tick, an arrow and a count.');
        CheckFilter(count(array_column($exports[$box]->Data, null, 'Name')['WidgetStyle']->Value) === 9, 'A category tick must have a look for partly ticked.');
        $handler = json_encode($exports['SSOverlayCatChanged_' . $categoryKey]->ScriptBytecode, JSON_THROW_ON_ERROR);
        $toggle = json_encode($exports['SSOverlayCatToggle_' . $categoryKey]->ScriptBytecode, JSON_THROW_ON_ERROR);
        CheckFilter(str_contains($handler, '"StackNode":' . $functionIndex('SSOverlaySyncTypeChecks') . ',') && str_contains($handler, '"StackNode":' . $functionIndex('SSOverlayRefresh') . ',')
            && !str_contains($handler, '"StackNode":' . $functionIndex('SSOverlayClearTypes') . ','), 'A category tick must set its types, redraw the ticks and refresh, leaving other types alone.');
        CheckFilter(str_contains($toggle, '"Path":["' . $box . '_IsOpen"]') && str_contains($toggle, '"StackNode":' . $functionIndex('SSOverlayRefreshZone') . ','), 'A category arrow must open or close it and redraw the rows.');
        CheckFilter(str_contains($syncChecks, '"Path":["' . $box . '"]') && str_contains($zoneRows, '"Path":["' . $box . '_Line"]') && str_contains($zoneRows, '"Path":["' . $box . '_IsOpen"]')
            && str_contains($categoryCounts, '"Path":["' . $box . '_Count"]'), 'Category rows must follow their types, the zone and their open state.');
        foreach ($category->types as $type) {
            CheckFilter(str_contains($handler, '"Path":["SSOverlayType_' . $type . '"]'), 'A category tick must set each of its types.');
            $row = isset($listed[$type]) ? $type . '_in_' . $categoryKey : $type;
            $listed[$type][] = $row;
            CheckFilter(isset($exports['SSOverlayCheck_type_' . $row . '_Icon'], $exports['SSOverlayCount_' . $row]) && ($rowBindings['SSOverlayCheck_type_' . $row] ?? null) === 'SSOverlayChanged_type_' . $type,
                'A type must have a row under each of its categories, all sharing its handler.');
            CheckFilter(str_contains($syncChecks, '"Path":["SSOverlayCheck_type_' . $row . '"]') && str_contains($zoneRows, '"Path":["SSOverlayCheck_type_' . $row . '_Line"]')
                && str_contains($categoryCounts, '"Path":["SSOverlayCount_' . $row . '"]'), 'Every row of a type must show its tick, follow the zone and show its count.');
        }
    }
    // The header arrow opens or shuts every category at once and never touches a tick.
    $catsToggle = json_encode($exports['SSOverlayCatsToggle']->ScriptBytecode, JSON_THROW_ON_ERROR);
    CheckFilter(($rowBindings['SSOverlayCatsArrow'] ?? null) === 'SSOverlayCatsToggle' && str_contains($catsToggle, '"Path":["SSOverlayCatsAnyOpen"]')
        && str_contains($catsToggle, '"StackNode":' . $functionIndex('SSOverlayRefreshZone') . ',') && !str_contains($catsToggle, 'SSOverlayType_')
        && !str_contains($catsToggle, '"StackNode":' . $functionIndex('SSOverlaySyncTypeChecks') . ','), 'The header arrow must open or shut the categories, redraw the rows and leave ticks alone.');
    foreach (array_keys($categories) as $categoryKey) {
        CheckFilter(substr_count($catsToggle, '"Path":["SSOverlayCat_' . $categoryKey . '_IsOpen"]') === 2, 'The header arrow must open and shut every category.');
    }
    CheckFilter(str_contains($zoneRows, '"Path":["SSOverlayCatsAnyOpen"]') && str_contains($zoneRows, '"Path":["SSOverlayCatsArrow_Open"]') && str_contains($zoneRows, '"Path":["SSOverlayCatsArrow_Shut"]'),
        'The header arrow must point down while a listed category is open.');
    $listedKeys = array_keys($listed);
    $typeKeys = $details->typeKeys;
    sort($listedKeys);
    sort($typeKeys);
    CheckFilter($listedKeys === $typeKeys && count($listed['followTheShiny']) === 5 && $listed['levelRestrictionVolume'] === ['levelRestrictionVolume'], 'Every type must be listed, repeated where categories overlap.');
    foreach (['SSOverlayTypesAll' => 'SSOverlayTickTypes', 'SSOverlayTypesNone' => 'SSOverlayClearTypes'] as $action => $setter) {
        CheckFilter(str_contains(json_encode($exports[$action]->ScriptBytecode, JSON_THROW_ON_ERROR), '"StackNode":' . $functionIndex($setter) . ',')
            && str_contains(json_encode($exports[$setter]->ScriptBytecode, JSON_THROW_ON_ERROR), '"StackNode":' . $functionIndex('SSOverlaySyncTypeChecks') . ','), 'All and Clear must set every type and redraw the ticks.');
    }
    foreach (['SSOverlayTickTypes', 'SSOverlayClearTypes'] as $setter) {
        $setterCode = json_encode($exports[$setter]->ScriptBytecode, JSON_THROW_ON_ERROR);
        CheckFilter(str_contains($setterCode, '"Path":["SSOverlaySearch"]') && str_contains($setterCode, '"Value":"Airborne"') && str_contains($setterCode, '"Value":"Matchbox"'),
            'All and Clear must act only on the types the search leaves.');
    }
    foreach (['SSOverlayButtonAll', 'SSOverlayButtonNone'] as $button) {
        CheckFilter((array_column($exports[$button]->Data, null, 'Name')['WidgetStyle']->StructType ?? null) === 'ButtonStyle', 'All and Clear must be framed buttons.');
    }
    CheckFilter(($rowBindings['SSOverlayButtonAll'] ?? null) === 'SSOverlayTypesAll' && str_contains(json_encode($exports['OnInitialized']->ScriptBytecode, JSON_THROW_ON_ERROR), '"StackNode":' . $functionIndex('SSOverlaySyncTypeChecks') . ','),
        'The All button must be bound, and a fresh map must draw saved ticks.');
    $zoneIndex = array_search($exports['SSOverlayRefreshZone'], $generated->Exports, true) + 1;
    foreach (['Tick', 'OnInitialized'] as $caller) {
        CheckFilter(str_contains(json_encode($exports[$caller]->ScriptBytecode, JSON_THROW_ON_ERROR), '"StackNode":' . $zoneIndex . ','), $caller . ' must follow the map selected zone.');
    }
    $zoneBytecode = json_encode($exports['SSOverlayRefreshZone']->ScriptBytecode, JSON_THROW_ON_ERROR);
    CheckFilter(str_contains($zoneBytecode, '"Path":["NameEnum"]') && str_contains($zoneBytecode, '"Path":["Map"]'), 'Zone must come from the native map selection.');
    // Every local a map function's bytecode names must be one of that function's properties.
    foreach ($generated->Exports as $n => $export) {
        if (!str_contains($export->{'$type'} ?? '', 'FunctionExport')) { continue; }
        $own = array_flip(array_column($export->LoadedProperties ?? [], 'Name'));
        $missing = [];
        $scan = static function (mixed $value) use (&$scan, &$missing, $own, $n): void {
            if (is_object($value)) {
                if (($value->{'$type'} ?? '') === 'UAssetAPI.Kismet.Bytecode.KismetPropertyPointer, UAssetAPI' && ($value->New->ResolvedOwner ?? null) === $n + 1) {
                    foreach ($value->New->Path as $name) { if (!isset($own[$name])) { $missing[] = $name; } }
                }
                foreach ((array)$value as $child) { $scan($child); }
            } elseif (is_array($value)) { foreach ($value as $child) { $scan($child); } }
        };
        $scan($export->ScriptBytecode ?? []);
        CheckFilter($missing === [], $export->ObjectName . ' references missing locals: ' . implode(', ', array_unique($missing)));
    }
    // Pins are data: the refresh walks the selected types' pin groups, never the world.
    $refreshCalls = [];
    $walk = static function (mixed $value) use (&$walk, &$refreshCalls, $generated): void {
        if (is_object($value)) {
            if (isset($value->StackNode) && is_int($value->StackNode)) { $refreshCalls[] = $value->StackNode < 0 ? $generated->Imports[-1 - $value->StackNode]->ObjectName : ($generated->Exports[$value->StackNode - 1]->ObjectName ?? ''); }
            foreach ((array)$value as $child) { $walk($child); }
        } elseif (is_array($value)) { foreach ($value as $child) { $walk($child); } }
    };
    $walk($exports['SSOverlayRefresh']->ScriptBytecode);
    CheckFilter(!in_array('GetAllActorsWithTag', $refreshCalls, true) && in_array('SSOverlaySetPin', $refreshCalls, true) && in_array('SSOverlayPinVisible', $refreshCalls, true) && in_array('SSOverlayHidePins', $refreshCalls, true),
        'Map refresh must walk pin data and show pins through the map\'s emitters, without world searches.');
    // Emitters exist only while the map is open: created as pins need them, destroyed on close.
    $setPin = json_encode($exports['SSOverlaySetPin']->ScriptBytecode, JSON_THROW_ON_ERROR);
    $dropPins = json_encode($exports['SSOverlayDropPins']->ScriptBytecode, JSON_THROW_ON_ERROR);
    $importIndex = static fn(string $name): int => -1 - array_search($name, array_column($generated->Imports, 'ObjectName'), true);
    CheckFilter(str_contains($setPin, '"StackNode":' . $importIndex('AddComponentByClass') . ',') && str_contains($setPin, '"StackNode":' . $importIndex('FinishAddComponent') . ','),
        'A pin with no free emitter must create one on the host.');
    CheckFilter(str_contains($dropPins, '"StackNode":' . $importIndex('K2_DestroyComponent') . ','), 'Closing the map must destroy the pin emitters.');
    CheckFilter(str_contains(json_encode($exports['Tick']->ScriptBytecode, JSON_THROW_ON_ERROR), '"VirtualFunctionName":"SSRadarSetMapWidget"'), 'The map must give itself to the compass, which reports the map closing.');
    CheckFilter(str_contains(json_encode($exports['Tick']->ScriptBytecode, JSON_THROW_ON_ERROR), '"VirtualFunctionName":"SSRadarMapRefresh"'), 'The open map must refresh daily puzzles itself: the compass does not while it is off or under the map.');
    $pins = $details->pins;
    $mapDefaults = array_column($exports['Default__WBP_LargeMap_C']->Data, null, 'Name');
    CheckFilter($pins->count > 0 && count($mapDefaults['SSOverlayPinX']->Value) === $pins->count && count($mapDefaults['SSOverlayPinLabel']->Value) === $pins->count
        && count($mapDefaults['SSOverlayPinGroupStart']->Value) === $pins->groups + 1 && $pins->groups === count($details->typeKeys) * $pins->zonesPerType
        && count($mapDefaults['SSOverlayPinMembers']->Value) === $pins->members && count($mapDefaults['SSOverlayPinSlot']->Value) === $pins->count,
        'Map must bake one entry per pin and a member list grouped by type and zone.');
    $countsIndex = array_search($exports['SSOverlayRefreshCounts'], $generated->Exports, true) + 1;
    CheckFilter(str_contains(json_encode($exports['Tick']->ScriptBytecode, JSON_THROW_ON_ERROR), '"StackNode":' . $countsIndex . ','), 'Map Tick must refresh per-zone counts.');
    $countsBytecode = json_encode($exports['SSOverlayRefreshCounts']->ScriptBytecode, JSON_THROW_ON_ERROR);
    CheckFilter(str_contains($countsBytecode, '"VirtualFunctionName":"SSRadarRequestCounts"') && str_contains($countsBytecode, '"Path":["SSRadarCountLeft"]') && str_contains($countsBytecode, '"Path":["SSRadarCountTotal"]'), 'Counts must come from the radar per-zone pass.');
    foreach ($details->typeKeys as $type) {
        CheckFilter(isset($exports['SSOverlayCount_' . $type]) && str_contains($countsBytecode, '"Path":["SSOverlayCount_' . $type . '"]'), 'Every type row must show its zone count.');
    }
    $publish = json_encode($exports['SSOverlayPublishRadar']->ScriptBytecode, JSON_THROW_ON_ERROR);
    CheckFilter(str_contains($publish, '"Value":' . OverlayTypeBit('matchbox') . '}') && str_contains($publish, 'RadarSelectedMask'), 'Radar must receive the combined type mask.');
    $exports = array_column($generated->Exports, null, 'ObjectName');
    // Every selected type walks its own group, and one predicate decides each pin.
    CheckFilter(substr_count(json_encode($exports['SSOverlayRefresh']->ScriptBytecode, JSON_THROW_ON_ERROR), '"Path":["SSOverlayType_') === count($details->typeKeys) + count(array_intersect(['rosary', 'gyroRing'], $details->typeKeys)),
        'Map refresh must walk every selected type, and the roaming list once more for each roaming type.');
    // Roaming puzzles: copied from the compass at each full refresh, one pin each behind the baked ones.
    $refreshCalls = json_encode($exports['SSOverlayRefresh']->ScriptBytecode, JSON_THROW_ON_ERROR);
    $syncRoam = json_encode($exports['SSOverlaySyncRoam']->ScriptBytecode, JSON_THROW_ON_ERROR);
    CheckFilter(str_contains($refreshCalls, '"SSOverlayRoamIcon"') && str_contains($refreshCalls, '"SSOverlayRoamZone"'), 'Map refresh must walk the roaming list by type and zone.');
    foreach (['SSRadarRoamX', 'SSRadarRoamId', 'SSRadarRoamIcon', 'SSRadarRoamZone', 'SSOverlayPinX', 'SSOverlayPinPuzzle', 'SSOverlayPinIcon', 'SSOverlayPinSlot', 'SSOverlayPinLabel'] as $name) {
        CheckFilter(str_contains($syncRoam, '"' . $name . '"'), 'The roaming sync must carry ' . $name . '.');
    }
    $visibleCode = json_encode($exports['SSOverlayPinVisible']->ScriptBytecode, JSON_THROW_ON_ERROR);
    foreach (['SSRadarIsSiteLive', 'SSRadarIsSolved', 'SSRadarIsPentadRelicVisible', 'SSRadarIsPuzzleAvailable'] as $query) {
        CheckFilter(str_contains($visibleCode, '"VirtualFunctionName":"' . $query . '"'), "Pin visibility must ask the compass {$query}.");
    }
    CheckFilter($details->pentadFocusField === 'SSRadarFocusPuzzleId' && str_contains($visibleCode, '"Path":["SSRadarFocusPuzzleId"]') && $details->hubAvailabilityQuery === 'SSRadarIsPuzzleAvailable',
        'Map must use the shared native-derived Pentad focus and the shared availability cache.');
    $visibleIndex = array_search($exports['SSOverlayPinVisible'], $generated->Exports, true) + 1;
    foreach (['SSOverlayRefresh', 'SSOverlayRefreshProgress'] as $name) {
        $bytecode = json_encode($exports[$name]->ScriptBytecode, JSON_THROW_ON_ERROR);
        CheckFilter(str_contains($bytecode, '"StackNode":' . $visibleIndex . ','), 'Initial and bounded map refreshes must both use the shared pin predicate.');
        CheckFilter(str_contains($bytecode, '"VirtualFunctionName":"SSRadarRefreshAvailability"'), 'Map availability refresh must use the shared cache before visibility reads.');
    }
    CheckFilter(!str_contains(json_encode($exports['Tick']->ScriptBytecode, JSON_THROW_ON_ERROR), '"VirtualFunctionName":"SSRadarRefreshAvailability"'), 'Native availability refresh must stay inside full refresh or quarter-second progress work.');
    foreach (['SSOverlayRefresh', 'SSOverlayRefreshProgress'] as $name) {
        CheckFilter(str_contains(json_encode($exports[$name]->ScriptBytecode, JSON_THROW_ON_ERROR), '"VirtualFunctionName":"SSRadarRefreshPentadFocus"'), 'Map visibility reads must refresh native Pentad focus before using shared state.');
    }
    CheckFilter(!str_contains(json_encode($exports['Tick']->ScriptBytecode, JSON_THROW_ON_ERROR), '"VirtualFunctionName":"SSRadarRefreshPentadFocus"'), 'Map Tick must keep native focus refresh inside the existing quarter-second progress callback, rather than run native queries each frame.');
    foreach (['SSOverlayCheck_source_static', 'SSOverlayCheck_source_hub', 'SSOverlayChanged_source_static', 'SSOverlayChanged_source_hub', 'SSOverlayUnknownLocations', 'SSOverlaySnapshotHint'] as $removed) {
        CheckFilter(!isset($exports[$removed]), 'Combined exact puzzles must not expose source switches or verbose footers.');
    }
    $defaults = array_column($exports['Default__WBP_LargeMap_C']->Data, 'Value', 'Name');
    foreach ($details->typeKeys as $type) {
        CheckFilter($defaults['SSOverlayType_' . $type] === 0, 'Type must start unselected.');
        CheckFilter(isset($exports['SSOverlayCheck_type_' . $type . '_Icon']), 'Every type row must have an icon.');
    }
    CheckFilter(!array_key_exists('SSOverlaySelectedTag', $defaults) && $defaults['SSOverlayReset'] === 1, 'Fresh widget must clear old marker visibility.');
    CheckFilter($defaults['SSOverlayRadarEnabled'] === 1 && $details->sharedSelectionOwner === '/Game/SaveStats/WBP_SSOverlayRadar', 'Radar must default enabled and own the shared per-world selection.');
    CheckFilter(isset($exports['SSOverlayCheck_radar_enabled'], $exports['SSOverlayChanged_radar_enabled']), 'Map must expose the gameplay radar switch.');
    CheckFilter($exports['OnInitialized']->ScriptBytecode[0]->StackNode === $details->radarSyncFunctionIndex
        && $exports['SSOverlayRefresh']->ScriptBytecode[0]->StackNode === $details->radarSyncFunctionIndex, 'Map must synchronize canonical radar options before initialization and interaction.');
    CheckFilter($defaults['SSOverlayRadarZoomIndex'] === 1 && $defaults['SSOverlayRadarSizeIndex'] === 1
        && $details->radarDefaultRangeMetres === 100 && $details->radarDefaultSizePercent === 125, 'Radar view defaults must be100m and125%.');
    CheckFilter($defaults['bHasScriptImplementedTick'] === 1 && isset($exports['Tick']) && $exports['Tick']->LoadedProperties[0]->ElementSize === 56, 'Cached maps must use the native Tick signature and enable scripted Tick to synchronize gameplay hotkeys.');
    foreach (['SSOverlaySetRadarRange0', 'SSOverlaySetRadarRange1', 'SSOverlaySetRadarRange2', 'SSOverlaySetRadarRange3', 'SSOverlaySetRadarSize0', 'SSOverlaySetRadarSize1', 'SSOverlaySetRadarSize2'] as $handler) {
        CheckFilter(str_contains(json_encode($exports[$handler]->ScriptBytecode, JSON_THROW_ON_ERROR), '"VirtualFunctionName":"SSRadarSetView"'), 'Radar choices must set the radar view directly.');
        foreach ($exports[$handler]->ScriptBytecode as $expression) { CheckFilter(($expression->StackNode ?? null) !== $details->refreshFunctionIndex, 'View-only buttons must not refresh all map marker actors.'); }
    }
    $imports = $generated->Imports;
    foreach ($imports as $i => $import) {
        CheckFilter(!in_array($import->ObjectName, ['SSRadarSetSelection', 'SSRadarSetView', 'SSRadarChangeZoom', 'SSRadarCycleSize'], true), 'Custom radar calls must use virtual dispatch instead of unresolved imported UFunction pointers.');
        if ($import->ObjectName === 'GetOwningPlayer') { CheckFilter($imports[-1 - $import->OuterIndex]->ObjectName === 'Widget', 'GetOwningPlayer import must name its declaring UWidget class.'); }
    }
    $checkContextArguments = static function (mixed $value) use (&$checkContextArguments, $imports): void {
        if (is_object($value)) {
            if (($value->{'$type'} ?? '') === 'UAssetAPI.Kismet.Bytecode.Expressions.EX_Context, UAssetAPI') {
                $call = $value->ContextExpression;
                $method = $call->VirtualFunctionName ?? (isset($call->StackNode) && $call->StackNode < 0 ? $imports[-1 - $call->StackNode]->ObjectName : null);
                if (in_array($method, ['SetIsChecked', 'SSRadarSetSelection', 'SSRadarSetView'], true)) {
                    foreach ($call->Parameters as $argument) {
                        CheckFilter(!str_contains($argument->{'$type'}, 'EX_InstanceVariable'), 'Object-context call must capture map instance arguments in locals before changing its receiver.');
                    }
                }
            }
            foreach ((array)$value as $child) { $checkContextArguments($child); }
        } elseif (is_array($value)) { foreach ($value as $child) { $checkContextArguments($child); } }
    };
    $checkContextArguments($exports['OnInitialized']->ScriptBytecode);
    $checkContextArguments($exports['SSOverlayRefresh']->ScriptBytecode);
    $checkContextArguments($exports['SSOverlayPublishRadar']->ScriptBytecode);
    $catalogNames = array_map(static fn(string $key): string => GetOverlayTypes()[$key]['name'], $details->typeKeys);
    $sortedNames = $catalogNames;
    usort($sortedNames, 'strcasecmp');
    CheckFilter($details->typeOrder === 'display name' && $catalogNames === $sortedNames, 'Puzzle rows must follow the on-screen names.');
    $legendIndex = array_search($exports['Legend_Panel'], $generated->Exports, true) + 1;
    $slotOf = static fn(object $widget): int => array_column($widget->Data, 'Value', 'Name')['Slot'];
    foreach (['SSOverlayPanel', 'SSOverlayRadarPanel', 'SSOverlayTabs'] as $hosted) {
        CheckFilter($generated->Exports[$slotOf($exports[$hosted]) - 1]->OuterIndex === $legendIndex, $hosted . ' must live inside the game legend box.');
    }
    CheckFilter($details->panelHost === 'Legend_Panel' && $details->tabNames === ['Legend', 'Puzzles', 'Radar'] && !isset($exports['SSOverlayShowFilters']) && !isset($exports['SSOverlayTogglePanel']), 'Map controls must be legend tabs, not a floating toggle.');
    $legendRootSlot = $generated->Exports[$slotOf($exports['Legend_Panel']) - 1];
    CheckFilter(array_column($legendRootSlot->Data, 'Value', 'Name')['ZOrder'] === 90 && $details->panelHostZOrder === 90, 'Legend tabs must sit above the quest tracker that overlaps them, below the fast-travel prompt.');
    $propsOf = static fn(object $export): array => array_column($export->Data, 'Value', 'Name');
    $catcherIndex = array_search($exports['SSOverlayClickCatcher'], $generated->Exports, true) + 1;
    $canvasIndex = array_search($exports['SSOverlayClickCanvas'], $generated->Exports, true) + 1;
    $legendSlots = $propsOf($exports['Legend_Panel'])['Slots'];
    CheckFilter(count($legendSlots) === 1 && $propsOf($generated->Exports[$legendSlots[0]->Value - 1])['Content'] === $catcherIndex
        && $propsOf($generated->Exports[$propsOf($exports['SSOverlayClickCanvas'])['Slot'] - 1])['Parent'] === $catcherIndex,
        'Legend_Panel must hold only the click catcher, which wraps the canvas of everything else.');
    $initializedBytecode = json_encode($exports['OnInitialized']->ScriptBytecode, JSON_THROW_ON_ERROR);
    foreach (['OnMouseButtonDownEvent', 'OnMouseButtonUpEvent', 'OnMouseDoubleClickEvent'] as $event) {
        CheckFilter(str_contains($initializedBytecode, '"FunctionName":"SSOverlayEatClick"') && str_contains($initializedBytecode, '"Path":["' . $event . '"]'), 'The click catcher must take every mouse button, not only left clicks.');
    }
    CheckFilter(array_column($exports['SSOverlayEatClick']->LoadedProperties, 'PropertyFlags', 'Name')['ReturnValue'] === 'CPF_Parm, CPF_OutParm, CPF_ReturnParm', 'The click handler must return its reply.');
    foreach (['SSOverlayFrameLegend', 'SSOverlayFramePuzzles', 'SSOverlayFrameRadar', 'SSOverlayFrameFolded', 'SSOverlayPanel', 'SSOverlayRadarPanel', 'SSOverlayTabs', 'VerticalBox_100', 'Border_76', 'Image_2'] as $inside) {
        CheckFilter($propsOf($generated->Exports[$slotOf($exports[$inside]) - 1])['Parent'] === $canvasIndex, $inside . ' must sit inside the click catcher so a click that misses a row cannot reach the map.');
    }
    foreach (['ScaleBox_3', 'SandboxModalContainer'] as $above) {
        CheckFilter($propsOf($generated->Exports[$slotOf($exports[$above]) - 1])['ZOrder'] === 95, 'The zone overview and sandbox modals must sit above the legend tabs, below the fast-travel prompt.');
    }
    $tickBytecode = json_encode($exports['Tick']->ScriptBytecode, JSON_THROW_ON_ERROR);
    foreach (['DisableInteraction', 'EnableInteraction', 'IsHovered'] as $method) {
        $import = array_search($method, array_column($generated->Imports, 'ObjectName'), true);
        CheckFilter($import !== false && str_contains($tickBytecode, '"StackNode":' . (-1 - $import) . ','), 'Hovering the legend box must pause the map cursor tracking underneath it.');
    }
    CheckFilter(str_contains($tickBytecode, '"Path":["WBP_SandboxExpanded"]'), 'The hover guard must not re-enable the map under the zone overview.');
    CheckFilter(str_contains($tickBytecode, '"VirtualFunctionName":"SSRadarCountStep"'), 'The map must drive the count pass: the radar timer stops while the world is paused.');
    $zoneRows = json_encode($exports['SSOverlayRefreshZone']->ScriptBytecode, JSON_THROW_ON_ERROR);
    CheckFilter(isset($exports['SSOverlaySearch']) && str_contains($zoneRows, '"Path":["SSOverlaySearch"]') && str_contains($zoneRows, '"Value":"Matchbox"'), 'Rows must follow the search box.');
    $lenImport = -1 - array_search('Len', array_column($generated->Imports, 'ObjectName'), true);
    CheckFilter(substr_count($zoneRows, '"StackNode":' . $lenImport . ',') === 1 && str_contains($zoneRows, '"Path":["Empty"]') && str_contains($zoneRows, '"Value":"Airborne"'),
        'An empty search must list every row (UE4 Contains is false for an empty string), and a search must match category names.');
    CheckFilter(!str_contains($zoneRows, '"Path":["SSOverlayType_'), 'The search must hide ticked types too: a row must not stay listed because it is ticked.');
    // The menu: tab strip along the bottom edge, a frame per state that reaches up only as far
    // as its tab needs, and a fold tab that leaves the strip alone.
    $layoutOf = static function (string $widget) use ($generated, $exports, $slotOf): array {
        $layout = array_column(array_column($generated->Exports[$slotOf($exports[$widget]) - 1]->Data, 'Value', 'Name')['LayoutData'], 'Value', 'Name');
        return ['offsets' => array_column($layout['Offsets'], 'Value', 'Name'), 'anchorTop' => $layout['Anchors'][0]->Value[0]->Value->Y];
    };
    $frameTop = static fn(string $state): float => $layoutOf('SSOverlayFrame' . $state)['offsets']['Top'];
    $tabStrip = $layoutOf('SSOverlayTabs');
    CheckFilter((float)$tabStrip['anchorTop'] === 1.0 && $tabStrip['offsets']['Top'] > 0, 'The tab strip must hang from the box\'s bottom edge, clear of the quest tracker above the box.');
    CheckFilter($frameTop('Folded') > $frameTop('Radar') && $frameTop('Radar') > $frameTop('Puzzles') && $frameTop('Radar') > $frameTop('Legend'),
        'Folded must be the strip alone, and the Compass tab must not keep the taller tabs\' height.');
    foreach (['Puzzles' => 'SSOverlayPanel', 'Radar' => 'SSOverlayRadarPanel', 'Legend' => 'VerticalBox_100'] as $state => $content) {
        CheckFilter($layoutOf($content)['offsets']['Top'] > $frameTop($state), $content . ' must start under its own frame\'s top edge.');
    }
    $visibilityOf = static fn(string $widget): ?string => array_column($exports[$widget]->Data, 'Value', 'Name')['Visibility'] ?? null;
    CheckFilter($visibilityOf('SSOverlayFrameLegend') === 'ESlateVisibility::SelfHitTestInvisible' && $visibilityOf('SSOverlayFrameFolded') === 'ESlateVisibility::Collapsed'
        && $visibilityOf('Border_76') === 'ESlateVisibility::Collapsed', 'The map must open on the Legend frame, with the game\'s own legend art replaced by the frames\' copies.');
    $bytecodeOf = static fn(string $function): string => json_encode($exports[$function]->ScriptBytecode, JSON_THROW_ON_ERROR);
    foreach (['SSOverlayShowTabLegend', 'SSOverlayShowTabPuzzles', 'SSOverlayShowTabRadar', 'SSOverlayApplyFold'] as $function) {
        CheckFilter(str_contains($bytecodeOf($function), '"Path":["SSOverlayClickCatcher"]'), $function . ' must set whether the click catcher takes the pointer: not while folded, when it lies over bare map.');
        CheckFilter(!str_contains($bytecodeOf($function), 'SetPosition') && substr_count($bytecodeOf($function), '"Path":["SSOverlayFrame') === 4,
            $function . ' must switch frames by showing one and hiding the rest, never by resizing.');
    }
    CheckFilter(str_contains($bytecodeOf('SSOverlayShowTabRadar'), '"Path":["SSOverlayMenuFolded"]') && str_contains($bytecodeOf('SSOverlayShowTabRadar'), '"Path":["SSOverlayMenuTab"]'),
        'Clicking a tab must open a folded menu on that tab and remember it.');
    $toggleFold = $bytecodeOf('SSOverlayToggleFold');
    foreach (['SSOverlayShowTabLegend', 'SSOverlayShowTabPuzzles', 'SSOverlayShowTabRadar', 'SSOverlayApplyFold', 'SSOverlayPublishRadar'] as $called) {
        CheckFilter(str_contains($toggleFold, '"StackNode":' . (array_search($exports[$called], $generated->Exports, true) + 1) . ','), 'The fold tab must fold the menu, reopen it on its last tab and have the radar save the state: ' . $called . '.');
    }
    CheckFilter(str_contains($bytecodeOf('SSOverlayPublishRadar'), '"VirtualFunctionName":"SSRadarSetMenuFolded"') && str_contains($bytecodeOf('OnInitialized'), '"Path":["SSRadarMenuFolded"]')
        && str_contains($bytecodeOf('OnInitialized'), '"StackNode":' . (array_search($exports['SSOverlayApplyFold'], $generated->Exports, true) + 1) . ','),
        'The folded state must reach the radar, which saves it, and a menu left folded must open folded.');
    CheckFilter(str_contains($zoneRows, '"Path":["DisplayIndex"]') && str_contains($zoneRows, '"Path":["SSOverlayZoneLabel"]'), 'The zone title must come from the selected zone entry.');
    CheckFilter(str_contains($zoneRows, '"Path":["SSOverlayView_hideDone"]') && isset($exports['SSOverlayCheck_view_hideDone']), 'Completed types must be hideable.');
    $countsCode = json_encode($exports['SSOverlayRefreshCounts']->ScriptBytecode, JSON_THROW_ON_ERROR);
    CheckFilter(str_contains($countsCode, '"Value":" left"') && !str_contains($countsCode, '"Value":" / "') && str_contains($countsCode, '"Path":["SSOverlayZoneCount"]'),
        'Types and the zone must read "N left", the zone count at the end of its name line.');
    CheckFilter(str_contains($countsCode, '"Value":"..."') && !str_contains($countsCode, 'Counting'),
        'Counting must show in the zone count slot, not on a line of its own that pushes the list down.');
    $notImport = -1 - array_search('Not_PreBool', array_column($generated->Imports, 'ObjectName'), true);
    CheckFilter(substr_count($zoneRows, '"StackNode":' . $notImport . ',') >= 2 * count($details->typeKeys),
        'With Hide completed on, rows must wait for the zone count, or a row that leaves once counted moves the rows below it.');
    $panelRight = array_column(array_column($generated->Exports[$slotOf($exports['SSOverlayPanel']) - 1]->Data, 'Value', 'Name')['LayoutData'][0]->Value, 'Value', 'Name')['Right'];
    CheckFilter($panelRight > 0, 'Content must stay inside the legend panel so it keeps a gap from the screen edge.');
    foreach (['SSOverlayCheck_radar_enabled', 'SSOverlayCheck_source_spawn'] as $switch) {
        $switchStyle = array_column($exports[$switch]->Data, null, 'Name')['WidgetStyle'];
        CheckFilter($switchStyle->Value[0]->Value[1]->Value === array_search('SSToggle0', array_column($generated->Imports, 'ObjectName'), true) * -1 - 1, $switch . ' must look like a switch.');
    }
    $checkStyle = array_column($exports['SSOverlayCheck_type_matchbox']->Data, null, 'Name')['WidgetStyle'] ?? null;
    CheckFilter($checkStyle !== null && $checkStyle->StructType === 'CheckBoxStyle' && count($checkStyle->Value) === 6, 'Filter checkboxes must use the gold diamond style.');
    $legendSlots = array_column($exports['SSOverlayClickCanvas']->Data, 'Value', 'Name')['Slots'];
    CheckFilter(array_map(static fn(object $slot): string => $generated->Exports[$slot->Value - 1]->ObjectName, array_slice($legendSlots, 0, 4))
        === ['SSOverlayFrameFoldedSlot', 'SSOverlayFrameLegendSlot', 'SSOverlayFramePuzzlesSlot', 'SSOverlayFrameRadarSlot'], 'The frames must draw beneath the game legend rows.');
    CheckFilter(str_contains(json_encode($exports['SSOverlayRefreshCounts']->ScriptBytecode, JSON_THROW_ON_ERROR), '"Path":["SSOverlayZoneHeader"]'), 'The Puzzles tab must show the detected zone.');
    $classProperties = array_column($exports['WBP_LargeMap_C']->LoadedProperties, 'Name');
    CheckFilter(in_array('VerticalBox_100', $classProperties, true) && array_column($exports['VerticalBox_100']->Data, 'Value', 'Name')['bIsVariable'] === 1, 'Legend tab must be able to hide the game legend list.');
    $bindings = [];
    foreach ($exports['ComponentDelegateBinding_0']->Data[0]->Value as $binding) {
        $values = array_column($binding->Value, 'Value', 'Name');
        $bindings[$values['ComponentPropertyName']] = $values['FunctionNameToBind'];
    }
    foreach ($details->tabNames as $tab) {
        CheckFilter(($bindings['SSOverlayTab' . $tab] ?? null) === 'SSOverlayShowTab' . $tab && in_array('SSOverlayShowTab' . $tab, $details->functionNames, true), 'Every legend tab must switch panels.');
        CheckFilter($exports['SSOverlayShowTab' . $tab]->ScriptBytecode[0]->StackNode === $details->radarSyncFunctionIndex, 'Tabs must refresh radar options before showing them.');
    }
    $panelProperties = array_column($exports['SSOverlayPanel']->Data, 'Value', 'Name');
    $radarProperties = array_column($exports['SSOverlayRadarPanel']->Data, 'Value', 'Name');
    CheckFilter($panelProperties['Visibility'] === 'ESlateVisibility::Collapsed' && $radarProperties['Visibility'] === 'ESlateVisibility::Collapsed', 'The map must open on the game legend tab.');
    $rowOwner = static fn(string $name): string => $generated->Exports[$generated->Exports[$slotOf($exports[$name]) - 1]->OuterIndex - 1]->ObjectName;
    CheckFilter($rowOwner('SSOverlayCheck_radar_enabled_Row') === 'SSOverlayRadarList' && $rowOwner('SSOverlayRadarRangeRow') === 'SSOverlayRadarList'
        && $rowOwner('SSOverlayRadarList') === 'SSOverlayRadarPanel' && $generated->Imports[-1 - $exports['SSOverlayRadarPanel']->ClassIndex]->ObjectName === 'ScrollBox'
        && $rowOwner('SSOverlayKeyRowToggle') === 'SSOverlayRadarList'
        && $rowOwner('SSOverlayCheck_source_spawn_Row') === 'SSOverlayPuzzleLayout' && $rowOwner('SSOverlayButtonNone') === 'SSOverlayTypesHeader' && $rowOwner('SSOverlayCatsArrow') === 'SSOverlayTypesHeader' && $rowOwner('SSOverlayScroll') === 'SSOverlayPuzzleLayout' && $rowOwner('SSOverlayCheck_type_matchbox') === 'SSOverlayCheck_type_matchbox_Line' && $rowOwner('SSOverlayCheck_type_matchbox_Line') === 'SSOverlayList' && $rowOwner('SSOverlayCount_matchbox') === 'SSOverlayCheck_type_matchbox_Line', 'Radar settings belong to the Radar tab, puzzle controls to the Puzzles tab.');
    $checkWheel = static function (object $widget): void {
        $exports = array_column($widget->Exports, null, 'ObjectName');
        $properties = array_column($exports['SSOverlayScroll']->Data, null, 'Name');
        $wheel = $properties['ConsumeMouseWheel'] ?? null;
        CheckFilter($wheel !== null && $wheel->{'$type'} === 'UAssetAPI.PropertyTypes.Objects.EnumPropertyData, UAssetAPI'
            && $wheel->EnumType === 'EConsumeMouseWheel' && $wheel->Value === 'EConsumeMouseWheel::Always', 'Filter list must consume wheel events even at either scroll limit.');
    };
    $checkWheel($generated);
    // Rebindable keys: one selector per radar action, bound to a handler that rebinds on the radar.
    $showKeys = array_search($exports['SSOverlayShowKeys'], $generated->Exports, true) + 1;
    CheckFilter(array_keys((array)$details->radarKeys->defaults) === array_keys(RadarShortcutActions()), 'Every radar action must have a key selector.');
    CheckFilter(substr_count(json_encode($exports['SSOverlayShowKeys']->ScriptBytecode, JSON_THROW_ON_ERROR), 'SSOverlayKeysShowing') === 2, 'Redrawing the keys must set and clear SSOverlayKeysShowing.');
    foreach (RadarShortcutActions() as $action => [, $key]) {
        $selector = $exports['SSOverlayKey' . $action] ?? null;
        CheckFilter($selector !== null && $generated->Imports[-1 - $selector->ClassIndex]->ObjectName === 'InputKeySelector', $action . ' must use the native key selector.');
        $selectorData = array_column($selector->Data, null, 'Name');
        CheckFilter($selectorData['SelectedKey']->StructType === 'InputChord' && $selectorData['SelectedKey']->Value[0]->Value[0]->Value === $key && $selectorData['bAllowModifierKeys']->Value === 0, $action . ' must start on its default key without modifiers.');
        CheckFilter(($bindings['SSOverlayKey' . $action] ?? null) !== null, $action . ' selector must have bound events.');
        $handler = $exports['SSOverlayKeySelected' . $action];
        CheckFilter($handler->LoadedProperties[0]->Name === 'Chord' && str_contains($handler->LoadedProperties[0]->PropertyFlags, 'CPF_Parm') && $generated->Imports[-1 - $handler->LoadedProperties[0]->Struct]->ObjectName === 'InputChord', 'OnKeySelected handlers must take the selected chord.');
        $handlerCode = json_encode($handler->ScriptBytecode, JSON_THROW_ON_ERROR);
        CheckFilter(str_contains($handlerCode, '"VirtualFunctionName":"SSRadarRebind"') && str_contains($handlerCode, '"Path":["SSRadarRebindSwap"]') && str_contains($handlerCode, '"StackNode":' . $showKeys . ','), $action . ' must rebind on the radar, report swaps and redraw the keys.');
        CheckFilter(str_contains(json_encode($handler->ScriptBytecode[0], JSON_THROW_ON_ERROR), 'SSOverlayKeysShowing'), $action . ' must ignore the OnKeySelected that redrawing the keys triggers.');
        $keyColour = array_column(array_column($selectorData['TextStyle']->Value, null, 'Name')['ColorAndOpacity']->Value, null, 'Name');
        CheckFilter(($keyColour['ColorUseRule']->EnumValue ?? null) === 'ESlateColorStylingMode::UseColor_Specified', $action . ' key text must use its own colour, not the button foreground.');
        CheckFilter(str_contains($handlerCode, '"Value":"Escape"') && str_contains($handlerCode, '"StackNode":' . (-1 - array_search('Key_IsMouseButton', array_column($generated->Imports, 'ObjectName'), true)) . ','), 'Esc must cancel and mouse buttons must be refused.');
        $checkContextArguments($handler->ScriptBytecode);
    }
    $events = [];
    foreach ($exports['ComponentDelegateBinding_0']->Data[0]->Value as $binding) {
        $values = array_column($binding->Value, 'Value', 'Name');
        $events[$values['ComponentPropertyName'] . '.' . $values['DelegatePropertyName']] = $values['FunctionNameToBind'];
    }
    CheckFilter(($events['SSOverlayKeyToggle.OnKeySelected'] ?? null) === 'SSOverlayKeySelectedToggle' && ($events['SSOverlayKeySize.OnIsSelectingKeyChanged'] ?? null) === 'SSOverlayKeyPickingSize'
        && ($events['SSOverlayKeysReset.OnClicked'] ?? null) === 'SSOverlayResetKeys', 'Key selectors and Reset must be bound.');
    CheckFilter(str_contains(json_encode($exports['SSOverlayResetKeys']->ScriptBytecode, JSON_THROW_ON_ERROR), '"VirtualFunctionName":"SSRadarResetKeys"'), 'Reset must restore the default keys on the radar.');
    foreach (['SSOverlayShowTabRadar', 'OnInitialized'] as $caller) {
        CheckFilter(str_contains(json_encode($exports[$caller]->ScriptBytecode, JSON_THROW_ON_ERROR), '"StackNode":' . $showKeys . ','), $caller . ' must show the radar\'s current keys.');
    }
    // Saved settings: the radar owns them; the map pulls from it, or reads the slot when no radar exists yet.
    $initialize = json_encode($exports['OnInitialized']->ScriptBytecode, JSON_THROW_ON_ERROR);
    CheckFilter(str_contains($initialize, '"Path":["SSRadarHideDone"]') && str_contains($initialize, '"Value":"' . RADAR_SETTINGS_SLOT . '"') && str_contains($initialize, '"Value":"' . RadarSettingsCatalogKey() . '"')
        && str_contains($initialize, '"StackNode":' . (-1 - array_search('LoadGameFromSlot', array_column($generated->Imports, 'ObjectName'), true)) . ','), 'Map initialization must restore saved settings, including Hide completed.');
    CheckFilter(str_contains($publish, '"VirtualFunctionName":"SSRadarSetHideDone"'), 'Hide completed must reach the radar, which saves it.');
    CheckFilter(isset($exports['SSOverlayCheck_view_hideLandmarks'], $exports['SSOverlayLandmarksRefresh']) && str_contains($generatedText, 'Hide landmarks')
        && str_contains($initialize, '"Path":["SSRadarHideLandmarks"]') && str_contains($publish, '"VirtualFunctionName":"SSRadarSetHideLandmarks"'),
        'Hide landmarks must be a Puzzles tab switch that reaches the radar, which saves it, and comes back from the saved settings.');
    // Cluster puzzles: no switch of their own; the Clusters category and its rows are the control.
    CheckFilter(isset($exports['SSOverlayCheck_source_spawn']) && !isset($exports['SSOverlayCheck_source_cluster']) && !str_contains($generatedText, 'Show cluster puzzles')
        && !str_contains($generatedText, 'SSOverlaySource_cluster'), 'Cluster puzzles must have no switch: their category tick shows and hides them.');
    CheckFilter(isset($exports['SSOverlayCheck_type_clusterMyopia'], $exports['SSOverlayCount_clusterMyopia'], $exports['SSOverlayCat_cluster']), 'Each cluster needs a row with a count under the Clusters category.');
    $pinDefaults = array_column($exports['Default__WBP_LargeMap_C']->Data, null, 'Name');
    CheckFilter(in_array('Myopia Cluster', array_column($pinDefaults['SSOverlayPinIconNames']->Value, 'Value'), true) && in_array('Logic Grid - Daily', array_column($pinDefaults['SSOverlayPinIconNames']->Value, 'Value'), true)
        && array_count_values(array_column($pinDefaults['SSOverlayPinSource']->Value, 'Value'))[4] === 1, 'A cluster pin must be named for its cluster and carry the cluster source.');
    $landmarksIndex = array_search($exports['SSOverlayLandmarksRefresh'], $generated->Exports, true) + 1;
    foreach (['SSOverlayHidePins', 'SSOverlayDropPins'] as $caller) {
        CheckFilter(str_contains(json_encode($exports[$caller]->ScriptBytecode, JSON_THROW_ON_ERROR), '"StackNode":' . $landmarksIndex . ','), $caller . ' must settle the landmarks: hidden with the switch on, shown again once the map closes.');
    }
    // The game's map can hand a landmark's entry a pin's icon or name; each frame puts them back.
    CheckFilter(isset($exports['SSOverlayRepaintLandmarks']), 'The map must repaint landmark entries the game mixed up with pins.');
    $repaint = json_encode($exports['SSOverlayRepaintLandmarks']->ScriptBytecode, JSON_THROW_ON_ERROR);
    $repaintIndex = array_search($exports['SSOverlayRepaintLandmarks'], $generated->Exports, true) + 1;
    CheckFilter(str_contains($repaint, 'EX_ArrayGetByRef') && str_contains($repaint, '"Path":["CurrentMarkers"]') && str_contains($repaint, '"Path":["AssociatedActor"]')
        && substr_count($repaint, '"Path":["mapTex"]') >= 2 && substr_count($repaint, '"Path":["MarkerName"]') >= 2,
        'The repaint must write each landmark entry in place: icon and name from the marker of the actor the entry names.');
    CheckFilter(str_contains(json_encode($exports['Tick']->ScriptBytecode, JSON_THROW_ON_ERROR), '"StackNode":' . $repaintIndex . ','), 'Tick must repaint landmarks every frame: the game rebuilds its marker list at any time.');
    CheckFilter(!isset($exports['SSOverlayRadarKeys']) && !isset($exports['SSOverlayRadarTitle']), 'The static key hint is replaced by key selectors.');
    if (in_array('--native-roundtrip', $argv, true)) {
        $assetTool = OverlayTestAssetGui();
        $nativeAsset = $directory . '/widget.uasset';
        $nativeJson = $directory . '/roundtrip.json';
        foreach ([['fromjson', $output, $nativeAsset], ['tojson', $nativeAsset, $nativeJson, 'VER_UE4_27']] as $toolArguments) {
            $pipes = [];
            $process = proc_open([$assetTool, ...$toolArguments], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            CheckFilter(is_resource($process), 'Cannot start native asset round-trip check.');
            fclose($pipes[0]);
            $toolOutput = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]);
            CheckFilter(proc_close($process) === 0, 'Native asset round-trip failed: ' . $toolOutput);
        }
        $checkWheel(json_decode(file_get_contents($nativeJson), false, 512, JSON_THROW_ON_ERROR));
        echo "Native ScrollBox wheel-consumption round-trip passed.\n";
    }
    CheckFilter(file_get_contents($input) === $inputBytes && file_get_contents($snapshot) === $snapshotBytes, 'Valid generation changed an input.');

    $base = json_decode($inputBytes, false, 512, JSON_THROW_ON_ERROR);
    $document = json_decode($snapshotBytes, false, 512, JSON_THROW_ON_ERROR);
    $originalFunctions = [];
    foreach ($base->Exports as $export) {
        if (str_contains($export->{'$type'}, 'FunctionExport')) { $originalFunctions[$export->ObjectName] = json_encode($export->ScriptBytecode); }
    }
    [$filtered] = AddOverlayFilters($base, $document);
    foreach ($filtered->Exports as $export) {
        if (isset($originalFunctions[$export->ObjectName])) {
            CheckFilter(json_encode($export->ScriptBytecode) === $originalFunctions[$export->ObjectName], 'Original map function bytecode changed.');
        }
    }
    CheckFilter(json_encode($base) === json_encode(json_decode($inputBytes)), 'Generator mutated the base object.');
    $beforeManifest = file_get_contents($manifest);
    $repeatOutput = $directory . '/repeat.json';
    file_put_contents($repeatOutput, 'preserve repeated application output');
    [$code] = RunFilterCli(['--base-widget', $output, '--markers', $snapshot, '--output', $repeatOutput, '--manifest', $manifest]);
    CheckFilter($code !== 0 && file_get_contents($repeatOutput) === 'preserve repeated application output' && file_get_contents($manifest) === $beforeManifest, 'Repeated application changed an existing output.');

    if (PHP_OS_FAMILY === 'Windows') {
        // An OS-level sharing lock forces the SECOND replacement to fail after
        // the widget has committed, proving rollback preserves both old files.
        $powershell = getenv('SystemRoot') . '/System32/WindowsPowerShell/v1.0/powershell.exe';
        $lockCode = '$handle = [System.IO.File]::Open(' . "'" . str_replace("'", "''", $manifest) . "'" . ', [System.IO.FileMode]::Open, [System.IO.FileAccess]::Read, [System.IO.FileShare]::Read); try { [Console]::WriteLine("READY"); [Console]::ReadLine() | Out-Null } finally { $handle.Dispose() }';
        $lockPipes = [];
        $lock = proc_open([$powershell, '-NoLogo', '-NoProfile', '-NonInteractive', '-WindowStyle', 'Hidden', '-Command', $lockCode],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $lockPipes);
        CheckFilter(is_resource($lock), 'Cannot start output-sharing-lock fixture.');
        try {
            stream_set_timeout($lockPipes[1], 10);
            CheckFilter(trim((string)fgets($lockPipes[1])) === 'READY', 'Output-sharing-lock fixture did not become ready.');
            $beforeOutput = file_get_contents($output);
            [$code, $stdout, $stderr] = RunFilterCli([...$arguments, '--manifest', $manifest]);
            CheckFilter($code !== 0 && str_contains($stderr, 'Cannot replace output'), 'Locked manifest did not exercise the commit failure.');
            CheckFilter(file_get_contents($output) === $beforeOutput && file_get_contents($manifest) === $beforeManifest, 'Commit failure did not restore previous outputs.');
        } finally {
            fwrite($lockPipes[0], "\n");
            fclose($lockPipes[0]);
            foreach ([1, 2] as $pipe) { stream_get_contents($lockPipes[$pipe]); fclose($lockPipes[$pipe]); }
            proc_close($lock);
        }
    }
    CheckFilter(glob($directory . '/.filters-*') === [], 'CLI left temporary output or backup files.');
    echo "Filter widget checks passed: aliases, repeated options, input preservation, valid JSON, duplicate application, original bytecode, and failed-commit rollback.\n";
} finally {
    foreach (array_merge(glob($directory . '/*'), glob($directory . '/.filters-*')) as $path) {
        for ($attempt = 0; is_file($path) && $attempt < 10; $attempt++) { if (@unlink($path)) { break; } usleep(100000); }
    }
    rmdir($directory);
}
