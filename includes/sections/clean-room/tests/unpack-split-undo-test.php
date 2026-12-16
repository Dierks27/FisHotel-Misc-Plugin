<?php
/**
 * The Undo of a split, and the Undo of a bag that a split or a count
 * touched (0.46.37, fix round 5).
 *
 * A split is three History rows: on the first group "N split off A → B",
 * on the split-off group its arrival, then its move. The tank screen's
 * Undo takes back all three. History's Undo took back only the row it
 * was pressed on: one fish in two tanks, or a fish gone. Now History's
 * Undo of any row of a split takes back the whole split, through the same
 * code as the tank screen's Undo, or refuses and writes nothing.
 *
 * A bag split over two tanks: a count of the split-off part was not
 * seen by the bag's Undo. And the Undo of a bag that took an emptied
 * group into another tank left the group in that tank.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/unpack-split-undo-test.php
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

$today     = Replay::date_in_zone( time(), wp_timezone() );
$yesterday = Replay::add_days( $today, -1 );
$settings  = Settings::get();
$actor     = array( 'actor_id' => 5 );

$GLOBALS['fh_su_today'] = $today;
$GLOBALS['fh_su_store'] = null;
add_action(
	'fishotel_cleanroom_event_recorded',
	static function ( $stay_id, $event_id, $data ) {
		if ( $GLOBALS['fh_su_store'] && Unpack_Bag::wants( (array) $data ) ) {
			Unpack_Bag::after_event( $GLOBALS['fh_su_store'], (int) $stay_id, $GLOBALS['fh_su_today'], Settings::get() );
		}
	},
	10,
	3
);

/** A store with one order received $received: lines [species, ordered, received]. */
function su_store( array $lines, $received ) {
	$store = new Fake_Store( array( 22 => 'Yellow Test Tang', 23 => 'Test Goby' ) );
	$id    = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-95', 'supplier' => 'Reef Supply Co', 'status' => 'ordered', 'received_date' => $received ) ) );
	$rows  = array();
	foreach ( $lines as $line ) {
		$rows[] = Orders::normalize_line( array( 'species' => $line[0], 'qty_ordered' => $line[1], 'qty_received' => $line[2] ?? null, 'unit_price' => 10, 'worth' => 45, 'per_box' => 6 ) );
	}
	$store->save_order_lines( $id, $rows );
	$GLOBALS['fh_su_store'] = $store;
	return array( $store, $id );
}

function su_line( $store, $order_id, $no ) {
	return $store->order( $order_id )['lines'][ $no - 1 ];
}

/** A bag as the phone posts it: parts [tank => qty]. */
function su_bag( $store, $order_id, $no, array $parts, $received = '' ) {
	global $today, $settings, $actor;
	$line = su_line( $store, $order_id, $no );
	$own  = ! empty( $line['stay_id'] ) ? Unpack::net_arrived( $store->events( (int) $line['stay_id'] ) ) : 0;
	$rows = array();
	foreach ( $parts as $tank => $qty ) {
		$rows[] = array(
			'tank' => $tank,
			'qty'  => $qty,
		);
	}
	return Unpack_Bag::put(
		$store,
		$order_id,
		array(
			'key'      => 'k' . substr( md5( uniqid( '', true ) ), 0, 10 ),
			'line_id'  => (int) $line['id'],
			'qty'      => array_sum( $parts ),
			'dead'     => 0,
			'seen'     => Unpack::seen_token( $line, $own ),
			'received' => '' !== $received ? $received : $today,
			'parts'    => $rows,
		),
		$actor,
		$today,
		$settings
	);
}

function su_ctx( $store, $tank = 0 ) {
	global $today, $settings;
	return array(
		'store'    => $store,
		'settings' => $settings,
		'today'    => $today,
		'tank'     => $tank > 0 ? $store->tank_by_number( $tank ) : null,
		'base'     => array( 'actor_id' => 5, 'source' => 'qr' ),
	);
}

/** The phone's own Undo (the tank screen's, or the bag's). */
function su_undo( $store, array $ids ) {
	return Front_Desk::perform( 'undo', su_ctx( $store ), array( 'event_ids' => $ids ) );
}

/** The tank screen's Move of part of a group. */
function su_move( $store, $tank, $stay_id, $qty, $to ) {
	return Front_Desk::perform( 'move', su_ctx( $store, $tank ), array( 'stay_id' => (int) $stay_id, 'qty' => (int) $qty, 'to_tank' => (int) $to ) );
}

function su_count( $store, $tank, $stay_id, $count ) {
	return Front_Desk::perform( 'count', su_ctx( $store, $tank ), array( 'stay_id' => (int) $stay_id, 'count' => (int) $count ) );
}

function su_loss( $store, $tank, $stay_id, $qty ) {
	return Front_Desk::perform( 'loss', su_ctx( $store, $tank ), array( 'stay_id' => (int) $stay_id, 'qty' => (int) $qty, 'reason' => 'jumped' ) );
}

