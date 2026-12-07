# Packing — headless tests

All run without WordPress, WooCommerce, a database or the network.
`wp-stubs.php` supplies the WordPress functions the section touches (and
the two product-editor fields of WooCommerce it draws) —
options (every read and write is counted), capabilities, nonces, the AJAX
replies (they throw `Fh_Test_Json`, so a test can call a real handler and
read what it would have answered) and a hook registry that remembers every
`add_action()` / `add_filter()`. A warning, a notice or a deprecation
stops a test. `fakes.php` stands in for WooCommerce: a product (simple,
variable, variation), an order line, an order, the registries
`wc_get_product()` / `wc_get_order()` answer from, and a store answered
from the fake products — each counts its writes, so a test can tell what
was saved and through which method. `fake-clean-room.php` is the Clean
Room as this section meets it: stand-ins for its `Store` and `Settings`,
and its **real** `Sizes` class when that file is in the plugin.

Every bag, box, fish, size, order and number in these files is invented.

```
php  includes/sections/packing/tests/suggest-test.php
php  includes/sections/packing/tests/settings-test.php
php  includes/sections/packing/tests/bags-test.php
php  includes/sections/packing/tests/boxes-test.php
php  includes/sections/packing/tests/lines-test.php
php  includes/sections/packing/tests/order-test.php
php  includes/sections/packing/tests/product-test.php
php  includes/sections/packing/tests/page-test.php
php  includes/sections/packing/tests/storefront-test.php
php  includes/sections/packing/tests/foam-cuts-seam-test.php
php  includes/sections/packing/tests/upsize-test.php
php  includes/sections/packing/tests/today-line-test.php
php  includes/sections/packing/tests/layers-test.php
php  includes/sections/packing/tests/shipment-plan-test.php
php  includes/sections/packing/tests/third-bag-test.php
php  includes/sections/packing/tests/invoice-fish-test.php
php  includes/sections/packing/tests/invoice-fish-fix-test.php
node includes/sections/packing/tests/packing-admin.test.js
```

Each file passes by itself and exits non-zero on a failure. The
helper files (and `invoice-fish-fakes.php`, the invented shop the two
invoice-fish tests share) exit cleanly when they are run directly (the CI runs every
`tests/*.php`).

- **suggest-test.php** — the pure rule: one bag size; mixed sizes (the fill
  is the sum of bags needed ÷ how many fit); a fill that lands exactly on
  100 % whatever floating point makes of it; the smallest box by volume,
  not by list order (the emptier of two the same size, then by name); on
  the line at, just under and around the threshold; a blank *how many fit*
  (the bag does not go in that box); a split across boxes (largest first,
  bulkiest bags first, the smallest box for what is left, never past the
  cap); a bag no box takes (set aside and named, the rest boxed); no boxes
  at all; nothing to pack; the fish-per-bag seam; every box against the
  order for the "choose another box" list.
- **settings-test.php** — nothing is seeded; who may save and with which
  nonce, for all four saves; bag sizes (ids are kept on a rename and never
  reused, a stale page never deletes and never brings a removed bag back,
  the option is stored without autoload); the field sanitisers; the own box list; how many fit (blank
  and 0 = does not go, a column the form never had keeps its number); the
  percent; a renamed box keeping its numbers — by the box its row says it
  was in the own list (never by the row's place: the same form posted
  twice, a page drawn before a box was removed, rows that say nothing, a
  row that claims another box), by its size otherwise; the size → bag map; a removed bag taking its
  numbers and its sizes with it; a corrupted option reading as safe
  values; one invalid value and nothing is saved, for every save; the AJAX
  handlers only sending the answer.
- **bags-test.php** — what counts as a size; the list of sizes while the
  Clean Room is not there (this section's own lookup, the filter, no
  attribute at all) and when it is (its attribute, its typed list, the
  Clean Room failing); the rule (own value, else the map, else none; a
  removed bag); the bag of a product (a variation, a size typed on the
  product, a simple product with one size or several); only what is
  packed in a bag having one (the rule of *Livestock — packed in a bag*:
  a stored yes, a stored no — in a fish category and with a Bag size
  stored earlier, which is kept —, no stored choice in a fish category
  and outside one, a Bag size from before the checkbox, a variation read
  from its parent); the bag of an order line (its product, the size on the
  line, the filter; nothing is written to the line; none for a line whose
  product is not packed in a bag); the bag of a size; fish per bag; the
  fill tool — a preview
  that changes nothing, a run that sets only what has no value through
  `update_meta_data()` + `save_meta_data()`, a batch at a time behind a
  cursor, a value set since the list was read left alone, a failed write
  counted, only fish filled (a variation of a product outside the fish
  categories counted, never planned and never written), the tool going by
  the checkbox (a ticked product filled whatever its category, an unticked
  fish counted and left alone, the stored choices read in one go), a
  product with a Bag size from before the checkbox on only some of its
  variations (the others counted, in words that do not call a box "off"
  that the editor draws ticked; planned once "yes" is stored), and every
  reason the tool refuses to run.
