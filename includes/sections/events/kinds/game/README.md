# Kind: Top score in a game

For a contest won by the best round of one of the site's games (the
games at `/play/<slug>/`). Only rounds played inside the contest's time
count; the game closes itself at the contest's closing time; the shop
confirms the winner against the forum screenshot.

Folder id `game`, class `Kinds\Game\Kind`. It shows `scores`. It takes no
pasted list, makes no seed and no commit, and has no scripts. It reads
the score table and calls only public methods of `Store`, `Catalog` and
`Wheel`; it never changes the table's shape, the old options or the
board.

## What the owner fills in (the contest's settings)

| Field | Type | |
|---|---|---|
| `game` | select | One of the site's games (Catalog entries of type game; drawings are not offered). It starts on "Choose the game": there is no default, a contest just switched to this kind has no game, and a Save with none chosen is refused ("Choose the game this contest uses."). Cannot change once the game has closed for the contest or it has a winner. |
| `how` | text | One line, shown with the winner. Prefilled "Top score, checked against a forum screenshot"; left empty, the prefilled line is used. |

## The contest's time (the window) — `class-window.php`

- A round counts only when its `created` (UTC, as the score table keeps
  it) is inside **[ first day 00:00, closing time ]**, both in the shop's
  zone and turned into UTC for the day they fall on (CST in winter, CDT in
  summer). Both ends count: a round saved at 9:00:00 PM counts, one at
  9:00:01 PM does not.
- The window is written in the score table's own form `Y-m-d H:i:s`
  (UTC), not `Clock::utc()`.
- `Window::standings( $slug, $from_utc, $to_utc, $limit = 25 )` →
  `[ [ name, score, at ] ]`: the best round of each player, highest first,
  a tie to the earlier round (then the name). Players are grouped as the
  wheel compares names (`Wheel::key()`: letter case and spaces make no new
  player), under the spelling of the best round. Older slugs are read as
  today's standings read them (`Catalog::reads()`: frenzy also reads
  fishmas). `$limit` 0 = every player.
- `Window::before_count( $slug, $from_utc )` → rounds played before the
  window; `rounds()`, `counts()` (players, rounds), `all_count()`,
  `bounds( $contest )`, `table_time()`, `shown()`.
- A site with no score table reads as empty (no error).

The board (`/play/<slug>/`, the REST board, the Games tab) is not changed:
it still shows every round. The window alone decides the contest.

## The game closes itself, once

`boot()` adds `fishotel_events_is_open` (the one filter in
`Store::is_open()`) and `fishotel_events_game_note`.

- Only a contest that may close its game counts here
  (`why_not_closing()`): its event is on the Giveaways page, and it was
  saved before its closing time (`clean()` writes `settings.saved_at`, UTC,
  on every Save while the contest is not locked). So a contest of a hidden
  event, or one given its game (or saved) after its closing time — an event
  entered mid-run — never closes the live game by itself; "Close the game
  now" on the contest still does, when the owner presses it.
