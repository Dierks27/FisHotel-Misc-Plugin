<?php
/**
 * Unpack on the phone (0.46.36) — what the second round of checks
 * found, on the in-memory Store: the order's Start QT late survives an
 * Undo of its first bag; a group that gets fish again later takes the
 * order's late QT start; an arrival is not taken back while fewer of its
 * fish are in the group than it brought (lost, sold or moved since); "did
 * not come" leaves a line checked in at the desk alone.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/unpack-review2-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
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

// As Clean_Room::boot(): every screen's Undo puts a bagged line's counts right — here on the test's store.
$GLOBALS['fh_r2_store'] = null;
add_action(
	'fishotel_cleanroom_event_recorded',
	static function ( $stay_id, $event_id, $data ) {
		if ( $GLOBALS['fh_r2_store'] && Unpack_Bag::wants( (array) $data ) ) {
			Unpack_Bag::after_event( $GLOBALS['fh_r2_store'], (int) $stay_id, $GLOBALS['fh_r2_today'], Settings::get() );
		}
	},
	10,
	3
);
$GLOBALS['fh_r2_today'] = $today;

/** A store with one order: lines [species, ordered, received (null = waiting)]. */
function r2_store( array $lines ) {
	global $today;
	$store = new Fake_Store( array( 21 => 'Blonde Test Tang', 22 => 'Yellow Test Tang', 23 => 'Flame Test Angel' ) );
	$id    = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-14', 'supplier' => 'Reef Supply Co', 'status' => 'ordered', 'received_date' => $today ) ) );
	$rows  = array();
	foreach ( $lines as $line ) {
		$rows[] = Orders::normalize_line( array( 'species' => $line[0], 'qty_ordered' => $line[1], 'qty_received' => $line[2] ?? null, 'unit_price' => 10, 'worth' => 45, 'per_box' => 6 ) );
	}
	$store->save_order_lines( $id, $rows );
	$GLOBALS['fh_r2_store'] = $store;
	return array( $store, $id );
}

function r2_line( $store, $order_id, $no ) {
	return $store->order( $order_id )['lines'][ $no - 1 ];
}

