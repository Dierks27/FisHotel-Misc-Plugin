<?php
/**
 * Invoice line dates — the customer's OWN fish's quarantine days beside
 * each line of an invoice (Line_Dates, Line_Dates_Shop,
 * fishotel_cleanroom_order_dates() / fishotel_cleanroom_invoice_dates()).
 *
 * The case that broke theme 1.34.0 is here (5.): the customer's group A is
 * held whole and another, free group C of the same fish was released on
 * other days — the fish page's answer speaks of C, the invoice line must
 * speak of A.
 *
 * Runs on the in-memory store, a stand-in shop (fake-shop-orders.php) and
 * stand-ins for the Invoices section's two functions; "today" is 12-02-26
 * (America/Chicago). Every fish, name, id and date is invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/line-dates-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fake-shop-orders.php';
require_once __DIR__ . '/fake-wp-extra.php';
foreach ( array( 'class-line-dates.php', 'class-line-dates-shop.php' ) as $fh_file ) {
	if ( file_exists( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/' . $fh_file ) ) {
		require_once FISHOTEL_MISC_PATH . 'includes/sections/clean-room/' . $fh_file;
	}
}
require_once FISHOTEL_MISC_PATH . 'includes/sections/invoices/class-lines.php';

use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Public_Facts;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Reserve;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;
use FisHotel\Misc\Sections\Invoices\Lines;

const LD_MISSING = 'MISSING (not in this version)';
const LD_CLASS   = '\\FisHotel\\Misc\\Sections\\Clean_Room\\Line_Dates';
const LD_SHOP    = '\\FisHotel\\Misc\\Sections\\Clean_Room\\Line_Dates_Shop';

/* ---- stand-ins ------------------------------------------------------ */

/** ShipTracker's shipments: $GLOBALS['fh_shipments'][ order id ] = rows. */
class FST_Shipment {
	public static function get_by_order( $order_id ) {
		$GLOBALS['fh_ship_reads'][ (int) $order_id ] = ( $GLOBALS['fh_ship_reads'][ (int) $order_id ] ?? 0 ) + 1;
		return $GLOBALS['fh_shipments'][ (int) $order_id ] ?? array();
	}
}
$GLOBALS['fh_shipments']  = array();
$GLOBALS['fh_ship_reads'] = array();

/** WordPress's meta cache primer (counted): each call's post ids, sorted. */
$GLOBALS['fh_meta_cache'] = array();
function update_meta_cache( $type, $ids ) {
	$ids = array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
	sort( $ids );
	$GLOBALS['fh_meta_cache'][] = $ids;
	return array();
}

/** The Invoices section's functions (counted): what an order's invoices and an invoice's lines are. */
$GLOBALS['fh_invoices']       = array(); // order id => invoices.
$GLOBALS['fh_invoice_lines']  = array(); // product id => contract lines.
$GLOBALS['fh_invoice_asks']   = 0;
$GLOBALS['fh_invoices_on']    = true;
function fishotel_invoices_for_order( $order_id ) {
	$GLOBALS['fh_invoice_asks']++;
	return $GLOBALS['fh_invoices_on'] ? ( $GLOBALS['fh_invoices'][ (int) $order_id ] ?? array() ) : array();
}
function fishotel_invoices_lines_for_product( $product_id ) {
	$GLOBALS['fh_invoice_asks']++;
	return $GLOBALS['fh_invoices_on'] ? ( $GLOBALS['fh_invoice_lines'][ (int) $product_id ] ?? array() ) : array();
}
function fishotel_invoices_is_adjustment( $name ) {
	return 'adjustment' === strtolower( trim( (string) $name ) );
}

/** The store, behind a door that counts every call made through it. */
class Fh_Counting_Store {
	public $store;
	public $calls = array();
	public function __construct( $store ) {
		$this->store = $store;
	}
	public function __call( $name, $args ) {
		$this->calls[] = array( $name, $args );
		return call_user_func_array( array( $this->store, $name ), $args );
	}
	public function names() {
		return array_column( $this->calls, 0 );
	}
}

/** A $wpdb that counts (and refuses) every call. */
class Fh_Counting_Db {
	public $prefix = 'wp_';
	public $calls  = 0;
	public function __call( $name, $args ) {
		$this->calls++;
		throw new RuntimeException( 'query: ' . $name );
	}
}

/* ---- the calls, as each version has them ------------------------------ */

function ld( $method, ...$args ) {
	return class_exists( LD_CLASS ) && method_exists( LD_CLASS, $method ) ? call_user_func_array( array( LD_CLASS, $method ), $args ) : LD_MISSING;
}

function ld_order( $order_id ) {
	return function_exists( 'fishotel_cleanroom_order_dates' ) ? fishotel_cleanroom_order_dates( $order_id ) : LD_MISSING;
}

function ld_invoice( $product_id ) {
	return function_exists( 'fishotel_cleanroom_invoice_dates' ) ? fishotel_cleanroom_invoice_dates( $product_id ) : LD_MISSING;
}

function ld_reset() {
	if ( class_exists( LD_SHOP ) ) {
		call_user_func( array( LD_SHOP, 'reset' ) );
	}
}

function ld_use_store( $store ) {
	if ( class_exists( LD_SHOP ) ) {
		$class          = LD_SHOP;
		$class::$store = $store;
	}
	ld_reset();
}

/** A line answer, as it must come out. */
function ld_answer( $name, $state, array $in, $expected = null, $released = null ) {
	return array(
		'name'             => $name,
		'state'            => $state,
		'checked_in'       => $in,
		'expected_release' => $expected,
		'released_on'      => $released,
	);
}

/** One group's answer, as group() gives it. */
function ld_one( $state, $checkin, $expected = null, $released = null ) {
	return array(
		'state'    => $state,
		'checkin'  => $checkin,
		'expected' => $expected,
		'released' => $released,
	);
}

/* ---- today, the switch, the tanks ------------------------------------- */

$GLOBALS['fh_now'] = '2026-12-02 12:00:00';
$today             = '2026-12-02';
update_option( Clean_Room::OPTION_KEY, array_merge( Settings::DEFAULTS, array( 'public_dates' => true ) ) );
$settings = Settings::get();

$booted = new ReflectionProperty( Clean_Room::class, 'booted' );
$booted->setAccessible( true );
$booted->setValue( null, true );

$fake  = new Fake_Store( array( 801 => 'Walk Blue Tang', 802 => 'Walk Firefish' ) );
$store = new Fh_Counting_Store( $fake );
ld_use_store( $store );

/**
 * A group checked in on $in into a QT tank, moved into a clean tank on
 * $moved (null: still in QT), with its own sale date $sale (null: none).
 * Marker strings in every private field.
 */
function ld_group( $fake, $product_id, $species, $qty, $in, $moved, $sale, $spa = 521, $clean = 121 ) {
	global $today, $settings;
	$spa_t   = $fake->tank_by_number( $spa );
	$clean_t = $fake->tank_by_number( $clean );
	$id      = $fake->create_stay(
		array(
			'product_id'  => $product_id,
			'species'     => $species,
			'tank_id'     => $spa_t['id'],
			'supplier'    => 'MARKER-SUPPLIER',
			'order_ref'   => 'MARKER-REF-77',
			'notes'       => 'MARKER-NOTE',
			'landed_cost' => 41.37,
		)
	);
	$fake->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => $spa_t['id'], 'event_at' => Store::site_noon_utc( $in ) ), $today, $settings );
	if ( null !== $moved ) {
		$fake->record_event( $id, array( 'type' => 'move', 'from_tank_id' => $spa_t['id'], 'to_tank_id' => $clean_t['id'], 'event_at' => Store::site_noon_utc( $moved ) ), $today, $settings );
	}
	if ( null !== $sale ) {
		$fake->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $sale, 'event_at' => Store::site_noon_utc( $in ) ), $today, $settings );
	}
	return $id;
}

