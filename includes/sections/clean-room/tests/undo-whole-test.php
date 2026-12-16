<?php
/**
 * An Undo of several rows is whole or not at all (0.46.37, fix rounds 6 and 7).
 *
 * The refusal table: every kind of Undo crossed with every later thing
 * that can stand between the act and its Undo. For each cell the Undo is
 * either refused with nothing written (the events are the same before
 * and after), or done whole: every row of it undone, no group below 0
 * inside, every group's fish moved by exactly what the Undo takes back,
 * and every group that holds fish in the tank it should be in.
 *
 * Kinds of Undo:
 *   P1 the phone's Undo of a bag            P2 the phone's Undo of a bag split over two tanks
 *   T1 the tank screen's Undo of a move     T2 … of a split (Move of part)     T3 … of a count
 *   H1 History's Undo of a desk check-in's RECEIVED row
 *   H2 … of a bag's RECEIVED row            H3 … of a split bag's RECEIVED row
 *   H4 H5 H6 … of each of a split's three rows (the first group's, the split-off arrival, its move)
 *   H7 … of a count                         H8 … of a loss
 * Later things: none, a dead fish in the bag (doa), a loss, a sale, a
 * shipment, a whole move, a hand split, a count on the same group, a
 * count on the split-off group, a further bag.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/undo-whole-test.php
 * (prints one line per cell: R = refused, D = done).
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

$GLOBALS['fh_uw_today'] = $today;
$GLOBALS['fh_uw_store'] = null;
add_action(
	'fishotel_cleanroom_event_recorded',
	static function ( $stay_id, $event_id, $data ) {
		if ( $GLOBALS['fh_uw_store'] && Unpack_Bag::wants( (array) $data ) ) {
			Unpack_Bag::after_event( $GLOBALS['fh_uw_store'], (int) $stay_id, $GLOBALS['fh_uw_today'], Settings::get() );
		}
	},
	10,
	3
);

/** A store with one order: line 1 Yellow Test Tang × 9 (received $received: null = not yet). */
function uw_store( $received = null, $doa = null ) {
	$store = new Fake_Store( array( 22 => 'Yellow Test Tang' ) );
	$id    = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-96', 'supplier' => 'Reef Supply Co', 'status' => 'ordered', 'received_date' => $GLOBALS['today'] ) ) );
	$store->save_order_lines( $id, array( Orders::normalize_line( array( 'species' => 'Yellow Test Tang', 'qty_ordered' => 9, 'qty_received' => $received, 'qty_doa' => $doa, 'unit_price' => 10, 'worth' => 45, 'per_box' => 6 ) ) ) );
	$GLOBALS['fh_uw_store'] = $store;
	return array( $store, $id );
}

function uw_line( $store, $order_id ) {
	return $store->order( $order_id )['lines'][0];
}

/** A bag as the phone posts it: parts [tank => live fish], $dead more. */
function uw_bag( $store, $order_id, array $parts, $dead = 0 ) {
	global $today, $settings;
	$line = uw_line( $store, $order_id );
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
			'qty'      => array_sum( $parts ) + $dead,
			'dead'     => $dead,
			'seen'     => Unpack::seen_token( $line, $own ),
			'received' => $today,
			'parts'    => $rows,
		),
		array( 'actor_id' => 5 ),
		$today,
		$settings
	);
}

function uw_ctx( $store, $tank = 0 ) {
	global $today, $settings;
	return array(
		'store'    => $store,
		'settings' => $settings,
		'today'    => $today,
		'tank'     => $tank > 0 ? $store->tank_by_number( $tank ) : null,
		'base'     => array( 'actor_id' => 5, 'source' => 'qr' ),
	);
}

function uw_act( $store, $act, $tank, array $raw ) {
	return Front_Desk::perform( $act, uw_ctx( $store, $tank ), $raw );
}

function uw_history( $store, $event_id ) {
	global $today, $settings;
	$event = $store->event( (int) $event_id );
	$stay  = $store->stay( (int) $event['stay_id'], $today, $settings );
	return Admin::stay_undo( $store, $stay, $event, array( 'actor_id' => 8, 'source' => 'manual' ), $today, $settings );
}

/** Every group of the line: id => array( live, tank number, below 0 ). */
function uw_groups( $store, $line_id ) {
	global $today, $settings;
	$out = array();
	foreach ( $store->stays_for_line( (int) $line_id, $today, $settings ) as $stay ) {
		$state                     = Replay::state( $stay, $store->events( (int) $stay['id'] ), $today );
		$out[ (int) $stay['id'] ] = array( (int) $stay['qty_live'], (int) $stay['tank_number'], ! empty( $state['overdrawn'] ) );
	}
	ksort( $out );
	return $out;
}

function uw_last( $store, $stay_id, $type, $note = null ) {
	$id = 0;
	foreach ( $store->events( (int) $stay_id ) as $event ) {
		if ( $type === $event['type'] && 0 !== strpos( (string) $event['note'], Replay::NOTE_UNDO ) && ( null === $note || 0 === strpos( (string) $event['note'], $note ) ) ) {
			$id = (int) $event['id'];
		}
	}
	return $id;
}

