# Testing a release

Test the exact package hash recorded in the release manifest (`release.json`). Use the
full Offline Restored Mod v1.6, and note any additional map or HUD mods. Keep an
ordinary save backup before testing; no debug save or console command is needed.

## Gameplay checklist

- Start the game and open/close the map. Confirm normal map controls, hover
  banners, quest panels and the map legend remain usable.
- Open the **Puzzles** tab, open a category with its arrow and tick several
  puzzle types, together and one at a time. Confirm each type's pins use its
  icon and **Clear** removes the addon pins. Change zone on the map and check
  the list, the *N left* counts and the pins follow it. Try the search box
  (a type name and a category name) and **Hide completed**.
- Open two categories, then click the arrow beside **CATEGORIES**: both
  should close and no tick or pin should change. Click it again: every
  category should open. The arrow points down while any category is open.
- Tick a category: every type in it should be ticked and pinned, and other
  categories sharing those types should show a half-filled tick. Untick one
  of its types under another category and check the tick changes in both
  places. **All** should tick every type; with a search typed, **All** and
  **Clear** should change only the types the search matches.
- Scroll the puzzle list to both ends. The wheel should stay with the list
  while the pointer is over it, without zooming the world map.
- Enable the compass, close the map and move/turn. Check F8, F3, F4 and F10,
  radius text, screen size and height carets. Open menus and a puzzle input
  screen; the compass should hide and resume appropriately. Solve a puzzle:
  the compass should stay up while the experience and mastery bar shows.
- On the Compass tab, rebind Zoom in to another key and check it works in play.
  Pick a key another compass action uses: the two should swap and the note
  should say so. Esc while picking keeps the old key; **Reset** restores
  F8 / F3 / F4 / F10.
- Tick a type with a pin under an Enclave or Trial icon and switch on
  **Hide landmarks**: the game's icons should go and the pin show. Switch it
  off: every icon, Great Pearls included, should be back, and fast travel
  from a Pearl should work.
- Tick two types, change range, size, Hide completed and Hide landmarks, then quit and restart
  the game. Everything, including rebound keys, should come back.
- Place two custom map markers, one near and one far. The near one should show
  its icon at its position; the far one a rim arrow pointing at it with its
  distance, turning as you turn. Untick every type: the compass should stay up
  with only the markers. Remove the markers and check they leave the compass
  while it stays up.
- Place a return beacon (look straight down and place a marker), then walk
  about 100 metres away. The compass should show an orange arrow on the rim
  with the distance, and the orange marker icon once the beacon is in range.
  Open the map: an orange marker arrow should stand where the beacon is, and
  the Legend tab should list **Return beacon (fast travel)**. Hold the mouse
  on the pin: the game's fast travel prompt should fill and put you at the
  beacon, with the map closed. Check a Great Pearl still fast travels as
  before, and that after restarting the game (which removes the beacon) the
  map and compass show no beacon.
- After a few seconds of play, open the map and tick a Hub type (e.g.
  Matchbox). Only currently active Hub puzzles should appear, with no brief
  burst of extra pins.
- Solve a visible puzzle. Its map and compass pins should disappear without a
  rebuild. For Matchboxes, both pins should disappear together.
- Activate a Hidden Pentad. Confirm the compass focuses on its relics. Collect
  one relic and check that only that relic disappears. Leave, complete or
  switch Pentads and check that focus changes correctly.
- Tick Sightseer with **Show daily puzzles** on and give it a few seconds.
  Walk to a teal Sightseer pin: the floating photo should be there. Pick it
  up: every other Sightseer pin should leave the compass, and the spot the
  photo is solved from should show instead, at its spot in range and as a
  gold rim arrow with its distance beyond it, also with Sightseer unticked.
  Put the photo away or solve it: the pickup pins should come back, without
  the solved one. Opening the map puts the photo back (the game does that),
  so the map keeps showing pickup pins. Repeat with a gold (static) Sightseer.