/** History's Undo of one row (another person, at the desk). */
function su_history( $store, $event_id ) {
	global $today, $settings;
	$event = $store->event( (int) $event_id );
	$stay  = $store->stay( (int) $event['stay_id'], $today, $settings );
	return Admin::stay_undo( $store, $stay, $event, array( 'actor_id' => 8, 'source' => 'manual' ), $today, $settings );
}

/** Live fish per tank over every group of a line. */
function su_tanks( $store, $line_id ) {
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

/** Every event row of the store (a count that must not change when nothing is written). */
function su_rows( $store ) {
	return count( $store->events );
}

/** The split's three rows after a tank-screen Move of part of a group: first move, sister arrival, sister move. */
function su_split_rows( $store, $first ) {
	$move = 0;
	foreach ( $store->events( (int) $first ) as $event ) {
		if ( 'move' === $event['type'] && 0 === strpos( (string) $event['note'], 'split to #' ) ) {
			$move = (int) $event['id'];
		}
	}
	$sister  = (int) substr( (string) $store->event( $move )['note'], strlen( 'split to #' ) );
	$arrival = 0;
	$smove   = 0;
	foreach ( $store->events( $sister ) as $event ) {
		if ( 'arrival' === $event['type'] && 0 === $arrival ) {
			$arrival = (int) $event['id'];
		}
		if ( 'move' === $event['type'] && 0 === $smove ) {
			$smove = (int) $event['id'];
		}
	}
	return array( $move, $arrival, $smove, $sister );
}

/** Three fish of line 1 into Tank 512 by a bag, then the tank screen's Move of 1 to Tank 513. */
function su_split_case() {
	list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 4, null ) ), $GLOBALS['today'] );
	su_bag( $s, $o, 1, array( 512 => 3 ) );
	$g = (int) su_line( $s, $o, 1 )['stay_id'];
	$m = su_move( $s, 512, $g, 1, 513 );
	return array( $s, $o, $g, $m );
}

echo "1. History's Undo of any row of a split takes back the whole split (FUZZ-4 SHOULD 1)\n";
foreach ( array( 'the first group\'s "1 split off 512 → 513"', 'the split-off group\'s arrival', 'the split-off group\'s move' ) as $which => $label ) {
	list( $s, $o, $g, $m ) = su_split_case();
	$line                  = (int) su_line( $s, $o, 1 )['id'];
	check( 'set-up: 2 in Tank 512, 1 in Tank 513', empty( $m['error'] ) && array( 512 => 2, 513 => 1 ) === su_tanks( $s, $line ), json_encode( su_tanks( $s, $line ) ) );
	$rows = su_split_rows( $s, $g );
	$r    = su_history( $s, $rows[ $which ] );
	check( 'History\'s Undo of ' . $label . ': 3 back in Tank 512, none in 513', empty( $r['error'] ) && array( 512 => 3 ) === su_tanks( $s, $line ), json_encode( array( $r, su_tanks( $s, $line ) ) ) );
	check( '…the line still says 3 received', 3 === (int) su_line( $s, $o, 1 )['qty_received'] );
	check( '…all three rows are undone', Replay::is_undone( $s->events( $g ), $rows[0] ) && Replay::is_undone( $s->events( $rows[3] ), $rows[1] ) && Replay::is_undone( $s->events( $rows[3] ), $rows[2] ) );
	check( '…the message says the whole split was taken back, both tanks named', false !== strpos( (string) $r['message'], 'whole split' ) && false !== strpos( (string) $r['message'], 'Tank 513' ) && false !== strpos( (string) $r['message'], 'Tank 512' ), (string) $r['message'] );
	$again = su_history( $s, $rows[ ( $which + 1 ) % 3 ] );
	check( '…the Undo of another row of it then: already undone, nothing more written', '' !== (string) $again['error'] && array( 512 => 3 ) === su_tanks( $s, $line ), json_encode( $again ) );
}

echo "2. The whole split cannot be taken back: refused, nothing written\n";
$cases = array(
	'counted'   => static function ( $s, $sister ) {
		return su_count( $s, 513, $sister, 2 );
	},
	'a loss'    => static function ( $s, $sister ) {
		return su_loss( $s, 513, $sister, 1 );
	},
	'moved'     => static function ( $s, $sister ) {
		return Front_Desk::perform( 'move', su_ctx( $s, 513 ), array( 'stay_id' => (int) $sister, 'to_tank' => 524 ) );
	},
	'split again' => static function ( $s, $sister ) {
		su_count( $s, 513, $sister, 2 ); // Two fish there, so one can be split off.
		return su_move( $s, 513, $sister, 1, 524 );
	},
);
foreach ( $cases as $what => $after ) {
	list( $s, $o, $g, $m ) = su_split_case();
	$rows                  = su_split_rows( $s, $g );
	$done                  = $after( $s, $rows[3] );
	$line                  = (int) su_line( $s, $o, 1 )['id'];
	$tanks                 = su_tanks( $s, $line );
	$n                     = su_rows( $s );
	foreach ( array( 0, 1, 2 ) as $which ) {
		$r = su_history( $s, $rows[ $which ] );
		check( 'split-off group ' . $what . ' since, History\'s Undo of row ' . ( $which + 1 ) . ': refused, nothing written', '' !== (string) $r['error'] && $n === su_rows( $s ) && $tanks === su_tanks( $s, $line ), json_encode( array( $done, $r, $tanks, su_tanks( $s, $line ) ) ) );
	}
	check( '…the sentence names Tank 513 and says to undo that first', false !== strpos( (string) $r['error'], 'Tank 513' ) && false !== strpos( (string) $r['error'], 'first' ), (string) $r['error'] );
	$u = su_undo( $s, $m['event_ids'] );
	check( '…the tank screen\'s own Undo (the same code) is refused too, nothing written', '' !== (string) ( $u['error'] ?? '' ) && $n === su_rows( $s ), json_encode( $u ) );
}