/** The split's three rows (the newest split of the group): first move, split-off arrival, split-off move, split-off group. */
function uw_split_rows( $store, $first ) {
	$move = uw_last( $store, $first, 'move', 'split to #' );
	if ( ! $move ) {
		return array( 0, 0, 0, 0 );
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

/**
 * Sets up the act a kind undoes. Returns store, order, line, group, the
 * fish rows the Undo takes back, the split-off group (0 when none), and
 * the Undo itself (a closure).
 */
function uw_setup( $kind, $doa ) {
	global $today, $settings;
	$dead = $doa ? 1 : 0;
	if ( 'H1' === $kind ) {
		list( $s, $o ) = uw_store( 4 + $dead, $doa ? 1 : null );
		$line          = uw_line( $s, $o );
		Orders::check_in( $s, $s->order( $o ), $today, $settings, array( 'actor_id' => 5 ), 6, array( 'parts' => array( (int) $line['id'] => array( array( 'qty' => 4, 'tank_id' => (int) $s->tank_by_number( 512 )['id'] ) ) ) ) );
		$g = (int) uw_line( $s, $o )['stay_id'];
		$a = uw_last( $s, $g, 'arrival' );
		return array( $s, $o, (int) $line['id'], $g, array( $a ), 0, static function () use ( $s, $a ) {
			return uw_history( $s, $a );
		} );
	}
	list( $s, $o ) = uw_store();
	$split_bag     = in_array( $kind, array( 'P2', 'H3' ), true );
	$b             = uw_bag( $s, $o, $split_bag ? array( 512 => 3, 513 => 1 ) : array( 512 => 4 ), $dead );
	$line          = (int) uw_line( $s, $o )['id'];
	$g             = (int) uw_line( $s, $o )['stay_id'];
	$arrival       = uw_last( $s, $g, 'arrival' );
	$rows          = uw_split_rows( $s, $g );
	switch ( $kind ) {
		case 'P1':
		case 'P2':
			$fish = array( $arrival );
			if ( $dead ) {
				$fish[] = uw_last( $s, $g, 'loss' );
			}
			if ( 'P2' === $kind ) {
				$fish = array_merge( $fish, array_slice( $rows, 0, 3 ) );
			}
			$ids = (array) $b['event_ids'];
			return array( $s, $o, $line, $g, $fish, 'P2' === $kind ? $rows[3] : 0, static function () use ( $s, $ids ) {
				return uw_act( $s, 'undo', 0, array( 'event_ids' => $ids ) );
			} );
		case 'H2':
		case 'H3':
			$fish = array( $arrival );
			if ( 'H3' === $kind ) {
				$fish = array_merge( $fish, array_slice( $rows, 0, 3 ) );
			}
			return array( $s, $o, $line, $g, $fish, 'H3' === $kind ? $rows[3] : 0, static function () use ( $s, $arrival ) {
				return uw_history( $s, $arrival );
			} );
		case 'T1':
			$m  = uw_act( $s, 'move', 512, array( 'stay_id' => $g, 'to_tank' => 523 ) );
			$id = uw_last( $s, $g, 'move' );
			return array( $s, $o, $line, $g, array( $id ), 0, static function () use ( $s, $m ) {
				return uw_act( $s, 'undo', 0, array( 'event_ids' => (array) $m['event_ids'] ) );
			} );
		case 'T2':
		case 'H4':
		case 'H5':
		case 'H6':
			$m    = uw_act( $s, 'move', 512, array( 'stay_id' => $g, 'qty' => 1, 'to_tank' => 513 ) );
			$rows = uw_split_rows( $s, $g );
			$fish = array_slice( $rows, 0, 3 );
			if ( 'T2' === $kind ) {
				return array( $s, $o, $line, $g, $fish, $rows[3], static function () use ( $s, $m ) {
					return uw_act( $s, 'undo', 0, array( 'event_ids' => (array) $m['event_ids'] ) );
				} );
			}
			$row = $rows[ array_search( $kind, array( 'H4', 'H5', 'H6' ), true ) ];
			return array( $s, $o, $line, $g, $fish, $rows[3], static function () use ( $s, $row ) {
				return uw_history( $s, $row );
			} );
		case 'T3':
		case 'H7':
			$c  = uw_act( $s, 'count', 512, array( 'stay_id' => $g, 'count' => 5 ) );
			$id = uw_last( $s, $g, 'count' );
			if ( 'T3' === $kind ) {
				return array( $s, $o, $line, $g, array( $id ), 0, static function () use ( $s, $c ) {
					return uw_act( $s, 'undo', 0, array( 'event_ids' => (array) $c['event_ids'] ) );
				} );
			}
			return array( $s, $o, $line, $g, array( $id ), 0, static function () use ( $s, $id ) {
				return uw_history( $s, $id );
			} );
		case 'H8':
			uw_act( $s, 'loss', 512, array( 'stay_id' => $g, 'qty' => 1, 'reason' => 'jumped' ) );
			$id = uw_last( $s, $g, 'loss', 'jumped' );
			return array( $s, $o, $line, $g, array( $id ), 0, static function () use ( $s, $id ) {
				return uw_history( $s, $id );
			} );
	}
	return null;
}

/** The later thing. False when it does not fit the cell (nothing done). */
function uw_later( $what, $s, $o, $g, $sister ) {
	global $today, $settings;
	$stay = $s->stay( $g, $today, $settings );
	$tank = (int) $stay['tank_number'];
	$live = (int) $stay['qty_live'];
	switch ( $what ) {
		case 'none':
		case 'doa':
			return true;
		case 'loss':
			return $live >= 1 && empty( uw_act( $s, 'loss', $tank, array( 'stay_id' => $g, 'qty' => 1, 'reason' => 'jumped' ) )['error'] );
		case 'sale':
			return $live >= 1 && empty( uw_act( $s, 'sold', $tank, array( 'stay_id' => $g, 'qty' => 1 ) )['error'] );
		case 'shipment':
			return $live >= 1 && (bool) $s->record_event( $g, array( 'type' => 'sold', 'qty' => 1, 'note' => 'order:4321 item:77', 'actor_id' => 0, 'source' => 'order' ), $today, $settings );
		case 'move':
			return $live >= 1 && empty( uw_act( $s, 'move', $tank, array( 'stay_id' => $g, 'to_tank' => 524 ) )['error'] );
		case 'split':
			return $live >= 2 && empty( uw_act( $s, 'move', $tank, array( 'stay_id' => $g, 'qty' => 1, 'to_tank' => 521 ) )['error'] );
		case 'count':
			return $live >= 1 && empty( uw_act( $s, 'count', $tank, array( 'stay_id' => $g, 'count' => $live - 1 ) )['error'] );
		case 'count_off':
			if ( $sister <= 0 ) {
				return false;
			}
			$off = $s->stay( $sister, $today, $settings );
			return empty( uw_act( $s, 'count', (int) $off['tank_number'], array( 'stay_id' => $sister, 'count' => (int) $off['qty_live'] + 1 ) )['error'] );
		case 'bag':
			return empty( uw_bag( $s, $o, array( $tank > 0 ? $tank : 512 => 1 ) )['error'] );
	}
	return false;
}

/** What each fish row's Undo moves on its group (the expected change). */
function uw_expected( $s, array $fish ) {
	global $today, $settings;
	$out = array();
	foreach ( $fish as $id ) {
		$event = $s->event( (int) $id );
		$sid   = (int) $event['stay_id'];
		$qty   = (int) $event['qty'];
		switch ( (string) $event['type'] ) {
			case 'arrival':
				$out[ $sid ] = ( $out[ $sid ] ?? 0 ) - $qty;
				break;
			case 'loss':
			case 'sold':
				$out[ $sid ] = ( $out[ $sid ] ?? 0 ) + $qty;
				break;
			case 'move':
				$out[ $sid ] = ( $out[ $sid ] ?? 0 ) + max( 0, $qty );
				break;
			case 'count':
				$stay        = $s->stay( $sid, $today, $settings );
				$before      = $s->state_before( $stay, (int) $id, $today, $settings );
				$now         = Replay::state( $stay, $stay['events'], $today );
				$out[ $sid ] = ( $out[ $sid ] ?? 0 ) + Replay::count_undo_qty( $qty, $before, $now ) - (int) $now['qty_live'];
				break;
		}
	}
	return $out;
}

$kinds  = array( 'P1', 'P2', 'T1', 'T2', 'T3', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'H7', 'H8' );
$laters = array( 'none', 'doa', 'loss', 'sale', 'shipment', 'move', 'split', 'count', 'count_off', 'bag' );
// Cells 0.46.36 refused or that must refuse: a split bag taken back while a dead or lost fish, or a later hand split, stands (REVIEW-5 MUST 1).
$must_refuse = array( 'H3 doa', 'H3 loss', 'H3 split', 'P2 loss', 'P2 split', 'P1 split', 'H2 split', 'H1 split', 'H3 sale', 'H3 shipment', 'P2 sale', 'P2 shipment', 'H8 count', 'T1 move' );
$answers     = array();

echo "The refusal table: every kind of Undo × every later thing\n";
foreach ( $kinds as $kind ) {
	foreach ( $laters as $later ) {
		$set = uw_setup( $kind, 'doa' === $later );
		list( $s, $o, $line, $g, $fish, $sister, $undo ) = $set;
		if ( ! uw_later( $later, $s, $o, $g, $sister ) ) {
			$answers[ $kind . ' ' . $later ] = '-';
			continue;
		}
		$before_events = $s->events;
		$before        = uw_groups( $s, $line );
		$expect        = uw_expected( $s, $fish );
		$from_tank     = 'T1' === $kind ? (int) $s->event( $fish[0] )['from_tank_number'] : 0;
		$r             = $undo();
		$error         = (string) ( $r['error'] ?? '' );
		$cell          = $kind . ' ' . $later;
		$after         = uw_groups( $s, $line );
		if ( '' !== $error ) {
			$answers[ $cell ] = 'R ' . $error;
			check( $cell . ': refused, nothing written', $before_events === $s->events, $error );
			continue;
		}
		$answers[ $cell ] = 'D ' . (string) ( $r['message'] ?? '' );
		check( $cell . ': done — must not be', ! in_array( $cell, $must_refuse, true ), json_encode( array( $before, $after ) ) );
		$all = true;
		foreach ( $fish as $id ) {
			$event = $s->event( (int) $id );
			$all   = $all && Replay::is_undone( $s->events( (int) $event['stay_id'] ), (int) $id );
		}
		check( $cell . ': done — every row of it undone (never half)', $all );
		$ok = true;
		foreach ( $after as $sid => $row ) {
			$ok = $ok && ! $row[2];
			$ok = $ok && $row[0] === max( 0, ( $before[ $sid ][0] ?? 0 ) + ( $expect[ $sid ] ?? 0 ) );
			if ( $row[0] > 0 ) {
				$want = $from_tank > 0 && $sid === $g ? $from_tank : ( $before[ $sid ][1] ?? 0 );
				$ok   = $ok && $row[1] === $want;
			}
		}
		check( $cell . ': done — no group below 0, each group moved by what the Undo takes back, in its tank', $ok, json_encode( array( $before, $after, $expect, $r ) ) );
	}
}

echo "\nThe three shapes of REVIEW-5 MUST 1, each with its way out\n";
// 1. A bag of 4, 1 dead, 2 into 512 and 1 into 513: History's "Undo the bag instead".
$set = uw_setup( 'H3', true );
list( $s, $o, $line, $g ) = $set;
$arrival = uw_last( $s, $g, 'arrival' );
$n       = $s->events;
$r       = uw_history( $s, $arrival );
check( 'a dead fish: refused, says to undo that first, nothing written', Unpack::undo_short_text() === (string) $r['error'] && $n === $s->events, json_encode( $r ) );
$r = uw_history( $s, uw_last( $s, $g, 'loss' ) );
check( '…the way out: History\'s Undo of the DOA row goes through', empty( $r['error'] ), json_encode( $r ) );
$r = uw_history( $s, $arrival );
$all = uw_groups( $s, $line );
check( '…then the bag\'s RECEIVED row takes back the whole bag: no fish anywhere, nobody below 0, the line waits', empty( $r['error'] ) && array( 0 ) === array_values( array_unique( array_column( $all, 0 ) ) ) && ! in_array( true, array_column( $all, 2 ), true ) && null === uw_line( $s, $o )['qty_received'], json_encode( array( $r, $all ) ) );
// 2. A fish lost after the bag.
$set = uw_setup( 'H3', false );
list( $s, $o, $line, $g ) = $set;
uw_later( 'loss', $s, $o, $g, 0 );
$arrival = uw_last( $s, $g, 'arrival' );
$n       = $s->events;
$r       = uw_history( $s, $arrival );
check( 'a loss after the bag: refused, nothing written', Unpack::undo_short_text() === (string) $r['error'] && $n === $s->events, json_encode( $r ) );
uw_history( $s, uw_last( $s, $g, 'loss', 'jumped' ) );
$r = uw_history( $s, $arrival );
check( '…after the loss\'s Undo, the whole bag goes', empty( $r['error'] ) && array( 0 ) === array_values( array_unique( array_column( uw_groups( $s, $line ), 0 ) ) ), json_encode( $r ) );
// 3. A hand split after the bag: History's Undo and the phone's Undo alike.
foreach ( array( 'H3' => 'History', 'P2' => 'the phone' ) as $kind => $who ) {
	$set = uw_setup( $kind, false );
	list( $s, $o, $line, $g, $fish, $sister, $undo ) = $set;
	uw_later( 'split', $s, $o, $g, $sister );
	$before = uw_groups( $s, $line );
	$n      = $s->events;
	$r      = $undo();
	check( 'a hand split after the bag, ' . $who . '\'s Undo: refused with the split sentence, nothing written, nobody moved', Unpack::split_on_text() === (string) ( $r['error'] ?? '' ) && $n === $s->events && $before === uw_groups( $s, $line ), json_encode( $r ) );
}
list( $s, $o, $line, $g ) = uw_setup( 'H3', false );
uw_later( 'split', $s, $o, $g, 0 );
$hand = uw_split_rows( $s, $g );
$r    = uw_history( $s, $hand[0] );
check( '…the way out: History\'s Undo of the hand split takes it back whole', empty( $r['error'] ) && false !== strpos( (string) $r['message'], 'whole split' ), json_encode( $r ) );
$r = uw_history( $s, uw_last( $s, $g, 'arrival' ) );
check( '…then the bag goes whole, and the message says the bag with its split', empty( $r['error'] ) && false !== strpos( (string) $r['message'], 'the bag of 4' ) && array( 0 ) === array_values( array_unique( array_column( uw_groups( $s, $line ), 0 ) ) ), json_encode( $r ) );

echo "\nA desk check-in whose group a count lowered (REVIEW-5 SMALL 3)\n";
list( $s, $o, $line, $g, $fish ) = uw_setup( 'H1', false );
uw_later( 'count', $s, $o, $g, 0 );
$n = $s->events;
$r = uw_history( $s, $fish[0] );
check( 'History\'s Undo of the check-in: refused with the count\'s words ("Undo the count first"), nothing written', Unpack::undo_counted_text() === (string) $r['error'] && $n === $s->events, json_encode( $r ) );
$r1 = uw_history( $s, uw_last( $s, $g, 'count' ) );
$r2 = uw_history( $s, $fish[0] );
check( '…the way out: the count\'s Undo, then the check-in\'s: no fish left, nobody below 0', empty( $r1['error'] ) && empty( $r2['error'] ) && array( array( 0, 512, false ) ) === array_values( uw_groups( $s, $line ) ), json_encode( array( $r1, $r2, uw_groups( $s, $line ) ) ) );
list( $s, $o, $line, $g, $fish ) = uw_setup( 'H1', false );
uw_later( 'loss', $s, $o, $g, 0 );
$r = uw_history( $s, $fish[0] );
check( 'a loss instead: still "died, were sold or were moved"', Unpack::undo_short_text() === (string) $r['error'], json_encode( $r ) );

echo "\nA loss, dead row, sale or shipment after an arrival, and a later bag of the line (fix round 7)\n";
// The rule: the Undo of an arrival is refused, nothing written, while a row that took fish out of its
// group stands after it and is not in this Undo. Another bag's fish never fill the gap. The way out:
// undo that row first, then the arrival — the later bag's fish stay, in their tank.
/** The row that took fish out, for a taker: loss (jumped), doa (the bag's own), sale, shipment. */
function uw_taker_row( $s, $g, $taker ) {
	switch ( $taker ) {
		case 'loss':
			return uw_last( $s, $g, 'loss', 'jumped' );
		case 'doa':
			return uw_last( $s, $g, 'loss', Orders::DOA_NOTE );
		case 'sale':
			$id = 0;
			foreach ( $s->events( (int) $g ) as $event ) {
				if ( 'sold' === $event['type'] && 0 !== strpos( (string) $event['note'], Replay::NOTE_UNDO ) && 0 !== strpos( (string) $event['note'], 'order:' ) ) {
					$id = (int) $event['id'];
				}
			}
			return $id;
		case 'shipment':
			return uw_last( $s, $g, 'sold', 'order:' );
	}
	return 0;
}
$pair_answers = array();
foreach ( array( 'P1', 'P2', 'H1', 'H2', 'H3' ) as $kind ) {
	foreach ( array( 'loss bag', 'bag loss', 'doa bag', 'sale bag', 'bag sale', 'shipment bag', 'bag shipment' ) as $pair ) {
		list( $first, $second ) = explode( ' ', $pair );
		$taker                  = 'bag' === $first ? $second : $first;
		$set                    = uw_setup( $kind, 'doa' === $taker );
		list( $s, $o, $line, $g, $fish, $sister, $undo ) = $set;
		$tank = (int) $s->stay( $g, $today, $settings )['tank_number'];
		$ok   = true;
		foreach ( array( $first, $second ) as $what ) {
			$ok = $ok && ( 'doa' === $what || uw_later( $what, $s, $o, $g, $sister ) );
		}
		$cell = $kind . ' ' . $pair;
		if ( ! $ok ) {
			$pair_answers[ $cell ] = '-';
			check( $cell . ': the steps went in', false );
			continue;
		}
		$n      = $s->events;
		$before = uw_groups( $s, $line );
		$r      = $undo();
		$error  = (string) ( $r['error'] ?? '' );
		if ( 'doa' === $taker && in_array( $kind, array( 'P1', 'P2' ), true ) ) {
			// The phone's own Undo sends the bag's dead row with it: whole, the later bag's fish stay.
			$pair_answers[ $cell ] = '' === $error ? 'D ' . (string) ( $r['message'] ?? '' ) : 'R ' . $error;
			$groups                = uw_groups( $s, $line );
			check( $cell . ': the phone\'s own Undo with its dead row goes through whole; the later bag\'s 1 fish stays in Tank ' . $tank, '' === $error && array( 1, $tank, false ) === $groups[ $g ] && 1 === array_sum( array_column( $groups, 0 ) ) && ! in_array( true, array_column( $groups, 2 ), true ), json_encode( array( $r, $before, $groups ) ) );
			continue;
		}
		$pair_answers[ $cell ] = '' === $error ? 'D ' . (string) ( $r['message'] ?? '' ) : 'R ' . $error;
		check( $cell . ': refused with the "took fish out" words, nothing written', Unpack::undo_taken_text() === $error && $n === $s->events, json_encode( array( $r, $before, uw_groups( $s, $line ) ) ) );
		if ( in_array( $kind, array( 'P1', 'P2' ), true ) ) {
			check( $cell . ': the phone is told to keep its Undo (keep_undo) for the second press', ! empty( $r['keep_undo'] ), json_encode( $r ) );
		}
		// The way out the words name: History's Undo of that row, then the arrival's Undo again.
		$w1 = uw_history( $s, uw_taker_row( $s, $g, $taker ) );
		$w2 = $undo();
		$groups = uw_groups( $s, $line );
		$all    = true;
		foreach ( $fish as $id ) {
			$event = $s->event( (int) $id );
			$all   = $all && Replay::is_undone( $s->events( (int) $event['stay_id'] ), (int) $id );
		}
		check( $cell . ': the way out (undo the ' . $taker . ' row, then the arrival) works: every row of the arrival undone, the later bag\'s 1 fish in Tank ' . $tank . ', no other fish, nobody below 0', empty( $w1['error'] ) && empty( $w2['error'] ) && $all && array( 1, $tank, false ) === $groups[ $g ] && 1 === array_sum( array_column( $groups, 0 ) ) && ! in_array( true, array_column( $groups, 2 ), true ), json_encode( array( $w1, $w2, $groups ) ) );
	}
}

list( $s, $o, $line, $g, $fish, $sister, $undo ) = uw_setup( 'P1', false );
$r = Front_Desk::perform( 'undo', array_merge( uw_ctx( $s ), array( 'base' => array( 'actor_id' => 6, 'source' => 'qr' ) ) ), array( 'event_ids' => $fish ) );
check( 'an Undo that can never go through (another person\'s entry on the phone): no keep_undo, the phone drops its Undo', '' !== (string) ( $r['error'] ?? '' ) && empty( $r['keep_undo'] ), json_encode( $r ) );

echo "\nA later bag alone, and a loss BEFORE the arrival, never block it\n";
foreach ( array( 'P1', 'P2', 'H1', 'H2', 'H3' ) as $kind ) {
	list( $s, $o, $line, $g, $fish, $sister, $undo ) = uw_setup( $kind, false );
	$tank = (int) $s->stay( $g, $today, $settings )['tank_number'];
	uw_later( 'bag', $s, $o, $g, $sister );
	$r      = $undo();
	$groups = uw_groups( $s, $line );
	check( $kind . ' bag: a later bag alone — the Undo goes through, the later bag\'s 1 fish stays in Tank ' . $tank, empty( $r['error'] ) && array( 1, $tank, false ) === $groups[ $g ] && 1 === array_sum( array_column( $groups, 0 ) ), json_encode( array( $r, $groups ) ) );
}
foreach ( array( 'phone' => true, 'History' => false ) as $who => $phone ) {
	list( $s, $o ) = uw_store();
	uw_bag( $s, $o, array( 512 => 2 ) );
	$line = (int) uw_line( $s, $o )['id'];
	$g    = (int) uw_line( $s, $o )['stay_id'];
	uw_later( 'loss', $s, $o, $g, 0 );
	$b2 = uw_bag( $s, $o, array( 512 => 2 ) );
	$a2 = uw_last( $s, $g, 'arrival' );
	$r  = $phone ? uw_act( $s, 'undo', 0, array( 'event_ids' => (array) $b2['event_ids'] ) ) : uw_history( $s, $a2 );
	check( 'a bag, a loss, a second bag: ' . $who . '\'s Undo of the second bag goes through (the loss sorts before it): 1 fish left in Tank 512', empty( $r['error'] ) && array( $g => array( 1, 512, false ) ) === uw_groups( $s, $line ), json_encode( array( $r, uw_groups( $s, $line ) ) ) );
}

echo "\nThe shapes of REVIEW-6 MUST 1 and FUZZ-6 MUST 1 / 2\n";
// FUZZ-6 seed 54068: 5 in the group, then a bag of 4 with 3 dead and 1 split into 513; History's Undo of that bag.
foreach ( array( 'with a split' => array( 512 => 0, 513 => 1 ), 'no split' => array( 512 => 1 ) ) as $what => $parts ) {
	list( $s, $o ) = uw_store();
	uw_bag( $s, $o, array( 512 => 5 ) );
	$line = (int) uw_line( $s, $o )['id'];
	$g    = (int) uw_line( $s, $o )['stay_id'];
	uw_bag( $s, $o, array_filter( $parts ), 3 );
	$a2     = uw_last( $s, $g, 'arrival' );
	$n      = $s->events;
	$before = uw_groups( $s, $line );
	$r      = uw_history( $s, $a2 );
	check( '5 in Tank 512, then a bag of 4 with 3 dead (' . $what . '): History\'s Undo of that bag is refused, nothing written, every group as it was', Unpack::undo_taken_text() === (string) ( $r['error'] ?? '' ) && $n === $s->events && $before === uw_groups( $s, $line ), json_encode( array( $r, uw_groups( $s, $line ) ) ) );
	$w1     = uw_history( $s, uw_last( $s, $g, 'loss', Orders::DOA_NOTE ) );
	$w2     = uw_history( $s, $a2 );
	$groups = uw_groups( $s, $line );
	check( '…the way out: the DOA row, then the bag: 5 in Tank 512, nothing anywhere else', empty( $w1['error'] ) && empty( $w2['error'] ) && array( 5, 512, false ) === $groups[ $g ] && 5 === array_sum( array_column( $groups, 0 ) ), json_encode( array( $w1, $w2, $groups ) ) );
}

echo "\nAnother bag's own dead fish never block the Undo of a bag (fix round 8)\n";
// A bag or a desk check-in writes its dead fish as a "doa" loss in the same request as its arrival. Those
// fish came out of that bag's own number, never out of another arrival of the group: while that other
// arrival stands, its own dead row does not stop the Undo of an earlier or later bag. The bag's OWN dead
// row (unless it is in the same Undo), a dead row whose own arrival was undone, a "dead on arrival" loss
// made by hand on the tank screen, a loss of any other reason, a sale or a shipment still do.
/** Bag 1 of a kind (P1/P2 phone, H2/H3 History, H1 desk check-in) with $dead1 dead, then bag 2 into 512. */
function uw_two( $kind, $dead1, array $parts2, $dead2 ) {
	global $today, $settings;
	if ( 'H1' === $kind ) {
		list( $s, $o ) = uw_store( 3 + $dead1, $dead1 ? $dead1 : null );
		$line          = uw_line( $s, $o );
		Orders::check_in( $s, $s->order( $o ), $today, $settings, array( 'actor_id' => 5 ), 6, array( 'parts' => array( (int) $line['id'] => array( array( 'qty' => 3, 'tank_id' => (int) $s->tank_by_number( 512 )['id'] ) ) ) ) );
		$ids = array();
	} else {
		list( $s, $o ) = uw_store();
		$b1            = uw_bag( $s, $o, in_array( $kind, array( 'P2', 'H3' ), true ) ? array( 512 => 2, 513 => 1 ) : array( 512 => 3 ), $dead1 );
		$ids           = (array) $b1['event_ids'];
	}
	$line = (int) uw_line( $s, $o )['id'];
	$g    = (int) uw_line( $s, $o )['stay_id'];
	$a1   = uw_last( $s, $g, 'arrival' );
	$d1   = $dead1 ? uw_last( $s, $g, 'loss', Orders::DOA_NOTE ) : 0;
	$b2   = uw_bag( $s, $o, $parts2, $dead2 );
	check( $kind . ': bag 2 went in', empty( $b2['error'] ), json_encode( $b2 ) );
	$undo = in_array( $kind, array( 'P1', 'P2' ), true )
		? static function () use ( $s, $ids ) {
			return uw_act( $s, 'undo', 0, array( 'event_ids' => $ids ) );
		}
		: static function () use ( $s, $a1 ) {
			return uw_history( $s, $a1 );
		};
	return array( $s, $o, $line, $g, $a1, $d1, $b2, $undo );
}
/** The line's numbers: received, dead. */
function uw_line_nums( $s, $o ) {
	$l = uw_line( $s, $o );
	return array( null === $l['qty_received'] ? null : (int) $l['qty_received'], null === $l['qty_doa'] ? null : (int) $l['qty_doa'] );
}
$who = array(
	'P1' => 'the phone\'s own Undo',
	'P2' => 'the phone\'s own Undo (split bag)',
	'H2' => 'History\'s Undo',
	'H3' => 'History\'s Undo (split bag)',
	'H1' => 'History\'s Undo of a desk check-in',
);
foreach ( $who as $kind => $name ) {
	// (a) Bag 1 no dead; bag 2 of 3 with 1 dead, 2 into 512. By hand: 512 holds 3 + 3 − 1 (split: 2 + 2,
	// 1 in 513). The Undo of bag 1 leaves bag 2: 3 − 1 = 2 in 512, nothing in 513; the line 3 received, 1 dead.
	list( $s, $o, $line, $g, $a1, $d1, $b2, $undo ) = uw_two( $kind, 0, array( 512 => 2 ), 1 );
	$r      = $undo();
	$groups = uw_groups( $s, $line );
	check( '(a) ' . $name . ' of bag 1, bag 2 had 1 dead fish: goes through; bag 2\'s 2 live fish stay in Tank 512, nothing else; the line 3 received, 1 dead', empty( $r['error'] ) && array( 2, 512, false ) === $groups[ $g ] && 2 === array_sum( array_column( $groups, 0 ) ) && ! in_array( true, array_column( $groups, 2 ), true ) && array( 3, 1 ) === uw_line_nums( $s, $o ), json_encode( array( $r, $groups, uw_line_nums( $s, $o ) ) ) );
	// (b) Bag 2 all dead (2 of 2). By hand: the Undo of bag 1 leaves 2 − 2 = 0; the line 2 received, 2 dead.
	list( $s, $o, $line, $g, $a1, $d1, $b2, $undo ) = uw_two( $kind, 0, array(), 2 );
	$r      = $undo();
	$groups = uw_groups( $s, $line );
	check( '(b) ' . $name . ' of bag 1, bag 2 all dead: goes through; no live fish anywhere, nobody below 0; the line 2 received, 2 dead', empty( $r['error'] ) && 0 === array_sum( array_column( $groups, 0 ) ) && ! in_array( true, array_column( $groups, 2 ), true ) && array( 2, 2 ) === uw_line_nums( $s, $o ), json_encode( array( $r, $groups, uw_line_nums( $s, $o ) ) ) );
	// (c) Bag 1 with 1 dead (3 live + 1), bag 2 of 3 with 1 dead (2 into 512). By hand: the whole of bag 1
	// gone leaves 2 in 512; the line 3 received, 1 dead. The phone's own Undo sends bag 1's dead row with
	// it; History's Undo of the RECEIVED row alone is refused because of bag 1's OWN dead row, and the way
	// out (that row: 512 back to 3 + 1 + 2 + … , then the arrival) leaves bag 2 whole.
	list( $s, $o, $line, $g, $a1, $d1, $b2, $undo ) = uw_two( $kind, 1, array( 512 => 2 ), 1 );
	$n = $s->events;
	$r = $undo();
	if ( in_array( $kind, array( 'P1', 'P2' ), true ) ) {
		$groups = uw_groups( $s, $line );
		check( '(c) ' . $name . ' of bag 1 with its own dead row, bag 2 with 1 dead: goes through; 2 left in Tank 512; the line 3 received, 1 dead', empty( $r['error'] ) && array( 2, 512, false ) === $groups[ $g ] && 2 === array_sum( array_column( $groups, 0 ) ) && array( 3, 1 ) === uw_line_nums( $s, $o ), json_encode( array( $r, $groups, uw_line_nums( $s, $o ) ) ) );
	} else {
		check( '(c) ' . $name . ' of bag 1\'s RECEIVED row alone, bag 1 and bag 2 each with 1 dead: refused (bag 1\'s own dead row), nothing written', Unpack::undo_taken_text() === (string) ( $r['error'] ?? '' ) && $n === $s->events, json_encode( $r ) );
		$w1     = uw_history( $s, $d1 );
		$w2     = $undo();
		$groups = uw_groups( $s, $line );
		check( '(c) ' . $name . ': the way out (bag 1\'s dead row, then bag 1) leaves bag 2 whole: 2 in Tank 512, the line 3 received, 1 dead', empty( $w1['error'] ) && empty( $w2['error'] ) && array( 2, 512, false ) === $groups[ $g ] && 2 === array_sum( array_column( $groups, 0 ) ) && array( 3, 1 ) === uw_line_nums( $s, $o ), json_encode( array( $w1, $w2, $groups, uw_line_nums( $s, $o ) ) ) );
	}
	// (d) Bag 1, bag 2 with 1 dead, then a real loss: refused as in round 7.
	list( $s, $o, $line, $g, $a1, $d1, $b2, $undo ) = uw_two( $kind, 0, array( 512 => 2 ), 1 );
	uw_later( 'loss', $s, $o, $g, 0 );
	$n = $s->events;
	$r = $undo();
	check( '(d) ' . $name . ' of bag 1, bag 2 with 1 dead, then a fish lost: refused, nothing written', Unpack::undo_taken_text() === (string) ( $r['error'] ?? '' ) && $n === $s->events, json_encode( $r ) );
	// (e) Bag 2's arrival undone but its dead row left standing (old data: 0.46.36's History did that).
	list( $s, $o, $line, $g, $a1, $d1, $b2, $undo ) = uw_two( $kind, 0, array( 512 => 2 ), 1 );
	$a2 = uw_last( $s, $g, 'arrival' );
	$s->undo_event( $s->stay( $g, $today, $settings ), $s->event( $a2 ), array( 'actor_id' => 8, 'source' => 'manual' ), $today, $settings );
	check( '(e) ' . $name . ': bag 2\'s arrival undone, its dead row left (built directly)', Replay::is_undone( $s->events( $g ), $a2 ) && ! Replay::is_undone( $s->events( $g ), uw_last( $s, $g, 'loss', Orders::DOA_NOTE ) ) );
	$n = $s->events;
	$r = $undo();
	check( '(e) ' . $name . ' of bag 1 while a dead row whose own bag was undone stands: refused (fewer fish than bag 1 brought), nothing written', Unpack::undo_short_text() === (string) ( $r['error'] ?? '' ) && $n === $s->events, json_encode( $r ) );
	// …and with a bag 3 of 2 after it, so the group holds more than bag 1 brought: still refused, by that dead row.
	$b3 = uw_bag( $s, $o, array( 512 => 2 ) );
	$n  = $s->events;
	$r  = $undo();
	check( '(e) ' . $name . ' of bag 1, the orphan dead row and a bag 3 after it: refused with the "took fish out" words, nothing written', empty( $b3['error'] ) && Unpack::undo_taken_text() === (string) ( $r['error'] ?? '' ) && $n === $s->events, json_encode( array( $b3, $r ) ) );
	// (f) A "dead on arrival" loss made by hand on the tank screen right after bag 2, by the same person.
	list( $s, $o, $line, $g, $a1, $d1, $b2, $undo ) = uw_two( $kind, 0, array( 512 => 2 ), 0 );
	$h = uw_act( $s, 'loss', 512, array( 'stay_id' => $g, 'qty' => 1, 'reason' => Orders::DOA_NOTE ) );
	check( '(f) ' . $name . ': the hand-made loss went in', empty( $h['error'] ), json_encode( $h ) );
	$n = $s->events;
	$r = $undo();
	check( '(f) ' . $name . ' of bag 1, a hand-made "dead on arrival" loss right after bag 2: refused, nothing written', Unpack::undo_taken_text() === (string) ( $r['error'] ?? '' ) && $n === $s->events, json_encode( $r ) );
}

echo "\nUnpack::own_dead_arrival(): the arrival a dead row was written with\n";
$ev = static function ( $id, $type, $qty, $note, $extra = array() ) {
	return array_merge(
		array(
			'id'         => $id,
			'type'       => $type,
			'qty'        => $qty,
			'note'       => $note,
			'event_at'   => '2026-12-16 15:00:00',
			'created_at' => '2026-12-16 15:00:00',
			'actor_id'   => 5,
			'source'     => 'order',
		),
		$extra
	);
};
$bag_row  = $ev( 10, 'arrival', 3, 'bag:kx' );
$dead_row = $ev( 11, 'loss', 1, Orders::DOA_NOTE );
check( 'a bag\'s arrival and its dead row written together: paired', 10 === Unpack::own_dead_arrival( array( $bag_row, $dead_row ), 11 ) );
check( '…with a note and a split row of the bag between: paired', 10 === Unpack::own_dead_arrival( array( $bag_row, $ev( 11, 'note', null, Replay::NOTE_CHECKIN . '2026-12-15' ), $ev( 12, 'move', 1, 'split to #9' ), $ev( 13, 'loss', 1, Orders::DOA_NOTE ) ), 13 ) );
check( '…a desk check-in (no bag note) and the workbook import too', 10 === Unpack::own_dead_arrival( array( $ev( 10, 'arrival', 3, '' ), $dead_row ), 11 ) && 10 === Unpack::own_dead_arrival( array( $ev( 10, 'arrival', 3, '', array( 'source' => 'import' ) ), $ev( 11, 'loss', 1, Orders::DOA_NOTE, array( 'source' => 'import' ) ) ), 11 ) );
check( 'the tank screen\'s "Lost … dead on arrival" (source qr / voice / manual): not paired', 0 === Unpack::own_dead_arrival( array( $bag_row, $ev( 11, 'loss', 1, Orders::DOA_NOTE, array( 'source' => 'qr' ) ) ), 11 ) && 0 === Unpack::own_dead_arrival( array( $bag_row, $ev( 11, 'loss', 1, Orders::DOA_NOTE, array( 'source' => 'manual' ) ) ), 11 ) );
check( 'another person, another moment, another event_at: not paired', 0 === Unpack::own_dead_arrival( array( $bag_row, $ev( 11, 'loss', 1, Orders::DOA_NOTE, array( 'actor_id' => 6 ) ) ), 11 ) && 0 === Unpack::own_dead_arrival( array( $bag_row, $ev( 11, 'loss', 1, Orders::DOA_NOTE, array( 'created_at' => '2026-12-16 15:05:00' ) ) ), 11 ) && 0 === Unpack::own_dead_arrival( array( $bag_row, $ev( 11, 'loss', 1, Orders::DOA_NOTE, array( 'event_at' => '2026-12-16 15:00:01' ) ) ), 11 ) );
check( 'another reason, or another row between (a loss, a count): not paired', 0 === Unpack::own_dead_arrival( array( $bag_row, $ev( 11, 'loss', 1, 'jumped' ) ), 11 ) && 0 === Unpack::own_dead_arrival( array( $bag_row, $ev( 11, 'count', 2, '' ), $ev( 12, 'loss', 1, Orders::DOA_NOTE ) ), 12 ) && 0 === Unpack::own_dead_arrival( array( $bag_row, $ev( 11, 'loss', 1, Orders::DOA_NOTE ), $ev( 12, 'loss', 1, Orders::DOA_NOTE ) ), 12 ) );
check( 'an undo row, or an arrival that is an undo: not paired', 0 === Unpack::own_dead_arrival( array( $bag_row, $ev( 11, 'loss', -1, Replay::NOTE_UNDO . '9' ) ), 11 ) && 0 === Unpack::own_dead_arrival( array( $ev( 10, 'arrival', -3, Replay::NOTE_UNDO . '8' ), $dead_row ), 11 ) );
// The order in time does not matter: bag X (id 10) dated after bag Y (id 12); X's dead row sorts after Y.
$x  = $ev( 10, 'arrival', 3, 'bag:kx', array( 'event_at' => '2026-12-16 18:00:00' ) );
$xd = $ev( 11, 'loss', 1, Orders::DOA_NOTE, array( 'event_at' => '2026-12-16 18:00:00' ) );
$y  = $ev( 12, 'arrival', 2, 'bag:ky', array( 'created_at' => '2026-12-16 15:10:00' ) );
check( 'bag Y dated before bag X: Y\'s Undo is not blocked by X\'s own dead row (X stands); once X is undone it is', null === Unpack::arrival_undo_taken( array( $x, $xd, $y ), 12 ) && 11 === (int) ( Unpack::arrival_undo_taken( array( $x, $xd, $y, $ev( 13, 'arrival', -3, Replay::NOTE_UNDO . '10' ) ), 12 )['id'] ?? 0 ) );
check( 'X\'s own Undo: blocked by its own dead row unless the row is in the same Undo', 11 === (int) ( Unpack::arrival_undo_taken( array( $x, $xd, $y ), 10 )['id'] ?? 0 ) && null === Unpack::arrival_undo_taken( array( $x, $xd, $y ), 10, array( 10, 11 ) ) );

echo "\nAnswers (pairs):\n";
foreach ( $pair_answers as $cell => $answer ) {
	echo '  ' . str_pad( $cell, 18 ) . ' ' . $answer . "\n";
}
foreach ( $answers as $cell => $answer ) {
	echo '  ' . str_pad( $cell, 14 ) . ' ' . $answer . "\n";
}

fh_finish();
