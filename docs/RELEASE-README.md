# Islands of Insight Puzzle Finder

Puzzle filters for the world map and a nearby-puzzle compass for the gameplay HUD.
Requires Islands of Insight on Windows and the full **Offline Restored Mod v1.6**,
installed from https://github.com/RiccTheThicc/RRMod_PuzzleFix/releases/tag/v1.6.
SaveStats and build tools are not needed to play.

Project page, updates and bug reports: https://github.com/ardelato/ioi-puzzle-finder

## Install

1. Close the game. In Steam, choose **Islands of Insight → Manage → Browse local
   files**.
2. Move any previous package of this addon out of the game's `Paks` folder.
   Version 0.1.0 was named `ZZ_IOIPuzzleRadar_P.pak` (when the addon was called
   Puzzle Radar) and earlier test builds `ZZ_SaveStatsMap_P.pak`. Keep just one
   package of this addon installed.
3. Copy only `ZZ_IOIPuzzleFinder_P.pak` from this archive into the game's
   `IslandsofInsight/Content/Paks` folder:

   ```text
   IslandsofInsight/Content/Paks/ZZ_IOIPuzzleFinder_P.pak
   ```

   Keep the filename so this addon loads after the base mod. The README,
   notices and checksums can stay in the temporary folder.
4. Start the game, open the world map, then open the **Puzzles** tab in the map
   legend (lower right) and tick one or more puzzle types.

Keep all Offline Restored Mod files installed. To uninstall this addon, close
the game and remove `ZZ_IOIPuzzleFinder_P.pak` from the `Paks` folder.

## Use

The map legend has three tabs: **Legend** (the game's own), **Puzzles** and
**Compass**. The gold tab on its top edge folds it down to the three tab names;
click a name to open that tab again. **Puzzles** lists the puzzle categories in the zone selected on the
map, with how many puzzles are *left* in each. Tick a category to pin every type
in it, or open it with its arrow and tick single types; hover a pin for its name
and ID. Use the search box, **All**, **Clear** and **Hide completed** to manage
the list. The game draws its own map icons over pins: switch on **Hide
landmarks** to take them off the map so every pin shows, and off again to fast
travel from a Great Pearl.

Leave **Show puzzle compass** on (Compass tab) and close the map to see the ticked
types on the compass in the lower-left corner. Your custom map markers and
your return beacon always appear on it. On the map, the return beacon is an
orange marker arrow: hold the mouse on it to fast travel there.

| Default key | Action |
| --- | --- |
| F8 | Show/hide compass |
| F3 / F4 | Zoom in / out |
| F10 | Cycle display size |

To change a key, open the Compass tab, click the key next to the action and press
the new one; **Reset** restores the defaults. Avoid keys you use to play.

Your ticked types and compass settings are saved as you change them and restored
the next time you play. They are kept in `IOIPuzzleFinder.sav` in the game's
`Saved\SaveGames` folder, apart from your progress save; delete that file to
start over with the defaults.

The distance below the compass is its radius, not the distance to a particular
puzzle. Up/down carets mark points more than 10 metres above or below you.

Solved puzzle pins disappear from both views using live progress. Matchbox
pairs disappear together. An active Hidden Pentad focuses the compass on its
remaining relics. A Sightseer pin marks the photo to pick up; while you hold a
photo, the compass shows only the spot it's solved from (opening the map puts
the photo back). **Show daily puzzles** (Puzzles tab, on to start with) pins
the puzzles the game rotates on a daily timer, in teal, only while one is out
and you haven't solved it; ones that land on a random spot, such as Logic Grids,
appear a few seconds after the compass finds them. The Skydrops and Armillary
Rings the game scatters as you play are pinned the same way. Switch it off to
see and count only the puzzles that never move.
Inside a Crystal Labyrinth, the compass draws the floor you are on: the lighter
area is floor, anything left dark is a drop, and a gold ^ is a way up.

## Feedback

Other mods that replace the same map or gameplay HUD assets can conflict.
Compatibility with base-mod versions other than v1.6 has not been established.

For a bug report, include the addon version, package SHA256 from `release.json`,
base-mod version, other map/HUD mods, ticked puzzle types, location, steps to
reproduce, compass radius/size and resolution/UI scaling. Include the puzzle ID
from the hover label when available. Remove account IDs and personal paths from
logs; do not post save files or full crash directories.

See `NOTICE`, `THIRD_PARTY_NOTICES.md` and `LICENSE` for credits and provenance.
This addon is not affiliated with or endorsed by the game's developer or publisher.
