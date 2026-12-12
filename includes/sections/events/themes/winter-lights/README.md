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
| `art/*.webp` | The pictures, one file each (below); `art/drawn/*.svg` the drawn versions, unused, each one line away from being used again. |
| `dress/lobby-board.css` | The Lobby Board's own colours (`--lb-*`) set from the theme's; loaded only on a contest shown in that style. |
| `tests/theme.test.js` | The theme's own test (below). |

There is no `art.js`: every picture is a file in `art/`, named once in
`theme.css`, so a picture changes by swapping a file and its one line, with
no code change.

## The places (`theme.json`)

| Place (core) | Art | What it shows |
|---|---|---|
| `head` | `garland` | An evergreen garland under the header, with glass bulbs that twinkle (and chase during a winner moment). |
| `days` | `day-tree` | The event page's scene, left: the tree; each day is an ornament on it (lit once past, today's outlined and swinging, the rest dark glass). From the event's data on `.fhe-ev[data-fhe-event]`. |
| `contests` | `mantel` | The scene, right: the mantel with one stocking per contest (2 to 8 hang in one row, sized to end above the hearth), its number on the cuff; a stocking is full once its contest has a winner, the one on now glows red, the ones to come hang empty. Under the fireplace, never over the fire, the tags as a list of their own, all one size: number, title whole on up to two lines (a size smaller; only a title too long for two lines is cut with "…"; the whole title is the tag's title text) and "Winner: …" (the name whole on up to two lines: "Winner:" then the name, or both on one line when they fit; only a name wider than a whole tag line is cut with "…") / "On now" / "Winner soon" / "Days 7 to 9", each linking to its contest. Up to 4 tags side by side, 5 to 8 in two rows; on a phone one under the other. Names are text only. |
| `stage-frame` | `window` | Frost growing in from the window's top corners and icicles along its top edge; the stage gets a cream window frame. |
| `card-corner` | `corner-hats` | A Santa hat resting on the top-right corner of the winner card, in front of the reveal style's own layers (z-index 5: the Lobby Board's veil, rays, confetti and words go to 4) and under its name plate (60). |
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
see-through background.

The pictures in use are WebP files with a see-through background, each made
at most at twice the largest size a page shows it at (the tree at 1.6 times,
the fireplace and the frost a little under twice, to keep the event page
light) and fitted to its place: the
anchor points below (where the page hangs, writes or sets something on a
picture) are the same as the drawn version's, except where its line says
otherwise. The drawn version of every piece is kept, unused, in
`art/drawn/` (SVG).

