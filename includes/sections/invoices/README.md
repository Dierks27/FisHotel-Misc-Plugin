# Invoices

Builds a customer's invoice from a pick list instead of a hand-made
product. An invoice is what it always was — a hidden WooCommerce product
with stock 1 that the customer opens by link, adds to the cart and pays
at the ordinary checkout — but it is now built on one screen, checked
against everything the customer already has before it is published, and
remembered in the section's own tables so that every fish on it is known.

FisHotel Tools → **Invoices** (`manage_woocommerce`): Invoices · New
invoice · Forum list · Settings.

## The rules the code follows

1. **Read before you touch.** The pre-check is always shown before
   Publish and cannot be skipped: this customer's orders (PAID comes from
   the paid date / `is_paid()`, never from a status name), every invoice
   of theirs — built here or made by hand — and the product exactly as it
   will be written. Publish is refused without a pre-check of exactly the
   content being published; any change afterwards shuts Publish again.
2. **An invoice a customer already has is not changed.** The only edit of
   a published invoice is the deliberate *Edit this unpaid invoice*, and
   it is refused in code once the invoice is paid, once any live order
   contains it, when the orders cannot be read, or when the product is
   not the one this section made. More fish go on a NEW invoice
   (*Add fish for this customer*).
3. **No fish on two invoices.** A fish that already appears on another
   open or paid invoice of the same customer is flagged and has to be
   confirmed one by one.
4. **A sale price is never set and never cleared.**
5. **A stated price is the customer's price.** A flat total leaves a
   *Discount* line (or an *Adjustment* line when it is higher), so the
   lines always add up to it.
6. **Stock 1, backorders off**, on every invoice — and the pre-check
   refuses to publish while WooCommerce's own "Enable stock management"
   is switched off, because "stock 1" is then stored but not enforced
   and the same invoice could be paid twice.
7. **A lost fish that was paid for** is a credit line on the new invoice.
8. **When someone passes**: Trash, never delete — and only when no order
   of any status contains the invoice. Refused when the site empties its
   Trash at once (`EMPTY_TRASH_DAYS` 0).

Three more things the code holds to:

- **One writer per invoice.** Every write of an existing invoice (save,
  publish, edit, Trash, withdraw) holds that invoice's lock on the
  database server and reads the row inside it. Several Publish requests
  sent at the same moment — a double click, two windows — make ONE
  product; the others are told the invoice is busy.
- **A window that is behind cannot undo a newer save.** A form names the
  version it was opened with; when the invoice has moved on, the save —
  and, for a published invoice, already the pre-check — is refused, and
  stays refused on every further click until the page is reloaded. A
  refusal never moves the version on.
- **A copy is not the invoice.** WooCommerce's "Duplicate" of an invoice
  built here leaves out this section's mark and the lines for the theme;
  the copy is an invoice made by hand, listed and pre-checked as one.

No e-mail is sent, no money is moved and no stock is changed by this
section on its own. Shop stock goes down only through WooCommerce, at
payment, and only for the lines ticked *take from shop stock when paid*
(the theme reads the product id of those lines from the invoice). The one
exception is an explicit click when an invoice is cancelled: *Put the
ticked fish back for sale* (below).

## What Publish writes

A simple product, published, hidden from the catalog, in the Invoices
category only:

| | |
|---|---|
| Title | `<Handle> Invoice (n/j/y)` (site date) |
| Short description | `<Handle> Only` |
| Description | a `<ul>`: `Name x2 — $45`, `Credit: … — -$20`, a note, `Discount — -$14` |
| Regular price | the total; no sale price |
| Stock | managed, 1, backorders off |
| Shipping class | Premium, Free or another class of the store |
| Image | by the threshold in Settings (none when not chosen) |
| `_fh_invoice_lines` | the JSON list the theme itemises an order from: `name`, `qty`, `price`, `kind` (`fish` / `credit` / `note`) and `product_id` only on the ticked lines |
| `_fh_invoice_id` | this section's invoice id (how it knows its own products) |

