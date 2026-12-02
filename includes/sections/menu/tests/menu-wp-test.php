<?php
/**
 * One FisHotel menu: the section in WordPress's hands. With stubs for
 * the hooks, the person's capabilities and WordPress's menu globals:
 * what the section hooks (and that nothing is hooked while it is off),
 * the rebuilt top menu, the three hidden menus, the highlight for a page
 * and a post type (after Batch Manager's own filter) and its undo, the
 * "Where is it?" list the page gets, the Today box and the
 * "Old place → new place" table.
 *
 * Run from the plugin root:
 *   php includes/sections/menu/tests/menu-wp-test.php
 *
 * @package FisHotel\Misc\Sections\Menu
 */

require __DIR__ . '/wp-stubs.php';
fh_require( 'class-map.php' );
fh_require( 'class-builder.php' );
fh_require( 'class-where.php' );
fh_require( 'class-menu.php' );

use FisHotel\Misc\Sections\Menu\Menu;

/** Batch Manager's pickup switch (FisHotel_Pickup::enabled()), as a test sets it. */
class FisHotel_Pickup {
	public static $on = false;
	public static function enabled() {
		return self::$on;
	}
}

function fh_top( $slug ) {
	foreach ( $GLOBALS['menu'] as $item ) {
		if ( $slug === $item[2] ) {
			return $item;
		}
	}
	return null;
}

echo "The section\n";
$fh_info = Menu::get_section_info();
check( 'its card: "One FisHotel menu"', 'One FisHotel menu' === $fh_info['name'] && '' !== $fh_info['description'] );
check( 'switched off (the default): nothing is hooked', array() === $GLOBALS['fh_hooks'] );
Menu::boot();
check( 'switched on: the menu is rebuilt at admin_menu 9999 (after Batch 20, the theme 20 and the Orders badge 999)', 9999 === fh_hooked( 'admin_menu', 'rebuild' ) );
check( 'the highlight runs after Batch Manager\'s own parent_file filter (priority 10)', fh_hooked( 'parent_file', 'parent_file' ) > 10 && fh_hooked( 'submenu_file', 'submenu_file' ) > 10 );
check( 'the rows taken out for the highlight go back once the menu is drawn', null !== fh_hooked( 'adminmenu', 'restore' ) );
check( 'the search box: assets on every wp-admin page, a box on Today and on Tools home', null !== fh_hooked( 'admin_enqueue_scripts', 'enqueue' ) && null !== fh_hooked( 'fishotel_today_after_header', 'today_box' ) && null !== fh_hooked( 'fishotel_misc_dashboard_after_header', 'dashboard_box' ) );
$fh_today = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/today/views/page.php' );
$fh_dash  = (string) file_get_contents( FISHOTEL_MISC_PATH . 'admin/views/dashboard.php' );
check( 'the Today page and the Tools home page offer a place for it (empty while the section is off)', false !== strpos( $fh_today, "do_action( 'fishotel_today_after_header' )" ) && false !== strpos( $fh_dash, "do_action( 'fishotel_misc_dashboard_after_header' )" ) );
$fh_js = (string) file_get_contents( FISHOTEL_MISC_PATH . 'admin/js/admin-script.js' );
check( 'switching this section on or off reloads Tools home, so the menu changes at once', false !== strpos( $fh_js, "'menu' === section" ) && false !== strpos( $fh_js, 'location.reload' ) );

