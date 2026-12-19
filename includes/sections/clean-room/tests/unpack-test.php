<?php
/**
 * Unpack on the phone (0.46.36) — a bag on the in-memory Store
 * (Unpack_Bag): the same events as the desk's check-in (one line, a split
 * line, the costing to the cent once the order is in); two bags of one
 * line (one group, counts summed, the group never moves); Undo of a bag
 * (the phone's, ids newest first; the History tab's) and the line's counts
 * following it; a line checked in at the desk keeps its typed counts; a
 * bag sent twice is written once; a fish not on the order (retried: one
 * line); all dead; a first bag taken back then a new one (the group
 * reused); did not come / it came after all / the rest did not come; the
 * order turns received at its last line and never back; the day rule
 * (decision 5) and the once-per-order Received day with Start QT late;
 * every refusal writes nothing; two phones (the lock, the changed line);
 * an order whose ARRIVED invoice was imported, and orders half checked in
 * at the desk, finished on the phone; decision 6; the Undo rule loosened
 * only for groups with two arrivals.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/unpack-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Costing;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Parser;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Splits;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Unpack;
use FisHotel\Misc\Sections\Clean_Room\Unpack_Bag;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );

$today    = Replay::date_in_zone( time(), wp_timezone() );
$settings = Settings::get();
$actor    = array( 'actor_id' => 5 );

// As Clean_Room::boot(): every screen's Undo puts a bagged line's counts right — here on the test's store.
$GLOBALS['fh_unpack_store'] = null;
add_action(
	'fishotel_cleanroom_event_recorded',
	static function ( $stay_id, $event_id, $data ) {
		if ( $GLOBALS['fh_unpack_store'] && Unpack_Bag::wants( (array) $data ) ) {
			Unpack_Bag::after_event( $GLOBALS['fh_unpack_store'], (int) $stay_id, $GLOBALS['fh_unpack_today'], Settings::get() );
		}
	},
	10,
	3
);
$GLOBALS['fh_unpack_today'] = $today;

/**
 * A store with sizes and one order: lines [species, ordered, received (null = waiting), doa, size slug].
 */
function up_store( array $lines, array $header = array() ) {
	global $today;
	$store                  = new Fake_Store( array( 21 => 'Blonde Test Tang', 22 => 'Yellow Test Tang', 23 => 'Test Goby' ) );
	$store->size_attributes = array( array( 'taxonomy' => 'pa_size', 'name' => 'size', 'label' => 'Size', 'orderby' => 'menu_order' ) );
	$store->size_terms      = array(
		'pa_size' => array(
			array( 'term_id' => 30, 'name' => '1-2"', 'slug' => '1-2', 'menu_order' => 0 ),
			array( 'term_id' => 31, 'name' => '2-3"', 'slug' => '2-3', 'menu_order' => 1 ),
			array( 'term_id' => 32, 'name' => '3-4"', 'slug' => '3-4', 'menu_order' => 2 ),
			array( 'term_id' => 33, 'name' => '4-5"', 'slug' => '4-5', 'menu_order' => 3 ),
			array( 'term_id' => 34, 'name' => '5-6"', 'slug' => '5-6', 'menu_order' => 4 ),
			array( 'term_id' => 35, 'name' => '6-7"', 'slug' => '6-7', 'menu_order' => 5 ),
		),
	);
	$spa500 = null;
	foreach ( $store->tanks() as $t ) {
		if ( 500 === (int) $t['building']['number'] ) {
			$spa500 = (int) $t['building']['id'];
			break;
		}
	}
	$id   = $store->save_order( Orders::normalize_order( array_merge( array( 'ref' => '2026-14', 'supplier' => 'Reef Supply Co', 'status' => 'ordered', 'cost_mode' => 'box', 'tariffs' => 40, 'domestic_flight' => 120, 'import_fees' => 60, 'building_id' => $spa500, 'received_date' => $today ), $header ) ) );
	$rows = array();
	foreach ( $lines as $line ) {
		$rows[] = Orders::normalize_line( array( 'species' => $line[0], 'qty_ordered' => $line[1], 'qty_received' => $line[2], 'qty_doa' => $line[3] ?? 0, 'size_slug' => $line[4] ?? '', 'size_label' => isset( $line[4] ) ? $line[4] . '"' : '', 'unit_price' => 10 + count( $rows ), 'worth' => 45, 'per_box' => 6 ) );
	}
	$store->save_order_lines( $id, $rows );
	$GLOBALS['fh_unpack_store'] = $store;
	return array( $store, $id );
}

function up_tank( $store, $number ) {
	return $store->tank_by_number( $number );
}

/** The line of an order by its position (1-based). */
function up_line( $store, $order_id, $no ) {
	return $store->order( $order_id )['lines'][ $no - 1 ];
}

/** A bag as the phone posts it. */
function up_bag( $store, $order_id, $no, array $fields ) {
	global $today, $settings, $actor;
	$line = up_line( $store, $order_id, $no );
	$own  = ! empty( $line['stay_id'] ) ? Unpack::net_arrived( $store->events( (int) $line['stay_id'] ) ) : 0;
	return Unpack_Bag::put(
		$store,
		$order_id,
		array_merge(
			array(
				'key'     => 'k' . substr( md5( uniqid( '', true ) ), 0, 10 ),
				'line_id' => (int) $line['id'],
				'qty'     => 1,
				'dead'    => 0,
				'seen'    => Unpack::seen_token( $line, $own ),
			),
			$fields
		),
		$actor,
		$today,
		$settings
	);
}

function up_events( $store, $stay_id ) {
	return array_map(
		static function ( $e ) {
			$note = (string) $e['note'];
			if ( Unpack::is_bag_note( $note ) ) {
				$note = 'BAG';
			}
			return $e['type'] . ':' . (int) $e['qty'] . ':' . (int) $e['to_tank_number'] . ( '' !== $note ? ':' . preg_replace( '/#\d+/', '#', $note ) : '' );
		},
		$store->events( $stay_id )
	);
}

