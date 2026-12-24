<div align="center">

# Islands of Insight Puzzle Finder

**Find nearby puzzles and track what's left, right on the world map and in your HUD.**

An addon for **Islands of Insight** (Windows) with the
[Offline Restored Mod v1.6](https://github.com/RiccTheThicc/RRMod_PuzzleFix/releases/tag/v1.6).

[![Latest release](https://img.shields.io/github/v/release/ardelato/ioi-puzzle-finder?include_prereleases&label=download)](https://github.com/ardelato/ioi-puzzle-finder/releases)
[![Tests](https://github.com/ardelato/ioi-puzzle-finder/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/ardelato/ioi-puzzle-finder/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/code-MIT-blue)](LICENSE)

[**Download**](https://github.com/ardelato/ioi-puzzle-finder/releases) ·
[Install](#install) ·
[Controls](#the-compass) ·
[Report a bug](https://github.com/ardelato/ioi-puzzle-finder/issues/new?template=bug_report.md)

![Walking past sandstone ruins under a pink sky, with the puzzle compass in the lower-left corner showing gold and teal puzzle pins and three custom map markers on its rim](docs/images/hero.jpg)

<sub>Hidden Cubes and Rings nearby, and three of your own map markers on the rim with their distances.</sub>

</div>

## Why I built this

Finishing Islands of Insight meant hunting down whatever I'd missed, and the
only way to see that was [SaveStats](https://github.com/RiccTheThicc/RRMod_PuzzleFix/tree/main/SaveStats_src),
the community tool that reads your save and draws your unsolved puzzles on a
map image. So my evenings went like this: run the script, open the image, line
it up with the in-game map, then wander around trying to find the spot.

Puzzle Finder puts that map **inside the game**. It adds puzzle filters to the
world map and a compass to your HUD, and reads your progress live: solve a
puzzle and its pin is gone. From there it grew into the parts of the game
that frustrated me most, **Hidden Pentads** and **Crystal Labyrinths**, and
more helpers are on the way.

## Features

- 🗺️ **Puzzle filters on the map.** A **Puzzles** tab in the map legend lists
  every puzzle type in the zone you're looking at, with how many you've solved.
  Tick any number of types to pin them on the map; hover a pin to see what it is.
- 📡 **A compass in your HUD.** Close the map and the ticked types follow you,
  each with its own icon. **^** and **v** mark puzzles above or below you.
- ✅ **Solved means gone.** Pins disappear as soon as the game counts a puzzle
  as solved. Rotating puzzles only show while the game has them out.
- 🎲 **Daily puzzles too.** Many puzzles rotate on a daily timer, some at a
  fixed spot, others, like Logic Grids, on a different spot each time. With
  **Show daily puzzles** on they're pinned where one is out right now, in teal
  so you can tell them from the gold puzzles that never move.
- 🧩 **Cluster puzzles.** Ascension, Underclued, Congruence, Myopia and Lost
  Grids each have a row under **Clusters**, with violet pins on the grids the
  game has put on that cluster's spots since you started it.
- ⭐ **Hidden Pentad helper.** Start a Pentad and the compass shows just its
  remaining relics.
- 📷 **Sightseer helper.** Sightseer pins mark the photo to pick up. Hold a
  photo and the compass points to where it's solved from.
- 🔷 **Crystal Labyrinth floors.** Inside a labyrinth, the compass draws the floor
  you're on.
- 🧭 **Your own map markers** always show on the compass, with the distance to
  far-away ones.
- 🟠 **Your return beacon** shows on the map and the compass, and you can fast
  travel to it from the map.
- ⌨️ **Your keys, your settings.** Rebind the compass keys, and everything you
  pick is remembered next time you play.

### On the map

<div align="center">
  <img src="docs/images/map-puzzles.jpg" alt="The world map of Serene Deluge with the Perspective category ticked and Hide landmarks on: puzzle pins across the zone with none of the game's own icons over them, and the Puzzles tab listing the categories with how many puzzles are left in each" width="800">
</div>

### Daily puzzles

<div align="center">
  <img src="docs/images/map-daily.jpg" alt="The world map of Verdant Glen with Logic Grid ticked and Show daily puzzles on: Logic Grid pins in dark discs among the game's landmark icons, gold-rimmed for the ones that never move and teal-rimmed for the ones out today" width="800">
  <br>
  <sub>Logic Grid ticked with <b>Show daily puzzles</b> on. Gold rims are Logic Grids that never move; teal rims are the ones the game has out right now, at a fixed spot or a random one.</sub>
</div>

### On the compass

<div align="center">

| Ticked puzzle types | Your map markers |
| :---: | :---: |
| <img src="docs/images/compass-types.jpg" alt="The compass showing six ticked puzzle types as gold- and teal-rimmed pins, with a ^ mark on one above you" width="220"> | <img src="docs/images/compass-markers.jpg" alt="The compass with three cyan arrows on its rim labelled 420 m, 1.2 km and 680 m, plus puzzle pins inside the ring" width="220"> |

</div>

### Sightseers

<div align="center">

| The photo to pick up | Holding it |
| :---: | :---: |
| <img src="docs/images/sightseer-photo.jpg" alt="A round floating photo beside a waterfall, with the compass in the lower-left corner showing a teal Sightseer pin at its centre" width="400"> | <img src="docs/images/sightseer-held.jpg" alt="Holding the photo, shown in the lower-right corner, in front of cliffs and floating orbs. The compass has dropped its other pins and shows one gold arrow on its rim labelled 71 m" width="400"> |

</div>

### Return beacon

<div align="center">

| On the compass | On the map |
| :---: | :---: |
| <img src="docs/images/beacon-compass.jpg" alt="A river between cliffs with the beacon's orange beam in the distance. The compass shows an orange arrow on its rim labelled 102 m" width="400"> | <img src="docs/images/beacon-map.jpg" alt="The world map of Serene Deluge with an orange marker arrow where the beacon stands and the game's Hold to fast travel prompt under it" width="400"> |

</div>

### Crystal Labyrinths

<div align="center">
  <img src="docs/images/labyrinth-left.jpg" alt="Standing on the glass second floor of a Crystal Labyrinth. In the lower-left corner the compass draws this floor as a lighter area inside its walls, with two dark cells where the floor is missing and a small gold mark for the way up, and reads Puzzle compass, Floor 2 of 2" width="600">
  <br>
  <sub>Floor 2 of 2. The lighter area on the compass is the floor; the two dark cells inside the walls are holes you'd fall through.</sub>
</div>

Inside a Crystal Labyrinth the compass switches to a floor plan of the level you
are on and zooms in until that floor just fits the ring from where you stand:

| Mark | Meaning |
| --- | --- |
| Lighter area | Floor you can stand on. Where the plan stays dark there is no floor: a trap door or an open drop |
| White lines | Solid walls |
| Light-blue lines | Glass walls |
| Gold **^** | A way up (in a handmade labyrinth, a jump pad) |

While the plan is drawn, the labyrinth's own pin is hidden and other puzzles'
pins don't carry their **^** / **v** height marks, so the gold **^** is the
only arrow on it.

*Floor N of M* appears under the ring, also in labyrinths you've already
solved. Hub labyrinths are drawn, and so are the handmade ones: the seven in
the Vault of the Vitric, the five side labyrinths and the entry hall of the
Glass Temple, the two in the Archipelago of Curiosities and the one in Shady
Wildwood's *Scurry, Hurry* quest. The Glass Temple's final labyrinth is drawn
level by level from the ground you can stand on; its ways up aren't marked.

### Hidden Pentad

<div align="center">

| Before you start | Started: five relics | Two found: three left |
| :---: | :---: | :---: |
| <img src="docs/images/pentad-1.jpg" alt="Compass before the Pentad starts" width="180"> | <img src="docs/images/pentad-2.jpg" alt="Compass after starting: five relics" width="180"> | <img src="docs/images/pentad-3.jpg" alt="Compass after two relics found: three left" width="180"> |

</div>

## Install

**You need:** Islands of Insight on Windows with the **full**
[Offline Restored Mod v1.6](https://github.com/RiccTheThicc/RRMod_PuzzleFix/releases/tag/v1.6)
installed, including its runtime components. Nothing else: no PHP, SaveStats or
build tools.

1. Download the latest `ioi-puzzle-finder-<version>.zip` from
   [**Releases**](https://github.com/ardelato/ioi-puzzle-finder/releases).
2. Close the game. In Steam, right-click **Islands of Insight** and choose
   **Manage → Browse local files**.
3. Extract the ZIP to a temporary folder and copy **only** the `.pak` file into:

   ```text
   IslandsofInsight/Content/Paks/
   ```

   Keep its filename. The `ZZ_` prefix makes it load after the base mod.
4. Start the game, open the map, then open the **Puzzles** tab in the map legend
   (lower right) and tick one or more puzzle types.

**Updating:** close the game and copy the new `.pak` over the old one. Coming from 0.1.0, when this addon was called Puzzle Radar? Delete `ZZ_IOIPuzzleRadar_P.pak` from `Paks` too, or both copies load. Your settings start fresh; you can delete the old `IOIPuzzleRadar.sav` from `Saved\SaveGames`.

**Uninstalling:** close the game and remove the Puzzle Finder `.pak` from `Paks`.
The base mod and your save are left untouched.

> [!IMPORTANT]
> Only download Puzzle Finder from this repository's
> [Releases](https://github.com/ardelato/ioi-puzzle-finder/releases) page. A copy
> from anywhere else may have been changed. Each release also lists a SHA-256
> checksum, for anyone who wants to confirm the file is exactly what was published.

## Using it

### The map panel

The map legend in the lower right has three tabs: **Legend** (the game's own),
**Puzzles** and **Compass**, along its bottom edge. The panel is only as tall as
the open tab needs. The gold tab on its top edge folds it down to the three tab
names, out of the map's way; click a name to open that tab again. Folded or
open, it comes back the way you left it. The map ignores the cursor while it's
over the panel.

**Puzzles** follows the zone selected on the map:

- The header shows the zone and, at the end of its line, how many puzzles are
  left to solve there.
- The list shows categories (Wall Slabs, Airborne, Puzzle Box and the like)
  with how many puzzles are *left* at the end of each row. With daily puzzles
  on, that counts the ones out right now; the number changes as they rotate.
  Counts fill in over a few seconds after opening the map or changing zone.
- Tick a category to tick every type in it. Its arrow opens it into its
  types, which you can tick one by one. A type that belongs to several
  categories is listed under each and has one tick: change it in one place
  and it changes in the others. A half-filled tick on a category means some
  of its types are ticked. Types in no category sit under **Other**.
- The arrow beside **CATEGORIES** closes every open category at once, or
  opens them all when none is open. It doesn't change any tick.
- Type in the search box to narrow the list by type or category name;
  the **All** and **Clear** buttons tick or untick every type, or only the
  ones the search matches while one is typed.
- **Hide completed** removes finished types from the list. Ticked types stay so
  you can untick them. A type with nothing left right now counts as completed;
  it comes back by itself when a daily rotation brings more.
- **Hide landmarks** takes the game's own icons off the map (Enclaves, Trials,
  Pillars of Insight, Monoliths, Clusters, Great Pearls and the rest), so a pin
  sitting under one shows. The game always draws its icons over pins. Great
  Pearls go too, so switch it off again to fast travel.
- **Show daily puzzles** (on to start with) pins the puzzles the game rotates on
  a daily timer, and counts them. They show in teal, with their type's icon,
  only while the game has them out and you haven't solved them. Some sit at a
  fixed spot; others, such as Logic Grids, land on a random spot each time and
  appear a few seconds after the compass finds them. The Skydrops and Armillary
  Rings the game scatters as you play are pinned the same way, where they are
  right now. Switch it off to see and count only the puzzles that never move.
- **Clusters** is a category like the others, listed in the zones that have
  one: Ascension and Underclued in Lucent Waters, Congruence in Autumn Falls,
  Myopia in Serene Deluge and Lost Grids in Verdant Glen. The game deals new
  grids onto a cluster's spots each time it starts, not on the daily timer,
  so these have no switch: tick a cluster and its unsolved grids are pinned
  in violet, named like "Ascension Cluster" on hover. A row's count is the
  unsolved grids out right now, not what's left of the cluster's whole pool;
  restart the game for the next ones.

**Compass** holds **Show puzzle compass**, the range (50 to 400 m) and size
choices, and the compass keys.

<div align="center">

| The Puzzles tab | The Compass tab |
| :---: | :---: |
| <img src="docs/images/puzzles-tab.jpg" alt="The Puzzles tab for Verdant Glen: 581 left at the end of the zone line, a search box, the All and Clear buttons, the categories with how many are left in each, Wall Slabs opened to its two types, Perspective ticked and others half-ticked, and the Show daily puzzles, Hide completed and Hide landmarks switches below" width="300"> | <img src="docs/images/compass-tab.jpg" alt="The Compass tab: Show puzzle compass, range and size choices, and the Keys section with F8, F3, F4 and F10 and a Reset button, just after a reset" width="300"> |

</div>

### The compass

| Default key | Action |
| :---: | --- |
| <kbd>F8</kbd> | Show or hide the compass |
| <kbd>F3</kbd> | Zoom in |
| <kbd>F4</kbd> | Zoom out |
| <kbd>F10</kbd> | Cycle the display size |

**To change a key**, open the map's **Compass** tab, click the key next to the
action and press the new one. **Esc** cancels; mouse buttons and Shift, Ctrl,
Alt or Cmd on their own aren't accepted. Choosing a key another compass action
already uses swaps the two, and **Reset** restores the defaults. The compass
doesn't check the game's own bindings, so avoid keys you use to play.

- The number under the compass is its **range**, not the distance to a puzzle.
- **^** / **v** mark puzzles more than 10 metres above or below you (not inside a
  Crystal Labyrinth, where **^** marks the way up).
- Your custom map markers always appear: in range at their position, farther
  away as a cyan arrow on the rim with their distance.
- Your return beacon always appears too, as an orange marker arrow: in range at
  its position, farther away as an orange arrow on the rim with its distance.
  On the map, hold the mouse on its pin to fast travel to it.
- The compass hides during menus and puzzle input, and comes back afterwards.

### Saved settings

Your ticked types, **Hide completed**, **Hide landmarks**, **Show daily puzzles**, the compass
switch, range, size and keys
are saved as you change them and restored the next time you play. They live in
`IOIPuzzleFinder.sav` in the game's `Saved\SaveGames` folder, apart from your
progress save. Delete that file to start over with the defaults.

## Questions

<details>
<summary>Does it change my save?</summary>

No. Puzzle Finder only reads your progress so it can hide solved puzzles. Its
own settings go in a separate `IOIPuzzleFinder.sav`. Removing the `.pak` puts
the game back exactly as it was.

</details>

<details>
<summary>Why don't I see every daily (Hub) puzzle?</summary>

Many puzzles rotate on a daily timer: the game brings some out, then swaps them
for others. A daily puzzle gets a pin only while the game has it out, and only
if you haven't solved it before. One you solved in an earlier rotation can come
back out, but it stays solved and gives nothing, so it isn't pinned.

Some daily puzzles, like Logic Grids, land on a random spot each time. The
addon looks up where the game put them as you play, so their pins take a few
seconds to appear. Restarting the game doesn't bring new daily puzzles; only their timer does.

Most Skydrops are different again: the game keeps putting new ones in the sky
and takes each away after about an hour. They're pinned in teal while they're
there, so the Skydrop count moves as you play.

</details>

<details>
<summary>The Puzzles tab doesn't appear</summary>

Check that the `.pak` is directly in `IslandsofInsight/Content/Paks/` (not in a
subfolder), that its filename still starts with `ZZ_`, and that the full Offline
Restored Mod v1.6 is installed.

</details>

<details>
<summary>The game won't start after installing</summary>

Close the game and remove the Puzzle Finder `.pak` from `Paks`. Make sure only
one Puzzle Finder package was installed and that the base mod is complete, then
[open an issue](https://github.com/ardelato/ioi-puzzle-finder/issues/new?template=bug_report.md)
saying whether removing the addon fixed it.

</details>

## Compatibility

- Built and tested against the **Offline Restored Mod v1.6**. Other base-mod
  versions are untested.
- Other mods that replace the world map or the gameplay HUD can conflict.
- At most 24 nearby points are drawn on the compass at once; very dense areas may
  take a few updates to settle.

## Reporting a bug

[Open an issue](https://github.com/ardelato/ioi-puzzle-finder/issues/new?template=bug_report.md)
with the addon version, the ticked puzzle types, where you were and the steps
to reproduce. A screenshot helps for anything visual. Please remove account
IDs and personal paths from logs, and don't attach save files.

## For developers

The addon is generated rather than hand-made. Islands of Insight runs on Unreal
Engine 4.27, and modders don't have the game's editor project, so a PHP and
PowerShell pipeline does the editor's job:

1. **Extract** the world map, HUD and puzzle database from the installed mod
   with UnrealPak, and decode them to JSON with UAssetGUI.
2. **Catalog** every puzzle location by combining SaveStats' data with the
   game's puzzle database.
3. **Generate** the map panel and compass as new Blueprint classes, writing their
   logic directly as Kismet bytecode, plus map markers and icon textures.
4. **Verify** by re-encoding everything, decoding it again and checking it
   matches what was generated, with the game's own functions left unchanged.
5. **Pack** a `.pak` that asks the game's own progression system what's solved
   and what's out, live.

- [docs/BUILDING.md](docs/BUILDING.md): building from your own game install.
  The synthetic test suite runs without any game files: `.\scripts\test.ps1`.
- [docs/RELEASING.md](docs/RELEASING.md): how releases are packaged and published.
- [CONTRIBUTING.md](CONTRIBUTING.md): issues and pull requests.

## Credits and license

Thanks to Rushin, [RiccTheThicc](https://github.com/RiccTheThicc), meltdown and
the Islands of Insight community for the
[Offline Restored Mod](https://github.com/RiccTheThicc/RRMod_PuzzleFix) and
[SaveStats](https://github.com/RiccTheThicc/RRMod_PuzzleFix/tree/main/SaveStats_src),
which this addon builds on.

The source code is [MIT licensed](LICENSE). Game assets keep their owners'
rights; see [NOTICE](NOTICE) and the
[third-party notices](THIRD_PARTY_NOTICES.md) for credits and asset provenance.

*Not affiliated with or endorsed by the game's developer or publisher.*
