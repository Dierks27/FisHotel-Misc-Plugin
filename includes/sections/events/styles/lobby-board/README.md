# Lobby Board (reveal style)

Every entrant is a room key on the hotel's lobby board. The lights go down,
a spotlight hops across the keys, slows and stops on the winner's key. The
key flies up into the gold name plate, the name flips in letter by letter,
a light sweeps the plate and gold confetti bursts. About 14 seconds for one
winner.

It fits contests that show **names** (`style.json`: `fits: [ "names" ]`).

## It only shows the record

The style picks nothing. Core hands it the finished record (`view.result`)
and the name that lands is always `view.result.winners`. `Math.random` only
decides which keys the light passes over and how the confetti flies. After
"Pick another winner" it lands on the new winner and says, in words, who was
called first and why that person was set aside.

## What it promises

- **Skip / Sound / Watch again belong to core** and sit outside the stage.
  Nothing of this style leaves its root (no fixed layer), so the bar is never
  dimmed or covered while the stage is dark. Sound is off unless core's Sound
  button is on (`opts.sound.on`, read before every sound); sounds are made in
  the browser, there are no sound files.
- **The winner's name is the clearest thing on the screen.** It lands on the
  plate at `z-index: 60`; the confetti canvas (`data-ht-keepclear`) and the
  veil that dims the board sit below it, so nothing passes over the name.
  The plate list is `data-ht-keepout` for a theme.
- **Big lists.** Up to 120 entrants every key is on the board (a scrolling
  window past 48 keys that keeps the lit key in view). Above 120 the board
  shows 60 keys in A to Z order around the winner's (where the winner sits
  among them comes from the name, so the middle key gives nothing away) and
  says "and 2,940 more keys on the board". The count line says how many
  entered ("3,000 people entered (3,012 entries)."). At most about 65
  elements hold a name at any time.
- **Reduced motion:** `play()` shows the finished result at once, exactly as
  `still()` draws it; the CSS turns every animation off.
- **Skip:** the result at once, every timer stopped, `done` settled.
- **destroy()** before landing stops, lands nothing and empties the stage.
- Names are set with `textContent` only. No request of any kind.
- Each landed name sits in an element carrying `data-fhe-landed`; a
  `winner` moment is sent once per name with its plate as the card (big for
  the last).
- Phone at 390 px: one plate, a three-column board window of 280 px.

## Colours and themes

The style keeps its own lobby colours as `--lb-*` variables on its root and
reads core's two font variables. A theme dresses it by setting those
variables in `themes/<theme>/dress/lobby-board.css` (loaded only with this
style). Every rule here is under `.fhe-style-lobby-board`.

## Files

| File | What |
|---|---|
| `style.json` | The manifest |
| `style.js` | `FHEStage.register( 'lobby-board', { play, still } )` |
| `style.css` | The look, every rule under `.fhe-style-lobby-board` |
| `tests/lobby.test.js` | This style's own test (below) |

## Tests

`node includes/sections/events/styles/lobby-board/tests/lobby.test.js`
(run by `events/tests/modules.test.js` too; the contract test also plays
this folder):

- the manifest as pinned; it registers itself;
- the landed name is `view.result.winners` under three `Math.random` stubs,
  with 6, 38 and 3,000 entrants, played to the end; at most 200 elements
  hold names; no timer left at the end;
- Skip at once (one winner moment, no timer left, done settled), also after
  the name landed;
- reduced motion: the result at once, the same as `still()`;
- after Pick another: skip, the end, `still()` and reduced motion all land
  on `ranked[ 1 ]` and say who was set aside and why;
- `destroy()` before landing; a view without a result;
- the board: 6, 1, 100 (a scrolling window) and 3,000 (a sample of 60
  around the winner, the same for one record, its place changing from one
  winner to the next, "and … more", the count line);
- `<b>BoldBo</b>` is shown as text; a very long name lands whole;
- no request, nothing added outside the stage, sound only while on;
- the CSS: no fixed layer, every `z-index` at most 60, the plate above the
  confetti, a reduced-motion block.
