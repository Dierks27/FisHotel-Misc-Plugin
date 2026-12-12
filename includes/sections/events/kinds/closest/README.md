# Kind: Closest guess

People post a guess of a weight on the forum. The shop pastes the guesses
in the order they were posted, sees how each line was read, and once the
contest has closed types the true weight. That one confirmed step locks
the guesses and records the closest guess, with every counted guess in
order behind it.

Folder id `closest`, class `Kinds\Closest\Kind`. It shows `guesses`.
`ranked_grows()` is false: Pick another winner takes the next closest
guess, by position, never a typed name. No commit, no seed, no scripts.

Files: `kind.php` (the kind), `class-reader.php` (`Kinds\Closest\Reader`,
pure: how a line is read and how the guesses are put in order),
`tests/reader-test.php`, `tests/closest-test.php`.

## What the owner fills in (the contest's settings)

| Field | Type | |
|---|---|---|
| `what` | text | "What is guessed", one line, at most 120 characters (for example: the weight of the pile). Shown in the contest's facts. |
| `unit` | select | Only `mg` for now. Anything else posted is refused in words and the unit stays mg. Its help carries the fixed note "Paste the guesses in the order they were posted: a tie goes to the earlier post." |

## How a line is read (`Reader::read( $text, 'mg' )`)

- The **last** number on the line is the guess. The text before it, without
  trailing commas, colons, semicolons and dashes, is the name (plain text,
  spaces collapsed, never cut). Only a unit and a full stop may follow the
  number; anything else is not read ("write the number last").
- A name over 60 characters (`Reader::NAME_MAX`) is not read, like every
  other unread line (named, and deciding waits until it is fixed). The
  "same person" check uses the whole name. The old wheel keeps its own
  24-character rule.
- A letter right before the guess (`Pat 1e3`, `Bob1234`) is not read: put a
  space, comma or colon between the name and the number (`Reef2Reef 1234`
  is read).
- No unit, `mg`, `milligram(s)`: whole milligrams. `g`, `gram`, `grams`: up
  to 3 decimals (trailing zeros do not count), turned into mg by moving
  digits as text — there is no float anywhere in the reader. Any other unit
  is not read. Units are read in any capitals (`1,234MG`).
- A comma only as a thousands comma (`1,234`, `1,000,000`); `1,25` is not
  read. A number with a point and no unit (`1.250`) is not read: it is unclear.
- 0 to 1,000,000,000 mg. A minus that stands apart from the name
  (`Bob, -5`, `Bob −5`) means below 0 and is not read; a dash glued to a
  name (`Bob-1234`) is a separator.
- Not read, because the guess would be a guess: two numbers at the end
  (`Bob 1 234`, `Bob, 1, 234`), a stray point (`Bob .5 g`).
- No name, or a name that looks like an e-mail address (names are shown to
  everyone), is not read.
- Blank lines are skipped; line numbers count them, so "Line 7" is the
  seventh line as pasted.
- The **first** guess of each person counts (the name in lower case, spaces
  collapsed). A later one is read and noted "not counted (second guess;
  line 3 counts)". A line that was not read does not take the person's
  first guess.
- Each line that was not read gives one sentence:
  `Line 7 was not read: "…" — <why>. Write it as Name, 1234.`

`Reader::to_mg( $number_text, $unit_text )` → int or null;
`Reader::read_value( $text )` reads the true weight the same way
(`1234`, `1,234 mg`, `1.234 g`; nothing else on the line);
`Reader::rank( $rows, $truth_mg )` → the counted guesses closest first,
a tie to the earlier line, each `[ name, note, line, mg, off ]`.

## Buttons (`actions()`)

| When | Button | Fields | Question asked first |
|---|---|---|---|
| Not open yet, open, closed — no true weight yet | Save the guesses | `entries` (textarea, prefilled with the saved text; its help says only how the saved list was read — the rules are printed once, above it, from `entries_help()`) | |
| Closed | Enter the true weight and record the closest guess (main button) | `truth` (text: "1234", "1,234 mg", "1.234 g") | "Record the true weight "{truth}" and the closest guess? This is kept for good and shown at once." (the screen fills `{truth}` with what was typed) |
| Result recorded | Pick another winner (the next closest guess) | `reason` | "Set the winner aside and make the next closest guess the winner? Both stay on the record for good." |

While the contest is open the true weight box is not shown, and a posted
`decide` is refused: "This contest closes 01-07-31 9:00 PM CST. Enter the
true weight after it closes."

