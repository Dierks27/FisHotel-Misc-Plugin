# Clean Room — headless tests

These files are in the repository only: the update zip a site installs
leaves every `tests` folder out (`.gitattributes`). Run them from a
`git clone`.

All run without WordPress, WooCommerce or a database. `wp-stubs.php`
supplies the handful of WordPress functions the classes touch (the
translation helpers, `sanitize_*`, options, transients, `current_time`,
`wp_timezone` = America/Chicago, `user_can` / `current_user_can`,
`wp_verify_nonce` matching `wp_create_nonce`, `wp_get_current_user`, the
action and filter registries — all in-memory; `wp_send_json_error()` /
`wp_send_json_success()` and a failed `check_ajax_referer()` throw
`Fh_Test_Json`, so a real `wp_ajax_` handler can be called up to its
reply), the `check()` / `check_same()` /
`check_contains()` / `check_json()` / `fh_finish()` harness and the temp-dir helpers, and
loads the section's classes; the Store
class (the only `$wpdb` file) is loaded for its constants and pure
statics only and stands replaced by `fake-store.php` — an in-memory
store that runs the same Replay and hydration code — so no `$wpdb`
method is ever called. `fixtures/qr-front-desk-521.txt` is the module
matrix python-qrcode produces for the Front Desk URL of tank 521 (byte
mode, level M, mask 2). These fixtures are read by the PHP tests AND the
node tests, so the server and the page cannot drift apart:
`fixtures/box-maths.json` (the percent-of-a-box maths: typed percents
and box numbers, the per-box summary, the remembered shares, "How full"),
`fixtures/unknown-names.json` (the "??" name of an unknown fish),
`fixtures/dose-maths.json` (the dose sums: the rounding, the unit of a
weight, the words, and every sum with its amount, result line, working
and note), `fixtures/dose-phrases.json` (a dose phrase in plain words)
and `fixtures/todo-lines.json` (the day's to-do list in words — a line's
medication and dose, the feeding of a whole building, a copper flag —
and "what is it for" → the schedules carrying that word), and
`fixtures/unpack-readback.json` (0.46.37: a bag in every state of a
line, and what it stored).

```
php  includes/sections/clean-room/tests/layout-test.php
php  includes/sections/clean-room/tests/pull-up-front-test.php   # 0.46.28.1: fishotel_cleanroom_line_tanks() (pure answer, the grouped read on a stand-in $wpdb, the contract: off / reserving off / one read / kept for the request / never a write), the day's pull count, Pull today first on To do
php  includes/sections/clean-room/tests/replay-test.php
php  includes/sections/clean-room/tests/protocol-test.php
php  includes/sections/clean-room/tests/parser-test.php
php  includes/sections/clean-room/tests/qr-test.php
php  includes/sections/clean-room/tests/csv-test.php
php  includes/sections/clean-room/tests/front-desk-test.php
php  includes/sections/clean-room/tests/front-desk-voice-test.php # 0.46.38.1: the Voice check's switch (&voice=1 only, &calc=1 unchanged), its script on its address only, its words
php  includes/sections/clean-room/tests/loss-stock-test.php     # 0.46.31: a loss and the shop's stock (Loss_Stock): the switch, every loss path, a recount that finds fewer, the rule, Undo, notes, lock, sizes, check-in DOA, the stock box
php  includes/sections/clean-room/tests/loss-stock-shop-test.php # 0.46.31: the WooCommerce side (Loss_Stock_Shop): one request per lock, an old lock taken over once, the Trash, the PIN person's name
php  includes/sections/clean-room/tests/costing-test.php
php  includes/sections/clean-room/tests/unsaved-typing-test.php  # 0.46.35: the page's nonces (the Ready to ship card's too) come again with the heartbeat; a Ready to ship day typed before Add lines or Check in is saved with them
php  includes/sections/clean-room/tests/invoice-no-heading-test.php # 0.46.35: an invoice workbook with no heading row (a SUMMARY in front) read right by rules: the sheet, the columns, the box carried down, the fees, the two totals
php  includes/sections/clean-room/tests/size-letters-test.php   # 0.46.35: a supplier's S / M / L gives no size on import unless Settings → Sizes says so; inch sizes still read
php  includes/sections/clean-room/tests/forum-link-test.php    # 0.46.35: a forum thread link on a fish order — the box, the column (schema 1.8), the list, the export, "Move this address…", staff only
php  includes/sections/clean-room/tests/cost-money-test.php    # 0.46.35: the Cost box reads as money ($12.34), a stored price kept to its last digit, a typed one stored to the cent
php  includes/sections/clean-room/tests/qt-start-test.php      # 0.46.36: Start QT late — the replay rule, the write checks, Undo, the fence
php  includes/sections/clean-room/tests/qt-start-limits-test.php # 0.46.36: Start QT late — decision 2's limits in the scripts equal the server's
php  includes/sections/clean-room/tests/qt-start-golden-test.php # 0.46.36: every reader reads a group without a QT start exactly as 0.46.35 (golden file written by 0.46.35)
php  includes/sections/clean-room/tests/qt-start-store-test.php # 0.46.36: schema 1.9, the check-in with a QT start, splits, the order card's acts, Received day was earlier?
php  includes/sections/clean-room/tests/qt-start-fence-test.php # 0.46.36: the fence over hand-typed QT start notes is decided once; a swap back to 0.46.35 and forward keeps every real QT start
php  includes/sections/clean-room/tests/qt-start-readers-test.php # 0.46.36: To do's waiting line, the Board, the exports, the planned move, the customers' 28 days, History
php  includes/sections/clean-room/tests/qt-start-desk-test.php # 0.46.36: the desk: the check-in tick, the QT start card, To do's Start QT today, a group's Edit, the dosing warning
php  includes/sections/clean-room/tests/qt-start-phone-test.php # 0.46.36: the phone: Arrival with Start QT late, act qtstart, one Undo, what a group tells the page
php  includes/sections/clean-room/tests/supplier-fill-test.php # 0.46.36: a fish order saved with a supplier gives it to its groups that have none; 0.46.37: the sentence survives the reload of Check in / Tie / Correct
php  includes/sections/clean-room/tests/qt-start-order-day-test.php # 0.46.37: the QT start day chosen for a whole order is kept for the bags put in later
php  includes/sections/clean-room/tests/words-0-46-37-test.php # 0.46.37: "1 day ago", groups counted as groups, lines to go, a short line, the card's button and refusals, costs as money, the Edit's QT start limits
php  includes/sections/clean-room/tests/todo-dose-test.php   # 0.46.38: the desk's To do — a dose to a level in words (the Dose sheet's own sum), the reading box any day, Log this dose (only what its line showed), done lines, the answer after the reload
php  includes/sections/clean-room/tests/todo-reading-fold-test.php # 0.46.39.1: the desk's copper reading row open on a day a reading is owed (a copper test today, a raised chip, a missed copper line, the hold, a copper dose that says "test first"), folded behind "Log a copper reading" on every other day, open after a reading logged from it
php  includes/sections/clean-room/tests/reading-once-test.php  # 0.46.40: one copper reading is written once when a dose for the whole building follows it
php  includes/sections/clean-room/tests/shelf-test.php         # 0.46.40: On the shelf, the rules — what a test and a dose use up, since the count, the level, the one line, every press and refusal, the stored shape
php  includes/sections/clean-room/tests/schedule-rule-test.php # 0.46.41: a step's day by a rule — the resolver against the calendar, the stored shape, the words, the editor's rows
php  includes/sections/clean-room/tests/schedule-rule-room-test.php # 0.46.41: the rule in the whole room, the real first dose, and a schedule changed to it (FH_RULE_ROOMS=<n> for more random rooms)
php  includes/sections/clean-room/tests/schedule-rule-change-test.php # 0.46.41: a schedule changed to a rule once doses were given — the bath day, a batch that is not checked, two batches a week apart
php  includes/sections/clean-room/tests/schedule-rule-screens-test.php # 0.46.41: the schedule editor in Settings, a temporary tank's own copy
node includes/sections/clean-room/tests/schedule-rule-editor.test.js # 0.46.41: the schedule editor's own script on a small page: the line before Save, Until, what Save answers
php  includes/sections/clean-room/tests/shelf-need-test.php    # 0.46.40: what the quarantines still need, by hand and against the real To do walked day by day (FH_NEED_ROOMS=<n> for more random rooms, FH_NEED_MISSED=all for every way of missing the first eight doses)
php  includes/sections/clean-room/tests/shelf-dose-line-test.php # 0.46.40: the amount on a dose line — the same row as the phone's Dose sheet, Done, the question above 1.5 times, several medications, stale pages
php  includes/sections/clean-room/tests/shelf-screens-test.php # 0.46.40: every path counts, the panel, the reminder on three screens, the queries; every other screen the same with and without counts
php  includes/sections/clean-room/tests/courses-run-test.php   # 0.46.39: medication runs — the rules, a schedule's plan, the walk through the real doses (every case worked by hand, the owner's own examples)
php  includes/sections/clean-room/tests/courses-random-test.php # 0.46.39: medication runs against 3,000 invented dose histories and a plain day-by-day walk
php  includes/sections/clean-room/tests/missed-timeline-test.php # 0.46.39: the two reads (one query each) and where a group stood day by day
php  includes/sections/clean-room/tests/missed-room-test.php    # 0.46.39: what was missed — the copper start, later copper, one-day steps, runs, shared water, moves, a temporary tank, the first day judged, answers, the option and its plan log
php  includes/sections/clean-room/tests/missed-water-random-test.php # 0.46.39: 120 invented weeks of one water: one rhythm, never asked closer than the gap, the finish after the last needed dose, the button on a random day changes nothing but the lines
php  includes/sections/clean-room/tests/missed-lines-test.php   # 0.46.39: the alert line and the assumption line, the water a group stood in, every dose read, one line per medication and kind (round 2's faults, the owner's runs by hand)
php  includes/sections/clean-room/tests/missed-alert-test.php   # 0.46.39: round 2's second part — no bag or same-day retype hides a red line, reads once per request, the bath day said at once, every answer pressed twice
php  includes/sections/clean-room/tests/missed-invariants-test.php # 0.46.39 rounds 3–6: the judged() model, J1–J6 and I1–I12 every morning of 32 random quarantines (six in ten "plain": one batch per Spa building; the others two Spas and a temporary tank on any schedule, past orders, schedules really changed, every answer, every press), the faults of rounds 2–4 by hand
php  includes/sections/clean-room/tests/missed-cases6-test.php  # 0.46.39 round 6: one batch, one Spa building — moved between Spa buildings and came into a running quarantine read as 0.46.38 and are listed (crjoin, closejoin, latejoin, heldjoin, leftchange, a move with a line open, a batch of three, the finish tick and the install day, one line's words after a move in one building), by hand
php  includes/sections/clean-room/tests/missed-cases7-test.php  # 0.46.39.1: one QT start in one Spa building is one batch, whenever typed (S1, with a hold, the owner's two fish orders); the Not checked block, one line per fish order and reason (45 groups = one line), by hand
php  includes/sections/clean-room/tests/missed-cases5-test.php  # 0.46.39 round 5: only Spa buildings judged (the gate, the Not checked line), a past order, a run done stays done after a rule change, the words, day one, a change day, the finish tick, who came into a running quarantine, finished on a morning (the schedule the day ended on), should 2 and 5, by hand
php  includes/sections/clean-room/tests/missed-facts-test.php   # 0.46.39 round 3: the cases by hand — the owner's runs, the install day, a group typed in late, presses that change nothing, a schedule really changed, the copper start answered each way, groups and lines
php  includes/sections/clean-room/tests/todo-missed-golden-test.php # 0.46.39: nothing missed reads exactly as 0.46.38 (golden file written by 0.46.38.1); the desk's red box, read only
php  includes/sections/clean-room/tests/missed-agree-test.php  # 0.46.39: the runs drive what is due; desk, phone, tank screen, Dose sheet and Board agree
php  includes/sections/clean-room/tests/missed-answer-test.php # 0.46.39: the answers — the rows each writes, refused when no longer open / stale, late rows on their day, the QT start through Qt_Start, History's words, Take back, No extra dose
node includes/sections/clean-room/tests/missed-desk.test.js    # 0.46.39: what a red-box answer posts (missedFields()) and Take back
php  includes/sections/clean-room/tests/missed-phone-test.php  # 0.46.39: the phone is handed the desk's red box; the act missed writes through the desk's writer; the tank strip
node includes/sections/clean-room/tests/missed-phone.test.js   # 0.46.39: the phone's red box, its answers opening in place, the tank strip, nothing new on a day with nothing missed
php  includes/sections/clean-room/tests/missed-board-test.php  # 0.46.39: the Board's red line and chip, a temporary tank's card, the Tools Today line; nothing missed = the Board byte for byte
php  includes/sections/clean-room/tests/missed-settings-test.php # 0.46.39: Settings — a medication's Treatment run (kept out of the medication row), the alerts following it, the finish tick, Count missed steps from today, the sentences beside a template
php  includes/sections/clean-room/tests/missed-past-due-test.php # 0.46.39: Past_Due finish_after_ready — a late run moved the move past the Ready to ship day customers read
php  includes/sections/clean-room/tests/qt-pending-test.php   # 0.46.38: the fish order's Save keeps Start QT late — kept / not kept / forgotten / changed in another window, "QT starts", the page draws it, the date box out of the form's check, check-in and delete forget it
php  includes/sections/clean-room/tests/voice-readback-test.php # 0.46.36: the parser's read-back of spoken arrivals (size in inches, day, QT start) kept in fixtures/voice-readback.json
php  includes/sections/clean-room/tests/unpack-rules-test.php  # 0.46.36: Unpack — the bag note, the Undo rule for two arrivals, a line's state, the numbers of a bag, check_in()'s bag options
php  includes/sections/clean-room/tests/unpack-parser-test.php # 0.46.36: Unpack — a spoken or typed bag read against the order's lines; the tank screen's no_auto
php  includes/sections/clean-room/tests/unpack-sizes-test.php  # 0.46.36: Unpack — inches → a size from whatever the list holds, kept in fixtures/unpack-sizes.json
php  includes/sections/clean-room/tests/unpack-test.php        # 0.46.36: Unpack — a bag on the store: as the desk, two bags, Undo, retry key, did not come, the day, refusals, two phones, the desk half-way
php  includes/sections/clean-room/tests/unpack-review-test.php # 0.46.36: Unpack — the reviews' finds: a refused bag writes nothing, costs after the desk, dosing per tank, words, keys, names, an earlier bag's Undo
php  includes/sections/clean-room/tests/unpack-review2-test.php # 0.46.36: Unpack — the second round: QT start kept through an Undo and on a refilled group, Undo after a loss, desk lines and "did not come", the card's words
php  includes/sections/clean-room/tests/unpack-readback-test.php # 0.46.37: Unpack — what the phone reads back is stored: a bag after an Undo is a first bag, every state, the read-back check, the desk twin
php  includes/sections/clean-room/tests/unpack-bag-order-test.php # 0.46.37: Unpack — a bag never goes in under a count, a loss or an Undo already on its group; every day read stays; "did not come" after an Undo
php  includes/sections/clean-room/tests/unpack-split-undo-test.php # 0.46.37: History's Undo of a split row takes back the whole split; a bag's Undo sees a count of the part it split off; the Undo of a bag that moved an emptied group puts it back
php  includes/sections/clean-room/tests/undo-whole-test.php     # 0.46.37: an Undo of several rows is whole or not at all — the refusal table (every kind of Undo × every later thing)
php  includes/sections/clean-room/tests/unpack-bag-note-test.php # 0.46.37: Unpack::parse_bag_note() without a pattern over the middle dot, the same answers as before
php  includes/sections/clean-room/tests/unpack-late-test.php    # 0.46.38.1: Unpack days after Received — the 14-day rule, "4 days ago", the order on the phone, phone = desk (groups, day numbers, Ready to ship, lines, To do, exports, the saved Start QT late)
php  includes/sections/clean-room/tests/unpack-voice-test.php   # 0.46.38.1: Unpack — the lead words, every way a size is written, "24 inch" asked as "2 fish · 4 in?"
php  includes/sections/clean-room/tests/sci-name-test.php       # 0.46.38.1: "Correct the fish…" keeps the Sci name — the list's name, "sent as" kept and shown, Use it / none, the same fish, the count, a split group of another fish
php  includes/sections/clean-room/tests/checkin-words-test.php  # 0.46.38.1: the check-in's words — "already checked in", groups with no live fish, "in that water since 12-14-26"
php  includes/sections/clean-room/tests/stats-test.php
php  includes/sections/clean-room/tests/stats-prices-test.php
php  includes/sections/clean-room/tests/stats-sales-test.php
php  includes/sections/clean-room/tests/stats-admin-test.php
php  includes/sections/clean-room/tests/species-test.php
php  includes/sections/clean-room/tests/order-fish-test.php
php  includes/sections/clean-room/tests/orders-test.php
php  includes/sections/clean-room/tests/tie-order-test.php        # fish already in tanks tied to their order line (Tie): note, families, could be / likely, counts, the tie and its Undo, DOA once, the guard on Check in, the proof that nothing customers see, the shop or the fish moves, History words, the AJAX op, the order page
php  includes/sections/clean-room/tests/heading-colours-test.php  # every heading of the Systems views has its own light colour (4.5 : 1 on the card) with the Dark admin tick off
php  includes/sections/clean-room/tests/xlsx-test.php
php  includes/sections/clean-room/tests/workbook-admin-test.php
php  includes/sections/clean-room/tests/workbook-test.php
php  includes/sections/clean-room/tests/import-map-test.php
php  includes/sections/clean-room/tests/import-test.php
php  includes/sections/clean-room/tests/sale-dates-test.php
php  includes/sections/clean-room/tests/us-dates-test.php
php  includes/sections/clean-room/tests/sizes-test.php
php  includes/sections/clean-room/tests/sizes-tidy-test.php
php  includes/sections/clean-room/tests/sizes-tidy-run-test.php
php  includes/sections/clean-room/tests/sizes-tidy-admin-test.php
php  includes/sections/clean-room/tests/box-shares-test.php
php  includes/sections/clean-room/tests/identify-test.php
php  includes/sections/clean-room/tests/medications-test.php
php  includes/sections/clean-room/tests/dose-test.php
php  includes/sections/clean-room/tests/dose-save-test.php
php  includes/sections/clean-room/tests/dose-phrases-test.php
php  includes/sections/clean-room/tests/medications-admin-test.php
php  includes/sections/clean-room/tests/temp-tanks-test.php
php  includes/sections/clean-room/tests/copper-due-test.php
php  includes/sections/clean-room/tests/todo-test.php
php  includes/sections/clean-room/tests/sold-line-test.php
php  includes/sections/clean-room/tests/feeding-test.php
php  includes/sections/clean-room/tests/ship-lines-test.php
php  includes/sections/clean-room/tests/reserve-test.php
php  includes/sections/clean-room/tests/reserve-shop-test.php
php  includes/sections/clean-room/tests/reserve-one-size-test.php
php  includes/sections/clean-room/tests/holds-test.php
php  includes/sections/clean-room/tests/reserve-holds-test.php
php  includes/sections/clean-room/tests/reserved-state-test.php
php  includes/sections/clean-room/tests/invoice-holds-test.php
php  includes/sections/clean-room/tests/invoice-review-test.php
php  includes/sections/clean-room/tests/reserve-queries-test.php
php  includes/sections/clean-room/tests/temp-board-test.php
php  includes/sections/clean-room/tests/temp-guards-test.php
php  includes/sections/clean-room/tests/dose-temp-test.php
php  includes/sections/clean-room/tests/order-view-test.php
php  includes/sections/clean-room/tests/existing-fish-test.php
php  includes/sections/clean-room/tests/board-lines-test.php
php  includes/sections/clean-room/tests/public-facts-test.php
php  includes/sections/clean-room/tests/public-store-test.php
php  includes/sections/clean-room/tests/line-dates-test.php
php  includes/sections/clean-room/tests/past-due-test.php
php  includes/sections/clean-room/tests/past-due-grouped-test.php # 0.46.45: a late building is ONE line on Today and To do; its link, its fold, one / two / five days late, moved group by group
php  includes/sections/clean-room/tests/fish-groups-row-test.php   # 0.46.46: every button of a Fish groups row in sight; Move… asks how many, a part is the tank screen's split
php  includes/sections/clean-room/tests/bulk-ready-test.php   # 0.46.32: an early Ready to ship day is a grey note, never action needed; what customers see pinned; the Fish groups tab's bulk Ready to ship day
php  includes/sections/clean-room/tests/short-notes-test.php  # short notes in narrow places: "early (your choice)", "own date", past-due heads; the whole sentence on hover and a tap
php  includes/sections/clean-room/tests/app-board-test.php
php  includes/sections/clean-room/tests/ready-rule-test.php
php  includes/sections/clean-room/tests/ready-review-test.php
node includes/sections/clean-room/tests/past-due.test.js
node includes/sections/clean-room/tests/short-note-toggle.test.js
php  includes/sections/coming-soon/tests/moment-test.php
php  includes/sections/clean-room/tests/public-store-review-test.php
php  includes/sections/coming-soon/tests/moment-review-test.php
php  includes/sections/clean-room/tests/order-import-test.php
php  includes/sections/clean-room/tests/order-import-layouts-test.php
php  includes/sections/clean-room/tests/order-import-admin-test.php
php  includes/sections/clean-room/tests/order-import-tidy-test.php
php  includes/sections/clean-room/tests/shop-price-test.php
php  includes/sections/clean-room/tests/no-product-test.php
php  includes/sections/clean-room/tests/search-together-test.php
php  includes/sections/clean-room/tests/splits-test.php
node includes/sections/clean-room/tests/front-desk.test.js
node includes/sections/clean-room/tests/clean-room-admin.test.js
node includes/sections/clean-room/tests/qt-start.test.js        # 0.46.36: the order page's Start QT late — the date's window, the write check, the question, the leave-page question, the wiring
node includes/sections/clean-room/tests/qt-pending.test.js     # 0.46.38: the order page's Save and Start QT late — what it posts (the drawn day too), the leave question after kept / not kept / forgotten / changed, the warning apart, the date box
node includes/sections/clean-room/tests/todo-dose.test.js       # 0.46.38: the desk's To do — what Log this dose posts (what its line showed), which refusals reload, the answer beside the block
node includes/sections/clean-room/tests/shelf.test.js           # 0.46.40: the phone's shelf line, part and "N tests left"; what the desk's Log dose, Done and the panel post
node includes/sections/clean-room/tests/qt-start-phone.test.js  # 0.46.36: the phone — waiting / QT started words, the strip, which groups move, the read-back (never counted down), voice
node includes/sections/clean-room/tests/front-desk-voice.test.js  # 0.46.38.1: the Voice check — the reader on the owner's sentences, the three wake phrases and the almost ones, a faked recogniser (restarts, give up after 5 quick stops, page hidden), yes only after a read-back with the wake phrase, the report, the wiring
node includes/sections/clean-room/tests/front-desk-unpack.test.js # 0.46.36: the Unpack screens — sizes as the server's, the draft, the read-back's words, the list, what Yes posts, the wiring
node includes/sections/clean-room/tests/front-desk-unpack-screens.test.js # 0.46.37: the Unpack screens mounted — "did not come" for one of two lines, Yes ready after a refusal, the once-per-order question's first answers
node includes/sections/clean-room/tests/front-desk-unpack-late.test.js # 0.46.38.1: the Unpack screens days after Received — "4 days ago", the order's day first, the saved Start QT late, the tank scanned, "24 inch", nextStep(), What you can say
node includes/sections/clean-room/tests/sizes-tidy.test.js
node includes/sections/clean-room/tests/dose-math.test.js
node includes/sections/clean-room/tests/front-desk-dose.test.js
node includes/sections/clean-room/tests/front-desk-status.test.js
node includes/sections/clean-room/tests/medications-admin.test.js
node includes/sections/clean-room/tests/order-import.test.js
node includes/sections/clean-room/tests/order-entry.test.js
node includes/sections/clean-room/tests/order-page.test.js       # 0.46.38.1: the fish order page — the Sci name box, Save tidies and keeps the line, needed boxes, "Did not come" at the bottom
node includes/sections/clean-room/tests/temp-tanks.test.js
node includes/sections/clean-room/tests/front-desk-feeding.test.js
node includes/sections/clean-room/tests/us-dates.test.js
```

Every species, price, supplier and figure in these tests is invented
("Blue Test Wrasse", "Test Supplier One", "Testland"); nothing comes
from the workbook but the formulas and the five treatment schedules. The
workbook the reader, mapper and import tests run on is **synthetic**:
`fixture-builder.php` writes a FisHotel-style .xlsx with invented names,
prices and dates in the real layout (header row 4 from column B, the
row-2 totals, the right-hand label block, a second unused "DOA" block,
`QT Tanks` logs in K:P, the Data sheet with vendors / origins / two
box-rate blocks, FishSheetStock, a `PW` sheet that must never be read)
with `xlsx-builder.php`, a tiny .xlsx writer of hand-written XML parts.
The CI job runs every `tests/*.php`, so both builders (and
`fake-store.php`, `dose-helpers.php` — what the two dose tests
share —, and `missed-helpers.php` — the round-2 missed-steps world) exit 0
when run directly. Temporary files go to the
system temp directory (`FH_TEST_TMP` overrides).

- **layout-test.php** — the seed (six buildings, 22 tanks, 100–400
  Clean Room, 500/600 Spa, 400 coming soon and empty), every seeded
  number obeying hundreds = building / tens = level / ones = position,
  uniqueness, the row contents and sizes; `tank_number()` /
  `parse_number()` edge cases; the shares-water lists (offline tanks
  left out); the phone title, the path, the printed label text; the
  editor's validation (round hundreds, taken numbers, level 1–2,
  position 1–9, derived duplicates named); rack ordering, grouping with
  an empty building, `tank_at()` for left / right / middle / second; the
  seed's system gallons (205 / 100 on the Spa buildings, none elsewhere),
  `system_gallons()` (the typed figure, else the sum of the building's
  tanks by id or by the hundreds, offline tanks dry, 0 = blank),
  `system_label()`, the schedule-name and gallons validation (the layout
  form's `Settings::gallons_input()`: "-205" and junk refused, never
  stored as 205 or blank).
- **replay-test.php** — `day_number()` across the March and November
  DST changes (and a whole year), `add_days()`, the suggested sale date
  (N days after check-in, only a hint), `sale_date()` / its source (own >
  batch > none, junk = none), `note_date()`, event dates in
  Chicago on both DST mornings; a stay's life (arrival → loss → shipped →
  recount → the first move into the Clean Room clears it → NOT for sale
  on the suggested date without a chosen one, for sale on its batch's
  date and not the day before, an old-shape hand-set cleared
  date, un-clearing, a `cleared:` note dated now that wins even to an
  EARLIER date and after an unset, an invalid note date); Spa-to-Spa
  moves never clear, a later move back keeps the date, no tank areas =
  no auto-clear, after a hand unset a Clean → Clean move does not
  re-clear but back through the Spa does, an unknown source tank clears;
  the own sale-date note (set and winning over the batch's, cleared back
  to none or to the batch's, invalid); the `checkin:` note
  (corrects, survives a later arrival, empty = back to the arrival,
  invalid ignored, its undo); closing at zero by loss / recount / shipped
  and re-opening on undo, the `overdrawn` flag when two phones record
  against one count and its clearing by an undo or a recount; splits (a
  move with a smaller quantity, its undo, a whole-count move = whole
  move); event ordering and the checkin fallback (the SITE date of an
  arrival); `effective()` on cached rows (no date = not for sale, the
  batch's date, an own date holding it back, a group still in the Spa
  past its date = ready and flagged, closed never); every compensating event,
  `is_undone()` / `undone_ids()` and two undo round trips.
- **protocol-test.php** — the seed (the workbook's 14 Day CM schedule as
  eight steps, site day = sheet day + 1 — no "observation ends" chip —,
  idempotent under `normalize()`), `is_due()` for daily /
  every-other-day / one-off / open-ended steps, `due()` per area,
  `normalize()` from a form (dropped, typed, clamped, capped at 60), the
  daily to-do of a tank (feed once, due steps per live stay, tick-offs by
  key, a copper reading logged today ticking the copper test by itself —
  and only a `test` step that names copper / Cu —, no live fish =
  nothing, the day derived from the check-in), `copper_state()`,
  `describe()`; the five named templates in order, every one starting
  with the daily feeding, and the days each translated step is due (14
  Day CF: formalin 5–14, praziquantel 7 / 12 / 14, the move 15; Xtra 14
  Day CF: formalin 1–14, praziquantel 6 / 11 / 13; CQ: chloroquine 3, 6 /
  8 / 10 / 12, 14, praziquantel 7 / 11 / 13, the bath 16; Trifecta: the
  combo day 1, Furan-2 the even days, the water change the odd days);
  the option's migration (an old bare steps array → the 14 Day CM
  template beside the other four seeds, an empty list kept empty, the
  new shape cleaned, an unknown default falling back, at most 20);
  `steps_for()` / `template_for()` (the building's template, else the
  default, through Settings when nothing is passed); the medication
  aliases (`medication_key()` on step labels and log notes, whole words
  — "Cumin" is not Cu —, the medication named first when several are),
  the dose suggestions (metro 5.1 g on 205 gal, 2.5
  on 100; two decimals below one gram; none for copper), `dose_text()`;
  the dose tick (a metro dose ticks Metronidazole, not the copper test,
  nor Copper Power when its note mentions Cu;
  the alias works through an import marker; a plain note ticks nothing;
  a copper dose ticks "Copper Power to 2.0", never the copper test);
  the Settings template operations (save, add — a seeded name brings its
  schedule back —, rename with the default following and the buildings
  told, a digits-only name renamed too, delete never the last one, make
  default, reset to the seed or to the daily feeding).
- **parser-test.php** — arrivals (Spa-only: a Clean Room tank, spoken or
  implied, needs a Spa tank), the loss family as the fastest path ("lost
  one cardinal in 521", "2 dead in 513", DOA / jumped / disease /
  unknown, "a couple"), shipped / sold, moves with a quantity and every
  destination phrasing, clear / count / note (on the tank) / copper
  ("521 copper 2.4", "two point four", "cu 2"), number words (a dozen,
  half a dozen, two dozen, twenty two, "four six line wrasse"), tank
  references (`tank_value()`, "tank 121", "one twenty one", "five
  twenty-one", "tank five two one", "one hundred and twenty one",
  "building one top left", "building five hundred bottom middle", "top
  second", no middle in a row of two, "top right" in the page's
  building), species matching (an alias wins outright, typos, size words,
  scientific and common names, "clown fish" joined, "clowns" ambiguous →
  three chips, an unknown fish kept as typed, occupants vs catalogue, two
  cardinal groups → chips, one occupant with no words), empty input, the
  12-word cap on species words (a 300-character run-on transcript against
  500 products), tokenising.
- **qr-test.php** — capacities (14 / 26 / 42 / 62 / 84 / 106 bytes),
  version choice, raw-module and codeword counts, alignment centres, the
  Reed–Solomon step against the published 1-M "HELLO WORLD" vector, the
  bit stream of "A", the three finders, separators, timing pattern, dark
  module and format bits (all eight published values) of a known symbol,
  the lowest-penalty mask, a module-for-module match with python-qrcode
  for the tank 521 URL, and the SVG (size, quiet zone, rect count, no
  escaping needed, too long → empty).
- **csv-test.php** — the formula guard on `= + - @ \t \r`, numbers,
  arrays; the 21-column row (the size and the "needs identifying" flag
  last) with guarded species / supplier / order ref
  and the building derived from the tank; `write_csv()`; the Board /
  Stays filters (the *For sale now* and *Needs identifying* flags) and
  totals (for sale, for sale but still in the Spa, without a Ready to ship day,
  to identify); the Events-tab wording for every event type
  (move reasons, split markers, the `cleared:`, `checkin:` and
  `sale_ready:` notes) and
  tank log kind, `move_reason()`; the Coming Soon release moment (09:00
  site time on both sides of DST).
