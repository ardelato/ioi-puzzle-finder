<?php

declare(strict_types=1);

require_once __DIR__ . '/types.php';

function OverlayPosition(mixed $coord): ?array
{
    $position = [];
    foreach (['x', 'y', 'z'] as $axis) {
        $value = is_object($coord) ? ($coord->$axis ?? null) : (is_array($coord) ? ($coord[$axis] ?? null) : null);
        if (!is_numeric($value) || !is_finite((float)$value) || abs((float)$value) > 3.402823466e38) {
            return null;
        }
        $position[$axis] = (float)$value;
    }
    return $position;
}

function OverlayLocation(int $index, string $role, string $label, array $position): array
{
    return ['index' => $index, 'role' => $role, 'label' => $label] + $position;
}

/** Preserve serialized actor-local translation independently of map projection. */
function OverlayLocalTranslation(mixed $transform): ?array
{
    if (!is_string($transform)) { return null; }
    $axes = explode(',', explode('|', $transform, 2)[0]);
    if (count($axes) !== 3) { return null; }
    return OverlayPosition(array_combine(['x', 'y', 'z'], $axes));
}

/** SaveStats "mystery" puzzles: hidden one-offs it keeps out of its static list. */
function GetOverlayMysteryPids(array $puzzleMap): array
{
    $pids = [];
    foreach ($puzzleMap as $entry) {
        $pid = filter_var($entry->pid ?? null, FILTER_VALIDATE_INT);
        if (($entry->family ?? '') === 'mystery' && $pid !== false && $pid > 0) { $pids[] = $pid; }
    }
    sort($pids, SORT_NUMERIC);
    return $pids;
}

