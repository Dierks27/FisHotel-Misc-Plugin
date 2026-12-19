<?php
/**
 * Unpack on the phone, days after the fish came in (0.46.38.1): the fish
 * were unpacked at the desk on the Received day (a Received number typed
 * on every line, nothing checked in), and are confirmed on the phone tank
 * by tank days later.
 *  1. The day rule: one number (Unpack::LATE_BAG_DAYS =
 *     Replay::QT_START_MAX_LATE, 14); its refusal; "Received 12-14-26,
 *     4 days ago" (Unpack::late_note()).
 *  2. The order on the phone: listed, its day offered first (the earliest
 *     day the question takes), the late note, the desk's Start QT late.
 *  3. The same order confirmed on the phone (Start QT late on a day already
 *     over) and checked in at the desk with the same counts, tanks and QT
 *     start: the same groups — Received day, QT start, day numbers, Ready
 *     to ship suggestions —, the same lines, the same To do, the same
 *     exports, and the desk's Start QT late forgotten in both.
 *  4. The lines a later bag needs: a first bag that is all dead does not
 *     lose the QT start for the next lines; the answer is kept as the order
 *     page's Start QT late while lines wait, forgotten once none does.
 *  5. The bags are dated the Received day, never the day they were confirmed.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/unpack-late-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin_Stats;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Dates;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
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
$received = Replay::add_days( $today, -4 );
$qt_late  = Replay::add_days( $today, -2 );

$GLOBALS['fh_late_store'] = null;
add_action(
	'fishotel_cleanroom_event_recorded',
	static function ( $stay_id, $event_id, $data ) {
		if ( $GLOBALS['fh_late_store'] && Unpack_Bag::wants( (array) $data ) ) {
			Unpack_Bag::after_event( $GLOBALS['fh_late_store'], (int) $stay_id, $GLOBALS['fh_late_today'], Settings::get() );
		}
	},
	10,
	3
);
$GLOBALS['fh_late_today'] = $today;

/** The owner's order: [species, ordered, Received number typed at the desk, DOA typed]; no sizes, tanks auto. */
function late_store( array $lines, $received, array $tanks = array() ) {
	$store = new Fake_Store( array( 21 => 'Purple Test Firefish', 22 => 'Yellow Test Tang', 23 => 'Test Goby' ) );
	$spa   = 0;
	foreach ( $store->tanks() as $t ) {
		if ( 500 === (int) $t['building']['number'] ) {
			$spa = (int) $t['building']['id'];
			break;
		}
	}
	$id   = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-98', 'supplier' => 'Reef Supply Co', 'status' => 'ordered', 'cost_mode' => 'box', 'tariffs' => 40, 'domestic_flight' => 120, 'import_fees' => 60, 'building_id' => $spa, 'received_date' => $received ) ) );
	$rows = array();
	foreach ( $lines as $line ) {
		$tank   = isset( $tanks[ count( $rows ) + 1 ] ) ? $store->tank_by_number( $tanks[ count( $rows ) + 1 ] ) : null;
		$rows[] = Orders::normalize_line( array( 'species' => $line[0], 'qty_ordered' => $line[1], 'qty_received' => $line[2], 'qty_doa' => $line[3] ?? 0, 'unit_price' => 10 + count( $rows ), 'worth' => 45, 'per_box' => 6, 'tank_id' => $tank ? (int) $tank['id'] : 0 ) );
	}
	$store->save_order_lines( $id, $rows );
	$GLOBALS['fh_late_store'] = $store;
	return array( $store, $id );
}

function late_line( $store, $order_id, $no ) {
	return $store->order( $order_id )['lines'][ $no - 1 ];
}

function late_bag( $store, $order_id, $no, array $fields ) {
	global $today, $settings, $actor;
	$line = late_line( $store, $order_id, $no );
	$own  = ! empty( $line['stay_id'] ) ? Unpack::net_arrived( $store->events( (int) $line['stay_id'] ) ) : 0;
	return Unpack_Bag::put( $store, $order_id, array_merge( array( 'key' => 'k' . substr( md5( uniqid( '', true ) ), 0, 10 ), 'line_id' => (int) $line['id'], 'qty' => 1, 'dead' => 0, 'seen' => Unpack::seen_token( $line, $own ) ), $fields ), $actor, $today, $settings );
}

