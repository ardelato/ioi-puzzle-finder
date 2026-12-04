<?php

declare(strict_types=1);

/**
 * Cluster puzzles: Logic Grids the game deals from a fixed pool onto a handful of spots each
 * time it starts. Each cluster is a type of its own, named as players name it; its pools are
 * the game's own pool names (SaveStats' megatable "cluster" value and spawns.csv column).
 */
function GetOverlayClusters(): array
{
    return [
        'clusterAscension' => ['name' => 'Ascension', 'pools' => ['Lobby']],
        'clusterCongruence' => ['name' => 'Congruence', 'pools' => ['Cong']],
        'clusterLostGrids' => ['name' => 'Lost Grids', 'pools' => ['lostgridsLogic', 'lostgridsPattern', 'lostgridsMusic']],
        'clusterMyopia' => ['name' => 'Myopia', 'pools' => ['myopia']],
        'clusterUnderclued' => ['name' => 'Underclued', 'pools' => ['HardCOWYC']],
    ];
}

/** The cluster type a pool name belongs to, or null. */
function OverlayClusterOfPool(string $pool): ?string
{
    foreach (GetOverlayClusters() as $key => $cluster) {
        if (in_array($pool, $cluster['pools'], true)) { return $key; }
    }
    return null;
}

/** Shared labels, native encyclopedia art, and stable nine-character marker asset names. */
function GetOverlayTypes(): array
{
    static $types = null;
    if ($types === null) {
        $names = [
            'completeThePattern' => 'Pattern Grid',
            'followTheShiny' => 'Wandering Echo',
            'fractalMatch' => 'Morphic Fractal',
            'ghostObject' => 'Shy Aura',
            'gyroRing' => 'Armillary Rings',
            'hiddenArchway' => 'Hidden Archway',
            'hiddenCube' => 'Hidden Cube',
            'hiddenRing' => 'Hidden Ring',
            'klotski' => 'Shifting Mosaic',
            'levelRestrictionVolume' => 'Entrance Unlock',
            'lightPattern' => 'Light Motif',
            'lockpick' => 'Phasic Dial',
            'logicGrid' => 'Logic Grid',
            'loreFragment' => 'Lore Fragment',
            'match3' => 'Match Three',
            'matchbox' => 'Matchbox',
            'memoryGrid' => 'Memory Grid',
            'mirrorMaze' => 'Crystal Labyrinth',
            'monolithFragment' => 'Monolith Fragment',
            'musicGrid' => 'Music Grid',
            'racingBallCourse' => 'Flow Orbs',
            'racingRingCourse' => 'Glide Rings',
            'rollingCube' => 'Rolling Block',
            'rosary' => 'Skydrop',
            'ryoanji' => 'Sentinel Stones',
            'seek5' => 'Hidden Pentad',
            'spawnSite' => 'Random-Spot Puzzle',
            'viewfinder' => 'Sightseer',
        ];
        ksort($names, SORT_STRING);
        // EncyclopediaData's EncyclopediaPuzzle.Image.ResourceObject bindings.
        // Its LOCKPICK identifier maps to SaveStats' lowercase lockpick key.
        $encyclopediaIcons = [
            'completeThePattern' => 'Pattern_Grid',
            'followTheShiny' => 'Wandering_Echo',
            'fractalMatch' => 'Fractal_Match',
            'ghostObject' => 'Ghost_Object',
            'gyroRing' => 'Golden_Ring',
            'hiddenArchway' => 'Hidden_Archway',
            'hiddenCube' => 'Hidden_Cube',
            'hiddenRing' => 'Hidden_Ring',
            'klotski' => 'Klotski',
            'lightPattern' => 'Projection_Cone',
            'lockpick' => 'LockPick',
            'logicGrid' => 'Logic_Grid',
            'match3' => 'Match_3',
            'matchbox' => 'Matchvox',
            'memoryGrid' => 'Memory_Grid',
            'mirrorMaze' => 'Mirror_Maze',
            'musicGrid' => 'Music_Grid',
            'racingBallCourse' => 'Racing_Ball',
            'racingRingCourse' => 'Racing_Ring',
            'rollingCube' => 'Rolling_Cube',
            'rosary' => 'Skydrop',
            'ryoanji' => 'Sentinel_Stone',
            'seek5' => 'Seek_5',
            'viewfinder' => 'Viewfinder',
        ];
        $noImage = ['levelRestrictionVolume', 'loreFragment', 'monolithFragment', 'spawnSite'];
        $types = [];
        foreach ($names as $key => $name) {
            $types[$key] = [
                'name' => $name,
                'iconFile' => in_array($key, $noImage, true) ? null : 'ptype_scaled/' . $key . '.png',
                'iconAsset' => sprintf('SSIcon%03d', count($types)),
                'encyclopediaIconPackage' => isset($encyclopediaIcons[$key])
                    ? '/Game/ASophia/UI/Common/Icons/PuzzleIcons/' . $encyclopediaIcons[$key] : null,
                'encyclopediaIconName' => $encyclopediaIcons[$key] ?? null,
            ];
        }
        // Clusters come after the puzzle types and wear the Logic Grid's art.
        foreach (GetOverlayClusters() as $key => $cluster) {
            $types[$key] = ['name' => $cluster['name'], 'cluster' => true] + array_replace($types['logicGrid'], ['iconAsset' => sprintf('SSIcon%03d', count($types))]);
        }
    }
    return $types;
}