`act()` checks everything again, whatever was posted: only from the
owner's screen (`Ctx::$source` 'screen'); Save only before a true weight
and a result (at most 1 MB of text; `entries`, or `guesses`, is read);
Enter the true weight only while closed, refused while any line is not
read (naming the lines) or when no guess is saved; Pick another only once
there is a result, with a reason.

## What is stored

- Input row (`fishotel_events_in_<cid>`): `data.guesses_text` (as pasted,
  line ends made `\n`), `data.guesses_saved_at` (UTC), `data.guesses_by`;
  after the decision `truth` (mg, an int) and `truth_at` **at the top of
  the row** — core's `Contest_Store::locked()` reads `input['truth']`, so
  from then on the guesses and settings are locked (a truth of 0 locks
  too). `is_locked()` adds: "The true weight is entered: the guesses are
  kept as they were."
- Record: `Record::make( cid, 'closest', ranked, proof, { people, entries }, now UTC, who )`.
  `ranked` = every counted guess, closest first, each `{ name, note }`.
  `people` = `entries` = the counted guesses.
- proof: `method` 'closest', `truth` (int mg), `unit` 'mg', `tie_rule`
  "A tie goes to the earlier post.", `guesses_saved_at`, `truth_at` (UTC),
  `not_counted` = `[ { line, name, mg, why: 'second guess' } ]`, and
  `guesses_text` (the pasted text, kept with the record; NOT public).
  Public (`PUBLIC_PROOF_KEYS`): method, truth, unit, tie_rule,
  guesses_saved_at, truth_at, not_counted.

## For a reveal style (the note format is fixed)

A style gets only the public view. For `shows: 'guesses'` it reads:

- `result.proof.truth` — the true weight in mg (an int);
- `result.ranked[i].note` — exactly `"<guess> mg · <off> mg off"` or
  `"<guess> mg · exactly right"`, numbers with thousands commas
  (`number_format`). Read it with
  `/^([\d,]+) mg · (?:exactly right|([\d,]+) mg off)$/`;
- `result.ranked` is already closest first; ties already broken by the
  earlier post; `result.winners` is who stands now (after Pick another it
  is a later row).

So "the true weight shown, the guesses lined up by how close they were,
the closest one lit" needs nothing more. Plain shows the winner; the
record HTML below the stage shows the rest.

## The public page (`facts()`, `record_html()`)

- `facts()` never reads the true weight. Not open / open: how to enter,
  "Guess … in milligrams (mg); grams (g) are fine too, with up to 3
  decimals.", "Only your first guess counts.", "The closest guess wins; a
  tie goes to the earlier post.", "Closes …". Closed: "Closed …",
  "Winner announced …", "N guesses are in." (a count, never a list).
  Decided: "Closed …" and the tie rule.
- `record_html()`: the true weight, the winner with the guess and the
  distance, who tied and lost on the earlier post, every counted guess
  closest first (`<ol class="fhe-record__guesses">`, each
  `li.fhe-record__guess`, the standing winner `is-winner` with the word
  "winner", a set-aside one `is-set-aside` with its reason; past 50 the
  rest inside `<details>`), then the lines not counted, the tie rule and
  when the guesses were saved and the true weight entered. Every text
  escaped once.
- `forum_text( 'result' )`: title and prize, the true weight, the winner
  with the guess and the distance, the closest five, the page link.
  `'opening'`: how to enter, the guess rules, the closing time, the link.
  In every forum text a name's square brackets are written as their full-width look-alikes (［ ］), so a name never carries forum code.

## Tests

- `tests/reader-test.php` — every reading rule, refusals in words with the
  line number, to_mg() with no float, read_value(), rank() and ties.
- `tests/closest-test.php` — the manifest, clean(), actions() in every
  phase, saving through `Contest_Store::run_act()`, the true weight
  refused before closing / with an unread line / with no guess, deciding
  (ranking, ties, a guess equal to the truth, the truth at the top of the
  input and its lock), never the truth or a guess before the record,
  Pick another = the next closest, the public view, the record HTML, the
  forum text, the worked example (40 invented messy lines) and 6 and
  3,000 guesses.
- `tests/names-test.php` — names never cut (60 kept, 61 not read and
  named), the "same person" check on the whole name, a letter touching the
  guess, the `{truth}` question, the help printed once, no forum code from
  a name.

Run from the plugin root: `php includes/sections/events/kinds/closest/tests/reader-test.php`
(the module runner `events/tests/modules-test.php` runs both).
