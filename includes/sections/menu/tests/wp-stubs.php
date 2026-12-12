<?php
/**
 * One FisHotel menu tests: the little of WordPress the section touches,
 * as in-memory arrays a test seeds and reads back, plus check().
 * Not a test itself (CI skips files named wp-stubs.php).
 *
 * @package FisHotel\Misc\Sections\Menu
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'FISHOTEL_MISC_PATH' ) ) {
	define( 'FISHOTEL_MISC_PATH', dirname( __DIR__, 4 ) . '/' );
}
if ( ! defined( 'FISHOTEL_MISC_URL' ) ) {
	define( 'FISHOTEL_MISC_URL', 'http://example.test/wp-content/plugins/fishotel-misc-plugin/' );
}
if ( ! defined( 'FISHOTEL_MISC_VERSION' ) ) {
	define( 'FISHOTEL_MISC_VERSION', '0.0.0-test' );
}

$fh_checks   = 0;
$fh_failures = 0;

function check( $label, $condition, $detail = '' ) {
	global $fh_checks, $fh_failures;
	$fh_checks++;
	if ( $condition ) {
		echo "  ok   $label\n";
		return;
	}
	$fh_failures++;
	echo "  FAIL $label" . ( '' !== $detail ? "\n       $detail" : '' ) . "\n";
}

function fh_done() {
	global $fh_checks, $fh_failures;
	echo "\n" . ( $fh_failures ? "$fh_failures of $fh_checks checks FAILED\n" : "All $fh_checks checks passed\n" );
	exit( $fh_failures ? 1 : 0 );
}

/**
 * Load a section file, or fail the run with one plain line (so a missing
 * file is a FAIL, not a PHP fatal).
 */
function fh_require( $relative ) {
	$file = dirname( __DIR__ ) . '/' . $relative;
	if ( ! is_file( $file ) ) {
		check( "$relative exists", false, 'not written yet' );
		fh_done();
	}
	require_once $file;
}

// --- Translation and escaping: plain passthrough. ---
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = null ) { return $text; }
	function esc_html__( $text, $domain = null ) { return htmlspecialchars( $text, ENT_QUOTES ); }
	function esc_html_e( $text, $domain = null ) { echo htmlspecialchars( $text, ENT_QUOTES ); }
	function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
	function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
	function esc_attr__( $text, $domain = null ) { return htmlspecialchars( $text, ENT_QUOTES ); }
	function esc_url( $url ) { return (string) $url; }
	function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, $flags ); }
	function admin_url( $path = '' ) { return 'http://example.test/wp-admin/' . ltrim( (string) $path, '/' ); }
	function is_admin() { return true; }
	function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) $text ) ); }
}

// --- Hooks: a registry. ---
$GLOBALS['fh_hooks'] = array();
if ( ! function_exists( 'add_action' ) ) {
	function add_filter( $hook, $cb, $priority = 10, $args = 1 ) {
		$GLOBALS['fh_hooks'][ $hook ][] = array( 'cb' => $cb, 'priority' => $priority, 'args' => $args );
		return true;
	}
	function add_action( $hook, $cb, $priority = 10, $args = 1 ) {
		return add_filter( $hook, $cb, $priority, $args );
	}
	function apply_filters( $hook, $value, ...$more ) {
		$list = isset( $GLOBALS['fh_hooks'][ $hook ] ) ? $GLOBALS['fh_hooks'][ $hook ] : array();
		usort( $list, function ( $a, $b ) { return $a['priority'] - $b['priority']; } );
		foreach ( $list as $h ) {
			$value = call_user_func_array( $h['cb'], array_slice( array_merge( array( $value ), $more ), 0, max( 1, (int) $h['args'] ) ) );
		}
		return $value;
	}
	function do_action( $hook, ...$args ) {
		$list = isset( $GLOBALS['fh_hooks'][ $hook ] ) ? $GLOBALS['fh_hooks'][ $hook ] : array();
		usort( $list, function ( $a, $b ) { return $a['priority'] - $b['priority']; } );
		foreach ( $list as $h ) {
			call_user_func_array( $h['cb'], array_slice( $args, 0, (int) $h['args'] ) );
		}
	}
}

