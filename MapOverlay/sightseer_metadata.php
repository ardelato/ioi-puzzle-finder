<?php

declare(strict_types=1);

require_once __DIR__ . '/pentad_metadata.php';

/**
 * A Sightseer starts at a floating photo and is solved from the spot the photo was taken.
 * SaveStats gives the second (the camera); the pin marks the first. The native database
 * holds the photo's spot only for hand-placed (static) Sightseers, in SpawnTransform. A
 * daily one's photo is put somewhere new each launch, so its pin keeps the camera spot
 * here and the compass moves it to the live photo (SSRadarRefreshSites).
 */
function SightseerNativePickups(object $database): array
{
    $pickups = []; $found = false;
    foreach ($database->Exports ?? [] as $export) {
        foreach ($export->Data ?? [] as $field) {
            if (($field->Name ?? '') !== 'krakenIDToWorldPuzzleData') { continue; }
            if ($found || !is_array($field->Value ?? null)) { throw new InvalidArgumentException('Expected one native world-puzzle map.'); }
            $found = true;
            foreach ($field->Value as $pair) {
                if (!is_array($pair) || count($pair) !== 2 || !is_int($pair[0]->Value ?? null) || !is_string($pair[1]->Value ?? null)) {
                    throw new InvalidArgumentException('Invalid native world-puzzle map entry.');
                }
                // Cheap filter first: the map holds every puzzle in the game.
                if (!str_contains($pair[1]->Value, '"viewfinder"')) { continue; }
                $raw = json_decode($pair[1]->Value, true, 512, JSON_THROW_ON_ERROR);
                if (($raw['PuzzleType'] ?? '') !== 'viewfinder' || ($raw['ManualPlacement'] ?? false) !== true) { continue; }
                $spawn = PentadTransform($raw['SpawnTransform'] ?? null);
                if ($spawn === null) { continue; }
                $pickups[$pair[0]->Value] = array_combine(['x', 'y', 'z'], $spawn[0]);
            }
        }
    }
    if (!$found) { throw new InvalidArgumentException('Native database has no world-puzzle map.'); }
    return $pickups;
}

/** Move each static Sightseer's pin to its photo; report how many had one. */
function EnrichOverlaySightseerMetadata(array $overlay, ?object $nativeDatabase = null): array
{
    $pickups = $nativeDatabase === null ? [] : SightseerNativePickups($nativeDatabase);
    $markers = (array)$overlay['markers'];
    $coverage = ['static' => 0, 'staticWithPickup' => 0, 'daily' => 0];
    foreach ($markers as $pid => &$marker) {
        if (($marker['ptype'] ?? '') !== 'viewfinder') { continue; }
        if (($marker['group'] ?? '') === 'hub') { $coverage['daily']++; continue; }
        $coverage['static']++;
        $pickup = $pickups[$pid] ?? null;
        if ($pickup === null) { continue; }
        $coverage['staticWithPickup']++;
        $marker = array_replace($marker, $pickup);
        $marker['locations'][0] = array_replace($marker['locations'][0], $pickup);
    }
    unset($marker);
    $overlay['markers'] = (object)$markers;
    $overlay['sightseerPickupCoverage'] = $coverage;
    return $overlay;
}