echo "3. The tank screen's Undo of a split still takes it back\n";
list( $s, $o, $g, $m ) = su_split_case();
$u                     = su_undo( $s, $m['event_ids'] );
check( 'the Undo right after the Move: 3 in Tank 512', empty( $u['error'] ) && array( 512 => 3 ) === su_tanks( $s, (int) su_line( $s, $o, 1 )['id'] ), json_encode( $u ) );

echo "4. A split that came out of an old one-row Undo: the rest of it is taken back\n";
list( $s, $o, $g, $m ) = su_split_case();
$rows                  = su_split_rows( $s, $g );
$line                  = (int) su_line( $s, $o, 1 )['id'];
$s->undo_event( $s->stay( $g ), $s->event( $rows[0] ), array( 'actor_id' => 8, 'source' => 'manual' ), $today, $settings ); // What History wrote before.
check( 'set-up: one fish in two tanks (3 in 512, 1 in 513)', array( 512 => 3, 513 => 1 ) === su_tanks( $s, $line ), json_encode( su_tanks( $s, $line ) ) );
$r = su_history( $s, $rows[1] );
check( 'History\'s Undo of the split-off arrival: the rest is taken back, 3 in 512', empty( $r['error'] ) && array( 512 => 3 ) === su_tanks( $s, $line ), json_encode( array( $r, su_tanks( $s, $line ) ) ) );

list( $s, $o, $g, $m ) = su_split_case();
$rows                  = su_split_rows( $s, $g );
$line                  = (int) su_line( $s, $o, 1 )['id'];
$s->undo_event( $s->stay( $g ), $s->event( $rows[0] ), array( 'actor_id' => 8, 'source' => 'manual' ), $today, $settings ); // What History wrote before.
su_count( $s, 513, $rows[3], 2 );
$n = su_rows( $s );
$r = su_history( $s, $rows[1] );
check( 'the same half-done split, then Tank 513 counted: the rest is refused, names the count and Tank 513, nothing written (REVIEW-5 SMALL 4)', false !== strpos( (string) $r['error'], 'counted' ) && false !== strpos( (string) $r['error'], 'Tank 513' ) && $n === su_rows( $s ), json_encode( $r ) );

echo "5. A split a phone bag made: History says to undo the bag; the bag's row takes back all of it\n";
list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 4, null ), array( 'Test Goby', 2, null ) ), $today );
$b             = su_bag( $s, $o, 1, array( 521 => 2, 513 => 1 ) );
$g             = (int) su_line( $s, $o, 1 )['stay_id'];
$line          = (int) su_line( $s, $o, 1 )['id'];
$rows          = su_split_rows( $s, $g );
$n             = su_rows( $s );
check( 'set-up: the bag of 3, 2 into 521 and 1 into 513', empty( $b['error'] ) && array( 513 => 1, 521 => 2 ) === su_tanks( $s, $line ), json_encode( array( $b, su_tanks( $s, $line ) ) ) );
foreach ( array( 0, 1, 2 ) as $which ) {
	$r = su_history( $s, $rows[ $which ] );
	check( 'History\'s Undo of split row ' . ( $which + 1 ) . ': refused, says to undo the bag, nothing written', false !== strpos( (string) $r['error'], 'bag' ) && $n === su_rows( $s ), json_encode( $r ) );
}
$arrival = 0;
foreach ( $s->events( $g ) as $event ) {
	if ( 'arrival' === $event['type'] && Unpack::is_bag_note( (string) $event['note'] ) ) {
		$arrival = (int) $event['id'];
	}
}
$r = su_history( $s, $arrival );
check( 'History\'s Undo of the bag\'s RECEIVED row: the whole bag back, none in any tank, the line waiting', empty( $r['error'] ) && array() === su_tanks( $s, $line ) && null === su_line( $s, $o, 1 )['qty_received'], json_encode( array( $r, su_tanks( $s, $line ), su_line( $s, $o, 1 )['qty_received'] ) ) );
check( '…its split rows are undone too', Replay::is_undone( $s->events( $g ), $rows[0] ) && Replay::is_undone( $s->events( $rows[3] ), $rows[1] ) && Replay::is_undone( $s->events( $rows[3] ), $rows[2] ) );

