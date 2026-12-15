<?php
/**
 * Unpack on the phone (0.46.36) — what the reviews of the first build
 * found, on the in-memory Store: a refused first bag leaves the order and
 * its lines exactly as they were (the Received day, a fish not on the
 * order, a retry); the History tab's Undo of an earlier bag's arrival is
 * refused while a split that bag made still stands.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/unpack-review-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Unpack;
use FisHotel\Misc\Sections\Clean_Room\Unpack_Bag;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );

$today    = Replay::date_in_zone( time(), wp_timezone() );
$settings = Settings::get();
$actor    = array( 'actor_id' => 5 );

/** A store with one order of three lines (nothing in yet). */
function ur_store( array $header = array() ) {
	global $today;
	$store = new Fake_Store( array( 21 => 'Blonde Test Tang', 22 => 'Yellow Test Tang', 23 => 'Test Goby' ) );
	$id    = $store->save_order( Orders::normalize_order( array_merge( array( 'ref' => '2026-14', 'supplier' => 'Reef Supply Co', 'status' => 'ordered', 'cost_mode' => 'box', 'received_date' => $today ), $header ) ) );
	$rows  = array();
	foreach ( array( array( 'Blonde Test Tang', 3 ), array( 'Yellow Test Tang', 6 ) ) as $line ) {
		$rows[] = Orders::normalize_line( array( 'species' => $line[0], 'qty_ordered' => $line[1], 'unit_price' => 10, 'worth' => 45, 'per_box' => 6 ) );
	}
	$store->save_order_lines( $id, $rows );
	return array( $store, $id );
}

/** A bag as the phone posts it. */
function ur_bag( $store, $order_id, $no, array $fields ) {
	global $today, $settings, $actor;
	$line = $no > 0 ? $store->order( $order_id )['lines'][ $no - 1 ] : null;
	$own  = $line && ! empty( $line['stay_id'] ) ? Unpack::net_arrived( $store->events( (int) $line['stay_id'] ) ) : 0;
	return Unpack_Bag::put(
		$store,
		$order_id,
		array_merge(
			array(
				'key'     => 'k' . substr( md5( uniqid( '', true ) ), 0, 10 ),
				'line_id' => $line ? (int) $line['id'] : 0,
				'qty'     => 1,
				'dead'    => 0,
				'seen'    => $line ? Unpack::seen_token( $line, $own ) : '',
			),
			$fields
		),
		$actor,
		$today,
		$settings
	);
}

/** The order and its lines as stored, to compare byte for byte. */
function ur_snapshot( $store, $order_id ) {
	$order = $store->order( $order_id );
	return json_encode( $order );
}

