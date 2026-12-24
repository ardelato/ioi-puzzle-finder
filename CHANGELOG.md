# Changelog

## Unreleased

- Inside a Crystal Labyrinth the compass no longer shows a stray **v** or
  **^** in the middle of the floor plan. It was the labyrinth's own puzzle pin
  saying it sat more than 10 metres below or above you, and it read as a way
  down or up that wasn't there. While you're inside, that labyrinth's pin is
  hidden and other puzzles' pins drop their **^** / **v**, so the only **^**
  on the plan is the floor's way up. Both come back when you step out.
- Inside a Crystal Labyrinth the compass now draws the floor itself, as a
  lighter area under the walls, so anywhere the plan stays dark is a drop.
  This replaces the reddish trap door squares. Only the way up is marked, with
  a gold **^**; the **v** marks are gone. The view zooms in until the floor
  just fits the ring from where you stand, wall lines get thinner on large
  floors, and the plan stays on while you stand on a handmade labyrinth's top
  level.
- The compass draws nine more handmade Crystal Labyrinths: the five side
  labyrinths, the entry hall and the final labyrinth of the Glass Temple, the
  two in the Archipelago of Curiosities and the one in Shady Wildwood's
  *Scurry, Hurry* quest. The final labyrinth is open walkways and stone
  floors rather than walled rooms; each of its levels is drawn from the ground
  you can stand on, without marks for its ways up.
- The map panel covers less of the map, most of all on a 1920x1080 screen,
  where it ran into the quest tracker. Its **Legend**, **Puzzles** and
  **Compass** tabs now sit along its bottom edge, the panel is only as tall
  as the open tab needs, and the gold tab on its top edge folds it down to
  the three tab names. Click a name to open that tab again. Folded or open,
  it comes back the way you left it.
- The compass fills in sooner with many types ticked. After **All**, or a
  few big categories, it used to show nothing new until it had searched
  every ticked type around you, which took from several seconds to over
  fifteen and started again as you walked. It now searches outward from
  where you stand and shows each pin as it finds it: the nearest are
  usually there in under a second and the rest follow, also while walking.
- The Puzzles tab's **CATEGORIES** line has an arrow of its own: click it to
  close every open category at once, or to open them all when none is open.
  Ticks don't change.
- Cluster puzzles are on the map and compass. Ascension, Underclued,
  Congruence, Myopia and Lost Grids each have a row under a new **Clusters**
  category in their own zone. Tick one and the unsolved grids the game has
  on that cluster's spots are pinned with a violet rim; the row counts the
  ones out now. The game deals new grids when it restarts, so they don't
  follow **Show daily puzzles**. Your ticked types reset once with this
  update, because the list of types grew.
- Lore Fragments are listed again: their row under **Other** now shows in
  each of the five zones, with the fragments that sit there, and they count
  in that zone's *N left*. Before, the row was hidden on all five.
- Puzzles that stand within a step or two of each other each get their own
  map pin. The game's map folded pins closer than about 1.5 m into one, so
  one puzzle could show its neighbour's icon while the neighbour had no pin
  at all. Such pins are now drawn about 2 m apart; the compass still points
  at each puzzle's true spot.

## 0.4.0 (2026-12-01)

- The Puzzles tab now lists the players' puzzle categories (Wall Slabs,
  Airborne, Puzzle Box and the rest) in place of one long list of types.
  Tick a category to tick every type in it at once; its arrow opens it to
  tick single types. A type in several categories is listed under each and
  shares one tick, and a category with only some types ticked shows a
  half-filled tick. Types in no category are under Other. The search box
  matches category names too. A new **All** button beside **Clear** ticks
  every type; with a search typed, both act only on the types it matches.
- Sightseer pins now mark the photo you pick up to start one, not the spot
  it's solved from. A daily Sightseer's photo sits somewhere new each time
  you start the game, up to 180 metres from the old pin, which is why
  walking to a daily Sightseer pin often found nothing. Once you hold a
  photo, the other Sightseer pins leave the compass and it shows where that
  photo is solved from, like your custom map markers: a gold arrow on the
  rim with its distance when it's out of range. Put the photo away or solve
  it and the pickups are back. The game puts the photo back when you open
  the map, so the map shows pickups only.