/** Keep every remaining ID, including dynamic puzzles whose locations are unknown. */
function BuildOverlayData(array $puzzleMap, array $solvedPids, array $staticRemainingPids, array $hubRemainingPids, array $spawnRows = []): array
{
    $catalog = GetOverlayTypes();
    $map = [];
    foreach ($puzzleMap as $entry) {
        $pid = filter_var($entry->pid ?? null, FILTER_VALIDATE_INT);
        if ($pid === false || $pid <= 0) {
            continue;
        }
        if (isset($map[$pid])) {
            throw new RuntimeException("Duplicate puzzle ID: $pid");
        }
        $map[$pid] = $entry;
    }
    $solved = array_fill_keys($solvedPids, true);
    $markers = [];
    $unlocated = [];
    $counts = [];
    foreach (['static' => $staticRemainingPids, 'hub' => $hubRemainingPids] as $group => $ids) {
        $counts[$group] = ['remaining' => 0, 'located' => 0, 'unlocated' => 0, 'renderPoints' => 0];
        $ids = array_unique(array_map('intval', $ids));
        sort($ids, SORT_NUMERIC);
        foreach ($ids as $pid) {
            if ($pid <= 0 || isset($solved[$pid])) {
                continue;
            }
            if (isset($markers[$pid]) || isset($unlocated[$pid])) {
                throw new RuntimeException("Puzzle ID belongs to multiple source groups: $pid");
            }
            $counts[$group]['remaining']++;
            $entry = $map[$pid] ?? null;
            if ($entry === null) {
                $unlocated[$pid] = ['pid' => $pid, 'group' => $group, 'reason' => 'missing_metadata'];
                $counts[$group]['unlocated']++;
                continue;
            }
            $ptype = $entry->ptype ?? '';
            if (!isset($catalog[$ptype]) || $ptype === 'spawnSite') {
                throw new RuntimeException("Unsupported puzzle type for ID $pid: $ptype");
            }
            $record = [
                'pid' => $pid, 'ptype' => $ptype, 'category' => (string)($entry->category ?? ''),
                'zoneIndex' => (int)($entry->zoneIndex ?? -1), 'family' => (string)($entry->family ?? ''),
                'group' => $group, 'label' => $catalog[$ptype]['name'] . ' #' . $pid . (($entry->family ?? '') === 'mystery' ? ' (Mystery)' : ''), 'iconKey' => $ptype,
            ];
            $coordinates = $entry->coords ?? [];
            $reason = !is_array($coordinates) ? 'invalid_coordinates' : ($coordinates === [] ? ($group === 'hub' ? 'dynamic_location_not_in_metadata' : 'missing_coordinates') : null);
            $positions = [];
            if ($reason === null) {
                foreach ($coordinates as $coord) {
                    $position = OverlayPosition($coord);
                    if ($position === null) {
                        $reason = 'invalid_coordinates';
                        break;
                    }
                    $positions[] = $position;
                }
                // Mystery matchboxes (BP_MatchboxExternal/BP_MonolithMatch) are one-piece puzzles with a single anchor.
                $singleMatchbox = $ptype === 'matchbox' && count($positions) === 1 && ($entry->family ?? '') === 'mystery';
                if (($ptype === 'matchbox' && count($positions) !== 2 && !$singleMatchbox) || ($ptype === 'seek5' && count($positions) !== 6)) {
                    $reason = 'invalid_location_count';
                }
            }
            if ($reason !== null) {
                $unlocated[$pid] = $record + ['reason' => $reason];
                $counts[$group]['unlocated']++;
                continue;
            }
            $geometry = 'point';
            $locations = [];
            if ($ptype === 'matchbox' && count($positions) === 2) {
                $geometry = 'pair';
                foreach ($positions as $index => $position) {
                    $locations[] = OverlayLocation($index, 'box', 'Box ' . ($index + 1) . ' of 2', $position);
                }
            } elseif ($ptype === 'seek5') {
                $geometry = 'star';
                $localTransforms = array_values((array)($entry->{'DuplicatedObjectOfType-Seek5HiddenObject'} ?? []));
                foreach ($positions as $index => $position) {
                    $location = OverlayLocation($index, $index === 0 ? 'pillar' : 'object', $index === 0 ? 'Pillar' : 'Object ' . $index . ' of 5', $position);
                    $localPosition = $index > 0 && count($localTransforms) === 5 ? OverlayLocalTranslation($localTransforms[$index - 1]) : null;
                    if ($localPosition !== null) { $location['pentadLocalPosition'] = $localPosition; }
                    $locations[] = $location;
                }
            } elseif ($ptype === 'racingBallCourse' || $ptype === 'racingRingCourse') {
                $geometry = 'route';
                $isGlide = $ptype === 'racingRingCourse';
                $locations[] = OverlayLocation(0, $isGlide ? 'start' : 'courseAnchor', $isGlide ? 'Starting platform' : 'Course anchor', $positions[0]);
                $record['routePoints'] = $positions;
            } else {
                // A Sightseer's pin marks its photo pickup (see sightseer_metadata.php).
                $isSightseer = $ptype === 'viewfinder';
                $locations[] = OverlayLocation(0, $isSightseer ? 'pickup' : 'point', $isSightseer ? 'Photo pickup' : '', $positions[0]);
            }
            $markers[$pid] = $record + $positions[0] + ['geometry' => $geometry, 'locations' => $locations];
            $counts[$group]['located']++;
            $counts[$group]['renderPoints'] += count($locations);
        }
    }
    ksort($markers, SORT_NUMERIC);
    ksort($unlocated, SORT_NUMERIC);
    $markers = AssignOverlayPlaceholderZones($markers, $map);
    $clusterPuzzles = BuildOverlayClusterPuzzles($puzzleMap, $solved);
    foreach ($clusterPuzzles as $pid => $unused) {
        if (isset($markers[$pid]) || isset($unlocated[$pid])) { throw new RuntimeException("Cluster puzzle ID belongs to another source group: $pid"); }
    }
    $clusterSites = BuildOverlayClusterSites($spawnRows, $clusterPuzzles);
    $spawnSites = (array)BuildOverlaySpawnSites($spawnRows, $unlocated) + $clusterSites;
    ksort($spawnSites, SORT_STRING);
    $spawnSites = (object)$spawnSites;
    $counts['spawn'] = ['sites' => count((array)$spawnSites), 'renderPoints' => count((array)$spawnSites), 'visibleByDefault' => false];
    $counts['cluster'] = ['puzzles' => count($clusterPuzzles), 'sites' => count($clusterSites)];
    return ['markers' => (object)$markers, 'unlocated' => (object)$unlocated, 'spawnSites' => $spawnSites, 'clusterPuzzles' => (object)$clusterPuzzles, 'counts' => $counts];
}

/**
 * Every unsolved puzzle of a cluster's pool, by puzzle ID. None has a place of its own: the
 * game deals some of them onto the cluster's spots each time it starts.
 */
