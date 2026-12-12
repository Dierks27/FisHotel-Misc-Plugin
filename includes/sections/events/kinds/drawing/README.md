# Kind: Random drawing (anyone can check it) — `kinds/drawing/`

A seeded drawing. The winner and the whole order come from Lottery Draw's own
`lottery-draw/js/draw.js`, run in the owner's browser; the server checks what
comes back and writes the record once, before any page can show a winner; every
visitor's browser runs the draw again and says whether it matches. Anyone can
check it on the Draw Check page (`[fishotel_draw_check]`).

**Trust model, in one line:** a dishonest order is caught in public, not
prevented — as in Lottery Draw.

## The two Lottery Draw rules this kind keeps

1. Never change the PRNG, the seeding string, the ticket order or the shuffle
   direction. This folder only *calls* `FisHotelDrawCheck.run()` (and
   `parseEntries()`, `personKey()`, `checkLink()`); it never draws.
2. The algorithm never gets a PHP copy. `class-seeded.php` checks exact strings
   and positions only (`check_finish()`); who counts as the same person is left
   to the browser.

`lottery-draw/**` is not changed: `boot()` registers `fishotel-draw-core`
(`lottery-draw/js/draw.js`) and `fishotel-draw-check` (`draw-check.js`) only
when nobody has registered them yet, so the kind works with the Lottery Draw
section switched off. The list is read on the server by
`Lottery_Draw\Store::parse_entrants()` (required from its file).

## How a drawing goes