$blue = new Fh_Shop_Product( 801, 'Walk Blue Tang', array( 'quarantined-fish' ) );
$fire = new Fh_Shop_Product( 802, 'Walk Firefish', array( 'quarantined-fish' ) );

$a = ld_group( $fake, 801, 'Walk Blue Tang', 2, '2026-10-30', '2026-11-14', '2026-11-27' );           // Released 11-27.
$b = ld_group( $fake, 802, 'Walk Firefish', 4, '2026-11-07', null, '2026-12-05', 522 );               // In a QT tank, sale 12-05.
$c = ld_group( $fake, 801, 'Walk Blue Tang', 3, '2026-10-20', '2026-11-03', '2026-11-17', 521, 221 ); // The decoy: free, released 11-17.
$d = ld_group( $fake, 802, 'Walk Firefish', 2, '2026-11-10', null, null, 523 );                       // In a QT tank, no sale date.

/* ====================================================================== */
echo "1. One group (group())\n";

$ctx = static function ( array $more = array() ) use ( $today ) {
	return array_merge(
		array(
			'today'      => $today,
			'days'       => 28,
			'clean'      => true,
			'stayed'     => true,
			'relaid'     => false,
			'cs'         => false,
			'moment_day' => '',
			'window_end' => '2026-12-16',
			'left'       => false,
			'sold_day'   => '',
		),
		$more
	);
};
$g = static function ( array $more = array() ) {
	return array_merge(
		array(
			'status'               => 'cleared',
			'checkin_date'         => '2026-10-30',
			'cleared_date'         => '2026-11-14',
			'sale_ready_date'      => '2026-11-27',
			'sale_ready_suggested' => '2026-11-27',
			'qty_live'             => 2,
		),
		$more
	);
};
check_same( 'R (moved into clean water, stayed, sale date come, 28 days): released on the sale date', ld_one( 'released', '2026-10-30', null, '2026-11-27' ), ld( 'group', $g(), $ctx() ) );
check_same( 'O (a Coming Soon fish in observation): in quarantine, expected the moment\'s day', ld_one( 'in_quarantine', '2026-10-30', '2026-12-10' ), ld( 'group', $g( array( 'sale_ready_date' => null, 'sale_ready_suggested' => '2026-11-27' ) ), $ctx( array( 'cs' => true, 'moment_day' => '2026-12-10' ) ) ) );
$qt = array(
	'status'          => 'in_qt',
	'checkin_date'    => '2026-11-07',
	'cleared_date'    => null,
	'sale_ready_date' => '2026-12-05',
	'sale_ready_suggested' => '2026-12-05',
);
check_same( 'Q (in a QT tank) with a sale date: in quarantine, expected the sale date', ld_one( 'in_quarantine', '2026-11-07', '2026-12-05' ), ld( 'group', $g( $qt ), $ctx( array( 'clean' => false, 'stayed' => false ) ) ) );
check_same( 'Q without a sale date: expected check-in + 28 days (the suggestion)', ld_one( 'in_quarantine', '2026-11-10', '2026-12-08' ), ld( 'group', $g( array_merge( $qt, array( 'checkin_date' => '2026-11-10', 'sale_ready_date' => null, 'sale_ready_suggested' => '2026-12-08' ) ) ), $ctx( array( 'clean' => false ) ) ) );
check_same( 'Q with a sale date short of 28 days: no expected day', ld_one( 'in_quarantine', '2026-11-07', null ), ld( 'group', $g( array_merge( $qt, array( 'sale_ready_date' => '2026-12-04' ) ) ), $ctx( array( 'clean' => false ) ) ) );
check_same( 'Q with the sale date already past (still in a QT tank): no expected day', ld_one( 'in_quarantine', '2026-10-01', null ), ld( 'group', $g( array_merge( $qt, array( 'checkin_date' => '2026-10-01', 'sale_ready_date' => '2026-11-30' ) ) ), $ctx( array( 'clean' => false ) ) ) );
check_same( 'P (clean water, sale date ahead): in quarantine, expected the sale date', ld_one( 'in_quarantine', '2026-11-07', '2026-12-05' ), ld( 'group', $g( array( 'checkin_date' => '2026-11-07', 'cleared_date' => '2026-11-21', 'sale_ready_date' => '2026-12-05' ) ), $ctx() ) );
check_same( 'X (went back into a QT tank after it was cleared): checked in only', ld_one( 'checked_in', '2026-10-30' ), ld( 'group', $g(), $ctx( array( 'stayed' => false ) ) ) );
check_same( 'X (a sale date fewer than 28 days after check-in): checked in only', ld_one( 'checked_in', '2026-10-30' ), ld( 'group', $g( array( 'sale_ready_date' => '2026-11-20' ) ), $ctx() ) );
check_same( 'X (no sale date, past 28 days): checked in only', ld_one( 'checked_in', '2026-10-30' ), ld( 'group', $g( array( 'sale_ready_date' => null ) ), $ctx() ) );
check_same( 'check-in not known: nothing', null, ld( 'group', $g( array( 'checkin_date' => '' ) ), $ctx() ) );
check_same( 'the group closed (the fish died), the line not gone: nothing', null, ld( 'group', $g( array( 'status' => 'closed', 'qty_live' => 0 ) ), $ctx() ) );
check_same( 'no fish alive, not closed (records wrong): nothing', null, ld( 'group', $g( array( 'qty_live' => 0 ) ), $ctx() ) );
check_same( 'left, its fish came out on or after the sale date: released (history), even from a closed group', ld_one( 'released', '2026-10-30', null, '2026-11-27' ), ld( 'group', $g( array( 'status' => 'closed', 'qty_live' => 0 ) ), $ctx( array( 'left' => true, 'sold_day' => '2026-11-28' ) ) ) );
check_same( 'left before the sale date: checked in only', ld_one( 'checked_in', '2026-10-30' ), ld( 'group', $g(), $ctx( array( 'left' => true, 'sold_day' => '2026-11-26' ) ) ) );
check_same( 'left, no event yet: the live rule (A in clean water since 11-14, sale 11-27 come): released', ld_one( 'released', '2026-10-30', null, '2026-11-27' ), ld( 'group', $g(), $ctx( array( 'left' => true, 'sold_day' => '' ) ) ) );
check_same( 'left from a QT tank before its sale date: checked in only (never "expected")', ld_one( 'checked_in', '2026-11-07' ), ld( 'group', $g( $qt ), $ctx( array( 'clean' => false, 'left' => true, 'sold_day' => '2026-11-30' ) ) ) );
// Review finding 2: a shipped fish is never "released" unless it was cleared before it went.
check_same( 'left, sold after the sale date, but never cleared (still in a QT tank): checked in only', ld_one( 'checked_in', '2026-11-07' ), ld( 'group', $g( array_merge( $qt, array( 'sale_ready_date' => '2026-12-01' ) ) ), $ctx( array( 'clean' => false, 'stayed' => false, 'left' => true, 'sold_day' => '2026-12-02' ) ) ) );
check_same( 'left, cleared only after its fish went out: checked in only', ld_one( 'checked_in', '2026-10-30' ), ld( 'group', $g( array( 'cleared_date' => '2026-11-29' ) ), $ctx( array( 'left' => true, 'sold_day' => '2026-11-28' ) ) ) );
check_same( 'left, a sale date before the group was cleared: checked in only', ld_one( 'checked_in', '2026-10-01' ), ld( 'group', $g( array( 'checkin_date' => '2026-10-01', 'cleared_date' => '2026-11-14', 'sale_ready_date' => '2026-11-10' ) ), $ctx( array( 'left' => true, 'sold_day' => '2026-11-28' ) ) ) );
check_same( 'left, no event yet, still in a QT tank with its sale date past: checked in only (never today\'s guess)', ld_one( 'checked_in', '2026-10-25' ), ld( 'group', $g( array_merge( $qt, array( 'checkin_date' => '2026-10-25', 'sale_ready_date' => '2026-11-30' ) ) ), $ctx( array( 'clean' => false, 'stayed' => false, 'left' => true, 'sold_day' => '' ) ) ) );
check_same( 'left, no event yet, its ship day (delivery 12-01 → 11-30) before the sale date 12-01: checked in only', ld_one( 'checked_in', '2026-10-30' ), ld( 'group', $g( array( 'sale_ready_date' => '2026-12-01' ) ), $ctx( array( 'left' => true, 'sold_day' => '', 'delivery' => '2026-12-01' ) ) ) );
check_same( '… the same with no delivery date: the live rule on today (released 12-01)', ld_one( 'released', '2026-10-30', null, '2026-12-01' ), ld( 'group', $g( array( 'sale_ready_date' => '2026-12-01' ) ), $ctx( array( 'left' => true, 'sold_day' => '' ) ) ) );
check_same( 'left, no event yet, its group closed (the fish died): nothing (review finding 3)', null, ld( 'group', $g( array( 'status' => 'closed', 'qty_live' => 0 ) ), $ctx( array( 'left' => true, 'sold_day' => '' ) ) ) );