- **boxes-test.php** — a box (key, inches, size, volume); ShipTracker
  absent; an older build without `get_standard_boxes()` (guarded with
  `method_exists`); the active build providing them (they are the boxes in
  use, the own list kept); *how many fit* following a box by its name or
  by its size; an empty list, a list with nothing usable, a throwing or
  nonsense answer; the `fishotel_packing_boxes` filter; the real class
  name `FST_Settings`.
- **lines-test.php** — an ordinary order end to end (lines, bags by size,
  the box and its fill, what is ignored); a line with no bag size (listed,
  the suggestion marked incomplete); refunds and lines that already left;
  fish that are not shop products; an Invoice kept as one line (its
  snapshot as JSON or an array, no snapshot, a snapshot with no fish);
  what is a fish (the pick list's order of questions, a product with a Bag
  size of its own from before the checkbox, the shared filter); the
  product's checkbox deciding (ticked whatever the category; unticked
  ignored by the suggestion and named as that, its Bag size kept; a ticked
  product without a bag listed as incomplete; an invoice that names an
  unticked product; a line with no product read as before); fish per bag; a combined box read
  through its live sources (not its copies, not a cancelled source; no
  source loading; every source cancelled); an order that went into one;
  what a person is told (split, on the line said once for two boxes of a
  kind, no boxes, no numbers, a bag no box takes, a split that stops at
  the most boxes a suggestion names, no bags defined, no fish); and with stand-ins for the Batch plugin's Ship Day class and the
  theme's invoice reader.
- **foam-cuts-seam-test.php** — the seam with the Foam Cuts section,
  both real: Foam Cuts' own readers against this section's real box list
  and the real `fishotel_packing_suggest()` / `_confirmed_box()` (asked
  with the order ID). Switched off, the functions exist all the same and
  Foam Cuts does not take them for the section; switched on, its box
  list is this section's (read from the classes — there is no
  `fishotel_packing_boxes()` function, that name is the filter), an
  order's box is the suggestion, then the confirmed one (two boxes are
  two, not four), an order with nothing to bag has none, and a box Foam
  Cuts' list does not have is kept by its size. 16 checks.
- **order-test.php** — (0.46.26, part 8b) a local pickup — by the marker or
  by its *Local pickup* shipping line — keeps its fish and bags and shows
  "Local pickup — no box needed" with no suggested box, no Confirm, no box
  to choose (Refresh stays); a shipped order is drawn as before. Then: who may confirm; confirming the suggestion (two
  `update_meta_data()` and one `save()` on the order object, nothing
  else: no note, no status change); only the suggestion that was looked at
  is confirmed (the order changed since the box was drawn, the same box at
  another fill, a button that says nothing: 409, nothing written, the box
  drawn again); the stored record; choosing another
  box, several of a box; every refused value; clearing; an incomplete
  suggestion; nothing to suggest; an order that went into a combined box
  (confirmed there, not here); what is read back; the contracts with their
  filters and actions, a filter that answers nonsense, the "unavailable"
  answer, and the contracts going by the product's checkbox (no bag and no
  line for an unticked product, a bag for a ticked one outside the fish
  categories, a Bag size from before the checkbox); the Packing box on
  both order screens and what it draws (escaped; what was unticked named
  apart from what is not a fish); the AJAX handler, also when it refuses with the box as it
  stands now.
