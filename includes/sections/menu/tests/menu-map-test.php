<?php
/**
 * One FisHotel menu: the menu map, the existence filter, the hidden-row
 * rule, the capability filter and the highlight map (post types too).
 * Pure: Map and Builder take plain arrays and callbacks, no WordPress.
 *
 * Run from the plugin root:
 *   php includes/sections/menu/tests/menu-map-test.php
 *
 * @package FisHotel\Misc\Sections\Menu
 */

require __DIR__ . '/wp-stubs.php';
fh_require( 'class-map.php' );
fh_require( 'class-builder.php' );

use FisHotel\Misc\Sections\Menu\Map;
use FisHotel\Misc\Sections\Menu\Builder;

/** Run the builder the way the section does, on the seeded globals. */
function fh_build( array $own = null ) {
	global $submenu, $admin_page_hooks, $_registered_pages;
	$own    = null === $own ? $submenu['fishotel-misc'] : $own;
	$exists = function ( array $e ) use ( $admin_page_hooks, $_registered_pages ) {
		if ( 'cpt' === $e['kind'] ) {
			return post_type_exists( $e['slug'] );
		}
		return isset( $_registered_pages[ Map::hook_name( $e['slug'], $e['parent'], $admin_page_hooks ) ] );
	};
	$cap_of = function ( array $e ) use ( $submenu ) {
		if ( 'cpt' === $e['kind'] ) {
			return get_post_type_object( $e['slug'] )->cap->edit_posts;
		}
		foreach ( isset( $submenu[ $e['parent'] ] ) ? $submenu[ $e['parent'] ] : array() as $row ) {
			if ( $row[2] === $e['slug'] ) {
				return $row[1];
			}
		}
		return 'manage_options';
	};
	return Builder::rows( $own, $exists, $cap_of, 'current_user_can' );
}

function fh_labels( array $rows, $visible_only = true ) {
	$out = array();
	foreach ( $rows as $r ) {
		if ( $visible_only && false !== strpos( isset( $r[4] ) ? $r[4] : '', 'fh-menu-hidden' ) ) {
			continue;
		}
		// The menu draws a label's hint in brackets smaller ("Scan Combinable <span class="fh-hint">(combine
		// orders)</span>") and keeps a count bubble; the words are the plan's label.
		$text  = preg_replace( '#<span class="(?:awaiting-mod|update-plugins|count)[^"]*".*#s', '', $r[0] );
		$out[] = trim( str_replace( "\u{2011}", '-', html_entity_decode( strip_tags( $text ), ENT_QUOTES ) ) );
	}
	return $out;
}

$fh_plan = array(
	'Today', 'Tools home & on/off',
	'Ship Day', 'Packing', 'Foam Cuts', 'Weather', 'Scan Combinable (combine orders)',
	'Shipments', 'Delivery (days, holidays, pickup)', 'Analytics (shipping)', 'ShipTracker settings',
	'Invoices', 'Requests', 'Lost Fish', 'Sticker Giveaway', 'Lottery Draw', 'Events (games, drawings, giveaways)', 'House Account',
	'Systems', 'Coming Soon', 'Product checks', 'Product Archive', 'Fish for sale at $0.00 (Master Fish Library)', 'Medication Store',
	'FisHotel Theme (website look)', 'Announcer (announcements)', 'Visitor Stats', 'FisHotel Snippets',
	'Health', 'Shop App', 'Theme tools', 'Med listings (clean-up)', 'Batch Manager (old group orders, price import)',
);