- Skydrops and Armillary Rings the game puts out at random spots now have
  pins. The addon only knew the ones that never move, so most sky orbs and
  many rings you could see in the world had no pin on the map or compass.
  They're pinned where the game put them this session, in teal like other
  daily puzzles, and count in *N left* while **Show daily puzzles** is on.
  Skydrops come and go about hourly, so their count moves as you play.
- New **Hide landmarks** switch on the Puzzles tab. The game draws its own
  map icons (Enclaves, Trials, Pillars of Insight, Monoliths, Great Pearls)
  over puzzle pins, so a pin under one couldn't be seen: a type could read
  "4 left" with no pin in sight. Switched on, those icons leave the map and
  every pin shows; switched off, they're back. Great Pearls go too, so
  switch it off to fast travel. It's saved like the other switches.
- The "Saved. Restored next time you play." line is gone from the Puzzles
  and Compass tabs. Settings are still saved.
- The Puzzles tab no longer jumps when you click a zone on the map. The
  "Counting puzzles..." line that pushed the list down and back up is gone:
  while a zone counts, dots show where its *N left* lands. With **Hide
  completed** on, the list waits for the count instead of showing types
  that then drop out.
- With the compass switched off, daily puzzles at random spots (Logic Grid,
  Match Three, Phasic Dial and the like) show on the map and count in the
  Puzzles tab again. They only appeared while the compass was on; with it
  off those types had no pins and read as none left.
- Your return beacon now shows on the map and the compass. On the map it's
  an orange marker arrow where the beacon stands; hold the mouse on it to
  fast travel there, as with a Great Pearl, instead of finding its beam in
  the sky. On the compass it shows like your custom map markers: at its
  spot in range, farther away as an orange arrow on the rim with its
  distance. The Legend tab names the new pin.

## 0.3.2 (2026-12-01)

- The compass stays up while the experience and mastery bar shows after a
  solve, instead of blinking out until the bar leaves. It still hides
  under the map, the pause menu and puzzle input.

## 0.3.1 (2026-11-30)

- The Puzzles tab's search box now hides ticked types that don't match too,
  instead of keeping every ticked type listed whatever you type. A type the
  search hides stays ticked, and its pins stay on the map and compass; clear
  the search to see it again.
- The compass shows its pins straight away when it comes back (after you
  show it again, a solve or a menu) or when you change what it shows,
  instead of going blank for about a second; it drops only the pins that
  no longer apply and finds new ones behind them.

## 0.3.0 (2026-11-28)

- Replace **Show random-spot puzzles** with **Show daily puzzles**, on to start
  with. It covers every puzzle the game rotates on a daily timer, at a fixed
  spot or a random one; switched off, the map, compass and counts show only
  the puzzles that never move. Your old random-spot setting isn't carried
  over.
- Draw every map and compass pin as its type icon on a dark disc, so it reads
  on any ground: a gold rim for puzzles that never move, a teal rim for daily
  ones. A random-spot pin shows the type of the puzzle standing there instead
  of a **?**.
- The Puzzles tab counts what's *left* to solve for each type and the zone,
  at the end of each line, instead of *solved / total*, since daily puzzles
  make the total change with every rotation. A random-spot daily puzzle
  counts once the compass has found it, so the counts match the pins.
- **Hide completed** hides any type with nothing left right now, daily puzzles
  included; it comes back when a rotation brings more. A ticked type it hides
  stays ticked.
- Daily pins stay hidden until the game's list of what's out is in, instead
  of every daily pin in the zone showing for a moment after loading or a
  rotation.
- Daily pins' hover labels read "Daily", and a random-spot one names its
  puzzle, such as "Pattern Grid - Daily".
- Keep your own key bindings from Settings > Controls. Registering the
  compass keys reset every game action to its default key (sprint, crouch
  and the rest), so rebinds looked saved but didn't work in play.
- Fix a large frame-rate drop with the addon installed (reported as 60 FPS
  falling to 20-40). Every map pin carried one of the game's map-marker
  emitters, and the game spends time each frame on every one, hidden or not:
  19,020 of them cost about a third of the frame rate. Pins are now data
  inside the map. Their markers are created when the map shows them and
  destroyed when it closes, so the game runs as fast as without the addon.
  The package shrinks from 39 MB to 15 MB.
- Map pin hover labels now separate their parts with hyphens instead of
  vertical bars, for example "Logic Grid #4 - Static - Location".
- Do less in the background. The compass finds random-spot puzzles with
  direct lookups and rests when nothing has changed, and its background work
  pauses while it's hidden and the map is closed. It no longer rescans while
  you stand still. The map stops recounting zones and searching for the
  compass several times a second, and settings are saved once a change
  settles instead of on every click.