- **front-desk-test.php** — the server guards behind the phone's one
  write action, through `Front_Desk::perform()` on the `Fake_Store`:
  arrivals refused from a Clean Room tank (page or `to_tank`) and checked
  in with `to_tank` naming a Spa tank, an unknown product never assumed,
  qty 0, a backdated arrival; moves to the same tank / an unknown tank / a
  stay elsewhere / more than are here refused, Spa → Clean "cleared
  today" with the reason in the toast and the event note, an unknown
  reason dropped, no re-clear after an unset, a split with its reason on
  both events, move all; the loss guard and the overdrawn flag when the
  other phone's loss lands between read and write (kept, flagged, the
  recount asked for, the duplicate's undo clearing it); undo refused for
  someone else's event and for one older than 15 minutes, honoured once
  with a compensating event, "Already undone" and nothing written on the
  same ids again, a whole move's undo sending the screen back; the
  cleared date typed (now + note, corrected to an earlier date, set again
  after an unset, today by default), the check-in date (future / junk
  refused, corrected, undone; the suggested sale date following it), an
  own sale date set (the toast, the note event) and removed with no batch
  date (the toast says where to set one), a junk date refused; a copper
  reading that ticks the copper test and a tick-off; the dose action (an
  unknown medication, an amount of 0 / below 0 / above 9999 / junk, a
  unit other than g / ml / tsp refused; the whole-system log on the
  building with tank 0 and the toast "Metronidazole 5.1 g · Building 500,
  whole system"; the tank-only log; the system dose ticking Metronidazole
  on every tank of the building but not the other system's, the tank
  dose on its tank alone; the last dose per medication per building; the
  Events-tab wording of dose, copper and building-level rows and the
  import marker kept out of sight; the medications offered with their
  suggestions); the label-login cookie life (a year for a crew member
  bound for the Front Desk, untouched otherwise); `facts_or_null()` and
  the facts filter answering null through a dead `$wpdb`.
- **costing-test.php** — the order sheet's maths: a box-mode example
  worked by hand in the comments (fractions, fees per box, the tariff
  factor, landed totals, per fish, the suggested price to the nearest
  5, profit / margin / worth-it, revenue, the rates, the sheet's DOA
  cost against the per-fish one), a line that is worth it, a bag-mode
  example, every zero / blank guard (no lines, nothing received, no
  units, everything DOA, survivors not typed → survival undefined,
  junk inputs), `round_to()` (MROUND halves away from zero), the money
  reader and the display helpers (`money()` with its "$" since 0.46.37); a line's percent of a box (alone,
  mixed with per-box lines, zero / empty, a line that spans boxes, bag
  mode untouched, an order without percents unchanged — and every guess
  scaled alike giving the same costs), what a typed percent and box
  number read as, and the per-box summary with its states (under / about
  full 90–110 / over, the lines without a box number apart, the
  received lines still without a percent counted once some line has
  one) against `fixtures/box-maths.json`.
- **stats-test.php** — the year of an order; per-order rows over four
  invented orders (a bag-mode one dated by its order date, one that
  received nothing, one whose survivors are unknown); the weighted Σ/Σ
  totals (survival over the known orders only); the sheet-style
  averages (the empty batch out, the unknown batch out of the survival
  average, total fish through QT); by supplier / origin (merged
  case-insensitively) / species group ("(no group)" last); one year at
  a time. **Year by year** (`Stats::compare()`): the figures of each
  year, the change between consecutive years — a count and money as the
  difference with the percent where one is defined (never from zero), a
  rate in points, up / down in money only —, a supplier, origin or
  group with no order in a year (no figure there — null, never 0 — and
  no change into or out of it; a real 0 stays a 0), three years with
  one skipped, one year alone, and how the screen prints a figure and a
  change ("+2 (+200.0%)", "-44.0 pts", a dash). **Per species**
  (`Stats::by_species()`): the rows of a year and their estimates, the
  rows adding up to the year's weighted totals, which fish a line is (a
  list row by id or by its exact name, the unidentified ones as one
  row), the groups as "By year" files the lines (a line only typed with
  a species' name is in no group there, so a fish with linked and typed
  lines is two rows and every group adds up to "By year"'s), and the
  sort (numbers, text, empties last, stable) and the search the report
  views use.
- **stats-prices-test.php** — Prices to raise: which lines give a fish
  a row (received at a price; not a free, unknown or nameless one), the
  landed cost per fish of the latest order (by date, then id; two lines
  of one fish weighted) and the plain average of the last three, the
  suggested price — the rounding to the nearest 5 at the halves, the
  ORDER's markup, and equal to `Costing::compute()`'s line figure with
  tariffs, fees and a percent of a box —, the price source in order
  (the linked product; the variation of the size; a product without a
  price → the species list; neither → none, never 0), the gap, the
  margin and who is under (a price AT the suggestion is not), the
  selection (under only, biggest gap first; "show all"), the group and
  supplier filters, and on the fake store that the view writes nothing
  — not a species, order, product, price or option; the export sheet.
- **stats-sales-test.php** — Real sales over a FAKE of WooCommerce's
  order tables (`fake-store.php`: order stats, lookup rows, order items
  and their meta): the statuses list (the suggestion from the paid
  statuses and every registered status with "ship" in it, a saved list,
  no WooCommerce); a year read — statuses in and out of the list,
  refunds netted into their line and into the year of the order they
  refund, a refund without a line counted apart, a zero-quantity refund
  row, a whole-order refund stored under the order's line ids, the same
  ledger read three rows (and one row) at a time, a read that is cut
  off saying so; a variation rolled up to its species; invoice fish
  lines and invoices kept as one line (split when the lines add up,
  whole with the reason when not, the credit apart); the exact names
  (species name, the linked product's title, a learned alias — and what
  is no name); **not matched** by kind with units and money, and
  matched + not matched = every paid line; what another section may
  hand over about an order's invoices (`invoice_parts()`: every shape);
  the Invoices section absent, then present (asked only about orders
  with invoice lines, a line matched by its species id, a kept invoice
  split by the section's lines, an exception over there harmless, the
  filter before the function, an unknown species id not believed); the
  rows beside the landed cost (the profit, **no profit without a landed
  cost that year**, the earlier cost for reference, a fish that landed
  but did not sell, no estimate without a survivor count); the cache
  (one transient, a second view reading nothing, another year, a new
  species link showing without a re-read, dropped by an order's status
  change — every time —, not used for another list of statuses, a
  bounded number of years, another version ignored), Refresh and the
  Sales statuses form (capability, nonce, an empty or unknown list
  refused, save, reset — each dropping the cache), no WooCommerce
  tables, the export sheets (the CSV as ONE table that carries the "not
  matched" too, its first two sections adding up to every paid line),
  and **a read that fails** (a page of lines, the names of the lines,
  the refunds, the years: marked failed, never cached, read again on
  the next view, the sheets ending with INCOMPLETE).
- **stats-admin-test.php** — the Stats tab's further views on the fake
  store: the tab named *Fish orders* at its old address (`tab=arrivals`)
  and no screen of the Clean Room or of Requests still saying "supplier
  order"; which view a request asks for, the years of a comparison (the
  last two with orders by default, one picked → the default and a
  notice, at most six), the comparison as sheets (a row per year, the
  change and change-% rows, empty cells for a missing year, the one
  table of the CSV, written as CSV), the Species view's year (the
  latest, or 0 = all, kept in its export link), search, sort and
  heading links, its sheet, the export switch (every "what", every
  sheet built into an .xlsx); and the SCREENS, rendered through
  `Admin_Workbook::render()` with a PHP notice turned into a failure:
  the strip of views, which numbers each view calls an estimate and
  which actual, a dash in every cell of a supplier's missing year and
  of the change next to it, a change in points, the sorted heading, a
  name with markup escaped, Prices' read-only page without a form that
  posts, Real sales' statuses, profit, "no landed cost in …", the not
  matched lists, "How it adds up", the Refresh form and — without
  WooCommerce's tables — the plain notice; the Settings card. Then:
  **past the newest 500 orders** (600 orders over twelve years on a store that hands out 500 a read,
  as the real one does) Compare years offers and shows the oldest years
  as "By year" does, Real sales has the whole year's landed cost, and
  Prices to raise says on how many orders it rests; the Species rows of
  a group add up to that group on "By year" when lines were typed, not
  linked; the pointer to the theme's "Add fish lines to past invoice
  orders" tool (only when that theme is there); and the notice of a
  reading that failed.
- **species-test.php** — a form row normalised (whitespace, per box,
  money, dates, reef-safe, product); the candidate merge (a species row
  folding into a same-named or linked product, a duplicate dropped, a
  species of its own, one linked outside the fish list); on the fake
  store: save with the unique name, prefix search on name / scientific
  name / any word, the group filter and paging, by name / by product;
  the search-box suggestions (products first, species rows folded in or
  appended, the Front Desk item shape intact); the parser finding a
  species that is not a product and a product by its row's scientific
  name; the product link, the open-stays counts, delete-or-refuse.
- **order-fish-test.php** — the fish of the fish orders in the fish
  search (`Order_Fish`, `Store::fish_search()`): which are offered (a
  line of a draft, ordered or received order; not a closed order's, not
  a line linked to a Species row or named like one or like a product,
  not a "??" line; an unlisted fish alive in a tank; one fish on three
  lines spelled three ways offered once in its newest line's spelling),
  the words "on fish order 2026-9" / "in tank 512", the item (no
  product, no Species row, the order's ref), the match on name and
  scientific name, the ranking under the products and the Species rows
  of the same quality (a product found by a learned or a common name
  included), a group whose line is a renamed Species row, the cap that
  cuts the oldest lines' fish, a name with a "<" stored as spelled;
  on the fake store: found, picked — the same answer as a typed unlisted
  name, an Arrival and "Add fish already here" with it, nothing created
  —, the order closed, the last fish gone, a Species row or a product of
  that name; that the endpoints ask `fish_search()` while the Requests
  section and the parser's candidates do not; and the cache on the REAL
  `Store` against a database stand-in that records what it is asked:
  two bounded reads, kept, dropped by each write that changes the answer
  and by nothing else, the product list left alone, a failed read not
  kept.
- **heading-colours-test.php** — every h2–h6 with a class in the
  Systems views gets a text colour of its own from the section's style
  sheets (or the shared Tools sheet) that reads at 4.5 : 1 on the dark
  card: with the Dark admin tick off WordPress leaves its #1d2327 on a
  heading without one (the tie panel's line headings, 0.46.33's proof).
- **unsaved-typing-test.php** (0.46.35) — typing is never lost quietly:
  `Admin::refresh_nonces()` on `wp_refresh_nonces` (the page's nonces
  again for a page that asked, only for someone who may use the page,
  WordPress's own answer kept), the page's heartbeat hooks and words; a
  Ready to ship day sent with Add lines saved by the card's own rules
  (its answer, its Health log line), refused when the card would refuse
  it or without the card's nonce, not used on a new order, and an
  import without one as before; the card's own nonce renewed when an
  order page names its order; the same day sent with Check in
  (`checkin_request()`: saved, or why not, after what the check-in did).
  The page code (`staleReply()`, `formSnapshot()`, `unsaved()`,
  `takeNonces()`, `beforeLeave()` run with a stand-in event,
  `savedAfterReply()` / `costAfterReply()` for typing during a Save, and
  when the question is not asked) is in `clean-room-admin.test.js`.
- **invoice-no-heading-test.php** (0.46.35) — an invoice workbook with
  no heading row, built from `fixtures/invoice-no-heading.json` by
  `Xlsx::build()`: the guess as rules (quantity × price = total, a code
  column never the quantity — leading zeros too —, the longer of two
  scientific-name columns, a box number once per box, price before
  quantity, one-fish rows), `is_code_like()` / `is_binomial()`; the
  sheet with the fish picked over the SUMMARY whichever comes first, a
  sheet asked for by name still read; the reader (box carried down, the
  fee kinds, "TOTAL" the subtotal and "TOTAL DUE" the total); the whole
  ARRIVED import on an order entered from an order sheet (a guess said,
  the dropdowns open, every row paired by code, the sum and the total
  checked, the confirm writing received, boxes and fees); the shapes of
  before read as before; and what the review found: a DOA or inch-size
  column filled here and there is no box, a box number beside a box code
  is one but not when it goes down or misses the first row, a code
  column of "02", "03" beside the same quantities stays the code, one
  "2pc" does not make a column of codes, whole-number prices beside
  whole quantities are left to the guess of before, and a TOTAL with
  fish after it is no subtotal.
- **size-letters-test.php** (0.46.35) — a supplier's size letters:
  `Order_Import::drop_letter()` (a letter loses its word size, an inch
  size keeps its own, a row without a size is unchanged); `analyse()`
  with `letters` off and on, and without it (the 0.46.34 reading, which
  every older import test keeps — `order-import-admin-test.php` ticks
  the setting on); a whole paste ORDERED (the preview's one sentence,
  no size and the letter in the notes, the inch size kept, the code
  kept) and ARRIVED (the received counts written, a size the owner set
  after measuring left as it is); "S/M", "M/L", "XL" counted as letters
  in the one sentence, never the older "not in your list" note; the
  assistant's block; a file; the
  setting (off by default, kept by the Numbers form, saved by the Sizes
  form only when it has the tick, the answer's words, the view).
- **forum-link-test.php** (0.46.35) — the forum thread link of a fish
  order: `Orders::forum_url_in()` and `Orders::notes_address()` against
  `fixtures/forum-addresses.json` (the node test runs the page's
  `forumUrlIn()` / `notesAddress()` against it too); `normalize_order()`
  (no box on the form = nothing said, a bad link held for the save);
  schema 1.8 — the column, the gate that waits for it, the write only
  when a save carries it and the column is there, `hydrate_order()`;
  the order page drawn and saved (the box, "Open the forum thread" in a
  new tab, a bad link refused with nothing saved, a link longer than 255
  characters refused naming its length (the box has no maxlength), the
  list's and the page's link escaped with rel="noopener noreferrer", an
  older page leaves
  the link alone, an emptied box, the move button only for exactly one
  address and an empty link, the move then Save); the Fish orders list's
  "forum thread" link; `forum_link` last on both export sheets; a scan
  that only the staff screens and the store name it, and that no Events
  code is used.
- **qt-start-test.php** (0.46.36) — Start QT late, the pure rules:
  `Replay::qt_start()` (no own day = Received; before Received or after
  Finished QT ignored and flagged; Received unknown), a group with a late
  QT start (waiting below day 1, day 1 on the day, the suggestion from it,
  a chosen Ready to ship day unmoved), "qt_start:" taking it back, the
  latest note winning, effective() from the cached row equal to state(),
  every outcome of `Replay::qt_start_check()`, the Undo and "never twice",
  the fence over notes typed before 0.46.36.
- **qt-start-golden-test.php** (0.46.36) — a corpus of invented groups
  (arrivals known and unknown, Received corrections, losses, recounts,
  splits and their undo, Clean Room moves, Finished QT by hand and
  unknown, own and batch Ready to ship days, closed groups) read on five
  days by `Replay::state()` / `effective()` and by every reader the
  feature touches, in the in-memory Store: To do, the Board's lines and
  building headers, the day texts, the stays CSV and spreadsheet, the
  product facts, ACTION NEEDED and its notes, the planned Clean Room day,
  the customers' days, the suggested Ready to ship day, History. The
  answers are compared, key by key, with `fixtures/qt-start-golden.json`,
  which this same file WROTE when run inside a copy of 0.46.35 with
  `FH_GOLDEN_WRITE=<path>`; only the five qt_* keys and the To do block's
  `waiting` may be new.
- **qt-start-store-test.php** (0.46.36) — `Orders::check_in()` with
  `qt_start` (arrival, DOA, the note, then splits; refused days and
  "Systems is still updating" write nothing; without it the old events
  exactly), a split carrying the QT start, `Qt_Start::set()` writing only
  where it changes, the order card (`card()`, `set_for_order()`: split
  groups reached, the answers, mixed, Same as Received), Received day was
  earlier? (qt_start before checkin, a run cut off after each write keeps
  the day, the mismatch and Finish, the lock), schema 1.9 (the column,
  the gate, the fence only on an older site, the replay writing the
  column only once it is there), `Tie::typed_note()`.
- **qt-start-fence-test.php** (0.46.36) — the 1.9 step's fence, run
  against a stand-in `$wpdb`: the first step writes its answer, 0 too;
  a second run after a swap back to 0.46.35 and forward changes nothing
  (the bug it guards: the fence moved to the last real QT start and every
  group counted from Received again); a note typed by hand before the
  first install stays fenced; a new site and a site whose groups already
  have a `qt_start_date` record 0; a failed query writes nothing; every
  reader takes 0 as no fence. 0.46.37: a failed query is reported (false),
  and `install()` then leaves the database version as it was, so the next
  page load runs the step again and decides — before, the version was
  written all the same and nothing ever decided the fence.
- **qt-start-readers-test.php** (0.46.36) — To do with a day-9 group and a
  waiting order in Spa 500 (the waiting line, Feed only, no "day 0", the
  counts), the QT start day (the day-1 steps "for the day 1 group", "QT
  starts today"), a building of waiting fish only ("waiting — QT starts
  …"), the Board (not gathered, "waiting · QT starts …", "QT day 3"), the
  product facts (day null while waiting, no new key), the exports (the
  column last only when a group has one, the day blank while waiting),
  the planned Clean Room move, decision 1, the customers' Received, the
  suggested day, the early note's words, the fish page stricter, History
  and the fence, the product screen's Systems box ("QT started …" only
  for a group whose QT started later).
- **qt-start-desk-test.php** (0.46.36) — the check-in request with the
  tick (answer, refusals with nothing written, without it as always), the
  QT start card's ops (flashed, again = nothing changed, Same as
  Received, not a date, Received day was earlier?, Finish refused),
  `Admin::qt_today()`, a group's QT start on the Fish groups Edit (saved,
  same = nothing, refused, emptied, an older form), the dosing warning
  (decision 3) and the order page's panel (pre-ticked on a second
  check-in), the words reaching the page, the hooks. 0.46.37: an order of
  Spa 600 with a line into a Spa 500 tank names Spa 500 in the warning
  too, also for a line whose arrival was undone (to be checked in again).
- **qt-start-phone-test.php** (0.46.36) — the phone's Arrival with Start
  QT late (one Undo for both, refused days), the act `qtstart` (one note,
  the answer, its Undo, more than 20 refused, a finished group refused by
  name, an empty day = back to Received), what a group tells the page,
  the Arrival toast's dosing warning (decision 3) only when a QT start is
  set and another group of the building is on day 1 or later.
- **voice-readback-test.php** (0.46.36) — spoken arrivals with a size in
  inches (on a line between two sizes, held by two, held by none), the
  day they arrived and a QT start, and QT starts alone, through
  `Parser::parse()`; the answers are kept in `fixtures/voice-readback.json`
  (`FH_FIXTURE_WRITE=1` writes them again), which `qt-start-phone.test.js`
  reads to check that the phone's `previewSentence()` says each one
  exactly as `Parser::summary()` does — the read-back is what will be
  written.
- **unpack-rules-test.php** (0.46.36) — the bag note written and read;
  `Unpack::arrival_undo_blocked()` gives `Front_Desk::split_on()`'s answer
  for every group with one arrival and allows more only for two; a line's
  state (waiting, in, did not come); the numbers of a bag; and
  `Orders::check_in()` with `only_line_ids`, `parts`, `status`,
  `arrival_note`, `expected` — without them exactly what it wrote before,
  plus `doa_event_id`.
- **unpack-parser-test.php** (0.46.36) — `Unpack_Parser`: the owner's two
  sentences, inch marks and words as a size (never a count), "two in 511"
  as two fish, "five eleven" / "5 11", dead / total / live per tank, codes,
  the supplier's wording, two lines of one fish told apart by the size
  said, misheard names and aliases, a fish not on the order (one shared
  word is not enough), a tank not in the layout or not a Spa tank, did not
  come, two fish in one sentence, three alternatives; and on the tank
  screen the owner's sentence is one fish of 5-6" into 511 with `no_auto`.
- **unpack-sizes-test.php** (0.46.36) — inches → a size over five lists
  (the shop's, the tidy-up's default, labels written other ways, words
  only, two overlapping sizes); kept in `fixtures/unpack-sizes.json`,
  which `front-desk-unpack.test.js` checks the phone's `sizeFor()` against.
- **unpack-test.php** (0.46.36) — `Unpack_Bag` on the in-memory store: an
  order unpacked bag by bag ends with the same lines, groups, events
  (but the arrival's note) and figures as the same order checked in at
  the desk; two bags of a line (one group, it never moves); Undo of a whole
  bag, only that bag, with an earlier split standing, and the History
  tab's Undo, the counts following through the event hook; a desk line
  keeps its typed counts; the retry key; a fish not on the order; all
  dead; a first bag undone then a new one; did not come / it came after
  all / the rest; received at the last line, never back; the day
  (decision 5) and the once-per-order day with Start QT late; every
  refusal writes nothing; the lock and the changed line (two phones); an
  imported ARRIVED invoice and an order half checked in at the desk;
  decision 6 and History's words; the landed cost; the screen, the desk's
  card and the Front Desk acts (who may undo, 15 minutes, a six-tank bag).
- **unpack-review-test.php** (0.46.36) — what the reviews of the first
  build found, on the in-memory store: a first bag refused (a QT start
  before Received or too late, Systems still updating, the group not
  made) leaves the order and its lines byte for byte as they were, a
  retry included; an order finished at the desk after bags costs the
  bags' groups as the desk's, to the cent; the Unpack screen's dosed
  tanks (decision 3); "1 line in"; the QT start sentence apart; a key
  sent for another line; no "may be these fish" for an all-dead bag; a
  typed fish name cleaned and cut by letters; History's Undo of an
  earlier bag's arrival refused while that bag's split stands.
- **unpack-review2-test.php** (0.46.36) — the second round's finds: an
  Undo of the first bag leaves "nothing in" (the phone asks again or
  sends its answer) and the next bags, on another line and on the
  emptied group, start QT on the order's QT start; an earlier bag taken
  back while a later bag's fish stay keeps the group's QT start; a group filled again
  after an all-dead bag takes the order's late QT start (a group with
  fish keeps its own); an earlier bag's Undo refused after a loss and a
  split (phone and History), a whole bag with a dead fish still taken
  back; History's Undo of a bag's arrival refused while its DOA loss
  stands, a desk arrival's too (0.46.37; until then not refused); "did not come" and "the rest
  did not come" leave a desk line's typed counts; the QT start card for
  groups received on different days.
- **unpack-readback-test.php** (0.46.37) — what the phone reads back is
  what is stored. The fault: a bag, its Undo, then a bag at another size
  was stored at the line's old size; now it is a first bag again, stored
  at its own size in the line's emptied group, its note carrying the cost
  it wrote (`Unpack::bag_cost()` skips a bag taken back). Every state —
  waiting, in, short, undone, undone after a split bag, the undone second
  bag of a line, a line whose only bag was all dead, a line checked in at
  the desk and undone in History, Start QT late (first bag, later bag,
  another line), a fish not on the order — `Unpack_Bag::would_store()`
  equals what the bag wrote (size, count, dead, tanks, QT start). The
  states are kept in `fixtures/unpack-readback.json` (days as {D+n}, so the
  fixture is the same any day; `FH_WRITE_FIXTURE=1` writes it again),
  which `front-desk-unpack.test.js` checks the phone's read-back against.
  A read-back that differs in size, count, dead, a tank, a tank's count or
  the QT start writes nothing and says what would have been stored; no
  read-back (an older phone) works as before; the desk's Check in received
  fish takes an emptied line again (`Orders::emptied_lines()`). A count
  after a bag: the bag's Undo is refused while the count stands, on the
  phone and in History (`Unpack::arrival_undo_counted()`); the count
  undone first, then the bag, and a measured bag is a first bag. A bag
  taken back from under a count before this version: the screen says
  `firstBag` false and the bag goes in as a later bag, read back so (no
  refusal every time). Step 3 builds `would_store()` from the screen's
  `firstBag`, put()'s own rule. 0.46.37: it now ends with `fh_finish()`,
  so a failed check fails the run (it only printed FAIL before; so did
  `qt-start-order-day-test.php` and `words-0-46-37-test.php`).
- **unpack-bag-order-test.php** (0.46.37) — nothing a bag writes goes
  before what is already on its group. A Full recount, then a later bag
  received yesterday: the group holds the count plus the bag, Tank 512
  holds both, the Undo puts back the count's number (it took a fish
  away); a count above what was there (seed 791); an arrival made and
  undone today, then the line received yesterday into another tank: the
  group stands in that tank; a later bag with a dead fish and a split
  after a count; the desk's Check in taking an emptied line again. Every
  reader of a day reads the same with the count as without it: the
  group's Received day, QT start, day number, Ready to ship, state, the
  order's Received day, the line's counts, Stats, the export row, the
  line figures; with nothing after it the bag is written as before (noon
  of its Received day, no day in its note); History says "Received
  12-14-26"; a temporary quarantine tank's "came in" day; a bag that would
  have been its group's first fish keeps the day it gave
  (`received_kept()`); `Replay::after_events()`, `carried_day()`,
  `with_received()` themselves; the stand-in store's Undo with a test
  clock an hour back sorts after the count (`event_now()`); a line marked
  "did not come", a bag, its Undo: "did not come" again
  (`Unpack::not_came_before()`); a split bag and then a count: its Undo
  is refused and writes nothing. History's Undo of a count after which a
  later bag went in is a step back: the bag stays, the line and the tank
  agree, and the first bag can then be undone (`Replay::count_undo_qty()`);
  a count replaced by a later one, or whose added fish are gone, is
  refused on the phone and in History (`count_replaced()`,
  `count_undo_short()`). A later bag stored as 0.46.36 stored it (noon of
  its day, a larger id than the count) is refused while the count
  stands (`Replay::sorts_after()`). History's Undo of a desk check-in
  whose fish died on arrival or were lost is refused until the loss is
  undone, then the desk takes the line again and the button is not grey
  (`Admin_Workbook::check_in_lines()`); a hole stored before is never
  taken again by the desk, and the phone's bag into it is refused until
  the loss is undone. An event on a group stamped later than now, then a
  later bag split into two tanks: the split sorts after it, no fish made
  up (`Store::split_stay()`).
- **unpack-split-undo-test.php** (0.46.37) — the Undo of a split, and
  of a bag a split or a count touched. History's Undo of each of a
  split's three rows (the first group's "1 split off 512 → 513", the
  split-off group's arrival, its move) takes back the whole split: 3 back
  in Tank 512, all three rows undone, the message names both tanks, the
  Undo of another row then writes nothing. Refused, writing nothing, with
  the tank named, when the split-off group was counted, lost a fish, was
  moved or split again since — and the tank screen's own Undo refuses the
  same way; right after the Move it still takes the split back. A split
  left half done by an older one-row Undo has the rest taken back — and is
  refused, writing nothing, when Tank 513 was counted since. A split
  a phone bag made: History says to undo the bag, and the bag's RECEIVED
  row takes back the whole bag with its split. A split bag, then a count
  of the split-off part: the bag's Undo is refused on the phone and in
  History, naming Tank 513 (FUZZ seed 6175); a count of the bag's own
  tank refuses as before. A count of 0, a bag into another tank, its
  Undo: the empty group stands in its first tank again, and the count's
  Undo brings the fish back there (seed 2043) — also through History's
  Undo of the bag, and for the desk's check-in that takes an emptied
  group again. Data from before (the group empty in the bag's tank):
  the count's Undo brings the fish back in the tank they were counted in,
  its row reading "recount: 1 · the fish back in Tank 512 (undo)".
  `Replay::arrival_undo_tank()` itself. Section 10, a count's Undo never
  puts fish in a tank they were not counted in: a count of 0 in temporary
  tank 901, a bag into 621 and its Undo — History's and the tank screen's
  own Undo of the count both bring the fish back in 901; with 901 taken
  down since, both refuse alike, naming Add fish already here, and the
  phone is not told to keep its Undo (no other Undo brings the tank
  back; fix round 8). A count of
  0 in 511 and a later bag of 3 kept in 621: both Undos refused with the
  exact sentence (both tanks, both ways out), nothing written, the phone
  keeps its Undo, and Add fish already here on 511 works. After a whole move since the count the
  Undo goes through (the fish went with the group); a bag moved on to 611
  and taken back leaves the count's fish to come back in 511. Every
  refusal sentence about a count names a way out.
  `Replay::count_undo_elsewhere()` itself. Section 11: every History Undo
  that went through (a whole split, a whole bag, one row) is kept for the
  reloaded page (`flash`), a refusal is not; the History tab includes
  views/tabs.php, which shows it. Section 12: a count's Undo with a loss
  stamped 10 minutes ahead (a clock that went back) gives the step back
  from the fish now (2), its row written after that loss. Section 13 (fix
  round 7): a loss under a later count — History's and the tank screen's
  Undo of the loss are refused, nothing written, and the words name the
  count's Undo first, and a new Full recount only for a wrong number (fix
  round 8: the exact sentence); both give 4.
- **undo-whole-test.php** (0.46.37) — an Undo of several rows is whole
  or not at all. The refusal table: the phone's Undo of a bag and of a
  bag split over two tanks; the tank screen's Undo of a move, a split and
  a count; History's Undo of a desk check-in's RECEIVED row, of a bag's,
  of a split bag's, of each of a split's three rows, of a count and of a
  loss — each crossed with what can stand between the act and its Undo:
  nothing, a dead fish in the bag, a loss, a sale, a shipment, a whole
  move, a hand split, a count on the same group, a count on the split-off
  group, a further bag. Each cell is refused with the events exactly as
  before, or done whole: every row undone, no group below 0 inside, each
  group's fish moved by what the Undo takes back, each group that holds
  fish in its tank. Named cells must refuse (a split bag with a dead,
  lost, sold or shipped fish or a later hand split; a loss under a later
  count; a move after the group moved on). The three shapes of the review
  with their way out: undo the DOA row, the loss or the hand split first,
  then the whole bag goes. Fix round 7, two later things together: for
  the phone's Undo of a bag and of a split bag, and History's Undo of a
  check-in's, a bag's and a split bag's RECEIVED row, a loss, the bag's
  own dead row, a sale or a shipment with a later bag of the line, in both
  orders. Each is refused with "A fish of this group died, was lost, sold
  or shipped after these fish came in…" and nothing written (the phone's
  own Undo, which sends its dead row along, goes through whole). Then the
  way out: undo that row, then the arrival; the later bag's one fish is
  left, in its tank, and nothing else. A later bag alone and a loss
  before the arrival never block it. FUZZ-6's seed 54068 shape (5 in the
  group, then a bag of 4 with 3 dead) with and without a split. It prints
  one line per cell (R refused, D done) to compare with an older copy.
  The phone's refused Undo carries `keep_undo` (it keeps its button for
  the second press); one that can never go through does not.
  Fix round 8, another bag's own dead fish: for the phone's Undo of a bag
  and of a split bag, and History's Undo of a bag's, a split bag's and a
  desk check-in's RECEIVED row — (a) bag 2 with a dead fish: the Undo of
  bag 1 goes through, bag 2's 2 live fish stay in Tank 512, the line 3
  received, 1 dead; (b) bag 2 all dead: 0 left, the line 2 and 2;
  (c) both bags with a dead fish: the phone's own Undo goes through,
  History's Undo of the RECEIVED row alone is refused (bag 1's own dead
  row) and its way out leaves bag 2 whole; (d) a loss after them: refused;
  (e) bag 2's arrival undone but its dead row left: refused (the "fewer
  fish" words, and with a bag 3 after it the "took fish out" words);
  (f) a "dead on arrival" loss made by hand on the tank screen right after
  bag 2: refused. Then `Unpack::own_dead_arrival()` itself: a bag's and a
  check-in's dead row is paired with its arrival (notes and the bag's
  split rows between), the tank screen's is not (source qr / manual);
  another person, time, event_at, reason or a row between: not paired;
  a bag dated before another bag whose dead row sorts after it is not
  blocked while that bag stands.