- For a slug that such a contest names: once the contest's closing time
  has passed, while it has no result and no `auto_closed_at`, the filter
  answers **closed**. The first time in a request it also runs
  `Contest_Store::run_act( $cid, 'auto_close', [], Ctx::live( 'core' ) )`
  (inside the contest's lock): `Store::close_game( $slug )` (the old way:
  `fhe_closed` and the Games tab's record), then the input gets
  `auto_closed_at` (UTC), `standings` (the window's top 25), `window`
  (`from`, `to`) and `counts` (players, rounds in the window), and
  `game_closed_at` (the closing time the game's record got). Nothing of
  who was looking is kept.
- Two contests on one game: while a later contest of a public event is
  open (its first day 00:00 up to its closing time, no result — also one not
  saved since its game was chosen, which does not close the game by itself)
  and the
  game is closed only because an earlier contest closed it (the game's
  record still has that contest's `game_closed_at`), the filter answers
  **open**; nothing is written. A Close by hand writes another closing
  time, so it is respected. When that contest's Start fresh clears the
  record while the earlier close stood, its input keeps
  `data.fresh_while_closed` for the same answer.
- From then on the filter no longer overrides: Reopen / Close on the Games
  tab work as today, and later rounds never count anyway.
- `auto_close` is refused unless the site runs it (`Ctx::$source`
  'core'), before the closing time, a second time, or with a result.
- A lock held elsewhere, or a close that fails, still answers closed; a
  later request tries again. An error inside never takes the game page
  down.
- The game is never forced closed before the first day: people may
  practise. The window alone decides.
- A contest's closing time that cannot be read never closes a game.
- Once closed for the contest, `is_locked()` keeps its settings and times
  as they were.

The contest's screen (`owner_note()`, printed by core) always says first
how the game is right now, before the closing time: "Right now the game
takes scores." / "Right now the game is closed: an earlier contest closed
it. It takes scores again by itself for this contest from …" / "Right now
the game is closed, so players' scores are not saved. Reopen it on the
Games and drawings tab …"; then whether it closes by itself ("It closes by
itself at …", "Press Save on this contest once, so the game closes by
itself …", or the hidden-event sentence). After the closing time it says
why the contest does not close the game by itself, when it does not.

The contest's page never tells a visitor to play a game that will not save:
before the closing time the Play link is given only while the game takes
scores; otherwise "The game is closed until this contest starts: it takes
scores again from …" or "The game is not taking scores right now, so a
round played now is not saved. …". A round is saved only if it is finished
by the closing time (the game and its API are not changed); the page says
so: "Rounds must be finished by …; a round still being played then is not
saved."

The Games tab's line (`fishotel_events_game_note`) says "Winter Fun,
contest 3 (Frenzy week) closes this game by itself at 9:00 PM CST on
01-07-31. Only rounds played from … count for it.", then "Closed by … at
…; its standings are kept. Reopen and Close work as usual." For a contest
that does not close it: "… does not close this game by itself while its
event is not on the Giveaways page." / "… does not close this game by
itself: it was not saved before its closing time. To close the game and
keep its standings, press "Close the game now" on that contest." While a
later contest takes scores again: "An earlier contest closed this game; it
takes scores again for … until …, then closes by itself." Nothing once the
contest has a winner. The field's help on the contest says the same rules.

## Buttons (`actions()`)

| When | Button | Fields | Question asked first |
|---|---|---|---|
| Not open yet / open, with rounds from before the first day and none yet inside the contest's time, and no other contest on the game running | Start fresh (clear the scores from before the contest) | | "Clear N scores from before the contest? They are kept in the archive." |
| Closed, the game not yet closed for it (nobody asked since the time) | Close the game now and keep its standings (main) | | "The contest's closing time has passed. Close the game now and keep the standings of the contest's rounds?" |
| Closed, standings kept | Confirm the winner (main) | `pick` (radio over the kept standings, the top ticked), `reason` | "Record the line you picked as the winner? A recorded result is kept for good and shown at once." |
| Winner recorded, someone left | Pick another winner | `reason` | "Set the winner aside and make the next line of the standings the winner? Both stay on the record for good." |

`act()` checks everything again, whatever was posted:

- `start_fresh`: only before the closing time, with no result and the game
  not closed for the contest, only when rounds from before the first day
  exist, and only before the first round inside the contest's time (those
  rounds count; a press after one is refused: "Start fresh is only for
  before the first round of the contest: …"), and never while another
  contest on the same game is running (`running_other()`: its time has
  begun, it has no result and has not kept its standings — while its time
  runs, or after it while rounds inside its time wait to be kept). Start
  fresh clears every round of the game, so it would take that contest's
  rounds and could leave the game closed for it; it is not offered, the
  screen's note names that contest, and a press is refused ("Start fresh
  is not offered while <event>, contest N (<title>), on the same game, is
  running or has not kept its standings yet: … Nothing was cleared. …").
  `Store::start_over_game()` archives the standings, then
  clears every round of the game (its older slugs too). It passes
  `[ 'practice' => true, 'practice_for' => <contest id> ]` as a second
  argument, so the archive can keep these practice rounds off the public
  "Past" list; a `Store::start_over_game()` that takes one argument ignores
  it (that change is the section's, not this kind's). The input keeps
  `data.fresh_at` and `data.fresh_cleared`.
- `close_now`: the owner's way to do the same as `auto_close` when nobody
  opened the game since the closing time. Same checks, any source.
- `confirm`: only from the owner's screen, only once the game closed for
  the contest, only a line of the kept standings. Another line than the
  top needs a reason. The record: `ranked` = the kept standings in order
  (note "900 points"), proof `{ method: 'score', game, how, window_from,
  window_to, top }` (top = name, score, at — at most 25), counts =
  players / rounds in the window. A line below the top: every line above
  it stays on the record, set aside with the reason (`Record::set_aside()`
  by position), so the reason shows on the page.
- `pick_another`: needs a reason; the next line of the standings, by
  position, with no randomness.

## On the page

- `facts()` before the closing time: how to enter, "Play here: <link>",
  "Rounds must be finished by 9:00 PM CST on 01-07-31.", "Only rounds
  played from 01-05-31 12:00 AM CST count." Afterwards: the window, and
  "Winner announced …" until the winner is recorded.
- `record_html()`: the winner and the lines (with reasons), the window,
  how many played, the how line, and the kept standings as a table (at
  most 25 rows, scrolls sideways on a phone). Every text escaped once.
- `label_for()`: "Top score, confirmed by the shop".
- `forum_text( 'opening' )`: title and prize, how to enter, the Play link,
  the closing rule, "The winner is announced …", the page link. `forum_text( 'result' )`: the winner
  with the score, anyone set aside and why, the top five, the window, the
  how line, the page link. Never who pressed. In every forum text a name's square brackets are written as their full-width look-alikes (［ ］), so a name never carries forum code.

Public proof keys: `method`, `game`, `how`, `window_from`, `window_to`,
`top`. The standings rows carry name, score and time only — never an
address hash.

## Tests

`tests/game-test.php` (run from the plugin root:
`php includes/sections/events/kinds/game/tests/game-test.php`): the
manifest, fields and clean(); rounds one second before the first day and
one second after the closing time never count, whatever the board shows;
fishmas rounds inside the window count; names grouped as the wheel does;
summer time; the first request at 9 PM closes once (a held lock, a second
call, a second request); auto_close refused from the screen; Reopen
afterwards; other games and open contests left alone; the Games tab note;
confirm (the top with no reason, another line only with a reason that
shows on the record, once); pick another = the next; the public view and
forum text (names, scores and times only); Start fresh archives; 6 and
3,000 players; stand-down (no filter with the old plugin loaded, both
filters without it). `tests/guard-test.php`: no default game; a contest
saved after its closing time (the owner's Save, past dates) and a contest
of a hidden event never close the live game; two contests on one game (the
second takes scores again, a Close by hand respected); Start fresh only
before the first round inside the contest's time; no forum code from a
name. `tests/walk-test.php` (the two walks): Close the game now on an ended
contest while another on the game is open, a game closed by hand while a
contest is open (no Play link, the screen says so), an upcoming contest
after an earlier close, the screen's game state line, the closing-time
sentence, Start fresh's practice flag, the opening post's announce day.
`tests/settle-test.php`: Start fresh while another contest on the game is
running (not offered, refused, its rounds kept, the game open for it), and
offered again once that contest kept its standings.