echo "1. A refused first bag writes nothing\n";
// The once-per-order day (yesterday) with a QT start the server will not take (before Received).
list( $s, $o ) = ur_store();
$before = ur_snapshot( $s, $o );
$n0     = $s->event_count();
$r      = ur_bag( $s, $o, 1, array( 'qty' => 1, 'received' => Replay::add_days( $today, -1 ), 'qt_start' => Replay::add_days( $today, -2 ), 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( 'a QT start before the Received day: refused', ! empty( $r['error'] ), json_encode( $r ) );
check( '…the order\'s Received day, its lines and the events are as they were', $before === ur_snapshot( $s, $o ) && $n0 === $s->event_count(), ur_snapshot( $s, $o ) );

// A fish not on the order whose check-in is refused (QT start too late), then the same bag again.
list( $s, $o ) = ur_store();
$before = ur_snapshot( $s, $o );
$key    = 'kNotOrdered1';
$bag    = array( 'key' => $key, 'qty' => 1, 'species' => 'Bicolor Test Blenny', 'different' => 1, 'qt_start' => Replay::add_days( $today, 20 ), 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) );
$r      = ur_bag( $s, $o, 0, $bag );
check( 'a fish not on the order with a refused QT start: refused', ! empty( $r['error'] ), json_encode( $r ) );
check( '…no line was added', $before === ur_snapshot( $s, $o ) && 2 === count( $s->order( $o )['lines'] ), count( $s->order( $o )['lines'] ) );
$r = ur_bag( $s, $o, 0, $bag );
check( '…and a retry adds none either', 2 === count( $s->order( $o )['lines'] ), count( $s->order( $o )['lines'] ) );

// Systems still updating to 1.9: a bag with Start QT late is refused, and writes nothing.
list( $s, $o ) = ur_store();
$before = ur_snapshot( $s, $o );
update_option( Store::DB_VERSION_OPTION, '1.8' );
$r = ur_bag( $s, $o, 0, array( 'qty' => 1, 'species' => 'Bicolor Test Blenny', 'different' => 1, 'received' => Replay::add_days( $today, -1 ), 'qt_start' => $today, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
check( 'Systems still updating: refused with "still updating"', false !== strpos( (string) ( $r['error'] ?? '' ), 'still updating' ), json_encode( $r ) );
check( '…the order and its lines as they were', $before === ur_snapshot( $s, $o ), ur_snapshot( $s, $o ) );

// The check-in itself fails (the database refused the group): the Received day, the new line and a
// measured size are all put back.
list( $s, $o ) = ur_store( array( 'received_date' => null ) );
$s->size_attributes = array( array( 'taxonomy' => 'pa_size', 'name' => 'size', 'label' => 'Size', 'orderby' => 'menu_order' ) );
$s->size_terms      = array( 'pa_size' => array( array( 'term_id' => 31, 'name' => '2-3"', 'slug' => '2-3', 'menu_order' => 1 ), array( 'term_id' => 32, 'name' => '3-4"', 'slug' => '3-4', 'menu_order' => 2 ) ) );
$before = ur_snapshot( $s, $o );
$s->fail_create_stay = true;
$r = ur_bag( $s, $o, 0, array( 'qty' => 1, 'species' => 'Bicolor Test Blenny', 'different' => 1, 'received' => Replay::add_days( $today, -1 ), 'size' => '2-3', 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( 'the group cannot be made: refused', ! empty( $r['error'] ), json_encode( $r ) );
check( '…the Received day and the lines as they were (no new line)', $before === ur_snapshot( $s, $o ), ur_snapshot( $s, $o ) );
$r = ur_bag( $s, $o, 1, array( 'qty' => 1, 'received' => Replay::add_days( $today, -1 ), 'size' => '3-4', 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( '…and a line\'s measured size is put back too', ! empty( $r['error'] ) && $before === ur_snapshot( $s, $o ), ur_snapshot( $s, $o ) );
$s->fail_create_stay = false;

// The same refusal after a good bag is in: still nothing changed.
list( $s, $o ) = ur_store();
$ok = ur_bag( $s, $o, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( 'a plain first bag still goes in', '' === (string) ( $ok['error'] ?? '' ) && ! empty( $s->order( $o )['lines'][0]['stay_id'] ), json_encode( $ok ) );

echo "1b. An order finished at the desk after bags on the phone: the bags' groups cost as the desk's\n";
$fees = array( 'tariffs' => 40, 'domestic_flight' => 120, 'import_fees' => 60 );
// The desk alone: both lines typed (3 and 4 of 6), checked in.
list( $sd, $od ) = ur_store( $fees );
$sd->set_line_counts( (int) $sd->order( $od )['lines'][0]['id'], 3, 0 );
$sd->set_line_counts( (int) $sd->order( $od )['lines'][1]['id'], 4, 0 );
Orders::check_in( $sd, $sd->order( $od ), $today, $settings, $actor );
// The phone first (line 1, 3 fish), then the desk (line 2 typed 4 of 6, Check in received fish).
list( $sp, $op ) = ur_store( $fees );
$bag = ur_bag( $sp, $op, 1, array( 'qty' => 3, 'parts' => array( array( 'tank' => 511, 'qty' => 3 ) ) ) );
$at_bag = $sp->stay( (int) $sp->order( $op )['lines'][0]['stay_id'] )['landed_cost'];
$sp->set_line_counts( (int) $sp->order( $op )['lines'][1]['id'], 4, 0 );
Orders::check_in( $sp, $sp->order( $op ), $today, $settings, $actor );
$desk_cost  = $sd->stay( (int) $sd->order( $od )['lines'][0]['stay_id'] )['landed_cost'];
$phone_cost = $sp->stay( (int) $sp->order( $op )['lines'][0]['stay_id'] )['landed_cost'];
check( 'the bag wrote a cost worked out with line 2 as ordered (6), which the desk then made 4', '' === (string) ( $bag['error'] ?? '' ) && null !== $at_bag && abs( (float) $at_bag - (float) $desk_cost ) >= 0.005, json_encode( array( $at_bag, $desk_cost ) ) );
check( 'once the desk turns the order received, the bag\'s group costs what the desk\'s does, to the cent', null !== $phone_cost && abs( (float) $phone_cost - (float) $desk_cost ) < 0.005 && 'received' === $sp->order( $op )['status'], json_encode( array( $phone_cost, $desk_cost ) ) );
check( 'the line checked in at the desk costs the same in both', abs( (float) $sp->stay( (int) $sp->order( $op )['lines'][1]['stay_id'] )['landed_cost'] - (float) $sd->stay( (int) $sd->order( $od )['lines'][1]['stay_id'] )['landed_cost'] ) < 0.005 );

echo "1c. Decision 3 on the phone: which tanks' water is already dosed\n";
list( $s, $o ) = ur_store();
ur_bag( $s, $o, 1, array( 'qty' => 2, 'parts' => array( array( 'tank' => 611, 'qty' => 2 ) ) ) );
$own_screen = Unpack_Bag::screen( $s, $o, $today, $settings );
check( 'the order\'s own groups are not "other groups": no warning for its own tank', ! isset( ( (array) $own_screen['order']['dosing'] )['611'] ), json_encode( $own_screen['order']['dosing'] ) );
$o2  = $s->save_order( Orders::normalize_order( array( 'ref' => '2026-15', 'status' => 'ordered', 'received_date' => $today ) ) );
$s->save_order_lines( $o2, array( Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 2 ) ) ) );
$other = (array) Unpack_Bag::screen( $s, $o2, $today, $settings )['order']['dosing'];
check( 'another order\'s screen: the tanks of that building carry the sentence', isset( $other['611'], $other['621'] ) && 0 === strpos( $other['611'], 'Spa 600 is on day 1' ), json_encode( $other ) );

echo "2. The History tab's Undo of an earlier bag's arrival\n";
list( $s, $o ) = ur_store();
$b1  = ur_bag( $s, $o, 2, array( 'qty' => 4, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ), array( 'tank' => 513, 'qty' => 2 ) ) ) );
$own = (int) $s->order( $o )['lines'][1]['stay_id'];
$b2  = ur_bag( $s, $o, 2, array( 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
check( 'bag 1 (2 into 512, a split of 2 into 513) and bag 2 (2 into 512) are in', '' === (string) ( $b1['error'] ?? '' ) && '' === (string) ( $b2['error'] ?? '' ) && 4 === (int) $s->stay( $own )['qty_live'], json_encode( array( $b1, $b2 ) ) );
$arrival1 = $s->event( end( $b1['event_ids'] ) );
$arrival2 = $s->event( end( $b2['event_ids'] ) );
check( 'the arrival of bag 1 is the arrival', 'arrival' === $arrival1['type'] && 'arrival' === $arrival2['type'] );
check( 'Undo of bag 1\'s arrival alone: refused while its split to 513 stands', '' !== Admin::undo_refusal( $s->stay( $own ), $arrival1 ) );
check( 'Undo of bag 2\'s arrival alone: allowed (bag 2 made no split)', '' === Admin::undo_refusal( $s->stay( $own ), $arrival2 ) );
// After the phone's whole-bag Undo of bag 1's split, its arrival may go too.
$ctx = array( 'store' => $s, 'today' => $today, 'settings' => $settings, 'actor_id' => 5 );
$split_ids = array_slice( $b1['event_ids'], 0, count( $b1['event_ids'] ) - 1 );
foreach ( $split_ids as $id ) {
	$ev = $s->event( $id );
	$st = $s->stay( (int) $ev['stay_id'] );
	$s->undo_event( $st, $ev, array( 'actor_id' => 5, 'source' => 'manual' ), $today, $settings );
}
check( '…once that split is undone, bag 1\'s arrival may be undone', '' === Admin::undo_refusal( $s->stay( $own ), $s->event( (int) $arrival1['id'] ) ) );

fh_finish();
