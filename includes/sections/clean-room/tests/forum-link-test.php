<?php
/**
 * A forum thread link on a fish order (0.46.35): "Add a link to the
 * Forum for the order so I can tie it back to where I did the custom
 * order."
 *
 *   1. what the box takes and what "Move this address…" moves
 *      (fixtures/forum-addresses.json, which the node test reads too);
 *   2. the column and its upgrade step (schema 1.8, the gate waits for
 *      it, written only when a save carries it and the schema is there);
 *   3. the order page: the box, the link that opens in a new tab, a bad
 *      link refused with nothing saved and nothing lost, an emptied box,
 *      a page that has no box leaves the link alone, the move button;
 *   4. the Fish orders list and the exports;
 *   5. staff only: nothing a customer or the public reads names it; the
 *      Systems section does not use the Events section's code.
 *
 * Every address, fish and name here is invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/forum-link-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = null ) {
		echo esc_html( $text );
	}
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = null ) {
		echo esc_attr( $text );
	}
}
if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
function fh_form_attribute( $name, $a, $b, $echo ) {
	$out = (string) $a === (string) $b ? ' ' . $name . '="' . $name . '"' : '';
	if ( $echo ) {
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
	}
	return $out;
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $a, $b = true, $echo = true ) {
		return fh_form_attribute( 'selected', $a, $b, $echo );
	}
}
if ( ! function_exists( 'checked' ) ) {
	function checked( $a, $b = true, $echo = true ) {
		return fh_form_attribute( 'checked', $a, $b, $echo );
	}
}
if ( ! function_exists( 'disabled' ) ) {
	function disabled( $a, $b = true, $echo = true ) {
		return fh_form_attribute( 'disabled', $a, $b, $echo );
	}
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	}
}

$GLOBALS['fh_now'] = '2026-12-12 09:00:00';
$today             = '2026-12-12';
$settings          = \FisHotel\Misc\Sections\Clean_Room\Settings::get();
$link              = 'https://forum.example/threads/test-tang-group-order.42/';

/* ================================================================== */
echo "1. What the box takes, and the one address in the Notes\n";

$fixture = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/forum-addresses.json' ), true );
$bad     = array();
foreach ( $fixture['urls'] as $case ) {
	if ( Orders::forum_url_in( $case[0] ) !== $case[1] ) {
		$bad[] = json_encode( $case[0] ) . ' → ' . json_encode( Orders::forum_url_in( $case[0] ) );
	}
}
check( 'forum_url_in(): one whole http(s) address, trimmed; words, two addresses, no "https://", other kinds of link: refused', ! $bad, implode( '; ', $bad ) );
$bad = array();
foreach ( $fixture['notes'] as $case ) {
	$got  = Orders::notes_address( $case[0] );
	$rest = null === $case[2] ? $case[0] : $case[2];
	if ( $got['address'] !== $case[1] || $got['rest'] !== $rest ) {
		$bad[] = json_encode( $case[0] ) . ' → ' . json_encode( $got );
	}
}
check( 'notes_address(): exactly one address, the sentence\'s full stop left behind, the other words kept', ! $bad, implode( '; ', $bad ) );
$header = Orders::normalize_order( array( 'ref' => '2026-1' ) );
check( 'normalize_order(): a form without the box says nothing about the link (it stays as stored)', ! array_key_exists( 'forum_url', $header ) );
$header = Orders::normalize_order( array( 'ref' => '2026-1', 'forum_url' => '  ' . $link . ' ' ) );
check( '… with the box: the address, trimmed', $link === $header['forum_url'] && ! isset( $header['forum_url_bad'] ) );
$header = Orders::normalize_order( array( 'ref' => '2026-1', 'forum_url' => 'the tang thread' ) );
check( '… a text that is no address: none stored, and held for the save to refuse', '' === $header['forum_url'] && 'the tang thread' === $header['forum_url_bad'] );

/* ================================================================== */
echo "2. The column and its upgrade\n";