echo "The map (plan part 2)\n";
$fh_groups  = Map::groups();
$fh_entries = Map::entries();
check( 'seven groups in job order, START first (still fits with Today off)', array( 'start', 'shipday', 'shipping', 'customers', 'fish', 'website', 'tools' ) === array_keys( $fh_groups ) && 'Start' === $fh_groups['start'] && 'Ship Day & pickups' === $fh_groups['shipday'] && 'Settings & tools' === $fh_groups['tools'] );
check( '33 entries, each label as the plan gives it, in that order', $fh_plan === array_column( $fh_entries, 'label' ), implode( ' | ', array_column( $fh_entries, 'label' ) ) );
check( 'every entry key once', count( $fh_entries ) === count( array_unique( array_column( $fh_entries, 'key' ) ) ) );
$fh_bad = array();
foreach ( $fh_entries as $e ) {
	if ( ! isset( $fh_groups[ $e['group'] ] ) || ! in_array( $e['kind'], array( 'own', 'page', 'cpt' ), true ) || '' === (string) $e['slug'] || '' === (string) $e['old'] ) {
		$fh_bad[] = $e['key'];
	}
}
check( 'every entry has a group, a kind, a slug and its old place', array() === $fh_bad, implode( ', ', $fh_bad ) );
$fh_by = array_column( $fh_entries, null, 'key' );
check( 'labels start with the heading the page shows (Delivery, Analytics, Scan Combinable, FisHotel Theme, Announcer, Med listings, Batch Manager)',
	0 === strpos( $fh_by['delivery']['label'], 'Delivery' ) && 0 === strpos( $fh_by['analytics']['label'], 'Analytics' ) && 0 === strpos( $fh_by['scan-combinable']['label'], 'Scan Combinable' )
	&& 0 === strpos( $fh_by['theme']['label'], 'FisHotel Theme' ) && 0 === strpos( $fh_by['announcer']['label'], 'Announcer' ) && 0 === strpos( $fh_by['med-listings']['label'], 'Med listings' ) && 0 === strpos( $fh_by['batch']['label'], 'Batch Manager' ) );
check( 'no page is re-registered: other projects\' pages are plain links (admin.php?page=…), a post type its list',
	'admin.php?page=fst-analytics' === Map::target( $fh_by['analytics'] ) && 'admin.php?page=fishotel-wallets' === Map::target( $fh_by['house-account'] ) && 'edit.php?post_type=fish_master' === Map::target( $fh_by['zero-price'] ) && 'fishotel-misc-packing' === Map::target( $fh_by['packing'] ) && 'edit.php?post_type=fishotel_announce' === Map::target( $fh_by['announcer'] ) );
check( 'old parents: Delivery under Group Orders, Analytics under ShipTracker, House Account a hidden page, Theme tools under FisHotel Theme',
	'fishotel-batch-hq' === $fh_by['delivery']['parent'] && 'fst-dashboard' === $fh_by['analytics']['parent'] && '' === $fh_by['house-account']['parent'] && 'fishotel-theme' === $fh_by['theme-tools']['parent'] );
check( 'Misc\'s old Ship Day link (Batch before 10.34) counts as the Ship Day row', in_array( 'admin.php?page=fishotel-invoicing&tab=ship-day', $fh_by['ship-day']['alt'], true ) );
check( 'three top menus are hidden: Group Orders, ShipTracker, FisHotel Theme', array( 'fishotel-batch-hq', 'fst-dashboard', 'fishotel-theme' ) === Map::HIDE );
check( 'the top menu asks manage_woocommerce; Tools home keeps manage_options', 'manage_woocommerce' === Map::TOP_CAP && 'manage_options' === Map::HOME_CAP );

// Every Misc page in the code has an entry (a section added later would be noticed here).
$fh_code_slugs = array();
foreach ( glob( FISHOTEL_MISC_PATH . 'includes/sections/*/class-*.php' ) as $fh_file ) {
	$fh_src = (string) file_get_contents( $fh_file );
	if ( preg_match_all( "#const MENU_SLUG\s*=\s*'([^']+)'#", $fh_src, $m ) ) {
		$fh_code_slugs = array_merge( $fh_code_slugs, $m[1] );
	}
}
$fh_own = array();
foreach ( $fh_entries as $e ) {
	if ( 'own' === $e['kind'] ) {
		$fh_own[] = $e['slug'];
	}
}
$fh_missing = array_diff( array_unique( $fh_code_slugs ), $fh_own );
check( 'every Misc section page (MENU_SLUG in the code) has its entry', count( $fh_code_slugs ) >= 15 && array() === $fh_missing, implode( ', ', $fh_missing ) );