/* ====================================================================== */
echo "2. A line's groups (groups())\n";

check_same( 'the reservation places every fish: those groups', array( 7 => 2, 9 => 1 ), ld( 'groups', array( 'qty' => 3, 'held' => array( 7 => 2, 9 => 1 ), 'link' => array( 'stay_id' => 0 ) ) ) );
check_same( 'the reservation differs from the Invoices link: the reservation wins', array( 9 => 2 ), ld( 'groups', array( 'qty' => 2, 'held' => array( 9 => 2 ), 'link' => array( 'stay_id' => 7 ) ) ) );
check_same( 'some fish not placed yet, an Invoices link: the link', array( 7 => 3 ), ld( 'groups', array( 'qty' => 3, 'held' => array( 9 => 2 ), 'link' => array( 'stay_id' => 7 ) ) ) );
check_same( 'some fish not placed, no link: nothing (never the earliest free group)', array(), ld( 'groups', array( 'qty' => 3, 'held' => array( 9 => 2 ), 'link' => array( 'stay_id' => 0 ) ) ) );
check_same( 'nothing placed, no link: nothing', array(), ld( 'groups', array( 'qty' => 1, 'held' => array(), 'link' => array() ) ) );
check_same( 'refunded to nothing: nothing', array(), ld( 'groups', array( 'qty' => 0, 'held' => array( 7 => 2 ), 'link' => array( 'stay_id' => 7 ) ) ) );
check_same( 'a refund cuts a two-group reservation from the end', array( 7 => 2 ), ld( 'groups', array( 'qty' => 2, 'held' => array( 7 => 2, 9 => 1 ), 'link' => array() ) ) );

/* ====================================================================== */
echo "3. One line over its groups (combine())\n";

check_same( 'one group', array( 'state' => 'in_quarantine', 'checked_in' => array( '2026-11-07' ), 'expected_release' => '2026-12-05', 'released_on' => null ), ld( 'combine', array( ld_one( 'in_quarantine', '2026-11-07', '2026-12-05' ) ) ) );
check_same( 'two groups checked in the same day: one day', array( 'state' => 'released', 'checked_in' => array( '2026-10-30' ), 'expected_release' => null, 'released_on' => '2026-11-27' ), ld( 'combine', array( ld_one( 'released', '2026-10-30', null, '2026-11-27' ), ld_one( 'released', '2026-10-30', null, '2026-11-27' ) ) ) );
check_same( 'released + released on different days: the latest, both check-ins oldest first', array( 'state' => 'released', 'checked_in' => array( '2026-10-20', '2026-10-30' ), 'expected_release' => null, 'released_on' => '2026-11-27' ), ld( 'combine', array( ld_one( 'released', '2026-10-30', null, '2026-11-27' ), ld_one( 'released', '2026-10-20', null, '2026-11-17' ) ) ) );
check_same( 'released + in quarantine: in quarantine, expected the latest day', array( 'state' => 'in_quarantine', 'checked_in' => array( '2026-10-30', '2026-11-07' ), 'expected_release' => '2026-12-05', 'released_on' => null ), ld( 'combine', array( ld_one( 'released', '2026-10-30', null, '2026-11-27' ), ld_one( 'in_quarantine', '2026-11-07', '2026-12-05' ) ) ) );
check_same( 'in quarantine + checked in only: checked in', array( 'state' => 'checked_in', 'checked_in' => array( '2026-10-30', '2026-11-07' ), 'expected_release' => null, 'released_on' => null ), ld( 'combine', array( ld_one( 'in_quarantine', '2026-11-07', '2026-12-05' ), ld_one( 'checked_in', '2026-10-30' ) ) ) );
check_same( 'in quarantine with a day + in quarantine with none: no expected day for the line', array( 'state' => 'in_quarantine', 'checked_in' => array( '2026-11-07', '2026-11-10' ), 'expected_release' => null, 'released_on' => null ), ld( 'combine', array( ld_one( 'in_quarantine', '2026-11-07', '2026-12-05' ), ld_one( 'in_quarantine', '2026-11-10' ) ) ) );
check_same( 'released + in quarantine with none: no expected day either', null, ( $x = ld( 'combine', array( ld_one( 'released', '2026-10-30', null, '2026-11-27' ), ld_one( 'in_quarantine', '2026-11-10' ) ) ) ) && is_array( $x ) ? $x['expected_release'] : 'not an answer' );
check_same( 'any group with nothing: nothing for the line', null, ld( 'combine', array( ld_one( 'released', '2026-10-30', null, '2026-11-27' ), null ) ) );
check_same( 'no group at all: nothing', null, ld( 'combine', array() ) );
check_same( 'answer(): exactly the five keys, in order', array( 'name', 'state', 'checked_in', 'expected_release', 'released_on' ), is_array( $x = ld( 'answer', 'Walk Firefish', ld( 'combine', array( ld_one( 'in_quarantine', '2026-11-07', '2026-12-05' ) ) ) ) ) ? array_keys( $x ) : $x );
check_same( 'answer(): the name as the theme reads it (entities decoded, spaces folded)', 'Walk <Tiny> Goby & Co', is_array( $x = ld( 'answer', ' Walk &lt;Tiny&gt;  Goby &amp; Co ', array( 'state' => 'checked_in', 'checked_in' => array( '2026-11-07' ) ) ) ) ? $x['name'] : $x );
check_same( 'answer(): no name, no answer', null, ld( 'answer', '', array( 'state' => 'checked_in', 'checked_in' => array( '2026-11-07' ) ) ) );

/* ====================================================================== */
echo "4. The order's lines, keyed\n";