The product is read back after it is written; one that does not match is
taken offline again and the publish is refused.

Names are kept as typed. Real HTML tags are taken out, a bare `<` (a
size written `<2"`) stays; in the description and in the JSON a name goes
out with `&`, `<` and `>` as entities, which is what the theme decodes
back to the exact name. A shop product's title is taken as the text it
stands for (`Okapi & Stripe`, not the stored `Okapi &amp; Stripe`).

The total has a ceiling: lines that add up to more than the columns hold
($9,999,999,999.99) are an error in the pre-check.

## Cancelling an invoice: its fish back on sale?

Invoiced fish sit at 0 shop stock on purpose (the owner lowers it by
hand). When an invoice is cancelled, Systems frees its fish at once (the
hold is worked out live), but the shop's stock stays where it was. So
the person cancelling is asked — and the stock changes only on their
explicit click (`class-relist.php` decides, `class-relist-site.php` asks,
`js/invoices-relist.js` is the dialog).

**At the moment of cancelling** — *Withdraw draft* and *Move to the Trash*
here, *Move to Trash* on the invoice product's screen, the row *Trash*
link in Products — a dialog lists the invoice's fish lines (fish, size,
how many, which tank), a tick each, and *Put the ticked fish back for
sale* / *Leave the shop stock as it is* / *Cancel* (closes it, cancels
nothing). The answer travels with the cancel itself: in the AJAX post, or
as `fh_relist`, `fh_relist_lines`, `fh_relist_nonce` added to WordPress's
own Trash link, and is applied by that very cancel's hook
(`trashed_post`) — only with the invoice's own nonce
(`fishotel_invoices_relist_<id>`) and for someone who may manage the
shop.