- **unpack-bag-note-test.php** (0.46.37) — `Unpack::parse_bag_note()`
  reads a note with plain string functions; the old body with its three
  patterns is kept in the test as the reference, and both give the same
  answer for 45,472 notes: every shape `bag_note()` and
  `Replay::with_received()` write (with and without "did not come
  before"), odd spacing, keys too short or long, a last line break,
  other notes ("qt_start:", "checkin:", "undo of #…"), random notes and
  random bytes. No letter or digit outside ASCII in it (a PCRE library may
  read those by their Unicode class). The raw bytes of a note with every
  part; the new body holds no middle dot and no pattern but the UTF-8
  check.
- **qt-start-limits-test.php** (0.46.36) — decision 2 in one place: the
  desk's and the phone's scripts name QT_START_MAX_LATE (and the desk
  QT_START_MAX_AHEAD) once, equal to `Replay`'s, with no other number
  in their place.
- **front-desk-unpack.test.js** (0.46.36) — `js/front-desk-unpack.js`:
  `sizeFor()` against the server's fixture, the draft from a read, every
  read-back sentence (the size on a line, decision 6, all dead, "the bag
  held 5", a tank not there, more than ordered, a desk line, a fish not
  on the order, no Received date, seven tanks), the list's folds and
  filter, what Yes posts (the key kept across a retry, the once-per-order
  day), the speech errors in words, and the wiring: three alternatives, no
  countdown, Type a bag, a spoken "yes" never taken. 0.46.37: the
  read-back's `stored` equals what the server stored in every state of
  `fixtures/unpack-readback.json`; a line taken back reads as a first bag
  ("(the order said …)", decision 4 again); a later bag says "It goes in
  as …" at its group's size; the QT start day when it is not Received; Yes
  posts the read-back and a question draws it again from the order sent
  back; the phone follows the server's `firstBag` (a waiting line whose
  group still holds counted fish reads "Another bag" and "Its group
  already holds 1 fish …"); a split bag whose first tank gets 0 fish
  offers no Yes; a later bag's first line says what it measured ("1 fish
  · 6 in"), never "→ size …", and names the size only when it is the
  group's.
- **front-desk-unpack-screens.test.js** (0.46.37) — the Unpack screens
  mounted with a stand-in kit, taps through the page's own handlers: "the
  sample wrasses did not come" with three lines → "Which fish?" → the line
  picked opens Did not come and Yes posts `not_came` (it opened a bag
  sheet); a bag refused by the read-back check is drawn again with Yes
  ready at once (it stayed grey), and one tap sends it; the
  once-per-order question ticks Start QT late with the order's kept day
  while it is today or still to come (`whenDefaults()`); every bag
  undone: the question is asked again, the old answer is not sent (the
  phone forgets it once a bag is in).
- **unpack-late-test.php** (0.46.38.1) — the fish unpacked at the desk on
  the Received day (a Received number typed on every line, nothing checked
  in) and confirmed on the phone 4 days later: `Unpack::LATE_BAG_DAYS` is
  `Replay::QT_START_MAX_LATE` (14), 14 days allowed, 15 refused with "more
  than 14 days ago"; `late_note()` ("Received 12-14-26, 4 days ago", none
  for today / yesterday); the order listed, its screen (`earliest`,
  `lateNote`, `qtPending`), the desk's card; the same order confirmed on
  the phone (Start QT late on a day already over, a bag per tank, one line
  in two tanks, one dead, one typed 0) and checked in at the desk with the
  same tanks and QT start ends with the same groups (Received day, QT
  start, day number, Ready to ship suggestion, landed cost), lines, order
  header, dates of every arrival and loss, To do and tank cards and three
  exports, and the saved Start QT late forgotten in both; an all-dead
  first bag keeps the QT start for the next lines; unticked, the saved day
  is forgotten; a day still to come is kept as before; the answer refused
  for a day still to come or 15 days back, nothing written. Fails on
  0.46.38.
- **unpack-voice-test.php** (0.46.38.1) — `Unpack_Parser` with the owner's
  lead words (Confirmed received, Received, Confirm, Check in) in any
  capitals and with filler words; every way a speech engine writes a size
  (4", 4 inch, 4 inches, 4 in, four inch, 4-inch, 4 and a half inch, 4.5,
  4 1/2, 4-1/2, 4½); "6 in tank 522" and "6 inch" as before; "24 inch",
  "24"", "twenty four inch", "24 inches", "24-inch": never taken, the split
  reading offered (and the whole one only when a size holds it); 12 / 36 /
  99; 20 and 10 and a count said apart: a size question; within the chips:
  no split; the alternative with nothing to ask wins; "N in" before a
  place word ("2 in spa 521", QT, quarantine, system, bin, number, thank)
  is a tank, never inches, and "3 in six line wrasse" is 3 fish; Spa and
  QT name a tank as "tank" does, inside a split sentence too ("2 in spa
  521 and 1 in spa 522" = 2 + 1, never 0 + 0); a "the" / "of" between the
  size and the name ("a 4 in the six line wrasse" = 1 fish · 4 in, "24 in
  the purple firefish" asked). Fails on 0.46.38.
- **sci-name-test.php** (0.46.38.1) — the Sci name on "Correct the
  fish…", on the in-memory store (9a / 9b, leftovers: `stay_others()` and
  `Store::line_groups()` agree with what the server does for a split
  group; a split group of another fish corrected back keeps the line's
  own Sci name): a picked product with no species-list
  row brings the product's own name (it used to blank the line's), a
  picked species-list fish its name, worked out again by the server
  (never taken from the post); a name typed in the box is stored as typed
  (cleaned); a fish on no record leaves it empty and keeps the old name as
  `sci_sent_as` (the first time only, never lost), "Use it" stores it,
  "none" only hides the note; the same fish typed again changes nothing;
  Still unknown (??) as before; the phone and an older page keep the old
  rule with the product's name; the count "N sci names to look up" and
  the note on the order line and the Stays tab; data from before the
  update shows nothing; schema 1.10 and its gate; a split group corrected
  to another fish never writes its line's Sci name and has no box
  (`stay_sci()`); the name the list shows is the one stored — the
  product's own first, as the search shows it (`record_names()`); a long
  name cut by whole letters. Fails on 0.46.38.
- **checkin-words-test.php** (0.46.38.1) — the check-in's question, the
  button's title and the result say "lines of this order that were
  already checked in are skipped" / "(already checked in, or nothing
  received)" — never "already in a tank"; `Orders::no_live_groups()` and
  the result's "5 groups came in with no live fish (all dead on arrival),
  so they have no QT start." only when that is why fewer groups start QT;
  `Qt_Start::dosing_sentence()` "since 12-14-26" for fish received before
  today ("from today" on the day, for a day to come and for every caller
  that gives no day), the order page's panel on the fake store, and the
  phone's read-back and the desk's Arrival passing their day. Fails on
  0.46.38.
- **front-desk-unpack-late.test.js** (0.46.38.1) — `lateNote()` /
  `daysAgo()` / `addDays()` (the server's words); `whenDefaults()` /
  `whenChoices()` / `whenNotes()`: the order's own day first and chosen up
  to 14 days back, the saved Start QT late ticked (not when outside
  Received … +14), "This changes the order's Received date …"; the
  read-back's late line; the tank scanned (`bagDraft(read, line,
  pageTank)`, "the tank you scanned", a said tank wins); the split taps
  (`splitChoices()`, `applySplit()`, Yes waits); `nextStep()`; the screens
  mounted: the question, the list's late line, What you can say, the bag
  sheet's late line, what Yes posts (12-14 and 12-16), the tank page.
- **supplier-fill-test.php** (0.46.36) — an order checked in with an empty
  Supplier box, then saved with one: the groups (split-off ones too) that
  have none take it and the message says how many; a supplier a group had
  is kept; an order with no supplier and a second Save change nothing.
  0.46.37: a Save that goes first for Check in received fish, Tie or
  Correct the fish (`then`) carries the sentence into the reloaded page's
  green message, alone or after what Tie says; a plain Save carries
  nothing; the action refused after the Save: the sentence is not shown
  again (`follow_on_done()`).
- **courses-run-test.php** (0.46.39) — `Courses`: the run rules seeded in
  code (Metronidazole 2 days apart, 3 still holds, 5 in a run, a late dose
  red with one extra offered; the fluke treatment 6 apart, 7 still fine, 2
  in a run — found by its rate, never by name), switched off or changed in
  the option; the plan 14 Day CM gives (six metro: 5 needed, the 6th the
  planned extra) and 14 Day CF's fluke doses that do not fit (5 and 2
  apart: no run); the walk: on time, due, one day late, two days late
  (broken), late twice, a restart then late, a dose closer than the gap,
  the same day twice, days before the fence assumed, the first dose, the
  fluke treatment's days 5 to 8, the owner's 12-10 / 12-19 example, a group
  joining the water's rhythm — every date worked out by hand.
- **courses-random-test.php** (0.46.39) — 3,000 seeded dose histories:
  `Courses::run()` agrees with a plain day-by-day walk written in the
  test; gaps inside a run within the rule, a restart only past the slack,
  one next due day, the finish never before the last needed dose,
  duplicates and closer doses change nothing, one more day takes nothing
  back, a later last dose never shortens the shift; an assumed dose only
  before the assumption line and never closer than the gap before a real
  one; the first dose of water the group came into takes its last dose's
  place when its next dose still falls within the slack of that dose.
- **missed-timeline-test.php** (0.46.39) — `Store::logs_since()` and
  `Store::clock_events()` on a `$wpdb` double (one query each, on their
  keys) and their fake twins; `Missed::timeline()`: a move inside a
  building keeps the water, a move to another building or a slot's setup
  is new water, an undone move and a split change nothing.
- **missed-room-test.php** (0.46.39) — `Missed::room()` over the fake
  store, every date by hand: a whole 14 Day CM on time misses nothing; the
  copper start (held one day, three days, a reading at the level, a moved
  QT start, the fence, a group typed in late); a later copper step ended
  by a reading at the floor; one-day steps (a late entry closes one, a
  combo needs every part); metro late / broken / its first dose; the fluke
  treatment's day 7 and 8; two QT days in one water and fish added mid-run
  (round 5: the later one came into a running quarantine — not judged;
  the "for the day 2 group" words with two groups that came in together);
  a group moved mid-run; a temporary tank; the first day judged (a stored
  round-3 plan fence is not read), the typing day, the 30-day look-back, a
  group gone; the answer marker; the option and its plan log (round 4:
  the signature — a label in other letters, a note, the steps' order are
  the same schedule, a step on another day or a run rule changed is not;
  first seen "since ever", a change dated its day, undone the same day
  leaving nothing, a screen reading the past writing nothing, pruned to
  what an open group can reach, a water gone dropped once no open group
  stood in it; `Missed::note_plans()`; the Settings and temporary-tank
  saves that record before and after a change; the fences of round 3
  gone).
- **missed-water-random-test.php** (0.46.39) — 120 invented weeks of one
  water with 1–3 groups (every other week on one QT day; a later QT day is
  a group that came into a running quarantine, not judged), the shop dosing when a run asks and sometimes
  forgetting: one rhythm per water, never asked closer than the gap, the
  finish after every run's last needed dose, nothing held; "Count missed
  steps from today" pressed on a random day changes no walk, shift or
  step and adds no line; one red line per medication and kind (round 3);
  a broken run always has its line, also after "Not done" on the dose's
  last day (answered for the groups of its line).
- **missed-lines-test.php** (0.46.39, round 2; round 3 where its rules
  changed: a schedule save is no assumption line, a copper-start line and
  a run line are listed under the water the group is in now and name the
  water of their day, "log it now" writes there, one line per kind) —
  every fault of the first
  build as the owner would see it: a fence never heals a broken run (the
  button, a later bag, a retyped Received, a schedule save); a
  real dose wins over an assumed one (a late first fluke dose and any
  fence); a finished group still in the Spa 17 to 200 days on; the copper
  start judged in the water of its day (moved since, moved that day, the
  Clean Room first, "already had copper" ends the hold, held 45 days, "log
  it now" written there once); a run line belongs to the water of its day
  (moved from CQ, moved the day after a missed dose, "log it now" refused
  twice); the first dose of the water a group came into; one red line per
  medication, the last day and the broken run two lines; the owner's runs
  by hand (on time, 3 apart, 4 apart, the fluke treatment's day 6 / 7 / 9,
  a late first dose and the button, two groups a day apart). Its world
  (the fake store dating answers and events on its own clock, groups,
  moves and 14 Day CM's rows) is `missed-helpers.php`.
- **missed-alert-test.php** (0.46.39, round 2 second part) — the rules
  check's fault and the round-2 list: a later bag, a Received or QT start
  retyped to the same day never hide a broken run's line, a QT start moved
  by an answer is a new day 1 (`Missed::day_one_changed()`); the desk To
  do and the Dose sheet read the history once (the fake store's read
  counts against 0.46.38's); a temporary tank's copper-start answer checks
  before it writes; the copper-start answers taken 45 days after Received
  and saying how far, every other QT start still limited to 14 days; the
  new bath day on the red line and the grey block line (desk and phone);
  "QT not started" on the Board's card of a held group; the Board, Today
  and the strip naming the desk line's day; day 7 of the fluke treatment
  and "Pick 12-07-26."; no "no dose since" an assumed day; every answer of
  every kind of line (and Take back) pressed twice.
- **missed-invariants-test.php** (0.46.39, rounds 3 to 6) — Round 6: the
  `judged()` model rewritten from ROUND-6 G1 — a group is judged only when
  it stood in ONE water from its QT start to today (a temporary tank:
  'tank'; more than one water: 'moved') and did not come into a quarantine
  running there ('join': another group with an earlier QT start stood in
  that water the evening before its QT start, with fish, and its planned
  bath / move day — no shift, the schedule of that evening — is not
  before it; no copper read). J1–J3 for the three reasons; J2 also: a
  group not judged has 0.46.38's card and To do lines (the room read with
  the missed-steps code off), beside judged groups too; J5: with every QT
  start as it was yesterday, a group not judged never becomes judged
  again and a judged one stops only by its own move, and the Not checked
  list keeps a group while its quarantine runs; J6: a move between two
  tanks of one building (on a copy) changes no line, id, answer, shift,
  finish or count. Six worlds in ten are "plain": each building one batch
  (one QT start), moves only within a building (to the Clean Room from its
  planned day), 0.46.39 installed mid-run in some, Metronidazole's numbers
  or the finish tick changed in Settings now and then, a past order still
  in a building, the next batch after the first one's planned days. The
  hand cases about a group moved between the Spas say "not judged, listed,
  as 0.46.38" (`apart_on()` in missed-helpers.php), each with a variant in
  one building that keeps what it checked. Round 5: a
  `judged()` model written from the brief (a group is judged only when it
  has a QT start, is no past order, stood in no temporary tank from its
  QT start to today and came into no quarantine already running — one
  whose quarantine runs there: its QT start before, its bath / move day
  not passed, its copper in) and J1
  (no line, hold, shift, finish or steps for a
  group that is not judged; no line of a tank), J2 (every judged group
  reads the same with the other groups' stays taken out; the tank's To do
  block is the one built with the missed-steps code off), J3 (the Not
  checked list holds exactly the groups in or back from a tank, or come
  into a running quarantine, still in quarantine) and J4 (a past order has
  no line); I1–I12 below check the judged groups (the one exemption: a
  group that went into a tank leaves the lines that named only it). I12:
  a one-day line is about a step the To do of its water showed on its day.
  Some worlds change a building's schedule before a morning's To do and to
  another that evening (I11, ROUND-6D D6.3: a finish day seen on a
  morning stays every later morning through every change made on a later
  day; a group first seen finished on the morning of its finish day whose
  building's schedule — or a medication's numbers, or the finish tick —
  changed after that read and stayed changed at the day's end is read
  again the next morning, on the schedule the day ended on, as 0.46.38;
  seeds 870436, 52912; a known limit, ROUND-6E R7 amended: when the
  building's schedule — its steps, a medication's numbers set to other
  numbers, or the finish tick — was changed two times or more after the
  finish day (changes are counted, not days: a change and back the same
  day is two; made before the morning read that first shows the move),
  the day may move ONE day later, once, and then stays, with no line and
  no hold; a move back, two days or a second move is a break: seed
  992558, and two changes on one later day (as 0.46.38 there);
  the run counts the worlds where that happened). Three worlds in four have judged groups only (no temporary tank; a
  building's groups come in on one day; no group moves into a building
  another stands in); the run says how many. The tank
  cases of rounds 3 and 4 (A10, A26–A29) now say "not judged, as
  0.46.38". Part A: the seven
  faults of round 2 worked by hand (a template saved unchanged heals a
  broken run or ends a hold; one group's "Not done" hides another's break;
  two held lines with one id; "the water already had copper" lost on a
  move; a missed step lost on a move; "copper went in on this day" written
  in another water). Part A2: what the checks of round 3 found, by hand —
  a hold judged on the schedule of its QT start day's water (Spa 600 on
  Trifecta), a run's red line kept when the group moves into water with
  no such run (14 Day CF, CQ) and a run on time never red there, a
  temporary tank's missed copper tests kept after the group leaves it,
  missed steps kept on their own water's shift after a move, done is done
  (a group finished on CQ, or on Trifecta — its last step's day —, moved
  into 14 Day CM: nothing listed, no dose asked), the steps of the bath
  and move day itself, a held group in water dosed for others still held
  past its bath day with the template saved. Part A3 (round 4, the dates
  worked on paper in the comments): a finished group whose first
  building's schedule changes, with a move and without (R3Z, seed 30274);
  a run line kept when the building's schedule changes to one with no
  such run (seed 32536), its words; a run the new schedule has read from
  the change day on, nothing red before it; a QT start judged on its
  day's schedule, a group starting after the change on the new one; a
  held group through a change; a Save unchanged, a rename, a change
  undone the same day (a page read between or not) change no walk,
  shift, hold or finish (round 6: the day keeps the other schedule in the
  plan log, so that day's one-day steps are those both asked); three
  days on another schedule and back; a finished group not reopened (seed
  30013); its Clean Room day in any water; a temporary tank's run line
  carried out of the tank (into CF, CQ, Trifecta, CM) and a Spa's into
  the tank (each schedule); a group that finished its runs in a Spa moved
  into an undosed tank (no line for the tank's days before it came, its
  Clean Room day and fluke run its own); a tank newcomer while the tank's
  run is on time; the words (A30: groups at different doses, the true
  reason a dose is not on its planned day, never "before these fish came
  into this water" for a day they stood there); A31 (round 6, pass C): a
  building's schedule changed before the To do was drawn and back (or on)
  that evening — nothing the To do of that day did not show is listed (no
  "No copper reading" under 14 Day CF when the To do was Trifecta's), the
  Clean Room day as before (on to CQ that evening: CQ's, the schedule the
  day ended on — ROUND-6D); A32: the finish tick switched while a run is
  broken keeps the run's number and lines (driver seed 651910); A33: one
  run line for groups at different doses names them in the order they
  were entered, the same words after a move between two tanks of one
  building but for the tank named; A34: a Metronidazole dose due on a day
  whose To do was drawn on 14 Day CF (changed that morning, or the
  evening before, and back that evening) is not red the next morning;
  the same dose not given under the building's own schedule is, and so
  is one due the day the run was switched off in Settings and on again
  (the To do lists the schedule's own step) (I1
  leaves out a run whose due days all had such a schedule, from the
  schedules the test itself made); A36 (ROUND-6D D6, the dates on paper
  in the comments): a day with more than one schedule — an afternoon
  flip, three changes before the To do, one 6:30 AM change on the move
  day, the finish tick switched off before the To do and the schedule
  changed that evening (FUZZ-5 seed 52912's shape) — reads the schedule
  the day ended on: the Clean Room day, the To do, the card, the Fish
  groups tab and Today as 0.46.38, nothing past due early, nothing listed
  or held; the same with the day's copper test not done (every schedule
  of the day asked it): listed; 14 Day CF changed to 14 Day CM (it has a
  Metronidazole run) on CF's move day, at 7 PM or at 6:30 AM: CM's day
  16, no new run started; CQ changed to 14 Day CM on CQ's day 15 (with
  or without 14 Day CF that morning; CM's Metronidazole days are all
  gone): CM's day 16, no run started; 14 Day CF changed to CQ on CF's
  move day and back to CF (or to Xtra 14 Day CF) the next day: the move
  was due on CF's move day, as 0.46.38, nothing asked again; 14 Day CM
  to Trifecta on the evening of a missed Metronidazole dose, back to CM
  after its Metronidazole days, then the finish tick off: nothing listed
  (driver seed 946061); moved to the Clean Room at noon of its
  move day and the schedule changed that evening: nothing listed or
  asked; a change on a later day: the Clean Room day stays (done is
  done); A35
  (seed 941570): Metronidazole's numbers changed on the last day of a
  missed dose — the run in progress follows the numbers saved (its five
  doses make it done, no line), so I1 lets a run line of a medication
  whose numbers changed since the day before go.
  Part B:
  32 seeded worlds × 24 mornings — Spa 500 and Spa 600 each on 14 Day CM,
  14 Day CF, CQ or Trifecta, changed for real now and then (for good,
  back the same day with a page read between or not, back three days
  later) and templates edited (Metronidazole taken out or added, the
  first copper taken out), the temporary tank 901 on any schedule, more
  moves in some — groups come into Spa 500, Spa 600 or the tank (some
  typed in late, some with no copper on their first day), the To do done
  with steps left out, moves between the waters, into and out of the tank
  both ways and to the Clean Room; every morning the invariants: I1 every
  broken / red last-day run not answered in exactly one line of its kind,
  and a red run line not answered still listed the next morning however
  the group moved and whatever schedule changed; I2 unique ids (and the
  desk, the phone and the room read show the same ids); I3 every line has
  an answer that is accepted (tried on a copy of the store), an accepted
  answer closes or changes its line, the same press again is refused and
  writes nothing; I4 every row an answer writes is in a water its group
  stood in that day; I5 a held group in one line every day until an
  answer, never held again after it; I6 a template saved unchanged, a
  building's schedule changed and back, a bag, Received or the QT start
  retyped to the same day change no line, walk, shift, hold, finish day or
  step (the button no walk), and switching the finish tick changes no dose
  of the run a walk is in (counted, or taken as given before the install
  day); I7 an unanswered one-day line stays listed
  (only the button excuses it); I8 nothing missed, nothing listed; I9 a
  group not held yesterday is not held today unless its QT start (or its
  tank's first day) is new; I10 a line names a group only for a day it
  stood in the water the line is about (a run's: water whose schedule
  then had that run, as the test itself logged the schedules), on or after
  its QT start; I11 a finished group keeps its Clean Room day and no new
  line names it (one move one day later, the known limit above; that move
  is a fault only when a red line or a hold appears with it — first listed
  on the morning the move is first seen, or later — and a line already
  listed before that morning does not count: ROUND-6E R13). An open
  red line of a run stays listed through any number of schedule changes
  (I1-stays; ROUND-6E R11, seed 999866: the water back on the run's
  schedule on the group's finish day). The exemptions kept, and why: a late dose an answer
  logged re-reads the run (real doses are the record); the temporary
  tank's own clock (its first day moved by an answer) for I5 / I9. Some
  answers and presses are kept for real, so the worlds go on from them.
  About 20 seconds; FH_INV_WORLDS=400 FH_INV_FROM=1001 runs more by hand.
  FH_INV_HOT=1 (by hand only; CI leaves it off, so its time is the same)
  makes the worlds change schedules much more often — a real change on
  45 % of the days of every world that is not a perfect one, a
  medication's numbers or the finish tick on 12 % of the days of the
  plain ones — the worlds where the I11 and I1-stays limits are reached:
  `FH_INV_HOT=1 FH_INV_WORLDS=500 FH_INV_FROM=650001 php
  includes/sections/clean-room/tests/missed-invariants-test.php` (other
  worlds than without it for the same seeds; about half a second a world,
  as without it: 100 worlds from 650001 in 53 s, 20 plain ones in 11 s).
  **Known high-change breaks** (accepted by the project manager as known
  limits of 0.46.39, ROUND-6E R14; no code change): with FH_INV_HOT=1,
  seed 914149 fails I12 — a batch that came in beside a held batch in
  Building 500, the hold answered with a QT start day ("QT starts
  12-21-26" on 12-22): from 12-23 "Building 500 · Formalin was due
  12-21-26 and is not logged." names it, a step of a day whose To do never
  asked it of that batch; seed 1401055 fails I12 — a Save of a
  medication's numbers in Settings (and the finish tick) while a group
  that had reached its move day was still in the Spa: its move day is read
  again and from 12-23 "Building 600 · No copper reading on 12-20-26."
  names it, a step never asked. In both worlds either answer, "Not done"
  or "It was done on … — log it now", on the first day the line is listed
  or one or three days later, takes the line away and changes nothing
  else: no other line, no hold, no bath, move or Clean Room day (checked
  in each seed's own world). Every plain world passes, and CI runs the
  plain ones.
- **missed-cases7-test.php** (0.46.39.1) — by hand. S1: a group typed two
  days after its batch, dated to the batch's QT start, is checked with it
  (every step logged: nothing red, nobody listed; a copper test missed
  after it was typed: one red line naming all three; one missed before it
  was typed: one red line naming the two typed then); with a hold (no
  copper: one hold line for both; copper on the QT start day: not held);
  the owner's shape (fish order TEST-A typed 12-16 with QT start 12-16,
  TEST-B typed 12-18 dated 12-16 into the same building: both checked, no
  Not checked line). S2 stays as missed-cases6 C2 (dated back further than
  the running batch), C3 (QT start after it) and C4 (typed the same day)
  hold it. N: 45 groups of one fish order put in later, dated back: 45
  entries in room()'s `not_checked`, ONE line naming the batch already
  there and its QT start, the fish behind it by name; the desk's HTML
  (closed details, escaped words) and the phone's `not_checked`. N2: the
  lines from entries, pure. missed-phone.test.js section 6 prints the
  phone's block (a closed details, text only, the old text key alone as
  before).
- **missed-cases6-test.php** (0.46.39, round 6) — one batch, one Spa
  building, by hand: crjoin and closejoin (a group moved into Building 500,
  two groups checked in there beside it: listed as come into a running
  quarantine, and still listed after the first one goes to the Clean Room
  or loses its fish — no line, no shift); latejoin (beside a group running
  late, past its planned day: judged, its lines true); heldjoin (beside a
  held group: listed, until an answer moves the held group's QT start to
  the newcomer's day); leftchange (a group moved to Building 600, Building
  500 changed that afternoon: listed, its bath day and card as 0.46.38, no
  "Clean Room move was due"); a judged group moved to the other Spa with
  two lines open (the lines stay for the group still judged, as in the
  world without the move); a batch of three with a schedule change mid-run
  (all judged, the rules as before); the finish tick switched off and on
  after the install day keeps a dose taken as given before it (seed
  602755); two groups at different doses of one run in one line: the words
  are the first-entered group's with and without a move between two tanks
  of the building (seed 600055); a group put in later and dated back (the
  batch already there stays checked, its red line stays; the new group is
  listed "put in on … (dated …)"); a group typed before its own QT start
  (Start QT late three ways: listed as come into the batch typed in
  between, no red line); two batches typed the same day (their QT starts
  decide); a run that began when the building was switched onto 14 Day CM
  and never had a dose (evening / morning, one day, three days with both
  answers: the move day as 0.46.38; one dose given: as before; the only
  dose given on the day it was switched back, in the afternoon or
  evening: a run with a dose — the hour of the switch is not read; "log
  it now" on or after the move day: the dose logged, nothing red, the
  move day stays; the water switched on to 14 Day CF and Trifecta and back
  onto 14 Day CM on the day the group reached its bath and move day, in
  the evening or at 7 AM: the broken line stays listed every day until
  answered, "Building 600 asks nothing more of this run.", both answers on
  that day and two days later move nothing, ROUND-6E R11); G, a known limit pinned as it is (H1 / H2: a schedule
  changed on the finish day and on the next two days — the "move was due"
  date one day later than 0.46.38 in H1, nothing red, nothing held; the
  stored plan log and rows the same in H1 and H2); H, the finish tick
  switched off after the building came back onto 14 Day CM after its
  Metronidazole days (a dose logged meanwhile): no Metronidazole walk
  before or after the switch (I6, hot invariants seed 911561); I, a dose
  typed in on or after the bath and move day ("log it now" on that day,
  the next, three days later: finished on its day, nothing red after —
  also with the building left on 14 Day CM, whose run the To do walks;
  on the day before: read as before; "Not done": nothing moves — hot
  seeds 912949, 915452, 1112820); the Not checked heading.
- **missed-cases5-test.php** (0.46.39, round 5) — the cases worked by hand,
  dates on paper in the comments. A: a group moved into the temporary tank
  leaves the run line it shared (the line stays for the other group), has
  no hold, shift, finish or steps, is named in the Not checked line ("in
  TEMP 1 · 901 · Hospital since …", then "back in Building 500, was in
  TEMP 1") until its 0.46.38 bath day, on the desk and under its own key
  on the phone, never counted; the tank's To do block equals the one
  built with the missed-steps code off on every day; a tank with no
  copper ever: no line, nobody held. B: a past order on day 20 of 16 at
  the install day: nothing, its 0.46.38 past-due line kept (day 10: judged
  from the log); RF — a run done before Settings changed its numbers stays
  done with its doses, shift and bath day; the reason a bath day moved
  ("began on" vs "a dose was late"); day one (a group whose QT starts in a
  water whose quarantine already runs is not judged and is on the Not
  checked list; the Clean Room is no such water); the install-day plan kept for a past order while it is
  open (B6); "log it now" on day one never later than "Not done" (M1); a
  change day's step that
  the morning's schedule never asked is not red, one both asked is; the
  finish tick off and on (finished on its day, the line kept); done after
  a move between the Spas; TB — a hold's answer taken back never makes the
  feeding-only days red; B1 read whole — a group checked in beside one
  still held, a batch that finished (moved out that day, later, or still
  there), a running quarantine, a QT start set later; finished on a
  morning the finish tick was switched off, moved or the schedule
  changed that evening (the schedule the day ended on finishes it that
  day too) or neither; a change undone the same day keeps the other
  schedule in the log only for that day's one-day steps; RF off and on again with other numbers (a kept
  run done stays done); the take back of a hold's "log it now" (the copper
  entry stays, and it says so); the shift's reason when the dose asked now
  is behind; the closed groups read newest first. C: a custom schedule with Metronidazole every
  3 days asked day by day; a plan-log entry written by a save while a
  screen was working is kept. D (round-5 checks): a move day judged in the
  morning's water (a reading taken there; the new water's first dose not
  red the next morning), a change on the evening of day 1 or of the bath
  day never red.
- **missed-facts-test.php** (0.46.39, round 3) — the cases worked by hand:
  metro on time, 3 apart, 4 apart; the fluke treatment's day 6, 7, 9; a
  held group answered each way; the install day with no dose before it
  and with one; a group typed in three days late (the red line, "log it
  now" written on its day); the template and a building's schedule saved
  unchanged on a broken run and on a held group (made for real, recorded
  as Settings records them); a schedule that really changed (round 4: a
  day already gone keeps the schedule it had — the new schedule's run
  begins on its first dose day after the change, nothing red); a held group moved
  twice, answered "the water already had copper", moved again; "QT starts
  today" with no copper; a hold of 20 days ended by "log it now" (its
  words, what is listed); two groups held from one day, one moved; a QT
  start older than the log; a held group is never "Clean Room move due"
  (Board, Fish groups tab); group A's "Not done" and group B's break; the
  broken line's answer naming the dose missed; the run's last dose late;
  a copper step with a reading at its level; a copper test missed in one
  Spa and the group moved; a finished group moved into the other Spa.
- **todo-missed-golden-test.php** (0.46.39) — four invented rooms with
  every step on its day, read on 21 days each: every tank and the day's
  list as `fixtures/todo-missed-golden.json` (WRITTEN BY THE 0.46.38.1
  CODE: this file run inside a copy of 0.46.38.1, with that copy's own
  `fake-store.php`, and `FH_GOLDEN_WRITE=<path>`; 0.46.38.1 only adds its
  order line's five fields to every occupant, and the same run inside a
  copy of 0.46.38 gives the earlier file byte for byte),
  the new 'missed' place empty; the desk's To do page the same with and
  without the missed reads; with a miss, the red box first, read only.
  Since the runs drive what is due: also what the Dose sheet finds due;
  every room reads exactly as 0.46.38 (round 5: in the two rooms with two
  QT days in one water the later group came into a running quarantine and
  is not judged, so their treatment-run lines are 0.46.38's too).
- **missed-agree-test.php** (0.46.39) — the runs drive what is due today
  and every screen agrees: the desk's list, the phone's list, a tank's
  phone screen, the Dose sheet and the Board's card, on time (the
  schedule's own days and words), one day late (the rest one day later,
  the planned extra, the offered extra, the bath and the copper test,
  ACTION NEEDED's planned day from the room and without it, the Ready to
  ship day unchanged), two days late (a new run), the fluke treatment's
  day 7 and day 8, no copper on the QT start day (fed only), two QT days
  in one water (round 5: the later one came into a running quarantine —
  every screen as 0.46.38).
- **missed-answer-test.php** (0.46.39) — `Missed::answer()` and the desk's
  act `todo_missed`: "log it now" writes the real row on its day (a
  reading, a dose " · logged late …", a tick) and the run and the Dose
  sheet read it; "Done late" (a dose only with that day's dose logged),
  "Not done" (a reason of 3–200 letters), "Take back" (open again, never
  twice), "No extra dose"; a line no longer open, a stale page (its
  fingerprint), an answer not offered, someone without the right or the
  nonce: refused, nothing written; the copper start: QT starts today / on
  a past day (the copper logged that day first, an amount then needed) /
  later, "log it now" (the QT start stays), "the water already had
  copper" (round 3: each of these but "later" also writes the note that
  the QT started — the record that ends the hold); past 14 days after Received Qt_Start refuses in its own words
  before anything is written; History's Undo brings the alert back;
  History's words carry no marker; the 0.46.38 desk lines on the moved
  day 1; the red box's forms (native date boxes held to their days).
- **missed-desk.test.js** (0.46.39) — `missedFields()`: what a red-box
  answer posts, only the fields its form has; the page uses it.
- **missed-phone-test.php** (0.46.39) — what the phone is handed
  (`Front_Desk::todo_screen()` → `Missed::screen()`): the desk's title,
  lead, lines, ids, fingerprints and answers word for word, the units;
  none of the room's working; the red strip of a tank whose water has an
  open line (`Missed::strip_text()`), none on a Clean Room tank; the act
  `missed` (`Front_Desk::perform()`) writes through `Missed::answer()`
  (a note row, source qr), refuses a line no longer open / a stale page /
  a short reason, Take back, "log it now" as a real dose on its day; a
  day with nothing missed: no new key anywhere.
- **missed-phone.test.js** (0.46.39) — js/front-desk.js on the stand-in
  DOM: `missedHeadline()` / `missedPost()`; the red box first on the
  day's list (role alert, named by its title), " · 2 missed" after the
  count, Take back; an answer's boxes open in place (a native date box
  held to its days, labels, one open at a time, what was typed kept),
  nothing sent while something is missing; the tank strip opens the list;
  nothing missed: the screens as before.
- **missed-board-test.php** (0.46.39) — one name for one thing
  (`Missed::short_parts()`: the medication, "copper reading", "QT not
  started", the step's label, with its days) on the Board line, the phone
  strip and Today; the Board (views/board.php drawn here): the red line
  in Building 500's header linked to `#fh-missed`, only there; the chip
  "2 missed" right after the To do chip (`Admin::summary_counts()`, the
  Shop App's `App_Board::counts()` opening the day's list); a temporary
  quarantine tank's card; the Today line (`Missed::today_line()`: key,
  group, tone, link, words, at most 160 characters with "… and N more",
  `with_today_line()`), the To do line's detail "2 missed" and tone bad;
  nothing missed: the Board's HTML, the summary and the Today line byte
  for byte as without the missed reads; the red kept under the dark
  admin look.
