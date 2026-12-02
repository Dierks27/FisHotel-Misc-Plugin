<?php
/**
 * Local pickup, read — the one answer every Misc section asks: is this
 * order a local pickup, and on which day. The marker the Batch Manager
 * (10.39) writes (`_fishotel_pickup` = '1', `_fishotel_pickup_date`
 * YYYY-MM-DD), else the shipping line (WooCommerce's two pickup method
 * ids); Batch's own functions when they are there. And the orders of a
 * pickup day, read from a stand-in shop: the meta filter is handed to the
 * query, and every order is checked again here.
 *
 * Invented orders and dates. No WordPress, no WooCommerce.
 *
 * Run from the plugin root:
 *   php tests/pickup-test.php
 *
 * @package FisHotel\Misc
 */

define( 'ABSPATH', __DIR__ . '/' );

require_once dirname( __DIR__ ) . '/includes/class-pickup.php';

use FisHotel\Misc\Pickup;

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

/**
 * A shipping line.
 */
class Fh_Line {
	private $method;
	public function __construct( $method ) {
		$this->method = $method;
	}
	public function get_method_id() {
		return $this->method;
	}
}

/**
 * A stand-in order: meta, status, shipping lines.
 */
class Fh_Order {
	public $id;
	public $meta;
	public $lines;
	public $status;
	public $reads = 0;
	public function __construct( $id, array $meta = array(), array $methods = array(), $status = 'processing' ) {
		$this->id     = $id;
		$this->meta   = $meta;
		$this->status = $status;
		$this->lines  = array();
		foreach ( $methods as $method ) {
			$this->lines[] = new Fh_Line( $method );
		}
	}
	public function get_id() {
		return $this->id;
	}
	public function get_status() {
		return $this->status;
	}
	public function get_meta( $key, $single = true ) {
		$this->reads++;
		return $this->meta[ $key ] ?? '';
	}
	public function get_shipping_methods() {
		return $this->lines;
	}
}

/**
 * An order with no get_shipping_methods(): only get_items( 'shipping' ).
 */
class Fh_Old_Order {
	public $lines = array();
	public function __construct( $id, array $meta = array(), array $methods = array() ) {
		foreach ( $methods as $method ) {
			$this->lines[] = new Fh_Line( $method );
		}
	}
	public function get_meta( $key, $single = true ) {
		return '';
	}
	public function get_items( $type = 'line_item' ) {
		return 'shipping' === $type ? $this->lines : array();
	}
}

/* The stand-in shop. */
$GLOBALS['fh_orders'] = array();
$GLOBALS['fh_asked']  = array();
function wc_get_orders( $args ) {
	$GLOBALS['fh_asked'][] = $args;
	$out                   = array();
	foreach ( $GLOBALS['fh_orders'] as $order ) {
		if ( in_array( $order->status, (array) $args['status'], true ) ) {
			$out[] = $order; // The meta filter is NOT honoured here: Pickup checks again.
		}
	}
	return $out;
}
function wc_get_order( $id ) {
	foreach ( $GLOBALS['fh_orders'] as $order ) {
		if ( (int) $order->id === (int) $id ) {
			return $order;
		}
	}
	return false;
}

echo "Is it a pickup (the read rule, without the Batch Manager)\n";
check( 'the marker: a pickup', Pickup::is_pickup( new Fh_Order( 1, array( '_fishotel_pickup' => '1' ) ) ) );
check( '— the marker as a number reads the same', Pickup::is_pickup( new Fh_Order( 1, array( '_fishotel_pickup' => 1 ) ) ) );
// Review (nothing else changed), finding 1: without the Batch Manager (or with 10.38) a bare Local pickup line made an
// existing order a pickup in Misc the moment Misc was installed. Only Batch 10.39, switched on, counts such a line
// (its own fishotel_is_pickup_order(), below); Misc alone reads the marker.
check( 'no marker, a "local_pickup" shipping line: NOT a pickup without the Batch Manager (as Misc 0.46.25)', ! Pickup::is_pickup( new Fh_Order( 2, array(), array( 'local_pickup' ) ) ) );
check( 'no marker, a "pickup_location" line (the block checkout\'s): not either', ! Pickup::is_pickup( new Fh_Order( 3, array(), array( 'pickup_location' ) ) ) );
check( 'a flat rate line: not a pickup', ! Pickup::is_pickup( new Fh_Order( 4, array(), array( 'flat_rate' ) ) ) );
check( 'no marker, no line: not a pickup', ! Pickup::is_pickup( new Fh_Order( 5 ) ) );
check( 'a marker of "0" or "" is no marker', ! Pickup::is_pickup( new Fh_Order( 6, array( '_fishotel_pickup' => '0' ) ) ) && ! Pickup::is_pickup( new Fh_Order( 6, array( '_fishotel_pickup' => '' ) ) ) );
check( 'ShipTracker\'s "local" ship mode is not the marker', ! Pickup::is_pickup( new Fh_Order( 7, array( '_fst_ship_mode' => 'local' ) ) ) );
check( 'a "local_pickup_plus" or similar id is not WooCommerce\'s pickup', ! Pickup::is_pickup( new Fh_Order( 8, array(), array( 'local_pickup_plus' ) ) ) );
check( 'an older order object (shipping items only): its Local pickup line is not read either', ! Pickup::is_pickup( new Fh_Old_Order( 9, array(), array( 'local_pickup' ) ) ) );
check( 'no order, an id, nonsense: not a pickup', ! Pickup::is_pickup( null ) && ! Pickup::is_pickup( 'x' ) && ! Pickup::is_pickup( new stdClass() ) );

