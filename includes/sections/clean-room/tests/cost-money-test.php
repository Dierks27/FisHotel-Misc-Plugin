<?php
/**
 * The Cost box of a fish order's line reads as money (0.46.35): "$12.34",
 * to the nearest cent — and nothing stored changes by itself.
 *
 *   1. how a price reads and how the box is read back (fixtures/money.json,
 *      which the node test reads too);
 *   2. Orders::typed_costs(): a box left as it is keeps the stored price
 *      to its last digit; a typed price is stored to the cent; an empty
 *      box is no price; a text that is no amount refuses the Save;
 *   3. the page as drawn: the box shows "$0.23" for a stored 0.2292, a
 *      Save of another field leaves 0.2292 and the order's figures as
 *      they were; typed "12.34", "$12.34", "12.3400"; the Save's reply
 *      gives the box its money back ("$12.30");
 *   4. what does not change: a page from before (no price_box), an
 *      import's own price, the costing, the export.
 *
 * Every fish, price and name here is invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/cost-money-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Costing;
use FisHotel\Misc\Sections\Clean_Room\Orders;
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

/* ================================================================== */
echo "1. A price as money, and the box read back\n";

$fixture = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/money.json' ), true );
$bad     = array();
foreach ( $fixture['dollars'] as $case ) {
	if ( Costing::dollars( $case[0] ) !== $case[1] ) {
		$bad[] = json_encode( $case[0] ) . ' → ' . Costing::dollars( $case[0] );
	}
}
check( 'dollars(): a "$" and two decimals, to the nearest cent (every case of fixtures/money.json)', ! $bad, implode( '; ', $bad ) );
$bad = array();
foreach ( $fixture['cost_in'] as $case ) {
	$read = Costing::cost_in( $case[0] );
	if ( $read['state'] !== $case[1] || ( null === $case[2] ? null !== $read['value'] : abs( $read['value'] - $case[2] ) > 1e-9 ) ) {
		$bad[] = json_encode( $case[0] ) . ' → ' . json_encode( $read );
	}
}
check( 'cost_in(): "12.34", "$12.34", "12.3400" are amounts; a decimal comma, a minus or letters are not', ! $bad, implode( '; ', $bad ) );

/* ================================================================== */
echo "2. Orders::typed_costs()\n";

$before = array(
	7 => array( 'id' => 7, 'unit_price' => 0.2292 ),
	8 => array( 'id' => 8, 'unit_price' => 12.34 ),
	9 => array( 'id' => 9, 'unit_price' => null ),
);
$rows   = Orders::typed_costs(
	array(
		array( 'id' => '7', 'unit_price' => '$0.23', 'price_box' => '1' ),
		array( 'id' => '8', 'unit_price' => '$12.34', 'price_box' => '1' ),
		array( 'id' => '9', 'unit_price' => '4.5', 'price_box' => '1' ),
		array( 'id' => '0', 'unit_price' => '12.3400', 'price_box' => '1' ),
		array( 'id' => '7', 'unit_price' => '0.24', 'price_box' => '1' ),
		array( 'id' => '8', 'unit_price' => '', 'price_box' => '1' ),
		array( 'id' => '0', 'unit_price' => 'abc', 'price_box' => '1' ),
		array( 'id' => '0', 'unit_price' => '12.34567' ),
	),
	$before
);
check( 'a box left as it is ("$0.23" for a stored 0.2292): the stored price, to its last digit', '0.2292' === $rows[0]['unit_price'] && ! isset( $rows[0]['price_box'] ) );
check( '… "$12.34" for a stored 12.34: the same', '12.34' === $rows[1]['unit_price'] );
check( 'a typed price is stored to the cent: 4.5 → 4.50, "12.3400" on a new line → 12.34', '4.50' === $rows[2]['unit_price'] && '12.34' === $rows[3]['unit_price'] );
check( 'a price that really changed (0.24 for a stored 0.2292) is the new one', '0.24' === $rows[4]['unit_price'] );
check( 'an emptied box is no price', '' === $rows[5]['unit_price'] );
check( 'a text that is no amount is held for line_errors(), never read as 0', '' === $rows[6]['unit_price'] && 'abc' === $rows[6]['cost_bad'] );
check( 'a row without the box (an older page, an import\'s own price) is left as it was', '12.34567' === $rows[7]['unit_price'] && ! isset( $rows[7]['cost_bad'] ) && 12.3457 === Orders::normalize_line( $rows[7] )['unit_price'] );
check( 'a second pass changes nothing (the marker went with the first)', $rows === Orders::typed_costs( $rows, $before ) );
$errors = Orders::line_errors( array( array( 'species' => 'Test Tang', 'unit_price' => '', 'cost_bad' => 'abc' ) ) );
check( 'line_errors(): the cost that is no amount is named, with how to type it', array( 'Line 1 (Test Tang): the cost "abc" is not an amount of dollars. Type it like 12.34 or $12.34.' ) === $errors, json_encode( $errors ) );