function late_parts( $store, array $parts ) {
	$out = array();
	foreach ( $parts as $number => $qty ) {
		$out[] = array( 'tank' => $number, 'qty' => $qty );
	}
	return $out;
}

/** Every group of the order as people read it: no ids, no clock times, no notes. */
function late_groups( $store, $order_id ) {
	global $today, $settings;
	$out = array();
	foreach ( $store->order( $order_id )['lines'] as $index => $line ) {
		foreach ( $store->stays_for_line( (int) $line['id'], $today, $settings ) as $stay ) {
			$row = array( 'line' => $index + 1 );
			foreach ( array( 'species', 'size_slug', 'qty_arrived', 'qty_live', 'checkin_date', 'tank_number', 'status', 'day', 'sale_ready_date', 'sale_date_source', 'sale_ready_suggested', 'sale_ready', 'qt_start_date', 'qt_start_late', 'qt_waiting', 'qt_start_override', 'landed_cost', 'supplier', 'batch_order_ref' ) as $key ) {
				$row[ $key ] = $stay[ $key ] ?? null;
			}
			$row['landed_cost'] = null === $row['landed_cost'] ? null : round( (float) $row['landed_cost'], 2 );
			$out[]              = $row;
		}
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return array( $a['line'], $a['tank_number'] ) <=> array( $b['line'], $b['tank_number'] );
		}
	);
	return $out;
}

/** The lines as the order page reads them. */
function late_lines( $store, $order_id ) {
	return array_map(
		static function ( $line ) {
			return array( $line['species'], $line['qty_ordered'], $line['qty_received'], (int) $line['qty_doa'], $line['size_slug'], ! empty( $line['stay_id'] ) );
		},
		$store->order( $order_id )['lines']
	);
}

/** A group's events as the day sees them: type, qty, the day it is dated (site zone). */
function late_days( $store, $order_id ) {
	global $today, $settings;
	$out = array();
	foreach ( $store->order( $order_id )['lines'] as $line ) {
		foreach ( $store->stays_for_line( (int) $line['id'], $today, $settings ) as $stay ) {
			foreach ( $store->events( (int) $stay['id'] ) as $event ) {
				if ( in_array( (string) $event['type'], array( 'arrival', 'loss' ), true ) ) {
					$out[] = $event['type'] . ' ' . Replay::event_date( (string) $event['event_at'], wp_timezone() );
				}
			}
		}
	}
	$out = array_values( array_unique( $out ) );
	sort( $out );
	return $out;
}

/** The To do of the room with no times in it. */
function late_todo( $store ) {
	global $today, $settings;
	$room = $store->room( $today, $settings, Settings::protocols() );
	$tanks = array();
	foreach ( $room['tanks'] as $tank ) {
		$occ = array();
		foreach ( (array) ( $tank['occupants'] ?? array() ) as $o ) {
			$occ[] = array( $o['species'], (int) $o['qty_live'], $o['day'], $o['qt_start_date'], $o['sale_ready_date'] );
		}
		sort( $occ );
		if ( $occ ) {
			$tanks[ (int) $tank['number'] ] = $occ;
		}
	}
	ksort( $tanks );
	$todo = json_decode( preg_replace( '/"(id|stay_id|event_id|created_at|updated_at|logged_at)":("[^"]*"|\d+|null)/', '"$1":0', (string) wp_json_encode( $room['todo'] ) ), true );
	if ( isset( $todo['missed'] ) ) {
		$todo['missed'] = late_no_group_ids( $todo['missed'] );
	}
	return array( 'tanks' => $tanks, 'todo' => $todo );
}

/**
 * What was missed (0.46.39, under 'missed') names groups by stay id: a
 * missed line's 'groups' (a list of ids) and maps keyed by id ('members',
 * 'per_group', 'steps', 'shift', 'moves', …). The phone and the desk create
 * the same groups in another order, so a list of ids is compared as how
 * many, and a map keyed by id as its values, sorted.
 */