/**
 * The priority a callback named $method is hooked at on $hook (null = not hooked).
 */
function fh_hooked( $hook, $method ) {
	foreach ( isset( $GLOBALS['fh_hooks'][ $hook ] ) ? $GLOBALS['fh_hooks'][ $hook ] : array() as $h ) {
		if ( is_array( $h['cb'] ) && $method === $h['cb'][1] ) {
			return $h['priority'];
		}
	}
	return null;
}

// --- The logged-in person: a set of capabilities. ---
/** An administrator's capabilities (the ones these tests ask about). */
function fh_admin_caps() {
	return array( 'manage_options' => true, 'manage_woocommerce' => true, 'edit_posts' => true, 'read' => true, 'edit_products' => true, 'edit_shop_orders' => true, 'edit_shop_coupons' => true, 'view_woocommerce_reports' => true );
}
$GLOBALS['fh_caps'] = fh_admin_caps();
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) { return ! empty( $GLOBALS['fh_caps'][ $cap ] ); }
}

// --- Post types. ---
$GLOBALS['fh_post_types'] = array();
if ( ! function_exists( 'post_type_exists' ) ) {
	function post_type_exists( $type ) { return isset( $GLOBALS['fh_post_types'][ $type ] ); }
	function get_post_type_object( $type ) {
		if ( ! isset( $GLOBALS['fh_post_types'][ $type ] ) ) {
			return null;
		}
		return (object) array(
			'show_ui' => true,
			'cap'     => (object) array( 'edit_posts' => $GLOBALS['fh_post_types'][ $type ] ),
		);
	}
}

// --- Menus. ---
if ( ! function_exists( 'remove_menu_page' ) ) {
	function remove_menu_page( $slug ) {
		global $menu;
		foreach ( (array) $menu as $i => $item ) {
			if ( $slug === $item[2] ) {
				unset( $menu[ $i ] );
				return $item;
			}
		}
		return false;
	}
}

// --- Assets: what was enqueued. ---
$GLOBALS['fh_enqueued'] = array();
if ( ! function_exists( 'wp_enqueue_style' ) ) {
	function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) { $GLOBALS['fh_enqueued']['style'][ $handle ] = $src . '?ver=' . $ver; }
	function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $foot = false ) { $GLOBALS['fh_enqueued']['script'][ $handle ] = $src . '?ver=' . $ver; }
	function wp_add_inline_style( $handle, $css ) { $GLOBALS['fh_enqueued']['inline_style'][ $handle ] = $css; return true; }
	function wp_add_inline_script( $handle, $js, $where = 'after' ) { $GLOBALS['fh_enqueued']['inline_script'][ $handle ] = $js; return true; }
}

/**
 * FisHotel Tools' own submenu as WordPress holds it on the throwaway copy
 * with every section on and Batch Manager 10.40 (Ship Day placed after
 * Today), in the order WordPress lists it today.
 */
