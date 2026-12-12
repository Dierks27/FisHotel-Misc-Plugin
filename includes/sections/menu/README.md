# One FisHotel menu

One **FisHotel** menu, sorted by job, in place of four: FisHotel Tools, Group Orders (Batch Manager),
ShipTracker and FisHotel Theme. A **"Where is it?"** box at the top of the menu (and on the Today and
Tools home pages) finds any FisHotel page by a word, old menu names included.

Like every section it arrives **switched off**. One click on its card on **Tools home & on/off**
(FisHotel Tools → Dashboard) turns it on or off; the page reloads by itself, so the sidebar changes at
once. Switched off, every menu and every page is exactly as before: nothing was moved for real.

## What it changes, and what it does not

- **No page is registered again.** Every page keeps its address, its screen id (for example
  `group-orders_page_fishotel-shipping`, `shiptracker_page_fst-analytics`), its capability, its scripts
  and its `load-` hooks. Bookmarks and every link between the plugins keep working.
- Misc's top menu `fishotel-misc` (position 4, under Dashboard) is labelled **FisHotel**, with a palm tree,
  and asks `manage_woocommerce` (shop managers see it). The **Tools home & on/off** row keeps
  `manage_options`.
- Its submenu is rebuilt in job order. Misc's own pages and Batch Manager's Ship Day keep their rows (only
  the label changes; Lost Fish keeps its red count). Other projects' pages are **plain links**
  (`admin.php?page=…`), so WordPress still files them under their old parent.
- **Group Orders, ShipTracker and FisHotel Theme leave the sidebar** (`remove_menu_page()`); their pages
  stay where WordPress filed them. Side effect: Batch Manager's Arcade (capability `read`) no longer shows
  a lone "Group Orders" menu to shop managers.
- WooCommerce, Products, Payments, Analytics, Marketing, Settings → FisHotel SMTP and Code
  Snippets stay where they are (the search box finds the first three FisHotel-related ones).
- Only people who can manage the shop (`manage_woocommerce`) get the new menu; everyone else keeps
  today's menus.

## The menu (33 entries in 7 groups)