- A random-spot puzzle that spawns can take a few seconds longer to appear on
  the compass and map.
- The expanded zone view now draws on top of the map's Puzzles panel. On
  screens narrower than ultrawide the panel covered its right side.
- Clicks in the Puzzles panel no longer pass through to the map. A left,
  right or middle click on a gap between rows, on any tab, used to open or
  move whatever sat on the map underneath.

## 0.2.0 (2026-11-25)

- Rename the addon to Puzzle Finder, since Offline Restored Mod has its own
  Puzzle Radar powerup. The package is now `ZZ_IOIPuzzleFinder_P.pak`: delete
  `ZZ_IOIPuzzleRadar_P.pak` from `Paks` when upgrading so only one copy loads.
- Call the HUD circle the puzzle compass: the map tab is **Compass**, its
  switch **Show puzzle compass** and its keys **Show / hide compass** and
  **Cycle compass size**.
- Settings now live in `IOIPuzzleFinder.sav`, so ticked types, range, size and
  keys start from the defaults once after upgrading. The old
  `IOIPuzzleRadar.sav` can be deleted.

## 0.1.0 (2026-11-24)

First public release. Changes since the private beta 1:

- Rename the addon package to `ZZ_IOIPuzzleRadar_P.pak`. Move the beta 1 package
  out of the game's `Paks` folder before installing the renamed package.
- Move puzzle filters into the map legend as **Legend / Puzzles / Radar** tabs,
  replacing the lower-left panel and its separate toggle. The map no longer
  reacts to the cursor while it is over the panel.
- Select any number of puzzle types; none are selected by default. The radar
  shows every selected type with per-type pin icons.
- Follow the map's selected zone: list only the types found there, show
  *solved / total* per type (fixed plus currently active Hub puzzles), and
  query map pins for that zone only.
- Add a search box and a **Hide completed** switch; list types by their
  displayed name.
- Restyle the panel: solid backdrop, gold diamond checkboxes, switches, game-
  style buttons and range / size choices on the Radar tab.
- Rebind the radar keys on the Radar tab: click a key and press a new one.
  A key another radar action uses is swapped; **Reset** restores F8 / F3 /
  F4 / F10.
- Save settings between sessions: ticked types, Hide completed, Show
  random-spot puzzles, the radar switch, range, size and keys are kept in their own `IOIPuzzleRadar.sav`
  slot (never the progress save) and restored at start.
- Replace **Show possible sites** with **Show random-spot puzzles**. Instead
  of every spot a random-spot Hub puzzle could use, most of them empty, it pins
  only the spots where the game has a live, unsolved puzzle of a ticked type,
  on the map and the radar. Pins appear after a few seconds and clear when the
  puzzle is solved.
- Show your custom map markers on the radar whatever types are selected: the
  map marker icon within range, otherwise a cyan rim arrow with the distance.
  An enabled radar now stays on screen with no puzzle type ticked.
- Stop inactive Hub puzzles flashing on the map after ticking a type: Hub
  availability is now tracked for every Hub type in the background instead of
  restarting on each selection change.
- Show the current floor of a Hub Crystal Labyrinth on the radar: solid and
  glass walls, gaps in the floor, passages up and down, and *Floor N of M*.
  The radar fits the labyrinth while you are inside, also for labyrinths
  already solved. The seven handmade labyrinths in the Vault of the Vitric are
  drawn too, with jump pads as the passages up and down; other handmade
  labyrinths are not yet.

## 0.1.0-beta.1

First private beta.

- Add world-map filters with puzzle icons and hover labels; select one puzzle
  type at a time.
- Add a gameplay radar with zoom, display-size controls and F3/F4/F8/F10 shortcuts.
- Read live completion so solved puzzle pins disappear without rebuilding,
  including collected lore and monolith fragments.
- Follow the game's current fixed Hub puzzle selection.
- Focus active Hidden Pentads on their uncollected relics.
- Offer optional possible spawn-site pins for the selected type.
- Build a universal location catalog without a player save.
- Separate addon source and packaging from the Offline Restored Mod checkout.

Requires the full Offline Restored Mod v1.6. Variable-location puzzles are not
assigned to potential spawn sites. Rendered performance and compatibility with
other map/HUD mods still need beta gameplay feedback.
