# Clean Room

Where every fish physically is, from the day it lands to the day it
ships: the Spa (quarantine / treatment) and Clean Room (observation) tanks
as a seeded, editable layout; one **stay** per group of one species with
an event history that is replayed, never edited; a one-thumb phone screen
(the **Front Desk**) opened by a QR label on every tank, driven by big
buttons or one spoken sentence; a dark **Room Board** under FisHotel
Tools; the **named treatment schedules** that turn into each tank's
daily to-do, a **dose log** on the whole system or one tank with the
**dose sum** for any medication of an editable list (and a Calculator
that saves nothing); the
**fish orders** with the workbook's landed-cost maths and a check-in
that turns an order's lines into stays; a **species master**; the yearly
**stats** — with years side by side, a row per fish, the prices to
raise and what customers really paid —; Excel exports; the **workbook
import** that brings the
spreadsheet's history onto the site; the **sale dates** — the day each batch (or one
group) goes on sale, chosen by hand —; the **standard sizes** (the ones
the product variations use) on order lines and stays; the **percent of a
box** a line took, guessed while unloading, with the **shares the site
remembers** per supplier and origin; **unknown and mislabeled fish** —
"??" until somebody knows, and one correction that puts the stay and its
order line right together —; **temporary tanks** — hospital tanks and
the like, each its own water, set up for a while with their own
schedule and their own clock, and taken down again —; **fish already
here** — added by hand straight into any tank, with whatever is known of
their arrival and clearing and the rest left **Unknown** —; **one to-do
list for the day, by water system**; and the facts the fish page will
read.

Nothing here needs WooCommerce: a stay may or may not be linked to a
product, a species may or may not be, and the species search reads the
`quarantined-fish` / `inverts` products straight from the tables next to
the species list. The one view that is about WooCommerce — *Stats → Real
sales* — reads its order tables when they are there and says so plainly
when they are not.

## The Board on a phone (0.46.31, `App_Board`)

The Shop App's **Board** screen: the Board tab's counts row and every system
with its tanks as compact cards (fish, size, count, day, the badges, ACTION
NEEDED), in the Board's order, built by `class-app-board.php` from the
Board's own pieces (`Store::room()`, `Layout::group()`, `Admin::totals()`,
`Board_Lines`, `Reserve::state()`, `Past_Due`). The counts row and each
system's line ("120 gal system · … · 1 group ready") come from
`Admin::summary_counts()` and `Admin::system_meta()`, which the Board tab
itself now draws too, so the two lists cannot drift apart. Under each line
come the notes the Board tab prints beside it (`App_Board::line_notes()`,
from the same helpers as `views/board-lines.php`: "2 groups", "not a
standard size", the red past-due sentences, the sale words, "2 reserved
(#1234)", "1 held for <customer>'s invoice (12/1/26), not paid yet" with
the invoice's page, "1 more on invoices than here") — never a hold's note
or the opened line's forms. The Shop App sends the invoice's page only to
somebody allowed to change things. Each card's foot comes too, as the
Board tab prints it: the copper reading, what is due, "No Ready to ship day
set yet: N" (its Fish groups page, again only for somebody allowed to change
things); each system its "last dose:" line or "No tanks yet."; a temporary
tank its gallons, kind, purpose, schedule, day, start, note and last dose.
The Board tab and the app print these through the same helpers
(`Admin::copper_word()`, `due_text()`, `no_sale_text()`, `dose_line()`,
`Admin_Temp::in_use_text()`). A card opens the tank's own screen. The Today page's "Action
needed" lines now also carry their tank number (`tank`), so the app can open
that tank. See the Shop App's README, *Today and Board*.

## A loss and the shop's stock (0.46.31, `Loss_Stock`)

One switch in Settings, **off after the update**: *When a fish is recorded
as lost, also lower the shop's stock for it*. While it is off every screen
reads as in 0.46.30, except one line: a loss of a fish promised to a paid
order now names the order that is short ("Order #34209 is now 1 fish
short — open a Lost Fish case"), on the phone and on the Fish groups tab.

With it on, every way a loss is recorded lowers the shop's stock of that
fish and size — the phone's "−1 lost", "Lost…" and the voice command
(`Front_Desk::act_loss_or_sold()`), the Fish groups tab's "Lost"
(`Admin::stay_loss()`), and fish dead on arrival at a fish order's
check-in (`Orders::check_in()`, the check-in button only; never the
workbook import). A recount that finds fewer fish than on record (the
phone's Count and the Fish groups tab's Count, `Loss_Stock::recount_before()`)
counts as a loss of the missing fish; a recount that finds more never
raises the stock. Never from the event hook: an Undo is written as a loss
with a negative number. A move and a fish shipped by hand never change
the stock.

The rule (`Loss_Stock::decide()`, pure):

- The stock row is the size's own when the size counts its own stock,
  else the product's (`pick_row()`); the product's row leaves out sizes
  that count their own (`row_groups()`) — never counted twice. No row for
  the size, no stock count, a product in the Trash, no product: nothing
  changes, and the message says which. Not published: lowered, "(not
  published yet)".
- What the tanks cover (`cover()`): per group, the fish alive less what
  is promised (orders, holds by hand, unpaid invoices), and every promise
  a group holds beyond its fish alive taken off the free fish elsewhere —
  over every tank of that fish and size, so a promised fish that died
  takes a free fish elsewhere and the shop stops selling that one.
- Spa fish count only when the shop already sells more than the Clean
  Room covers (selling ahead): then Clean Room and Spa together.
- lower = max(0, min(lost, stock, stock − cover after the loss)); worked
  out again under a per-product lock (an options row
  `fishotel_cr_stock_lock_<id>` written by one `INSERT IGNORE` that only one
  request can win; one older than 30 s taken over only while it still
  holds its old time; never the Reserve lock) from a fresh read of the stock and the
  tanks. Busy: nothing, and said so. Reserving off or the holds not
  readable (`Reserve_Shop::counts_read()`): nothing, and said so.
- Written with `wc_update_product_stock()`; noted on the product
  (`_fh_stock_notes`, the cancelled-invoice box, entries `from: loss`:
  "Stock −1 (2 → 1): 1 × Blue Test Tang lost in Tank 121 (12-08-26,
  Pat)" — on the Shop App the name of the person whose PIN opened it, not
  the shared "Shop staff" account); the product's page cache cleared (`Page_Purge::product()`);
  remembered by the loss's event id (`fishotel_cleanroom_loss_stock`, not
  autoloaded, the last 300; changed only under its own lock, row
  `fishotel_cr_stock_lock_0`).
- Undo (`after_undo()`, the phone's and the History tab's): gives back
  `min(taken, cover now − stock now)`, once (marked given under the lock,
  so a busy moment can be tried again); nothing for a product now in the
  Trash; says so when it gives back less ("left at 2: the shop already
  sells the 2 free fish; the other 2 are sold, held or on an invoice").

While the switch is on the stock box (Fish groups tab, product screen)
counts the same way (`Reserve::stock_warnings( …, true )`). The Fish
groups tab shows the words after its reload (a notice, with a link to
Lost Fish when an order is short); the History tab shows its Undo's.
The cancelled-invoice "may have been sold" words add "If a fish died, the
product's stock changes say so." while the switch is on. Without the
Invoices section the product gets its own "Stock changes" box.

Tests: `tests/loss-stock-test.php`, `tests/loss-stock-shop-test.php` (the lock, the Trash, the PIN name).

## The words people read (0.46.30)

Since 0.46.30 every screen says what it means in plain words, and every
warning says what to do. This README keeps the code's own names (stay,
cleared, sale date, check-in) where it describes code; the screens say:

- **Systems** is the page's name (its wp-admin menu entry, headings, the
  product screen's box, every "Systems → Fish orders" style path, notices
  that start "Systems:", the Tools home's on/off list, the phone's
  "Systems board" link). It covers the Spa and the Clean Room. The page
  slug (`admin.php?page=fishotel-misc-clean-room`), option keys, classes
  and folders are unchanged, so bookmarks and settings keep working.
  "Clean Room" on a screen now always means the room of observation
  tanks (area `clean`).
- **A group's three days, in this order: Received · Finished QT · Ready
  to ship.** Received is `checkin_date`; Finished QT is `cleared_date`
  (status `cleared`); Ready to ship is `sale_ready_date`. "Release",
  "sale date", "cleared" and "check-in" are not used for a day on any
  screen (the button that puts an order's fish in a tank still says
  *Check in received fish*). The fish order's field is *Ready to ship*;
  on the Board, the Fish groups tab (once the Stays tab), the phone and
  the product box a planned day reads "ready 12-08-26". In a sentence a
  group's day is written **Received day**, **Finished QT day**, **Ready
  to ship day** — capital R, no hyphens, "day" (never "ready-to-ship
  date").
- **History says the same words** (`Admin::event_text()`,
  `event_tag()`, `event_source_label()`): "Finished QT day set to
  11-27-26", "Finished QT (day not recorded)", "Finished QT day removed
  (undo)", "Ready to ship day set to 12-21-26", "own Ready to ship day
  removed (the fish order's day applies)", "Received day set to
  04-01-26", "Received day back to the day it arrived", "10 added as
  already here in Tank 311 (Received day unknown)". The coloured tag is
  a word — Received, Moved, Lost, Shipped (or Back in the tank),
  Finished QT, Count, Note; a note that sets a day is tagged Ready to
  ship or Received; the half a split put in another tank, Split — and
  the small line under the name says where the entry came from: "by
  hand" (a Systems screen), "on the phone", "by voice", "from a fish
  order", "from the workbook", "added as already here". All three are
  made from the stored entry when the page is drawn: the stored type
  (`arrival`, `clear` …), note (`cleared:2026-11-27`,
  `sale_ready:…`, `checkin:…`) and source (`manual`, `order`,
  `existing` …) are unchanged, so entries recorded long ago read in
  today's words.
- **"1 group", "2 groups"** above the Fish groups table
  (`Admin::groups_count_text()`), for every filter.
- **The phone's Move picker** flags a building "in QT N" by counting the
  groups whose badge reads IN QT where they stand (`Reserve::state()`),
  not the stored status: a group in a Clean Room tank with no Finished
  QT day on record reads FINISHED QT, "day not recorded", and its
  building is never flagged (`Front_Desk::grid()`).
- **No old word comes back unseen**: `tests/old-words-test.php` reads
  every text of the plugin a person can read and fails on
  "ready-to-ship", "ready date", "cleared date", "sale date", "check-in
  date", "arrival date", "goes on sale", "this batch", and on
  "release / released" outside the Coming Soon section. `php
  includes/sections/clean-room/tests/old-words-test.php --left` lists
  what is still worth a second look.
- **What the badges mean** (`Reserve::state()`, the one rule, and
  `Reserve::state_words()`, the words and tooltips every screen uses):
  IN QT — in a Spa tank, being treated (status `in_qt`); FINISHED QT —
  in a Clean Room tank, its Ready to ship day not come (status
  `cleared`, or no date yet); READY — its Ready to ship day has come
  (`sale_ready`) **and** it stands in a Clean Room tank; RESERVED — every fish alive reserved by a paid order or
  by hand; ON INVOICE (UNPAID) — every fish alive on a published invoice
  not paid yet; CLOSED — no fish left. Counts of fish free to sell read
  "N ready" ("5 ready · 2 reserved (#1234)"; the product box "0 fish
  ready · 1 fish on an unpaid invoice").
- **One rule for "ready", everywhere** (`Reserve::sellable()`): a fish
  is ready only when its Ready to ship day has come **AND** it stands in
  a Clean Room tank. The owner: fish are never for sale while in
  quarantine — only once they land in the Clean Room. The badge already
  said IN QT for a group in a Spa tank whose day had passed; now every
  count agrees with it: `Reserve::ready()` and the words under a badge
  (never "N ready" in the Spa), the product's box ("N fish ready"; when
  the day has come but none stands in the Clean Room it says "None ready
  yet: the Ready to ship day has come, but these fish are still in the
  Spa. They are ready once they stand in a Clean Room tank."), the
  **Ready now** filter of Fish groups, a hold by hand (refused: "These
  fish are still in quarantine (a Spa tank), so none can be held yet.
  Move them to a Clean Room tank first: fish are held only once they
  stand there."), the phone's *Reserve…* (off while 0 are ready), the
  stock notes, and what the Requests section may offer
  (`Reserve_Shop::offer()`). After the second review the last places
  follow it too: the **sentence under the box's counts**
  (`Admin::product_box_sentence()`) names the tank of a group that is
  ready with a fish nobody holds — "Ready now (Clean Room · Building
  200 · Tank 221). 4 more are still in the Spa: not for sale until they
  stand in a Clean Room tank." — never a Spa tank, and never "every fish
  is … on an invoice" while the rest simply stand in the Spa; the box's
  counts name the groups that are READY ("2 groups ready"); the answer
  other code can ask for (`fishotel_cleanroom_product_facts()`:
  `ready_total`, and `next`, which now carries `ready`; `sale_ready`
  stays "its day has come"); and the **CSV export**
  (`Admin::csv_stays()`), which reads a temporary tank as what is set up
  in it, like the Board. A temporary tank counts as what is set up
  in it, quarantine or clean, on every screen: the screens that read
  their groups without the room (Fish groups, the product's box, a hold
  by hand, Requests) fill in where each group stands first
  (`Past_Due::placed()`, `stand_area`). A tank whose room is not known
  (a temporary slot with nothing set up) is never "ready" either; its
  badge then follows what is on record (FINISHED QT or IN QT), never
  READY, and a hold says "Systems does not know which room this tank is
  in…".
- **A badge is true for where the fish stand** (`state()['shown']`,
  `Reserve::where()`, `Reserve::late_in_spa()`): IN QT only in a Spa tank
  (or a temporary tank set up as quarantine). A group in a Clean Room
  tank whose status is still `in_qt` (added with *Add fish already here*
  with no finished-QT day, or its day unset by hand) reads FINISHED QT
  with "day not recorded"; so does a group finished QT on an unknown day.
  On a tank card "day not recorded" sits under the badge, small, so the
  badge column stays narrow and every fish name on the card stays whole.
  A group whose Ready to ship day came while it still stands in a Spa
  tank reads IN QT with "Ready to ship day passed, still in the Spa" (and what to do
  in its tooltip) — whether its fish are free, reserved or on an invoice
  (a smaller teal ON INVOICE badge beside IN QT then, its tooltip "1 of
  these 2 fish is …" or "Every fish of this group is …"); the same group
  in a Clean Room tank reads READY and is never warned. "day not
  recorded" is said beside FINISHED QT only: once a group is READY its
  finished-QT day changes nothing anybody does. The Board's counters and
  the product box's group counts both count the badge shown ("1 group
  in QT", "2 groups finished QT": one vs many said right). No status, date or fish count changes: `state()['key']`
  is what every filter and count of fish reads; the Board's chips count
  groups by the badge they show, so a group late in the Spa is counted
  in QT (and flagged), not ready. A screen that does not know the tank (a
  temporary tank read without its setup) follows the status, as before.
- The Board has a fold-out **What the tags mean** with each badge and its
  sentence, and every badge carries the same sentence as its tooltip.
- **ACTION NEEDED — a day is past due** (0.46.30, `Past_Due`, staff
  screens only — what customers see is not touched). A group is past
  due when a planned day has passed and the real day is not recorded —
  above all the **Ready to ship** day, which customers read on their
  invoice line under the word "Finished QT" (theme 1.35.0, two days):
  (a) `finish` — still in a Spa tank, not finished QT (status in QT, no
  Finished QT day), after the day its quarantine plan moves it
  (`Line_Dates_Shop::plan_for()`: Received + the "Move to the Clean
  Room" step of the plan its tank runs). It stays a red ACTION NEEDED
  for staff. A staff day only: customers never see the Clean Room day,
  real or planned (their "Finished QT" is the Ready to ship day), so a
  late move shows them nothing. Its words never use "Finished QT was due": "Clean Room
  move was due 11-28-26 — still in the Spa. Move the fish to a Clean
  Room tank when they are ready; that records Finished QT." It never
  tells anyone to type a Finished QT day for fish still in the Spa;
  (b) `ready_spa` — its Ready to ship day has come while it stands in a
  Spa tank, **whatever its status** (a finished group moved back for
  treatment, or one whose Finished QT day was typed while it stayed —
  its customers still read the day as planned): "Ready to ship was due
  12-01-26 — still in the Spa. Move the fish to a Clean Room tank, or
  change the Ready to ship day." (what was the amber "ready date passed,
  still in QT"). A set day before Received counts as none;
  (e) `early` — **not a reason since 0.46.32** (the owner: "The 28 days
  isn't a hard rule. Some folks want their fish early"). A group in a
  Clean Room tank, finished QT, whose Ready to ship day has passed and is
  earlier than the customers' rule counts (fewer than
  `Public_Facts::days()` — 28 — after Received, or before the Finished QT
  day) is the owner's choice: never red, never on the Today page, in "N
  more", on the board, the Fish groups rows, the phone, the Shop App or
  the counters. It is a quiet grey note on the group instead
  (`Past_Due::notes()`, kept as `ready_notes` by `annotate()`, drawn by
  `Admin::ready_note_html()` under the Ready to ship day on the Fish
  groups tab and in the product screen's box): "Ready to ship 12-02-26 is
  earlier than 28 days after Received (your choice)" / "Ready to ship
  11-20-26 is before its Finished QT day 11-25-26 (your choice)" — with
  no instruction. On the Fish groups row (a narrow column) the note is a
  short grey label — "early (your choice)" for both (`short`; one label,
  so it never widens the column) — with the sentence as its title and, on a click,
  a tap, Enter or Space, under it (`Admin::short_html()`); the product
  box keeps the sentence. What customers read is unchanged
  (`Public_Facts`, `Line_Dates`: their invoices show that day as
  planned, the fish page does not count it as ready);
  (c) `suggested` — no Ready to ship day set (or one before its Received
  day, which the customer pill ignores too) and the suggested day has
  passed: "Ready to ship was due 12-01-26 (suggested) — set the real
  Ready to ship day.";
  (d) `record` — in a Clean Room tank with no Finished QT day on record
  (added as already here, or finished QT on an unknown day — READY ones
  too): "In a Clean Room tank with no Finished QT day on record. Record
  the Finished QT day."
  In narrow places — the Board's tank cards, the Fish groups row's State
  column, the Shop App's Board (`App_Board::line_notes()`: `text` = the
  head, `full` = the sentence) — a past-due line shows only its head
  (what is late and since when, e.g. "Ready to ship was due 12-10-26 —
  still in the Spa"), still red, with ACTION NEEDED and the marked card
  as before; the whole sentence is its title, and on the wp-admin
  screens a click, a tap, Enter or Space opens what to do under it (on
  the phone a tap on the Board's card opens the tank screen, which says
  it in full). Today, To do, the product box, the phone's tank screen
  (its rows and the group's own screen) keep every word.
  Under a Ready to ship day the Fish groups row says "own date" / "from
  its order" (`Admin::sale_words()['source_short']`), the long form as
  the title.
  "Passed" means before today: on the due day itself nothing is late yet
  ((b) keeps its rule: from the Ready to ship day on). Never past due: a
  closed group, a group with no fish left, a group with no Received day.
  Worked out each time a screen is drawn (`Store::assemble_room()` for
  the Board, the To do tab, the phone and the Today page, with each
  building's own plan; `Past_Due::annotate_from_store()` for the Fish
  groups tab and the product box) — nothing is stored, so it goes away
  the moment the real day is recorded (moving the fish into a Clean Room
  tank records Finished QT, as before) or the day is changed. Where it
  shows: the tank card gets a dark red border and tint and a small
  **ACTION NEEDED** tag under the line's badge, with the red sentence
  under the line; the counters a red **N past due** (groups in offline
  tanks counted too, as the list it opens counts them) that opens the
  Fish groups tab filtered to them (`?past_due=1`; `?past_due=record`
  for the (d) ones; `?past_due=suggested` for the (c) ones); the Fish
  groups tab's row is tinted, with the tag and the sentence, and a *Past
  due (action needed)* tick; Systems' To do tab starts with an *Action
  needed* block; the phone's tank screen marks the row and adds the tag
  and the sentence; the product screen's Systems box adds them beside
  the group; *What the tags mean* explains the tag and says which day
  customers call "Finished QT"; and the **Today** page gets, under Fish
  room, a red "Action needed: <fish>, tank 522: Clean Room move was due
  11-16-26 — still in the Spa; Ready to ship was due 12-01-26 — still in
  the Spa" line per group (linked to its row on the Fish groups tab; the
  most overdue first, eight at most, then "N more") — since 0.46.45 only
  for a group that is late ALONE in its water, else one line per building
  or temporary tank (*One line per building*, below). Old fish never flood
  the list or the To do tab: a group whose only reason is (c) and whose
  fish are on no invoice and no order is counted in ONE line ("Action
  needed: 3 fish groups have no Ready to ship day, and their suggested
  day has passed"), and the (d) groups in another ("… have no Finished QT
  day recorded"); a (c) group with fish on an invoice or an order keeps
  its own line (the Today page takes up to 24 lines from all sections).
- **One line per building** (0.46.45; the owner, one day after a move day:
  "I am getting slammed with warnings … Just one saying BUILDING xxx is due
  to be moved would be fine"). Today, the Shop App's Today and To do's *Past
  due* card say a case once per water (`Past_Due::todo_list()['entries']`,
  `gather()`): a building, or a temporary tank by the name To do gives it.
  Two or more groups of one water with the same case are one entry with the
  earliest day:
  - `finish`: "Building 600 is due to be moved to the Clean Room (since
    12-30-26)" — "12 fish groups in 4 tanks are still in the Spa. Moving them
    to Clean Room tanks records Finished QT." With fish in it that are not due
    yet the line itself says how many are: "Building 600: 3 of its 4 fish
    groups are due to be moved to the Clean Room (since 12-27-26)";
  - `ready_spa`: "Building 600: 2 fish groups have reached their Ready to ship
    day (since 12-28-26)";
  - `finish_after_ready`: "Building 600: Clean Room move now 01-05-27, after
    the Ready to ship day of 2 fish groups" ("now from …" when they have
    several days);
  - `suggested`, fish a customer waits for: "Building 200: 2 fish groups have
    no Ready to ship day (suggested since 12-10-26)".
  A group late for two things counts in both. A case only one group of the
  water has stays that group's own line, with only what no other line says; a
  water with one group past due reads as before 0.46.45. `suggested` with
  nobody waiting and `record` stay the one count line each. The most overdue
  first, the move first on one day, then by building number; eight, then "N
  more fish groups" ("more is past due, for N fish groups" when some of them
  are named above for something else). A whole building's (or temporary tank's)
  move is always one of the eight (`cut()`): older single groups go behind "N
  more" before it does. A name too long for the 160 characters
  of a Today line: the temporary tank is said without the name typed for it
  ("TEMP 1 · 901"), never cut.
  The link opens the Fish groups tab with exactly those groups:
  `?building=<building id>` (its tick says "Building 600 only") or `?tank=`,
  and `?past_due=` with the case (`finish`, `finish_after_ready`, `ready_spa`,
  `promised` = no Ready to ship day and a customer waits); each tick clears
  its filter, the bulk tick boxes tick what is shown. The sentence above the
  table names both ("12 groups due to be moved to the Clean Room · … · Building
  600 only · show every building"); for `finish` a second one says how they are
  moved, since the tick boxes only set the Ready to ship day. On To do each entry folds
  its groups in a closed "show the 12 fish groups", every one linked to its
  row, with its day when the days differ. The entry is what keeps a move on To
  do after its planned day: it is there every day until the last fish is moved.
  In the Shop App the line opens the Board at that building
  (`#board-b<building id>`), or the tank when they all stand in one. The rows,
  the Board, the counters, the phone's tank screens and `reasons()` are as they
  were.
  Dark red, calm, and readable: the tag is white on #8e1b1b (9.9:1), the
  sentence #ffb4a8 on the dark pages (about 9:1) and #8e1b1b on the
  light product screen; in the dark admin look the counter stays
  #ffb4a8 and the Today lines keep their own colour (never link blue).
- **The badge in a Spa tank is IN QT, whatever the status** (0.46.30): a
  group standing in a Spa tank reads IN QT even when it has a Finished
  QT day (moved back for treatment, or the day typed while it stayed) —
  fish in the Spa are never for sale; the owner: they go on sale only
  once they land in the Clean Room. A Clean Room group with no Finished
  QT day whose fish are all sold reads RESERVED (or ON INVOICE (UNPAID)),
  still "day not recorded".
- **What a customer reads on an invoice line** (website only, never an
  e-mail or the PDF; see *Invoice dates* below). Misc hands the theme
  two days — `checked_in` (Received) and `ready` / `ready_planned`
  (Ready to ship: by the fish page's strict rule, or the set day, else
  the suggested day) — and the origin. **Never the Clean Room day**: the
  day a group moved from a Spa tank into a Clean Room tank, and its
  planned day (Received + the plan's "Move to the Clean Room" step), stay
  on these staff screens and are in no key of the answer — the owner's
  "wiggle room" for fish that come out of the Spa late. The theme
  (1.35.0, two days) shows three capsules that always look the same:
  **Received**, **Finished QT** — which there is the Ready to ship day —
  and where the fish came from. On these staff screens "Finished QT"
  still means the move into a Clean Room tank. The switch is *Show real
  quarantine dates on fish pages*; the origin has its own, *Show where
  fish came from (origin) to customers*, both under **Systems →
  Settings**. The answer's keys keep the code's names (`checked_in`,
  `ready`, `ready_planned`); none says "release".

## How Jeff runs the room (the rules the code follows)

- **Every arrival goes into a Spa tank** (buildings 500 and 600). Nothing
  is ever checked in straight to a Clean Room tank; the Arrival screen,
  the parser and the server all refuse it and offer the Spa tanks. The
  one way around it is for fish that are **already here** — in the room
  before it was on the site, some of them for a long time: *Add fish
  already here* puts them straight into the tank they stand in, any
  tank, and asks what is known (see *Fish already here*).
- **Cleared** is the day a group first *moves* from a Spa tank into a
  Clean Room tank — the day it comes off copper. Only a move *out of the
  Spa* (or out of a tank the layout no longer knows) clears: after a hand
  unset, a Clean Room → Clean Room move does not re-clear. The date is
  editable per stay (Dates on the phone, *Cleared…* on the Stays tab) and
  can be unset; a hand-set date is a `clear` event recorded *now* with the
  date in its note, so a correction to an earlier date — or a date set
  after an unset — always wins over the move.
- The **check-in date** is the site date of the first arrival and can be
  corrected too (Dates on the phone, *Edit* on the Stays tab): a
  `checkin:YYYY-MM-DD` note the replay honours; the day number and the
  suggested sale date follow from it.
- **QT may start later than the fish arrived** (0.46.36, see *Start QT
  late*): fish of one order came in on a Friday, treatment began on the
  Monday. Each group keeps its **Received** day (the arrival — the
  order's figures, DOA, survival, Stats, the Tie windows, the Board's
  sort and the Received a customer reads stay on it) and may have a **QT
  start**: everything that counts treatment counts from it — the day
  number, the schedule's steps on To do, the planned Clean Room move
  behind ACTION NEEDED, the suggested Ready to ship day and the
  customers' full 28 days. Until then the group is **waiting**: fed,
  nothing dosed. A group with no QT start counts from Received, as every
  group checked in before 0.46.36 does.
- **A fish order can be unpacked on the phone, one bag at a time**
  (0.46.36, see *Unpack a fish order on the phone*): tap the fish or say
  the bag, read it back, one Yes. Each bag writes what Check in received
  fish writes for that line; the desk page is not needed for it.
- **A group goes on sale the day it is marked to** — a date that is
  chosen, never computed (see *Sale dates* below): the batch's "Goes on
  sale" date on its fish order, or the group's own date on its
  product page. From that date on it is *ready*, cleared or not; one
  whose date has come while it is still in the Spa says **still in the
  Spa** on every screen. Without a date it is not for sale; check-in + N
  days (*Suggested sale date: days after check-in*, default 28) is only
  the "suggested" hint beside the pickers.
- **Alive = received − losses − shipped**, with an optional full recount
  that overrides. Head counts are unreliable (fish hide), Jeff counts
  bodies, so a **loss is the fastest path**: one tap on *−1 lost* on the
  fish's row, or "lost one cardinal in 521" / "2 dead in 513" by voice.
  Two phones can record a loss against the same count; the second entry
  is kept but flagged **overdrawn** — the toast says the tank now shows
  fewer fish than were taken out and asks for a recount (or an undo of the
  duplicate, from the phone's Undo or the Events tab).
- **Moves** are one line — "move 3 cardinals 121 to 221". A quantity
  smaller than the group **splits** it: that many continue as a sister
  stay with the same check-in, cleared date and override; the rest stay
  put. The Move sheet offers reason chips — *clear building / bullying /
  pairing / hospital / other* — stored in the move event's note and shown on the
  Events tab.
- Counts stay **editable at any time** (Jeff loses fish after an order
  exists); the order itself is edited in WooCommerce. Any mistake is undone
  with a compensating event — from the phone's Undo within 15 minutes, or
  from the Events tab at any time — and never twice for the same event.
- The **treatment schedules** are editable, named templates, not code:
  steps with a day offset, a kind (feed / dose / test / water change /
  other), an optional repeat and a "where". Each Spa building runs the
  template named in its layout row, a building without one runs the
  default. The seeds are the workbook's five schedules, counted from the
  check-in day as day 1 (the sheet counts the arrival day as day 0, so
  site day = sheet day + 1), every one starting with the daily feeding
  (left off a Clean Room system on the day its fish ship — see *No
  feeding on a ship day*):
  **14 Day CM** (the default): Copper Power to 2.0 on day 1 and to 2.4 on
  day 2, then held at 2.25 or higher (2.5 the target) with a daily copper
  test to day 15; Metronidazole every other day from day 2 to day 12 (six
  treatments); Praziquantel on days 8 and 14; a freshwater or formalin
  bath on day 16 and the move to the Clean Room. **14 Day CF**: the same
  copper, Formalin daily days 5–14, Praziquantel days 7, 12 and 14, the
  move day 15. **Xtra 14 Day CF**: Formalin daily days 1–14,
  Praziquantel days 6, 11 and 13, the move day 15. **CQ**: Chloroquine
  40 mg/gal day 3, 12 mg/gal days 6, 8, 10 and 12, 6 mg/gal day 14,
  Praziquantel days 7, 11 and 13, a freshwater bath and the move day 16.
  **Trifecta** (the antibiotics for sick fish, anywhere): the
  Metronidazole + Kanamycin + Furan-2 combo day 1, Furan-2 on the even
  days to 14, a 25 % water change and the combo on the odd days to 15.
  **Copper readings** are logged per tank ("521 copper 2.4") and read
  per system: a building is one water, so the newest reading taken on
  any of its tanks is the building's, shown on each of its tanks with
  the tank it was taken on; a reading logged today ticks the copper test
  (a `test` step whose label names copper / Cu) for the whole system by
  itself. **Doses** are logged on the whole system
  or one tank (the Dose sheet, below); a dose logged today ticks the due
  `dose` step that names the same medication — by alias, so "Metro" ticks
  "Metronidazole" and "Copper Power 55 ml" ticks "Copper Power to 2.0";
  when a note names several, the one named first counts —
  and a dose on the system ticks it on every tank of that building. So
  does a dose into one tank of a shared building, and a tick on one
  tank's own screen: it is one water, and the step is listed once for
  the system (see *To do*). The feeding stays per tank.
- **A temporary tank behaves as what it was set up as.** A *quarantine*
  one is a Spa tank for every rule above: arrivals may go into it, fish
  in it stay uncleared, and a move from it into a clean tank clears the
  group exactly as a move out of the Spa does. A *clean* one is a Clean
  Room tank: no direct arrivals, and a quarantine group moved into it is
  cleared that day (the Move sheet says so before the confirm). A slot
  with nothing set up holds no fish and takes no reading, dose or tick.
  The fish's own check-in date, day number and sale date are untouched
  by sitting in one (see *Temporary tanks*).
- Every building is one water: its **system gallons** (sump included —
  Spa 500 holds 205, Spa 600 100; blank = the sum of its tanks) drive the
  Dose sheet's sums (see *Medications and the dose sum*: Metronidazole
  25 mg per gallon, Praziquantel 9.5 mg, Formalin 1 ml per 10 gal,
  Chloroquine 10 mg, Fenbendazole 1 g per 100 gal; copper to a level,
  0.692 ml per gallon per 1.0 ppm) and tell the workbook import which
  building a log row's 205 / 100 system is.

## Start QT late (0.46.36)

"We will have to make a 3rd date or a checkmark that allows me to
'Start Late'." The owner's three days stay **Received · Finished QT ·
Ready to ship**; **QT start** is a staff day only, like the Clean Room
day, and is shown only where it differs from Received ("QT starts
12-14-26" while it is to come, "QT started 12-14-26" from that day on).

**What is stored.** A note event `qt_start:YYYY-MM-DD` on the group
(`qt_start:` with nothing after it: back to the Received day; the latest
note wins, as for `checkin:`), cached in `fh_stays.qt_start_date` (the
group's OWN day, NULL = none; schema 1.9). `Replay::qt_start()` reads it:
no own day → the Received day; an own day before a known Received day,
or after a known Finished QT day, is **ignored and flagged** (counted
from Received; Fish groups shows it grey to staff: "QT start 12-10-26 is
before Received 12-11-26 — counted from Received."), never moved; else
the own day — also when Received is unknown. `state()` / `effective()`
return `qt_start_override`, `qt_start_date`, `qt_start_late`,
`qt_waiting` (in QT, its own QT start still to come — the day number is
then below 1) and `qt_start_ignored`; `day` and the suggestion count from
`qt_start_date`. A day below 1 is never due on a schedule
(`Protocol::is_due()`), so a waiting group gets Feed and nothing else —
no rule had to change for that. Every write is checked first
(`Replay::qt_start_check()`): not a date, before Received, **more than
14 days after Received** (`Replay::QT_START_MAX_LATE`, the owner's
decision 2), more than 14 days ahead of today, a finished group (cleared
or closed), or what it already has (nothing written). The limits are
write checks only: a later change never re-reads history. A typed note
that starts `qt_start:` gets a space in front (`Tie::typed_note()`), and
a `qt_start:` note typed by hand before 0.46.36 stays a plain note (the
fence, below). The Undo of a QT start note writes back the day the group
had before. History offers the Undo of a group's **latest** QT start
entry only: an entry a later one replaced (its own Undo, or a new day)
is refused ("A later QT start entry replaced this one …";
`Qt_Start::superseded_ids()`), so pressing Undo again writes nothing.

**Where it is set** (`Qt_Start` writes the notes for every screen, one
per group, only where the value really changes):

- **Check in received fish** — beside the button, a **Start QT late**
  tick and *QT starts on* [date] (from the Received day the check-in will
  use to 14 days after it; filled with today when that day is past, else
  the day after). A hint says when the Received day is days ago ("1 day
  ago", "3 days ago"); a second check-in of an order whose groups have a
  QT start — or with a day kept for the order, below — comes pre-ticked
  with that day. The question gains one sentence — "QT starts Mon 12-14-26 —
  until then they are fed and nothing is dosed for them. Received stays
  12-11-26." — and, for every building these fish go into that already
  holds groups on day 1 or later, one more: "Spa 500 is on day 9 of 14
  Day CM for 1 other group. These fish are in that water from today; a
  later QT start only moves their own schedule." The buildings are the
  order's own and those of the tanks its lines still to check in name
  (the tank typed on a line, every tank of its Split plan) — so an order
  of Spa 600 with lines into Spa 500 tanks names both (0.46.37; it named
  only the order's building), as the phone's read-back does for the tanks
  of a bag (the owner's decision 3: **warn only**
  — nothing is refused, nothing ticked for the owner;
  `Qt_Start::dosing_sentence()`). `Orders::check_in()` takes
  `qt_start`: per line the arrival, the DOA loss, then the note, then the
  split moves (the sisters carry it); a refused day writes nothing. The
  answer ends "QT started Mon 12-14-26 for these 6 groups." Groups are
  counted as groups in the whole answer: a split line makes one more
  group per further tank ("30 groups checked in … for these 30 groups";
  until 0.46.37 the first number counted lines). A group with no live
  fish (all dead on arrival) gets no QT start, and the answer says so
  when that is why the numbers differ (0.46.38.1): "5 groups came in
  with no live fish (all dead on arrival), so they have no QT start."
  (`Orders::no_live_groups()`). The question, the button's title and the
  answer say "lines of this order that were already checked in are
  skipped" / "(already checked in, or nothing received)" — "already in a
  tank" was read as "a tank that already has fish".
- **The fish order's QT start card** (under Ready to ship, once the order
  has groups): "QT started on the Received day (12-11-26)." (groups
  received on different days: "QT started on each group's Received
  day.") [date]
  **Start QT late** while the fish came in today, **Change QT start** once
  they are in QT (0.46.37: it read "Start QT late" there too); after a
  late start "Received Fri 12-11-26. QT started Mon 12-14-26, 3 days
  later. 6 groups." **Change** · **Same as Received**; mixed: "QT start:
  4 groups Mon 12-14-26, 2 groups on their Received day (Tank 612, 613)."
  **Set for all** (`Qt_Start::card()`'s `button`). Each writes one note per
  open group of the order (its own groups, split-off sisters, groups tied
  to its lines) in QT whose value changes, and says the new suggested
  Ready to ship day; Ready to ship days already set never move. A day
  refused gives the reason first, once, then how many groups: "QT cannot
  start before the fish were received (12-11-26). 12 groups not
  changed." (0.46.37: it listed every group first). **Received day was earlier?** —
  only while no group has its own QT start — is for the order whose
  Received day was typed as the day QT started: for each open group
  received on the order's day it writes `qt_start:<that day>` first, then
  `checkin:<the day they arrived>`, then the order's Received day, under
  the lock every check-in and tie takes; a run cut off after any single
  write leaves every day number as it was, and the card then says "The
  groups say Received 12-11-26; this order says 12-14-26." with
  **Finish**. The site never edits the Notes. The card's buttons post the
  order page's own AJAX action (ops `qt_start`, `qt_received`,
  `qt_finish`) with the page's nonce, which the heartbeat keeps fresh; a
  tick or a day typed and not used raises the leave-page question.
- **To do** — a building's block shows, above its steps and in the same
  style as the ship-day line, "Waiting to start QT: 6 groups of fish order
  2026-14 (Tank 611, 612, 613) — QT starts Mon 12-14-26. Fed; nothing is
  dosed for them yet." with **Start QT today**, and on the day itself
  "QT starts today: 6 groups of fish order 2026-14." — never a thing to
  tick, in no count (`Todo::waiting_note()`). A waiting group's day is
  never in the block's days ("day 0" never shows); a block with only
  waiting fish reads "waiting — QT starts 12-14-26". On the QT start day
  the day-1 steps come "for the day 1 group".
- **The phone** — the Arrival sheet's **Start QT late** (one Undo for the
  arrival and the note); a tank's Today strip "· waiting for QT" and its
  waiting line with **Start QT today**; the day's list too; the Dates
  sheet's **QT start** (chips *Same as Received* · *Today* · *Tomorrow*).
  Start QT today and a spoken QT start open the **read-back**: a tick per
  group with what its day becomes ("now day 2 → day 1"), the groups not
  changed and why (finished QT; received more than 14 days before), and
  one big **Confirm** — never a countdown. A group further into its
  schedule than day 2 is listed unticked: moving it takes a tap. At most
  20 groups (the act `qtstart`); more: "That is 23 groups — set it on the
  fish order's QT start card."
- **A group's Edit** on Fish groups — a *QT start* date with the
  server's limits in the picker (not before Received, at most 14 days
  after it, at most 14 days ahead of today; they follow the Received box
  typed beside it) and the hint "Empty = the Received day (12-11-26)."
  under it (0.46.37).
- **Save keeps the tick** (0.46.38). Until then the tick and its day
  went with Check in received fish only: a Save left them out, and
  leaving the page asked "Leave site? Changes you made may not be saved."
  — the choice was indeed not kept. Now the order's Save posts the
  control's state whenever it is on the page (`qt_late_save`,
  `qt_late_tick`, `qt_late_day`) and `Qt_Start::save_pending()` keeps it
  in the option `fishotel_cleanroom_order_qt_pending` (order id → day, not
  autoloaded; entries of orders that are gone are dropped at each write)
  when the check-in would take that day for the Received day being saved
  (`checkin_day()`); a day it would refuse, or none, is not kept (an older
  one is forgotten) and the Save says why in the check-in's words
  ("Start QT late was not kept: QT cannot start before the fish were
  received (12-14-26)." — shown apart from "Fish order saved.", in the
  error style and read out: `qt_late_note`); unticked forgets it. The
  kept sentence says "QT starts Wed 12-16-26" whatever the day. The
  answer says which (`qt_late`: kept, not_kept, forgotten, changed), and
  after kept or forgotten the page counts the control as saved, so
  leaving does not ask. The "QT starts on" box names a form that is not
  on the page (`form="fh-cr-qtlate-own"`): its min / max never stop the
  order's Save in the browser, so the server's words are seen; Check in
  keeps its own check of the day. Two windows of one order: the tick
  carries the day kept when the page was drawn (`data-pending`) and Save
  posts it (`qt_late_drawn`); an unticked Save forgets only that day —
  when another window kept another since, nothing changes, the answer
  says "Start QT late was changed in another window (QT starts …): this
  page was reloaded." and the page reloads with it. A ticked Save sets
  its own day. The page
  draws the tick from the kept day before anything else. It does not
  lapse when its day is over. Check in received fish still uses what is
  on the page; a check-in that made groups forgets the kept choice, and so
  does deleting the order. The phone's Unpack does not read it (yet).
  Since 0.46.42 the control is also on the page of an order with fish not
  counted yet, and a Save that knows where they are runs their QT from
  that day (*The QT runs before the count*).
- **The day chosen for the whole order is kept** (0.46.37): the phone's
  "When did these fish come in?" with Start QT late, the tick beside
  Check in received fish and the QT start card write it to the option
  `fishotel_cleanroom_order_qt_start` (order id → day, not autoloaded;
  `Qt_Start::keep_order_day()`; no table, no column) — "Same as
  Received", the phone's answer without Start QT late and Check in
  received fish with the tick shown and left unticked (the page posts
  `qt_late_shown`, 0.46.37) forget it. The phone forgets its own answer
  once a bag of the order is in, so after every bag is undone it asks
  again instead of sending an old one (0.46.37). While
  that day is today or still to come, a group of the order made by a later bag
  starts QT on it (`Unpack_Bag::order_qt()`), even when no group holds
  it any more: until 0.46.37 it lived only on the groups, and "Start QT
  today" for the only waiting group made every later bag start on its
  Received day, with no word. One group's Start QT today, or its own
  Edit, changes that group only. On the chosen day itself it is still
  read; from the day after, it is no longer read (a new bag goes by the
  order's groups, as before: the late day they share, else its Received
  day), and days that are over are dropped at the next write. Every bag's read-back names the day its QT starts when it is
  not the Received day.
- **Fish put into water already being dosed** (the owner's decision 3:
  warn only): the check-in question at the desk and the phone's Arrival
  toast, when a QT start is set and the Spa building holds another group
  on day 1 or later, say once "Spa 500 is on day 9 of 14 Day CM for 1
  other group. These fish are in that water from today; a later QT start
  only moves their own schedule." For fish whose Received day is before
  today (a late check-in, a bag confirmed days later, a desk Arrival
  dated back) it says since when: "These fish have been in that water
  since 12-14-26; …" (0.46.38.1, one place for the order page, the
  phone's read-back and the desk). Nothing is refused, nothing is ticked
  for the owner (`Qt_Start::dosing_sentence()`, `building_dosing()`,
  `dosing_for_tank()`). The Unpack read-back says it too, in amber, for
  each tank of the bag, when these fish start QT late (the screen carries
  the sentence per Spa tank: `order.dosing`).
- **By voice** — see *Voice phrases that work*.

Workbook import, Tie and Identify write no QT start.

**What reads it.** The Board's lines (a waiting group is never gathered
with a started one of the same fish; its day reads "waiting · QT starts
12-14-26"; a temporary tank's card says "QT day 3" rather than "day 3
since arrival"), its building header ("6 waiting (QT starts 12-14-26)";
still counted IN QT), Fish groups (the Received cell gets a second line
only when they differ; the day column "waiting"), the phone ("waiting ·
QT starts 12-14-26 · received 12-11-26", then "day 3 · QT started
12-14-26"), ACTION NEEDED's planned Clean Room move
(`Line_Dates_Shop::plan_for()`) and suggested day, the early note
("earlier than 28 days after QT started (your choice)"), the order's
suggested Ready to ship day (`Admin_Workbook::suggested_batch_date()`),
the customers' full 28 days on the fish page and the invoice dates
(`Public_Facts::full_base()`, `Public_Facts::FULL_FROM_QT_START` — the
owner's decision 1: **from QT start**, which only ever makes the page
stricter; the customer's Received stays the arrival), History (tag **QT
start**, "QT start set to 12-14-26", "QT start back to the Received
day"), the stays exports, the product screen's Systems box ("Received
12-11-26 · 3 alive · QT started 12-14-26 · day 4"; the product facts the
theme reads keep their keys, with `day` null while a group waits). Not changed by it: the order's figures,
costing, Stats, Real sales, DOA, fill and survival, the Tie windows,
Reserve, Holds, Pull today, feeding and the ship-day fast, a temporary
tank's own clock, the shop. `tests/qt-start-golden-test.php` holds every
reader's answer for groups without a QT start to what 0.46.35 answered
(a golden file written by the 0.46.35 code).

## Unpack a fish order on the phone (0.46.36)

"Is there a way for me to enter these on my phone as I rip open bags?
Or do I have to use this page exclusively?" — "Being able to say it in
plain english would be ideal with wet hands - Saying something like -
Check in a 6" Blonde naso into Tank 511."

The fish order is entered at the desk as always. At the tanks the owner
opens **Unpack** on the phone (the Front Desk) and checks in **one bag at
a time**: tap the fish in the list, or press **Say a bag** and say it.
The phone reads back in big letters what it understood — which line of
the order, how many, the size the inches land on, any dead, the tank(s)
— and waits for one big green **Yes**. **Nothing is written before Yes**;
a spoken "yes" is never taken and there is no countdown. The status line
then says what went where, with **Undo** (15 minutes, the same person,
once — as every Undo): it takes the whole bag back.

**Getting there.** The tank picker lists the fish orders waiting to be
unpacked ("Unpack 2026-14 · 31 lines, 31 to go", at most three, then
"Unpack another order…"); the Arrival sheet says "Fish from fish order
2026-14? Unpack it — so they count with the order." while one waits;
the fish order page has a card **Unpack on the phone** with the order's
QR code and a link (`Clean_Room::unpack_url()`: `?fh_front_desk=1&unpack=<id>`,
`&unpack=waiting` for the order waiting — one opens by itself, several
ask "Which fish order?"), and, once a bag is in, "Being unpacked on the
phone — 12 of 31 lines in, 2 did not come, 17 to go." A spoken arrival on
a tank screen that has inches in it is never confirmed by the countdown
(`Parser::parse()` → `no_auto`) and, while an order waits, offers
"Unpack order 2026-14 instead" (the sentence is read there).
**From a tank's QR code** (0.46.38.1): a Spa tank's screen lists the
orders waiting under its fish rows (the picker's rows), and its rows, the
Arrival band and the voice chip open the Unpack screen with the tank
(`&tank=521&unpack=<id>`, `unpackHref()` in `js/front-desk.js`): a bag
said or tapped without a tank goes into that tank, before the line's own
tank ("Tank 522 — the tank you scanned. Tap another if not."); a tank
said wins, and a Clean Room tank's page is no tank for a bag. Another bag
of a line already in Tank 521, scanned at 522, goes into 522 (the server
splits it off the line's group, as before) and the read-back says so as a
warning: "Tank 522 — the tank you scanned. This line's fish are in Tank
521: this bag starts a group of its own in 522. Tap 521 if not."
**Never the wrong order by one tap** (0.46.38.1 review): the orders of the
tank's own Spa building, or of none, are listed first and carry the tank;
an order of another building comes last, marked "Building 600 — not this
tank's building", and opens without the tank; a scanned tank with no
building carries itself to every order, as `sameBuilding()` says (`unpackChoices()` in
`js/front-desk-unpack.js`, `tankFor()` in `js/front-desk.js`; the Arrival
band, the voice chip and the "Which fish order?" list follow it, and the
Unpack screen never takes a tank of another building by itself —
`pageTank()`). Every bag's read-back names the order: "Fish order 2026-98
· Received 12-14-26"; a tank of another building, said or tapped, is a
warning: "Tank 611 is in Building 600. Fish order 2026-98 is for Building
500." (`Unpack_Bag::waiting_orders()` / `screen()` carry `buildingId` and
`building`; the phone's Spa tanks carry `buildingId`).

**Waiting order**: status draft / ordered / received, a line still in its
bags, and a Received day empty, or from 14 days ago to today (decision 5;
until 0.46.38.1 today or yesterday).

**Once per order** (before the first bag, while nothing of the order is
in): "When did these fish come in?" — the order's own Received date
first, one tap, whenever a bag may still take it (up to 14 days back;
0.46.38.1, `whenChoices()`), then Today, or another day (a native date
input, 14 days back to today; a day still to come is refused). It comes
chosen on the order's day. Under it the phone says "Received 12-14-26,
4 days ago. The fish are put in dated that day." and, when the day picked
is not the order's, "This changes the order's Received date from 12-14-26
to 12-18-26." (`whenNotes()`). Until 0.46.38.1 an order received two or
more days back was offered only Today, and answering it moved the order's
Received day to today without a word. The answer goes with the first bag
and becomes the order's one Received day. Here too: **Start QT late** with its "QT starts on" day,
the same rules and words as the tick beside Check in received fish
(Received … +14 days; *Start QT late*). It comes ticked with the order's
QT start, else with the order page's saved Start QT late
(`Unpack_Bag::pending_qt()`, the screen's `qtPending`, 0.46.38.1) when it
falls from the Received day up to 14 days after it — a day already over
included (fish confirmed on the phone days after they came in, QT started
meanwhile: 12-16 for fish received 12-14, confirmed 12-18). A QT day
outside the window is said under the dates as soon as it is so — "QT
cannot start before the fish were received (12-18-26). Change the QT day
or the day they came in." (`qtNote()`) — and Go on refuses it as before.
The first bag of every line then
writes the QT start; a later bag joins a group that has it already; the
desk's Check in received fish offers the same day for the lines still to
check in. "Nothing of the order is in" means no line's group holds a fish
that arrived (net): after an Undo of every bag the phone sends the answer
it still holds with the next bag, or asks again, so the order's QT start
is never lost with a bag. A later bag that fills a group again (its first
bag was all dead, its fish were lost, or its bag was taken back) gives it
the order's QT start when it has none of its own (the one late day the
order's groups share, split-off groups included — `shared_qt_start()`,
also what the read-back and a line's first bag use; `refill_qt_start()`:
written after the arrival and its DOA loss, before the splits, and taken
back with the bag's Undo), and the answer says "QT starts …". A QT start already
over is never kept by `Qt_Start::order_day()`; the phone's answer keeps it
as the order page's Start QT late instead while lines wait, and a line's
first bag takes it while no group of the order holds fish
(`Unpack_Bag::order_qt()`: the day kept for the order → the one day the
groups share → that saved day) — so a first bag that was all dead does not
lose it. Once no line waits it is forgotten, as the desk's check-in
forgets it (`finish_order()`); answered without Start QT late it is
forgotten at once. The same order confirmed on the phone and checked in at
the desk with the same counts, tanks and QT start ends with the same
groups, day numbers, Ready to ship suggestions, lines, To do and exports
(tests/unpack-late-test.php). A bag
taken back from a group that still holds another bag's fish leaves the
group's QT start as it is (`Front_Desk::act_undo()` skips that bag's
`qt_start:` note): those fish started QT on it too.

**The list**: when the Received day is more than one day back, first and
in the warning colour, "Received 12-14-26, 4 days ago — every bag goes in
dated 12-14-26." (`Unpack::late_note()`, the phone's twin `lateNote()`;
0.46.38.1), and every bag's read-back says "Received 12-14-26, 4 days
ago — these fish go in dated 12-14-26."; what the last bag did, whole (the status line at the foot
holds one line); *Still to unpack* (a line in but short stays there, grey),
*In* (folded), *Did not come* (folded, each with **It came after all**),
a *Find a fish…* box (name, scientific name, the supplier's wording, the
code), **Not on this order…** and **Done — the rest did not come** (one
confirm listing them). **Say a bag** (**Type a bag** where the browser
cannot listen), its "Say it like" line and a folded **What you can say**
(0.46.38.1: the lead words — Confirmed received, Received, Confirm, Check
in — and four sentences in the owner's words; `SAY_EXAMPLES`) show only while a line is
still to unpack — waiting, or in but short (`offerSayBag()`). The header
says "2 to go", or "1 short" when only short lines are left
(`leftText()`). With nothing left it says "nothing left to unpack" and
the button is gone. The words count lines, never fish: "2 lines to go",
"1 line to go" (0.46.37). A short line is still to unpack: the list
heading counts it ("Still to unpack · 1"), and the answer to its bag
says "2 of 4 in — 2 still to come" (and "· 1 line short" for another
short line), never "nothing left to unpack". The order still turns
received when no line waits, as before; that answer then says "Fish
order 2026-46 is received: … 1 line is short: its next bag can still go
in." instead of "That was the last line.".

**A bag by touch**: how many in the bag; the size in inches (chips 1 – 8,
+½, Not measured; the standard sizes a tap below for a size by eye); dead
on arrival; the tank — the line's group's tank, else its Split plan's
first tank or typed tank, else an empty Spa tank (the first empty one of
the order's building, else of any building; a tank offered for an
earlier line of the list counts as taken). When no Spa tank is empty it
offers the lowest-numbered Spa tank of the order's building, else the
lowest-numbered Spa tank of all, even when that tank already holds
groups (`Unpack_Bag::suggested_tanks()` → `Orders::pick_tank()`, the
desk check-in's rule): check the tank on the sheet before Yes. Then
**+ Another tank** (at most 6: one Undo takes 20 events; until its tank
is picked the read-back says "Pick the tank for the other fish.") and
**Did not come**.
The read-back card above Yes follows every tap. Every button, chip, fold,
date box and the Start QT late tick of the Unpack screens is at least
64 px (`fh-fd-btn--wet`, `fh-fd-chips--wet`, `fh-fd-check--wet`,
`fh-fd-input--wet`); Yes is 88. **Did not come**, **It came after all** and
**Done — the rest did not come** never touch a line checked in at the desk
and never bagged (its typed counts stay; "Line 4 was checked in at the
desk. Change its counts on the fish order.").

**A bag by voice** (the browser's speech recognition, en-US, one phrase,
**three alternatives** — the one that matches a line best wins; without
it the button reads **Type a bag**, the hint "Type it like …", **Type it
again**, and the keyboard's own mic dictates).
The sentence is matched **only against this order's lines** — names,
scientific names, what the supplier wrote (`label_name`, `[as written:
…]`), the supplier's code (`[code …]`, said after "code") and the learned
aliases (`Unpack_Parser`):

| Say | Read back |
|-----|-----------|
| `Check in a 6" Blonde naso into Tank 511` · `check in a six inch blonde naso into tank five eleven` · `blonde naso six inch 5 11` | that line · 1 fish · 6 in → its size · Tank 511 |
| `four blonde naso one dead 511` | 4 in the bag · 1 dead · 3 → 511 |
| `four yellow tangs, one dead, two in 512 and two in 513` | 4, 1 dead, 2 → 512, 2 → 513: "1 dead and 4 in tanks makes 5 — the bag held 4" with one tap "The bag held 5"; two yellow tang lines and no size said: "Which fish?" |
| `three yellow tangs two and a half inch two in 511 and one in 512` | 2.5 in → 2-3" (which tells two lines of one fish apart) · 2 → 511, 1 → 512 |
| `two in 511 and two in 521 yellow tang` | no total said: 2 + 2 alive |
| `two powder blues both dead` · `all dead` · `one dead on arrival` | all dead — nothing goes in a tank |
| `a medium yellow tang` | the size Medium — only when the list has it |
| `code ZX-221 two 513` | the line with that code |
| `the powder blues did not come` · `no powder blues` | did not come (its own read-back and Yes) |
| `three powder blues two in 611 one in 621` | 2 → 611, 1 → 621 (no "and" needed between tanks) |
| `a six line wrasse into 512` | one fish of the line "Six Line …" — a number word that belongs to a line's name stays with the name |
| `a naso and two anthias` · `a six inch and a four inch blonde naso` | "One bag at a time: say one fish, then the next." |
| `Confirmed received 2 4 inch Purple Firefish in tank 521` · `Received 2 four inch purple firefish into tank 521` · `Confirm 1 six inch blonde naso tank 511` (0.46.38.1) | the lead words Confirmed received / Received / Confirm / Check in, in any capitals, with or without "a", "the", "of", "please" — never part of a fish name (`Unpack_Parser::NOT_NAME`) |
| `4"` · `4 inch` · `4 inches` · `4 in` · `four inch` · `4 and a half inch` · `4.5 inch` · `4 1/2 inch` · `4½ inch` | the size; "4 1/2", "4-1/2" and the half sign are 4.5 (`Unpack_Parser::halves()`) |
| `Confirmed received 24 inch Purple Firefish in tank 521` · `twenty four inch` · `24 in` · `a 24 inch` · `24.5 inch` | never taken: "Did you say 2 fish · 4 in? Tap what you said." with a tap **2 fish · 4 in**, and **1 fish · 24 in (…)** only when a size on the list holds 24 in; Yes waits for the tap |
| `Check in a 4 in six line wrasse into tank 512` · `received 2 for inch purple firefish` | 1 fish · 4 in, Six Line …; 2 fish · 4 in |

A number followed by an inch word or mark is a **size, never a count**
("two in 511" stays two fish into 511). The count said first is the whole
bag, dead included; counts in front of tanks are live fish; nothing said
is one fish. A weak match, two lines alike, a fish not on the order ("Clown
Trigger is not on fish order 2026-14." → **Add it to this order** — a new
line, ordered 0, no cost; offered only when a fish name was heard that
matches no line — · **It is one of the lines…** · **Say it again**; a
line picked there opens its bag with **Remember "…" for …**, the only
tap that teaches the words as an alias), a tank not in the layout or not
a Spa tank, a size no list size holds, a count larger than the line
expects: all said, never guessed. Speech errors in plain words: no
connection, the microphone not allowed, nothing heard.

**"24 inch"** (0.46.38.1). A speech engine may write "two four inch" as
"24 inch" (or "twenty four inch", "24 in", read the same). A size of 10
inches or more — above the phone's largest inch choice (8:
`Unpack_Parser::MAX_INCH_CHOICE`, the chips' `INCH_CHOICES`) — is never
taken and never refused flatly, whatever was said around it: the reading
carries `split` and `needs` holds `split` (`Unpack_Parser::split_reading()`);
the read-back shows only what was heard and "Did you say 2 fish · 4 in?
Tap what you said." (no count, tank or "of N" until a tap), and Yes waits.
The taps: **2 fish · 4 in** when the whole inches are two digits and
neither is 0 ("24 and a half", "24.5", "24 1/2" → 2 fish · 4.5 in); **N fish
· 24 in (…)** only when a size on the list holds 24 in, N being the count
said just before the size ("a 24 inch", "1 24 inch", "3 24 inch",
"2 twenty four inch") or 1. "20 inch" or "245 inch" offer only that second
tap, and when no size holds them the size itself is asked. Of three
alternatives, the one with nothing to ask wins ("2 4 inch" over "24
inch"). "6 inch" is still a size, never 6 fish; one-digit sizes (8, 8.5, 9)
are taken as said.

**"in" after a number** (0.46.38.1 review). "in" is inches only when a
fish on the order follows it (the words after it scored like the fish
itself) and a count was said before the size — "a 4 in six line wrasse",
"3 4 in two spot goby", "2 4 in purple firefish", "3 4 in tank test
blenny" (a fish called Tank …) — or when the size is above the inch
choices ("24 in purple firefish", asked about as above). Otherwise "in" is
a place: "two in 511", "6 in tank 522", "two in the 511", "two in five
eleven", and one word then a number is always a tank, whatever the word —
"2 in spa 521", "2 in QT 521", "1 in spa 521 yellow tang", "3 yellow tang 2
in spa 521 and 1 in spa 522" — Spa and QT name the tank as "tank" does,
so the count said before it is that tank's: 2 + 1, as "2 in 521 and 1 in
522" (`Unpack_Parser::TANK_WORDS`; until the last review it read 0 + 0).
A "the" / "of" between the size and the name is skipped: "a 4 in the six
line wrasse" is 1 fish · 4 in, "24 in the purple firefish" is asked like
"24 in purple firefish". "3 in six line wrasse" with no other count is
3 fish, as before. A number after "in" is a tank unless it starts the name
of a line on the order (`Unpack_Parser::inch_in()`, `starts_name()`); no
number is ever dropped.
"2 for inch", "2 fore inch", "3 to inch", "3 too inch", "2 ate inch" are how a
phone writes four, two and eight before an inch word, and read so
(`Unpack_Parser::SOUNDS_LIKE`); before "in" too, when a count comes before
it and a fish on the order after it ("2 for in purple firefish").

**One place for what was heard** (0.46.38.1). `nextStep()` in
`js/front-desk-unpack.js` turns the server's reading into the next
screen — the bag sheet with its draft, "Did not come", "Which fish?", "One
bag at a time" or "Nothing heard" — and posts nothing. Say a bag and Type
a bag go through it; a listener that hears sentences by itself later can
hand them to the same function. Saving still needs the tap on **Yes, put
it in**: a spoken yes is never taken.

**The owner's decisions** (each in one place):

| # | Decision | Built | Where to flip it |
|---|----------|-------|------------------|
| 4 | a fish exactly on the line between two sizes | the size typed on the order's line when it is one of the two (a line's first bag; "the size the order says"), else the smaller; the other a tap away on the read-back | `Parser::BOUNDARY_PICKS_SMALLER` (the phone's twin `BOUNDARY_PICKS_SMALLER` in `js/front-desk-unpack.js`; the line's size: `keepLineSize()` there) |
| 5 | a bag more than 14 days after the order's Received day (0.46.38.1; was one day) | allowed up to 14 days, still dated the Received day, and said: "Received 12-14-26, 4 days ago"; later refused: "Fish order 2026-14 was received on 11-30-26, more than 14 days ago. Fish that came on another day go on a fish order of their own." | `Unpack::LATE_BAG_DAYS` (= `Replay::QT_START_MAX_LATE`, 14) |
| 6 | a later bag of a line measured at another size | in at the line's size; the inches in its history; the read-back says so | `Unpack::LATER_BAG_TAKES_LINE_SIZE` |

**What a bag writes** — what *Check in received fish* writes for one line
(`Unpack_Bag::put()`, under the lock every check-in and tie takes, the
order, the line and the tanks read again):

- the **first bag of a line** is `Orders::check_in()` for that line
  (`only_line_ids`, `parts` = the bag's tanks, `status` false, the arrival
  note, `expected` — the lines still waiting costed at their typed or
  ordered count, so an early bag does not carry the whole box's freight;
  and the order's QT start). Before it the line takes the bag's counts and
  its measured size, as the owner does at the desk;
- a **later bag** is one more `arrival` on the line's own group, into the
  tank the group stands in (it never moves the group), its dead a `loss`
  noted `doa` (with *a loss lowers the shop's stock* exactly as at the
  desk), a split for each further tank;
- the arrival's note `bag:<key>` (+ ` · 6 in` measured, + ` · cost 12.34`
  on a line's first bag: the landed cost it wrote) is the only new text.
  History reads "2 received into Tank 511 · unpacked on the phone ·
  measured 6 in".

**The line's counts follow the events — only for a bagged line.** A line
whose own group has a `bag:` arrival has its received (the group's net
arrivals; empty again when 0, so an undone first bag reads "still to
unpack" — or, when a Received number was typed at the desk before the
first bag, that number again: the first bag keeps it in its note, "·
typed at the desk 4", `Unpack::typed_before()`, 0.46.38.1 review) and DOA
worked out again after every bag and after any Undo of
an arrival or a DOA loss on it — the phone's, the History tab's
(`Unpack_Bag::on_event_recorded()` on `fishotel_cleanroom_event_recorded`;
any other event returns without a query). A line checked in at the desk,
or reconciled by "This is what ARRIVED", keeps its typed numbers: a first
bag replaces a typed count (never adds to it), and a bag of a line checked
in at the desk adds to its group ("This bag adds to it."). Half at the
desk and half on the phone, either way round, counts each fish once.

**The order** turns received when its last line is in or marked did not
come (never back), or when the desk's *Check in received fish* checks in
the rest (`Orders::check_in()`); the groups of the bagged lines then take
the landed cost per fish of the order as it came in
(`Unpack_Bag::refresh_landed()`) unless a cost was typed on the Fish
groups tab meanwhile. The last bag
says "That was the last line. Fish order 2026-14 is received: 28 lines in,
3 did not come, 3 dead on arrival. Received 12-14-26. Ready to ship day:
not set — set it on the fish order at the desk." The order unpacked on the
phone and the same order checked in at the desk end with the same lines,
groups, figures and export rows to the cent.

**Twice, two phones, no signal.** Each bag has a key made when its sheet
opens and kept across a retry: a bag whose answer was lost, sent again,
is written once ("Already saved — this bag is in."; a key found on
another line's bag is said so and writes nothing). No connection: "No
connection — not saved. Try again." and the bag stays on the screen.
Another phone writing at the same moment: "Someone is tying or checking
in fish right now. Try again in a moment."; a line that changed since the
screen was drawn is asked about ("Line 7 changed since this screen was
drawn … Is this another bag of it?" **Yes, another bag** / **No**).

**Refused, before anything is written**: a tank that takes no arrivals ("Tank
121 is a Clean Room tank. Bags go into a Spa tank."), a tank not in the
layout, the day (decision 5), a line's group that finished QT, a line
tied to a group added by hand, the numbers not adding up, more than six
tanks, a closed order, an order at 400 lines, a QT start the check-in
would refuse, Systems still updating. Should the check-in itself then
fail, the Received day just answered, a line added for a fish not on the
order and a measured size are put back. A group added by hand that may
be these fish (`Tie::looks_here()`, first bag only, never for a bag
whose fish are all dead) is asked about ("These are different fish —
put them in"; a question is answered with HTTP 200, a refusal with 400).
Logged out mid-bag: "You are logged out — tap to log in again, then try
again. Nothing was saved." A fish name typed on the phone is kept as one
line of plain text (`Unpack::clean_name()`: no control, invisible or
direction marks, at most 120 letters, never cut inside a letter).

**Undo of a group with two arrivals.** An arrival is not taken back while
fish of its group were split on into other tanks — unless the group's
other arrivals cover those fish (`Unpack::arrival_undo_blocked()`, used
by the phone's Undo and the History tab): bag 2 can go while bag 1's split
stands. A split made right after an arrival (before the group's next
one) is that bag's own fish: while it stands, that arrival is never taken
back alone. Nor is an arrival taken back while its group holds fewer
fish than it brought — some died (its own DOA loss included), were sold
or were moved on since: "Some of these fish died, were sold or were moved
since they came in. Undo that first, then the arrival."
(`Unpack::arrival_undo_short()`; the phone counts what the bag's own
earlier ids give back and checks before writing anything, so a bag is
never taken back in part). Since 0.46.37 this holds for every arrival, a
desk check-in too: until then History took back a check-in whose fish
had died on arrival or were lost at the tank, the loss stayed, and the
group held fewer than 0 inside while the screens showed 0 — the next
fish into it filled the hole (the phone or the desk said 3 went in, the
tank held 1). A group left that way before 0.46.37 is not taken again by
the desk's *Check in received fish* (`Orders::emptied_lines()` skips a
group that is overdrawn inside; the line is skipped, as before), and the
phone refuses a bag into it: "Line 1's group #12 still has dead or lost
fish whose arrival was taken back. Undo those on the group's History
first, then put this bag in." (`Unpack_Bag::put()`; nothing written). An
arrival noted `bag:`, or one of a group with two or more arrivals, is not
taken back while a count that comes after it stands — after it in the
order the group's fish are worked out (`event_at`, then id; a later bag
0.46.36 dated at noon of its day sorts before the count it went in
under, though its id is larger): "These fish were counted since they
came in. Undo the count first, then the arrival."
(`Unpack::arrival_undo_counted()`, 0.46.37, on the phone and in History;
the refused Undo writes nothing — also for a bag whose own splits are in
the same Undo, which until then went through). Taken back from under a
count, the group kept the fish the count found while its line looked
waiting. A group with one arrival that is not a bag — every group before
0.46.36, every desk check-in — gets the old answer to that one.

**The Undo of a Full recount is a step back (0.46.37).** It takes off
what the count changed (the number counted less the fish just before
it) from the fish in the group now (`Replay::count_undo_qty()`, called
by `Store::undo_event()` with the state now). A bag put in, or a fish
lost, after the count stays as it is; a count that is the group's last
entry gives back the number before it, as it always did. Until 0.46.37
the Undo wrote that number whatever came after, so every bag put in
after the count was gone from the tank while its line still counted it
— and the refused Undo above sent people there. Refused, writing
nothing: a count that a later count replaced ("This group was counted
again after this count. Undo the later count first, then this one.",
`Replay::count_replaced()`), and a count whose added fish are no longer
all there, so the step back would go below 0 ("Fewer fish are in this
group now than this count added. Undo what came after the count first,
then the count.", `Replay::count_undo_short()`). Both on the phone and
in History.

**History's Undo of a split takes back the whole split (0.46.37).** A
split is three History rows: on the first group "1 split off 512 → 513",
on the split-off group its arrival, then its move. The tank screen's
Undo takes back all three; History's Undo took back only the row it was
pressed on, so one fish stood in two tanks (the first row) or was gone
(the split-off group's arrival). Now History's Undo of any of the three
rows takes back the whole split through the tank screen's own Undo
(`Admin::split_of()`, `Admin::split_undo()`, `Front_Desk::undo_ids()`):
"Undone: the whole split. 1 × Yellow Tang back from Tank 513 to the
group in Tank 512." — the page reloads and says it in green at the top of
the History tab, as every History Undo that went through does ("Undone.
The history keeps both the entry and its undo.", the kept notice of
`Admin_Workbook::flash()`; before, only an Undo that gave stock
back to the shop said anything, and the others reloaded silently). A
refused Undo says why at once, and nothing is written. A split that an
earlier one-row Undo left half done
has the rest taken back. The whole split is not taken back while the
split-off group has changed since — a count, a loss, a sale or shipment,
a move, a further split, more fish (`Unpack::split_off_change()`): one
sentence says what to undo first ("The fish split off to Tank 513 were
counted since. Undo that count first, then the split."), and nothing is
written. The tank screen's Undo refuses the same way. A split a phone
bag made (written with the bag, `Unpack::bag_splits()`) is the bag's:
History says "This split came with a bag of fish (Tank 521 → Tank 513).
Undo the bag instead …", and History's Undo of the bag's RECEIVED row
takes back the whole bag with its splits (`Admin::bag_undo()`). A bag
with a dead fish still has its DOA row undone first, split or not, and
also when another bag's fish stand in the group: History's Undo of the
bag does not take the DOA row with it. It says "Some of these fish died,
were sold or were moved since they came in. Undo that first, then the
arrival." (the group is short) or "A fish of this group died, was lost,
sold or shipped after these fish came in. Undo that entry first, then
this one." (another bag's fish fill the gap) until the DOA row is undone.
The phone's own Undo of a bag sends its DOA row with it and goes through.

**An Undo of several rows is whole or not at all (0.46.37).** The
phone's Undo of a bag, the tank screen's Undo, and History's Undo of a
split or of a bag with its splits all go through `Front_Desk::undo_ids()`.
Before anything is written it works out which rows it would write
(`Front_Desk::undo_plan()`), and refuses the whole Undo, writing nothing,
when any of them cannot be:
- an arrival whose group was split on, by a split that is not part of
  this Undo (a later hand split): "Some of these fish were split on into
  other tanks. Undo those moves first, then the arrival.";
- an arrival whose group holds fewer fish than it brought, once the rows
  before it gave theirs back (its own splits, its DOA row): "… died, were
  sold or were moved … Undo that first" — or, when a count lowered them,
  "These fish were counted since they came in. Undo the count first, then
  the arrival.";
- an arrival a count stands over, a split whose split-off group changed,
  a count a later count replaced or whose added fish are gone (as before);
- an arrival with a loss of any reason, a dead-on-arrival row (the bag's
  own too), a sale or a shipment after it that still stands and is not one
  of the rows of this Undo (`Unpack::arrival_undo_taken()`, fix round 7):
  "A fish of this group died, was lost, sold or shipped after these fish
  came in. Undo that entry first, then this one." A later bag of the line
  does not change that: nobody can tell whose fish died, so another bag's
  fish never fill the gap (before, the Undo went through and the later
  bag's fish were gone from the books). A row that sorts before the
  arrival, or was undone, does not count. Nor does another bag's own
  dead-on-arrival row while that bag stands (fix round 8): a bag or a
  desk check-in writes its dead fish in the same request as its arrival
  (`Unpack::own_dead_arrival()`: right after it, the same person and
  source, the arrival's own time), and those fish came out of that bag's
  number, so they never stop the Undo of an earlier or later bag. The
  bag's own dead row (unless it is in the same Undo), a dead row whose
  own bag was undone, a "dead on arrival" loss made by hand on the tank
  screen, a loss of any other reason, a sale or a shipment do. History's
  Undo of a plain RECEIVED row (a bag or a desk check-in) has the same
  rule (`Admin::undo_refusal()`). The way out: undo that row first, then
  the arrival; put the loss in again afterwards if it was real. This also
  refuses two bags, a loss, then the Undo of the second bag, whose
  numbers would have come out right;
- a loss or a sale with a count after it: "This group was counted after
  this entry. Undo the count first, then this one. If only the number of
  fish is wrong, do a new Full recount instead." (a fish would be made
  up; a new recount sets the number but leaves the entry standing);
- a move after the group was moved on: "This group was moved on since, to
  Tank 524. Undo that move first, then this one.";
- a row of a temporary tank's setup that was taken down.
Left out, as before: a row already undone, and on the phone a row of
another person or past the 15 minutes. After such a refusal the phone
keeps its Undo button while the Undo is inside its time (the reply says
`keepUndo`): once the other entry is undone, the second press goes
through. A temporary tank taken down, a count's tank that is gone or
cannot take fish now, too late, or another person's entry: the button
goes. Until now History's "Undo the bag
instead" took back a split bag while a dead, lost or sold fish of it stood
(the group was left below 0 inside), or after a later hand split (only the
bag's split was undone, and the message still said the bag was); the
phone's own Undo of a bag did the same after a loss or a hand split. The
message of a finished Undo says only what was taken back.

**A bag's Undo sees a count of the part it split off (0.46.37).** A bag
split over two tanks makes a split-off group. A Full recount there was
not seen by "These fish were counted since they came in", so the bag's
Undo went through and the fish showed in the bag's first tank. Now the
bag's Undo, on the phone and in History, refuses while the split-off
part was counted, naming that tank: "These fish were counted in Tank 513
since they came in. Undo the count first, then the arrival." Nothing is
written.

**The Undo of a bag that took an emptied group into another tank puts
the group back (0.46.37).** After a Full recount of 0, a later bag of the
line into another tank opens the group there. Its Undo left the empty
group in that tank, and History's Undo of the count then brought the
fish back in the bag's tank, not the one they were counted in. Now the
Undo of an arrival that opened an emptied group in another tank takes
the tank back too (`Replay::arrival_undo_tank()`: the group was empty
before it, stands in its tank now and is empty after the Undo; the undo
row carries the tank, and the replay reads a tank only on an undo row,
so no stored event reads differently). The desk's check-in that takes an
emptied group again is undone the same way. History reads "1 received ·
the group back in Tank 512 (undo)".

**A count's Undo never puts fish in a tank they were not counted in
(0.46.37).** The same rule for History's Undo of a count and the tank
screen's own (`Front_Desk::count_undo_refusal()`). The fish a count took
off were in the tank it was made in; they go on with the group only by a
whole move made while the group still stood in their tank with fish in
it (`Replay::count_undo_elsewhere()`).
- The group stands empty in another tank (a bag opened it elsewhere and
  was taken back — also data made before, where that Undo left it there,
  or a temporary tank, which an arrival's Undo never writes — or it moved
  while empty): the count's Undo writes the counted tank on its own row
  (`Store::count_back_tank()`; the replay reads a tank only on an undo
  row) and the fish come back there. History reads "recount: 1 · the fish
  back in Tank 511 (undo)". If that tank cannot take fish now (a
  temporary tank taken down or set up again, offline, gone from the
  layout; `Store::count_tank_open()`), refused, naming the way out: "If
  they are still here, use Add fish already here on the tank they are in."
- The group holds fish in another tank, with no whole move since the
  count (a later bag put them there): refused, nothing written, for
  example "This group was counted in Tank 511 and now holds 3 fish in Tank
  621. Undoing the count would add 2 fish to Tank 621. If those 2 fish are
  in Tank 511, use Add fish already here on Tank 511. If they are in Tank
  621, do a Full recount there. Nothing was changed." (Before, the 2 fish
  came back in Tank 621; 0.46.36 lost the later bag's 3.)
- After a whole move of the group since the count, the Undo goes through
  as before: the fish went with the group.
Every refusal about a count names a way out. A count's undo row is
written after every event on the group (`Replay::after_events()`), also
one stamped later than now, so the step back is taken from the right
number.

What a bag wrote outside its events stays after its Undo, on purpose: the
line's group (the next bag reopens it), the line's measured size, the
order's Received day and status, a line added as not ordered (it reads
*Did not come*). A line marked *Did not come* that then got a bag ("it
came after all", or a bag put in on it) is *Did not come* again once
every bag of it is taken back: its first bag's note says so (`· did not
come before`, `Unpack::not_came_before()`, 0.46.37; until then the Undo
left it "still to unpack").

**A bag never goes in under what is already on its group (0.46.37).** A
group's fish are worked out from its events in the order they happened
(`event_at`, then id). A bag whose Received day is not today was dated
at noon of that day, so a later bag of a line — or a bag into a line's
emptied group, on the phone or by the desk's *Check in received fish* —
went in BEFORE what was already done to that group today: a count wiped
the bag out (the line said 2 received, the tank held 1), an arrival made
and undone today left the group in the first tank while the phone said
another, and the Undo of such a bag took a fish away from the count.
Now nothing a bag writes (its arrival, its dead-on-arrival loss, its QT
start note, its split moves) sorts before an event already on the group:
`Replay::after_events()` keeps noon of the Received day when nothing on
the group comes after it — exactly as before — and else writes the bag
after the group's last event. Such an arrival carries its Received day
in its note (`received 2026-12-15`, `Replay::with_received()`), and
`Replay::event_day()` reads it: the group's Received day (and the QT
start, the schedule and Ready to ship that follow from it), a temporary
tank's "came in" day, and History ("2 received into Tank 512 · unpacked
on the phone · Received 12-15-26"). The order's Received day, Stats and
Numbers (by the order's Received day), costs, loss stock, the exports
and the public facts never read an arrival's time. When the bag at noon
would have been its group's first fish (the order's Received day was
moved earlier at the desk), a `checkin:` note keeps the day it would have
given (`Unpack_Bag::received_kept()`). A split is written at now, or at
the time of an event on the group stamped later than now when there is
one (a clock that went back): it then still sorts after everything on
the group (`Store::split_stay()` with `Replay::after_events()`; until
0.46.37 such a split found fewer fish than it moved, read as a move of
the whole group, and fish were made up). Stored events are never rewritten:
data from before reads exactly as it did. The test stand-in store writes
"now" with one clock as the site does (`Fake_Store::event_now()`), so a
fault in the order of a group's events is not hidden from the tests.

**What the phone reads back is what is stored (0.46.37).** A line whose
bag was taken back is waiting again, so its next bag is a **first bag**
again — on the phone and on the server alike. The bag's own size is
stored, the line takes it, and its emptied group takes the fish (no
second group for one line). Until 0.46.37 the server took such a bag as
a *later* bag and stored it at the line's old size, while the phone read
back the measured one. One rule decides first or later everywhere: the
server's (`Orders::emptied_lines()`: no group, or a group with nothing
arrived (net), no fish in it, not finished, not added by hand), sent with
every line of the phone's screen as `firstBag` — `isFirstBag()` on the
phone reads it (a screen drawn before it: a line with fish in takes a
later bag). A bag taken back before 0.46.37 while a count stood left its
group holding the counted fish: the line waits, but its next bag is a
later bag on both sides, and the read-back says "Its group already holds
1 fish that no bag brought (a count). This bag adds to it." (until now
the phone took it as a first bag and the check below refused every
measured bag). The desk's *Check in received fish* takes such a line again too
(it used to skip it as "already in a tank"); so does a line checked in
at the desk whose arrival was undone in History. The button is not grey
for such a line when it has a received count typed
(`Admin_Workbook::can_check_in()` and `check_in_lines()` count the
emptied lines; until 0.46.37 the button stayed grey for them). That is a
line checked in at the desk: its Received box can be typed in. A line
whose bag was taken back with the phone's Undo shows its Received as
plain text, so no count can be typed and the button stays grey for it:
such a line goes in again on the phone, as its next bag. A later bag goes in at
its **group's** size — the read-back says "It goes in as …" whenever
that is not the size the bag shows, also for a bag with no size when the
group's size was changed since; its first line says only what the bag
measured ("1 fish · 3 in"), never "→ size 2-3"", and names the size only
when it is the group's (0.46.37) — and every read-back names the day the
fish start QT when it is not the Received day ("QT starts 12-17-26
(Received 12-16-26).").
**A check behind it**: Yes posts what the phone read back — the size, how
many, the dead, each tank and its count, the QT start day
(`bagReadback()`'s `stored`, the field `readback`). The server works out
what the bag would store before it writes (`Unpack_Bag::would_store()`);
when anything differs it writes nothing and answers "Nothing was saved.
This bag would have gone in as 2 fish · size 1-2" · 2 into Tank 512 —
not what the phone read back. Look at the bag again, then press Yes." —
with the order as it is now, so the read-back is drawn again before the
next Yes, and Yes is ready at once (0.46.37 left it grey until another
tap). A phone from before 0.46.37 posts no read-back and is not
checked. A tank given 0 fish in a split bag ("+ Another tank" with every
fish moved there) offers no Yes: "Tank 523 gets no fish. Each tank needs
at least 1 — use − on another tank." (the server refuses it). On the tank screen, a size picked by a tap reads "you picked
6-7"", never "the smaller".

**Not done (for a later version):** a size per bag, an offline queue,
spoken "yes" / "undo", several fish in one sentence, a substitute fish,
box numbers or prices on the phone, teaching the Split memory from bags,
a guard on the order page's Save against a stale "did not come".

**What could not be checked here**: real microphones (the walks hand the
heard text to the recogniser's own result, where the microphone hands
it), Safari on an iPhone, the Shop App's web view, a phone with no
signal at all.

## The numbering rule

**Hundreds = building, tens = level (1 bottom, 2 top), ones = position
(1 = leftmost).** Tank 121 is building 100, top row, leftmost. Every
building is ONE shared water system (sump + skimmer): nothing extra is
stored, but every tank title says which tanks it shares water with.

Seed (inserted when the tables are installed and the buildings table is
empty — never on an ordinary boot, which costs no query):

| Building | Area | Top row | Bottom row |
|----------|------|---------|------------|
| 100 | Clean Room | 121, 122, 123 (20G long) | 111, 112 (40G breeder) |
| 200 | Clean Room | 221, 222 | 211, 212 |
| 300 | Clean Room | 321, 322 | 311, 312 |
| 400 | Clean Room | coming soon, no tanks | |
| 500 | Spa | 521, 522, 523, 524 (20G long) | 511, 512, 513 (40G breeder) |
| 600 | Spa | 621 (40G breeder) | 611 (40G breeder) |

**The one exception: the Temporary building (900).** Its tanks are each
their own water — not a shared system — and are numbered **slots**:
hundreds = building, tens 0 = not on a rack, ones = the slot (901 … 909).
A slot is a place and a laminated label, "TEMP 1 · 901"; what is set up
in it comes and goes. Six slots are seeded (901–906) with the 1.6
upgrade or a fresh install; Settings → Layout says how many there are
and adds one more with a click, up to nine — the ones digit is the slot.
A slot has no level, size or gallons of its own (those belong to what is
set up in it) and can be retired with its status while nothing is set up
in it. The building is flagged `own_water` and has the area `temp`,
which is neither `clean` nor `spa`: code that knows nothing about
temporary tanks never takes one for a Spa or a Clean Room tank. When a
site already uses 900 for an ordinary building, the Temporary building
takes the highest round hundred that is free; when all nine are taken,
there is none and the Board says so.

Settings → Layout adds / renames / retires buildings and tanks with the
rule enforced: a building is a round hundred, a tank's number is derived
from building + level + position (never typed), duplicates are refused by
name, and a building with tanks keeps its number. Retire with the status
rather than deleting — stays point at tanks.

## The phone screen (Front Desk)

`home_url( '/?fh_front_desk=1&tank=521' )` — exactly what each QR label
encodes. No theme header or footer; its CSS and JS are inlined, so after
the page loads nothing else is fetched. Logged out → the login page and
back — and a login that came from a scanned label keeps its cookie for
about a year (the `auth_cookie_expiration` filter, only when the login's
`redirect_to` is this page and the user may use it), so a phone does not
log in again every two days; logged in without `manage_woocommerce` →
"Not allowed".

**QT start on the phone** (0.46.36, see *Start QT late*): a group whose
QT starts later than it arrived reads "waiting · QT starts 12-14-26 ·
received 12-11-26", then "day 3 · QT started 12-14-26" (a group without
one reads exactly as before); the Arrival sheet has **Start QT late**
with its day, the Dates sheet a **QT start**, the Today strip "· waiting
for QT" with **Start QT today**, and "start QT today" by voice — every
QT start opens a read-back with a tick per group and one big **Confirm**,
never a countdown.

**Tank screen** — title ("Tank 521 · Spa · Building 500 · 20G long ·
shares water with 511, 512, 513, 522, 523, 524 · 205 gal system ·
schedule 14 Day CM"), the occupants first (species with its size, live,
day N, state badge, "still in the Spa" when a group's sale date came
before it was cleared, "needs identifying" on a fish nobody knows yet,
in since / "on sale <date>" or "Sale date not set", each with
a **−1 lost** button — the
fastest path is never below the fold; a group whose arrival nobody
knows reads "day ?" and "arrived: unknown", one cleared on a date
nobody knows "cleared: unknown", and one still in quarantine without an
arrival date "treatment day unknown — set the arrival date"), then the **Today** strip folded
to one line ("Today · 3 to do ▸", plus "Cu low" when the last reading is
under the floor) that opens on tap — the to-do from the building's
schedule as tap-to-tick chips, feeding first; the last copper reading
with its age, red when below the floor; a Copper entry and a **Dose**
entry — and stays open for the session; and the bar: **Lost · Shipped ·
Move · Arrival · Note · Mic** (Copper takes the Mic's place when voice is
off), with **+ Add fish already here** as a row of its own under them
(see *Fish already here*). Tapping an occupant opens its sheet: −1 lost, Lost…, Shipped, Move,
Full recount, Note, Dates (check-in date, cleared date, the group's own
sale date — empty goes back to the batch's, a "suggested …" chip fills
the picker) and **Identify** (*Correct the fish* on a fish that has a
name): the Arrival sheet's species search and the Size dropdown — or
*Unknown fish (??)* with what it looks like —, one Save, the toast
"Identified: ?? small wrasse → … · the fish order line follows", and no Undo:
who a fish is is corrected again, not reversed (see *Unknown and
mislabeled fish*).

**A temporary slot's screen** — the title names the slot and what is set
up in it ("TEMP 1 · 901 · Hospital A · Temporary · Quarantine ·
bacterial infection · its own water · 10 gal · schedule Trifecta ·
day 3"), the to-do comes from its own schedule on its own clock, and
two more tools sit under the Today strip: **Schedule** (this tank's own
steps — −1 day / +1 day, Remove, Add a step — for this tank only) and
**Take down** (asked first; with fish in it the screen says to move
them out first). A slot with nothing in it shows **"Nothing is set up
here — Set up"** and nothing else. **Set up** (also on the tank picker,
which lists the temporary tanks as a group of their own with "+ Set
up") asks for the name, *What is it for?*, the kind, the gallons, the
treatment and its start date and a note — see *Temporary tanks*. The
tank picker's first entry is **Today**: the day's list by water system
(see *To do*), also at `/?fh_front_desk=1&list=1` (kept through the login when scanned logged out).

**Dose** — medication chips (the list of Settings → Medications:
Copper · Metro · Prazi · Formalin · Chloroquine · Fenben · Salt until it
is edited), **the water** — the whole system (the default when the
building has a volume: "Whole system — Building 600 · 100 gal") or this
tank only —, then the sum for that medication and the result line with
its working small under it: per gallon "Add 2.5 g Metronidazole" /
"100 gal × 25 mg"; to a level two numbers, **Now** and **Bring it to**,
"Add 16.6 ml Copper Power" / "100 gal × 0.24 ppm × 0.692"; a **Top-up**
switch for after a water change. The **amount** field is filled with the
result and stays editable, because what was really added is what is
logged (a typed-over amount offers "Use the result: …"). Save writes ONE
`dose` log — on the building with tank 0 for the system, on the tank
otherwise — whose note carries the working, and for the copper product
the copper reading too; the toast says all of it: "Copper Power 16.6 ml
· Building 600, whole system · 2.16 → 2.40 ppm, 100 gal · copper reading
2.16 logged". **A dose has no Undo button**: it cannot come back out of the
water. One logged wrong is corrected or removed on the day's list, under
"Logged in this water today", and on History (0.46.44, *Correct an
entry*); the sheet says so before Save — and, when that medication went into that water today
already, it says that too ("Already logged today: Copper Power 16.6 ml,
at 09:20."), with, for the copper product, "read the level again before
adding more" while the reading is older than that dose ("Now" is then
empty and asked for). Save goes out once however often it is tapped, and
a sheet that is behind the room is refused once and redrawn. All of it
is in *Medications and the dose sum*, below.
On a **temporary tank** there is no "whole system": the sheet offers
that tank's own water only — the setup's gallons, the dose steps of the
setup's own schedule due on its own day, and what was read and dosed
while that setup stood there — and the server files the dose on the tank
whatever the sheet posted.

**Calculator** (in the links under the fish rows, on the tank picker, and
at `/?fh_front_desk=1&calc=1`) — a medication and any number of gallons
(a bucket, a tub, a tank that is not set up; the page's own system and
tank are one tap away) give the same result and working. Nothing is
saved.

**Voice check** (0.46.38.1; the tank picker's small link "Voice check
(practice)", at `/?fh_front_desk=1&voice=1`, the same login as every
Front Desk screen) — practice for a hands-free "Okay Finn" later on: can
this phone keep listening in the fish room? **Start listening** (tap
again to stop), *I heard* live (grey while he is still talking), *Wake
phrase caught* and *Almost (not taken)* ("okay fine", "okay thin"), the
*Command understood* by a small reader in the page ("2 fish · 4 in ·
Purple Firefish · Tank 521"; "24 inch" also shows "2 fish · 4 in?"),
"Okay Finn, yes" within 10 seconds of a read-back shown as heard
(practice), *Kept the screen on*, how often the browser stopped and was
restarted (it gives up after 5 stops in a row that come at once), the
listening time, *Read it back aloud* and *Heard itself talking*, what
this browser is missing ("This browser cannot listen. Try Chrome on
Android or Safari on iPhone." without speech recognition), the choice of
wake phrase (Okay Finn · Hey Fish Hotel · Finn, listen), the list of
what happened and **Copy this report**. It stops when the page is
hidden. It makes **no request and saves nothing**; the top says so, and
that while it listens the phone's browser sends the sound to its maker's
speech service, as *Say a bag* does. Its script
(`js/front-desk-voice.js`: the reader, the session with everything it
needs from the browser handed in, the screen) and its look
(`css/front-desk-voice.css`, the Front Desk's own colours) are inlined
on that address only (`Front_Desk::view_param()`, `script_files()`);
its words are `Front_Desk::voice_i18n()`. In the page its view is
`voicecheck` (`voice` is the Mic screen's).

**Arrival** — species search with instant suggestions (products, common
names, scientific names, learned aliases), recent-species chips, "use as
an unlisted fish" and, beside it, **Unknown fish (??)** — the group is
checked in as "??" and what was typed ("?? small wrasse"), flagged
*needs identifying*, linked to no product, with its tank, count and size
like any other —, a quantity stepper, the Size dropdown (the standard
sizes, optional), the Spa tank (the current one when it is a Spa tank,
else the first empty one; a *quarantine* temporary tank is offered
beside the Spa tanks, a clean one never) and the date.

**Move** — one group or all (a tank with a single group skips "Which
fish?"), an optional quantity (smaller = split), the reason chips
(*hospital* among them), then the destination grid: Area → Building →
tanks, empty tanks first, the current tank disabled, buildings with a
group in QT marked; the temporary tanks that are set up are a group of
their own (a free slot is no destination). While a group that moves is
still in quarantine the sheet says that a move into the Clean Room — or
into a clean temporary tank — clears it today, and a tap on a **clean
temporary tank** asks first ("Move and clear").

**Add fish already here** — the same species search as Arrival (*Unknown
fish (??)* and an unlisted name included; a product picked is linked),
how many, the size (optional), then three questions, each with
**Unknown** already picked: *Arrived on* (Unknown or a date), *Cleared
on* (in a clean tank — the Clean Room or a clean temporary tank — a fish
counts as cleared: Unknown or a date; in a Spa or quarantine temporary
tank: **Not cleared yet**, the default, or a date) and *Where it came
from* (Unknown, or the supplier and the origin — the names the fish
orders already use as chips, or typed). Save puts the group straight
into THIS tank — any tank that holds fish — and the status line offers
Undo like every other action. See *Fish already here*.

Every write is one AJAX action (`fishotel_cleanroom_act`, nonce +
`manage_woocommerce`); the reply carries the refreshed screen and a
message (in this file often still "the toast"), and where the write can
be taken back an **Undo** — a compensating event, never a delete.

**The status line.** Nothing the page says comes up over the page. It is
said in one place that is always there: the status line, the first row
of the button bar itself — above Lost / Shipped / Move on a tank, above
Cancel / Save on a sheet, and alone at the foot of the screens with no
buttons of their own (the picker, the day's list, an empty slot). It is
written into the page (`views/front-desk.php`), so it is there from the
first paint, and it is one line at one height: 48 px, growing with the
text size and never with the words. So a message changes no size and no
place of anything — nothing is covered that was not already under the
bar, nothing shifts, a second tap lands where the first did. In it:

- at the left, **↶ Undo** (at least 44 px each way, named for a screen
  reader by what it undoes: "Undo: 1 × … lost"), only while there is
  something to undo. On the tank screen a tap undoes. On a sheet — where
  it sits a finger's width above Cancel / Save, and an undo would go
  back to the tank screen and drop what was typed — a tap opens the
  whole message first, and the Undo there does it;
- the words, on one line, cut with "…" when long (the long answers of
  0.46.44 on up to three smaller lines, the line's height the same). A tap on them opens
  the whole message as a sheet of its own — with the Undo, while it is
  good — and Back shows the screen under it as it was, what was typed
  included (it is put aside, not drawn again);
- along its lower edge a thin bar that runs out with a message's
  seconds.

A write that can be undone shows its words and a filled Undo for 10
seconds (`Settings::UNDO_SECONDS`). Then nothing moves or resizes: the
Undo turns quiet (outlined) and the words read "Last: … · 2 min ago".
The Undo stays — on a sheet too: in the bar it covers nothing — until
the next write, and leaves by itself ten seconds before the server's
window ends: the server honours the undo for 15 minutes
(`Front_Desk::UNDO_WINDOW`, handed to the page as `settings.undoWindow`),
only for the user who wrote the event, and never twice for the same
event, and it stays the judge — an undo that comes too late is answered
"That can no longer be undone." A phone that slept holds its timers, so
the line is painted by the clock when the page is back on the screen
(`visibilitychange`, `pageshow`) and the clock is looked at again at
every tap on an Undo: one whose window has ended is taken away, and a
tap on it gets that same answer without asking the server. A "Saved"
with nothing to undo is plain words for its 10 seconds, then "Last: …";
it is the next write, so the Undo before it has gone. An error is said
in the same line in the error colour for 4 seconds (an expired session
until its words are tapped, which reloads) and never throws away an Undo
that is still good: the Undo is back when the error has gone — after its
seconds, or when another screen is opened. Meanwhile the Undo's place is
kept, empty (`.is-held`: not seen, no tap), so the error's words do not
start where a thumb was on its way to the Undo. An undo that never reached
the server (no signal) keeps its Undo for another try; one the server
refused does not. A request that got no answer at all is said in plain
words — "No connection — not saved. Try again." for a write, "No
connection. Try again." for a read such as Refresh — never in the
browser's own ("Failed to fetch", "Load failed"): `post()` marks it
(`offline` / `offlineRead`, an error without `data`) and `sayFailed()`
words it. Inside the Shop App the app's guard has its own sheet and its
own sentence for a save, and that sentence is said as it is. Before anything was done on the page the line is
empty; it is there all the same. The "last thing done" is kept for the
page, not for the visit: another tank is another page.

An Undo that has only just come up — after a write, in place of
another's, back after an error, on the message's sheet — takes no tap
for 0.7 seconds, so the second of two quick taps never undoes the first;
its place never moves; and a tap anywhere else on the line never undoes.
A write made on the tank screen itself ("−1 lost" on a row, a to-do
chip, the Undo) leaves the page where it was scrolled to: counting
bodies down a long tank, the second tap lands on the same row. Back from
the whole message puts the page where it was as well, at its foot too
(the room for the screen's own bar is given back first). An undo done
from a sheet's message goes back to the tank screen, as every write
does.

For a screen reader the words of each message — a write, a "Saved", an
error — are put alone into one span that is in the line from the first
paint (`#fh-fd-said`, `role="status"`). The line itself is no live
region, so "Undo: …" is not read beside the words and "… 3 min ago" not
every minute; the same words said twice are told twice. Not yet heard on
a real screen reader.

The script measures the bar as it stands (`place()`, a `ResizeObserver`
on the bar — the line and three rows of buttons on a tank, one row on a
sheet, the line alone on the picker; larger text, a turned phone) and
hands its height to the stylesheet as `--fd-bar-h`, which keeps that
much room at the foot of the page, so the last row scrolls clear of the
bar. On a phone on its side the bar is lower — six buttons in one row,
48 px tall — so it does not take the screen or reach the Shop App's bar
at the head. The Shop App adds that bar at the head and pins nothing to
the foot; its keypad, its scanner and its questions cover the whole
screen, the Front Desk's bar and its status line included.

The temporary tanks ride on the same action
with five more acts — `setup`, `setup_edit`, `setup_steps`, `takedown`
and `todo_tick` (one line of the day's list, for a whole building or
for one tank) — which need no tank on the page and have no Undo button: a
setup is taken down, a schedule changed back, a tick stands.
`setup_edit`, `setup_steps` and `takedown` must name their setup
(`setup_id`; the first two also `seen` — see *Temporary tanks*). The Board
posts the very same acts through its own action
(`fishotel_cleanroom_temp`, the Board's nonce + `manage_woocommerce`).

### Voice phrases that work

The Mic button uses the browser's speech recognition (en-US, one phrase);
without it, the same box takes typed text and the keyboard's own mic key
dictates. The sentence is parsed on the server and shown in plain words
with a 4-second countdown (Settings), Cancel, and *Not that fish* — which
opens the species picker and teaches an alias (the spoken words → that
fish) for next time.

| Say | Result |
|-----|--------|
| `lost one cardinal in 521` · `2 dead in 513` · `a clownfish died, jumped` · `lost 2 clowns doa` | a loss on that group (reason: DOA, disease, jumped, unknown) |
| `shipped 2 cardinals` · `sold a clown` | shipped (lowers the live count, not the survival stats) |
| `move 3 cardinals 121 to 221` · `move the clowns to building one top left` · `move all to 222` | a move (a quantity smaller than the group splits it) |
| `four pajama cardinalfish in tank 521` · `put a dozen banggai cardinals into 522` | an arrival (a Clean Room tank is refused — pick a Spa tank) |
| `Check in a 6" Blonde naso into Tank 511` · `check in a six inch blonde naso into 511` · `checked in a 6-inch …` | ONE fish, measured 6 inches, into Tank 511 (0.46.36): "check in" is an arrival verb; a number followed by `"`, `”`, `″`, "inch" or "inches" — or "in" between "a 6" and a fish word — is a size, never the count ("put 6 in 511" stays six fish); "into tank 511" keeps the tank. A fish measured in inches is never confirmed by the countdown: it waits for a tap (and offers *Unpack order … instead* while a fish order waits) |
| `…, start QT Monday` · `…, QT starts Monday` · `two blonde nasos into tank 511, arrived Friday, start QT Monday` | the arrival with its QT start (and its day): one Undo for both |
| `start QT today` · `QT started today` · `start treatment today` · `start QT Monday` · `start QT tomorrow` · `QT started Saturday` · `start QT today for the whole system` | the QT start of the tank's groups (or its building's): the read-back with ticks and one Confirm, never a countdown |
| `521 copper 2.4` · `copper two point four` | a copper reading on the tank |
| `copper 2.16 to 2.4` · `bring copper from 2.16 to 2.4` · `raise copper to 2.4` · `raise copper to 2.4 from 2.16` · `I need to bring my copper up from 2.16 to 2.4 in the 100 gallon system` · `dose copper` | a dose of the copper product to a level: the result line and its working, then Confirm (today's latest reading is Now when none is said — asked for when there is none, or when copper was dosed since) |
| `dose metro` · `metro for the system` · `prazi this tank` · `cq loading` · `metro for the 100 gallon system` | a dose per gallon for that water, with its sum; a named dose is heard |
| `metro 5 g` · `dosed 5 grams of metro` · `copper power 55 ml` | a dose spoken with its amount: that amount is logged, no sum |
| `count five clowns` · `there are 3 pajamas` | a full recount |
| `clear the cardinals` | the cleared date set by hand (today) |
| `note water change done` | a note on the tank's log |

A dose phrase is never auto-confirmed (a dose has no Undo button): it waits for
the tap on Confirm, which posts what the Dose sheet's Save posts; *Open
the Dose sheet* carries what was said into the sheet instead. A QT start
phrase is never counted down either (it moves a schedule, often for
several groups), nor an arrival with a size in inches (0.46.36: the owner
looks at the size before it is written).

**Sizes heard in inches** (0.46.36, `Parser::size_for_inches()`): the
standard size whose label holds the inches — read from the shop's own
size list, whatever its spelling (`1-2"`, `1"-2"`, `3-4 in`, `4 to 5
inch`, `5"+`, `under 2"`; word sizes such as Small hold no inches).
Exactly on the line between two sizes (3": 2-3" and 3-4") the **smaller**
(the owner's decision 4, `Parser::BOUNDARY_PICKS_SMALLER`), the other a
tap away on the read-back; none or two that hold it: the read-back asks
("Size: 6" fits 4-6" and 6-8" — pick it on the fish.") and does not count
down. Size words ("small") stay ignored. The phone's read-back says all
of it before anything is written — "1 × Blonde Naso Tang · 5-6" arriving
in Tank 511 today (measured 6": on the line between two sizes, the
smaller; the other is a tap away)", "… on Fri 12-11-26 · QT starts Mon
12-14-26" — the same sentence as `Parser::summary()`
(`tests/fixtures/voice-readback.json`). A phrase that counts fish and
ends with a QT start ("three yellow tangs into 512, start QT tomorrow")
is an arrival with its QT start; without a count it is a QT start of the
tank's groups.

**QT words** (0.46.36): "QT", "Q T", "quarantine", "treatment" with
start / starts / starting / begin (looking ahead: today or the next such
day) or started / began (looking back: today or the last one); day words
today, tomorrow, yesterday, a weekday. Sound-alikes ("cute", "queue") are
not taken — check on the shop's phone how Chrome writes "QT". Without a
day: "Say the day, for example "start QT Monday"." "arrived Friday" /
"came in yesterday" dates a spoken arrival.

"into tank 511" is the tank of an arrival (until 0.46.36 it was read as
a destination, lost, and the phone put the fish into the page's tank
after the countdown); it is the destination of a move only.

A temporary tank is spoken of by its number ("four … in tank 901", "move
the clowns to 901", "901 copper 2.4"): a quarantine one takes a spoken
arrival like a Spa tank, a clean one or a free slot asks for a
quarantine tank.

Numbers: digits, number words, "a couple" = 2, "a dozen" = 12, "half a
dozen" = 6, "two dozen" = 24. Tanks: "tank 121", "one twenty one", "five
twenty-one", "tank five two one", "one hundred and twenty one", "building
100 top left", "top right" (the page's building). The tank is the page's
when none is spoken. Species are matched fuzzily (aliases first, then
product titles, then common names; size words ignored; typos within two
letters); an ambiguous or weak match asks "Which fish?" with the top three.
"The … did not come" with two or more lines of that fish asks "Which
fish?" too, and the line picked opens *Did not come* — never a bag
sheet (0.46.37; it opened a bag sheet, and one Yes put in a fish that
never came).

## The Room Board (FisHotel Tools → Clean Room)

Tabs: **Board · To do · Stays · Fish orders · Species · Stats · Events ·
Settings**.

**Board** — Area → Building → Level grid of tank cards (empty tanks dimmed;
coming-soon buildings greyed). A card lists its fish **in order and gathered**
(`Board_Lines`, pure — the one function the rack cards, the temporary cards
and, for the order alone, the phone's tank screen share): by name (natural
and case-blind, an unknown "??" fish last), then by size (the standard
sizes' own order, then a size that is no longer standard, then none), then
by check-in (oldest first, an unknown one last). The stays of the same fish
(the same name, case and spacing aside), the same size and the same state
badge are ONE line — the counts summed ("× 2"), the day one number or a
range ("day 15–20"; "day ?" for an unknown check-in) and "2 groups" under
it; the same fish in another size or state is a line of its own right
under it, its name said quietly. The name printed is the product's when
one of the groups is linked to one, else the first group's as typed. A fish
nobody knows yet ("??", "needs identifying") is never gathered: two
"?? small wrasse" may be two fish, so each group keeps its own line. Each
line is a row of columns that line up down the card — name · size · count ·
day · badge on a wide card; on a narrow one (most are) the name, up to its
badge, over size · count · day. The name never wraps into the numbers,
"day 15" never breaks, a long size is cut in its own column, and what needs
saying ("needs identifying", "not a standard size", "still in the Spa",
"on sale 12-12-26") stands under the line — a gathered line lends its
date to no group without one: "on sale 12-12-26 · 1 not set". A click or
a tap on a line opens it (no hover; a small ▸ in the card's margin, beside
the line, says it opens — the name itself starts at the card's edge and
keeps the whole width of its columns): the name and the size in full and its
groups one by one, each with its count, its day, the quarantine tank it was
cleared from when its moves say so ("cleared from 521"), its sale date and a
link to its row on the Stays tab. "Sale date not set" is said once per card, in its
foot ("Sale date not set: 6 →", to the Stays tab filtered to that tank's
groups without one). The building's header and the summary count stays,
never lines. Then: a header per building with its system gallons ("205 gal
system"), its schedule, the count in QT and the last dose per medication
(a system dose or a tank dose in that building, with its amount, its
working and its time — "Copper Power 16.6 ml (2.16 → 2.40 ppm, 100 gal)
11-12-26 09:20"), a **Calculator** button in the toolbar (the phone's
sum for any gallons, each building's water one click away; nothing is
saved), the last
copper reading, the to-do count and what is still due today (printed on
the card — a tooltip is invisible on a tablet) per tank, area and species
filters, a *Front Desk* link per tank, and in the summary the groups for
sale, those for sale but still in the Spa, those without a sale date
(linked to Fish orders) and those that **need identifying** (linked to the
Stays tab filtered to them); the first chip of the summary is the day's
count ("8 things to do →", to the To do tab), and under the two areas
the **Temporary** area: *Set up a temporary tank*, the free slots as a
row of chips, a card per setup — its name, kind, purpose, schedule and
own day, its fish with their own QT day, its last reading, to-do and
last dose, and **Schedule… · Edit… · Log · Take down** — and the
*History* of the setups taken down (see *Temporary tanks*). **To do** —
everything due today as one list by water system (see *To do*). **Stays** — every open
stay (species with its size and "needs identifying", live / arrived, check-in, day, state, cleared, on sale —
the effective date with "from the batch" / "own date", or "Sale date not
set" with the suggestion —, tank, supplier / order ref linked to its
order) with Lost / Shipped / Count / Cleared… / Sale date… (both open a
pop-up calendar — see *Dates on the screens*; Sale date… is the group's
own date: the calendar opens with it, else empty when the batch has a
date, else on the suggestion; *Use the batch date* — *No date* when the
batch has none — takes the own date away again; the date it already has
writes nothing. Cleared… opens with the cleared date, else today, and
*Not cleared* removes it) / Move… / Coming Soon / **Identify…** (*Correct fish…* on a named fish: the real fish, its size, or still unknown) / Edit (species, size, product, check-in date, supplier,
order ref, landed cost, a note — a changed species or size is the same
correction as Identify…), a *For sale now*, a *Needs identifying* and a *No sale date* filter
(and, from a Board card's links, *Tank N only* — `tank=N`, with every row an anchor `#fh-cr-stay-<id>`), **Add fish
already here** (a small form above the table: the tank — every tank that holds fish,
a temporary one with the kind it was set up as —, the fish, how many, the size and the
three questions, an empty date being Unknown; it posts `fishotel_cleanroom_existing`,
the Board's nonce + `manage_woocommerce`, which runs the phone's own act), an unknown
date shown as "unknown" and a day as "?", closed stays
with a toggle, a CSV and an XLSX export with the formula-cell guard. A *Move…* that clears the
group (out of quarantine into a clean tank — the Clean Room or a clean temporary tank) says so in
its reply; an Undo or a Count that a taken-down temporary tank stands in the way of says why.
Since 0.46.46 a group's buttons stand on a line of their own under its columns (each open group is
one `<tbody>`: its row `#fh-cr-stay-<id>`, `.fh-cr-stay-acts` with `data-stay` / `data-live`, the row
Edit opens): the line wraps and is never wider than the part of the table in sight, so no button is
behind a sideways scroll. *Move…* opens one box (`views/move-box.php`): the tank's number, *How many?
(of 4)* — all of them filled in, not asked for a group of one — and the reason. Fewer than all is the
tank screen's own split (`Front_Desk::move_part()`: the same rows, the same guard for fish held by
hand, one Undo in History). The box sends what it showed (`seen_live`, `seen_tank`); when the group
has changed since, `Admin::stay_move()` writes nothing, says what is there now and the box goes on
with that. A request without `qty` moves the whole group, as before.
**Fish orders**, **Species** and **Stats** — the workbook replacement, below.
**Events** — the latest 200 stay events and 100 tank-log entries in plain
words (a dose row reads like the toast, working included — "Copper Power
16.6 ml · 2.16 → 2.40 ppm, 100 gal · Building 600, whole system" — and a
log on a building is listed under "Building 600" rather than a tank), with a per-row **Undo** on the stay events (a
compensating event, no actor or age guard, refused a second time; tank
logs and doses have none). **Settings** (`manage_options`) — the numbers,
**Medications** (the list: add, edit, retire, bring back), the schedule
templates (a picker, add / rename / delete / make default,
the steps editor per template with its **Used for** words, Reset to that
template's seed), the layout
editor (each building's schedule and system gallons beside its name and
status; the Temporary building's slots, with *Add a slot*), the box rates, **Sizes** (the standard list and the sizes in use
on products), **Box shares** (the remembered rows, each editable and
forgettable), **Import workbook**, **Sales statuses** (which order
statuses count as a sale on *Stats → Real sales*), the learned aliases,
*Print tank labels*.

## Medications and the dose sum

**The list** (Settings → Medications) is what the Dose sheet, the
Calculator and the dose phrases offer. On a phone (390 wide) Systems →
Settings never scrolls sideways (0.46.30): the medications table and the
other wide tables (the plans, box rates, the layout) scroll inside their
own box, the Add / Edit medication form is one column with its dose rows
wrapping, and the workbook import's file picker fits its box. It is seeded from the fixed list
the section had — the same keys, names and rates — so nothing changes
until somebody edits it. Each medication has a name, a chip for the
phone, other names (for speech, for log notes and for matching the steps
of a treatment schedule), a unit (mg, g, ml, tsp, drops, each) and HOW
IT IS DOSED:

| | The rate | The sum |
|---|---|---|
| **per gallon** | an amount for so many gallons — "25 mg per gallon", "1 ml per 10 gal" | gallons × the rate |
| **to a level** | an amount (for so many gallons) that raises a reading by 1.0, and the reading's unit — the copper product: 0.692 ml per gallon per 1.0 ppm | gallons × (Bring it to − Now) × the rate |
| **typed** | none (Salt) | no sum: the amount is typed |

A per-gallon medication may have **named doses** (Chloroquine's
*Loading* 40, *Top-up* 12 and *Last* 6 mg per gallon — the three the
seeded CQ schedule uses), shown as chips; any medication may have a
**measure** ("one scoop = 0.5 g"), and its result then also reads "5
scoops (one scoop = 0.5 g)". A medication can be added, edited and
**retired** — never deleted: a retired one is no longer offered but the
logs that name it still read, and an edit that changes the name or the
chip keeps the old one as an other name for the same reason (a dose log
carries no key; its note starts with the medication's name). Two
medications cannot share a name. The editor says what 100 gallons take
at the rate being typed. An edit form carries a fingerprint of the row it
was drawn from: a Save from a tab loaded before somebody else's change
is refused ("… was changed elsewhere after this page was loaded — reload
the page and make the change again") instead of quietly putting the old
values back.

**The copper product** is the row with the key `copper` (seeded "Copper
Power") while it is dosed to a level: its "Now" is today's copper
reading and saving a dose of it logs that reading. Another copper
product is that row renamed and re-rated. Beside its rate the panel
shows the figure the **store's public Medication Calculator** uses when
the theme's medication data is there (through the filter
`fishotel_cleanroom_theme_medication_data`, else the theme's
`FisHotel_Medication_Data` class) — "the same figure", or both figures
and that one is out of date — and says plainly when it is not there.
Nothing depends on it.

**The sum** (`Dose::plan()`; the same sum in `js/dose-math.js`, both run
against `tests/fixtures/dose-maths.json`):

- the **water**: the whole system — the building's system gallons — or
  this tank only (the tank's gallons). Unknown gallons: the sheet says
  so and the amount is typed.
- **per gallon**: the medication's own rate, or a named dose chip, or
  the rate of a schedule step that is due today and names the medication
  with a rate ("Chloroquine 40 mg/gal") — that one is picked and marked
  "due today".
- **to a level**: **Now** — for the copper product today's latest copper
  reading for that water, with its time (a reading on any tank of the
  building, or on the building, reads the system; a tank alone is read
  by its own readings and the building's; yesterday's does not count),
  otherwise empty and asked for — and **Bring it to** — the level a
  schedule step due today names ("Copper Power to 2.0" on day 1, "to
  2.4" on day 2), else for the copper product the copper target of
  Settings, else empty; both always editable. At or above the target:
  "Nothing to add".
- two groups in one water on different days: the LOWER rate or level is
  offered first, the other is one tap away.
- the **Top-up** switch, for after a water change: "I changed __ % of
  the water" (or gallons) — a per-gallon medication is summed for the
  water that was replaced; a medication dosed to a level stays Now →
  Bring it to.
- **rounding**: one decimal from 1 up, two below 1 (16.608 → 16.6 ml);
  a weight reads in grams from 0.1 g up (2,500 mg → 2.5 g; 950 mg →
  0.95 g) and in milligrams below (a bucket's 62.5 mg). With the seeded
  list that is, amount and unit, what the Dose sheet's suggestion read
  before the list could be edited — a system's dose is logged in the
  unit it always was (the log's value carries no unit of its own).

**Save** logs the dose once through the existing dose log — the
medication, the amount as it stands in the field, its unit, the system
or the tank — with a note that carries the working, built on the server
from the store's own gallons: "2.16 → 2.40 ppm, 100 gal", "25 mg per
gallon, 100 gal", "Loading: 40 mg per gallon, 100 gal", "… · top-up
after a 25 % water change". For the copper product it also logs the
copper READING — the "Now" value, on the same water (the building for
the system, else the tank) — unless that value is today's latest reading
there already. For the whole system "there" is the building: a reading
typed on any of its tanks is the system's reading, so it is not written
a second time (0.46.40; until then a dose from another tank's page, or
"Log this dose" on the desk, wrote it once more). Every tank of the
building shows that reading and has its copper test ticked, whichever
tank it was typed on. The day's to-do then ticks
as it always did: the dose step that names the medication, and the
copper test by the reading. A plain typed dose (no sum behind it) logs
exactly what it always logged.

At or above the target ("Nothing to add") with no amount typed, Save
logs **the reading alone** — the same action, the same water, the same
once — and the toast says "Copper 2.45 logged · Building 600, whole
system · nothing to add"; the sheet says so before Save.

A copper level is a number up to 99, as on the Copper screen: a "Now" or
"Bring it to" above that is refused and nothing is written. A "Bring it
to" of twice the copper target or more (24 typed for 2.4) is asked about
first — "… is far above the copper target (2.50). If that is right, save
again." — and written when it is saved again as it stands.

**Twice is said — and never written by accident.** The sheet and a dose phrase's preview
show the medication's latest dose logged in that water today
(`Dose::doses_today()`: a dose for the whole system counts in the system
and in each tank of it, a dose in one tank in the system and in that
tank), so a second person at the same tank — or a page reopened after a
Save — sees it before adding more. For the copper product "Now" is
today's reading; when the dose went in after that reading the water
holds more than "Now" says: "Now" is left empty, the note asks for a new
reading first, and the same sum is not offered a second time. A second
dose on purpose is still one Save — but because a dose has no Undo button, one
Save is one log: the page sends one request at a time (a second tap on
Save while the first is under way does nothing), and the sheet and the
preview post the time of the latest dose of that medication they knew of
(`seen`). When a newer one is in that water — a second phone, a Save
sent again after a reply that never arrived — the server writes nothing,
says "Copper Power 16.6 ml was logged in this water at 09:20, after this
sheet was opened. Check it — saving again logs another dose." and hands
the page the screen as it is now; the sheet stays open, shows that dose,
and saving again from it goes through.

**Afterwards** the working is in the log's own note, so everything that
shows or lists a dose shows it: the Events tab line, the Board's "last
dose", and any export that carries the tank log's note.

**The desk shares it** (0.46.38): the To do tab's words for a dose to a
level are `Dose::level_line()` over the same `defaults()` and `plan()`,
its reading box runs the Copper screen's write (`Front_Desk::log_copper()`)
and its **Log this dose** runs the Save (`Front_Desk::save_dose()`) — the
sum is still written twice only, here and in `js/dose-math.js`.

## Temporary tanks

"I need something that I can set up a Temp tank for hospital tanks and
such. They will be something I need to set up for all sorts of reasons.
Sometimes they are clean, sometimes they are for QT fish that just need
help." A **slot** (TEMP 1 · 901 …) is a place with a laminated label; a
**setup** is what stands in it for now. The label always opens whatever
is set up in that slot — and "Nothing is set up here — Set up" when it
is free.

**Setting one up** — Board → *Set up a temporary tank*, the phone's tank
picker, or a free slot's own label (that slot, no picker):

- the **slot** — the first free one unless another is picked;
- a **name** and a **note** (both optional);
- **What is it for?** — the words the treatment schedules carry as
  choices, plus *Something else* (free text). It is stored as the
  setup's purpose and leads to the treatment (below);
- the **kind**, asked and never assumed: **Quarantine** (for fish still
  in quarantine or under treatment) or **Clean** (for fish that are
  already cleared). It is fixed for the life of the setup — take it down
  and set it up again to change it — because every move remembers the
  setup it went into or came out of;
- the **gallons** (blank = not known; the Dose sheet then has no
  suggestion);
- the **treatment** and its **start date** (today by default; from a
  year back to 60 days ahead — a tank can be prepared before it starts).

**What it is for → the treatment.** Every schedule template has a
**Used for** field (Settings → Treatment schedules): short words, commas
between — "bacterial infection". Only **Trifecta** comes with one
(*bacterial infection*: it is the antibiotics schedule); the others are
left empty for the owner to fill, and nothing is ever guessed. Choosing
a word offers the template(s) carrying it first — whatever its case —
and picks the first; a word no template carries offers none and says so
("No schedule is marked "fin rot" yet"); any template, or **No
treatment, just watching** (the daily feeding alone), can be chosen
directly. Whatever is picked is shown **before anything is saved**:
each step with the days it falls on and the medication it names. The
words live in their own option (`fishotel_cleanroom_template_tags`),
are saved with the template's steps, follow a rename and go with a
delete; a word that was removed stays removed.

**Its own schedule.** The chosen template's steps are **copied** into
the setup. From then on the two are separate lists: the tank's steps can
be changed for this tank alone — on the phone step by step (−1 day /
+1 day, Remove, Add a step), on the Board as a small table — without
touching the template, and a later edit of the template never changes a
tank that is already running. A step whose day is a rule (0.46.41) falls
on the tank's own treatment start's day. A step's "where" does not apply: the tank
is its own place. A step's name is kept as plain text (tags dropped, a
"<" as typed — "Keep salinity < 1.015" — so the tick the page posts
finds it again).

**One setup, several screens.** An edit, a schedule change and a take
down always name the setup they are about (`setup_id`) — never "whatever
stands in this slot now" — and an edit or a schedule change also carries
a token of the setup as the page showed it (`seen`, a hash of its
fields and steps). A page loaded before the slot changed hands, or
before the same setup was changed on another screen, is told to reload
and writes nothing: the Board's old Schedule panel cannot land on the
next tank, and a stale "Remove" cannot take the step that now stands at
that place.

**Its own clock.** A temporary tank's to-do comes from its own steps and
counts days from **its treatment start date** (day 1) — not from a
fish's check-in and not from a building. A treatment that has not
started yet shows "starts <date>" and nothing due. The treatment runs
whether or not the fish have been moved in yet; the feeding is listed
only while fish are in it. The start date, the name, the purpose, the
gallons and the note can be edited while it runs (*Edit…* on the Board).
A fish's own quarantine day, check-in, cleared and sale dates are
untouched by sitting in a temporary tank: the Board's card shows "QT day
8" beside the tank's "day 3".

**Its own water.** Readings, doses and ticks on a temporary tank are
that tank's alone: a copper reading there says nothing about another
tank, a dose is "this tank only" with the setup's gallons, and nothing
logged on a building reaches a slot.

**The rules for fish** are in *How … runs the room* above: a quarantine
temporary tank behaves as a Spa tank, a clean one as a Clean Room tank.
What a slot *was* when a group moved is kept on the move itself
(`from_setup_id` / `to_setup_id` → that setup's kind), so the same slot
can be quarantine this month and clean the next without rewriting
anybody's cleared date.

**Taking it down.** When the tank is empty, *Take down* closes the setup
and frees the slot. With fish in it, it is refused and the screen says
to move them out first. The setup is kept in the **History** (Board →
Temporary → History; *Log* on a running one): its name, purpose, kind,
gallons, who set it up and took it down and when, **the treatment as it
was run** — every step with the days it was ticked on (by a tick, by a
dose naming its medication, by a copper reading) —, the doses and the
copper readings with the day of the tank's own clock, the tank notes,
every tick, and the **groups that passed through** (in, out, and where
to). The next setup in that slot starts clean: the old setup's to-do,
doses and readings never show on the new one — every log entry on a
slot carries the id of the setup that stood there.

**What was taken down is history.** A setup comes down empty and stays
that way: a group that closed in it (all lost, all shipped) cannot come
back to life in that slot afterwards — the undo of the loss, or a Count
above zero, is refused whether the slot is free or the next setup
stands in it ("… has since been taken down … record the fish as a new
arrival instead") — and a move out of (or into) a setup that was taken
down can no longer be undone: the undo would put the group into
whatever is set up there now, and could clear it. While the setup
stands, both work as anywhere. The Temporary building itself cannot be
set to *offline* or *coming soon* while a tank in it is running.

## Fish already here

"I already have a bunch of fish in the clean rooms … I have had some of
these fish for a long time … it would be really nice to know that they
are there in the system. I think we need a way to override all of these
steps and simply add a fish into a tank if need be. As the fish gets
added you could ask the questions of arrival and such. Location and I
can fill it in if I know it. Otherwise it gets marked as Unknown."

**Where.** On the phone, every tank screen — Spa, Clean Room and a
temporary tank that is set up — has **+ Add fish already here** under
the bar's six buttons; Arrival keeps its rules for new fish. On the
Board, the Stays tab has the same as a small form (*Add fish already
here*). Both run one act, `existing` (`Front_Desk::perform()`; the
Board's `fishotel_cleanroom_existing` hands it the tank it names), so the
answers mean the same wherever they are given.

**The questions** (`Front_Desk::existing_answers()`, pure) — each one is
**Unknown** until it is answered, and Unknown is a state of its own,
never a guessed date:

| | In a clean tank (Clean Room, clean temporary tank) | In a Spa tank or a quarantine temporary tank |
|---|---|---|
| *Arrived on* | Unknown, or a date | Unknown, or a date |
| *Cleared on* | Unknown (the fish counts as cleared), or a date — "not cleared yet" is refused | **Not cleared yet** (the default), or a date — Unknown is refused |
| *Where it came from* | Unknown, or a supplier and an origin | the same |

A date is from 2000-01-01 (`Replay::SALE_DATE_MIN`: a typed "26" is not
the year 0026) up to today, and a cleared date is not before a known
arrival. A free slot, an offline tank and a tank that is not in the
layout take nothing.

**What is written.** One stay, straight into the tank — no Spa step —
with the source **`existing`** (on the stay and on its events, so every
report can tell these fish apart), the fish, its size, its product when
one was picked, the supplier, and the origin as the stay's note
("Origin: …"); it belongs to no fish order. Then an `arrival` of the
count — dated on the arrival date when it is known (the check-in then
comes from it like any other), else written now with the note
`arrived:unknown`, which the Replay reads as "no check-in date" — and,
for a group that is cleared, a `clear` carrying the date
(`cleared:YYYY-MM-DD`) or `cleared:unknown`. The toast says what is
known ("… added to Tank 121 (already here) · arrived: unknown · cleared:
unknown") and its **Undo** takes the whole addition back, like an
Arrival's.

**Unknown dates everywhere.** The stay's check-in and cleared dates stay
empty (`fh_stays.checkin_date` / `cleared_date` NULL; a stay cleared on
an unknown date is stored `cleared` without a date and reads
`cleared_unknown`). The phone, the Board and the Stays tab say
"arrived: unknown" / "cleared: unknown" and "day ?" — no day number,
no suggested sale date. Filling a date in later is the usual Dates sheet
on the phone (check-in date, cleared date) or *Edit* / *Cleared…* on the
Stays tab, and from then on the stay behaves exactly as any other.

- The **replay, moves, splits, losses, shipped, recounts and undo** all
  work with empty dates: a split's sister is as unknown as the original
  (its arrival noted `arrived:unknown`, its clear `cleared:unknown`, its
  source `existing`); a group cleared on an unknown date that goes to a
  hospital tank and back is never "cleared today"; one whose clearing is
  unset by hand is cleared by its next move out of the Spa as any group
  is; the undo of a `checkin:` note takes it back to unknown. The undo of
  "Not cleared" writes back what the group held just before — its
  cleared date, or `cleared:unknown` — so a tap by mistake never forces a
  made-up date (`Replay::compensating()`). On the phone's Dates sheet an
  empty cleared box on a group cleared on an unknown date asks for the
  date instead of unsetting it; the *Not cleared* chip is the deliberate
  way.
- **Sale dates** need no check-in: a group's own date or its batch's
  works as always; there is simply no "suggested" date.
- **The To do list.** A Spa group with an unknown check-in has no
  treatment day: its building's schedule still drives the building's
  list from the groups that have one (and the feeding counts every tank
  with fish), and the group itself says "treatment day unknown — set the
  arrival date" on the phone and the Stays tab.
- **Stats** (*By year*) count these fish in a card of their own — *Fish
  already here (added by hand)*: the groups and fish added, what is
  alive now, shipped and lost (a split half counted once — known by its
  first arrival, "split from #…", never by the notes Edit can change —
  an addition that was undone not at all), how many groups in tanks have no arrival
  or no cleared date — and say how many were **left out** of everything
  that needs a date or a batch: the yearly figures, survival per batch,
  landed cost and days in QT (`Stats::existing_stock()`). They belong to
  no fish order, so the order-based figures never saw them. A group tied
  to its fish order since (`Tie`) counts with that order and is only
  named on the card ("2 groups (11 fish) … are tied to their fish orders
  now"): never counted twice.
- **The fish page** reads null for a date nobody knows, never "unknown"
  (see *What the fish page will read*). Nothing for customers changes:
  the theme does not read these facts yet.
- History says "2 added as already here in Tank 121 (Received day
  unknown)" and "Finished QT (day not recorded)" (a split half's arrival reads as
  any split half's: "1 arrived in Tank 121 (Received day unknown)"); the exports leave the dates
  and the day empty, with the source `existing`.

## To do — one list for the day, by water system

"There isn't really single tanks except the hospital tanks … Everything
else are systems when it comes to medication and such, as they are all
connected." The **To do** tab of the Board, and the same list on the
phone (*Today* on the tank picker).

- **One block per quarantine building** — the whole shared system: its
  name, gallons, schedule and the day(s) its groups are on — with fish
  or without (an empty system says "nothing is due"); then **one block
  per temporary tank** that is set up, marked *Temporary*, with its
  kind, purpose, gallons, schedule and own day; then any Clean Room
  building that has something due (the feeding). A building that is
  *coming soon* or *offline* has no block — unless fish are in it all
  the same: then it is listed like any other, so the list and its
  tanks' own screens never disagree.
- In a building's block **every due dose, test and water change appears
  once for the system**, never once per tank: worked out from the groups
  in that building with the same rules as a tank's own to-do, one pass
  per distinct day. When the groups are on different days and that makes
  different steps due, each step is listed once and says whose it is
  ("for the day 2 group").
- **Fish waiting for their QT start** (0.46.36) are fed and have no day
  in the block: one line says so — "Waiting to start QT: … — QT starts
  Mon 12-14-26. Fed; nothing is dosed for them yet." with **Start QT
  today** — and on the day itself "QT starts today: …" (see *Start QT
  late*). Neither is ticked or counted.
- **It is ticked once for the whole system.** A step is done when the
  day's log of the building — the entries on the building itself and on
  any of its tanks — holds a tick of it (here, or on any tank's own
  screen), a dose naming the same medication, or, for the copper test, a
  copper reading taken on any tank of the building. Each tank's own
  screen and the Board then show it ticked too: one truth, wherever it
  is ticked. A temporary tank is its own water — its lines are its own.
- **A step that names several medications** ("Metronidazole + Kanamycin
  + Furan-2" — one part per "+") is not done by a dose of one of them:
  it is done when it is ticked by hand, or when each part has a dose
  logged today (by the medication list, else by its name as typed). Its
  line names no single medication and says whose a suggestion is
  ("Metronidazole: suggested 0.25 g for 10 gal"). The same holds on a
  tank's own screen and for a building running such a schedule.
- **The feeding really is per tank**, so it collapses to one line —
  "Feed — 7 tanks with fish" (and "· 3 left") — that opens to the tanks
  and can be ticked all at once (*All fed*) or tank by tank.
- **Each line says** the step, the medication and the dose it names when
  it names one — a rate in the label is worked out for the water it goes
  into ("40 mg/gal = 8.2 g for 205 gal"); a medication with a rate on
  the Dose sheet gets that suggestion, worded as one ("suggested 5.1 g
  for 205 gal"); never a number the step and the sheet do not already
  give — and the step's note. The amount and its unit come from the one
  function the Dose sheet's own sum runs through (`Dose::step_dose()`:
  `step_rate()` + `plan()`), so the line and the sheet cannot differ: a
  rate in any unit the sheet reads ("1 ml per 10 gal"), milligrams below
  a tenth of a gram ("80 mg").
- **A dose to a level at the desk** (0.46.38; the phone's list is
  unchanged). A medication dosed to a level — Copper Power, "Copper Power
  to 2.0" — needs today's reading, so its line used to name the
  medication and no amount. On the desk's To do the line now says what
  the phone's Dose sheet would say for that water, medication and step
  (`Dose::level_line()`: `defaults()` + `plan()`, never a sum of its own;
  the level the step names, else the sheet's target):
  "now 1.76 → 2.00: add 34 ml for 205 gal" (today's latest reading,
  nothing of it dosed since); "now 2.10: at 2.00 or above, nothing to
  add"; "test first: each 0.1
  below 2.00 takes 14.2 ml for 205 gal" (no reading today: `plan()` with
  Now = the level − 0.1, so the rounding is the sheet's). Without the
  water's gallons, a rate per 1.0, or for a retired medication, the line
  is what it was. Levels read as the sheet writes them (2.00), amounts
  too (34 ml), the time on the sheet's clock. A DONE line says what
  happened and no more (`Admin_Temp::done_words()`): the latest dose of
  it logged in that water today, "dosed 34 ml at 16:54"; else a tick of
  the line with Done (a row with no amount — a tick is not a dose),
  "ticked done at 16:54, no dose logged". No "now … add …" or "test
  first" on a done line, also when a newer reading shows more to add
  (the reading row shows that reading). The phone's Dose sheet is
  unchanged.
- **A copper reading, any day** (0.46.38). Under the heading of a block
  whose water takes a reading — its schedule (a temporary tank's own)
  names a medication dosed to a level on any of its days, in its area,
  or a reading was logged in that water in the last 14 days — a row
  "Copper reading: [ ] **Log reading**" with "last 1.76 on 12-15-26 at
  08:02" (or "no reading yet") beside it. It is also there on a day
  nothing is due: a test on an off day goes in here. The phone's own
  write runs it (`Front_Desk::log_copper()`: a number from 0 to 99, else
  "How much? A reading like 2.4."): on the building for a system (every
  tank of it reads it; the copper test is ticked by it), on the tank for
  a temporary tank, marked as entered at the desk. It is kept in the
  tank log with every other reading (History → Tank log, each tank's
  screen, the Board's "Cu 2.4").
  Open only on a day a reading is owed (0.46.39.1; the owner: an open box
  on a day with no test reads as "it needs a reading"): a copper test is
  on that water's list today (ticked or not), its copper chip is raised,
  its fish are held for "QT has not started", or an open red line of that
  water is about copper (a missed copper test or copper dose, or the hold),
  or an open dose to a level on that water's list says "test first" or
  "test again" (its Log this dose needs today's reading — day 1's copper
  dose that starts the QT is one) — `Admin_Temp::reading_owed()`. On every other day the same row sits
  in a closed box under the quiet line "Log a copper reading"; clicked
  (or Enter on it), it opens to the same row and "No copper test is due
  today." It needs no script. After a reading logged from it, the answer
  is shown beside it as before and the box is open on that one load.
  Nothing stored changes. On the owner's schedule (Copper test, Day 2,
  Every 4, Until 15) the row is open on days 2, 6, 10 and 14, and on day
  1 until the copper dose is logged. The phone
  is unchanged: its reading is already one tap away (the Copper button
  and the Cu chip on a tank's screen open the Copper screen), and its day
  list has no reading row.
- **Log this dose** (0.46.38), beside Done on a line with an amount to
  add: it saves what the phone's Dose sheet Save saves for that water,
  medication, step and reading (`Front_Desk::save_dose()`, the body of the
  phone's dose act): the dose with its working as the note ("Copper Power
  34 ml · 1.76 → 2.00 ppm, 205 gal"), the step ticked by it, and the same
  refusal when a dose of it was logged in that water after the page was
  drawn. The server works the amount out again from the stored reading
  (`Admin_Temp::desk_dose()`); the page sends the step, what it knew
  (`seen`) and what its line showed (`shown_dose`, `shown_now`,
  `shown_target`, `shown_gallons` — `Admin_Temp::shown_fields()`), which
  are only compared, never logged. When the answer differs — a reading
  came in (the phone, another tab), the gallons, the rate or the
  schedule changed since the page was drawn — nothing is written and the
  answer says what changed: "The reading is now 1.90 (logged at 10:02),
  so the amount is 14.2 ml, not the 34 ml this page showed. Check it and
  press again." ("The water is now 180 gal, …", "The rate of Copper
  Power was changed, …", "The schedule now says Copper Power to 2.2,
  …"); a post without them (a page drawn before) gets "This page is out
  of date. It was reloaded: check the amount and press again."; either
  way the page reloads on the new line. Refused with nothing to add, no
  reading today, or a step that is not due there. **Done** stays and
  only ticks.
- **The answer after the reload** (0.46.38). The page reloads after Log
  reading, Log this dose and a refusal that says the line is out of
  date; the answer is kept for the next page (`Admin_Workbook::flash()`
  with the place, `flash_at()`: "b5" for a building, "t901" for a
  temporary tank) and shown once at the top of To do and beside that
  water's reading row, in the notice style (green done, yellow refused),
  read out (role status / alert). A refusal that does not reload (a
  reading "abc") shows at once at the top and beside the block.
- **The amount on a dose line** (0.46.40; the owner: he doses some
  medications stronger on purpose). Every OPEN dose line of a medication
  dosed per gallon has a small row in the look of the copper reading row:
  "Amount: [ 5.1 ] g **Log dose**", the box filled with the line's own
  suggestion for that water (`Admin_Temp::amount_line()`, from
  `Dose::step_dose()`), the suggestion still on the line. A line of several
  medications has one box per medication whose amount the code can tell and
  one button. A dose to a level (Copper Power) keeps its own "Log this
  dose"; tests, water changes and the feeding have none.
  **Log dose** (`Admin_Temp::desk_amount()`, act `todo_amount`) writes the
  row the phone's Dose sheet writes for that medication, water, rate and
  amount — it runs the sheet's own Save (`Front_Desk::save_dose()`) — so the
  missed steps, "dose N of M", the next due day, the Board and History read
  it as a dose logged on the phone. The line is then done: "dosed 7 g at
  16:54". Several medications are all written or none (one database
  transaction); one with no box is ticked with the line. **Done** is as it
  was: with the box not changed it ticks; with another amount in the box it
  logs that amount.
  An amount of MORE than 1.5 times the suggestion
  (`Admin_Temp::SLIP_OVER`), or a third of it or less, is asked about once:
  "That is 1.8 times the suggested 5.1 g. Press Log dose again if it is
  right." Exactly 1.5 times, and anything between, goes straight through.
  Compared with the sum before it is rounded for the box (5.125 g, not 5.1).
  The phone's Dose sheet and voice ask nothing of the kind: they are as
  they were. Nothing is written when the line was ticked or dosed since the
  page was drawn, when the suggestion changed (the gallons, the rate) or
  when the step is not due: the answer says so ("Metronidazole 7 g was
  logged in this water at 09:00, after this page was opened. Nothing was
  logged now.") and the page reloads. The answer stands on its line at full
  strength, though a done line is faded. A press that is refused takes the
  answer of the press before off the page.
- **At the top**: how many things are left ("8 things left to do of
  11"), "All done" when it is, and the copper flags, worded as the tank
  screen flags them: a last reading below the floor ("Building 500 · Cu
  2.1 — below the floor"), a copper test still due ("… copper reading
  due today — last one 2.4, 26 h ago", yellow), and "overdue" (red) only
  when an earlier test day went by with no reading on it or since
  (0.46.43, `Todo::copper_late()`): with a test every 4 days the last
  reading is always 4 days old on a test day, and nothing is late. In
  a building the missed steps say which day — one ticked or answered is
  not — and the schedule does in any other water: in a temporary tank a
  test ticked Done with no number still counts as not read. With two QT
  starts in one building, one of them on the Not checked list, only the
  days of the other are read. The
  Today page and the phone's first line count only the low and overdue
  ones as "copper warnings". Only a block with a copper test
  on its list today can be flagged: a hospital tank on antibiotics is
  not "low" for having no copper.
- **A Clean Room system is not fed on the day its fish ship** — see
  the next part.

### No feeding on a ship day

"I (personally) only feed on days that we do not ship as we do not feed
fish during the day if they are going in the bag, to pre-empty their
stomachs as much as we can." And which tanks: "Only the Clean room — and
really just the system that the fish is in. The whole system is tied
together so I can't just skip a tank."

So on a day a customer's fish go out the door, **Feed is left off the
to-do of the Clean Room building those fish are in**, and the reason
stands where Feed would be:

> Clean Room 2 — no feeding today. 3 fish ship from this system: 2 ×
> Yellow Tang (tank 121, #1234), 1 × Flame Angel (tank 118, #1240).

- **Which orders go out today.** The order's delivery date (the
  `_fishotel_shipping_date` the Batch Manager's checkout stores) is
  **tomorrow** in the site's day — a box ships the day before it arrives,
  the Batch Manager's own rule — and the order is *processing*, *on
  hold*, a combined box (*fulfillment*) or already *shipped*. Shipped is
  there on purpose: ShipTracker turns an order to it the moment tracking
  is saved, and the fast lasts **the whole site day** — Feed does not
  come back in the evening once the boxes have left. A combined box is
  read through the orders in it (not by its own copied lines — those
  only when none of its orders can be read; a cancelled, refunded or
  failed one in it ships nothing), and an order folded into a box
  follows the box's date.
- **A local pickup goes out on its pickup day (0.46.26).** The Batch
  Manager (10.39) keeps a pickup's day in `_fishotel_pickup_date` and
  gives it no delivery date; the customer comes to the shop that day, so
  its fish are bagged — and their system goes without — **on the pickup
  day itself**, not the day before. Every order head says which day its
  fish leave (`leaves`: a pickup's day, else the day before the delivery
  date; `Feeding::leaves()`). A pickup counts while *processing* or *on
  hold*, and also once *completed*: **Collected** completes it during the
  day, and Feed does not come back for the afternoon. Its fish are on
  that day's *Pull today* list, the list names it — "2 × Yellow Tang
  (tank 121, #5012, local pickup)" — and the Today words read "(pickup
  day)", or "(ship day and pickup day)" when boxes leave too. Who is a
  pickup is asked of one root reader, `\FisHotel\Misc\Pickup` (the
  Batch Manager's marker `_fishotel_pickup`; a bare WooCommerce *Local
  pickup* shipping line only when Batch 10.39 says so, with its pickup
  switch on). The pickups of the day are one more
  query, asked only once the Batch Manager writes pickup days (before
  10.39 the shop is asked exactly as before). A day with no pickup reads
  and says exactly what it did. A tank group taken out for a pickup is
  dated "now", not the day before (it has no delivery date).
- **Which lines are fish.** A product in a fish category (the list the
  Ship Day page and the Today page use: `quarantined-fish`, `inverts`,
  filter `fishotel_ship_day_fish_categories`) or a fish line out of an
  invoice, in any of its shapes; refunds are taken off; a line the theme
  marks "not available" and an invoice's "Adjustment" are no fish.
- **Inverts need not be found.** A product that is in no fish category
  but `inverts` (`Feeding::LOOSE_CATEGORIES`, filter
  `fishotel_cleanroom_loose_categories`) makes the system it is logged
  in go without, like a fish; one that is in no clean tank on the site
  changes nothing — snails and shrimp are often in no tank on the site
  at all, and a ship day with a snail in the box would otherwise stop
  the feeding of every clean system, for ever. A fish is never loose.
- **Which water a fish is in** — the ladder `Sold_Line::stays()`,
  strongest first: the tank group the Invoices section tied the line to;
  else the open groups of the same shop product and the same size (when
  none has that size, the ones whose size nobody wrote down); else the
  groups whose species is, word for word, the line's name, and the size.
  Every group that fits counts: the same fish in two clean systems makes
  **both** fast. Neither counts that fish as surely its own: each says
  "1 fish ships from this system **and 2 more may**" (or "2 fish **may**
  ship from this system") and the fish names the other one — "2 × Yellow
  Tang (tank 121, **also in Clean Room 3**, #1234)". The day's total
  counts each fish once.
- **A clean tank answers before a quarantine one.** By product or by
  name the site only guesses, and a fish for sale is in a clean tank:
  the ladder is asked over the groups in clean water first, so a Spa
  group that fits better (the arrival, logged with its product and
  size) does not hide the group in the clean tank (logged by name).
- **The Spa is fed as always** — it never goes without. A fish the
  Invoices section tied to a quarantine group is found there and
  changes nothing.
- **A shipping fish in no CLEAN tank the site knows → no Clean Room
  system is fed today**, and the To do tab and the Board say which fish:

  > No feeding in the Clean Room systems today — 4 fish ship and the
  > site doesn't know their tank: 2 × Blue Tang (#1250), 2 × Royal
  > Gramma (#1251).

  That is a fish in no tank at all, and also one the site only guesses
  into a quarantine tank: fish that ship come out of clean tanks, so
  its clean tank is simply not logged yet (the group was moved by hand
  and not on the site). The sentence then names where the site has it:
  "1 × Firefish (#1280, on the site only in quarantine tank 512)".
  Not feeding a fish that is about to be bagged matters more than a
  missed feed, and it is what is done by hand today. The rule narrows by
  itself, and the line under the sentence says how — in this order, so
  that no fish is counted twice: a fish that is already on the site
  under another name (the supplier's spelling) or still in a quarantine
  tank is corrected or moved (*Identify…*, *Correct the fish…*, *Move*);
  only a fish that is nowhere is added to the tank it is in (*Add fish
  already here*). Then only that system goes without. A long list is
  cut after four fish, and says how many FISH it left out ("and 12 more
  fish"), so the sentence adds up to the number it opened with. It says
  "systems", not "tanks": a clean temporary tank is still fed (below).
- **Bagging a fish does not lose it.** A group whose last fish is
  logged as shipped (or lost) today is closed, and would no longer be
  found; the groups closed today are therefore asked too — the system
  goes on fasting and the fish is not suddenly one "the site doesn't
  know".
- **Temporary tanks.** A *clean* temporary tank goes without only when
  a shipping fish was found in it — it is its own water. Otherwise the
  temporary tanks are left as they are, also on a day a fish cannot be
  found.
- **The reason is never a thing to do.** It cannot be ticked and is in
  neither count ("2 things left to do of 2"). A fasting system with
  nothing else due still has its block, for the reason.
- **Fed before the order came in.** A feed that was already ticked
  stays as it is and reads "Fed at 7:40, before order #1251 came in."
  (the first order placed after the feed; "Fed at 7:40." when none was).
- **Everywhere the same**: the To do tab and the Board card of the
  system; the phone — the day's list, and on a tank of that system the
  Today strip ("Today · no feeding", opened: "No feeding today — fish
  ship from here."); the Today page and the dashboard widget ("Tanks: 2
  things to do · no feeding in Clean Room 2 (ship day)" — said also on a
  day nothing else is due).
- **One tick**, Settings → Numbers: *Don't feed a clean system on a day
  its fish ship*, on by default. Off: every tank has its Feed and the
  shop is not asked. Without the Batch Manager no order has a ship day:
  the rule is simply off and the tick says why.
- **Cost.** What the shop said is kept for five minutes (the transient
  `fishotel_cleanroom_ship_lines`) and dropped whenever an order changes
  — the three order hooks the Today section listens to
  (`woocommerce_order_status_changed`, `woocommerce_update_order`,
  `woocommerce_order_note_added`), `woocommerce_new_order`, an order
  trashed, restored or deleted (`trashed_post`, `untrashed_post`,
  `deleted_post`, and the orders tables' `woocommerce_trash_order`,
  `woocommerce_untrash_order`, `woocommerce_delete_order`) and a line's
  status written straight onto the order item (`_fishotel_line_status`
  — no other item meta) — so a new order takes Feed off on the next page
  load and a cancelled or trashed one brings it back. A miss is one order query for tomorrow's delivery date plus
  the lines of that day's orders; nothing per tank; on a day fish ship,
  one more read of the stays closed lately. Nothing on the storefront,
  no cron, no table, no column.

How it is built: `class-feeding.php` is the rule, pure (the orders going
out, their fish, the waters, the words); `class-sold-line.php` is the
ladder, pure — **the one place that answers "which tank group does this
order line come out of"**, asked again when a sold fish is reserved in
its tank, listed to pull, or taken out of its tank once shipped (see
*Ready, Reserved, Shipped*); a line reserved in its group is found
there first. It answers over the groups it is
given: `Feeding::plan()` gives it the groups in clean water first and
all of them only for the Invoices section's own link; `class-ship-lines.php` reads the
shop, and asks the readers the plugin already has rather than being a
third one: the Weather section's order query
(`Checker::open_orders()`, what the Today page runs), the Lost Fish
section's `Orders::lines()` (refunds netted, the "Adjustment" dropped,
an invoice kept as one line split into its fish, the Invoices link
added) and the Today section's `Collector::fish_categories()`. Those
three sections may be switched off: their six class files are then
loaded here, on a cache miss only — files that hook nothing and run
nothing at load. `Store::room()` works the fasting set out once and
hands it to `assemble_room()`, so the Board, the To do tab, the phone
and the count other sections read cannot disagree.

Not read: an invoice bought before theme 1.25 and kept as one line with
no snapshot of its fish (its fish are only in the product's description)
— unless the Invoices section, switched on, lists them.

### What other sections read

```php
if ( function_exists( 'fishotel_cleanroom_todo' ) ) {
	$todo = fishotel_cleanroom_todo();
}
// or, always safe:
$todo = apply_filters( 'fishotel_cleanroom_todo', null );
```

Both answer `null` while the Clean Room section is switched off — the
function is defined whenever the Misc plugin is active, but answers
nothing and runs no query then; the filter has no callback — or its
tables do not exist; otherwise
`{ left, total, all_done, flags, text, url, fast }` — the lines still
open and in all, whether something was due and nothing is left, the
number of copper flags, one sentence ("Tanks: 3 things to do" / "Tanks:
all done" / "Tanks: nothing due today"), the To do tab's URL and, on a
day a clean system is not fed because its fish ship, a few words saying
so ("no feeding in Clean Room 2 (ship day)", else '' — those feeds are
in neither number). Asking reads the room (the queries the Board runs),
so ask where the answer is shown; the two hooks themselves cost nothing
on a request that never asks.

The **Today** section shows it: the Clean Room hooks that section's
`fishotel_today_lines` filter and adds one line — `{ key:
'clean-room-todo', text, detail ("2 copper flags", "no feeding in Clean
Room 2 (ship day)", or both), url, count, tone ('todo' / 'done' /
'bad') }` — for a user with `manage_woocommerce`, on a day with
something due, or on which a clean system goes without food. With the
Today section off nobody asks; with the Clean Room off there is no line.

## A step's day by a rule (0.46.41)

The owner: "the first treatment to happen the first Wednesday after QT
starts, then chain a second dose 6 days later. That way we always make
sure it doesn't line up with any weekend." In a schedule (Settings →
Treatment schedules, or a temporary tank's own copy) a step's Day is given
in one of three ways:

- a **day number**, as ever;
- **First [Wednesday] after QT start** — any of the seven weekdays. AFTER
  means after: a QT that starts on a Wednesday has its first Wednesday 7
  days later, on day 8, never on day 1. So it is always day 2 to 8;
- **[6] days after [a step above it]** — a whole number from 1 up, counted
  from the day that step falls on (its first day, when it repeats). A
  chain may follow a chain.

Wednesday and then 6 days later is the Tuesday after: day 2 to 8 and day 8
to 14, whatever day QT starts, so both fit the 14 day schedules. "Every"
goes on from the day the step falls on; "Until" of such a step is how many
days in all ("Every 1, Until 3": that day and the two after it), and both
may be left empty. When a step goes from a rule to a day number or back,
the page writes Until as the same stretch: day 8 with 3 days in all is
Until 10. "days in all" stands under Until only when the step repeats.
Under the table one line says what it means for a QT start on each day of
the week, worked out by the server as the rows stand, before anything is
saved. On a temporary tank the line says the days in that tank ("In this
tank: …"). What Save answered stands under its button until the next change,
on a tank too; after a refusal no days stand there.

**One place turns a rule into a day**: `Protocol::resolve( $steps,
$start )` (pure) gives ordinary steps with day numbers for one QT start;
everything else reads day numbers as before. Every group is read on its own
QT start, so two groups in one water have different days; a temporary tank
on its own treatment start; a group whose QT has not started has no such
day at all. Where a schedule itself is shown (the set-up sheet of a
temporary tank) the rule is written out; where a tank's days are shown,
the day and the rule. A temporary tank counts from its treatment start and
says that: "day 8 · first Wednesday after treatment start".

**The plan is only where a run starts.** The second dose follows the real
first dose by the run rule in force ("Medication runs", below): given a day
late, the second is due 6 days after the day it was given (7 still fine);
later than 7 days, the next dose is a new first dose. A dose moved like
that can fall on a weekend: the rule sets the plan, not the moved run.
The bath and move day waits as many days as the run is late, as ever, also
when the second dose still comes well before it.

**Changing a schedule to a rule** is a change like any other (Missed steps
in quarantine, below): the days before it keep the schedule they had, a day
already gone is never asked, and for a group that is checked for missed
steps the second dose stays 6 days after the first one it had. It is judged
per group on the days it comes to (`Missed::option_on()`): for a group whose
days are the same before and after — "day 8 / day 14" changed to the first
Wednesday and 6 days after it, QT started on a Wednesday — there is no
change at all. A group on another QT start moves to its new days: when its
Wednesday is already gone and it has had no dose, the next day of the
medication still to come is its first (QT start on a Friday, changed on day
7: day 12, then 6 days later).

**Change it on a day when no fish are in quarantine, when those that are
started on a Wednesday, or from the day AFTER they had both doses.** In
between, four things happen (any changed schedule does the same, plain day
numbers too):

- **No dose given yet: the bath and move day goes with a dose that comes
  later.** In the example above — QT start on a Friday, saved on day 7 —
  the doses are on day 12 and 18 and the bath on day 22 instead of 16.
- **The first dose given, the second not: the second stays on its day, and
  the bath still moves.** It counts from the second dose of the new plan.
  First dose on day 8, the rule saved on any day from 8 to 14: the second is
  on day 14, and the bath on day 21 (QT start Mon), 22 (Tue), 17 (Thu), 18
  (Fri), 19 (Sat) or 20 (Sun) instead of 16. Saved on day 15 or later it
  stays on day 16.
- **A group on the list "Not checked for missed steps"** (it was moved
  between buildings, or came into a building where a quarantine was already
  running) has no run that keeps the two doses apart: it goes by the new
  days alone. First dose on day 8 and the rule saved that day: the second is
  asked on day 9 (QT start Mon), 10 (Sun), 11 (Sat), 12 (Fri) or 13 (Thu),
  and never for a QT start on Tuesday. The saved message says it when there
  is such a group. Count its days by hand, 6 days from the first dose.
- **Saved ON the Wednesday it falls on**, the first dose is asked the next
  day, not that day (it was not on that morning's To do): QT start on a
  Friday, saved on day 6, is day 7 and day 13, the bath a day later. Given
  and logged that Wednesday all the same, the second is on its Tuesday and
  the bath stays. The saved message says it. Saved a day earlier, nothing of
  this happens.

**Two batches in one building go by their own days**, as they always did,
but with a weekday the days now meet: when the second batch starts QT on one
of the days from the first batch's first dose to its second (2 to 8 days
later when the first one started on a Monday), To do asks the first batch's
second dose on Tuesday and the second batch's first dose on Wednesday — two
days running in the same water. For batches a week apart that is the normal
case. The rule does not hold one back for the other.

**Saving.** A step that follows another is saved by that step's name: a
followed step renamed in the same save keeps its chain. A save is refused
in words, with nothing written and everything typed still there, when the
followed step was removed, is not above the step, has a name two steps
above have, or when the day could fall after day 120. On a temporary tank
a step with a rule moved by hand (−1 / +1 day) becomes an ordinary day
number, every step that follows it moves with it, and Remove leaves the one
that followed on the day it had, as a day number; the answer says each,
what is new first ("Now day number 5; … 2 moves too.": the phone's line
shows its beginning, a tap the rest).
A template's change never reaches a tank already set up.

**Stored** beside the step's ordinary keys as `rule`: `{ type: weekday,
weekday: 1–7 (Monday first), for }` or `{ type: after, days, step (the
name), for }`; `for` = the days in all of a repeat, or null. A step
without a rule has no such key and is stored byte for byte as before. The
step's `day` (and `until`) hold the latest day the rule can give: day 8
for a weekday, that + 6 for the second dose. **Rolled back to 0.46.40**,
which reads only those, the schedule is day 8 and day 14; a Save there
drops the rule. A rule that cannot be read (damaged, the followed step not
there) leaves the step on that day number. The seeds have no rule, and
Reset to the workbook's schedule takes it off.

Tests: `schedule-rule-test.php`, `schedule-rule-room-test.php`,
`schedule-rule-change-test.php`, `schedule-rule-screens-test.php`,
`schedule-rule-editor.test.js`.

## On the shelf — copper tests and medications (0.46.40)

The owner found 2 copper tests left in the box and asked for a reminder
"like my other stock stuff"; then for his medications too. One panel at
the foot of the desk's To do, **On the shelf**, one row per thing that is
counted. One set of rules for both (`Shelf`, pure); `Shelf_Need` (pure)
looks ahead; `Shelf_Book` reads and writes the one option.

**The count.** Left = the number last counted by hand + what was added
since − what was used since, worked out fresh from the tank log
(`fh_tank_logs`) every screen already writes. There is no hook on any
write path, so every path counts: the desk's Log reading, the phone's
Copper screen, voice, the Dose sheet's "Now", a missed step answered "It
was done".

- **One copper reading is one test.** The same number typed again in the
  same water within 10 minutes is the same test, also with the dot in
  another place (24, then 2.4: a slip), also over midnight. Any other number
  is another test —
  counting one too many reminds early, one too few reminds too late. The
  same water = a building and all its tanks; a temporary tank is its own.
- **One dose is one dose.** A logged amount is taken off as it is. A line
  ticked **Done** has no amount in the log, so it counts as the amount the
  line suggested at that moment. A tick and a logged amount of the same
  medication in the same water on the same day are ONE dose and the logged
  amount wins, whichever came first; two logged amounts are two doses. A
  line of several medications ticked: each at its own amount. An amount
  nobody can tell is not guessed: "1 dose with no amount — take it off by
  hand." A unit that does not convert (tsp against g) is not taken off and
  is listed as not counted.
- **A step that only says "the combo"** (`Shelf::redosed()`). Trifecta doses
  "Metronidazole + Kanamycin + Furan-2" on day 1 and again on days 3 to 15
  with "25 % water change, then the combo", which names no medication and no
  amount. Ticked, it is 1 dose with no amount for each counted medication of
  the schedule's "A + B + C" line (with no such line: of all its dose
  lines). The same for a water change that says "then" and names the
  medication. Log the amount on the Dose sheet that day, or take it off by
  hand — one of the two, not both. "Used some, not logged" settles every
  dose with no amount the panel named at that press (the item's `hand`, a log
  row id): the note is gone, the list says "taken off by hand", and the
  answer says how many it settled. One ticked on another screen since that
  page was drawn is still asked for. A new count settles them too, and
  remembers the day's ticks of such a step (`Shelf_Book::blind_ticks()`): an
  amount logged later that day is of a dose that was gone when he counted.
- **Never counted:** imported rows, a dose as a test, "Not done", anything
  from before the count, and a copper test with no number: the desk's
  "Copper test" ticked Done, or a missed one answered "Done late, on this
  day". Type the reading instead, or press "Used one, not logged". The panel
  says so.
- **How a tick's amount is kept.** In this feature's own option, by the
  log row's id (`Shelf_Book::ticked()`), fixed when it is ticked: the
  gallons or the rate changed later never change it. The log row stays the
  plain tick it always was, so no other part of the plugin can take it for
  a logged dose. While a medication is not counted nothing is kept for it.
- **"Since the count"** = entered after it (a higher row id) AND not
  stamped before it. A reading or dose answered "It was done" is stamped at
  noon of the day it was done: done before the count, the packet was gone
  when he counted, so it is not taken off again. The odd cases: a test done
  on the morning of the count's own day, before the count, but answered the
  next day is stamped noon — if he counted before noon it is taken off a
  second time; one done in the afternoon after a count at 1 PM and answered
  the next day is stamped before the count and is not taken off. Count them
  again when the number looks wrong.
- **Taken back.** A row that leaves the log gives its amount back. "Take
  back" on a missed line takes back the answer, not a dose or reading it
  logged: that row stays in the log (as it always did), and stays counted.
  The dose or reading itself is changed or removed on History (0.46.44): a
  smaller amount, a day before the count, or Remove gives the rest back.

**The panel.** Before the first count: one quiet line, "Copper tests on the
shelf: not counted yet." with a box, and "Count another medication" (every
medication of Settings → Medications that is not retired). Then per row: the
number; **Count them / Count** (sets the real number); **Add boxes** (how
many, the box size a setting, 25) or **Add** (what came in); **Used one, not
logged** / **Used some, not logged**; **I ordered more** ("ordered 12-18-26"
until something is added or a count above the level); **Remind me at**; and
a closed list of the last 20 changes and of every reading or dose since the
count, so the number can be checked by eye (a new box size stands there as
"a box holds: 50"). An amount is typed in grams or milligrams for a weight
(else in the medication's unit), up to 100000 with at most two decimals.
Never below 0: "0 left — count them again".

**What the quarantines still need.** "The quarantines running now need 6
more tests." / "… 25.5 g more." is not a rate: `Shelf_Need::look()` draws
tomorrow's To do and the day after's with the plugin's own code
(`Missed::room()`, `Todo::build()`), each day's lines taken as done, until
nothing is asked any more, and adds up what those lists ask. So a run that
moved or started over (also past the schedule's last day), a planned extra
and two batches in one water are in it as To do will show them. Not told
rather than guessed: a medication dosed to a level (Copper Power: it
depends on the reading of the day) or typed, a water whose gallons are not
known, a step that repeats with no last day, and the medications of "…,
then the combo" while such a step is still to come. The sentence is then
left out for that medication; when the part that is known is already more
than what is left, it is low all the same and the panel says "The
quarantines running now need more than that." Fish held for "QT has not started" are not in it.

**The reminder.** The copper tests are low at or below "Remind me at" (10
to start with; 0 = never); a need larger than what is left is said on the
panel but reddens nothing. A medication is low when less is left than the
quarantines need, or at or below its own "Remind me at" (blank = only the
need decides). ONE line in all (`Shelf::line()`): "Time to order: copper
tests (2 left), Metronidazole (4.1 g left). Ordered: … 12-18-26." — at the
top of the desk's To do with a link to the panel, on Tools → Today (Fish
room; `fishotel_today_lines`, key `clean-room-shelf`) and on the phone's
day list. Ordered things are in its quiet part; at 0 left they are red
again. Beside the desk's reading box and on the phone's Copper screen: "23
tests left", red at the level.

**The phone shows it, the desk changes it.** The day list has "On the
shelf" at its foot, one line per item; the buttons are only on the desk's
To do (act `todo_shelf`, the capability and nonce of the other To do acts;
every number checked on the server; a second press, or a press from an
older page, changes nothing and says so).

**Not shop stock.** It never reads or changes a shop product, its price or
its stock.

**Stored:** one option, `fishotel_cleanroom_shelf`, not autoloaded; its
shape stands at the head of `class-shelf.php`. No table, nothing written
by an update. Deleting the option puts everything back to "not counted
yet". **Read:** two small queries on the desk's To do, on each of the
phone's screens and on Today — the option, and the rows since the count (on
the `logged_at` key); while nothing is counted the option alone. The tanks,
the buildings and the day's log are the ones that screen's room was just
read from. Nowhere else, and never on the shop's pages.

### Known limits (0.46.40)

- A test used and not logged (a failed one, a customer's water) makes the
  count too high: press "Used one, not logged", or count them.
- Two real tests of one water with the same result within 10 minutes count
  as one.
- A dose ticked Done with more or less than suggested counts as suggested:
  type the amount on the line before pressing.
- While a tank runs Trifecta, what the quarantines need of its medications
  is not told: the schedule does not say how much goes in again. Set "Remind
  me at" for them. Only the words "combo", "combination" and "then <a
  medication>" are understood; any other wording of the owner's own ("water
  change, dose again") is not, and nothing is counted for it.
- "Used some, not logged" cannot know what it was for: pressed for something
  else (spilled, thrown away) while the panel names a dose with no amount, it
  settles that dose all the same, and the answer says so. Press it once more
  for the dose. And a dose taken off by hand AND logged that day comes off
  twice.
- Every press on To do draws the page again: an amount typed in another line's
  box, or in the panel, and not logged yet is lost and shows the suggestion
  again (the reading rows have always done so). Press line by line.
- After "I ordered more" the line and the panel are quiet, but the small "2
  tests left" beside the reading box stays red while the tests are at the
  level.
- A missed line of several medications answered "Done late, on this day"
  takes nothing off (one medication: the dose is logged first, so it does).
- The need knows the quarantines running now (and groups whose QT start is
  already set for a later day), not a fish order still to come.
- Two medications in one jar, or one medication in two rows of the list,
  are two counts.

## The QT runs before the count (0.46.42)

"I want to be able to still start the QT and not have the whole system
wait on me to check them in." A batch comes in, its QT start day is set on
the fish order, and the fish are counted days later. From the QT start day
the lists treat them as fish that are checked in.

**The rules, in plain words**

- **What starts it.** Save on the fish order page, when the order has
  fish not counted yet, a Received date, a QT start day (the tick **Start
  QT late** and its day; the Received day itself is fine) and a water for
  every such line: a **Tank** on the line, a **Split** plan, or a building
  ticked under **Where these fish are now**. The boxes follow the order's
  own Spa building until they are touched. Both Spa buildings may be
  ticked. Nothing is guessed: with a line that has no water, or with no
  Received date, the day is only kept for the check-in and the Save says
  what is missing. A Save that goes first for Check in received fish, Tie
  or Correct the fish starts and changes nothing.
- **From that day** each building it runs in has their steps on To do
  (desk and phone), once per water, on their own QT day — the weekday
  rule and "N days after a step" count from their QT start —, with the
  amount box, the copper reading box on a test day and **Feed**. One grey
  line per fish order and building: "Not checked in yet: fish order
  2027-A1 (Reef Supply Co) — Test Goby, Test Blenny. QT day 3, since
  01-04-27. …". With both buildings ticked and a line with no tank, it
  names the order only, also where other lines name their tank: nobody
  said which fish is where, and a part must not read as all of them. The
  Board shows a shorter one under the building, with how many were ordered
  when that is known; of a Split plan each water shows its own part. Never
  ticked, never counted; no tank card shows a fish.
- **Before the QT start day** they are fed and nothing else is due; **Start
  QT today** beside the line (desk and phone) starts every building of that
  order whose QT is still to start. One that runs already keeps its day.
- **The two buildings may be on different days** (an answer under Missed
  moves one of them). The order page says both. Another day saved there
  changes only the building whose QT is still to start, and the notice says
  which one stays; once both run it changes both.
- **Missed steps** are watched for them as for a group: a missed line, a
  run that moves or starts over, the bath day, "QT has not started" with
  its answers (which then move the order's record), the Not checked list
  (a temporary tank; a quarantine already running there from another day).
  On the shelf's "need" counts them.
- **Nothing about the fish is stored before the count**: no group, no
  number, no line, no order field, no cost, no shop stock, no price, no
  customer day or text.
- **The check-in** is the desk's Check in received fish. Each group is
  received on the order's Received date, on the QT start of the water it
  goes into, and takes over everything: the lists read the same before and
  after it. Fish that died before the count are typed as DOA there. A line
  that names a tank goes into that tank; a line left on auto gets one in the
  ticked buildings only. A tank in a building the QT did not run in stops
  the whole check-in before anything is written: "Nothing was checked in.
  Test Goby (Tank 512) is in Building 500, but its QT has run in Building
  600 since 01-04-27. Choose a tank in Building 600, or check it in there
  and then move it." Several such lines are one sentence. It stays on the
  page until the next press. A building ticked on the page and not saved
  stops the check-in too, and it says so. Another QT start typed at the
  check-in is a change made today; the page asks first. With the Received
  date emptied nothing is checked in: "Type the Received date and Save
  first."
- **A temporary tank taken down before the count** (it was the only place of
  these fish): To do asks nothing for them, so neither the order page nor
  the list says that their QT runs. The page's row, and a check-in, say
  "Say where they stand and Save. Their QT start stays 01-04-27.", and to
  press **Edit split** on a line whose split still names that tank (its Save
  is refused until then, as before).
- **Check in on a page left open.** The QT of the order was started, stopped
  or moved since the page was drawn (another tab, the phone, an answer under
  Missed): nothing is checked in and the QT stays as it is. The counts typed
  there are saved, the page is drawn again and says so; press Check in
  received fish once more.
- **Some lines counted, others not**: the counted ones are groups, the
  grey line names the rest. A building where no line ends up stops asking
  once every line is checked in.
- **Changes.** Another day saved on the order: the days already gone are
  judged on the new day. Another building ticked: read as if they had
  stood there all along (nothing To do never asked there turns red). Once
  the QT has started, a tank typed on a line outside the ticked buildings
  never moves it: the Save says so, and with that building ticked and saved
  it runs there. Before it has started the QT follows the tank at the next
  Save, also when a check-in that was refused had stored it. **Stop** on the
  order page's row: To do asks nothing more, also after a Save with counts or
  tanks typed for the check-in, or when a check-in was made and taken back
  since; another day or another building saved starts it again. **Take
  back** undoes the last press (not once some of
  the fish are checked in; then the QT start card changes groups and
  uncounted fish together). Unticking Start QT late on a running order is
  refused with "Press Stop on the QT row to stop it."
- **The Undo of a check-in** gives the line back: not checked in yet again,
  its answers kept, on the QT start its group had, also when that was moved
  after the check-in — and moved back since: a day that is not judged any
  more stays so. Checked in again it goes into the tank it was in, a
  temporary one too: the line's **Tank** box shows that tank as chosen, and a
  Save with nothing typed leaves it there. Another tank typed and saved by
  mistake: the box still offers it. That temporary tank taken down
  since: the page's row says so, and in which building To do reads the fish
  now. A line with nothing in **Ordered** waits again like any
  other. Only a fish nobody ordered, whose bags were all put in and taken
  back on the phone, does not: nothing waits for it there either, and a Save
  does not name its tank or its building (until a Received number is typed
  for it).
- **A bag put in with the phone before the QT of its order ran, taken back
  after**: its fish go on where they stood, on the QT start their group had
  — where others of the order wait in that water, on the day of those — and
  they are counted at the desk.
- **A late bag taken back** (every fish of the order is in, one more bag was
  put in with the phone, then Undo) changes nothing here: the line is still
  in. The same for the part of a split in another tank.
- **Counted again at the desk.** While such an order is open, a line whose
  check-in, or whose bags, were taken back has its boxes **Received**,
  **DOA** and **Tank** on the order page again: type them, Save, Check in
  received fish. The phone sends to the desk for it. An order whose QT never
  ran before its count shows them as plain figures, as before.
- **A closed order whose check-in is taken back**: nothing is asked and no
  screen says that its QT runs. Opened again, the fish are not checked in
  yet, on the QT start their group had.
- **Received 0** ("did not come"): nothing is asked for that line, and after
  the last one nothing for the order. A tank typed on it says and moves
  nothing, and neither the Save nor History names its building. Corrected
  later, its QT goes on as if
  the 0 had never been typed: same building, same day, same missed lines.
- **A Save that changes nothing about the QT** (no other day, building or
  tank) writes nothing about it, however many lines were counted meanwhile,
  and never starts one that was stopped or taken back.
- **A line added after everything was counted** starts nothing by itself.
  Its own Start QT late, saved, is one more press of the same order.
- **Two people at the same moment**: every press goes one after the other
  and reads what the one before it wrote. A page drawn before another
  window changed the QT says so and is drawn again.
- **The phone** does not take bags of an order whose QT runs: "Check them
  in at the desk: Systems, Fish orders, this order, Check in received
  fish." Its row on the tank screen says so before it is tapped. With some
  of the fish in, it says that the others come first. Once every line is in
  (or did not come), it takes one more bag of a line that is in, and sends to
  the desk only for a line with no fish in a tank.
- **The list of fish orders** says "QT since 01-04-27 · not checked in yet"
  beside such an order.
- **A day kept before this update** starts nothing by itself: the order
  page says it is kept and offers **Run the QT from 01-04-27 now**.

**How it is built.** `class-early-qt.php` reads, `class-early-qt-order.php`
writes.

- *The record*: a tank-log `note` on each water where such fish stand, a
  sentence for History that names them and a hidden marker, one set per
  press: ` · earlyqt:run|o41|3|<Received>|
  b12t<QT start>,b14l<QT start>` (order, press, and every water of that
  press; `t` = a ticked building, `l` = only lines that name a tank there;
  `~<first>~<known>` behind a day: the days of a group whose check-in was
  taken back), `earlyqt:stop|o41|4`, `earlyqt:off|o41|5|4` (press 5 takes
  back press 4). A new start reads the order's old notes first and goes on
  counting from them.
  `Early_Qt::states()` folds them: what runs, and since which day it is
  known in each water.
- *The index*: option `fishotel_cleanroom_early_qt` (order id => note ids).
  Autoloaded on purpose: a site that has none asks the database nothing.
  It goes with the last uncounted line (`Early_Qt_Order::settle()`, after a
  Save, a check-in, a tie, a bag, a delete); with only "did not come" lines
  left the entry sleeps (`{ ids, lines }`; `lines` = those with no fish in a
  tank, the only ones the phone sends to the desk for) and no page reads
  anything for it. A closed order sleeps too, and one with groups that know
  nothing of the record: of the phone's bags, or counted while it was
  stopped. The Undo of an arrival wakes it only
  when that line has no fish left (`Early_Qt_Order::given_back()`). Lost, the
  order page finds the notes again. Every write holds the lock of a check-in
  and reads the option again under it (`Early_Qt::fresh()`).
- *Stand-ins*: `Early_Qt::stand_ins()` (pure) makes one array per order and
  water with a group's fields and an id below 0.
  `Store::missed_history()` hands them on as `early`, beside the groups,
  never in a tank's occupants: `Missed::room()`, `Todo::build()`,
  `Dose::waters()` and `Shelf_Need` take them. No reader of stock, prices,
  costs, Stats, reservations or the customers' pages does
  (`tests/early-qt-test.php` reads the source for it).
- *Answers* name such fish `o41b12` (order and water) where a group is
  named by its id.
- *The hand-over*: one hidden event per new group, `early_qt:o41b12|<first
  known>|<known>|<QT start>` (`Replay::NOTE_EARLY`). `Early_Qt::known_events()`
  reads the check-in's own events as known since then, and an answer given
  under the order's name counts for the group.
- *Which page*: the order page posts the press it was drawn with
  (`early_gen`) with Save, Stop, Take back and the check-in;
  `Early_Qt_Order::behind()` refuses a check-in whose press is not the last
  one, before the day it posts is used.
- *Cost*: while an order waits, four reads per page (its notes, the orders,
  their lines, the Split plans); none otherwise.

### Known limits (0.46.42)

- The water is what was said on the order. A real move before the count
  cannot be written with its day: check the fish in first, then move them.
- Fish not counted have no tank, so Feed is ticked for the building ("All
  fed"), unless a line names its tank.
- One order has one QT start per building: with two check-ins of one order
  taken back whose groups were on different days, both are on the day of the
  first one. The same when other fish of that order still wait to be counted
  there: their day stays. And when their temporary tank is taken down and the
  only other line, in a building, "did not come": they are read in that
  building, on its day.
- An emptied group (its arrival taken back) whose fish are not on such an
  order still counts as "a quarantine already running" on its old QT start,
  as on 0.46.41: other groups moved to a later day can then land on the Not
  checked list. Fish of an order whose QT runs before the count do not.
- Two groups on the same QT day in one building with different dose words
  (one of them on the Not checked list) share one line, which shows the
  words of the first by tank, as before; after the check-in it can be the
  other group's words. The step and its tick are the same.
- After **Stop** the building's To do says "No fish in this system" when
  nothing else is in it, as for any fish not checked in; the order page says
  that the QT is stopped. The building boxes there are empty then, and a
  check-in puts lines with no tank where it did on 0.46.41: the order's own
  Spa building first, else any empty Spa tank.
- Fish in both ticked buildings: a building that turns out to hold none of
  them asked for its steps until the last line was checked in.
- A checked-in line whose arrival was taken back keeps its typed counts:
  the order page does not change the counts of a line that had a group
  (as before). With nothing in Ordered, the phone's list of orders to unpack
  does not count that line (as before): it is checked in at the desk anyway.
- The last line of an order typed as all dead (Received 5, DOA 5), then the
  loss taken back in History: the fish are on QT start = Received, not on
  the order's own. Change the QT start on their group.
- With the two buildings on different days and the earlier one counted, the
  list of fish orders and the phone still say the order's earliest day; the
  order page's row says the right one.
- An order that was stopped and wholly counted, then a line added with a tank
  typed on it: the Save starts its QT, and says so. Press Stop if not wanted.
- A temporary tank taken down before the count, and a Tank then given to
  every line that waits: a line typed as Received 0, or a wrong fish whose
  bag was taken back, still makes the Save ask for a building. Tick it and
  save.
- Rolled back to 0.46.41: the record reads as notes with their marker in
  History, nothing asks for these fish, and the kept day is there for the
  check-in. Forward again, it runs on. Wholly checked in while
  rolled back, then forward: the list of fish orders says "not checked in
  yet" until that order is saved once.

## Log it on the day it was done, correct an entry (0.46.44)

The owner gave a dose on 12-29 and forgot to log it. On 12-30 there was no
way to say so; "Log dose" wrote it on 12-30 and the bath moved. And no entry
of the tank log could be corrected.

**On the day it was done.** Three closed lines, desk and phone, all one
writer (`Log_Edit::late()`):

- **Done on another day?** on every open dose line: a day and the amount(s),
  filled as the line is. The day offered first is the day a dose of that
  medication was due and is not logged (its run's next day, else the open red
  line of the step), else yesterday. The button says the day: "Log dose for
  12-29-26". A line of several medications is written whole or not at all; a
  line that names none of the list is ticked for that day.
- **Tested on another day?** with the copper reading box (inside the fold on
  a day no reading is owed) and on the phone's Copper screen. First the day
  of the earliest red "No copper reading on …", else yesterday.
- **Log a dose or reading from an earlier day**, folded at the foot of every
  block: what (a copper reading, or any medication in use), how much, which
  day. A line of that water's own schedule that is no single medication ("25 %
  water change, then the combo", a line naming something not on the list) is
  offered there too: a day, no amount, ticked as its Done ticks it. Under it,
  "Logged in this water today", each entry with Edit, the last typed first: what
  was logged for today, and what was typed today for an earlier day, by its day
  ("12-28-26  …"), so a dose just logged late for the wrong day can be put right
  where it was typed. (Rows of the workbook imported today are left out.)

**Where the answer stands.** Desk: at the top, and on the line it was pressed on.
When that line is gone, or the press was at the foot, in that block above the
foot, brought in sight (the page comes back where it was scrolled to). Phone: in
the status line, which keeps its height: these long answers stand there on up to
three smaller lines, so the bath day at the end is read; a refusal or question
stays 12 seconds. A tap still opens all of it.

What is written is the row the red box's "It was done on … — log it now"
writes (`Missed::late_dose()`, `Missed::write_row()`): noon of that day, "·
logged late 12-30-26". The red box is unchanged; a dose or reading logged here
closes its line by the rules that are there.

**Which days.** A building: 30 days back, or three days before the QT start or
Received day of the fish in quarantine there when that is earlier (fish orders
not checked in yet included). A temporary tank: from the day it was set up, or
its first treatment day when earlier; before that it was other water. To
yesterday, never more than 400 days back.

**Correct an entry.** History, Tank log: **Edit** (the day; the amount, the
reading or the text), **Remove** (asks first), **Put back**. To do's done
lines have a small Edit that opens that very row and comes back; the phone
corrects what was logged today on the spot, older ones are done on the desk. The
Tank log shows one water or all, everything or only doses, readings, tests and
water changes (removed entries with them, so Put back is in reach), 100 rows a page with Older and Newer. A temporary tank's
history (also one taken down) has "Correct an entry".

| Entry | Edit | Remove |
|---|---|---|
| dose with an amount | day, amount, unit it converts to | yes |
| ticked Done, test, water change, feeding | day | yes |
| copper reading | day, reading | yes |
| typed note | day, text | yes |
| from the workbook, of a tank taken down, of a finished quarantine | as its kind | yes |
| an answer of the red box | no: "Take back" there, for 7 days | no |
| the record of a fish order not checked in yet | no: on the fish order | no |

The medication and the water are not changed: remove the entry and log the
right one. An entry may be moved up to 30 days before the day it stands on, and
to today; a temporary tank's within the days it stood there.

**How it is stored** (`Store::change_entry()`, the one UPDATE on the tank log).
The row itself is changed; its id, water, who entered it and when it was typed
stay. A removed one becomes a note "Removed: …" that counts for nothing.
In the same transaction a second row is written: a sentence, and behind "·
logedit:" everything the entry was, encoded, so no other mark in it can be read
by its own reader. So every reader reads the log as it is now, with no filter
to forget, and nothing is lost: History shows "changed 12-31-26 09:20 by …: was
2 g on 12-31-26" on the row itself. No new table, column or option. Another
amount takes the working off the dose's text ("9.5 mg per gallon, 205 gal"),
because it would no longer be true; "logged late …" and the workbook's mark
stay, so importing the sheet again brings nothing back.

**"Done late, on this day" that rested on a dose.** When that dose is moved or
removed and no other one of it is left there that day, the answer is taken back
with it, and the page says so. Otherwise the red line would stay shut with
nothing behind it.

**Asked once** (the same press again goes through): an amount more than 1.5
times the suggestion, or a third of it or less; the same dose or a reading twice
for one water and day. **Refused:** an entry changed since the page was drawn
("Here it is as it stands"), a second press in the same moment (the lock "Log
dose" holds), a day out of range. Rights and nonce are the neighbours'.

**What the page says after it** (`Log_Edit::outcome()`): what was logged or
changed, and what follows, the first that is true: the fish read
"QT not started" now, or no longer; the bath day moved ("The bath is back on
12-31-26."), with the reason in front when the run does not count the dose; the
run does not count the dose (closer than its days apart); a red
line is gone, or open again. The missed steps are worked out before and after.

**When none of it is used** nothing is stored, no screen but History makes a
read more, and To do and the phone differ only by the closed lines and the Edit
links (`tests/log-edit-screens-test.php`, `early-qt-golden-test.php`). The new
keys are put on the list by `Log_Edit::dress()`, never in `Todo`, so Today,
the Board and the app read what they read before. Shop stock, prices and
customer texts are not touched.

### Known limits (0.46.44)

- An entry typed before a shelf count and moved to a day after it takes
  nothing off the shelf. Count again.
- Only the day is chosen, no hour: an entry of an earlier day is stamped noon.
  A low copper reading later that same day still reads low until the next one.
- A correction that makes the quarantine longer can open a red line for a step
  of a day in between. It is true to the schedule: answer it.
- Copper of the QT start day logged two or more days later: the days between
  are judged for nothing, as with the red box's own "log it now" (so a copper
  test missed on one of them is no red line, and a due one is not "overdue").
- A dose removed and put back does not bring back a "Done late" that went with
  it: answer the red line again.
- Two buildings are two presses.
- While no fish is in quarantine anywhere, a temporary tank's "Logged in this
  water today" lists only what stands on today: the older rows are not read then.
  The desk's History has them.
- "Log dose" on a "New run" line does not ask whether it is the dose the red box
  is asking about. Pressed by mistake: Edit on the done line, and its day.
- Rolled back to 0.46.43: corrected entries read as they are, on their day. A
  removed one is a plain note, "Removed: … · logedit:removed", and counts for
  nothing; the second rows are notes with their mark in sight. One thing reads
  wrong there: a removed tick of "…, then the combo" still says "1 dose with no
  amount" On the shelf. Forward again, everything is as it was left.

## Missed steps in quarantine (0.46.39)

The owner's rules, in his words: "If I miss something it needs to get a
high alert and made sure it was addressed when it comes to the QT
tanks... there isn't much room for wiggle room." "Feeding I don't need to
run over to the next day." Copper "starts the whole QT. That is when the
timer starts", and "the only time copper really bumps is the first day".
Metronidazole is "more or less 5 treatments in a row every other day. If
we miss a day we have to bump the rest of the doses by at most one day
(if it goes past that we have to restart and do 4 more doses every other
day)"; three days between two doses is acceptable but not wanted, so one
extra dose is offered at the end when there is time. The schedule lists
six on purpose: "the 6th is a planned extra". The flatworm treatment is
"6 or 7 days apart. ... If we miss the window we have to redo another
treatment from the last day, 6-7 days later." The bath and the move to
the Clean Room follow the last dose that is NEEDED; extras never move it.

**Where it is worked out.** `Missed::room()` (class-missed.php, pure),
fresh on every request, group by group (an alert is a fact about a group,
never keyed by the water it stands in now), from what is stored: the tank log
(`Store::logs_since()`, from three days before the earliest open QT start,
never more than 400 days back: every dose a run needs, however long ago),
the groups' events (`Store::clock_events()`),
the schedules and today. The run rules are `Courses` (class-courses.php,
pure). No table. Within one request the two reads and the room are made
once (`Store::missed_rows()`, `Missed::request()`): the desk's To do with
its dose lines reads the open groups no more often than 0.46.38 did and
the log and the events once; the phone's Dose sheet reads each once. They
are read again after any Store write in the request, and an answer always
reads fresh. A day is over at the shop's midnight; feeding and the bath
/ move step are never an alert.

**What is checked, and what is not.** 0.46.39 checks what the owner does:
**one batch in one Spa building, from its QT start** — the batch goes into
a Spa building, its quarantine starts for all of it on one day, and it
stays in that building until the bath and the move. One gate, worked out
once per read before anything else looks at a group (`Missed::judged()`,
pure: the stays and their events, the stored QT starts, the plan log and
the install day — never a row of the tank log), says which groups are
judged. A group is judged only when it is checked in and has a QT start
(a QT start still to come: nothing of it is judged yet), is not a past
order, stood in ONE water from its QT start up to today (every water it
stood in on a day from its QT start to today counts — left on its QT start
day, it counts too; a move between two tanks of one building is the same
water and changes nothing), and did not come into a quarantine already
running there. The others read exactly as on 0.46.38 — no line, hold, run,
shift or "finished" of the missed-steps code; their day number, To do
steps, bath / move day, card, past-due line, the Board, Today, the phone
and the exports are 0.46.38's, also in a Spa building they share with
judged groups (the doses logged there still count for the judged ones).
Three reasons, in this order:
- **A temporary tank** (`tank`): it stood in one (`Missed::is_tank()`: a
  slot water of the own-water building) on a day from its QT start up to
  today — also when it is back in a Spa. A tank's To do block is its own
  schedule, as on 0.46.38; its rows are never read by the missed-steps
  code.
- **Moved from one Spa building to another** (`moved`; the owner: "I do
  not add fish into QT's once they are started" — moving fish into another
  building's quarantine is adding them to it): it stood in more than one
  water from its QT start (a Clean Room tank on its QT start day and a Spa
  later counts too).
- **Came into a quarantine already running** (`join`): with its one water
  W and its QT start D, another group — open, out of quarantine or closed,
  whatever its own reason — had its QT start before D, stood in W at the
  end of D − 1 with fish in it, and D is not after that group's planned
  bath / move day there (its QT start + the end day − 1 of the schedule W
  had on D − 1, from the plan log; no shift: a group that comes in beside
  one running late is judged). A held group ("QT has not started") counts
  from its stored QT start. Two groups with one QT start are not joiners of
  each other, and the next batch, after the first one's planned days, is
  judged. Read from where every group stood (`Store::missed_history()`
  gives the events of the groups closed since too, newest first, at most
  500) and from the QT starts as they are stored now: editing a QT start
  (its own or another group's), an Undo or an answer that moves one can
  change the answer; a group leaving quarantine, being closed or losing
  its fish never does. The plan log keeps the day before its QT start
  while it is open.
  A group put in later and dated back (its first record typed on a later
  day K than its QT start D: the phone unpack dates the fish the Received
  day, up to 14 days back; the desk's Received day typed late) never makes
  a group typed before it a joiner: that batch was checked, and asked,
  before it was typed, and its open red lines stay until they are
  answered. It is itself the joiner when a group typed before K started
  before K, stood in W at the end of K − 1 with fish, and K is not after
  that group's planned day ("put in on 12-20-26 (dated 12-10-26) into
  Building 500, where a quarantine was already running"). The typing day
  is `Missed::first_known()`; none known reads as before.
  One QT start in one water is one batch, whenever its groups were typed
  (0.46.39.1; the owner: "Same day per building" — he types fish in days
  after they went into the tanks, dated to the day the building's
  quarantine started): a group typed later with the SAME QT start as the
  batch already there is never a joiner because of it. It is checked with
  that batch from its QT start; the doses logged for the building count
  for it as for the others. A step of a day after it was typed that was
  not logged is one red line naming the whole batch; a one-day step
  (a copper test, a copper dose) of a day before it was typed names the
  groups typed by then (that day's To do never showed it), while a
  medication-run line ("Metronidazole dose 1 of 5 was due …") names the
  whole batch, the late group too, also for a day before it was typed —
  never two lines. While the batch is held ("QT has
  not started"), one hold line names it too; when the building's copper
  went in on the QT start day it is not held.
  "Typed later" means after the later of that group's own typing day and
  its QT start: a group typed before its own QT start (Start QT late, a
  hold answer, a QT-start edit: typed 12-01, QT start 12-10) still comes
  into a batch typed in between that started before it (typed and started
  12-05) — not judged, "started QT in Building 500 on 12-10-26, where a
  quarantine was already running". Two groups first typed on the same day
  are never told apart by typing order: their QT starts decide, exactly as
  without the typing rule (the one dated further back is the batch, the
  other one came into it), so no red line differs from that rule there.
A judged group that moves to another Spa building (or into a tank) is not
judged from that day on: every line that named only it goes — the one way
a line goes away unanswered; a line that also names a judged group stays
for that group; its answers stay stored and are never applied again.
- **A past order** (the owner: "if it's a past order, then we don't want
  to flag them"): its planned bath / move day (no shift), on the schedule
  its water had on the morning of the install day (in a temporary tank:
  from the later of its QT start and the tank's day 1), came before the
  install day. Its 0.46.38 past-due line ("Clean Room move was due … —
  still in the Spa") stays. The plan log keeps the install morning's
  schedules while any group open then is still open.
- **Not checked** — so nobody takes them as checked: on the desk To do
  and the phone's To do, under the red box, one quiet block (never red,
  never counted, no answer) names the groups not judged for one of the
  three reasons whose quarantine still runs (0.46.38's own bath / move day
  not passed). Since 0.46.39.1 it is ONE short line per fish order (a
  group with no fish order: per fish name), water, reason and its dates,
  with a count (`Missed::not_checked_lines()`; 45 groups of one fish order
  put in on one day are one line):
  "Not checked for missed steps:
  - Fish order 2026-T3 · 45 groups · put in on 12-18-26 (dated 12-09-26)
    into Building 500, where fish order 2026-T2 was already in quarantine
    (QT start 12-11-26)
  - Fish order 2026-4 · Test Goby · in TEMP 1 · 901 since 12-13-26
  - Test Blenny · back in Building 500, was in TEMP 2 · 902
  - Test Damsel · 2 groups · moved from Building 500 to Building 600 on
    12-15-26 (its first move from its QT start)
  - Test Wrasse · came into Building 500 on 12-16-26, where Test Goby was
    already in quarantine (QT start 12-10-26)
  Count their doses by hand."
  A line of a group that came into a running quarantine names that batch
  — its fish order(s), else its fish; at most three, the rest counted —
  and its QT start(s), so the owner can see why. A joiner that stood in
  that building before its QT start (the QT start set later) reads
  "started QT in Building 500 on …" instead: it did not come then. Under a
  line of several groups of one fish order a closed native details
  ("Show the 45 groups") lists the fish by name, each with how many
  groups ("Test Goby × 3 groups"). The desk prints it with
  `Missed::not_checked_html()`; the phone gets the same lines under the
  key `not_checked` (`head`, `lines[]` of `text`, `more`, `fish[]`,
  `foot`) and still the plain text under `not_checked_text`. room() keeps
  one entry per group in `not_checked` (`id`, `text` in 0.46.39's words,
  `name`, `ref`, `reason`) and the lines beside it in
  `not_checked_lines`. Past orders are not on it. Nothing of it is
  stored.
Temporary tanks get their own update later, on a design of their own.

**What counts as missed.**
- A one-day step (a test, a water change, a dose of a medication with no
  run): not done that day, and not answered.
- A one-day step is a fact about the water and the day it was due
  (water, step, day), whoever stood there; each group is walked through
  its own days in its water, on that water's schedule of each day. It
  stays listed until it is answered or logged, while one of its groups is
  in quarantine, for 30 days, under its water.
- Copper on the QT start day: QT has not started. It is read in every
  quarantine water the group stood in that day (morning and evening of a
  move day) and only there; a group that stood in none (the Clean Room) is
  judged on the first day it stood in quarantine water, and the line says
  that day. It is judged on the schedule that water had THAT day (the plan
  log, below; the evening's when it starts with copper, else the
  morning's that does; neither does: it has started) — never on the
  schedule of the water the group stands in now, nor on one its water was
  given later, so neither a move nor a schedule change ever ends or
  starts a hold. The group is held (fed, nothing else due) until it is
  answered, however long ago its day was — one line, listed under the
  water it is in now, naming the water of its QT start when that is
  another ("no copper since 12-01-26 in Building 600"). Groups held from
  one day, judged in one water, that moved together share a line; each
  line has its own id (it names its first group). A QT start before the
  install day has started; a QT start older than the log is read (400
  days) has started and is judged for nothing. Every answer but "QT starts
  later" ends the hold by itself — it is written as the record for that
  group and that QT start (a note), so the group is never held again for
  it, the next morning or after any move, with or without a copper row.
  "QT starts today" with no copper logged says "Log today's copper on the
  To do list."; that copper step is then due that day like any step.
  After an answer, no one-day step of the days it was held is listed; its
  runs are read from the real doses, so a run that got no dose is said,
  and the answer says how long ago the QT start is ("Their QT start
  12-01-26 is 20 days ago. The medication doses since then are not
  logged: 2 red lines say which."). A QT start spent in the Clean Room
  moves to the day judged (or the later day chosen). The answer moves the
  QT start through `Qt_Start::set()` (History, Undo) whatever the distance
  to Received — the fish were held all along — and says how far ("That is
  45 days after Received."); every other way of setting a QT start keeps
  the 14-day limit. On the Board a held group's day reads "QT not
  started", never "day 2", and no screen says its Clean Room move is due.
- Copper on a later day: an alert only; it ends by itself on a reading at
  or above the copper floor, and is never raised when a reading at its
  level was logged in that water on its day.
- A run (metronidazole, the flatworm treatment, any medication given a
  run in Settings): a dose late within the days it still holds is red on
  its last day; past that the run is broken and the next dose starts a
  new one. A dose closer than the gap does not count and does not break
  the run (shared water dosed for another group). Every group in one water
  counts the water's doses from its own QT start — only the water's doses
  given on or after its own QT start: the run of a batch that finished
  there before it is no run a new batch joins (it starts on its own days).
  A run's red line is a fact about the group (medication, kind — on its
  last day, or broken —, the due day missed), listed under its water. The
  groups of one water share one line per medication and kind
  (its day the earliest of them, naming the groups); an answer is stored
  for each group of the line, so one group's "Not done" never stands for
  another group's break. "Not done" on the last-day line never hides the
  broken-run line. A run that read finished stays finished, and a group
  that reached its bath and move day with every run finished is judged for
  nothing more after that day (the steps of that day itself are judged;
  its bath and move day stays the day it finished; a schedule with no move
  step, Trifecta, ends on the last day one of its steps runs — the planned
  Clean Room day the screens show).
- **A past day is judged on the schedule its water had that day** (round
  4). The option keeps a plan log: per water the days its schedule changed
  and each schedule seen — as the checks read it: the steps' kinds, days
  (or the rule that gives them, 0.46.41; each group reads the log on its
  own days), repeats, areas and the label they are matched by, the area, the run
  rules that apply and the tick "the bath day follows the runs" (round 5:
  turning it on or off is a change like any other, so a group that had
  finished stays finished and a listed line stays). A rename, a Save with
  nothing changed, a note: the same schedule. It is written the first time
  0.46.39 reads a water ("since ever"), at every save that changes a
  schedule (Settings → Schedules and Layout: before and after, so the
  old one is kept; Settings → Medications and the finish tick too) and, as
  a backstop, on the next read (dated that day). A screen stores its log
  by reading the option again and merging: an entry a save wrote while
  the screen was working is kept.
  A day changed more than once (to one schedule, then to another, or
  back) keeps its other schedules too, each once, at most four a day: the
  day is the schedule it ended on (`plan_at()`) — for the finish, the bath
  and move day, the runs and every day after, as 0.46.38 reads it — and a
  day that ends on the schedule it began with is no change. A schedule a
  day had only in passing finishes nobody; it counts only for that day's
  one-day steps and run doses (see "A change day"). It is pruned to what
  an open group can still reach (the earliest QT start or Received of the
  open groups in quarantine water, never past the 30-day look-back), so
  the option stays small. `Missed::plan_at()` gives a water's schedule on
  a day; every read of a past day goes through it (the copper start, the
  one-day steps, the runs); only today's To do reads
  the schedule as it is (the same).
- **A group is walked stint by stint** (`Missed::history()`): a stint is
  its water under one schedule — a real change of that water's schedule
  starts one (its day is the new schedule's). Each stint is judged on its
  own schedule, on the group's own day 1 (the schedule a day ended on: a
  schedule changed on a group's bath and move day gives it the new
  schedule's day, as 0.46.38 — its treatment was over, so the new
  schedule starts no run of it; a change on a later day moves no finish):
  its one-day steps on that stint's
  finish shift then; a run of a medication the stint it is in now has no
  run of is kept — a dose missed then stays red (on its last day, then
  broken, as it would have been) until answered ("Building 500 ·
  Metronidazole: no dose since 12-04-26 — the run is broken. The schedule
  of Building 500 has no Metronidazole run now: nothing more of this run
  is asked there."), and the bath day it moved stays; a dose due on or
  after the change was never asked and is never red. A run that began
  when the water came onto a schedule and had no dose logged while the
  water was on it (a dose typed in later for one of those days counts;
  so does a dose logged on the day the water left it, whatever the hour
  of the switch: the stored data cannot tell a morning switch from an
  evening one — unless the schedule the water came onto asks a dose of
  that medication itself that day)
  ends when the water leaves that schedule: from then on it moves no bath
  or move day, as 0.46.38 reads the schedule, and a dose after that never
  takes it up again (14 Day CF set to 14 Day CM one evening on day 10 and
  back the next morning: the move stays on day 15 of 14 Day CF). Its open
  red line, if it has one, stays until it is answered or the fish move,
  through any number of later schedule changes —
  also when the water comes back onto that schedule on the day the group
  reached its bath and move day, which then asks no dose of the run:
  "… Building 500 asks nothing more of this run." (the building's own
  name, as the line names it) — without "The bath moves
  to …": "Not done" moves nothing; "It was done on … — log it now" logs a
  real dose, and the run is then read as any run with a dose — unless
  that answer is entered on or after the group's bath and move day (as
  read without the run; fish still in the Spa; "log it now" entered on
  the move day itself, before that day's To do, moves nothing either:
  finished is finished): then the dose is logged
  on its day and the line goes, but the bath and move day stays (the To
  do of that day and after was read without it: finished is finished).
  The same for any dose entered on or after the day the group reached
  its bath and move day as read with the doses in the log before then:
  it never moves that day later, nor makes a step after it red — also a
  dose that reads a run of the group again (a fluke dose given between
  two of a run); a dose that brings the day earlier is read as before.
  A run the new
  stint also has goes on (the arrival rule) when it still held the day the
  stint began, or when what it missed was asked in the stint before;
  otherwise nothing due before the stint began is a fact about the group:
  the run starts on the new plan's first day of it on or after that day
  (when every day of it on the new plan is already gone, it starts no run
  at all and the new schedule's own bath day stands, as 0.46.38 — CQ
  changed to 14 Day CM on day 15 asks no Metronidazole: CM's doses are
  days 2 to 12 — unless the water is on that run for other fish; for
  the stints after it, such a stint is one with no run of it; the next
  stint, when a change of the plan leaves that run as it was — the finish
  tick switched — reads it the same: a dose given meanwhile starts no run),
  with the doses from that day on — and the last real dose given no more
  than the gap before it, so the next dose is never asked the day after a
  dose ("Dose 2 of 5 (planned 12-04-26; this run began on 12-08-26).").
  A dose given on the change day is the new schedule's: the stint before
  is read without it, the morning before it is logged and every morning
  after.
- **A schedule change never counts a dose as given and never asks for a
  step on a day already gone.** Earlier days keep the schedule they had;
  from the change day on the new schedule asks; a run it has is read from
  the real doses (five in a row and so on), so the finish follows the last
  needed dose as always. A held group stays held, a finished group stays
  finished, a red line stays until answered. The run in progress is
  worked out again with the new numbers from its own first dose; a run
  that broke before the change stays broken, and a broken run stays as
  it stood until its next dose starts it. A run kept from a stint before
  that a later dose finishes moves the bath day after that dose only when
  it came before the day the group finished without it: a group that
  reached that day stays finished. A run that was done in a stint before
  stays done with the doses it counted — a changed rule, a later dose in
  its water or another plan never reads it again (round 5).
- **A change day.** Only what the To do of that morning showed turns red:
  a one-day step is a fact only when the schedule of the morning asked it
  as well (each schedule read with its own finish shift; a schedule saved
  in the evening: never at all). A run's first dose in the new schedule
  that the morning's To do did not ask that day is first asked the day
  after — never red for the day of the change. The plan log keeps every
  schedule a day had (up to four): a schedule changed before the To do
  was drawn and back (or on) that evening counts too, so a one-day step is
  a fact only when every schedule of that day asked it. A day that ends on
  the schedule it began with is no change otherwise: no run, shift or
  finish moves. A run's missed dose is red only when a To do of its
  days could show it: on a day whose schedule changed, the schedule the
  day began with and every one it had before its last change must have a
  run of that medication, or list a dose of it that day by its own days
  (a run switched off in Settings) — a dose due on a day whose To do was
  14 Day CF's is never "was due … and is not logged"; the walk itself is
  untouched.
- **Day one.** The install-day assumption (a plan dose whose window closed
  before the install day, with no dose of that run in the log from the
  group's day 1 to the install day, counts as given) is decided by the log
  as it stood on the install day: a dose entered on or after it ("log it
  now", a late entry) counts like any dose but never takes the assumption
  away — logging a missed dose never gives a later bath than "Not done".
- **A copper start entered late.** When every entry saying copper went in
  on the QT start day was made two or more days later (a hold's answer
  taken back leaves its row), the days in between — whose To do showed the
  feeding only — are judged for nothing.
- **A run only at the rule's own rhythm.** A schedule whose run days are
  not the rule's days between doses apart (a custom one with
  Metronidazole every 3 days) is asked day by day, as on 0.46.38, never at
  the rule's gap.
- **Finished is finished.** A group that reaches its bath and move day
  with every run of that stint finished — in whatever stint (a day whose
  schedule changed is the schedule it ended on, D6) — has finished on that day: every screen
  shows that Clean Room day from then on (the shift may be below 0 when a
  later schedule plans a later day), and it is judged for nothing after it
  (the steps of that day itself are judged; one-day lines from before it
  stay until answered). When a change (the finish tick switched off, a
  schedule changed) puts its bath day on a day already gone, it finished
  on the day that stint began —
  the days before kept the rule they had, which had not ended it — and
  every screen shows that day; but when the group reached a bath and move
  day on that very day already (the schedule before it, changed that day:
  14 Day CF changed to CQ on the evening of CF's move day and back to CF
  the next morning), that day stands, as 0.46.38 reads it ("Clean Room
  move was due 12-19-26 — still in the Spa"), and the To do never asks
  that day's steps again. A run keeps its number ("run 2") through
  any number of such changes.
- Extras (the planned 6th metronidazole, one offered after a late dose)
  are listed on their day and lapse quietly when not given. When the
  water was dosed for another group in between, an extra goes on the
  water's days (never the day after the water's dose).
- Two lines. The ALERT line only decides which one-day steps are listed:
  none older than 30 days, nothing before the first day 0.46.39 ran,
  "Count missed steps from today", the day the group was first entered,
  the day its day
  1 really changed (`Missed::day_one_changed()`: a QT start moved by an
  answer or retyped to another day, or its undo — the days before were
  never shown on those day numbers) and the day an answer ended its hold.
  A later bag, a split, a move or a Received / QT start retyped to the
  same day never move it, so they never hide a red line. A run's red line
  is taken out only by "Count missed steps from today".
  The ASSUMPTION line is the install day and nothing else: for one group
  and one medication, when the log holds no dose of it before that day,
  a planned dose whose window closed before it is taken as given — never
  when a real dose lies closer to its day than the gap (that real dose is
  the dose); when the log holds even one, only real doses count. A
  schedule saved (even unchanged), a building's schedule changed and
  changed back, the button, a bag, a day retyped, the day a group was
  typed in: none of them ever makes a dose count as given or a QT count
  as started, so none heals a broken run, ends a hold, moves a shift or a
  finish day, or changes "dose N of M" — and none of them hides a line. A
  schedule that really changed is a stint boundary (above), never a fence.

- The words. The red line of a run on its last day or broken ends with the
  new bath day ("The bath moves to 12-22-26."), and while a shift is in
  force the building's To do block (desk and phone) has one grey line
  "Bath and move to the Clean Room: now 12-22-26 (planned 12-16-26).". A
  run whose last counted dose was only assumed names no day of it: "no
  dose is logged for this run". The fluke treatment's day 7 reads "Dose 2
  of 2: today is day 7, the last day that still counts." "The doses after
  it move one day later" is said only when there are doses after it; the
  answer to a broken line names the dose that was missed ("Metronidazole
  dose 3 of 12-06-26"), never "dose 1". One line for groups at different
  doses names each group with its own ("(Test Goby, Tank 511: dose 4 of
  5; Test Blenny, Tank 512: dose 3 of 5)"), never one number for both. "(planned
  …; the run moved after a late dose)" only when a dose really was logged
  late; a run that began later says "this run began on …". Why the bath
  day moved says "a Metronidazole dose was late" only when one really
  came late, else "the Metronidazole run began on 12-08-26". A run line kept
  from another stint, where the group now stands in water with no run of
  it, never says "The next dose starts a new run" — nor when all its
  groups finished in a stint before and now stand in water with that run:
  "These fish finished their quarantine on 12-22-26: nothing more of this
  run is asked." A run kept that way and done by its doses since stays
  done with them: a rule switched on again, with other numbers or not,
  never reads it again. "It was due before
  these fish came into this water" is never said for a day they stood
  there.

**Where it shows (the same words everywhere).**
- To do (desk): the red box first, "Missed — each one needs an answer
  (3)", each line with its answers; the count line " · 3 missed". Answers
  of the last 7 days stay grey with Take back.
- The phone's day's list: the same box, the same answers (the act
  `missed`, the desk's writer). An answer that asks for a day, an amount,
  a reading or a reason opens its boxes in place. The heading reads "3
  things left to do · 2 missed". A tank whose water has an open line has a
  red strip under its title: "Missed in this water: Metronidazole
  (12-06-26) — answer on To do", which opens the list.
- The Board: a red line under the building's header: "Missed: Metronidazole (12-06-26) · copper reading
  (12-05-26) — answer on To do →"; a red chip "2 missed" after To do. A
  run line names the day its desk line names: "Metronidazole (no dose
  since 12-04-26)", "… (due by 12-15-26)" — on the Board, Today and the
  phone's strip alike.
- Tools Today: one red line, "Missed in the fish room: 3 — Metronidazole
  in Building 500 (12-06-26), …", at most 160 characters; the To do line's
  detail adds "3 missed".
- Past_Due (ACTION NEEDED), case `finish_after_ready`: a late run moved
  the move to the Clean Room past the Ready to ship day customers read:
  "Clean Room move now 12-22-26 (the Metronidazole run started over) —
  after Ready to ship 12-20-26, which customers read. Change the Ready to
  ship day, or keep it." Nothing changes by itself. The reason in
  brackets is what moved it: the run started over, is broken, a dose was
  late, the run began on a later day than planned ("the Metronidazole run
  began on 12-08-26"), or — a run that began on its day — the dose asked
  now is past its day ("Metronidazole dose 2 was due 12-17-26 and is not
  logged yet").

**The answers** (`Missed::answer()`, desk act `todo_missed`, phone act
`missed`; the Systems right and the nonce): "It was done on 12-09-26 —
log it now" writes the real row on that day (a dose " · logged late", a
reading, a tick); "Done late, on this day"; "Not done" with a reason;
"No extra dose"; for the copper start "Copper went in today — QT starts
today", "Copper went in on this day — QT starts that day", "It went in on
12-01-26 — log it now", "The water already had copper", "QT starts later,
on this day"; Take back ("Taken back. It is open again." — the note goes;
for "It went in on 12-01-26 — log it now" the copper entry it wrote
stays in the log and still ends the hold, so it says so: "Taken back. The
copper it logged for 12-01-26 stays in the log, so these fish are not
held again."). An answer is a note on a water the line's groups
stand in now, with a hidden marker (" · missed:…") naming what it answers
— the water and day of a one-day step, or each group of a run or copper
start line ("345@2026-12-06,346@…") — which History never shows. An
answer names its line by id; the line's groups are found again and the
answer is refused when the line changed: "That is no longer open — the
list was redrawn." Every answer of every kind of line pressed twice is
taken once and refused the second time, writing nothing. Every answer
reads and writes in the water the group stood in on the day it is about
("log it now" for a step, a dose or a reading; "copper went in on this
day"), and is refused before anything is written when that was no
quarantine water; a run line offers "log it now" only when its groups
stood in one water dosing it that day; a late row already there is never
written again. Every check comes before any write.
A day out of a one-day range reads "Pick 12-07-26."

**Settings.**
- Medications → Edit → **Treatment run**: days between doses, still
  holds up to, doses in a full run (empty = no run: a missed dose is then
  a one-day alert and nothing moves), a late dose is red, offer one extra.
  Stored in the option `fishotel_cleanroom_missed` (`rules`), never in the
  medication row, so the medication list is stored exactly as 0.46.38
  stores it. The alerts follow the numbers from the day they change (the
  rules are part of a schedule in the plan log, written by the save
  itself: the days before keep the run they had, a run done stays done).
  The save says "Missed steps: the days before today keep the numbers they
  had and a finished run stays finished; from today these numbers count."
- A schedule saved (Settings → Schedules, Layout, a temporary tank)
  says "Missed steps: the days before today keep the schedule they had;
  from today this one counts." when it changed a schedule a water runs.
  With a treatment run on a rule for its day (0.46.41) also: "A first dose
  that this change puts on today is asked from tomorrow: to keep it on
  today, give it and log it today."
- **Missed steps in quarantine** (after the treatment schedules): the
  tick "The bath and the move to the Clean Room wait for late medication
  runs" (on), and **Count missed steps from today**: the red lines of the
  days before today leave the list and nothing else changes — a late or
  broken run stays late or broken, its doses as logged (its block line,
  the moved bath), fish whose QT has not started stay listed until it
  starts, a dose that still holds today stays listed. Its answer stays on
  the screen with the new "counted from" day (no reload).
- Beside a schedule, read only: "Metronidazole: 6 on this schedule; a full
  run is 5 — the 6th is a planned extra." A schedule whose own spacing is
  not that run (14 Day CF) is followed day by day, and says so.

**Tested** every morning of random quarantines
(`tests/missed-invariants-test.php`: a `judged()` model of the gate,
written from the rule above; J1 no line, hold, shift or finish for a group
that is not judged, no line of a tank; J2 the judged groups read the same
with the others taken out, a tank's To do block is the one built with the
missed-steps code off, and a group not judged has the card and To do lines
of 0.46.38 also beside judged groups; J3 the Not checked list; J4 a past
order has no line; J5 with the QT starts unchanged a group not judged
never becomes judged again, and a judged one stops only by its own move;
J6 a move between two tanks of one building changes no line, answer,
shift, finish or count; and for the judged groups
I1–I12 — every broken run in exactly
one line until answered, unique ids, every line answerable and closed by
its answer, rows only in water the group stood in, a hold ended only by
an answer, the presses that change nothing, one-day lines that stay,
nothing listed when nothing was missed, a real schedule change changing
nothing about the days before it, no line for a day a group did not
stand in that water, a finished group staying finished, a one-day line
only for a step the To do of its water showed that day — six worlds in
ten "plain" (each Spa building one batch from its QT start to the bath,
moves only between tanks of one building, the install day mid-run, a
medication's numbers or the finish tick changed, the next batch after the
first one's planned days), the others through moves between the Spas,
into and out of the temporary tank and schedules really changed) and case
by case (`tests/missed-cases6-test.php` for round 6, `tests/missed-cases5-test.php`
for round 5, `tests/missed-facts-test.php`, the hand cases of the
invariants test).

### Known limits (0.46.39)

Accepted as they are; a later update may change them. None of them holds
a group or loses a row. Only the last two can show a red line that is
not true (one line; ROUND-6E R14).

- A schedule changed more than once around a group's bath and move day:
  the "Clean Room move was due" date can differ by one day from 0.46.38.
  It is the day a To do asked the move — after a change to a schedule
  whose move day is already behind, the change day. When the schedule is
  changed two times or more after the move day (on one later day or on
  several), the date can move one day later, once, and then stays: the
  plan log keeps days, not times, so a change before a morning's To do
  and one after it read the same (tested: `missed-cases6-test.php` G).
  After many changes on several days in a row it can show a later day
  for a while. Nothing turns red and nothing is held.
- A dose that no To do showed on a day the schedule was changed and
  changed back, and that was not given, can still move the bath by a day
  (given, it does not).
- A building changed back to a schedule after every day of that
  schedule's run is gone starts no run and does not go on with a run given
  in part: changed back to 14 Day CM after its Metronidazole days, no
  Metronidazole is asked.
- A change into a schedule whose fluke treatment has a dose on day 13 or
  later can move the second fluke dose and the bath (the arrival rule).
- The finish tick turned on again after the bath day dates a past-due
  group again; the earlier "move was due" note is not kept.
- On the evening a building is first switched onto a schedule with a run,
  that evening's To do does not ask the run's dose; the next morning's
  does. Switched off and back onto it again while that run is still open,
  the evening's To do can ask it.
- At most 500 closed groups are read for the Not checked list (the
  newest).
- A group typed later with the same QT start as the batch in its Spa
  building is still listed under Not checked when a group that came into
  that batch later (a joiner) stands in the same building (0.46.39.1).
- Fish under Not checked (in or back from a temporary tank, moved between
  buildings, joined a running quarantine) get no red copper line, so the
  day after their missed copper test the desk's reading box is folded
  again under "No copper test is due today." (0.46.39.1).
- A group put in late and dated back (the phone unpack, up to 14 days
  back) can show a red line about a dose due before it was put in, from
  the day it is put in ("Metronidazole dose 1 of 5 was due 12-17-26 and is
  not logged"): the dose is not logged, so it is true; it stays until
  answered.
- A batch that came into a Spa building beside a batch held there (QT
  not started) can, once that hold is answered with a QT start day, show
  one red line for a step of a day whose To do never asked it of them.
  Answered "Not done", the line goes and nothing else changes.
- A Save of a medication's numbers or of the finish tick in Settings,
  made while a group that already reached its bath and move day is still
  in the Spa, can read that day again and show one red line for a step
  never asked. Answered "Not done", the line goes and nothing else
  changes (the move day stays).
  The invariants test's hot-world seed 2111082 is one of these breaks
  (a schedule changed back with the finish tick on), accepted as it is.

**Rolled back to 0.46.38**: nothing of it is read; late rows are true
rows on their day; answers read as notes; a medication saved there loses
nothing. Forward again, the days in between are judged — "Count missed
steps from today" clears them in one press.

## Ready, Reserved, Shipped

"Eventually I am hopeful that everything will be brought in and logged
so when we sell a fish we know what tank it's coming out of, and it
will automatically get pulled from the clean tanks. Otherwise if I have
to log all that manually there simply is no way." And: "when we get the
order, it 'Reserves' the fish — then shipping day the fish is actually
removed from the tank." And, after: "Wouldn't the stages be — Ready >
Reserved > Shipped". The owner's three words, on every screen of it:

- **Ready** — alive in its tank, **for sale** (its sale date has come
  AND it stands in a Clean Room tank: `Reserve::sellable()`, the one
  rule) and **not reserved**. A group not for sale yet, or still in the
  Spa, has no fish ready; it keeps saying "on sale …" as before.
- **Reserved** — held for a customer's open order (below), or **by
  hand** for somebody (*Reserve by hand*). Still in the tank: not an
  event, the count alive is unchanged.
- **Shipped** — gone with its order: one `sold` event, read "Shipped ·
  order #1234" in History.

**Pull today** is not a stage: it is the name of the ship day's list
(below).

The tank card on the Board, the phone's tank screen and the Stays tab
say it as "5 ready · 2 reserved (#1234)" ("4 ready · 3 reserved (#1234,
#1240)"; "2 reserved (Mike S. — by hand, 3 days ago)"; for an order and
a hold together "3 reserved (#1234; 1 for Mike S. — by hand, 3 days
ago)"); a group not for sale yet says the split, "1 of 2 reserved
(#1234)"; a group every fish of which is reserved "all 2 reserved
(#1234)"; nothing when nothing is reserved (every fish alive is then
ready, or waiting for its sale date — the badge says which). Pure:
`Reserve::ready()`, `stage_text()`, `stage_sum()` (a card line of
several groups), `reserved_text()` / `reserved_who()`.

**One rule for the badge — `Reserve::state()` (0.46.30).** Every screen
that shows a group's state reads it: the Board's tank cards (and how
their lines gather: `Board_Lines::state_key()`), the Board's counters
(`Admin::totals()`), the Stays tab's State column and its **For sale
now** filter (`Admin::badge_html()`, `Admin::stays_tab_rows()`), the
product screen's box (`Admin::product_stays()`), and the Front Desk /
Shop App phone (`Front_Desk::occupant()`). Each group is handed what is
held from it the same way everywhere (`Reserve::with_counts()`).

- **RESERVED** — every fish alive is reserved: by open orders (paid and
  Processing, On hold — a cheque —, a fulfillment box), by hand, or a
  mix; out of quarantine, **whether its sale date has come or not** (an
  invoice from the Invoices section is usually paid before the group's
  sale date: until 0.46.27 such a group stayed CLEARED, because the
  badge asked "for sale and nothing ready", and only a hold by hand —
  which needs a group for sale — ever showed RESERVED). On the Board the
  line is washed in the badge's purple (a soft tint behind the whole
  row); on the phone the fish's card gets a purple bar at its left edge.
- **CLEARED / READY, partly reserved** — the badge is the group's own,
  and a purple tag beside it says the split: "1 of 2 reserved (#1234)"
  (not for sale yet), "2 ready · 1 reserved (#1234)" (for sale). A
  sold-out group and an unsold group of the same fish and size are two
  lines on a card ("× 1 RESERVED", "× 2 CLEARED").
- **IN QT** stays IN QT even when every fish is sold (the treatment is
  what the room works on); its tag says "all 1 reserved (#1234)".
- **The counters**: a group sold out counts as **reserved** (its own chip,
  shown when there is one) and never as "cleared" or "for sale"; a
  group partly reserved still counts where it is — it has fish to sell.
- **A line of several groups** (the same fish, size and state gathered)
  adds each group's reserved fish **up to its own fish alive**
  (`stage_sum()`): two quarantine groups of 1, one with 2 held after a
  loss, the other with none, say "1 of 2 reserved", never "all 2
  reserved". The line's badge reads the whole line
  (`Board_Lines::badge_stay()`).
- **The Stays tab's "For sale now"** (*Ready now*) lists a group that
  can be sold now — its day has come and it stands in a Clean Room tank
  (`Reserve::sellable()`) — **with a fish left to sell**; a sold-out
  group (RESERVED), one on an unpaid invoice and one still in the Spa
  are left out, a partly sold one stays ("2 ready · 1 reserved").
- **The product screen's box** wears the same badge and tag, and its
  line of facts counts "2 for sale · 1 reserved" — fish reserved are
  never counted as for sale there; when every fish for sale is
  reserved it says so instead of "For sale now from …". (The facts the
  fish page is built from are not touched.)

**Held for an unpaid invoice — ON INVOICE (UNPAID) (0.46.30).** A fish
on an invoice from the Invoices section that is **published and not
paid yet** is held for that invoice, never "ready": it is the same fish
the invoice builder counts as "N on other open invoices", except
drafts (not sent to anybody yet) and an invoice whose product is no
longer published in the shop. Exactly: the fish lines of invoices in
the *published* state (`Invoices\Store::stay_holds()`); *paid*,
*withdrawn* and trashed invoices hold nothing. The same one rule reads
it (`Reserve::state()`: `on_invoice` beside `reserved`), so every screen
agrees:

- **ON INVOICE (UNPAID)** — a teal badge when every fish alive is on
  unpaid invoices (with some reserved by orders and the rest on
  invoices, nothing left to sell: RESERVED). Some, not all: the group's
  own badge with a smaller teal "on invoice (unpaid)" badge beside it.
- **A tag that says who and links the invoice**: "1 held for Maria
  Testwell's invoice (12/1/26), not paid yet" (the customer's name, else
  the handle; the day it was published) — on the Board's tank card
  line (the line washed teal when every fish is on an invoice), the
  Stays tab's State column, the product screen's box and the phone.
- **Counted as held, not ready**: "1 ready" on a line means the fish
  nothing holds; the Board's counters have an **on invoice (unpaid)**
  chip (never "cleared" or "for sale"); the box says "0 for sale · 1 on
  an unpaid invoice" and "None left to sell: …"; the Stays tab's
  **For sale now** leaves such a group out.
- **Paid** → the invoice's order reserves the fish as before (RESERVED,
  taken off the tank when it ships). An order **On hold** for an
  invoice (a cheque) already reserves its fish: they are not counted a
  second time. An order **Pending payment, Failed or Cancelled** leaves
  the invoice published (it can still be paid), so it still holds.
  **Moved to the Trash** (in the Invoices section, or its product
  trashed or deleted by hand) → the fish show as ready again at once:
  holds are read each time a screen is drawn, never stored, so there is
  nothing to clean up. (Since the look-over the badge's help says what a
  person does then: "If the invoice is cancelled (moved to the Trash)
  you are asked whether its fish go back for sale: the shop's stock
  changes only when you say yes.") The shop's stock is not changed by this (it is
  0 on purpose while the fish are invoiced): the box then warns "The
  tanks have 1 more than the shop has for sale … raise the stock on the
  product". Only a draft can be withdrawn, and a draft holds nothing.
- **Promised more than once — never hidden** (`Reserve::over_promised()`,
  `Reserve::over_text()`). Every invoice keeps its own tag with its own
  count, even when the invoices hold more fish than the group has free:
  one fish on two customers' invoices, an invoice for 2 when a split
  left 1 in the group, an invoiced fish logged as lost (its group
  closed), a fish a paid order took that is on an invoice too. Then a
  warning says it and what to do: "More fish on invoices than are here:
  unpaid invoices hold 2 of these fish, and only 1 here is not sold. If
  a fish moved to another tank, change its invoice line to that tank's
  group. If it died or was sold, take it off one invoice and tell that
  customer." — on the Board line as a short tag ("1 more on invoices
  than here", the sentence as its tooltip, the whole sentence under the
  opened line), the Fish groups tab, the product box (closed groups
  too) and the phone. The badge and the counters still count each fish
  alive once. The stock warning takes the fish an invoice holds beyond
  its own group off the fish free in the product's other groups, so the
  box never says "raise the stock" over a fish that another customer's
  invoice holds (after a split, the fish moved with the other group).
  Not changed: which group a paid order reserves its fish in (an order
  bought in the shop does not skip a group whose fish are invoiced; if
  that happens, this warning shows on that group).
- **The stock warning counts Clean Room fish only**
  (`Reserve::stock_warnings()`, `Reserve::stock_lines()`). Fish still in
  quarantine (a Spa tank, a temporary quarantine tank, a tank of no
  known room) are left out of the comparison: they are not for sale, so
  no line ever says "raise the stock" for them — a product whose only
  fish are 10 received three days ago, with shop stock 0, gets no line
  at all. When the shop sells more than the Clean Room tanks can cover,
  the line says so and names the fish in quarantine as not counted:
  "The shop has 1 more for sale than the tanks can cover (shop stock 2;
  fish in the tanks that are neither reserved nor on an invoice: 1; 10
  more are still in quarantine and are not counted — fish in quarantine
  are not for sale). Lower the stock…". On the Fish groups tab these
  **"could be sold twice" lines come first and are never cut off**; the
  other lines ("the tanks have more") fill what is left of 12, and the
  box says how many more there are: "And 4 more lines like these are
  not shown: … Open a fish's product to read its line (its Systems
  box)." The box (`Admin::stock_box_html()`) is a short list under a
  heading that counts it — "30 fish could be sold twice: the shop has
  more of them for sale than stand free in the tanks." — and scrolls
  once it is long, so thirty such lines never push the groups off the
  screen. When the fish in quarantine would cover what the shop sells
  (a fish put on sale ahead), the line ends "If you put this fish on
  sale ahead on purpose, leave it: nothing needs doing. If not, lower
  the stock on the product to match." With a filter on (one tank, *Ready now*, past due…) the notes
  are still worked out from every open group of the products listed, so
  a filter never makes the shop look over-stocked.
- **The stock warning** (the product box) only shows when the shop's
  stock and the fish nothing holds — not reserved, not on an unpaid
  invoice — still disagree, in plain words with what to do: "The shop
  has 2 more for sale than the tanks can cover (shop stock 5; fish in
  the tanks that are neither reserved nor on an invoice: 3). Lower the
  stock on the product to match, or check that every fish of this kind
  is logged in its tank under this product." When the tanks have more
  and a fish still needs identifying (a juvenile logged as this fish),
  the warning says so: "… 1 of them still needs identifying and may be
  a different fish — identify it (Fish groups tab or the phone), or set
  the stock on the product to match." (Never when the shop has more:
  an unknown fish cannot explain that.)

**Two unpaid invoices on one group: each customer keeps their own tag.**
When one of them has an order On hold (a cheque), that order's fish come
off the tag of the invoice *that order pays*
(`Reserve_Shop::with_invoices()` notes it as `invoice_of`, from the
invoice id the line carries; `Reserve::with_invoice_holds()`), so the
tag that stays names the customer who is still only on an invoice.
Before, the fish came off the oldest invoice first, which could leave
the wrong name. An order whose invoice is not known is counted as
before.

Only while *Reserve sold fish in their tank* is on, like every count
above. What it does not change: the shop's stock (never written), which
orders reserve fish, the automatic take-out when an order ships, the
Invoices section's tank picker, and the fish pages. Requests now reads
the same count as the screens (`Reserve_Shop::offer()`): a fish ON
INVOICE (UNPAID) or RESERVED for someone else is not free to offer, and
a fish still in the Spa is not "ready". `offer()` also says how many
fish are `alive` and, in `held_for`, whom the held ones are held for
where the site knows the customer (the invoice's customer, the account
of a hold by hand: user id, e-mail, how many) — staff code only, so a
request of that very customer keeps its place. When the holds cannot
be read it gives no answer (it throws): never "every fish is free" on a
failed read.

Not changed: which orders hold fish (open = processing, on-hold,
fulfillment; an order Pending payment holds none of its own, but when
a Batch combined-box order (*fulfillment*) lists it among its orders,
that box holds its fish; Completed / Shipped take the
fish out by themselves; Cancelled / Refunded / Failed release them),
Ship Day's list and the To do tab, and the shop's stock (invoiced fish
stay at 0 on purpose). The fish pages and Coming Soon already counted
reserved fish as gone (`Reserve::free()`), and the Invoices picker
lists them as reserved.

Three steps for an order, nothing logged by hand:

- **Reserved — when the order comes in.** Each fish line of an order
  that is *processing*, *on hold* or a combined box (*fulfillment* —
  read through the orders in it, as the feeding rule reads it) is given
  the tank group(s) it will come out of, **once**, and the choice is
  kept on the order item (`_fh_stay` = `{stay id: fish}`; a line of 3
  may be spread over two tanks). Which group, strongest first: the group
  the Invoices section tied the line to (in any water — a fish bought on
  an invoice while still in quarantine moves with its group); a group
  the same customer was **offered by a request** — only when it is that
  fish **in that size** (a Medium once offered never answers for a Large
  bought now); the same shop product
  **and** the same size; the same name, word for word, **and** the size.
  Only groups in **clean water** with **free fish** (alive less what
  other open orders already hold, and less what customers' **unpaid
  invoices** promise — see below); among several, the one that **ships
  first** — for sale first, then the earliest sale date, then the
  earliest check-in (the product page's own order), so the fish for sale
  longest goes first. A fish matched **only by its product or its name,
  with a size one side leaves open, is never reserved by itself**: it is
  "tank not known". A fish sold in **one size** is no guess (0.46.30): a
  line of a product WooCommerce calls *simple* (no sizes to choose from),
  bought with no variation and no size, is reserved in a group of that
  very product that has no size written down either — before this a paid
  order for such a fish was never reserved and its group never read
  RESERVED (`Sold_Line::exact()`, `Ship_Lines::item_facts()` `one_size`;
  `tests/reserve-one-size-test.php`). A sized fish, a name alone, or a
  group with a size written down while the product is simple stay "tank
  not known". So is a fish in no clean tank. **Fish promised on another
  customer's unpaid invoice are never taken** (after review, 0.46.30):
  the fish of a PUBLISHED invoice not paid yet (the same lookup that
  makes the badge ON INVOICE (UNPAID), `Reserve_Shop::invoice_holds()`)
  are not free for any rung but the invoice's own line (its Invoices
  link) — whatever size the fish comes in. A paid shop order takes free
  fish of another group of that fish instead, else its line waits on
  "tank not known" and the group keeps ON INVOICE (UNPAID). Once the
  invoice's own order (On hold) holds them they are counted once, not
  twice (`Reserve::promised()`, `promised_left()`, `plan()`'s last
  argument). An invoice withdrawn or trashed frees them: the shop order
  takes them on the next read (the reservations are worked out again at
  least hourly, and at once when an order, a fish or a tank changes).
  Until this, a paid order could take them (a sized fish always could;
  the one-size change let a one-size fish too) and the invoice was left
  "more fish on invoices than are here". Holds by hand follow the same
  one-size rule as orders: an account's own paid one-size order takes its
  hold, and a typed-name hold is suggested to a one-size order of that
  very fish (never another product). Such a line is asked
  again on every later read until its order leaves — logging the fish
  (or correcting its group's name) fixes it by itself. **A reservation
  never moves by itself** — stock must not drift; only the owner's
  *Pulled from a different tank* moves one.
- **Reserved is not an event.** The tank's count of fish alive is
  unchanged; "reserved" is worked out from the open orders (and the
  holds by hand) — the tank card on the Board, the phone's tank screen
  and the Stays tab say "5 ready · 2 reserved (#1234)". An order
  cancelled, refunded or failed before it left — or a line refunded to
  nothing — holds nothing any more: its `_fh_stay` stays on the item as
  history but no longer counts (only open orders count, and a line only
  up to the fish it still asks for).
- **Ready fish, wherever fish are offered**: the Invoices section's tank
  picker says "4 alive · 3 ready · 1 reserved (#1234)" (ready only for a
  group for sale; "reserved" counts the holds by hand too, named: "(#1234;
  1 for Mike S. — by hand, 3 days ago)") and warns when a line asks more
  than are not reserved (a paid invoice is an order:
  it counts there as reserved and no longer as an open invoice; an
  invoice whose order is not paid yet — on hold, a cheque — still counts
  as the open invoice, and its order's fish are not counted again as
  reserved: never twice); the phone's Move sheet says how many of the
  group are not reserved (a whole group takes the reserved ones along; a
  part moved off leaves them in the group); the Requests job offers only
  fish nothing holds.
- **The shop's stock** is never written. Where it disagrees with the
  tanks, the product's *Clean room* box and the Stays tab say so: "Shop
  says 5 in stock, tanks have 3 ready" — with "(+2 not for sale yet)"
  when some fish nothing holds are not for sale yet; it warns when the
  stock differs from both together, as before (a product that counts its
  stock as a whole, or each variation that counts its own, by its
  size).
- **Pull today — on the To do tab and the phone's day list.** The orders
  going out today (the feeding rule's: delivery date tomorrow,
  processing / on hold / combined box / shipped), by building → tank →
  fish → order: "Tank 121 — 2 × Yellow Tang Medium (#1234), 1 × Flame
  Angel Small (#1240)", with the count "8 fish today · 2 shipped" ("·
  all shipped" once every one left — the same words however long the
  fish wait in their bags for a label). A line whose order has left (or
  whose fish were already taken out of that tank) reads ticked and
  greyed, **Shipped**. Fish with no tank are listed **one row each**
  under "Tank not known" with a short hint of Pull today's own (log the
  group — or correct one already there under another name first — and it
  is reserved by itself); when the feeding line right above already
  gives the hint, Pull today does not repeat it. A fish whose order has
  left is ticked there too and offers no tank to pick (an order gone
  before the switch-on is never written; one gone after it is on the
  not-found list). Inverts in no tank are named apart, quietly.
  It is the same orders and the same fish (refunds netted, "not
  available" left out) as the Batch Manager's printed pick list for that
  day — which names the tank beside each fish from Batch Manager 10.40.2
  on (*Pull today up front*, below). **A
  list to work from, not a thing to tick**: nothing is written from it
  but the owner's corrections below.
- **Shipped — by itself.** A reserved line has **left** when a
  ShipTracker shipment names its item (or a shipment with no item list
  exists for its order), the order is *shipped* or *completed*, it is
  marked a **local pickup** or **"went in another order's box"**
  (`_fst_ship_mode`) — or the combined box it is in went out. Then each
  of its groups gets **one `sold` event** with the note
  `order:<order id> item:<item id>` (`…:<n>` for a fish of an invoice
  kept as one line) and the fish it holds. It is written as the
  **difference** between what is wanted and what that note already took
  out of that group (its events are read by stay id), so it can run any
  number of times: saved twice, nothing changes; **tracking removed** or
  the order moved back to processing — the difference is negative, and
  the fish are put back (a `sold` with a negative count, as an undo is).
  A **refund after the box left** (a fish dead on arrival) changes
  nothing, nor does the order then turning *refunded*. An event somebody
  undid by hand is respected: that group is left alone for that line.
  **Never more than the group has alive** (the phone's own check): such
  a line is written nowhere and goes to the not-found list. A
  **cancelled, refunded or failed** order never gets a fish taken out —
  even with its item on a shipment — and never has one put back. The
  event is dated at the **start of the ship day** (the day before the
  delivery date) when that is today or the two days before and the
  group was there then — the fish were pulled that day, so a recount
  logged between the pull and the label already counted them gone and
  they are not taken off twice; otherwise it is dated now.
- **What has gone first.** When an order leaves, its fish are taken out
  **before** anything else is worked out — so they never look free for a
  moment and are never given to another open order. A line that has
  gone but whose events are not written yet (a box sent while the order
  still reads open, found by the sweep) still holds its fish: they are
  not free. A line that has gone is **never given a tank by itself**
  afterwards — if its tank was not known while it was open, it is "not
  found", never taken out of a group logged after it left. Only a line
  nobody looked at while open may still get one as it leaves, and only
  when it is sure it left after the switch-on (its order came in after
  it, or it was open until that very change and nothing else says it
  had gone).
- **One at a time.** Every write (the order hooks, the sweep, the
  corrections) holds a lock (`fishotel_cleanroom_reserve_lock`, an
  option added atomically; a lock older than two minutes is taken over).
  A request that finds it held does nothing — the hourly sweep catches
  up — so an "add tracking" and the sweep never both write.
- **When it runs.** On the order hooks — a status change, a note
  (ShipTracker writes one when tracking is added, also for a partial
  shipment, and when an order is marked a local pickup or in another
  box), a refund, a new order — **at the end of the request**, in
  wp-admin and cron; on the storefront (checkout) a hook only drops the
  cache, and the next read reserves the order. An order leaving the open
  statuses is worked wherever it happens. Every read (Board, To do,
  phone, Invoices picker, Requests job) reserves what is not reserved
  yet — orders already open when this was switched on are reserved too.
  And an **hourly sweep** (WP-cron `fishotel_cleanroom_reserve_sweep`)
  looks again at the orders whose fish were taken out in the last 7
  days and the orders changed since (never before the switch-on) —
  removing tracking in ShipTracker fires no hook. The sweep is armed
  while the tick is on, and dropped when it is off, the section is
  switched off or the plugin is deactivated.
- **History says "Shipped".** History reads such an event "Shipped ·
  order #1234 (2 fish)", a put-back "Back in the tank · order #1234 (2
  fish)"; the Events tab's chip says **Shipped** (or **Back in the
  tank**) instead of the type, with the order and a link to it. A sale
  logged by hand keeps "2 shipped".
- **Not found.** One line on the To do tab, "Could not find a tank for
  4 fish that shipped", opens the list — fish, order, the day it was
  found, why (its tank was not known, or its tank has fewer alive) —
  with **It was tank…** (a clean group of that fish: writes the event
  the same idempotent way and keeps it as the reservation), **Ignore**
  (never shown again) and **Ignore all**. Only lines that left after the
  switch-on are ever listed.
- **Pulled from a different tank.** On a Pull today row: the other clean
  groups of that fish; picking one moves that row's fish of the
  reservation — before the order left, also **some of them** only (the
  line is then split over the two tanks) — and, when the line already
  shipped, puts them back in the old group and takes them out of the new
  one (both by the same difference).
- **The hand "Shipped" on the phone** still works as before; on a group
  that holds fish for an order its sheet says "2 of these are reserved
  for #1234 and will come off by themselves when it ships." ("… when they
  ship" for several orders) — so they are not taken out twice; fish held
  by hand never come off by themselves: "2 of these are held by hand for
  Mike S. — release the hold once they go."
- **The feeding rule** asks the reservation first: a line held in its
  group(s) is located there before the Invoices link and the ladder
  (`Sold_Line::stays()`'s first rung, *held*).
- **The fish order's Numbers** already count the `sold` events of its
  groups, so they become real by themselves (they do not split "shipped
  on orders" from "logged by hand").
- **Install safety.** The first time it runs, the switch-on time is
  stored (`fishotel_cleanroom_reserve_since`; switching off and on again
  keeps the first). A line is only ever taken out of a tank when it was
  **seen open** after it (`_fh_stay_seen` on its item, written by the
  read or the hook that reserves it): an order already shipped or
  completed when this was switched on is never reserved, never written,
  never listed — and *It was tank…* refuses it too. Nor is a line that
  had **already gone** at the switch-on while its order still read open
  (a partial shipment before it), an order **shipped before and moved
  back** to processing after it, or an order still open whose
  **delivery date had passed** (it went out and was never marked: a line
  of an order that came in before the switch-on, never looked at, with
  its delivery date today or earlier is left alone for good; an order
  inside a combined box has no date of its own and is read with the
  box's).
- **One tick**, Settings → Numbers: *Reserve sold fish in their tank and
  take them out when the order ships*, **on by default**. Off: nothing
  is reserved or shown, there is no Pull today, no event is written and
  no sweep runs (the events already written stay).
- **Cost.** No table, no column. The reserved counts are one transient
  (`fishotel_cleanroom_reserved`, an hour) dropped by a status change, a
  note, a new order, a refund, items saved in wp-admin, an order
  trashed or deleted, a line's status written on its item, a tank group
  logged, moved or cleared, and the tick saved — **not** by every order
  save (ShipTracker saves orders often) nor by a loss, a count or a note
  logged on the phone. A miss reads the open orders once (the newest 400
  — they ship soonest — the lines through the Lost Fish reader) and
  writes the reservations it adds. WooCommerce reads those orders with
  their meta, lines, line meta, products and refunds in a few queries;
  what is asked here is asked **once per read, not per order**:
  ShipTracker's shipments of every open order in one query on its own
  table (`Store::shipment_rows()`, handed to the Lost Fish reader for
  that read only: `Orders::prime_shipments()`, forgotten after it — the
  pull list and the feeding read of tomorrow's lines do the same), and
  the Requests offers naming an open clean group in one read
  (`Requests\Store::offered_to_stays()`) instead of two searches per
  order with a fish still to place. A table that cannot be read, or an
  older Requests section, falls back to one order at a time. Today's pull list is a second
  transient (`fishotel_cleanroom_pull`), dropped with it and whenever an
  order is saved: a warm Board, To do tab or phone reads no order at
  all. Tracking added to an order whose fish are all reserved reads only
  that order. Nothing per tank per page load; nothing on the storefront
  but the hooks dropping the cache. The not-found list is one option
  (`fishotel_cleanroom_reserve_lost`, the newest 200).

### Reserve by hand

"Or I should be able to mark it reserved. In a perfect world I could note
who reserved it…" — a forum member, a phone call, a customer paying on
Friday.

- **Reserve…** — on a group of a tank card on the Board (open its line)
  and on a group on the phone: **how many** (never more than are
  **ready**: a group not for sale, or with every fish already held, offers
  none — and the fish on the Invoices section's open invoices are not
  ready either), **for whom** — the shop's customers found by name or
  e-mail as you type (their name and e-mail are then read from their
  account, "Mike S."), or any name typed — and a short **note** ("paying
  Friday"). Under the name it always says which it is: "Tied to the
  customer account of Ann B. — their own paid order takes these fish", or
  "A name typed, no account…" (a customer picked and then the name edited
  becomes a typed name, and it says so). Only somebody WooCommerce lets
  see its customers (`edit_shop_orders`) gets the customer search and may
  tie a hold to an account; anybody else with the Clean Room types a
  name.
- **Shown wherever reserved counts show**: "5 ready · 2 reserved (Mike S.
  — by hand, 3 days ago)"; with nothing ready, "all 4 reserved (…)" and
  the group's badge says **RESERVED**, never READY (Board, phone, Stays,
  the Invoices picker) — the same rule as for orders (`Reserve::state()`). The held fish are **not ready**: no order, no
  invoice of the Invoices picker, no request of the Requests job and no
  "not reserved" count of the Move sheet counts them. A **move of part
  of a group** never takes held fish along: at most the fish nothing
  holds may move off ("3 of these are held by hand for Mike S.: move at
  most 2, move the whole group (the hold goes with it), or release the
  hold first").
- **Not an event**: the fish alive are unchanged; nothing is written in
  the tank's history. **Not on Pull today** — no order is behind a hold.
- **It never runs out by itself.** Its age is shown ("3 days ago"); a
  hold of 14 days or more stands out. **Release** — on the group (Board,
  phone) and on the To do tab's **Held by hand** list of every hold (tank,
  fish, who, how many, how long, the note) — ends it: its fish are ready
  again. A hold never just vanishes: **Ended lately** under that list
  says for a week who it was for and why it ended ("taken by order
  #1240", "released", "shipped by hand"). Fish of a hold shipped by hand
  on the phone ("Shipped"): tick "These were held for Mike S." and the
  hold goes down by them in the same step.
- **Orders first, never more than alive.** Holds count with the orders'
  reservations; when fish die, a hold shrinks (the older hold keeps its
  fish first) — never an order, and at once (a loss, a recount or a hand
  "Shipped" in a group with a hold drops the cached counts). The list
  says "only 1 still in the tank for it" ("none of its fish is left in the
  tank — release it"); a hold whose group closed holds nothing and says
  "its tank group is gone".
- **When that person orders.** A hold for a **customer's account** is
  taken by **that customer's own paid order** (same account, or the same
  e-mail on a guest checkout) for **the same fish in the same size**: the
  order's line is reserved in the hold's group, the hold keeps what is
  left over and closes when nothing is ("taken by order #1240" — said on
  the order too, in a private note: whose held fish, which tank, since
  when). **Every paid order takes its customer's held fish first**; only
  then does an order of theirs **not paid yet** wait for what is still
  held (it is given no others for them, and they stay held) — so an older
  unpaid order never leaves a newer paid one without them. The hold is
  closed before the order's line is written: a request that dies between
  the two leaves the line short, reserved anew on the next read — never
  the same fish counted for both. **Never another customer's order.** It is the reservation's **top rung, before the Invoices
  link**: the hold is the owner's promise to that person, and the
  Invoices picker never offers held fish, so an invoice for them names
  the same group (same answer) or another one picked only because the
  held fish looked taken — taking the hold first keeps one set of fish
  for one customer.
- **A name typed is never matched by itself.** When an order of that fish
  in that size comes in after the hold (paid or not, whoever placed it),
  the To do tab asks "Is #1240 the order for the fish held for Mike S.?"
  — **Give them the held fish** (one tap: the line is reserved in the
  hold's group first, its other fish stay where they were, the hold closes
  "taken by order #1240", and the order gets a note) or **Not this order**
  (not asked again for that hold). The button is checked again when it
  is pressed: only a line of **the held fish in the held size**, and a
  hold for an account only to **that customer's own order** — a stale or
  hand-made request is refused, never a wrong fish on a line.
- **It follows its group**: a hold names the group (stay id), so a whole
  group moved to another tank takes its holds along; a part may move off
  only with fish nothing holds (above).
- **Storage**: one option, `fishotel_cleanroom_holds` (not autoloaded):
  `{ next, holds: { id => { stay_id, qty, who, user_id, email, note, at,
  by, closed, why, taken, not } } }` — no table, no column, no event
  (a hold is not one), no order item (a hold has no order). At most
  **300 open holds**: a new one beyond is refused with what to do, none is
  ever dropped; only closed holds are trimmed (the newest 100 kept as
  history). Every write holds the same lock as the reservations.
- **The tick** (*Reserve sold fish…*) off hides every hold and refuses a
  new one; the option is kept untouched, and on again shows them all.

`class-holds.php` is its rule, pure (made only from ready fish, counted
with the orders — orders first —, the account rung's holds, taken,
released, the suggestions, the cap); the edge is in `class-reserve-shop.php`
(`hold_create()`, `hold_release()`, `hold_give()`, `hold_dismiss()`,
`customers()` — WooCommerce's customer search, else WordPress's users);
the phone posts the acts `hold` and `release` and searches customers
through its own suggest read (`kind=customers`), so the Shop App's gate
keeps its four actions.

How it is built: `class-reserve.php` is the rule, pure (which group, how
many, the counts, whether a line left, the difference, the gate, the
pull list, the words); `class-reserve-shop.php` is its edge (the order's
head and lines through `Ship_Lines`, its shipments through the Lost Fish
section's `Orders::shipments()`, the item meta, the hooks, the sweep,
the events through `record_event()`, the not-found list);
`class-admin-reserve.php` takes the To do tab's corrections and the
holds' buttons (admin-post `fishotel_cleanroom_reserve`: pick, ignore,
ignore_all, hold, release, give, not). Other sections read the counts
through `Reserve_Shop::counts_for( $stay_ids )` (stay id → `{ qty,
orders, hand, holds, who }` — qty counts the holds by hand too; who is
"#1234; 1 for Mike S. — by hand, 3 days ago" —, empty while it is off).
The Requests section reads `Reserve_Shop::offer( $store, $settings,
$stays )` instead (stay id → `{ free, ready }`): the fish nobody holds —
no open order, no hold by hand, no unpaid invoice — and whether they are
ready by the one rule (`Reserve::sellable()`).

## Fish orders (the tab once called Supplier orders, and Arrivals before that)

What the workbook's "Recieved (N)" sheet held: one **fish order** per
delivery (ref `YYYY-N`, supplier, origin, order and received dates,
status draft → ordered → received → closed, the Spa building it lands in,
the cost mode and the money: tariffs, domestic flight, import & re-ox
fees, credit, the markup for the target price and the "worth it"
margin threshold) with its **lines** (species — picked from the species
list and the products, or typed, or ticked **??** for a fish nobody
knows yet —, its **size**, ordered, received, per box or bags, the
**box** it came out of and the **percent of a box** it took, the
supplier's price, DOA, survived, the Spa tank — and what the fish sells
for, which is no longer typed: see *The shop price is read*). The
costing replicates the sheet exactly (`class-costing.php`, pure):

- **box mode** — fraction = the line's percent of a box ÷ 100 when one
  is typed (see *Percent of a box*), else received ÷ per box (the
  line's, else the species list's, else 24; 0 when nothing was received
  either way) — every older and imported order keeps that rule and its
  numbers; fees per box =
  (flight + import) ÷ Σ fraction; landed = received × price × (1 +
  tariffs ÷ Σ(received × price)) + fraction × fees per box — tariffs by
  goods value, the flight and import fees by box space;
- **bag mode** — units = bags when typed, else received; per bag =
  (flight + import + tariffs) ÷ Σ units; landed = units × price + units ×
  per bag;
- per line: landed per fish = landed ÷ received; the target price = per
  fish × markup (4) to the nearest 5 — the column the sheet heads
  "400%"; profit = received × worth − landed; margin = profit ÷ landed;
  worth it when the margin is above the threshold (2.75) — said plainly
  on the page: **"Worth it when the shop price is more than 3.75× what
  the fish cost landed"** (1 + the order's own threshold; the rule and
  its 2.75 are the sheet's, only the wording is new); revenue = worth ×
  survived; DOA cost = DOA × price;
- per order: total = Σ landed; grand total = total − credit; revenue; up /
  down = revenue − grand total; fill = Σ received ÷ Σ ordered; survival =
  Σ survived ÷ (Σ received − Σ DOA), undefined until a survivor count is
  known; DOA rate = Σ DOA ÷ Σ received; the sheet's DOA cost = Σ DOA ×
  price + Σ DOA × fee rate — in box mode the fee rate is a *whole box's*
  fees, a carry-over from the bag version. The order's panel therefore
  shows the per-fish figure as **DOA cost** — each DOA fish's price plus
  its own share of the fees (fees per box ÷ per box, or the line's
  percent of a box over its fish) — and the sheet's figure is kept,
  labelled as the old sheet's, in the full list under the lines;
- every division is guarded (an undefined ratio shows "—"); full float
  precision inside, rounding only on display and when a figure is
  stored.

### The supplier reaches the groups (0.46.36)

An order checked in while its Supplier box was empty left its groups
without a supplier, and typing the supplier on the order later did not
reach them. Now a Save of a fish order with a supplier gives it to the
order's groups (every group on one of its lines — split-off and tied
ones too) whose supplier is still empty, and the message says how many:
"3 groups of this order in the tanks took the supplier Reef Supply Co."
A supplier a group already has is never overwritten (change it on the
Fish groups tab); an order with no supplier changes nothing
(`Admin_Workbook::supplier_to_groups()`, `tests/supplier-fill-test.php`).
When the Save goes first for **Check in received fish**, **Tie** or
**Correct the fish…** — whose own request reloads the page — the page
posts `then` with the Save, and the sentence goes into the reloaded
page's green message (after what the action itself says there;
`Admin_Workbook::carry()`, read by `take_flash()`). Until 0.46.37 it was
lost with that reload. When that action is refused, the page does not
reload and the sentence was already shown beside Save: it is dropped
(`Admin_Workbook::follow_on_done()`), never shown again on the next page
opened.

### The forum thread link

"Add a link to the Forum for the order so I can tie it back to where I
did the custom order." The order's top card has a box **Forum thread
link (optional)**: one whole web address, `https://…` (or `http://…`) —
copied from the address bar while the thread is open. Anything else (a
few words, two addresses, an address without its `https://`, a
`javascript:` or `mailto:` link) refuses the Save in plain words with
nothing saved, and the page keeps what was typed (`Orders::forum_url_in()`).
An address longer than the 255 characters an order keeps is refused the
same way, the message naming its length; the box itself never cuts one.
A saved link shows under the box as **Open the forum thread**, which
opens in a new tab, and on the Fish orders list as a small **forum
thread** link on the order's row; the orders export carries it as the
last column, `forum_link`, of both sheets (so the lines CSV has it too).
An emptied box removes it. When the link is empty and the order's Notes
hold exactly one web address (the owner pasted it there before the box
existed), the card offers **Move this address to the forum thread link**:
the click takes the address out of the Notes — the other words stay, a
line that held only the address goes, a full stop after it stays with the
sentence (`Orders::notes_address()`, the page's `notesAddress()`, held
together by `tests/fixtures/forum-addresses.json`) — and puts it in the
box; Save keeps it. Nothing moves by itself.

It is staff only: it is stored on the order (`fh_orders.forum_url`,
schema 1.8) and read by the order page, the list and the export — never
by a customer's page, the fish page's public answer, the invoice dates,
the phone or an e-mail (`tests/forum-link-test.php` scans them). It is
the Systems section's own field; the Events section's forum links are
not used. A Save from a page without the box (an older tab) and the
workbook import leave a stored link alone; an order without one is
unchanged.

### Fish already in tanks: tie them to their order

"I added a bunch of fish manually so I messed everything up the first
time I used it… I think I manually added all of them instead of doing it
through the orders page like I should have."

Fish that came on a fish order but went into tanks by hand (*Add fish
already here*, or Arrival on the phone) stand in groups that belong to
no order: the order's Ready to ship day does not reach them, the order's
figures and the stats per batch do not count them, and **Check in
received fish** would put a second group of the same fish in a Spa tank.
`class-tie.php` (`Tie`) ties such a group to the order **line** its fish
came on, after the fact, without moving a fish.

**Where.** The fish order page, between the Ready to ship card and the
order's fields: **Fish of this order that are already in tanks**
(`views/order-tie.php`, data from `Admin_Workbook::tie_panel()`). It is
shown only when it has something to say: a line of the order is tied
already, or a group added by hand **could be** the fish of a line that
has received fish and no group of its own (or whose own checked-in group
was taken back whole) — `Tie::panel()['any']`. An ordinary order waiting
for its check-in, with no such group anywhere, shows no panel. For each
such line ("Line 1 · Test Tang · M — received 6, 1 DOA → 5 alive on
arrival") it lists the groups that **could be** its fish, each with a
tick box:
"#45 · 3 in Tank 121 + 2 split off into Tank 122 · received 12-01-26 ·
added as already here". A group and every group split off it are one
choice (they are tied together). **Another group…** lists every group
added by hand that is on no order, by fish name (newest first within a
fish), when the guess is wrong; a line with no likely group mentions it
only when that list is not empty. A group picked there that holds another
fish or size than the line gets the same sentence as a listed one ("#40
is Test Anthias (M); line 6 says Test Mandarin (M). Tie it only if these
are the line's fish."), under its row and in the question
(`Tie::mismatch_text()`, the page's `tieSameFish()`), and the tie's
answer says it again with "If that is wrong, press its Undo on this
page.". A group ticked on two lines is refused by the page before the
question ("#30 is ticked on lines 7, 10. Untick it on all but one
line.", `tieDoubles()`) and by the server once. Under the
ticks one sentence counts: "5 fish in the ticked group — this line
received 6 (1 DOA). That fits." / "… more than the 6 this line
received …" / "… 3 more may stand in another group …" / "2 groups for
this line: …" (`Tie::count_text()`, the page's `tieCount()`: the same
templates, held together by `tests/fixtures/tie-counts.json`). While a
ticked row of the line carries the another-fish sentence, the count
never says "That fits." (`fitsOther`) and the line's "No group … looks
like these fish" is hidden (`tieWarned()`). After a tie the page reloads
at its top, where the answer is (`reloadAtTop()`). One
button: **Tie the ticked groups to this order** (the order is saved
first, then one question lists every tie and its count).

**How a match is found** (`Tie::could_be()`, `Tie::not_likely()`, pure):
- *could be* — the same fish (the same product, or the same name: the
  line's, or what its label said), any size; added by hand (source
  existing / manual / qr / voice) and on no order line; put in a tank on
  or after the order date (its Received day, else the day it was typed
  in — the shop's day, since 0.46.35; it was the UTC day before, a day
  late for a group typed in on an evening; an order with no order date: 60 days before its Received date), no
  more than 60 days after the order was received (so an old order does
  not list every later group of the same fish), and open, or closed no
  earlier. A "??" fish only matches another "??" of
  the same words.
- *likely* — could be, and the same size (a line with no size takes any),
  a KNOWN Received day between the order date and a week after the
  order's Received date, not a "??".
- ticked by itself only when it is the line's ONLY likely group, likely
  for no other line, and holds no more fish than the line received.
  Every other group says why it is not ticked ("size L here, the line is
  M", "Received day unknown", "it holds 5 fish, more than the 3 this
  line received", "its tie to this order was taken back (Undo): tick it
  again only if that was a mistake" — `Store::hand_stays()` gives each
  group `untied`, `Tie::untied_orders()`).
- Stock added with *Add fish already here* and an unknown Received day
  counts as made on the day it was typed in, so around the time the
  tanks were first filled in it *could be* the fish of every order of
  that fish placed before that day: expect to tick "these are different
  fish" on such orders.

**Said before the tie**, per group: its own Ready to ship day stays (the
order's day will not apply to it) or the order's day becomes its day;
another fish or size than the line ("#60 is Test Goby (S); line 7 says
Test Goby (M) … "Correct the fish…" on the line will reach this group
too"); a Received day unknown (the tie does not set it: Fish groups tab,
Edit → Received); its supplier becomes the order's; fish shipped out of
it stay shipped; a split-off's own Ready to ship day ("#46 (split off)
keeps its own Ready to ship day 12-16-26."). And for the whole panel,
what customers may see change (`Tie::customer_text()`): stock, products,
prices and shop orders stay as they are; nothing already sold or held
changes, but a tied group without its own Ready to ship day can be held
and sold from the order's Ready to ship day, as a checked-in group would
(it was never ready before: it had no day); the customer requests that follow these lines
move on as after a check-in — to "in quarantine", and once the fish are
ready to ship the customer can be told by e-mail as the Requests
settings say; with Settings → real quarantine dates on, a tied group
without its own day shows the order's day on its fish page, and invoice
lines name the order's origin.

**What a tie writes** (`Tie::tie()`, under the lock `tie-orders` that
every tie, every Undo of a tie and every check-in take; a database that
cannot lock goes on — the conditional write below is the guard):
1. FIRST, on the family's first group, one History entry (a `note`
   event `tied:` + JSON v1: the order, its ref, the line and its number,
   the groups, whether the line becomes the group's own, each group's
   supplier, order ref, landed cost and own Ready to ship day before,
   what the tie wrote, the line's group and tank before). So a tie never
   exists without its Undo.
2. Each group of the family: `order_line_id`, and the order's supplier,
   ref and landed cost per fish (as the check-in writes them) —
   `Store::claim_stay()`, a conditional UPDATE `WHERE order_line_id IS
   NULL`: a group another page tied meanwhile is refused.
3. The line, when it has no group yet (or only an empty checked-in one):
   its `stay_id` = the family's first group, its tank = where most of the
   family's fish stand. A further group for a line that is tied already
   is allowed (it is not the line's own).
4. A short History entry on every other group of the family ("Tied to
   the fish order with group #45 (its History entry has the Undo)").

A write that fails puts back what was written and marks the entry undone
("Group #45 could not be tied. Nothing was changed. Try again.").
**Never written:** the tank, the counts, the Received / Finished QT / own
Ready to ship days, the group's source, any event but those notes, the
order row, the line's typed counts, reservations, holds, shipped records,
any product, stock, price, option or shop order. The typed DOA is not
written as a loss: those fish never reached a tank, and the shop's stock
is not lowered.

**The answer**, one line each (`Tie::tie_message()`; the notice keeps
its lines): the refusals first, each once; "2 groups tied to fish order
2026-3:", one line per tie ("#45 (+ #46) → line 1 (Test Tang · M)"), a
count that does not fit, "Their fish stay where they are. Each has its
own Undo on this page and on the History tab." (one group: "Its fish …
It has …"), the own Ready to ship days once ("These groups keep their
own Ready to ship day: #45 12-05-26, #51 12-08-26. To use this order's
day (12-15-26) instead, press "Use the fish order's date" on this
page."), and, when every line that received fish now has its group and
the order is still "ordered", "… The order stays "ordered" until you set
its status to "received" (Status, then Save)." The page shows it once:
a reply whose words are kept for the reloaded page (`flashed`) is not
alerted too (`replyAlert()`).

**Refused, in words:** a group ticked on two lines; a group already on
an order ("Group #45 is already tied to fish order 2026-3. Undo that
first …"); a split-off on its own (tick its group); a group from a fish
order; a line that received nothing; a line checked in from the order
whose group still holds fish ("If #88 is a second copy of #45, undo
#88's entries on the History tab first (its DOA, then its arrival); then
this line can be tied to #45."); at most 200 groups per press.

**After the tie** the order counts the group as if it had been checked
in: `Store::line_figures()` / `Tie::line_figures()` mark the line's own
group `tied`, and a further tied group `own_arrival` (its arrival adds
up, a split-off's never does — `Orders::with_sisters()`); DOA is counted
once (`Tie::line_doa()`): the losses noted "doa" on the groups + the
typed DOA that never reached a tank (received − arrived, at most the
typed DOA) — so "the dead one was left in the bag" and "all were put in,
one logged dead on arrival" both read DOA 1. The order's Ready to ship
day applies through the line (the batch join), unless the group has its
own day — it keeps it, the message says so, and the panel offers **Use
the fish order's date (12-20-26)** for the group and for each split-off
with a day of its own (the Fish groups tab's own act; its answer, with
the Coming Soon reminder, is shown before the reload). A tied line names
every group of it ("Line 3 is tied to #26 (Tank 121, 3 alive) + #27
split off (Tank 122, 2 alive) since 12-12-26.", `Tie::family_on_line()`)
and the day it follows ("It follows this order's Ready to ship day
12-15-26."). The *Fish already here* card counts tied groups apart ("2
groups (11 fish) added as already here are tied to their fish orders now
and counted with those orders, not here." — the words the panel uses for
that source).

**The Undo** (`Tie::undo()`, the History tab's Undo of the entry —
`Admin::stay_undo()` sends a tie there — or Undo on the panel): every
group of the family still on the line (groups split off since too) goes
off it, and each field goes back where it still holds what the tie wrote
— one typed since stays, and the message says so ("#45 keeps the
supplier typed after the tie: Test Lagoon Co."); the line gets its old
group and tank back; then the usual "undo of #<id>" entry. Refused while
it is the line's own tie and another tie on the line stands ("Group #46
is tied to this line too. Undo that tie first …"). Safe to press twice:
a group no longer on the line is left alone, and when the History could
not mark the entry undone the next press only marks it; an entry marked
undone whose group still stands on its line (a stray marker) is put back
all the same; an OLD entry whose group was tied again since only gets
its marker ("… that later tie stands, with its own Undo.",
`Tie::later_tie()`). A part that could not be put back is said and the
entry is not marked (its Undo stays offered). An own Ready to ship day
dropped after the tie is named ("… was dropped after the tie … Undo
that History entry too to get 12-18-26 back."), and so is a fish
corrected since ("#45 is Test Blenny now ("Correct the fish…" after the
tie); it was Test Tang. The Undo does not change its fish back …"). The
History tags the undo "Tie taken back", and its Undo of a tie asks the
tie's own question. The phone's Undo never takes a tie back. A tie is in
force only while its entry is the group's latest tie, not undone, and
the group still stands on its line (`Tie::active_tie()`); only real tie
entries count (`Tie::decode()` checks the JSON), and a note typed on the
phone or the Fish groups tab that starts like one — or like an undo
marker, "undo of #…" — gets a space in front (`Tie::typed_note()`).

**The guard on Check in.** When lines of the order could be fish already
in tanks (the panel's *could be* test, `Tie::looks_here()`), **Check in
received fish** first shows a box under the toolbar: "Wait — some fish of
this order look like fish already put in tanks by hand:" with each line
and its groups, a tick "these are different fish — check them in too"
per line, and **Check in 1 line (line 6 Test Mandarin)** — the lines it
would check in, named up to three (`guardGoText()`) — / **Go to the
panel** / Cancel.
The server holds them back too (`Admin_Workbook::checkin_request()`,
`Orders::check_in()` `$opts['skip_line_ids']` → `held`): "2 lines not
checked in: their fish look like groups already in tanks (line 1 → #45;
line 2 → #51). Tie them under "Fish of this order that are already in
tanks", or check in again and say they are different fish." Then the
question names the Received day the check-in really uses
(`Tie::checkin_day()`, the page's `checkinDay()`): "… received on
12-01-26 (this order's Received date) …", "… received today, 12-12-26
(this order has no Received date yet: it will be set to today) …", or
"… received today, 12-12-26 (the Received date 12-20-26 is still to
come, and a check-in cannot be in the future) …". The workbook import
calls `check_in()` without the option: unchanged.

### The order page: Entry and Numbers

"You have a million things to fill in for the fish… the table is
massive, I have to scroll to the right a bunch and I am on a 4k
monitor." — "Anything I don't fill out I don't need here. Numbers are
just the things you calculate and things I want to know from the
business side. The entry is the working side. The day I am slammed I
need an easy way to get these entered into the system and where they
went."

The order's lines are ONE table with **two views**, switched by two big
tabs above it:

- **Entry** — only what is typed: # · Fish · Sci name · Size · Ordered ·
  Received · Cost (the supplier's price) · DOA · Box # · % of box · Tank
  (bag mode: Bags in place of Box # and % of box). The number boxes are
  as narrow as their numbers and the table has fixed widths, the fish
  taking what is left: a whole row fits a 1280-px window without
  sideways scrolling, and a 1024-px one too (also a 1280-px window
  zoomed to 125%: the scientific name then gives up its column and
  **reads under the fish** — never out of sight —, its field behind
  *More columns*). **More columns** — a small switch in
  Entry's head — adds what is rarely typed: fish per box, the survivors
  of an order that was never checked in, and the supplier's **code**
  (kept in the line's notes as `[code …]`, where an import writes it;
  the field edits it there). The switch is remembered, so a row **still
  fits 1280 px with it on** (the other columns tighten); only on a
  narrower window does the table then scroll. **The column headings
  stay in sight** while the lines scroll, like a frozen top row in a
  spreadsheet: under WordPress's admin bar at every width. A table wider
  than the window (More columns or Numbers under 1280 px, Entry on a
  phone) keeps its width and the page scrolls sideways — never a box of
  its own, which would carry the headings out of the window once it
  reached its end. An open
  fish search list lies over them; printing is unchanged.
  **Boxes still needed before check-in** (0.46.38.1): on a line with live
  fish (Received − DOA above 0) the Tank box while it says "auto" and the
  Size box while it says "—" get a faint red tone, with the title and
  screen-reader words "needed before check-in"; it goes as soon as the
  box is filled (live, as he types) and comes back if it is emptied. A
  split line counts as having a tank; a line with nothing received, with
  every fish dead, or already checked in needs nothing. Beside *Check in
  received fish*: "3 lines still need a tank or a size", a link to the
  first (`neededOf()`, `neededText()` in `js/order-entry.js`). "auto" is
  still allowed — the check-in question names those lines: "Lines 4, 9:
  no tank chosen — the site picks one." (`autoTankText()`).
  **Did not come** (0.46.38.1): once any line has a Received number above
  0, the lines whose Received is 0 are shown at the bottom under a
  divider row "Did not come · N", dimmed, in their own order — in Entry
  and Numbers. Display only (`shownOrder()`): the line numbers (#), what a
  Save posts (`packLines()` / `postOrder()`: line order) and the totals
  never change; rows move when the page loads and after a successful
  Save, never while he types; Enter and Tab follow what is shown; *Add
  line* puts a new line above the divider. An order with nothing
  received yet shows no divider. The divider is an ordinary row: it
  scrolls under the frozen headings.
  **Save tidies the page** (0.46.38.1: "the Save at the top seems to work
  but all the splits still show"): after a successful Save every open
  split editor folds back to its summary ("2 tanks · Edit split") — an
  offered split never used stays, as on a reload — and the lines that
  did not come go to their place; the owner stays where he was: the line
  he is in (else the first line under the headings) keeps its place on
  the screen, and the field he was in keeps the focus (`placeAnchor()`,
  `foldAfterSave()`, the `fhcr:saved` event). A line the Save moves is
  never the one kept in place. *Correct the fish…*, which reloads the
  page, opens it at the same line again (sessionStorage, two minutes).
  A Save that **did not go through** (refused, or no connection) says
  "Not saved." and why beside the Save button, in red, and the same
  words in the line's cell where he pressed Enter; they stay until the
  next Save or the next thing typed (the notice at the top still comes
  and goes — a Save no longer moves the page, so it may be out of
  sight). A Save that goes through is unchanged.
  A refused Save folds nothing and loses nothing typed.
  **Received: all as ordered** sits in
  Entry's head too. **Enter goes down a column** in every number box and
  never saves by accident; **Tab goes down** the receiving columns —
  Received, then DOA, Box #, % of box (or Bags) — while Tab in Ordered
  goes on to Cost and from Cost to the next line's fish. No key ever
  lands in a column that is not shown.
- **Numbers** — the fish and what the site works out, nothing to type:
  shop price · landed per fish (the line's landed total and its part of
  a box under it) · the target price, headed as the sheet heads it
  ("400%" = the order's markup × 100) · profit · margin · Worth it? ·
  revenue · survived · live · sold. At its head a **panel of boxes**:
  grand total, up or down, revenue, fill rate, survival, DOA and its
  cost, credit — and, under it, how many lines have no shop price yet
  and the worth-it rule in words. The order's full list of figures
  ("This order") sits under the lines in Numbers.

**The Cost box reads as money** (0.46.35: "Why does the cost look like
that? Should be in dollars" — "Just round up to the nearest penny"). It
shows the supplier's price with a "$" and two decimals, to the nearest
cent — `$12.34`, never `12.3400`; a price list's 0.2291666 (stored
0.2292, the column holds four decimals) shows `$0.23`. The import's
preview (its Price column, "price $4.56" on an invoice row), the lines
named in its dropdowns ("ordered 4 · $6.00 each") and the
reconciliation's "price on the order $2.50 · the file says $2.75" read
the same way. Numbers prints no supplier price of a line (its money
figures are the shop price and what the site works out), so nothing
changed there. **What is shown is not what is stored**: the box is a text
box ("12.34", "$12.34", "12.3400" and " $ 12.34 " all work, also with a
no-break space pasted from a web page; leaving it shows "$12.34") and
posts `price_box = 1` beside it, and
`Orders::typed_costs()` reads it on Save and on every import request — a
box that still says what the stored price reads as (to the cent) keeps
the STORED price to its last digit, so a Save of another field never
moves an old order's totals — and a price typed while a Save is still
waiting for its answer stays in its box, unsaved (leaving the page asks);
a price the owner really types is stored
as typed, rounded to the cent; an emptied box is no price; a text that is
no amount ("twenty", "6,50") refuses the Save and names the line. A page
from before 0.46.35 (no `price_box`), a price an import writes and the
workbook import are read as they always were (four decimals). The
costing, the stats and the exports use the stored price.

**Every cost on a screen reads as money** (0.46.37): `Costing::money()`
— the one way Systems shows an amount — gives "$20.54", "$1,234.50",
"-$5.00" (it gave a bare "20.54"). So the Fish groups list says
"$20.54 from a fish order", and the order's Numbers, the Stats, the
fish-order import's fee and total sentences, Fish with no product yet
and the shop price's tooltip read the same way. The exports (CSV and
Excel) keep plain numbers, and the edit boxes keep the plain number they
post.

**Which view opens**: Entry while the order is a draft, ordered or being
received (fish still to check in); Numbers once it is closed or every
line that received fish is a stay. An order being worked on that has
**no line yet** — a new one — always opens in Entry: Numbers has
nothing to show for it, and *Add line* and *Import lines* are Entry's. A switch is **remembered per user**,
separately for orders being worked on and for finished ones, with the
*More columns* switch (user meta `fishotel_cleanroom_order_view`; the
order's `view` op writes it and nothing else). *Import lines* sends the
page back with `view=entry`, so the lines it wrote land in Entry
whatever is remembered.

**Nothing is lost by hiding.** Both views are the same rows of the same
form: a cell says which view it belongs to (`fh-cr-c-entry`,
`fh-cr-c-more`, `fh-cr-c-numbers`) and the stylesheet hides the others
with `display: none` — which no browser reads when it posts a form. A
Save from either view posts every field of both, exactly as before;
`tests/order-view-test.php` renders the page in each view, posts what a
browser would, and compares every stored line.

### Typing is never lost quietly

The owner typed Supplier, Received date and Notes on a NEW order page,
later pasted rows, pressed Read it and Add lines — and the saved order
had the three fields empty. Nothing on the server drops a field the page
posts: the page had been loaded again in between (a reload, a tab the
browser put to sleep and reloaded, a second tab), and a fresh page has
an empty top card. Since 0.46.35:

- **Leaving asks first.** What the order form and the Ready to ship day
  held when the page was drawn (and after every successful Save) is kept
  on the page; leaving or reloading it with something else typed in the
  top card, the lines (a Split included) or the Ready to ship card brings
  the browser's own "Leave this page?" question (`unsaved()`,
  `formSnapshot()`, `beforeLeave()`). Never after a successful Save, Add
  lines, Check in or a confirmed Delete (they let the page go), and not
  for the Ready to ship card's own Save of its own day. The rows pasted
  into Import lines are not asked about. What a Save marks as saved is
  what it posted: anything typed while it waits for its answer stays on
  the page as typed — a Cost box too (the answer's "$12.30" goes only
  into a box left as it was posted) — and counts as not saved
  (`savedAfterReply()`, `costAfterReply()`). Where a row stands is no
  typing (0.46.38.1): `formSnapshot()` reads the fields by name, and the
  page is marked saved again after a Save tidied it, so a Save that moves
  a line to or from "Did not come" never leaves the page "unsaved".
- **A page left open keeps working.** The page's security keys (nonces)
  come again with WordPress's heartbeat, the way wp-admin refreshes the
  post screen's (`Admin::refresh_nonces()` on `wp_refresh_nonces` — the
  order page names its order, so the Ready to ship card's own key, one
  per order, comes too —, which
  WordPress runs once the page's keys are half their life old or
  expired, and after a log-in again in its "Your session has expired"
  box; `takeNonces()` on the page). Should WordPress still refuse a
  request — an old key ("-1") or nobody logged in ("0") — the page says
  so in plain words ("Nothing was saved … What you typed is still
  here …"), keeps every field, and asks the heartbeat for a new key at
  once (`staleReply()`, `askNonces()`); WordPress shows its own log-in
  box when the login ended. Read it and Add lines say the same.
- **A Ready to ship day typed before Add lines or Check in** (a saved
  order) is sent with them when it differs from the day the page was
  drawn with, and saved after them by the card's own rules
  (`Admin_Workbook::sale_with()`: its own nonce, its checks, its Health
  log line); the answer says "Ready to ship: …" or why the day was not
  saved. (Before, their reload dropped it.)

Nothing else about saving changed.

### The shop price is read

"I don't know what it's worth when I am importing the fish… I have the
cost." So "Worth $" is no longer typed. What a line's fish sells for is
**read** (`class-shop-price.php`), in this order:

1. the line's **product** — the one its species-list row is linked to,
   else the ONE fish product named exactly like the line: its **regular**
   price. A product with variations answers with the variation of the
   line's **size** when exactly one price fits it, else with its lowest
   regular price. A product in the trash has no price;
2. else the **species list's** own price;
3. else nothing.

The rule is the one *Stats → Prices to raise* uses
(`Stats_Prices::fish_price()`, read straight from the product tables) —
but where that view shows the *active* price, an order is judged by the
**regular** one: a week's sale must not turn "Worth it?" over.

**While an order is open** the price is read again **every time the
order is resolved** — the page, the Fish orders list, the Stats and the
exports all see today's price — and nothing is stored. Numbers shows it
with where it came from in its tooltip. The **pencil** beside it types a
price of the owner's own for that line ("I sometimes plan a new price"):
that is the line's `worth` column — it wins over the shop's price until
the field is emptied again, and the tooltip then says both. Only a price
above 0 is a price: a 0 (typed to clear the field, or an empty "worth"
cell of the workbook that came in as 0) says nothing.

**A closed order is frozen.** The save that sets an order to *closed*
writes the price read at that moment on every line that has none of its
own (`Shop_Price::freeze()`), and a closed order is never read for
again: its profit and revenue, and the past years of the Stats, stay
what they were when the shop's prices move. A closed line the shop had
no price for stays "no shop price"; history that was closed without a
price is not priced by today's shop either. Reopened, the lines keep the
prices they were closed with as typed prices the owner can empty.

A line with **no shop price** — no product, no list price, nothing typed
— says **"no shop price yet"** in its shop price, profit, margin and
Worth it? cells: never "No", never −100%. It is not a fish that sells
for nothing, so it is left out of the order's revenue and of "up or
down" (which then compares the revenue with what the *priced* lines
cost), and the panel says how many lines that is. **The Stats count the
same way** — an order's row, the totals, by supplier, by origin, by
group and by species all compare the revenue with what the priced lines
cost, and the totals say how many lines have no shop price and what they
cost —, so the Stats, the order page, the Fish orders list and the export
give one figure. An order whose lines
all carry a typed worth — as the workbook's orders do wherever the sheet
had a FisHotel price — is costed **to the cent as before**:
`tests/shop-price-test.php` holds it to the worked example of
`tests/costing-test.php`. A line of an OPEN order that never had one (a
blank cell) reads the shop's price like any other, so its estimate is no
longer "sold for nothing".

### Split

"Maybe there could be a button to click that is a split button. For
things like butterflyfish and angels I always have to split. But for
anthias and damsels they almost always stay as a group."

In Entry the Tank cell has a small **Split** button. It opens, under the
line, rows of **"how many → which tank"**: the first row is the line's
first tank (its count may be left empty — it keeps "the rest"), every
further row a part that goes on to a tank of its own.
Only tanks that take arrivals are offered — Spa tanks and quarantine
temporary tanks —, the empty ones first, and a tank cannot be picked
twice for one line. **1 per tank** lays the line's live fish (received −
DOA) out one to a tank over the next empty Spa tanks of the order's
building, skipping the tanks other lines of the page already use; when
the empty tanks run out it says so. A running **"6 of 6 placed"** stands
beside it: the parts may not add up to more than the live fish, and what
is not placed stays in the first tank. **Keep together** takes the split
away.

The plan is the owner's *intent* until the check-in. It travels in the
line's hidden `split` field (`[[count, tank id], …]`), is checked on
Save — a plan that cannot work refuses the save and names the line, like
a mistyped percent does — and is kept by line id in one option
(`fishotel_cleanroom_splits`; no table), forgotten the moment the line
is checked in or removed. A Save never moves a fish.

**Check in received fish** then checks a split line in **through the
same events a person would make by hand**: the arrival of the received
count into the first tank on the received date, the DOA loss, then one
`Store::split_stay()` per further part — the Front Desk's own Move of a
smaller quantity, which creates the sister stay with its backdated
arrival and its move. Nothing new is written, so the replay, Undo (each
split is three events, undone together) and the Stats need nothing
new; a second click still creates nothing. A part whose tank no longer
takes arrivals, or that would take the last fish out of the first tank,
is skipped and said — those fish stay where they are. Every tank a split
was planned into (and a tank typed on a line) is **taken before the
first line looks for an empty one**: a line left on "auto" never lands
in a tank a later line was planned into while empty tanks stand beside
it. The arrival of a split line is not undone on its own — its splits
are undone first, or the fish that moved on would be left as stays of a
line that never arrived (the phone's Undo and the Stays tab's Undo both
say so). A line that
**already is a stay** cannot be split from the order page: a plan posted
for it (a page loaded before the check-in) is refused plainly — "that
line is already checked in: split the group from its tank instead (Move,
with a smaller count)" — and the rest of the save goes on.

**A split group is still one order line.** Its live, survived, sold and
DOA figures add up over the line's own stay and its sister stays
(`Orders::with_sisters()`, `Store::line_figures()`): the fish that left
the first tank in a split are not lost, they are the sister's arrival —
so the line arrived what its own stay arrived, and a loss or a sale in
any of its tanks counts on the line. (Before 0.46.9 a line read its own
stay only, so a group split by hand on the phone stopped counting the
half that moved away.)

**The site remembers per fish** whether its last order line was split at
its check-in, whether that was one per tank and over how many tanks —
under its species-list row and under its name, in the same option;
nothing is seeded, and a fish checked in together again is forgotten
(the same fish on two lines of one order — two sizes — is one fish: a
line kept together does not take away what a split line of the same
check-in taught, whichever comes first).
The next time that fish is on an order its line **offers the split,
opened — as a proposal**: the rows are drawn dashed under the line and
the line's field stays EMPTY, so Save and Check in keep the group
together until the owner presses **Use this split** (or changes a row,
which makes it theirs). For a fish that went one per tank, "1 per tank"
is laid out in the proposal only for **as many fish as went one per tank
last time** — three butterflies last time never lay out a line of 93;
such a line says so and leaves the rows to the owner, as does a fish
that was split some other way, a line whose count is not typed yet, and
a line for which two empty Spa tanks are not left (each with its own
sentence). A line that did not come — received typed as 0 — is offered
nothing. *Keep together* removes the offer (which
that line then remembers); it is only ever drawn in the Entry view, and
a fish that still has to be identified is never remembered. A save from
a page that has no split field at all (a tab opened before Split
existed) leaves a plan made elsewhere alone; an emptied field takes it
away.

**Goes on sale** — a card at the top of a saved order: the day every
group checked in from this order goes on sale (see *Sale dates*).

**Check in received fish** creates the stays — one per line that received
fish and has no stay yet — through the same `Store::create_stay()` +
`record_event()` path the Front Desk uses: an `arrival` of the received
count on the order's received date (today when empty; never in the
future) into the line's tank, else the first empty active Spa tank of
the order's building, else any empty Spa tank, else the first Spa tank
of the building, else the first Spa tank; `source = order`, the line id,
its size, its "needs identifying" flag, the supplier, the ref and the
landed cost per fish filled; then a `loss`
of the DOA count noted `doa`; then, for a line with a split planned, one
move of a smaller quantity per further tank (see *Split*). A line with a
stay is skipped, so a second click creates nothing; the order becomes
*received*. From then on the line's figures are **live**: survived =
arrived − every loss (any reason), sold = the shipped events, DOA = the
losses noted `doa` (undos honoured), over every tank of the line — shown
read-only on the line, which also cannot be removed and keeps its
figures on re-save. Lines without stays (imported history, or fish not
checked in) keep the typed survived / DOA numbers.

The **Suggest** button next to the import & re-ox fees fills boxes ×
(per box + re-ox) from Settings → *Box rates* for the order's supplier
and origin (a row with no origin stands for every origin of that
supplier) — on request, never on its own. The box rates and the pick
lists start empty; nothing is seeded in code — the workbook import fills
them from the Data sheet.

## Import lines

"Line by line is better than nothing but it would be REALLY nice if we
could import." An order is 150 fish. **Import lines…** under the lines
of an order — a new one or a saved one — takes rows instead of typing
them: pasted (copied out of a spreadsheet, or comma-separated text, with
or without a header row) or a file (CSV, TSV, XLSX, XLSM). *New fish
order from pasted lines / a file* on the Fish orders list is the same page with
the panel already open.

Nothing is saved before **confirm**. An import never removes a line,
never changes a line that already became a stay, and never checks
anything in.

### Two moments

"I have to fill out a spreadsheet for my order. So I will simply upload
that. But the problem is I only get like 70% of my order." Two big
buttons; the one that fits the order is on: *ARRIVED* once the order is
received or closed — and already for a **saved order that is ordered and
has ordered lines**, because the next file that comes for it is the
invoice. A sheet of received counts read as *ORDERED* has no order
quantity anywhere: the preview says so and offers the other button
("this looks like what ARRIVED").

- **This is what I ORDERED** — the owner's own order sheet, the day it
  is sent. That sheet is usually the supplier's *whole price list* with
  an ORDER column filled in: 300 to 1,200 rows, 20 to 80 of them
  ordered, a few title and address rows above the header. So the header
  row is *found*: of the first 30 rows the one with the MOST recognised
  headings — a row with a fish and a quantity before one without —, so
  a letterhead line ("Customer Name: … Order No: …") is never taken for
  it; a column headed "order" is the ordered quantity
  and "stock" is **never** taken for one, and **only the rows with an
  order quantity above 0 become lines** — the preview says "61 of 1,188
  rows have an order quantity". Every row becomes a line with its
  ordered count, **received left empty** (not 0), the per-box count and
  the price when the sheet has them, and the supplier's code; a draft
  order becomes *ordered*. A row that names a fish and size already on
  the order (or the same code) is a **duplicate**: skipped unless set to
  *add anyway*. The tick *These fish have arrived — use the quantity as
  received too* is for an order that was never entered before it landed:
  with it every line's received is the sheet's received column when it
  has one, else its ordered count. **A fish that arrived without being
  ordered** — a row with no order quantity (empty or 0) and a count of 1
  or more in a received column of its own — is a line too, with or
  without that tick: **ordered 0 and its received count**, exactly the
  line an *Extra / substituted* row of the arrived mode becomes, so the
  fill rate and every figure read it the same way. The row says "arrived
  without being ordered" and the summary counts it ("61 of 1,188 rows
  have an order quantity · 1 more arrived without being ordered"); a
  price-list row with neither is left out as ever, and so is a received
  count with no fish beside it (a sum under the column). When NOT ONE row
  has an order quantity the sheet is what arrived: it is read as it
  always was (nothing to confirm) and the preview offers *Read it as
  what ARRIVED*.
- **This is what ARRIVED** — the supplier's invoice or packing list when
  the boxes land. Every row is **paired with a line already on the
  order**: as the owner says (a pairing made by hand wins), else by the
  supplier's **code** when the row and a line both carry one ("0059" on
  the sheet and 59 on the invoice are one code), else by
  fish — the same name, the same species-list fish, or what the line was
  written as — and then by size when both have one. Three things are
  never decided silently: a row that IS another line's fish goes to that
  line whatever its code says, with a note to check it; a row without a
  size against lines of two sizes (and none without) is paired with
  neither — it waits among the extras, naming the lines it could be; and
  so does a row that fits **two lines of the same fish in the same
  size** — one fish ordered twice, or in two sizes that *Tidy up the
  sizes* has made one since the order was sent. Such lines are never
  told apart by their place on the order: the row goes to the line that
  was written as it is, else to the line with **its price** (to the
  cent — two boxes of the cheaper one add up on the cheaper line), else
  to the one line no row has taken once the owner has said where the
  other row goes; while nothing tells them apart the row waits, and the
  lines are named with their ordered count and price ("ordered 4 · $6.00
  each") there and in the dropdown that pairs a row with a line. An
  invoice's code is kept on a line that had none, so the next invoice
  pairs by it. The preview is a
  reconciliation in four groups:
  - **Came as ordered**;
  - **Came short / over** — "ordered 12 · arrived 8";
  - **Did not come** — ordered lines no row matched: received becomes
    **0** and the line **stays**, so the fill rate and the supplier's
    record are true. A line that already holds a received count (an
    earlier box of the same delivery) is left as it is unless the owner
    says it did not come;
  - **Extra / substituted** — rows no ordered line matched: a new line
    with ordered 0, or *this came instead of …* an ordered line, which
    then stays at 0 received; both carry a note.

  The foot says it the way the owner does: "Ordered 150 · arrived 104 ·
  69% filled · 11 kinds did not come". Confirm **writes received** on
  the paired lines, and the price, the DOA count, the box number and the
  percent of a box when the file has them **and the line's own field is
  still empty** — a typed price is never overwritten without the tick
  *use the file's price*, offered when a price differs by a cent or more
  (a price list's 0.2291666 and the invoice's 0.23 are one price) — and
  appends the extras. A row whose line is
  already checked in is set aside and said so. The same fish in two
  boxes is two rows: added up on the one ordered line (the boxes noted),
  or kept as separate lines at the owner's choice.

*Stats* read ordered and received as they always did, so the fill rate
of an order imported this way — its did-not-come lines at 0 included —
comes out right by year and by supplier.

### Columns, found by their headings

A column is recognised by the **text** of its heading, never by its
position: fish / species / name / common name / english name /
description / item · scientific name / latin name · size · ordered /
order · qty / quantity · received / shipped / filled · price / cost /
unit price / each · total / amount · DOA / dead · per box / qty/box ·
bags · box · percent of a box · tank · what the label said · code ·
origin / section · stock (ignored) · check. The labels of the workbook's
own "Recieved (N)" sheet are read from `class-import-map.php`, which
already knows them, so rows copied straight out of that sheet map too.

With no header row, or a header nobody recognises, the preview shows
the first rows with a dropdown above each column — pre-guessed: the
wordy column is the fish, the first whole-number column the quantity (a
column that only counts 1, 2, 3 … is the sheet's row number, not one), a
decimal column the price — and **nothing can be imported until a fish
column and one quantity column are chosen**.

**An invoice with no heading row** (0.46.35) is guessed by rules, the
same for every supplier (`Order_Import::guess_invoice()`), whenever its
numbers allow: three number columns where **quantity × price = the line
total** (to the cent) on most rows are the quantity, the price and the
amount (a row of one fish, whose price and total are the same, decides
nothing); a column of **codes** — letters and digits in one word
("XA0101"), or a leading zero ("0059") — is the code and is **never a
quantity** (nor a price, also in the older guess); of two columns of
names the one that reads as **scientific names** (a capitalised genus, a
lower-case species) is the scientific name — of two such, the longer —
and the longest other is the fish; and a whole-number column written on
a box's first row only — filled on the first row of fish, never going
down, and standing beside the code or beside a box code written on the
same rows — is the **box** number, carried down to every row of its box
by the reader (a DOA count or a size in inches filled here and there is
never taken for one). A column is a column of codes when most of its
cells are codes (one "2pc" in a column of counts does not make one).
When the quantity and the price are both whole numbers and read as well
either way round (45 × 2 = 2 × 45), no rule picks one: the sheet is
guessed as before, and the owner checks the dropdowns. A workbook whose sheets have
no heading row is read from the sheet whose guessed columns read the
most fish, so a SUMMARY sheet in front (a letterhead, one row per origin)
is never taken for the fish (`guess_score()`); the sheet dropdown still
offers every sheet. Under the last box, "TOTAL", the fee lines and
"TOTAL DUE" read as they should: with no line that names itself a
subtotal, the first of two totals with fee lines between them and no
fish after it is the fish subtotal (checked against the rows) and the last the invoice total,
which the arrived preview now checks too — "With the fees (161.96) that
makes 393.08 — the invoice's total is 393.08. They agree." The preview
still says the columns were a guess, with the dropdowns open to change
them. A sheet without a line total is guessed exactly as before
(`tests/invoice-no-heading-test.php` holds both, on a workbook built
from `tests/fixtures/invoice-no-heading.json` by the section's own
writer). A packing list that names
its fish by **scientific name alone** has its fish column there: the
scientific name stands in, and is matched exactly.

Numbers: currency signs, thousands separators ("1,234.50") and a
trailing "ea" are tolerated; **a decimal comma is not assumed** — "6,50"
is flagged on its cell and left empty; a cell that looks like a formula
("=…", "+…", "@…") is text, never a number. Left out, counted and
listed: blank rows, a repeated header row, totals lines, section
headings ("FISH", "INVERTS", "BOX NO 3 — …") and fee lines — under
whichever heading a fee's words stand (an invoice writes "Freight (kg)"
in any column). A row that carries a supplier's code, or a scientific
name beside its fish, is a fish whatever its name says: it stays, with a
flag when its name holds a word fee lines use. Words a fish's own name
may carry ("CITES", "Pallet") are no fee words.

**A supplier's size letters are no sizes of the shop** (0.46.35): "I
DONT USE THESE SIZES ANYMORE … I use the measurements of the actual
fish". Settings → Sizes has a tick, **Turn a supplier's size letters (S,
M, L …) into my Small / Medium / Large sizes**, OFF unless the owner
ticks it. While it is off, an import — ordered or arrived, pasted, a
file or the assistant's block — never gives a line a word size from a
supplier's letter or word (S, M, L, Juv, Small, …; `Order_Import::
drop_letter()` after `lift_size()`): the line gets no size, its name is
what the reader below makes of it (the "- M" taken off as before), and
the letter is kept in the line's notes as `[size as written: M]`; the
preview says it once, "Sizes are set after measuring: …", counting every
row with a letter — also a letter that is no size of the list either way
("S/M", "M/L", "XL"), which no longer gets a "not in your list of sizes"
note of its own. A sheet that
writes a real inch size of the list (`2-3"`, in the name or in a size
column) still gets that size. Lines already saved are never changed: an
arrived invoice that writes "M" writes the received count on its line
and leaves the size the owner set after measuring. With the tick on,
everything below reads exactly as in 0.46.34.

**Sizes are inside the names** — "(L) (10-14 CM)", "M (6-9,5 cm)",
"- S", "S/M", "LG/XL", or a size column of its own. A size is lifted out
into the line's Size **only when it is one of the standard sizes**
(*Sizes*) — the last size word of the name counts, so "… (INV) M" is a
Medium —; otherwise the name stays exactly as typed, and a size that
stood in a **column of its own** is kept in the line's notes
(`[size as written: M]`) — it is nowhere in the name. "Mated Pair",
"male", "female", "NEW", "RARE" and "(INV)" are no sizes and are never
dropped from the name. A text that reads as a size's own label does —
the inch mark, spaces and capitals aside — is that size before anything
else is tried: the shop's long list holds both `3-5"` and `3.5"+`, which
make one slug, and each is read as itself. **A bare number is no size**:
"5" in a size column, or "(5)" after a name, is a count or a measure
nobody named — never `5"+` — and stays where it was written. And a size
that *Tidy up the sizes* has turned into another is no standard size any
more: a sheet that still writes `2-3.5"` gets no size, and says so.

### The preview

One row per line: the fish as typed, the match — the same matching the
phone's Arrival search and the voice parser use (learned aliases, the
species list, the products, the scientific name, typos within two
letters) — shown as *matched: …* with a dropdown of the best candidates,
*use as typed (unlisted fish)* and *Unknown fish (??)*. **A weak or
ambiguous match is flagged and never chosen**: the line is the text as
typed until the owner picks. Numbers that would not parse are flagged on
their cell; a row whose "check" column says "?" is flagged; rows can be
unticked (*not a fish — always leave rows like this out* teaches the
layout). Total lines and total fish at the foot.

What is kept of a row:

- **The supplier's code** — in the line's notes, `[code XA0020]`. There
  is no column for it: the notes already travel with the line, show
  under it on the order page and go into the exports; the invoice
  carries the same code, which is how a row finds its ordered line.
- **The name as written** — `[as written: …]` in the notes whenever the
  line reads differently (a matched fish, a lifted size).
- **No worth.** The shop price of an imported line is read like any
  other line's (*The shop price is read*); only a "worth" column of the
  file's own — the owner's workbook sheet has one — is a typed price.
- **What the label said** (`label_name`, *Unknown and mislabeled fish*)
  — only when it says something about a mislabel: the file's own
  "label" column names another fish than the line, or — for fish that
  arrived — the text IS a fish the lists know and the owner said the
  fish is another one. A name the lists do not know that the owner
  matched by hand is an alias, not a mislabel: it is **learned** (the
  phone's aliases) and next time it matches by itself.

### Saved layouts

"Is there a way to save it once it is mapped so I don't have to map it
every time. Also will it be able to tell that it was imported from a
different company so a different set of mapping rules can apply?" Yes to
both. Whenever the columns were set or corrected by hand, a box ticked
by default — *Remember this layout for <the order's supplier>* — saves a
**layout** on confirm: the supplier (and the origin when the order has
one), the moment (a supplier usually has one for the order sheet and
one for the invoice), the row the header stands on, each column's role
keyed by its heading's text (by position, with the column count, for a
sheet without headings), the sheet's name for a workbook file, and the
rows the owner said to leave out every time.

The next paste or upload is recognised by itself, in this order:

1. a layout of the order's supplier for this moment whose headings fit
   the file → applied: "Using the layout saved for Example Aquatics ·
   Change the columns";
2. else a layout of **another** supplier that fits the file's headings
   clearly better than any of this supplier's → never applied silently:
   "This looks like Example Aquatics's sheet. Use that layout?" (on a
   new order with no supplier yet, it offers to set the supplier too);
3. else the header finder above; else the dropdowns.

A layout that fits only partly — the sheet gained or lost a column — is
applied to the columns that still fit, says which did not, and offers to
update the saved layout. Two suppliers whose sheets have the same
headings each keep their own; a file without headings can only be
recognised through the order's supplier — by its width alone, so its
columns are always shown for a look ("this sheet has no headings, so the
columns go by their position: check them"). A by-position layout is
never laid over a sheet of the same width that *has* headings the
importer reads: that one is read by its headings. *Settings → Saved import
layouts* lists them (supplier · ordered / arrived · the columns in words
· last used) with **Forget**. Nothing is seeded. They live in one option
(`fishotel_cleanroom_import_layouts`, not autoloaded): at most 40
layouts of at most 40 columns, sanitised on the way in and out.

### Have an assistant read the invoice

An invoice is a PDF, often a scan with handwriting and an air waybill in
front — the site cannot read it. The panel beside the box has **Copy the
instructions**: a short, plain text the owner pastes into a chat
assistant together with the invoice. It asks for one tab-separated
block — inside a code block, so the tabs survive the copying —, one row
per fish kind per box, with exactly this header:

`fish, scientific name, size, ordered, received, price, DOA, box, percent, label, code, origin, check`

— the name as the invoice writes it, blank when unknown, no totals,
nothing invented, a "?" in the last column on every row it is not sure
about (a hand-written amount, a cell that collided with its neighbour),
the box number and the origin repeated on every row of a box, waybill
pages skipped — and, after an empty line, a second small part for
everything that is not a fish:

`fee, amount, origin`

with the invoice's own "Livestock subtotal" and "Invoice total" rows.

What comes back is read generously: the lines of a code fence go; an
answer drawn as a **Markdown table** (`| fish | … |`) is read cell by
cell; columns set apart by runs of spaces are read when every row is as
wide as the header — and NOT otherwise, because a blank cell leaves no
trace there and a number must never slide into its neighbour's column:
such a text is said to have **run together**, with what to ask for
instead. Whatever is written after the fee table is not a fee.

**Fee lines are never fish lines.** For the sections chosen, the arrived
preview shows "Fees on this invoice: tariffs … · everything else …" with
one tick, *put these on the order*: an **empty** Tariffs or Import &
re-ox fees field takes the invoice's amount; a field that already holds
a typed amount keeps it unless the second tick says to replace it;
nothing is ever added to what is there. The domestic flight is the
airline's and stays typed by hand. When the block gives the invoice's
subtotal, the preview checks it: "The rows add up to … — the invoice
says …".

**One order per origin.** An invoice may hold boxes from different
origins; the block's `origin` column says which, and the arrived preview
asks *which sections of this invoice belong to this order* (all by
default) — the others are left out and counted, fees included.

### For the day there is no file

**Received: all as ordered** — in the head of the order's Entry view —
fills every *empty* received field with its ordered count; then the
owner corrects the few that differ and saves. Enter and Tab go down the
received column (Shift for the line above), and Tab goes on from its
last line to the top of DOA — see *The order page: Entry and Numbers*.

### How it is built

- `class-order-import.php` (pure): the reader, the column finder, the
  numbers, the sizes, the matcher, the rows left out, the
  reconciliation, the fees, the instruction text.
- `class-import-layouts.php`: the saved layouts.
- `class-admin-order-import.php`: one AJAX action
  (`fishotel_cleanroom_order_import`), the order page's nonce and
  `manage_woocommerce`. An uploaded **file** asks for what the workbook
  import asks for (`manage_options`) and goes through the same upload
  handling (`Admin_Import::move_upload()`: the private folder, the type
  and size checks, the workbook reader with its limits); it is read once
  and deleted before the reply is sent. Pasted rows work for everyone
  who can edit orders.
- Nothing is kept on the server between preview and confirm: the reply
  carries the cleaned grid (at most 6,000 rows of 40 cells of 200
  characters; 2 MB of text) and the page posts it back with what was
  chosen. Every request carries the order form as it stands on the
  page, so a **confirm is the page's own Save** (`save_order()`) with the
  rows appended — an imported line takes exactly the path a typed line
  takes: the costing, the box shares, the sizes, the "??" rule (and a
  Ready to ship day typed and not saved is saved after it, see *Typing
  is never lost quietly*). A preview
  made against an order that changed meanwhile, here or elsewhere, is
  refused and drawn again.
- The order form's lines travel as **one JSON field** (`lines_json`):
  an order of 150 fish is some 2,500 form fields, more than PHP reads by
  default (`max_input_vars`), and a Save that lost its last lines would
  delete them. A `lines_json` the server cannot read (half an emoji in a
  name — the page replaces such a half character before it packs the
  lines) is **never** taken for an order without lines: the save, and an
  import, are refused and no line is touched. An order holds at most 400
  lines; an import that would not fit is refused whole.

## Sale dates

"They should be ready to sell the day I mark them ready to sell." A
group's **effective sale date** is chosen, never computed:

1. its **own date**, when it has one — set in the *Clean room* box on its
   product page (saved with the product's Update button), with *Sale
   date…* on the Stays tab, or under Dates on the phone;
2. else its **batch's date** — the *Goes on sale* date of the fish
   order it was checked in from (its order line → the order's
   `sale_date`; a group split off another keeps that order line, so it
   keeps the batch);
3. else **none**: the group is not for sale, and the screens say *Sale
   date not set* with "suggested <date>" = check-in + the *Suggested sale
   date* setting (28 by default) — a hint, and what a tap on it fills a
   picker with; it is never saved by itself.

A group is **for sale** (ready) once its effective date is set, today —
the site's own date, so it flips at local midnight — is that date or
later (the date itself counts), and it is not closed. Cleared or not
does not matter any more; a group for sale while still in the Spa (not
cleared) is flagged **still in the Spa** on the badge, the Board (a
summary chip), the Stays tab, the order page's card, the product box,
the phone, and the state column of the stays CSV / XLSX ("ready (still
in the Spa)"). The Board's building line counts the way its summary
does: a group for sale counts as for sale, not as in QT.

**Where to set them.** *Fish orders → the order → Goes on sale*: a date
picker (empty until chosen, the suggestion beside it), Save and Clear —
its own nonce'd admin-post form, `manage_woocommerce` like every order
edit, an invalid date refused with nothing changed, and every change
written to the Health log through `fishotel_log` ("Sale date of
fish order 2026-7 changed by <login>: not set → 2026-10-30"). Under
it: how many groups still in tanks the date applies to (and how many of
those are still in the Spa), and the groups with their own date (product
linked to its edit screen, tank, date, "still in the Spa").
The Fish orders list's *On sale* column shows each order's date, "not
set", or "N of M groups have their own date". **The product page**: one
row per open stay of the product — the fish order (linked), tank,
check-in, live count, a date picker holding the effective date labelled
"from the batch" or "own date", and *Use the batch date* on a group with
its own date. Only a group whose own date really changes gets an event;
a picker left as shown (on the batch's date, say) writes nothing; an
invalid date is ignored and named in a notice after the save; emptying a
picker that shows the batch's date changes nothing, and the notice says
to change or clear it on that fish order.

**Sensible dates only.** Every place a sale date is chosen — the order
card, the product box, the Stays tab, the phone — takes a date from
2000-01-01 to two years after today (`Replay::SALE_DATE_MIN`,
`sale_date_max()`; the pickers carry the same `min` / `max`). A date
field turns a typed "26" into the year 0026, which would put a group on
sale at once; anything outside is refused with nothing changed. Saving
the date a group (or a batch) already has writes no event and no log
entry ("nothing changed").

**What is stored.** A group's own date is the history it always was: a
note event `sale_ready:YYYY-MM-DD` (`sale_ready:` removes it), mirrored
in `fh_stays.sale_ready_date`, so the Replay, the Events tab and the
undo see every change. The batch's date is the column
`fh_orders.sale_date` (its changes are in the Health log). Nothing on the
storefront moves by itself: stock, visibility and purchasability stay
manual; *Coming Soon* on the Stays tab still sets the product's
countdown to the effective date on request.

## Sizes

One list of fish sizes — **the one the WooCommerce product variations
use**, so an order line, a stay and a product all say the same thing.

- **Where it comes from.** The global product attribute whose name or
  slug contains "size" (the theme reads any attribute key matching
  /size/ as the size — e.g. `pa_size` with term slugs like `2-3-5`): its
  terms, in the order the attribute is set to (custom, name, numeric
  name or term id), labelled as stored — the labels are in inches. When
  several attributes match, Settings → Sizes picks the one in use
  (`size_attribute`); when none exists, Settings offers a plain list to
  type (`size_list`), so the feature works without the attribute. The
  attribute and its terms are read straight from the tables — with or
  without WooCommerce loaded — and **only** on this section's own admin
  screens and the Front Desk, never on an ordinary front-end request.
- **Settings → Sizes** (`manage_options`, its own nonce'd save): the
  tick "Turn a supplier's size letters (S, M, L …) into my Small /
  Medium / Large sizes" (`size_letters`, off; see *Import lines →
  A supplier's size letters are no sizes of the shop*), the
  standard list — read-only when it comes from the attribute, with a
  link to Products → Attributes —, which attribute is in use, and the
  read-only **Sizes in use on products** report: every distinct size
  value on the variations of the fish categories (attribute terms *and*
  values typed on a product), how many products use each, flagged when
  it is not in the standard list — what needs cleaning up. Nothing in
  this card changes a product or a term; the one thing in the section
  that does is the owner's tool, *Tidy up the sizes* (below).
- **What is stored.** A size is its slug plus a snapshot of its label
  (`size_slug`, `size_label`) on the order line and on the stay. A
  stored size that is no longer in the list still displays, marked *not
  a standard size*, and stays selectable on the row that has it; any
  other unknown slug is refused (the Stays tab's Edit, the phone,
  Identify…) or leaves that order line without a size and says so.
- **Where it shows.** A Size dropdown on the order line, the Front Desk
  Arrival sheet, the Stays tab's Edit and the Identify panel; the
  check-in carries it from the line to the stay, a split to the sister
  stay; beside the species on the Board, the Stays tab, the phone's
  rows, the order page and the product box; a `size` column in the stays
  and orders exports. The voice parser keeps ignoring size words: a
  spoken arrival has no size.

### Tidy up the sizes

A tool on **Settings → Sizes** that brings the shop's long list of sizes
down to a short one. It is the owner's: `manage_options`, its own nonce,
and it is not there at all unless WooCommerce is active. **Nothing runs
by itself** — no cron, no activation hook, nothing on an upgrade: only
its buttons do anything.

1. **The short list** — plain lines, in the order the sizes should be
   offered. It starts as `1-2"`, `2-3"`, `3-4"`, `4-5"`, `5"+`, `Small`,
   `Medium`, `Large`, `Pair`, `All` (`Sizes_Tidy::DEFAULT_LIST`); a size
   that has no term yet is created.
2. **The map** — one row per size of the attribute (and per size typed
   on a fish product), with how many products and variations use it and
   where else it is stored, and a choice: a size of the short list,
   *keep as it is*, or *take off the products*. A rule fills the choices
   in and any row can be overruled:
   - an inch range goes to the inch size that holds its midpoint, a tie
     going to the lower one (`2-3.5"` → `2-3"`, `3-5"` → `3-4"`, `4-6"` →
     `4-5"`, `5-7"` → `5"+`);
   - an "and up" size goes to the inch size that starts at it, else the
     one that holds it, and to the top size from the top size's start
     upward (`3"+` → `3-4"`, `3.5"+` → `3-4"`, `6"+` → `5"+`) — one tick
     keeps every "and up" size as it is instead;
   - a size below the smallest goes to the smallest, flagged;
   - a **word is never guessed into inches**: a word of the list stays,
     an in-between word (`Small-Medium`, `Medium-Large`, `Large-XL`) is
     taken off, a word no product uses is removed, any other word is
     kept, flagged.

   Inch sizes are recognised by their numbers and words by having none,
   so the rule works for any short list.
3. **Show what would change** — a dry run; nothing is written. It calls
   out: **Clean** (a variation that only changes its size name); **Two
   become one** (two switched-on variations of one fish would end up the
   same size: the tool never merges or deletes variations — that fish is
   left untouched and listed, until the one to keep is picked; the
   others then get the same size and are switched off, kept, their stock
   shown); **Typed on the product** (a custom "Size" attribute on a fish:
   made a term of the attribute only for the fish that are ticked); the
   fish that would be left with nothing to buy (on the fish page those
   read "Not available right now" and a link, "Ask us about the next
   one" — the theme's notice since theme 1.31.2 — with no price and no
   "Notify me" button, until a size is added); and the totals, e.g.
   *31 sizes → 13 · 214 variations renamed · 12 products need a look · 0
   deleted*.
4. **Take off the products** never deletes a variation. It is switched
   off — WooCommerce's own "Enabled" box unticked: not for sale, not on
   the fish page — keeps its price, stock, SKU and number, and loses its
   size; the product's own list loses the size too. A variation that
   nobody can buy anyway is taken off at once: the ones **out of stock**
   in one group, and — called out by themselves, with their stock,
   because they are not sold out — the ones that are **not on the shop
   but have stock** (the fish is a draft, or the variation is switched
   off or has no price). One that is **for sale today** (in stock or on
   backorder) is named with its stock, and the owner picks: **leave them
   until they sell out** (the default — the size stays in the shop,
   *retiring — N fish left*, until a later run or **Finish retiring…**
   takes it off; nothing does so by itself), **move them to a size I
   pick** (a dropdown per fish — a pick that lands on a size the fish
   already sells makes it a fish that needs a look, and the pick is
   shown in that box, where it can be changed or the one to keep
   picked), or **take them off the shop now**. A
   fish that lost a size goes on the **Sizes to fill in** list of
   Settings → Sizes, with a link to its product, until the variation is
   given a size again (or the row is ticked off).

   Two things keep a live fish from coming off the shop unseen:
   - **Sold as "any size".** A switched-on variation with no size of its
     own, on a product that varies by size, sells every size the product
     lists (WooCommerce lets the customer pick one and sells them this
     variation). It counts as carrying each of them
     (`Sizes_Tidy::any_size()`): in stock, it is named among the fish for
     sale today and the size stays on its product, retiring; out of
     stock, the size leaves the product's list — and when that leaves
     the list empty the variation is switched off and listed like any
     other. (A product that only *lists* sizes, without varying by them,
     sells nothing through them.)
   - **Stock is looked at again when a fish is written.** The preview
     may be minutes old, and a run that stopped half-way hours. A
     variation the plan takes off *because nobody could buy it* is
     checked once more at that moment (`for_sale_now()`, read from the
     database): if it is for sale by then — restocked, or its draft
     published — it is left alone, its size stays on the product and in
     the shop (retiring), and the last line of the run names it. Fish
     the owner chose to take off although they were for sale are taken
     off as shown.
5. **Apply** — behind "I have a backup", a typed word and the preview's
   token (the shop or a choice changed since the preview: preview
   again). What stands in the way is said next to the Apply button,
   where a second **Show what would change** is too; changing a choice
   marks the preview out of date at once. A preview that finds nothing
   to tidy (a second look, while fish still need one) has no Apply box,
   but the same second **Show what would change** and the same notice:
   picking the variation to keep is a choice like any other. It works
   through the shop in
   batches, shows how far it is, and survives a timeout: **Carry on**
   picks up where it stopped, and every write sets an absolute value, so
   a second click changes nothing. **While a tidy-up is not finished
   there is no other Apply**: the list and the preview are put away, and
   a request to apply other choices is refused — the run goes on with
   the choices it was started with, or is undone first. (Only the very
   preview it was started from — a double click — carries it on.)
   Writes go through WooCommerce's own code: the
   variation's size and status through its product object (which
   rewrites its title and summary, its caches and the attribute lookup
   table), the product's list through `WC_Product_Attribute` and
   `save()`, its default size, `WC_Product_Variable::sync()`,
   `wc_delete_product_transients()`; terms through `wp_insert_term()` /
   `wp_delete_term()`; the short list's order as the attribute's custom
   order (`wc_set_term_order()`). **Every other place that stores a
   size** follows a size that *becomes* another: the stays and fish
   order lines here (`fh_stays`, `fh_order_lines`), the remembered box
   shares (`fh_box_shares` — a share's key holds the size, and two
   shares that land on one key become one: the latest wins, the order
   counts add up, the lines that counted in them follow), the fish
   requests (`fh_requests`), the lost-fish cases (`fh_lostfish_cases`,
   with the kind key of a case without a product), the lines of *draft*
   invoices (`fh_invoice_lines`) and the Packing section's size → bag map
   (two sizes with different bags that become one are named, by the
   bags' names). A size
   that is *taken off* is **not** rewritten there: the fish in the tanks
   keep the size they were given, shown as *not a standard size*. Only
   then are the old terms deleted — each one only if no product and no
   variation, of any kind and status, still uses it. **The trash
   counts**: deleting a term takes it off whatever uses it, so a size a
   product in the trash still uses stays in the list (the row says so),
   out of the pickers, until that product is deleted for good or
   restored and the tool is run again.
   **Past orders are not touched**: an order line keeps
   the size text it was bought with (WooCommerce looks the name up by
   the slug it stored; the tool remembers the names of the sizes it
   removed and `Sizes::order_size_name()` hands them back).
   **Open baskets are not rewritten either — but WooCommerce empties
   them of what changed**: a basket line remembers the variation as it
   was when it went in, and WooCommerce takes a fish out of a basket
   (`WC_Cart_Session`, "…has been removed from your cart because it has
   since been modified", with a link to add it back) once its size has
   another name, exactly as it does for one that is off the shop. A fish
   that keeps its size — one left for sale until it sells out — stays in
   the basket. The preview says so; a quiet hour is the time to run it.
6. **Undo the last tidy-up** — before the first write a run saves a
   complete record of what it is about to change: every variation's
   attribute meta, title, summary and status, every product's attribute
   list, default size and term relationships, every term it will delete
   with its id, name, slug, order and meta, every stay, line, share and
   setting it rewrites. Undo puts every one of those back exactly, then
   lets WooCommerce refresh what it derives. Two things are not the
   record's to say, because the shop goes on after a tidy-up:
   - **a variation that was given another size since** (neither the one
     the run set nor the one it had — the owner filled it in) is left as
     it is, size, Enabled and all, and the last line of the undo names
     it; its product's list keeps the size it carries. Undo never
     touches a price, a stock count or a SKU either way;
   - **a product's stock status, price range and "out of stock"
     visibility** are WooCommerce's own sums over the variations as they
     are *at the undo*. A fish that sold out since still reads sold out,
     one that was restocked reads in stock; the recorded rows only come
     back when WooCommerce works out the very same values.

   The last three runs are
   kept — a stack: the latest is undone first. The record lives in two
   tables of its own, `{prefix}fh_sizes_tidy_runs` and
   `{prefix}fh_sizes_tidy_items`, created the first time Apply is
   pressed — never in an autoloaded option, and not part of the
   section's own install.
7. **Afterwards** the pickers show the short list, in its order: they
   read the attribute. A size that is on its way out but still on a
   product (retiring, or waiting for a product that needs a look) is
   still a term; `Sizes::leaving()` leaves it out of the pickers. The
   tool's own state — the short list, those sizes, the names of the ones
   it removed — is the option `fishotel_cleanroom_sizes_tidy`, not
   autoloaded.

Where the code is: `Sizes_Tidy` (pure — the rule and the plan),
`Sizes_Tidy_Run` (the run and Undo, on the `Sizes_Tidy_Shop` seam),
`Sizes_Tidy_Site` (the real shop behind that seam), `Admin_Sizes_Tidy`
(the card, its one AJAX action `fishotel_cleanroom_sizes_tidy`), the
views `sizes-tidy*.php`, `js/sizes-tidy.js`, `css/sizes-tidy.css`.

What it does not do: products in the trash are left alone — nothing on
them is changed, and a size one of them still uses is not deleted; a
published invoice keeps what it says, and a draft one keeps the price on
its line (only a tank fish of a size that was taken off, added to an
invoice later, finds no shop price for that size any more —
`Invoices\Shop::price_for()` looks for a switched-on variation of that
size — and gets the species price or one typed by hand); the event notes
of a stay keep the size they were written with.

The pickers' order, while here: WooCommerce has kept a term's custom
order in the term meta `order` since 3.6 (`order_<taxonomy>` before).
`Store::size_terms()` reads the newer key, and the older one when the
newer is not there.

## Percent of a box

"I only get one or two of a fish so for me to have to judge how many
would have fit into the box would be super challenging. Instead, when I
unload these fish out of the box it would be easier to simply guess
about the % the fish took up in the box." Per order line (box mode
only):

- **Box #** — which physical box the line came out of (optional, 1–999);
- **% of box** — the percent of ONE box the whole line took: 25 = a
  quarter of a box; decimals allowed; above 0 and at most 400, so a line
  may span boxes. A mistyped percent or box number refuses the save
  before anything is written; blank and 0 mean none.

In box mode a line's fraction of a box is its percent ÷ 100 when one is
typed (and the line received fish), else received ÷ per box as before;
everything downstream is unchanged — fees per box = (flight + import) ÷
Σ fraction, tariffs by goods value. **The fees are split by each line's
share of the total, so the percents only need to be right compared to
each other**: guess everything a little high and the costs come out the
same. That holds once every line that received fish has a percent: a
line without one still weighs in by its per-box count, so on a
half-filled order one high guess does move the split. Bag mode is
untouched, and so is every order without a percent.

The **Boxes** card under the lines adds the percents up per box number
with a state — *under*, *about full* (90 to 110) or *over* —, the lines
with a percent but no box number apart, the boxes the percents come
to (the sum ÷ 100) beside the order's Boxes field, and — while some
lines have a percent and others none — *received lines without a %: N*
(still on their per-box count). It is a check on the
guesses, never an input of the costing; the page recalculates it as the
numbers are typed, exactly as the server renders it (one fixture tests
both sides).

## Remembered box shares

Every box from every location is a different size, so what a fish takes
is remembered **per location**: supplier + origin + fish (the species
list id when the line has one, else the lower-cased name) + size → the
percent of a box **one fish** takes, how many order lines it came from,
and when (`fh_box_shares`).

- **Written** when an order is saved (and when a fish is corrected, see
  below), for every line of a box-mode order that has a percent,
  received fish and an identified fish: value = percent ÷ received. The
  latest *order* wins — by the order's received date, else its order
  date —, so re-saving an old order never overwrites a newer guess. The
  count goes up once per order line: a line that changes fish or size,
  loses its percent or is removed gives its count back, and a share
  nobody counts in any more is deleted.
- **Read** when a line of an order from the same supplier and origin has
  a fish (and size) but no percent: a **suggested N% (from K orders)**
  chip — per fish × the received count (the ordered count while nothing
  is received) — that fills the field on a tap and is never saved by
  itself. A draft / ordered order shows **How full**: the boxes the
  remembered shares predict for the ordered counts, and how many lines
  have no remembered share yet.
- **One fish, one share.** A fish picked from the species list on one
  order (kept under its id) and typed on the next (its name) is the
  same fish: a line whose own key has no share counts in — and is
  offered — the share kept for that name under the other key, never a
  second row.
- **Settings → Box shares** lists the rows, each editable and
  forgettable. A value typed there is dated today and belongs to no
  order line, so only an order dated *after* it replaces it: saving
  that day's order again does not put the old guess back.
- A fish that still **needs identifying is never remembered**.

## Unknown and mislabeled fish

"… when some of these fish come in I have no idea what they are. A lot
of times they are mislabeled and I have to go back and correct what I
actually got."

**Unknown.** A fish order line and a stay can be flagged *needs
identifying*. Its name is then "??" followed by an optional description
— "?? small wrasse" — so every screen, toast and export that prints a
species prints the "??". It is set with the **??** box on an order line
(what is typed is then what the fish looks like), with **Unknown fish
(??)** on the phone's Arrival sheet, or by typing a name with a leading
"??" on the order page, in the Stays tab's Edit or on the phone. An
unknown fish gets its tank, count, size, percent of a box and landed
cost like any other; the check-in and a split keep it unknown; only a
remembered box share is never written for it.

**What the label said.** An order line keeps `label_name`: what the
supplier's label or invoice called the fish. It is set from the line's
name the first time the line is corrected to a different fish (case and
spacing aside), and never overwritten after that — a second correction,
or marking the fish unknown, leaves it. A fish that **arrived unknown**
had no usable label: the first time it is identified, its "??" name is
kept in the label's place, so correcting that first guess later is not
read as a mislabel — such a "??" label is never shown and never
counted. The order page shows a label under the line (*arrived labeled:
X*) and the orders export carries the column as stored.

**One correction.** *Identify…* / *Correct the fish…* — on the Stays
tab, on a group's sheet on the phone, and on an order line that received
fish — takes the real fish from the same search the Arrival sheet uses
(a product, a species-list fish, or a typed name) and its size, and in
one go:

1. the **stay** gets the name, the product link and the size, and is no
   longer flagged (the fish it already is, typed again rather than
   picked — to set its size, say — keeps its product link);
2. its **order line** gets the species-list id, the name, the scientific
   name and the size, is no longer flagged, and keeps its old name as
   `label_name` (first time only);
3. the stay gets a **note event** — "identified: ?? small wrasse → Lined
   Wrasse · 2-3"" ("marked unknown: …" when the result is a fish that
   still has to be identified) — so the Events tab shows who corrected
   what and when. A change of size alone writes none;
4. the **remembered box share** of the corrected fish is written, and
   the one counted under the wrong fish given back.

**The Sci name** (0.46.38.1: "when I Correct a fish … it deletes the sci
name and simply leaves it blank"). The panel — on the order page and the
Stays tab — has a **Sci name** box. Picking a fish from the list fills it
with the name the list shows: the product's own, else the species
list's (a product with no species-list row used to leave the line's
EMPTY). For a picked fish the server works the name out again itself
(`Identify::fish_from()`, `record_names()`): the box's name is stored
when it is one on record for that fish — a species-list row the search
shows on its own shows the row's name — else the product's own first,
never a name from the post that is on no record; a name typed in the box
is the owner's own and is stored as typed (cleaned). A fish typed that is
on no record (no product, no species-list fish) leaves the box empty, and
under it "sent as: <the name the line or group had>" with **Use it**,
which puts that name back in the box. The old name is kept on the line /
group (`sci_sent_as`, written the first time a name is wiped, never
overwritten; the panel shows that first name) and shown under the empty
Sci name wherever that line or group shows it — the order line, the
Stays tab — until a Sci name is saved, or **none** dismisses it
(`sci_sent_off`). A group's Sci name is its line's: a split group
corrected to another fish (its line says "part of this line is …") has
no Sci name box and never writes its line's — the name rule and the Sci
name rule are the same (`Identify::stay_sci()`, `stay()`). On the Fish
groups tab a group of a split line whose other group is still the
line's fish hides the box as soon as the fish picked or typed is not
the line's — "No Sci name: as another fish, this group keeps none of its
own. Its fish order line keeps its own Sci name." — unless every other
group is already that fish (then the line follows and stores it); a
hidden box posts nothing (`Identify::stay_others()` from one read of the
lines' groups, `Store::line_groups()`; the page's `sciBoxHidden()`). A
split group of another fish corrected back to its line's fish keeps the
line's own Sci name (the record's no longer overwrites it). The same fish typed
again (`Identify::same_fish()`, to set a size) changes no Sci name; what
the box holds at Save is stored; *Still unknown (??)* keeps its rule. The
top of the order counts the lines with a fish, an empty Sci name and a
"sent as" note — amber "N sci names to look up" beside "?? N to
identify", a link to the first (it opens the Entry tab; a Save that
clears a note redraws it). A line blanked before this update has no
"sent as" (nothing is shown, nothing invented); "as written" / "arrived
labeled" texts stay as they are. The phone and an older page (no box)
keep the rule from before, now with the product's own name. Database
1.10 adds `order_lines.sci_sent_as` and `sci_sent_off` (and the stays').

The same correction runs when the species or the size is changed in the
Stays tab's **Edit**, and when the species, the ?? box or the size of a
line **that already became a stay** is changed in the order editor's
grid. A line without a stay is the order as typed: retyping its species
there records no label (*Correct the fish…* does) — except that ticking
?? on a named line that received fish keeps the name as what the label
said, so a fish marked unknown while unloading still counts as
mislabeled once it turns out to be something else; and unticking it on
a line that arrived unknown keeps the "??" name in the label's place.

**A page that was already open.** A page loaded before a fish was
corrected elsewhere — the phone, the other tab, another window — still
holds the old fish, and saving it must not undo the correction. The
order page (per line) and the Stays tab's Edit post back the token
their row was rendered with: the name, the "??" flag, the size and, on
a stay, the product link (`Identify::seen()`). When the row as stored is
no longer that:

- an **order save** keeps the stored fish on that line — name,
  species-list id, scientific name, flag and size — and saves the rest
  of the row; no stay is touched, no event written, the label and the
  remembered share stand. The reply says how many lines kept a fish
  corrected after the page was loaded, names a fish that was typed over
  one as *not saved*, and the page reloads on the lines as they are
  (the notice is repeated there). *Check in* and *Correct the fish…*
  save the page first, so they are covered too;
- the **Stays tab's Edit** saves its other fields and leaves the fish,
  its size and its product as corrected (the reloaded tab says so);
  when the fish was changed on that stale row as well, nothing is saved
  and the reply asks for a reload.

A save's reply carries the tokens of the lines as saved, so the page
that stays open is not stale after its own save — except for a line
that kept a corrected fish, which stays stale on that page until it
reloads (Save pressed twice keeps the correction twice). A row posted
without a token (the importer, an older page) is taken as typed.

**A group that was split** has several stays on one order line, and
**the line follows its stays only when they all agree**. While a sister
stay is still a different fish, a correction changes that stay alone and
the line gets a note — "[part of this line is Lined Wrasse — stay #12]",
one per stay that is not what the line says — and no label and no
remembered share: its percent is still the whole line's. Once the last
sister is corrected to the same fish, the line follows and the notes go.
A correction made on the order line itself corrects the line and every
stay that still carried the line's old name — the one step for a split
group that is all the same fish, and the way to reach a sister stay that
is already closed —; a sister already identified as something else keeps
its own (and stays noted). So identifying one half of a split group on
the phone leaves the line and the other half as they were — nothing is
identified that nobody looked at — and the toast points at the other
half and at the order line.

**Where it shows.** A *N need identifying* chip on the Board (linked to
the Stays tab filtered to them), a *Needs identifying* filter and marker
on the Stays tab, "?? N to identify" on the Fish orders list and by the
order's status, the marker on the order line, "needs identifying" on the
phone's rows — and the "??" itself wherever the species is printed.

**Mislabeled, in the Stats.** A line that received fish is *mislabeled*
when its label names another fish than the one it turned out to be;
*Stats → By supplier* and *By origin* show them with their rate over the
lines that received fish, and count the unknown fish **not identified
yet** apart (a fish is not mislabeled until it has a name). A line
corrected back to what its label said is not mislabeled, and neither is
a fish that arrived unknown, however often its name is corrected.

## Species

The workbook's Fishlist as a table: name (unique), scientific name,
group, fish per box (24 by default), FisHotel's price, a competitor's
price / site / date, reef-safe, max size, notes, and an optional product
link. A species may or may not be a product — most are never listed.
The Arrival screen's search, the voice parser's candidates and the order
editor read the products and the species rows **as one list, deduped by
lower-cased name**: a species row linked to a listed product, or named
like one, folds into that product (its scientific name fills a missing
one, a different common name joins the product's common names, its per
box and price ride along); any other row is an entry of its own, with its
product link (which may point outside the fish categories) or none. The
candidate cache is dropped by every product, species and alias save.

**A fish that is on a fish order is in the system.** A fish typed on a
fish order line — *use as typed (unlisted fish)* in the importer, or a
name typed on a line — is linked to no product and to no Species row,
and the search used to miss it. Every search box of the section — the
phone's Arrival, *Add fish already here* and Identify, the order line's
own suggestions and the Identify and *Add fish already here* panels in
wp-admin — now also offers (`Store::fish_search()`, `Order_Fish`):

- the fish named on the lines of the fish orders that are **not closed**
  (draft, ordered, received), and
- any unlisted fish that is **alive in a tank** (the fish of an order
  closed since, or one added by hand),

each **once** — case and spacing aside, in the spelling of its newest
line —, with its scientific name when a line has one and a word saying
where it comes from: "on fish order 2026-9" (the order's ref) or "in
tank 512". They rank **below** the products and the Species rows that
answer the term as well (a name that is what was typed, then one that
starts with it, then one that holds every word, then anything found
another way; a product or a Species row is judged by the best of its
name, the learned name that found it and its common names — typed "pj",
the product "pj cardinal" was learned for stays above a line's "PJ
Cardinal"); the entries that were listed before keep their order.
**Picking one is "use as an unlisted fish" with that exact spelling** —
no product, no Species row, nothing created —, and on an order line its
scientific name fills an empty field: the group in the tank and the
order line read as the same fish wherever fish are grouped by name (a
name is stored as it is spelled, a "<" included: "Clown Goby <1in").
**The fish of a fish order still go into their tanks through the order's
own Check in.** An Arrival or *Add fish already here* with such a fish
makes a group of its own, linked to no line — the Arrival writes the
order's ref on it, so the Stays tab says which fish order it came on —
and a Check in of the same line afterwards would put the same fish in a
tank a second time.
Never offered: a line or a group that is linked to a product or a
Species row — by its link, by the group it was checked in as, by the
line a group was checked in from (whatever that Species row is called
now) — or
carries the exact name of one (it is found as that — so a
fish that later gets a product or a Species row stops being offered this
way), an unknown "??" fish (it has no name), a closed order's fish that
is no longer in a tank.
"A product" is one that still exists — the rule of *Fish with no
product yet* below: a group still linked to a product that is in the
trash, or was deleted, is an unlisted fish here (the product search does
not find that product, so the fish would otherwise be found nowhere),
as that list shows it.
A **similar spelling** stands under every letter-for-letter answer:
when no product, Species row or learned name answers and the lists fall
back to their near spellings (see *The fish search* below), those go
under the order-line fish that are spelled as typed; and when nothing
at all answers letter for letter, the order-line fish are tried by the
same near-spelling rule (`Order_Fish::nearly()`) and follow the lists'
near answers — still saying where they come from, and marked *similar
spelling*.

The list is two reads over the section's own tables, each with a row
cap and neither growing with the history (closed orders and empty or
closed groups are out in the query itself; past 1,000 fish the ones
alive in a tank and the newest lines' are kept); it is kept beside the
candidate cache for ten minutes and dropped with it by every product,
species and alias save — and, alone, by every write that changes the
answer: a fish order saved, imported into or deleted, its status
changed (the check-in, a close), a line's fish corrected, a group
checked in, identified, corrected, moved to another tank or emptied —
any named group, with or without a product on it: a group whose product
is in the trash is an unlisted fish, and the rule
(`Order_Fish::stay_changes()`) cannot know that without a read. A
loss that leaves fish alive drops nothing. A product deleted for good —
no trash, so nothing saves it — drops both through `deleted_post`
(`Clean_Room::product_deleted()`; any other post deleted drops nothing). The voice parser's and the
importer's candidates are as they were (products, Species rows, learned
names), and so are the names the Requests section suggests to a
customer: `Store::species_suggestions()` is unchanged, and nobody
outside the section's own search boxes is told what is on a fish order.

The Species tab: search by a prefix of the name or the scientific name (any
word), group filter, 50 per page, inline edit, add, *Link product* (a
product search over the fish categories), delete — refused while an
order line names the species —, the open-stays count (by product when
linked, else by name).

## Fish with no product yet

"Is there a way that we can mark any of the fish/products that don't
have anything tied to them yet so I can easily do that…" A new fish on
an order has no product in the shop yet; this is where that is seen at a
glance, and the way from there to a product.

**One rule** (`class-no-product.php`, pure — every screen below asks it):

- a **fish order line** has a product when its species-list row is
  linked to one, else when exactly ONE fish product is named like the
  line — `Shop_Price::product_of()`, the rule the shop price reads by —
  and that product still exists;
- an **open stay** has a product when its own product link points at one
  that still exists;
- a product **in the trash, or deleted, is none**; a **draft is a
  product** (the owner is working on it);
- a **"??" fish** is a different case: it needs identifying first, and
  reads so — it is never counted as a fish without a product;
- a **closed fish order** is history and is never written on: a line of
  one that was only typed with a name of the species list reads its
  product through the row of that name (`No_Product::through_list()`).

Lines and stays are gathered into **fish** as the Stats gather lines
(`Stats::fish_key()`): the species-list row — the line's own, or the row
with the same name —, else the name as typed, case and spacing aside. A
stay goes with its order line while it carries the line's name. One row
per fish, never one per line.

A group **put in a tank by hand** stands for no order line — the phone's
Arrival of a fish picked as "on fish order 2026-9" writes that ref on
the group (`order_ref`), and the Stays tab's Edit lets one be typed. It
is that order's all the same (`No_Product::named_order()`, the ref's
case and the spaces around it aside): its row names the order, and takes
the scientific name, the sizes, the landed cost and the target price of
the order's line of the same fish. On the list narrowed to one order it joins the
fish that order's lines put there — its tank, its fish alive — and adds
no row: the count beside the order counted the lines. An order that is
not among the ones the list read — a closed one, by default — is read
for it by its ref (`Store::orders()` with `refs`, one more read of
orders whatever the groups, none when no group names such an order); a
closed order's lines still make no row of their own.

**The mark**, wherever the owner already looks — each for ONE read of
the post statuses of the products involved (`Store::product_statuses()`),
never a query per row:

- on a fish order's lines, in **Entry and Numbers**: a small tag *no
  product yet* beside the fish, whatever price was typed with the pencil.
  A Save redraws it; it leads to the list narrowed to that order;
- on the **Fish orders** list: *N without a product* beside the order's
  status — its FISH, so the same fish in two sizes is one. It is the
  list narrowed to that order, row for row: a line whose own group in
  the tank lacks the link (`No_Product::group_lacks()` — the product was
  added after the check-in) is counted and tagged too;
- on the **Board**: one chip, *N fish with no product yet →*, hidden at 0
  (it adds the lines of the orders that are not closed to the stays the
  Board already has);
- on the **Stays** tab: the old "no product" reads *no product yet* and
  links to the list.

Only what matters **now** is marked: a line of an order that is a draft,
ordered or received — or of a closed one whose own group is still in a
tank —, and every open stay. A closed order's other lines are history
(the workbook import linked no species to a product, so nearly all of
them are "without").

**The list — Species → Fish with no product yet**
(`?tab=species&view=no-product`; the Species tab is where the fish and
their product links already live, and the tab now has a strip of two
views). By default the fish that matter now; a button shows the fish of
closed fish orders too (the newest 500 orders are read, 50 fish a page),
and `order=<id>` narrows it to one order — what matters now of it, the
fish its count counted; a closed order has a button for all of its
fish. Per fish: the name as typed
(the newest order's), the scientific name, the sizes seen, the fish
orders by ref (each a link) and the tanks with how many are alive, what
it cost landed per fish on its newest order that has a cost, that
order's target price, and the planned prices — a price typed with the
pencil on an order that is still open, said with the size of the line
it was typed on. The fish in tanks come first,
then by name. The "??" fish are a group of their own under the list,
with the existing *Identify…* (a group in a tank) or a link to their
order (a line).

**From the list to a product**, two acts per fish
(`class-admin-no-product.php`; AJAX `fishotel_cleanroom_no_product`):

- **Link to a product…** — the Species tab's product search; on a pick
  the fish's species-list row is linked (`Store::link_species_product()`
  — a row is added under the name the fish was typed with when it had
  none), every line of the fish on an order that is NOT closed, typed
  with that name, gets the row's id — a closed order's line is left as
  it is (the row's per box and group would come with the id and change
  what that order cost; it follows through the row's name instead) —,
  and every open stay without a product gets the link through
  `Identify::stay()` — which, the name and size unchanged, writes the
  link alone: no event, no label, no "mislabeled". No alias
  is written: a species row linked to a product already folds its name
  into that product's names in every search. When the species list or
  the shop already has a product under the fish's name (a group typed as
  unlisted never got the link), the row offers that product alone —
  *Link to it* —: another pick would move every fish order line of the
  fish as well, so it is refused and left to the Species list. There,
  *Link product* now moves the open groups that carried the row's old
  product too (`Admin_No_Product::species_relinked()`), so a wrong pick
  is undone in one place; removing the link takes it off them.
- **Start a draft product** — makes a WooCommerce product as a
  **draft**, never published here, shaped as this shop's fish products
  are: a product with variations, the `quarantined-fish` category on the
  product itself, the scientific name in `_fh_scientific_name` and, in
  italics, as the short description, the size attribute with one
  variation per size seen (stock managed, 0 in stock), the regular price
  of a size = the planned price typed FOR THAT SIZE, else empty — never
  a guessed one, and a price typed on the 1-2" line is not put on the
  2-3" variation; the shipping class is left to the theme, which sets
  it on publish. A planned price with no variation to go on (a line
  without a size) is put nowhere, and the reply says so. The fish is
  then linked to it as
  above, and the reply says what was made, what is left (photo,
  description, price, stock, Publish) and links *Finish it in the shop
  →*. It needs `edit_products` besides the section's capability and has
  a nonce of its own. **A second click never makes a second product**:
  the product the fish has is opened, and a draft started for it before
  is found by its marker (`_fh_cleanroom_fish`, the fish's name key;
  trash left out) and adopted. One click at a time per fish: the
  database's own lock (`Store::lock()`, GET_LOCK asked without waiting),
  and the fish is read again once it is held. **Nor a twin**: when the
  shop already has a product called exactly like the fish — in ANY
  category, the trash left out (`Store::products_titled()`) — nothing
  is made and the product is named; the list shows such a fish with
  *Link to it* and no draft button (with several namesakes: no offer,
  the owner picks).

**The fish search** (`Store::species_suggestions()` — this list's
product box and the Species tab's *Link product* ask it as it is; the
order page, the Stays tab, Identify and the phone ask
`Store::fish_search()`, which adds the fish of the fish orders, see
*A fish that is on a fish order is in the system* above) reads the
products of the fish categories and of EVERY category under them
(`Store::with_descendants()`; it used to stop one level down, so a
product ticked only in "Quarantined Fish → Wrasses → Flasher Wrasses"
was no fish product) — the names an order line is held against to
decide whether it is an unlisted fish are read by the same categories.
When nothing matches letter for letter it tries a
near spelling (`Species::near()`: every typed word in one of the fish's
names, a word of four letters or more one slip off, two from eight
letters on) and marks the answer *similar spelling*. When the shop has
a product of that name outside the fish categories, the box says so and
what to do (`Store::search_hint()`) — also when the only answer is a
fish typed on a fish order: that fish HAS a product, in the wrong
category; the product box has its own
"nothing found" that says where it looks.

**The list and the search go by the same fish.** Every fish on this
list is found by its name in the fish search, and a fish the search
offers as a fish order's or a tank's own is a row here, under the same
key (the name, case and spacing aside). After *Link to a product…* or
*Start a draft product* the fish is found as that product, once: the
link is written through the Store (the Species row, the lines, the
groups), and each of those writes drops the search's kept list
(`tests/search-together-test.php`).

**A draft is invisible to customers**, and the section reads it
sensibly: the phone's and the editor's fish search list it (they read
drafts); the order's shop price reads its variations' regular prices,
and says "no shop price yet" while they have none; the Stays tab's
*Coming Soon* works on it; the Requests section links no customer to it
until it is published.

**A page that was open before the link.** The order page carries a
line's species-list id in a hidden field; a page loaded before the link
posts it empty. A line that still names the fish it already is keeps the
id it has (`No_Product::keep_species_ids()`), so a late Save does not
take the fish off its product again; a line typed to another fish is
taken as typed.

No table, no column, no option, no cron: the feature reads, and writes
only what the Species tab's link and Identify already wrote.

## Stats

Five views under one tab — **By year · Compare years · Species · Prices
to raise · Real sales** (`?tab=stats&view=compare|species|prices|sales`;
no `view` is *By year*, the tab as it always was).

**Estimates and actuals.** Everything the first four views call revenue,
"up or down", profit or margin is an ESTIMATE, as it was in the
spreadsheet: survivors × what the fish sells for — the price typed on the
fish order line (`worth`) when there is one, else the shop price as
it is read today (see *The shop price is read*) —, less the landed cost.
A line with no price at all adds no revenue; the order page leaves such
a line out of its own "up or down", while the groupings here still count
what it cost. Only *Real sales* shows what
customers actually paid. Every view says which is which in a line at
its top, and the estimate columns are headed "Est.".

### By year

Per year (the order's received date, else its order date): the per-order
rows, then the same figures two ways, both shown and both exported:

- **weighted** — Σ ÷ Σ over every order: fill = Σ received ÷ Σ ordered,
  survival = Σ survived ÷ (Σ received − Σ DOA) over the orders whose
  survivors are known, DOA = Σ DOA ÷ Σ received, landed, revenue, up /
  down;
- **as the spreadsheet averaged them** — the UNWEIGHTED average of each
  batch's fill / survival / DOA rate over the batches that received
  anything (each rate over the batches where it is defined: a batch
  whose survivors are not typed yet is not in the survival average, as it
  was "not in the formulas yet"), and *total fish through QT* = Σ
  survived;

a card **Fish already here (added by hand)** when there are any — the
groups and fish added, alive now, shipped and lost (all years), how many
groups in tanks have no arrival or no cleared date, and how many were
left out of every figure here: they belong to no fish order (see
*Fish already here*) —, and the weighted figures by supplier, by origin and by species group
(the species row's group; "(no group)" otherwise). By supplier and by
origin also say how the labels held up: **Mislabeled** — the lines that
received fish whose `label_name` differs from the fish they turned out
to be, with the rate over the lines that received fish — and, counted
separately, **Not identified yet** (the unknown fish still waiting for a
name).

### Compare years

Two or more years side by side (tick them; the last two that have
orders by default; at most six): for the totals, each supplier, each
origin and each species group, a row per year with the weighted figures
— orders, ordered, received, fill, survived, survival, DOA and its
rate, landed, est. revenue, est. up / down — and under each year but
the first its change from the year before (`Stats::compare()`, pure):

- a count and money that cannot be negative: the difference, with the
  percent where one is defined (never from zero);
- a rate: in **points** (80.0% → 83.2% is +3.2 pts), never a percent of
  a percent;
- up / down, which can cross zero: the difference only.

A supplier, origin or group with **no order in a year shows a dash
there, never a zero**, and no change is shown into or out of that year
(a change never jumps over a missing year either). The totals of a year
without orders are real zeros. Suppliers and origins are one name
whatever the case; a species group is its exact name, as on *By year*.
The years offered are every year that has orders
(`Store::order_years()`), and each year picked is read by itself,
exactly as *By year* reads it — one read of every order stops at the
newest 500 (`Store::ORDERS_LIMIT`) and would lose the old years.

### Species

One row per fish and year (`Stats::by_species()`, pure): orders,
ordered, received, DOA and its rate, survived and the survival rate,
landed total and per fish, and the estimates — revenue, profit
(revenue − landed) and margin (profit ÷ landed). A year, or every year;
a search over the name and the group; every heading sorts (a link, no
script: most first, then the other way round). A fish is its row of the
species list — a line typed with the exact lower-cased name of a row
counts for that row — else its name as typed; the fish nobody has
identified yet are one row, so **the rows of a year add up to that
year's totals**. **The rows of a group add up to that group on *By
year*** too: a row's group is the one *By year* files its lines under —
the group of the species row a line is linked to, and none for a line
that was only typed with a species' name (it is not linked, so it is
"(no group)" there). A fish that has both kinds of line in one year is
therefore two rows that year, one per group (pick the fish from the list
on the order line and they are one). A fish with no survivor count on
any line has no estimate: it shows "survivors not known yet", sorts last
by those columns, and exports empty cells.

### Prices to raise

**Read-only — nothing here ever changes a price.** One row per fish
received at a price on a fish order (`Stats_Prices`, pure):

- **landed / fish, latest** — Σ landed ÷ Σ received over the fish's
  lines in the latest order that has it (by the order's date, then its
  id);
- **landed / fish, last 3** — the plain average of that figure over the
  last three such orders;
- **suggested** — exactly the costing's: landed per fish (latest) × that
  order's markup, to the nearest 5;
- **FisHotel's price** — the linked product's current price when the
  species is linked and the product has one (a product with variations:
  the variation of the size the latest order's lines carry, when
  exactly one price answers to it; else its lowest variation price,
  marked as such), else the species list's price, else "no price on
  file";
- **gap** = suggested − price, **margin now** = (price − landed, latest)
  ÷ landed.

The list shows the fish priced under the suggestion, the biggest gap
first; *Show all fish* adds the rest (by gap, then those with no price
on file). Filters: species group, and supplier — which costs every fish
from that supplier's orders alone. The current prices are read in one
query straight from the product tables (`Store::product_prices()`: the
active `_price` of the product and of its enabled variations). A fish's
group here is the species list's (the row its price comes from). The
list is built from one read of the orders — the newest 500: it is the
latest order of a fish and its last three that matter — and once there
are more orders than that the page says so: a fish last ordered before
those is not listed.

### Real sales

What customers actually paid, per fish and year, from WooCommerce's own
order tables: `wc_order_product_lookup` (a row per order line and per
refund line: quantity and net revenue — after discounts, before tax and
shipping) joined to `wc_order_stats` (status, date, parent). WooCommerce
keeps both for every order whatever the order storage (HPOS on or off).

**What counts.** A line counts when its order is in a status of
Settings → *Sales statuses* — WooCommerce's paid statuses
(`wc_get_is_paid_statuses()`) plus every registered status whose slug
contains "ship", until a list is saved by hand. The card marks the
statuses WooCommerce leaves out of its own reports (its Analytics
setting and the `woocommerce_analytics_excluded_order_statuses` filter:
unpaid orders, and an order that only copies the lines of other orders —
a combined-box wrapper, whose row in WooCommerce's stats keeps its own
excluded status for life); they are never suggested, and ticking one
could count fish twice. A sale belongs to the
year its order was placed. **Refunds are net**: a refund line is taken
off the line it refunds (`_refunded_item_id`), in the year of the order
it refunds — a fish sold in December and refunded in January is simply
not a December sale, which is why a year can differ a little from
WooCommerce Analytics, where a refund counts on the day it was made. A
refund also takes the STATUS of the order it refunds, as that order
stands in WooCommerce's stats now — whatever its own row says —, so a
refund booked on an order that does not count never counts either.
Money refunded without naming a line cannot be taken off a fish: it is
shown apart ("Refunded without naming a line") and is in no row.

**Which fish a line is** — in this order, and by nothing else:

1. its product (every variation included) is a species row's linked
   product;
2. it is an invoice fish line the Invoices section knows
   (`fishotel_invoices_for_order()`, while that section is switched on —
   the function itself is always declared, so the section is asked) and
   that line names a species or a linked product;
3. an **exact lower-cased name**: the species name, the title of a
   species' linked product, or a learned alias — for a shop product no
   species is linked to, its title; for an invoice fish line (the
   theme's `_fh_invoice_fish` lines, or the "Includes" snapshot
   `_fh_invoice_lines` of an invoice kept as one line), the name typed
   on the invoice.

An invoice kept as one line is split into its fish only when its lines
— the Invoices section's, else the snapshot — all carry a price and add
up to what was paid for it, to the cent; otherwise it stays whole.
**Everything else is "not matched"** and listed with its units and its
money, by kind — shop products without a species, invoice names that are
no species, invoices kept as one line (with why), lines without a
product, credits inside such invoices and an invoice's "Adjustment" (the
line that brings it up to a stated price reaches an order as a fish
line; it is told by the Invoices section's
`fishotel_invoices_is_adjustment()` and counted with the credits, never
as a fish sold) — each kind saying what would get it matched. Matched + not matched is always every paid line of the year
(*How it adds up* shows the sum and would say so if it ever were not);
nothing is guessed. Which fish a sale is gets decided on every view from
the species list as it is then, so linking a species to its product (or
giving it the product's exact title) shows at once.

**Per fish:** units sold, actual revenue, the average price paid beside
today's list price, the estimated revenue of that year's fish orders
beside the actual, that year's average landed cost per fish (landed ÷
received over its fish order lines of the year), the cost of the
units sold, and the **actual profit = actual revenue − units sold × that
landed cost**. A fish that sold in a year in which none landed gets **no
profit figure**: the cell says "no landed cost in 2026 (last landed:
4.00 a fish in 2025)" — the earlier cost is shown for reference and
nothing is computed from it — and the line under the table says how
much revenue the profit total therefore leaves out. The cost of fish
that died is not taken off here (the landed totals are on *Species*),
and neither are shipping, tax, fees or credits charged as their own
order line.

**Bounded and cached.** Nothing runs outside the Stats tab. A year is
read in pages of 5 000 lookup rows by the table's own key (line id, then
order id — a whole-order refund is stored under the order's line ids),
at most 40 pages (past that the view says the figures are incomplete),
every query prepared; the Invoices section is asked only about the
orders that hold invoice lines (at most 1 500 a year). The result is
kept in ONE transient (`fishotel_cleanroom_sales`: the last eight years
read, twelve hours) and dropped when an order changes status and when
WooCommerce updates its order tables — which it does a moment after the
order is saved, usually in another request — and by the **Refresh**
button. **A read that fails is never taken for the end of the year**:
the store's sales readers answer `null` (not an empty list) when a
query fails, the reading is then marked failed — the page says every
figure is INCOMPLETE, the export's last row says so too — and it is
**not cached**, so reopening the page reads the year again. The landed
cost beside the sales is the whole year's even past the newest 500
fish orders (the year shown is then read by itself); the "last
landed" note about an earlier year rests on those newest orders.
Without WooCommerce's tables the view says the sales are not
available and still shows the landed costs and the estimates. The
numbers come from WooCommerce's Analytics tables: orders from before
Analytics existed show only after *WooCommerce → Analytics → Settings →
Import historical data*.

**Old invoice orders.** An invoice order from before the theme itemised
invoices is one line with no fish recorded: it shows under *Invoices
kept as one line* as "no fish lines recorded on the order". When the
theme that has the tool is running, the help there names it — *FisHotel
Theme → Tools → "Add fish lines to past invoice orders"* — and says to
press Refresh afterwards; the cache is also dropped just before that
tool runs (`admin_post_fishotel_invoice_backfill`, priority 1), since it
rewrites order lines without any status change.

**For the Invoices section (and anyone else).** Before
`fishotel_invoices_for_order( $order_id )` is called, the filter
`fishotel_cleanroom_sales_invoice_lines` is asked (`null`, the
WooCommerce order id); whoever answers hands over the invoices that
order paid in **exactly the shape `fishotel_invoices_for_order()`
answers** — nothing else is read, nothing is guessed
(`Stats_Sales::invoice_parts()`): a list of invoices, each an array with
`product_id` (the invoice product) and `lines`, each line an array with

```
kind                     fish · credit · discount · note
name                     the name it goes by (matched to the order line by its exact name)
qty                      units (a fish line)
unit_price               PER FISH; null when none was typed (the fish then has no total)
amount                   what the line adds to its invoice, signed: negative for a credit and a
                         "Discount", positive for an "Adjustment" up to a stated price
species_id               the species-list row the fish is — what makes the match exact
product_id, variation_id the shop product, when the line was picked from one
```

The "Includes" snapshot the theme keeps beside an invoice kept as one
line (`_fh_invoice_lines`: `name`, `qty`, `price` per fish, `kind` fish /
credit / note, `product_id`) has its own reader,
`Stats_Sales::snapshot_parts()`.

A species id that is not in the list is not believed (the line falls
back to its exact name); an exception over there never breaks the tab.

## Dates on the screens

**A person reads a date as MM-DD-YY — 11-27-26 — and never types one.**

*Reading.* Every date these screens show (the Board, To do, Stays, Fish
orders, Species, Stats, Events, the temporary tanks and their history,
the product's *Clean room* box, the phone, every message, toast and
notice, and the order note of a hold) is written by the plugin's one
helper: `\FisHotel\Misc\Dates::us()` in PHP (`includes/class-dates.php`)
and `fhDates.us()` on the page (`admin/js/fishotel-dates.js` — a script
dependency in wp-admin, inlined before `front-desk.js` on the phone). A
date and time reads "11-27-26 09:14", site time (`Admin::site_time()` →
`Dates::stamp()`). To change how dates read everywhere, change those two
files; both are run against `tests/fixtures/us-dates.json`. The helper
works on the digits alone — a date is a calendar day and is never passed
through a clock or a time zone, where it could slip to the day before.

*QT start* (0.46.36) is picked the same way — beside *Check in received
fish*, on the fish order's QT start card, on a group's Edit and on the
phone's Arrival and Dates sheets — and shown MM-DD-YY ("QT starts
Mon 12-14-26" where a person plans with the weekday); it is stored
YYYY-MM-DD in the note `qt_start:YYYY-MM-DD`.

*Picking.* Every date is picked on the browser's own calendar
(`<input type="date">`: month/day/year in a US browser, a wheel on a
phone). The two questions that used to be typed as YYYY-MM-DD — the
Stays tab's **Cleared…** and **Sale date…** — open a small pop-up
(`fhDates.ask()`, the words from `Admin::stay_date_words()`, what it
asks from `stayDateAsk()` in `clean-room-admin.js`): the calendar, the
helpful sentence, **Save**, **Cancel**, and the button that means what
an empty answer meant — **Not cleared** (the cleared date is removed),
**Use the batch date (12-12-26)** or, when the batch has none, **No
date** (the group's own sale date is removed). Enter saves; Esc, Cancel
and a click outside save nothing; Tab stays inside; focus goes back to
the button. Save with nothing picked is refused in words — an empty
calendar is never taken for "no date". On the phone's Dates screen a
group with its own sale date has the same **Use the batch date (…)** /
**No date** chip beside the suggestion.

*What does not change.* Everything stored or sent stays YYYY-MM-DD: the
columns, the event notes (`sale_ready:2026-05-20`, `cleared:…`,
`checkin:…`), what the pop-up and the phone post (`date=2026-12-04` —
the server refuses anything else, `12-04-26` included, and never
guesses), the phone's screen payload, every `value`, `min`, `max` and
`data-*` attribute, the CSV and XLSX exports, and the Health log line of
a batch date change. A note somebody typed is shown as typed.

*A date in a sheet.* The workbook and pasted sheets are read by the same
reader (`Dates::parse()`, through `Import_Map::to_ymd()`): 7/2/26,
07-02-26, 07/02/2026 — month first, a two-digit year is 20YY — or
2026-07-02, with or without a time after it. A date that does not exist
(2/30/26, month 13) is never moved to another day: the cell reads as no
date, and the import's warning says "2/30/26 is not a day on the
calendar."

## Exports

The stays CSV and sheet gain one last column, `qt_start_date` (the day
QT started, when later than Received), only in an export that holds such
a group — a site that never started QT late exports exactly the columns
it always did; the `day` cell is the treatment day, blank while a group
waits for its QT start (0.46.36).

XLSX everywhere, CSV where it is one table: orders + lines (two sheets;
the CSV is the lines), species, stats (Orders, Totals — weighted beside
sheet-style —, By supplier, By origin, By group; the CSV is the orders),
stays (beside the existing CSV), and the Stats tab's further views —
**compare** (Totals, By supplier, By origin, By group: per name a row
per year, then per pair of years a "change" row — absolute, a rate's in
points — and a "change %" row, a fraction where a percent is defined;
a year without an order is a row of empty cells; the CSV is all four in
one table with a leading `section` column), **species-years** (the
Species view as shown: its year, search and sort), **prices** (the
Prices view as shown: its filters and "show all") and **sales** (Sales
by species, and Not matched — the kinds with their biggest items, then
matched + not matched = every paid line, and the refunds that named no
line; the CSV is ONE table that carries both, behind a leading `section`
column and under the species sheet's headings plus `order_lines`: *Sales
by species*, *Not matched* — one row per kind, the kind under `group` —,
*Not matched, biggest items* — already counted in their kind — and
*Sums*; without a search the revenue of the first two sections adds up
to every paid line). An empty cell is "no figure": never
a 0 for a fish without a price, a profit without a landed cost or an
estimate without a survivor count — and, on the orders' Lines sheet,
`worth` is what the fish sells for as the costing took it (the typed
price, else the shop's as read at the export), with `profit`, `margin`
and `worth_it` empty for a line without one; the orders' `up_down` and
`ratio` are the page's, which leave such lines out. Columns added since are appended last,
so a sheet built on the older positions keeps reading them: `size` and
`needs_id` on the stays; `size`, `box_no`, `box_pct`, `needs_id` and
`label_name` on the orders' Lines sheet; `forum_link` (0.46.35, the
order's forum thread) last on both orders sheets; `received_lines`, `mislabeled`,
`mislabeled_rate` and `not_identified` on the stats' Orders, By supplier
and By origin sheets (and four rows at the end of Totals). All are admin-post downloads with a
nonce and `manage_woocommerce`, named `fishotel-<thing>-<Ymd-His>.xlsx`.
The writer (`class-xlsx.php`) needs nothing but the zip extension: text
is written as inline strings — never a formula, whatever it starts with
—, numbers as numbers, nulls as empty cells; sheet names are cut to 31
characters with the forbidden characters replaced. Without the zip
extension the same request sends a CSV and says so on the next page.

**Print tank labels** opens an admin-only printable page: one 3.5 × 2 in
label per active tank with the number large, area / building / size
small, and a QR of the Front Desk URL generated as inline SVG by the
section's own encoder (`class-qr.php`: byte mode, error correction M,
versions 1–6, verified module-for-module against python-qrcode). Every
temporary slot gets a label too — "TEMP 1" large, "901 · Temporary ·
…" small, free or set up — so a set can be laminated once and reused:
a slot's label always opens whatever is set up in that slot.

## Importing the workbook

Settings → **Import workbook** (`manage_options`) brings the
FisHotel-YEAR spreadsheet onto the site — once for the history, again
whenever Jeff wants the latest Fishlist prices.

1. **Upload** the .xlsx / .xlsm (at most 20 MB; `wp_handle_upload` with an
   explicit mimes list and `test_form` off). The file lands in
   `wp-content/uploads/fishotel-private/` under a random name — a folder
   created with an `.htaccess` that refuses every request (both Apache
   generations) and an empty `index.html`; on nginx it is only as private
   as the server's rules, which is why the name is random and the file
   lives there ten minutes at most (a one-off cron event scheduled with
   the upload deletes it even when nobody comes back to the preview).
   fileinfo calls every OOXML spreadsheet an .xlsx, which WordPress reads
   as a mismatch for an .xlsm, so the upload hands an .xlsx / .xlsm name
   whose content fileinfo calls a spreadsheet its type back (a renamed PHP
   or text file is still refused).
2. **Preview.** The reader (`class-workbook.php`: ZipArchive + XMLReader,
   cached values only, formulas never evaluated, the `PW` sheet never
   opened, no DTD or external entity ever loaded, every part read through
   a bounded stream — at most 50 MB whatever the zip's directory claims,
   refused when its length does not match the claim — and a sheet or a
   shared-strings table of more than 300 000 values refused, so a small
   crafted file cannot exhaust the memory) and the mapper (`class-import-map.php`: `Fishlist`, `Data`,
   `FishSheetStock`, every `Recieved (N)` with its `QT Tanks (N)`, columns
   found by header text, labels by text) turn the file into species,
   orders with lines and logs, box rates and the stock list; the panel
   shows what a run would create, update or skip per entity, the stays
   estimate and the reader's warnings (a species on a batch that is not
   in the Fishlist, a label not found, a sheet skipped). The preview
   waits ten minutes in a per-user transient; a file the reader cannot
   open is refused with its reason.
3. **Import now** with the options — *create stays for batches received
   in the last N days* (default 45, 0 = none), *the Spa building those
   batches land in* (the 205-gallon system by default) and *import the
   treatment logs* — runs `Import::run()`:
   - **species** upserted by lower-cased name: the sheet fills name,
     scientific name, per box, FisHotel's price, the competitor's price /
     site / date; a value the sheet lacks (a per box of 0 included) never
     blanks one the site has, the site's spelling of a name stays; group,
     reef-safe and max size come from the stock list (by scientific name,
     then by common name) where the row has none;
   - **box rates** merged into Settings → Box rates by supplier + origin
     (the sheet's numbers win for a pair both have);
   - **orders** created by ref `YYYY-N` (the batch number and the QT start
     year — without a QT date the year in the uploaded file's name, else
     the site's year) with the supplier, origin, cost mode, tariffs / flight / import
     fees / credit, the QT start date as the received date, the sheet's
     schedule name and a note naming the sheet — status *received* within
     the stays cutoff, *closed* for older history, *ordered* without a
     date; their lines with the species id by name (an unknown fish keeps
     its name only), ordered / received / per box or bags / price / worth
     / DOA / survived as typed, the landed totals cached through the
     costing; **an existing ref is never overwritten**. The workbook
     carries no size, box number, percent of a box, "??" flag or label
     name, so an imported line has none — whatever the sheet calls a
     fish — and remembers no box share;
   - **stays** for the batches within the cutoff, through the same
     `Orders::check_in()` the check-in button of a fish order uses — an arrival on the
     batch date into the line's tank, else the first empty Spa tank of the
     chosen building, else any empty one, a `doa` loss, the seam fields
     filled — with `source = import` on the stay and its events. The
     workbook carries **no sale date**, so none is set: the preview and
     the result count the groups in tanks without one and name their
     orders, to set *Goes on sale* on after the import;
   - **treatment logs** (when ticked): every row of a batch's `QT Tanks`
     log becomes a building-level log — "Dosed X" / "Added X" a `dose`
     (value = the numeric part of the amount, note "<Medication>
     <amount>" with the medication by alias — the one named first —, the
     text cut so the marker always fits the 2000-byte note), "Tested
     Copper" a `copper`
     reading, anything else a `note` with the text — dated as in the
     sheet in the site zone (noon without a time; a row without a date is
     skipped with a warning), on the Spa building the sheet's "Tanks"
     column names: a number is the building with that system volume
     (205 → Spa 500, 100 → Spa 600; without a match, 205 is the building
     with the most tanks and 100 the other one), "Both" is one log per
     building, blank is the order's building.
4. The file is deleted after the import (also on *Discard*, by the
   one-off cron event ten minutes after the upload, and by the cleanup
   the next upload runs), and the result — counts per entity, the
   problems, the warnings — shows on the panel.

**Idempotent.** Running the same file twice updates the species and
creates nothing else: orders are skipped by ref, lines that already have
a stay by `Orders::check_in()`, logs by the `import:<ref>#<row>` marker
each carries at the end of its note (kept out of sight on the Events
tab); the box rates merge to the same rows.

**A ref taken by hand (0.44.1).** The New fish order form offers the next
free `YYYY-N`, the same refs the workbook's batches carry. An order on
the site only counts as "this batch, imported before" when its notes
still carry the import's line (`Imported from the workbook sheet …`) or
its supplier and received date agree with the batch
(`Import::is_workbook_order()`). Any other order on that ref is left
untouched — not checked in, no logs — the batch is not imported, and the
result says so in red with the way out: give the hand-made order another
Ref and import the same file again.

**The privacy rule.** The workbook holds Jeff's business: species,
prices, supplier rates, batch figures, log lines, passwords. None of it
is in this repository — no seed, no fixture, no test, no comment names a
species, a price or a batch; the test workbook is synthetic
(`tests/fixture-builder.php`, invented names and numbers in the real
layout) and the only process knowledge taken from the sheet is the five
treatment schedules Jeff asked to have in the template. The data reaches
his site only through the file he uploads, and the mapper never opens a
sheet it does not know by name.

## What the fish page will read

```php
if ( function_exists( 'fishotel_cleanroom_product_facts' ) ) {
	$facts = fishotel_cleanroom_product_facts( $product_id );
}
// or, always safe:
$facts = apply_filters( 'fishotel_product_qt_facts', null, $product_id );
```

Both answer **null** for a product with no open stay here (the theme then
falls back to the product's own meta, exactly as when nobody answers);
otherwise:

```
live_total   fish alive across every open stay of the product
ready_total  of those, in stays that are READY today by the one rule: their Ready to ship
             day has come AND they stand in a Clean Room tank (never fish still in the Spa)
in_qt[]      stays still in the Spa: stay_id, qty_live, checkin_date, cleared_date, day,
             sale_ready_date, sale_date_source, sale_ready (bool), tank
cleared[]    stays in the Clean Room: the same fields
next         the stay that can ship first (one for sale, else the earliest sale date;
             a stay without one sorts last): checkin_date, cleared_date, sale_ready_date,
             sale_date_source, sale_ready, day, tank ('Clean Room · Building 100 ·
             Tank 121'), qty_live — or null
```

**For theme authors (0.46.6):** `checkin_date` and `cleared_date` (and
`day`) are **null** when nobody knows them — fish that were already here,
added by hand with an Unknown arrival or clearing (see *Fish already
here*). Show nothing for a null; the facts never carry the word
"unknown". A stay with a known check-in sorts before one without for
`next`. (No theme reads these facts yet.)

**For theme authors (0.44):** `sale_ready_date` is now `string|null` — the
stay's effective sale date (its own, else its batch's, Y-m-d) or **null**
when none has been chosen; it used to be a date always computed as
check-in + 28 days. Treat null as "not for sale yet, date to be
announced". `sale_date_source` is `'own'`, `'batch'` or null. `sale_ready`
is true from the sale date on whether or not the stay is cleared.

Most fish are pre-sold custom orders and never listed; when one is listed
it is Coming Soon with a countdown (the Coming Soon section's
`_fh_release_datetime`). The Stays tab's **Coming Soon** button sets that
release moment to the stay's effective sale date at 09:00 site time —
only when the product exists and the stay has a date; a stay never
assumes one does, and nothing sets it on its own. Photos are stock
photos; nothing here touches them. The lottery for contested fish is the
Lottery Draw section.

### Real quarantine dates on fish pages (0.46.24): `fishotel_cleanroom_public_facts()`

The theme reads **only this** — never `fishotel_cleanroom_product_facts()`
above, which carries tank paths, live counts and group ids for wp-admin.

```php
$facts = function_exists( 'fishotel_cleanroom_public_facts' ) ? fishotel_cleanroom_public_facts( $product_id ) : null;
// or, always safe (the same answer):
$facts = apply_filters( 'fishotel_cleanroom_public_facts', null, $product_id );
// a variation's size value → its key in 'sizes':
$key = fishotel_cleanroom_size_key( $size_value ); // Sizes::slug(): '2 - 3.5"' → '2-3-5'
```

**`fishotel_cleanroom_stay_sizes( array $stay_ids )`** (0.46.28) — the
product and size of tank groups by id: stay id → `product_id` (0 without
one), `size_slug` ('' without one). One query for every id asked, read only;
an empty array while the section is switched off or its tables are not
there. The Packing section asks it for a fish reserved from a group
(`_fh_stay`) whose order line has no shop product (a fish of a paid invoice),
so the fish gets the bag of its group's size.

### Pull today up front (0.46.28.1)

**On the To do tab**, on a day with fish to pull (`Reserve::pull()` has
fish), *Pull today* — headed **Pull today (fish that ship today)** — is the **first block** of the tab — under the tabs,
above the count of things to do, the copper flags and every water system.
Its words, rows and buttons are exactly as before; the block carries the
id `fh-pull-today` (`Todo::PULL_ANCHOR`) so a link can open it directly. On
a day with nothing to pull ("No fish ship today.", or only the fish not
found) it stays where it always was.

**For the Today page**, `Todo::summary()` (and so
`fishotel_cleanroom_todo()`) gains `pull` on such a day only — every other
day its shape is as before: `Reserve::pull_count()` — `fish`, `tanks`
(the tanks they come out of), `boxes` (a combined box once: `Reserve::pull()`
now counts `boxes` from each line's `box`, the combined box an order is
inside — `Ship_Lines::head()['box']`; a list kept from before counts its
orders), `left` (not shipped yet: nothing on the list is ticked by hand, a
fish leaves it when its order ships), `unknown` (fish not shipped yet with
no tank known) — with `text` ("8 fish from 3 tanks for 3 boxes"),
`left_text` ("6 not shipped yet" / "All shipped"), `unknown_text` ("1 fish
has no known tank. Open the list and, under "It is in a tank
already", pick its tank." / '') and `url` (the To do tab + `#fh-pull-today`). The Today page
reads it through `apply_filters( 'fishotel_today_pull', null )`
(`Clean_Room::filter_today_pull()`: null for a user without the To do
tab's capability, `manage_woocommerce`). The Today page heads its block **Pull today**, with one
button, **Open the list**. The To do count is worked out
once per request (`todo_summary()` keeps it): the Today page's line and
its block share one read.

**`fishotel_cleanroom_line_tanks( array $items )`** — where is this order
line's fish? For many order lines at once (WC_Order_Item objects: their
details are already loaded, nothing is read for them; or item ids: their
`_fh_stay` read in ONE query of `woocommerce_order_itemmeta`, the same
table for both ways a shop stores orders), from each line's reservation
and the groups (`Store::stay_tanks()`: one query of stays → tanks →
buildings for every group asked) and the number of buildings
(`Store::building_count()`: the clean-room buildings in use — not one
marked "coming soon" or offline, not a quarantine or temporary-tank
building; a sold fish is only ever reserved in a clean tank). Works
for any ship day: a line's reservation is on the line, not on today's
list.

```
[ 'buildings' => 2,                                      // name the building only when > 1
  'lines'     => [ 4711 => [ 'tanks' => [ [ 'building' => 'Building 1', 'building_id' => 1, 'tank' => 121, 'qty' => 2 ],
                                          [ 'building' => 'Building 2', 'building_id' => 2, 'tank' => 204, 'qty' => 1 ] ],
                             'fish'  => 3,                // fish of the line with a known tank
                             'held'  => [ [ ... 'tank' => 204, 'qty' => 1 ], [ ... 'tank' => 121, 'qty' => 2 ] ] ],
                   4712 => [ 'tanks' => [], 'fish' => 0, 'held' => [] ] ] ]   // no reservation, or its group is gone
```

`held` is the line's reservation group by group **in the order it was
made** (`Reserve::line_held()`, pure; a group that is gone or has no tank
is tank 0). Pull today places the fish still shipping in that order
(`Reserve::trim()`): when a fish is refunded, the first ones in `held` are
the ones to pull. The Batch pick list takes its fish from the top of
`held` and prints them in the order of `tanks`, so both lists name the
same tank.

Every line asked is in `lines`; the caller knows which lines are fish and
how many still ship (the Batch pick list prints "Tank not known" for the
rest). Tanks are building by building, then tank by tank; two groups in
one tank are one entry (`Reserve::line_tanks()`, pure); a group whose tank
was removed is not listed. Kept for the request (lines, groups, the
building count): asking again reads nothing. **Never a write.** Null while
the section is switched off, while *Reserve sold fish in their tank* is
off, when the tables are not there, for anything that is not a list, and
on any error. Also `apply_filters( 'fishotel_cleanroom_line_tanks', null,
$items )`. Not covered: the fish of an invoice kept as ONE line (their
reservations are `_fh_stay_<n>`; the pick list lists those fish from the
invoice's snapshot, not as lines) — they get no tank and no "Tank not
known".

**The switch.** Clean Room → Settings → **Show real quarantine dates on
fish pages** — **off after the update**. Off, the function answers null and
every fish page and Coming Soon panel is exactly as before. It is also the
owner's one-click way to turn the dates off again.

**What it answers.** Null when nothing is known — the switch off, the
section off, a variation id, no stored answer, the last full pass more than
two days old (the passes stopped), anything wrong. Otherwise exactly:

```
[ 'all'     => <answer>,                     every counted group of the product
  'sizes'   => [ '<size key>' => <answer> ], only keys that match a variation
  'unsized' => bool ]                        a counted group has no size, or one the product lacks
<answer> = [ 'state' => released | observation | in_quarantine | waiting | mixed,
             'checkin_from', 'checkin_to', 'release_from', 'release_to' => 'Y-m-d' | null ]
```

The four dates are set (all four) on `released` and `observation` only.
**`release_*` is the groups' SALE date** — the day the 28 days end —
**never the cleared date**: in this room "cleared" is the move from a QT
(Spa) tank into an observation (Clean Room) tank, about day 15, so it is
used only as a check and never printed.

- **released** — every counted group moved into observation on a day
  *after* its check-in, has stayed in clean water since (no move out after
  its cleared day; a split is not a move of the group), its check-in is
  known, and its sale date has come, is not before its cleared date and is
  at least **28** days after its check-in (`Public_Facts::DAYS`, filter
  `fishotel_cleanroom_public_facts_days`; not a setting); and the shop's
  stock is not above those groups' free fish. Released groups next to
  groups only in a QT tank or not released yet still vouch, when their
  own free fish cover the stock (paid orders and holds take ready, clean
  fish first). Dates: the earliest and latest check-in and release of
  the released groups.
- **observation** — only for a product whose **Coming Soon** moment is
  ahead: every counted group moved into observation as above, its sale
  date is the moment's site day (or it has none and the moment stands in),
  that day is at most 14 days away and at least 28 days after every
  check-in, the group was in the Clean Room by the day the 14-day window
  opens (the moment's day less 14: the panel switches on that day, one a
  customer can work out from the countdown, never on the move day), and
  the stock is covered. `release_from` = `release_to` = the
  moment's day. The theme prints "In Observation" in the Coming Soon panel
  only — never on a page that can be bought.
- **in_quarantine** — every counted group is in a QT tank now.
- **waiting** — a group is known not to be released yet: in clean water
  with its sale date ahead, or no sale date and checked in fewer than 28
  days ago — whatever else is wrong with it; on a Coming Soon product,
  anything short of observation (a group in a QT tank beside others, the
  sale date and the moment on different days, the moment more than 14 days
  away or short of 28 days, a group that moved into the Clean Room after
  the window opened, the stock not covered). Also a group that moved into
  the Clean Room **after the day customers were told**: its sale date
  passed while it was still in a QT tank (the sale date is before its
  cleared date), or it has no sale date and moved more than 28 days after
  check-in. In the Spa it was `in_quarantine` (no box); were it `mixed`
  once moved, a box would appear on the move day and anyone who looks
  daily could work out the Clean Room day, which the owner keeps to the
  staff. It shows as before (no box) until a sale date on or after the
  cleared date comes; the product's Systems box says so ("set a new
  Ready to ship day on or after 11-22-26 and the box with real dates
  comes on that day"). On a page that can be
  bought the theme then prints **no box** (and no "QT Complete" pill in
  the cart).
- **mixed** — anything the records cannot vouch for (the sale date short
  of 28 days, cleared on the check-in day or with no date, moved back to a
  QT tank, check-in not known, no sale date and 28 days or more — moved on
  time, before day 28, so the box comes on day 28 —, the stock
  above the free fish or not counted). The theme prints today's box.

A **counted group** is an open group of the product with at least one fish
nobody holds (alive minus held by open orders and by hand — the Reserve
counts; with "Reserve sold fish" off, held fish are not known, so nothing
is released or in observation). An open group with no product and the
product's exact name counts too, but can never be released or in
observation. 200 open groups or more: null (the store reads at most 200,
so some could be missing).

**Where it comes from.** `class-public-facts.php` (pure) works the answer
out key by key — nothing else can be in it — and `class-public-store.php`
stores it in one option, not autoloaded, `fishotel_cleanroom_public_facts`
= `{ day, facts: { product id: answer } }`. The shop page reads that
option and runs **no Clean Room query**. Nothing is written on products.
It is worked out again in wp-admin and cron only: at `shutdown` of a
request that recorded an event (a move, cleared by hand, a group's own
sale date, a check-in correction), edited a group's product or size,
changed a hold, saved a fish order's **Goes on sale**
(`fishotel_cleanroom_order_sale_date_saved`), changed the Coming Soon
moment or the stock in wp-admin (at most 20 products, the rest wait); a
shopper's request only puts the product on the waiting list; a layout
change (a building's area, a tank's building or status, a temporary tank
set up or taken down — `fishotel_cleanroom_layout_changed`) puts every
product on it and runs a pass a minute later; hourly the waiting list;
**daily at 00:10 site time** every product with an open group or a stored
answer (sale dates flip at site midnight). Only an answer that changed is
saved, announced (`fishotel_cleanroom_public_facts_changed`) and purged
(`includes/class-page-purge.php`: WooCommerce's product caches, then
Breeze and Varnish through Breeze — the whole page cache, at most once
every ten minutes; a clear inside them is put off to their end, never
dropped). Two of these at once (the 00:10 pass and a Move on the phone)
never let the older answer win: the answers are worked out first, then the
option is read again under a database lock (`GET_LOCK`) and only that
call's products are written; a product another request saved meanwhile is
worked out once more, from the records as they are then. A pass keeps the
products it took off the waiting list on a busy list
(`fishotel_cleanroom_public_facts_busy`) until it has saved; a pass that
dies halfway leaves them there and the next pass, 30 minutes on, puts them
back.

**When the answers are set aside.** Nothing watches the records while the
switch is off, while the section is off, or while other plugin files are in
place (a rollback to an older version and back). So switching the tick
either way, switching the section back on, and a request that finds the
plugin files written again (version + the main file's date, kept with a
"gap" mark in the small autoloaded `fishotel_cleanroom_public_facts_watch`)
forget the last full pass: every fish page shows today's box and panel until
a fresh full pass has run (it is scheduled at once), and that pass clears
the page cache once. A pass that was running when the answers were set
aside does not write its day. **Switching the tick off clears the page
cache at once**, whatever the ten-minute limit says.

**A building switched between Spa and clean.** A move on a rack tank is
read with the layout as it is now. So `save_building()` (area or status)
and `save_tank()` (building or status) remember when that changed
(`fishotel_cleanroom_layout_changes`, UTC, not autoloaded), and a group
with a move on or after its cleared day into or out of such a tank before
that change is not vouched for: today's box, or no box while its release
is ahead. The product's box says "a tank a group was in after it was
cleared has since been switched between QT and clean …". A move into a
temporary tank carries its own kind of water and is not in doubt.

**Not covered, by design.** A group deleted straight from the database
(no screen does this) keeps lending its dates until the next 00:10 pass.

**The Coming Soon moment** (`coming-soon/class-moment.php`, runs with the
Clean Room off and the switch off): one single event per product at the
moment + 1 s fires `fishotel_cs_moment_reached` (this section works the
product out at once) and then always purges its page, never put off. A
Coming Soon fish page is sent `Cache-Control: public, s-maxage=<seconds to
the moment, at least 60>` for visitors who are not logged in and carry no
cart or shop session (`woocommerce_items_in_cart`, `woocommerce_cart_hash`,
`wp_woocommerce_session_*`) and have no notice waiting — a page with a
shopper's own cart in it is never marked shareable. The first time the
daily check is armed (the update, or the section switched back on), the
moments already typed get their event at once.

**What the owner sees.** The product's Clean room box gets one line saying
what the fish page shows and why, worked out live there and never stored:
"Fish page: real dates (received 10-30-26, ready to ship 11-27-26).", "…
Coming Soon panel says "In Observation", checked in 11-07-26, release
12-05-26 9:00 AM.", "… the usual Coming Soon panel (no "In Observation"),
because the Coming Soon release (12-05-26) and this group's sale date
(12-08-26) are on different days. Press Coming Soon on the Stays tab to
move it. Until you do, the shop starts selling it at the Coming Soon
release, before its sale date." with a link to the Stays tab (and, for 14
days after a moment that passed, "were on different days"), "… no
quarantine box: this fish can be bought but is not released yet (sale date
12-08-26). Coming Soon is off.", "… the usual box (Quarantine Complete, no
dates), because the sale date 11-27-26 is fewer than 28 days after
check-in (11-02-26).", "… because it is sold out …", "… because backorders
are on …", "… because the Clean Room has no group for this fish." and so
on; with the switch off it says so and what the page would show. Every sale-date save (the product box's
**On sale**, Stays **Sale date…**, the phone's **Dates**, a fish order's
**Goes on sale**) whose new date is on another day than a linked product's
Coming Soon moment ahead adds: "The Coming Soon release of Moonlit Chromis
still ends Sat 12-05-26 9:00 AM: press Coming Soon on the Fish groups tab
(Systems) to move it. Until you do, the shop starts selling it then, before its
sale date." (or "… it stays Coming Soon until then, after its sale date."
when the sale date moved earlier). The switch's own text says to leave it
off until the page-cache check is done. The
moment is a copy made once by the button; it does not follow a sale date
by itself.

### Invoice dates (0.46.30; built as 0.46.28): `fishotel_cleanroom_order_dates()` / `fishotel_cleanroom_invoice_dates()`

Customers who bought a fish ahead look at their invoice, not the shop. The
theme (1.35.0 and later) prints beside each fish line of an invoice, on the
website only (never in an e-mail or the PDF), that customer's OWN fish's
days — **Received** and **Finished QT**, which for a customer is the
**Ready to ship** day — and, when the owner shows it, where the fish came
from. The word "release" is in nothing a customer reads, the answer
included. **The Clean Room day — the day the group moved from the Spa into
a Clean Room tank — and its planned day are never in the answer** (the
owner's "wiggle room": a group that comes out of the Spa late shows
nothing of it to the customer). They stay on the staff screens (the Fish
groups tab's Finished QT column, the badges, the phone's Dates, ACTION
NEEDED (a)). Until this was decided the answer also carried them, as
`finished_qt` / `finished_qt_planned`, which the theme then dropped; now
they never leave Misc (`Line_Dates::ANSWER_KEYS`, `group()`, `combine()`,
tests: `line-dates-test.php` section 18).
It does **not** read the fish page's answer above for this: that answer
counts only fish nobody holds, so once the customer's fish were reserved
a line showed ANOTHER group's days, or nothing (theme 1.34.0 parked it for
that reason).

```php
$dates = function_exists( 'fishotel_cleanroom_order_dates' ) ? fishotel_cleanroom_order_dates( $order_id ) : null;
$dates = function_exists( 'fishotel_cleanroom_invoice_dates' ) ? fishotel_cleanroom_invoice_dates( $invoice_product_id ) : null;
```

**Null = say nothing anywhere**: "Show real quarantine dates on fish pages"
is off (the same one switch as the fish pages), the Systems section is
off, or anything went wrong. Decided from the settings before any query:
with the switch off nothing is read at all. Ask once per order / invoice
and request (the answer is kept for the rest of the request).

Otherwise an array, often empty, of key => line answer. A line with no
entry gets nothing.

| Asked for | Keys |
|---|---|
| an order | `"<item id>"` for an invoice fish line of its own (`_fh_invoice_fish`); `"<item id>:<n>"` for a fish of an invoice kept as ONE line (n = its row's index in that item's `_fh_invoice_lines` JSON, a credit or note before it counted) |
| an invoice product | `"<n>"` = the row's index in the product's `_fh_invoice_lines` JSON |

PHP keeps a key of digits only as an integer: look it up as
`$dates[ (string) $key ]`. Never keyed: ordinary shop lines, the
"Adjustment", credits, notes. `[]` for a cancelled, refunded, failed or
draft order, a combined box (`_fishotel_is_fulfillment`), a hand-made
invoice's own page before it is bought, an invoice while the Invoices
section is off and nobody has bought it.

A line answer — exactly these keys, in this order, nothing else (no group,
tank, batch, supplier, cost, count, order or customer, and no Clean Room
day, real or planned):

```
name           the line's own name as it stands on the invoice / order (tags dropped,
               entities decoded): the theme prints the answer only when it is its line's
state          ready | in_quarantine | checked_in   (the strict rule below; "ready" = was "released")
checked_in     [ Y-m-d, … ]  Received: every check-in day of the line's groups, oldest first (>= 1)
ready          Y-m-d | null  Ready to ship: the sale day, state "ready" only — or
ready_planned  Y-m-d | null  the planned day, every other state (never both). Customers read
                             either one as "Finished QT" (theme 1.35.0)
origin         [ string, … ] where the fish came from, distinct, cleaned; [] = nothing to say
```

**The days** (a planned day is shown while it has not come; the theme draws
both the same — only its title says "(planned)"). The Finished QT row is the
STAFF's day: it is in this table only so the staff know what the past-due
rule (a) counts from (`Line_Dates_Shop::plan_for()`); no customer answer
carries it:

| Day | Came (by the records) | Still to come: the planned day |
|---|---|---|
| Received | the group's check-in day | — |
| Finished QT (staff only, never in the answer) | the group's cleared day | check-in + the day of the plan's step that moves the fish into the Clean Room ("Move to the Clean Room", "Bath, then move to the Clean Room", "Move to CR"; the first one by day; day 1 = check-in) — a plan with no such step (Trifecta, a plan of the owner's own): the day the plan ends (its last step's last day; the daily feeding and a repeat with no end left out). The plan the group follows: a temporary tank's setup (its own steps, from its own start day — but never a day before the check-in: a setup started long before the fish came counts from the check-in), else the plan its tank's building runs (Settings → Layout, else the default plan); no tank known → the default plan. A plan that gives no day at all (feeding only) → no day, never a guess |
| Ready to ship | the sale day, when the fish page's strict rule says so (state `ready`, below) | the group's set day (its own, else its fish order's "Ready to ship") — when it is not before the check-in — else the suggested day (check-in + the *Suggested Ready to ship day* days); a Coming Soon fish in its observation week: its moment's day. Also a day already past when the records cannot vouch for it (the owner: no hole in the information; see *Owner question* below) |

**A line that has left** (shipped, completed, picked up) shows the days as
they stood on the day its fish went, never what the group did after (review
of the three days, finding 1): Ready to ship is the sale day only when the
strict rule said ready that day, else the planned day from the sale-day
notes written by that day (`Store::sale_note_events()`, read in one query
and only when a line has left; the fish order's own "Ready to ship" keeps no
history, so a change there after the fish went does show). A shipped line
from a QT tank therefore shows its planned day, in the same look as every
day (the theme then leaves a planned day out once the order has left).

**Bulk edit of the Ready to ship day** (0.46.32, Fish groups tab). Each
open group's row has a tick box (beside its name); above the table one
bar: *Tick all shown* (every row the filters show), "N ticked", **For the
ticked groups: Ready to ship day** [a native date input, the shop's range]
**Set**. One press sends `fishotel_cleanroom_stays_ready` (the single
edit's capability and nonce, `Admin::ajax_stays_ready()`) →
`Admin::stays_ready()`: the day is checked once with the single edit's
words (not a date / out of range; no day = "Pick a Ready to ship day." —
removing a group's own day stays the one-group Ready to ship…'s "Use the
fish order's date"); no group, or more than `Admin::BULK_MAX` (500), is
refused whole. Then each ticked group goes through `Admin::stay_ready()`
— the same function the one-group Ready to ship… uses now — so each gets
exactly one History entry `sale_ready:<day>` with its own Undo, and a
group already on that day gets nothing. The answer is one message:
"Ready to ship day 12-08-26 set for 2 fish groups. Not changed: Invented
Goby, tank 521 — it already has that day; group #99 — that group is no
longer there." plus, once per product, the Coming Soon countdown
reminder. Four groups are named under "Not changed" without a write: a
group no longer there, a closed group, a group Received after the day
("it was Received 12-07-26, after that day" — a newer group among *Tick
all shown*; the one-group Ready to ship… still accepts that day for a
group on purpose), and a group whose write failed ("it could not be
saved — try again"; the others still go through, and a write that went
in before the failure is read again and counted as set). A group set to
a day after today that holds fish for customers' orders (while reserving
is on, `Reserve_Shop::counts_with_holds()`) is set and named under "Look
again — these hold fish for customers' orders, which now wait for
12-16-26: Invented Wrasse, tank 221 (order #4501, #4502). Undo one from
History if that was not meant."
Each list names 20 groups (`Admin::BULK_LIST`), then "… and N more"; with
nothing set the message starts "Nothing changed:". Over 500 ticked the
bar says "501 ticked — at most 500 at a time" and Set stays off. When a
group was set the message is also kept for the reloaded tab. Only the
Ready to ship day is bulk-editable; no stock, order or product is touched
(it never was by this edit).

**A planned day that has passed** (owner's decision: shown as it is). The
theme (1.35.0, two days) shows customers only the Ready to ship day, under
the word "Finished QT"; a planned one that has passed while the fish are
still here keeps showing, its title alone saying "(planned)". Staff are told
instead: ACTION NEEDED (above) flags every such group — still in a Spa tank
on or after its Ready to ship day (b), no Ready to ship day and the
suggested one passed (c) — so the day can be changed before a customer
asks. A Ready to ship day earlier than 28 days after Received is the
owner's choice (0.46.32): a grey note only, nothing to do.

**Where the fish came from** (`origin`): the "Origin" of the fish order the
group was checked in from (stays → order line → Fish orders), read by
`Store::stay_origins()` — one query, that one column only. Shown while the
setting **Show where fish came from (origin) to customers** is on (on by
default; under it the Settings tab lists every origin customers would
read, and under that the values it never shows). Cleaned by
`Line_Dates::origin()`: a script's or style's text dropped with its tags,
tags dropped, spaces folded; a **box or section label is never shown**
("BOX NO 3", "Box 12", "Section B", "box/section 4", "#7", a bare number —
`Line_Dates::ORIGIN_LABEL`); cut at a word with "…" to at most 40
characters (the theme cuts the same way, so it never cuts again). A group
with no fish order, or an order with no origin: nothing. A line's places
are listed in the order its groups were received. What the field really holds: the owner types it on the fish order,
and the order import (Import lines) fills it from a sheet's `origin`,
`section`, `country`, `origin / section` or `box/section` column, or a box
heading such as "BOX NO 3 — <origin>"; box rates and remembered box shares
are keyed by supplier + origin. So it is usually a place (a country,
station or island), but it can be a box or section label: those are never
shown, and the Settings tab names them under the setting (*Never shown (a
box or section, not a place)*) so the owner can put a place on that fish
order.

**Which group a line is** (`Line_Dates::groups()`): its reservation
(`_fh_stay`, or `_fh_stay_<n>` for a fish of a kept-whole invoice) when it
places every fish the line still has — also over a different Invoices
link, because the owner's correction on the Board or a hold by hand is the
truth; else the group the invoice was built from in the Invoices section
(an order still Pending payment, a storefront checkout before the next
back-office read); else **nothing** — never "the earliest free group" and
never a match by name: that would be a guess at somebody else's fish. A
hand-made invoice names no group, so its lines get days only once paid and
placed in their tanks. On the invoice's own page before it is bought,
only the Invoices link counts: a JSON row is paired with the Invoices line
it was written from (the same place in the list, as `Lines::theme_rows()`
writes them — a discount is a row too — and the same name), else no entry;
and a line only linked to a group that has fewer fish than the line (a
link of 2 to a group of 1) gets nothing. A group re-identified as another
fish after the line was linked to it (the line's link names one shop
product, the group now another) says nothing for that line — never another
fish's days (`Line_Dates::same_fish()`).

**Once the invoice is bought** (the theme's `_fh_invoice_order_id`, else
`_fh_invoice_pending_order_id`, names an order that is not cancelled or
failed), its own page answers from THAT order: the k-th fish row of the
invoice's JSON is the k-th fish line the theme wrote onto the order for it
(`_fh_invoice_product_id`; a kept-whole line's own JSON rows), with the
same name — so the owner's picks, splits and shipments show on the invoice
page exactly as on the order page. When the order has not as many fish
lines as the invoice has fish rows: nothing (never a guess). A refunded
order: nothing. Cancelled or failed: the invoice is for sale again and
goes back to the groups it was built from. (0.46.28 review fix: before
this, the invoice page kept the Invoices link's group after payment.)

**One group** (`Line_Dates::group()`; check-in unknown → nothing):

| The group | The line says |
|---|---|
| the fish page's strict "released" rule (moved into clean water on a day after check-in, stayed there, sale date come, at least 28 days after check-in) | ready, on the sale date |
| a Coming Soon fish in its observation week | in quarantine, expected the Coming Soon day |
| in a QT tank, or in clean water and not released yet | in quarantine, expected the sale date — or, with none chosen, check-in + Sale-ready days — when that day is at least 28 days after check-in and not past; else no expected day |
| anything the records cannot vouch for (went back to a QT tank, a short stay, no sale date after 28 days, …) | checked in only |
| closed or no fish alive, the line not gone (the fish died) | nothing |
| the line has LEFT (shipped, completed, picked up, in another box) and the `sold` event of its fish is written | history: released on the sale date only when the group was **cleared** out of quarantine on or before the day its fish came out (the event's day), the sale date is on or after the clearing, at least 28 days after check-in and not after that day; else checked in only — never "expected" |
| the line has LEFT but the `sold` event is not written yet (WooCommerce sends the "completed" e-mail before the fish are taken out) | the group closed or empty: nothing (the fish died); else the fish page's strict rule above, as of the day the fish go — the ship day the event will carry (the day before the delivery date, when that is today or up to two days back, as `Reserve::shipped_at()`), else today: released only when that rule says released and the sale date is not after that day; else checked in only. A fish still in a QT tank is never "released" in an e-mail |

**A line over two or more groups** is one line (it ships together, so its
latest fish governs): every check-in day; all ready → ready on the
latest; every other one in quarantine → in quarantine; else checked in; any
group with nothing → nothing. Finished QT: the latest day of all, reached
only when every group was cleared, none when any group has no day. Ready
to ship (planned): the latest of every group's day. The origins: each
group's, distinct.

It is worked out at every call (once per request), so a changed check-in /
sale / cleared date, a swap on the Board, a death, a refund and a move
into clean water show on the next page view — nothing is stored that could
go stale. If only some fish of a shared group die, the Clean Room cannot
tell whose they were: the line keeps its days until the owner refunds or
swaps it. It never writes and never reserves (no reservation pass from a
customer's page).

Cost, switch on: an order is read as the reservation reads it (its lines,
the Invoices link, ShipTracker's shipments — read once, not twice), then
ONE read of its groups (`Store::stays_by_ids()`, which trusts the
installed table version instead of eleven `SHOW TABLES`), the tanks, the
groups' moves, the buildings (only when a group is not cleared yet: its
plan), the origins (`Store::stay_origins()`, only while the setting is
on), the fish products' meta in one `update_meta_cache()` and —
only when a line has left — the events that took its fish out. An invoice
not bought yet: the Invoices section's lines, then the same group reads; a
bought one: its order's reads.

Files: `class-line-dates.php` (pure), `class-line-dates-shop.php` (the
edge), `Clean_Room::order_dates()` / `invoice_dates()` and the two
functions at the foot of `class-clean-room.php`. Test:
`tests/line-dates-test.php`.

## How an order becomes stays

Every stay carries `supplier`, `order_ref`, `landed_cost` and
`order_line_id` (all nullable; editable on the Stays tab) and a `source`
of `order` (the check-in button of a fish order) / `import` (the workbook import) /
`existing` (fish already here, added by hand — no order line). The
check-in fills them (see *Fish orders*): one stay per order line
through `Store::create_stay()` + an `arrival` event
(`Store::record_event()`), exactly as the Front Desk does — the Replay,
the facts and the board need nothing new, and the workbook import creates
its orders, species and stays through the same Store methods. A line
with a split planned goes on into its other tanks through
`Store::split_stay()`, the Front Desk's own move of a smaller quantity:
each sister stay carries the same order line, and the line counts them
all.

A fourth way (0.46.36): **one bag at a time on the phone** (*Unpack a
fish order on the phone*) — a line's first bag is the same check-in for
that one line, a later bag one more arrival on its group (and a split per
further tank), each arrival noted `bag:<key>`.

A third way, after the fact: a group put in a tank by hand is **tied**
to the line its fish came on (*Fish already in tanks: tie them to their
order*) — the same `order_line_id`, supplier, order ref and landed cost,
and the line's `stay_id`, with one History entry and its own Undo; its
source stays what it was (it is history).

## Data

Eleven tables, created by dbDelta on first boot (gated by the autoloaded
`fishotel_cleanroom_db_version` option, 1.9, so a booted site pays no
query and no `SHOW TABLES`) and on activation, the layout seeded in the
same step; the version is written only once every table and every
column added since a table's first version (`Store::REQUIRED_COLUMNS`:
the orders' `sale_date` and `forum_url`, the stays' `qt_start_date`, the sizes, the box number / percent / share key,
`needs_id`, `label_name`, the buildings' `own_water`, the logs'
`setup_id`, the events' `from_setup_id` / `to_setup_id`) is really
there — and the buildings' `area` column really accepts `temp` and the
stays' and events' `source` really accept `existing`
(`Store::REQUIRED_ENUM_VALUES`), and the stays' `checkin_date` really
takes NULL (`Store::REQUIRED_NULLABLE`; dbDelta never changes a column's
NULL, so the install runs `ALTER … MODIFY checkin_date DATE NULL` itself,
which keeps every row and its date) —, so a
failed CREATE or ALTER is retried on the next boot; everything kept on
deactivation. An upgrade from 1.3, 1.4, 1.5, 1.6, 1.7 or 1.8 keeps every row (1.8
only adds the orders' empty `forum_url` column, 1.9 the stays' empty
`qt_start_date` column, by dbDelta, on the first page load of the new
code — nothing is backfilled or replayed: NULL is what every existing
group means; the fence over hand-typed notes is decided once per site,
ever: the first 1.9 step writes `fishotel_cleanroom_qt_start_fence` —
on a site that had an older version, the id of the last note that
starts `qt_start:` (such hand-typed notes stay plain notes), else 0 =
no fence (a new site; a site whose groups already have a
`qt_start_date`) — and no later run of the step changes it, so a site
swapped back to 0.46.35 (which stores 1.8 again) and forward keeps
every real QT start (`Store::settle_qt_start_fence()`; when its query
fails it writes nothing and says so, and the step then leaves the
database version as it was, so the next page load decides — 0.46.37);
until the column is there every QT start write
answers "Systems is still updating. Try again in a minute." and writes
nothing; run twice it does nothing); when the
gate opens, the Temporary building and its six slots are added once
(only while the layout has no own-water building), and nothing else
about the permanent buildings, tanks, stays, events and logs changes.

- `{prefix}fh_buildings` — id, area (`clean` / `spa`; `temp` since 1.6, for the own-water building only), number (unique), name, status, sort, notes, schedule (the template the building runs, '' = the default), system_gallons (NULL = the sum of its tanks; the seed and the 1.2 backfill give Spa 500 205 and Spa 600 100), own_water (1.6: 1 = each tank its own water — the Temporary building, whose tanks are slots)
- `{prefix}fh_tanks` — id, building_id, number (unique), level, position, size_label, gallons, status, sort (a slot: level 0, position = the slot, no size or gallons of its own)
- `{prefix}fh_tank_setups` (1.6) — what is set up in a slot: tank_id (the slot), open_tank_id (= tank_id while it stands there, **unique** — one open setup per slot, whichever phone is faster —, NULL once taken down), slot, name, purpose, kind (`quarantine` / `clean`), gallons, template (the name its steps were copied from, '' = none), start_date (day 1 of its own clock), steps (the copied steps, JSON — its own schedule), note, created_by / created_at, updated_at, closed_by / closed_at
- `{prefix}fh_stays` — the cached state: product_id, species, size_slug + size_label (1.4), needs_id (1.5: the fish still has to be identified), qty_arrived, qty_live, checkin_date (NULL since 1.7 when nobody knows it), cleared_date (NULL also for a stay cleared on an unknown date, whose status is `cleared`), sale_ready_date (the stay's OWN sale date, from its note events; the effective one is computed on read with the batch's), qt_start_date (1.9: the stay's OWN QT start, from its latest `qt_start:` note; NULL = none — QT started on the Received day), closed_date, status, tank_id, source (`existing` since 1.7: fish already here, added by hand), order_line_id (→ its batch; keyed since 1.5), supplier, order_ref, landed_cost, notes
- `{prefix}fh_stay_events` — the truth: stay_id, type (arrival · move · loss · clear · sold · count · note), qty, from/to tank, from_setup_id / to_setup_id (1.6: the setup that stood in a slot the event came out of or went into, NULL for a rack tank — the Replay reads that setup's kind as the area, so a slot's history keeps its meaning), note, event_at (UTC), actor, source. Who a fish IS is identity, not history: a correction writes the stay's columns and leaves a note event ("identified: <old> → <new>") as its trace. A tie to a fish order (`Tie`) is a note `tied:` + JSON v1 (order, ref, line, line_no, label, own, members, before, wrote, line_stay_before, line_tank_before, line_tank) on the family's first group, `tied with #<entry> · group #<id>` on every other group of the family, and its Undo the note `undo of #<entry>` — the only note-type undo. A bag unpacked on the phone (0.46.36) is an `arrival` noted `bag:<key>` (+ ` · <inches> in` when measured, + ` · cost <landed per fish>` on a line's first bag): the Replay reads it as any arrival; the note is the retry key, History's "unpacked on the phone", and the mark of a line whose received / DOA counts are worked out from its events (*Unpack a fish order on the phone*). No table, column or option was added for it
- `{prefix}fh_tank_logs` — per tank, or per building: copper readings, doses (value = the amount, note "<Medication> <amount> <unit>"), test / water-change / feed tick-offs, tank notes; a building-level entry has tank_id 0 and building_id set and counts for every tank of the building (the day's to-do); since 1.6 a building is read as one water — the last copper reading of every tank of a shared building is the newest taken anywhere in it, on the building or on any of its tanks, and each reading says which tank it was taken on; an imported entry carries `import:<ref>#<row>` at the end of its note; setup_id (1.6) ties an entry on a slot to the setup that stood there — a slot's to-do, last reading and last doses read only its present setup's entries, and never a building-level one
- `{prefix}fh_aliases` — spoken words → product / species
- `{prefix}fh_species` — the species master: name (unique), sci_name, group_name, per_box, my_price, online_price, online_site, online_date, reef_safe, max_size, product_id, notes
- `{prefix}fh_orders` — a fish order: ref (unique), supplier, origin, order_date, received_date, sale_date (the batch's "Goes on sale", NULL = not set; added in 1.3), status, boxes, cost_mode, tariffs, domestic_flight, import_fees, credit, markup, worth_threshold, schedule, building_id, notes, forum_url (1.8: the forum thread the order was made in, staff only; NULL = none)
- `{prefix}fh_order_lines` — its lines: order_id, species_id, species, sci_name, needs_id (1.5), label_name (1.5: what the label called a corrected fish — the "??" name of one that arrived unknown —, NULL = never corrected), size_slug + size_label (1.4), qty_ordered, qty_received, per_box, box_no + box_pct (1.4), bags, unit_price, worth, qty_doa, qty_survived, landed_total (a cache of the costing), stay_id, tank_id, share_key (1.4: the remembered share the line counts in), sort, notes (the "part of this line" notes of a split group live here)
- `{prefix}fh_box_shares` (1.4) — the remembered shares: share_key (unique: location + fish + size), location_key (supplier + origin), supplier, origin, fish_key (`s:<species id>` or `n:<name>`), species_id, species, size_slug, size_label, pct_per_fish, order_count, last_line_id + last_date (the line and the order date the value came from), updated_at

Seven options: `fishotel_cleanroom_splits` (the splits planned on order
lines that are not checked in yet, by line id, and the fish whose last
line was split — see *Split*; absent until a split is planned or made,
at most 1,000 plans and 2,000 fish, sanitised on every read and write,
not autoloaded), `fishotel_cleanroom_import_layouts` (what *Import lines*
remembers about each supplier's sheet — see *Saved layouts*; absent until
the owner saves one, at most 40, not autoloaded),
`fishotel_cleanroom_sales_statuses` (the order statuses that
count as a sale on *Stats → Real sales*, slugs without "wc-"; absent —
and then the suggested list applies — until Settings → Sales statuses is
saved; not autoloaded), `fishotel_cleanroom_settings` (with `size_attribute` and `size_list`, the source of the standard sizes, `size_letters` — a supplier's S / M / L becomes a word size on import; absent means off —, `medications`, the medication list — absent until it is first edited, which means the seed; no table and no schema change —, and `no_feed_on_ship_day`, the tick of *No feeding on a ship day*: absent means on; `reserve_sold_fish`, the tick of *Ready, Reserved, Shipped*: absent means on), `fishotel_cleanroom_reserve_since` (the moment reserving sold fish was first switched on, UNIX time; never moved), `fishotel_cleanroom_reserve_lost` (the fish that shipped and whose tank was not found: "order id|ref" → entry, the newest 200; not autoloaded), `fishotel_cleanroom_holds` (the holds by hand: `{ next, holds }`, at most 300 open, the newest 100 closed; not autoloaded), the transient `fishotel_cleanroom_reserved` (every group's reserved fish), the transient `fishotel_cleanroom_pull` (today's pull list), `fishotel_cleanroom_reserve_lock` (held while a request writes shipped fish; gone otherwise) and, on each fish line of an order, the item meta `_fh_stay` (its reservation, `{stay id: fish}`), `_fh_stay_seen`, `_fh_stay_was` and `_fh_stay_ignore` (`_<n>` added for a fish of an invoice kept as one line), `fishotel_cleanroom_protocol`
(`{ default: name, templates: { name: steps[] } }` — an older bare steps
array is read as the "14 Day CM" template next to the other four seeds),
`fishotel_cleanroom_box_rates` (rows of supplier, origin, per box,
re-ox; empty until typed or imported) and
`fishotel_cleanroom_template_tags` (template name → its "Used for"
words; absent until a word is first saved — until then only Trifecta
has one, from the code — and not autoloaded). Two per-user transients carry the
import's pending preview (with the file's path, ten minutes) and its last
result; one more, `fishotel_cleanroom_sales`, keeps what *Real sales*
read from WooCommerce (see *Stats*), and `fishotel_cleanroom_ship_lines`
keeps today's shipping fish for five minutes (see *No feeding on a ship
day*). One user meta,
`fishotel_cleanroom_order_view`, remembers which view of the order page
each person left it in. Real sales, Prices to raise and the order page's
shop price add no table and no column: they only read — WooCommerce's
order tables and the products' prices. An order line's `worth` column
holds only a price typed by hand (the pencil); the shop price beside it
is read and never stored.

`Store::record_event()` appends the event and replays the stay
(`Replay::state()`); the row is only a cache, and the reply says when the
events add up to fewer than zero fish (`overdrawn`). A negative quantity
reverses (the undo, note `undo of #<id>` — which is how the same undo is
refused a second time), a `clear` carries its date in the note
(`cleared:YYYY-MM-DD`; an old-shape one without a note is dated by its
`event_at`) and with −1 unsets the cleared date, a note of
`sale_ready:YYYY-MM-DD` sets the stay's own sale date (`sale_ready:`
removes it), a note of `checkin:YYYY-MM-DD`
corrects the check-in, a note of `qt_start:YYYY-MM-DD` sets the day QT
started (`qt_start:` removes it; the day number counts from it — see
*Start QT late*), an arrival noted `arrived:unknown` gives no
check-in at all (it stays empty until a `checkin:` note), a `clear`
noted `cleared:unknown` clears the stay on an unknown date, a move's
note is its reason. Day number =
floor((today − QT start) / 86400) + 1 over the two calendar dates (the
QT start is the check-in unless QT started later), never stored.

## Files

```
clean-room/
├── class-clean-room.php    section info, load, boot, menu, activate / deactivate, the globals
│                           fishotel_cleanroom_product_facts() + the fishotel_product_qt_facts filter
│                           (null for a date nobody knows),
│                           fishotel_cleanroom_todo() + the fishotel_cleanroom_todo filter, the
│                           line the Today section shows (fishotel_today_lines), and
│                           fishotel_cleanroom_public_facts() + its filter and
│                           fishotel_cleanroom_size_key() (the fish page's stored answer), and
│                           fishotel_cleanroom_order_dates() / _invoice_dates() (0.46.28)
├── class-public-facts.php  PURE: a product's public answer per size (released / observation /
│                           in_quarantine / waiting / mixed and four dates, nothing else), the
│                           admin line of the product box, the Coming Soon reminder of a sale-date save
├── class-public-store.php  its edge: the inputs, the stored option, the re-work at shutdown / hourly /
│                           daily 00:10, the waiting list, the hooks, the purge of a changed answer
├── class-line-dates.php    PURE: an invoice line's own quarantine days — its group(s) (reservation,
│                           else the Invoices link, else none), one group judged, a line over several
│                           groups, the answer's allow-list, the invoice JSON rows paired with their lines
├── class-line-dates-shop.php  its edge: one order / one invoice read at a time (behind the switch),
│                           the groups in one read, kept for the request
├── class-past-due.php      PURE: ACTION NEEDED — which groups are past due (a planned day customers see has
│                           passed: Finished QT in the Spa, Ready to ship in the Spa, the suggested day, a
│                           Finished QT day not recorded; 0.46.39: a late run moved the move past the Ready
│                           to ship day), in words, for the staff screens and the Today page
├── class-courses.php       PURE (0.46.39): a medication's run — its rule, its plan on a schedule, the walk
│                           of the real doses (due, last day, broken, done, the shift of the finish, extras)
├── class-early-qt.php      (0.46.42) the QT runs before the count: the record's marker and what it says,
│                           the index, the stand-ins (pure), the hidden note of a group, the words
├── class-early-qt-order.php (0.46.42) the fish order's side: Save, Stop, Take back, Start QT today, the
│                           order page's row, what the check-in takes over
├── class-log-edit.php      (0.46.44) a dose or reading on the day it was done; an entry of the tank log
│                           corrected, removed, put back; which days, what is asked, what it changed
├── class-log-edit-view.php (0.46.44) the closed lines and Edit links of To do at the desk
├── class-missed.php        (0.46.39) what was missed in quarantine: the option and fences, the answer
│                           marker, Missed::room() (pure: every water's runs, missed lines, held groups,
│                           today's steps, the finish shift), the answers (desk and phone), the words the
│                           phone, the Board and Today share, the Settings rules
├── class-shelf.php         PURE (0.46.40): On the shelf — what a test and a dose use up since the count, the
│                           level, the one reminder line, the presses with their refusals, the stored shape
├── class-shelf-need.php    PURE (0.46.40): what the quarantines running now still need — the coming days'
│                           To do drawn with Missed::room() and Todo::build() and added up
├── class-shelf-book.php    (0.46.40) the shelf's option, its one query, a tick's amount, the presses, the panel's
│                           words, the phone's and Today's lines
├── class-store.php         the ONLY $wpdb file: eleven tables, seed, stays / events / logs, record_event
│                           (append + replay), splits, species search + candidates, aliases, facts,
│                           the species master, the orders and their lines, stay figures, the box
│                           shares, the readers of the size attribute and the variations' sizes, the
│                           read-only readers of WooCommerce's order tables and product prices, the
│                           slots and their setups, the room (every tank with its to-do + the day's
│                           list by water system)
├── class-layout.php        PURE: numbering rule, seed, shares-water, titles / labels, grouping, the
│                           slots of the own-water building (901 … 909, "TEMP 1 · 901")
├── class-temp-tanks.php    temporary tanks: kinds and what a slot behaves as, "Used for" words → the
│                           templates carrying them, the copied schedule and its changes, the tank's
│                           own clock, set up / edit / take down, a setup's history, the switch behind
│                           the phone's and the Board's writes (pure, or takes the store as a parameter)
├── class-todo.php          PURE: everything due today as one list by water system — a block per
│                           building and per temporary tank, each step once per system, the feeding
│                           as one line, the copper flags, the overlay onto every tank's own to-do,
│                           a tick, the count other screens read; a fasting system's reason line
├── class-feeding.php       PURE: a clean system is not fed on the day its fish ship — the orders
│                           going out today, which lines are fish, the water each fish is in
│                           (the fasting set), the to-do without the Feed, a feed ticked before
│                           the order came in, and every sentence the screens show
├── class-sold-line.php     PURE: which tank group a line of a customer's order comes out of — the
│                           Invoices link, the product and size, the exact name and size
│                           (Sold_Line::stays(): the one ladder, to be asked again by later work)
├── class-ship-lines.php    that rule's edge: today's shipping fish read from the shop through the
│                           Weather section's order query, the Lost Fish section's lines and the
│                           Today section's fish categories (loaded here when those sections are
│                           off), kept five minutes, dropped when an order changes
├── class-reserve.php       PURE: a sold fish reserved in its tank (the ladder in clean water, free
│                           fish, the group that ships first, a guess never reserved), the counts,
│                           whether a line left, the idempotent difference, the gate, the pull list,
│                           the stock warning, the words
├── class-reserve-shop.php  its edge: the reservation on the order item, the order hooks (at
│                           shutdown), the hourly sweep, the sold events, the not-found list, the
│                           counts other sections read
├── class-holds.php         PURE: fish reserved BY HAND (Reserve…): made only from ready fish,
│                           counted with the orders (orders first, never more than alive), taken
│                           by that customer's own paid order, suggested to an order for a typed
│                           name, released by hand, the cap
├── class-admin-reserve.php the To do tab's corrections and the holds' buttons (admin-post): It was
│                           tank… / Pulled from a different tank / Ignore / Ignore all / Reserve… /
│                           Release / Give them the held fish / Not this order
├── class-replay.php        PURE: events → state, day math, the chosen sale date (own > batch > none,
│                           the suggestion, ready, "still in the Spa"), splits, compensating events
├── class-protocol.php      PURE: the named treatment templates (the five seeds, the option's
│                           shape, steps_for a building) → a tank's daily to-do and the dose tick;
│                           the fixed medication list the editable one is seeded from; loads the
│                           two files below
├── class-medications.php   PURE: the editable medication list — the seed, the lenient reader of
│                           what is stored, the strict add / edit / retire operations, a
│                           medication by its names, the public calculator's figure beside ours
├── class-dose.php          the dose sum (plan(): per gallon, to a level, the top-up — mirrored in
│                           js/dose-math.js), what the room fills in (the two waters, today's
│                           reading, the due steps), the working as the log's note, the copper
│                           reading a dose brings along, a dose phrase's preview, the Board's
│                           "last dose" (takes the store as a parameter)
├── class-medications-admin.php  Settings → Medications' save (AJAX), its panel, the Board's Calculator
├── class-parser.php        PURE: a spoken / typed phrase → structured preview
├── class-qr.php            PURE: byte-mode QR encoder (EC M, v1–6) → inline SVG
├── class-costing.php       PURE: the order sheet's landed-cost maths (box / bag), a line's percent
│                           of a box, the per-box summary, display helpers
├── class-sizes.php         PURE: the standard sizes (the product attribute that matches "size", else
│                           a typed list), a stored size that left the list, the sizes-in-use report
├── class-sizes-tidy.php    PURE: "Tidy up the sizes" — the short list, the rule that suggests what each
│                           size becomes, the plan (the dry run), the other places a size is stored
├── class-sizes-tidy-run.php   the run: Apply in batches and Undo, on the Sizes_Tidy_Shop seam
├── class-sizes-tidy-site.php  the real shop behind that seam: WooCommerce's own code for the writes,
│                           the record's two tables (created by Apply only)
├── class-admin-sizes-tidy.php  the tool's card on Settings → Sizes and its AJAX (manage_options)
├── class-box-shares.php    the remembered shares: keys, what a saved line writes and gives back, the
│                           suggestion and "How full" (takes the store as a parameter)
├── class-identify.php      unknown ("??") and mislabeled fish: the fish a correction names, the one
│                           correction of a stay and its order line, what the label said, the split
│                           rule, the token that keeps a page loaded earlier from undoing a
│                           correction (takes the store as a parameter)
├── class-stats.php         PURE: per-order rows, weighted and sheet-style figures, groupings, the
│                           mislabeled / not-identified-yet counts; years side by side with their
│                           changes; one row per fish and year; the reports' sort and search
├── class-stats-prices.php  PURE, read-only: per fish the latest and last-three landed cost, the
│                           costing's suggested price, FisHotel's price and where it comes from
├── class-stats-sales.php   what customers actually paid per fish and year: the statuses that count,
│                           the ledger of a year from WooCommerce's lookup rows (refunds netted),
│                           invoice lines, the exact-name matching, "not matched", the sales beside
│                           the landed cost (pure but for the statuses option and the cache flush)
├── class-species.php       PURE: a species row normalised, the merge into the candidate list
├── class-order-fish.php    PURE: the fish only a fish order line (of an order that is not closed) or
│                           a group alive in a tank names — which are offered, where the search says
│                           they come from, their place under the products and the Species rows, and
│                           which stay writes change the list
├── class-board-lines.php   PURE: a tank's stays → the lines of its Board card — the order (name,
│                           size, check-in), the same fish, size and state gathered, the day as a
│                           number or a range, the foot's "Sale date not set" count, the quarantine
│                           tank a group came out of; the phone's tank screen takes its order
├── class-orders.php        header / lines from a form, live figures of a line (its sister stays
│                           counted in), the check-in — a planned split carried out through
│                           Store::split_stay() (takes the store as a parameter, like
│                           Front_Desk::perform())
├── class-tie.php           fish already in tanks tied to their fish order line after the fact: the
│                           tie entry (tied: + JSON), the families of groups added by hand, "could
│                           be" / "likely", the count sentences, the tie and its Undo (through the
│                           store), the guard's lines and the day a check-in uses
├── class-qt-start.php      Start QT late (0.46.36): writes the "qt_start:" notes for every screen
│                           (only where the value changes; Replay::qt_start_check() first), the
│                           fish order's QT start card (card(), set_for_order(), Received day was
│                           earlier?, Finish), the check-in's day, the dosing warning, the words
├── class-unpack.php        Unpack on the phone (0.46.36), PURE: the bag note, a line's state, the
│                           numbers of a bag, the Undo rule for a group with two arrivals, the words;
│                           the owner's decisions 5 (LATE_BAG_DAYS) and 6 (LATER_BAG_TAKES_LINE_SIZE)
├── class-unpack-parser.php Unpack, PURE: one spoken or typed bag read against the order's own lines
│                           (inches, dead, live per tank, codes, three alternatives)
├── class-unpack-bag.php    Unpack: a bag written under the lock (the first bag through
│                           Orders::check_in(), a later one an arrival on the line's group), did not
│                           come, the line's counts from its events and the listener behind every
│                           Undo, the landed cost at the last line, the phone's screen and the desk's
│                           card (takes the store as a parameter)
├── class-shop-price.php    what an order line's fish sells for, READ: the linked product (the
│                           variation of the line's size, else its lowest price), else the species
│                           list, else nothing — never stored (takes the store as a parameter)
├── class-no-product.php    PURE: fish with no product yet — the one rule (a line, a stay, a product
│                           in the trash, a draft, a "??" fish), lines and stays gathered into fish,
│                           the list's rows and their order, the counts, the link of a fish to a
│                           product (takes the store as a parameter), what a draft product is made
│                           of, "a second click makes no second product"
├── class-admin-no-product.php  Species → Fish with no product yet: its data and page, the marks' batch
│                           reads, the AJAX behind "Link to a product…" and "Start a draft product",
│                           and No_Product_Shop — the only WooCommerce calls that make a product
├── class-splits.php        a line laid out over tanks: the plan and its rules, the tanks a part may
│                           go into, "1 per tank", the option that keeps the plans and the fish that
│                           were split last time, the check-in's split-moves
├── class-xlsx.php          a dependency-free .xlsx writer (inline strings, never a formula)
├── class-workbook.php      PURE: a dependency-free .xlsx / .xlsm reader (cached values only, the PW
│                           sheet never opened, a zip-bomb guard)
├── class-import-map.php    PURE: the FisHotel-YEAR layout → species, orders + lines + logs, box rates,
│                           stock — columns and labels found by text, never by letter
├── class-import.php        the mapped workbook into the Store (species upsert, box rates, orders,
│                           the recent batches as stays, the treatment logs), idempotent;
│                           preview() pure; takes the store as a parameter like Orders::check_in()
├── class-order-import.php  PURE: the order page's line importer — the reader (pasted rows, a sheet's
│                           rows), the column finder, the numbers, the sizes inside names, the
│                           matcher, the rows left out, the arrived reconciliation, the fees, the
│                           instruction text for a chat assistant
├── class-import-layouts.php  the saved import layouts (one option): build, fit, recognise, forget
├── class-settings.php      options, sanitised AJAX saves (settings, the schedule templates and
│                           their operations, box rates, sizes, box shares), layout editor, aliases
├── class-front-desk.php    the phone page (query var fh_front_desk), the label-login cookie life,
│                           its AJAX (act / parse / suggest) with perform() = the testable switch,
│                           "Add fish already here" (existing_answers(), the act `existing`)
├── class-admin.php         the Room Board page, CSV, labels, stay edits + move + undo + identify, the
│                           Stays tab's "Add fish already here" (fishotel_cleanroom_existing), Coming
│                           Soon release, the product meta box and its sale dates (save_post_product)
├── class-admin-workbook.php  the Fish orders / Species / Stats tabs, their AJAX (an order's save, check-in,
│                           "Correct the fish…", the view a user left the page in), the order page's
│                           figures as text, its two views and Split panel, the Boxes card, the
│                           XLSX / CSV exports, the batch's "Goes on sale" (admin-post)
├── class-admin-stats.php   the Stats tab's further views (Compare years, Species, Prices to raise,
│                           Real sales): their data, the sales cache, Refresh and the Sales statuses
│                           form (admin-post), their export sheets
├── class-admin-import.php  Settings → Import workbook: the private folder, upload → preview → import
│                           (move_upload(): the upload handling, shared with the line importer)
├── class-admin-order-import.php  Import lines on the order page: its one AJAX action (preview /
│                           confirm — the confirm is save_order() with the rows appended), an uploaded
│                           file read once and deleted, Settings → Saved import layouts' Forget
├── class-admin-temp.php    the To do tab, the Board's Temporary area, the temporary tanks' history,
│                           and the one AJAX action behind their writes (fishotel_cleanroom_temp)
├── css/front-desk.css, front-desk-temp.css, js/front-desk.js   the phone screen (inlined into the page)
├── js/front-desk-unpack.js the phone's Unpack screens (0.46.36; inlined before front-desk.js, which
│                           mounts them with its status line and bar)
├── js/dose-math.js         the dose sum for the pages (inlined before front-desk.js; enqueued on
│                           the Board and Settings)
├── css/clean-room-admin.css, js/clean-room-admin.js
├── css/order-import.css, js/order-import.js   Import lines, "Received: all as ordered"
├── js/order-entry.js       the order page's Entry / Numbers tabs and "More columns", Enter and Tab
│                           down a column, the Split rows, the pencil beside a shop price (its
│                           styles are the last block of css/clean-room-admin.css)
├── css/medications-admin.css, js/medications-admin.js   Settings → Medications, the Board's Calculator
├── css/sizes-tidy.css, js/sizes-tidy.js   Settings → Sizes → Tidy up the sizes
├── views/sizes-tidy.php, sizes-tidy-plan.php, sizes-tidy-status.php   its card, its dry run, its status panel
├── css/temp-tanks-admin.css, js/temp-tanks-admin.js   the Temporary area and the To do tab
├── views/front-desk.php, board.php, stays.php, arrivals.php, order.php, species.php, stats.php,
│          events.php, settings.php, import.php, tabs.php, labels.php, meta-box.php,
│          order-import.php (the Import lines panel of the order page),
│          settings-import-layouts.php (Settings → Saved import layouts),
│          identify-panel.php (the Identify… panel of the Stays tab and the order page),
│          medications.php + medication-form.php (Settings → Medications),
│          step-day.php (the Day cell of both schedule editors, 0.46.41),
│          board-temp.php (the Board's Temporary area), board-lines.php (the lines of one tank
│          card, rack or temporary), todo.php (the To do tab), pull-today.php (its Pull today
│          block and the not-found list, Reserve),
│          log-entry.php (0.46.44: one entry of the tank log open on History),
│          temp-history.php (the setups taken down, or one in full), settings-temp.php (the slots),
│          no-product.php (Species → Fish with no product yet), species-nav.php (the strip of the
│          Species tab's two views),
│          stats-nav.php + stats-head.php (the strip of Stats views), stats-compare.php,
│          stats-species.php, stats-prices.php, stats-sales.php, settings-sales.php (the Sales
│          statuses card of the Settings tab)
└── tests/                  headless PHP + node tests (see tests/README.md)
```