echo "\nThe rebuild (administrator, every project live)\n";
fh_seed_admin();
$fh_hooks_before = $GLOBALS['admin_page_hooks'];
$fh_batch_sub    = $GLOBALS['submenu']['fishotel-batch-hq'];
Menu::rebuild();
$fh_top = fh_top( 'fishotel-misc' );
check( 'Misc\'s top menu is now "FisHotel", same slug, same place (4, under Dashboard)', null !== $fh_top && 'FisHotel' === $fh_top[0] && 'FisHotel' === $GLOBALS['menu'][4][0] );
check( 'it asks manage_woocommerce; the palm tree icon of the picture', 'manage_woocommerce' === $fh_top[1] && 'dashicons-palmtree' === $fh_top[6] );
check( 'screen ids stay: WordPress\'s page-hook names are untouched', $fh_hooks_before === $GLOBALS['admin_page_hooks'] && 'toplevel_page_fishotel-misc' === $fh_top[5] );
check( 'Group Orders, ShipTracker and FisHotel Theme leave the sidebar', null === fh_top( 'fishotel-batch-hq' ) && null === fh_top( 'fst-dashboard' ) && null === fh_top( 'fishotel-theme' ) );
check( '… but their pages stay where WordPress filed them', $fh_batch_sub === $GLOBALS['submenu']['fishotel-batch-hq'] && 15 === count( $GLOBALS['submenu']['fishotel-theme'] ) - 1 && 3 === count( $GLOBALS['submenu']['fst-dashboard'] ) );
check( 'WooCommerce, FH Boards and Settings stay', null !== fh_top( 'woocommerce' ) && null !== fh_top( 'fh-boards' ) && null !== fh_top( 'options-general.php' ) );
check( 'FisHotel holds the 32 entries', 32 === count( $GLOBALS['submenu']['fishotel-misc'] ) && 'fishotel-misc-today' === $GLOBALS['submenu']['fishotel-misc'][0][2] );
$fh_home = array_values( array_filter( $GLOBALS['submenu']['fishotel-misc'], function ( $r ) { return 'fishotel-misc' === $r[2]; } ) );
check( 'Tools home & on/off keeps manage_options', 'manage_options' === $fh_home[0][1] );

echo "\nThe rebuild for other people\n";
fh_seed_admin();
fh_as_shop_manager();
Menu::rebuild();
check( 'shop manager: FisHotel with Today first; no lone "Group Orders" with Arcade in it', 'fishotel-misc-today' === $GLOBALS['submenu']['fishotel-misc'][0][2] && null === fh_top( 'fishotel-batch-hq' ) );
fh_seed_admin();
$GLOBALS['fh_caps'] = array( 'read' => true, 'edit_posts' => true );
$fh_menu = $GLOBALS['menu'];
$fh_sub  = $GLOBALS['submenu'];
Menu::rebuild();
check( 'someone who cannot manage the shop: every menu exactly as today', $fh_menu === $GLOBALS['menu'] && $fh_sub === $GLOBALS['submenu'] );
$GLOBALS['fh_enqueued'] = array();
Menu::enqueue( 'index.php' );
ob_start();
Menu::today_box();
Menu::dashboard_box();
$fh_printed = ob_get_clean();
check( '… and no box, no word list, no table for them', array() === $GLOBALS['fh_enqueued'] && '' === $fh_printed );
fh_seed_admin( array( 'batch', 'st', 'theme' ) );
$GLOBALS['fh_caps']                  = array( 'manage_woocommerce' => true, 'read' => true );
$GLOBALS['submenu']['fishotel-misc'] = array(); // every section off, and Tools home is for admins
$GLOBALS['fh_post_types']            = array();
$fh_menu = $GLOBALS['menu'];
$fh_sub  = $GLOBALS['submenu'];
Menu::rebuild();
check( 'a shop manager with nothing to open: no empty "FisHotel" menu, every menu as today', $fh_menu === $GLOBALS['menu'] && $fh_sub === $GLOBALS['submenu'] );
$GLOBALS['fh_caps'] = fh_admin_caps();

echo "\nHouse Account on every page\n";
// Batch registers fishotel-wallets with no parent, so WordPress names its page hook after the parent of the
// page being shown: dashboard_page_… on the Dashboard, woocommerce_page_… on Orders, admin_page_… on Today.
foreach ( array( 'dashboard', 'woocommerce', 'group-orders', 'admin' ) as $fh_prefix ) {
	fh_seed_admin();
	unset( $GLOBALS['_registered_pages']['admin_page_fishotel-wallets'] );
	$GLOBALS['_registered_pages'][ $fh_prefix . '_page_fishotel-wallets' ] = true;
	Menu::rebuild();
	check( "registered as {$fh_prefix}_page_fishotel-wallets: House Account is in the menu and found by \"wallet\"", in_array( 'admin.php?page=fishotel-wallets', array_column( $GLOBALS['submenu']['fishotel-misc'], 2 ), true ) && in_array( 'House Account (customer balances)', array_column( Menu::where_rows(), 'label' ), true ) );
}
fh_seed_admin();
unset( $GLOBALS['_registered_pages']['admin_page_fishotel-wallets'] );
$GLOBALS['_registered_pages']['admin_page_fishotel-wallets-old'] = true;
$GLOBALS['_registered_pages']['dashboard_page_other-fishotel-wallets'] = true;
Menu::rebuild();
check( '… but not when only a page with a longer name is there', ! in_array( 'admin.php?page=fishotel-wallets', array_column( $GLOBALS['submenu']['fishotel-misc'], 2 ), true ) );