$lines5 = array( array( 'Blonde Test Tang', 3, null, 0, '5-6' ), array( 'Yellow Test Tang', 6, null ), array( 'Test Goby', 4, null ), array( 'Flame Test Angel', 2, null ), array( 'Test Anthias', 5, null ) );

echo "1. The same events as the desk\n";
// The desk: received counts typed, one line split [511 × 2, 521 × 2] by its plan, then Check in received fish.
$typed = array( array( 'Blonde Test Tang', 3, 3, 1, '5-6' ), array( 'Yellow Test Tang', 6, 4, 0 ), array( 'Test Goby', 4, 4, 0 ), array( 'Flame Test Angel', 2, 0, 0 ), array( 'Test Anthias', 5, 5, 2 ) );
list( $desk, $did ) = up_store( $typed );
$t511 = (int) up_tank( $desk, 511 )['id'];
$t521 = (int) up_tank( $desk, 521 )['id'];
Splits::keep( array( (int) up_line( $desk, $did, 2 )['id'] => array( array( 'qty' => 2, 'tank_id' => $t511 ), array( 'qty' => 2, 'tank_id' => $t521 ) ) ) );
$dr = Orders::check_in( $desk, $desk->order( $did ), $today, $settings, $actor );
$desk_tanks = array();
foreach ( $dr['created'] as $row ) {
	$desk_tanks[ (int) $row['line_id'] ] = (int) $row['tank'];
}
check( 'the desk: four groups (the angel did not come), the yellow tang split 2 + 2', 4 === count( $dr['created'] ) && 1 === count( $dr['created'][1]['splits'] ) );

// The phone: the same order with nothing typed, one bag per line into the tanks the desk used.
list( $phone, $pid ) = up_store( $lines5 );
$r1 = up_bag( $phone, $pid, 1, array( 'qty' => 3, 'dead' => 1, 'parts' => array( array( 'tank' => $desk_tanks[ (int) up_line( $desk, $did, 1 )['id'] ], 'qty' => 2 ) ) ) );
check( 'bag 1: Line 1, 2 in a tank, 1 dead, 4 lines to go', '' === (string) ( $r1['error'] ?? '' ) && false !== strpos( $r1['message'], 'Line 1 Blonde Test Tang: 2 in Tank' ) && false !== strpos( $r1['message'], '1 dead' ) && false !== strpos( $r1['message'], '4 lines to go' ), json_encode( $r1 ) );
$r2 = up_bag( $phone, $pid, 2, array( 'qty' => 4, 'parts' => array( array( 'tank' => 511, 'qty' => 2 ), array( 'tank' => 521, 'qty' => 2 ) ) ) );
check( 'bag 2: two in 511 and two in 521 (5 undoable ids: the split\'s three, then the arrival)', '' === (string) ( $r2['error'] ?? '' ) && 4 === count( $r2['event_ids'] ), json_encode( $r2 ) );
$r3 = up_bag( $phone, $pid, 3, array( 'qty' => 4, 'parts' => array( array( 'tank' => $desk_tanks[ (int) up_line( $desk, $did, 3 )['id'] ], 'qty' => 4 ) ) ) );
$r4 = Unpack_Bag::not_came( $phone, $pid, (int) up_line( $phone, $pid, 4 )['id'], false, $today, $settings );
check( 'not yet received while a line waits', 'ordered' === $phone->order( $pid )['status'] && false === $r4['received'] );
$r5 = up_bag( $phone, $pid, 5, array( 'qty' => 5, 'dead' => 2, 'parts' => array( array( 'tank' => $desk_tanks[ (int) up_line( $desk, $did, 5 )['id'] ], 'qty' => 3 ) ) ) );
check( 'the last bag: the order is received, said so, with the Ready to ship line — a line still short is named, never "the last line"', true === $r5['received'] && 'received' === $phone->order( $pid )['status'] && false !== strpos( $r5['message'], '· 1 line short. Fish order 2026-14 is received: 4 lines in, 1 did not come, 3 dead on arrival.' ) && false !== strpos( $r5['message'], '1 line is short: its next bag can still go in.' ) && false === strpos( $r5['message'], 'That was the last line' ) && false !== strpos( $r5['message'], 'Ready to ship day: not set' ), $r5['message'] );

$same = true;
$why  = '';
for ( $no = 1; $no <= 5; $no++ ) {
	$dl = up_line( $desk, $did, $no );
	$pl = up_line( $phone, $pid, $no );
	foreach ( array( 'qty_received', 'qty_doa', 'qty_ordered', 'size_slug' ) as $key ) {
		if ( $dl[ $key ] !== $pl[ $key ] ) {
			$same = false;
			$why .= " line $no $key " . json_encode( array( $dl[ $key ], $pl[ $key ] ) );
		}
	}
	if ( empty( $dl['stay_id'] ) !== empty( $pl['stay_id'] ) ) {
		$same = false;
		$why .= " line $no linked";
	}
	if ( ! empty( $dl['stay_id'] ) ) {
		$ds = $desk->stay( $dl['stay_id'], $today, $settings );
		$ps = $phone->stay( $pl['stay_id'], $today, $settings );
		foreach ( array( 'species', 'tank_number', 'qty_arrived', 'qty_live', 'checkin_date', 'status', 'source', 'supplier', 'order_ref', 'landed_cost', 'size_slug', 'product_id' ) as $key ) {
			if ( $ds[ $key ] !== $ps[ $key ] ) {
				$same = false;
				$why .= " line $no stay $key " . json_encode( array( $ds[ $key ], $ps[ $key ] ) );
			}
		}
		if ( up_events( $desk, $dl['stay_id'] ) !== array_map( static function ( $e ) { return str_replace( ':BAG', '', $e ); }, up_events( $phone, $pl['stay_id'] ) ) ) {
			$same = false;
			$why .= " line $no events " . json_encode( array( up_events( $desk, $dl['stay_id'] ), up_events( $phone, $pl['stay_id'] ) ) );
		}
	}
}
check( 'every line, group and event as the desk wrote them — the arrival\'s note aside', $same, $why );
$sisters_d = count( $desk->stays );
$sisters_p = count( $phone->stays );
check( 'the same number of groups (the split\'s sister too)', $sisters_d === $sisters_p );
$fd = Orders::summary( Orders::resolve( $desk->order( $did ), Orders::figures_for( $desk, array_filter( array_column( $desk->order( $did )['lines'], 'stay_id' ) ) ) ) );
$fp = Orders::summary( Orders::resolve( $phone->order( $pid ), Orders::figures_for( $phone, array_filter( array_column( $phone->order( $pid )['lines'], 'stay_id' ) ) ) ) );
check( 'the order\'s figures to the cent: ordered, received, survived, DOA, totals, revenue', $fd === $fp, json_encode( array( $fd, $fp ) ) );
check( 'Received day and status as the desk', $desk->order( $did )['received_date'] === $phone->order( $pid )['received_date'] && 'received' === $desk->order( $did )['status'] );