function late_no_group_ids( $value ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	foreach ( $value as $k => $v ) {
		$value[ $k ] = late_no_group_ids( $v );
	}
	foreach ( $value as $k => $v ) {
		if ( 'groups' === $k && is_array( $v ) && array_values( $v ) === $v && count( $v ) === count( array_filter( $v, 'is_int' ) ) ) {
			$value[ $k ] = count( $v );
		}
	}
	if ( $value && array_values( $value ) !== $value && count( $value ) === count( array_filter( array_keys( $value ), 'is_int' ) ) ) {
		$all = array_map( 'wp_json_encode', array_values( $value ) );
		sort( $all );
		return $all;
	}
	return $value;
}

$lines = array(
	array( 'Purple Test Firefish', 2, 2 ),
	array( 'Blonde Test Tang', 1, 1 ),
	array( 'Yellow Test Tang', 4, 4 ),
	array( 'Test Goby', 3, 3, 1 ),
	array( 'Sample Test Chromis', 2, 0 ),
	array( 'Demo Test Anthias', 3, 2 ),
);

echo "1. One number says how late a bag may come in\n";
check( 'Unpack::LATE_BAG_DAYS is Replay::QT_START_MAX_LATE: 14', Replay::QT_START_MAX_LATE === Unpack::LATE_BAG_DAYS && 14 === Unpack::LATE_BAG_DAYS );
check( 'Received 4 days ago: a bag may go in', Unpack::day_ok( $received, $today ) );
check( 'Received 14 days ago: still', Unpack::day_ok( Replay::add_days( $today, -14 ), $today ) );
check( 'Received 15 days ago: refused', ! Unpack::day_ok( Replay::add_days( $today, -15 ), $today ) );
check( 'the refusal says how long ago, and what to do', 'Fish order 2026-98 was received on ' . Dates::us( Replay::add_days( $today, -15 ) ) . ', more than 14 days ago. Fish that came on another day go on a fish order of their own.' === Unpack::late_text( '2026-98', Replay::add_days( $today, -15 ) ), Unpack::late_text( '2026-98', Replay::add_days( $today, -15 ) ) );
check( 'late_note(): "Received 12-14-26, 4 days ago"', 'Received ' . Dates::us( $received ) . ', 4 days ago' === Unpack::late_note( $received, $today ), Unpack::late_note( $received, $today ) );
check( 'late_note(): nothing for today, yesterday, a day to come or no day', '' === Unpack::late_note( $today, $today ) && '' === Unpack::late_note( Replay::add_days( $today, -1 ), $today ) && '' === Unpack::late_note( Replay::add_days( $today, 2 ), $today ) && '' === Unpack::late_note( null, $today ) );
check( 'late_note(): two days ago is said', 'Received ' . Dates::us( Replay::add_days( $today, -2 ) ) . ', 2 days ago' === Unpack::late_note( Replay::add_days( $today, -2 ), $today ) );
check( 'days_ago() counts calendar days across a month end', 4 === Unpack::days_ago( '2026-11-28', '2026-12-02' ) && 0 === Unpack::days_ago( '2026-12-02', '2026-12-02' ) );