/* ================================================================== */
echo "3. The order page\n";

function fh_page( Fake_Store $store, $order ) {
	global $today, $settings;
	$_GET['order'] = (string) $order;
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
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . (string) ob_get_clean() );
	libxml_clear_errors();
	return new DOMXPath( $dom );
}

/** What a browser posts for the order form, as PHP reads it (see order-view-test.php). */
function fh_posted( DOMXPath $x ) {
	$pairs = array();
	foreach ( $x->query( '//form[@id="fh-cr-order"]//*[self::input or self::select or self::textarea][@name][not(ancestor::template)]' ) as $el ) {
		$tag  = strtolower( $el->nodeName );
		$type = strtolower( $el->getAttribute( 'type' ) );
		if ( $el->hasAttribute( 'disabled' ) || ( 'input' === $tag && in_array( $type, array( 'file', 'submit', 'button' ), true ) ) || ( 'input' === $tag && in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $el->hasAttribute( 'checked' ) ) ) {
			continue;
		}
		if ( 'select' === $tag ) {
			$value = '';
			foreach ( $x->query( './/option', $el ) as $i => $option ) {
				if ( 0 === $i || $option->hasAttribute( 'selected' ) ) {
					$value = $option->getAttribute( 'value' );
				}
			}
		} else {
			$value = 'textarea' === $tag ? $el->textContent : $el->getAttribute( 'value' );
		}
		$pairs[] = rawurlencode( $el->getAttribute( 'name' ) ) . '=' . rawurlencode( (string) $value );
	}
	parse_str( implode( '&', $pairs ), $raw );
	return $raw;
}

$store = new Fake_Store( array( 12 => 'Test Tang' ) );
$saved = Admin_Workbook::save_order(
	$store,
	array(
		'ref'         => '',
		'supplier'    => 'Reef Supply Co',
		'status'      => 'ordered',
		'cost_mode'   => 'box',
		'import_fees' => '50',
		'notes'       => 'First note.',
		'lines'       => array(
			// What an order sheet's price list gives: a price with more digits than a cent (no box: an import's own price).
			array( 'species' => 'Test Tang', 'qty_ordered' => '24', 'qty_received' => '24', 'unit_price' => '0.2291666', 'per_box' => '24' ),
			array( 'species' => 'Test Goby', 'qty_ordered' => '3', 'qty_received' => '3', 'unit_price' => '12.34', 'per_box' => '10' ),
			array( 'species' => 'Test Blenny', 'qty_ordered' => '2', 'qty_received' => '2', 'unit_price' => '4.56', 'per_box' => '10' ),
		),
	),
	0,
	$today
);
$order_id = (int) $saved['order_id'];
$stored   = static function () use ( $store, $order_id ) {
	return array_column( $store->order( $order_id )['lines'], 'unit_price' );
};
check( 'the order is saved; the price list\'s price is stored as the column holds it (0.2292)', empty( $saved['error'] ) && array( 0.2292, 12.34, 4.56 ) === $stored(), json_encode( $stored() ) );
$figures_before = Admin_Workbook::figures( Admin_Workbook::resolve_order( $store, $store->order( $order_id ) ) );

$x     = fh_page( $store, $order_id );
$boxes = array();
foreach ( $x->query( '//table[@id="fh-cr-lines"]/tbody//input[contains(@class,"fh-cr-input--cost")]' ) as $box ) {
	$boxes[] = $box->getAttribute( 'value' );
}
check( 'the Cost boxes read as money: $0.23, $12.34, $4.56 (never 12.3400)', array( '$0.23', '$12.34', '$4.56' ) === $boxes, json_encode( $boxes ) );
$box = $x->query( '//table[@id="fh-cr-lines"]/tbody//input[contains(@class,"fh-cr-input--cost")]' )->item( 0 );
check( '… a text box that a phone opens on its number pad, with the price_box marker beside it', 'text' === $box->getAttribute( 'type' ) && 'decimal' === $box->getAttribute( 'inputmode' ) && 'lines[0][unit_price]' === $box->getAttribute( 'name' ) && 1 === $x->query( '//table[@id="fh-cr-lines"]/tbody//input[@type="hidden"][@name="lines[0][price_box]"][@value="1"]' )->length );
check( 'the row template has an empty Cost box (a new line)', 1 === $x->query( '//template//input[contains(@class,"fh-cr-input--cost")][@value=""]' )->length );