Each label starts with the heading the page itself shows; a hint in brackets after it is drawn a little smaller
and lighter, so the heading leads (the words are the plan's). Grey capitals are group headings drawn by CSS on
the first entry of each group (not links: WordPress uses the first entry as the top menu's link). The hover
flyout (FisHotel shut on another page, or the sidebar folded) is taller than most screens, so it scrolls
inside itself instead of running below the screen.

| Group | Entries (old place) |
|---|---|
| START | Today · Tools home & on/off (FisHotel Tools → Dashboard) |
| SHIP DAY & PICKUPS | Ship Day · Packing · Foam Cuts · Weather · Scan Combinable (combine orders) (FisHotel Theme) |
| SHIPPING | Shipments · Analytics (shipping) · ShipTracker settings (ShipTracker) · Delivery (days, holidays, pickup) (Group Orders) |
| CUSTOMERS & INVOICES | Invoices · Requests · Lost Fish · Sticker Giveaway · Lottery Draw · Events (games, drawings, giveaways) · House Account (Batch's hidden `fishotel-wallets`) |
| FISH ROOM & STOCK | Systems (the tanks page: the Spa and Clean Room tanks; FisHotel Tools → Clean Room before 0.46.30, so the "Menus moved" table still lists it as old place → new place for people who knew the old name) · Coming Soon · Product checks · Product Archive · Fish for sale at $0.00 (Master Fish Library, `edit.php?post_type=fish_master`) · Medication Store (FisHotel Theme) |
| WEBSITE | FisHotel Theme (website look) (its 12 pages open from its cards) · Announcer (announcements) · Visitor Stats · FisHotel Snippets |
| SETTINGS & TOOLS | Health · Shop App · Theme tools (FisHotel Theme → Tools) · Med listings (clean-up) · Batch Manager (old group orders, price import) (Group Orders → Batches) |

The map is `class-map.php` (data only). Rules (`class-builder.php`):

- **An entry shows only if its page exists** for this request — WordPress registers a submenu page only for
  people who may open it, so the check is its page hook in `$_registered_pages`; a post type must exist with
  a screen, and the person must be able to edit it. Batch Manager off, ShipTracker off (or WooCommerce off),
  another theme, a Misc section off: those entries are simply not there. No "Sorry, you are not allowed"
  links.
- **Fish for sale at $0.00 is for admins.** The Master Fish Library opens for anyone who may edit posts, but
  the "$0.00" list on it shows to `manage_options` only, so the entry (and its search result) asks
  `manage_options` too. A shop manager can still open the library by its address, as today (the walk list's
  "decide", decided after review).
- **House Account on every page.** Batch Manager registers `fishotel-wallets` with no parent, so WordPress
  names its page hook after the parent of the page being shown (`dashboard_page_…` on the Dashboard,
  `woocommerce_page_…` on Orders, `admin_page_…` on Today); any `<prefix>_page_fishotel-wallets` counts.
- **A page a later release adds** under Group Orders, ShipTracker or FisHotel Theme, which the map does not
  know, stays in the sidebar: a plain link at the end of Settings & tools (its own label, count and
  capability), lit on its page and found by its name in "Where is it?".
- **A Misc row is never dropped** (WordPress refuses a page without its row): a second row for the same
  entry stays, hidden (`fh-menu-hidden`); a Misc page the map does not know yet stays visible at the end of
  Settings & tools. Misc's own old "Ship Day" link (for a Batch Manager before 10.34) is the Ship Day row.
- **The right entry lights.** The theme's 12 pages light FisHotel Theme (website look); Batch's unused pages
  (fish care, invoices, Supplier Stock, Postcards, Casino, Guide, Arcade and the hidden ones) light Batch
  Manager; a Master Fish list/screen lights Fish for sale at $0.00; Batch Fish, Batch Requests and Stickers
  light Batch Manager; an announcement (list, new, edit) lights Announcer. The `parent_file` /
  `submenu_file` filters run at 9999, after Batch Manager's own priority-10 filter. WordPress reads the
  parent back from `$submenu` right after the `parent_file` filter, so the page's own row under its old,
  hidden parent is taken out for that moment and put back on `adminmenu`, once the menu is drawn.

## "Where is it?"

- At the top of the FisHotel menu on every wp-admin page, and wide under the title of **Today** and
  **Tools home & on/off** (for a folded sidebar or a phone).
- Type 2 or more letters: up to 6 pages, each with where it lives ("FisHotel › Shipping", "WooCommerce
  menu"). Enter opens the first (the arrow keys pick another), Esc closes the list. No server request: the
  word list is printed into the page, already filtered to pages that exist and that the person may open.
- Ranking: the start of a page name, then an exact word, then the name containing it, then the start of a
  word, then a word containing the letters; ties keep the list order (`Where::score()` in PHP,
  `assets/menu.js` in the browser, held to the same cases by the tests).
- It knows the **old menu names** as words: fishotel tools, dashboard, group orders delivery, batch hq,
  supplier stock, fish library, master fish library, sourcing, shiptracker, shiptracker settings letters /
  general / carriers / boxes, fishotel theme, theme home, scan combinable, announcer. Arrows in a typed path
  ("ShipTracker > Settings > Letters") do not matter.
- Deep links: tabs use their real addresses (`&tab=letters`, `&tab=arrivals`, `&tab=species`); the Delivery
  page's Holidays and Blocked Dates blocks use their ids `#fishotel-holidays` / `#fishotel-blocked-dates` from
  Batch Manager 10.41, and a text link to the heading before that; Local pickup uses `#fishotel-local-pickup`.
  Import Master Prices and the deposit product sit in the Batch page's folded **Advanced Settings** panel:
  their results say so ("Batch Manager > Advanced Settings > Import Master Prices") and open at that button.
- "Local pickups today" (Ship Day's pickups panel) is offered only while Batch Manager's local pickup is
  switched on; otherwise *pickup* finds "Delivery > Local pickup" first.
- Each theme page has its own result ("FisHotel Theme > FAQ Page", "> Cart Page", "> My Account", …), so its
  name opens it directly; *theme* finds FisHotel Theme (website look) first.
- WooCommerce's own pages people look for are there too, each with its own menu as the place: Orders (also
  *refund*), Customers, Products and Coupons; and Code Snippets' **Snippets**. When nothing matches, the list
  says WooCommerce's own menus did not move.
- **Other plugins can add words** with the `fishotel_where_is_it` filter:

  ```php
  add_filter( 'fishotel_where_is_it', function ( $rows ) {
      $rows[] = array(
          'label' => 'Gift cards',
          'url'   => 'admin.php?page=gift-cards', // inside wp-admin
          'group' => 'WooCommerce',              // a FisHotel group id, or another menu's name
          'words' => 'gift, gift card',          // "a, b" or a list
          'cap'   => 'manage_woocommerce',       // the default
      );
      return $rows;
  } );
  ```

  A row with an address outside wp-admin, no name or no words, or a list where a name, address or group belongs,
  is dropped (without a PHP warning).

## Old place → new place

While the section is on, Tools home shows a small table: every entry that moved or was renamed, its old
place ("Group Orders → Delivery") and its new one, linked; a line under it says every other FisHotel Tools page
keeps its name, and the text above it says how to reach the box from any page (point at FisHotel). The on-screen help texts in the other projects
that still name the old menus ("ShipTracker → Settings → Boxes & label costs", …) are not reworded in this
release; they lead to the same pages, and the table and the search box translate them.

## Dark admin

With the Dark admin section on, the headings, the box and the result list use its colours
(`body.fh-dark-admin`, from `dark-admin/css/scheme.css`). With it off, the table's heading takes the page's
own text colour. The menu box keeps its look (magnifier, colours) on Batch Manager's fish screens too, whose
own search-box rule uses `!important`.

## Files

| File | What |
|---|---|
| `class-menu.php` | Section info, boot, the hooks: `admin_menu` 9999 rebuild, highlight filters and their undo, assets, the boxes and the table |
| `class-map.php` | The groups, the 33 entries, which entry lights for which page / post type, the hidden menus, page-hook names (pure) |
| `class-builder.php` | The new submenu from the map (existence, capability and hidden-row rules), the highlight, take-out and put-back (pure) |
| `class-where.php` | The word list, its ranking and its filter (pure) |
| `assets/menu.css`, `assets/menu.js` | Headings, box, result list, table; the box's behaviour |
| `tests/` | Headless tests, see `tests/README.md` |

Elsewhere: `includes/sections/today/views/page.php` and `admin/views/dashboard.php` each offer one action
(`fishotel_today_after_header`, `fishotel_misc_dashboard_after_header`) that prints nothing while the
section is off; `admin/js/admin-script.js` reloads Tools home after this section's switch;
`includes/class-layout.php` holds its card sentence.

## Where the code differed from the plan (written down)

- **No re-filing.** The plan expected WordPress to move the whole submenu under Today's slug because Today
  is first. WordPress 7.1 does that only for menus that exist before `admin_menu` (core's); plugin menus
  are not re-filed, so `$submenu['fishotel-misc']` keeps its key. The code still asks
  `$_wp_real_parent_file` for the key in case a later WordPress does.
- **The highlight fix runs inside the `parent_file` filter** (right before WordPress reads the parent back)
  instead of at `admin_head`, and the rows go back on `adminmenu`, so the change lasts only while the menu is
  drawn.
- **Batch Requests and Stickers** light Batch Manager too (the plan named Batch Fish only).
- **Search labels** for blocks follow the "page heading first" rule: "Delivery > UPS holidays",
  "Batch Manager > Import Master Prices", "Batch Manager > Deposit product (Requests fee fallback)"; the
  Batch pages that left the sidebar have their own results ("Batch Manager > Supplier Stock (North Star,
  SDC)", "> Casino", …) so they stay findable.
- "Packing (bags and boxes)" no longer has the word *boxes*, so "boxes" finds the Boxes list's home
  (ShipTracker settings > Boxes & label costs) first.
- People who cannot `manage_woocommerce` keep today's menus untouched.

After the two reviews (owner's eyes and correctness):

- **Labels unchanged, hint smaller.** Seven labels wrap at the sidebar's width. The plan's labels are kept
  word for word (the page heading first); only the bracket part is drawn smaller and lighter, and
  "(clean‑up)" no longer breaks at its hyphen. The group headings' letter spacing is a little tighter so
  "CUSTOMERS & INVOICES" fits on one line.
- **"Fish for sale at $0.00" asks `manage_options`** (see above).
- **Theme tools' search result** reads "FisHotel Theme > Theme tools (one-time jobs)", like the theme's other
  pages, so *theme* finds FisHotel Theme (website look) first. The menu entry is still "Theme tools".
- **Words moved, none lost:** the theme hub row no longer carries the twelve page names (each page has its own
  row now); Lost Fish's *refund* became *doa refund* / *lost fish refund*, so *refund* opens Orders first;
  The tanks page's *species* moved to its new "Systems > Species" row (the menu calls the page Systems; "clean room" still finds it); "Delivery > Local pickup" gained
  *holidays* (pickup days close on holidays), so *holiday* lists the plan's five results.
