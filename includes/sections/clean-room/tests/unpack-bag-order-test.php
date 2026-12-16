<?php
/**
 * Unpack on the phone (0.46.37) — nothing a bag writes ever goes before
 * what is already on the group it joins or takes again.
 *
 * A group's fish are worked out from its events in the order they
 * happened (event_at, then id). A bag whose Received day is not today was
 * dated at noon of that day, so a later bag of a line — or a bag into a
 * line's emptied group — went in BEFORE a count, a loss or an Undo made
 * today: a count wiped the bag out (the line said 2 received, the tank
 * held 1), an arrival undone today left the group in the first tank, and
 * the Undo of such a bag took a fish away from the count.
 *
 * Now such a bag is written after the group's last event, and carries its
 * Received day in its note ("received Y-m-d"). Every day people read stays
 * as it was: the group's and the order's Received day, the QT start and
 * Ready to ship that follow from it, the temporary tank's "came in" day,
 * History, Stats, Numbers and the exports. A bag with nothing after it on
 * its group is written exactly as before (noon of its Received day).
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/unpack-bag-order-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Stats;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;
use FisHotel\Misc\Sections\Clean_Room\Unpack;
use FisHotel\Misc\Sections\Clean_Room\Unpack_Bag;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );

// The site's day from the real clock: every "now" the code writes is the real clock too.
$today     = Replay::date_in_zone( time(), wp_timezone() );
$yesterday = Replay::add_days( $today, -1 );
$settings  = Settings::get();
$actor     = array( 'actor_id' => 5 );

$GLOBALS['fh_bo_today'] = $today;
$GLOBALS['fh_bo_store'] = null;
add_action(
	'fishotel_cleanroom_event_recorded',
	static function ( $stay_id, $event_id, $data ) {
		if ( $GLOBALS['fh_bo_store'] && Unpack_Bag::wants( (array) $data ) ) {
			Unpack_Bag::after_event( $GLOBALS['fh_bo_store'], (int) $stay_id, $GLOBALS['fh_bo_today'], Settings::get() );
		}
	},
	10,
	3
);

/** A store with sizes and one order received $received: lines [species, ordered, received, size slug]. */
function bo_store( array $lines, $received ) {
	$store                  = new Fake_Store( array( 22 => 'Yellow Test Tang', 23 => 'Test Goby' ) );
	$store->size_attributes = array( array( 'taxonomy' => 'pa_size', 'name' => 'size', 'label' => 'Size', 'orderby' => 'menu_order' ) );
	$store->size_terms      = array(
		'pa_size' => array(
			array( 'term_id' => 30, 'name' => '1-2"', 'slug' => '1-2', 'menu_order' => 0 ),
			array( 'term_id' => 31, 'name' => '2-3"', 'slug' => '2-3', 'menu_order' => 1 ),
		),
	);
	$id   = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-91', 'supplier' => 'Reef Supply Co', 'status' => 'ordered', 'received_date' => $received ) ) );
	$rows = array();
	foreach ( $lines as $line ) {
		$rows[] = Orders::normalize_line( array( 'species' => $line[0], 'qty_ordered' => $line[1], 'qty_received' => $line[2] ?? null, 'size_slug' => $line[3] ?? '', 'size_label' => isset( $line[3] ) ? $line[3] . '"' : '', 'unit_price' => 10, 'worth' => 45, 'per_box' => 6 ) );
	}
	$store->save_order_lines( $id, $rows );
	$GLOBALS['fh_bo_store'] = $store;
	return array( $store, $id );
}

function bo_line( $store, $order_id, $no ) {
	return $store->order( $order_id )['lines'][ $no - 1 ];
}

