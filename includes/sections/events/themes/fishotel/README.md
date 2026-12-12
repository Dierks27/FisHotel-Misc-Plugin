# Theme: FisHotel (`fishotel`)

The shop's own look, and the theme every event falls back to
(`Registry::theme_for()`). Dark panels with gold, exactly the values of
`css/giveaways.css` (the Giveaways page), read from the shop theme's own
`--fh-*` variables with the same values as fall-backs.

- `theme.json`: no places (`{}`): the head, days, contests, stage-frame,
  card-corner, aside and foot places stay empty and take no room.
- `theme.css`: sets core's variables (`--fhe-bg`, `--fhe-panel`,
  `--fhe-panel-2`, `--fhe-text`, `--fhe-text-2`, `--fhe-accent`,
  `--fhe-accent-text`, `--fhe-winner`, `--fhe-line`, `--fhe-font-display`,
  `--fhe-font-body`) plus `--fhe-open` (the green of an open contest) and
  `--fhe-ok` / `--fhe-bad` (a result the visitor's browser checked: it
  matches / it does not). One
  rule, under `.fhe-theme-fishotel`, so it dresses the page (`body`) and an
  event card on the Giveaways list alike.
- No script, no picture, no font file: the two fonts are the shop theme's.
- `pairs`: every text / background pair the pages use, each at least
  4.5 : 1 (checked by `tests/contract.test.js`, which also holds every theme
  to the fixed set of pairs core prints, listed or not).

No tests of its own: the contract tests check it like every theme folder.