echo "\nHook names (the existence check reads WordPress's own registered list)\n";
$fh_aph = array( 'fishotel-batch-hq' => 'group-orders', 'fst-dashboard' => 'shiptracker', 'fishotel-misc' => 'fishotel-tools', 'options-general.php' => 'settings' );
check( 'a page under Group Orders', 'group-orders_page_fishotel-shipping' === Map::hook_name( 'fishotel-shipping', 'fishotel-batch-hq', $fh_aph ) );
check( 'a top-level page', 'toplevel_page_fst-dashboard' === Map::hook_name( 'fst-dashboard', 'fst-dashboard', $fh_aph ) && 'toplevel_page_fishotel-batch-hq' === Map::hook_name( 'fishotel-batch-hq', 'fishotel-batch-hq', $fh_aph ) );
check( 'a hidden page', 'admin_page_fishotel-wallets' === Map::hook_name( 'fishotel-wallets', '', $fh_aph ) );
check( 'a Settings page', 'settings_page_fishotel-smtp' === Map::hook_name( 'fishotel-smtp', 'options-general.php', $fh_aph ) );
check( 'a parent that is not there', 'admin_page_fst-analytics' === Map::hook_name( 'fst-analytics', 'fst-dashboard', array() ) );

echo "\nThe menu, every project live\n";
fh_seed_admin();
$fh_out = fh_build();
check( 'the 33 entries in plan order', $fh_plan === fh_labels( $fh_out['rows'] ), implode( ' | ', fh_labels( $fh_out['rows'] ) ) );
$fh_rows = array_column( $fh_out['rows'], null, 2 );
check( 'Misc\'s own rows keep slug, capability and page title (only the label changes)', 'manage_options' === $fh_rows['fishotel-misc'][1] && 'Dashboard' === $fh_rows['fishotel-misc'][3] && 'Tools home &amp; on/off' === $fh_rows['fishotel-misc'][0] && 'manage_options' === $fh_rows['fishotel-ship-day'][1] && 'Med listings' === $fh_rows['fishotel-misc-med-listings'][3] );
check( 'Lost Fish keeps its red count', 'Lost Fish <span class="awaiting-mod">3</span>' === $fh_rows['fishotel-misc-lost-fish'][0] );
check( 'other projects\' pages: plain links with their own capability', 'manage_woocommerce' === $fh_rows['admin.php?page=fst-analytics'][1] && 'manage_options' === $fh_rows['admin.php?page=fishotel-shipping'][1] && 'manage_woocommerce' === $fh_rows['admin.php?page=fishotel-scan-combinable'][1] && 'manage_options' === $fh_rows['admin.php?page=fishotel-wallets'][1] && 'manage_options' === $fh_rows['edit.php?post_type=fish_master'][1] );
check( 'the hint in brackets is drawn smaller; the label starts with the page heading as before', 'Scan Combinable <span class="fh-hint">(combine orders)</span>' === $fh_rows['admin.php?page=fishotel-scan-combinable'][0] && 'Today' === $fh_rows['fishotel-misc-today'][0] && 'Batch Manager <span class="fh-hint">(old group orders, price import)</span>' === $fh_rows['admin.php?page=fishotel-batch-hq'][0], $fh_rows['admin.php?page=fishotel-scan-combinable'][0] );
check( '… "(clean-up)" never breaks at its hyphen', false !== strpos( $fh_rows['fishotel-misc-med-listings'][0], "(clean\u{2011}up)" ) );
check( '… and a count bubble stays after the label', 'Lost Fish <span class="awaiting-mod">3</span>' === $fh_rows['fishotel-misc-lost-fish'][0] );
$fh_starts = array();
foreach ( $fh_out['rows'] as $r ) {
	if ( preg_match( '#\bfh-g-first\b#', isset( $r[4] ) ? $r[4] : '' ) && preg_match( '#\bfh-g-(?!first\b)([a-z]+)\b#', $r[4], $g ) ) {
		$fh_starts[] = $g[1] . ':' . fh_labels( array( $r ) )[0];
	}
}
check( 'a group heading on the first entry of each group', array( 'start:Today', 'shipday:Ship Day', 'shipping:Shipments', 'customers:Invoices', 'fish:Systems', 'website:FisHotel Theme (website look)', 'tools:Health' ) === $fh_starts, implode( ', ', $fh_starts ) );
check( 'shown: every entry with the address WordPress lights', 33 === count( $fh_out['shown'] ) && 'admin.php?page=fst-settings' === $fh_out['shown']['st-settings'] && 'fishotel-misc-today' === $fh_out['shown']['today'] );
check( 'never delete a Misc row: all 21 are still there', count( fh_misc_rows() ) === count( array_filter( $fh_out['rows'], function ( $r ) { return false === strpos( $r[2], '?page=' ) && 0 !== strpos( $r[2], 'edit.php?post_type=fish_' ); } ) ) );