function fh_misc_rows() {
	return array(
		array( 'Dashboard', 'manage_options', 'fishotel-misc', 'Dashboard' ),
		array( 'Today', 'manage_woocommerce', 'fishotel-misc-today', 'Today' ),
		array( 'Ship Day', 'manage_options', 'fishotel-ship-day', 'Ship Day' ),
		array( 'Clean Room', 'manage_woocommerce', 'fishotel-misc-clean-room', 'Clean Room' ),
		array( 'Invoices', 'manage_woocommerce', 'fishotel-misc-invoices', 'Invoices' ),
		array( 'Requests', 'manage_woocommerce', 'fishotel-misc-requests', 'Requests' ),
		array( 'Lost Fish <span class="awaiting-mod">3</span>', 'manage_woocommerce', 'fishotel-misc-lost-fish', 'Lost Fish' ),
		array( 'Sticker Giveaway', 'manage_woocommerce', 'fishotel-misc-sticker-giveaway', 'Sticker Giveaway' ),
		array( 'Packing', 'manage_woocommerce', 'fishotel-misc-packing', 'Packing' ),
		array( 'Foam Cuts', 'manage_woocommerce', 'fishotel-misc-foam-cuts', 'Foam Cuts' ),
		array( 'Weather', 'manage_woocommerce', 'fishotel-misc-weather', 'Weather' ),
		array( 'Health', 'manage_options', 'fishotel-misc-health', 'Health' ),
		array( 'FisHotel Snippets', 'manage_options', 'fishotel-misc-snippets', 'FisHotel Snippets' ),
		array( 'Shop App', 'manage_woocommerce', 'fishotel-misc-shop-app', 'Shop App' ),
		array( 'Announcer', 'manage_options', 'edit.php?post_type=fishotel_announce', 'Announcer' ),
		array( 'Coming Soon', 'manage_woocommerce', 'fishotel-misc-coming-soon', 'Coming Soon' ),
		array( 'Lottery Draw', 'manage_woocommerce', 'fishotel-misc-lottery-draw', 'Lottery Draw' ),
		array( 'Events', 'manage_options', 'fishotel-misc-events', 'Events' ),
		array( 'Med listings', 'manage_woocommerce', 'fishotel-misc-med-listings', 'Med listings' ),
		array( 'Product Archive', 'manage_woocommerce', 'fishotel-misc-product-archive', 'Product Archive' ),
		array( 'Product checks', 'manage_woocommerce', 'fishotel-misc-product-checks', 'Product checks' ),
		array( 'Visitor Stats', 'manage_options', 'fishotel-misc-visitor-stats', 'Visitor Stats' ),
	);
}

/**
 * The whole wp-admin menu of the copy at admin_menu 9999 (globals $menu,
 * $submenu, $admin_page_hooks, $_registered_pages), every project live.
 *
 * @param array $off Projects to leave out: 'batch', 'st', 'theme'.
 */