**Fish still in quarantine are never ticked, and cannot be** (the owner:
fish are for sale only once they land in the Clean Room — no true head
count before the move): a line whose group stands in a Spa tank (or a
temporary tank set up as quarantine; `Tanks::group()`'s `where`) says
*"Still in the Spa (tank 521): not for sale yet, so nothing is put back
here. Once it stands in a Clean Room tank, raise the stock on its
product yourself — nothing does that for you."* and adds nothing, even
when sent ticked. (It used to say the fish "goes on sale when it moves
to the Clean Room"; nothing puts a fish on sale by itself — the shop's
stock only ever changes on a click.)

**Ticked by default** only when the line's fish are still in its tank
group, in a Clean Room tank, nobody else holds them (reserved for an
order or by hand — known only while Systems' *Reserve sold fish…* is on
—, or on another unpaid published invoice) and the shop's stock does not
already count them: a stock can go up by at most what it is short of —
the fish of that product or size **standing in a Clean Room tank** that
nobody else holds, less its stock now (two lines on one stock share
that). Fish of the same kind still in the Spa (a new shipment in
quarantine) never make the shop "short", nor do fish of another size, a
group with no size written when the stock is counted per size, or fish
in a tank whose room Systems does not know — before this, such fish got
the line ticked and one click listed a fish the shop already had for
sale. A line whose own group stands in a tank of no known room cannot be
ticked: *"Systems does not know which room tank 30 is in, so this fish is
not counted as for sale and nothing is put back here. If it stands in
the Clean Room, set the stock on the product by hand."* Otherwise the
line is unticked and says why:
*"1 of these died or left tank 18 — only the fish still there can go
back"*, *"held for another invoice (…)"*, *"reserved for an order or held
by hand"*, *"Already for sale: the shop's stock (1) already counts the
fish in the tanks"*, *"Already for sale: this line was to come off the
shop's stock only when paid, and it was never paid"*. A line not picked
from a tank (or with Systems switched off) can be ticked, never by
default. With *Reserve sold fish…* off, **nothing is ticked by default**
(fish sold on orders or held by hand are not known): the dialog says so,
and the notice offers only *Choose line by line* or leaving the stock. A
**draft** (never published, so never sent) ticks nothing by default
either: its fish most likely never came off sale for it.

**Which stock**: `Shop::stock_target()` — where WooCommerce counts the
fish, the same rule as Systems' product box: the line's size that counts
its own stock, else its parent when the parent counts it, else a simple
product that counts stock. A line with no product, a product that does
not count stock, a fish with sizes and a line without one, a size the
fish does not have or two sizes of the same name cannot be ticked; it
says so and links to the product to set the stock by hand.

**Putting back** (`Relist::put_back()`): each ticked line's stock goes up
by what it can put back — worked out again on the server, never taken
from the page — with WooCommerce's own `wc_update_product_stock()`, so the
stock status, the product lookup table and the caches follow. A line is
never put back twice (the memory below; a second click, a second tab,
the notice after the dialog: nothing more). The invoice's page gets a
*Shop stock after cancelling* card (what was done, when, by whom) and
the fish product a short note in a **Stock changes from invoices** box
("Stock +1 from cancelled invoice "…": Clown Tang · 2-3 (12-03-26, …)"; a
draft has no title yet and is named "draft #12"). Days are written
12-03-26, the plugin's one way (`\FisHotel\Misc\Dates`), in the site's
own day: a click at 8 pm reads as that evening, not the next day (the
invoice's own title keeps its slashes — that is its name).

**Undo** (`Relist::undo()`, `Relist::can_undo()`): after *Yes, list them*
(or the dialog's *Put the ticked fish back for sale*) the green line on
the next Invoices or Today page, and the invoice's own page (*Shop stock
after cancelling*), have one button: **Undo: take these N fish off sale
again**. It is an explicit click with the invoice's own nonce, for
someone who may manage the shop, and takes off each stock exactly what
that click added, with WooCommerce's own stock function. All or nothing:
when the stock of one of the fish is lower now than right after the
listing (a fish sold since, or lowered by hand) nothing is changed and
it says so — *"Not undone. Coral Goby: the shop's stock was 1 right
after the listing and is 0 now — a fish may have been sold since.
Nothing was changed. Check the orders for these fish, then set the stock
by hand on the product if it is wrong."* After an Undo the question
waits again, as before the click, and the product gets a "Stock -1: Undo
of the listing from cancelled invoice …" note. No Undo after *No*, after
a restore, or once it was undone. On any other admin page the green line
has no button, only *To undo this, open the invoice*. An answer that was
refused (*Not undone…*, *This invoice was restored…*) is shown in a red
line, never in the green one.

After the second review the Undo has three more rules:

- **It is there for 15 minutes** after the listing
  (`Relist::UNDO_SECONDS`, the same as the Undo on the phone's tank
  page). Afterwards a sale, another invoice or a stock set by hand may
  stand on the same number, so the invoice's page says instead: *"The
  Undo was here for 15 minutes after the listing. To take one off sale
  now, lower the stock by hand on its product (Inventory)."*
  (`Relist::undo_gone()`), and an Undo sent from a page left open is
  refused with the same words.
- **It stays while the fish are listed**, whatever was answered later: a
  later *Leave the shop stock as it is* takes nothing off, says *"The 3
  fish put back for sale before stay for sale."*, and the Undo is still
  offered (`Relist::can_undo()` asks only: answered, fish still listed,
  within the 15 minutes).
- **Never over another invoice's listing.** When the fish of another
  cancelled invoice were put back on the same stock afterwards and still
  stand listed, the Undo is refused and names that invoice: a sale in
  between would hide behind its listing, and this Undo would take off
  the other invoice's fish.

**Two more refusals** (`Relist::put_back()`):

- **The stock is looked at again right after it is raised.** If it reads
  anything but "what it was a moment ago plus what this click added",
  somebody else changed it in between (another window answering for the
  same fish, a sale): what was just added is taken off again and the line
  says *"the shop's stock for it changed at this very moment (another
  window, or a sale), so nothing was added. Reload the page and answer
  again."* One fish on two invoices, two people pressing *Yes* in the
  same second: listed once.
- **A click that could add nothing is a refusal, in red**, never a green
  "done": a window left open while the stock was raised by hand says
  *"Not put back: Royal Dottyback — Already for sale: … The shop's stock
  was not changed."*, and *Yes, list them* on a page left open, when the
  shop already counts every fish, says *"Nothing was put back for sale:
  something changed since this page opened, …"* with the reason of each
  line (`Relist_Site::nothing_words()`). In both cases nothing is
  answered: the question still waits.

**A line that was not picked from a tank** (picked from the shop, or
its tank group gone) is still the person's to tick — but when Systems
has tank groups of that fish, a tick by hand never lists more than
stand free in a Clean Room tank beyond what the shop already lists (the
same count as for a tank line, `facts()['known']`): none there → the
tick is not offered and the line says *"Systems counts no fish of this
kind free in a Clean Room tank that the shop (stock 0) does not already
list … If that is wrong, set the stock on the product by hand."* Only a
fish Systems knows nothing of (no tank group at all), Systems switched
off, or a product that counts no stock is left wholly to the person.

**Words that tell the truth about a tick**: the waiting question says
*"Open it to see why line by line and tick any that should"* only when
a tick can be set at all, and a draft's note reads *"No line can be
ticked: each line says why."* when every tick is greyed out. The times
on the *Shop stock after cancelling* card read "12-03-26 8:30 pm"
(`Relist::moment()`).

**Every answer is checked again when it is applied** — a page left open
is never trusted. *Put back* and *Leave* run only while the invoice is
cancelled now (`Relist::is_cancelled()`: withdrawn, or its product in the
Trash or gone); *Take them off sale* and *No, leave the stock* only while
the restore question stands and the invoice is live again. Otherwise:
*"This invoice was restored (or cancelled again) since this page opened.
Nothing was changed: reload the page."* — no stock change, nothing marked
answered, so the next cancel asks again. Within the cancel's own request
(its hook) the answer is applied as the cancel happens; a delete is asked
before its product goes. A Trash or Withdraw that failed asks nothing.

**Every other cancel** — bulk Trash, *Delete permanently* of a live
invoice, no JavaScript, another plugin, WP-CLI, a forged or expired
answer — changes nothing and leaves the question waiting until answered.
**Where it is asked** (`Relist_Site::full_page()`): the question with its
buttons — *"Invoice "…" was cancelled. Put its N fish back for sale?"
[Yes, list them] [No]* and *Choose line by line* (the invoice's page
opens the dialog) — is shown at the top of the **Invoices pages and of
Today only**. Every other admin page shows at most **one quiet line**,
whatever the number of invoices waiting: *"1 cancelled invoice is waiting
for your answer: do its fish go back on sale? The shop's stock stays as
it is until you answer. Answer on the Invoices page"* — a link, no form,
no button: a tap on a phone on the way to something else can never
change the shop's stock. Today's own line under Customers stays. *Yes*
puts back the lines ticked by default (one fish: *"Put its fish back for
sale?"*).

**Never asked for an invoice that was already in the Trash**: WordPress
empties its Trash by itself 30 days after an item went in. A permanent
delete asks only when the invoice was live just before it; one deleted
out of the Trash (by hand or by WordPress) was cancelled the day it went
there — what was asked that day stands, and an invoice trashed before
this question existed asks nothing, on any day
(`Relist::cancelled()`).

What nobody can answer any more leaves the waiting
list (`Relist::prune()`, only while something waits): an invoice paid
after it was cancelled (its order holds the fish — its page says so), one
that is gone, has no fish, or is live again. No notice without buttons,
no Today line for it.

**Restore** from the Trash of an invoice whose fish were put back: the
notice asks *"Take these N fish off sale again for this invoice?"* — each
stock goes down by what was added, never below 0, and when some may have
been sold meanwhile it gives the stock as it is now and what to do: *"1
Clown Tang was no longer in the shop's stock (now 0) — it may have been
sold since. The invoice is live again and still asks for it: check the
orders, then edit the invoice or move it to the Trash."* (WooCommerce
restores a product with the status it had, so a restored invoice is
usually published again — its link works; the stored state is brought up
to date at once, so Systems holds its fish for it again; the notice says
which.) A
restored invoice with nothing put back asks nothing; cancelled again, it
asks again.

Never asked: a paid invoice (its order holds the fish), an invoice made by
hand (no tank group, no lines kept here), an invoice without fish.

Memory: the option `fishotel_invoices_relist` (not autoloaded; invoice id
→ state, answer, per line what was put back, the log) and
`fishotel_invoices_relist_pending` (autoloaded, empty while nothing
waits, so the notice costs no query). Product meta `_fh_stock_notes`.
One named lock per invoice for the answer (`Store::lock_relist()`), so
two answers at the same moment run once, and one for the memory itself
(`Store::lock_relist_memory()`, waiting up to 5 seconds), so two answers
for two invoices at the same moment never lose one's record. A double
click on a Trash link never skips the dialog (`clickAction()`); Cancel,
Escape and a click outside cancel nothing (`answerFor()`).

(These locks are taken one inside another. MySQL before 5.7.5 — 2014 —
gives up a named lock when the same connection takes a second one;
MariaDB 10.0.2 and later and MySQL 5.7.5 and later keep both. On such an
old server two answers for one invoice sent in the same second could
both run. Nothing was changed for it: look once at Tools → Site Health →
Info → Database on the live site; anything from the last ten years is
fine.)

## Who can find an invoice

An invoice is opened by its link. "Hidden" keeps a product out of the
shop, the category page and the site search, but WordPress and
WooCommerce still listed it — handle, fish, price and link — for any
logged-out visitor in the product sitemap, the REST lists of products
(`wp/v2/product`, the Store API's `wc/store/…/products`) and the REST
search. `class-visibility.php` takes the products of the Invoices
category (the slug in Settings, and `invoices`) out of those four lists
and marks an invoice's own page `noindex`. Invoices made by hand are
covered the same way; no product is changed. Someone who may manage the
shop still sees everything.

Not covered, on purpose: the invoice's own page and a product asked for
by its id still answer — the link is how the customer opens it. A
sitemap built by an SEO plugin is that plugin's to configure.

## Data

`{prefix}fh_invoices` and `{prefix}fh_invoice_lines`, made by dbDelta
behind the autoloaded option `fishotel_invoices_db_version` (written only
once both tables and every column exist; `fishotel_invoices_db_retry`
spaces the retries of a failed install). `class-store.php` is the only
file that talks to the database. Each line keeps the ids it came from:
shop product and variation, species-list entry, tank group (Clean Room
stay), its size, its source (`tank` / `product` / `species` / `typed`)
and whether it takes from shop stock.

States: `draft`, `published`, `paid`, `trashed`, `cancelled` (a withdrawn
draft, or an invoice whose product is gone).

A front-end request costs no query from this section. The two order
hooks return before any query unless the order is paid, cancelled or
failed, and then run one indexed query plus one read of the row right
before it is written — so the paid action fires once per payment even
when a screen still holds the row from before. The visibility hooks ask
nothing until a sitemap or a REST product list is built; the `noindex`
is decided from what WordPress already loaded for the page.

## What other code can rely on

Functions (global; they exist while the Misc plugin is active and answer
an empty array while the section is off — guard with `function_exists()`):

- `fishotel_invoices_lines_for_product( int $product_id ): array` — the
  lines of an invoice product, each with `id`, `invoice_id`, `kind`,
  `name`, `qty`, `unit_price`, `amount`, `product_id`, `variation_id`,
  `species_id`, `stay_id`, `size_slug`, `size_label`, `source`,
  `take_stock`, `sort`. For a hand-made invoice: the lines as the theme
  reads them, `source` = `hand`, no ids.
- `fishotel_invoices_for_order( int $order_id ): array` — the invoices in
  an order (`id`, `product_id`, `made_by_hand`, `handle`,
  `forum_user_id`, `customer_id`, `customer_name`, `customer_email`,
  `state`, `title`, `total`, `flat_total`, `shipping`, `shipping_slug`,
  `order_id`, `url`, `lines`).
- `fishotel_invoices_fish_for_products( int[] $product_ids ): array`
  (0.46.28) — product id → its lines (the shape above), for many invoices
  at once: the invoices built here in ONE read of the invoices and one of
  their lines, however many; a hand-made one from its product; a product
  that is not an invoice is left out. What Packing reads to find the bag
  of an invoice fish on a screen that lists many orders.
- `fishotel_invoices_is_adjustment( $name ): bool` — whether a name is
  the one an **Adjustment** goes by. The theme knows fish, credits and
  notes only, so the line that brings an invoice up to a stated price
  reaches an order as a *fish* line: a product-less line flagged
  `_fh_invoice_fish`, or a kind-`fish` row of the `_fh_invoice_lines`
  JSON, named "Adjustment", quantity 1. Its name is the only marker
  there is (`Invoices::ADJUSTMENT_NAME`; a fish cannot be given that
  name — Publish refuses it). It is money, not a fish: every reader of
  an invoice's fish lines asks this first — Packing (nothing to bag),
  Lost Fish (never owed, never "the rest of the order"), the Clean
  Room's Real sales (counted with the credits) and Today (nothing to
  ship). Pure: unlike the two above it answers the same while the
  section is switched off, because the orders it wrote stay. The two
  functions above hand the line out as kind `discount` with a positive
  `amount` — also for a hand-made invoice with an "Adjustment x1" line.

A function that exists is not a section that is switched on: the plugin
loads every section's file. Ask `Invoices::is_on()` before saying "the
Invoices section is there" (the Clean Room's Stats and Lost Fish do).
`Invoices::use_doubles( $store, $shop )` answers the contract functions
from a test's twins.

Actions:

- `do_action( 'fishotel_invoice_paid', $invoice_id, $order_id )` — once
  per payment, when an order containing the invoice is paid (again when
  the same order is paid again after it failed or was cancelled).
- `do_action( 'fishotel_invoice_released', $invoice_id, $order_id )` —
  when that order is cancelled or fails and the invoice is open again.

Filter:

- `fishotel_invoices_search_groups` ( `$groups`, `$term`, `$invoice_id` )
  — the grouped answer of the picker's search.

Meta keys: product `_fh_invoice_id` (this section's), `_fh_invoice_lines`
and `_fh_invoice_order_id` (the theme's, the second only read); order
item `_fh_invoice_product_id`, `_fh_invoice_title`, `_fh_invoice_fish`,
`_fh_invoice_credit`, `_fh_invoice_lines` (the theme's, only read);
order `_fishotel_is_fulfillment` (only read: a combined-box copy pays
for nothing).

Hooks of WordPress and WooCommerce it listens to, besides the two order
hooks: `wp_sitemaps_posts_query_args`, `rest_product_query`,
`rest_post_search_query`, `pre_get_posts` (Store API product list only),
`wp_robots`, `woocommerce_duplicate_product_exclude_meta`, and for a
cancelled invoice `trashed_post`, `before_delete_post`, `untrashed_post`
(every request: a cancel may come from WP-CLI) and, in wp-admin,
`admin_notices`, `post_row_actions`, `add_meta_boxes_product`.

Options: `fishotel_invoices_settings` (not autoloaded),
`fishotel_invoices_db_version`, `fishotel_invoices_db_retry`,
`fishotel_invoices_relist` (not autoloaded), `fishotel_invoices_relist_pending`.

AJAX (`wp_ajax_fishotel_invoices_<op>`, capability + nonce
`fishotel_invoices_admin`): `search`, `handles`, `customers`, `save`,
`precheck`, `publish`, `update`, `trash`, `discard`, `forum`, `settings`,
`relist_preview` (what the cancel dialog shows, by invoice or product)
and `relist` (the answer for an invoice already cancelled, with the
invoice's own nonce too). `trash` and `discard` also read the dialog's
`fh_relist` / `fh_relist_lines` / `fh_relist_nonce`. admin-post
`fishotel_invoices_relist`: the waiting notice's buttons.
There is no REST route. A refusal carries a `code`: `conflict` (HTTP 409:
the page is behind), `busy` (another request holds the invoice),
`precheck`, `errors`, `confirm`, `locked`, `state`, `missing`, `input`,
`shop`, `verify`, `db`, `orphan`.

The forum list and the list of invoices show what the customer is
CHARGED — the product's price. When that is no longer the invoice's
total (the price was changed on the product by hand, or it carries a
sale price), the forum line shows the product's price with a note, and
the list flags the row.

Health log: `do_action( 'fishotel_log', level, 'invoices', message, context )`.

## What it reaches, and what happens without it

- **WooCommerce** — required. Without it the page says so and nothing
  else runs.
- **Clean Room section** — the "In the tanks now" group of the search
  and the species list. Reached through `class_exists()` /
  `method_exists()` only (`class-tanks.php`); when it is absent, older or
  off, the search says the group is unavailable and the rest works.
  The other way round, the Clean Room reads `Store::stay_holds()`: the
  fish lines of invoices that are **published and not paid yet** (the
  same lines the builder's "N on other open invoices" counts, but not
  drafts, and only while the invoice's product is published in the
  shop), one row per tank group and invoice with who it is for, the day
  it was published and the invoice's page. Those fish are **held for
  the invoice** on the Board, the Stays tab, the phone and the product
  box until it is paid (then its order reserves them), withdrawn or
  trashed (then they are free again). Nothing is stored for it.
- **The theme's invoice module** — itemises a paid order into one line
  per fish and locks the product. Without it the invoice is still one
  order line and the paid sync still works from the order itself.
- **Health section** — optional; the log action is simply not heard.

## Settings

Product category (slug), title and short-description formats, the
shipping classes meant by Premium and Free, the two featured images and
the threshold between them. Defaults live in code (category `invoices`,
classes `premium` / `free`, threshold 400, no image); nothing is written
to the database until Settings is saved.

## On the Today page

While a cancelled invoice waits for the answer above, a second line:
**"Invoices: 1 cancelled — say whether its fish go back on sale"** (or
"back from the Trash — say whether its fish come off sale again"),
linked to the invoice's page; the question itself, with its buttons, is
at the top of the Today page too. It counts only what can still be answered
(an invoice paid after it was cancelled, gone or live again is dropped
first); no query while nothing waits.

Its usual line: while this section is on, the Today page and its widget show one line
for it under **Customers** — **"Invoices: 2 published and not paid for 7
days or more"**, with a link to the published invoices. The number of
days is **Settings → On the Today page** (default 7, from 1 to 90). No
line when no invoice has waited that long, and none for a user who may
not open this section. It is hooked in wp-admin only: one COUNT query,
once per request (`class-today-line.php`).

## Tests

Plain PHP with stubs, each file standalone, non-zero exit on failure
(a PHP notice counts as a failure):

```
for f in includes/sections/invoices/tests/*-test.php; do php "$f" || break; done
node includes/sections/invoices/tests/invoices-admin.test.js
node includes/sections/invoices/tests/invoices-relist.test.js
```

`lines` (amounts and sums), `grammar` (the description as the theme
reads it), `format`, `rules`, `store`, `settings`, `publish`,
`edit-trash`, `trash-off`, `precheck`, `sync`, `search`, `tanks`,
`contracts`, `admin`, `visibility` — 1,063 checks —, `stay-holds`
(`Store::stay_holds()`: published only, the product published, one row
per group and invoice, the site's date, the invoice's page; the
builder's own count unchanged — 10 checks), `consumers` (the
seam: the real readers of the Clean Room's Stats, Lost Fish, Packing and
Today, loaded together, against the real `fishotel_invoices_for_order()`
and an invoice with an Adjustment — itemised and kept as one line,
section off and on; 31 checks) and
`relist` (a cancelled invoice's fish back on sale: which stock a
line counts on, the ticks and why not, *Reserve sold fish…* on and off,
two lines sharing one stock, put back only ticked lines with
WooCommerce's own stock function and never twice, notes, every cancel
route — the Trash here, Withdraw, the product screen / list Trash with
the dialog's answer, bulk Trash, a forged nonce, no capability, Delete
permanently, a paid invoice —, the notice's Yes / No, restore and take
off (never below 0), the AJAX's capability and nonce, the Today line;
and the review fixes: an old answer on an invoice restored or cancelled
again changes nothing, a restored invoice is published again at once,
fish in a Spa tank never ticked, a draft and *Reserve sold fish…* off
tick nothing, an invoice paid after it was cancelled leaves the waiting
list, the restore message's stock now, the memory's lock, a draft's
name, "its fish"; and the guards no test covered before — the lock, what
can go back, the AJAX nonce, once per request, rights for the notes box
and the script, a copied mark, an On-hold order counted once, a trashed
fish product, a change of 0, the memory's oldest entries, a closed
group (the fish no longer in their tank, never "reserved"), the memory read fresh, a failed Withdraw (a second Withdraw of a draft withdrawn elsewhere applies no answer), a copied mark deleted for good (never asks about the live invoice);
and the look-over fixes (sections 13–17): the shop is "short" only of
fish standing in a Clean Room tank and of the same size (10 of the same
fish in a Spa tank, five of another size, a group with no size written,
a tank of no known room: nothing ticked, and sent ticked anyway nothing
is added; two lines of one invoice on one stock, one of them in the
Spa), an invoice already in the Trash never asks (emptied by WordPress
with nobody logged in, or by hand; one trashed now keeps its one
question; a live one deleted in one go asks), the question with its
buttons only on the Invoices pages and Today and one quiet line with no
form and no button elsewhere (one or three waiting), the Undo (the stock
exactly as before, the question waits again, refused when a fish sold
meanwhile with nothing changed, refused twice, forged, without the
right, after "No" and after a restore; still exact after the stock was
raised by hand; a refusal shown in red, never green), the days
written 12-03-26 in the site's own day, and — after the second review —
the Undo's own guards one by one (still there after a later "Leave";
15 minutes; refused while the invoice is live again, when the stock is
lower than right after the listing also from a stock above 1, with two
lines on one stock, when the shop stopped counting the stock, when
another invoice listed on that stock afterwards, while another window
holds the invoice's lock, and written on the invoice's log; "ok" only
when something came off), a refused answer in red through every route
(the notice, the dialog, the answer that travels with the cancel) with
the question left waiting, the stock checked again after the change, a
line not picked from a tank held to the Clean Room count, the quiet
line for an invoice back from the Trash, "Delete permanently" with the
window's answer while the question waits, and a line that names its size
in Systems' own word; 520 checks), `tanks-test.php` (a temporary tank
read as what is set up in it, for one group and for every group of a
product),
`invoices-relist.test.js` (the dialog's answer on a Trash link, the
ticks, the count, a double click, what each button answers; 21 checks)
and
`invoices-admin.test.js` — 114 checks: the picker's sums against the same
`tests/fixtures/invoice-maths.json` the server test reads. The real
`Shop` class runs on in-memory WooCommerce stubs (`wc-stubs.php`); the
tables are an in-memory twin (`fake-store.php`).