echo "2. The order on the phone\n";
list( $s, $o ) = late_store( $lines, $received );
Qt_Start::keep_pending( $o, $qt_late );
$waiting = Unpack_Bag::waiting_orders( $s, $today, $settings );
check( 'listed as waiting (the tank picker\'s row, the Arrival band, the voice chip)', in_array( $o, array_column( $waiting, 'id' ), true ) && 5 === (int) $waiting[0]['waiting'], wp_json_encode( $waiting ) );
$bld = (int) $s->order( $o )['building_id'];
check( 'listed with its Spa building, so a tank screen lists its own building\'s orders first (review M1)', $bld > 0 && $bld === (int) $waiting[0]['buildingId'] && 'Building 500' === $waiting[0]['building'], wp_json_encode( $waiting[0] ) );
$spa_rows = array_values( array_filter( \FisHotel\Misc\Sections\Clean_Room\Front_Desk::spa_tanks( array_map( static function ( $t ) { return $t + array( 'occupants' => array() ); }, $s->tanks() ) ), static function ( $t ) { return 521 === $t['number']; } ) );
check( 'the phone\'s Spa tanks carry their building id (Tank 521 is in the order\'s building)', $spa_rows && $bld === $spa_rows[0]['buildingId'], wp_json_encode( $spa_rows ) );
$sc = Unpack_Bag::screen( $s, $o, $today, $settings );
check( '…and the screen names it too (the read-back warns about a tank of another building)', $bld === $sc['order']['buildingId'] && 'Building 500' === $sc['order']['building'], wp_json_encode( $sc['order'] ) );
check( 'its screen: bags allowed, no refusal', true === $sc['order']['dayOk'] && '' === $sc['order']['refusal'], wp_json_encode( $sc['order'] ) );
check( 'the question takes days back to 14 days ago (earliest; yesterday kept for a page drawn before)', Replay::add_days( $today, -14 ) === $sc['order']['earliest'] && $sc['order']['earliest'] === $sc['order']['yesterday'] );
check( 'the late note for the order', 'Received ' . Dates::us( $received ) . ', 4 days ago' === $sc['order']['lateNote'], wp_json_encode( $sc['order']['lateNote'] ) );
check( 'the desk\'s saved Start QT late comes with it (qtPending), and is the order\'s QT start while nothing is in', $qt_late === $sc['order']['qtPending'] && $qt_late === $sc['order']['qtStart'], wp_json_encode( array( $sc['order']['qtPending'], $sc['order']['qtStart'] ) ) );
check( 'the typed Received numbers are what each line expects; the line typed 0 did not come', array( 2, 1, 4, 3, 2, 2 ) === array_column( $sc['lines'], 'expected' ) && 'none' === $sc['lines'][4]['state'] && 5 === $sc['counts']['waiting'], wp_json_encode( array_column( $sc['lines'], 'expected' ) ) );
$card = Unpack_Bag::card( $s, $s->order( $o ), $today, $settings );
check( 'the desk\'s "Unpack on the phone" card shows', true === $card['show'] );
Qt_Start::keep_pending( $o, Replay::add_days( $received, -1 ) );
check( 'a saved day the Received day cannot take is not offered', '' === Unpack_Bag::screen( $s, $o, $today, $settings )['order']['qtPending'] );
Qt_Start::forget_pending( $o );

echo "3. Confirmed on the phone = checked in at the desk (same counts, tanks and QT start)\n";
// The phone: the answer (the order's own Received day + Start QT late on a day already over), then a bag per tank.
list( $ph, $po ) = late_store( $lines, $received );
Qt_Start::keep_pending( $po, $qt_late );
$t = array();
foreach ( array( 511, 512, 513, 521, 522, 523 ) as $n ) {
	$t[ $n ] = (int) $ph->tank_by_number( $n )['id'];
}
$b1 = late_bag( $ph, $po, 4, array( 'qty' => 3, 'dead' => 1, 'received' => $received, 'qt_start' => $qt_late, 'parts' => late_parts( $ph, array( 522 => 2 ) ) ) );
check( 'the first bag (3 Test Goby, 1 dead, Tank 522) goes in', empty( $b1['error'] ), wp_json_encode( $b1 ) );
check( '…the order keeps its Received day', $received === $ph->order( $po )['received_date'] );
check( '…the answer stays the order page\'s Start QT late while lines wait (a day already over)', $qt_late === Qt_Start::pending_day( $po ) );
$b2 = late_bag( $ph, $po, 1, array( 'qty' => 2, 'parts' => late_parts( $ph, array( 521 => 2 ) ) ) );
$b3 = late_bag( $ph, $po, 2, array( 'qty' => 1, 'parts' => late_parts( $ph, array( 511 => 1 ) ) ) );
$b4 = late_bag( $ph, $po, 3, array( 'qty' => 2, 'parts' => late_parts( $ph, array( 512 => 2 ) ) ) ); // Walking the tanks: two bags, one per tank.
$b4 = empty( $b4['error'] ) ? late_bag( $ph, $po, 3, array( 'qty' => 2, 'parts' => late_parts( $ph, array( 513 => 2 ) ) ) ) : $b4;
$b5 = late_bag( $ph, $po, 6, array( 'qty' => 2, 'parts' => late_parts( $ph, array( 523 => 2 ) ) ) );
check( 'the other bags go in', empty( $b2['error'] ) && empty( $b3['error'] ) && empty( $b4['error'] ) && empty( $b5['error'] ), wp_json_encode( array( $b2, $b3, $b4, $b5 ) ) );
check( '…the last one says the order is received', ! empty( $b5['received'] ) && false !== strpos( $b5['message'], 'is received' ), wp_json_encode( $b5['message'] ) );
check( 'nothing waits: the desk\'s Start QT late is forgotten, as its check-in forgets it', '' === Qt_Start::pending_day( $po ) );
check( 'the dosing warning never counts the order\'s own groups (the yellow tangs split off into Tank 513) as another group', array() === (array) Unpack_Bag::screen( $ph, $po, $today, $settings )['order']['dosing'], wp_json_encode( Unpack_Bag::screen( $ph, $po, $today, $settings )['order']['dosing'] ) );