/** A bag as the phone posts it. */
function r2_bag( $store, $order_id, $no, array $fields ) {
	global $today, $settings, $actor;
	$line = r2_line( $store, $order_id, $no );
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

function r2_ctx( $store, $tank = 0 ) {
	global $today, $settings;
	return array(
		'store'    => $store,
		'settings' => $settings,
		'today'    => $today,
		'tank'     => $tank ? $store->tank_by_number( $tank ) : null,
		'base'     => array( 'actor_id' => 5, 'source' => 'qr' ),
	);
}

/** The QT start of every group of a line that holds fish. */
function r2_qt( $store, $order_id, $no ) {
	global $today, $settings;
	$out = array();
	foreach ( $store->stays_for_line( (int) r2_line( $store, $order_id, $no )['id'], $today, $settings ) as $group ) {
		if ( (int) $group['qty_live'] > 0 ) {
			$out[] = (string) $group['qt_start_date'];
		}
	}
	return array_values( array_unique( $out ) );
}

$late = Replay::add_days( $today, 3 );

echo "1. Undo of the first bag keeps the order's Start QT late\n";
list( $s, $o ) = r2_store( array( array( 'Blonde Test Tang', 4 ), array( 'Flame Test Angel', 5 ) ) );
$when = array( 'received' => $today, 'qt_start' => $late );
$a    = r2_bag( $s, $o, 1, array_merge( $when, array( 'qty' => 2, 'parts' => array( array( 'tank' => 511, 'qty' => 2 ) ) ) ) );
check( 'the first bag starts QT late', array( $late ) === r2_qt( $s, $o, 1 ), json_encode( $a ) );
$u = Front_Desk::perform( 'undo', r2_ctx( $s ), array( 'event_ids' => $a['event_ids'] ) );
check( 'its Undo is allowed', empty( $u['error'] ), json_encode( $u ) );
$screen = Unpack_Bag::screen( $s, $o, $today, $settings );
check( 'with no fish of the order in a tank, the phone asks "When did these fish come in?" again (nothing in)', true === $screen['order']['nothingIn'], json_encode( $screen['order'] ) );
// The phone still holds the answer and sends it with the next bag, as with a first bag.
$b = r2_bag( $s, $o, 2, array_merge( $when, array( 'qty' => 3, 'parts' => array( array( 'tank' => 512, 'qty' => 3 ) ) ) ) );
check( 'the next bag (another line) starts QT on the QT start', array( $late ) === r2_qt( $s, $o, 2 ), json_encode( $b ) );
$c = r2_bag( $s, $o, 1, array( 'qty' => 2, 'parts' => array( array( 'tank' => 511, 'qty' => 2 ) ) ) );
check( 'a new bag of the undone line (its emptied group) starts QT on the QT start too', array( $late ) === r2_qt( $s, $o, 1 ), json_encode( $c ) );
check( '…and its answer says so', false !== strpos( (string) ( $c['message'] ?? '' ), 'QT starts' ), (string) ( $c['message'] ?? '' ) );
$screen = Unpack_Bag::screen( $s, $o, $today, $settings );
check( 'the screen shows the order\'s QT start and asks nothing now', $late === $screen['order']['qtStart'] && false === $screen['order']['nothingIn'], json_encode( $screen['order'] ) );
// Undo of that bag takes its QT start note back with it (the whole bag).
$u = Front_Desk::perform( 'undo', r2_ctx( $s ), array( 'event_ids' => $c['event_ids'] ) );
check( 'the Undo of that bag is allowed, and the line is still to unpack', empty( $u['error'] ) && null === r2_line( $s, $o, 1 )['qty_received'], json_encode( $u ) );
// An earlier bag taken back while a later bag's fish stay in the group: the group keeps its QT start.
list( $s, $o ) = r2_store( array( array( 'Blonde Test Tang', 6 ), array( 'Flame Test Angel', 5 ) ) );
$a = r2_bag( $s, $o, 1, array_merge( $when, array( 'qty' => 3, 'parts' => array( array( 'tank' => 511, 'qty' => 3 ) ) ) ) );
$b = r2_bag( $s, $o, 1, array( 'qty' => 3, 'parts' => array( array( 'tank' => 511, 'qty' => 3 ) ) ) );
$u = Front_Desk::perform( 'undo', r2_ctx( $s ), array( 'event_ids' => $a['event_ids'] ) );
check( 'bag 1 (with the QT start) taken back, bag 2\'s 3 fish stay: still QT start ' . $late, empty( $u['error'] ) && array( $late ) === r2_qt( $s, $o, 1 ) && 3 === (int) r2_line( $s, $o, 1 )['qty_received'], json_encode( array( $u, r2_qt( $s, $o, 1 ) ) ) );
$u = Front_Desk::perform( 'undo', r2_ctx( $s ), array( 'event_ids' => $b['event_ids'] ) );
check( '…then bag 2 taken back too: the group is empty, nothing of the order is in', empty( $u['error'] ) && null === r2_line( $s, $o, 1 )['qty_received'] && true === Unpack_Bag::screen( $s, $o, $today, $settings )['order']['nothingIn'], json_encode( $u ) );
// The owner answers "QT starts on Received" on another phone: the answer is honoured.
list( $s, $o ) = r2_store( array( array( 'Blonde Test Tang', 4 ), array( 'Flame Test Angel', 5 ) ) );
$a = r2_bag( $s, $o, 1, array_merge( $when, array( 'qty' => 2, 'parts' => array( array( 'tank' => 511, 'qty' => 2 ) ) ) ) );
Front_Desk::perform( 'undo', r2_ctx( $s ), array( 'event_ids' => $a['event_ids'] ) );
$c = r2_bag( $s, $o, 1, array( 'received' => $today, 'qt_start' => '', 'qty' => 2, 'parts' => array( array( 'tank' => 511, 'qty' => 2 ) ) ) );
check( 'answered again without Start QT late: QT starts on Received', array( $today ) === r2_qt( $s, $o, 1 ), json_encode( $c ) );

echo "2. A group that gets fish again later takes the order's late QT start\n";
list( $s, $o ) = r2_store( array( array( 'Blonde Test Tang', 4 ), array( 'Flame Test Angel', 5 ) ) );
r2_bag( $s, $o, 1, array( 'qty' => 2, 'parts' => array( array( 'tank' => 511, 'qty' => 2 ) ) ) );
$set = Qt_Start::set_for_order( $s, $s->order( $o ), $late, $actor, $today, $settings );
check( 'the order\'s QT start is set (one group holds fish)', '' === $set['error'], json_encode( $set ) );
$d = r2_bag( $s, $o, 2, array( 'qty' => 2, 'dead' => 2 ) );
check( 'a bag of line 2, all dead', '' === (string) ( $d['error'] ?? '' ), json_encode( $d ) );
$e = r2_bag( $s, $o, 2, array( 'qty' => 3, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ), array( 'tank' => 521, 'qty' => 1 ) ) ) );
check( 'the next bag of line 2 (2 into 512, 1 into 521): every group of it starts QT on the order\'s QT start', array( $late ) === r2_qt( $s, $o, 2 ), json_encode( array( $e, r2_qt( $s, $o, 2 ) ) ) );
check( '…and the answer says so', false !== strpos( (string) ( $e['message'] ?? '' ), 'QT starts' ), (string) ( $e['message'] ?? '' ) );
$u = Front_Desk::perform( 'undo', r2_ctx( $s ), array( 'event_ids' => $e['event_ids'] ) );
check( 'its Undo takes the bag back whole (QT start note included)', empty( $u['error'] ) && 2 === (int) r2_line( $s, $o, 2 )['qty_received'], json_encode( array( $u, r2_line( $s, $o, 2 ) ) ) );
// Only a split-off group carries the order's QT start (the line's own group was empty when it was set).
list( $s, $o ) = r2_store( array( array( 'Blonde Test Tang', 6 ), array( 'Flame Test Angel', 5 ) ) );
r2_bag( $s, $o, 1, array( 'qty' => 4, 'parts' => array( array( 'tank' => 511, 'qty' => 2 ), array( 'tank' => 512, 'qty' => 2 ) ) ) );
$own = (int) r2_line( $s, $o, 1 )['stay_id'];
Front_Desk::perform( 'loss', r2_ctx( $s, 511 ), array( 'stay_id' => $own, 'qty' => 2 ) );
$set = Qt_Start::set_for_order( $s, $s->order( $o ), $late, $actor, $today, $settings );
$g   = r2_bag( $s, $o, 1, array( 'qty' => 2, 'parts' => array( array( 'tank' => 513, 'qty' => 2 ) ) ) );
check( 'the line\'s emptied own group filled again takes the QT start its split-off group carries', '' === $set['error'] && array( $late ) === r2_qt( $s, $o, 1 ), json_encode( array( $set, $g, r2_qt( $s, $o, 1 ) ) ) );
$h = r2_bag( $s, $o, 2, array( 'qty' => 1, 'parts' => array( array( 'tank' => 521, 'qty' => 1 ) ) ) );
check( '…and so does the first bag of another line', array( $late ) === r2_qt( $s, $o, 2 ), json_encode( array( $h, r2_qt( $s, $o, 2 ) ) ) );
// A group that holds fish keeps its own QT start: a later bag never changes it.
list( $s, $o ) = r2_store( array( array( 'Blonde Test Tang', 4 ), array( 'Flame Test Angel', 5 ) ) );
r2_bag( $s, $o, 1, array( 'qty' => 2, 'parts' => array( array( 'tank' => 511, 'qty' => 2 ) ) ) );
r2_bag( $s, $o, 2, array( 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
Qt_Start::set( $s, array( (int) r2_line( $s, $o, 1 )['stay_id'] ), $late, $actor, $today, $settings );
$f = r2_bag( $s, $o, 2, array( 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
check( 'a later bag into a group with fish keeps that group\'s QT start (Received here)', array( $today ) === r2_qt( $s, $o, 2 ) && false === strpos( (string) ( $f['message'] ?? '' ), 'QT starts' ), json_encode( array( $f, r2_qt( $s, $o, 2 ) ) ) );

echo "3. The Undo of an earlier bag after fish were lost\n";
list( $s, $o ) = r2_store( array( array( 'Yellow Test Tang', 7 ), array( 'Test Goby', 2 ) ) );
$a   = r2_bag( $s, $o, 1, array( 'qty' => 4, 'parts' => array( array( 'tank' => 511, 'qty' => 4 ) ) ) );
$b   = r2_bag( $s, $o, 1, array( 'qty' => 3, 'parts' => array( array( 'tank' => 511, 'qty' => 3 ) ) ) );
$gid = (int) r2_line( $s, $o, 1 )['stay_id'];
$l   = Front_Desk::perform( 'loss', r2_ctx( $s, 511 ), array( 'stay_id' => $gid, 'qty' => 2 ) );
$m   = Front_Desk::perform( 'move', r2_ctx( $s, 511 ), array( 'stay_id' => $gid, 'to_tank' => 512, 'qty' => 3 ) );
check( 'two bags in 511 (4 and 3), 2 lost, 3 split to 512', empty( $l['error'] ) && empty( $m['error'] ) && 2 === (int) $s->stay( $gid )['qty_live'], json_encode( array( $l, $m ) ) );
$u = Front_Desk::perform( 'undo', r2_ctx( $s ), array( 'event_ids' => $a['event_ids'] ) );
check( 'the phone\'s Undo of bag 1 (4 fish, only 2 left in the group): refused', ! empty( $u['error'] ), json_encode( $u ) );
$live = 0;
foreach ( $s->stays_for_line( (int) r2_line( $s, $o, 1 )['id'], $today, $settings ) as $g ) {
	$live += (int) $g['qty_live'];
}
check( '…nothing changed: 5 fish alive, 7 received', 5 === $live && 7 === (int) r2_line( $s, $o, 1 )['qty_received'], $live . ' ' . json_encode( r2_line( $s, $o, 1 ) ) );
$arrival = $s->event( end( $a['event_ids'] ) );
check( 'the History tab refuses it too', '' !== Admin::undo_refusal( $s->stay( $gid ), $arrival ) );
$u = Front_Desk::perform( 'undo', r2_ctx( $s ), array( 'event_ids' => $b['event_ids'] ) );
check( 'the Undo of bag 2 (3 fish, 2 left): refused as well', ! empty( $u['error'] ), json_encode( $u ) );
// Without the loss and the split, both bags can still be taken back.
list( $s, $o ) = r2_store( array( array( 'Yellow Test Tang', 7 ), array( 'Test Goby', 2 ) ) );
$a = r2_bag( $s, $o, 1, array( 'qty' => 4, 'parts' => array( array( 'tank' => 511, 'qty' => 4 ) ) ) );
$b = r2_bag( $s, $o, 1, array( 'qty' => 3, 'parts' => array( array( 'tank' => 511, 'qty' => 3 ) ) ) );
$u = Front_Desk::perform( 'undo', r2_ctx( $s ), array( 'event_ids' => $a['event_ids'] ) );
check( 'with all 7 fish in the group, bag 1\'s Undo is allowed (3 received now)', empty( $u['error'] ) && 3 === (int) r2_line( $s, $o, 1 )['qty_received'], json_encode( $u ) );
// A bag with a dead fish, taken back whole: still allowed.
$c = r2_bag( $s, $o, 2, array( 'qty' => 2, 'dead' => 1, 'parts' => array( array( 'tank' => 513, 'qty' => 1 ) ) ) );
$u = Front_Desk::perform( 'undo', r2_ctx( $s ), array( 'event_ids' => $c['event_ids'] ) );
check( 'a bag with a dead fish taken back whole (DOA loss first, then the arrival): allowed', empty( $u['error'] ) && null === r2_line( $s, $o, 2 )['qty_received'] && 0 === (int) r2_line( $s, $o, 2 )['qty_doa'], json_encode( array( $u, r2_line( $s, $o, 2 ) ) ) );

echo "4. The History tab's Undo of a bag's arrival while its dead fish stand\n";
list( $s, $o ) = r2_store( array( array( 'Blonde Test Tang', 3 ), array( 'Test Goby', 2 ) ) );
$r   = r2_bag( $s, $o, 1, array( 'qty' => 3, 'dead' => 2, 'parts' => array( array( 'tank' => 523, 'qty' => 1 ) ) ) );
$gid = (int) r2_line( $s, $o, 1 )['stay_id'];
$arrival = $s->event( end( $r['event_ids'] ) );
check( 'the arrival alone: refused while its DOA loss stands', 'arrival' === $arrival['type'] && '' !== Admin::undo_refusal( $s->stay( $gid ), $arrival ), json_encode( $arrival ) );
$loss = $s->event( $r['event_ids'][ count( $r['event_ids'] ) - 2 ] );
$s->undo_event( $s->stay( $gid ), $loss, array( 'actor_id' => 5, 'source' => 'manual' ), $today, $settings );
check( '…once the dead fish are undone, the arrival may go', '' === Admin::undo_refusal( $s->stay( $gid ), $s->event( (int) $arrival['id'] ) ) );
// A desk check-in (one arrival, no bag) keeps the old answer.
list( $s, $o ) = r2_store( array( array( 'Blonde Test Tang', 3, 3 ) ) );
$line = r2_line( $s, $o, 1 );
$s->set_line_counts( (int) $line['id'], 3, 2 );
$desk = Orders::check_in( $s, $s->order( $o ), $today, $settings, array( 'actor_id' => 5, 'source' => 'order' ) );
$gid  = (int) r2_line( $s, $o, 1 )['stay_id'];
$arr  = null;
foreach ( $s->events( $gid ) as $ev ) {
	if ( 'arrival' === $ev['type'] ) {
		$arr = $ev;
	}
}
// 0.46.37: refused too. Until then a desk check-in kept the 0.46.35 answer (not refused): the loss
// stayed, the group held fewer than 0 inside, and the next fish into it filled the hole (FUZZ-3).
check( 'a desk check-in with dead fish: its arrival\'s Undo is refused while the dead fish stand (0.46.37)', $arr && Unpack::undo_short_text() === Admin::undo_refusal( $s->stay( $gid ), $arr ), json_encode( $desk ) );

echo "5. \"Did not come\" leaves a line checked in at the desk alone\n";
list( $s, $o ) = r2_store( array( array( 'Blonde Test Tang', 3, 3 ), array( 'Test Goby', 2 ) ) );
Orders::check_in( $s, $s->order( $o ), $today, $settings, array( 'actor_id' => 5, 'source' => 'order' ), 6, array( 'only_line_ids' => array( (int) r2_line( $s, $o, 1 )['id'] ), 'status' => false ) );
$gid = (int) r2_line( $s, $o, 1 )['stay_id'];
foreach ( $s->events( $gid ) as $ev ) {
	if ( 'arrival' === $ev['type'] ) {
		$s->undo_event( $s->stay( $gid ), $ev, array( 'actor_id' => 5, 'source' => 'manual' ), $today, $settings );
	}
}
check( 'line 1 checked in at the desk (3), its arrival undone in History: the typed 3 stays', 3 === r2_line( $s, $o, 1 )['qty_received'] );
Unpack_Bag::rest_not_came( $s, $o, $today, $settings );
check( '"Done — the rest did not come": line 1 keeps 3, line 2 did not come', 3 === r2_line( $s, $o, 1 )['qty_received'] && 0 === r2_line( $s, $o, 2 )['qty_received'], json_encode( $s->order( $o )['lines'] ) );
$nc = Unpack_Bag::not_came( $s, $o, (int) r2_line( $s, $o, 1 )['id'], false, $today, $settings );
check( '"Did not come" on line 1: refused, the 3 kept', ! empty( $nc['error'] ) && 3 === r2_line( $s, $o, 1 )['qty_received'], json_encode( $nc ) );
$ca = Unpack_Bag::not_came( $s, $o, (int) r2_line( $s, $o, 1 )['id'], true, $today, $settings );
check( '"It came after all" on line 1: refused, the 3 kept', ! empty( $ca['error'] ) && 3 === r2_line( $s, $o, 1 )['qty_received'], json_encode( $ca ) );

echo "6. The QT start card when the groups were received on different days\n";
$card = Qt_Start::card(
	array( 'received_date' => '2026-11-29' ),
	array(
		1 => array( 'status' => 'in_qt', 'qt_start_date' => '2026-11-29', 'qt_start_late' => false, 'checkin_date' => '2026-11-29' ),
		2 => array( 'status' => 'in_qt', 'qt_start_date' => '2026-11-30', 'qt_start_late' => false, 'checkin_date' => '2026-11-30' ),
	),
	'2026-12-02'
);
check( 'two Received days: "on each group\'s Received day", no single day named', 'received' === $card['state'] && false !== strpos( $card['text'], 'each group' ) && false === strpos( $card['text'], '11-29-26' ), $card['text'] );
$card = Qt_Start::card( array( 'received_date' => '2026-11-29' ), array( 1 => array( 'status' => 'in_qt', 'qt_start_date' => '2026-11-29', 'qt_start_late' => false, 'checkin_date' => '2026-11-29' ) ), '2026-12-02' );
check( 'one Received day: the words as before', 'QT started on the Received day (11-29-26).' === $card['text'], $card['text'] );

fh_finish();