echo "6. A split bag, then a count of the split-off part: the bag's Undo is refused (FUZZ-4 SHOULD 2, seed 6175)\n";
list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 4, null ), array( 'Test Goby', 2, null ) ), $today );
su_bag( $s, $o, 2, array( 511 => 1 ) );
$b    = su_bag( $s, $o, 1, array( 521 => 2, 513 => 1 ) );
$g    = (int) su_line( $s, $o, 1 )['stay_id'];
$line = (int) su_line( $s, $o, 1 )['id'];
$rows = su_split_rows( $s, $g );
$c    = su_count( $s, 513, $rows[3], 4 );
$n    = su_rows( $s );
$u    = su_undo( $s, $b['event_ids'] );
check( 'Full recount 4 in Tank 513, then the phone\'s Undo of the bag: refused, nothing written', empty( $c['error'] ) && '' !== (string) ( $u['error'] ?? '' ) && $n === su_rows( $s ) && array( 513 => 4, 521 => 2 ) === su_tanks( $s, $line ), json_encode( array( $u, su_tanks( $s, $line ) ) ) );
check( '…the refusal is the bag\'s counted rule, naming the tank that was counted', 'These fish were counted in Tank 513 since they came in. Undo the count first, then the arrival.' === (string) ( $u['error'] ?? '' ), (string) ( $u['error'] ?? '' ) );
$arrival = 0;
foreach ( $s->events( $g ) as $event ) {
	if ( 'arrival' === $event['type'] && Unpack::is_bag_note( (string) $event['note'] ) ) {
		$arrival = (int) $event['id'];
	}
}
$r = su_history( $s, $arrival );
check( '…History\'s Undo of the bag\'s RECEIVED row: refused, names Tank 513, nothing written', false !== strpos( (string) $r['error'], 'Tank 513' ) && false !== strpos( (string) $r['error'], 'counted' ) && $n === su_rows( $s ), json_encode( $r ) );
$c2 = su_count( $s, 521, $g, 2 );
$n  = su_rows( $s );
$u  = su_undo( $s, $b['event_ids'] );
check( 'the count on the bag\'s own tank (521) still refuses as before', false !== strpos( (string) ( $u['error'] ?? '' ), 'counted' ) && $n === su_rows( $s ), json_encode( $u ) );

echo "7. A count of 0, a bag into another tank, its Undo: the group goes back to its tank (FUZZ-4 seed 2043, READY SHOULD)\n";
list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 4, null ) ), $today );
su_bag( $s, $o, 1, array( 512 => 1 ) );
$g    = (int) su_line( $s, $o, 1 )['stay_id'];
$line = (int) su_line( $s, $o, 1 )['id'];
su_count( $s, 512, $g, 0 );
$cid = 0;
foreach ( $s->events( $g ) as $event ) {
	$cid = 'count' === $event['type'] ? (int) $event['id'] : $cid;
}
$b = su_bag( $s, $o, 1, array( 513 => 1 ) );
check( 'set-up: counted 0, then a bag of 1 into Tank 513 opens the group there', empty( $b['error'] ) && array( 513 => 1 ) === su_tanks( $s, $line ), json_encode( array( $b, su_tanks( $s, $line ) ) ) );
$u = su_undo( $s, $b['event_ids'] );
check( '…the phone\'s Undo of that bag: the empty group stands in Tank 512 again', empty( $u['error'] ) && 512 === (int) $s->stay( $g )['tank_number'] && 0 === (int) $s->stay( $g )['qty_live'], json_encode( array( $u, $s->stay( $g )['tank_number'] ) ) );
$r = su_history( $s, $cid );
check( '…History\'s Undo of the count 0: the fish is back in Tank 512, where it was counted', empty( $r['error'] ) && array( 512 => 1 ) === su_tanks( $s, $line ), json_encode( array( $r, su_tanks( $s, $line ) ) ) );

echo "8. The same through History's Undo of the bag, and the desk's check-in that takes an emptied group again\n";
list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 4, null ) ), $today );
su_bag( $s, $o, 1, array( 512 => 1 ) );
$g = (int) su_line( $s, $o, 1 )['stay_id'];
su_count( $s, 512, $g, 0 );
su_bag( $s, $o, 1, array( 513 => 1 ) );
$last = 0;
foreach ( $s->events( $g ) as $event ) {
	$last = 'arrival' === $event['type'] ? (int) $event['id'] : $last;
}
$r = su_history( $s, $last );
check( 'History\'s Undo of the later bag: the empty group back in Tank 512', empty( $r['error'] ) && 512 === (int) $s->stay( $g )['tank_number'], json_encode( array( $r, $s->stay( $g )['tank_number'] ) ) );