echo "\nA page a later release adds under a hidden menu\n";
fh_seed_admin();
$GLOBALS['submenu']['fst-dashboard'][] = array( 'Returns', 'manage_woocommerce', 'fst-returns', 'Returns' );
$GLOBALS['_registered_pages']['shiptracker_page_fst-returns'] = true;
Menu::rebuild();
check( 'it stays in the sidebar: a plain link at the end of FisHotel', 'admin.php?page=fst-returns' === end( $GLOBALS['submenu']['fishotel-misc'] )[2] );
$GLOBALS['plugin_page'] = 'fst-returns';
$GLOBALS['typenow']     = '';
$fh_pf                  = apply_filters( 'parent_file', 'fst-dashboard' );
check( '… it lights on its page', 'fishotel-misc' === $fh_pf && 'admin.php?page=fst-returns' === apply_filters( 'submenu_file', null, $fh_pf ) );
do_action( 'adminmenu' );
$GLOBALS['plugin_page'] = null;
$fh_ret = array_values( array_filter( Menu::where_rows(), function ( $r ) { return 'admin.php?page=fst-returns' === $r['url']; } ) );
check( '… and "Where is it?" finds it by its name', 1 === count( $fh_ret ) && 'Returns' === $fh_ret[0]['label'] && in_array( 'returns', $fh_ret[0]['words'], true ) );

echo "\nWhich search results a person gets\n";
fh_seed_admin();
fh_as_shop_manager();
Menu::rebuild();
check( 'a page check asks the page\'s capability (FH Boards is admins only)', false === Menu::check_ok( array( 'page', 'fh-boards', 'fh-boards' ) ) && true === Menu::check_ok( array( 'page', 'fst-settings', 'fst-dashboard' ) ) );
$GLOBALS['fh_post_types']['fishotel_secret'] = 'edit_secrets';
check( 'a post type check asks the post type\'s capability', false === Menu::check_ok( array( 'cpt', 'fishotel_secret' ) ) && true === Menu::check_ok( array( 'cpt', 'product' ) ) );
check( 'a capability check: an empty or missing capability is never enough', false === Menu::check_ok( array( 'cap', '' ) ) && false === Menu::check_ok( array( 'cap' ) ) && false === Menu::check_ok( array( 'cap', 'manage_options' ) ) && true === Menu::check_ok( array( 'cap', 'manage_woocommerce' ) ) );
$fh_l = array_column( Menu::where_rows(), 'label' );
check( 'shop manager: WooCommerce\'s Customers, Coupons, Products and Orders, but not Code Snippets or Fish for sale at $0.00', array() === array_diff( array( 'Customers (WooCommerce)', 'Coupons (WooCommerce)', 'Products (WooCommerce)', 'Orders (WooCommerce)' ), $fh_l ) && ! in_array( 'Code Snippets', $fh_l, true ) && ! in_array( 'Fish for sale at $0.00 (Master Fish Library)', $fh_l, true ), implode( ' | ', $fh_l ) );
unset( $GLOBALS['fh_caps']['edit_shop_orders'] );
check( 'an orders check asks edit_shop_orders', false === Menu::check_ok( array( 'orders' ) ) );
$GLOBALS['fh_caps'] = fh_admin_caps();
fh_seed_admin();
Menu::rebuild();
$fh_l = array_column( Menu::where_rows(), 'label' );
check( 'admin: Code Snippets and the theme\'s pages too', array() === array_diff( array( 'Code Snippets', 'FisHotel Theme > FAQ Page', 'FisHotel Theme > Cart Page', 'FisHotel Theme > My Account', 'Clean Room > Species' ), $fh_l ), implode( ' | ', $fh_l ) );
fh_seed_admin( array( 'theme' ) );
Menu::rebuild();
check( '… only while the theme is there', ! array_intersect( array( 'FisHotel Theme > FAQ Page', 'FisHotel Theme > Cart Page' ), array_column( Menu::where_rows(), 'label' ) ) );