$GLOBALS['wpdb'] = (object) array( 'prefix' => 'wp_' );
$orders_sql      = '';
foreach ( Store::schema() as $statement ) {
	if ( false !== strpos( $statement, 'fh_orders (' ) ) {
		$orders_sql = $statement;
	}
}
unset( $GLOBALS['wpdb'] );
check( 'schema 1.8: fh_orders.forum_url VARCHAR(255) NULL (NULL = none)', version_compare( Store::DB_VERSION, '1.8', '>=' ) && 1 === preg_match( "/\n\t+forum_url VARCHAR\\(255\\) NULL,\n/", $orders_sql ) && 255 === Orders::MAX_FORUM_URL );
check( 'the gate waits for it: an added column, in REQUIRED_COLUMNS', in_array( 'forum_url', Store::REQUIRED_COLUMNS['orders'], true ) );
$present = array();
foreach ( Store::REQUIRED_COLUMNS as $table => $columns ) {
	$present[ $table ] = $columns;
}
check( 'a 1.7 database (no forum_url) keeps the gate shut until dbDelta adds it; with it, it opens', array( 'orders.forum_url' ) === Store::missing_columns( array_merge( $present, array( 'orders' => array( 'sale_date' ) ) ) ) && array() === Store::missing_columns( $present ) );
$src = (string) file_get_contents( dirname( __DIR__ ) . '/class-store.php' );
check( 'Store::save_order() writes the link only when the save carries it AND the 1.8 column is there (an order without one, or a save from elsewhere, is unchanged)', false !== strpos( $src, "if ( array_key_exists( 'forum_url', \$fields ) && self::schema_current() ) {" ) );
check( 'hydrate_order(): a stored link is read back; NULL or anything that is no address reads as none', 'https://forum.example/t/1' === Store::hydrate_order( array( 'forum_url' => 'https://forum.example/t/1' ) )['forum_url'] && '' === Store::hydrate_order( array( 'forum_url' => null ) )['forum_url'] && '' === Store::hydrate_order( array() )['forum_url'] && '' === Store::hydrate_order( array( 'forum_url' => 'javascript:alert(1)' ) )['forum_url'] );

/* ================================================================== */
echo "3. The order page\n";

function fh_page( Fake_Store $store, $order ) {
	global $today, $settings;
	if ( null !== $order ) {
		$_GET['order'] = (string) $order;
	}
	ob_start();
	Admin_Workbook::render(
		'arrivals',
		array(
			'store'        => $store,
			'settings'     => $settings,
			'today'        => $today,
			'tables_ok'    => true,
			'can_settings' => true,
			'labels_url'   => '',
		)
	);
	unset( $_GET['order'] );
	return (string) ob_get_clean();
}
function fh_x( $html ) {
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	return new DOMXPath( $dom );
}

$store = new Fake_Store( array( 12 => 'Test Tang' ) );
$order = static function ( array $more = array() ) {
	return array_merge(
		array(
			'ref'       => '',
			'supplier'  => 'Reef Supply Co',
			'status'    => 'ordered',
			'cost_mode' => 'box',
			'notes'     => 'Custom group order for the club.',
			'lines'     => array( array( 'species' => 'Test Tang', 'qty_ordered' => '6', 'unit_price' => '20', 'price_box' => '1' ) ),
		),
		$more
	);
};
$plain = Admin_Workbook::save_order( $store, $order(), 0, $today );
$id    = (int) $plain['order_id'];
check( 'an order saved without a link has none', empty( $plain['error'] ) && '' === $store->order( $id )['forum_url'] );
$x = fh_x( fh_page( $store, $id ) );
$box = $x->query( '//form[@id="fh-cr-order"]//input[@name="forum_url"]' )->item( 0 );
check( 'the top card has the box "Forum thread link (optional)", empty', $box && '' === $box->getAttribute( 'value' ) && 'Forum thread link (optional)' === trim( $x->query( '../span', $box )->item( 0 )->textContent ) && 'text' === $box->getAttribute( 'type' ) );
check( '… no link to open and no move button while there is nothing to open or move', 0 === $x->query( '//a[contains(@class,"fh-cr-forum__open")]' )->length && 0 === $x->query( '//button[contains(@class,"fh-cr-forum-move")]' )->length );

$saved = Admin_Workbook::save_order( $store, $order( array( 'forum_url' => $link ) ), $id, $today );
check( 'a whole address: saved', empty( $saved['error'] ) && $link === $store->order( $id )['forum_url'] );
$html = fh_page( $store, $id );
$x    = fh_x( $html );
$open = $x->query( '//a[contains(@class,"fh-cr-forum__open")]' )->item( 0 );
check( 'shown as a link that opens in a new tab: "Open the forum thread"', $open && $link === $open->getAttribute( 'href' ) && '_blank' === $open->getAttribute( 'target' ) && 'noopener noreferrer' === $open->getAttribute( 'rel' ) && false !== strpos( $open->textContent, 'Open the forum thread' ) );