echo "2. Two bags of one line\n";
list( $s, $o ) = up_store( $lines5 );
$a = up_bag( $s, $o, 2, array( 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
$own = (int) up_line( $s, $o, 2 )['stay_id'];
check( 'bag 1 of the yellow tang: its group in 512, the line says 2 received', 512 === $s->stay( $own )['tank_number'] && 2 === up_line( $s, $o, 2 )['qty_received'] );
$b = up_bag( $s, $o, 2, array( 'qty' => 3, 'parts' => array( array( 'tank' => 512, 'qty' => 3 ) ) ) );
check( 'bag 2 into the same tank: one group, 5 arrived, the line says 5', 5 === $s->stay( $own )['qty_arrived'] && 5 === up_line( $s, $o, 2 )['qty_received'] && 1 === count( $s->stays_for_line( (int) up_line( $s, $o, 2 )['id'], $today, $settings ) ) );
check( 'the words: 5 of 6 in', false !== strpos( $b['message'], '5 of 6 in' ), $b['message'] );
$c = up_bag( $s, $o, 2, array( 'qty' => 1, 'parts' => array( array( 'tank' => 513, 'qty' => 1 ) ) ) );
$st = $s->stay( $own );
check( 'bag 3 into another tank: the arrival goes into the group\'s tank (it never moves), then a split to 513', 512 === $st['tank_number'] && 5 === $st['qty_live'] && 6 === $st['qty_arrived'] && 2 === count( $s->stays_for_line( (int) up_line( $s, $o, 2 )['id'], $today, $settings ) ) && 6 === up_line( $s, $o, 2 )['qty_received'], json_encode( $c ) );
check( 'its undo ids newest first: the split\'s three, then the arrival', 4 === count( $c['event_ids'] ) && 'arrival' === $s->event( end( $c['event_ids'] ) )['type'] && 'move' === $s->event( $c['event_ids'][0] )['type'] );

echo "3. Undo takes back the whole bag, only that bag\n";
$ctx  = array(
	'store'    => $s,
	'settings' => $settings,
	'today'    => $today,
	'tank'     => null,
	'base'     => array( 'actor_id' => 5, 'source' => 'qr' ),
);
$u = Front_Desk::perform( 'undo', $ctx, array( 'event_ids' => $c['event_ids'] ) );
check( 'the phone\'s Undo of bag 3: allowed (bag 1 and 2 are still in the group), counts back to 5', empty( $u['error'] ) && 5 === up_line( $s, $o, 2 )['qty_received'] && 5 === $s->stay( $own )['qty_live'], json_encode( $u ) );
$d = up_bag( $s, $o, 2, array( 'qty' => 2, 'dead' => 1, 'parts' => array( array( 'tank' => 521, 'qty' => 1 ) ) ) );
check( 'another bag with a dead fish and a split: counts 7 received, 1 DOA', 7 === up_line( $s, $o, 2 )['qty_received'] && 1 === up_line( $s, $o, 2 )['qty_doa'], json_encode( $d ) );
$u = Front_Desk::perform( 'undo', $ctx, array( 'event_ids' => $d['event_ids'] ) );
check( 'its Undo (split, DOA loss, arrival) with an earlier split standing: back to 5 received, 0 DOA', empty( $u['error'] ) && 5 === up_line( $s, $o, 2 )['qty_received'] && 0 === up_line( $s, $o, 2 )['qty_doa'], json_encode( $u ) );
$u = Front_Desk::perform( 'undo', $ctx, array( 'event_ids' => $d['event_ids'] ) );
check( 'never twice', 'Already undone' === ( $u['message'] ?? '' ) );
// The History tab: one arrival undone on its own.
$bev = $s->event( end( $b['event_ids'] ) );
check( 'the History tab\'s Undo of a bag\'s arrival is not refused', '' === Admin::undo_refusal( $s->stay( $own ), $bev ) );
$s->undo_event( $s->stay( $own ), $bev, array( 'actor_id' => 5, 'source' => 'manual' ), $today, $settings );
check( '…and the listener puts the line\'s count right: 2', 2 === up_line( $s, $o, 2 )['qty_received'] );
// A group with one arrival and a standing split: the old answer.
list( $s2, $o2 ) = up_store( $lines5 );
$e = up_bag( $s2, $o2, 3, array( 'qty' => 4, 'parts' => array( array( 'tank' => 511, 'qty' => 2 ), array( 'tank' => 522, 'qty' => 2 ) ) ) );
$own2 = (int) up_line( $s2, $o2, 3 )['stay_id'];
$arr  = $s2->event( end( $e['event_ids'] ) );
check( 'one arrival, a split standing: its Undo alone is refused, as always', true === Unpack::arrival_undo_blocked( $s2->events( $own2 ), (int) $arr['id'] ) && true === Front_Desk::split_on( $s2->events( $own2 ) ) && '' !== Admin::undo_refusal( $s2->stay( $own2 ), $arr ) );
$ctx2 = array_merge( $ctx, array( 'store' => $s2 ) );
$u    = Front_Desk::perform( 'undo', $ctx2, array( 'event_ids' => array( (int) $arr['id'] ) ) );
check( '…from the phone too', ! empty( $u['error'] ) && false !== strpos( $u['error'], 'split on' ) );
$u = Front_Desk::perform( 'undo', $ctx2, array( 'event_ids' => $e['event_ids'] ) );
check( 'the whole bag (newest first) is taken back: no fish, the line still to unpack (received open, not "did not come")', empty( $u['error'] ) && 0 === $s2->stay( $own2 )['qty_live'] && null === up_line( $s2, $o2, 3 )['qty_received'] && 'waiting' === Unpack::line_state( up_line( $s2, $o2, 3 ), 0 ) );
$f = up_bag( $s2, $o2, 3, array( 'qty' => 3, 'parts' => array( array( 'tank' => 513, 'qty' => 3 ) ) ) );
check( 'a new first bag after that: the same group, reopened in 513', $own2 === (int) up_line( $s2, $o2, 3 )['stay_id'] && 513 === $s2->stay( $own2 )['tank_number'] && 3 === $s2->stay( $own2 )['qty_live'] && 3 === up_line( $s2, $o2, 3 )['qty_received'], json_encode( $f ) );

echo "4. A line checked in at the desk keeps its typed counts\n";
list( $s3, $o3 ) = up_store( array( array( 'Blonde Test Tang', 3, 3, 1 ), array( 'Yellow Test Tang', 6, null ) ) );
Orders::check_in( $s3, $s3->order( $o3 ), $today, $settings, $actor );
$dl  = up_line( $s3, $o3, 1 );
$dev = $s3->events( (int) $dl['stay_id'] );
$s3->undo_event( $s3->stay( $dl['stay_id'] ), $dev[1], array( 'actor_id' => 5, 'source' => 'manual' ), $today, $settings );
$s3->undo_event( $s3->stay( $dl['stay_id'] ), $dev[0], array( 'actor_id' => 5, 'source' => 'manual' ), $today, $settings );
check( 'the History tab\'s Undo of a desk arrival and DOA: the line keeps received 3, DOA 1 (no bag, no re-count)', 3 === up_line( $s3, $o3, 1 )['qty_received'] && 1 === up_line( $s3, $o3, 1 )['qty_doa'] );
check( 'the listener asks nothing of other events', false === Unpack_Bag::wants( array( 'type' => 'move', 'note' => 'split to #3' ) ) && false === Unpack_Bag::wants( array( 'type' => 'note', 'note' => 'qt_start:2026-12-14' ) ) && false === Unpack_Bag::wants( array( 'type' => 'arrival', 'note' => 'split from #3' ) ) && true === Unpack_Bag::wants( array( 'type' => 'arrival', 'note' => 'bag:abcdef12' ) ) );

echo "5. A bag sent twice is written once\n";
list( $s4, $o4 ) = up_store( $lines5 );
$n0 = $s4->event_count();
$g  = up_bag( $s4, $o4, 1, array( 'key' => 'retryKey01', 'qty' => 2, 'parts' => array( array( 'tank' => 511, 'qty' => 2 ) ) ) );
$n1 = $s4->event_count();
$h  = up_bag( $s4, $o4, 1, array( 'key' => 'retryKey01', 'qty' => 2, 'parts' => array( array( 'tank' => 511, 'qty' => 2 ) ), 'seen' => '' ) );
check( 'the retry (same key): "Already saved", nothing written', true === ( $h['already'] ?? false ) && $n1 === $s4->event_count() && 2 === up_line( $s4, $o4, 1 )['qty_received'] && $n1 > $n0 );
$lines_before = count( $s4->order( $o4 )['lines'] );
$k = Unpack_Bag::put( $s4, $o4, array( 'key' => 'newFish001', 'line_id' => 0, 'species' => 'Bicolor Test Blenny', 'qty' => 1, 'parts' => array( array( 'tank' => 522, 'qty' => 1 ) ) ), $actor, $today, $settings );
$k2 = Unpack_Bag::put( $s4, $o4, array( 'key' => 'newFish001', 'line_id' => 0, 'species' => 'Bicolor Test Blenny', 'qty' => 1, 'parts' => array( array( 'tank' => 522, 'qty' => 1 ) ) ), $actor, $today, $settings );
$new = end( $s4->order( $o4 )['lines'] );
check( 'a fish not on the order: one new line (ordered 0, at the end), retried: still one', $lines_before + 1 === count( $s4->order( $o4 )['lines'] ) && 'Bicolor Test Blenny' === $new['species'] && 0 === $new['qty_ordered'] && 1 === $new['qty_received'] && true === ( $k2['already'] ?? false ) && false !== strpos( $k['message'], 'added to 2026-14 as line 6' ), json_encode( $k ) );
$u = Front_Desk::perform( 'undo', array_merge( $ctx, array( 'store' => $s4 ) ), array( 'event_ids' => $k['event_ids'] ) );
check( 'its Undo: the line stays and reads "did not come" (0 ordered, 0 in)', 'none' === Unpack::line_state( end( $s4->order( $o4 )['lines'] ), 0 ) );

echo "6. All dead, did not come, the order received\n";
list( $s5, $o5 ) = up_store( array( array( 'Blonde Test Tang', 2, null ), array( 'Yellow Test Tang', 1, null ), array( 'Test Goby', 3, null ) ) );
$m = up_bag( $s5, $o5, 1, array( 'qty' => 2, 'dead' => 2 ) );
$own5 = (int) up_line( $s5, $o5, 1 )['stay_id'];
check( 'all dead: no tank needed, the group closes at 0 and stays the line\'s, the line says 2 received, 2 DOA', '' === (string) ( $m['error'] ?? '' ) && 0 === $s5->stay( $own5 )['qty_live'] && 2 === up_line( $s5, $o5, 1 )['qty_received'] && 2 === up_line( $s5, $o5, 1 )['qty_doa'] && 'in' === Unpack::line_state( up_line( $s5, $o5, 1 ), 2 ), json_encode( $m ) );
$m2 = up_bag( $s5, $o5, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 523, 'qty' => 1 ) ) ) );
check( 'a later bag on that closed group reopens it in the bag\'s tank', 1 === $s5->stay( $own5 )['qty_live'] && 523 === $s5->stay( $own5 )['tank_number'] && 3 === up_line( $s5, $o5, 1 )['qty_received'], json_encode( $m2 ) );
$nc = Unpack_Bag::not_came( $s5, $o5, (int) up_line( $s5, $o5, 2 )['id'], false, $today, $settings );
check( 'did not come: received 0, no event', 0 === up_line( $s5, $o5, 2 )['qty_received'] && 'none' === Unpack::line_state( up_line( $s5, $o5, 2 ), 0 ) && array() === $nc['event_ids'] );
$back = Unpack_Bag::not_came( $s5, $o5, (int) up_line( $s5, $o5, 2 )['id'], true, $today, $settings );
check( 'it came after all: back to waiting', null === up_line( $s5, $o5, 2 )['qty_received'] && 'waiting' === Unpack::line_state( up_line( $s5, $o5, 2 ), 0 ) );
$refuse = Unpack_Bag::not_came( $s5, $o5, (int) up_line( $s5, $o5, 1 )['id'], false, $today, $settings );
check( 'a line with fish in a tank cannot be "did not come"', ! empty( $refuse['error'] ) );
$rest = Unpack_Bag::rest_not_came( $s5, $o5, $today, $settings );
check( '"the rest did not come": the two waiting lines, the order received', 0 === up_line( $s5, $o5, 2 )['qty_received'] && 0 === up_line( $s5, $o5, 3 )['qty_received'] && 'received' === $s5->order( $o5 )['status'] && true === $rest['received'] );
Unpack_Bag::not_came( $s5, $o5, (int) up_line( $s5, $o5, 3 )['id'], true, $today, $settings );
check( 'it came after all on a received order: the line waits again, the order stays received', 'received' === $s5->order( $o5 )['status'] && 'waiting' === Unpack::line_state( up_line( $s5, $o5, 3 ), 0 ) );
check( 'and it is a waiting order again (listed on the phone)', in_array( $o5, array_column( Unpack_Bag::waiting_orders( $s5, $today, $settings ), 'id' ), true ) );

