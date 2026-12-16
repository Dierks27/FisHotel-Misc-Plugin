# Events

Forum games with a leaderboard, prize drawings on a wheel, and a public
**Giveaways** page that keeps every game, drawing and winner on record.
FisHotel Tools → **Events** (`admin.php?page=fishotel-misc-events`, for
people who may `manage_options`, as before).

It carries the whole job of the small separate plugin **"FisHotel Events"
1.2.0** and keeps its addresses, its REST routes, its table and its
settings exactly where they are. Nothing is copied: the section reads the
old plugin's data in place.

## Switching over (the owner's steps)

1. Update FisHotel Tools. **Events is off until you switch it on** on the
   Tools home (Dashboard → Customers → Events), like every section that
   took over an older feature (Snippets, Sticker Giveaway): nothing changes
   on the site by the update alone.
2. Switch Events on. While the old plugin is still on, the section does
   **nothing** on the site — no route, no page, no rewrite rule, no
   shortcode, no menu of its own beyond its screen — and its screen and the
   Plugins screen say, in one notice: *press Deactivate on "FisHotel
   Events"*. (Health shows the same as a warning.)
3. On the Plugins page press **Deactivate** on "FisHotel Events". WordPress
   sends you back to the Plugins page; that page load is an admin load, and
   the section flushes the rewrite rules once (stored marker
   `fishotel_events_rules` = `events-2`; it was `events-1` before the
   contest pages), so `/play/…` and `/giveaways/`
   answer at once. Every score, entrant and winner is still there.
4. You may **delete** the old plugin afterwards. It has no uninstall step
   (no `register_uninstall_hook`, no `uninstall.php` — checked in its 1.2.0
   code), so deleting it removes only its files; the table and the options
   stay.

How the old plugin is recognised: its function `fhe_events()` exists, or
any active plugin's main file is named `fishotel-events.php` (whatever the
folder). The section never defines a `fhe_*` function itself.

When the section is switched off again, its addresses stop answering: the
next admin load flushes the rewrite rules without them and removes the
marker (`boot_disabled()`), so `/play/…` and `/giveaways/…` are an ordinary
404 and switching it on flushes again. The old plugin can be reactivated:
it reads the same table and options (the new `history` key in a wheel
option is ignored by it). The first admin load with it back flushes the
rules once without the section's (its own activation may have saved ours).
A winner its wheel draws then is added to the history as the next line when
the section reads the wheel again, so it is on record and not drawn again;
"Pick another winner" only ever marks a line that has no reason yet.

## Addresses (unchanged)

| Address | What |
|---|---|
| `/play/frenzy/` | The Holiday Feeding Frenzy game (`games/frenzy.html`, byte for byte the old file) |
| `/play/finale/` | The Grand Finale wheel (`games/wheel.html`) |
| `/play/fishmas/` | 301 to `/play/frenzy/` (the old link) |
| `/play/<name>/` | Any drawing added on the screen (same wheel page) |
| `/giveaways/` | Every event and record (new) — also the shortcode `[fishotel_giveaways]` |
| `/giveaways/<name>/` | A live drawing's or game's record; `/giveaways/record-N/` an archived one; anything else is a 404 |

Without pretty permalinks: `?fhe_event=<name>` and `?fhe_giveaways=list|<key>`.
The Giveaways page sits inside the theme's header and footer, in the
theme's colours and type (`css/giveaways.css` uses the theme's `--fh-*`
variables, with the same values as fall-backs), and is not `noindex`: it is
meant to be found. The game pages keep their own look and still load two
web fonts (Lilita One, Nunito) from Google's font service, as the old
plugin did.

## REST routes (unchanged, `fishotel-events/v1/<name>/…`)

