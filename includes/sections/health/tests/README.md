# Health — headless tests

All run without WordPress or a database. `wp-stubs.php` supplies the
handful of WordPress functions the classes touch (options, transients,
WP-Cron, the action registry, `wp_mail`, `WP_Error` — all in-memory arrays
a test can seed and read back); `fake-store.php` replaces the `$wpdb` Store
with an in-memory one (insert / find_recent / bump_repeat / recent_errors /
count_since). Both helpers exit 0 when CI runs them directly.

```
php  includes/sections/health/tests/logger-test.php
php  includes/sections/health/tests/checks-test.php
php  includes/sections/health/tests/capture-test.php
php  includes/sections/health/tests/csv-test.php
php  includes/sections/health/tests/section-switches-test.php
php  includes/sections/health/tests/alarm-test.php
php  includes/sections/health/tests/gone-plugins-test.php   # 0.46.30: FH Boards and WPIT Updater are no longer expected anywhere
node includes/sections/health/tests/admin.test.js
```

- **gone-plugins-test.php** (0.46.30) — the shop no longer has FH Boards or WPIT Updater:
  Health's plugin list is exactly Misc, Batch Manager,
  ShipTracker and SMTP (each as before), no row and no scheduled job
  belongs to the two, the GitHub refusal says to check that the site can
  reach github.com and press *Check for Updates* again (no token needed),
  `owner_rows()` has no special case left, the versions card lists four
  builds and the theme, and no file of the plugin still names them.
- **logger-test.php** — level validation (unknown → info, case/space
  insensitive); source cleaning; message truncation to ≤ 2000 bytes without
  splitting a UTF-8 character; redaction of `password` / `*_token` /
  `Authorization` / `client_secret` / `cookie` / `nonce` / `order_key`
  keys at every depth; scrubbing of `Bearer …`, `ghp_…`, `github_pat_…`,
  `Basic …` and `access_token=` inside values and the message; Throwable /
  WP_Error / object handling; the 8 KB context cap in all three passes,
  also for multibyte strings (cut without splitting a character, so the
  JSON stays encodable) and for a caller-supplied invalid UTF-8 byte;
  the fingerprint ignoring digits; debug dropped unless `store_debug`;
  the 10-minute repeat dedupe (same id, `repeats` counter, `logged_at`
  moved, new row after the window, different level = new row) and
  `sum_repeats_since()` counting the folded events; the after-insert
  callback (once per insert, never for a repeat, a throwing callback is
  harmless); a throwing store → `null`, never an exception.
- **alarm-test.php** — the checkout alarm: its settings (defaults on /
  3 / 30 / page off, bad values fall back and are said); new fatals from a
  WooCommerce log file in the real 11.x line format (only lines after the
  last look, INFO and a cut-off first line ignored, CONTEXT cut, the first
  look never alarms on an old fatal, other log sources not read), from
  the database handler (by log_id after the mark, newest first, no table =
  nothing) and from WordPress's recovery mode (once); stuck orders through
  `wc_get_orders()` (date and limit on both queries, the second only at the
  threshold, paid statuses + On hold count as "went through"; only
  checkout orders count, so batch invoices and orders made in wp-admin
  never raise it); the page
  (5xx only; a blocked loopback is a note, never an e-mail); the hour of
  silence per signal, a fatal staying an hour, a stall clearing quietly;
  one e-mail for two signals with its exact wording (what, where to look,
  how to go back on an upload, plain words, no names); the test alarm;
  the hooks it looks on and that a failed checkout only schedules; the
  Today line and the Overview card's text; Settings off and the section
  off drop the events.
