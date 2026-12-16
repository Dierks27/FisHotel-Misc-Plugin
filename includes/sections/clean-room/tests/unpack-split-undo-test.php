<?php
/**
 * The Undo of a split, and the Undo of a bag whose split-off part was
 * counted (0.46.37, fix round 5).
 *
 * A split is three History rows: on the first group "N split off A → B",
 * on the split-off group its arrival, then its move. The tank screen's
 * Undo takes back all three. History's Undo took back only the row it
 * was pressed on: one fish in two tanks, or a fish gone. Now History's
 * Undo of any row of a split takes back the whole split, through the same
 * code as the tank screen's Undo, or refuses and writes nothing.
 *
 * A bag split over two tanks: a count of the split-off part was not
 * seen by the bag's Undo.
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

fh_finish();