echo "\nLocal pickups today only while there is a pickups panel\n";
fh_seed_admin();
Menu::rebuild();
FisHotel_Pickup::$on = false;
check( 'pickup off: not offered ("Delivery > Local pickup" is)', ! in_array( 'Local pickups today', array_column( Menu::where_rows(), 'label' ), true ) && in_array( 'Delivery > Local pickup', array_column( Menu::where_rows(), 'label' ), true ) );
FisHotel_Pickup::$on = true;
check( 'pickup on: offered', in_array( 'Local pickups today', array_column( Menu::where_rows(), 'label' ), true ) );
fh_seed_admin( array( 'batch' ) );
Menu::rebuild();
check( '… never without Ship Day', ! in_array( 'Local pickups today', array_column( Menu::where_rows(), 'label' ), true ) );
FisHotel_Pickup::$on = false;

echo "\nHighlighting\n";
fh_seed_admin();
Menu::rebuild();
// Batch Manager's own filters (priority 10), as class-admin.php adds them.
add_filter( 'parent_file', function ( $pf ) { return in_array( $GLOBALS['typenow'], array( 'fish_master', 'fish_batch' ), true ) ? 'fishotel-batch-hq' : $pf; } );
add_filter( 'submenu_file', function ( $sf ) { return in_array( $GLOBALS['typenow'], array( 'fish_master', 'fish_batch' ), true ) ? 'fishotel-sourcing' : $sf; } );
$GLOBALS['pagenow']     = 'admin.php';
$GLOBALS['typenow']     = '';
$GLOBALS['plugin_page'] = 'fishotel-homepage';
$fh_before = $GLOBALS['submenu'];
$fh_pf     = apply_filters( 'parent_file', 'fishotel-theme' );
check( 'a theme page: the parent becomes FisHotel', 'fishotel-misc' === $fh_pf );
check( '… its row under the hidden FisHotel Theme menu is out for this request (WordPress would read the parent back from it)', ! in_array( 'fishotel-homepage', array_column( $GLOBALS['submenu']['fishotel-theme'], 2 ), true ) );
check( '… and FisHotel Theme (website look) lights', 'admin.php?page=fishotel-theme' === apply_filters( 'submenu_file', null, $fh_pf ) );
do_action( 'adminmenu' );
check( 'once the menu is drawn the row is back, as it was', $fh_before === $GLOBALS['submenu'] );
$GLOBALS['plugin_page'] = 'fishotel-misc-packing';
check( 'a Misc page: left to WordPress', 'fishotel-misc' === apply_filters( 'parent_file', 'fishotel-misc' ) && null === apply_filters( 'submenu_file', null, 'fishotel-misc' ) && $fh_before === $GLOBALS['submenu'] );
$GLOBALS['plugin_page'] = null;
$GLOBALS['pagenow']     = 'post.php';
$GLOBALS['typenow']     = 'fish_master';
check( 'a Master Fish (after Batch\'s filter): FisHotel › Fish for sale at $0.00', 'fishotel-misc' === apply_filters( 'parent_file', '' ) && 'edit.php?post_type=fish_master' === apply_filters( 'submenu_file', null, 'fishotel-misc' ) );
$GLOBALS['typenow'] = 'fish_batch';
check( 'a Batch Fish: FisHotel › Batch Manager', 'fishotel-misc' === apply_filters( 'parent_file', '' ) && 'admin.php?page=fishotel-batch-hq' === apply_filters( 'submenu_file', null, 'fishotel-misc' ) );
$GLOBALS['typenow'] = 'product';
check( 'a product: left alone', 'edit.php?post_type=product' === apply_filters( 'parent_file', 'edit.php?post_type=product' ) && 'edit.php?post_type=product' === apply_filters( 'submenu_file', 'edit.php?post_type=product', 'x' ) );
do_action( 'adminmenu' );