echo "\nThe existence filter: no dead links\n";
fh_seed_admin( array( 'batch' ) );
$fh_out = fh_build();
$fh_l   = fh_labels( $fh_out['rows'] );
check( 'Batch Manager off: no Ship Day, Delivery, House Account, $0.00 list or Batch Manager entry', ! array_intersect( array( 'Ship Day', 'Delivery (days, holidays, pickup)', 'House Account', 'Fish for sale at $0.00 (Master Fish Library)', 'Batch Manager (old group orders, price import)' ), $fh_l ) && 28 === count( $fh_l ), implode( ' | ', $fh_l ) );
check( '… and the Ship Day & pickups group starts at Packing', in_array( 'shipday:Packing', array_map( function ( $r ) { return preg_match( '#fh-g-first#', $r[4] ) && preg_match( '#fh-g-shipday#', $r[4] ) ? 'shipday:' . $r[0] : ''; }, $fh_out['rows'] ), true ) );
fh_seed_admin( array( 'st' ) );
$fh_l = fh_labels( fh_build()['rows'] );
check( 'ShipTracker off: Shipping shows only Delivery', array( 'Delivery (days, holidays, pickup)' ) === array_values( array_intersect( $fh_l, array( 'Shipments', 'Delivery (days, holidays, pickup)', 'Analytics (shipping)', 'ShipTracker settings' ) ) ) );
fh_seed_admin( array( 'theme' ) );
$fh_l = fh_labels( fh_build()['rows'] );
check( 'another theme: no Scan Combinable, Medication Store, FisHotel Theme or Theme tools', ! array_intersect( array( 'Scan Combinable (combine orders)', 'Medication Store', 'FisHotel Theme (website look)', 'Theme tools' ), $fh_l ) && 29 === count( $fh_l ) );
fh_seed_admin( array( 'batch', 'st', 'theme' ) );
$GLOBALS['submenu']['fishotel-misc'] = array_values( array_filter( $GLOBALS['submenu']['fishotel-misc'], function ( $r ) { return 'fishotel-misc-today' !== $r[2]; } ) );
$fh_out = fh_build();
check( 'only Misc, Today off: START begins at Tools home, with the heading', 'Tools home &amp; on/off' === $fh_out['rows'][0][0] && 'fh-g fh-g-start fh-g-first' === $fh_out['rows'][0][4], $fh_out['rows'][0][4] );
check( '… and every link left is a Misc page', array() === array_filter( $fh_out['rows'], function ( $r ) { return false !== strpos( $r[2], 'admin.php?page=' ); } ) );

