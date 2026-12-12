# Events tests

Plain PHP, no WordPress: `tests/wp-stubs.php` gives hooks, options,
transients, the object cache, `wp_timezone()`, the REST classes and a
`$wpdb` over an in-memory SQLite database (PDO), so the section's own SQL
runs (`INSERT IGNORE` is read as SQLite's `INSERT OR IGNORE`, `query()`
answers the rows affected, and `GET_LOCK` answers `$GLOBALS['fh_lock_answer']`:
`'1'` by default, `'0'` or `null` in a test). Node tests use
`tests/dom-stub.js`, a small fake page with fake timers. Run from the
plugin root:

    for t in includes/sections/events/tests/*-test.php; do php "$t" || break; done
    for t in includes/sections/events/tests/*.test.js; do node "$t" || break; done

The two module runners (`modules-test.php`, `modules.test.js`) run every
`kinds/*/tests`, `styles/*/tests` and `themes/*/tests` file as its own
process, so a folder's own tests need no line here. CI also runs those
files directly (its pattern reaches into sub-folders), so each must run on
its own from the plugin root.

Helpers (not tests; run alone they do nothing): `wp-stubs.php`,
`core-fixtures.php` (the section loaded, the fixture folders added, an
invented 2031 event), `dom-stub.js` (its `html()` reads the markup the PHP
prints into the fake page, so a script is tested on the real screen),
`fixtures/live-page.php` and `fixtures/owner-screen.php` (print that real
markup as JSON for the two node tests below). Fixtures: `fixtures/kinds/fixture`,
`fixtures/styles/fixture`, `fixtures/themes/fixture` — found only when a
test adds `tests/fixtures/` through `fishotel_events_module_dirs`.

## The section before events as modules

| Test | Covers |
|---|---|
| `takeover-test.php` | Old plugin absent: the same five routes (spin needs `manage_options`), `/play/` + `/giveaways/` rules, query vars, shortcode; rules flushed once by the marker; the existing table and options read in place, none rewritten; a missing table created once with the old definition; the old plugin recognised by its file in any folder; one page under FisHotel Tools, none under Tools |
| `standdown-test.php` | Old plugin loaded: no route, rule, query var, template_redirect, shortcode or admin-post; marker cleared; the one notice on its screen and on the Plugins screen only |
| `scores-test.php` | Older slug `fishmas` joined into frenzy's standings/board; unclaimed slugs listed; token once (also two posts at once), minimum time, maximum score, name, other event's token; closed (403); 120 / 60 an hour (429) per visitor; Remove across both slugs |
| `wheel-test.php` | "Name, 3"; the old result → history line 1; a spin appends, refused while a winner stands; Pick another winner needs a reason, keeps the winner, draws only the rest with every entry one chance, takes a 3-entry winner out whole, refuses when nobody is left; the lines; the public view; through REST; Start a new drawing archives and empties |
| `giveaways-test.php` | Adding a drawing (slug rules), `fhe_events` still filters; a closed game's record and winners; the three groups and their order; pages escape every name, never print an IP hash, IP, e-mail or who spun; unknown record = null (404); shortcode = list |
| `record-guards-test.php` | Clear all scores after close → reopen → play archives the later rounds too; Remove after closing takes the name off the record and its winners; every drawing write holds the lock; a token whose delete removed nothing loses (two posts racing); names cut to 24; admin buttons need the capability and the nonce; a winner the history missed (the old plugin spun) becomes the next line and no earlier reason is rewritten; an added drawing shows its own words, the built-in one keeps its holiday words; titles escaped on both game pages; a slug stored data uses cannot be taken; names in other capitals are one person; an empty wheel is not listed; game cards count players; `/giveaways/` and a page with the shortcode send no-cache headers; switched off = rules flushed away once; old plugin back = rules flushed once without ours; an ordinary admin load runs no `SHOW TABLES`; "1 entry" in words |
| `pages-test.php` | frenzy.html byte for byte (sha256); wheel.html history written as text; placeholders filled and escaped; nonce only for the owner; files only from `games/` |

## Core (events as modules)

| Test | Covers |
|---|---|
| `record-test.php` | `Record::make()` shape; `check()` (exactly one winner standing, each line naming its own ranked row); `current_winners()` (a reason of spaces is none); `next_candidate()` by position; `set_aside()` (a reason needed, nobody left, no line standing, the by-hand path that types the next name); `only_adds()` refuses every change but a filled reason and appended lines / ranked rows, and any update that adds a second winner, leaves none, takes a reason of spaces or re-picks a row |
| `store-write-test.php` | `insert_once()` twice = true, false; `raw()` past the cache, the option caches cleared after a write; a stale `swap()` fails, a swap to the same value does not, the compare is BINARY; `change_defs()`: two racing adds get two ids, a sentence writes nothing, five lost races give up; `with_lock()`: `'0'` refuses, NULL proceeds, `'1'` proceeds and releases (also on a throw); `run_act()` reads inside the lock, writes commit → record → input in order, stops at the first failed write, refuses an unknown contest / kind and a winnerless record, and a record naming another contest or kind; the input compared with the text read before `act()` (another writer meanwhile = refused); a record kept, the summary written and the page purged even when the input write after it loses a race; a kind's `act()` that throws = a sentence, the lock given back; `Ctx::$source` (`screen` / `core`) and a site-only action refused from the screen; a truth of 0 locks; `take_id()` skips ids in use; a database whose MD5 differs from PHP's does not rebuild the summary on every read; a record row is never overwritten by any primitive; the summary rebuilt and the page purged after a record; `Store::is_open()` asks `fishotel_events_is_open`; `list` / `contest` / event words refused for a new drawing |
| `phase-test.php` | 8:59 / 9:00 / 9:01 PM in America/Chicago and in a UTC−6 offset; the same instant given in UTC; across the change to daylight saving time; upcoming before `from` 00:00; started / decided; `Clock::at()`, `shown()`, `utc()`, `from_utc()`, `zone_words()` (CST, UTC−6, UTC+5:30), `is_utc_zero()` (UTC and its other names: UCT, Etc/GMT+0, Etc/Greenwich …); `at()` reads a `datetime-local` value with seconds and a one-digit hour, and still refuses 24:00 / 21:60 |
| `registry-test.php` | The fixture kind, style and theme found with their keys and addresses; `boot()` adds one init action that boots each kind once; `style_for()` falls back to plain (missing, not fitting), `theme_for()` to fishotel; every bad folder (id, no manifest, not a kind, wrong id / namespace, parse error, throw, unknown shows / fits / places, missing files, a second folder with a taken id — kinds, styles and themes —, `plain`, an id ending in or doubling a dash) skipped and named; `kind_dir()` / `kind_url()`; a kind whose `id()` / `label()` / `shows()` / `ranked_grows()` throws skipped without taking the registry down; a `kind.php` its own test required first is used, a same-named class from elsewhere refused; a kind whose `boot()` throws named and no longer offered (also after `reset()`); no kind booted twice |
| `registry-source-test.php` | A kind folder's PHP read BEFORE it is required (no fatal error can take the site down): a copied folder still using its original's namespace (sorting after it, and before it: the original stays), a copy whose helper file kept the old namespace, no `act()`, `act()` static / private / a parameter too few / a wrong type / an extra one without a default, a method written twice, `keep()` not static, no class `Kind` — each skipped and named; a good kind (parent class and a function in its own helper file, an optional extra parameter, a widened type) loads; a second folder with a taken name names both folders (kinds, styles, themes); `declared()` reads PHP 7.4 and 8 tokens |
| `kind-faults-test.php` | A kind whose `facts()`, `label_for()`, `public_proof()`, `is_locked()`, `entries_help()` or `read_entries()` throws: the event page, its contest page, the other contest pages and the REST view still answer with core's stand-in; the owner's screen draws and names the folder and the method; `is_locked()` holds the settings ("could not be checked") |
| `core-fixes-test.php` | Every button posts what its page showed (`seen`): a second tab's Pick another is refused ("The winner changed … look again"), so is a stale Save the list, and a press without `seen`; the site's own acts are not checked; a stale contest / event Save is refused and its older words not kept (a contest added meanwhile does not make the event's Save stale); an event with a drawing started or a result stays on the Giveaways page (screen sentence, no button, refusal); "Next step" names a button only when it is there (no list yet; nothing to pick from); the drawing's entries help printed once; "9:00 PM"; `maxlength`; a kind's `owner_note()`; names without a right-to-left override or a control-character entity; `/giveaways/<x>/<y>/` with no event `<x>` left to WordPress's pages; a theme's `art.js` before its `theme.js` |
| `walk-fixes-test.php` | After the walks on real sites: a refused button gives back what was typed (a pasted drawing list, a by-hand name, a true weight, the contest and event forms) once, for this owner only, escaped, never after a refusal because the contest changed meanwhile; a kind's saved list in its box by the field's default; "Split into contests" leaves how the winner is picked unchosen (no button, no winner recorded, "choose it first"; the event's next step follows what is missing); 403 for a customer; the source check remembered per folder by file size, times and inode (never an older answer for a changed file, not remembered while a file has just changed); "do what the note below says" when the kind names what is missing; the opening post's announce day; a set-aside line "Name (winner from …) — set aside: …"; the Giveaways "Drawn" line beside event cards; a contest's Start fresh (practice rounds) archived but not listed, a Games tab clear listed as before; no second "Save the winner" on the Games tab while a contest uses the game (refused when forged); "Web address word" on the Games tab |
| `live-page.test.js` | On the real contest page markup with the real stage.js: a page opened before the closing time sets one timer and then polls; a poll's new phase makes the stage class, the strip band and the status words what a fresh page prints, and a result adds a reload link for the record; Watch printed hidden and shown by the script; Copy says "Copied" for a moment |
| `owner-screen.test.js` | On the real owner screens with the real event-admin.js: Copy says "Copied" for two seconds; a new event's web address word follows its title until the owner types one |
| `record-names-test.php` | The drawing's and the closest guess's records print names as core does: an entity typed in a name (`&#10;`, `&#x202E;`) is shown as typed, right-to-left override characters are left out, an ordinary entity is escaped once, the list as drawn keeps one line per entry |
| `view-test.php` | `View::build()` keys exactly as ARCHITECTURE §1.2; `result` null before the record; no seed or list in `started`; no truth in `closed`; no `by` / `who` / e-mail / IP at any depth; proof keys limited; plain and pretty links; seed pieces `{ from, gave }` (`View::PIECE_KEYS`) keep the givers' names; the default `record_html()` escapes names once; the default forum text; a contest whose kind is gone |
| `contract-test.php` | Over every folder on disk (and the fixtures): found and not skipped; the kind manifest rules, field types, `public_proof()` of a sample, no truth / seed in `facts()` or the view before a record, no private key in the view of a record, `record_html()` escapes, forum text names nobody who pressed, actions well formed, assets inside the folder, a README; `Registry::FIELD_TYPES` (with `hidden`); every action's fields keyed by name with the rules of `fields()` (no `payload`, no reserved name) in every phase; style and theme manifests |
| `contract.test.js` | `stage.js` API (`register`, `get`, `moment`, `reduced`, `places`, `shows`); plain's own promises (a sample of the first 40 names, `destroy()` before landing sends no winner moment, `still()` without a result does not throw); every style (plain and each folder): manifest, no request / outside address / copy of the draw, CSS scoped, BEHAVIOUR (three `Math.random` stubs, skip, played to the end, still: lands on `view.result.winners`; after Pick another (winner = `ranked[1]`) skip / end / still / reduced motion land on the winner, never `ranked[0]`; a winner moment; ≤ 200 name nodes with 3,000 entrants; names never as HTML); every theme: places, every pair core prints (`CORE_PAIRS`, whatever theme.json lists; a variable left out is core's default) and every listed pair ≥ 4.5 : 1 from `theme.css`, CSS scoped (`dress/*.css` too), no outside address but the SVG namespace, no `piles`; no copy of the draw in the section; the real event's words from `$FHE_FORBIDDEN_WORDS_FILE` (SKIPPED without it) |
| `modules-test.php` | Runs every `{kinds,styles,themes}/*/tests/*-test.php` as its own process; proves first it fails on a planted failing test |
| `modules.test.js` | The same for `*.test.js` |
| `standdown-core-test.php` | Old plugin loaded: no folder looked for, no kind booted, nothing on init, no `fishotel_events_is_open` filter, no route / rule / query var / shortcode / admin-post; without it (child process) the registry boots |
| `snapshot-test.php` | With the new rows empty: `/giveaways/`, `/giveaways/finale/`, `/giveaways/frenzy/`, an archived `record-1`, `[fishotel_giveaways]`, the board and wheel answers and both game files are byte for byte the base commit's (sha256); no new row written by showing them |

