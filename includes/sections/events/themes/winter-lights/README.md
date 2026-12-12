# Theme: Winter lights (`winter-lights`)

A winter night with Christmas lights: snow, a string of glass bulbs, a
tree that holds the days of the event, a mantel with one stocking per
contest, a frosted window round the reveal, Santa hats and a toy train.
Nothing religious of any faith (the tree has a snowflake on top), and no
event's own name, date, prize or wording anywhere: the pages bring their
own words.

The theme **only dresses**. It sets colours, fills the empty places core
prints, and plays a small show when a reveal style lands a winner. It never
changes who wins, the order of the reveal, any text of the page or the
record, makes no request and loads nothing from outside (no web font: the
fonts are the visitor's own Georgia and system font).

## Files

| File | What it is |
|---|---|
| `theme.json` | The manifest: the places and every text / background pair (each at least 4.5 : 1). |
| `theme.css` | Core's variables (`--fhe-*`), the theme's own (`--fhe-wl-*`), **the art list** (one line per picture), the dress of the places and of core's own classes, the winner show, the less-motion rules. Every rule under `.fhe-theme-winter-lights`. |
| `theme.js` | Fills the places, lets the snow fall, plays the winner show. Without it the pages still read well, with no pictures, no snow and no show. Not loaded on the Giveaways list (the event card there is CSS only). |
| `art/*.svg` | The pictures, one file each (below). |
| `dress/lobby-board.css` | The Lobby Board's own colours (`--lb-*`) set from the theme's; loaded only on a contest shown in that style. |
| `tests/theme.test.js` | The theme's own test (below). |

There is no `art.js`: every picture is a file in `art/`, named once in
`theme.css`, so a picture changes by swapping a file, with no code change.

## The places (`theme.json`)

| Place (core) | Art | What it shows |
|---|---|---|
| `head` | `garland` | An evergreen garland under the header, with glass bulbs that twinkle (and chase during a winner moment). |
| `days` | `day-tree` | The event page's scene, left: the tree; each day is an ornament on it (lit once past, today's outlined and swinging, the rest dark glass). From the event's data on `.fhe-ev[data-fhe-event]`. |
| `contests` | `mantel` | The scene, right: the mantel with one stocking per contest (2 to 8 hang in one row, sized to end above the hearth), its number on the cuff; a stocking is full once its contest has a winner, the one on now glows red, the ones to come hang empty. Under the fireplace, never over the fire, the tags as a list of their own, all one size: number, title on one line (a long one cut with "…"; the whole title is the tag's title text) and "Winner: …" / "On now" / "Winner soon" / "Days 7 to 9", each linking to its contest. Up to 4 tags side by side, 5 to 8 in two rows; on a phone one under the other. Names are text only. |
| `stage-frame` | `window` | Frost growing in from the window's top corners and icicles along its top edge; the stage gets a cream window frame. |
| `card-corner` | `corner-hats` | A Santa hat resting on the top-right corner of the winner card. |
| `foot` | `train` | A toy train with a "Happy Holidays" sign running along a track. |
| `aside` | (none) | Left empty. |

Without a theme (or without its script) every place stays empty and takes
no room.

## The dress (CSS only)

- The page: a night-blue sky; the snow falls on a canvas at `z-index: -1`,
  so every panel, the stage and the winner card hide it: **snow never passes
  over the winner's name** or any panel's words.
- Snow resting on the top edge of every panel, contest card and event card.
- The days strip: a wire with a glass bulb per day (lit, today outlined and
  glowing, the days to come dark glass), numbers in dark ink on the lit
  bulbs and light ink on the glass.
- Buttons candy red with white letters; the quiet ones gold.
- The winner plate evergreen, the name in gold, a Santa hat on its corner.
- The event card on the Giveaways list: the same colours, snow on its top
  edge, a Santa hat on its corner, the little day bulbs in the lights'
  colours. It keeps its dress for good after the event, while the rest of
  the list stays as it is.

## The winner show

On `fh:moment` `winner` (sent by the reveal style when a name lands), for
about 3.6 s (4.4 s for the last or only winner), on ONE fixed layer at
`z-index: 46` (the winner card and core's bar are at 60):

- snow and coloured sparks fly out from the edges of the winner card;
- Santa hats are tossed up at the two sides of the screen (2 on a phone,
  4 to 6 on a desktop), tilting but never spinning;
- the snowman pops up at the bottom left and cheers;
- a present pops up at the bottom right and its lid flies off;
- on a wide screen the toy train pulls a copy of the name across the
  bottom (text only; the card stays the real one);
- the garland's lights chase.

**Keep-out:** the guarded places are the whole winner card (the nearest
`[data-ht-keepout]` round the name) and every `[data-ht-keepout]` (core's
bar). They are measured again on every frame: a spark is never drawn where
any of it could touch one (its own size plus 3 px); a hat, the snowman, the
present or the train vanishes at once while it is near one (8 px plus twice
what it moved in the last frame; 60 px before the first frame is painted)
and fades back in when clear. If the card is off screen, nothing plays. `start`
and `clear` stop the show at once. A style's own layers marked
`data-ht-keepclear` (the Lobby Board's confetti) are the style's and are
left as they are.

**Less motion** (`prefers-reduced-motion: reduce`, or `?rm=1` in the
address for testing, which puts the class `fhe-wl-calm` on the page): no
snow, no twinkle, no chase, no swing, the train parked, no show; the hats
stay still on the card and the plates.

**Sound:** the theme makes none.

## The art: one file per piece

House style: no outlines, light from the top left, soft shading toward the
bottom right, one highlight, rounded shapes, one small palette (candy red,
evergreen, gold, ice blue, snow white, wood brown). Every picture has a
see-through background. To use better art, replace the file with one of the
**same size and shape**; for a PNG or WebP change only the file name on its
line in `theme.css` (section 2, "the art list").

| File | Size (px) | Where it is used |
|---|---|---|
| `art/tree.svg` | 360 × 440 | The tree that holds the days (snowflake on top, presents under it). It has no ornaments of its own: the page hangs them, in rows centred at x 180 from y 128 to y 354. |
| `art/fireplace.svg` | 640 × 320 | The mantel with garland and fire; the stockings hang from the shelf's underside at about 26 % of its height. |
| `art/stocking-empty.svg` | 110 × 170 | A contest to come, or on now; the loop's top (y 0) hangs from the shelf. |
| `art/stocking-full.svg` | 110 × 170 | A contest with its winner: a candy cane, a present and an ornament poke out. |
| `art/snowman.svg` | 180 × 240 | Pops up and cheers in the winner show. |
| `art/santa-hat.svg` | 120 × 96 | The winner card's corner, the winner plates, the event card's corner, tossed in the show. |
| `art/fish.svg` | 200 × 160 | The shop's fish in a Santa hat and scarf, sitting on the mantel. |
| `art/present.svg` | 140 × 110 | A present's box without its lid (the show). |
| `art/present-lid.svg` | 140 × 64 | Its lid with the bow; sits on the box and flies off. |
| `art/train-engine.svg` | 220 × 130 | The toy train's engine; every train piece's wheels touch y 124. |
| `art/train-car.svg` | 180 × 130 | A car with a blank sign board (the page writes on it: board x 22 to 158, y 26 to 70). |
| `art/train-gifts.svg` | 180 × 130 | A car of presents. |
| `art/train-caboose.svg` | 170 × 130 | The caboose. |
| `art/garland.svg` | 240 × 92 | One swag of garland, repeated across; the bulbs are CSS, hung on its wire (M0 16 Q120 80 240 16). |
| `art/icicles.svg` | 120 × 40 | Snow and icicles along the stage's top edge, repeated across. |
| `art/snowflake.svg` | 48 × 48 | Beside the event page's small heading. |
| `art/frost.svg` | 800 × 600 | Frost growing in from the corners of a pane, stretched over the scene and the stage. |

## Colours

Core's variables: page `--fhe-bg` #0a1630, panels `--fhe-panel` #102347,
wells `--fhe-panel-2` #07112a, text #f3f6fb and #c4d1e6, gold accent
#f2c14e (dark ink #2a1a00 on it), winner gold #f6d27a, open green #3ddc84,
and the two colours of a drawing's "Checked in your browser" line, `--fhe-ok`
#3ddc84 and `--fhe-bad` #ff9aa5 (core's rule paints the line from its class
`is-ok` / `is-bad`; the theme sets only the colours, at least 7.7 : 1 on both
panels).
The theme's own: the plate `--fhe-wl-plate`, the six light colours
`--fhe-wl-light-1` to `-6` with dark ink `--fhe-wl-bulb-ink`, dark glass
`--fhe-wl-glass`, the stocking tags (`--fhe-wl-tag`, `-tag-ink`,
`-tag-win`), the red of "on now" and the buttons (`--fhe-wl-on`,
`-on-ink`), the train's sign (`--fhe-wl-sign`, `-sign-ink`). Every pair
used for text is in `theme.json`'s `pairs`.

## Tests

`tests/theme.test.js` (node, from the plugin root; also run by
`tests/modules.test.js`): the manifest; every pair at least 4.5 : 1 from
`theme.css`; no address but the SVG namespace; every picture one file at
its stated size, named once in `theme.css` and in this README; no layer
above z-index 50; the places filled from the page's data as text in a fake
browser; the mantel with 2 to 8 contests and long titles in real Chromium
at five widths (tags clear of the fireplace, one size, one line each, the
full title as title text, a list on a phone); reduced motion and `?rm=1` stop the snow and the show with no
timer left; the show never covers the card or the bar (geometry in the fake
browser, and frame by frame in real Chromium when Playwright is installed,
SKIPPED otherwise); the real event's words (read from
`$FHE_FORBIDDEN_WORDS_FILE`, SKIPPED without it). The contract tests
(`tests/contract.test.js`, `tests/contract-test.php`) check it like every
theme folder.