list( $s, $o ) = su_store( array( array( 'Test Goby', 2, 2 ) ), $today );
Orders::check_in( $s, $s->order( $o ), $today, $settings, $actor, 6, array( 'parts' => array( (int) su_line( $s, $o, 1 )['id'] => array( array( 'qty' => 2, 'tank_id' => (int) $s->tank_by_number( 511 )['id'] ) ) ) ) );
$g = (int) su_line( $s, $o, 1 )['stay_id'];
su_history( $s, (int) $s->events( $g )[0]['id'] );
Orders::check_in( $s, $s->order( $o ), $today, $settings, $actor, 6, array( 'parts' => array( (int) su_line( $s, $o, 1 )['id'] => array( array( 'qty' => 2, 'tank_id' => (int) $s->tank_by_number( 621 )['id'] ) ) ) ) );
check( 'the desk: checked in, undone, checked in again into Tank 621: the same group, in 621', $g === (int) su_line( $s, $o, 1 )['stay_id'] && 621 === (int) $s->stay( $g )['tank_number'] && 2 === (int) $s->stay( $g )['qty_live'] );
$last = 0;
foreach ( $s->events( $g ) as $event ) {
	$last = 'arrival' === $event['type'] && (int) $event['qty'] > 0 ? (int) $event['id'] : $last;
}
$r = su_history( $s, $last );
check( '…History\'s Undo of the second check-in: the empty group back in Tank 511', empty( $r['error'] ) && 511 === (int) $s->stay( $g )['tank_number'] && 0 === (int) $s->stay( $g )['qty_live'], json_encode( array( $r, $s->stay( $g )['tank_number'] ) ) );

echo "9. Data from before: the group stands empty in the bag's tank — the count's Undo brings the fish back where they were counted\n";
list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 4, null ) ), $today );
su_bag( $s, $o, 1, array( 512 => 1 ) );
$g    = (int) su_line( $s, $o, 1 )['stay_id'];
$line = (int) su_line( $s, $o, 1 )['id'];
su_count( $s, 512, $g, 0 );
$cid = 0;
foreach ( $s->events( $g ) as $event ) {
	$cid = 'count' === $event['type'] ? (int) $event['id'] : $cid;
}
su_bag( $s, $o, 1, array( 621 => 1 ) );
$last = 0;
foreach ( $s->events( $g ) as $event ) {
	$last = 'arrival' === $event['type'] ? (int) $event['id'] : $last;
}
$s->record_event( $g, array( 'type' => 'arrival', 'qty' => -1, 'note' => Replay::NOTE_UNDO . $last, 'actor_id' => 5, 'source' => 'order' ), $today, $settings ); // The undo as written before: no tank.
check( 'set-up: the empty group stands in Tank 621', 621 === (int) $s->stay( $g )['tank_number'] && 0 === (int) $s->stay( $g )['qty_live'] );
$r = su_history( $s, $cid );
check( 'History\'s Undo of the count 0: the fish is back in Tank 512, where it was counted (until fix round 6 refused with no way out)', empty( $r['error'] ) && array( 512 => 1 ) === su_tanks( $s, $line ), json_encode( array( $r, su_tanks( $s, $line ) ) ) );
$undo_row = $s->event( (int) $r['ok']['event_id'] );
check( '…its row reads "recount: 1 · the fish back in Tank 512 (undo)"', 'recount: 1 · the fish back in Tank 512 (undo)' === Admin::event_text( $undo_row ), Admin::event_text( $undo_row ) );
check( 'the History row of an Undo that put the group back reads "the group back in Tank 512"', '1 received · the group back in Tank 512 (undo)' === Admin::event_text( array( 'type' => 'arrival', 'qty' => -1, 'to_tank_number' => 512, 'note' => Replay::NOTE_UNDO . '7' ) ), Admin::event_text( array( 'type' => 'arrival', 'qty' => -1, 'to_tank_number' => 512, 'note' => Replay::NOTE_UNDO . '7' ) ) );
check( 'Replay::arrival_undo_tank(): only the arrival that opened an emptied group elsewhere, and only when the group ends empty', 11 === Replay::arrival_undo_tank( array( 'qty' => 1, 'to_tank_id' => 12 ), array( 'tank_id' => 11, 'qty_live' => 0 ), array( 'tank_id' => 12, 'qty_live' => 1 ) ) && null === Replay::arrival_undo_tank( array( 'qty' => 1, 'to_tank_id' => 12 ), array( 'tank_id' => 11, 'qty_live' => 2 ), array( 'tank_id' => 12, 'qty_live' => 3 ) ) && null === Replay::arrival_undo_tank( array( 'qty' => 1, 'to_tank_id' => 12 ), array( 'tank_id' => 11, 'qty_live' => 0 ), array( 'tank_id' => 12, 'qty_live' => 2 ) ) && null === Replay::arrival_undo_tank( array( 'qty' => 1, 'to_tank_id' => 12 ), array( 'tank_id' => 11, 'qty_live' => 0 ), array( 'tank_id' => 13, 'qty_live' => 1 ) ) && null === Replay::arrival_undo_tank( array( 'qty' => 1, 'to_tank_id' => 12 ), array( 'tank_id' => 11, 'qty_live' => 0 ), array() ) );