- **checks-test.php** — a healthy fixture produces only ok/info; then every
  rule one at a time: inactive/missing plugins (Misc → info), theme not
  FisHotel, WooCommerce inactive; update age at 24 h 59 min (ok), exactly
  25 h (ok), 25 h + 1 s (warn), never (warn), inactive plugin (no row); the
  GitHub 401/403 row and its exact hint; dompdf missing and the
  packing-slip hint; cron: not scheduled vs owner inactive, overdue at
  2 h + 1 s vs exactly 2 h, Weather enabled with the nightly missing,
  SMTP active with *Enable Auto-Retry* off → info "retry off" (and
  `Facts::cron()` / `Facts::sections()` deriving that from the plugin's
  `fhsmtp_log_settings`); DISABLE_WP_CRON with no run / 1 h + 1 s /
  exactly 1 h / 10 min; the fan-out constant and option; the
  fst-debug.log warning text including the size; PHP < 8, the effective
  (front-end) memory limit 128M while wp-admin runs at 256M → warn
  showing both, unlimited, the pre-effective_* fallback, disk 1.5 GB /
  400 MB / unknown, WP_DEBUG_DISPLAY only with WP_DEBUG (`Facts::wp()`
  on core's default constants → ok); mail failures (summed repeats via a
  fake store through `Facts::collect()`) and the last-five error rows:
  error up to exactly 24 h old, info after, a 3-week-old fatal alone →
  summary ok, multibyte messages cut without splitting a character
  (`Checks::cut()`); `summary()` worst status and counts; `problems()`
  ordering; the relative-age / KB / bytes helpers; empty facts.
- **capture-test.php** — the shutdown translation ignores E_WARNING /
  E_NOTICE / E_DEPRECATED and reports every fatal type with the path made
  relative to ABSPATH and the stack trace out of the headline;
  `http_api_debug`: non-GitHub hosts and 2xx/3xx ignored, 401/403 → error +
  auth flag, 404 → error, 5xx → warning, WP_Error → error, query string
  stripped, context has no header or body, nothing in the row contains the
  token, the settings' extra hosts (a 401/403 from one is a row but never
  the auth flag), case-insensitive host match; the end to end hook sets
  the 24 h transient for GitHub and not for an extra host; `wp_mail_failed`
  keeps to + subject and never the body/headers; the SMTP action; the
  `fishotel_log` action and the global helper (non-array context wrapped,
  debug dropped); re-entrancy (one nested capture is stored, the next
  level is cut, the depth unwinds); the alert email: qualifying rows, one
  send per cooldown, a new send after it, and a failing alert mail that is
  logged as a `mail` row to the alert address without sending again or
  looping.
- **csv-test.php** — the formula guard on `= + - @ \t \r`, numbers,
  arrays; `csv_row()` column layout; `filters_from_request()` and the
  filter dropdown sources; `request_args()` round-tripping the search as
  `s` through the CSV URL; `write_csv()` paging past the store's 500-row
  clamp (620 rows, filters and search applied, newest first), stopping at
  5000 with a trailing `notice` row, and an empty store; the Log
  screen's time reads month first in site time ("04-01-26 16:00", one
  minute before midnight still that day) while the CSV keeps the stored
  UTC value.
- **admin.test.js** — `filterRows()` (level, source, ANDed search terms,
  case-insensitivity, null rows, no mutation), `escapeHtml()`,
  `levelClass()`.
- **section-switches-test.php** — not Health's own code: the plugin's
  section switches (`includes/class-section-manager.php`), kept here
  because CI runs the tests of the section folders. It brings its own stubs
  and three throw-away sections. Several requests that each read the list
  of enabled sections before any of them saved: two switched on, two
  switched off, one switched off by a request that started before it was
  on — every click is kept; the list is read again under a database lock
  and the lock is given back; a click that changes nothing is answered as
  saved and writes nothing; a section that does not exist is refused; a
  lock that is not granted, or no database object, still saves.

## By hand, once, on a real site

1. FisHotel Tools → Dashboard → enable **Health**. The dashboard widget
   *FisHotel Health* must appear on the WordPress home with a pill and the
   plugin versions line.
2. Health → Overview: every group must render; the Updates group should be
   green once each plugin has done one update check.
3. Add `do_action( 'fishotel_log', 'error', 'test', 'hello 1' );` to a
   mu-plugin, load a page twice within 10 minutes: the Log tab must show
   ONE row with `×2`. Remove the line.
4. Download CSV: the file must open in a spreadsheet with the same rows and
   no formula execution.
5. Make one GitHub update check fail (for example, on a copy of the site
   block github.com for a moment) and click *Check for Updates*: when
   GitHub answers 401 or 403 the Updates group must show the red *GitHub
   refused the update check* row, saying to check that the site can reach
   github.com and try again — no token, no other plugin's settings — and
   the Log tab a row with source `updater`.
6. US dates. Health → Log: the time of each row reads like 11-27-26
   09:14 (site time). Download CSV: its `logged_at_utc` column is still
   year first. Settings → *Send a test alarm*: the real alarm's wording
   is "… saw this at 11-27-26 09:14 (site time):".