$o1 = fh_shop_order( new WC_Order( 3001, 'processing', array(), time() - 3600 ) );
$i1 = $o1->add_item( 'Walk Blue Tang', 1, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $a => 1 ) ) ) );
$i2 = $o1->add_item( 'Walk Firefish', 2, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $b => 2 ) ) ) );
$i3 = $o1->add_item( 'Walk Blue Tang', 1, $blue, array( Reserve::META => json_encode( array( $c => 1 ) ) ) ); // A shop line.
$i4 = $o1->add_item( 'Adjustment', 1, null, array( '_fh_invoice_fish' => '1' ) );
$i5 = $o1->add_item(
	'Invoice for maria',
	1,
	null,
	array(
		'_fh_invoice_lines' => json_encode(
			array(
				array( 'name' => 'Credit: lost Walk Goby', 'qty' => 1, 'price' => -20, 'kind' => 'credit' ),
				array( 'name' => 'Walk Firefish', 'qty' => 1, 'price' => 30, 'kind' => 'fish' ),
				array( 'name' => 'Thank you', 'qty' => 1, 'price' => null, 'kind' => 'note' ),
			)
		),
		Reserve::META . '_1' => json_encode( array( $d => 1 ) ),
	)
);
$i6 = $o1->add_item( 'Walk Firefish Large', 1, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $b => 1 ) ) ) );
$i7 = $o1->add_item( 'Walk Blue Tang', 1, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $a => 1 ) ) ) );

$k1 = (string) $i1->get_id();
$k2 = (string) $i2->get_id();
$k5 = $i5->get_id() . ':1';
$k6 = (string) $i6->get_id();
$k7 = (string) $i7->get_id();

$store->calls = array();
$dates        = ld_order( 3001 );
check_same( 'the keys: each invoice fish line, the kept-whole invoice\'s fish as "<item>:1" (a credit before it)', array( $k1, $k2, $k5, $k6, $k7 ), is_array( $dates ) ? array_map( 'strval', array_keys( $dates ) ) : $dates );
check_same( 'a fish line held in group A: checked in 10-30-26, released 11-27-26', ld_answer( 'Walk Blue Tang', 'released', array( '2026-10-30' ), null, '2026-11-27' ), $dates[ $k1 ] ?? $dates );
check_same( 'a fish still in a QT tank (group B): expected release 12-05-26', ld_answer( 'Walk Firefish', 'in_quarantine', array( '2026-11-07' ), '2026-12-05' ), $dates[ $k2 ] ?? $dates );
check_same( 'the kept-whole invoice\'s fish (group D, no sale date): expected check-in + 28 days', ld_answer( 'Walk Firefish', 'in_quarantine', array( '2026-11-10' ), '2026-12-08' ), $dates[ $k5 ] ?? $dates );
check( 'the shop line and the Adjustment are not keyed', is_array( $dates ) && ! isset( $dates[ (string) $i3->get_id() ] ) && ! isset( $dates[ (string) $i4->get_id() ] ) );
check_same( 'five lines over three groups: the groups read in ONE stays_by_ids() call', 1, count( array_keys( $store->names(), 'stays_by_ids', true ) ) );
$asked = array();
foreach ( $store->calls as $call ) {
	if ( 'stays_by_ids' === $call[0] ) {
		$asked = $call[1][0];
		sort( $asked );
	}
}
check_same( '… for exactly the three groups (never the decoy)', array( $a, $b, $d ), $asked );
check_same( 'no line left: the sold events are not read', 0, count( array_keys( $store->names(), 'order_events', true ) ) );
check( 'the store calls of one order: a handful, whatever the lines', count( $store->calls ) <= 4, json_encode( $store->names() ) );
$store->calls             = array();
$GLOBALS['fh_shop_loads'] = 0;
$GLOBALS['fh_invoice_asks'] = 0;
$again                    = ld_order( 3001 );
check_same( 'asked again in the same request: the same answer, no read at all', array( $dates, array(), 0, 0 ), array( $again, $store->names(), $GLOBALS['fh_shop_loads'], $GLOBALS['fh_invoice_asks'] ) );
$bad = array();
foreach ( is_array( $dates ) ? $dates : array() as $answer ) {
	if ( array( 'name', 'state', 'checked_in', 'expected_release', 'released_on' ) !== array_keys( $answer ) ) {
		$bad[] = 'keys';
	}
}
$text = json_encode( $dates );
foreach ( array( 'MARKER', '41.37', 'stay', 'tank', 'qty', 'supplier', 'batch', '"121"', '"521"', 'Spa', 'Clean Room', 'maria' ) as $needle ) {
	if ( false !== stripos( (string) $text, $needle ) ) {
		$bad[] = $needle;
	}
}
check_same( 'every answer has exactly the allowed keys, and nothing private is in them', array(), $bad );

/* ====================================================================== */
echo "5. The case that broke 1.34.0: the customer's group held whole, a free group of the same fish released on other days\n";

$o10 = fh_shop_order( new WC_Order( 3010, 'processing', array(), time() - 3600 ) );
$i10 = $o10->add_item( 'Walk Blue Tang', 2, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $a => 2 ) ) ) );
$tz      = new DateTimeZone( 'America/Chicago' );
$hydrate = array();
foreach ( array( $a, $c ) as $id ) {
	$hydrate[] = $fake->stay( $id, $today, $settings );
}
$moves = array();
foreach ( $fake->move_events( array( $a, $c ) ) as $event ) {
	$moves[ $event['stay_id'] ][] = $event;
}
$public = Public_Facts::build(
	array(
		'today'     => $today,
		'now'       => time(),
		'tz'        => $tz,
		'stays'     => $hydrate,
		'clean_ids' => array( $a, $c ),
		'moves'     => $moves,
		'areas'     => $fake->tank_areas(),
		'counts'    => array( $a => array( 'qty' => 2 ) ),
		'reserve'   => true,
		'stock'     => array( 'all' => 3 ),
		'days'      => 28,
	)
);
check_same( 'the fish page\'s answer (what 1.34.0 printed): group C\'s days', array( '2026-10-20', '2026-11-17' ), array( $public['facts']['all']['checkin_from'], $public['facts']['all']['release_to'] ) );
ld_reset();
$line = ld_order( 3010 );
check_same( 'the invoice line: group A\'s own days, never C\'s', ld_answer( 'Walk Blue Tang', 'released', array( '2026-10-30' ), null, '2026-11-27' ), $line[ (string) $i10->get_id() ] ?? $line );

/* ====================================================================== */
echo "6. Before it is placed, the Invoices link; part placed, nothing\n";