function BuildOverlayClusterPuzzles(array $puzzleMap, array $solved): array
{
    $puzzles = [];
    foreach ($puzzleMap as $entry) {
        $pid = filter_var($entry->pid ?? null, FILTER_VALIDATE_INT);
        if ($pid === false || $pid <= 0 || isset($solved[$pid]) || ($entry->family ?? '') !== 'cluster') { continue; }
        $cluster = OverlayClusterOfPool((string)($entry->cluster ?? ''));
        if ($cluster === null) { continue; }
        $puzzles[$pid] = ['pid' => $pid, 'ptype' => $cluster, 'pool' => (string)$entry->cluster, 'zoneIndex' => (int)($entry->zoneIndex ?? -1)];
    }
    ksort($puzzles, SORT_NUMERIC);
    return $puzzles;
}

/**
 * A cluster's spots, as sites only its own puzzles can stand on. The spawn table gives a
 * spot no zone, so it takes the zone most of its cluster's puzzles are filed under.
 */
function BuildOverlayClusterSites(array $rows, array $clusterPuzzles): array
{
    $catalog = GetOverlayTypes();
    $zoneVotes = [];
    foreach ($clusterPuzzles as $puzzle) {
        if ($puzzle['zoneIndex'] >= 1) { $zoneVotes[$puzzle['ptype']][$puzzle['zoneIndex']] = ($zoneVotes[$puzzle['ptype']][$puzzle['zoneIndex']] ?? 0) + 1; }
    }
    $sites = [];
    foreach ($rows as $row) {
        $row = (array)$row;
        $container = trim((string)($row['containerType'] ?? ''));
        $cluster = OverlayClusterOfPool(trim((string)($row['cluster'] ?? '')));
        $position = OverlayPosition($row);
        if ($cluster === null || $position === null || !isset($zoneVotes[$cluster]) || !str_starts_with(strtolower($container), 'cluster')) { continue; }
        $votes = $zoneVotes[$cluster];
        ksort($votes, SORT_NUMERIC);
        $zone = (int)array_search(max($votes), $votes, true);
        $siteId = 'site-' . substr(hash('sha256', json_encode([$container, (string)($row['localID'] ?? ''), $zone, $position], JSON_THROW_ON_ERROR)), 0, 16);
        $sites[$siteId] = [
            'siteId' => $siteId, 'ptype' => 'spawnSite', 'group' => 'spawn', 'iconKey' => 'spawnSite', 'cluster' => $cluster,
            'label' => $catalog[$cluster]['name'] . ' cluster spot', 'zoneIndex' => $zone, 'containerType' => $container, 'allowedTypes' => [$cluster],
            'geometry' => 'point', 'visibleByDefault' => false,
            'locations' => [OverlayLocation(0, 'possibleSpawn', '', $position)],
        ] + $position;
    }
    return $sites;
}

/**
 * SaveStats files every Mystery and every Lore Fragment under a placeholder zone (7, "Unknown
 * Zone"), which the map's per-zone pins, rows and counts would read as First Echoes. Use the zone
 * of the nearest located puzzle that has a zone of its own instead (horizontal distance; ties go
 * to the lower puzzle ID). References are every puzzle of a type the map shows, solved or not, so
 * a snapshot build zones them the same as a universal one; other entries can carry the
 * placeholder zone themselves.
 */
function AssignOverlayPlaceholderZones(array $markers, array $puzzleMap): array
{
    $placeholder = static fn(string $family, string $ptype): bool => $family === 'mystery' || $ptype === 'loreFragment';
    $catalog = GetOverlayTypes();
    $references = [];
    foreach ($puzzleMap as $pid => $entry) {
        $zone = (int)($entry->zoneIndex ?? -1);
        $coordinates = $entry->coords ?? [];
        if ($zone < 1 || !isset($catalog[$entry->ptype ?? '']) || $placeholder((string)($entry->family ?? ''), (string)($entry->ptype ?? '')) || !is_array($coordinates) || $coordinates === []) { continue; }
        $position = OverlayPosition($coordinates[0]);
        if ($position !== null) { $references[$pid] = $position + ['zoneIndex' => $zone]; }
    }
    ksort($references, SORT_NUMERIC);
    foreach ($markers as &$marker) {
        if (!$placeholder($marker['family'] ?? '', $marker['ptype'] ?? '')) { continue; }
        $best = null; $bestDistance = INF;
        foreach ($references as $refPid => $ref) {
            $distance = ($ref['x'] - $marker['x']) ** 2 + ($ref['y'] - $marker['y']) ** 2;
            if ($distance < $bestDistance) { $best = $refPid; $bestDistance = $distance; }
        }
        if ($best === null) { continue; }
        $marker['zoneIndex'] = $references[$best]['zoneIndex'];
        $marker['zoneInferredFrom'] = $best;
    }
    unset($marker);
    return $markers;
}