echo "\nThe hidden-row rule\n";
fh_seed_admin();
$fh_own = $GLOBALS['submenu']['fishotel-misc'];
array_splice( $fh_own, 3, 0, array( array( 'Ship Day', 'manage_options', 'admin.php?page=fishotel-invoicing&tab=ship-day', 'Ship Day' ) ) );
$fh_out = fh_build( $fh_own );
$fh_hidden = array_values( array_filter( $fh_out['rows'], function ( $r ) { return false !== strpos( isset( $r[4] ) ? $r[4] : '', 'fh-menu-hidden' ); } ) );
check( 'a second Ship Day row (Misc\'s old link beside Batch\'s own page) is kept, hidden', 1 === count( $fh_hidden ) && 'admin.php?page=fishotel-invoicing&tab=ship-day' === $fh_hidden[0][2] && 33 === count( fh_labels( $fh_out['rows'] ) ) );
check( 'no row dropped: every row that came in goes out', count( $fh_own ) === count( array_filter( $fh_out['rows'], function ( $r ) use ( $fh_own ) { return in_array( $r[2], array_column( $fh_own, 2 ), true ); } ) ) );
$fh_old = array_values( array_filter( fh_misc_rows(), function ( $r ) { return 'fishotel-ship-day' !== $r[2]; } ) );
array_splice( $fh_old, 2, 0, array( array( 'Ship Day', 'manage_options', 'admin.php?page=fishotel-invoicing&tab=ship-day', 'Ship Day' ) ) );
$fh_out = fh_build( $fh_old );
check( 'Batch before 10.34: Misc\'s old Ship Day link is the Ship Day entry', 'Ship Day' === $fh_out['rows'][2][0] && 'admin.php?page=fishotel-invoicing&tab=ship-day' === $fh_out['rows'][2][2] && false === strpos( $fh_out['rows'][2][4], 'fh-menu-hidden' ) && 'admin.php?page=fishotel-invoicing&tab=ship-day' === $fh_out['shown']['ship-day'] );
$fh_new   = fh_misc_rows();
$fh_new[] = array( 'Brand New', 'manage_woocommerce', 'fishotel-misc-brand-new', 'Brand New' );
$fh_out   = fh_build( $fh_new );
$fh_last  = end( $fh_out['rows'] );
check( 'a Misc page the map does not know yet stays visible, at the end of Settings & tools', 'fishotel-misc-brand-new' === $fh_last[2] && 'Brand New' === $fh_last[0] && false !== strpos( $fh_last[4], 'fh-g-tools' ) && false === strpos( $fh_last[4], 'fh-menu-hidden' ) );

echo "\nThe capability filter\n";
fh_seed_admin();
fh_as_shop_manager();
$fh_out = fh_build();
$fh_l   = fh_labels( $fh_out['rows'] );
check( 'shop manager: no manage_options page (Tools home, Ship Day, Delivery, House Account, Health, Snippets, Visitor Stats, Announcer, theme pages, Batch Manager)', ! array_intersect( array( 'Tools home & on/off', 'Ship Day', 'Delivery (days, holidays, pickup)', 'House Account', 'Health', 'FisHotel Snippets', 'Visitor Stats', 'Announcer (announcements)', 'FisHotel Theme (website look)', 'Medication Store', 'Theme tools', 'Batch Manager (old group orders, price import)' ), $fh_l ), implode( ' | ', $fh_l ) );
check( '… but Today, ShipTracker\'s pages and Scan Combinable', array( 'Today', 'Packing', 'Foam Cuts', 'Weather', 'Scan Combinable (combine orders)', 'Shipments', 'Analytics (shipping)', 'ShipTracker settings' ) === array_slice( $fh_l, 0, 8 ) );
check( '… and not "Fish for sale at $0.00": that list shows to admins only (decided: the entry asks manage_options)', ! in_array( 'Fish for sale at $0.00 (Master Fish Library)', $fh_l, true ) && 'manage_options' === Map::entry( 'zero-price' )['cap'] );
check( '… with Today, the top link, first', 'fishotel-misc-today' === $fh_out['rows'][0][2] );
$fh_shown_caps = array();
foreach ( $fh_out['rows'] as $r ) {
	if ( ! current_user_can( $r[1] ) ) {
		$fh_shown_caps[] = $r[2];
	}
}
check( 'no row the person may not open', array() === $fh_shown_caps, implode( ', ', $fh_shown_caps ) );
$GLOBALS['fh_caps'] = array( 'manage_options' => true, 'manage_woocommerce' => true, 'read' => true );
fh_seed_admin();
$GLOBALS['fh_post_types']['fish_master'] = 'edit_fish_masters';
$fh_l = fh_labels( fh_build()['rows'] );
check( 'a post type whose list the person may not edit is left out', ! in_array( 'Fish for sale at $0.00 (Master Fish Library)', $fh_l, true ) && 32 === count( $fh_l ) );
$GLOBALS['fh_caps'] = fh_admin_caps();