$o20 = fh_shop_order( new WC_Order( 3020, 'pending', array(), time() - 600 ) );
$i20 = $o20->add_item( 'Walk Firefish', 2, null, array( '_fh_invoice_fish' => '1' ) );
$GLOBALS['fh_invoices'][3020] = array(
	array(
		'id'         => 41,
		'product_id' => 900,
		'lines'      => array(
			array( 'id' => 12, 'kind' => 'fish', 'name' => 'Walk Firefish', 'qty' => 2, 'stay_id' => $b ),
		),
	),
);
ld_reset();
$line = ld_order( 3020 );
check_same( 'pending payment, not reserved: the group the invoice was built from (B)', ld_answer( 'Walk Firefish', 'in_quarantine', array( '2026-11-07' ), '2026-12-05' ), $line[ (string) $i20->get_id() ] ?? $line );
$i20->set_meta( Reserve::META, json_encode( array( $d => 2 ) ) );
ld_reset();
$line = ld_order( 3020 );
check_same( 'reserved in another group by the owner (D): the reservation wins', ld_answer( 'Walk Firefish', 'in_quarantine', array( '2026-11-10' ), '2026-12-08' ), $line[ (string) $i20->get_id() ] ?? $line );
$o21 = fh_shop_order( new WC_Order( 3021, 'processing', array(), time() - 600 ) );
$i21 = $o21->add_item( 'Walk Firefish', 2, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $b => 1 ) ) ) );
ld_reset();
check_same( 'one of two placed and no link (a hand-made invoice): nothing for the line', array(), ld_order( 3021 ) );
$o22 = fh_shop_order( new WC_Order( 3022, 'processing', array(), time() - 600 ) );
$i22 = $o22->add_item( 'Walk Firefish', 2, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $b => 2 ) ) ), 2 );
ld_reset();
check_same( 'refunded to nothing: nothing for the line', array(), ld_order( 3022 ) );
$o23 = fh_shop_order( new WC_Order( 3023, 'processing', array(), time() - 600 ) );
$e   = ld_group( $fake, 802, 'Walk Firefish', 1, '2026-11-01', null, '2026-12-01', 524 );
$i23 = $o23->add_item( 'Walk Firefish', 1, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $e => 1 ) ) ) );
$fake->record_event( $e, array( 'type' => 'loss', 'qty' => 1, 'event_at' => Store::site_noon_utc( '2026-11-20' ) ), $today, $settings );
ld_reset();
check_same( 'its fish died before it left (the group closed): nothing for the line', array(), ld_order( 3023 ) );

/* ====================================================================== */
echo "7. Orders that get nothing\n";

foreach ( array( 'cancelled', 'refunded', 'failed', 'checkout-draft' ) as $status ) {
	$o1->set_status( $status );
	ld_reset();
	check_same( "an order $status: nothing", array(), ld_order( 3001 ) );
}
$o1->set_status( 'processing' );
$o60 = fh_shop_order( new WC_Order( 3060, 'fulfillment', array( '_fishotel_is_fulfillment' => '1' ), time() - 600 ) );
$o60->add_item( 'Walk Blue Tang', 1, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $a => 1 ) ) ) );
ld_reset();
$store->calls = array();
check_same( 'a combined box (its lines are copies): nothing, and no group read', array( array(), array() ), array( ld_order( 3060 ), $store->names() ) );
ld_reset();
check_same( 'no such order: nothing', array(), ld_order( 9999 ) );

/* ====================================================================== */
echo "8. A line that has left: what was true when it left\n";

$o30 = fh_shop_order( new WC_Order( 3030, 'completed', array(), time() - 86400 * 10 ) );
$i30 = $o30->add_item( 'Walk Blue Tang', 1, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $c => 1 ) ) ) );
$i31 = $o30->add_item( 'Walk Firefish', 1, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $b => 1 ) ) ) );
$fake->record_event( $c, array( 'type' => 'sold', 'qty' => 1, 'note' => Reserve::note( 3030, 'i:' . $i30->get_id() ), 'event_at' => Store::site_noon_utc( '2026-11-20' ) ), $today, $settings );
$fake->record_event( $b, array( 'type' => 'sold', 'qty' => 1, 'note' => Reserve::note( 3030, 'i:' . $i31->get_id() ), 'event_at' => Store::site_noon_utc( '2026-11-25' ) ), $today, $settings );
ld_reset();
$store->calls = array();
$line         = ld_order( 3030 );
check_same( 'shipped 11-20-26 out of a group released 11-17-26: released 11-17-26', ld_answer( 'Walk Blue Tang', 'released', array( '2026-10-20' ), null, '2026-11-17' ), $line[ (string) $i30->get_id() ] ?? $line );
check_same( 'shipped 11-25-26 out of a QT group (sale 12-05-26): checked in only, never "expected"', ld_answer( 'Walk Firefish', 'checked_in', array( '2026-11-07' ) ), $line[ (string) $i31->get_id() ] ?? $line );
check_same( 'a line left: the sold events read once', 1, count( array_keys( $store->names(), 'order_events', true ) ) );
$o31 = fh_shop_order( new WC_Order( 3031, 'shipped', array(), time() - 86400 ) );
$i32 = $o31->add_item( 'Walk Blue Tang', 1, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $a => 1 ) ) ) );
ld_reset();
$line = ld_order( 3031 );
check_same( 'shipped, its event not written yet: the live rule (A released 11-27-26)', ld_answer( 'Walk Blue Tang', 'released', array( '2026-10-30' ), null, '2026-11-27' ), $line[ (string) $i32->get_id() ] ?? $line );

/* ====================================================================== */
echo "9. Changes show on the next page view\n";