/** A bag as the phone posts it. */
function bo_bag( $store, $order_id, $no, array $fields ) {
	global $today, $settings, $actor;
	$line = bo_line( $store, $order_id, $no );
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

function bo_ctx( $store, $tank = 0 ) {
	global $today, $settings;
	return array(
		'store'    => $store,
		'settings' => $settings,
		'today'    => $today,
		'tank'     => $tank > 0 ? $store->tank_by_number( $tank ) : null,
		'base'     => array( 'actor_id' => 5, 'source' => 'qr' ),
	);
}

function bo_undo( $store, array $ids ) {
	return Front_Desk::perform( 'undo', bo_ctx( $store ), array( 'event_ids' => $ids ) );
}

/** The phone's Full recount of a group in a tank. */
function bo_count( $store, $tank, $stay_id, $count ) {
	return Front_Desk::perform( 'count', bo_ctx( $store, $tank ), array( 'stay_id' => (int) $stay_id, 'count' => (int) $count ) );
}

/** Live fish per tank over every group of a line. */
function bo_tanks( $store, $line_id ) {
	global $today, $settings;
	$out = array();
	foreach ( $store->stays_for_line( (int) $line_id, $today, $settings ) as $stay ) {
		if ( (int) $stay['qty_live'] > 0 ) {
			$out[ (int) $stay['tank_number'] ] = ( $out[ (int) $stay['tank_number'] ] ?? 0 ) + (int) $stay['qty_live'];
		}
	}
	ksort( $out );
	return $out;
}

/** Every event of a group sorts after the ones written before it (event_at, then id) — the rule itself. */
function bo_in_order( $store, $stay_id ) {
	$by_id = $store->events( (int) $stay_id );
	usort( $by_id, static function ( $a, $b ) { return (int) $a['id'] <=> (int) $b['id']; } );
	return array_column( Replay::sort_events( $by_id ), 'id' ) === array_column( $by_id, 'id' );
}

echo "1. A count, then a later bag received yesterday (FUZZ-2 trigger 1)\n";
list( $s, $o ) = bo_store( array( array( 'Yellow Test Tang', 4, null, '1-2' ) ), $yesterday );
$a = bo_bag( $s, $o, 1, array( 'received' => $yesterday, 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
check( 'the first bag, received yesterday: 1 in Tank 512, the group received yesterday', empty( $a['error'] ) && 1 === (int) $s->stay( $g )['qty_live'] && $yesterday === $s->stay( $g )['checkin_date'], json_encode( $a ) );
$c = bo_count( $s, 512, $g, 1 );
check( 'a Full recount of the group: 1', empty( $c['error'] ) && 1 === (int) $s->stay( $g )['qty_live'], json_encode( $c ) );
$b = bo_bag( $s, $o, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
check( 'the second bag of the line (1 fish, Tank 512) goes in', empty( $b['error'] ), json_encode( $b ) );
check( '…the group holds 2 (the count\'s 1 + the bag), as the line says 2 received', 2 === (int) $s->stay( $g )['qty_live'] && 2 === (int) bo_line( $s, $o, 1 )['qty_received'], json_encode( array( $s->stay( $g )['qty_live'], bo_line( $s, $o, 1 )['qty_received'] ) ) );
check( '…Tank 512 holds both bags', array( 512 => 2 ) === bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ), json_encode( bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ) ) );
check( '…every event of the group sorts after the ones written before it', bo_in_order( $s, $g ) );
check( '…the group and the order are still received yesterday, QT from yesterday', $yesterday === $s->stay( $g )['checkin_date'] && $yesterday === $s->order( $o )['received_date'] && $yesterday === $s->stay( $g )['qt_start_date'] && 2 === (int) $s->stay( $g, $today, $settings )['day'], json_encode( array_intersect_key( $s->stay( $g ), array_flip( array( 'checkin_date', 'qt_start_date', 'day' ) ) ) ) );
$u = bo_undo( $s, $b['event_ids'] );
check( 'the Undo of the second bag: the count\'s 1 stands with its number', empty( $u['error'] ) && 1 === (int) $s->stay( $g )['qty_live'] && 1 === (int) bo_line( $s, $o, 1 )['qty_received'], json_encode( array( $u, $s->stay( $g )['qty_live'] ) ) );

echo "2. A count above what is there, then a later bag (FUZZ-2 seed 791)\n";
list( $s, $o ) = bo_store( array( array( 'Test Goby', 6, null ), array( 'Yellow Test Tang', 6, null, '1-2' ) ), $yesterday );
bo_bag( $s, $o, 2, array( 'received' => $yesterday, 'qty' => 1, 'parts' => array( array( 'tank' => 513, 'qty' => 1 ) ) ) );
$g = (int) bo_line( $s, $o, 2 )['stay_id'];
bo_count( $s, 513, $g, 3 );
$b = bo_bag( $s, $o, 2, array( 'qty' => 1, 'parts' => array( array( 'tank' => 513, 'qty' => 1 ) ) ) );
check( 'counted 3, then a bag of 1: the group holds 4', empty( $b['error'] ) && 4 === (int) $s->stay( $g )['qty_live'], (string) $s->stay( $g )['qty_live'] );
bo_undo( $s, $b['event_ids'] );
check( '…its Undo: 3, the count as it stood', 3 === (int) $s->stay( $g )['qty_live'], (string) $s->stay( $g )['qty_live'] );

echo "3. An arrival made and undone today, then the line received yesterday (FUZZ-2 trigger 2)\n";
list( $s, $o ) = bo_store( array( array( 'Test Goby', 3, null ) ), $today );
$a = bo_bag( $s, $o, 1, array( 'received' => $today, 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
bo_undo( $s, $a['event_ids'] );
$b = bo_bag( $s, $o, 1, array( 'received' => $yesterday, 'qty' => 1, 'parts' => array( array( 'tank' => 523, 'qty' => 1 ) ) ) );
check( 'a new phone answers yesterday: 1 into Tank 523 goes in, in the line\'s own group again', empty( $b['error'] ) && $g === (int) bo_line( $s, $o, 1 )['stay_id'], json_encode( $b ) );
check( '…the group stands in Tank 523 (as read back), 1 live', 523 === (int) $s->stay( $g )['tank_number'] && 1 === (int) $s->stay( $g )['qty_live'], json_encode( array( $s->stay( $g )['tank_number'], $s->stay( $g )['qty_live'] ) ) );
check( '…received yesterday: the group and the order', $yesterday === $s->stay( $g )['checkin_date'] && $yesterday === $s->order( $o )['received_date'] );
check( '…every event of the group sorts after the ones written before it', bo_in_order( $s, $g ) );
bo_undo( $s, $b['event_ids'] );
check( '…its Undo: the group empty again, the line waiting', 0 === (int) $s->stay( $g )['qty_live'] && null === bo_line( $s, $o, 1 )['qty_received'] );

echo "4. A count, then a later bag with a dead fish and a split\n";
list( $s, $o ) = bo_store( array( array( 'Yellow Test Tang', 6, null, '1-2' ) ), $yesterday );
bo_bag( $s, $o, 1, array( 'received' => $yesterday, 'qty' => 3, 'parts' => array( array( 'tank' => 512, 'qty' => 3 ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
bo_count( $s, 512, $g, 3 );
$b = bo_bag( $s, $o, 1, array( 'qty' => 3, 'dead' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ), array( 'tank' => 513, 'qty' => 1 ) ) ) );
$tanks = bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] );
check( '3 in the bag, 1 dead, 1 into 512 and 1 into 513: 4 in Tank 512, 1 in Tank 513', empty( $b['error'] ) && array( 512 => 4, 513 => 1 ) === $tanks, json_encode( array( $b, $tanks ) ) );
check( '…the line: 6 received, 1 dead on arrival', 6 === (int) bo_line( $s, $o, 1 )['qty_received'] && 1 === (int) bo_line( $s, $o, 1 )['qty_doa'] );
$sister = 0;
foreach ( $s->stays_for_line( (int) bo_line( $s, $o, 1 )['id'], $today, $settings ) as $stay ) {
	$sister = (int) $stay['id'] !== $g ? (int) $stay['id'] : $sister;
}
check( '…the split-off group is received yesterday too', $sister > 0 && $yesterday === $s->stay( $sister )['checkin_date'] );
check( '…every event of both groups sorts after the ones written before it', bo_in_order( $s, $g ) && bo_in_order( $s, $sister ) );
bo_undo( $s, $b['event_ids'] );
check( '…its Undo: 3 in Tank 512 as counted, none in 513, the line 3 received, none dead', array( 512 => 3 ) === bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ) && 3 === (int) bo_line( $s, $o, 1 )['qty_received'] && 0 === (int) bo_line( $s, $o, 1 )['qty_doa'], json_encode( bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ) ) );

echo "5. The desk: Check in received fish takes an emptied line again after an Undo made today\n";
list( $s, $o ) = bo_store( array( array( 'Test Goby', 2, 2 ) ), $today );
Orders::check_in( $s, $s->order( $o ), $today, $settings, $actor, 6, array( 'parts' => array( (int) bo_line( $s, $o, 1 )['id'] => array( array( 'qty' => 2, 'tank_id' => (int) $s->tank_by_number( 512 )['id'] ) ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
$s->undo_event( $s->stay( $g ), $s->events( $g )[0], array( 'actor_id' => 5, 'source' => 'manual' ), $today, $settings );
$s->update_order_fields( $o, array( 'received_date' => $yesterday ) );
$again = Orders::check_in( $s, $s->order( $o ), $today, $settings, $actor, 6, array( 'parts' => array( (int) bo_line( $s, $o, 1 )['id'] => array( array( 'qty' => 2, 'tank_id' => (int) $s->tank_by_number( 523 )['id'] ) ) ) ) );
check( 'checked in again, received yesterday, into Tank 523: the same group, 2 live, in Tank 523', 1 === count( $again['created'] ) && $g === (int) bo_line( $s, $o, 1 )['stay_id'] && 2 === (int) $s->stay( $g )['qty_live'] && 523 === (int) $s->stay( $g )['tank_number'], json_encode( array( $again, $s->stay( $g )['tank_number'] ) ) );
check( '…received yesterday', $yesterday === $s->stay( $g )['checkin_date'] );
check( '…every event of the group sorts after the ones written before it', bo_in_order( $s, $g ) );

echo "6. Every day people read stays: a bag received yesterday, put in today after a count, reads as one put in yesterday\n";
/**
 * One order, received yesterday: bag 1 (2 fish into Tank 512), then — with $count — a Full recount
 * of the same 2, then bag 2 (2 fish, 1 dead on arrival, 1 into Tank 512). Without the count nothing
 * on the group comes after noon yesterday, so bag 2 is written as before.
 */
function bo_world( $count ) {
	global $yesterday;
	list( $s, $o ) = bo_store( array( array( 'Yellow Test Tang', 4, null, '1-2' ) ), $yesterday );
	bo_bag( $s, $o, 1, array( 'received' => $yesterday, 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
	$g = (int) bo_line( $s, $o, 1 )['stay_id'];
	if ( $count ) {
		bo_count( $s, 512, $g, 2 ); // The same number: nothing changes but the order of the events.
	}
	$b = bo_bag( $s, $o, 1, array( 'qty' => 2, 'dead' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
	return array( $s, $o, $g, $b );
}
/** What every reader of a day shows for the world. */
function bo_readers( $s, $o, $g ) {
	global $today, $settings;
	$stay  = $s->stay( $g, $today, $settings );
	$order = $s->order( $o );
	$line  = $order['lines'][0];
	$csv   = Admin::csv_row( $stay, true );
	$stats = Stats::by_species( array( $order ) );
	return array(
		'group received'        => $stay['checkin_date'],
		'group QT start'        => $stay['qt_start_date'],
		'group day'             => $stay['day'],
		'Ready to ship'         => $stay['sale_ready_date'],
		'Ready to ship (offer)' => $stay['sale_ready_suggested'],
		'state'                 => $stay['status'],
		'closed'                => $stay['closed_date'],
		'live'                  => $stay['qty_live'],
		'arrived'               => $stay['qty_arrived'],
		'order received'        => $order['received_date'],
		'line received / DOA'   => array( $line['qty_received'], $line['qty_doa'] ),
		'Stats day'             => Stats::order_date( $order ),
		'Stats year'            => Stats::order_year( $order ),
		'Stats received / DOA'  => array( $stats[0]['received'] ?? null, $stats[0]['doa'] ?? null ),
		'export row'            => array( $csv[5], $csv[6], $csv[7], $csv[9], $csv[10], end( $csv ) ),
		'line figures'          => $s->line_figures( array( $g ) )[ $g ],
	);
}
list( $s1, $o1, $g1, $b1 ) = bo_world( true );
list( $s0, $o0, $g0, $b0 ) = bo_world( false );
$r1 = bo_readers( $s1, $o1, $g1 );
$r0 = bo_readers( $s0, $o0, $g0 );
foreach ( $r0 as $what => $value ) {
	check( $what . ': the same with the count as without it (' . json_encode( $value ) . ')', $value === $r1[ $what ], json_encode( $r1[ $what ] ) );
}
check( '…and that is received yesterday, QT from yesterday, day 2', $yesterday === $r1['group received'] && $yesterday === $r1['group QT start'] && 2 === $r1['group day'] && $yesterday === $r1['order received'] && $yesterday === $r1['Stats day'] );
// Without the count the bag is written as before: noon of its Received day, a note with no day in it.
$plain = $s0->event( (int) end( $b0['event_ids'] ) );
check( 'with nothing after it on the group, the bag is written as before: noon yesterday, no day in its note', Store::site_noon_utc( $yesterday ) === $plain['event_at'] && '' === Replay::carried_day( (string) $plain['note'] ) && 'arrival' === $plain['type'], json_encode( $plain ) );
// With the count it is written after it and its note carries the day: History says so.
$late = $s1->event( (int) end( $b1['event_ids'] ) );
// The write alone, read with no parser: the raw note ends with " · received " and the day, these exact bytes.
$late_tail = " \xC2\xB7 received " . $yesterday;
check( 'after the count: the raw note ends with the bytes " \\xC2\\xB7 received ' . $yesterday . '" (the write, not the read)', substr( (string) $late['note'], -strlen( $late_tail ) ) === $late_tail, bin2hex( (string) $late['note'] ) );
check( 'after the count: written after it, its note carries "received ' . $yesterday . '"', strcmp( (string) $late['event_at'], Store::site_noon_utc( $yesterday ) ) > 0 && $yesterday === Replay::carried_day( (string) $late['note'] ) && null !== Unpack::parse_bag_note( (string) $late['note'] ), json_encode( $late ) );
check( '…History: "2 received into Tank 512 · unpacked on the phone · Received ' . \FisHotel\Misc\Dates::us( $yesterday ) . '"', '2 received into Tank 512 · unpacked on the phone · Received ' . \FisHotel\Misc\Dates::us( $yesterday ) === Admin::event_text( $late ), Admin::event_text( $late ) );
check( '…Replay::event_day(): yesterday for it, the day of its time for any other event', $yesterday === Replay::event_day( $late, wp_timezone() ) && $today === Replay::event_day( array( 'type' => 'loss', 'note' => 'received ' . $yesterday, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), wp_timezone() ) );

echo "7. A temporary quarantine tank: the day a group came in\n";
list( $s, $o ) = bo_store( array( array( 'Yellow Test Tang', 4, null, '1-2' ) ), $yesterday );
$slot = $s->tank_by_number( 901 );
$s->insert_setup( array( 'tank_id' => (int) $slot['id'], 'slot' => 1, 'kind' => 'quarantine', 'start_date' => $yesterday ) );
$a = bo_bag( $s, $o, 1, array( 'received' => $yesterday, 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
$l = Front_Desk::perform( 'loss', bo_ctx( $s, 512 ), array( 'stay_id' => $g, 'qty' => 1, 'reason' => 'unknown' ) );
check( 'its first fish died today: the group is empty', empty( $l['error'] ) && 0 === (int) $s->stay( $g )['qty_live'], json_encode( $l ) );
$b = bo_bag( $s, $o, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 901, 'qty' => 1 ) ) ) );
$setup = (int) $s->tank_by_number( 901 )['setup']['id'];
$came  = Temp_Tanks::groups_of( $setup, $s->setup_events( $setup ), wp_timezone() );
check( 'a later bag received yesterday, put into TEMP 1 today: 1 live there, after the loss', empty( $b['error'] ) && 1 === (int) $s->stay( $g )['qty_live'] && 901 === (int) $s->stay( $g )['tank_number'] && bo_in_order( $s, $g ), json_encode( $b ) );
check( '…the tank\'s history says it came in yesterday, its Received day', 1 === count( $came ) && $yesterday === $came[0]['in'], json_encode( $came ) );

echo "8. A later bag dated before the group's first fish (the order's Received day moved earlier at the desk)\n";
list( $s, $o ) = bo_store( array( array( 'Test Goby', 4, null ) ), $today );
bo_bag( $s, $o, 1, array( 'received' => $today, 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
$s->update_order_fields( $o, array( 'received_date' => $yesterday ) );
$b = bo_bag( $s, $o, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
check( 'the bag goes after the group\'s first fish (2 live), and the group is received yesterday — as the bag at noon yesterday left it', empty( $b['error'] ) && 2 === (int) $s->stay( $g )['qty_live'] && $yesterday === $s->stay( $g )['checkin_date'] && bo_in_order( $s, $g ), json_encode( array( $b, $s->stay( $g )['checkin_date'] ) ) );
bo_undo( $s, $b['event_ids'] );
check( '…its Undo: 1 live, received today again', 1 === (int) $s->stay( $g )['qty_live'] && $today === $s->stay( $g )['checkin_date'], json_encode( $s->stay( $g )['checkin_date'] ) );

echo "9. The rule itself (Replay::after_events(), carried_day(), with_received())\n";
$ev = array( array( 'event_at' => '2026-12-15 18:00:00' ), array( 'event_at' => '2026-12-16 15:33:00' ) );
check( 'nothing after it: the time asked for', '2026-12-16 18:00:00' === Replay::after_events( $ev, '2026-12-16 18:00:00', '2026-12-16 19:00:00' ) && '2026-12-16 15:33:00' === Replay::after_events( $ev, '2026-12-16 15:33:00', '2026-12-16 19:00:00' ) && '2026-12-15 18:00:00' === Replay::after_events( array(), '2026-12-15 18:00:00', '2026-12-16 19:00:00' ) );
check( 'an event after it: now', '2026-12-16 19:00:00' === Replay::after_events( $ev, '2026-12-15 18:00:00', '2026-12-16 19:00:00' ) );
check( 'an event after now too: that event\'s time (the same second sorts by id)', '2026-12-16 15:33:00' === Replay::after_events( $ev, '2026-12-15 18:00:00', '2026-12-16 09:00:00' ) );
foreach ( array(
	'the whole note'                              => array( 'received 2026-12-15', '2026-12-15' ),
	'the last part'                               => array( 'bag:abc123def · 3 in · received 2026-12-15', '2026-12-15' ),
	'a middle part'                               => array( 'bag:abc123def · received 2026-12-15 · cost 9.10', '2026-12-15' ),
	'two parts: the first valid one'              => array( 'bag:abc123def · received 2026-12-14 · received 2026-12-15', '2026-12-14' ),
	'two parts, the first not a real date'        => array( 'bag:abc123def · received 2026-13-45 · received 2026-12-15', '2026-12-15' ),
	'inside a word: "not received …"'             => array( 'not received 2026-12-15', '' ),
	'inside a part: "x · not received …"'         => array( 'bag:abc123def · not received 2026-12-15', '' ),
	'a part with trailing text'                   => array( 'received 2026-12-15x', '' ),
	'a part with trailing text, then a part'      => array( 'bag:abc123def · received 2026-12-15 x · cost 9.10', '' ),
	'not a real date'                             => array( 'received 2026-13-45', '' ),
	'no day'                                      => array( 'received ', '' ),
	'another note'                                => array( 'doa', '' ),
	'an empty note'                               => array( '', '' ),
	'a dot with no spaces around it'              => array( 'bag:abc123def·received 2026-12-15', '' ),
) as $what => $case ) {
	check( 'carried_day(), ' . $what . ': "' . $case[1] . '"', $case[1] === Replay::carried_day( $case[0] ), json_encode( array( $case[0], Replay::carried_day( $case[0] ) ) ) );
}
check( 'with_received(): added once, as the last part', 'bag:abc123def · received 2026-12-15' === Replay::with_received( 'bag:abc123def', '2026-12-15' ) && 'received 2026-12-15' === Replay::with_received( '', '2026-12-15' ) && 'received 2026-12-15' === Replay::with_received( 'received 2026-12-15', '2026-12-14' ) );
check( 'a bag note with the day is still a bag note, its inches and cost read as before', array( 'key' => 'abc123def', 'inches' => 3.0, 'cost' => 9.1 ) === Unpack::parse_bag_note( 'bag:abc123def · 3 in · cost 9.10 · received 2026-12-15' ) );

echo "10. The test stand-in store writes \"now\" as the site does\n";
// A test that holds its clock an hour back: the code still writes gmdate() for a bag and a count, and
// the stand-in's own Undo must not go back before them (on the site there is one clock).
list( $s, $o ) = bo_store( array( array( 'Test Goby', 4, null ) ), $today );
$s->clock = gmdate( 'Y-m-d H:i:s', time() - 3600 );
$a = bo_bag( $s, $o, 1, array( 'received' => $today, 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
bo_count( $s, 512, $g, 3 );
$cnt = $s->events( $g );
$u   = $s->undo_event( $s->stay( $g ), end( $cnt ), array( 'actor_id' => 5, 'source' => 'qr' ), $today, $settings );
$s->clock = null;
check( 'clock an hour back: the Undo of the count sorts after it, the group back to 2', is_array( $u ) && 2 === (int) $s->stay( $g )['qty_live'] && bo_in_order( $s, $g ), json_encode( array_column( $s->events( $g ), 'event_at', 'id' ) ) );

echo "11. A bag on a line marked \"did not come\", then its Undo: \"did not come\" again\n";
list( $s, $o ) = bo_store( array( array( 'Test Goby', 2, null ), array( 'Yellow Test Tang', 2, null, '1-2' ) ), $today );
$n = Front_Desk::perform( 'not_came', bo_ctx( $s ), array( 'order_id' => $o, 'line_id' => (int) bo_line( $s, $o, 1 )['id'] ) );
check( 'line 1 marked "did not come"', empty( $n['error'] ) && 0 === bo_line( $s, $o, 1 )['qty_received'] && 'none' === Unpack_Bag::screen( $s, $o, $today, $settings )['lines'][0]['state'], json_encode( $n ) );
$b = bo_bag( $s, $o, 1, array( 'received' => $today, 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
check( '…a bag of it after all: 1 in', empty( $b['error'] ) && 1 === (int) bo_line( $s, $o, 1 )['qty_received'], json_encode( $b ) );
bo_undo( $s, $b['event_ids'] );
check( '…its Undo: the line is "did not come" again (received 0), not "still to unpack"', 0 === bo_line( $s, $o, 1 )['qty_received'] && 'none' === Unpack_Bag::screen( $s, $o, $today, $settings )['lines'][0]['state'], json_encode( bo_line( $s, $o, 1 )['qty_received'] ) );
$c = Front_Desk::perform( 'came_after_all', bo_ctx( $s ), array( 'order_id' => $o, 'line_id' => (int) bo_line( $s, $o, 1 )['id'] ) );
$b = bo_bag( $s, $o, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
bo_undo( $s, $b['event_ids'] );
check( '"It came after all", a bag, its Undo: still to unpack, as it was before that bag', empty( $c['error'] ) && null === bo_line( $s, $o, 1 )['qty_received'] && 'waiting' === Unpack_Bag::screen( $s, $o, $today, $settings )['lines'][0]['state'], json_encode( bo_line( $s, $o, 1 )['qty_received'] ) );
$a = bo_bag( $s, $o, 2, array( 'qty' => 1, 'parts' => array( array( 'tank' => 513, 'qty' => 1 ) ) ) );
bo_undo( $s, $a['event_ids'] );
check( 'a line never marked: its Undo leaves it still to unpack, as before', null === bo_line( $s, $o, 2 )['qty_received'] );
check( 'Unpack::not_came_before(): the latest first bag decides', true === Unpack::not_came_before( array( array( 'id' => 1, 'type' => 'arrival', 'qty' => 1, 'note' => 'bag:abcdef12 · did not come before' ), array( 'id' => 2, 'type' => 'arrival', 'qty' => 1, 'note' => 'bag:abcdef13' ), array( 'id' => 3, 'type' => 'arrival', 'qty' => -1, 'note' => 'undo of #2' ), array( 'id' => 4, 'type' => 'arrival', 'qty' => -1, 'note' => 'undo of #1' ) ) ) && false === Unpack::not_came_before( array( array( 'id' => 1, 'type' => 'arrival', 'qty' => 1, 'note' => 'bag:abcdef12 · did not come before' ), array( 'id' => 2, 'type' => 'arrival', 'qty' => -1, 'note' => 'undo of #1' ), array( 'id' => 3, 'type' => 'arrival', 'qty' => 1, 'note' => 'bag:abcdef13' ), array( 'id' => 4, 'type' => 'arrival', 'qty' => -1, 'note' => 'undo of #3' ) ) ) );

echo "12. A split bag, then a count: its Undo is refused while the count stands\n";
list( $s, $o ) = bo_store( array( array( 'Test Goby', 9, null ) ), $today );
bo_bag( $s, $o, 1, array( 'received' => $today, 'qty' => 3, 'parts' => array( array( 'tank' => 524, 'qty' => 3 ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
$b = bo_bag( $s, $o, 1, array( 'qty' => 4, 'parts' => array( array( 'tank' => 521, 'qty' => 3 ), array( 'tank' => 511, 'qty' => 1 ) ) ) );
bo_count( $s, 524, $g, 5 );
$n = count( $s->events( $g ) );
$u = bo_undo( $s, $b['event_ids'] );
check( 'the bag (split into 521 and 511) after a count: refused, and nothing written (FUZZ-3 seeds 828, 1184)', false !== strpos( (string) ( $u['error'] ?? '' ), 'counted since they came in' ) && $n === count( $s->events( $g ) ) && 5 === (int) $s->stay( $g )['qty_live'] && array( 511 => 1, 521 => 3, 524 => 5 ) === bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ), json_encode( array( $u, bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ) ) ) );

/** History's Undo of one entry of a group (the desk's History tab). */
function bo_history_undo( $store, $stay_id, $event_id ) {
	global $today, $settings;
	$stay = $store->stay( (int) $stay_id, $today, $settings );
	return Admin::stay_undo( $store, $stay, $store->event( (int) $event_id ), array( 'actor_id' => 8, 'source' => 'manual' ), $today, $settings );
}

/** The id of a group's first event of a type (and, when given, a note that starts so). */
function bo_event_id( $store, $stay_id, $type, $note = null ) {
	foreach ( $store->events( (int) $stay_id ) as $event ) {
		if ( $type === $event['type'] && ( null === $note || 0 === strpos( (string) $event['note'], $note ) ) ) {
			return (int) $event['id'];
		}
	}
	return 0;
}

echo "13. History's Undo of a count after which a later bag went in: a step back, the bag stays (REVIEW-3 MUST 1)\n";
list( $s, $o ) = bo_store( array( array( 'Yellow Test Tang', 4, null, '1-2' ) ), $yesterday );
bo_bag( $s, $o, 1, array( 'received' => $yesterday, 'qty' => 1, 'parts' => array( array( 'tank' => 513, 'qty' => 1 ) ) ) );
$g     = (int) bo_line( $s, $o, 1 )['stay_id'];
$first = bo_event_id( $s, $g, 'arrival' );
bo_count( $s, 513, $g, 1 );
$cid = bo_event_id( $s, $g, 'count' );
bo_bag( $s, $o, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 513, 'qty' => 1 ) ) ) );
check( 'bag 1, count 1, bag 2: the group holds 2', 2 === (int) $s->stay( $g )['qty_live'] );
$r = bo_history_undo( $s, $g, $first );
check( '…the Undo of bag 1 is refused while the count stands', '' !== $r['error'] && false !== strpos( $r['error'], 'counted since' ) && 2 === (int) $s->stay( $g )['qty_live'], json_encode( $r ) );
$r = bo_history_undo( $s, $g, $cid );
check( '…History\'s Undo of the COUNT, as the refusal says: still 2 (the count changed nothing; bag 2 stays), the line 2 received', empty( $r['error'] ) && 2 === (int) $s->stay( $g )['qty_live'] && 2 === (int) bo_line( $s, $o, 1 )['qty_received'], json_encode( array( $r, $s->stay( $g )['qty_live'] ) ) );
$r = bo_history_undo( $s, $g, $first );
check( '…then the Undo of bag 1: 1 left (bag 2), Tank 513', empty( $r['error'] ) && 1 === (int) $s->stay( $g )['qty_live'] && array( 513 => 1 ) === bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ), json_encode( array( $r, $s->stay( $g )['qty_live'] ) ) );
// A count that changed the number: its change is taken back, what came after stays.
list( $s, $o ) = bo_store( array( array( 'Test Goby', 6, null ) ), $today );
bo_bag( $s, $o, 1, array( 'received' => $today, 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
bo_count( $s, 512, $g, 3 );
$cid = bo_event_id( $s, $g, 'count' );
bo_bag( $s, $o, 1, array( 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
Front_Desk::perform( 'loss', bo_ctx( $s, 512 ), array( 'stay_id' => $g, 'qty' => 1, 'reason' => 'jumped' ) );
check( 'bag 2, count 3, bag 2, 1 lost: 4', 4 === (int) $s->stay( $g )['qty_live'] );
$r = bo_history_undo( $s, $g, $cid );
check( '…History\'s Undo of the count (+1): 3 — the bag after it and the loss stay', empty( $r['error'] ) && 3 === (int) $s->stay( $g )['qty_live'], json_encode( array( $r, $s->stay( $g )['qty_live'] ) ) );
// The count as the group's last entry: the number before it, as always.
list( $s, $o ) = bo_store( array( array( 'Test Goby', 6, null ) ), $today );
bo_bag( $s, $o, 1, array( 'received' => $today, 'qty' => 3, 'parts' => array( array( 'tank' => 512, 'qty' => 3 ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
$c = bo_count( $s, 512, $g, 1 );
$r = bo_undo( $s, $c['event_ids'] );
check( 'the phone\'s Undo right after a count of 1: back to 3', empty( $r['error'] ) && 3 === (int) $s->stay( $g )['qty_live'], json_encode( array( $c, $r ) ) );
// Two counts: the earlier one is not undone from under the later one.
$c1 = bo_count( $s, 512, $g, 2 );
bo_count( $s, 512, $g, 1 );
$r = bo_history_undo( $s, $g, (int) $c1['event_ids'][0] );
check( 'count 2, then count 1: History\'s Undo of the first count is refused, nothing written', false !== strpos( (string) $r['error'], 'counted again after this count' ) && 1 === (int) $s->stay( $g )['qty_live'], json_encode( $r ) );
$r = bo_undo( $s, $c1['event_ids'] );
check( '…the phone\'s Undo of it too', false !== strpos( (string) ( $r['error'] ?? '' ), 'counted again after this count' ) && 1 === (int) $s->stay( $g )['qty_live'], json_encode( $r ) );
check( 'Replay::count_undo_qty(): a step back, never below 0; without the state now the number before', 3 === Replay::count_undo_qty( 1, array( 'qty_live' => 1 ), array( 'qty_live' => 3 ) ) && 2 === Replay::count_undo_qty( 3, array( 'qty_live' => 1 ), array( 'qty_live' => 4 ) ) && 0 === Replay::count_undo_qty( 5, array( 'qty_live' => 0 ), array( 'qty_live' => 2 ) ) && 1 === Replay::count_undo_qty( 3, array( 'qty_live' => 1 ) ) );

// A count that added fish which are gone since: refused, the loss is undone first (random sequence 186).
list( $s, $o ) = bo_store( array( array( 'Test Goby', 9, null ) ), $today );
bo_bag( $s, $o, 1, array( 'received' => $today, 'qty' => 1, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
bo_count( $s, 511, $g, 3 );
$cid = bo_event_id( $s, $g, 'count' );
Front_Desk::perform( 'loss', bo_ctx( $s, 511 ), array( 'stay_id' => $g, 'qty' => 3, 'reason' => 'jumped' ) );
$n = count( $s->events( $g ) );
$r = bo_history_undo( $s, $g, $cid );
check( 'bag 1, count 3, 3 lost: History\'s Undo of the count is refused (it would go below 0), nothing written', false !== strpos( (string) $r['error'], 'Fewer fish are in this group now than this count added' ) && $n === count( $s->events( $g ) ), json_encode( $r ) );
$r1 = bo_history_undo( $s, $g, bo_event_id( $s, $g, 'loss' ) );
$r2 = bo_history_undo( $s, $g, $cid );
check( '…the loss undone (3), then the count: 1, the bag', empty( $r1['error'] ) && empty( $r2['error'] ) && 1 === (int) $s->stay( $g )['qty_live'], json_encode( array( $r1, $r2, $s->stay( $g )['qty_live'] ) ) );

echo "14. A later bag stored by 0.46.36 under a count (noon of its day, a larger id): its Undo is refused (REVIEW-3 MUST 2)\n";
list( $s, $o ) = bo_store( array( array( 'Test Goby', 6, null ) ), $yesterday );
bo_bag( $s, $o, 1, array( 'received' => $yesterday, 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
bo_count( $s, 512, $g, 3 );
$old = $s->record_event( $g, array( 'type' => 'arrival', 'qty' => 1, 'to_tank_id' => (int) $s->tank_by_number( 512 )['id'], 'note' => 'bag:oldbag0001', 'event_at' => Store::site_noon_utc( $yesterday ), 'actor_id' => 5, 'source' => 'qr' ), $today, $settings );
check( 'the group reads 3, as it did on 0.46.36 (the count stands over the old bag)', 3 === (int) $s->stay( $g )['qty_live'] );
$n = count( $s->events( $g ) );
$r = bo_undo( $s, array( (int) $old['event_id'] ) );
check( '…the phone\'s Undo of the old bag is refused, nothing written, still 3', false !== strpos( (string) ( $r['error'] ?? '' ), 'counted since' ) && $n === count( $s->events( $g ) ) && 3 === (int) $s->stay( $g )['qty_live'], json_encode( $r ) );
$r = bo_history_undo( $s, $g, (int) $old['event_id'] );
check( '…History\'s Undo too', false !== strpos( (string) $r['error'], 'counted since' ) && $n === count( $s->events( $g ) ), json_encode( $r ) );
$r = bo_history_undo( $s, $g, bo_event_id( $s, $g, 'count' ) );
check( '…the count undone first (it sorts after both bags: back to 2)', empty( $r['error'] ) && 2 === (int) $s->stay( $g )['qty_live'], json_encode( array( $r, $s->stay( $g )['qty_live'] ) ) );
$r = bo_history_undo( $s, $g, (int) $old['event_id'] );
check( '…then the old bag: 1, the first bag', empty( $r['error'] ) && 1 === (int) $s->stay( $g )['qty_live'], json_encode( $r ) );
check( 'Replay::sorts_after(): by time, then id', Replay::sorts_after( array( 'id' => 2, 'event_at' => '2026-12-15 10:00:00' ), array( 'id' => 9, 'event_at' => '2026-12-14 18:00:00' ) ) && ! Replay::sorts_after( array( 'id' => 9, 'event_at' => '2026-12-14 18:00:00' ), array( 'id' => 2, 'event_at' => '2026-12-15 10:00:00' ) ) && Replay::sorts_after( array( 'id' => 3, 'event_at' => '2026-12-15 10:00:00' ), array( 'id' => 2, 'event_at' => '2026-12-15 10:00:00' ) ) );

echo "15. History's Undo of a desk check-in whose fish died or were lost: refused until the loss is undone (FUZZ-3 MUST)\n";
list( $s, $o ) = bo_store( array( array( 'Test Goby', 2, null ) ), $today );
$rows = $s->order( $o )['lines'];
$rows[0]['qty_received'] = 1;
$rows[0]['qty_doa']      = 1;
$s->save_order_lines( $o, array( Orders::normalize_line( $rows[0] ) ) );
$ci = Orders::check_in( $s, $s->order( $o ), $today, $settings, $actor, 6, array( 'parts' => array( (int) bo_line( $s, $o, 1 )['id'] => array( array( 'qty' => 1, 'tank_id' => (int) $s->tank_by_number( 511 )['id'] ) ) ) ) );
$g  = (int) bo_line( $s, $o, 1 )['stay_id'];
check( 'desk: 1 arrived, 1 dead on arrival, checked in: 0 live', 1 === count( $ci['created'] ) && 0 === (int) $s->stay( $g )['qty_live'], json_encode( $ci ) );
$arr = bo_event_id( $s, $g, 'arrival' );
$n   = count( $s->events( $g ) );
$r   = bo_history_undo( $s, $g, $arr );
check( '…History\'s Undo of the arrival is refused, nothing written', false !== strpos( (string) $r['error'], 'died, were sold or were moved' ) && $n === count( $s->events( $g ) ), json_encode( $r ) );
$b = bo_bag( $s, $o, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
check( '…the phone\'s next bag of 1 is a fish in the tank (none swallowed)', empty( $b['error'] ) && 1 === array_sum( bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ) ), json_encode( array( $b, bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ) ) ) );
// With a loss at the tank: the loss first, then the arrival.
list( $s, $o ) = bo_store( array( array( 'Yellow Test Tang', 4, 2, '1-2' ) ), $today );
Orders::check_in( $s, $s->order( $o ), $today, $settings, $actor, 6, array( 'parts' => array( (int) bo_line( $s, $o, 1 )['id'] => array( array( 'qty' => 2, 'tank_id' => (int) $s->tank_by_number( 511 )['id'] ) ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
Front_Desk::perform( 'loss', bo_ctx( $s, 511 ), array( 'stay_id' => $g, 'qty' => 2, 'reason' => 'jumped' ) );
$r = bo_history_undo( $s, $g, bo_event_id( $s, $g, 'arrival' ) );
check( 'desk 2 in, 2 lost at the tank: History\'s Undo of the arrival is refused', '' !== (string) $r['error'] && 0 === (int) $s->stay( $g )['qty_live'], json_encode( $r ) );
$r1 = bo_history_undo( $s, $g, bo_event_id( $s, $g, 'loss' ) );
$r2 = bo_history_undo( $s, $g, bo_event_id( $s, $g, 'arrival' ) );
$st = Replay::state( $s->stay( $g ), $s->events( $g ), $today );
check( '…the loss undone, then the arrival: 0 inside, not below', empty( $r1['error'] ) && empty( $r2['error'] ) && 0 === (int) $st['qty_live'] && empty( $st['overdrawn'] ), json_encode( array( $r1, $r2 ) ) );
check( '…the desk then takes the line again (the button is not grey): 2 typed, the same group, 2 in', Admin_Workbook::can_check_in( $s->order( $o ), Orders::emptied_lines( $s, $s->order( $o )['lines'], $today, $settings ) ) && 1 === Admin_Workbook::check_in_lines( $s->order( $o ), Orders::emptied_lines( $s, $s->order( $o )['lines'], $today, $settings ) ) && ! Admin_Workbook::can_check_in( $s->order( $o ) ) );
$again = Orders::check_in( $s, $s->order( $o ), $today, $settings, $actor, 6, array( 'parts' => array( (int) bo_line( $s, $o, 1 )['id'] => array( array( 'qty' => 2, 'tank_id' => (int) $s->tank_by_number( 512 )['id'] ) ) ) ) );
check( '…checked in: 2 in Tank 512', 1 === count( $again['created'] ) && $g === (int) bo_line( $s, $o, 1 )['stay_id'] && 2 === (int) $s->stay( $g )['qty_live'], json_encode( $again ) );
// A hole stored before this version (the arrival undone while its loss stood): the desk does not take that group.
list( $s, $o ) = bo_store( array( array( 'Yellow Test Tang', 4, 3, '1-2' ) ), $today );
Orders::check_in( $s, $s->order( $o ), $today, $settings, $actor, 6, array( 'parts' => array( (int) bo_line( $s, $o, 1 )['id'] => array( array( 'qty' => 3, 'tank_id' => (int) $s->tank_by_number( 511 )['id'] ) ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
Front_Desk::perform( 'loss', bo_ctx( $s, 511 ), array( 'stay_id' => $g, 'qty' => 2, 'reason' => 'jumped' ) );
$arr = bo_event_id( $s, $g, 'arrival' );
$s->record_event( $g, array( 'type' => 'arrival', 'qty' => -3, 'note' => Replay::NOTE_UNDO . $arr, 'actor_id' => 8, 'source' => 'manual' ), $today, $settings );
check( 'a stored hole (3 in, 2 lost, the arrival undone): 0 shown, below 0 inside', 0 === (int) $s->stay( $g )['qty_live'] && ! empty( Replay::state( $s->stay( $g ), $s->events( $g ), $today )['overdrawn'] ) );
$again = Orders::check_in( $s, $s->order( $o ), $today, $settings, $actor, 6 );
check( '…the desk does not take that group again (skipped, as on 0.46.36): no fish written into the hole', array() === Orders::emptied_lines( $s, $s->order( $o )['lines'], $today, $settings ) && 0 === count( $again['created'] ) && ! Admin_Workbook::can_check_in( $s->order( $o ), Orders::emptied_lines( $s, $s->order( $o )['lines'], $today, $settings ) ), json_encode( $again ) );

echo "16. The phone's bag into a group left below 0 inside before 0.46.37: refused, nothing swallowed\n";
list( $s, $o ) = bo_store( array( array( 'Yellow Test Tang', 4, 3, '1-2' ) ), $today );
Orders::check_in( $s, $s->order( $o ), $today, $settings, $actor, 6, array( 'parts' => array( (int) bo_line( $s, $o, 1 )['id'] => array( array( 'qty' => 3, 'tank_id' => (int) $s->tank_by_number( 511 )['id'] ) ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
Front_Desk::perform( 'loss', bo_ctx( $s, 511 ), array( 'stay_id' => $g, 'qty' => 2, 'reason' => 'jumped' ) );
$arr = bo_event_id( $s, $g, 'arrival' );
$s->record_event( $g, array( 'type' => 'arrival', 'qty' => -3, 'note' => Replay::NOTE_UNDO . $arr, 'actor_id' => 8, 'source' => 'manual' ), $today, $settings );
$n = count( $s->events( $g ) );
$b = bo_bag( $s, $o, 1, array( 'qty' => 3, 'parts' => array( array( 'tank' => 512, 'qty' => 3 ) ) ) );
check( 'a stored hole: the phone\'s bag of 3 is refused, nothing written', false !== strpos( (string) ( $b['error'] ?? '' ), 'Undo those on the group\'s History first' ) && $n === count( $s->events( $g ) ) && 0 === array_sum( bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ) ), json_encode( $b ) );
$r = bo_history_undo( $s, $g, bo_event_id( $s, $g, 'loss' ) );
$b = bo_bag( $s, $o, 1, array( 'qty' => 3, 'parts' => array( array( 'tank' => 512, 'qty' => 3 ) ) ) );
check( '…the loss undone in History, then the bag: 3 in Tank 512', empty( $r['error'] ) && empty( $b['error'] ) && array( 512 => 3 ) === bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ), json_encode( array( $r, $b, bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ) ) ) );

echo "17. An event on the group stamped later than now, then a later bag split into two tanks (REVIEW-3 SMALL 1)\n";
list( $s, $o ) = bo_store( array( array( 'Test Goby', 6, null ) ), $yesterday );
bo_bag( $s, $o, 1, array( 'received' => $yesterday, 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
$g = (int) bo_line( $s, $o, 1 )['stay_id'];
$s->record_event( $g, array( 'type' => 'note', 'note' => 'a note', 'event_at' => gmdate( 'Y-m-d H:i:s', time() + 3600 ), 'actor_id' => 5, 'source' => 'manual' ), $today, $settings );
$b = bo_bag( $s, $o, 1, array( 'qty' => 3, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ), array( 'tank' => 523, 'qty' => 2 ) ) ) );
check( 'a note an hour ahead, bag of 3 split 1 + 2: 512 holds 3, 523 holds 2 (5 fish, none made up)', empty( $b['error'] ) && array( 512 => 3, 523 => 2 ) === bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ), json_encode( array( $b, bo_tanks( $s, (int) bo_line( $s, $o, 1 )['id'] ) ) ) );

fh_finish();