echo "\nA page a later release adds under a hidden menu\n";
fh_seed_admin();
$GLOBALS['submenu']['fst-dashboard'][] = array( 'Returns <span class="awaiting-mod">2</span>', 'manage_woocommerce', 'fst-returns', 'Returns' );
$GLOBALS['submenu']['fishotel-theme'][] = array( 'Admins Only', 'manage_options', 'fishotel-new-admin', 'Admins Only' );
$fh_extras = Builder::extras( $GLOBALS['submenu'] );
check( 'only the pages the map does not know are picked up (none of today\'s)', array( 'fst-returns', 'fishotel-new-admin' ) === array_column( $fh_extras, 'slug' ), implode( ', ', array_column( $fh_extras, 'slug' ) ) );
$fh_out  = Builder::rows( $GLOBALS['submenu']['fishotel-misc'], function () { return true; }, function () { return 'manage_options'; }, 'current_user_can', $fh_extras );
$fh_last = array_slice( $fh_out['rows'], -2 );
check( '… shown as plain links at the end of Settings & tools, with their count and capability', 'admin.php?page=fst-returns' === $fh_last[0][2] && 'Returns <span class="awaiting-mod">2</span>' === $fh_last[0][0] && 'manage_woocommerce' === $fh_last[0][1] && false !== strpos( $fh_last[0][4], 'fh-g-tools' ) && 'admin.php?page=fishotel-new-admin' === $fh_last[1][2] );
check( '… and they light', 'admin.php?page=fst-returns' === Builder::light( 'fst-returns', '', $fh_out['shown'] ) );
fh_as_shop_manager();
$fh_out = Builder::rows( $GLOBALS['submenu']['fishotel-misc'], function () { return true; }, function () { return 'manage_options'; }, 'current_user_can', Builder::extras( $GLOBALS['submenu'] ) );
check( '… only for people who may open them', in_array( 'admin.php?page=fst-returns', array_column( $fh_out['rows'], 2 ), true ) && ! in_array( 'admin.php?page=fishotel-new-admin', array_column( $fh_out['rows'], 2 ), true ) );
$GLOBALS['fh_caps'] = fh_admin_caps();