echo "\n\"Where is it?\" on the page\n";
$GLOBALS['typenow'] = '';
$GLOBALS['pagenow'] = 'index.php';
add_filter( 'fishotel_where_is_it', function ( $rows ) {
	$rows[] = array( 'label' => 'Gift cards', 'url' => 'admin.php?page=gift-cards', 'group' => 'WooCommerce', 'words' => 'gift card' );
	return $rows;
} );
Menu::enqueue( 'index.php' );
$fh_inline = isset( $GLOBALS['fh_enqueued']['inline_script']['fishotel-menu'] ) ? $GLOBALS['fh_enqueued']['inline_script']['fishotel-menu'] : '';
check( 'menu.css and menu.js, pinned to the plugin version', isset( $GLOBALS['fh_enqueued']['style']['fishotel-menu'], $GLOBALS['fh_enqueued']['script']['fishotel-menu'] ) && false !== strpos( $GLOBALS['fh_enqueued']['script']['fishotel-menu'], 'includes/sections/menu/assets/menu.js?ver=' . FISHOTEL_MISC_VERSION ) );
check( 'the word list is printed into the page (no server request)', 0 === strpos( $fh_inline, 'window.fhWhere = ' ) );
$fh_data = json_decode( (string) substr( $fh_inline, strlen( 'window.fhWhere = ' ), -1 ), true );
$fh_l    = array_column( (array) ( isset( $fh_data['rows'] ) ? $fh_data['rows'] : array() ), 'l' );
$fh_urls = array_column( (array) ( isset( $fh_data['rows'] ) ? $fh_data['rows'] : array() ), 'u' );
check( 'Batch Manager before 10.41 (no FISHOTEL_VERSION here): Holidays is a text link, not an id', in_array( 'http://example.test/wp-admin/admin.php?page=fishotel-shipping#:~:text=Holidays', $fh_urls, true ) && ! in_array( 'http://example.test/wp-admin/admin.php?page=fishotel-shipping#fishotel-holidays', $fh_urls, true ) );
define( 'FISHOTEL_VERSION', '10.41' );
check( '… Batch Manager 10.41: the id', in_array( 'admin.php?page=fishotel-shipping#fishotel-holidays', array_column( Menu::where_rows(), 'url' ), true ) );
check( 'it holds the pages that exist, and words other plugins add', in_array( 'Delivery > UPS holidays', $fh_l, true ) && in_array( 'Email sending (FisHotel SMTP)', $fh_l, true ) && in_array( 'Forum (FH Boards)', $fh_l, true ) && in_array( 'Gift cards', $fh_l, true ) );
$fh_css = isset( $GLOBALS['fh_enqueued']['inline_style']['fishotel-menu'] ) ? $GLOBALS['fh_enqueued']['inline_style']['fishotel-menu'] : '';
check( 'grey group headings, one per group, drawn by CSS (not links)', 7 === substr_count( $fh_css, 'content:' ) && false !== strpos( $fh_css, '"Ship Day & pickups"' ) );
$fh_menu_css = (string) @file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/menu/assets/menu.css' );
check( 'Dark admin colours for the headings, the box and the list', false !== strpos( $fh_menu_css, 'body.fh-dark-admin #adminmenu' ) && false !== strpos( $fh_menu_css, 'body.fh-dark-admin .fh-where-panel' ) );
/** The declarations of the first rule whose selector list holds $selector. */
function fh_css_rule( $css, $selector ) {
	$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
	if ( preg_match_all( '#([^{}]+)\{([^{}]*)\}#', $css, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $rule ) {
			if ( in_array( $selector, array_map( 'trim', explode( ',', $rule[1] ) ), true ) ) {
				return $rule[2];
			}
		}
	}
	return '';
}
check( 'the "Menus moved" heading takes the page\'s own text colour (readable with Dark admin off)', (bool) preg_match( '#color:\s*inherit#', fh_css_rule( $fh_menu_css, '.fh-oldnew h2' ) ) );
$fh_fly = fh_css_rule( $fh_menu_css, '#adminmenu li.toplevel_page_fishotel-misc.wp-not-current-submenu .wp-submenu' );
check( 'the hover flyout never runs below the screen: it scrolls', false !== strpos( $fh_fly, 'max-height' ) && false !== strpos( $fh_fly, '100vh' ) && (bool) preg_match( '#overflow-y:\s*auto#', $fh_fly ) && '' !== fh_css_rule( $fh_menu_css, '.folded #adminmenu li.toplevel_page_fishotel-misc .wp-submenu' ) );
$fh_box = fh_css_rule( $fh_menu_css, '#adminmenu li.fh-where input.fh-where-menu' );
check( 'the menu box keeps its look on Batch\'s fish screens (whose search-box rule is !important)', (bool) preg_match( '#^\s*background:.*url\(.*\)[^;\n]*!important;\s*$#m', $fh_box ) && (bool) preg_match( '#border:[^;]*!important#', $fh_box ) && (bool) preg_match( '#color:[^;]*!important#', $fh_box ) && (bool) preg_match( '#background[^;]*!important#', fh_css_rule( $fh_menu_css, 'body.fh-dark-admin #adminmenu li.fh-where input.fh-where-menu' ) ) );
check( 'a label\'s hint is smaller', false !== strpos( fh_css_rule( $fh_menu_css, '#adminmenu .wp-submenu .fh-hint' ), 'font-size' ) );