- **missed-settings-test.php** (0.46.39) — `Missed::rule_from_form()`
  (every box checked, refusals in words, empty = no run) and
  `with_rule()` (the seed stored as nothing, "off" for a seeded
  medication); Medications → Edit → "Treatment run" through
  `Medications_Admin::request()`: stored in the missed option only, the
  medication list stored exactly as before (class-medications.php is
  0.46.38's, sha1 checked), a form without the block keeps the rule, a
  refusal stores nothing, the Settings right; the alerts follow the
  numbers (holds 3 days → last day; 2 → broken; a run of 4; no run → a
  one-day step); `Settings::missed_request()`: the finish tick (the
  shift 1 → 0 → 1) and "Count missed steps from today" (a run dose that
  still holds today stays), nonce, right, unknown op;
  `Missed::template_sentences()` (14 Day CM: the 6th a planned extra; 14
  Day CF: its days followed as they are; a run of 4; no run);
  `Settings::fence_words()`; views/settings-missed.php and the run block
  of views/medication-form.php drawn (labels, values, tick boxes, none on
  "Add a medication").
- **missed-past-due-test.php** (0.46.39) — `Past_Due::reasons()` with
  the move moved (`$moved`: shift, why): the case `finish_after_ready` and
  its words; not when the move stays on or before the Ready to ship day,
  not when the schedule alone put it after (0.46.38's answer), not once
  that day has passed (the older cases say it), not in the Clean Room; the
  suggested day when none is set; the room (a broken metro run: move 12-22,
  Ready to ship 12-20 unchanged) and `annotate_from_store()` agree; a
  changed Ready to ship day ends it; on time: nothing.
- **todo-reading-fold-test.php** (0.46.39.1) — the owner's schedule
  (Copper test, Day 2, Every 4, Until 15), every day built from today. Test
  days 2, 6, 10, 14 (also with today's reading, the line ticked by it):
  the reading row open, no fold. Days 1, 3, 4, 5, 7, 9, 11, 13, 15: one
  closed details, summary "Log a copper reading", the same form (id, last
  reading) and "No copper test is due today.". Day 7 with the day 6 test
  missed (a red copper line) and day 3 with no copper on the QT start day
  (the hold): open. Day 1 with the copper not dosed yet ("Copper Power
  to 2.0" says "test first"): open; dosed: folded.
  `Admin_Temp::reading_owed()` case by case (chip, hold, each copper line
  kind, another water's line, a temporary tank's "s<setup id>", an open
  dose to a level saying "test first" / "test again", the same line done
  or already read today). A reading logged from the folded row: the answer beside
  it and the details open on that load, closed again on the next.

- **reading-once-test.php** (0.46.40) — a reading typed on tank 512, then
  a dose for the whole building from the desk, from another tank's Dose
  sheet, from the reading's own tank when another tank has a later one, and
  with nothing to add: one reading in the log, every tank of the
  building still ticked. Fails on 0.46.39.1.

- **shelf-test.php** (0.46.40) — `Shelf` on rows built by hand (the count
  at 15:00 UTC on 12-18-26, row 100 the last one then): each reading and
  dose path's row, the 10-minute rule at 600 and 601 seconds, 24 then 2.4,
  rows entered before / after and stamped before / after the count, tick and
  logged amount in both orders, a line of three, the level at, above and
  below, "ordered", the one line, every press with what it refuses, a unit
  changed in Settings (also mg to g after the count, with a need), a dose
  with no amount taken off by hand, a new box size in the list, junk in the
  option.

- **shelf-need-test.php** (0.46.40) — `Shelf_Need` on the owner's schedule
  (days 1, 2, 3, 6, 7, 14, 15; two waters; two batches in one water;
  Metronidazole with days done, a missed day that moved the run, two waters
  of different gallons, a planned extra, a temporary tank, Trifecta's "then
  the combo") and on 15 seeded random rooms: each is also WALKED on the real
  `Store` stand-in, every morning's open lines counted from the words of the
  line and logged. The need told on EVERY morning, also past the schedule's
  last day, must be the sum of what is asked from there on; and one group of
  each kind must give what every group on its own gives, with fish lost and
  counted again.

- **shelf-dose-line-test.php** (0.46.40) — the amount box on the desk page;
  Log dose against the phone's Dose sheet: the same row and, on five days,
  the same room, missed steps, Board, tank screens and History; Done with
  the box unchanged: the row it always wrote; the question at 1.5 times,
  just above it, at a third, against the unrounded suggestion; several
  medications (all or none, also when the database refuses the second);
  every way a page can be out of date; what is refused.

- **shelf-screens-test.php** (0.46.40) — nothing before the first count
  (only the option is read); every real write path; the amount of a tick kept
  while the gallons change, before and after the press; "then the combo",
  taken off by hand day after day (also from an older page) and counted
  before its amount is logged (also in the evening, when it is the next day
  in UTC, and in a slot set up again that day); one medication of a line
  counted again; what comes in after the count went below 0;
  the option never autoloaded; markup in a name; a
  test typed again over midnight; what 100000 typed into each box of the
  panel answers; every read that is a query, on three screens; the panel's
  words; the reminder on the desk, Today and
  the phone; and six days of work played twice, with four things counted and
  with none: every row, answer and screen the same.

- **schedule-rule-test.php** (0.46.41) — "the first Wednesday after QT
  start" and "6 days after": seven QT start days, 46,000 QT starts against
  PHP's own calendar (three time zones, a leap day, year ends, clock
  changes), chains, the stored shape and the day numbers 0.46.40 reads of
  it, damaged rules, the words, and every refusal of the editor's rows.
- **schedule-rule-room-test.php** (0.46.41) — the same in the whole room:
  each start day in both Spa buildings, the first dose on its day, 1, 2, 3,
  6 and 9 days late or not at all, two batches, fish waiting for their QT
  start, the shelf's need; "day 8 / day 14" changed to the rule with the
  same days (every screen byte for byte the same, in random rooms too) and
  with others: the bath that moves, a change on the very day of the dose.
  The bath day by a rule (who came into a running quarantine, a past
  order), a rule put in and taken out against its own day numbers — also
  when the two doses are no run for that QT start —, and two batches of
  which only one has a run on its days. A temporary tank by its own
  treatment start: the shelf's need, a past order, a group's own read.
- **schedule-rule-change-test.php** (0.46.41) — the rule saved once doses
  were given, the numbers the README names: between the two doses the bath
  moves, from the day after the second it stays; a batch that is not
  checked for missed steps is asked the second dose too soon or never; two
  batches in one building a week apart.
- **schedule-rule-screens-test.php** (0.46.41) — the editor as drawn posts
  back what it was drawn from, the line before Save, the right and the
  nonce, what a save says, a temporary tank's copy, moves by hand, its log.
- **schedule-rule-editor.test.js** (0.46.41) — the whole of
  `clean-room-admin.js` on a stand-in page and jQuery, events going from
  the box up to the page as in a browser: one step set to a weekday asks
  for the line, Until keeps its stretch, Save answers by its button.
  `schedule-rule-helpers.php` lives the random rooms; it calls only what
  0.46.40 has too, so the same rooms can be lived on that version.
- **shelf.test.js** (0.46.40) — the phone's part on the stand-in DOM and the
  desk's `amountFields()`, `amountChanged()`, `shelfFields()`.
  `shelf-helpers.php` holds what the shelf's PHP tests share.

- **todo-dose-test.php** (0.46.38) — the desk's To do and a medication
  dosed to a level, numbers worked out by hand on 205 and 100 gallons:
  "test first: each 0.1 below 2.00 takes 14.2 ml for 205 gal" (6.9 ml on
  100), "now 1.76 → 2.00: add 34 ml for 205 gal", the fixture's 16.6 ml,
  "at 2.00 or above, nothing to add" (also exactly at it), a done line
  "dosed 34 ml at 09:14" — and the line's amount compared with
  `Dose::sheet_data()` / `defaults()` / `plan()` for the same water, not
  each with a constant; yesterday's reading is not today's, two today:
  the latest; a dose of another medication, or of copper before the
  reading, does not count; no gallons, no rate, retired, per gallon and
  typed: no words (the per-gallon line is 0.46.37's to the letter); the
  fixture's rounding edges (0.83 ml, 283.7 ml). The reading box: a
  schedule naming copper on another day, an empty quarantine system, a
  Clean Room system (no; a reading 13 days ago yes, 15 no), a temporary
  tank's own; logging through `Admin_Temp::request()`: on the building,
  source manual, the phone's row but for where and how; 0 is a reading;
  "2,4", "abc", "", 100 and -1 refused with the phone's words; a wrong
  nonce, a user without the capability, a building not there, the
  temporary tanks' building, a rack tank named as temporary. Log this
  dose: row for row the phone's Dose sheet Save, a posted amount ignored,
  the step ticked and the done line's words, pressed again (the phone's
  refusal), from a page that knew of the dose, a phone dose after the
  page was drawn, no reading today, at or above, a step not due, a
  temporary tank's 10 gallons. The phone: act_copper / act_dose run the
  shared methods, the desk acts are no phone acts, the phone's To do
  carries no desk words. Round 2: Log this dose with the same numbers
  goes through; a reading logged after the page was drawn (14.2 ml, the
  sentence with its time, reload, the page drawn again, pressed again:
  logged 14.2 ml), changed gallons (29.9 ml), a changed rate (29.5 ml),
  the schedule edited (Copper Power to 2.2: 62.4 ml), a post without
  what the line showed or with one part missing, other numbers posted:
  refused, nothing written; the button carries `shown_fields()`. Done
  lines: ticked with no dose ("ticked done at …, no dose logged", no step
  key, no "test first", also after a reading), a newer reading after a
  dose, a dose and a tick. The answer across the reload: kept with its
  place (`flash_at()`), green or not; a refusal that does not reload
  keeps nothing; the tab drawn: beside the block (alert / status) and
  once at the top, gone on the next draw; a notice with no place only at
  the top.
- **qt-pending-test.php** (0.46.38) — the fish order's Save and Start QT
  late: the helpers (`pending_day()`, `keep_pending()`,
  `forget_pending()`; stored not autoloaded; an order that is gone is
  dropped at a write; a day long over is kept and read); Save ticked
  with a day the check-in takes → kept, said, and the page drawn again
  is ticked on that day; a Save without the fields changes nothing; a day
  before Received, more than 14 days after it, no day, a Received date
  moved past the day → not kept with the check-in's words, an older one
  forgotten, the rest saved; unticked → forgotten and drawn as before;
  the check-in with the page's day (or the tick taken off) forgets it, a
  refused check-in keeps it; Delete forgets it; the page's wiring.
  Round 2: "QT starts" for today and a past day; `qt_late_note` (the
  not-kept sentence apart; none when kept); two windows (drawn before
  the other kept a day, or with another day: nothing forgotten,
  "changed", the sentence, reload, kept for the reloaded page as a
  warning; drawn with the day kept: forgotten; with a day forgotten
  since: nothing to say; a ticked Save sets its own day; no drawn day:
  as before); the tick carries `data-pending`; the date box names a form
  that is not on the page.
- **qt-pending.test.js** (0.46.38) — `qtLatePost()` (nothing without the
  control; ticked / unticked), `qtLateAfterSave()` (after kept leaving
  does not ask, a day changed afterwards asks; after not kept it asks;
  after forgotten it does not; a day typed while the Save was on its way
  still asks; an answer without it changes nothing), `qtLateTyped()` as
  the 0.46.37 rule, the QT start card's fields keep theirs. Round 2: the
  drawn day posted (`qt_late_drawn`, from the tick's `dataset.pending`)
  and moved by the answer (kept / forgotten / not kept / changed — no
  leave question then); `qtLateSaid()` takes the warning apart from
  "Fish order saved." (also from a lasting notice); the page shows it in
  the error style with role alert; the date box's form attribute names
  no form, its min / max still set, Check in's own check kept.
- **todo-dose.test.js** (0.46.38, round 2) — `doseFields()` (the place,
  the step, `seen` and the four `shown_*`; no amount of its own; empty
  when the button has none) and `answerReloads()` (a refusal that says
  reload, as a failed request or a body; any other does not); the page
  posts them and shows the answer beside the block.
- **qt-start-order-day-test.php** (0.46.37) — the day QT starts chosen
  for a whole fish order is kept (`Qt_Start::ORDER_DAYS_OPTION`): the
  phone's Start QT late, then "Start QT today" for the only waiting
  group, then more bags — they start on the order's day, the screen shows
  it, the answer says it, a read-back naming it is what is stored (until
  0.46.37 they started on Received with no word); the day is read while
  it is today or still to come — a bag put in on the chosen day itself
  starts on it, also when one group's Start QT today left no two groups
  sharing it — and dropped from the day after; the QT start card sets
  and "Same as Received" forgets it; the phone's answer without Start QT
  late keeps nothing; the desk's tick keeps it, pre-ticks the next
  check-in and a phone bag starts on it; the tick shown and left
  unticked (`qt_late_shown`) forgets it, a page from before keeps it.
- **words-0-46-37-test.php** (0.46.37) — the words a test run found
  unclear: "Received … was 1 day ago"; the check-in answer counts groups
  as groups in both places; "2 lines to go" / "1 line to go"; a short
  line: "2 of 4 in — 2 still to come", "1 line short", and the order
  received without "That was the last line"; the QT start card's button
  ("Start QT late" only for fish that came in today, "Change QT start"
  once in QT); a refused change: the reason first, then "12 groups not
  changed."; `Costing::money()` with "$" and the Fish groups list's cost;
  the Fish groups Edit's QT start limits and hint.
- **cost-money-test.php** (0.46.35) — the Cost box of a fish order's
  line reads as money: `Costing::dollars()` and `Costing::cost_in()`
  against `fixtures/money.json` (which `clean-room-admin.test.js` runs
  against `dollars()` / `costIn()` too); `Orders::typed_costs()` (a box
  left as it is keeps the stored price to its last digit, a typed one is
  stored to the cent, an empty box is no price, a text that is no amount
  is refused by `line_errors()`, a row without `price_box` is left as it
  was, a second pass changes nothing); the page as drawn (`$0.23` for a
  stored 0.2292, a text box with `inputmode="decimal"` and its marker,
  the row template); a Save of another field leaves 0.2292 and every
  figure of the order as they were; "12.34", "$12.34", "12.3400" and
  " $ 12.34 " typed are 12.34; "4.5" is 4.50 and the reply says "$4.50";
  "twenty" refuses the Save; and what does not change — a page from
  before, the export, the costing.
- **tie-order-test.php** — fish already in tanks, tied to their fish
  order line after the fact (`Tie`), on the fake store: the tie entry
  (only real JSON reads as one; a typed note never poses as one); the
  groups added by hand as families (a split-off with its group, a
  split-off cut off from its group never alone); could be / likely and
  what is ticked by itself; the count sentences (and
  `fixtures/tie-counts.json`, which the node test reads too); the tie
  field by field and everything it never writes (stay columns, the
  order, the other line columns, options); the refusals, the lock, a
  group tied elsewhere between read and write, a write that fails half
  way; the order's figures (DOA once in both shapes, two groups for one
  line, the stats, the Ready to ship day, "On sale", Check in skips the
  line); the Undo (exact, a split made after the tie, a field typed
  since, an own day dropped since, two ties on one line, a marker that
  could not be written, an empty check-in taken over and given back);
  the guard on Check in and the day it uses; the proof (Replay, the
  product's facts, post meta, options, the requests' next step, a scan
  of class-tie.php); the History words and the "Fish already here" card;
  a correction of the line reaching a tied group; the AJAX op; the order
  page as drawn (the panel, no field names, the guard box, the tied line
  and its Undo). Section 12 holds what the review and the walk found,
  each written to fail first: no panel on an order with nothing to tie;
  a typed or stray "undo of #…"; an old entry whose group was tied again;
  a tie whose History entry cannot be written; the line's tank where
  most fish stand and a typed tank given back; a put-back that failed is
  not marked; the likely window, the count rule (and its reason), a
  family closed before the order; the customer sentence; a group of
  another fish picked by hand; a refusal said once and first; one line
  per tie; split-offs and the day a tied group follows on the page; the
  History tag; a group untied from this order not ticked again; Another
  group… by fish name; the guard's names; "received" by hand; a flashed
  answer not alerted; a fish corrected before the Undo.
- **orders-test.php** — on the fake store: the header and lines from a
  form (typed, defaulted, empty species dropped); create with the next
  "YYYY-N" ref, a duplicate ref refused; save lines (upsert by id,
  delete of the rest, a foreign id inserted anew); the check-in (one
  stay per line with fish, the arrival into the first empty Spa tank of
  the building, the DOA loss noted `doa`, every seam field, the landed
  cost per fish to the cent, the order turned received); a second
  check-in creating nothing; the live figures from the stay's events
  (losses of every reason, shipped, DOA with its undo) read back into
  the line and the costing; a linked line keeping its figures and
  surviving a re-save that leaves it out; the tank fallback (own tank,
  a Clean Room tank ignored, the building's empty tanks, any empty
  tank, the first tank of the building, ten lines across the Spa), a
  received date in the past (noon that day) or the future (clamped);
  lists, years, refs, pick lists, deleting a draft.
- **xlsx-test.php** — column letters, legal unique sheet names (31
  characters, forbidden characters, duplicates); every cell kind (null,
  int, float, bool, text as an inline string, a numeric string kept as
  text, escaping, control characters stripped, padding preserved, a
  DateTime, NaN); a workbook built, written, opened with ZipArchive and
  parsed with SimpleXML: the parts, the sheet names, every cell read
  back, "=SUM(A1)" still a string, no formula element anywhere.
- **workbook-admin-test.php** — the box rates (sanitised, deduped,
  matched, the import-fees suggestion), the order editor's Save path on
  the fake store (the next ref, a duplicate refused, a Clean Room
  building dropped, the figures as the display strings of the worked
  example, the landed-total cache), the check-in read back through the
  figures, the export sheets (orders + lines, species, stats, stays)
  with typed cells, the CSV guard, the URLs and the one-time notice.
- **workbook-test.php** — the reader on hand-written XML parts zipped into
  a tiny .xlsx: shared, inline and rich-text strings, cached formula
  values (numbers, strings, errors; a formula without one absent),
  booleans, date / time / datetime styles (built-in and custom), a
  currency format staying a number, `rows()` with a row cap on a cold and
  a warm cache, `cell()` with anchors, a sheet name with spaces and
  parentheses, the `PW` sheet refused by name / case / whitespace, cells
  and rows without `r` attributes, phonetic runs skipped, `close()`; the
  failure modes (missing, not a zip, no workbook.xml, a directory), the
  1904 date system, the zip-bomb guard (a part over the limit, a part whose
  zip directory lies about its size — damaged, or refused at the limit —,
  the value cap on a sheet and on the shared strings), external entities
  never resolved in a sheet or the shared strings, extra refused names,
  every static helper (column letters, serials around the 1900 leap-day phantom,
  format kinds).
- **import-map-test.php** — the mapper on the synthetic fixture: only the
  known sheets opened (never `PW`), the species rows until the first blank
  name (error cells null, a typed date read), the three batches mapped
  and the template / empty one skipped, the header row found by text in
  both layouts (an extra column, the right-hand block shifted), box and
  bag mode from the headers, the row-2 fees (a blank left null, not the
  next label), supplier / origin / credit by label, the QT start date,
  schedule and log (a tank label skipped, text amounts and times kept,
  "Both"), the file-name year for a batch without a QT date, suppliers /
  origins / the two box-rate blocks, the stock rows, the ten warnings and
  none mentioning `PW`, `read_qt()` alone, an explicit default year, every
  value helper, a closed workbook.
- **import-test.php** — the import on the fixture and the `Fake_Store`:
  the markers; the pure preview (an empty site, what exists updating or
  skipping, a name twice, a rate without a supplier, the stays estimate
  per cutoff); the species upsert (every field, the stock enrichment by
  scientific then common name, "With Caution" → caution, an error-cell
  price null); the box rates in the option; the three orders (an old
  batch closed with its fees, date, schedule and building, the recent one
  received in bag mode, the undated one ordered) and their lines (species
  ids by name, an unknown fish without, the landed totals cached); the
  recent batch's stays (the DOA loss, source `import` on the stay and its
  events, the seam fields, the first empty tank of the chosen building;
  no sale date invented — the preview and the result count the groups
  without one and name the order, an order already dated is left out,
  a dated order counts none);
  the logs by system (205 → 500, 100 → 600, "Both" → both, the copper
  reading, the result appended, Chicago times to UTC) and the Board's last
  doses from them; the second run (species updated, nothing else created,
  a price the sheet lacks kept, a group typed on the site kept, the
  sheet's price winning, a per box of 0 never replacing the site's); the options (no stays / no logs, a long cutoff
  on the other building, a Clean Room building ignored); the system →
  building rule in every branch; `log_entry()` for a dose, "Added X", an
  unknown medication, a note, a copper test, no date, a note too long for
  the Store cut before its marker (`cut_bytes()`); the amount, date and
  time helpers; the admin panel's pure helpers (the options sanitised and
  defaulted, the default building, the summary lines, the `.htaccess`, the
  random file name, `check_filetype()` — an .xlsm that fileinfo calls an
  .xlsx accepted, a renamed PHP file still refused —, `workbook_year()`).
- **sale-dates-test.php** — a group goes on sale on a CHOSEN date, on the
  fake store through a real check-in: the precedence (none → the batch's
  date on the order → a group's own date wins → removed back to the
  batch's → the batch's cleared back to none; a phone-only group has no
  batch), a split-off group keeping its batch; the boundary (the day
  before / the date itself / after; 23:30 site time on the eve is not yet
  even though UTC has moved on, five past midnight is); closed stays
  never for sale (and left out of the *For sale now* filter); the "still
  in the Spa" warning on the badge, the Front Desk occupant, the Board
  totals and `sale_words()`; the Replay history unchanged by a batch date
  (every history field identical, only the sale fields differ, the undo
  of a sale-date note unchanged); the schema (nine tables, `sale_date
  DATE NULL,` after `received_date`, version 1.3, `hydrate_order()`); the
  product facts with null dates (dated before undated, ready_total for a
  group still in the Spa, closed skipped); the Front Desk's toast in
  every case and through `perform()`, its strings; the batch calendar's
  `sale_date_request()` (no capability, a wrong or another order's nonce,
  a missing order, a valid date with its `fishotel_log` entry naming who
  and old → new, unchanged = nothing written or logged, five invalid
  dates refused, a change, Clear, Clear with nothing set), the order
  editor's Save keeping the date, the order card / its status line /
  the suggestion / the Fish orders "On sale" cell / the orders export; the
  product page's `save_meta_box()` (no nonce field = no work, another
  product's nonce, no edit_post, no section capability, untouched pickers
  — the batch's date never copied —, the second save_post of the same
  request, one changed picker = one event with the actor, the success
  notice printed once, "Use the batch date", an invalid date ignored and
  named, a two-digit year (0026) and the day after two years from today
  refused, an emptied picker, an emptied picker that showed the batch's
  date reported with its fish order, a group without an own date, a
  closed group, a failing store caught and logged, an autosave); the
  date bounds (`sale_date_max()` with Feb 29, `is_sale_date_in_range()`,
  `own_sale_date_check()`), the batch calendar refusing dates outside
  them, the phone writing nothing for an unchanged date and refusing a
  far one, what the Stays tab's calendar opens with (`sale_prompt_default()`: empty
  when the batch has a date), "ready (still in the Spa)" in the CSV and
  XLSX state column, the order card's Spa count and own-date flag, and
  the Board's building line counting as its summary does.
- **us-dates-test.php** — a person reads 11-27-26, what is stored and
  sent stays 2026-11-27: no `prompt()` asks for a date and no screen
  string says YYYY-MM-DD; the words of the Stays tab's pop-up calendar
  (`Admin::stay_date_words()`); the server takes the stored form only
  (`12-04-26` in a payload is refused, never guessed at); the phone's
  acts — the toast US-style, the note events `sale_ready:` / `cleared:` /
  `checkin:` with the stored date, "No date" = an empty date as before;
  the phone's screen payload; the Stays tab rendered (cells 11-27-26 in
  cells that do not wrap, every `value` / `max` / `data-*` date stored
  form, the note under the table); the stays CSV and XLSX; the sentences
  (Events tab, sale words, the Fish orders cell, a Board line, a
  temporary tank, the order note of a hold); and a date and time in site
  time near midnight and across both daylight-saving changes.
- **us-dates.test.js** — the plugin's page helper,
  `admin/js/fishotel-dates.js` (it sits here because the section tests
  are the ones CI runs under node): `us()` / `usTime()` / `parse()`
  against `tests/fixtures/us-dates.json` (the fixture
  `tests/dates-test.php` runs the PHP helper against), the same answers
  in six time zones and on the days the clocks change, `stamp()` one
  minute before midnight, `check()` (what the pop-up refuses), and the
  pop-up itself (`ask()`) run against a tiny stand-in DOM: a dialog with
  a `type="date"` field, Save hands back YYYY-MM-DD, the "no date"
  button, Cancel, Esc, a click outside, Enter, an empty or out-of-range
  field refused in words, Tab staying inside, focus going back, dates
  inside its words kept on one line.
- **sizes-tidy-test.php** — "Tidy up the sizes", the thinking
  (`Sizes_Tidy`, pure), on the invented shop of `tidy-fixture.php` (the
  31 sizes, a dozen fish that between them show every case, a row or two
  in each other place that stores a size) held by `fake-tidy-shop.php`:
  how a label is read (`2 - 3.5"`, `3”-4”`, `10"+`, `<1"`, "Show size"),
  the short list, the rule on all 31 sizes — the expected map written
  out row by row —, odd labels and other short lists, the list edited (a
  size added, reordered, removed while rows point at it), the owner's
  own choices, and the dry run: Clean, Two become one (and resolved by
  keeping one), Typed on the product, the in-between words taken off
  (out of stock now; for sale today left, moved or taken off), a fish
  left with nothing to buy, the totals, the terms that go, wait or
  retire, and the other stores (rows, a lost-fish kind key, box shares
  that become one, the Packing map).
- **sizes-tidy-run-test.php** — Apply and Undo (`Sizes_Tidy_Run`) on the
  same shop: the record saved before the first write, what Apply did to
  every kind of product, a size retiring and then finished, the Clean
  Room's stays keeping a retired size, the "Sizes to fill in" list
  filling and emptying, the other stores, old terms deleted only when
  unused (one that came into use between the preview and Apply is left,
  and named), a second click, a batch cut off at six different writes
  and finished — or undone — afterwards, two clicks at once, Undo (a
  full dump before and after, compared part by part), a second run
  undone, the stack of three, and a shop of 2,000 variations (no step
  over its batch, time and memory per step).
- **sizes-tidy-admin-test.php** — the tool itself (`Admin_Sizes_Tidy`):
  a wrong nonce, the Settings tab's nonce, a shop manager, WooCommerce
  absent, a shop without a size attribute; the owner's choices read from
  a posted form; the dry run as the page shows it (the real numbers,
  everything escaped, nothing written); Apply behind the backup tick,
  the typed word and the token; the steps; Undo; the "Sizes to fill in"
  list; the name a past order line keeps; the words a fish left with no
  size shows on its page, quoted as the theme shows them today ("Not
  available right now", "Ask us about the next one" — 0.46.27; the old
  "Currently unavailable — contact us" is gone); and that nothing runs on its
  own — no cron, no activation or upgrade hook, the record's tables made
  by Apply only, the state never autoloaded. The real shop
  (`Sizes_Tidy_Site`) needs WooCommerce and a database: it is proved on
  a site, not here.
- **sizes-test.php** — the one list of fish sizes: what counts as a
  size (an attribute key matching "size"), slugs and a typed list, an
  attribute's terms in the order the attribute is set to (custom, name,
  numeric name, id), where the list comes from (one attribute, several
  with and without a pick, a pick that no longer exists, none + the
  plain list, an attribute without terms), a picked size and a stored
  size that left the list (still shown, flagged, selectable on its own
  row; any other unknown slug refused), the read-only "Sizes in use on
  products" report, the settings keys and the Settings → Sizes save
  (capability, nonce, invalid input, the Numbers form never wiping
  them), the size carried line → stay → sister stay, the Stays tab's
  Edit, the Front Desk arrival and rows, a term slug with
  percent-encoded characters kept whole, the voice parser still ignoring
  size words, the exports, hydration and the schema.
