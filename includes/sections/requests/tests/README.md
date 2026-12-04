# Requests — headless tests

All run without WordPress, WooCommerce or a database. `wp-stubs.php`
supplies the WordPress functions the classes touch (translation and
escaping helpers, options and transients in memory, nonces, users and
capabilities seeded by a test, the action / filter registries, a
`wp_mail()` that keeps what it was given with its plain-text part, a
`WP_Error`, `wp_send_json_*()` that throw `Fh_Test_Json`), the `check()`
harness, and `fh_service()`: a Service on `fake-store.php` — an in-memory
twin of the Store that runs the same `Store::columns()` / `hydrate()` —
with a clock a test can move and a fee system it can switch off.

```
php  includes/sections/requests/tests/rules-test.php
php  includes/sections/requests/tests/service-test.php
php  includes/sections/requests/tests/create-test.php
php  includes/sections/requests/tests/follow-test.php
php  includes/sections/requests/tests/fees-test.php
php  includes/sections/requests/tests/listing-test.php
php  includes/sections/requests/tests/front-test.php
php  includes/sections/requests/tests/admin-test.php
node includes/sections/requests/tests/requests-form.test.js
node includes/sections/requests/tests/requests-admin.test.js
```

| File | What it proves |
|---|---|
| `rules-test.php` | validation; link rules (expiry at the end of a site-zone day, maximum uses, fee); fee and "still want it?" timers; the signed pay / personal / answer tokens (a changed amount is refused); settings; the schema; the log is append-only; only the Store touches `$wpdb` |
| `service-test.php` | by hand; a sheet from a link; approve with and without a fee (one invoice for a sheet); the one reminder and the expiry; paid once however often reported; a changed fee; decline; cancel / reopen / fill; a sheet whose invoice-carrying fish is cancelled (reminded once, reopened onto the invoice); several fish by hand on ONE invoice; still want it?; what each e-mail contains and when it goes out; a stale page cannot undo a correction; the account follows a corrected e-mail address; only the shop's own links are clickable; the log |
| `create-test.php` | `fishotel_requests_create()` for a lost fish; a WP_Error while the section is off |
| `follow-test.php` | (after the second review: a fish held for the requester's own customer keeps the request in its place — by account, by e-mail, with two requests on one or two fish; "held for another customer" still goes back to waiting; a failed answer from Systems freezes the line; a group it does not answer for offers nothing; the *Tell them (e-mail)* button follows the fish again first) the pure plan (oldest first, the quantity cap, size, a hand match, fewer fish alive, an order that arrived without the fish, a line corrected to another fish, one step at a time), one run taking both steps, then the whole run against the Clean Room's own classes and in-memory store: a real fish order, check-in, loss and sale date; told by itself or by one click; bought after the offer; past demand; and what may be offered (`Reserve_Shop::offer()` as a stand-in): a fish on somebody else's unpaid invoice is not free, fish still in a Spa tank are not "ready", so neither request is moved to "ready" and one already "ready" goes back, saying why |
| `fees-test.php` | whether a fee is possible (and not with a product Batch Manager would not credit); the pay link's decisions; the cart line (that line only, quantity 1, no coupon); the order tag; the paid order; a wallet that was not credited; a short payment (a coupon's remainder cent is not one); prices that include tax |
| `listing-test.php` | filters, search, sorting, grouping by fish, Needs you, sheets, Demand |
| `front-test.php` | the rate limit (per e-mail, and four times as many per shared address); whose sheet it is; the form as printed; my requests; ownership by account and by personal link; who gets suggestions; the My Account tab; the public shortcode |
| `admin-test.php` | a date and time on the screens reads 11-27-26 09:14 in site time (near midnight, the day the clocks change, nothing stored = nothing shown); every operation of the page's write action; "Save, and add another fish for this person" (the person kept, one invoice); the list; "Requested by"; every tab printed with no notice and nothing unescaped |
| `*.test.js` | the pure helpers of the two page scripts, and "Add another fish" on a stand-in document |

`follow-test.php` loads the Systems section's classes and its
`tests/fake-store.php`; when that section is not in the tree, that part
is skipped. `fake-store.php` exits at once when run directly (the CI job
runs every `tests/*.php`).

Every name, fish, price, supplier and address in these tests is invented
("Blue Test Wrasse", "Test Supplier One", `pat@example.test`).