| Route | Who | Guards |
|---|---|---|
| `GET board` | anyone | game only; top 10 names and scores, players, open — never an IP hash or date |
| `POST start` | anyone | refused while closed (403); 60 rounds per internet connection in each clock hour (`Api::ROUNDS_PER_HOUR`, the owner's number), counted here: the 61st is 429 `fhe_slow` "60 rounds have been played from your internet connection this hour. Scores save again in 23 minutes."; a one-time token for 15 minutes, with `left` (rounds this connection may still start this hour, 0 for the last) and `wait` (whole minutes until the count starts again, at least 1) |
| `POST submit` | anyone | refused while closed; the token, used once; the round at least `min_secs` (18) long; a name of 2+ characters (24 max); a whole score 0 … `max_score` (10000); no count of its own — the token was counted at start, so a round given one is never refused for the limit |
| `GET wheel` | anyone | drawing only; who can still win, the winner, the history lines (no "spun by", no entrant lists) |
| `POST spin` | `manage_options` + the REST nonce | drawing only; refused with a winner standing (409) or nobody left (409) |

A visitor is counted by `hash_hmac( sha256, address, wp_salt )`, stored
in `ip_hash`, never printed. The address (`Api::client_address()`) is
`REMOTE_ADDR`; when that is a private, loopback, link-local or reserved
address (the web server behind a proxy of the host's own, where every
visitor would share one address and one count), it is the right-most
public `X-Forwarded-For` entry instead (the last 1,000 bytes of the header
are read). A public `REMOTE_ADDR` never reads the header. The game's panel
under Games and drawings says how many rounds were saved in the last hour
and 24 hours and from how many internet connections, so the owner can see
whether the site tells visitors apart.

The game page (`games/frenzy.html`) shows a refused start's words on the
round's end card ("This round was not saved: …"; "Check your connection"
stays for a request that failed), and after a saved round, when its start
said 5 or fewer are left, one line: "3 rounds left this hour." or "That
was the last round this hour. Scores save again in 23 minutes."

**Two holes closed** (the rest is as it was):
the token is claimed by deleting it and only the request whose delete
succeeded may save (two posts of one round at the same moment could both
save); every write of a drawing (Spin, Pick another winner, Save
entrants, Start a new drawing) holds a database lock (`GET_LOCK`) and
reads the drawing again under it, so a double press cannot draw two
winners and a save in another tab cannot erase a winner just drawn.

## What is stored

| Where | What | Owner |
|---|---|---|
| `{prefix}fhe_scores` | event, name, score, ip_hash, created (UTC) | the old plugin's table; created with its own definition only if missing |
| `fhe_closed` | name → 1 while scores are closed | old option, in place |
| `fhe_wheel_<name>` | `entries`, `result` (the winner standing), **`history`** (new: every spin) | old option, in place, not autoloaded |
| `fishotel_events_records` | name → a closed game's record: `closed_at`, `players`, top 25 `standings`, `winners`, `how` | new |
| `fishotel_events_archive` | `{ next, items }`: finished drawings and cleared games, kept for good | new |
| `fishotel_events_custom` | the owner's drawings: name → title, prize, added | new |
| `fishotel_events_rules` | which rewrite rules were flushed last | new |

**Older names.** An event lists older names whose scores also belong to it
(`reads`): the Feeding Frenzy also reads `fishmas`, so scores stored by an
older copy of the plugin under `fishmas` show in its standings, board and
rank (Remove and Start over cover both). Any name found in the table, and
any `fhe_wheel_*` option, that no event reads is listed on the screen under
*Stored scores and wheels no event uses* — nothing is hidden. New scores are
stored under the event's own name.

## The record