/**
 * The players' category names for the Puzzles tab, each with its member types. A type may sit in
 * several categories; types in none are gathered under Other so every type keeps a row.
 */
function GetOverlayCategories(?array $catalog = null): array
{
    $categories = [
        'wall' => ['Wall Slabs', ['match3', 'klotski', 'lockpick', 'fractalMatch']],
        'floor' => ['Floor Slabs', ['ryoanji', 'mirrorMaze', 'rollingCube']],
        'perspective' => ['Perspective', ['matchbox', 'viewfinder', 'ryoanji', 'lightPattern']],
        'environment' => ['Environment', ['ghostObject', 'seek5', 'fractalMatch']],
        'spherical' => ['Spherical', ['rosary', 'followTheShiny', 'seek5', 'racingBallCourse']],
        'hidden' => ['Hidden Objects', ['hiddenArchway', 'hiddenRing', 'hiddenCube']],
        'shiny' => ['Shiny', ['followTheShiny', 'ghostObject', 'ryoanji', 'klotski', 'racingRingCourse']],
        'interaction' => ['Interaction', ['match3', 'klotski', 'lockpick', 'rollingCube']],
        'airborne' => ['Airborne', ['racingRingCourse', 'hiddenRing', 'followTheShiny', 'gyroRing', 'rosary']],
        'movement' => ['Movement', ['mirrorMaze', 'racingRingCourse', 'followTheShiny', 'racingBallCourse']],
        'enigmatic' => ['Enigmatic', ['followTheShiny']],
        'discreet' => ['Discreet', ['rosary']],
        'covert' => ['Covert', ['hiddenCube']],
        'unspecified' => ['Unspecified', ['racingBallCourse']],
        'cubic' => ['Cubic', ['matchbox', 'rollingCube', 'hiddenCube', 'logicGrid', 'musicGrid', 'memoryGrid', 'completeThePattern']],
        'box' => ['Puzzle Box', ['logicGrid', 'musicGrid', 'memoryGrid', 'completeThePattern']],
        'cluster' => ['Clusters', array_keys(GetOverlayClusters())],
    ];
    $catalog ??= GetOverlayTypes();
    unset($catalog['spawnSite']);
    $result = [];
    $placed = [];
    foreach ($categories as $key => [$name, $members]) {
        // A build from a subset catalog keeps only the members it has.
        $members = array_values(array_filter($members, static fn(string $type): bool => isset($catalog[$type])));
        usort($members, static fn(string $a, string $b): int => strcasecmp($catalog[$a]['name'], $catalog[$b]['name']));
        if ($members === []) { continue; }
        $result[$key] = ['name' => $name, 'types' => $members];
        $placed += array_flip($members);
    }
    $rest = array_keys(array_diff_key($catalog, $placed));
    usort($rest, static fn(string $a, string $b): int => strcasecmp($catalog[$a]['name'], $catalog[$b]['name']));
    if ($rest !== []) { $result['other'] = ['name' => 'Other', 'types' => $rest]; }
    return $result;
}

/** How many types can be ticked: one bit each of the game's 32-bit selection number. */
const OVERLAY_TYPE_SLOTS = 32;

/**
 * Selection bit shared by the map and radar. It follows the full catalog order, so a
 * radar built from a subset catalog still agrees with the map about every type. The last
 * slot is the sign bit, so the value is the signed 32-bit number the game stores.
 */
function OverlayTypeBit(string $key): int
{
    $slot = OverlayCatalogSlot($key);
    return $slot === 31 ? -2147483648 : 1 << $slot;
}

/**
 * Position among the types a player can tick (the full catalog without the random-spot
 * placeholder); also the index of per-type count arrays.
 */
function OverlayCatalogSlot(string $key): int
{
    $position = array_search($key, array_values(array_diff(array_keys(GetOverlayTypes()), ['spawnSite'])), true);
    if ($position === false || $position >= OVERLAY_TYPE_SLOTS) { throw new InvalidArgumentException('Unknown overlay type: ' . $key); }
    return $position;
}