| File | Shape (its line) | Pixels | Where it is used | Drawn version |
|---|---|---|---|---|
| `art/tree.webp` | 360 × 440 | 576 × 704 | The tree that holds the days (snowflake and bow on top, presents under it). It has no ornaments of its own: the page hangs them, in rows centred at x 180 from y 128 to y 354, so the tree's middle (trunk and top) is at x 180, it stands 434 high on the frame's floor, and its branches reach past every ornament for 5, 12 and 20 days. | `art/drawn/tree.svg` |
| `art/fireplace.webp` | 640 × 320 | 1000 × 500 | The mantel with garland and fire, 576 wide in the middle; the shelf's top at y 32 (the fish sits there), the garland y 62 to 99. The stockings hang 26.8 % down (y 86): their loops lie on the garland. | `art/drawn/fireplace.svg` |
| `art/stocking-empty.webp` | 110 × 170 | 220 × 340 | A contest to come, or on now; the loop's top (y 0) hangs from the shelf. The number on the cuff: x 46 %, y 34 % (on its line). | `art/drawn/stocking-empty.svg` |
| `art/stocking-full.webp` | 110 × 170 | 220 × 340 | A contest with its winner: a candy cane, a present and an ornament poke out. The same frame and scale as the empty one (from the cuff down they are the same picture). | `art/drawn/stocking-full.svg` |
| `art/snowman.webp` | 180 × 240 | 360 × 480 | Pops up and cheers in the winner show; stands on the frame's bottom edge. | `art/drawn/snowman.svg` |
| `art/santa-hat.webp` | 120 × 96 | 240 × 192 | The winner card's corner, the winner plates, the event card's corner, tossed in the show; the brim 3 above the bottom. | `art/drawn/santa-hat.svg` |
| `art/fish.webp` | 200 × 160 | 180 × 144 | The shop's fish in a Santa hat and scarf, sitting on the mantel: its belly at y 141, on the shelf's top; centred at x 90, so its tail ends on the shelf. | `art/drawn/fish.svg` |
| `art/present.webp` | 140 × 110 | 280 × 220 | A present's box without its lid (the show); its top edge at y 48, its bottom at y 101. | `art/drawn/present.svg` |
| `art/present-lid.webp` | 140 × 64 | 280 × 128 | Its lid with the bow, cut from the same closed present: resting at top -14 % it sits exactly on the box, and flies off. | `art/drawn/present-lid.svg` |
| `art/train-engine.webp` | 220 × 130 | 325 × 192 | The toy train's engine; every train piece is at one scale and its wheels touch y 124. | `art/drawn/train-engine.svg` |
| `art/train-car.webp` | 168 × 130 | 248 × 192 | A car with a blank sign board; the page writes on it where its line says (left 14.5 %, right 13.3 %, top 11.5 %, height 38.5 %). | `art/drawn/train-car.svg` |
| `art/train-gifts.webp` | 168 × 130 | 248 × 192 | A car of presents. | `art/drawn/train-gifts.svg` |
| `art/train-caboose.webp` | 156 × 130 | 230 × 192 | The caboose. | `art/drawn/train-caboose.svg` |
| `art/garland.webp` | 240 × 92 | 438 × 168 | One swag of garland, repeated across; it is the same both ways round, so each join is a mirror join. The bulbs are CSS, hung on its wire (M0 16 Q120 80 240 16). | `art/drawn/garland.svg` |
| `art/icicles.webp` | 480 × 40 | 528 × 44 | Snow and icicles along the stage's top edge, repeated across: one strip and its mirror image, so every join meets itself. | `art/drawn/icicles.svg` |
| `art/snowflake.webp` | 48 × 48 | 96 × 96 | Beside the event page's small heading. | `art/drawn/snowflake.svg` |
| `art/frost.webp` | 800 × 600 | 1200 × 900 | Light frost in the two top corners of a pane (the rest see-through), stretched over the scene (at 60 %) and the stage (at 50 %). | `art/drawn/frost.svg` |

**To switch a piece back to its drawn version**, put its line below in place
of its line in `theme.css` (section 2, "the art list"); nothing else changes.
For a new picture of a piece, fit it to the same place, save it as
`art/<piece>.webp` and keep its line's shape (`aspect-ratio`) the picture's
own.