$i1->set_meta( Reserve::META, json_encode( array( $c => 1 ) ) );
ld_reset();
$dates = ld_order( 3001 );
check_same( 'the Blue Tang swapped to group C on the Board: C\'s days', ld_answer( 'Walk Blue Tang', 'released', array( '2026-10-20' ), null, '2026-11-17' ), $dates[ $k1 ] ?? $dates );
$fake->record_event( $b, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . '2026-12-08', 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
ld_reset();
$dates = ld_order( 3001 );
check_same( 'group B\'s sale date edited to 12-08-26: the new expected day', '2026-12-08', $dates[ $k2 ]['expected_release'] ?? $dates );
$fake->record_event( $b, array( 'type' => 'move', 'from_tank_id' => $fake->tank_by_number( 522 )['id'], 'to_tank_id' => $fake->tank_by_number( 122 )['id'], 'event_at' => Store::site_noon_utc( '2026-11-22' ) ), $today, $settings );
ld_reset();
$dates = ld_order( 3001 );
check_same( 'B moved into clean water, its sale date still ahead: still in quarantine, expected 12-08-26', ld_answer( 'Walk Firefish', 'in_quarantine', array( '2026-11-07' ), '2026-12-08' ), $dates[ $k2 ] ?? $dates );
$GLOBALS['fh_now'] = '2026-12-09 12:00:00';
ld_reset();
$dates = ld_order( 3001 );
check_same( '12-09-26: released 12-08-26', ld_answer( 'Walk Firefish', 'released', array( '2026-11-07' ), null, '2026-12-08' ), $dates[ $k2 ] ?? $dates );
check_same( '… and the line over B with the Blue Tang line\'s A unchanged', ld_answer( 'Walk Blue Tang', 'released', array( '2026-10-30' ), null, '2026-11-27' ), $dates[ $k7 ] ?? $dates );
$GLOBALS['fh_now'] = '2026-12-02 12:00:00';
$o1->refund_item( $i6->get_id(), 1 );
ld_reset();
$dates = ld_order( 3001 );
check( 'a line refunded to nothing: its dates go', is_array( $dates ) && ! isset( $dates[ $k6 ] ) && isset( $dates[ $k7 ] ) );

/* ====================================================================== */
echo "10. An invoice's own page (fishotel_cleanroom_invoice_dates())\n";

$built = array(
	array( 'id' => 21, 'kind' => 'fish', 'name' => 'Walk Blue Tang', 'qty' => 1, 'unit_price' => 80, 'stay_id' => $a ),
	array( 'id' => 22, 'kind' => 'credit', 'name' => 'lost Walk Goby', 'qty' => 1, 'unit_price' => -20, 'stay_id' => null ),
	array( 'id' => 23, 'kind' => 'fish', 'name' => 'Walk <Tiny> Goby & Co', 'qty' => 2, 'unit_price' => 30, 'stay_id' => $d ),
	array( 'id' => 24, 'kind' => 'note', 'name' => 'Ships Tuesday', 'qty' => 1, 'unit_price' => null, 'stay_id' => null ),
	array( 'id' => 25, 'kind' => 'fish', 'name' => 'Walk Typed Fish', 'qty' => 1, 'unit_price' => 10, 'stay_id' => null ),
	array( 'id' => 26, 'kind' => 'discount', 'name' => 'Adjustment', 'qty' => 1, 'unit_price' => 5, 'stay_id' => null ),
);
$contract = array();
foreach ( $built as $line ) {
	$contract[] = array_merge( $line, array( 'name' => Lines::public_name( $line ), 'invoice_id' => 41 ) );
}
$GLOBALS['fh_invoice_lines'][900]           = $contract;
$GLOBALS['fh_meta'][900]['_fh_invoice_lines'] = Lines::theme_json( $built ); // As the Invoices section writes it.
ld_reset();
$inv = ld_invoice( 900 );
check_same( 'keyed by the row\'s place in the JSON: the two fish built from a group', array( 0, 2 ), is_array( $inv ) ? array_keys( $inv ) : $inv );
check_same( 'row 0: group A\'s days', ld_answer( 'Walk Blue Tang', 'released', array( '2026-10-30' ), null, '2026-11-27' ), $inv[0] ?? $inv );
check_same( 'row 2: group D, the name read back exactly as typed', ld_answer( 'Walk <Tiny> Goby & Co', 'in_quarantine', array( '2026-11-10' ), '2026-12-08' ), $inv[2] ?? $inv );
$renamed                      = $contract;
$renamed[0]['name']           = 'Walk Blue Tang (renamed)';
$GLOBALS['fh_invoice_lines'][900] = $renamed;
ld_reset();
$inv = ld_invoice( 900 );
check( 'a line whose name is not the JSON row\'s: no entry for it', is_array( $inv ) && ! isset( $inv[0] ) && isset( $inv[2] ) );
$GLOBALS['fh_invoice_lines'][900] = array_slice( $contract, 0, 5 );
ld_reset();
check_same( 'the JSON not written from these lines (one line fewer): nothing', array(), ld_invoice( 900 ) );
$GLOBALS['fh_invoice_lines'][900] = $contract;
$GLOBALS['fh_invoice_lines'][901] = array(
	array( 'id' => 0, 'kind' => 'fish', 'name' => 'Walk Blue Tang', 'qty' => 1, 'stay_id' => null, 'source' => 'hand' ),
);
$GLOBALS['fh_meta'][901]['_fh_invoice_lines'] = json_encode( array( array( 'name' => 'Walk Blue Tang', 'qty' => 1, 'price' => 80, 'kind' => 'fish' ) ) );
ld_reset();
check_same( 'an invoice made by hand: nothing (no group is named)', array(), ld_invoice( 901 ) );
$GLOBALS['fh_invoices_on'] = false;
ld_reset();
check_same( 'the Invoices section switched off: nothing', array(), ld_invoice( 900 ) );
$GLOBALS['fh_invoices_on'] = true;
ld_reset();
check_same( 'not an invoice: nothing', array(), ld_invoice( 801 ) );

/* ====================================================================== */
echo "10b. A bought invoice's own page answers from its order (review finding 1)\n";

$GLOBALS['fh_invoice_lines'][902] = array(
	array( 'id' => 31, 'kind' => 'fish', 'name' => 'Walk Blue Tang', 'qty' => 1, 'stay_id' => $a, 'invoice_id' => 42 ),
	array( 'id' => 32, 'kind' => 'credit', 'name' => 'Credit: lost Walk Goby', 'qty' => 1, 'stay_id' => null, 'invoice_id' => 42 ),
	array( 'id' => 33, 'kind' => 'fish', 'name' => 'Walk Firefish', 'qty' => 2, 'stay_id' => $b, 'invoice_id' => 42 ),
	array( 'id' => 34, 'kind' => 'note', 'name' => 'Ships Tuesday', 'qty' => 1, 'stay_id' => null, 'invoice_id' => 42 ),
);
$GLOBALS['fh_meta'][902]['_fh_invoice_lines'] = json_encode(
	array(
		array( 'name' => 'Walk Blue Tang', 'qty' => 1, 'price' => 80, 'kind' => 'fish' ),
		array( 'name' => 'Credit: lost Walk Goby', 'qty' => 1, 'price' => -20, 'kind' => 'credit' ),
		array( 'name' => 'Walk Firefish', 'qty' => 2, 'price' => 30, 'kind' => 'fish' ),
		array( 'name' => 'Ships Tuesday', 'qty' => 1, 'price' => null, 'kind' => 'note' ),
	)
);
ld_reset();
$inv = ld_invoice( 902 );
check_same( 'not bought yet: the groups the invoice was built from (A, B)', array( ld_answer( 'Walk Blue Tang', 'released', array( '2026-10-30' ), null, '2026-11-27' ), ld_answer( 'Walk Firefish', 'in_quarantine', array( '2026-11-07' ), '2026-12-08' ) ), array( $inv[0] ?? $inv, $inv[2] ?? $inv ) );

// Bought: the owner picked the Blue Tang into C and split the Firefish over B and D.
$o50  = fh_shop_order( new WC_Order( 3050, 'processing', array(), time() - 3600 ) );
$i50a = $o50->add_item( 'Walk Blue Tang', 1, null, array( '_fh_invoice_fish' => '1', '_fh_invoice_product_id' => 902, Reserve::META => json_encode( array( $c => 1 ) ) ) );
$i50b = $o50->add_item( 'Walk Firefish', 2, null, array( '_fh_invoice_fish' => '1', '_fh_invoice_product_id' => 902, Reserve::META => json_encode( array( $b => 1, $d => 1 ) ) ) );
$o50->add_item( 'Walk Blue Tang', 1, $blue, array( Reserve::META => json_encode( array( $a => 1 ) ) ) ); // A shop line, not this invoice.
$GLOBALS['fh_meta'][902]['_fh_invoice_order_id'] = 3050;
ld_reset();
$inv   = ld_invoice( 902 );
$order = ld_order( 3050 );
check_same( 'bought: row 0 is the order line\'s own group C, never the link\'s A', ld_answer( 'Walk Blue Tang', 'released', array( '2026-10-20' ), null, '2026-11-17' ), $inv[0] ?? $inv );
check_same( 'bought: row 2 is the order line over B and D (one line, both check-ins)', $order[ (string) $i50b->get_id() ] ?? 'order: none', $inv[2] ?? $inv );
check_same( '… the invoice page and the order say the same', array( $order[ (string) $i50a->get_id() ] ?? 'none', $order[ (string) $i50b->get_id() ] ?? 'none' ), array( $inv[0] ?? null, $inv[2] ?? null ) );
check_same( '… keyed by the JSON rows only', array( 0, 2 ), is_array( $inv ) ? array_keys( $inv ) : $inv );
$i50a->set_name( 'Walk Blue Tang (spare)' );
ld_reset();
$inv = ld_invoice( 902 );
check( 'an order line whose name is not the row\'s: no entry for that row', is_array( $inv ) && ! isset( $inv[0] ) && isset( $inv[2] ) );
$i50a->set_name( 'Walk Blue Tang' );
$o50->set_status( 'refunded' );
ld_reset();
check_same( 'its order refunded: nothing on the invoice page', array(), ld_invoice( 902 ) );
$o50->set_status( 'cancelled' );
ld_reset();
$inv = ld_invoice( 902 );
check_same( 'its order cancelled (the invoice is for sale again): the groups it was built from', array( 'Walk Blue Tang' => '2026-11-27', 'Walk Firefish' => '2026-12-08' ), is_array( $inv ) && isset( $inv[0], $inv[2] ) ? array( $inv[0]['name'] => $inv[0]['released_on'], $inv[2]['name'] => $inv[2]['expected_release'] ) : $inv );
$o50->set_status( 'processing' );
$o51 = fh_shop_order( new WC_Order( 3051, 'processing', array(), time() - 3600 ) );
$o51->add_item( 'Walk Blue Tang', 1, null, array( '_fh_invoice_fish' => '1', '_fh_invoice_product_id' => 902, Reserve::META => json_encode( array( $c => 1 ) ) ) );
$GLOBALS['fh_meta'][902]['_fh_invoice_order_id'] = 3051;
ld_reset();
check_same( 'the order has one fish line fewer than the invoice: nothing (never a guess)', array(), ld_invoice( 902 ) );

// Kept as one line, while the order waits for payment (the theme's "pending" mark).
unset( $GLOBALS['fh_meta'][902]['_fh_invoice_order_id'] );
$o52 = fh_shop_order( new WC_Order( 3052, 'pending', array(), time() - 600 ) );
$i52 = $o52->add_item(
	'Invoice for maria',
	1,
	null,
	array(
		'_fh_invoice_product_id' => 902,
		'_fh_invoice_lines'      => json_encode(
			array(
				array( 'name' => 'Walk Blue Tang', 'qty' => 1, 'price' => 80, 'kind' => 'fish' ),
				array( 'name' => 'Credit: lost Walk Goby', 'qty' => 1, 'price' => -20, 'kind' => 'credit' ),
				array( 'name' => 'Walk Firefish', 'qty' => 2, 'price' => 30, 'kind' => 'fish' ),
				array( 'name' => 'Ships Tuesday', 'qty' => 1, 'price' => null, 'kind' => 'note' ),
			)
		),
		Reserve::META . '_0'     => json_encode( array( $c => 1 ) ),
		Reserve::META . '_2'     => json_encode( array( $d => 2 ) ),
	)
);
$GLOBALS['fh_meta'][902]['_fh_invoice_pending_order_id'] = 3052;
ld_reset();
$inv = ld_invoice( 902 );
check_same( 'kept as one line, the order waiting for payment: rows 0 and 2 from the order (C, D)', array( '2026-10-20', '2026-11-10' ), array( $inv[0]['checked_in'][0] ?? null, $inv[2]['checked_in'][0] ?? null ) );
unset( $GLOBALS['fh_meta'][902]['_fh_invoice_pending_order_id'] );

// A hand-made invoice (no group named) once bought and placed: the order's days.
$o53 = fh_shop_order( new WC_Order( 3053, 'on-hold', array(), time() - 600 ) );
$o53->add_item( 'Walk Blue Tang', 1, null, array( '_fh_invoice_fish' => '1', '_fh_invoice_product_id' => 901, Reserve::META => json_encode( array( $a => 1 ) ) ) );
$GLOBALS['fh_meta'][901]['_fh_invoice_order_id'] = 3053;
ld_reset();
check_same( 'a hand-made invoice bought and placed: its row from the order', array( 0 => ld_answer( 'Walk Blue Tang', 'released', array( '2026-10-30' ), null, '2026-11-27' ) ), ld_invoice( 901 ) );
unset( $GLOBALS['fh_meta'][901]['_fh_invoice_order_id'] );

/* ====================================================================== */
echo "10c. A shipped line, and the e-mail sent before its fish are taken out (review findings 2, 3)\n";

$f   = ld_group( $fake, 802, 'Walk Firefish', 2, '2026-10-25', null, '2026-11-30', 522 ); // Never left its QT tank.
$o40 = fh_shop_order( new WC_Order( 3040, 'completed', array(), time() - 3600 ) );
$i40 = $o40->add_item( 'Walk Firefish', 2, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $a => 1, $f => 1 ) ) ) );
ld_reset();
$line = ld_order( 3040 );
check_same( 'completed, no sold event yet, one fish still in a QT tank: checked in (both days), never "all released"', ld_answer( 'Walk Firefish', 'checked_in', array( '2026-10-25', '2026-10-30' ) ), $line[ (string) $i40->get_id() ] ?? $line );
$fake->record_event( $f, array( 'type' => 'sold', 'qty' => 1, 'note' => Reserve::note( 3040, 'i:' . $i40->get_id() ), 'event_at' => Store::site_noon_utc( '2026-12-02' ) ), $today, $settings );
$fake->record_event( $a, array( 'type' => 'sold', 'qty' => 1, 'note' => Reserve::note( 3040, 'i:' . $i40->get_id() ), 'event_at' => Store::site_noon_utc( '2026-12-02' ) ), $today, $settings );
ld_reset();
$line = ld_order( 3040 );
check_same( '… once the sold events are written: the same answer (the e-mail and the page agree)', ld_answer( 'Walk Firefish', 'checked_in', array( '2026-10-25', '2026-10-30' ) ), $line[ (string) $i40->get_id() ] ?? $line );