echo "10. A count's Undo never puts fish in a tank they were not counted in (fix round 6, B)\n";
/** The count's id on a group (the latest that is not an undo). */
function su_count_id( $store, $stay_id ) {
	$cid = 0;
	foreach ( $store->events( (int) $stay_id ) as $event ) {
		$cid = 'count' === $event['type'] && 0 !== strpos( (string) $event['note'], Replay::NOTE_UNDO ) ? (int) $event['id'] : $cid;
	}
	return $cid;
}
/** 1 fish into 511, moved to temporary tank 901, counted 0 there, a bag into 621, the phone's Undo of that bag. */
function su_temp_case() {
	global $today;
	list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 4, null ) ), $today );
	$slot  = $s->tank_by_number( 901 );
	$setup = $s->insert_setup( array( 'tank_id' => (int) $slot['id'], 'slot' => 1, 'kind' => 'quarantine', 'start_date' => $today ) );
	su_bag( $s, $o, 1, array( 511 => 1 ) );
	$g = (int) su_line( $s, $o, 1 )['stay_id'];
	Front_Desk::perform( 'move', su_ctx( $s, 511 ), array( 'stay_id' => $g, 'to_tank' => 901 ) );
	$c = su_count( $s, 901, $g, 0 );
	$b = su_bag( $s, $o, 1, array( 621 => 1 ) );
	su_undo( $s, $b['event_ids'] );
	return array( $s, $o, $g, (int) su_line( $s, $o, 1 )['id'], $c, $setup );
}
list( $s, $o, $g, $line, $c ) = su_temp_case();
check( 'set-up: the empty group stands in Tank 621 (a temporary tank is not written on the bag\'s undo row)', 621 === (int) $s->stay( $g )['tank_number'] && 0 === (int) $s->stay( $g )['qty_live'], json_encode( $s->stay( $g )['tank_number'] ) );
$r = su_history( $s, su_count_id( $s, $g ) );
check( 'History\'s Undo of the count 0 made in temporary tank 901 (still set up): the fish is back in 901 (FUZZ-5 SHOULD 1)', empty( $r['error'] ) && array( 901 => 1 ) === su_tanks( $s, $line ), json_encode( array( $r, su_tanks( $s, $line ) ) ) );
list( $s, $o, $g, $line, $c ) = su_temp_case();
$u = su_undo( $s, $c['event_ids'] );
check( '…the tank screen\'s own Undo of that count: the same, back in 901 (it put the fish in 621 before)', empty( $u['error'] ) && array( 901 => 1 ) === su_tanks( $s, $line ), json_encode( array( $u, su_tanks( $s, $line ) ) ) );
list( $s, $o, $g, $line, $c, $setup ) = su_temp_case();
$s->close_setup( $setup );
$n = su_rows( $s );
$r = su_history( $s, su_count_id( $s, $g ) );
$u = su_undo( $s, $c['event_ids'] );
check( 'the temporary tank taken down since: History refuses, names a way out, nothing written', false !== strpos( (string) $r['error'], 'Add fish already here' ) && false !== strpos( (string) $r['error'], 'Tank 901' ) && $n === su_rows( $s ), (string) $r['error'] );
check( '…and the tank screen\'s own Undo refuses the same way', (string) $r['error'] === (string) ( $u['error'] ?? '' ) && $n === su_rows( $s ), json_encode( $u ) );
check( '…and the phone is not told to keep its Undo: no other Undo can bring the tank back (fix round 8)', empty( $u['keep_undo'] ), json_encode( $u ) );

// B2: a count of 0, then a bag of the line into another tank that stays.
list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 6, null ) ), $today );
su_bag( $s, $o, 1, array( 511 => 2 ) );
$g    = (int) su_line( $s, $o, 1 )['stay_id'];
$line = (int) su_line( $s, $o, 1 )['id'];
$c    = su_count( $s, 511, $g, 0 );
su_bag( $s, $o, 1, array( 621 => 3 ) );
$n = su_rows( $s );
$r = su_history( $s, su_count_id( $s, $g ) );
$u = su_undo( $s, $c['event_ids'] );
$words = 'This group was counted in Tank 511 and now holds 3 fish in Tank 621. Undoing the count would add 2 fish to Tank 621. If those 2 fish are in Tank 511, use Add fish already here on Tank 511. If they are in Tank 621, do a Full recount there. Nothing was changed.';
check( 'count 0 in 511, a later bag of 3 into 621, History\'s Undo of the count: refused with both tanks and both ways out, nothing written (REVIEW-5 SHOULD 1)', $words === (string) $r['error'] && $n === su_rows( $s ) && array( 621 => 3 ) === su_tanks( $s, $line ), (string) $r['error'] );
check( '…the tank screen\'s own Undo of the count: the same words, nothing written', $words === (string) ( $u['error'] ?? '' ) && $n === su_rows( $s ), json_encode( $u ) );
check( '…and the phone keeps its Undo: an Undo of what came after can clear it (fix round 8)', ! empty( $u['keep_undo'] ), json_encode( $u ) );
$a = Front_Desk::perform( 'existing', su_ctx( $s, 511 ), array( 'species' => 'Yellow Test Tang', 'qty' => 2, 'unknown' => 1 ) );
check( '…the first way out works: Add fish already here on Tank 511 puts 2 there', empty( $a['error'] ) && ! empty( $a['stay_id'] ) && 511 === (int) $s->stay( (int) $a['stay_id'] )['tank_number'] && 2 === (int) $s->stay( (int) $a['stay_id'] )['qty_live'], json_encode( $a ) );