function fh_seed_admin( array $off = array() ) {
	global $menu, $submenu, $admin_page_hooks, $_registered_pages;
	$menu = array(
		2     => array( 'Dashboard', 'read', 'index.php', '', 'menu-top', 'menu-dashboard', 'dashicons-dashboard' ),
		4     => array( 'FisHotel Tools', 'manage_options', 'fishotel-misc', 'FisHotel Tools', 'menu-top toplevel_page_fishotel-misc', 'toplevel_page_fishotel-misc', 'dashicons-admin-tools' ),
		'55.5' => array( 'WooCommerce', 'edit_others_shop_orders', 'woocommerce', 'WooCommerce', 'menu-top', 'toplevel_page_woocommerce', '' ),
		80    => array( 'Settings', 'manage_options', 'options-general.php', '', 'menu-top', 'menu-settings', 'dashicons-admin-settings' ),
	);
	$submenu          = array( 'fishotel-misc' => fh_misc_rows() );
	$admin_page_hooks = array( 'index.php' => 'dashboard', 'fishotel-misc' => 'fishotel-tools', 'woocommerce' => 'woocommerce', 'options-general.php' => 'settings' );
	$_registered_pages = array();
	foreach ( fh_misc_rows() as $row ) {
		if ( false === strpos( $row[2], '.php' ) ) {
			$_registered_pages[ ( 'fishotel-misc' === $row[2] ? 'toplevel' : 'fishotel-tools' ) . '_page_' . $row[2] ] = true;
		}
	}
	$GLOBALS['fh_post_types'] = array( 'fishotel_announce' => 'edit_posts', 'product' => 'edit_products', 'shop_order' => 'edit_shop_orders', 'shop_coupon' => 'edit_shop_coupons' );
	// WooCommerce's Customers page (wc-admin) and Code Snippets' own top menu.
	$submenu['woocommerce'] = array(
		array( 'Orders', 'edit_shop_orders', 'edit.php?post_type=shop_order', 'Orders' ),
		array( 'Customers', 'view_woocommerce_reports', 'wc-admin&path=/customers', 'Customers' ),
	);
	$_registered_pages['woocommerce_page_wc-admin&path=/customers'] = true;
	$menu[65] = array( 'Snippets', 'manage_options', 'snippets', 'Snippets', 'menu-top', 'toplevel_page_snippets', '' );
	$admin_page_hooks['snippets'] = 'snippets';
	$_registered_pages['toplevel_page_snippets'] = true;

	if ( ! in_array( 'batch', $off, true ) ) {
		$menu[56] = array( 'Group Orders', 'manage_options', 'fishotel-batch-hq', 'FisHotel Batch Manager', 'menu-top', 'toplevel_page_fishotel-batch-hq', '' );
		$admin_page_hooks['fishotel-batch-hq'] = 'group-orders';
		$submenu['fishotel-batch-hq'] = array(
			array( 'Batches', 'manage_options', 'fishotel-batch-hq', 'Batches' ),
			array( 'Group-order fish care', 'manage_options', 'fishotel-arrival-entry', 'Group-order fish care' ),
			array( 'Group-order invoices', 'manage_options', 'fishotel-invoicing', 'Group-order invoices' ),
			array( 'Supplier Stock', 'manage_options', 'fishotel-sourcing', 'Supplier Stock' ),
			array( 'Postcards', 'manage_options', 'fishotel-hotel-program', 'Postcards' ),
			array( 'Casino', 'manage_options', 'fishotel-casino', 'Casino' ),
			array( 'Delivery', 'manage_options', 'fishotel-shipping', 'Delivery' ),
			array( 'Batch Guide', 'manage_options', 'fishotel-guide', 'Batch Guide' ),
			array( 'Arcade', 'read', 'fishotel-arcade', 'Arcade' ),
		);
		$submenu[''] = array(
			array( '', 'manage_options', 'fishotel-batch-settings', 'FisHotel Settings' ),
			array( '', 'manage_options', 'fishotel-batch-orders', 'Batch Requests' ),
			array( '', 'manage_options', 'fishotel-wallets', 'Customer Wallets' ),
			array( '', 'manage_options', 'fishotel-order-summary', 'Order Summary' ),
			array( '', 'manage_options', 'fishotel-sync', 'Sync Quarantined Fish' ),
			array( '', 'manage_options', 'fishotel-northstar', 'North Star Stock' ),
		);
		$_registered_pages['toplevel_page_fishotel-batch-hq'] = true;
		foreach ( array( 'fishotel-arrival-entry', 'fishotel-invoicing', 'fishotel-sourcing', 'fishotel-hotel-program', 'fishotel-casino', 'fishotel-shipping', 'fishotel-guide', 'fishotel-arcade' ) as $slug ) {
			$_registered_pages[ 'group-orders_page_' . $slug ] = true;
		}
		foreach ( array( 'fishotel-batch-settings', 'fishotel-batch-orders', 'fishotel-wallets', 'fishotel-order-summary', 'fishotel-sync', 'fishotel-northstar' ) as $slug ) {
			$_registered_pages[ 'admin_page_' . $slug ] = true;
		}
		$GLOBALS['fh_post_types'] += array( 'fish_master' => 'edit_posts', 'fish_batch' => 'edit_posts', 'fish_request' => 'edit_posts', 'fishotel_sticker' => 'edit_posts' );
	} else {
		// Without Batch Manager there is no Ship Day page.
		$submenu['fishotel-misc'] = array_values( array_filter( $submenu['fishotel-misc'], function ( $r ) { return 'fishotel-ship-day' !== $r[2]; } ) );
		unset( $_registered_pages['fishotel-tools_page_fishotel-ship-day'] );
	}

	if ( ! in_array( 'st', $off, true ) ) {
		$menu['56.1'] = array( 'ShipTracker', 'manage_woocommerce', 'fst-dashboard', 'ShipTracker', 'menu-top', 'toplevel_page_fst-dashboard', '' );
		$admin_page_hooks['fst-dashboard'] = 'shiptracker';
		$submenu['fst-dashboard'] = array(
			array( 'Shipments', 'manage_woocommerce', 'fst-dashboard', 'Shipments' ),
			array( 'Analytics', 'manage_woocommerce', 'fst-analytics', 'Analytics' ),
			array( 'Settings', 'manage_woocommerce', 'fst-settings', 'Settings' ),
		);
		$_registered_pages['toplevel_page_fst-dashboard']    = true;
		$_registered_pages['shiptracker_page_fst-analytics'] = true;
		$_registered_pages['shiptracker_page_fst-settings']  = true;
	}

	if ( ! in_array( 'theme', $off, true ) ) {
		$menu[57] = array( 'FisHotel Theme', 'manage_options', 'fishotel-theme', 'FisHotel Theme', 'menu-top', 'toplevel_page_fishotel-theme', '' );
		$admin_page_hooks['fishotel-theme'] = 'fishotel-theme';
		$subs = array( 'fishotel-theme' => 'Theme home', 'fishotel-homepage' => 'Homepage', 'fishotel-shop' => 'Shop Page', 'fishotel-product' => 'Product Page', 'fishotel-cart' => 'Cart Page', 'fishotel-checkout' => 'Checkout Page', 'fishotel-account' => 'My Account', 'fishotel-faq' => 'FAQ Page', 'fishotel-about' => 'About Page', 'fishotel-contacts' => 'Contacts Page', 'fishotel-newsletter' => 'Newsletter Page', 'fishotel-placeholders' => 'Placeholders', 'fishotel-branding' => 'Branding', 'fishotel-tools' => 'Tools', 'fishotel-medication-store' => 'Medication Store' );
		$submenu['fishotel-theme'] = array();
		foreach ( $subs as $slug => $label ) {
			$submenu['fishotel-theme'][] = array( $label, 'manage_options', $slug, $label );
			$_registered_pages[ ( 'fishotel-theme' === $slug ? 'toplevel' : 'fishotel-theme' ) . '_page_' . $slug ] = true;
		}
		$submenu['fishotel-theme'][] = array( 'Scan Combinable', 'manage_woocommerce', 'fishotel-scan-combinable', 'Scan for Combinable Orders' );
		$_registered_pages['fishotel-theme_page_fishotel-scan-combinable'] = true;
	}

	$menu[30] = array( 'Other Plugin', 'manage_options', 'other-plugin', 'Other Plugin', 'menu-top', 'toplevel_page_other-plugin', '' ); // Another plugin's top menu (admins only).
	$admin_page_hooks['other-plugin'] = 'other-plugin';
	$_registered_pages['toplevel_page_other-plugin'] = true;
	$submenu['options-general.php'][] = array( 'FisHotel SMTP', 'manage_options', 'fishotel-smtp', 'FisHotel SMTP' );
	$_registered_pages['settings_page_fishotel-smtp'] = true;
}

/**
 * What a shop manager's request holds instead: WordPress refuses
 * add_submenu_page() for a page the person may not open, so that row and
 * its registration are simply not there.
 */
function fh_as_shop_manager() {
	global $submenu, $_registered_pages;
	$GLOBALS['fh_caps'] = array( 'manage_woocommerce' => true, 'edit_products' => true, 'edit_shop_orders' => true, 'edit_shop_coupons' => true, 'view_woocommerce_reports' => true, 'edit_posts' => true, 'read' => true );
	foreach ( $submenu as $parent => $rows ) {
		foreach ( $rows as $i => $row ) {
			if ( ! current_user_can( $row[1] ) ) {
				unset( $submenu[ $parent ][ $i ] );
				foreach ( array_keys( $_registered_pages ) as $hook ) {
					if ( substr( $hook, -strlen( '_page_' . $row[2] ) ) === '_page_' . $row[2] && 0 !== strpos( $hook, 'toplevel_' ) ) {
						unset( $_registered_pages[ $hook ] );
					}
				}
			}
		}
	}
}