## Lands with the other tracks (one line each, written here once)

| Test | Covers |
|---|---|
| `event-pages-test.php` | (public pages) a fixture event on its event and contest pages, pretty and plain; not public = 404 for a visitor, a banner for the owner; places present and empty, keepout on the card and bar; no-cache headers; the REST view (1,800 polls in a clock hour per visitor, then 429; the next hour starts again); `replaces`; reserved words; the rule flushed once (`events-2`); stand-down; names escaped once |
| `stage.test.js` | (public pages) plain lands on the winner; Skip at once; reduced motion → still; the poll stops when hidden and once a result appears; 3,000 names → at most 200 name elements; `fh:moment` start / done / clear sent by core |
| `event-admin-test.php` | (owner screen) capability and nonce; split 4 × 3; the UTC tick; locked fields refused; remove refused when held; event words clashing with drawings or reserved words; the `payload` field whole; messages escaped; the Games tab unchanged but two lines; the game note escaped |
| `whole-event-test.php` | (integration) one invented event with the merged kinds through the owner's buttons: a by-hand winner; a drawing saved, drawn, finished with a payload the real `draw.js` makes in node, Pick another; a closest guess; a game's top score (the game closing itself, Confirm); the record written once and before any public winner; the view, REST view, event and contest pages show the winner and nothing private; one event card; Copy for the forum; what the drawing reads from the screen and the page; the `{field}` confirm; a theme layer never over the winner's name; not public; the old plugin loaded |
| `kinds/byhand/tests/byhand-test.php` | (kind byhand) record once; an empty name refused; pick another needs a reason and a name and keeps the earlier line; public proof only how / link; no `by` in the view; forum text |
| `kinds/closest/tests/reader-test.php` | (kind closest) the guess reader: units, commas, decimals, limits, first guess counts, e-mail-looking names |
| `kinds/closest/tests/closest-test.php` | (kind closest) ranking and ties; the truth only after closing, locking the guesses, never shown before the record; pick another = next closest; forum text |
| `kinds/drawing/tests/seeded-test.php` | (kind drawing) the site seed; the pieces rule; every refusal before a commit; `check_finish()`; NFC / NFD names |
| `kinds/drawing/tests/drawing-test.php` | (kind drawing) one seed for two Draws; entries locked by the commit; the commit kept after a refused finish; pick another by position with no randomness; no seed or list in `started`; labels |
| `kinds/drawing/tests/admin.test.js` | (kind drawing) the payload the admin script builds passes the server's rules, with the real draw files |
| `kinds/drawing/tests/public.test.js` | (kind drawing) the browser check: green for a true record, red naming the difference; the check link round-trips |
| `kinds/game/tests/game-test.php` | (kind game) the score window; the 9 PM close once; Reopen afterwards; Start fresh; confirming another needs a reason; stand-down |
| `themes/winter-lights/tests/theme.test.js` | (theme winter-lights) contrast, no outside address, no `piles`, places, reduced motion, the moment layer clear of `[data-ht-keepout]`, the words check |
| `styles/lobby-board/tests/lobby.test.js` | (style lobby-board) the behaviour test, Skip, reduced motion, names as text, no network |

Also touched by this section: `tests/layout-test.php` (menu order, group,
card), `includes/sections/menu/tests/*` (33 entries, "Where is it?" row and
fixture), `includes/sections/health/tests/checks-test.php` (the waiting row).

By hand on a test site (done for this build, see the build notes): the old
plugin first, scores and a spin; Tools with the old plugin still on (notice,
nothing doubled); Deactivate (same scores, same winner, `/play/frenzy/`,
`/play/finale/`, `/play/fishmas/`); Pick another winner + spin; `/giveaways/`.