- **box-shares-test.php** — the percent of a box on the order page and
  what the site remembers of it: the schema (the lines' columns, the
  `fh_box_shares` table, the version gate that stays shut while an added
  column is missing), a line's box number and percent from a form and
  the save refused on a mistyped one (nothing written), the Boxes card
  (chips, total, against the fixture — and the received lines still
  without a percent counted, with the half-filled order worked by hand
  that shows why), what is remembered (percent ÷
  received per supplier + origin + fish + size; only box-mode lines with
  received fish and an identified fish), the count going up once per
  order line, the latest order winning (an older order never overwrites
  a newer guess), the releases (a line that changes fish / size, loses
  its percent, is removed, or whose order is deleted; a share at zero
  deleted), the suggestion (per fish × received, else × ordered; never
  for a line with a percent) and "How full", a fish picked from the
  species list on one order and typed on the next (one share, one count
  per line, a suggestion either way round), the Settings → Box shares
  handler (capability, nonce, invalid input, change, forget — and a
  typed value that yields only to an order dated after it, not to that
  day's order saved again), the exports.
- **identify-test.php** — unknown and mislabeled fish and the one
  correction: the "??" name against `fixtures/unknown-names.json`, the
  schema (needs_id on lines and stays, label_name, version 1.5, the
  gate), an unknown fish on the order form (flagged, named, costed
  exactly like a known fish with the same numbers, never remembered as
  a box share), check-in and a split (as unknown as the line), the fish
  a correction names (a product, a species-list fish typed any which
  way, a typed name, still unknown, a product that does not exist, a
  size refused; the fish the row already is, typed again, keeping its
  product link), the correction itself (stay + line together, the note
  event, the share written after, the same again changing nothing), the
  label (set once, never overwritten, kept through "marked unknown",
  not mislabeled when corrected back; a fish that arrived unknown
  keeping its "??" name in the label's place, so a second correction is
  no mislabel — shown and counted nowhere),
  the split rule (only the stay changes and the line gets its "part of
  this line" note; the last sister agreeing makes the line follow; a
  correction from the order line leaves a sister that is something
  else), the order page's "Correct the fish…" (a line not on the order,
  nothing arrived, no fish, a bad size; a received line not checked in)
  and its grid (a checked-in line's species / size / "??" box follow to
  the stay, a line without a stay records no label unless it is ticked
  "??" after fish arrived, notes kept), the Stays tab (Identify…
  refusing bad input, Edit following the same rules, a size alone
  writing no event), the Front Desk (an unknown arrival, identify on a
  group's sheet with no Undo, a group of another tank refused), flags
  and filters, the mislabel stats (by supplier, by origin, totals, an
  undefined rate), the exports, the importer flagging nothing, the
  capability and the nonce in front of the three AJAX endpoints the new
  action rides on (called for real, up to their reply) — and the page
  loaded before a correction: the token a row is rendered with, an order
  page saved after the phone identified its fish (the lines, stays,
  events, label, shares and mislabel count stand; the price typed is
  saved; the reply counts the lines and hands a kept line its stale
  token back, so Save pressed twice keeps the correction twice), a fish
  typed on a stale row named as not saved, an up-to-date page still
  correcting — twice in a row, with the tokens of its own save —, a line
  corrected in another tab, and the Stays tab's Edit
  (the other fields saved and the fish left; refused with 409 when the
  fish was changed on the stale row).
- **temp-tanks-test.php** — temporary tanks: the slot numbering
  (`slot_number()` / `parse_slot()`, 901–909, a rack number never a
  slot) and the labels ("TEMP 1" large, "901 · Temporary · …" small,
  the same Front Desk URL, the path, the title of a free slot); setup
  validation (the kind asked and never assumed, the first free slot or
  a named one, a slot in use or retired, gallons, an unknown template,
  the start date and its range, every slot in use, a tenth slot); what
  it is for → the templates carrying that word (only Trifecta seeded,
  any case, two templates for one word, nothing for a word nobody
  carries, saved / removed / renamed words) and the preview before
  anything is saved; the copied schedule independent of its template in
  both directions (the template edited afterwards, the tank's own steps
  moved / added / removed / replaced); the tank's own clock (day 1 = the
  treatment start, "starts <date>", a fish's own day and dates
  untouched); quarantine versus clean for arrivals,
  moves and clearing — into a clean temporary tank, out of a quarantine
  one into the Clean Room, a split, the same slot clean this month and
  quarantine the next; readings and doses as the tank's own water; take
  down (refused with fish, the history kept — the treatment as it was
  run, doses, readings, the groups that passed through — and the next
  setup in the slot starting clean); the 1.6 schema and its gate from
  1.3, 1.4 and 1.5 (each missing column, a failed ALTER, the `temp`
  ENUM value); a layout that never sets one up reading exactly as one
  without the building.
- **copper-due-test.php** — a copper test due today is due, not overdue
  (0.46.43): a schedule with a test every 4 days, every day of it done; a
  test day forgotten, read late, ticked with no number, answered "Not
  done"; two buildings; a temporary tank and a building with no missed
  steps to read, from the schedule; the warnings Today counts.
- **log-late-test.php** — a dose or reading on the day it was done (0.46.44):
  the owner's own week in two buildings, the same row as the red box writes, the
  day offered first, the days allowed and one beyond, lines of several
  medications, a line of the schedule that is no choice of its own, every question, refusal and sentence by its words, the phone.
- **log-edit-test.php** — an entry corrected, removed, put back: each kind, the
  exact way back of a 2000-byte note, "Done late" taken back with its dose,
  copper of the QT start day, a temporary tank taken down, two people, a write
  that fails, rights, the real Store's SQL against a stand-in database, and the
  phone's endpoint on a page without a tank.
- **log-edit-readers-test.php** — everything that reads the tank log, once per
  reader, before and after; what 0.46.43 can make of the rows.
- **log-edit-random-test.php** — random quarantines lived twice, logged right the
  first time and logged late, moved, removed and put back: the same red lines,
  runs, bath day, To do, copper and shelf (about 15 seconds;
  `FH_LE_WORLDS=<n>`, `FH_LE_SEED=<n>`).
- **log-edit-screens-test.php**, **log-edit.test.js** — To do at the desk, the
  same page byte for byte without the new parts, what was typed today for an
  earlier day, where the answer stands, History, the phone's boxes and
  sheet, what is posted.
- **log-edit-helpers.php** — what they share.
- **todo-test.php** — the day's list by water system: one line per step
  per building however many tanks have fish; each line's medication,
  dose and note; groups on different days ("for the day 2 group"); one
  truth — ticked on the list, on one tank's own screen, by a copper
  reading on any tank of the building, by a dose on the system or into
  one tank — and every tank of the building then showing it; the
  feeding as one line, tank by tank or all at once; the count at the
  top, "all done", an empty room; the copper flags (low, due, overdue,
  none for a tank without a copper test; a copper dose after a low
  reading turns "below the floor" into "dosed since, test again
  tomorrow" on the list and on the tank's own screen, and a
  test that is due today is no warning on Today); a temporary tank beside the
  buildings (its own lines, marked, not ticked by a building's dose);
  the guards of a tick; the pool, the overlay, `spread_logs()` and
  `merge_copper()` for a slot; the list on the phone's screens.
- **order-view-test.php** — the fish order screen. Read as text:
  the "Goes on sale" card under the order's title, its fields posting to
  their own form (no form inside a form), so the order's Save never
  carries the sale date. **Rendered** on the in-memory store
  (`Admin_Workbook::render()`), in both views: Entry's columns in their
  order, what sits behind "More columns", Numbers' columns under the
  panel of the order's summary, the shop price cell (typed, read, "no
  shop price yet"); **nothing is lost by hiding** — the two renders post
  exactly the same fields with the same values (gathered as a browser
  gathers a form: what a stylesheet hides is still a field), and a Save
  from Entry, from Numbers, and through the one `lines_json` field
  leaves every stored line, the order's own fields and the planned
  split as they were, while a value typed in one view is saved from the
  other; which view an order opens in, remembered per user, and the
  one-load `view=entry` an import comes back with; the Split field, the
  tanks a part may go into, the offer for a fish that was split last
  time (with over how many tanks); bag mode; the row template; and the
  stylesheet — what hides, the fixed widths that leave the fish its room
  at 1280 and at 1024 px, "More columns" still fitting 1280 px, and the
  scientific name that reads under the fish on a narrow window. With `--harness=<dir>` it also writes static copies of the page
  for a real browser (see *The order page in a browser* below).
- **no-product-test.php** — fish with no product yet (`No_Product`,
  `Admin_No_Product`): the one rule (a line by its species-list row or
  the one product named like it, a stay by its own link, a product in
  the trash or deleted is none, a draft is one, a "??" fish is a case of
  its own, a closed order asked directly); lines and stays gathered into
  fish (two lines of one fish, a stay with its line, a group on no
  order, the product a row can offer); what matters now, closed orders
  too, one order, a page, the sort, the "??" group; the Board's chip,
  the Fish orders list's count, the tag on an order's lines in both
  views and in a Save's reply, the Stays tab — each for ONE read of the
  statuses; the list as it renders (with and without the right to make
  products); "Link to a product…" (the species row, every line, every
  open stay, no event and no label, the numbers unchanged, a second
  link refused); the page that was open before the link; what a draft
  is made of (name, scientific name, sizes → variations, the planned
  price or none, a typed size list, a size that left the list); and
  "Start a draft product" on a fake shop — its capability and its own
  nonce, one product, a second click and a later page open the first, a
  draft started before is adopted, one in the trash is not, a shop that
  fails, two clicks at once.
- **search-together-test.php** — the fish search and "Fish with no
  product yet", together (`Order_Fish::place()`, `Order_Fish::nearly()`,
  `Store::search_hint()`, `No_Product`): the ranking — what answers
  letter for letter first (the lists, then the order-line fish), every
  similar spelling under it, an order-line fish found by a similar
  spelling when nothing else answers, each fish once, the row cap; the
  hint about a product outside the fish categories beside a fish typed
  on a fish order; on the fake store, that every fish on the list is
  found by the search and every unlisted fish the search offers is a
  row of the list under the same key, a group whose product is in the
  trash or deleted being an unlisted fish in both; that a fish linked
  to a product, given a draft or linked to its namesake outside the fish
  categories is then found as that product, once, and is off the list;
  and on the REAL `Store` against a database stand-in: the product reads
  ask every category under the fish categories and leave the trash out,
  the two order-fish reads count a group's product only while it
  exists, and each write the link makes drops the kept list. And what
  the review of the two together found: a fish picked on the phone as
  "on fish order …" (the group carries the ref, and no order line) is
  ONE row with its fish order and its tank — on the list narrowed to
  that order too, which still has exactly the fish the order's count
  counted — and still names the order, with its line's landed cost,
  target price, scientific name and size, once the order is closed (one more
  read of orders, by ref; none when no group needs it); a group that
  carries a product in the trash and moves says its new tank; a product
  deleted for good drops both kept lists (`Clean_Room::product_deleted()`),
  any other post deleted drops nothing.
- **shop-price-test.php** — the shop price of an order line, read
  (`Shop_Price`): the sources in their order (the variation of the
  line's size, the lowest price, a simple product, the species list,
  nothing), the product found by its name alone, two products with one
  name, an unknown fish; the typed override, a 0 that is no price, the
  refresh when the shop's price moves; the REGULAR price read where a
  product or a variation is on sale, a product in the trash; a CLOSED
  order frozen (the price written on close, the shop's price moving
  under it, history closed without a price, a second save, reopening);
  the Stats saying what the order page says when a line has no price;
  "no shop price yet" with the panel's count,
  the revenue and "up or down" that leave such a line out; an order of
  typed-worth lines held, bit for bit and to the cent, to the worked
  examples of costing-test.php (box and bag mode); the worth-it rule in
  words from the order's own threshold, and its edge (3.75× is not yet
  worth it, a cent above it is).
- **splits-test.php** — a line laid out over tanks (`Splits`,
  `Orders::check_in()`): the plan as posted, the tanks a part may go
  into (a quarantine temporary tank yes, a clean one and a Clean Room
  tank no; the empty ones first), what is wrong with a plan, "1 per
  tank", what a Save keeps and refuses; the check-in **event by event**
  (the arrival of the received count, the DOA loss, one move per further
  tank, each sister's backdated arrival and move, the sisters' link to
  the line, its size and landed cost); the line's live / survived / sold
  after a loss in the first tank, a loss in a sister's tank and a sale
  out of a third; the Front Desk's Undo of one split; the second click;
  a split posted for a line that is already checked in, refused plainly;
  what is remembered per fish (one per tank, some other split, kept
  together again, an unknown fish never, an import's check-in not at
  all); bag mode; a tank that went away between the Save and the
  check-in; the bounds of what is stored; a line on auto kept out of
  the tanks a later line was planned into; the arrival of a split line
  not undone before its splits; a save from a page without the split
  field leaving the plan alone.
- **order-import-test.php** — Import lines, the pure half
  (`Order_Import`): the reader (pasted tabs, commas with quoted cells, a
  header row or none, a sheet's rows, the bounds); the column finder
  (every synonym by its text, the labels of the workbook's own "Recieved
  (N)" sheet read from `Import_Map`, the header row found under title
  rows, the guess without a header, the refusal without a fish or a
  quantity column); the numbers (currency, thousands, "ea"; a decimal
  comma is flagged; a formula-looking cell is text); the sizes inside
  names and the words that are no sizes; the matcher's flags (exact,
  alias, close, by scientific name, weak, ambiguous, none, unknown) with
  the voice parser's own scores; the rows left out; an invented
  1,200-row price list with title rows, a STOCK and an ORDER column and
  60 ordered rows; a multi-box, two-origin invoice block with fee lines
  and a subtotal; the invoice as printed with box headings; the
  reconciliation (the four groups, the code first, the same fish in two
  boxes, a substitution, a line with a stay, the foot); the fees; the
  notes; the instruction text against the header the README
  documents — one test reads both; and the inputs three reviews broke
  it with: a letterhead above the header, a fee line under any heading,
  a fish with a fee's word in its name, a packing list by scientific
  name alone, a code that contradicts the fish, lost leading zeros, a
  row without a size against two sizes, a Markdown table, columns set
  apart by spaces, a block whose tabs were lost, words after the fee
  table, a size after "(INV)", a column that only counts, two lines of
  one fish in one size (the row to the line with its price or written
  as it is, two boxes on one line, both rows left for the owner when
  nothing tells the lines apart, lines with stays as before), two sizes
  that share a slug (3-5" and 3.5"+) and a bare number that is no size;
  and, in the ordered mode on a sheet with a received column, a row with
  no order quantity and a received count kept as ordered 0 (an "order"
  or a plain "qty" column), the row with neither still left out, a
  received count that will not parse still only flagged, a sum under
  the received column with no fish beside it left out, the sheet on
  which not one row has an order quantity (one unreadable cell or not)
  listed as before — and the arrived mode as it was.
- **order-import-layouts-test.php** — the saved layouts
  (`Import_Layouts`): built from a hand-set mapping, recognised the next
  time with and without a header, an ordered and an arrived layout side
  by side, another supplier's layout offered and never applied, the same
  headings at two suppliers, a partly fitting layout, used / updated /
  forgotten, the bounds, a hostile heading saved as text and shown
  escaped on the Settings list.
- **order-import-admin-test.php** — both moments on the in-memory store
  (`Admin_Order_Import::request()`): ordered (the preview, received left
  empty, the order becomes *ordered*, the same figures and the same box
  shares as the same lines typed by hand, appends only, duplicates, a
  line with a stay untouched, a formula-looking cell, an alias learned
  on a corrected match, the arrived-too tick); the stale preview; the
  limits; the dropdowns without a header; the layouts through whole
  imports; arrived (the sections, the four groups, a substitution paired
  by hand, received written, a did-not-come line kept at 0, a typed
  price kept unless ticked, DOA / box / percent into empty fields, the
  extras, the line with a stay, the fees by their ticks, the subtotal
  that does and does not add up, a second import of the same invoice);
  the fill rate in the Stats afterwards; what the label said; an XLSX
  and a CSV file read and deleted; the form's lines as one field (an
  order of 150 fish) and a field that cannot be read, refused; the nonce
  and the capabilities; a section that is switched off; arrival day on
  an ordered order (the button that fits, the offer to switch), an
  invoice's code kept on a line that had none, a price compared to the
  cent, "1 line"; and a fish that arrived without being ordered, in the
  ordered mode — pasted, from a file and from the assistant's block,
  each with and without the arrived-too tick: the row and the summary
  say so, the line is ordered 0 with its received count, the same line
  (field for field) and the same fill rate as an extra of the arrived
  mode, and the sheet without any order quantity still offers the other
  button.