**A drawing.** A spin appends one history line: winner, how many entries it
was drawn from, the entrants as they were, date and time, who pressed
Spin. A line is never changed or removed; the only additions are a reason
and its date. **Pick another winner** (in place of "Clear winner so I can
spin again") needs a short reason ("did not claim by 12-18-26"), keeps the
standing winner's line with that reason, and clears the winner; the next
spin draws among the people who have not won yet with `random_int` over
their entries — every remaining entry one equal chance; a winner with three
entries is taken out whole. It is refused when nobody is left. Saving the
entrant list never touches the history. The same name typed twice, in any
capitals, is one person (entries added up, at most 10). An old option (one `result`, no
`history`) reads with that result as history line 1. **Start a new
drawing** (a tick box to confirm) archives the drawing — title, prize,
people, entries, entrants, history, winner — and empties the wheel. It is
the only button that empties anything, and it keeps the record.

The wheel page shows the winner as before and, under it, *On record*: one
plain line per draw, e.g. `Winner 1: ReefDad42, drawn 12-16-26 8:34 PM from
41 entries — did not claim by 12-18-26`, with a link to the Giveaways page.

**A game.** *Close scores* now also keeps the final standings (top 25, best
score each) with the date closed; the owner then ticks the winner(s) and
writes one line how the winner was decided. *Reopen* opens scores again;
the next close keeps the standings anew (the ticks and the line stay).
*Clear all scores* (type RESET) first keeps the standings in the archive.

**Adding.** *Add a drawing* (title, prize, short name) makes a new wheel at
`/play/<short name>/` with no code. A new **game** still needs its own game
file in `games/` and an entry (filter `fhe_events`, as before); the screen
says so.

## The Giveaways page

Three groups: **Open now** (a game taking scores; a drawing with no winner
standing — "the drawing is live here"), **Drawn** (a drawing with its winner;
a closed game with winner(s) marked), **Past** (archived records; a closed
game with no winner marked). Drawn and Past are newest first. Each card
links to its page. Only screen names the owner typed or players chose are
printed, every one escaped; never an e-mail, an IP or its hash, never who
pressed Spin.

## Files

| File | What |
|---|---|
| `class-events.php` | Section info, the stand-down, boot, the menu, the marker |
| `class-catalog.php` | The events (built in + the owner's, filter `fhe_events`, `fhe_series`) |
| `class-wheel.php` | Drawing rules (pure) |
| `class-store.php` | Table and options, records, archive, locks |
| `class-giveaways.php` | Cards and groups (groups pure) |
| `class-api.php` | REST routes and guards |
| `class-pages.php` | `/play/`, `/giveaways/`, the shortcode |
| `class-admin.php` | The screen and its buttons (admin-post `fishotel_events_action`, nonce + `manage_options`) |
| `games/` | `frenzy.html` (unchanged), `wheel.html` (+ the history block) |
| `css/` | `giveaways.css`, `events-admin.css` |
| `core/` | Events as modules (below): the kind interface, the record, the writes, the registry, the public view, the clock, `js/stage.js` |

Tests: see `tests/README.md`.

## The look of the owner's screens (0.46.33)

Every owner screen (both tabs, every contest screen, the stand-down notice)
is a FisHotel Tools page: `Events::page_open()` prints the wrapper
`wrap fishotel-misc-wrap fishotel-misc-native fishotel-events`, the header
card (title and version badge, as on Today, Health, Systems …) and the
`<hr class="wp-header-end">` WordPress moves its notices below. The
screens keep WordPress's own elements (`.card`, `.notice`, `.button`,
`.nav-tab`, `.widefat`, fields, `.description`) and their form names and
data attributes; `admin/css/admin-style.css` paints those in the Tools
look under `fishotel-misc-native` (the tabs as pill tabs), dark by
itself, so the screens read the same with the Dark admin section on or
off. The two Events admin style sheets (`css/events-admin.css`,
`core/css/event-admin.css`) are layout only, apart from a short agreed
list of state colours that use the Tools variables
(`tests/owner-look-test.php`, `FH_AGREED`): add a colour there, not in
the style sheet alone. The shared field rules also reach a field with no
`type` (the RESET box on the Games tab) and give it a typed field's
shape; field and tick edges read at 3 : 1, a focused link has a ring in
the link colour, a placeholder is in italics so it does not look like a
locked value, and on a phone a long button's wrapped words sit close
together. Before 0.46.33 the screens were drawn as plain
WordPress screens on the Tools pages' dark page: with a person's Dark
admin tick off the title and headings were dark on dark and the cards
white with pale words.

## Events as modules

An **event** is a run of days with one theme and an ordered list of
**contests**. Each contest has one **kind** ("How the winner is picked")
and one reveal **style** ("How the reveal looks"); each event wears one
**theme**. Each kind, style and theme is ONE folder, found by its folder
name — there is no list to edit, and a new folder's tests run in CI by
themselves (`tests/modules-test.php`, `tests/modules.test.js`).

| Folder | Holds | Contract |
|---|---|---|
| `kinds/<id>/` | `kind.php` (namespace `…\Events\Kinds\<Ns>`, `class Kind extends Core\Kind_Base`, ends `return new Kind();`), optional `class-*.php`, `js/admin.js`, `js/public.js`, `tests/`, `README.md` | `core/interface-kind.php` |
| `styles/<id>/` | `style.json` (`id`, `label`, `fits`, `js`, `css`), `style.js` (`FHEStage.register( '<id>', { play, still } )`), `style.css` (every rule under `.fhe-style-<id>`), `tests/`, `README.md` | `core/js/stage.js` |
| `themes/<id>/` | `theme.json` (`id`, `label`, `places`, `pairs`), `theme.css` (under `.fhe-theme-<id>`, sets core's `--fhe-*` variables), optional `theme.js`, `art.js`, `dress/<style>.css`, `tests/`, `README.md` | ARCHITECTURE §6 |

`<id>` is lower-case letters and digits, parts joined by single dashes,
starting with a letter (`top-score`; never `a-` or `a--b`); `<Ns>` is its
dash parts with a capital first letter joined by `_` (`top-score` →
`Top_Score`). A folder that breaks a rule is skipped and named
(`Core\Registry::skipped()`), and `tests/contract-test.php` /
`contract.test.js` fail on it; so is a kind whose `id()`, `label()`,
`shows()` or `ranked_grows()` throws, and a kind whose `boot()` throws is
no longer offered. A kind's folder and address: `Registry::kind_dir( $id )`
/ `kind_url( $id )` (its `assets()` files are relative to them). A kind's
own test gets the kind from `Registry::kinds()['<id>']` after requiring
`tests/core-fixtures.php` (requiring its `kind.php` first is fine, never
twice).

**The folders in the plugin now** (one line each; each folder's own
README says the rest):

- `kinds/byhand/` — "I already know the winner": the owner types the name and records it; Pick another takes a typed name and a reason.
- `kinds/drawing/` — "Random drawing (anyone can check it)": the list saved and locked at Draw, a seed (the site's, members' pieces or one typed), the order worked out in the owner's browser with the Lottery Draw's `draw.js` and checked on the server; Pick another takes the next in the recorded order.
- `kinds/closest/` — "Closest guess": the guesses pasted in post order, the true weight entered at the end, the closest wins (a tie to the earlier post).
- `kinds/game/` — "Top score in a game": only rounds played between the first day and the closing time count, the game closes itself at the closing time, the owner confirms the winner against the forum screenshot.
- `styles/lobby-board/` — Lobby Board: every entry a key on a board, the light runs over them and lands on the winner's plate.
- `themes/fishotel/` — the shop's own look for event pages (the default).
- `themes/winter-lights/` — "Winter lights": snow, a string of lights, a tree holding the event's days, a mantel with one stocking per contest and its tags under the fireplace, a frosted window round the reveal; dresses only, every picture a file in `art/`, less motion when the visitor asks for it.
- Screen and pages: `core/class-event-admin.php` (the owner's Events tab, `core/js/event-admin.js`; a confirm sentence may name a field of its form in braces, `{winner}`, filled with what is typed there, as text) and `core/class-event-pages.php` (the event page, the contest page with the stage, the REST view, the event cards).
- Clean links: `core/class-links.php` (`Links`, pure). In How to enter and the event's one line under the title, `[the words](https://the-address)` shows only the words as a link; a bare address is still a link, shown short (site name and the start of the path, at most 32 characters, cut with "…"; the whole address is the target and the title). Only http:// and https:// become links, everything is escaped once, another site's links carry `rel="nofollow noopener"`, the view (REST, data attributes) keeps the text as typed. A contest and an event may hold a `forum_link` (Contest details / the event form, "Forum thread link"; a contest without one uses the event's): the contest's page and the event page's "On now" panel show one button, "Enter on the forum" while open, "See the forum thread" otherwise, in a new tab. The link is not part of a result, so it may still be added or corrected after one. Forum texts write a link as "the words (address)"; the thread link is not repeated in a contest's own posts (they go in that thread); the event post names a contest's own thread when it is not the event's.
- How to enter as rich text (0.46.34): `core/class-rich.php` (`Rich`, pure). Contest details and Add a contest show WordPress's own editor (`wp_editor()`, toolbar: Paragraph / Small heading, bold, italic, underline, bulleted and numbered list, link, remove link, undo, redo; no media, no text tab) for the field `how_to_enter_rich`, beside a plain box `how_to_enter` for a browser without JavaScript (hidden by CSS once the editor is there; `core/js/event-admin.js` turns it off so it is not posted). A save stores the cleaned rich text in the contest's ONE new key `how_to_enter_rich` and works out `how_to_enter` from it (`Rich::to_plain()`: paragraphs and items as lines, `- ` / `1. ` in front of list items, links `[words](address)`, bold dropped), so the view, REST, kinds, forum texts and every other reader of `how_to_enter` are unchanged. The plain box, when posted, is read as text (`Rich::from_plain()`). Cleaning (`Rich::clean()`, our own reader, no `wp_kses`, not tied to `unfiltered_html`): only `p`, `br`, `strong`, `em`, `u`, `ul`, `ol`, `li`, `h3` and `a href` (an address `Links::url_ok()` takes, entities decoded first) are written out, every other tag dropped (script, style, iframe, svg, math … with their contents), no other attribute; cleaning twice gives the same text. The pages print `Rich::page()` (cleaned again, another site's links `rel="nofollow noopener"`) in a `div.fhe-rich`: on the contest page in place of the plain line a kind lists among its facts (a drawing lists none: shown while it is upcoming or open), in the event page's "On now" box; a contest card shows `Rich::short_line()` (words only, at most 200 letters). A contest saved before 0.46.34 (no `how_to_enter_rich`) prints exactly as before and opens in the editor with its plain text made rich; nothing is stored until Save. Limit: 5,000 letters (`Rich::LETTERS_MAX`, link addresses not counted), 60,000 characters stored, a post over 200,000 characters refused unread; a refusal says the count and keeps the typed text, formatting included. `Links` also reads `[words] (address)` (blanks between the brackets).
- How to enter, after the checks of 0.46.34: `Rich::clean()` also makes links of words outside a link that `Links` reads as one (a whole address keeps itself as its words; `[words](address)`, `[words] (address)`), and takes the link off words that name another address than the link's (words holding `://`, a site's name with a path, or starting `www.`; the address itself or `Links::shown()` of it stays a link) — `Rich::clean_counted()` counts the links taken out, and the message after Save names them. `Links::url_ok()` also refuses any blank, control or invisible character (`\p{Z}`, `\p{Cc}`, `\p{Cf}`) and text that is not whole UTF-8. `Rich::of()` treats stored rich text longer than `STORED_MAX` as absent, and the pages decide on what `Rich::page()` prints, so a stored text that cleans to nothing leaves the plain line. A save leaves both fields as stored when How to enter was not touched: the plain box posted equal to the stored plain text, or, on a contest never saved in the editor, the editor's text equal to `Rich::from_plain()` of the stored text (`from_plain()` keeps a list going across blank lines between its items, and a bare address keeps its whole self as its words). The card's line is `Rich::short_html()` (links kept; a first small heading skipped when something follows). `event-admin.js` turns a pasted page's h1 / h2 / h4–h6 into small headings and its table cells, quotes and boxes into paragraphs (`PastePreProcess`), points the label at the editor, and reads the counter's sentences from the server (`data-fhe-fits`, `data-fhe-over`). Without the editor, the plain box has its own help line and, when the stored text has bold, italic, underline or small headings, a note that changing the words there takes them out. A save refused as changed in another tab keeps the typed How to enter (only that box). A refused save keeps no How to enter longer than `POSTED_MAX` for the next screen.
- `tests/whole-event-test.php` runs one invented event with these kinds through the owner's buttons and the public pages.

**How a result is written.** Every new row goes through
`Core\Contest_Store` and its three primitives — `raw()` (past every
cache), `insert_once()` (INSERT IGNORE) and `swap()` (compare and swap on
the stored bytes) — never `update_option()`. A kind never writes: its
`act()` answers what to write and `Contest_Store::run_act()` writes it
inside the contest's lock (`GET_LOCK( 'fhe_c_' . prefix . cid )`: `'0'`
refuses, NULL goes ahead), in the order commit, record, record_update,
input, stopping at the first that fails. A record is written once and is
only ever added to (`Core\Record::only_adds()`: a reason and the next
winner). Rows, none autoloaded: `fishotel_events_defs`,
`fishotel_events_in_<cid>`, `fishotel_events_commit_<cid>`,
`fishotel_events_record_<cid>`, `fishotel_events_sum_<cid>`, and the
owner's `fishotel_events_settings`.

**What a page gets.** Only `Core\View::build()`: `result` is null until
the record exists, proof keeps the kind's `PUBLIC_PROOF_KEYS`, and `by`,
`who`, `set_aside_by`, `ip`, `ip_hash`, `email` are dropped at any depth
(so a drawing's seed pieces are `{ from, gave }`, `View::PIECE_KEYS`).

**Who asks.** `Core\Ctx::$source` is `'screen'` when the owner pressed a
button (`Ctx::live()`) and `'core'` when the site runs an action itself
(`Ctx::live( 'core' )`); a kind refuses a site-only action from the screen.

**Phases** (`Contest_Store::phase()`), in the shop's zone (`Core\Clock`):
upcoming before `from` 00:00, open until `closes_at`, closed, started (a
commit, no record), decided (a record). A `closes_at` that `Clock::at()`
cannot read counts as closed, so the screen stores one only after
`Clock::at()` reads it (`Y-m-d H:i`; a `datetime-local` value with or
without seconds is read too). A closing time in the hour skipped when the
clocks go forward reads as the hour after, and one in the hour repeated
when they go back as the first of the two: harmless for the 9 PM
closings, worth knowing for a closing between 1 and 3 AM.

**Stand-down.** While the old plugin is loaded nothing of this registers:
no folder is looked for, no kind's `boot()` runs
(`tests/standdown-core-test.php`). Old addresses, the score table, the
wheel options and the archive are unchanged (`tests/snapshot-test.php`
holds their HTML to the commit before the modules).