```css
.fhe-theme-winter-lights .fhe-wl-art--tree { background-image: url(art/drawn/tree.svg); aspect-ratio: 360 / 440; }
.fhe-theme-winter-lights .fhe-wl-art--fireplace { background-image: url(art/drawn/fireplace.svg); aspect-ratio: 640 / 320; }
.fhe-theme-winter-lights .fhe-wl-art--stocking-empty { background-image: url(art/drawn/stocking-empty.svg); aspect-ratio: 110 / 170; --fhe-wl-cuff-x: 35%; --fhe-wl-cuff-y: 22%; }
.fhe-theme-winter-lights .fhe-wl-art--stocking-full { background-image: url(art/drawn/stocking-full.svg); aspect-ratio: 110 / 170; --fhe-wl-cuff-x: 35%; --fhe-wl-cuff-y: 22%; }
.fhe-theme-winter-lights .fhe-wl-art--snowman { background-image: url(art/drawn/snowman.svg); aspect-ratio: 180 / 240; }
.fhe-theme-winter-lights .fhe-wl-art--santa-hat, .fhe-theme-winter-lights .fhe-plate::after, .fhe-ev-card.fhe-theme-winter-lights::after { background-image: url(art/drawn/santa-hat.svg); aspect-ratio: 120 / 96; }
.fhe-theme-winter-lights .fhe-wl-art--fish { background-image: url(art/drawn/fish.svg); aspect-ratio: 200 / 160; }
.fhe-theme-winter-lights .fhe-wl-art--present { background-image: url(art/drawn/present.svg); aspect-ratio: 140 / 110; }
.fhe-theme-winter-lights .fhe-wl-art--present-lid { background-image: url(art/drawn/present-lid.svg); aspect-ratio: 140 / 64; }
.fhe-theme-winter-lights .fhe-wl-art--train-engine { background-image: url(art/drawn/train-engine.svg); aspect-ratio: 220 / 130; }
.fhe-theme-winter-lights .fhe-wl-art--train-car { background-image: url(art/drawn/train-car.svg); aspect-ratio: 180 / 130; --fhe-wl-sign-l: 13.5%; --fhe-wl-sign-r: 13.5%; --fhe-wl-sign-t: 21%; --fhe-wl-sign-h: 33%; }
.fhe-theme-winter-lights .fhe-wl-art--train-gifts { background-image: url(art/drawn/train-gifts.svg); aspect-ratio: 180 / 130; }
.fhe-theme-winter-lights .fhe-wl-art--train-caboose { background-image: url(art/drawn/train-caboose.svg); aspect-ratio: 170 / 130; }
.fhe-theme-winter-lights .fhe-wl-art--garland { background-image: url(art/drawn/garland.svg); aspect-ratio: 240 / 92; }
.fhe-theme-winter-lights .fhe-wl-art--icicles { background-image: url(art/drawn/icicles.svg); aspect-ratio: 120 / 40; }
.fhe-theme-winter-lights .fhe-wl-art--snowflake, .fhe-theme-winter-lights .fhe-ev-kicker::before { background-image: url(art/drawn/snowflake.svg); aspect-ratio: 48 / 48; }
.fhe-theme-winter-lights .fhe-wl-art--frost, .fhe-theme-winter-lights .fhe-ev-scene::after { background-image: url(art/drawn/frost.svg); aspect-ratio: 800 / 600; }
```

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
`theme.css`; no address but the SVG namespace; every picture one file
(SVG, WebP or PNG) at the shape its line says and at most twice that size,
a WebP see-through and without EXIF / XMP, named once in `theme.css` and in
this README; every drawn version in `art/drawn/` at its size, with its line
here; no layer
above z-index 50; the places filled from the page's data as text in a fake
browser; the mantel with 2 to 8 contests and long titles in real Chromium
at five widths, with titles of real lengths ("Winter Photo", "Weigh the
Pile", "Evening Feeding Frenzy", "Thank-you draw (final)"): tags clear of the
fireplace, one size, every such title whole on two lines at most, only a
title too long for two cut with "…", the third line kept, the full title as
title text, a list on a phone; winners' names of 9, 16, 24 and 40
characters (with and without spaces or underscores) with 2, 4, 5 and 8
contests at 1280, 1000 and 390: the name whole on up to two lines, only one
wider than a whole tag line cut with "…", "On now" / "Days 7 to 9" as they
were, the tags one size and inside the scene; reduced motion and `?rm=1` stop the snow and the show with no
timer left; the show never covers the card or the bar (geometry in the fake
browser, and frame by frame in real Chromium when Playwright is installed,
SKIPPED otherwise); the real event's words (read from
`$FHE_FORBIDDEN_WORDS_FILE`, SKIPPED without it). The contract tests
(`tests/contract.test.js`, `tests/contract-test.php`) check it like every
theme folder.