/** Possible hub containers, never an assignment of a puzzle ID to an active spawn. */
function BuildOverlaySpawnSites(array $rows, array $unlocated): object
{
    $catalog = GetOverlayTypes();
    $normalize = static fn(string $value): string => strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $value));
    $aliases = [];
    foreach ($catalog as $ptype => $type) {
        $aliases[$normalize($ptype)] = $ptype;
        $aliases[$normalize($type['name'])] = $ptype;
    }
    $needed = [];
    foreach ($unlocated as $puzzle) {
        if (($puzzle['group'] ?? '') === 'hub' && isset($puzzle['ptype'], $puzzle['zoneIndex'])) {
            $needed[$puzzle['zoneIndex']][$puzzle['ptype']] = true;
        }
    }
    $sites = [];
    foreach ($rows as $row) {
        $row = (array)$row;
        $zone = filter_var($row['zoneIndex'] ?? null, FILTER_VALIDATE_INT);
        $container = trim((string)($row['containerType'] ?? ''));
        if ($zone === false || !isset($needed[$zone]) || trim((string)($row['cluster'] ?? '')) !== '' || str_starts_with(strtolower($container), 'cluster')) {
            continue;
        }
        $position = OverlayPosition($row);
        if ($position === null) {
            continue;
        }
        $allowed = [];
        foreach (explode('|', (string)($row['ptypeList'] ?? '')) as $rawType) {
            $ptype = $aliases[$normalize($rawType)] ?? null;
            if ($ptype !== null && isset($needed[$zone][$ptype])) {
                $allowed[$ptype] = true;
            }
        }
        $allowed = array_keys($allowed);
        sort($allowed, SORT_STRING);
        if ($allowed === []) {
            continue;
        }
        $siteId = 'site-' . substr(hash('sha256', json_encode([$container, (string)($row['localID'] ?? ''), $zone, $position], JSON_THROW_ON_ERROR)), 0, 16);
        $allowed = array_values(array_unique(array_merge($sites[$siteId]['allowedTypes'] ?? [], $allowed)));
        sort($allowed, SORT_STRING);
        $label = 'Random-spot ' . implode(' / ', array_map(static fn(string $ptype): string => $catalog[$ptype]['name'], $allowed)) . ' site';
        $sites[$siteId] = [
            'siteId' => $siteId, 'ptype' => 'spawnSite', 'group' => 'spawn', 'iconKey' => 'spawnSite',
            'label' => $label, 'zoneIndex' => $zone, 'containerType' => $container, 'allowedTypes' => $allowed,
            'geometry' => 'point', 'visibleByDefault' => false,
            'locations' => [OverlayLocation(0, 'possibleSpawn', '', $position)],
        ] + $position;
    }
    ksort($sites, SORT_STRING);
    return (object)$sites;
}

/** Compatibility helper for callers that only need the located marker collection. */
function BuildFixedMarkers(array $puzzleMap, array $solvedPids): object
{
    $groups = ['static' => [], 'hub' => []];
    foreach ($puzzleMap as $entry) {
        if (isset($groups[$entry->family ?? ''])) {
            $groups[$entry->family][] = $entry->pid ?? 0;
        }
    }
    return BuildOverlayData($puzzleMap, $solvedPids, $groups['static'], $groups['hub'])['markers'];
}

function WriteMarkerJson(string $outputPath, array $document): void
{
    $json = json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
    $directory = dirname($outputPath);
    if (!is_dir($directory)) {
        throw new RuntimeException("Output directory does not exist: $directory");
    }
    $temporary = tempnam($directory, '.markers-');
    if ($temporary === false) {
        throw new RuntimeException('Unable to create temporary output.');
    }
    try {
        if (file_put_contents($temporary, $json) !== strlen($json)) {
            throw new RuntimeException('Unable to write complete marker output.');
        }
        if (!rename($temporary, $outputPath)) {
            throw new RuntimeException("Unable to replace marker output: $outputPath");
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
}