- **order-import-tidy-test.php** — the order import and "Tidy up the
  sizes" on one shop (the shop of `tidy-fixture.php`, its fish as the
  in-memory store's products): an order sheet on the long list of sizes
  (3-5" read as itself, a bare "5" kept as written); the real
  `Sizes_Tidy_Run` run over the store's own order lines — two lines of
  one order now read alike; the invoice afterwards with the dearer line
  first under a size that is no size any more, each row on the line
  with its price and the goods costing what the invoice says; a packing
  list without prices, where both rows wait, the lines are told apart
  by their price in the note and in the dropdown, and one word from the
  owner settles both; an order closed before the tidy-up, whose size's
  name follows while not one of its numbers moves; Undo.
- **order-import.test.js** — the page's pure helpers
  (`js/order-import.js`): "Received: all as ordered" fills the empty
  fields only, the ordered foot as the ticks stand, what the page tells
  the server, the order form's lines packed into one field
  (`packLines()`, half an emoji replaced), "1 line", where the focus
  goes back to when the arrived preview is drawn again, and that the
  page code never writes HTML from data.
- **order-page.test.js** (0.46.38.1) — the fish order page's rules, on
  `js/clean-room-admin.js` and `js/order-entry.js` without a DOM: the
  "Correct the fish…" Sci name box (`sciAfterFish()`, `sentNote()`); the
  Save that tidies — `foldAfterSave()` (every open split editor, an
  unused offer stays), `placeAnchor()` (the line he is in, else the first
  under the headings, never a line the Save moves), the `fhcr:saved`
  wiring after a successful reply only, and "Correct the fish…"
  remembering the line before its reload; the needed boxes
  (`neededOf()`: live fish, Tank "auto" unless split, Size "—"; nothing
  for no fish / all dead / checked in; `neededText()`, `autoTankText()`
  in the check-in question; the tone over the box's own colour with its
  title and screen-reader words); "Did not come" (`shownOrder()`,
  `postOrder()`, `packLines()` posting in line order, rows moved only on
  load and after a Save, numbers renumbered by line order, Add line above
  the divider, the divider an ordinary row); a Save that moves a row
  leaves nothing "unsaved" (`formSnapshot()` reads fields by name; the
  page is marked saved again after the tidy), and the amber "N sci names
  to look up" redrawn after a Save (`sciLookText()`), its link opening
  Entry. Fails on 0.46.38. Leftovers of the same update (fail on
  d6812e0): a Save that did not go through stays said beside the Save
  button and in the line's cell until the next Save or typing
  (`saveFailedText()`, the handler's wiring), and a split group's
  "Correct fish…" hides its Sci name box for a fish the line would not
  follow (`sciBoxHidden()`).
- **front-desk-voice.test.js** (0.46.38.1) — the Voice check
  (`js/front-desk-voice.js`) in node: the reader on the owner's sentences
  (4", 4″, 4 inches, 4 in, 4-inch, 4.5, 4 and a half, 4 1/2, filler words,
  "6 inch" a size never 6 fish, "24 inch" → 2 fish · 4 in?, "10 inch" not
  split, did not come), the three wake phrases and the almost ones; the
  session with a faked recogniser and its own clock: interim and final
  results with three alternatives, a wake phrase alone then the command
  in the next session, restart counting, the give-up after 5 quick stops,
  the page hidden stops and never restarts, yes only after a read-back,
  in 10 seconds and with the wake phrase, what is heard while it talks
  never acted on, the screen lock, the report, a browser that cannot
  listen; the wiring (its own view, the picker's link, no request in it).
- **front-desk-voice-test.php** (0.46.38.1) — `Front_Desk::view_param()`
  (voice only for the literal &voice=1, calc as before and first, nothing
  otherwise), `script_files()` (the same four scripts for every other
  address, the Voice check's just before front-desk.js), every word the
  screen asks for sent by `voice_i18n()`, the picker's link words.
- **order-entry.test.js** — the Entry view's pure helpers
  (`js/order-entry.js`), held to the same expectations as
  splits-test.php: a line's `split` field read and written, what is
  wrong with a plan, "1 per tank", the running "6 of 6 placed"; an
  offered split as a proposal (never written by drawing it, laid out
  for no more fish than last time); and where Enter and Tab go — down a receiving column and on to the next
  one, Ordered → Cost → the next line's fish, never a column of the
  other view, never a Save by accident.
- **temp-board-test.php** — the Board's side and the seams: the one
  AJAX write (`Admin_Temp::request()`: 403 without the capability or
  with a stale nonce, 400 for an act that is not a temporary-tank or
  to-do act or one that is refused, set up / edit / schedule / take
  down / tick by the posting user); the Temporary area as data (slots,
  the set-up form's free slots, words and previews, a setup's own last
  dose, a layout without the building); a slot with nothing set up
  taking no reading, dose, tick or note; Settings → Layout's slots (one
  more, nine at most, retiring a free one, never one that is set up);
  "Used for" saved, renamed and deleted with its template; the list's
  lines in words against `fixtures/todo-lines.json`; a temporary tank
  spoken of by its number (an arrival into a quarantine one taken as
  said, a clean one or a free slot asking for a quarantine tank, a move,
  a reading); the count other
  screens read — `Todo::summary()`, the `fishotel_cleanroom_todo`
  filter and function (null without the tables, never an exception)
  and the Today section's line (`today_line()`, never twice, none on a
  day with nothing due or for a user without the capability).
- **temp-guards-test.php** — the guards around the temporary tanks and
  the list: no group comes back to life in a slot whose setup is gone
  (the undo of a loss and a Count refused once it was taken down, and
  in the next setup too; `Store::slot_revival()`, a note still taken,
  the sentence the Stays tab shows); an undo does not reach into a
  setup that was taken down (`Store::setup_gone()`; refused with the
  slot free and with it set up again, the group neither moved nor
  cleared; fine while the setup stands); a building that is *coming
  soon* or *offline* but has fish keeps its block, the Temporary
  building cannot leave *active* under a running tank, and a running
  tank is listed whatever its building says; a step with "<" in its
  name is stored as plain text and can be ticked on the list and on the
  tank (`Temp_Tanks::step_text()`, `Todo::posted_key()`, against a
  `sanitize_text_field()` stub that turns a lone "<" into an entity as
  WordPress does); a page loaded before the slot changed hands, or
  before the same setup changed on another screen, writes nothing
  (`setup_id` required, `Temp_Tanks::seen()`); a dose step naming
  several medications is not done by one of them — on a temporary tank,
  on a building's list and on each of its tanks' screens — while a
  step naming one still is (`Todo::combo()`, `part_dosed()`,
  `settle_combos()`); and `fishotel_cleanroom_todo()` answering null
  with no query while the section is off. Section 13 (0.46.35) is the
  guard that keeps the test off the real clock: every row the world is
  built of is stamped with the test's own "now" (`Fake_Store::$clock`),
  so a group whose Received day is unknown is made on 12-12-26 whatever
  day the test runs; and the day a group was typed in is read as the
  shop's day (`Tie::families( $stays, $tz )`). It passes under
  `faketime` on any day from 2026-12 to 2030-12, for example
  `TZ=UTC faketime '2027-03-01 15:00:00' php includes/sections/clean-room/tests/tie-order-test.php`.
- **missed-helpers.php** — not a test (exits 0 when run directly): the
  world `missed-lines-test.php` and `missed-alert-test.php` share — the
  fake store with an answer's rows and events dated on its clock
  (`Lines_Store`), `d()`, `fresh()`, `group()`, `move()`, the rows of 14 Day
  CM's days (`perfect()`), the reads every screen makes and the facts no
  fence may change (`plan_facts()`).
- **fake-store.php** — not a test (exits 0 when run directly): the
  in-memory store the above drives (tanks and buildings from the seed,
  stays — joined with their batch's order and sale date like the real
  `stay_select()`, `stays_for_product()`, `stays_for_line()`,
  `product_facts()`, `batch_sale_counts()` —, events, logs — per tank or
  per building, with `logs_on_date()`, `latest_doses()`,
  `imported_log_keys()` —, aliases, species rows, orders and lines with
  `update_line_fields()`, the remembered box shares, and what the real
  Store reads from WooCommerce for the sizes, seeded by a test). Its
  rows are stamped with the real clock, as the real Store's are, unless
  a test sets `$store->clock` (UTC `Y-m-d H:i:s`). As the real Store (0.46.39 round 2) it
  keeps what the missed steps read (`missed_rows()`) and gives
  `missed_generation()`; since a test may change its arrays by hand, the
  data itself is the key, so a change is always read again. It also
  fakes WooCommerce's order tables for Real sales — `sale()`, `refund()`
  and `full_refund()` seed the order stats, the lookup rows and the order
  items with their meta; `sales_rows()` joins them as the real query does
  (a refund row carries its parent's status and date and the line it
  refunds; pages by line id, then order id) but hands over the rows of
  EVERY status, so the tests prove that `Stats_Sales::add_rows()` is what
  keeps the unpaid ones out — and the products' current prices. Like the
  real store, `orders()` hands out the newest 500 at most
  (`ORDERS_LIMIT`), and `$sales_break` makes one sales read fail the way
  a database error does (it answers null).
- **xlsx-builder.php**, **fixture-builder.php** — not tests (exit 0 when
  run directly): the tiny .xlsx writer and the synthetic FisHotel-style
  workbook the reader, mapper and import tests use.
- **front-desk.test.js** — `englishValue()`, `tankValue()`,
  `normalizeNumberWords()` (known tanks, the rule without a list, "four
  six line wrasse" left alone, "a couple" / "two point four" left for the
  server), `previewSentence()` for every intent including the Spa-tank
  ask and the "Which fish?" prefix, `fmt()`, `escapeHtml()`,
  `saleSummary()` (a batch date, an own date, none with the suggestion,
  the "still in the Spa" warning, the page's strings), `sizeText()`,
  `unknownName()` against `fixtures/unknown-names.json`; `datesText()`
  ("day ?", "Received: unknown", "Finished QT: day not recorded", the treatment day
  unknown only while in quarantine) and `existingFields()` (what the
  "Add fish already here" sheet posts: Unknown unless answered, "not
  cleared yet" in a quarantine tank, never a non-date as a date);
  `occupantClass()` (a fish whose badge is "reserved" — every fish of it
  reserved — gets the purple bar, `is-reserved`, any other the plain
  row; the tank screen draws its rows with it; the stylesheet's bar).
- **clean-room-admin.test.js** — `renumber()` with a prefix and a
  template row's `__i__`, `suggestImportFees()` (the exact pair, the
  origin-less fallback, nulls, cents); the order page's box helpers
  against `fixtures/box-maths.json` (a typed percent and box number, the
  per-box summary with the received lines still without a percent, its
  chips and total, the remembered share of a line — by its id, its name,
  or the name of a share kept under an id —, its suggestion and its
  text, "How full"); `unknownName()` /
  `knownName()` (the "??" box of an order line) against
  `fixtures/unknown-names.json`; `existingPost()` (the Stays tab's
  "Add fish already here": Unknown when empty, "still in QT" in a
  quarantine tank, a picked product kept only while its name stands, an
  unknown fish as "??"); the fish search's suggestion list never cut
  off: the stylesheet read rule by rule — the "Identify… / Correct the
  fish…" panel's cell is `overflow: visible` over every rule that clips
  a table cell (the order grid's `overflow: hidden` left one fish of
  the list showing) — and `suggestPlace()` (under the input, above it
  at the bottom of a table's scrolling wrapper, shortened to fit when
  neither side has room), called as every list opens; the fish order's frozen
  column headings, read from the stylesheet with its `@media` /
  `@container` blocks: sticky under the admin bar's height variable,
  opaque, layered under an open suggestion list, screen only, top 0 on a
  phone, the lines wrapper no scroll box while the table fits and no
  other rule making a box around the headings scroll, and for Entry,
  More columns and Numbers one narrow block each whose threshold is
  the min-width it gives that table (1040 / 1020 px = the min-widths
  those views already had) and that gives the wrapper no scroll box (the
  page scrolls sideways; a box of its own took the headings out of the
  window); the 12 px under the table are the frame's margin, none on the
  wrapper inside it (it would not merge with the next paragraph's).
- **sizes-tidy.test.js** — the tidy-up page's helpers (`js/sizes-tidy.js`):
  which rows count as set by hand, the fields of a request, and the loop
  that steps a run — to the end, through a failed step that is asked
  again, past another click that holds the lock, and stopping when the
  steps keep failing.
- **temp-tanks.test.js** — the phone's and the Board's pure helpers for
  the temporary tanks and the day's list, both scripts loaded without a
  DOM: `tankHeading()`, `offerTemplates()` / `offer()` and
  `lineDetail()`, `feedText()`, `flagText()` against
  `fixtures/todo-lines.json` (the file the server's temp-board-test.php
  reads), `previewLines()` on the phone and on the Board,
  `todoHeadline()`, `stripLine()` (a tank's Today strip in one line —
  "Today · no feeding" on a day fish ship from its water),
  `moveClears()`, `gridTanks()` (a free slot is no tank to pick),
  `stepsFromRows()` (the Board's schedule editor).
- **sold-line-test.php** — which tank group a line of a customer's order
  comes out of (`Sold_Line::stays()`): the Invoices section's link
  first, also over what the line itself names, and not when the group is
  closed or empty; the same product (the line's product, its variation,
  the one the Invoices section names) and the same size — the size as a
  slug, a group without a size when none has the line's, every group of
  the product for a line without a size, never the product in another
  size; the exact name (case and spacing aside, the product's own
  title, the invoice's name, a name ending in the size) and the size;
  nearly the name is no match; every group that fits, in the order
  given; a group whose last fish left today still answers when marked
  so; nothing fits → an empty answer, for junk too.
- **feeding-test.php** — a clean system is not fed on the day its fish
  ship, the rule itself (`Feeding`). Since 0.46.26 also **a local pickup**
  (part 14): its fish leave on its pickup day (`Feeding::leaves()`) — a
  Monday pickup fasts Monday, not Sunday, nor Tuesday; Friday, Saturday
  and Sunday pickups each on their day; processing, on hold and completed
  (collected in the morning) count, cancelled and the rest do not; a
  pickup with no day of its own is read by its old delivery date; the
  plan and the words say "(pickup day)" / "(ship day and pickup day)",
  the list names "local pickup"; a day with no pickup hands on exactly
  the arrays it did. Then: the delivery date of a ship day
  (month end, year end, leap day) and **the site's day around midnight**
  (23:59 and 00:01 in America/Chicago on both sides of the ship day, and
  an evening that is already tomorrow in UTC); each status that goes out
  (processing, on hold, shipped, with or without "wc-") and each that
  does not; a combined box read through the orders in it — a cancelled,
  refunded, failed or trashed one left out, one that is not loaded
  skipped, a box inside a box never read as an order, a folded order
  following the box's date, a cancelled box; which lines are fish (a
  product by category, each shape of an invoice's fish, refunds netted,
  "not available" and fully refunded left out, **an invert marked as
  one**); the fasting set — one system, two for the same fish in two
  (each saying "may" and "also in" the other one, neither counting the
  fish as surely its own), the Spa and a
  clean system (the clean one — **also when the Spa group fits better**:
  product and size there, only the name or no size in the clean tank),
  **all clean systems for a fish in no tank, and for one the site only
  guesses into a quarantine tank** (that tank named), the Invoices link
  to a Spa group (nothing changes), none, the Invoices link naming one
  group among two; **inverts** (found in a clean tank: that system;
  found nowhere: nothing changes; with no loose category: like fish);
  a fish logged as shipped still found through the day's closed groups;
  temporary tanks (a clean one with a shipping fish alone; a quarantine
  one and the others left as they are, also when a fish cannot be
  found or is only guessed into a quarantine one — the words then say
  "systems", not "tanks"); the tick (on by default, off when unticked) and the days the
  rule cannot run (the tick off, no Batch Manager, no WooCommerce) with
  the words under the tick; the to-do — no Feed on every tank of the
  fasting system, the reason on its block, **not a line and in neither
  count**, the other systems and the Spa fed, "all done" once they are,
  the phone's tank screen and day list; the notice at the top and how
  the rule narrows once the fish are logged; **a feed ticked before the
  order came in** (kept, "Fed at 7:40, before order #1251 came in.", the
  first order placed after the feed, none, no time known, a whole system
  ticked at once); every sentence (singular, two tanks, a long list that
  **adds up** — "and 12 more fish" counts the fish left out, not the
  lines —, and the line that says how to end it: correct or move a fish
  that is already on the site BEFORE adding one);
  the summary and the Today line (beside a copper flag, on a day nothing
  else is due, never on an ordinary day); and **the To do tab and the
  Board rendered**: the reason once, no button in the fasting block, the
  count at the top, the notice, and not a word on an ordinary day.
- **ship-lines-test.php** — the shop's side (`Ship_Lines`) on a stand-in
  shop (`fake-shop-orders.php`, invented orders). Since 0.46.26 part 6:
  the head of a pickup and of a box (`pickup`, `pickup_date`, `leaves`);
  before Batch 10.39 no pickup query (one query, as before); with it,
  today's pickups (the collected one too) beside tomorrow's boxes, not
  tomorrow's pickup, in two queries; the whole way to the room's to-do
  ("… #5012, local pickup", "(pickup day)") and Feed back when the pickup
  moves to tomorrow. Then: without the Batch
  Manager, and with the tick off, **no order is asked for and no other
  section's class is loaded**; the six classes it asks load on demand,
  hook nothing and store nothing, and switch no section on; what one
  read gives — a sized fish with its product, variation, size as bought
  and title, dry goods and a "not available" fish left out, refunds
  netted, an invoice's fish as lines and as one line with its snapshot
  (no credit, no "Adjustment", none of it when the invoice is marked not
  available), an invert on an order already shipped, other dates and
  statuses left out, a combined box through its live order, the Invoices
  link to a tank group — in **one query** for the date; the cache (kept
  five minutes, no query on a later ask, read again past midnight) and
  **each order hook dropping it** — a status change, a save, a note, a
  new order, an order trashed, restored or deleted, and a line status
  written straight onto an item (any other item meta does not); and the whole way through the room:
  an order comes in → no Feed and the reason on the next page load,
  "shipped" keeps it off, a moved delivery date and a cancelled order
  bring Feed back, a new order for a fish in no tank, an order of
  inverts that are in no tank (nothing changes), the tick switched off
  at once; the day's closed groups asked for only on a day fish
  ship.
- **public-facts-test.php** — what a fish page may say (`Public_Facts`,
  pure): the keys at every level, nothing private in any value, the five
  states, the 28 days, held fish, stock, sizes, Coming Soon and its
  14-day window, the product's Systems line. Section 59 (after review,
  0.46.30): **the day a group moves into the Clean Room never shows** —
  day by day, a group that moved after its ready-to-ship day, one with no
  ready-to-ship day that moved after day 28, and a Coming Soon group that
  moved after the 14-day window opened read exactly the same whatever day
  they moved (no box appearing on the move day, no "In Observation" from
  the move day, an invoice line's Finished QT day unchanged); groups that
  moved on time still get their box on the ready day, the usual box on
  day 28 and "In Observation" the day the window opens.
- **reserve-one-size-test.php** — RESERVED for a fish sold in ONE size
  (0.46.30; the past-due proof's "Rev Wrasse C"): a paid order for both
  fish of a simple product's group in a Clean Room tank with no Ready to
  ship day is held there and the Board reads RESERVED "all 2 reserved
  (#4101)"; a one-size group that is ready is held too (the Ready to ship
  day never decided it); a line with no size of a fish that has sizes, a
  size no group has, a group with a size written down, a variation with
  no size, a name alone, another product, and a product the shop never
  called simple stay a guess ("Tank not known"); `Ship_Lines::item_facts()`
  says one size only for a simple product; a line of three over two
  one-size groups (the one for sale first); Pending payment holds nothing.
  After review: a paid shop order never takes fish promised on another
  customer's unpaid invoice — the review's one group (both fish on the
  invoice: nothing taken, still ON INVOICE (UNPAID)), two groups (the
  free one taken though the invoiced one ships first), an invoice for 1
  of 2 (only the free 1), a Medium fish (the same rule with sizes), the
  order hook working one order alone, the invoice withdrawn (taken at
  once); pure: `Reserve::promised()`, the invoice's own unpaid order
  takes its fish by the link whichever order is older and they are not
  counted twice, `assign()` skips promised fish. Holds by hand for a
  one-size fish (`Holds::for_line()`, `give_refuse()`, `suggestions()`,
  the top rung of `plan()`; never another product). Every part of the
  one-size rule is needed: a size slug on the group, another product, no
  product, a variation, a size slug or label on the line,
  `Sold_Line::line()`'s `one_size`, and `item_facts()` saying one size
  only for "simple" (never grouped, external or a bundle).
- **reserve-test.php** — Reserved → Pull today → Shipped, the pure rules
  (`Reserve`): the item meta keys and the shipped note ("order:N
  item:M", read back), the stored reservation (JSON or array, its order
  kept, cut from the end by a refund); which group — the Invoices link
  (even to a quarantine group), a group the same customer was offered by
  a request, the same product AND size, the same name AND size (or the
  name ending in the size), **never a guess** (a product or a name with
  a size one side leaves open: "coarse", no group), nothing for a fish
  in no tank or only in quarantine; how many — the group that ships
  first first (`Store::ships_first()`, the product page's own order),
  free fish only, a line of 5 over two tanks; every open order at once —
  **a held line never moves**, the oldest order first, asked again →
  nothing added, a line refunded down holds only what it asks; whether a
  line left (shipped / completed, a shipment naming its item or naming
  none, a local pickup, in another order's box, the box it is in); the
  **difference** — all of it once, **nothing the second time**, put back
  when not left any more, nothing for a refund after it left (nor the
  order turning "refunded"), nothing for a cancelled order, the old group
  back and the new one out when the owner picks another tank after it
  shipped, **short when fewer are alive** (not written), an undo by hand
  counted and respected; the gate (seen open, or reserved); the pull
  list (by building and tank, a line over two tanks, Shipped, Tank not
  known, inverts apart, the counts) and its words; the stock warning
  (only where the shop and the tanks' free fish differ, never for an
  untracked product); the alternatives; every sentence.
- **reserve-shop-test.php** — the same the whole way through a stand-in
  shop and the in-memory store (`Reserve_Shop`; ShipTracker's shipments
  as a stand-in table): **switched on with an order already completed
  and one already shipped — neither is reserved, written or listed, by
  its hooks, by the sweep, nor by "It was tank…"**; an order comes in →
  held in the group that sells first, marked seen, "2 reserved · #1234"
  on the tank card and the phone, still 3 alive, nothing written; a
  second order takes what is free; read again → nothing moves; the
  quarantine group never reserved; a fish in no tank and a fish known
  only by its product (no size) → tank not known, then reserved once the
  fish is logged; Pull today (by building and tank, Tank not known, the
  same fish as the pick list, the other clean groups offered); shipped →
  **exactly one event per group, noted with the order and item**, saved
  twice and swept → no change, History "Shipped · order #1234", the row
  ticked Shipped, no longer reserved; a partial shipment naming the line
  → out of both tanks, the shipment removed → back in both; cancelled
  before it left → released, no event, the reservation kept as history;
  a line over two tanks and a line refunded to nothing before it left;
  a refund after it left (and the order turning "refunded") → nothing;
  **fewer alive than reserved → nothing written, on the not-found list**,
  "It was tank 221" → written there, kept as the reservation, off the
  list; Ignore → gone for good; Pulled from a different tank **before**
  (only the reservation moves) **and after** it shipped (the old group
  back, the new one out, asked again → nothing); **a combined box** read
  through the orders in it (the box's own copies never reserved) and its
  fish out when the box ships; switched off → nothing shown or written,
  on again → the first switch-on time; the feeding rule reads the
  reservation first; the To do tab and the Board rendered (Pull today,
  Shipped, the corrections' forms, the not-found line, "N reserved ·
  #…") and the phone's hand Shipped saying so and still writing; the
  hooks (the storefront only drops the cache; an order leaving before
  anyone looked is reserved and written at the end of that request; an
  order never open after the switch-on: nothing) and the hourly sweep
  armed, dropped when switched off and when the section is off.
- **reserved-state-test.php** — one rule for RESERVED (`Reserve::state()`,
  0.46.30): every fish alive reserved — by a paid order, by hand, or a
  mix — reads **RESERVED** before and after its sale date (the Clown Tang
  of a Processing invoice order, the hand-held foxface, a mix); more
  held than alive counts the fish alive; partly reserved keeps its badge
  and says "1 of 2 reserved (#…)" (not for sale) or "2 ready · 1
  reserved (#…)" (for sale); IN QT stays IN QT ("all 1 reserved"),
  closed stays closed; `Board_Lines::state_key()` and the lines (a sold-out
  group and an unsold one of the same fish and size are two lines; a
  RESERVED line for sale says no "on sale"); the counters (sold out =
  "reserved", never "cleared" / "for sale"); the phone's payload. Then
  through the stand-in shop: Processing and On hold hold their fish
  (RESERVED), Pending payment holds none (CLEARED), Completed takes the
  shipped fish out, Cancelled and Refunded release them (unchanged); the
  Board as it renders (the "reserved" chip, the lines' badges and the
  split), the Stays tab's State column and the phone's tank screen.
  Then what the review of 0.46.30 found: a line of two quarantine
  groups (one lost a sold fish) says "1 of 2 reserved", never "all 2"
  (`stage_sum()` caps each group at its fish alive) — as rendered on the
  card too; a closed group and a group with no fish alive are never "all
  reserved" (nor a "reserved" count); the line's badge reads the whole
  line (`Board_Lines::badge_stay()`); the sold-out line is the one
  washed purple (`is-reserved`, and the stylesheet's wash); the Stays
  tab's **For sale now** leaves out a sold-out group and keeps a partly
  sold one (`Admin::stays_tab_rows()`; with reserving off, as 0.46.27);
  the product screen's box (`Admin::product_stays()`,
  `product_box_counts()`) as rendered: RESERVED with its tag, "0 for
  sale · 1 reserved", "Every fish for sale is reserved" in place of "For
  sale now from …", and a box with nothing sold as before; on that light
  page the tag has dark purple words on a pale ground (the stylesheet).
- **ready-rule-test.php** — ONE rule for "ready" (0.46.30, after the
  look-over): a fish is ready only when its Ready to ship day has come
  AND it stands in a Clean Room tank (`Reserve::sellable()`). The rule
  itself (Clean Room, Spa in QT, Spa with Finished QT on record, a tank
  of no known room, before the day; the screen's own word for the tank
  wins; never a READY badge where the room is not known; never "N
  ready" under a badge in the Spa); the product's box (0 fish ready for
  a Spa group whose day passed) and the *Ready now* filter; a hold by
  hand refused with why and what to do; what Requests may offer
  (`Reserve_Shop::offer()`, through the in-memory store with the
  invoice lookup given by the filter): 0 free for a fish ON INVOICE
  (UNPAID) or held by hand, not ready in the Spa; a temporary tank read
  as what it is set up as on Fish groups, for Requests and for a hold;
  the yellow stock notes (no line for fish in quarantine, "the shop has
  more" with the quarantine fish named as not counted and never
  "raise", `stock_lines()`: those lines first, never cut off, "and N
  more", the notes of a filtered list worked out from every open
  group); two unpaid invoices on one group (the On-hold order's fish
  come off its own invoice's tag). 63 checks.
- **ready-review-test.php** — the second review of the one rule
  (0.46.30): the sentence under the product box's counts
  (`Admin::product_box_sentence()`: "Ready now" names the Clean Room
  tank and never the Spa tank with the earlier day; a ready group sold
  out is skipped; fish in the Spa with one on an invoice never read
  "every fish is … on an invoice"; a tank of no known room; before the
  day; no day); `Store::facts_from_stays()` (`ready_total` and `next`
  by the one rule, `next.ready`); the CSV export's groups placed
  (`Admin::csv_stays()`); `Reserve_Shop::offer()`'s `alive` and
  `held_for` (an unpaid invoice's customer, a hold's account) and no
  answer at all when the invoice holds cannot be read (the filter or the
  Invoices section's own lookup fails; right again afterwards); the
  stock notes (an invoice holding more than its Spa group has comes off
  the Clean Room fish; fish sold ahead on purpose; the box of thirty
  "could be sold twice" lines: all there, counted, in a list that
  scrolls, with "and N more"); "N ready" beside an invoice tag only in
  the Clean Room; where a tank line of two groups stands; History's
  "Split" tag and "5 received into Tank 521". 67 checks.
- **old-words-test.php** — the shop's own words on the screens the
  plain-words pass missed (0.46.30, after the look-over). History: the
  sentences for a Finished QT day, a Ready to ship day and a Received
  day set, removed or not known, made from the notes as they have
  always been stored (so old entries read right); the tag
  (`Admin::event_tag()`: Received, Moved, Lost, Shipped, Finished QT,
  Count, Note, a day-setting note tagged with its day, an order's
  "Shipped" / "Back in the tank", an unknown type as stored) and where
  an entry came from (`Admin::event_source_label()`); the page prints
  neither the stored type nor the stored source; the phone's spoken
  "clear" reads "… finished QT today". The badge help: ON INVOICE
  (UNPAID) says you are asked when the invoice is cancelled, READY says
  both halves of the rule, "Ready to ship day passed, still in the
  Spa". The phone's Move picker: a Clean Room building is never flagged
  "in QT", a Spa building counts every group standing in it. "1 group"
  for every Fish groups filter (`Admin::groups_count_text()`). Then the
  search: every text of the plugin a person can read (quoted strings
  and page HTML of every PHP file, quoted strings of every JS file,
  tests left out) holds none of "ready-to-ship", "Ready to ship date",
  "ready date", "cleared date", "sale date", "check-in date", "arrival
  date", "goes on sale", "this batch", and "release / released" only in
  the Coming Soon section. 45 checks. With `--left` it tests nothing
  and prints the texts still worth a second look.
- **invoice-holds-test.php** — fish on a published, unpaid invoice
  (0.46.30) are held for it, never "ready" (`Reserve::state()`'s
  `invoiced`): a fish all on an invoice reads ON INVOICE (UNPAID), not
  for sale yet or for sale; a group of 2 with 1 invoiced stays READY
  with a second, smaller badge and "1 ready"; the tag "1 held for Maria
  Testwell's invoice (12/1/26), not paid yet" linked to the invoice; two
  invoices on one group; more invoiced than alive. Paid (RESERVED as
  before), an order On hold for an invoice (not counted twice), a mix
  of paid and unpaid (RESERVED), IN QT, closed. The Board's lines and
  counters (an "on invoice (unpaid)" chip), the phone's payload, the
  product box's counts. The stock warning only when the numbers still
  disagree, in plain words with what to do — and a fish logged as this
  one until it is identified still warns. Through the room with the
  lookup given by the filter `fishotel_cleanroom_invoice_holds`:
  trashed / withdrawn / draft invoices hold nothing, nothing is stored,
  nothing is written to the shop's stock, reserving off asks nothing.
  The phone's code never asks for the Admin class (not loaded outside wp-admin: a fatal error found on the throwaway site). As rendered: the Board (the chip, the tinted line, the linked tag),
  the Stays tab's State column, the product box ("0 for sale · 1 on an
  unpaid invoice", "None left to sell", the warning) and the
  stylesheet; a line's second badge sits under its row and ON INVOICE (UNPAID) takes two rows there, so the card's columns keep their width; the legend shows ON INVOICE (UNPAID) with its meaning. 59 checks. The real lookup is
  `includes/sections/invoices/tests/stay-holds-test.php`.
- **invoice-review-test.php** — what the review of the invoice holds
  found, kept from coming back. Fish promised more than once are never
  hidden: one fish on two customers' invoices keeps both tags; a 2-fish
  invoice after a split left 1 keeps "2 held"; an invoiced fish lost
  (group closed) still names the customer; a fish a paid order holds
  that is on an invoice too — each with "More fish on invoices than
  are here: …" and what to do (`Reserve::over_text()`), as a short tag
  on a Board line, the whole sentence elsewhere, and on the phone (its
  script draws one tag per invoice); the stock warning never asks for
  more stock over another customer's invoiced fish. The words are true:
  ON INVOICE never says "for sale again" or "withdrawn"; the small
  badge's tooltip says "1 of these 2 fish" or "Every fish of this
  group"; never beside a full ON INVOICE badge; counters say "1 group";
  where a group came from in words; Requests, Stats and Import say
  "ready to ship" and "fish orders". A group still in a Spa tank reads
  IN QT whether free, reserved or invoiced; the product box counts
  groups by their badge. The guards no test caught: holds read from the
  Invoices section itself (a stand-in of its store, no filter), one
  read per set of groups and never another set's, rows of 0 or fewer
  fish dropped, the "needs identifying" hint only when the tanks have
  more, the legend lists ON INVOICE. 44 checks.
- **holds-test.php** — reserved BY HAND, the pure rules (`Holds`): a
  hold made only from fish **ready** (more than ready refused saying how
  many are; none ready; a group not for sale; nobody named); two holds on
  one group; counted with the orders — **the orders first**, the older
  hold before the newer, **orders + holds never more than alive** when
  fish die, nothing for a closed group; the words ("0 ready · 5 reserved
  (#1234; 2 for Mike S. — by hand, today; …)", "5 ready · 2 reserved
  (Mike S. — by hand, 3 days ago)", how long, 14 days stands out); never
  runs out by itself, Release (twice = nothing); **an account's hold for
  that customer only** (account or e-mail; never another customer, never
  another size), taken whole (closed, "taken by order #1240") or in part;
  `Reserve::plan()`'s top rung — a paid order takes it, an unpaid one
  waits (nothing taken, nothing else given, not "tank not known"),
  another customer's order gets no held fish; a typed name only
  suggested to an order of that fish and size that came in after it,
  "Not this order"; the cap of 300 open holds (refused, none dropped;
  only closed holds trimmed); "Mike S." from an account.
- **reserve-holds-test.php** — the same the whole way through the
  stand-in shop and the phone: Reserve… on the phone (not an event, "3
  ready · 2 reserved (Mike S. — by hand, today)", the note, the To do
  list); larger than ready refused; an account picked (named from the
  account, never from what was posted); two holds on one tank; held fish
  read as reserved by the Invoices picker and the Requests job, the Move
  sheet's "not reserved"; another customer's order takes only the ready
  fish; holds not on Pull today; a typed name suggested to the order that
  came in after it, Not this order, **Give them the held fish**; an
  unpaid order of the account waits, paid → takes the hold; another
  customer's paid order never does; **the hold follows its group moved
  to another tank**; fish die → the hold shrinks, never the orders;
  Release; **the tick off hides every hold and refuses a new one, on
  again shows them**; the Board card (the hold, Release, Reserve… only
  where fish are ready, never more than ready), the To do tab's *Held by
  hand* (the question, Give them the held fish, Release), the phone's
  Reserve… only while on.
- **reserve-queries-test.php** — the first read after an order change
  asks ShipTracker's shipments and the Requests offers once per read,
  not per order (30 open orders: 150 single shipment reads → 4 queries,
  no request search per order), with exactly the same reservations and
  Pull today; nothing primed outlives the read; a table that cannot be
  read falls back to one order at a time with the same result.
- **reserve-safety-test.php** — what the reviews found, kept so it
  never comes back, the whole way through the stand-in shop: **switched
  on with an open order whose fish box had gone before (a partial
  shipment), an order shipped before and moved back to processing, and
  an open order past its delivery date — none reserved, marked seen,
  taken out or listed, by a note, completing it, a read or the sweep**;
  a fish whose tank was not known ships and its group is logged later →
  the new group keeps its fish, the line is "not found" (until "It was
  tank…"); an order that came in after the switch-on and left before
  anyone looked → reserved and taken out once; **shipping one order
  never gives its fish to the other open orders** (by its hooks, and a
  box gone while the order still reads open, by the sweep); a request's
  group only in the line's own size; **the write lock** (held → nothing
  done; a dead one taken over and given back); a cancelled order with its
  item on a shipment → nothing written; **a recount between the pull and
  the label is not taken off twice** (the event dated at the ship day's
  start; now for a ship day long past or a group checked in that day);
  the newest open orders read first past the limit; Pull today — an
  order gone before the switch-on ticked with nothing to pick, "Tank not
  known" naming only the fish still here, "N fish today · M shipped",
  no second hint under the feeding line, one row per fish on the To do
  tab; Ignore all; a line split over two tanks by "Pulled from a
  different tank"; "Back in the tank", the Shipped chip, "when they
  ship", a size kept as its slug named as the shop names it; an unpaid
  invoice's order not counted twice by the Invoices section; tracking
  added to a fully reserved order reads no other order, a warm Board
  reads no order at all; what drops the counts (not every order save,
  not a loss on the phone; the tick saved, a group logged).

- **front-desk-feeding.test.js** — the same on the phone, the script run
  against a small stand-in DOM: the Today strip's one line and, opened,
  the reason where the Feed chip would be with no chip to tap; a feed
  ticked before the order came in keeping its tick and saying when; the
  day's list — the fasting block with the reason and nothing to tick,
  not greyed out as an empty system is; the notice at the top; an
  ordinary day showing none of it.

- **medications-test.php** — the editable medication list: the seed IS
  the old fixed list (the same keys in the same order, names, chips, the
  same names to answer to, the five rates — 25 mg, 9.5 mg, 1 ml per
  10 gal, 10 mg, 1 g per 100 gal — equal to `Protocol::DOSE_RATES`,
  copper to a level at 0.692 ml per gallon per 1.0 ppm, Salt typed,
  Chloroquine's three named doses equal to the seeded CQ schedule's
  rates); a medication by its names (whole words, the first named, the
  longer name at the same place, a log note with its working, a retired
  one still found); the lenient reader of what is stored (drops, caps, a
  bad rate makes it typed, a measure only in a unit of the same kind);
  Settings → Medications' operations — add (the key from the name, never
  digits only, nineteen refusals each naming what is wrong, a name
  another medication answers to, the cap), edit (the key and the place
  stay, a changed name or chip is kept as an other name so an old log
  still reads, the copper row re-rated stays the copper product and made
  typed is none), retire and bring back (still read in logs, its names
  still taken); where the list is kept (the settings option, the seed
  until edited, the Numbers and Sizes saves keep it, no stale copy within
  a request, junk reads as the seed); that `Protocol::medication_key()` /
  `medication_label()` / `dose_text()` / `dose_suggestion()`, the to-do
  tick and the store's "last dose" follow an edited list; and the
  store's public calculator's copper figure — present and the same,
  ours edited, ours typed for 10 gallons, absent, no entry of that name,
  another unit, junk in the data, through the filter, a filter that
  throws, the theme's own class.
- **dose-test.php** — `Dose` against `fixtures/dose-maths.json` (the
  file the page's JS is run against too): `round_amount()` (16.608 →
  16.6, 5.125 → 5.1, 1.15 → 1.2 although binary floating point holds it
  a breath low, 0.004 stays 0.004), `display()` (2,500 mg → 2.5 g,
  950 mg → 0.95 g, 99.9 mg stays mg, 999.96 mg → 1 g), the words (levels, rates, a
  measure's plural), and 51 sums — the copper example (100 gal, 2.16 →
  2.40 ppm = 16.6 ml), 100 gallons of Metronidazole (2.5 g), a rate for
  10 or 100 gallons, a rate typed in grams, a named dose, a schedule
  step's rate, the top-up in percent and in gallons (with and without a
  system volume, missing, too much), zero and negative differences, a
  missing or unreadable reading, unknown gallons, a measure, pieces /
  drops / teaspoons, three-decimal levels, typed — each with its state,
  amount, unit, result line, working and note; that the PHP words are
  the JS file's English; that the seeded list gives exactly the fixed list's
  amount AND unit on every water from 1 to 4000 gal (milligrams only
  under 0.1 g); what a schedule step names
  (`step_rate()`, `step_level()`); what is due today per medication
  (day 1, day 2, a day with no copper step, two groups on different days
  — the lower first —, the CQ rates, the first medication a step names);
  today's copper reading (from today with its site time, from yesterday,
  none, the site day rather than the UTC day); the doses logged today
  per water (`doses_today()`: the system's and each tank's, the latest
  of several, not yesterday's, not the other building's, and for copper
  whether it went in after the reading — "Now" is then left empty);
  what "Now" and "Bring it to" start with (`defaults()`); the two waters of a tank's page against
  the in-memory store (a reading on another tank of the building reads
  the system, not this tank; a building reading reads both; the due
  steps of the system and of the tank); what a Save's post turns into
  (`args_from_request()`, `working_note()`: the gallons never from the
  post, a named dose only when it is one, no note without the sum);
  `save_reading()` (logged on the building or the tank, not again when
  it is today's latest, a failing store); and the Board's "last dose"
  text.
- **dose-save-test.php** — the Save through `Front_Desk::perform()`: a
  plain typed dose logs exactly what it always did; with the sum ONE
  dose log whose note is the working (per gallon on the system's 100 or
  205 gal and on the tank's 40, a named dose, a schedule step's rate,
  the top-up in percent and gallons, a typed medication after a water
  change), the gallons the store's whatever is posted, the typed amount
  what is logged; the copper example on the 100 gallon system — the
  reading 2.16 and the dose with its working, each once, the toast
  saying both, the day's "Copper Power to 2.4" and the copper test
  ticked in every tank of the water; saved again with the same Now, or
  when the page's tank has that reading itself: no second reading; a
  reading on the sibling tank 611 fills "Now" for the system but the
  whole-system Save still logs it on the building (621's copper test is
  ticked), once; another Now, this tank only, a reading two days old:
  logged; nothing to add but typed anyway; because a dose has no undo —
  the same post again from a sheet that knew of no dose is refused with
  nothing written and saving again from the refreshed sheet goes
  through (another medication, a tank's water after a system dose, a
  post with no `seen`), "Now" 216 or "Bring it to" 240 refused like a
  plain reading of 216, "Bring it to" 24 asked about first and written
  with `sure`, and at or above the target with no amount the reading
  alone (once; on the tank; never below the target or for another
  medication); a Now that is no number; unknown gallons; a medication added
  in Settings (to a level: no copper reading), a retired one refused and
  not offered; a store whose dose log fails; the Events line and the
  Board's last dose afterwards; and that every label front-desk.js asks
  for is sent.
- **dose-phrases-test.php** — the dose phrases: "copper 2.16 to 2.4"
  and its relatives ("bring my copper up from 2.16 to 2.4", "cu 2.16 to
  2.4", in words, with "ppm"), the target said first ("raise copper to
  2.4 from 2.16" — never a reading of 2.4), the sentence as it was asked
  for ("I need to bring my copper up from 2.16 to 2.4 in the 100 gallon
  system"; "521 needs copper 2.16" stays a reading), "raise / bump / top
  up copper to 2.4",
  "dose copper", "dose metro", "metro for the system", "prazi this
  tank", a name alone, a named dose ("cq loading"), a spoken tank, "the
  100 gallon system" (the building that holds that much; none or two of
  that size ask which tank), a tank that is not in the layout, a dose
  spoken with its amount ("metro 5 g", "copper power 55 ml", "metro 212
  mg"); that a reading is still a reading ("521 copper 2.16", "copper
  2.4", "copper to 2.4" …) and a phrase with anything but dose words is
  read as before; the sentences against `fixtures/dose-phrases.json`;
  then the preview (`Front_Desk::dose_preview()`): the result line, the
  working, the water, Now from today's reading or asked for (also after
  a copper dose — the same sum is not offered again, and a preview from
  before that Save is refused on Confirm), Bring it to
  from the due step (day 1, day 2) or the copper target, the tank alone,
  nothing to add, a named dose, the CQ step's rate, a spoken amount, a
  typed medication, an unknown or offline tank, unknown gallons — and
  Confirm's post through the same Save.
- **medications-admin-test.php** — Settings → Medications' save
  (`Medications_Admin::request()`): the crew without `manage_options`,
  nobody, a wrong or missing nonce (403), an unknown operation and the
  list's refusals (400) — nothing stored each time; add / edit / retire
  / bring back stored in the settings option with every other setting
  untouched; two tabs — a Save from a form drawn before another tab's
  change is refused and stores nothing, a reloaded one saves, and the
  edit form (not the Add form) carries the row's fingerprint; the real `wp_ajax` handler up to its reply; what the panel
  shows (how each is dosed in words, named doses, the measure, "the
  built-in list, unchanged"); the public calculator's figure beside
  ours in each state, absent said plainly; what the Board's Calculator
  is handed (the medications offered, each building's water, a store
  that cannot be read); every label the script asks for is sent; on a
  phone (390 wide) Systems → Settings never scrolls sideways — the
  medication form is one column (a wide field spans no second one), its
  dose rows wrap, its inputs never push it wider, and the workbook
  import's file picker is never wider than its box.
- **dose-math.test.js** — `js/dose-math.js` against
  `fixtures/dose-maths.json`: the same tables and the same 51 sums as
  dose-test.php, plus the page's own spelling of the inputs and
  translated words.
- **front-desk-status.test.js** — the status line run for real:
  `js/front-desk.js` started against a small stand-in DOM (the bar and
  the line in it as `views/front-desk.php` writes them), a clock moved
  by hand, a `ResizeObserver` the test fires and a `fetch` that records
  what is posted. The line is first in every screen's bar — a tank, a
  sheet, and alone on the picker and the day's list, where a tick and a
  refusal are answered in it. A message changes no size: the bar's and
  the line's heights, what the stylesheet is handed and the line's three
  parts are the same before, during and after a message, an error and a
  long one, and the script writes no size or place on any of them. Its
  life: the words, a filled Undo at the left named by what it undoes,
  the thin bar running out; then the same button turns quiet in place
  and the words read "Last: … · 2 min ago"; it stays through a redraw
  and onto a sheet (the Mic sheet too, which does not pass through
  `go()`); the next write replaces it, a "Saved" with nothing to undo
  takes it away; it leaves ten seconds before the server's window ends
  and is offered for its seconds only when the page was told no window.
  The filled and the quiet Undo post the very same request. An Undo
  that has only just come up — after a write, in another's place, back
  after an error, on the message's sheet — takes no tap for 0.7 s; a
  tap on the words or elsewhere on the line never undoes; a write on the
  tank screen leaves the page where it was scrolled to. A phone that
  slept, the clock on and its timers held, is not left with an Undo past
  its time, and a tap on one says "That can no longer be undone."
  without a request. An error keeps an Undo that is still good for after
  (its seconds, or another screen opened), not one whose time ran out
  meanwhile; an undo the server refuses is over, one that never reached
  it keeps its Undo, and so does one refused for what stands since (the
  server sends `keepUndo`: "Undo that first, then …"; fix round 7) — back
  after the error inside its time, the second tap posts the same ids and
  goes through, none past its time; an expired session stays in the line
  until tapped.
  A request that got no answer (fetch itself rejects — Chrome's,
  Safari's and Firefox's words, a request given up on) is said in the
  page's plain words, "not saved" for a write only, never the browser's;
  the Shop App guard's own sentence and a refusal from the server are
  said as they came.
  A tap on the words opens the whole message with its Undo, and Back
  shows the screen under it as it was — the very field, what was typed
  in it. The words for the last thing done (`agoText()`). And the place:
  the bar measured at each render, again through the observer when it
  grows, without an observer at each render and window change; and
  `css/front-desk.css` — the page's foot from `--fd-bar-h` alone, the
  line one fixed height with its words on one line cut with "…", the
  Undo at least 44 px each way, quiet a change of colours only, nothing
  fixed to the screen but the bar, no toast left, no new colour, reduced
  motion respected.
- **front-desk-dose.test.js** — the Dose sheet, the Calculator and a
  dose phrase's preview run for real: `js/front-desk.js` started against
  a small stand-in DOM and a `fetch` that records what is posted. "Now"
  filled with today's reading and its time, "Bring it to" with the due
  step's level; the result line and its working; the amount filled and
  editable ("Use the result"); typing re-runs the sum in place; nothing
  to add; a missing reading; the water (this tank alone has no reading
  of its own); a single rate said, several as chips, the due step's
  rate picked and marked, a named dose; the Top-up switch in percent
  and gallons, too much refused; a measure; a typed medication; another
  medication dosed to a level; unknown gallons; "a dose cannot be
  undone" and "saving also logs the copper reading" before Save; Save
  posts ONE request with the amount as it stands and the sum's inputs;
  the Calculator posts nothing, with a tank, without one, with no
  medication offered; the phrase preview is never auto-confirmed, asks
  for a missing reading and runs the sum on the page, Confirm posts the
  Save by voice, a spoken amount posts no sum, *Open the Dose sheet*
  carries what was said, an unknown tank asks the server again; and
  "Already logged today: …" on the sheet and the preview — per
  medication and water, with "read the level again" only for copper
  dosed after the reading, "Now" then empty and asked for; and because a
  dose has no undo: Save tapped three times before the reply posts ONE
  request, a refusal that carries the screen redraws the open sheet (and
  the preview) with the dose that went in and saving again posts its
  time, "Bring it to" 24 is asked about and posted with `sure` only when
  saved again as it stands, and at or above the target Save posts the
  levels with no amount (the reading alone) — never for another
  medication; and on a temporary tank: the sheet shows this tank only
  ("Whole system" hidden) with the setup's gallons, the sum runs on its
  own reading and its own schedule's level, Save posts `whole` 0; the
  tank picker carries the day's list and the Calculator side by side,
  and the Calculator opens without a tank and from its own address.
- **dose-temp-test.php** — the dose calculator on a temporary tank,
  through `Dose::waters()`, `Front_Desk::screen_from()` and
  `Front_Desk::perform()` on the `Fake_Store`: a slot's waters are its
  own (`own_water`; no system gallons, readings, doses or due steps; the
  setup's gallons; the dose steps of the setup's OWN schedule on its OWN
  day, with no fish in it), a rack tank's are unchanged; the screen
  carries the `dose` block, the medication list, the day's list and the
  setup sheet together; a free slot has no water; a Save posted as
  "whole system" is filed on the tank with the working from the setup's
  gallons and the copper reading, both stamped with the setup; the
  stale-sheet refusal works there; the dose and the reading tick the
  tank's own to-do and no rack tank sees them; a spoken "whole system"
  is that tank; the Temporary area's "last dose" carries the working;
  and a new setup in the same slot starts with nothing read, dosed or
  due.
- **existing-fish-test.php** — "Add fish already here" (0.46.6, schema
  1.7), through `Front_Desk::perform( 'existing' )` and
  `Admin::add_existing()` on the `Fake_Store`: with the section off no
  AJAX action is registered and the facts are null; the schema (an empty
  check-in, the source `existing` on the stays and their events, the
  gate waiting for both ENUM values and for the NULL, the one
  `ALTER … MODIFY checkin_date DATE NULL` that keeps every row and is
  not run again, `schema_current()`); the Replay with an
  "arrived:unknown" arrival and a "cleared:unknown" clear — no date
  guessed, a move back out of the Spa never "cleared today", a date set
  later wins, the undo of a "checkin:" note back to unknown;
  `existing_answers()` for every combination of known / unknown answers
  in a clean tank and in a quarantine one, and every refusal (a future
  date, the year 0026, cleared before it arrived, "still in QT" in
  a clean tank, "cleared, date unknown" in the Spa); the act on a Clean
  Room tank, a Spa tank, a quarantine and a clean temporary tank and a
  free slot, with a product, an unlisted name, an unknown fish (??) and
  a size; then a loss, shipped, a recount, a Clean → Clean move, a split
  (its sister as unknown as the original, source existing) and its
  undo, the check-in and the cleared date set later and undone, a sale
  date without a check-in, a Spa group of unknown arrival moved into
  the Clean Room, Undo of the whole addition (once, and only by who
  wrote it); the day's list (the feeding alone for an undated group,
  the schedule as ever beside a dated one); the product facts (null,
  never "unknown"; a known check-in sorts first); `Stats::existing_stock()`
  (alive / shipped / lost, a split counted once, an undone addition not
  at all, how many were left out); the phone's occupant and choices, the
  Board's words, the Events tab's text and the CSV; the Stays tab's tank
  list and form; and both AJAX endpoints — capability, nonce, the
  missing tables, and 503 until the 1.7 upgrade is written.
- **board-lines-test.php** — the Board's tank cards (`Board_Lines`,
  pure): the order (names natural and case-blind, an unknown fish last,
  the standard sizes' own order then a non-standard size then none, the
  check-in with an unknown one last, the same result from any input
  order); the gathering by fish + size + state badge, the summed count,
  the day as a number, a range, "?" and "9 / ?", another size or state
  kept apart but adjacent (`repeat`), for sale / not for sale never
  mixed, an unknown and a known fish of one name never mixed, two
  unknown fish of one description never gathered (each keyed by its own
  stay), the name printed the product's before a typed one; the foot's
  "No Ready to ship day set yet" count and what a line says of its own dates ("on
  sale … · 1 not set" when a gathered line has a group without one); the
  species filter on a gathered line; then a room on the `Fake_Store`
  with a tank of eight groups moved in out of four Spa tanks — six
  lines, `Admin::totals()` for the room and the building still counting
  stays, the cards' feet adding up to the summary's chip; the quarantine
  tank a cleared group came out of (`Board_Lines::origins()`: a move on
  keeps it, a move back forgets it, a split's remainder has not moved, a
  quarantine temporary tank counts); `views/board.php` rendered — the
  lines, the foot's one link, the opened groups with "cleared from" and
  their Stays links, the badges, the species and area filters, the
  dimming, the summary chips and the building header, and a temporary
  setup's card through the same lines; the Stays tab's `tank` /
  `no_sale` filters (`Admin::narrow_stays()`, `tank_stays_url()`); and
  the phone's tank screen: the same order, eight rows for eight groups;
  and the stylesheet's columns — on a narrow card the name has the first
  two columns up to the badge, on a wide one its own; a long size is cut
  in its column; the ▸ that says a line opens hangs in the card's margin
  and takes no room from the name.
- **short-notes-test.php** — short notes in narrow places: the early
  note's short label ("early (your choice)", for both kinds, never
  longer) with the sentence as its title and behind a tap
  (`Admin::short_html()`: a button, `aria-expanded`, its own id, escaped);
  "own date" / "from its order" with the long form as the title; the
  past-due head on the Board's cards, the Fish groups row, the Shop App's
  Board (`full`), still red, ACTION NEEDED unchanged; Today, To do, the
  product box and the phone's tank screen (rows and the group's screen)
  keep every word; the real Fish groups table's Ready to ship cell is at
  most three lines; the page's click handler and the look (no box, one
  line, a focus ring, the rest hidden until opened).
- **short-note-toggle.test.js** — the page's own click handler on a short
  note's head, run against a tiny stand-in for jQuery: open, closed
  again, open once more; `aria-expanded` and the hidden part agree.
- **bulk-ready-test.php** — 0.46.32: (1) a Ready to ship day earlier than
  28 days after Received (or before the Finished QT day) is no past-due
  case: no reason, no Today line, not in "N more", not on the To do list,
  the board line, the counters, the Fish groups row, the phone's tank
  screen or the Shop App's Board — a grey note (`Past_Due::notes()`,
  "… (your choice)", no instruction) under the day on the Fish groups
  row; every other case (a, b, c, d) unchanged; (2) what customers are
  shown, pinned from 0.46.31 for an early group (`Line_Dates::group()`,
  `Public_Facts::judge()`, plain and with a Coming Soon moment), and the
  customer code never reads the note; (3) the bulk edit
  (`Admin::stays_ready()`): each ticked group gets the one-group edit's
  History entry (`Admin::stay_ready()`, shared), its own Undo, one message
  with how many and each one not changed with why, the single edit's
  refusals said once, refused whole above `BULK_MAX`, the countdown
  reminder once per product, the AJAX action's capability and nonce, no
  stock (a recording stand-in shop with the switch on is asked nothing,
  only note events written, no stock setter in its code); (4) the tick
  boxes, *Tick all shown*, the native date input and Set, the bar at
  phone width.
  After the review: the note's edges (not on the day itself, not with
  Finished QT on the Received day, not in the Spa), the note escaped,
  exactly 500 allowed, the lists cut at 20, "Nothing changed:", a closed
  group and a group Received after the day named and not written, "Look
  again" for a group holding fish for orders, a store that throws on the
  Nth write (the rest still set, a write that went in counted), and the
  request past the nonce ("manual" entry, the flash for the reloaded tab).
- **fish-groups-row-test.php** — a row of the Fish groups tab (0.46.46): every
  button on the line under its group, in their order, the line wraps and is
  never wider than what is in sight, the headings break, the table has no width
  of its own, a long tag wraps (markup and css); the Move box; a part of
  a group writes the same rows as the tank screen's Move (Spa, into and inside
  the Clean Room), all of them is the one whole move; wrong tanks and numbers,
  a group changed since the page was loaded, the same press twice, fish held
  by hand: said, nothing written; one Undo takes a split back.
- **past-due-grouped-test.php** — one line per water and case (0.46.45,
  `Past_Due::todo_list()['entries']`): 59 invented groups in two buildings one
  day past the move are two lines on Today and two closed folds on To do;
  each link shows exactly its groups on the Fish groups tab (`?building=`,
  the case; sanitised, two ticks to clear, a bulk tick box per group, the
  sentence above the table for each case); one,
  two and five days late; the count falls as groups are moved, the last one is
  named with its tank, then the building is gone; several move days; fish not
  due yet in the same building ("2 of its 4 …"); a temporary tank; the other cases word for
  word; a group with two cases; sixty random rooms where no case may be lost,
  doubled or made up; eight then "N more", a building's move always among
  them; the longest names through the Today
  page's 160 cut.
- **past-due-test.php** — ACTION NEEDED (0.46.30, `Past_Due`): the rule
  itself — (a) Finished QT planned and passed while in a Spa tank, not on
  the day itself, not before Received, not once recorded; (b) the Ready to
  ship day come while in a Spa tank, not in a Clean Room tank; (a) and (b)
  together; (c) no set day and the suggested day passed (a set day before
  Received counts as none), not on the day itself; (d) in a Clean Room
  tank with no Finished QT day (status in QT, finished QT on an unknown
  day, READY too); never a closed group, one with no fish left, one with
  no Received day — with each sentence word for word; the planned Clean
  Room day comes from `Line_Dates_Shop::plan_for()` (the default plan and
  a building running 14 Day CF) and is a staff day only: the customer's
  pill never carries it (its "Finished QT" is the Ready to ship day), and
  the Fish groups tab still shows the real Finished QT day;
  through the in-memory room: nine groups, each case and the ones that
  are never past due; it goes away when the goby moves to a Clean Room
  tank, the wrasse gets its day and the angel its Finished QT day;
  nothing stored; the Fish groups tab's filter (all / record) and its
  rows (the tag, the sentence, the red line instead of the amber
  warning); the Board (the red "N past due" counter linking to the
  filter, the old amber counter gone, the marked cards, the tag under the
  badge in its own cell, the legend); Systems' To do tab (one line per
  group linked to its row, ONE line for the old fish); the phone's
  occupants; the product box; the Today lines (the most overdue first,
  red, under Fish room, linked to the group, 160 characters at most, the
  (d) ones as one line with a count, eight then "N more", replaced never
  doubled, the Today page's 24 lines); the customer answer: six keys,
  no Clean Room day;
  the stylesheet's colours measured (4.5:1 and more on the dark page, the
  light product screen and the dark admin look). Section 13, the review
  fixes: (a) reads "Clean Room move was due" and never asks to type a
  Finished QT day; never (a) for a group no longer in QT (P7); (b) for a
  finished group back in a Spa tank and for one whose Finished QT day was
  typed in the Spa, not for a set day before Received; (e) `early` in a
  Clean Room tank (under 28 days, before Finished QT, the days setting,
  not on the day itself); the IN QT badge in a Spa tank whatever the
  status, RESERVED for a sold-out unrecorded Clean Room group; (c) old
  fish as ONE count line (`?past_due=suggested`) unless on an invoice or
  an order; the counter counts offline tanks; `where_of()` (P16, P17);
  one sentence per Board line (P20); a long name cut (P33); the room
  passes each building's plan (S2); the phone's occupant row draws the
  tag (J3); the legend names the customers' "Finished QT"; the merged
  Settings words and the version constant (G1–G3); the dark counter and
  Today lines never link blue.
- **temp-guards-test.php** also checks the room is read once per request
  (C2: the To do count and the Today lines answer from what was read).
- **past-due.test.js** — the phone's marked row (`occupantClass()`) and
  the amber "ready date passed" left out where the red line says it
  (`lateShown()`); the tank screen's rows and the group's own screen
  both draw the whole red sentence.
- **line-dates-test.php** — the invoice line dates (0.46.30, built as 0.46.28; sections
  13–16: Received, Ready to ship and the origin — the plan's "Move to the
  Clean Room" day for each seeded plan (a staff day: `plan_for()`), a
  setup counted from its own start, a plan with no move; each group's
  Ready to ship as came / planned (in a QT tank, a sale day short of 28
  days, no sale day, the records cannot vouch, a Coming Soon fish, no
  plan, shipped before and after its days, cleared only after it went, a
  closed group), and **no key naming the Clean Room day** in `group()` or
  `combine()`, even when an older group() hands one in; a line over two
  groups (the latest Ready to ship day); the six answer keys; origins cleaned and distinct; on an order: two
  origins, none, one, the setting off (never read), nothing private, no
  "release" in any answer, the building's plan changed to 14 Day CF and to
  Trifecta; the setting on by default and its list;
  `Line_Dates`, `Line_Dates_Shop`, `fishotel_cleanroom_order_dates()` /
  `fishotel_cleanroom_invoice_dates()`): one group judged — released
  (the fish page's strict rule), a Coming Soon observation, a QT tank
  with a sale date, without one (check-in + 28), with one short of 28
  days or already past (no expected day), clean water not released yet,
  the cases the records cannot vouch for (checked in only), no check-in,
  a closed or empty group, and a line that has left (released only when
  its fish came out on or after the sale date; never "expected"); a
  line's groups (the full reservation wins over the Invoices link, part
  placed takes the link, part placed with no link and refunded to
  nothing give nothing); one line over several groups; the answer's
  five keys and its name read as the theme reads it. On the in-memory
  store and a stand-in shop: an order's invoice fish lines keyed by item
  (a kept-whole invoice's fish "<item>:1" behind a credit), a shop line
  and the Adjustment not keyed, five lines over three groups read in ONE
  `stays_by_ids()` call (never the decoy group), the same answer again
  with no read, nothing private in the answers; **the case that broke
  theme 1.34.0** — the customer's group held whole, a free group of the
  same fish released on other days: the fish page's answer names the
  free group, the invoice line its own; pending payment → the Invoices
  link, the owner's reservation over it, a dead fish's line; cancelled,
  refunded, failed, draft and combined-box orders; a shipped line's
  history from its sold event; a swap, an edited sale date, a move into
  clean water and the sale date passing, a refund — each on the next
  call; an invoice's own page keyed by its JSON rows (a credit, a note,
  a typed fish and the Adjustment skipped, a name with `<`, `>` and `&`
  read back), a renamed line, a JSON not written from these lines, a
  hand-made invoice, the Invoices section off; the switch off and the
  section off: null with no order loaded, no store call, no query.
  Review fixes: a shipped fish is "released" only when its group was
  cleared before the fish went (never from a QT tank, never cleared
  after, never a sale date before the clearing); with no sold event yet
  (the "completed" e-mail) the live rule as of the ship day, a closed
  group nothing (a dead fish stays blank after completion); a bought
  invoice's page answers from its order (a pick, a split, a kept-whole
  line while unpaid, a hand-made invoice once placed; a renamed order
  line, one fish line fewer and a refunded order give nothing; a
  cancelled order gives the link back); a line linked to a group with
  fewer fish gets nothing; combine() drops the expected day when one
  group has none; one Invoices line more than the JSON rows gives
  nothing; a breaking store is caught; ShipTracker read once per order,
  the fish meta primed in one call; `stays_by_ids()` caps at 500 groups
  and trusts the installed table version (no SHOW TABLES).
  Section 17 (review of the three days): a cleared day before the
  check-in is never a reached day; the first move step by day; a renamed
  move step ("Move to CR"); Trifecta's day = the end of its plan; a plan
  of feeding alone gives none; a setup started before the fish came
  counts from the check-in; a sale day typed before the check-in gives
  the suggested day; a shipped line keeps the days of the day it went
  (pure, and on the records: cleared and its sale day moved after it
  shipped — the same days, the sale-day notes read once); a group with
  no Ready day leaves the line none; never a day both reached and
  planned; origins: a script's text dropped, box and section labels
  hidden (`origin_hidden()` lists them), a long place cut at a word with
  "…", listed in check-in order, the setting missing from the settings
  = on; a temporary tank's setup, no tank → the default plan; a
  re-identified group gives no dates; `stay_origins()` selects only the
  origin, never the supplier, at most 500 groups; `sale_note_events()`
  one query; the Settings tab escapes both lists;
  `fishotel_cleanroom_dates_shown()` on / off / section off.
  Section 18 (the owner's "wiggle room", 0.46.30): three groups each with
  its own Clean Room day (moved on time, moved late, still in the Spa) and
  each one's planned move day; an order and an invoice over them; every
  public answer has exactly the six keys; none of the five Clean Room days
  appears in any written form (Y-m-d, MM-DD, MM/DD, M/D, MM-DD-YY,
  MM/DD/YY, YYYYMMDD, "Nov 13", "November 13", the timestamp), nor any
  "finish", "clear", "move" or "clean room" word; the customer's day is
  still the Ready to ship day (reached, planned, and for the late group
  the day it was ready); the staff still have the real and the planned
  days; `group()` / `combine()` carry none; the contract, the builder and
  the Settings words. The store calls of one order drop `buildings` (no
  planned Clean Room day is worked out for a customer).
- **medications-admin.test.js** — the pure parts of
  `js/medications-admin.js`: what 100 gallons take at a rate (the
  editor's hint), the rates the Board's Calculator offers, its sum.

## Known limits of the missed steps (0.46.39)

Accepted as they are (the section README, *Known limits*); the tests hold
them so that a change is seen, and none of them may turn a line red or
hold a group:

- the "move was due" date after a schedule changed more than once around
  the move day: the day a To do asked the move, the change day when the
  new schedule's move day is behind (A36); changed two times or more after
  the move day, it may move one day later, once (I11 in the invariants,
  seed 992558; missed-cases6 G pins H1 and H2);
- a dose no To do showed on a change-and-back day, not given, can move the
  bath a day; a building changed back to a schedule after its run's days
  starts no run (A36 g1, g2); a change into a schedule whose fluke
  treatment has a dose on day 13 or later can move the second dose and
  the bath; the finish tick on again after the bath day dates a past-due
  group again; the evening a building is first switched onto a schedule
  with a run asks no dose of it (the next morning does; switched off and
  back on again while that run is open, the evening can ask it);
- at most 500 closed groups are read for the Not checked list; a group
  put in late and dated back can show a red line about a dose due before
  it was put in, from the day it is put in;
- a dose logged on the day the water left a schedule counts for that
  schedule's run whatever the hour of the switch (missed-cases6 F); "log
  it now" on the move day itself, before that day's To do, moves nothing.

## The order page in a browser

The suite has no browser, so the widths are held two ways: the
stylesheet's numbers are added up in order-view-test.php, and a real
browser measures the page when somebody asks it to —

```
mkdir /tmp/order-page
php includes/sections/clean-room/tests/order-view-test.php --harness=/tmp/order-page --jquery=/path/to/jquery.min.js
google-chrome --headless=new --allow-file-access-from-files --window-size=1280,900 \
    --virtual-time-budget=4000 --dump-dom file:///tmp/order-page/entry.html | grep -o '<pre id="fh-result">[^<]*'
```

(`entry.html`, `numbers.html` and `bag.html`: an invented order of 15
lines with three-digit counts and a long name, inside a frame as wide as
wp-admin's.) `tests/order-view-measure.js` — loaded by those pages, not
run by the suite — writes what it found as JSON: for Entry, Numbers and
Entry with "More columns", whether the table fits its wrapper and the
page its window, the width every shown column got, which number boxes
or column heads cut their own text off, and whether the form posts the
same fields with the same values in every view (`same_fields`). As
built: at 1280 px the table has 1045 px, Entry fits with 210 px for the
fish (274 in bag mode) and still fits with "More columns" on (139 px
for the fish, no head cut off — `heads_cut_more`); at 1024 px it has
789 px and Entry fits with 171 px, the scientific name under the fish
(`sci_seen`); nothing is cut off; "More columns" and Numbers at 1024
scroll, as the stylesheet says they may. The same pages hold two fish
that went one per tank last time (`offer`): the line of 93 gets its
offer in words and no rows, the line of 3 gets three dashed rows, no
line's `split` field holds anything (`fields_before`) — and one press on
*Use this split* writes that one plan (`fields_after_use`).

## By hand, once, on a real site

Since 0.46.30 (the plain-words pass) some words quoted in the steps below
read differently on screen: the page is called **Systems**, the Stays tab
is the **Fish groups** tab, a group's days are **Received · Finished QT ·
Ready to ship**, the badges read IN QT / FINISHED QT / READY, a planned
day reads "ready 12-08-26", and *Release* on a hold is **End hold**.
`WORDING.md` of that step lists every old and new wording; step 43 below
walks the new words.

1. FisHotel Tools → Dashboard → enable **Clean Room**. The six buildings
   and 22 tanks must appear on the Board; the Stays, Events and Settings
   tabs must open. Reload any admin page with the query monitor: the
   section runs no query of its own on an ordinary request.
2. Settings → *Print tank labels*: a sheet of QR labels, one per tank.
   Scan 521's with a phone: the login page (if logged out) and then the
   Tank 521 screen with the title "Tank 521 · Spa · Building 500 · 20G
   long · shares water with 511, 512, 513, 522, 523, 524". Close the
   browser and scan again three days later: still signed in (the label
   login's cookie lasts about a year).
3. Arrival → type "paj": suggestions from the quarantined-fish products;
   pick one, qty 4, Save. The row shows 4 live · in QT · day 1, above the
   folded "Today · N to do ▸" line; the status line — the first row of
   the button bar, above Lost / Shipped / Move — says "4 × … in Tank …"
   with a filled "↶ Undo" at its left and a thin bar running out for
   10 s; nothing on the screen moves when it shows, and nothing when the
   bar runs out: the Undo turns outlined and the words read "Last: … ·
   just now". It stays until the next write (open a sheet: it is still
   there, first in the sheet's bar); a tap on the words opens the whole
   message; its Undo removes the arrival (a compensating event, visible
   on the Events tab); tapping Undo twice changes nothing more.
4. Tap "−1 lost" on the row (the first button under the title): 3 live at
   once, Undo works. Mic → "lost one cardinal": the preview reads "1 × …
   lost in Tank 521" and confirms after the countdown.
5. Occupant → Dates: set the check-in date to yesterday first (the daily
   copper test starts on day 2). Mic → "521 copper 2.4": tap the "Today"
   line — it opens on Cu 2.4 and the *Copper test* chip is already
   ticked; it stays open after Refresh.
   Tap another to-do chip: it ticks and stays ticked after Refresh.
6. Move (with one group in the tank it goes straight to "Where to?") →
   chip *bullying* → Tank 121: the toast reads "… moved to Tank 121 ·
   cleared today · bullying", the Board shows it in 121 as cleared with the
   cleared date = today and "No Ready to ship day set yet" (no date chosen yet), and
   the Events tab shows "moved Tank 521 → Tank 121 (bullying)". From 121,
   Arrival must offer only Spa tanks; a second Move 121 → 122 does not
   say "cleared".
7. Occupant → Dates: set the cleared date to yesterday, then to the day
   before — each sticks (the Stays tab agrees); *Not cleared*, then a date
   again — it sticks. Set the check-in date a week back: the day number
   and the "suggested" sale date move with it.
8. Stays tab: Lost / Shipped / Count / Cleared… / Sale-ready… / Move…
   reload with the new numbers (Sale date… opens pre-filled with the
   suggestion); Edit → Check-in writes a `checkin:` note;
   Export CSV opens in a spreadsheet with no formula execution; on a stay
   linked to a product and with a sale date, *Coming Soon* sets the
   product's `_fh_release_datetime` to that date at 09:00. Events tab:
   Undo on a loss row writes the compensating event and the row then says
   "undone"; the Board card lists what is still due today under the
   to-do count.
9. On that product's edit screen, the *Clean room* box lists the stays;
   `fishotel_cleanroom_product_facts( $id )` (e.g. from a mu-plugin)
   returns the same numbers — and `null` for a product with no stay.
10. Species tab → Add species: a name, a scientific name, per box 8, a
    price; it lists with 0 open stays. Type the first letters in the
    search box: it is found by name and by scientific name. *Link
    product* → type a product title → pick it: the row shows the product
    link. Front Desk → Arrival → type the species' name: it is offered
    once (not twice when its name is a product's title).
11. Fish orders → New fish order: supplier, origin, box mode, tariffs / flight /
    import fees; two lines picked from the suggestions (the worth
    prefilled from the species' price), ordered / received / price;
    Save: the ref reads `2026-1`, the computed columns and the stats
    block fill in without a reload, and the numbers match the workbook
    for the same inputs (the box fraction, fees per box, landed, per
    fish, suggested price to the nearest 5, margin, worth?, fill /
    survival / DOA rates, the two DOA costs). Settings → Box rates →
    add a row for that supplier / origin; back on the order, Boxes 2 →
    *Suggest* fills the import fees with 2 × (per box + re-ox).
12. *Check in received fish* → confirm: the alert names the stays and
    tanks; the lines now show "stay #N", live / survived / sold, and the
    Board shows the groups in the Spa with supplier / ref / landed cost
    on the Stays tab. Click it again: "Nothing to check in". Record a
    loss on one of them from the phone: the line's survived drops.
13. Stats: the year's orders, the weighted card and the "as the
    spreadsheet averaged them" card (the latter the unweighted average
    of the batch rates), by supplier / origin / species group. Export
    XLSX on Fish orders, Species, Stats and Stays: Excel opens each
    without a repair prompt, a species named "=1+1" shows as text.
14. Settings → Treatment schedules: the picker lists 14 Day CM (default),
    14 Day CF, Xtra 14 Day CF, CQ and Trifecta; pick CQ — the editor shows
    its steps; Add "Mine" — a template with the daily feeding alone;
    Rename it, Make default, Delete it (the default goes back to 14 Day
    CM); edit a step of 14 Day CM, Save, Reset — the workbook's schedule is
    back. Layout: Building 500 shows "205 gal system"; set its schedule
    to CQ and Save; the Board's building header reads "205 gal system ·
    CQ" and the to-do of a tank in 500 follows CQ (a day-3 group gets
    "Chloroquine 40 mg/gal") while a tank in 600 keeps the default.
15. Front Desk on 521: the title line ends "· 205 gal system · schedule
    CQ"; open Today → Dose: chips, the amount, "Whole system — Building
    500 · 205 gal system" preselected, tap Metro — the unit reads g and
    the chip "Suggested: 5.1 g" fills the amount; Save: the toast
    "Metronidazole 5.1 g · Building 500, whole system" with no Undo. On
    523 the Today strip's Metronidazole chip (a day-2 group) is already
    ticked; on 611 it is not. Dose again with "This tank only": the toast
    ends "· Tank 521". Events tab: the two dose rows read like the toasts,
    the system one under "Building 500"; the Board's header for 500 shows
    "last dose: Metronidazole …".
16. Settings → Import workbook: upload a .txt — refused with the reader's
    reason; upload the FisHotel-2026.xlsm — the preview table (species to
    create, orders with their lines and log rows, box rates, the stays
    estimate for the last 45 days) and the reader's warnings folded away;
    the file sits in wp-content/uploads/fishotel-private/ under a random
    name and the folder's URL answers 403; Import now with the defaults:
    the result lines, Species / Fish orders / Stats filled, the recent
    batches' stays on the Board with supplier, ref and landed cost, the
    treatment logs on the Events tab under Building 500 / 600, Settings →
    Box rates filled; the file is gone. Upload the same file again and
    Import now: every count but the species updates is 0, nothing new on
    the Board or the Events tab. Upload and Discard: the file is gone.
17. Sale dates. Fish orders → an order with checked-in fish: the *Goes on
    sale* card shows an empty picker and "suggested <check-in + 28>";
    click the suggestion — the picker fills, nothing is saved; reload —
    still empty. Pick a date in the past and Save: the notice "Order … goes
    on sale … (was not set)", the line "Applies to N groups still in tanks
    — for sale since …", the Fish orders list's *On sale* column shows the
    date, FisHotel Health → Log has "Sale date of fish order …
    changed by <you>: not set → …". The Board: those groups read *ready*,
    the ones still in the Spa with "still in the Spa", the summary chip
    counts them. Post a bad date (for example with the browser's dev
    tools): "… is not a date. Nothing was changed." Clear: back to "not
    set", logged.
18. On a product with one of those groups, the *Clean room* box: the row
    shows the order (linked), tank, check-in, live, the picker on the
    batch's date "from the batch". Update the product without touching
    it: no new event on the Events tab. Change the date and Update: one
    "Ready to ship day set to …" entry, the row now says "own date" with *Use
    the batch date (…)*; the order's card lists the group under "These
    groups have their own date". Tick *Use the batch date* and Update:
    "own Ready to ship day removed (the fish order's day applies)". Quick Edit the
    product from the list: no event. The shop page of the product does
    not change by itself (stock and visibility stay as they were).
19. Sizes. Settings → Sizes: the standard list is the terms of the
    product attribute that matches "size", in the attribute's own order,
    with a link to Products → Attributes (or, without such an attribute,
    a plain list to type); "Sizes in use on products" lists every size
    value the fish products' variations carry, with how many products
    use each, the ones that are not standard first. No product changes.
    Order page: a Size dropdown per line; check in — the stay shows the
    size beside its species on the Board, the Stays tab and the phone.
20. Percent of a box. On a received order type Box # and "% of box" on
    two lines of box 1 (60 and 35): the Boxes card reads "Box 1 · 95% ·
    about full" and "Boxes by the percents: 0.95 · Boxes field: …" as
    you type; Save — the landed totals split the flight and import fees
    60 : 35. Type 600 in a percent: the save is refused, nothing saved.
    Start a new order for the same supplier and origin with the same
    fish and size: "suggested N% (from 1 order)" under the empty
    percent — a tap fills it, nothing is saved until Save; a draft shows
    the "How full" line. Settings → Box shares lists the rows; change
    one, forget one.
21. Unknown and mislabeled fish. Order page: tick ?? on a new line and
    type "small wrasse" — it reads "?? small wrasse"; give it a
    received count, a size and a percent, Save, Check in: the stay is on
    the Board as "?? small wrasse", the Board's summary has "1 needs
    identifying" (a click opens the Stays tab filtered to it), the
    Fish orders list and the order title say "?? 1 to identify", and
    Settings → Box shares has no row for it. Phone, on its tank: the
    row says "needs identifying"; tap it → Identify → type the real
    fish, pick it, a size, Save: the toast "Identified: ?? small wrasse
    → … · the fish order line follows", no Undo; the Events tab has
    "identified: ?? small wrasse → …" with your name; the order line
    has the fish, its scientific name and size; Settings → Box shares
    now has its row. On another checked-in line, Stays tab → Correct
    fish… → another fish: the order line shows "arrived labeled: <the
    old name>"; correct it again — the label does not change. Move 1 of
    a group of 3 to another tank (a split), then Identify the 1 as
    another fish: the fish order line keeps its name and shows "[part of this
    line is … — stay #N]"; identify the other 2 as that same fish: the
    line follows and the note is gone. Phone → Arrival → "Unknown fish
    (??)": a "??" group with no product.
22. Stats: By supplier and By origin show "Mislabeled" (N of M · rate)
    and "Not identified yet"; the XLSX has the four columns on Orders,
    By supplier and By origin, the stays export a needs_id column, the
    orders export needs_id and label_name on Lines.
23. Doses. Settings → Medications lists the seven built-in medications
    ("the built-in list, unchanged"), copper as "0.692 ml per gallon
    raises the level by 1.0 ppm" with the store's public calculator's
    figure beside it ("the same figure" — or that the theme's data is not
    available here). Log "611 copper 2.16" on the phone, open 621 (same
    building, 100 gal) → Today → Dose + → Copper: Now 2.16 with its
    time, Bring it to the due step's level or the copper target; set it
    to 2.4 — "Add 16.6 ml Copper Power" / "100 gal × 0.24 ppm × 0.692",
    the amount 16.6 ml. Save: the toast names the dose, the system, the
    working and that the reading was logged already; the Events tab has
    ONE new dose row with the working and no second reading; the Board's
    header for the building reads "last dose: Copper Power 16.6 ml (2.16
    → 2.40 ppm, 100 gal) …". Dose → Metro: "Add 2.5 g Metronidazole" /
    "100 gal × 25 mg"; *This tank only* → the tank's gallons; Top-up →
    25 % → 625 mg. Calculator (phone and Board): Metro, 55 gallons →
    1.4 g; nothing appears in the Events tab. Mic (or the typed box):
    "bring copper from 2.16 to 2.4" → the same result and working, no
    countdown, Confirm; "521 copper 2.2" is still a plain reading. Edit
    Metronidazole (add a measure "scoop = 0.5 g"), add a medication,
    retire one: the phone's chips follow, the result reads in scoops,
    the retired one is gone from the chips and its old log rows still
    read.
24. Temporary tanks. The Board has a **Temporary** area with six free
    slots (TEMP 1 · 901 … TEMP 6 · 906); Settings → Layout shows them
    with *Add a slot (TEMP 7 · 907)*; *Print tank labels* prints one
    label per slot. Scan (or open) a free slot's label: "Nothing is set
    up here — Set up". Set one up from the Board: *What is it for?* →
    "bacterial infection" picks Trifecta and lists its steps with their
    days before anything is saved; without a kind the save is refused;
    as Quarantine with 10 gallons it appears on the Board with its
    kind, purpose and "day 1", and on the phone's tank picker under
    Temporary. Its label now opens its screen. Settings → Treatment
    schedules → Trifecta: change a step's day — the tank's schedule does
    not change; on the tank, *Schedule* → +1 day on a step — the
    template does not change.
25. Fish in a temporary tank. Arrival sheet: the quarantine temporary
    tank is offered beside the Spa tanks, a clean one is not. Move a
    Spa group into the quarantine one with the *hospital* chip: not
    cleared, its QT day unchanged, the tank's own day beside it. Set up
    a second slot as Clean; move a quarantine group into it: the sheet
    says it clears and asks ("Move and clear"); the group is cleared
    today. Dose on a temporary tank: no "whole system", the sum
    runs on its gallons and its own schedule's steps. *Take down* with fish in it is refused ("move
    the fish out first"); empty, it is taken down, the slot is free,
    Board → Temporary → History shows it with its treatment as it was
    run, its doses, readings and the groups that passed through; a new
    setup in that slot shows none of the old ticks or readings.
26. To do. The **To do** tab (and *Today* on the phone's tank picker):
    one block per Spa building and per temporary tank; with fish in
    three tanks of one building each due dose and test is listed once;
    *Done* on a line — every tank of that building then shows it ticked
    on the Board and on its phone screen; "521 copper 2.4" on the phone
    ticks the building's copper test; a whole-system dose ticks its
    step; *All fed* ticks the feeding of every tank; the count at the
    top goes down and reads "All done" at the end. With the Today
    section on, its page and the dashboard widget say "Tanks: N things
    to do" with a link to the tab.
27. Stats → Compare years: the last two years with orders are ticked;
    each supplier has a row per year and, under the later one, the
    change (fish and percent, rates in "pts"). Tick a year in which a
    supplier had no order: that row is dashes, not zeros, and so is the
    change next to it. Export XLSX: four sheets; the CSV is one table.
28. Stats → Species: a row per fish of the year; click "Landed" — the
    most expensive first, again — the cheapest; search a group name;
    "All years" lists a fish once per year. A fish whose survivors are
    not typed reads "survivors not known yet", not a loss.
29. Stats → Prices to raise: the fish priced under what their latest
    order suggests, the biggest gap first; the suggested price equals
    the "Suggested" of that fish's line on its order page. Tick "Show
    all fish"; filter by a supplier — the costs are then that
    supplier's. Nothing on the page saves anything; no price changed.
30. Stats → Real sales: the statuses named at the top are WooCommerce's
    paid ones plus "Shipped". Compare a linked product's units and
    revenue for the year with WooCommerce → Analytics → Products (same
    statuses; a refund made in another year than its order is the one
    difference). A fish sold but not landed that year reads "no landed
    cost in <year>", with no profit. "Not matched" lists what is no
    species — link one of those products on the Species tab and reload:
    its sales moved up, without a Refresh. "How it adds up" balances.
    Complete a pending order, wait a minute (WooCommerce updates its
    tables in the background) and reload: it is counted. Refresh reads
    again at once. Settings → Sales statuses: untick "Shipped", Save —
    Real sales names the shorter list and its figures drop; "Back to
    the suggested list" restores it.
31. Add fish already here. On the phone, open a Clean Room tank: the
    bar has **+ Add fish already here** under its six buttons. Pick a
    fish, 2, leave the three questions on **Unknown**, Save: the toast
    says "… added to Tank 121 (already here) · Received: unknown ·
    Finished QT: day not recorded" with Undo; the row reads *cleared*, "day ?",
    "Received: unknown", and its sheet "added as already here". Dates →
    set the check-in date: the row shows its day. Undo in the status line
    takes the whole addition back. On a Spa tank the second question
    offers **Still in QT** (the default) or a date, and the row says
    "treatment day unknown — set the Received date"; the building's To do
    is as it was. The Stays tab's **Add fish already here** does the
    same for the tank picked (its *Cleared on* hint follows the tank).
    Stats → By year: the card *Fish already here (added by hand)* with
    what is alive, shipped and lost and how many were left out. The
    product's page in the shop shows nothing new.

32. Import lines. Fish orders → *New fish order from pasted lines / a file*:
    the new order opens with **Import lines** showing, "This is what I
    ORDERED" on. Type the supplier, paste the supplier's price list
    with your order quantities filled in (title rows and all) and press
    *Read it*: the preview says "N of M rows have an order quantity",
    lists only those rows, each with *matched: …* or a flag, the size
    lifted out of the name when it is one of your sizes, and the foot
    counts lines and fish. On a sheet that also has a *received* column,
    give one fish an order quantity of 0 (or none) and a received count
    of 1: its row is listed with "arrived without being ordered", the
    summary ends "· 1 more arrived without being ordered", and after the
    confirm its line reads ordered 0 · received 1 — with and without
    *These fish have arrived* ticked; a row with neither number is not
    listed, and neither is a sum under the received column with no fish
    beside it. A sheet whose headings nobody knows shows a
    dropdown above each column: set the fish and the quantity, leave
    *Remember this layout for <supplier>* ticked, confirm. The order is
    saved as *ordered*, every line with received empty and its `[code …]`
    under it; Settings → *Saved import layouts* lists the layout. Paste
    the same sheet on the supplier's next order: "Using the layout saved
    for …" and no dropdowns; on another supplier's order it only offers
    it. When the boxes land: *Copy the instructions*, give them to a chat
    assistant with the invoice PDF, paste the block back under "This is
    what ARRIVED": four groups, the fees, "The rows add up to … — the
    invoice says …", and the foot "Ordered … · arrived … · N% filled · K
    kinds did not come". Confirm: received is written, the lines that
    did not come stay at 0, extras are appended, nothing is checked in;
    Stats → By supplier shows that fill rate. On a day without a file:
    *Received: all as ordered* fills the empty received fields, Enter
    moves down the column. As a shop manager who is not an administrator:
    pasting works, the file picker is not offered. Save an order of 150
    lines, reload: all 150 are there.
33. Entry and Numbers. Open an order that is *ordered*: it opens in
    **Entry** — # · Fish · Sci name · Size · Ordered · Received · Cost ·
    DOA · Box # · % of box · Tank — and at a 1280-px window nothing
    scrolls sideways. Type a received count and press Enter: the next
    line's received. Tab at the last line: the top of DOA. Tick *More
    columns*: Per box, Srv'd and Code appear and the row STILL fits the
    1280-px window; reload — still ticked. Zoom the browser to 125%: the
    Sci name column goes and the name reads under the fish.
    Switch to **Numbers**: the panel of boxes, then shop price · landed
    per fish · 400% · profit · margin · Worth it? · revenue · survived ·
    live · sold, nothing to type; a fish whose product has a price shows
    it (hover: where it was read from), one without says "no shop price
    yet" and the panel counts it. Click a pencil, type a price, Save: it
    shows in italics and the profit follows; empty it, Save: the shop's
    price is back. Change the product's price in the shop and reload the
    order: the line follows. Put the product on sale: the line keeps the
    regular price. Set the order to *closed* and Save, then change the
    product's price again: the closed order's profit and revenue do not
    move, and neither does its year on the Stats tab. Save from Numbers, switch to Entry: every
    count is as it was. Open the order as another user: their own view.
34. Split. On a line with 6 received and 1 DOA click **Split**, then
    **1 per tank**: five rows, one fish each, over the next empty Spa
    tanks of the order's building; "5 of 5 placed"; Save. Try 2 + 2 + 2:
    the Save is refused with the line and the reason. **Check in
    received fish**: the message names the tanks the line was split on
    into; the Board shows one fish in each; the Events tab shows the
    arrival of 6, the DOA loss and one move per further tank. Lose a
    fish in one of those tanks on the phone: the order line's live and
    survived drop by one. Undo a split from the phone within the window:
    the fish is back in the first tank's group. Click *Check in* again:
    nothing is created. Put the same fish on the next order, with the
    same count or fewer: its line opens the split by itself as a
    PROPOSAL — dashed rows, one per tank — and a Save now plans nothing
    (reload: still only offered); press **Use this split**, Save, and it
    is planned. With MORE fish than last time the offer says so and lays
    out nothing. *Keep together* takes it away, and after a check-in
    kept together the offer is gone. Two lines, the first left on auto,
    the second split "1 per tank": after the check-in no tank holds both
    lines.
35. A fish of a fish order in the fish search. On a fish order that is
    not closed, type a line for a fish that is no product and not in the
    Species list — "Golden Sample Tang", with a scientific name — and
    Save (or import a sheet and leave such a row on *use as typed
    (unlisted fish)*). On the phone open a quarantine tank → Arrival and
    type "golden": the fish is suggested, with its scientific name and
    "on fish order <ref>", under any product or Species-list fish that
    answers as well. Pick it, Save: the tank's group is "Golden Sample
    Tang" exactly as the line spells it, with no product, and the
    Stays tab shows the order's ref beside it; the Species tab has no
    new row and the shop no new product. (That group is linked to no
    line: do NOT also press *Check in* for that line on the order — it
    would put the same fish in a tank a second time. The fish of a fish
    order normally go in through its Check in.) The same from *+ Add
    fish already here*, from Identify on a "??" group, and in wp-admin
    from another order's line (its scientific name is filled in), from
    the Stays tab's *Add fish already here* and from *Identify*. Type
    the same fish in other capitals on a second order: still suggested
    once, in the newer line's spelling. Set the order to *closed* while
    the fish is alive in a tank: it now says "in tank <number>"; once
    the group is empty it is no longer suggested. Add the fish to the
    Species list (or give it a product of that exact name): it is found
    as that — "list" / the product's id — and only once. A "??" line is
    never suggested. On the Requests page (as a customer) type "golden":
    a fish that is only on a fish order is NOT suggested there. With the
    phone in flight mode the search simply suggests nothing, as before;
    the Shop App's PIN screen is as it was.
36. Fish with no product yet. Put a fish the shop has no product for on
    a fish order (type it, "use as typed"), in two sizes, and Save: both
    lines carry *no product yet* in Entry and in Numbers; type a planned
    price with the pencil and Save: the tag stays. The Fish orders list
    says *1 without a product* beside that order; the Board has the chip
    *N fish with no product yet →*. All three lead to **Species → Fish
    with no product yet**: one row for the fish, both sizes, the order
    by its ref, the planned price. Check the order in: the row moves to
    the top with its tank and "N alive", and the Stays tab says *no
    product yet* under the group. Press **Start a draft product**: the
    reply names each size with its price — the size the price was typed
    on has it, the other says "no price" — and what is left to do;
    *Finish it in the shop →* opens a DRAFT product — with variations,
    in Quarantined Fish, the scientific name under the title, one
    variation per size, the planned price on its own size only, 0 in
    stock, no shipping class — that a logged-out visitor cannot open. Reload the list: the fish is gone,
    the tags and the count are gone, the order's Numbers read the
    draft's price where no price was typed. Press the button twice
    quickly on another fish, and once more from a second tab that still
    shows it: Products holds ONE draft for it. On a third fish use
    **Link to a product…**, pick an existing product: the fish leaves
    the list, its group on the Stays tab shows the product, the Events
    tab has no new line, and the phone's Arrival search finds the
    product under the name the fish was typed with. Save an order page
    that was open before that link: the tag does not come back. Move a
    linked product to the trash: its fish is back on the list. Press
    *Show the fish of closed fish orders too*: the history's fish
    appear, 50 a page. A "??" fish is in the group under the list with
    *Identify…*, never among the rows. Open the list on a phone: each
    fish is a card and nothing scrolls sideways. As a user without the
    right to edit products: no *Start a draft product*, and the footnote
    says why. Make a product by hand named exactly like a fish on the
    list, in no fish category: the row says the shop has it, offers
    *Link to it* and no draft; Products still holds one. Tick a product
    only in a category two levels under Quarantined Fish: the Stays
    tab's "Add fish already here" search finds it. Type a fish's name
    with one letter wrong there: it is found, marked *similar spelling*.
    Link a fish that is also on a CLOSED order: that order's Numbers are
    what they were. On the Species list, link the fish to another
    product: its group on the Stays tab shows the new one. A tagged
    order line is as tall as its neighbours.
37. The search and the list together. On a fish order that is not
    closed type "Sample Filimented Wrasse" (a slip of your own) while
    the shop has the product "Sample Filamented Wrasse": in the phone's
    Arrival type "filimented" — the order's fish comes first ("on fish
    order <ref>"), the product under it, marked *similar spelling*. Type
    a fish that is only on a fish order with one letter wrong: it is
    found, with "on fish order <ref>" and *similar spelling*. Type the
    name of a fish from step 36's list: it is found; link it there
    (**Link to a product…**) and search again at once — the product
    answers, once, and "on fish order …" is gone; the same after
    **Start a draft product** (the draft answers). Move the product of
    a group that is in a tank to the trash: the fish is back on the
    list AND the search finds it as "in tank <number>"; restore the
    product: found as the product again. Type the name of a fish that
    is on a fish order and whose product sits in no fish category: the
    order's fish is offered and the line under the list says the shop
    has the product and where to tick it. On the phone, Arrival, pick a
    fish offered as "on fish order <ref>" into a tank: the list shows it
    once, "Fish order <ref> · Tank <number> · 1 alive" — the same on the
    list opened from *N without a product →* beside that order (not
    "not in a tank"); close the order: the row still names the fish
    order and its landed cost. With a group whose product is in the
    trash, move the group to another tank on the phone and search at
    once: "in tank <the new number>". Delete that product for good
    (empty the trash) and search: the fish is still found, as the
    unlisted fish in its tank.
38. No feeding on a ship day (needs the Batch Manager, so that orders
    carry a delivery date). Settings → Numbers: the tick *Don't feed a
    clean system on a day its fish ship* is there and on, with two
    sentences under it (with the Batch Manager switched off it says
    that it does nothing right now, and why). Pick a customer order
    that is *processing* with a fish in it, and set its delivery date
    to **tomorrow**. Make sure that fish is in a Clean Room tank on the
    site (same product and size, or the same name) — say tank 121 —
    and that another clean building and a Spa building hold fish too.
    Open the To do tab: building 100 has no Feed and reads "… — no
    feeding today. 1 fish ships from this system: 1 × … (tank 121,
    #…)", with no button on that line; the count at the top does not
    include it; the other clean building and the Spa still have their
    Feed. The Board shows the same sentence under building 100's
    heading, and the cards of its tanks list no Feed. On the phone:
    tank 121 — and any other tank of building 100 with fish — says
    "Today · no feeding" and, opened, "No feeding today — fish ship
    from here."; the day's list shows the block with the reason and
    nothing to tap. FisHotel Tools → Today (and the dashboard widget):
    "Tanks: N things to do · no feeding in Building 100 (ship day)".
    Then, one at a time, reloading the To do tab after each: add a
    tracking number so the order turns *shipped* — still no Feed, all
    day; log the fish as shipped on the phone (the group closes) —
    still no Feed, and no notice about an unknown tank; move the
    order's delivery date to next week — Feed is back; move it back and
    cancel the order — Feed is back; put the order in the trash
    instead, and take it out again — Feed is back, then gone, each on
    the next load. Give tomorrow's date to an order
    with a fish that is in no tank on the site: every clean building
    loses its Feed, the Spa keeps it, and the top of the To do tab and
    of the Board reads "No feeding in the Clean Room systems today — 1
    fish ships and the site doesn't know its tank: 1 × … (#…).", with
    the line under it that says to correct or move a group that is
    already there before adding one; add that
    fish to its tank with *Add fish already here* — only that building
    goes without now. The same with a fish that is on the site only in
    a Spa tank (same product and size): every clean building goes
    without and the sentence ends "(#…, on the site only in quarantine
    tank 512)"; add the fish to a clean tank by its name only — that
    building alone goes without, though the Spa group fits better. An
    order of snails (a product only in Inverts) that are in no tank:
    nothing changes; put the snails in a clean tank — that building
    goes without. The same fish in two clean buildings: each says "N fish
    may ship from this system" (or "… and N more may") and "(tank …, also
    in <the other building>, #…)", the fish it surely ships named first. More than four fish in one sentence: the "and N more fish" at
    its end and the fish named add up to the number it opens with. Tick Feed on a clean tank FIRST, then give an
    order for a fish in that building tomorrow's date: that tank's tick
    stays and reads "Fed at …, before order #… came in."; the building's
    other tanks have no Feed. A combined box (two orders folded into
    one, delivery tomorrow): the fish of both orders count, under their
    own order numbers. Untick the setting and save: every Feed is back
    at once; tick it again. Last, with the Query Monitor on a shop page
    and on an ordinary admin page: the section still runs no query of
    its own there, and on the To do tab the second load within five
    minutes runs no order query.
39. Ready, Reserved, Shipped (needs WooCommerce, the Batch Manager
    and ShipTracker; Settings → Numbers: the tick *Reserve sold fish in
    their tank…* is on). Before switching it on, note an order that is
    already *shipped* or *completed* with fish in a clean tank. Open the
    Board once: that order's fish are not reserved, and its tanks keep
    their counts — also an hour later (the sweep). Place an order for a
    fish that is in a clean tank with its product and size (a variation):
    on the next Board load the tank card says "N ready · 1 reserved
    (#…)" (only "1 reserved (#…)" for a group not for sale yet) and the
    count alive is unchanged; the phone's tank screen says the same, and
    its Shipped sheet for that group says the fish "will come off by
    itself when it ships". In the Invoices section's tank picker the
    group says "N alive · N ready · 1 reserved (#…)"; a product whose
    shop stock differs says "The shop has 2 more for sale than the tanks
    can cover (shop stock 5, fish in the tanks not sold or on an invoice
    3). Check the stock on the product." (0.46.30; before, "Shop says 5
    in stock, tanks have 3 ready"). Publish an invoice from the Invoices
    section for one fish of a clean tank and do not pay it: the Board's
    card says ON INVOICE (UNPAID) with "1 held for <customer>'s invoice
    (date), not paid yet" linked to it, and the product box no longer
    warns about it; withdraw or trash it and the fish is ready again.
    Order a fish known only by
    its product without a size, or not in any tank: no reservation.
    Give the order tomorrow's delivery date: the To do tab (and the
    phone's Today list) has *Pull today* — "Tank 121 — 1 × … (#…)", "2
    fish today · 0 shipped", the unknown fish one row each under "Tank
    not known" (the short hint only when the feeding line above has
    none); the Batch
    Manager's printed pick list for tomorrow lists the same orders and
    fish. Open *Pulled from a different tank* on the row and pick another
    clean tank of that fish: the row moves there (on a row of 2, pick
    "1": the line is split over the two tanks). Before switching on,
    also note an order still *processing* whose fish box already went
    with tracking (a partial shipment), and one *processing* with a
    delivery date in the past: after switching on, neither is reserved,
    and completing them later takes no fish out. With two open orders on
    the same group, add tracking to one: the other keeps exactly what it
    held (its card still "N reserved", nothing moved to it). Add tracking in
    ShipTracker: at once the row reads ✓ Shipped, the tank's count drops
    by exactly that fish, and the Events tab's chip reads "Shipped" with
    "order #… (1 fish)" and a link to the order; Update the order again —
    nothing more. Remove the tracking in ShipTracker while the order is
    still open: within the hour (or on the next change to the order) the
    fish is back in its tank, the chip "Back in the tank" (an order that
    already reads *Shipped* keeps its fish out until its status is set
    back by hand). Add it again; then refund the fish: the
    tank does not change. Cancel another reserved order before it ships:
    its fish are free again, no event. Mark an order whose fish is not
    in any tank as a local pickup: the To do tab says "Could not find a
    tank for 1 fish that shipped"; open it, *It was tank…* → pick its
    group: the event is written there and the line is gone; Ignore
    another one: it never comes back. Untick the setting and save: no
    reservations, no Pull today, nothing written; tick it again — the
    switch-on time is the first one (`fishotel_cleanroom_reserve_since`
    unchanged). Last, with the Query Monitor on a shop page: no query of
    this feature there; on the Board, the To do tab and the phone, the
    second load runs no order query (also after logging a loss on the
    phone); adding tracking to an order whose fish are all reserved runs
    no query over the other open orders; and on the first Board load after
    an order change, ShipTracker's table is asked a few times in all (not
    once or twice per open order) and the requests table once.
40. Reserve by hand (same set-up). On the Board open a line of a tank
    card whose fish are for sale: under a group, *Reserve…* — how many
    (it will not take more than "of N ready"), for whom: type part of a
    customer's name or e-mail and pick them (the box shows "Ann B."), a
    note "paying Friday" → Reserve. The Board says so; the card reads "N
    ready · 1 reserved (Ann B. — by hand, today)" and the count alive is
    unchanged; History has no new event; the hold is listed under the
    group with Release. Reserve another fish of the same tank for a name
    typed by hand ("Mike S."): both show ("2 reserved (1 for Ann B. — by
    hand, today; 1 for Mike S. — …)"). The Invoices picker shows fewer
    ready, the Requests page offers fewer, Pull today does not list them.
    On the phone, open that group: the holds with Release and *Reserve…*
    (the same three questions; customers found the same way). Ask for
    more than are ready: refused, saying how many are. Log in as another
    customer and order that fish in that size: it gets only the ready
    fish (none held), and the To do tab asks "Is #… the order for the fish
    held for Mike S.?" — *Not this order* (gone), or *Give them the held
    fish* (the order's line now in that tank, Mike S.'s hold gone). Log in
    as Ann and order the same fish and size, paid: on the next Board load
    her hold is gone ("taken by order #…") and the order holds that fish;
    pay by cheque instead (on hold): it waits — her hold stays and the
    order takes no other fish — until it is paid. Move the whole group to
    another clean tank on the phone: the holds go with it. Log a loss of
    more fish than are ready: the orders keep theirs, the hold says "only
    N still in the tank for it". Release one on the To do tab's *Held by
    hand*: its fish are ready again. A hold older than 14 days stands out
    in orange. Untick the setting: no hold shown anywhere, *Reserve…* gone;
    tick it again — every hold is back as it was.

41. Reserve by hand — what the reviews found (same set-up). (a) Reserve
    every ready fish of a group: its badge says RESERVED and the line
    "all N reserved (…)" on the Board, the phone and the Stays tab; the
    Invoices picker says "all N reserved (…)", never "0 ready". (b) The
    Board's notice after Reserve… or Release shows once, green (a refusal
    yellow); the confirmation ends with one full stop after "Maria T.".
    (c) Ann's paid order takes her hold: on that same load it leaves
    *Held by hand*, appears under *Ended lately* "taken by order #…", and
    the order has a private note "Clean Room: 2 × … held by hand for Ann
    B. since … — taken by this order". (d) Ann with an older order on
    hold and a newer paid one of the same fish: the paid one takes her
    held fish. (e) On the phone, with 3 of 5 held for Mike S., Move 4 to
    another tank: refused ("move at most 2…"); move 2: fine; move the
    rest (the whole group): the hold goes along. (f) Phone *Shipped* on a
    group with a hold: tick "These were held for Mike S." — the hold goes
    down by them (closes "shipped by hand" at 0); unticked, it stays.
    (g) Pick a customer under *For whom*, then edit the name: the line
    under it changes from "Tied to the customer account of…" to "A name
    typed, no account…". (h) Logged in as Clean Room staff without the
    shop's order screens: no customer is offered, a typed name works.
    (i) An invoice of 2 fish of a group of 5 left open: *Reserve…* of 4
    is refused ("Only 3 are ready").

42. US dates. Stays tab: every date in the table reads like 11-27-26
    (check-in, cleared, on sale; "suggested 12-12-26"). Press **Sale
    date…** on a group that follows its batch: a small pop-up opens (no
    browser question), headed "Sale date — <the fish>", saying "Pick this
    group's own sale date, or use the batch date (12-12-26)."; the field
    is the browser's calendar and shows mm/dd/yyyy; it is empty. Press
    Save with nothing picked: it says "Pick a date first, or choose "Use
    the batch date (12-12-26)"." and nothing is saved. Esc: it closes,
    nothing saved, the button has focus again. Open it, pick a date,
    Cancel: nothing saved. Open it, pick a date, Save: the page reloads
    and the row reads that date with "own date". Open it again: it holds
    that date; press **Use the batch date (…)**: the row is back on the
    batch's date. On a group whose batch has no date the button reads
    **No date**. **Cleared…** on a cleared group opens with its cleared
    date; **Not cleared** takes it away; on a group not cleared it opens
    on today. Do the same on a phone-wide window (390 px): the pop-up
    sits at the bottom of the screen, every button a thumb high.
    Board and To do: today reads 11-27-26 in the summary line. Fish
    orders: Ordered, Received and On sale read 11-27-26; on an order, the
    *Goes on sale* calendar shows mm/dd/yyyy and "suggested 12-12-26".
    History: "Ready to ship day set to 12-04-26", the time "11-27-26 09:14".
    The phone, a tank with a group: "on sale 12-04-26", "in since
    11-14-26"; its Dates screen: three calendars, "suggested 12-12-26",
    **Use the batch date (12-12-26)** on a group with its own date (one
    tap: "… back to the batch date (12-12-26)"), "Empty = the batch date
    (12-12-26)."; the Today list is headed "… · 11-27-26". Export the
    stays CSV: its dates are still 2026-11-27.

43. Plain words (0.46.30). The wp-admin menu entry and every tab's
    heading read **Systems**; the product screen's box is headed
    **Systems**; a notice after saving a product starts "Systems:". The
    Board: open **What the tags mean** — six tags, each with its sentence,
    and "day not recorded" and "Ready to ship day passed, still in the Spa". Hover a
    badge: the same sentence. A group in a Spa tank reads IN QT; a group
    in a Clean Room tank reads FINISHED QT with "ready 12-08-26" beside it
    when its date is set, READY once that day comes. Add fish already
    here into a Clean Room tank with no finished-QT day: the card, the
    Fish groups tab and the phone read FINISHED QT · "day not recorded",
    never IN QT. A group whose Ready to ship day has come while still in
    a Spa tank: IN QT with "Ready to ship day passed, still in the Spa", counted in the
    Board's "groups in QT" chip and in its "past their ready date, still
    in QT" chip. Nothing a person reads says "release", "sale date",
    "cleared" or "check-in date"; the Clean Room means only the room of
    observation tanks.

- **app-board-test.php** — the Shop App's Board screen (0.46.31,
  `App_Board`) against views/board.php rendered from the same room: the
  same counts, systems, tanks, lines and badges in the same order; no
  customer's name, reservation's order number or wp-admin address; the store
  asked only to read; the counts row and each system's line drawn by both
  from `Admin::summary_counts()` / `Admin::system_meta()` (which chip shows
  when, "N groups ready" on a system's line).

- **early-qt-twin-test.php** — the QT runs before the count (0.46.42), the
  hand-over: random fish rooms live twice, one with the fish checked in at
  once, one with only the QT start saved and the fish counted days later.
  Every morning and right after each check-in To do, missed lines and
  their answers, runs, bath day, holds, Not checked, the doses due and the
  shelf's need are the same. A page left open is refused before each count,
  and an arrival taken back (a temporary tank's too) goes back into its
  tank. `FH_EQ_WORLDS=<n>` runs more worlds.
- **early-qt-golden-test.php** — nothing of it used: twelve random rooms,
  day by day, screens, stored values, options and reads as 0.46.41 gave
  them (`fixtures/early-qt-golden.json`, written by that code).
- **early-qt-order-test.php** — one fish order, press by press: what Save
  starts, keeps and refuses, nothing stored of the fish, every odd case,
  the check-in's checks, the phone, the words.
- **early-qt-test.php**, **early-qt.test.js** — the pure parts: marker,
  presses, the group's note, who stands in which water, the index, and
  that no file of stock, prices, costs or customers names it.
- **early-qt-again-test.php** — what the checkers of 0.46.42 found: a line
  on auto beside one that names a tank in the other building, two presses at
  the same moment (each request with the options as it loaded them), the
  Undo of a check-in after the QT start moved, a second run of one order, a
  Received of 0 typed by mistake, buildings on different days, a building
  ticked and not saved, the refusals' words, the record gone with the last
  fish to count, a page left open (its Save, and its Check in received
  fish), Feed, the two lists; a check-in of fish in a temporary tank taken
  back and pressed again, that tank taken down before the count, who the
  grey line names when only some lines have a tank, a line split over two
  waters, a stopped QT that a Save does not start again; a line with nothing
  ordered whose check-in is taken back, a QT start moved and moved back
  before the Undo, the Received date emptied before Check in; a late bag of
  the phone taken back, a closed order whose check-in is taken back and that
  is opened again, a count and a late bag both taken back and counted again
  at the desk, what the Tank box of such a line offers, two buildings on
  different days both taken back; one more bag once every line is in, a QT
  stopped or taken back that a plain Save does not start again, which fish
  History names in a building.
- **early-qt-taken-back-test.php** — a check-in is taken back, as one table:
  what is taken back (the check-in, a part of a split, both, a phone bag, a
  late bag, both) x where the fish were x the rest of the order x Ordered x
  Received afterwards x the order open or closed and opened x the QT start
  moved: 3,360 rows, and beside them the other line "did not come", the QT
  stopped before the count, and a check-in into another building tried first
  (3,850 in all). After each a Save with nothing typed, then the check-in
  again and one more bag: the fish are back where they were or the page says why not, QT
  start, doses and missed lines are as before, every screen says the same,
  the page names a way on, and nothing that is finished wakes up. It runs
  itself in four parts (about a minute; `FH_TB_PART=2/7`, `FH_TB_ROW=...`).
- **early-qt-tank-typed-test.php** — a tank in the other building typed on a
  line, as one table: which Save stored it (a check-in that was refused, a
  Save whose day was refused, a plain one, one that says "did not come" or
  corrects it) x before or after the QT starts x the other line. Before, the
  QT follows it at the next Save; after, the page says where the fish are
  read and what to do, and doing it works.
- **early-qt-helpers.php** — what they share. `eq_page()` draws the real
  order page and gives what its script would post; `eq_save()` and
  `eq_checkin()` type only into boxes that page has.
