<?php
/**
 * One FisHotel menu: the "Where is it?" word list, its ranking, the old
 * menu names it knows, and the filter that keeps only pages that exist
 * and that the person may open. Pure: no WordPress.
 *
 * Run from the plugin root:
 *   php includes/sections/menu/tests/where-test.php
 * After changing the word list, write the fixture the JavaScript test
 * ranks over:
 *   php includes/sections/menu/tests/where-test.php --write-fixture
 *
 * @package FisHotel\Misc\Sections\Menu
 */

require __DIR__ . '/wp-stubs.php';
fh_require( 'class-map.php' );
fh_require( 'class-where.php' );

use FisHotel\Misc\Sections\Menu\Map;
use FisHotel\Misc\Sections\Menu\Where;

$fh_rows    = Where::rows();
$fh_fixture = __DIR__ . '/fixtures/where-rows.json';
$fh_cases   = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/rank-cases.json' ), true );

if ( in_array( '--write-fixture', $argv, true ) ) {
	$fh_export = array();
	foreach ( $fh_rows as $r ) {
		$fh_export[] = array( 'l' => $r['label'], 'w' => $r['words'] );
	}
	file_put_contents( $fh_fixture, json_encode( $fh_export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
	echo "wrote $fh_fixture\n";
	exit( 0 );
}

/** The labels a word finds, best first. */
function fh_find( $q, $rows = null ) {
	global $fh_rows;
	return array_column( Where::search( null === $rows ? $fh_rows : $rows, $q ), 'label' );
}

echo "The word list\n";
$fh_bad = array();
foreach ( $fh_rows as $r ) {
	if ( '' === (string) $r['label'] || ! preg_match( '#^[a-z0-9-]+\.php([?\#].*)?$#', $r['url'] ) || ! is_array( $r['words'] ) || ! $r['words'] || ! is_array( $r['check'] ) || '' === Where::place( $r['group'] ) ) {
		$fh_bad[] = $r['label'];
	}
}
check( 'every result has a name, an address inside wp-admin, its words, a check and a place', count( $fh_rows ) >= 50 && array() === $fh_bad, implode( ', ', $fh_bad ) );
$fh_by_entry = array();
foreach ( $fh_rows as $r ) {
	if ( 'entry' === $r['check'][0] && ! isset( $fh_by_entry[ $r['check'][1] ] ) ) {
		$fh_by_entry[ $r['check'][1] ] = $r;
	}
}
$fh_missing = array();
foreach ( Map::entries() as $e ) {
	if ( ! isset( $fh_by_entry[ $e['key'] ] ) || Map::url( $e ) !== $fh_by_entry[ $e['key'] ]['url'] || $e['group'] !== $fh_by_entry[ $e['key'] ]['group'] ) {
		$fh_missing[] = $e['key'];
	}
}
check( 'every menu entry can be found, at its own address and in its own group', array() === $fh_missing, implode( ', ', $fh_missing ) );
$fh_heads = array();
foreach ( $fh_by_entry as $key => $r ) {
	$fh_label = array_column( Map::entries(), 'label', 'key' )[ $key ];
	// A theme page's result is "FisHotel Theme > <its heading>", like the theme's other pages.
	$fh_res = 'theme-tools' === $key ? (string) preg_replace( '#^FisHotel Theme > #', '', $r['label'] ) : $r['label'];
	if ( 0 !== strpos( $fh_label, preg_replace( '# \(.*$#', '', $fh_res ) ) && 0 !== strpos( $fh_res, preg_replace( '# \(.*$#', '', $fh_label ) ) ) {
		$fh_heads[] = $r['label'] . ' / ' . $fh_label;
	}
}
check( 'each result starts with the same words as its menu entry', array() === $fh_heads, implode( '; ', $fh_heads ) );
check( 'Ship Day sub-results open the Ship Day page itself (they need Batch 10.34 or later)', 'page' === $fh_rows[ array_search( 'Ship Day > Paperwork settings', array_column( $fh_rows, 'label' ), true ) ]['check'][0] );
check( 'deep links: tabs use their real addresses, blocks their ids',
	in_array( 'admin.php?page=fst-settings&tab=letters', array_column( $fh_rows, 'url' ), true ) && in_array( 'admin.php?page=fishotel-misc-clean-room&tab=arrivals', array_column( $fh_rows, 'url' ), true )
	&& in_array( 'admin.php?page=fishotel-shipping#fishotel-local-pickup', array_column( $fh_rows, 'url' ), true ) && in_array( 'admin.php?page=fishotel-shipping#fishotel-holidays', array_column( $fh_rows, 'url' ), true ) && in_array( 'admin.php?page=fishotel-shipping#fishotel-blocked-dates', array_column( $fh_rows, 'url' ), true ) );
$fh_old_batch = array_column( Where::rows( false ), 'url' );
check( 'before Batch 10.41 gives those blocks their ids: a text link to the heading', in_array( 'admin.php?page=fishotel-shipping#:~:text=Holidays', $fh_old_batch, true ) && in_array( 'admin.php?page=fishotel-shipping#:~:text=Blocked%20Dates', $fh_old_batch, true ) && ! in_array( 'admin.php?page=fishotel-shipping#fishotel-holidays', $fh_old_batch, true ) );
check( 'places read "FisHotel › Shipping" or the other menu', 'FisHotel › Shipping' === Where::place( 'shipping' ) && 'FisHotel › Start' === Where::place( 'start' ) && 'WooCommerce menu' === Where::place( 'WooCommerce' ) && 'Settings menu' === Where::place( 'Settings' ) && 'FH Boards menu' === Where::place( 'FH Boards' ) );

$fh_by_label = array_column( $fh_rows, null, 'label' );
check( 'the Batch Manager settings inside the folded "Advanced Settings" panel say so, and open at that panel', 'admin.php?page=fishotel-batch-hq#:~:text=Advanced%20Settings' === $fh_by_label['Batch Manager > Advanced Settings > Import Master Prices']['url'] && 'admin.php?page=fishotel-batch-hq#:~:text=Advanced%20Settings' === $fh_by_label['Batch Manager > Advanced Settings > Deposit product (Requests fee fallback)']['url'] );
check( '"Local pickups today" is offered only while Ship Day shows a pickups panel', array( 'pickup' ) === $fh_by_label['Local pickups today']['check'] );
check( 'WooCommerce\'s own pages and Code Snippets, each where it lives', 'WooCommerce' === $fh_by_label['Customers (WooCommerce)']['group'] && 'admin.php?page=wc-admin&path=/customers' === $fh_by_label['Customers (WooCommerce)']['url'] && 'edit.php?post_type=shop_coupon' === $fh_by_label['Coupons (WooCommerce)']['url'] && 'Marketing' === $fh_by_label['Coupons (WooCommerce)']['group'] && 'edit.php?post_type=product' === $fh_by_label['Products (WooCommerce)']['url'] && 'admin.php?page=snippets' === $fh_by_label['Code Snippets']['url'] );

echo "\nThe ranking\n";
$fh_toy = array(
	array( 'label' => 'Word contains', 'words' => array( 'xxholidayxx' ) ),
	array( 'label' => 'Word start', 'words' => array( 'holidays' ) ),
	array( 'label' => 'Label has holiday inside', 'words' => array( 'nothing' ) ),
	array( 'label' => 'Exact word', 'words' => array( 'holiday' ) ),
	array( 'label' => 'Holiday at the start', 'words' => array( 'nothing' ) ),
	array( 'label' => 'Exact word too', 'words' => array( 'holiday' ) ),
);
check( 'start of a page name, then an exact word, then the name containing it, then the start of a word, then a word containing the letters; ties keep the list order',
	array( 'Holiday at the start', 'Exact word', 'Exact word too', 'Label has holiday inside', 'Word start', 'Word contains' ) === fh_find( 'holiday', $fh_toy ), implode( ' | ', fh_find( 'holiday', $fh_toy ) ) );
check( 'fewer than 2 letters: nothing', array() === fh_find( 'h' ) && array() === fh_find( ' ' ) && array() === fh_find( '' ) );
check( 'at most 6 results', 6 === count( fh_find( 'ship' ) ) );
check( 'capitals, spaces and arrows do not matter', fh_find( 'shiptracker settings letters' ) === fh_find( '  ShipTracker > Settings → Letters ' ) && 'ShipTracker settings > Letters' === fh_find( 'ShipTracker › Settings › Letters' )[0] );
check( 'a word nobody uses: nothing', array() === fh_find( 'zzqq' ) );
foreach ( $fh_cases as $fh_case ) {
	$fh_got = array_slice( fh_find( $fh_case['q'] ), 0, count( $fh_case['top'] ) );
	check( '"' . $fh_case['q'] . '" → ' . implode( ' · ', $fh_case['top'] ), $fh_case['top'] === $fh_got, implode( ' · ', $fh_got ) );
}

echo "\nOld menu names (plan 2b) find their new place first\n";
foreach ( array(
	'fishotel tools'               => 'Tools home & on/off switches',
	'dashboard'                    => 'Tools home & on/off switches',
	'group orders delivery'        => 'Delivery (days, holidays, pickup)',
	'batch hq'                     => 'Batch Manager (old group orders, price import)',
	'supplier stock'               => 'Batch Manager (old group orders, price import)',
	'fish library'                 => 'Fish for sale at $0.00 (Master Fish Library)',
	'master fish library'          => 'Fish for sale at $0.00 (Master Fish Library)',
	'sourcing'                     => 'Batch Manager (old group orders, price import)',
	'shiptracker'                  => 'ShipTracker settings',
	'shiptracker settings letters' => 'ShipTracker settings > Letters',
	'shiptracker settings general' => 'ShipTracker settings',
	'shiptracker settings carriers' => 'ShipTracker settings',
	'shiptracker settings boxes'   => 'ShipTracker settings > Boxes & label costs',
	'fishotel theme'               => 'FisHotel Theme (website look)',
	'theme home'                   => 'FisHotel Theme (website look)',
	'scan combinable'              => 'Scan Combinable (combine orders)',
	'announcer'                    => 'Announcer (announcements)',
	'import master prices'         => 'Batch Manager > Advanced Settings > Import Master Prices',
	'deposit product'              => 'Batch Manager > Advanced Settings > Deposit product (Requests fee fallback)',
	'theme tools'                  => 'FisHotel Theme > Theme tools (one-time jobs)',
) as $fh_q => $fh_first ) {
	$fh_got = fh_find( $fh_q );
	check( "\"$fh_q\" → $fh_first", isset( $fh_got[0] ) && $fh_first === $fh_got[0], implode( ' · ', $fh_got ) );
}

echo "\nOnly pages that exist and that the person may open\n";
$fh_ok = function ( array $check ) {
	switch ( $check[0] ) {
		case 'entry':
			return in_array( $check[1], array( 'today', 'delivery', 'shipments' ), true );
		case 'page':
			return 'fishotel-ship-day' === $check[1];
		case 'cpt':
			return 'product' === $check[1];
		case 'cap':
			return 'manage_woocommerce' === $check[1];
	}
	return false;
};
$fh_vis = array_column( Where::visible( $fh_rows, $fh_ok ), 'label' );
check( 'an entry that is not in the menu is not offered', in_array( 'Today', $fh_vis, true ) && in_array( 'Delivery > UPS holidays', $fh_vis, true ) && ! in_array( 'Packing (bags and boxes)', $fh_vis, true ) && ! in_array( 'Batch Manager (old group orders, price import)', $fh_vis, true ) );
check( 'a page check: offered only when the page is there', in_array( 'Ship Day > Paperwork settings', $fh_vis, true ) && ! in_array( 'Email sending (FisHotel SMTP)', $fh_vis, true ) );
check( 'a post type check', in_array( 'Selling Price (follows Regular price)', $fh_vis, true ) && ! in_array( 'Fish for sale at $0.00 (Master Fish Library)', $fh_vis, true ) );
$fh_extra = array(
	array( 'label' => 'Gift cards', 'url' => 'admin.php?page=gift-cards', 'group' => 'WooCommerce', 'words' => 'gift, gift card' ),
	array( 'label' => 'Admins only', 'url' => 'admin.php?page=x', 'group' => 'Settings', 'words' => array( 'x' ), 'cap' => 'manage_options' ),
	array( 'label' => 'Outside', 'url' => 'https://example.com/', 'group' => 'Settings', 'words' => array( 'x' ) ),
	array( 'label' => 'Script', 'url' => 'javascript:alert(1)', 'group' => 'Settings', 'words' => array( 'x' ) ),
	array( 'label' => '', 'url' => 'admin.php?page=y', 'group' => 'Settings', 'words' => array( 'y' ) ),
	array( 'label' => 'No words', 'url' => 'admin.php?page=y', 'group' => 'Settings' ),
	'not a row',
);
$fh_vis = Where::visible( $fh_extra, $fh_ok );
check( 'rows added through fishotel_where_is_it: words as a list or "a, b"; a capability (default manage_woocommerce)', array( 'Gift cards' ) === array_column( $fh_vis, 'label' ) && array( 'gift', 'gift card' ) === $fh_vis[0]['words'] );
check( 'a row with an address outside wp-admin, no name or no words is dropped', 1 === count( $fh_vis ) );
$fh_warnings = array();
set_error_handler( function ( $no, $msg ) use ( &$fh_warnings ) { $fh_warnings[] = $msg; return true; } );
$fh_vis = Where::visible(
	array(
		array( 'label' => array( 'x' ), 'url' => 'admin.php?page=a', 'group' => 'Settings', 'words' => 'a' ),
		array( 'label' => 'Bad url', 'url' => array( 'admin.php' ), 'group' => 'Settings', 'words' => 'b' ),
		array( 'label' => 'Bad group', 'url' => 'admin.php?page=c', 'group' => array( 'x' ), 'words' => 'c' ),
		array( 'label' => 'Object label', 'url' => 'admin.php?page=d', 'words' => 'd', 'label' => new stdClass() ),
		array( 'label' => 'Good', 'url' => 'admin.php?page=e', 'group' => 'Settings', 'words' => 'e' ),
	),
	$fh_ok
);
restore_error_handler();
check( 'a badly formed row (a list where a name, address or group belongs) is dropped, with no PHP warning', array( 'Good' ) === array_column( $fh_vis, 'label' ) && array() === $fh_warnings, implode( ' | ', $fh_warnings ) );

echo "\nThe JavaScript ranks the same list\n";
$fh_export = array();
foreach ( $fh_rows as $r ) {
	$fh_export[] = array( 'l' => $r['label'], 'w' => $r['words'] );
}
$fh_saved = is_file( $fh_fixture ) ? json_decode( (string) file_get_contents( $fh_fixture ), true ) : null;
check( 'tests/fixtures/where-rows.json is today\'s word list (else run with --write-fixture)', $fh_export === $fh_saved );
$fh_page = Where::for_page( array_slice( $fh_rows, 0, 2 ), 'http://example.test/wp-admin/' );
check( 'what the page gets: name, full address, place, words', array( 'l' => 'Today', 'u' => 'http://example.test/wp-admin/admin.php?page=fishotel-misc-today', 'p' => 'FisHotel › Start', 'w' => $fh_rows[0]['words'] ) === $fh_page[0] );

fh_done();