// After a whole move of the group since the count, the fish went with it.
list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 6, null ) ), $today );
su_bag( $s, $o, 1, array( 511 => 3 ) );
$g    = (int) su_line( $s, $o, 1 )['stay_id'];
$line = (int) su_line( $s, $o, 1 )['id'];
su_count( $s, 511, $g, 1 );
Front_Desk::perform( 'move', su_ctx( $s, 511 ), array( 'stay_id' => $g, 'to_tank' => 611 ) );
$r = su_history( $s, su_count_id( $s, $g ) );
check( 'count 3 → 1 in 511, the group moved whole to 611, the count\'s Undo: 3 in 611 (as before)', empty( $r['error'] ) && array( 611 => 3 ) === su_tanks( $s, $line ), json_encode( array( $r, su_tanks( $s, $line ) ) ) );

// FUZZ-5 SMALL 1: count 0, a bag into 621, the group moved to 611 with the bag's fish, the bag undone.
list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 6, null ) ), $today );
su_bag( $s, $o, 1, array( 511 => 1 ) );
$g    = (int) su_line( $s, $o, 1 )['stay_id'];
$line = (int) su_line( $s, $o, 1 )['id'];
su_count( $s, 511, $g, 0 );
$cid = su_count_id( $s, $g );
su_bag( $s, $o, 1, array( 621 => 1 ) );
Front_Desk::perform( 'move', su_ctx( $s, 621 ), array( 'stay_id' => $g, 'to_tank' => 611 ) );
$last = 0;
foreach ( $s->events( $g ) as $event ) {
	$last = 'arrival' === $event['type'] && (int) $event['qty'] > 0 ? (int) $event['id'] : $last;
}
$r1 = su_history( $s, $last );
$r2 = su_history( $s, $cid );
check( 'count 0 in 511, a bag into 621 moved on to 611, the bag undone, then the count\'s Undo: the fish is back in 511 (it was in 611)', empty( $r1['error'] ) && empty( $r2['error'] ) && array( 511 => 1 ) === su_tanks( $s, $line ), json_encode( array( $r1, $r2, su_tanks( $s, $line ) ) ) );

$ways = array(
	Unpack::count_replaced_text(),
	Unpack::count_short_text(),
	Unpack::count_elsewhere_text( 511, 621, 3, 2 ),
	Unpack::count_elsewhere_text( 511, 621, 3, -2 ),
	Unpack::count_tank_closed_text( 901, 621 ),
	Unpack::count_tank_gone_text( 621 ),
	Unpack::undo_counted_text(),
	Unpack::undo_counted_split_text( 513 ),
	Unpack::loss_counted_text(),
	Unpack::split_changed_text( array( 'type' => 'count' ), 513 ),
);
$named = true;
foreach ( $ways as $text ) {
	$named = $named && ( false !== strpos( $text, 'Undo ' ) || false !== strpos( $text, 'Add fish already here' ) || false !== strpos( $text, 'Full recount' ) );
}
check( 'every refusal sentence about a count names a way out (Undo …, Add fish already here, Full recount)', $named, json_encode( $ways ) );
check( 'Replay::count_undo_elsewhere(): null while the group stands where it was counted', null === Replay::count_undo_elsewhere( array(), array( array( 'id' => 1, 'type' => 'arrival', 'qty' => 2, 'to_tank_id' => 5, 'event_at' => '2026-12-01 10:00:00' ), array( 'id' => 2, 'type' => 'count', 'qty' => 0, 'event_at' => '2026-12-01 11:00:00' ) ), 2, '2026-12-02' ) );
check( '…and gives the counted tank, the tank now and what the Undo adds when it stands empty elsewhere', array( 'counted' => 5, 'tank' => 5, 'now' => 6, 'live' => 0, 'change' => 2, 'at' => 2 ) === Replay::count_undo_elsewhere( array(), array( array( 'id' => 1, 'type' => 'arrival', 'qty' => 2, 'to_tank_id' => 5, 'event_at' => '2026-12-01 10:00:00' ), array( 'id' => 2, 'type' => 'count', 'qty' => 0, 'event_at' => '2026-12-01 11:00:00' ), array( 'id' => 3, 'type' => 'arrival', 'qty' => 1, 'to_tank_id' => 6, 'event_at' => '2026-12-01 12:00:00' ), array( 'id' => 4, 'type' => 'arrival', 'qty' => -1, 'note' => Replay::NOTE_UNDO . '3', 'event_at' => '2026-12-01 13:00:00' ) ), 2, '2026-12-02' ) );

echo "12. A count's Undo with an entry stamped later than now (a clock that went back; REVIEW-5 SMALL 1)\n";
list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 6, null ) ), $today );
su_bag( $s, $o, 1, array( 512 => 3 ) );
$g = (int) su_line( $s, $o, 1 )['stay_id'];
su_count( $s, 512, $g, 5 );
$cid = su_count_id( $s, $g );
$s->record_event( $g, array( 'actor_id' => 5, 'source' => 'qr', 'type' => 'loss', 'qty' => 1, 'note' => 'jumped', 'event_at' => gmdate( 'Y-m-d H:i:s', time() + 600 ) ), $today, $settings );
$r = su_history( $s, $cid );
check( '3 in, recount 5, a loss stamped 10 minutes ahead, History\'s Undo of the count: 2 (the step back from 4)', empty( $r['error'] ) && 2 === (int) $s->stay( $g )['qty_live'], json_encode( array( $r['error'], $s->stay( $g )['qty_live'] ) ) );