| Step | Who | What is written |
|---|---|---|
| Save the list | owner (`do=save_entries`, fields `entries` + hidden `browser_tickets`) | input: `entries_text` (as pasted, `\n` line endings), `tickets_json`, `entries_saved_at`, `entries_by` (private) |
| Draw | owner, once closed (`do=draw`, hidden `browser_tickets`; confirm "The winner shows on the public page the moment you press Draw…") | the commit, once (`insert_once`): seed, `seed_from`, `pieces` `[ { from, gave } ]`, `seed_how`, `seed_link`, `seed_set_at`, `draw_name` (the title now, cleaned), `entries_text`, `tickets`, `people`, `entries_saved_at`, `n` 1, `once`, `started_at`, `contest`, `who` (private) |
| Finish | `js/admin.js` by itself (once per tab), or the "Finish the drawing" button (`do=finish`; core's one `payload` field, filled by the script) | the record, once; ranked rows carry `note` "2 tickets" for a person with more than one ticket (the Lobby Board shows it on the key), '' otherwise; proof = the commit without `tickets` (its count instead), `who` and `contest`, plus `method: 'seeded'` and `check_base` |
| Pick another winner | owner (`do=pick_another`, `reason`: one line, at most 200 characters) | `record_update`: the next person in the SAME recorded order, by position (`Record::set_aside()`); never a new drawing, no randomness |

Every refusal at Save and at Draw runs before anything is written (no commit is
ever made for a list that cannot be finished): a line that looks like an e-mail
address (the list is public for good once drawn), a line ending in a tab and
digits ("write two tickets as Bob x2"), more than 5,000 lines or 10,000
tickets, more tickets for one person than "Most tickets per person", fewer than
2 people, a browser that reads the list differently, and at Draw also no
browser reading at all (the script did not run) or a chosen seed source with no
seed. A refused finish writes nothing and keeps the commit, so the page
finishes it again.

**The old wheel's "Bob, 2"** means two tickets, as it did there: Save writes such
a line (a name, a comma, a whole number) as "Bob x2" — what the Draw Check page
reads — and the notice names each line written that way
(`Seeded::old_wheel_lines()`; `js/admin.js` `oldWheel()` does the same for the
read-back and the browser's reading). A page opened before this rule reads such a
line as one name; when the browser's reading says so, Save is refused with the
sentence to write "Bob x2", as before. The stored list is always what Draw Check
reads. Lottery Draw's own reader is not changed.

**After Draw nothing about the drawing can change:** the list, the seed, the
settings and the kind are locked (core's `Contest_Store::locked()`; `clean()`
refuses any change), and Draw pressed again never makes a second seed.

## The seed

- **Default — nothing entered:** the site makes `FH-<shop date>-<5 characters>`
  from `ABCDEFGHJKLMNPQRSTUVWXYZ23456789` with `random_int` when Draw is
  pressed (`Seeded::site_seed()`; the form of Draw Check's `newSeed()`).
- **"Use my own seed"** (every seed field sits behind this one link):
  - seed pieces, one row per piece, `who gave it | what they gave`
    (`| what they gave` for a piece with no name; with pieces chosen, a row
    without `|` is refused with how to write it, so a giver's name never
    ends up inside the seed) (stored in
    the settings as the box's text `pieces` and as `seed_pieces`
    `[ { from, gave } ]`). The rule, stated on the record: *each piece as
    given, with spaces at its ends removed, joined in the listed order with a
    dash* (`Seeded::JOIN_RULE`);
  - one typed seed = one piece with no name;
  - optional "How the seed was made" and a link to the forum post.
  The radio decides which is used, and on the screen it follows what is
  typed (`js/admin.js`). "Let the site make it" with any of the boxes under
  "Use my own seed" filled in (pieces, typed seed, how line, forum link) is
  refused at Save (`clean()`) and at Draw (`Seeded::seed_problem()`), with one
  sentence naming the filled boxes (`Seeded::site_conflict()`), so a record
  never says "made by the site" beside the owner's own words about the seed.
  `seed_set_at` moves whenever the finished
  seed changes. A piece the Draw Check page would read differently (a tag, two
  spaces in a row) and a seed over 200 characters are refused.

The record says honestly which it was (`label_for()`):
"made by the site at the draw" (and that a browser cannot show the seed was not
chosen) / "put together from pieces given by members: …" / "entered by the
shop on …", and lists "List last saved …", "Seed set …", "Drawing started …" in
the order they happened.

## Files

- `kind.php` — the kind (fields, `clean()`, actions, `act()` guarded by phase,
  facts, the record under the reveal, the label, forum text, `boot()`).
- `class-seeded.php` — the pure rules (`site_seed`, `join_pieces`,
  `read_pieces`, `tickets`, `entrants`, `pre_commit_problems`, `seed_problem`,
  `make_commit`, `check_finish`, `record_from`).
- `js/admin.js` — the owner's screen: read-back, `browser_tickets`, the seed
  choice following what is typed, the finish (run twice, then the payload).
  Uses Track M's row hook `[data-fhe-contest][data-fhe-kind="drawing"]` with
  `data-fhe-state` (`phase`, `input.entries_text`, `commit`).
- `js/public.js` — every visitor's check (`.fhe-proof-check` gets the class
  `is-ok` or `is-bad` only; the look gives those classes their colours) and
  "Check this draw yourself" (`.fhe-proof-yourself`: a Draw Check link when the
  Events tab's Draw Check page address is set, else Copy buttons).

## Tests

Run from the plugin root (the module runners run them too):

- `php includes/sections/events/kinds/drawing/tests/seeded-test.php` — the pure
  rules; every refusal; `check_finish()` on hand-made and on real `run()`
  payloads (`tests/fixtures/payloads.json`), an NFC / NFD pair accepted.
- `php includes/sections/events/kinds/drawing/tests/drawing-test.php` — the kind
  through `Contest_Store::run_act()`: fields, `clean()`, Save → Draw → Finish →
  Pick another, one seed, nothing public before the record, exactly the public
  proof keys, labels, the record page, forum text, `boot()`.
- `php includes/sections/events/kinds/drawing/tests/fixes-test.php` — the
  review's fixes: an e-mail address refused at Save and at Draw, a seed-piece
  row without `|` refused, the Pick another reason one line of at most 200
  characters, the past tense after the draw, labels that claim no check, the
  help printed once, no forum code from a name.
- `node includes/sections/events/kinds/drawing/tests/admin.test.js` — with the
  real `draw.js` / `draw-check.js`: the payload passes a JS port of
  `check_finish()` for every list of `lottery-draw/tests/entry-lists.json` and
  6 / 3,000 entrants; the page side. It writes / checks
  `tests/fixtures/payloads.json` (write it again with `FHE_WRITE_FIXTURES=1`).
- `php includes/sections/events/kinds/drawing/tests/seed-choice-test.php` —
  through the owner's real screen (`tests/screen.php`: core's handler, the
  fields as k[...]): the site's seed beside a filled box refused at Save and
  at Draw; the owner's decisions 2 to 5 and 12 end to end; "Name, 2" saved as
  "Name x2".
- `php includes/sections/events/kinds/drawing/tests/smalls-test.php` — the
  set-aside line (reason apart from "winner from …"), "The winner is
  announced …" in the opening post, the typed seed's help.
- `node includes/sections/events/kinds/drawing/tests/screen.test.js` —
  `js/admin.js` on the REAL screen markup (printed by `tests/screen.php`,
  read by `tests/html.js`): the seed choice follows the k[...] boxes, "Bob, 2"
  in the read-back and the browser's reading, most tickets per person.
- `node includes/sections/events/kinds/drawing/tests/public.test.js` — green for
  a true record (also after Pick another), red naming the difference, the
  check link round-trips through `readLink()`, Copy buttons, 3,000 entrants.

In every forum text a name's square brackets are written as their full-width look-alikes (［ ］), so a name never carries forum code.