echo "7. The day (decision 5) and the once-per-order question with Start QT late\n";
check( 'decision 5 has one place: Unpack::LATE_BAG_DAYS = Replay::QT_START_MAX_LATE (14 since 0.46.38.1)', Replay::QT_START_MAX_LATE === Unpack::LATE_BAG_DAYS && 14 === Unpack::LATE_BAG_DAYS );
check( 'Received today, yesterday or up to 14 days ago: allowed; 15 days ago: refused; none or still to come: allowed', Unpack::day_ok( $today, $today ) && Unpack::day_ok( Replay::add_days( $today, -1 ), $today ) && Unpack::day_ok( Replay::add_days( $today, -14 ), $today ) && ! Unpack::day_ok( Replay::add_days( $today, -15 ), $today ) && Unpack::day_ok( null, $today ) && Unpack::day_ok( Replay::add_days( $today, 3 ), $today ) );
list( $s6, $o6 ) = up_store( $lines5, array( 'received_date' => Replay::add_days( $today, -15 ) ) );
$n0 = $s6->event_count();
$late = up_bag( $s6, $o6, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( 'a bag 15 days after Received: refused, nothing written', false !== strpos( (string) ( $late['error'] ?? '' ), 'go on a fish order of their own' ) && $n0 === $s6->event_count() );
$fix = up_bag( $s6, $o6, 1, array( 'qty' => 1, 'received' => $today, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( '"When did these fish come in? Today" (nothing in yet): the order\'s Received day becomes today and the bag goes in', '' === (string) ( $fix['error'] ?? '' ) && $today === $s6->order( $o6 )['received_date'], json_encode( $fix ) );
list( $s7, $o7 ) = up_store( $lines5, array( 'received_date' => null ) );
$y = up_bag( $s7, $o7, 1, array( 'qty' => 2, 'received' => Replay::add_days( $today, -1 ), 'qt_start' => Replay::add_days( $today, 2 ), 'parts' => array( array( 'tank' => 511, 'qty' => 2 ) ) ) );
$own7 = (int) up_line( $s7, $o7, 1 )['stay_id'];
$st7  = $s7->stay( $own7, $today, $settings );
check( 'came in yesterday, Start QT late (QT starts in 2 days): Received yesterday, the group waits', Replay::add_days( $today, -1 ) === $s7->order( $o7 )['received_date'] && Replay::add_days( $today, -1 ) === $st7['checkin_date'] && Replay::add_days( $today, 2 ) === $st7['qt_start_date'] && ! empty( $st7['qt_waiting'] ), json_encode( $y ) );
check( 'the Undo list holds the QT start note between the DOA loss and the arrival', 2 === count( $y['event_ids'] ) && 'note' === $s7->event( $y['event_ids'][0] )['type'] && 'arrival' === $s7->event( $y['event_ids'][1] )['type'] );
check( 'the answer says when QT starts', false !== strpos( $y['message'], 'QT starts' ), $y['message'] );
$z = up_bag( $s7, $o7, 2, array( 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
$st7b = $s7->stay( (int) up_line( $s7, $o7, 2 )['stay_id'], $today, $settings );
check( 'the next line\'s first bag takes the order\'s QT start', Replay::add_days( $today, 2 ) === $st7b['qt_start_date'] );
up_bag( $s7, $o7, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( 'a later bag joins a group that already has its QT start', Replay::add_days( $today, 2 ) === $s7->stay( $own7, $today, $settings )['qt_start_date'] && 3 === $s7->stay( $own7 )['qty_arrived'] );
list( $s8, $o8 ) = up_store( $lines5, array( 'received_date' => null ) );
$q = up_bag( $s8, $o8, 1, array( 'qty' => 1, 'received' => Replay::add_days( $today, -1 ), 'qt_start' => Replay::add_days( $today, 20 ), 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( 'a QT start more than 14 days after Received: refused with the desk\'s words, no group', ! empty( $q['error'] ) && false !== strpos( $q['error'], '14 days' ) && empty( up_line( $s8, $o8, 1 )['stay_id'] ), json_encode( $q ) );
$q = up_bag( $s8, $o8, 1, array( 'qty' => 1, 'received' => Replay::add_days( $today, 1 ), 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( 'a Received day still to come: refused', ! empty( $q['error'] ) );

echo "8. Refusals write nothing\n";
list( $s9, $o9 ) = up_store( $lines5 );
$n0     = $s9->event_count();
$probes = array(
	'a Clean Room tank'             => array( 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 121, 'qty' => 1 ) ) ), 'Clean Room tank. Bags go into a Spa tank.' ),
	'a tank not in the layout'      => array( 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 999, 'qty' => 1 ) ) ), 'not in the layout' ),
	'dead + placed is not the bag'  => array( 2, array( 'qty' => 4, 'dead' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ), array( 'tank' => 513, 'qty' => 2 ) ) ), '1 dead and 4 in tanks makes 5 — the bag held 4.' ),
	'seven tanks'                   => array( 2, array( 'qty' => 7, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ), array( 'tank' => 512, 'qty' => 1 ), array( 'tank' => 513, 'qty' => 1 ), array( 'tank' => 521, 'qty' => 1 ), array( 'tank' => 522, 'qty' => 1 ), array( 'tank' => 523, 'qty' => 1 ), array( 'tank' => 524, 'qty' => 1 ) ) ), 'at most 6 tanks' ),
	'no tank for live fish'         => array( 1, array( 'qty' => 1 ), 'Which tank?' ),
	'a size not in the list'        => array( 1, array( 'qty' => 1, 'size' => 'huge', 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ), 'not in the size list' ),
);
foreach ( $probes as $label => $probe ) {
	$r = up_bag( $s9, $o9, $probe[0], $probe[1] );
	check( $label . ': refused in words, nothing written', false !== strpos( (string) ( $r['error'] ?? '' ), $probe[2] ) && $n0 === $s9->event_count() && empty( up_line( $s9, $o9, $probe[0] )['stay_id'] ), json_encode( $r ) );
}
$s9->locks[ 'tie-orders' ] = true;
$r = up_bag( $s9, $o9, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( 'another phone holds the lock: "try again in a moment", nothing written', false !== strpos( (string) ( $r['error'] ?? '' ), 'Try again in a moment' ) && $n0 === $s9->event_count() );
unset( $s9->locks['tie-orders'] );
$s9->update_order_fields( $o9, array( 'status' => 'closed' ) );
$r = up_bag( $s9, $o9, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( 'a closed order: refused', false !== strpos( (string) ( $r['error'] ?? '' ), 'is closed' ) && $n0 === $s9->event_count() );
$s9->update_order_fields( $o9, array( 'status' => 'ordered' ) );

echo "9. Two phones on one order\n";
list( $sa, $oa ) = up_store( $lines5 );
$line1 = up_line( $sa, $oa, 1 );
$seen  = Unpack::seen_token( $line1, 0 );
$p1    = up_bag( $sa, $oa, 1, array( 'key' => 'phoneOne01', 'qty' => 1, 'seen' => $seen, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
$n1    = $sa->event_count();
$p2    = up_bag( $sa, $oa, 1, array( 'key' => 'phoneTwo01', 'qty' => 1, 'seen' => $seen, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( 'the second phone drew the line before the first bag: asked, nothing written', 'changed' === ( $p2['ask'] ?? '' ) && false !== strpos( (string) $p2['error'], 'changed since this screen was drawn' ) && $n1 === $sa->event_count() );
$p3 = up_bag( $sa, $oa, 1, array( 'key' => 'phoneTwo01', 'qty' => 1, 'seen' => $seen, 'another' => 1, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( '"Yes, another bag": one more arrival on the same group — never doubled', '' === (string) ( $p3['error'] ?? '' ) && 2 === up_line( $sa, $oa, 1 )['qty_received'] && 1 === count( $sa->stays_for_line( (int) $line1['id'], $today, $settings ) ) );

echo "10. An ARRIVED invoice imported, and orders half checked in at the desk\n";
// Received counts and box numbers typed (Import lines), one line sized, nothing checked in.
list( $sb, $ob ) = up_store( array( array( 'Blonde Test Tang', 3, 3, 0 ), array( 'Yellow Test Tang', 6, 5, 1 ), array( 'Test Goby', 4, 4, 0, '1-2' ) ) );
check( 'the typed counts read "3 / 5 / 4 expected", still to unpack', 'waiting' === Unpack::line_state( up_line( $sb, $ob, 2 ), 0 ) && 5 === Unpack::expected( up_line( $sb, $ob, 2 ) ) );
up_bag( $sb, $ob, 2, array( 'qty' => 3, 'dead' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
check( 'the first bag replaces the typed count (3 received, 1 DOA), never adds to it', 3 === up_line( $sb, $ob, 2 )['qty_received'] && 1 === up_line( $sb, $ob, 2 )['qty_doa'] );
up_bag( $sb, $ob, 2, array( 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
check( 'the second bag: 5 received, as the invoice said', 5 === up_line( $sb, $ob, 2 )['qty_received'] && 4 === $sb->stay( up_line( $sb, $ob, 2 )['stay_id'] )['qty_live'] );
// The desk's Check in received fish pressed mid-unpack: the lines with a typed count, not the bagged one.
$mid = Orders::check_in( $sb, $sb->order( $ob ), $today, $settings, $actor );
check( 'Check in received fish at the desk now: the two lines with typed counts, the bagged line skipped', 2 === count( $mid['created'] ) && 5 === up_line( $sb, $ob, 2 )['qty_received'] && 3 === up_line( $sb, $ob, 1 )['qty_received'] );
$more = up_bag( $sb, $ob, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ), 'seen' => '' ) );
check( 'a bag of a line checked in at the desk: one more arrival — the line now counts from its events: 3 + 1', 4 === up_line( $sb, $ob, 1 )['qty_received'] && 4 === $sb->stay( up_line( $sb, $ob, 1 )['stay_id'] )['qty_arrived'], json_encode( $more ) );
check( 'the goby (desk only) keeps its typed numbers', 4 === up_line( $sb, $ob, 3 )['qty_received'] && 0 === up_line( $sb, $ob, 3 )['qty_doa'] );
// The other way round: half bagged on the phone, the rest at the desk.
list( $sc, $oc ) = up_store( array( array( 'Blonde Test Tang', 3, null ), array( 'Yellow Test Tang', 6, null ) ) );
up_bag( $sc, $oc, 1, array( 'qty' => 3, 'parts' => array( array( 'tank' => 511, 'qty' => 3 ) ) ) );
$rows = $sc->order( $oc )['lines'];
$sc->save_order_lines( $oc, array_map( static function ( $l ) { return array_merge( $l, array( 'qty_received' => 'Yellow Test Tang' === $l['species'] ? 6 : $l['qty_received'] ) ); }, $rows ) );
$dk = Orders::check_in( $sc, $sc->order( $oc ), $today, $settings, $actor );
check( 'the phone did line 1, the desk line 2: each once, the order received', 1 === count( $dk['created'] ) && 3 === up_line( $sc, $oc, 1 )['qty_received'] && 6 === up_line( $sc, $oc, 2 )['qty_received'] && 'received' === $sc->order( $oc )['status'] && 2 === count( $sc->stays ) );

echo "11. Decision 6 and the line's size\n";
check( 'decision 6 has one place: Unpack::LATER_BAG_TAKES_LINE_SIZE = true; decision 4: Parser::BOUNDARY_PICKS_SMALLER = true', true === Unpack::LATER_BAG_TAKES_LINE_SIZE && true === Parser::BOUNDARY_PICKS_SMALLER );
list( $sd, $od ) = up_store( array( array( 'Yellow Test Tang', 6, null ) ) );
up_bag( $sd, $od, 1, array( 'qty' => 2, 'inches' => 3.5, 'size' => '3-4', 'parts' => array( array( 'tank' => 511, 'qty' => 2 ) ) ) );
check( 'the first bag measured 3.5 in: the line and its group take 3-4"', '3-4' === up_line( $sd, $od, 1 )['size_slug'] && '3-4' === $sd->stay( up_line( $sd, $od, 1 )['stay_id'] )['size_slug'] );
up_bag( $sd, $od, 1, array( 'qty' => 1, 'inches' => 5, 'size' => '4-5', 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
$ev = $sd->events( up_line( $sd, $od, 1 )['stay_id'] );
$last = Unpack::parse_bag_note( end( $ev )['note'] );
check( 'a later bag measured 5 in: it goes in at the line\'s 3-4", its 5 in written in its history', '3-4' === up_line( $sd, $od, 1 )['size_slug'] && '3-4' === $sd->stay( up_line( $sd, $od, 1 )['stay_id'] )['size_slug'] && 5.0 === $last['inches'] );
check( 'History reads it: "1 received into Tank 511 · unpacked on the phone · measured 5 in"', '1 received into Tank 511 · unpacked on the phone · measured 5 in' === Admin::event_text( end( $ev ) ), Admin::event_text( end( $ev ) ) );

echo "12. Landed cost per fish\n";
list( $se, $oe ) = up_store( array( array( 'Blonde Test Tang', 6, null ), array( 'Yellow Test Tang', 6, null ), array( 'Test Goby', 12, null ) ) );
up_bag( $se, $oe, 1, array( 'qty' => 6, 'parts' => array( array( 'tank' => 511, 'qty' => 6 ) ) ) );
$early = $se->stay( up_line( $se, $oe, 1 )['stay_id'] )['landed_cost'];
check( 'an early bag is costed with the waiting lines as ordered (not the whole box\'s freight on 6 fish)', null !== $early && $early < 60 );
$typed_cost = 99.99;
up_bag( $se, $oe, 2, array( 'qty' => 6, 'parts' => array( array( 'tank' => 512, 'qty' => 6 ) ) ) );
$se->update_stay_fields( up_line( $se, $oe, 2 )['stay_id'], array( 'landed_cost' => $typed_cost ) ); // Typed on the Fish groups tab.
$last = up_bag( $se, $oe, 3, array( 'qty' => 9, 'parts' => array( array( 'tank' => 513, 'qty' => 9 ) ) ) );
$fin  = Orders::resolve( $se->order( $oe ), Orders::figures_for( $se, array_column( $se->order( $oe )['lines'], 'stay_id' ) ) );
check( 'at the last bag: the groups take the landed cost of the order as it came in; a cost typed meanwhile is kept', Costing::cents( $fin['lines'][0]['landed_per_fish'] ) === $se->stay( up_line( $se, $oe, 1 )['stay_id'] )['landed_cost'] && Costing::cents( $fin['lines'][2]['landed_per_fish'] ) === $se->stay( up_line( $se, $oe, 3 )['stay_id'] )['landed_cost'] && $typed_cost === $se->stay( up_line( $se, $oe, 2 )['stay_id'] )['landed_cost'] && false !== strpos( $last['message'], 'Landed cost per fish worked out again' ), json_encode( $last ) );

echo "13. The screen and the desk's card\n";
list( $sf, $of ) = up_store( $lines5 );
up_bag( $sf, $of, 1, array( 'qty' => 3, 'parts' => array( array( 'tank' => 511, 'qty' => 3 ) ) ) );
Unpack_Bag::not_came( $sf, $of, (int) up_line( $sf, $of, 4 )['id'], false, $today, $settings );
$scr = Unpack_Bag::screen( $sf, $of, $today, $settings );
check( 'the screen: 1 in, 1 did not come, 3 to go; each line with its state, the next tank offered', 1 === $scr['counts']['in'] && 1 === $scr['counts']['none'] && 3 === $scr['counts']['waiting'] && 'in' === $scr['lines'][0]['state'] && 511 === $scr['lines'][0]['tank'] && 'none' === $scr['lines'][3]['state'] && $scr['lines'][1]['suggest'] > 0 && 511 !== $scr['lines'][1]['suggest'] );
$card = Unpack_Bag::card( $sf, $sf->order( $of ), $today, $settings );
check( 'the desk card: "Being unpacked on the phone — 1 of 5 lines in, 1 did not come, 3 to go."', $card['show'] && 'Being unpacked on the phone — 1 of 5 lines in, 1 did not come, 3 to go.' === $card['progress'] );
list( $sg, $og ) = up_store( array( array( 'Test Goby', 2, 2 ) ) );
Orders::check_in( $sg, $sg->order( $og ), $today, $settings, $actor );
check( 'an order checked in at the desk: no card', false === Unpack_Bag::card( $sg, $sg->order( $og ), $today, $settings )['show'] && array() === Unpack_Bag::waiting_orders( $sg, $today, $settings ) );

echo "14. The phone's acts (Front_Desk::perform)\n";
list( $sh, $oh ) = up_store( $lines5 );
$ctxh = array(
	'store'    => $sh,
	'settings' => $settings,
	'today'    => $today,
	'tank'     => null,
	'base'     => array( 'actor_id' => 5, 'source' => 'voice' ),
);
$line = up_line( $sh, $oh, 1 );
$pb   = Front_Desk::perform( 'bag', $ctxh, array( 'order_id' => $oh, 'key' => 'viaDesk001', 'line_id' => $line['id'], 'qty' => '2', 'dead' => '0', 'parts' => '[{"tank":511,"qty":2}]', 'seen' => Unpack::seen_token( $line, 0 ), 'via' => 'voice' ) );
check( 'bag: no page tank needed, the tanks as JSON, written by the actor, source order', empty( $pb['error'] ) && 2 === up_line( $sh, $oh, 1 )['qty_received'] && 'order' === $sh->event( end( $pb['event_ids'] ) )['source'] && 5 === $sh->event( end( $pb['event_ids'] ) )['actor_id'], json_encode( $pb ) );
$ctx_other = array_merge( $ctxh, array( 'base' => array( 'actor_id' => 6, 'source' => 'qr' ) ) );
$pu = Front_Desk::perform( 'undo', $ctx_other, array( 'event_ids' => $pb['event_ids'] ) );
check( 'its Undo by somebody else: refused (only who wrote it, as every Undo)', ! empty( $pu['error'] ) && 2 === up_line( $sh, $oh, 1 )['qty_received'] );
$sh->clock = gmdate( 'Y-m-d H:i:s', time() - 3600 );
$old = Front_Desk::perform( 'bag', $ctxh, array( 'order_id' => $oh, 'key' => 'viaDesk002', 'line_id' => up_line( $sh, $oh, 2 )['id'], 'qty' => '1', 'parts' => '[{"tank":512,"qty":1}]' ) );
$sh->clock = null;
$pu = Front_Desk::perform( 'undo', $ctxh, array( 'event_ids' => $old['event_ids'] ) );
check( 'an hour later: no longer undone (15 minutes, as every Undo)', ! empty( $pu['error'] ) && 1 === up_line( $sh, $oh, 2 )['qty_received'] );
$nc = Front_Desk::perform( 'not_came', $ctxh, array( 'order_id' => $oh, 'line_id' => up_line( $sh, $oh, 4 )['id'] ) );
$ca = Front_Desk::perform( 'came_after_all', $ctxh, array( 'order_id' => $oh, 'line_id' => up_line( $sh, $oh, 4 )['id'] ) );
$rn = Front_Desk::perform( 'rest_not_came', $ctxh, array( 'order_id' => $oh ) );
check( 'not_came / came_after_all / rest_not_came', empty( $nc['error'] ) && empty( $ca['error'] ) && empty( $rn['error'] ) && 'received' === $sh->order( $oh )['status'] && false !== strpos( $rn['message'], '3 lines did not come.' ), json_encode( array( $nc, $ca, $rn ) ) );
$six = array();
foreach ( array( 511, 512, 513, 521, 522, 523 ) as $n ) {
	$six[] = array( 'tank' => $n, 'qty' => 1 );
}
list( $si, $oi ) = up_store( $lines5 );
$big = up_bag( $si, $oi, 2, array( 'qty' => 6, 'dead' => 1, 'parts' => array_slice( $six, 0, 5 ) ) );
$bag6 = up_bag( $si, $oi, 2, array( 'qty' => 6, 'parts' => $six, 'seen' => '' ) );
check( 'a bag into six tanks (a later bag: its arrival, five splits) — at most 20 ids for one Undo', empty( $bag6['error'] ) && count( $bag6['event_ids'] ) <= 20 && 16 === count( $bag6['event_ids'] ), count( $bag6['event_ids'] ) );
$u6 = Front_Desk::perform( 'undo', array_merge( $ctxh, array( 'store' => $si ) ), array( 'event_ids' => $bag6['event_ids'] ) );
check( '…and its Undo takes all of it back, only it: the line back to the first bag\'s 6', empty( $u6['error'] ) && 6 === up_line( $si, $oi, 2 )['qty_received'] && 1 === up_line( $si, $oi, 2 )['qty_doa'] );
check( '?unpack=: an order id or "waiting", nothing else', '14' === Front_Desk::unpack_param( '14' ) && 'waiting' === Front_Desk::unpack_param( 'waiting' ) && '' === Front_Desk::unpack_param( '0' ) && '' === Front_Desk::unpack_param( 'x1' ) && 'https://example.test/?fh_front_desk=1&unpack=waiting' === \FisHotel\Misc\Sections\Clean_Room\Clean_Room::unpack_url( 0 ) );

fh_finish();