echo "\nThe pickup day\n";
check( 'the stored day', '2026-12-07' === Pickup::date( new Fh_Order( 10, array( '_fishotel_pickup' => '1', '_fishotel_pickup_date' => '2026-12-07' ) ) ) );
check( '— trimmed', '2026-12-07' === Pickup::date( new Fh_Order( 10, array( '_fishotel_pickup_date' => ' 2026-12-07 ' ) ) ) );
check( 'none stored: ""', '' === Pickup::date( new Fh_Order( 11, array( '_fishotel_pickup' => '1' ) ) ) );
check( 'a date that is no date: ""', '' === Pickup::date( new Fh_Order( 12, array( '_fishotel_pickup_date' => '2026-02-30' ) ) ) && '' === Pickup::date( new Fh_Order( 12, array( '_fishotel_pickup_date' => '12-07-26' ) ) ) && '' === Pickup::date( new Fh_Order( 12, array( '_fishotel_pickup_date' => array( '2026-12-07' ) ) ) ) );
check( 'the delivery date is never read as a pickup day', '' === Pickup::date( new Fh_Order( 13, array( '_fishotel_pickup' => '1', '_fishotel_shipping_date' => '2026-12-08' ) ) ) );
check( 'no order: ""', '' === Pickup::date( null ) );
check( 'is_ymd()', Pickup::is_ymd( '2028-02-29' ) && ! Pickup::is_ymd( '2027-02-29' ) && ! Pickup::is_ymd( '' ) && ! Pickup::is_ymd( null ) );

echo "\nThe orders of a pickup day\n";
$GLOBALS['fh_orders'] = array(
	new Fh_Order( 101, array( '_fishotel_pickup' => '1', '_fishotel_pickup_date' => '2026-12-07' ) ),
	new Fh_Order( 102, array( '_fishotel_pickup' => '1', '_fishotel_pickup_date' => '2026-12-08' ) ),
	new Fh_Order( 103, array( '_fishotel_pickup' => '1', '_fishotel_pickup_date' => '2026-12-07' ), array(), 'completed' ),
	new Fh_Order( 104, array( '_fishotel_pickup' => '1', '_fishotel_pickup_date' => '2026-12-07' ), array(), 'cancelled' ),
	new Fh_Order( 105, array( '_fishotel_shipping_date' => '2026-12-07' ) ),
	new Fh_Order( 106, array( '_fishotel_pickup_date' => '2026-12-07' ), array( 'flat_rate' ) ), // A stray date with no marker and a shipped line.
	new Fh_Order( 107, array( '_fishotel_pickup_date' => '2026-12-07' ), array( 'local_pickup' ), 'on-hold' ),
);
$ids = array_map(
	static function ( $order ) {
		return $order->get_id();
	},
	Pickup::orders_on( '2026-12-07', array( 'processing', 'on-hold', 'completed' ) )
);
check( 'the pickups of that day in those statuses — not another day, not cancelled, not a shipped order, not a stray date with no marker', array( 101, 103 ) === $ids, implode( ',', $ids ) );
$args = end( $GLOBALS['fh_asked'] );
check( 'one query: shop orders, those statuses, all of them', 'shop_order' === $args['type'] && array( 'processing', 'on-hold', 'completed' ) === $args['status'] && -1 === $args['limit'] );
check( '— filtered on the pickup day in the database (meta_key / meta_value on the posts store)', '_fishotel_pickup_date' === ( $args['meta_key'] ?? '' ) && '2026-12-07' === ( $args['meta_value'] ?? '' ) && ! isset( $args['meta_query'] ) );
check( 'no day, or no status: nothing asked', array() === Pickup::orders_on( '', array( 'processing' ) ) && array() === Pickup::orders_on( '2026-12-07', array() ) && 1 === count( $GLOBALS['fh_asked'] ) );

echo "\nWith the Batch Manager's own functions (10.39)\n";
if ( ! function_exists( 'fishotel_is_pickup_order' ) ) { // Declared here, not hoisted: the checks above ran without them.
	function fishotel_is_pickup_order( $order ) {
		return is_object( $order ) && 'yes' === ( $order->meta['batch_says'] ?? '' );
	}
	function fishotel_pickup_date( $order ) {
		return is_object( $order ) ? (string) ( $order->meta['batch_day'] ?? '' ) : '';
	}
}
check( 'Batch answers whether it is a pickup', Pickup::is_pickup( new Fh_Order( 20, array( 'batch_says' => 'yes' ) ) ) && ! Pickup::is_pickup( new Fh_Order( 21, array( '_fishotel_pickup' => '1' ) ) ) );
check( 'Batch answers the day — still only a real date', '2026-12-09' === Pickup::date( new Fh_Order( 22, array( 'batch_day' => '2026-12-09' ) ) ) && '' === Pickup::date( new Fh_Order( 23, array( 'batch_day' => 'soon' ) ) ) );

echo "\nRead only\n";
$code = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-pickup.php' );
check( 'nothing written, no SQL', 0 === preg_match( '/\$wpdb|update_option|update_post_meta|->update_meta_data|->delete_meta_data|->save\(/', $code ) );

echo "\n" . ( $fh_failures ? "$fh_failures of $fh_checks checks FAILED\n" : "All $fh_checks checks passed\n" );
exit( $fh_failures ? 1 : 0 );