echo "11. History's Undo: what it did is said on the reloaded page (flash)\n";
list( $s, $o, $g, $m ) = su_split_case();
$rows = su_split_rows( $s, $g );
$r    = su_history( $s, $rows[0] );
check( 'the whole split: kept for the reloaded page', empty( $r['error'] ) && true === $r['flash'], json_encode( $r ) );
list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 4, null ) ), $today );
su_bag( $s, $o, 1, array( 512 => 2, 513 => 1 ) );
$g = (int) su_line( $s, $o, 1 )['stay_id'];
$a = 0;
foreach ( $s->events( $g ) as $event ) {
	$a = 'arrival' === $event['type'] && 0 === $a ? (int) $event['id'] : $a;
}
$r = su_history( $s, $a );
check( 'the whole bag: kept for the reloaded page', empty( $r['error'] ) && true === $r['flash'], json_encode( $r ) );
list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 4, null ) ), $today );
su_bag( $s, $o, 1, array( 512 => 3 ) );
$g = (int) su_line( $s, $o, 1 )['stay_id'];
su_loss( $s, 512, $g, 1 );
$lost = 0;
foreach ( $s->events( $g ) as $event ) {
	$lost = 'loss' === $event['type'] ? (int) $event['id'] : $lost;
}
$r = su_history( $s, $lost );
check( 'one row: kept for the reloaded page', empty( $r['error'] ) && true === $r['flash'] && 0 === strpos( (string) $r['message'], 'Undone.' ), json_encode( $r ) );
$r = su_history( $s, $lost );
check( 'a refusal is not (it is shown at once)', '' !== (string) $r['error'] && false === $r['flash'], json_encode( $r ) );
$view = (string) file_get_contents( dirname( __DIR__ ) . '/views/events.php' );
check( 'the History tab shows the kept words (views/tabs.php, included by views/events.php)', false !== strpos( $view, "views/tabs.php" ) && false !== strpos( (string) file_get_contents( dirname( __DIR__ ) . '/views/tabs.php' ), '$flash' ) );

echo "13. A loss under a later count: the refusal names both ways out, and both work (fix round 7)\n";
foreach ( array( 'History' => 'history', 'the tank screen' => 'phone' ) as $who => $how ) {
	foreach ( array( 'undo the count', 'a new Full recount' ) as $way ) {
		list( $s, $o ) = su_store( array( array( 'Yellow Test Tang', 6, null ) ), $today );
		su_bag( $s, $o, 1, array( 512 => 4 ) );
		$g    = (int) su_line( $s, $o, 1 )['stay_id'];
		$line = (int) su_line( $s, $o, 1 )['id'];
		$lr   = su_loss( $s, 512, $g, 1 );
		$lost = 0;
		foreach ( $s->events( $g ) as $event ) {
			$lost = 'loss' === $event['type'] ? (int) $event['id'] : $lost;
		}
		su_count( $s, 512, $g, 3 );
		$n = $s->events;
		$r = 'history' === $how ? su_history( $s, $lost ) : Front_Desk::perform( 'undo', su_ctx( $s, 512 ), array( 'event_ids' => (array) $lr['event_ids'] ) );
		check( '4 in, 1 lost, a Full recount of 3, ' . $who . '\'s Undo of the loss: refused, nothing written, the words name the count\'s Undo and a new Full recount', Unpack::loss_counted_text() === (string) ( $r['error'] ?? '' ) && $n === $s->events && false !== strpos( (string) $r['error'], 'Undo the count first' ) && false !== strpos( (string) $r['error'], 'Full recount' ), json_encode( $r ) );
		check( '…the words (fix round 8): a new Full recount is offered for a wrong number only, never as a second way to clear this Undo', 'This group was counted after this entry. Undo the count first, then this one. If only the number of fish is wrong, do a new Full recount instead.' === (string) ( $r['error'] ?? '' ), (string) ( $r['error'] ?? '' ) );
		if ( 'undo the count' === $way ) {
			$w1 = su_history( $s, su_count_id( $s, $g ) );
			$w2 = su_history( $s, $lost );
			check( '…' . $way . ', then the loss: 4 in Tank 512', empty( $w1['error'] ) && empty( $w2['error'] ) && array( 512 => 4 ) === su_tanks( $s, $line ), json_encode( array( $w1, $w2, su_tanks( $s, $line ) ) ) );
		} else {
			$w = su_count( $s, 512, $g, 4 ); // The "lost" fish was hiding: count what is there.
			check( '…' . $way . ' of 4 instead: 4 in Tank 512, nothing undone', empty( $w['error'] ) && array( 512 => 4 ) === su_tanks( $s, $line ) && ! Replay::is_undone( $s->events( $g ), $lost ), json_encode( array( $w, su_tanks( $s, $line ) ) ) );
		}
	}
}

fh_finish();