echo "\nThe highlight map\n";
fh_seed_admin();
$fh_shown = fh_build()['shown'];
check( 'another project\'s page lights its own entry', 'admin.php?page=fst-analytics' === Builder::light( 'fst-analytics', '', $fh_shown ) && 'admin.php?page=fishotel-shipping' === Builder::light( 'fishotel-shipping', '', $fh_shown ) && 'admin.php?page=fishotel-wallets' === Builder::light( 'fishotel-wallets', '', $fh_shown ) && 'admin.php?page=fst-dashboard' === Builder::light( 'fst-dashboard', '', $fh_shown ) );
$fh_theme = true;
foreach ( array( 'fishotel-homepage', 'fishotel-shop', 'fishotel-product', 'fishotel-cart', 'fishotel-checkout', 'fishotel-account', 'fishotel-faq', 'fishotel-about', 'fishotel-contacts', 'fishotel-newsletter', 'fishotel-placeholders', 'fishotel-branding' ) as $fh_p ) {
	$fh_theme = $fh_theme && 'admin.php?page=fishotel-theme' === Builder::light( $fh_p, '', $fh_shown );
}
check( 'the theme\'s 12 pages light FisHotel Theme (website look)', $fh_theme );
$fh_batch = true;
foreach ( array( 'fishotel-arrival-entry', 'fishotel-invoicing', 'fishotel-sourcing', 'fishotel-hotel-program', 'fishotel-casino', 'fishotel-guide', 'fishotel-arcade', 'fishotel-batch-settings', 'fishotel-batch-orders', 'fishotel-order-summary', 'fishotel-sync', 'fishotel-northstar' ) as $fh_p ) {
	$fh_batch = $fh_batch && 'admin.php?page=fishotel-batch-hq' === Builder::light( $fh_p, '', $fh_shown );
}
check( 'Batch\'s 12 unused pages light Batch Manager', $fh_batch );
check( 'Misc\'s own pages and Ship Day light by themselves (nothing to change)', '' === Builder::light( 'fishotel-misc-packing', '', $fh_shown ) && '' === Builder::light( 'fishotel-ship-day', '', $fh_shown ) && '' === Builder::light( 'fishotel-misc', '', $fh_shown ) );
check( 'Master Fish Library and a Master Fish light "Fish for sale at $0.00"', 'edit.php?post_type=fish_master' === Builder::light( '', 'fish_master', $fh_shown ) );
check( 'Batch Fish, Batch Requests and Stickers light Batch Manager', 'admin.php?page=fishotel-batch-hq' === Builder::light( '', 'fish_batch', $fh_shown ) && 'admin.php?page=fishotel-batch-hq' === Builder::light( '', 'fish_request', $fh_shown ) && 'admin.php?page=fishotel-batch-hq' === Builder::light( '', 'fishotel_sticker', $fh_shown ) );
check( 'an announcement (list, new, edit) lights Announcer', 'edit.php?post_type=fishotel_announce' === Builder::light( '', 'fishotel_announce', $fh_shown ) );
check( 'a page or post type nobody maps: nothing', '' === Builder::light( 'woocommerce', '', $fh_shown ) && '' === Builder::light( '', 'product', $fh_shown ) && '' === Builder::light( '', '', $fh_shown ) );
unset( $fh_shown['theme'], $fh_shown['batch'] );
check( 'an entry that is not shown lights nothing (the old menu stays in charge)', '' === Builder::light( 'fishotel-homepage', '', $fh_shown ) && '' === Builder::light( '', 'fish_batch', $fh_shown ) );

echo "\nThe highlight fix: the page's row under its old parent, for this request only\n";
fh_seed_admin();
$fh_before = $GLOBALS['submenu'];
list( $fh_sub, $fh_removed ) = Builder::detach( $fh_before, 'fishotel-wallets', 'fishotel-misc' );
check( 'the hidden page\'s row is taken out of the hidden list', 1 === count( $fh_removed ) && ! in_array( 'fishotel-wallets', array_column( $fh_sub[''], 2 ), true ) );
list( $fh_sub, $fh_removed ) = Builder::detach( $fh_before, 'fst-dashboard', 'fishotel-misc' );
check( 'a top-level page\'s own first row is taken out', 1 === count( $fh_removed ) && 'fst-dashboard' === $fh_removed[0]['parent'] && ! in_array( 'fst-dashboard', array_column( $fh_sub['fst-dashboard'], 2 ), true ) );
list( $fh_sub, $fh_removed ) = Builder::detach( $fh_before, 'fishotel-misc-packing', 'fishotel-misc' );
check( 'nothing under the kept parent is touched', array() === $fh_removed && $fh_sub === $fh_before );
list( $fh_sub, $fh_removed ) = Builder::detach( $fh_before, 'fishotel-homepage', 'fishotel-misc' );
check( 'put back exactly as it was', $fh_before === Builder::reattach( $fh_sub, $fh_removed ) );

fh_done();
