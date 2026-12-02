# One FisHotel menu — headless tests

No WordPress, browser, database or network. `wp-stubs.php` (not a test) holds `check()`, a hook registry,
the person's capabilities, post types, `remove_menu_page()`, the enqueue calls, and the menu globals of the
throwaway copy with every project live (`fh_seed_admin()`, with Batch Manager, ShipTracker or the theme left
out on request; `fh_as_shop_manager()` removes what WordPress refuses a shop manager).

```
php  includes/sections/menu/tests/menu-map-test.php
php  includes/sections/menu/tests/where-test.php
php  includes/sections/menu/tests/menu-wp-test.php
node includes/sections/menu/tests/where.test.js
```

- **menu-map-test.php** — the map: 7 groups, the 32 labels in plan order, old places, plain links for other
  projects' pages, every Misc `MENU_SLUG` in the code has an entry; page-hook names; the rebuilt menu with
  every project live (order, labels, Lost Fish's count, capabilities, a heading on the first entry of each
  group); the existence filter (Batch Manager off, ShipTracker off, another theme, only Misc with Today
  off); the hidden-row rule (a second Ship Day row hidden, nothing dropped, Misc's old Ship Day link used,
  an unknown Misc page kept visible); the capability filter (shop manager, a post type the person may not
  edit; "Fish for sale at $0.00" for admins only); labels with a smaller hint and an unbreakable hyphen;
  pages a later release adds under a hidden menu (picked up, a plain link at the end, lit, only for people who
  may open them); the highlight map (theme pages, Batch pages, Master Fish, Batch Fish / Requests / Stickers,
  announcements, entries not shown); take-out and put-back.
- **where-test.php** — the word list (addresses inside wp-admin, every entry findable at its own address and
  group, labels start like their entry, Ship Day sub-results need the real page, tab and block links, text
  links before Batch 10.41; the Advanced Settings results; the pickup check; WooCommerce's and Code Snippets'
  rows); the ranking rules; at most 6; arrows and capitals; the cases in
  `fixtures/rank-cases.json`; every old menu name finds its new place first; the existence and capability
  filter; rows from `fishotel_where_is_it` (kept, or dropped when outside wp-admin, nameless, wordless or
  badly formed, with no PHP warning);
  `fixtures/where-rows.json` is today's list (`--write-fixture` writes it); what the page gets.
- **menu-wp-test.php** — nothing hooked while off; the hooks and priorities while on (9999, after Batch's
  10); the Today and Tools home views offer their actions; the switch reloads the page; the rebuild on
  WordPress's globals (label, `manage_woocommerce`, icon, page-hook names untouched, three menus out and
  their pages kept, Tools home keeps `manage_options`); shop manager; someone who cannot manage the shop
  keeps everything; the highlight on a theme page (row out, lit, row back), a Misc page, a Master Fish and a
  Batch Fish after Batch's own filter, a product untouched; the assets (version pin, word list in the page,
  filter rows, 7 headings, Dark admin rules, the table heading's colour, the flyout that scrolls, the menu box
  that beats Batch's `!important` search-box rule, the smaller hint); Batch before 10.41 gets text links, 10.41
  ids; Batch and ShipTracker off leave their results out; the Today box; the Tools home table, its links and
  wording, only for entries in the menu; nothing at all (no box, no word list, no table, no empty menu) for
  someone without `manage_woocommerce` or with nothing to open; House Account found whatever WordPress names
  its hook on this page; a page added later under a hidden menu stays in the menu, lights and is found; which
  search results a person gets (each check asks its capability: page, post type, orders, capability); WooCommerce's
  Customers / Products / Coupons, Code Snippets and the theme's pages; "Local pickups today" only with pickup on.
- **where.test.js** — `assets/menu.js` ranks `fixtures/where-rows.json` exactly as PHP does (same rules,
  same cases) and writes names, places and addresses as text (a `"` in an address cannot add an attribute).

## By hand on a site

1. Tools home & on/off: switch "One FisHotel menu" on; the page reloads with the FisHotel menu.
2. Open every entry: each opens its page with that entry lit; Group Orders, ShipTracker and FisHotel Theme
   are gone from the sidebar; their old addresses still open.
3. Type *holiday*, *group orders delivery*, *shiptracker settings letters* in the box; Enter opens the first.
4. Log in as a shop manager: FisHotel with Today first; no Tools home, no Group Orders.
5. Switch it off: today's four menus are back on the reload.