- **product-test.php** — the dropdown's options; the rule of a save; who
  may save; the field on a variation and on a simple product; the two save
  handlers writing one hidden meta through the product object; a variable
  product having none of its own. The checkbox: where it is drawn; its
  default (a fish category or not, simple and variable); a stored yes and
  no; a Bag size from before the checkbox (the product's own, a
  variation's, a value that names no bag; the note under a box ticked
  only for a variation's — and no note anywhere else); the class on the product-data
  box that hides the Bag size fields, the stylesheet rule and the script
  line behind it; the rule of its save and the save itself — ticked,
  unticked (the Bag size kept), ticked again, left as drawn (nothing
  stored), clicked off and on again (stored), not on the form, a bad nonce, no nonce, no capability, the
  parent product only and never a variation.
- **page-test.php** — the Packing page drawn headless: who may open it;
  the three tabs with nothing typed, then with bags, sizes and boxes; each
  form with its nonce and the fields its save reads (which forms redraw
  the page once saved; each stored box saying which box it is); what the page says
  when something is not available; names escaped; ShipTracker providing
  the boxes; the assets (the Packing page, and the product edit screen of
  a user who is shown the fields — no other screen).
- **storefront-test.php** — a front-end request loads nothing but the
  section's own file, reads no option and hooks one thing only —
  ShipTracker's own filter for the fish of a box, which hands the number
  back without loading or reading anything when there is nothing to count;
  in wp-admin the
  hooks are exactly the product editor's, the order screen's, the page's
  assets and the admin AJAX saves — none of the hooks that print
  variation, cart, checkout, e-mail, invoice or order-item data or build a
  REST / Store API answer; the source (comments stripped) is scanned for
  what the section must never do — a public AJAX action, a REST route,
  registered meta, order-item meta, post meta written (read once only: the
  products list's Name cell, from the cache the list primed), an e-mail, a
  stock or status change, money, an attribute / term / variation, a
  request to another server, a cron event, a table — and for `$wpdb`
  outside the Store (which only reads); the only meta ever written (the
  checkbox's by the product editor alone, its key spelled in one place,
  no view drawing or reading it); the hidden meta keys, `_fh_packs_in_bag`
  among them; working out a suggestion or a line's bag writing nothing
  anywhere — also with the checkbox stored as yes and as no, the choice
  never reaching the variation or the order line.
- **upsize-test.php** — the fit model by the numbers (D = 2W / π; the
  filled share, the setting's and a bag's own; the foam off every side,
  this section's setting and Foam Cuts' thickness while that section is
  on; the D × D floor squares; the single-size grid check, the smaller
  answer winning; the rows of mixed sizes; a bag too wide for the floor;
  a bag taller than the box still used, with where to tie it off; a typed
  number winning, and the Boxes tab's saves still reading only what was
  typed); the two settings and a bag's own share, saved and refused; the
  fill of a box; the round robin (the owner's example — one 2" fish alone
  in an 8 × 8 × 8 box ends in the largest bag that fits —, two fish of
  different sizes both moved up, the larger first in each round wherever
  its line is, a tie keeping the order of the lines, a tight box moving
  nobody, a bag with no number for the box passed over, never past the
  last bag, a bag chosen by hand taking its space first, chosen bags that
  overfill or do not go in); on an order (the box chosen from the
  smallest bags and not on the line, the bags to use, the plan, nothing
  written); a split upsized box by box; the bags chosen by hand (who may
  choose — capability and nonce —, a line or a bag that is not there,
  stored through the order object, surviving a reload and respected, an
  overfill stored with a warning, back to Auto, Auto twice writing
  nothing, confirming another box working the bags out again, clearing
  it, an order inside a combined box); a fish whose bag the confirmed box
  does not take (a Pouch no box takes: confirming the suggested box or
  another one keeps the Goby moving up, with no false warning; an Extra
  large only Cube 12 takes, with Cube 8 confirmed: left out and said;
  boxes chosen by hand that cannot hold it all: the rest in the last box
  that takes its bag); `fishotel_packing_bag_for_item()`
  with a plan (upsized, mixed, chosen by hand), without one, and while
  the section is off; nothing written by any of it, and the three new
  classes pure.
- **layers-test.php** — bag layers: the rule by the numbers (the
  product's choice first — 3 on a fish no word knows, a Double (2) on a
  tang; else a word of the list as a WHOLE word in the name or a
  category name — any letter case, its plural, a word typed as a plural
  finding the one fish ("tangs" → "Yellow Tang"), punctuation around it,
  never inside a longer word such as Tangerine or Mustang, a phrase, a
  name that is not UTF-8; else 2); the list of words (what it starts with,
  what a word is, the most it keeps; who may save it and with which nonce,
  one entry that is not a word and nothing is saved, an empty list staying
  empty, settings from before the list reading with the starting words,
  the AJAX handler); the *Needs a 3rd bag* tick (the rule of its save and
  of bulk edit — a 2 kept; drawn first in the Shipping tab, not hidden with
  the Bag size fields, the old dropdown gone; an unticked fish a word finds
  saying it is still triple-bagged while the words reach every line;
  saved through the product object on the parent only, never a variation;
  unticking removing the meta; a Double shown unticked and kept; a bad
  nonce, no nonce, no field, no capability); on an order (with the words
  reaching every line, as a site has them after the update)
  (every fish line with its layers and why — a word in its name, in its
  category, a fish with no product, the fish of an opened-up Invoice; the
  product's choice beating the word; the filter overruling, a nonsense
  answer ignored); the Packing box in plain words (`×2`, `×3 — spines`
  with its reason, "14 bags to pull", nothing for an order with no bags);
  `fishotel_packing_bag_for_item()` gaining `layers` and `layers_label`
  with `name` and `label` exactly as they were; nothing written.
- **shipment-plan-test.php** — `fishotel_packing_shipment_plan()` against
  stand-ins for the two ShipTracker classes it meets (the standard boxes;
  `fish_count()` copied from ShipTracker 1.9.18 with its filter): the
  "nothing" answer with every key (section off, no such order, a refund,
  no fish line, an id that is not one); one box (the exact shape, lines,
  totals, surviving JSON); a confirmed box, in the same request; which
  ShipTracker row (by name — its spelling handed on verbatim —, by the
  same numbers when the box was renamed, the first of two the same size,
  none, an empty list, ShipTracker failing, the name winning over the
  size, "12.0" being 12); a split (a line in two boxes, each box's own
  counts, the boxes adding up to the totals; two of one box chosen by
  hand); a combined box asked by its own id (the source orders' ids and
  line ids) and an order folded into one (no box, the owner named, its
  own lines); what is left to pack and a fish with no bag size; two fish
  to a bag; the plan worked out once while a page is drawn, dropped by a
  write, and worked out each time in a request that may write;
  the contract's filter (nonsense and a throwing filter ignored);
  ShipTracker's `fst_box_fish_count` answered with the bags to pull —
  hooked outside wp-admin too, lines given, the whole order, dry goods 0,
  an unknown line id, a smaller count ("the next box") answered exactly
  from the lines ShipTracker's shipments list — a stand-in for
  `FST_Shipment::get_by_order()` — and scaled and rounded to a whole bag
  when they say nothing, do not add up or fail,
  a shipped and a refunded line counted whole, an Invoice kept as one
  line, a credit, an order with no plan left as ShipTracker counted it, a
  combined box through its sources, an order read once however many lines
  are asked about (again each time in a request that may write), never an
  exception (an order that fails, something
  that is not an order, other code failing underneath), the section off;
  the pure halves; nothing written.
- **third-bag-test.php** — the tick that replaces the word list:
  *The word list applies to* (its three choices; every line — a tang with
  a product by its word; no product page only — an unticked tang `×2`
  "no_tick", a fish with no product page still by its word, the tick
  winning; nothing; an unknown choice read as every line; decide() without
  the new arguments as before; the reasons in words); the setting (every
  line for settings saved before it, a stored choice kept, a bad choice
  refused, saved with the list, a save of the list alone leaving it, the
  answers); on an order (the same order under every line and no product
  page only: a tang with a product, a goby, a batch-invoice fish, an
  invoice row with no product and one naming a product; the tick reaching
  the line and the invoice row; the Packing box `×2` plain with "no 3rd
  bag ticked on the product", `×3 — spines` "ticked on the product", the
  line under the bags; the shipment plan's `why`); the one-time helper
  (which products it lists — and the ten it leaves out: ticked, Double, a
  food, Livestock unticked, an invoice, no word, a word inside a longer
  one —, an archived tang listed and the store reading archived products
  for the helper only, the posted ids, the click: who may, 3 on each product through its
  object, never a Double, a variation or a missing product, the list then
  reaching only the fish with no product page, "Nothing" kept, a second
  click ticking nothing, the AJAX handler); the products list (the view
  and its count, only for who may manage the shop, its query, the Name
  cell's state read from the meta the list primed — no product object per
  row, quick edit and bulk edit drawn and saved, a quick edit
  whose script did not run changing nothing, a user who may not); the
  Fish essentials seam (the checkbox and the tick drawn by another box with
  the nonce, then not again in the Shipping tab).
- **packing-admin.test.js** — the script's pure helpers: the tiny
  sprintf, a new table row from its template, the fill tool's run loop
  (it must end: a cursor that does not move, an answer that is not a
  success and a run that never says done all stop it), what a button of
  the Packing box posts (Confirm carries what it showed), what a fish
  line's bag dropdown posts, a saved form
  that redraws the page keeping its button disabled, a save that would
  redraw the page being stopped while another form holds unsaved changes,
  the product editor's checkbox following the product's categories only
  while no choice is stored and the box was not touched, and a box the
  owner clicked being marked on the form as a choice; and, against a
  stand-in for jQuery, the Packing box telling the document
  (`fishotel-packing-changed`, with the order) each time an answer draws
  it again — a refusal that hands the box back included, a failed post
  not; quick edit's 3rd-bag tick from a row's state, and the helper's
  ticked rows posted as one field.

993 checks in the fifteen PHP files and 62 in the node test. Since 0.46.19
the storefront test expects the products list's hooks (quick edit, bulk
edit, the view) and the order screen's own two hooks instead of the generic
`add_meta_boxes`, and layers-test the tick instead of the *Bagging*
dropdown. Since 0.46.15
the storefront test expects one hook outside wp-admin (ShipTracker's own
filter for the fish of a box, which no storefront page fires) and the
settings test five saves. Since 0.46.5
three older checks expect the fit model's answer where a bag with a size
has no typed number (lines-test: one Large now goes alone in Cube 8;
order-test: three Cube 8 now report a fill; the "no numbers yet" case
strips the bag sizes too), and the order box is drawn with the bags to
use.