$before = $store->order( $id );
$bad    = Admin_Workbook::save_order( $store, $order( array( 'forum_url' => 'forum.example/threads/42', 'notes' => 'Changed.' ) ), $id, $today );
check( 'a link without its https://: refused in plain words, nothing saved', isset( $bad['error'] ) && false !== strpos( $bad['error'], 'one whole web address that starts with https://' ) && false !== strpos( $bad['error'], '"forum.example/threads/42" is not one. Nothing was saved.' ) && $before === $store->order( $id ) );
// The walk of 0.46.35: the box cut a longer address at 255 characters without a word, and the cut one was saved.
check( 'the box does not cut a long address by itself (no maxlength): the Save says it is too long', $box && ! $box->hasAttribute( 'maxlength' ) );
$long = 'https://forum.example/threads/test-tang-group-order.42/?' . str_repeat( 'utm_source=test&', 15 );
$bad  = Admin_Workbook::save_order( $store, $order( array( 'forum_url' => $long, 'notes' => 'Changed.' ) ), $id, $today );
check( 'an address longer than an order keeps: refused, naming its length and the longest, nothing saved', strlen( $long ) > 255 && isset( $bad['error'] ) && false !== strpos( $bad['error'], 'The forum thread link is ' . strlen( $long ) . ' characters long; an order keeps at most 255.' ) && false !== strpos( $bad['error'], 'Nothing was saved.' ) && $before === $store->order( $id ), $bad['error'] ?? '' );
// The review of 0.46.35: no test noticed the list's link losing rel, or the order page's losing esc_url.
$list_src  = (string) file_get_contents( dirname( __DIR__ ) . '/views/arrivals.php' );
$order_src = (string) file_get_contents( dirname( __DIR__ ) . '/views/order.php' );
check( 'the list\'s "forum thread" link: escaped, a new tab, rel="noopener noreferrer"', false !== strpos( $list_src, '<a class="fh-cr-sub fh-cr-forum__row" href="<?php echo esc_url( (string) $fh_order[\'forum_url\'] ); ?>" target="_blank" rel="noopener noreferrer"' ) );
check( 'the order page prints the link only through esc_url() / esc_attr()', 1 === substr_count( $order_src, 'href="<?php echo esc_url( $fh_forum ); ?>" target="_blank" rel="noopener noreferrer"' ) && 1 === substr_count( $order_src, 'value="<?php echo esc_attr( $fh_forum ); ?>"' ) && 2 === preg_match_all( '/echo[^;]*\$fh_forum/', $order_src ) );
$bad = Admin_Workbook::save_order( $store, $order( array( 'forum_url' => 'see the tang thread' ) ), 0, $today );
check( '… on a new order too (no order made)', isset( $bad['error'] ) && 1 === count( $store->orders ) );

$older = $order( array( 'notes' => 'A page without the box.' ) );
Admin_Workbook::save_order( $store, $older, $id, $today );
check( 'a save from a page without the box (an older page) leaves the link alone', $link === $store->order( $id )['forum_url'] && 'A page without the box.' === $store->order( $id )['notes'] );
Admin_Workbook::save_order( $store, $order( array( 'forum_url' => '' ) ), $id, $today );
check( 'an emptied box: no link', '' === $store->order( $id )['forum_url'] );