$k   = ld_group( $fake, 801, 'Walk Blue Tang', 1, '2026-11-01', '2026-11-10', '2026-12-01' );
$o41 = fh_shop_order( new WC_Order( 3041, 'completed', array( '_fishotel_shipping_date' => '2026-12-01' ), time() - 3600 ) );
$i41 = $o41->add_item( 'Walk Blue Tang', 1, null, array( '_fh_invoice_fish' => '1', Reserve::META => json_encode( array( $k => 1 ) ) ) );
ld_reset();
$line = ld_order( 3041 );
check_same( 'completed, delivery 12-01 (shipped 11-30), sale date 12-01, no event yet: checked in only', ld_answer( 'Walk Blue Tang', 'checked_in', array( '2026-11-01' ) ), $line[ (string) $i41->get_id() ] ?? $line );

$o23->set_status( 'completed' );
ld_reset();
check_same( 'the dead fish\'s order completed (no fish to take out): still nothing', array(), ld_order( 3023 ) );
$o23->set_status( 'processing' );

/* ====================================================================== */
echo "10d. A line linked to a group with fewer fish than it has (review finding 5)\n";

$h   = ld_group( $fake, 801, 'Walk Blue Tang', 1, '2026-10-30', '2026-11-14', '2026-11-27' );
$o24 = fh_shop_order( new WC_Order( 3024, 'pending', array(), time() - 600 ) );
$i24 = $o24->add_item( 'Walk Blue Tang', 2, null, array( '_fh_invoice_fish' => '1' ) );
$GLOBALS['fh_invoices'][3024] = array(
	array(
		'id'         => 43,
		'product_id' => 904,
		'lines'      => array(
			array( 'id' => 51, 'kind' => 'fish', 'name' => 'Walk Blue Tang', 'qty' => 2, 'stay_id' => $h ),
		),
	),
);
ld_reset();
check_same( 'an order line of 2 linked to a group of 1: nothing', array(), ld_order( 3024 ) );
$GLOBALS['fh_invoice_lines'][904] = array( array( 'id' => 51, 'kind' => 'fish', 'name' => 'Walk Blue Tang', 'qty' => 2, 'stay_id' => $h, 'invoice_id' => 43 ) );
$GLOBALS['fh_meta'][904]['_fh_invoice_lines'] = json_encode( array( array( 'name' => 'Walk Blue Tang', 'qty' => 2, 'price' => 80, 'kind' => 'fish' ) ) );
ld_reset();
check_same( 'the invoice\'s own page, the same line: nothing', array(), ld_invoice( 904 ) );
$GLOBALS['fh_invoice_lines'][904][0]['qty'] = 1;
$GLOBALS['fh_meta'][904]['_fh_invoice_lines'] = json_encode( array( array( 'name' => 'Walk Blue Tang', 'qty' => 1, 'price' => 80, 'kind' => 'fish' ) ) );
ld_reset();
check( '… a line of 1 from that group: its days', isset( ld_invoice( 904 )[0] ) );