// The desk: the same order, the same tanks (typed on the lines, line 3 split 2 + 2), "Start QT late" and "Check in received fish".
list( $dk, $do ) = late_store( $lines, $received, array( 1 => 521, 2 => 511, 3 => 512, 4 => 522, 6 => 523 ) );
Qt_Start::keep_pending( $do, $qt_late );
$typed = $dk->order( $do )['lines'];
Splits::keep( array( (int) $typed[2]['id'] => array( array( 'qty' => 2, 'tank_id' => (int) $dk->tank_by_number( 512 )['id'] ), array( 'qty' => 2, 'tank_id' => (int) $dk->tank_by_number( 513 )['id'] ) ) ) );
$GLOBALS['fh_late_store'] = $dk;
$desk = Admin_Workbook::checkin_request( $dk, $dk->order( $do ), array( 'qt_start' => $qt_late ), $today, $settings, 5 );
Splits::keep( array( (int) $typed[2]['id'] => null ) );
check( 'the desk checks it in', empty( $desk['error'] ) && 5 === (int) $desk['created'], wp_json_encode( $desk ) );
$pg = late_groups( $ph, $po );
$dg = late_groups( $dk, $do );
check( 'the same groups: tanks, fish, Received day, QT start, day numbers, Ready to ship suggestions, landed cost', $pg === $dg, wp_json_encode( array( 'phone' => $pg, 'desk' => $dg ) ) );
check( '…every group received on the order\'s day and starting QT on the day chosen', array( $received ) === array_values( array_unique( array_column( $pg, 'checkin_date' ) ) ) && array( $qt_late ) === array_values( array_unique( array_column( $pg, 'qt_start_date' ) ) ) && array( 3 ) === array_values( array_unique( array_column( $pg, 'day' ) ) ), wp_json_encode( $pg ) );
check( 'the same lines (received, dead on arrival, linked)', late_lines( $ph, $po ) === late_lines( $dk, $do ), wp_json_encode( array( late_lines( $ph, $po ), late_lines( $dk, $do ) ) ) );
$ho = $ph->order( $po );
$hd = $dk->order( $do );
check( 'the same order header (status received, Received day)', array( $ho['status'], $ho['received_date'] ) === array( $hd['status'], $hd['received_date'] ) && 'received' === $ho['status'], wp_json_encode( array( $ho['status'], $hd['status'] ) ) );
check( 'the desk\'s Start QT late forgotten on both', '' === Qt_Start::pending_day( $po ) && '' === Qt_Start::pending_day( $do ) );
check( 'the desk: every arrival and dead-on-arrival loss dated the Received day', array( 'arrival ' . $received, 'loss ' . $received ) === late_days( $dk, $do ), wp_json_encode( late_days( $dk, $do ) ) );
$later = null;
foreach ( $ph->events( (int) late_line( $ph, $po, 3 )['stay_id'] ) as $event ) {
	if ( 'arrival' === $event['type'] && Unpack::is_bag_note( (string) $event['note'] ) && Replay::event_date( (string) $event['event_at'], wp_timezone() ) !== $received ) {
		$later = $event;
	}
}
check( 'the phone: the same, but for the second Yellow Test Tang bag, written after the first bag\'s rows (0.46.37) and carrying its Received day in its note — read as received on that day', array( 'arrival ' . $received, 'arrival ' . $today, 'loss ' . $received ) === late_days( $ph, $po ) && $later && false !== strpos( (string) $later['note'], $received ), wp_json_encode( array( late_days( $ph, $po ), $later ) ) );
check( 'the same To do and tank cards', late_todo( $ph ) === late_todo( $dk ), wp_json_encode( array( late_todo( $ph ), late_todo( $dk ) ) ) );
foreach ( array( array( 'species-years', array( 'year' => '0' ) ), array( 'compare', array() ), array( 'prices', array( 'all' => '1' ) ) ) as $what ) {
	$pe = Admin_Stats::export( $what[0], 'csv', $ph, $what[1], $today );
	$de = Admin_Stats::export( $what[0], 'csv', $dk, $what[1], $today );
	check( 'the same export: ' . $what[0], $pe === $de, array( $pe, $de ) );
}