// The owner pasted the thread's address into the Notes meanwhile.
Admin_Workbook::save_order( $store, $order( array( 'forum_url' => '', 'notes' => "Custom group order for the club.\n" . $link . "\nPaid in full." ) ), $id, $today );
$x    = fh_x( fh_page( $store, $id ) );
$move = $x->query( '//button[contains(@class,"fh-cr-forum-move")]' )->item( 0 );
check( 'Notes with exactly one address and no link: the button "Move this address to the forum thread link", with the address beside it', $move && 'Move this address to the forum thread link' === trim( $move->textContent ) && $link === trim( $x->query( '//span[contains(@class,"fh-cr-forum__said")]' )->item( 0 )->textContent ) );
Admin_Workbook::save_order( $store, $order( array( 'forum_url' => '', 'notes' => 'Two threads: https://forum.example/a and https://forum.example/b' ) ), $id, $today );
check( '… not with two addresses (the owner picks)', 0 === fh_x( fh_page( $store, $id ) )->query( '//button[contains(@class,"fh-cr-forum-move")]' )->length );
Admin_Workbook::save_order( $store, $order( array( 'forum_url' => $link, 'notes' => 'Also https://forum.example/other' ) ), $id, $today );
check( '… nor once the link is filled in', 0 === fh_x( fh_page( $store, $id ) )->query( '//button[contains(@class,"fh-cr-forum-move")]' )->length );
// What the click does on the page, then Save: the address moved, the other words kept.
$moved = Orders::notes_address( "Custom group order for the club.\n" . $link . "\nPaid in full." );
Admin_Workbook::save_order( $store, $order( array( 'forum_url' => $moved['address'], 'notes' => $moved['rest'] ) ), $id, $today );
check( 'moved and saved: the link is the address, the Notes keep the other words', $link === $store->order( $id )['forum_url'] && "Custom group order for the club.\nPaid in full." === $store->order( $id )['notes'] );
$new = fh_x( fh_page( $store, 'new' ) );
check( 'a new order has the box too (empty)', 1 === $new->query( '//form[@id="fh-cr-order"]//input[@name="forum_url"][@value=""]' )->length );

/* ================================================================== */
echo "4. The Fish orders list and the exports\n";

$list = fh_x( fh_page( $store, null ) );
$row  = $list->query( '//a[contains(@class,"fh-cr-forum__row")]' );
check( 'the list: a small "forum thread" link on the order\'s row, opening in a new tab', 1 === $row->length && $link === $row->item( 0 )->getAttribute( 'href' ) && '_blank' === $row->item( 0 )->getAttribute( 'target' ) && 'forum thread' === trim( $row->item( 0 )->textContent ) );
$sheets = Admin_Workbook::orders_sheets( array( Admin_Workbook::resolve_order( $store, $store->order( $id ) ) ) );
check( 'the export: forum_link is the last column of the Orders sheet, with the address', 'forum_link' === end( $sheets['Orders'][0] ) && $link === end( $sheets['Orders'][1] ) && count( $sheets['Orders'][0] ) === count( $sheets['Orders'][1] ) );
check( '… and of the Lines sheet (the lines CSV), the columns before it where they were', 'forum_link' === end( $sheets['Lines'][0] ) && $link === end( $sheets['Lines'][1] ) && 'label_name' === $sheets['Lines'][0][ count( $sheets['Lines'][0] ) - 2 ] && 'notes' === $sheets['Orders'][0][ count( $sheets['Orders'][0] ) - 2 ] );
$none = Admin_Workbook::orders_sheets( array( Admin_Workbook::resolve_order( $store, $store->order( (int) Admin_Workbook::save_order( $store, $order(), 0, $today )['order_id'] ) ) ) );
check( '… an order without a link: an empty cell', null === end( $none['Orders'][1] ) );

/* ================================================================== */
echo "5. Staff only; no Events code\n";

$dir     = dirname( __DIR__ );
$readers = array();
foreach ( array_merge( glob( $dir . '/*.php' ), glob( $dir . '/views/*.php' ), glob( $dir . '/js/*.js' ) ) as $file ) {
	if ( false !== strpos( (string) file_get_contents( $file ), 'forum_url' ) ) {
		$readers[] = substr( $file, strlen( $dir ) + 1 );
	}
}
sort( $readers );
check( 'only the staff screens and the store name the link: the order page, the list, the save, the export', array( 'class-admin-workbook.php', 'class-orders.php', 'class-store.php', 'js/clean-room-admin.js', 'views/arrivals.php', 'views/order.php' ) === $readers, implode( ', ', $readers ) );
foreach ( array( 'class-public-facts.php', 'class-public-store.php', 'class-line-dates.php', 'class-line-dates-shop.php', 'class-front-desk.php', 'class-clean-room.php' ) as $public ) {
	check( $public . ' (what customers, the public answers and the phone read) never names it', false === strpos( (string) file_get_contents( $dir . '/' . $public ), 'forum' ) );
}
check( 'the Systems section uses no Events code for it', false === strpos( (string) file_get_contents( $dir . '/class-orders.php' ), 'Sections\\Events' ) && false === strpos( (string) file_get_contents( $dir . '/views/order.php' ), 'Sections\\Events' ) && false === strpos( (string) file_get_contents( $dir . '/js/clean-room-admin.js' ), 'fhEvent' ) );

fh_finish();