/* ====================================================================== */
echo "10e. Guards: pairing counts, errors kept inside\n";

$GLOBALS['fh_invoice_lines'][900] = array_merge( $contract, array( array( 'id' => 27, 'kind' => 'fish', 'name' => 'Walk Extra Fish', 'qty' => 1, 'stay_id' => $a, 'invoice_id' => 41 ) ) );
ld_reset();
check_same( 'the Invoices section has one line MORE than the JSON rows: nothing', array(), ld_invoice( 900 ) );
$GLOBALS['fh_invoice_lines'][900] = $contract;

/** A store that breaks on every read. */
class Fh_Broken_Store {
	public function __call( $name, $args ) {
		throw new RuntimeException( 'broken: ' . $name );
	}
}
ld_use_store( new Fh_Broken_Store() );
$caught = 'no error';
try {
	$broken = array( call_user_func( array( LD_SHOP, 'order_dates' ), 3001, $settings ), call_user_func( array( LD_SHOP, 'invoice_dates' ), 900, $settings ) );
} catch ( \Throwable $e ) {
	$caught = 'escaped: ' . $e->getMessage();
	$broken = null;
}
check_same( 'a store that breaks: null for an order and an invoice, nothing thrown', array( 'no error', array( null, null ) ), array( $caught, $broken ) );
ld_use_store( $store );

/* ====================================================================== */
echo "10f. Reads: ShipTracker once per order, the fish's meta in one go\n";

$GLOBALS['fh_ship_reads'] = array();
$GLOBALS['fh_meta_cache'] = array();
ld_reset();
ld_order( 3001 );
check_same( 'ShipTracker\'s shipments of the order read once', array( 3001 => 1 ), $GLOBALS['fh_ship_reads'] );
check_same( 'the fish products\' meta read in one call for the order\'s groups', array( array( 801, 802 ) ), $GLOBALS['fh_meta_cache'] );

/* ====================================================================== */
echo "11. The switch: off = nothing, and nothing read\n";

global $wpdb;
$wpdb = new Fh_Counting_Db();
update_option( Clean_Room::OPTION_KEY, array_merge( Settings::DEFAULTS, array( 'public_dates' => false ) ) );
ld_reset();
$store->calls                = array();
$GLOBALS['fh_shop_loads']    = 0;
$GLOBALS['fh_invoice_asks']  = 0;
$off = array( ld_order( 3001 ), ld_invoice( 900 ) );
check_same( '"Show real quarantine dates on fish pages" off: null for an order and an invoice', array( null, null ), $off );
check_same( '… with no order loaded, no store call, no query, no Invoices call', array( 0, array(), 0, 0 ), array( $GLOBALS['fh_shop_loads'], $store->names(), $wpdb->calls, $GLOBALS['fh_invoice_asks'] ) );
update_option( Clean_Room::OPTION_KEY, array_merge( Settings::DEFAULTS, array( 'public_dates' => true ) ) );
$booted->setValue( null, false );
ld_reset();
check_same( 'the Clean Room section off: null', array( null, null, 0, array() ), array( ld_order( 3001 ), ld_invoice( 900 ), $GLOBALS['fh_shop_loads'], $store->names() ) );
$booted->setValue( null, true );
$wpdb = null;
ld_reset();
check( 'switched back on: answers again', is_array( ld_order( 3001 ) ) && array() !== ld_order( 3001 ) );
check_same( 'the switch is still off after the update (its default)', false, Settings::DEFAULTS['public_dates'] );

/* ====================================================================== */
echo "12. The real Store reads the groups by id in one query\n";

/** A $wpdb that keeps the SQL it is asked and answers one stay row. */
class Fh_Sql_Db {
	public $prefix = 'wp_';
	public $sql    = array();
	public function get_results( $sql, $output = null ) {
		$this->sql[] = (string) $sql;
		return array( array( 'id' => 7, 'species' => 'Walk Blue Tang', 'checkin_date' => '2026-10-30', 'status' => 'closed', 'qty_arrived' => 2, 'qty_live' => 0, 'closed_date' => '2026-11-28' ) );
	}
}
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
$wpdb   = new Fh_Sql_Db();
$exists = new ReflectionProperty( Store::class, 'tables_exist' );
$exists->setAccessible( true );
$exists->setValue( null, true );
$real = method_exists( Store::class, 'stays_by_ids' ) ? ( new Store() )->stays_by_ids( array( 7, '7', 0, 9 ), $today, $settings ) : LD_MISSING;
check_same( 'Store::stays_by_ids(): ONE query, on the ids (each once), open and closed alike', array( 1, true, false ), array( count( $wpdb->sql ), false !== strpos( $wpdb->sql[0] ?? '', 'WHERE s.id IN (7,9)' ), false !== strpos( $wpdb->sql[0] ?? '', "status <> 'closed'" ) ) );
check_same( '… keyed by stay id, hydrated as every other read (a closed group stays closed)', array( array( 7 ), 'closed' ), is_array( $real ) ? array( array_keys( $real ), $real[7]['status'] ) : $real );
$wpdb->sql = array();
check_same( '… no id: no query', array( array(), 0 ), method_exists( Store::class, 'stays_by_ids' ) ? array( ( new Store() )->stays_by_ids( array( 0, -3 ), $today, $settings ), count( $wpdb->sql ) ) : LD_MISSING );
$wpdb->sql = array();
$many      = range( 1, 600 );
if ( method_exists( Store::class, 'stays_by_ids' ) ) {
	( new Store() )->stays_by_ids( $many, $today, $settings );
}
preg_match( '/IN \(([^)]*)\)/', $wpdb->sql[0] ?? '', $m );
check_same( '… never more than 500 groups in one read', 500, isset( $m[1] ) ? count( explode( ',', $m[1] ) ) : 0 );

// The storefront read trusts the Clean Room's installed version (written only once every table was
// seen) instead of eleven SHOW TABLES queries (review finding 4).
$exists->setValue( null, null );
$wpdb->sql = array();
update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
$real = method_exists( Store::class, 'stays_by_ids' ) ? ( new Store() )->stays_by_ids( array( 7 ), $today, $settings ) : LD_MISSING;
check_same( 'installed tables: the groups read with ONE query and no table check', array( 1, array( 7 ) ), array( count( $wpdb->sql ), is_array( $real ) ? array_keys( $real ) : $real ) );
$exists->setValue( null, null );
$wpdb->sql = array();
update_option( Store::DB_VERSION_OPTION, '0.1' );
$real = method_exists( Store::class, 'stays_by_ids' ) ? ( new Store() )->stays_by_ids( array( 7 ), $today, $settings ) : LD_MISSING;
check_same( 'an older install: the tables are checked as before (here they cannot be: nothing read)', array( 0, array() ), array( count( $wpdb->sql ), $real ) );
$exists->setValue( null, null );
$wpdb = null;

fh_finish();