echo "4. A first bag that is all dead does not lose the QT start for the next lines\n";
list( $s, $o ) = late_store( $lines, $received );
$d1 = late_bag( $s, $o, 2, array( 'qty' => 1, 'dead' => 1, 'received' => $received, 'qt_start' => $qt_late, 'parts' => array() ) );
check( 'the Blonde Test Tang came dead: in, no fish in a tank', empty( $d1['error'] ) && 'in' === Unpack::line_state( late_line( $s, $o, 2 ), 1 ), wp_json_encode( $d1 ) );
check( '…the day chosen is kept as the order page\'s Start QT late', $qt_late === Qt_Start::pending_day( $o ) );
check( '…and the phone shows it as the order\'s QT start', $qt_late === Unpack_Bag::screen( $s, $o, $today, $settings )['order']['qtStart'] );
$d2 = late_bag( $s, $o, 1, array( 'qty' => 2, 'parts' => late_parts( $s, array( 521 => 2 ) ), 'readback' => wp_json_encode( array( 'size' => '', 'qty' => 2, 'dead' => 0, 'tanks' => array( array( 'tank' => 521, 'qty' => 2 ) ), 'qt' => $qt_late ) ) ) );
$g2 = $s->stay( (int) late_line( $s, $o, 1 )['stay_id'], $today, $settings );
check( 'the next line\'s first bag starts QT on it (and the read-back that says so is what is stored)', empty( $d2['error'] ) && $qt_late === $g2['qt_start_date'] && ! empty( $g2['qt_start_late'] ), wp_json_encode( array( $d2, $g2['qt_start_date'] ) ) );
check( '…once groups hold fish, they say (the saved day is no longer needed)', $qt_late === Unpack_Bag::order_qt( $s, $s->order( $o ), $today, $settings ) );
Qt_Start::set( $s, array( (int) $g2['id'] ), $received, array( 'actor_id' => 5, 'source' => 'manual' ), $today, $settings );
check( '…its QT start changed back to Received on the group: the order\'s QT start follows the groups, not the saved day', '' === Unpack_Bag::order_qt( $s, $s->order( $o ), $today, $settings ) );
Qt_Start::forget_pending( $o );

echo "5. The answer without Start QT late forgets what the desk saved; a day still to come is kept as before\n";
list( $s, $o ) = late_store( $lines, $received );
Qt_Start::keep_pending( $o, $qt_late );
late_bag( $s, $o, 1, array( 'qty' => 2, 'received' => $received, 'qt_start' => '', 'parts' => late_parts( $s, array( 521 => 2 ) ) ) );
check( 'unticked on the phone: the saved day is forgotten, the group starts QT on Received', '' === Qt_Start::pending_day( $o ) && '' === (string) $s->stay( (int) late_line( $s, $o, 1 )['stay_id'], $today, $settings )['qt_start_override'] );
list( $s, $o ) = late_store( $lines, $received );
late_bag( $s, $o, 1, array( 'qty' => 2, 'received' => $received, 'qt_start' => Replay::add_days( $today, 1 ), 'parts' => late_parts( $s, array( 521 => 2 ) ) ) );
check( 'a QT start still to come: kept for the order as before (order_day), not as the saved day', Replay::add_days( $today, 1 ) === Qt_Start::order_day( $o, $today ) && '' === Qt_Start::pending_day( $o ) );
delete_option( Qt_Start::ORDER_DAYS_OPTION );

