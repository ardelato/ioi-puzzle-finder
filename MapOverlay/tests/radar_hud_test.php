<?php

declare(strict_types=1);

require_once __DIR__ . '/paths.php';

require_once dirname(__DIR__) . '/radar_hud.php';
require_once dirname(__DIR__) . '/radar_widget.php';
require_once dirname(__DIR__) . '/radar_settings.php';

function CheckRadarHud(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$base = json_decode(file_get_contents(OverlayTestDataPath('BaseJsons/WBP_GameHUD.json')), false, 512, JSON_THROW_ON_ERROR);
$before = json_encode($base, JSON_THROW_ON_ERROR);
[$hud, $manifest] = AddRadarToHud($base);
CheckRadarHud(json_encode($base, JSON_THROW_ON_ERROR) === $before, 'Embedding mutated the HUD baseline.');
CheckRadarHud(count($hud->Exports) === count($base->Exports) + 2, 'Embedding must add only the radar widget and its canvas slot.');
$exports = array_column($hud->Exports, null, 'ObjectName');
foreach ($base->Exports as $original) {
    $current = $exports[$original->ObjectName];
    if (str_contains($original->{'$type'}, 'FunctionExport')) {
        CheckRadarHud(json_encode($current) === json_encode($original), 'An original HUD function changed.');
    }
}
$properties = array_column($exports['SSOverlayRadar']->Data, 'Value', 'Name');
CheckRadarHud($properties['Visibility'] === 'ESlateVisibility::HitTestInvisible', 'Radar must allow input through itself and all children.');
$layout = $exports['SSOverlayRadarSlot']->Data[0]->Value;
CheckRadarHud(array_column($layout[0]->Value, 'Value', 'Name') === ['Left' => 24, 'Top' => -24, 'Right' => 232, 'Bottom' => 264], 'Radar must occupy the compact bottom-left gameplay placement.');
CheckRadarHud($manifest['hudPackage'] === '/Game/ASophia/UI/HUD/WBP_GameHUD' && $manifest['originalFunctionCount'] === 9, 'Unexpected native HUD baseline.');
$radarClass = $hud->Imports[-1 - $exports['SSOverlayRadar']->ClassIndex];
CheckRadarHud($radarClass->ObjectName === 'WBP_SSOverlayRadar_C' && $hud->Imports[-1 - $radarClass->OuterIndex]->ObjectName === '/Game/SaveStats/WBP_SSOverlayRadar', 'HUD must embed the dedicated radar widget class.');
$duplicateRejected = false;
try { AddRadarToHud($hud); } catch (RuntimeException $error) { $duplicateRejected = true; }
CheckRadarHud($duplicateRejected, 'Duplicate radar embedding was accepted.');

// The radar widget's multi-type selection contract shared with the map.
$radarBase = json_decode(file_get_contents(OverlayTestDataPath('BaseJsons/WBP_LargeMap.json')), false, 512, JSON_THROW_ON_ERROR);
$radarPoint = static fn(string $id, string $type, float $x, float $y, bool $site = false): array => [
    'actorName' => $id, 'ptype' => $site ? 'spawnSite' : $type, 'group' => $site ? 'spawn' : 'static',
    'x' => $x, 'y' => $y, 'z' => 0, 'tags' => $site ? ['SaveStats.Type.hiddenCube', 'SaveStats.Type.matchbox'] : ['SaveStats.Type.' . $type],
];
$radarHubPoint = static fn(string $id, string $type, int $pid, int $zone): array => ['actorName' => $id, 'ptype' => $type, 'group' => 'hub', 'pid' => $pid,
    'hubAvailabilityZone' => $zone, 'x' => 2000, 'y' => 2000, 'z' => 0, 'tags' => ['SaveStats.Type.' . $type]];
$radarIndex = BuildRadarIndex([$radarPoint('A', 'hiddenCube', 1000, 0), $radarPoint('B', 'matchbox', 0, 1000), $radarPoint('C', 'seek5', 500, 500),
    $radarPoint('D', 'matchbox', 50000, 50000), $radarPoint('Site', 'hiddenCube', -1000, 0, true),
    $radarHubPoint('HubCube', 'hiddenCube', 9001, 2), $radarHubPoint('HubMatch', 'matchbox', 9002, 3),
    ['pid' => 101, 'zoneIndex' => 2] + $radarPoint('Z1', 'hiddenCube', 3000, 0), ['pid' => 102, 'zoneIndex' => 2] + $radarPoint('Z2', 'matchbox', 3000, 100), ['pid' => 102, 'zoneIndex' => 2] + $radarPoint('Z2b', 'matchbox', 3000, 200)], array_intersect_key(GetOverlayTypes(), array_flip(['hiddenCube', 'matchbox', 'seek5'])));
[$radar, $radarManifest] = BuildRadarWidget($radarBase, $radarIndex);
$radarClassExport = $radar->Exports[0];
$radarFields = array_column($radarClassExport->LoadedProperties, null, 'Name');
$radarDefaults = array_column($radar->Exports[1]->Data, null, 'Name');
$radarFunctions = [];
foreach ($radar->Exports as $export) { if (str_contains($export->{'$type'} ?? '', 'FunctionExport')) { $radarFunctions[$export->ObjectName] = $export; } }
CheckRadarHud(!isset($radarFields['SSRadarSelectedTag']) && !isset($radarDefaults['SSRadarSelectedTag']) && !str_contains(json_encode($radar, JSON_THROW_ON_ERROR), 'SSRadarSelectedTag'), 'Radar must not keep the single-type SSRadarSelectedTag state.');
CheckRadarHud(isset($radarFields['SSRadarSelectedMask']) && $radarFields['SSRadarSelectedMask']->SerializedType === 'IntProperty'
    && $radarDefaults['SSRadarSelectedMask']->Value === 0 && str_contains($radarDefaults['SSRadarSelectedMask']->{'$type'}, 'IntPropertyData'), 'Radar selection must be an Int SSRadarSelectedMask defaulting to 0.');
$setSelectionParameters = $radarFunctions['SSRadarSetSelection']->LoadedProperties;
CheckRadarHud($setSelectionParameters[0]->Name === 'SelectedMask' && $setSelectionParameters[0]->SerializedType === 'IntProperty' && str_contains($setSelectionParameters[0]->PropertyFlags, 'CPF_Parm')
    && array_column(array_slice($setSelectionParameters, 0, 3), 'Name') === ['SelectedMask', 'IncludeSites', 'Enabled'], 'SSRadarSetSelection must take (Int SelectedMask, Bool IncludeSites, Bool Enabled).');
CheckRadarHud(array_column($radarDefaults['SSRadarTypeBits']->Value, 'Value') === array_map('OverlayTypeBit', $radarIndex['typeKeys']) && $radarDefaults['SSRadarTypeBits']->ArrayType === 'IntProperty', 'SSRadarTypeBits must hold the full-catalog OverlayTypeBit of every radar type.');
CheckRadarHud($radarManifest['typeBits'] === array_combine($radarIndex['typeKeys'], array_map('OverlayTypeBit', $radarIndex['typeKeys'])) && $radarManifest['selectionField'] === 'SSRadarSelectedMask', 'Radar manifest must publish the selection mask contract.');
$expectedPointTypes = [];
foreach ($radarIndex['typeKeys'] as $t => $unused) {
    $cells = $radarIndex['width'] * $radarIndex['height'];
    for ($n = $radarIndex['offsets'][$t * $cells]; $n < $radarIndex['offsets'][($t + 1) * $cells]; $n++) { $expectedPointTypes[] = $t; }
}
CheckRadarHud(array_column($radarDefaults['SSRadarPointTypes']->Value, 'Value') === $expectedPointTypes && count($expectedPointTypes) === count($radarIndex['positions']), 'SSRadarPointTypes must give every point its radar type index.');
$textureClass = $radar->Imports[-1 - $radarFields['SSRadarTypeTextures']->Inner->PropertyClass];
CheckRadarHud($textureClass->ObjectName === 'Texture2D' && $textureClass->ClassName === 'Class', 'SSRadarTypeTextures must be a Texture2D object array.');
$textureNames = array_map(static fn(object $value): string => $radar->Imports[-1 - $value->Value]->ObjectName, $radarDefaults['SSRadarTypeTextures']->Value);
CheckRadarHud($textureNames === array_map(static fn(string $key): string => GetOverlayTypes()[$key]['iconAsset'], $radarIndex['typeKeys']), 'SSRadarTypeTextures must hold each type icon in radar type order.');
$scanCode = json_encode([$radarFunctions['SSRadarScan']->ScriptBytecode, $radarFunctions['SSRadarStartScan']->ScriptBytecode], JSON_THROW_ON_ERROR);
CheckRadarHud(str_contains($scanCode, '"SSRadarTypeBits"') && str_contains($scanCode, '"SSRadarSelectedMask"') && str_contains($scanCode, '"SSRadarScanType"') && str_contains($scanCode, '"SSRadarMinRow"'), 'Radar scan must walk every type selected in SSRadarSelectedMask.');
$publishIndex = array_search('SSRadarPublish', array_column($radar->Exports, 'ObjectName'), true) + 1;
CheckRadarHud(str_contains($scanCode, '"SSRadarRing"') && str_contains($scanCode, '"SSRadarMaxRing"') && str_contains($scanCode, '"SSRadarEdgeCm"') && isset($radarFields['SSRadarMergeIndices'], $radarFields['SSRadarMergeDistances'])
    && isset($radarFunctions['SSRadarPublish']) && str_contains($scanCode, '"StackNode":' . $publishIndex . ','),
    'Radar scan must go ring by ring from the player and publish what it has found when a call runs out of steps.');
CheckRadarHud($radarManifest['cellSizeCm'] == RADAR_CELL_CM && count($radarDefaults['SSRadarOffsets']->Value) === count($radarIndex['typeKeys']) * $radarIndex['width'] * $radarIndex['height'] + 1, 'Radar must search the index at its own cell size.');
CheckRadarHud(str_contains(json_encode($radarFunctions['SSRadarRender']->ScriptBytecode, JSON_THROW_ON_ERROR), '"SSRadarPinTextures"') && isset($radarFields['SSRadarPinType23']) && $radarDefaults['SSRadarPinType0']->Value === -1, 'Radar pins must take icons from their own point type with a per-pin cache.');
$pinTextureNames = array_map(static fn(object $value): string => $radar->Imports[-1 - $value->Value]->ObjectName, $radarDefaults['SSRadarPinTextures']->Value);
CheckRadarHud($pinTextureNames === [...array_map(static fn(string $key): string => OverlayStaticIconAsset(GetOverlayTypes()[$key]['iconAsset']), $radarIndex['typeKeys']),
    ...array_map(static fn(string $key): string => OverlayDailyIconAsset(GetOverlayTypes()[$key]['iconAsset']), $radarIndex['typeKeys'])], 'Compass pins must use the map discs: static by type, then daily by type.');
// Hub availability covers every Hub-capable type, so a selection change never empties it
// (an empty cache is fail-visible and flashed inactive Hub puzzles on the map).
CheckRadarHud(!isset($radarFields['SSRadarHubTypeTags']) && !isset($radarFields['SSRadarAvailabilityMask']) && !isset($radarFields['SSRadarAvailabilityTag'])
    && isset($radarFields['SSRadarAvailabilityTypeCursor'], $radarFields['SSRadarAvailabilityWork'], $radarFields['SSRadarAvailabilityWorkUnknown']), 'Hub availability must not be keyed on the selection.');
foreach (['SSRadarRefreshAvailability', 'SSRadarIsPuzzleAvailable'] as $availabilityFunction) {
    CheckRadarHud(!str_contains(json_encode($radarFunctions[$availabilityFunction]->ScriptBytecode, JSON_THROW_ON_ERROR), '"Path":["SSRadarSelectedMask"]'), "{$availabilityFunction} must not depend on the selected types.");
}
// Visit every imported native call in some bytecode as (name, call node).
$eachCall = static function (mixed $code, callable $visit) use ($radar): void {
    $walk = static function (mixed $value) use (&$walk, $visit, $radar): void {
        if (is_object($value)) {
            if (isset($value->StackNode) && is_int($value->StackNode) && $value->StackNode < 0) { $visit($radar->Imports[-1 - $value->StackNode]->ObjectName, $value); }
            foreach ((array)$value as $child) { $walk($child); }
        } elseif (is_array($value)) { foreach ($value as $child) { $walk($child); } }
    };
    $walk($code);
};
$availabilityCalls = 0;
$eachCall($radarFunctions['SSRadarRefreshAvailability']->ScriptBytecode, static function (string $name, object $call) use (&$availabilityCalls): void {
    if ($name !== 'GetAllActiveSandboxPuzzleDataOfTypeInZone') { return; }
    $availabilityCalls++;
    CheckRadarHud(str_contains($call->Parameters[1]->{'$type'}, 'EX_LocalVariable') && $call->Parameters[1]->Variable->New->Path === ['ZoneByte'], 'Each Hub query must take the current zone cursor.');
});
$refreshCode = json_encode($radarFunctions['SSRadarRefreshAvailability']->ScriptBytecode, JSON_THROW_ON_ERROR);
CheckRadarHud($radarManifest['hubAvailability']['eligibleTypeMask'] === (OverlayTypeBit('hiddenCube') | OverlayTypeBit('matchbox'))
    && substr_count($refreshCode, '"Value":"hiddenCube"') === 1 && substr_count($refreshCode, '"Value":"matchbox"') === 1 && !str_contains($refreshCode, '"Value":"seek5"')
    && $availabilityCalls === 2 && $radarManifest['hubAvailability']['fullSweepRefreshCalls'] === 10 && $radarManifest['hubAvailability']['nativeCallLimitPerRefresh'] === 1,
    'Hub refresh must query one Hub-capable type per call, cycling every type through every zone.');
$values = static fn(string $name): array => array_map(static fn(object $v): int => $v->Value, $radarDefaults[$name]->Value);
CheckRadarHud($values('SSRadarCountIds') === [101, 9001, 102, 9002] && $values('SSRadarCountSlots') === [OverlayCatalogSlot('hiddenCube'), OverlayCatalogSlot('hiddenCube'), OverlayCatalogSlot('matchbox'), OverlayCatalogSlot('matchbox')]
    && $values('SSRadarCountHub') === [0, 1, 0, 1], 'Zone counts must list each puzzle once (pairs share an ID), by zone and type, flagging Hub puzzles.');
CheckRadarHud($values('SSRadarCountZoneStart') === [0, 0, 0, 3, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4] && count($values('SSRadarCountLeft')) === OVERLAY_TYPE_SLOTS, 'Count rows need per-zone ranges and catalog-indexed results.');
$radarExports = array_column($radar->Exports, null, 'ObjectName');
AssertNoContextCallArguments($radar, 'Radar widget');
$countStep = array_search($radarExports['SSRadarCountStep'], $radar->Exports, true) + 1;
CheckRadarHud($radarExports['SSRadarTick']->ScriptBytecode[0]->StackNode === $countStep, 'The radar tick must advance the bounded count pass.');
CheckRadarHud(isset($radarExports['SSRadarSetMapWidget']) && str_contains(json_encode($radarExports['SSRadarTick']->ScriptBytecode, JSON_THROW_ON_ERROR), '"VirtualFunctionName":"SSOverlayDropPins"'),
    'While the map is closed the radar tick must tell the map to destroy its pin emitters.');
$stepBytecode = json_encode($radarExports['SSRadarCountStep']->ScriptBytecode, JSON_THROW_ON_ERROR);
CheckRadarHud(str_contains($stepBytecode, '"Path":["SSRadarCountActive"]'), 'Count step must gate Hub puzzles on the active list.');
$arraySetCalls = 0;
$findArraySet = static function (mixed $value) use (&$findArraySet, &$arraySetCalls, $radar): void {
    if (is_object($value)) {
        if (isset($value->StackNode) && is_int($value->StackNode) && $value->StackNode < 0 && $radar->Imports[-1 - $value->StackNode]->ObjectName === 'Array_Set') {
            $arraySetCalls++;
            CheckRadarHud(str_contains($value->Parameters[2]->{'$type'}, 'EX_LocalVariable'), 'Array_Set must receive a plain local item; inline calls write the stale value in engine.');
        }
        foreach ((array)$value as $child) { $findArraySet($child); }
    } elseif (is_array($value)) { foreach ($value as $child) { $findArraySet($child); } }
};
$findArraySet($radarExports['SSRadarCountStep']->ScriptBytecode);
CheckRadarHud($arraySetCalls === 4, 'Count step must increment both left and total, for catalogued and for roaming puzzles.');
CheckRadarHud(array_column($radarExports['SSRadarRequestCounts']->LoadedProperties, 'Name') === ['Zone'] && $radarManifest['counts']['request'] === 'SSRadarRequestCounts(Zone)', 'The map requests counts by zone.');

// Custom map markers: the local player's MapMarker location pings, drawn whatever types are selected.
$importNamed = static function (string $name, string $class) use ($radar): ?object {
    foreach ($radar->Imports as $import) { if ($import->ObjectName === $name && $import->ClassName === $class) { return $import; } }
    return null;
};
$outerName = static fn(?object $import): ?string => $import === null ? null : $radar->Imports[-1 - $import->OuterIndex]->ObjectName;
CheckRadarHud($outerName($importNamed('SophiaPlayerState', 'Class')) === '/Script/IslandsofInsight' && $outerName($importNamed('SocialSystemComponent', 'Class')) === '/Script/IslandsofInsight'
    && $outerName($importNamed('LocationPingInfo', 'ScriptStruct')) === '/Script/IslandsofInsight' && $outerName($importNamed('Controller', 'Class')) === '/Script/Engine',
    'Map markers need the native player state, social component, ping struct and controller.');
CheckRadarHud($outerName($importNamed('MapMarker', 'Texture2D')) === '/Game/ASophia/UI/HUD/Markers/Textures/MapMarker', 'In-range markers must use the game\'s own map marker icon.');
$exportIndex = static fn(string $name): int => array_search($radarExports[$name], $radar->Exports, true) + 1;
for ($marker = 0; $marker < 8; $marker++) {
    foreach (['SSRadarMarker', 'SSRadarMarkerArrow', 'SSRadarMarkerDistance'] as $prefix) {
        $widget = $radarExports[$prefix . $marker] ?? null;
        CheckRadarHud($widget !== null && isset($radarFields[$prefix . $marker]) && array_column($widget->Data, 'Value', 'Name')['Visibility'] === 'ESlateVisibility::Collapsed', "{$prefix}{$marker} must exist and start collapsed.");
        CheckRadarHud($exportIndex($prefix . $marker) > $exportIndex('SSRadarHeight23'), 'Map markers must draw above puzzle pins.');
    }
}
CheckRadarHud(!isset($radarExports['SSRadarMarker8']) && $radarManifest['mapMarkers']['slots'] === 8 && $radarManifest['mapMarkers']['runtimeVerified'] === true, 'The radar has eight marker slots.');
$markerFunction = $radarExports['SSRadarRenderMarkers'];
$markerLocals = array_column($markerFunction->LoadedProperties, null, 'Name');
CheckRadarHud($radar->Imports[-1 - $markerLocals['Ping']->Struct]->ObjectName === 'LocationPingInfo' && $markerLocals['Ping']->ElementSize === 48
    && $radar->Imports[-1 - $markerLocals['MarkerLoc']->Struct]->ObjectName === 'Vector', 'Marker locals must hold a LocationPingInfo and its Vector location.');
CheckRadarHud($radar->Imports[-1 - $markerLocals['State']->PropertyClass]->ObjectName === 'SophiaPlayerState' && $radar->Imports[-1 - $markerLocals['Social']->PropertyClass]->ObjectName === 'SocialSystemComponent', 'Marker object locals must carry their native classes.');
$markerCode = json_encode($markerFunction->ScriptBytecode, JSON_THROW_ON_ERROR);
// Markers scale with the displayed radius: the zoom radius, or the labyrinth fit inside a Crystal Labyrinth.
foreach (['PlayerState', 'PingSystemComponent', 'latestUpdatedLocationPings', 'PingType', 'Loc', 'SSRadarViewRadiusCm'] as $path) {
    CheckRadarHud(str_contains($markerCode, '"Path":["' . $path . '"]'), "Marker rendering must read {$path}.");
}
$markerCalls = [];
$eachCall($markerFunction->ScriptBytecode, static function (string $name, object $call) use (&$markerCalls, $radar): void {
    $markerCalls[$name] = ($markerCalls[$name] ?? 0) + 1;
    if ($name === 'EqualEqual_ByteByte') {
        CheckRadarHud(str_contains($call->Parameters[0]->{'$type'}, 'EX_StructMemberContext') && $call->Parameters[0]->StructMemberExpression->New->Path === ['PingType']
            && str_contains($call->Parameters[1]->{'$type'}, 'EX_ByteConst') && $call->Parameters[1]->Value === 0, 'Only ELocationPingType::MapMarker (0) pings are map markers.');
    }
    if ($name === 'Round') {
        // Labels measure straight-line distance (height included), like the game's own marker.
        CheckRadarHud($call->Parameters[0]->Parameters[0]->Variable->New->Path === ['LabelCm'], 'Marker distance labels must use the 3D LabelCm distance.');
    }
    if ($name === 'DegAtan2') {
        // The arrow texture points up and Slate angles turn clockwise: angle = atan2(right, up).
        $up = $call->Parameters[1];
        CheckRadarHud($call->Parameters[0]->Variable->New->Path === ['UnitX'] && $radar->Imports[-1 - $up->StackNode]->ObjectName === 'Multiply_FloatFloat'
            && $up->Parameters[0]->Variable->New->Path === ['UnitY'] && $up->Parameters[1]->Value === -1.0, 'The rim arrow angle must be DegAtan2(UnitX, -UnitY).');
    }
});
// Eight marker slots, the return beacon (found as an actor rather than a ping) and a held Sightseer photo's solve spot.
CheckRadarHud(($markerCalls['EqualEqual_ByteByte'] ?? 0) === 8 && ($markerCalls['Array_Get'] ?? 0) === 9 && ($markerCalls['SetRenderTransformAngle'] ?? 0) === 10 && ($markerCalls['DegAtan2'] ?? 0) === 10,
    'Every marker slot must filter by ping type and point its rim arrow.');
// The return beacon: the player's PersonalTeleportEgg actor, drawn with its map pin's icon.
CheckRadarHud($outerName($importNamed('PersonalTeleportEgg', 'Class')) === '/Script/IslandsofInsight' && ($markerCalls['GetAllActorsOfClass'] ?? 0) === 1 && ($markerCalls['K2_GetActorLocation'] ?? 0) === 1,
    'The return beacon must be found as the game\'s PersonalTeleportEgg actor.');
CheckRadarHud($outerName($importNamed('SSBeacon0', 'Texture2D')) === '/Game/ASophia/UI/HUD/Markers/Textures/SSBeacon0', 'The beacon must wear its map pin\'s icon on the compass.');
// Its rim arrow is its own orange texture: tinting the cyan heading arrow leaves it looking like a custom marker's.
$beaconArrow = array_column($radarExports['SSRadarBeaconArrow']->Data, null, 'Name');
CheckRadarHud($outerName($importNamed('SSBeaconA', 'Texture2D')) === '/Game/ASophia/UI/HUD/Markers/Textures/SSBeaconA' && !isset($beaconArrow['ColorAndOpacity'])
    && str_contains(json_encode($beaconArrow['Brush'], JSON_THROW_ON_ERROR), '"Value":' . (-1 - array_search($importNamed('SSBeaconA', 'Texture2D'), $radar->Imports, true))), 'The beacon\'s rim arrow must use the orange arrow texture.');
foreach (['SSRadarBeacon', 'SSRadarBeaconArrow', 'SSRadarBeaconDistance'] as $name) {
    $widget = $radarExports[$name] ?? null;
    CheckRadarHud($widget !== null && isset($radarFields[$name]) && array_column($widget->Data, 'Value', 'Name')['Visibility'] === 'ESlateVisibility::Collapsed', "{$name} must exist and start collapsed.");
    CheckRadarHud($exportIndex($name) > $exportIndex('SSRadarMarkerDistance7'), 'The beacon must draw above the map markers.');
}
$updateCode = $radarExports['SSRadarUpdate']->ScriptBytecode;
$renderMarkers = $exportIndex('SSRadarRenderMarkers');
CheckRadarHud(count(array_filter($updateCode, static fn(object $e): bool => ($e->StackNode ?? null) === $renderMarkers)) === 1, 'Every visible update must render the map markers once.');
// The enabled/menu gate must not hide an empty selection: only the pin path branches on it.
$selectionJumps = array_filter($updateCode, static fn(object $e): bool => str_contains($e->{'$type'}, 'EX_JumpIfNot') && str_contains(json_encode($e->BooleanExpression, JSON_THROW_ON_ERROR), '"SSRadarSelectedMask"'));
CheckRadarHud(count($selectionJumps) === 1, 'An enabled radar must show with no puzzle type selected.');

// Rebindable keys: registration replaces every mapping of each radar action with exactly one.
$codeOf = static fn(string $name): string => json_encode($radarExports[$name]->ScriptBytecode, JSON_THROW_ON_ERROR);
$callsTo = static function (string $function) use ($radarExports, $eachCall): array {
    $calls = [];
    $eachCall($radarExports[$function]->ScriptBytecode, static function (string $name) use (&$calls): void { $calls[$name] = ($calls[$name] ?? 0) + 1; });
    return $calls;
};
$register = $callsTo('SSRadarRegisterKeys');
CheckRadarHud(($register['GetActionMappingByName'] ?? 0) === 4 && ($register['RemoveActionMapping'] ?? 0) === 4 && ($register['AddActionMapping'] ?? 0) === 4 && ($register['ForceRebuildKeymaps'] ?? 0) === 1
    && ($register['GetPlayerController'] ?? 0) === 1 && ($register['InitializePlayerInputOverridesStatic'] ?? 0) === 1,
    'Key registration must clear stale mappings of every radar action before adding its current key, rebuild once, then re-apply the player\'s own rebinds.');
$autoSettings = array_values(array_filter($radar->Imports, static fn(object $import): bool => $import->ObjectName === 'InputMappingManager'));
CheckRadarHud(count($autoSettings) === 1 && $radar->Imports[-1 - $autoSettings[0]->OuterIndex]->ObjectName === '/Script/AutoSettingsInput',
    'The player-rebind refresh must call AutoSettings\' InputMappingManager.');
$construct = $codeOf('Construct');
CheckRadarHud(str_contains($construct, '"StackNode":' . $exportIndex('SSRadarRegisterKeys') . ',') && !str_contains($construct, 'AddActionMapping') && substr_count($construct, '"FunctionName":"SSRadarInput') === 4, 'Construct must register the current keys and listen for every action.');
$rebind = $radarExports['SSRadarRebind'];
CheckRadarHud(array_column(array_slice($rebind->LoadedProperties, 0, 2), 'Name') === ['Action', 'InputKey'] && $radar->Imports[-1 - $rebind->LoadedProperties[1]->Struct]->ObjectName === 'Key'
    && str_contains($rebind->LoadedProperties[1]->PropertyFlags, 'CPF_Parm'), 'SSRadarRebind must take (Int Action, FKey InputKey).');
$rebindCalls = $callsTo('SSRadarRebind');
CheckRadarHud(($rebindCalls['EqualEqual_KeyKey'] ?? 0) === 16 && str_contains($codeOf('SSRadarRebind'), '"Path":["SSRadarRebindSwap"]')
    && str_contains($codeOf('SSRadarRebind'), '"StackNode":' . $exportIndex('SSRadarRegisterKeys') . ',') && str_contains($codeOf('SSRadarRebind'), '"StackNode":' . $exportIndex('SSRadarSaveSettings') . ','),
    'Rebinding must compare against every other action (a clash swaps), re-register and save.');
CheckRadarHud($radarDefaults['SSRadarRebindSwap']->Value === -1 && $radarDefaults['SSRadarHideDone']->Value === 0 && $radarDefaults['SSRadarHideLandmarks']->Value === 0
    && $radarDefaults['SSRadarMenuFolded']->Value === 0, 'Rebind swap starts at -1; Hide completed and Hide landmarks start off, and the map menu starts open.');
foreach (RadarShortcutActions() as $action => [$actionName, $key]) {
    $mapping = array_column($radarDefaults['SSRadarKey' . $action]->Value, null, 'Name');
    CheckRadarHud($mapping['ActionName']->Value === $actionName && $mapping['Key']->Value[0]->Value === $key, "SSRadarKey{$action} must default to {$key}.");
    CheckRadarHud(str_contains($codeOf('SSRadarResetKeys'), '"Value":"' . $key . '"'), "Reset must restore {$key}.");
}
// Saved settings: own slot, loaded once before the first view, saved by every change.
$save = $codeOf('SSRadarSaveSettings');
$load = $codeOf('SSRadarLoadSettings');
CheckRadarHud(str_contains($save, '"Value":"' . RADAR_SETTINGS_SLOT . '"') && ($callsTo('SSRadarSaveSettings')['SaveGameToSlot'] ?? 0) === 1 && ($callsTo('SSRadarSaveSettings')['CreateSaveGameObject'] ?? 0) === 1, 'Settings must be written to the radar slot.');
foreach (array_keys(RadarSettingsFields()) as $field) {
    CheckRadarHud(str_contains($save, '"Path":["' . $field . '"]') && str_contains($load, '"Path":["' . $field . '"]'), "Settings field {$field} must be saved and restored.");
}
CheckRadarHud(str_contains($load, '"Value":"' . RadarSettingsCatalogKey() . '"') && ($callsTo('SSRadarLoadSettings')['Key_IsValid'] ?? 0) === 4 && !str_contains($load, '"Path":["SSRadarRevision"]'),
    'Loading must drop masks from another catalog, keep defaults for unknown keys, and leave the revision untouched.');
CheckRadarHud($radarExports['OnInitialized']->ScriptBytecode[0]->StackNode === $exportIndex('SSRadarLoadSettings'), 'Settings must load before the first view is applied.');
foreach ($radarManifest['settings']['savedBy'] as $writer) {
    // Frequent changes ask for a save a second later; rebinding saves at once.
    CheckRadarHud(str_contains($codeOf($writer), '"StackNode":' . $exportIndex('SSRadarSaveSettings') . ',') || str_contains($codeOf($writer), '"StackNode":' . $exportIndex('SSRadarRequestSave') . ','), "{$writer} must save the settings.");
}
CheckRadarHud(str_contains($codeOf('SSRadarTick'), '"StackNode":' . $exportIndex('SSRadarSaveSettings') . ',') && str_contains($codeOf('Destruct'), '"StackNode":' . $exportIndex('SSRadarSaveSettings') . ','),
    'A requested save must be written by the tick, and flushed when the compass goes away.');
$settingsClassImport = $importNamed(RADAR_SETTINGS_CLASS, 'BlueprintGeneratedClass');
CheckRadarHud($outerName($settingsClassImport) === RADAR_SETTINGS_PACKAGE, 'The radar must use the settings SaveGame class.');
$settingsAsset = BuildRadarSettingsAsset($radarBase);
$settingsExports = array_column($settingsAsset->Exports, null, 'ObjectName');
CheckRadarHud(count($settingsAsset->Exports) === 2 && isset($settingsExports[RADAR_SETTINGS_CLASS], $settingsExports['Default__' . RADAR_SETTINGS_CLASS])
    && $settingsAsset->Imports[-1 - $settingsExports[RADAR_SETTINGS_CLASS]->SuperStruct]->ObjectName === 'SaveGame', 'Settings asset must be one SaveGame subclass and its defaults.');
CheckRadarHud(array_column($settingsExports[RADAR_SETTINGS_CLASS]->LoadedProperties, 'Name') === array_keys(RadarSettingsFields())
    && array_column($settingsExports['Default__' . RADAR_SETTINGS_CLASS]->Data, 'Value', 'Name')['KeyToggle'] === 'F8', 'Settings fields and defaults must match the schema.');
if (in_array('--native-roundtrip', $argv, true)) {
    $directory = __DIR__ . '/.radar-test-' . bin2hex(random_bytes(5));
    mkdir($directory);
    try {
        foreach (['settings' => $settingsAsset, 'radar' => $radar] as $label => $asset) {
            file_put_contents($directory . "/{$label}.json", json_encode($asset, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            foreach ([['fromjson', $directory . "/{$label}.json", $directory . "/{$label}.uasset"], ['tojson', $directory . "/{$label}.uasset", $directory . "/{$label}-roundtrip.json", 'VER_UE4_27']] as $toolArguments) {
                $pipes = [];
                $process = proc_open([OverlayTestAssetGui(), ...$toolArguments], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                fclose($pipes[0]);
                $toolOutput = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
                fclose($pipes[1]); fclose($pipes[2]);
                CheckRadarHud(proc_close($process) === 0, "Native {$label} round-trip failed: {$toolOutput}");
            }
        }
        echo "Native radar and settings round-trips passed.\n";
    } finally {
        foreach (glob($directory . '/*') as $path) { @unlink($path); }
        @rmdir($directory);
    }
}
// Live random-spot sites: tables, the budgeted refresh over the game's spawned actors, and both queries.
$liveSite = static fn(string $id, int $number, float $x, float $y, array $types): array => ['actorName' => $id, 'ptype' => 'spawnSite', 'group' => 'spawn',
    'siteNumber' => $number, 'x' => $x, 'y' => $y, 'z' => 0, 'tags' => array_map(static fn(string $t): string => 'SaveStats.Type.' . $t, $types)];
$liveIndex = BuildRadarIndex([$radarPoint('A', 'hiddenCube', 1000, 0), $liveSite('S1', 1, -1000, 0, ['hiddenCube', 'matchbox']), $liveSite('S2', 2, 4000, 4000, ['matchbox'])],
    array_intersect_key(GetOverlayTypes(), array_flip(['hiddenCube', 'matchbox'])), 20000, [['pid' => 31, 'ptype' => 'matchbox'], ['pid' => 30, 'ptype' => 'hiddenCube']]);
[$liveRadar, $liveManifest] = BuildRadarWidget($radarBase, $liveIndex);
$liveFields = array_column($liveRadar->Exports[0]->LoadedProperties, null, 'Name');
$liveDefaults = array_column($liveRadar->Exports[1]->Data, null, 'Name');
$liveFunctions = $liveIndices = [];
foreach ($liveRadar->Exports as $n => $export) { if (str_contains($export->{'$type'} ?? '', 'FunctionExport')) { $liveFunctions[$export->ObjectName] = $export; $liveIndices[$export->ObjectName] = $n + 1; } }
$liveValues = static fn(string $name): array => array_column($liveDefaults[$name]->Value, 'Value');
$calls = static fn(string $caller, string $callee): bool => str_contains(json_encode($liveFunctions[$caller]->ScriptBytecode, JSON_THROW_ON_ERROR), '"StackNode":' . $liveIndices[$callee] . ',');
CheckRadarHud(isset($liveFunctions['SSRadarRefreshSites'], $liveFunctions['SSRadarSitePuzzle'], $liveFunctions['SSRadarIsSiteLive']), 'Radar must define the live-site refresh and both site queries.');
$liveResult = static fn(string $fn): string => array_column($liveFunctions[$fn]->LoadedProperties, null, 'Name')['ReturnValue']->SerializedType;
CheckRadarHud($liveResult('SSRadarSitePuzzle') === 'IntProperty' && str_contains($liveFunctions['SSRadarSitePuzzle']->FunctionFlags, 'FUNC_HasOutParms')
    && $liveResult('SSRadarIsSiteLive') === 'BoolProperty', 'SSRadarSitePuzzle returns an Int puzzle ID; SSRadarIsSiteLive returns a Bool.');
[$liveById, $liveCellStart] = RadarLiveSiteTables($liveIndex);
CheckRadarHud($liveValues('SSRadarLiveTypeById') === $liveById && count($liveById) === 32 && $liveById[30] === $liveIndex['liveTypes'][0] + 1 && $liveById[29] === 0
    && $liveValues('SSRadarSiteCellStart') === $liveCellStart && $liveValues('SSRadarSiteTypeBits') === $liveIndex['siteTypeBits']
    && count($liveValues('SSRadarSiteOccupant')) === 3 && count($liveValues('SSRadarSiteZeros')) === 3 && $liveValues('SSRadarSiteNumbers') === $liveIndex['siteNumbers']
    && $liveValues('SSRadarSiteLookupKeys') === $liveIndex['siteLookupKeys'] && array_column($liveDefaults['SSRadarSiteX']->Value, 'Value') === $liveIndex['siteX'], 'Live-site tables must be baked from the radar index.');
CheckRadarHud($liveDefaults['SSRadarSitesReady']->Value === 0 && $liveDefaults['SSRadarSiteZoneCursor']->Value === -1, 'Sites start hidden until a full live pass is in.');
$refreshCode = json_encode($liveFunctions['SSRadarRefreshSites']->ScriptBytecode, JSON_THROW_ON_ERROR);
// The pass looks puzzles and cells up directly, and rests after a pass that changed nothing.
$liveCalled = [];
$walkCalls = static function (mixed $value) use (&$walkCalls, &$liveCalled, $liveRadar): void {
    if (is_object($value)) {
        if (isset($value->StackNode) && is_int($value->StackNode) && $value->StackNode < 0) { $liveCalled[$liveRadar->Imports[-1 - $value->StackNode]->ObjectName] = true; }
        foreach ((array)$value as $child) { $walkCalls($child); }
    } elseif (is_array($value)) { foreach ($value as $child) { $walkCalls($child); } }
};
$walkCalls($liveFunctions['SSRadarRefreshSites']->ScriptBytecode);
CheckRadarHud(isset($liveCalled['Array_Get'], $liveCalled['K2_GetActorLocation']) && !isset($liveCalled['Array_Find']), 'Live-site refresh must look up directly, never search arrays linearly.');
foreach (['"sandboxZones"', '"spawnedPuzzles"', '"KrakenId"', '"SSRadarLiveTypeById"', '"SSRadarSiteCellStart"', '"SSRadarSiteLookupKeys"', '"SSRadarSiteWork"', '"SSRadarSiteRest"'] as $needle) {
    CheckRadarHud(str_contains($refreshCode, $needle), 'Live-site refresh must read ' . $needle . '.');
}
$importNames = array_map(static fn(object $import): string => $import->ObjectName, $liveRadar->Imports);
CheckRadarHud(in_array('SophiaGameState', $importNames, true) && in_array('SandboxZone', $importNames, true) && in_array('GetGameState', $importNames, true) && in_array('K2_GetActorLocation', $importNames, true), 'Refresh needs SophiaGameState, SandboxZone, GetGameState and K2_GetActorLocation imports.');
CheckRadarHud($calls('SSRadarUpdate', 'SSRadarRefreshSites') && $calls('SSRadarScan', 'SSRadarSitePuzzle') && $calls('SSRadarIsPointShown', 'SSRadarSitePuzzle') && $calls('SSRadarIsSiteLive', 'SSRadarIsSolved'),
    'Update must refresh sites; scan and the shown-pin check must ask SSRadarSitePuzzle; the map query must hide solved puzzles.');
// With the compass switched off its update refreshes nothing, so the open map must drive every refresh itself.
CheckRadarHud($calls('SSRadarMapRefresh', 'SSRadarRefreshSites') && $calls('SSRadarMapRefresh', 'SSRadarRefreshAvailability') && $calls('SSRadarMapRefresh', 'SSRadarRefreshPentadFocus'),
    'The map refresh must refresh sites, daily availability and Pentad focus without the compass.');
// Sightseers: the pin marks the photo, the compass follows the live photo, and a held photo shows only where it is solved from.
$sightPoint = static fn(string $id, int $pid, int $zone = 0): array => ['actorName' => $id, 'ptype' => 'viewfinder', 'group' => $zone > 0 ? 'hub' : 'static', 'pid' => $pid,
    'hubAvailabilityZone' => $zone, 'x' => 100, 'y' => 0, 'z' => 0, 'tags' => ['SaveStats.Type.viewfinder']];
$sightIndex = BuildRadarIndex([$sightPoint('A', 40), $sightPoint('B', 41, 2), $radarPoint('C', 'hiddenCube', 5, 5)]);
[$sightRadar] = BuildRadarWidget($radarBase, $sightIndex);
AssertNoContextCallArguments($sightRadar, 'Sightseer radar widget');
$sightDefaults = array_column($sightRadar->Exports[1]->Data, null, 'Name');
$sightValues = static fn(string $name): array => array_column($sightDefaults[$name]->Value, 'Value');
$sightSlot = static fn(int $pid): int => array_search($pid, $sightIndex['puzzleIds'], true);
CheckRadarHud(count($sightValues('SSRadarSightPointById')) === 42 && $sightValues('SSRadarSightPointById')[40] === $sightSlot(40) + 1 && $sightValues('SSRadarSightPointById')[41] === $sightSlot(41) + 1
    && $sightValues('SSRadarSightPointById')[39] === 0, 'Each Sightseer must be found by its puzzle ID.');
CheckRadarHud($sightValues('SSRadarSightLocated')[$sightSlot(40)] === 1 && $sightValues('SSRadarSightLocated')[$sightSlot(41)] === 0
    && $sightValues('SSRadarSightLocatedStart') === $sightValues('SSRadarSightLocated') && $sightDefaults['SSRadarSightId']->Value === 0,
    'A static Sightseer\'s photo spot is known from the start; a daily one\'s only once the game is seen to hold it.');
$sightFunctions = $sightIndices = [];
foreach ($sightRadar->Exports as $n => $export) { if (str_contains($export->{'$type'} ?? '', 'FunctionExport')) { $sightFunctions[$export->ObjectName] = $export; $sightIndices[$export->ObjectName] = $n + 1; } }
$sightCode = static fn(string $fn): string => json_encode($sightFunctions[$fn]->ScriptBytecode, JSON_THROW_ON_ERROR);
$sightCalls = static fn(string $caller, string $callee): bool => str_contains($sightCode($caller), '"StackNode":' . $sightIndices[$callee] . ',');
$sightResult = static fn(string $fn): string => array_column($sightFunctions[$fn]->LoadedProperties, null, 'Name')['ReturnValue']->SerializedType;
CheckRadarHud($sightResult('SSRadarSightState') === 'IntProperty' && $sightResult('SSRadarSightCoord') === 'FloatProperty', 'The map asks a Sightseer pin\'s state as an Int and its coordinates as Floats.');
// Each generated function may only name its own parameters and locals.
foreach (['SSRadarRefreshSight', 'SSRadarSightState', 'SSRadarSightCoord'] as $name) {
    $own = $sightIndices[$name];
    $walkOwners = static function (mixed $value) use (&$walkOwners, $own, $name): void {
        if (is_object($value)) {
            $owner = $value->ResolvedOwner ?? null;
            if (is_int($owner) && $owner > 1) { CheckRadarHud($owner === $own, "{$name} names a variable of another function."); }
            foreach ((array)$value as $child) { $walkOwners($child); }
        } elseif (is_array($value)) { foreach ($value as $child) { $walkOwners($child); } }
    };
    $walkOwners($sightFunctions[$name]->ScriptBytecode);
}
CheckRadarHud($sightCalls('SSRadarRefreshPentadFocus', 'SSRadarRefreshSight'), 'Whatever keeps the Pentad focus fresh must keep the held Sightseer fresh.');
foreach (['"activeViewfinder"', '"KrakenId"', '"SSRadarSightId"', '"SSRadarSightX"', '"SSRadarMapProgressDirty"', '"SSRadarRevision"'] as $needle) {
    CheckRadarHud(str_contains($sightCode('SSRadarRefreshSight'), $needle), 'The held Sightseer refresh must use ' . $needle . '.');
}
foreach (['"ViewfinderImage"', '"SSRadarSightPointById"', '"SSRadarSightLocated"', '"SSRadarSightMoved"', '"SSRadarSightLocatedStart"'] as $needle) {
    CheckRadarHud(str_contains($sightCode('SSRadarRefreshSites'), $needle), 'The spawned-puzzle pass must follow Sightseer photos through ' . $needle . '.');
}
CheckRadarHud(str_contains($sightCode('SSRadarMatchesPentadFocus'), '"SSRadarSightLocated"') && str_contains($sightCode('SSRadarMatchesPentadFocus'), '"SSRadarSightId"')
    && $sightCalls('SSRadarScan', 'SSRadarMatchesPentadFocus') && $sightCalls('SSRadarIsPointShown', 'SSRadarMatchesPentadFocus'),
    'The compass must hide Sightseers while a photo is held or a photo\'s spot is unknown.');
CheckRadarHud(str_contains($sightCode('SSRadarStartScan'), '"SSRadarWideMinCol"') && str_contains($sightCode('SSRadarStartScan'), '"Value":' . RADAR_WIDE_REACH_CM)
    && str_contains($sightCode('SSRadarScan'), '"SSRadarWideMaxRow"') && str_contains($sightCode('SSRadarScan'), '"SSRadarWide"'), 'Sightseers must be searched over wider bounds: a daily one\'s photo stands away from the cell it is filed in.');
CheckRadarHud(str_contains($sightCode('SSRadarRenderMarkers'), '"SSRadarSightId"') && str_contains($sightCode('SSRadarRenderMarkers'), '"SSRadarSightArrow"'), 'A held photo\'s solve spot must draw like a map marker.');
$sightExports = array_column($sightRadar->Exports, null, 'ObjectName');
foreach (['SSRadarSight', 'SSRadarSightArrow', 'SSRadarSightDistance'] as $name) {
    CheckRadarHud(isset($sightExports[$name]) && array_column($sightExports[$name]->Data, 'Value', 'Name')['Visibility'] === 'ESlateVisibility::Collapsed', "{$name} must exist and start collapsed.");
}
// Shown pins survive a new search: update prunes them through the same check render draws with.
CheckRadarHud($calls('SSRadarRender', 'SSRadarIsPointShown') && $calls('SSRadarPruneDisplay', 'SSRadarIsPointShown') && $calls('SSRadarUpdate', 'SSRadarPruneDisplay')
    && $calls('SSRadarIsPointShown', 'SSRadarIsSolved') && $calls('SSRadarIsPointShown', 'SSRadarIsPuzzleAvailable') && $calls('SSRadarIsPointShown', 'SSRadarMatchesPentadFocus'),
    'Render and the update prune must share SSRadarIsPointShown, which checks sites, availability, Pentad focus and completion.');
CheckRadarHud(($liveManifest['liveSites']['sites'] ?? 0) === 2 && $liveManifest['liveSites']['randomSpotHubIds'] === 2 && $liveManifest['liveSites']['actorsPerRefresh'] === 128 && $liveManifest['liveSites']['matchRadiusCm'] === 400, 'Radar manifest must describe the live-site contract.');
// Cluster spots: sites with a switch of their own, counted while their cluster's puzzles stand on them.
$clusterIndex = BuildRadarIndex([$radarPoint('A', 'hiddenCube', 1000, 0), $liveSite('S1', 1, -1000, 0, ['hiddenCube']), $liveSite('C1', 2, 4000, 4000, ['clusterUnderclued']) + ['cluster' => 'clusterUnderclued', 'zoneIndex' => 3]],
    array_intersect_key(GetOverlayTypes(), array_flip(['hiddenCube', 'clusterUnderclued'])), 20000,
    [['pid' => 30, 'ptype' => 'hiddenCube', 'zone' => 3], ['pid' => 4469, 'ptype' => 'clusterUnderclued', 'zone' => 3, 'cluster' => true]]);
[$clusterRadar, $clusterManifest] = BuildRadarWidget($radarBase, $clusterIndex);
$clusterDefaults = array_column($clusterRadar->Exports[1]->Data, null, 'Name');
$clusterFunctions = [];
foreach ($clusterRadar->Exports as $export) { if (str_contains($export->{'$type'} ?? '', 'FunctionExport')) { $clusterFunctions[$export->ObjectName] = $export; } }
$clusterCode = static fn(string $fn): string => json_encode($clusterFunctions[$fn]->ScriptBytecode, JSON_THROW_ON_ERROR);
$clusterValues = static fn(string $name): array => array_column($clusterDefaults[$name]->Value, 'Value');
CheckRadarHud(!isset($clusterDefaults['SSRadarIncludeClusters'], $clusterFunctions['SSRadarSetIncludeClusters']) && !in_array('ShowClusters', $clusterManifest['settings']['fields'], true),
    'Cluster puzzles must have no switch or saved setting: ticking a cluster is the control.');
CheckRadarHud(!str_contains($clusterCode('SSRadarRefreshSites'), '"Path":["SSRadarIncludeSites"]'), 'The live pass must run with daily puzzles off, for the cluster spots.');
CheckRadarHud(array_count_values($clusterValues('SSRadarSpawn')) == [0 => 1, RADAR_SPAWN_DAILY => 1, RADAR_SPAWN_CLUSTER => 1], 'Each point must carry its kind: fixed, daily site or cluster spot.');
CheckRadarHud($clusterValues('SSRadarCountIds') === [30, 4469] && $clusterValues('SSRadarCountHub') === [2, 3]
    && $clusterValues('SSRadarCountSlots') === [OverlayCatalogSlot('hiddenCube'), OverlayCatalogSlot('clusterUnderclued')] && OverlayCatalogSlot('clusterUnderclued') === 31,
    'A cluster puzzle must have a count row of its own kind, in its cluster slot.');
CheckRadarHud(in_array(OverlayTypeBit('clusterUnderclued'), $clusterValues('SSRadarTypeBits'), true) && in_array(-2147483648, $clusterValues('SSRadarSiteTypeBits'), true),
    'The last cluster takes the selection number\'s sign bit, for its type and its spots alike.');
// Roaming puzzles: the spawn volumes' Skydrops and the uncatalogued Armillary Rings have no
// indexed point, so a pass over their actors publishes them behind the indexed ones.
CheckRadarHud(isset($liveFunctions['SSRadarRefreshRoam']) && $liveManifest['roaming']['kinds'] === [] && $liveFunctions['SSRadarRefreshRoam']->ScriptBytecodeSize < 16,
    'A radar that indexes no roaming type must define an empty roaming refresh.');
$roamIndex = BuildRadarIndex([$radarPoint('R', 'rosary', 1000, 0), $radarPoint('G', 'gyroRing', 2000, 0), $radarPoint('C', 'hiddenCube', 3000, 0)],
    array_intersect_key(GetOverlayTypes(), array_flip(['gyroRing', 'hiddenCube', 'rosary'])));
[$roamRadar, $roamManifest] = BuildRadarWidget($radarBase, $roamIndex);
$roamFunctions = $roamIndices = [];
foreach ($roamRadar->Exports as $n => $export) { if (str_contains($export->{'$type'} ?? '', 'FunctionExport')) { $roamFunctions[$export->ObjectName] = $export; $roamIndices[$export->ObjectName] = $n + 1; } }
$roamCode = static fn(string $fn): string => json_encode($roamFunctions[$fn]->ScriptBytecode, JSON_THROW_ON_ERROR);
$roamCalls = static fn(string $caller, string $callee): bool => str_contains($roamCode($caller), '"StackNode":' . $roamIndices[$callee] . ',');
$roamImports = array_column($roamRadar->Imports, 'ObjectName');
CheckRadarHud(array_column($roamManifest['roaming']['kinds'], 'type') === ['rosary', 'gyroRing'] && $roamManifest['roaming']['firstPoint'] === 3
    && in_array('Rosary', $roamImports, true) && in_array('GyroPuzzle', $roamImports, true) && in_array('GetAllActorsOfClass', $roamImports, true),
    'The roaming refresh must walk the Rosary and GyroPuzzle actors.');
$refreshRoam = $roamCode('SSRadarRefreshRoam');
foreach (['automaticallySpawned', 'PuzzleLocalId', 'KrakenId', 'SSRadarRoamKnownGyroPuzzle', 'SSRadarRoamCellZone', 'SSRadarIncludeSites'] as $name) {
    CheckRadarHud(str_contains($refreshRoam, '"' . $name . '"'), 'The roaming refresh must read ' . $name . '.');
}
CheckRadarHud($roamCalls('SSRadarRefreshRoam', 'SSRadarIsSolved') && in_array('GetPuzzleSolveStatus', $roamImports, true), 'Roaming puzzles are listed unsolved only: rings by ID, Skydrops by their save key.');
CheckRadarHud($roamCalls('SSRadarUpdate', 'SSRadarRefreshRoam') && $roamCalls('SSRadarMapRefresh', 'SSRadarRefreshRoam'), 'The compass and the open map must both drive the roaming refresh.');
// Published points extend every per-point array the scan, the shown-pin check and render read.
foreach ([...array_keys(RadarRoamingPointArrays()), 'SSRadarSpawn', 'SSRadarRanks'] as $name) {
    CheckRadarHud(str_contains($refreshRoam, '"' . $name . '"'), 'Roaming points must extend ' . $name . '.');
}
CheckRadarHud(str_contains($roamCode('SSRadarScan'), '"SSRadarPointTypes"'), 'The scan must check a roaming point for its own type.');
CheckRadarHud(str_contains($roamCode('SSRadarCountStep'), '"SSRadarRoamZone"') && str_contains($roamCode('SSRadarCountStep'), '"SSRadarRoamSlot"'), 'The zone counts must add roaming puzzles.');
// Every local a radar function's bytecode names must be one of that function's properties;
// the game only warns about a missing one, then runs the code against nothing.
foreach ([$radar, $liveRadar, $roamRadar] as $checkedRadar) {
    foreach ($checkedRadar->Exports as $n => $export) {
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
        CheckRadarHud($missing === [], $export->ObjectName . ' references missing locals: ' . implode(', ', array_unique($missing)));
    }
}
echo "HUD radar embedding checks passed: native functions, lifecycle host, input transparency, placement, duplicate rejection, the multi-type selection mask, map markers, live random-spot sites, rebindable keys and saved settings.\n";