// A Save of another field (the notes) from the page as drawn: every price stays to its last digit.
$raw          = fh_posted( $x );
$raw['notes'] = 'First note. And a second.';
$result       = Admin_Workbook::save_order( $store, $raw, $order_id, $today );
check( 'a Save of another field: saved', empty( $result['error'] ), json_encode( $result['error'] ?? '' ) );
check( '… 0.2292 is still 0.2292 (shown $0.23), the others as they were', array( 0.2292, 12.34, 4.56 ) === $stored(), json_encode( $stored() ) );
$figures_after = Admin_Workbook::figures( Admin_Workbook::resolve_order( $store, $store->order( $order_id ) ) );
check( '… and the order\'s figures to the cent: no total drifts', $figures_before === $figures_after );
check( 'the reply gives the boxes their money as saved', array( '$0.23', '$12.34', '$4.56' ) === $result['costs'] );

// Typed, as the owner types it.
foreach ( array( '12.34', '$12.34', '12.3400', ' $ 12.34 ' ) as $typed ) {
	$raw                              = fh_posted( fh_page( $store, $order_id ) );
	$raw['lines'][2]['unit_price']    = $typed;
	$result                           = Admin_Workbook::save_order( $store, $raw, $order_id, $today );
	check( 'typed "' . $typed . '" on the blenny: stored 12.34', empty( $result['error'] ) && 12.34 === $stored()[2] && '$12.34' === $result['costs'][2], json_encode( $stored() ) );
}
$raw                           = fh_posted( fh_page( $store, $order_id ) );
$raw['lines'][2]['unit_price'] = '4.5';
$result                        = Admin_Workbook::save_order( $store, $raw, $order_id, $today );
check( 'typed "4.5": stored 4.50, and the box reads "$4.50" after the Save', 4.5 === $stored()[2] && '$4.50' === $result['costs'][2] );
$raw                           = fh_posted( fh_page( $store, $order_id ) );
$raw['lines'][0]['unit_price'] = '0.25';
Admin_Workbook::save_order( $store, $raw, $order_id, $today );
check( 'a price the owner really changes is stored as typed: 0.2292 → 0.25', 0.25 === $stored()[0] );
$raw                           = fh_posted( fh_page( $store, $order_id ) );
$raw['lines'][1]['unit_price'] = 'twenty';
$raw['notes']                  = 'Not saved.';
$result                        = Admin_Workbook::save_order( $store, $raw, $order_id, $today );
check( 'a cost that is no amount: refused, nothing saved', isset( $result['error'] ) && false !== strpos( $result['error'], 'the cost "twenty" is not an amount of dollars' ) && false !== strpos( $result['error'], 'Nothing was saved.' ) && 12.34 === $stored()[1] && 'First note. And a second.' === $store->order( $order_id )['notes'] );
$raw                           = fh_posted( fh_page( $store, $order_id ) );
$raw['lines'][1]['unit_price'] = '';
Admin_Workbook::save_order( $store, $raw, $order_id, $today );
check( 'an emptied box: no price', null === $stored()[1] );

/* ================================================================== */
echo "4. What does not change\n";

$raw = fh_posted( fh_page( $store, $order_id ) );
foreach ( $raw['lines'] as $i => $row ) {
	unset( $raw['lines'][ $i ]['price_box'] ); // A page from before 0.46.35.
}
$raw['lines'][0]['unit_price'] = '0.2291666';
Admin_Workbook::save_order( $store, $raw, $order_id, $today );
check( 'a page from before 0.46.35 (no price_box) saves its price as it always did (4 decimals)', 0.2292 === $stored()[0] );
$order = Admin_Workbook::resolve_order( $store, $store->order( $order_id ) );
$sheet = Admin_Workbook::orders_sheets( array( $order ) );
$col   = array_search( 'unit_price', $sheet['Lines'][0], true );
check( 'the export keeps the stored price (0.2292), not the money it reads as', 0.2292 === (float) $sheet['Lines'][1][ $col ] );
$plain = $store->order( $order_id );
$plain['lines'][0]['unit_price'] = 0.2291666; // The same order as if every digit of the price list were kept.
$wider = Admin_Workbook::resolve_order( $store, $plain );
check( 'the costing works from the stored price (0.2292), never from the money it reads as ($0.23)', 0.2292 === (float) $order['lines'][0]['unit_price'] && abs( (float) $order['lines'][0]['landed_total'] - (float) $wider['lines'][0]['landed_total'] ) > 0.000001 && abs( (float) $order['lines'][0]['landed_total'] - (float) $wider['lines'][0]['landed_total'] ) < 0.01 );
$src = (string) file_get_contents( dirname( __DIR__ ) . '/class-costing.php' );
check( 'the costing never reads the money text (no dollars() in it but the helper itself)', 1 === substr_count( $src, 'function dollars(' ) && false === strpos( preg_replace( '/public static function dollars\(.*?\n\t}\n/s', '', $src ), 'dollars(' ) );

fh_finish();