echo "6. The once-per-order answer: a day still to come or older than 14 days is refused, nothing written\n";
list( $s, $o ) = late_store( $lines, $received );
$n0 = $s->event_count();
$r  = late_bag( $s, $o, 1, array( 'qty' => 2, 'received' => Replay::add_days( $today, 1 ), 'parts' => late_parts( $s, array( 521 => 2 ) ) ) );
check( 'tomorrow: refused', false !== strpos( (string) ( $r['error'] ?? '' ), 'day still to come' ) && $n0 === $s->event_count() && $received === $s->order( $o )['received_date'] );
$r = late_bag( $s, $o, 1, array( 'qty' => 2, 'received' => Replay::add_days( $today, -15 ), 'parts' => late_parts( $s, array( 521 => 2 ) ) ) );
check( '15 days ago: refused with the late words, the order\'s day unchanged', false !== strpos( (string) ( $r['error'] ?? '' ), 'more than 14 days ago' ) && $n0 === $s->event_count() && $received === $s->order( $o )['received_date'], wp_json_encode( $r ) );

echo "7. Undo of a line's only bag gives back the number typed at the desk (review S2)\n";
list( $s, $o ) = late_store( $lines, $received );
$typed = late_line( $s, $o, 3 )['qty_received'];
$b     = late_bag( $s, $o, 3, array( 'qty' => 3, 'received' => $received, 'qt_start' => $qt_late, 'parts' => late_parts( $s, array( 512 => 3 ) ) ) );
check( 'a bag of 3 on a line typed ' . $typed . ' at the desk: 3 received', '' === (string) ( $b['error'] ?? '' ) && 3 === late_line( $s, $o, 3 )['qty_received'], wp_json_encode( $b ) );
$ctx = array( 'store' => $s, 'settings' => $settings, 'today' => $today, 'tank' => null, 'base' => array( 'actor_id' => 5, 'source' => 'qr' ) );
$u   = \FisHotel\Misc\Sections\Clean_Room\Front_Desk::perform( 'undo', $ctx, array( 'event_ids' => $b['event_ids'] ) );
check( '…Undo: the line expects the typed ' . $typed . ' again, never "ordered"', empty( $u['error'] ) && $typed === late_line( $s, $o, 3 )['qty_received'], wp_json_encode( array( $u, late_line( $s, $o, 3 )['qty_received'] ) ) );
$b = late_bag( $s, $o, 3, array( 'qty' => 2, 'received' => $received, 'qt_start' => $qt_late, 'parts' => late_parts( $s, array( 512 => 2 ) ) ) );
$u = \FisHotel\Misc\Sections\Clean_Room\Front_Desk::perform( 'undo', $ctx, array( 'event_ids' => $b['event_ids'] ) );
check( '…and again after a second first bag and its Undo', empty( $u['error'] ) && $typed === late_line( $s, $o, 3 )['qty_received'], wp_json_encode( late_line( $s, $o, 3 ) ) );
$b = late_bag( $s, $o, 5, array( 'qty' => 1, 'received' => $received, 'qt_start' => $qt_late, 'parts' => late_parts( $s, array( 513 => 1 ) ) ) );
$u = \FisHotel\Misc\Sections\Clean_Room\Front_Desk::perform( 'undo', $ctx, array( 'event_ids' => $b['event_ids'] ) );
check( 'a line typed 0 (did not come), a bag, its Undo: did not come again (0.46.37, unchanged)', 0 === late_line( $s, $o, 5 )['qty_received'], wp_json_encode( late_line( $s, $o, 5 ) ) );

fh_finish();