- Collect lore and a monolith fragment and check their markers disappear.
- Tick Logic Grid with **Show daily puzzles** on. After a few seconds, teal
  Logic Grid pins should appear on the map only where one is actually out,
  beside the gold ones that never move, and the compass should show them.
  Walk to one and check a puzzle is there; solve it and check both pins go
  and the row's count drops. Switch it off and check every teal pin goes and
  the counts drop to the gold puzzles only.
- Tick Skydrop and Armillary Rings with **Show daily puzzles** on. Teal pins
  should appear for the Skydrops and rings the game has scattered this
  session, beside the gold ones that never move, and each should be named
  "Skydrop - Daily" or "Armillary Rings - Daily" on hover. Walk to a teal one
  of each and check the puzzle is there; solve it and check its pin goes from
  the map and compass and the row's count drops.
- In Lucent Waters open **Clusters** (the last category before Other) and
  tick Ascension and Underclued. Violet pins should appear on the cluster
  islands, named "Ascension Cluster" or "Underclued Cluster" on hover, and
  each row should count the unsolved grids out now (at most 14 and 5). Check
  they stay with **Show daily puzzles** off. Solve one and check its pin
  goes from the map and compass and the row's count drops. Restart the game
  and check the pins and counts follow the new grids. Check Congruence
  (Autumn Falls), Myopia (Serene Deluge) and Lost Grids (Verdant Glen) are
  each listed in their own zone only.
- Tick **All**, close the map and watch the compass in a dense area: the
  nearest pins should be on it within about a second and the rest fill in
  behind them, at the 100 m and 400 m ranges, standing and walking. Pins
  already on the compass should stay while it searches again. Frame rate
  should be no lower than with one type ticked, and there should be no
  stutter ten times a second.
- Play in sparse and dense areas at several zoom levels. Report stutters or
  delayed compass updates with location and type; do not infer an FPS improvement
  solely from the engine regression tests.
- Load another existing save and check marker visibility follows that save's
  progress, not the previous one's.
- Enter a Hub Crystal Labyrinth and a handmade one (the Vault of the Vitric,
  the Glass Temple's side labyrinths, the Archipelago of Curiosities or the
  *Scurry, Hurry* quest in Shady Wildwood).
  The compass should show the current floor and *Floor N of M*, update as you
  change floors and return to normal when you leave. The lighter area should
  match the floor you can walk on, and a hole or drop should stay dark. With
  Crystal Labyrinths ticked, the labyrinth's own pin should disappear while
  you're inside, and no pin should show **^** or **v** there: on the third
  floor and up of a Hub labyrinth, the only arrow is the gold **^**. Walk
  the Glass Temple's final labyrinth too: the lighter area should match its
  walkways and stone floors on each level.

## What has already been checked

The universal build passed source/data/package checks, isolated
fresh/mixed/completed progress tests, special collection lookups, current Hub
availability, bounded index processing and active Pentad collection/reset tests.
The data covers 293 Pentads and 1,465 relics; focused native collection tests used
five cooked Pentads and 25 relics. Those checks establish regression evidence,
not rendered FPS, every monitor layout or compatibility with every other mod.
The extracted repository's build and package checks are recorded separately for
the actual release artifact.

## Report a problem

Include the addon version and package SHA256, base-mod version, other installed
map/HUD mods, ticked puzzle types, compass radius/size, and clear reproduction
steps. For a marker issue, include the hover puzzle ID when available. For a UI
issue, include display resolution and UI scaling with a screenshot.

A short relevant log excerpt or crash message can help. Remove account IDs,
personal paths and tokens before sharing. Do not attach a save, full crash
directory or private build inputs to a public issue by default.

If the game cannot start, close it and remove only
your Puzzle Finder package from `IslandsofInsight/Content/Paks/`. The private beta 1
package was named `ZZ_SaveStatsMap_P.pak` and 0.1.0 `ZZ_IOIPuzzleRadar_P.pak`. Later
builds use `ZZ_IOIPuzzleFinder_P.pak`. Retest with the full base mod installed, and report
whether that resolves the crash.