fh_seed_admin( array( 'batch', 'st' ) );
$GLOBALS['fh_hooks']['fishotel_where_is_it'] = array();
Menu::rebuild();
Menu::enqueue( 'index.php' );
$fh_inline = $GLOBALS['fh_enqueued']['inline_script']['fishotel-menu'];
$fh_l      = array_column( json_decode( substr( $fh_inline, strlen( 'window.fhWhere = ' ), -1 ), true )['rows'], 'l' );
check( 'Batch Manager and ShipTracker off: none of their pages is offered', ! array_intersect( $fh_l, array( 'Ship Day (pick list, paperwork)', 'Delivery (days, holidays, pickup)', 'Delivery > UPS holidays', 'Shipments (tracking)', 'ShipTracker settings > Letters', 'House Account (customer balances)', 'Batch Manager (old group orders, price import)' ) ) && in_array( 'Packing (bags and boxes)', $fh_l, true ), implode( ' | ', $fh_l ) );

fh_seed_admin();
Menu::rebuild();
ob_start();
Menu::today_box();
$fh_box = ob_get_clean();
check( 'Today page: a wide "Where is it?" box under the title', false !== strpos( $fh_box, 'class="fh-where-page"' ) && false !== strpos( $fh_box, 'fh-where-input' ) && false !== strpos( $fh_box, 'Where is it?' ) );
ob_start();
Menu::dashboard_box();
$fh_table = ob_get_clean();
check( 'Tools home: the box and the "Old place → new place" table', false !== strpos( $fh_table, 'fh-where-input' ) && false !== strpos( $fh_table, 'Old place' ) && false !== strpos( $fh_table, 'Group Orders → Delivery' ) && false !== strpos( $fh_table, 'FisHotel › Shipping › Delivery (days, holidays, pickup)' ) && false !== strpos( $fh_table, 'ShipTracker → Settings' ) );
check( '… its links open the pages', false !== strpos( $fh_table, 'href="http://example.test/wp-admin/admin.php?page=fishotel-shipping"' ) );
check( '… how to reach the box from any page, and that the other pages kept their names', false !== strpos( $fh_table, 'point at FisHotel' ) && false !== strpos( $fh_table, 'Every other FisHotel Tools page keeps its name' ) );
check( '… House Account\'s old place reads as a place', false !== strpos( $fh_table, '<td>Group Orders → Batches → Wallets tab</td>' ) && false === strpos( $fh_table, 'no menu entry' ) );
fh_seed_admin( array( 'batch' ) );
Menu::rebuild();
ob_start();
Menu::dashboard_box();
$fh_table = ob_get_clean();
check( '… only for entries that are in the menu', false === strpos( $fh_table, 'Group Orders → Delivery' ) && false !== strpos( $fh_table, 'ShipTracker → Settings' ) );

fh_done();
