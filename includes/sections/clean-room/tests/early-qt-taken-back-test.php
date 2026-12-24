<?php
/**
 * The QT runs before the count (0.46.42): a check-in is taken back — every
 * way it can happen, as one table.
 *
 * What is taken back x where the fish were x the rest of the order x
 * Ordered x Received afterwards x the order open, or closed and opened
 * again x the QT start. In every row: the Undo as History makes it, a plain
 * Save as the drawn page posts it (nothing typed), Received as the row
 * says, then Check in received fish again, and one more bag with the phone.
 * The rules, for every row:
 *
 *   water  the fish go back to the water they were in — or, their temporary
 *          tank being gone, the page says so and where they are read now;
 *   same   QT start, doses, missed lines and their answers are what they
 *          were before the Undo (after the Undo, the Save and the check-in) —
 *          but one order has one QT start in one water: a bag's fish that are
 *          read where others of the order wait are on the day of those;
 *   save   a Save with nothing typed stores nothing, moves nothing and has
 *          nothing to say (but where to say where the fish are, once their
 *          temporary tank is gone);
 *   agree  the order page, the list of fish orders, To do, the phone and
 *          the Board say "not checked in yet" together, or none of them;
 *   way    there is always a way forward, and the page names it;
 *   quiet  an order with nothing left to count never says that it has, and a
 *          QT that was stopped never runs again by itself;
 *   bag    one more bag of a line that is in: the phone takes it once every
 *          line is in, else it says what comes first.
 *
 * Three more cases stand beside every way and place, not beside everything
 * (tb_rows()): the other line "did not come"; the QT was stopped before the
 * count; a tank of a building where the QT does not run is tried first — Check
 * in refuses it, and a plain Save follows.
 *
 * A split is taken back whole, as History does it: its part goes back into
 * the first tank; the check-in itself is one more Undo. A phone bag is one
 * put in before the QT of the order ran (the phone takes none after), a late
 * bag one put in after the count.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/early-qt-taken-back-test.php
 * It walks every row, in four parts at once (about a minute);
 * FH_TB_PART="2/7" walks one part of seven, FH_TB_ROW="<name>" one row.
 * Fish, orders and people are invented.
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';
require_once __DIR__ . '/early-qt-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Early_Qt;
use FisHotel\Misc\Sections\Clean_Room\Early_Qt_Order;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Splits;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;
use FisHotel\Misc\Sections\Clean_Room\Unpack;
use FisHotel\Misc\Sections\Clean_Room\Unpack_Bag;

$table = array(
	'back'     => array( 'the check-in', 'a part of a split', 'a split and the check-in', 'a phone bag', 'a late bag', 'a late bag and the check-in' ),
	'where'    => array( 'a tank of the ticked building', 'a tank typed on the line', 'auto', 'a temporary tank', 'a temporary tank gone since' ),
	'rest'     => array( 'the only line', 'others wait', 'others are in', 'a line in each building' ),
	'ordered'  => array( 'blank', 'filled' ),
	'received' => array( 'as it was', 'emptied', '0' ),
	'order'    => array( 'open', 'closed, then opened' ),
	'qt'       => array( 'as saved', 'moved', 'moved and moved back' ),
);
/** The rows: the whole table, and the three cases beside it. */
function tb_rows() {
	global $table;
	$rows = array( array() );
	foreach ( $table as $what => $values ) {
		$next = array();
		foreach ( $rows as $row ) {
			foreach ( $values as $value ) {
				$next[] = $row + array( $what => $value );
			}
		}
		$rows = $next;
	}
	foreach ( $table['back'] as $back ) {
		foreach ( $table['where'] as $where ) {
			$row = array( 'back' => $back, 'where' => $where, 'rest' => 'the only line', 'ordered' => 'filled', 'received' => 'as it was', 'order' => 'open', 'qt' => 'as saved' );
			foreach ( $table['order'] as $order ) {
				foreach ( $table['qt'] as $moved ) {
					$rows[] = array_merge( $row, array( 'rest' => 'the other did not come', 'order' => $order, 'qt' => $moved ) );
				}
				foreach ( $table['rest'] as $rest ) {
					$rows[] = array_merge( $row, array( 'rest' => $rest, 'order' => $order, 'qt' => 'stopped before the count' ) );
				}
			}
			foreach ( $table['rest'] as $rest ) {
				$rows[] = array_merge( $row, array( 'rest' => $rest, 'received' => 'another building tried' ) );
			}
		}
	}
	return array_filter(
		$rows,
		static function ( $row ) {
			return ( 'as it was' === $row['received'] || ! in_array( $row['back'], array( 'a part of a split', 'a late bag' ), true ) ) // (The line is still in: it has no box to type in.)
				&& ( 'stopped before the count' !== $row['qt'] || 'a phone bag' !== $row['back'] || 'the only line' !== $row['rest'] ); // (Nothing ran: nothing to stop.)
		}
	);
}
$received = '2026-12-02';
$qt       = '2026-12-04';
$other    = '2026-12-05';
$today    = '2026-12-06';

/** One minute later on the store's clock: every press has its own time, as people press. */
function tb_tick( $s ) {
	$s->clock = gmdate( 'Y-m-d H:i:s', strtotime( $s->clock . ' UTC' ) + 60 );
}
/** The site's two listeners on a group's event, in their order. */
function tb_hook( $s ) {
	$GLOBALS['fh_actions']['fishotel_cleanroom_event_recorded'] = array(
		array(
			static function ( $stay_id, $event_id, $data ) use ( $s ) {
				global $settings, $today;
				if ( Unpack_Bag::wants( $data ) ) {
					Unpack_Bag::after_event( $s, $stay_id, $today, $settings );
				}
				if ( 'arrival' === (string) $data['type'] && 0 === strpos( (string) $data['note'], Replay::NOTE_UNDO ) ) {
					Early_Qt_Order::given_back( $s, $stay_id, $today, 8 );
				}
			},
			3,
		),
	);
}
/** The Undo on History, of the last row of a line that still stands: its split, or its arrival. */
function tb_undo( $s, $line, $type = 'arrival' ) {
	global $base, $settings, $today;
	tb_tick( $s );
	$stay = $s->stay( (int) $s->lines[ $line ]['stay_id'], $today, $settings );
	foreach ( array_reverse( (array) $s->events( (int) $stay['id'] ) ) as $event ) {
		if ( $type === (string) $event['type'] && 0 !== strpos( (string) $event['note'], Replay::NOTE_UNDO ) && ! Replay::is_undone( $stay['events'], (int) $event['id'] ) ) {
			$said = Admin::stay_undo( $s, $stay, $event, $base, $today, $settings );
			return $said['ok'] ? '' : (string) $said['error'];
		}
	}
	return 'nothing to undo';
}
/** What the row says each line stands in: [ number, its water ]. */
function tb_where( $s, $line ) {
	global $settings, $today;
	$stay = $s->lines[ $line ]['stay_id'] ? $s->stay( (int) $s->lines[ $line ]['stay_id'], $today, $settings ) : null;
	return $stay && (int) $stay['qty_live'] > 0 ? array( Missed::tank_water( $s->tank( $stay['tank_id'] ) ), (string) $stay['qt_start_date'] ) : array( '', '' );
}
/** A Save, a minute later. */
function tb_save( $s, $o, array $post = array() ) {
	global $today;
	tb_tick( $s );
	return eq_save( $s, $o, $today, $post );
}
/** A Save with nothing typed: what it says. */
function tb_plain( $t, $now ) {
	$state = Early_Qt::of( $t->s, $t->o );
	$asks  = null !== $state && $state['run'] && ! Early_Qt::standing( $state['set'], $t->s->tanks() );
	$said  = (string) ( tb_save( $t->s, $t->o )['message'] ?? '' );
	$want  = '';
	if ( 'stopped' === $now ) {
		$want = '( Start QT late kept for Check in received fish: QT starts \w{3} 12-0\d-26\.)?'; // (The day of a stopped QT is still the one of the check-in.)
	} elseif ( $asks ) {
		$want = ' The QT of this order runs, and no building is ticked: tick where these fish are, or press Stop on the QT row\.'; // (Their temporary tank is gone, and nobody said where they are.)
	}
	tb_is( $t, 'save', 1 === preg_match( "/^Fish order saved\.$want$/", $said ), "$now, a Save with nothing typed says: $said" );
}

/**
 * The room up to the moment before the Undo: [ store, order, its lines' ids, the temporary tank's setup ].
 */
function tb_room( array $row ) {
	global $base, $settings, $received, $qt, $other, $today;
	$s     = od_room( $received );
	$temp  = in_array( $row['where'], array( 'a temporary tank', 'a temporary tank gone since' ), true );
	$setup = $temp ? $s->insert_setup( array( 'tank_id' => tank_id( $s, 901 ), 'slot' => 1, 'name' => 'Hospital', 'kind' => 'quarantine', 'purpose' => 'test', 'gallons' => 30, 'template' => '14 Day CM', 'steps' => Temp_Tanks::copy_steps( '14 Day CM', $GLOBALS['protocols'] ), 'start_date' => $received ) ) : 0;
	$typed = 'a tank typed on the line' === $row['where'];
	$split = in_array( $row['back'], array( 'a part of a split', 'a split and the check-in' ), true );
	$bag   = 'a phone bag' === $row['back'];
	$lines = array( array( 'Test Goby', 'filled' === $row['ordered'] ? 5 : 0, $typed && ! $bag ? 511 : 0 ) );
	if ( 'the only line' !== $row['rest'] ) {
		$lines[] = array( 'Test Tang', 4, 'a line in each building' === $row['rest'] && ! $typed ? 521 : 0 );
	}
	$o   = eq_order( $s, '2027-A1', $lines, $received, 6 );
	$ids = od_ids( $s, $o );
	tb_hook( $s );
	$first = $typed ? 511 : ( $temp ? 901 : 621 );
	if ( $split || ( $temp && ! $bag ) ) {
		$parts = $split ? array( array( 3, $first ), array( 2, 611 ) ) : array( array( 5, 901 ) );
		Splits::keep( array( $ids[0] => array_map( static function ( $part ) use ( $s ) {
			return array( 'qty' => $part[0], 'tank_id' => tank_id( $s, $part[1] ) );
		}, $parts ) ) );
	}
	if ( $bag ) {
		od_bag( $s, $o, $ids[0], 5, $received, 'bag0000001', $first );
	}
	tb_save( $s, $o, array( 'qt' => $qt ) );
	foreach ( array( 5, 6 ) as $building ) {
		od_work( $s, $building, $qt, $qt );
	}
	od_day( $s, $today );
	foreach ( m( $s, $today )['items'] as $item ) {
		if ( 'dose' !== $item['kind'] || false !== strpos( $item['text'], 'Copper' ) ) { // Nothing was logged on the 5th: the copper of each building is answered, the medication stays red.
			answer( $s, $today, $item, 'skip', array( 'reason' => 'test' ) );
		}
	}
	if ( 'the other did not come' === $row['rest'] ) {
		tb_save( $s, $o, array( 'lines' => array( $ids[1] => array( 'qty_received' => '0' ) ) ) );
	}
	if ( 'stopped before the count' === $row['qt'] ) {
		tb_tick( $s );
		od_press( $s, $o, 'early_stop', $today );
	}
	$both = isset( $ids[1] ) && ! in_array( $row['rest'], array( 'others wait', 'the other did not come' ), true );
	if ( ! $bag ) {
		$tank   = 'a tank of the ticked building' === $row['where'] && ! $split ? 621 : 0;
		$counts = array( $ids[0] => array( 5, 0, $tank ) ) + ( $both ? array( $ids[1] => array( 4 ) ) : array() );
		tb_tick( $s );
		eq_checkin( $s, $o, $today, $counts );
	} elseif ( $both ) {
		tb_tick( $s );
		eq_checkin( $s, $o, $today, array( $ids[1] => array( 4 ) ) );
	}
	foreach ( array( 'moved' => array( $other ), 'moved and moved back' => array( $other, $qt ) )[ $row['qt'] ] ?? array() as $day ) {
		tb_tick( $s );
		Qt_Start::set_for_order( $s, $s->order( $o ), $day, $base, $today, $settings );
	}
	if ( in_array( $row['back'], array( 'a late bag', 'a late bag and the check-in' ), true ) ) {
		tb_tick( $s );
		if ( 'others wait' === $row['rest'] ) { // (The phone takes none while others wait: one that went in before.)
			$s->record_event( (int) $s->lines[ $ids[0] ]['stay_id'], array( 'type' => 'arrival', 'qty' => 1, 'note' => Unpack::bag_note( 'bag0000002' ) ) + $base, $today, $settings );
		} else {
			od_bag( $s, $o, $ids[0], 1, $today, 'bag0000002', (int) $s->tank( $s->lines[ $ids[0] ]['tank_id'] )['number'] );
		}
	}
	return array( $s, $o, $ids, $setup );
}

/** Who says "not checked in yet" now: the list, the page, the phone; To do and the Board by water, with their words. */
function tb_said( $s, $o, array $page ) {
	global $settings, $today;
	$grey  = array();
	$board = array();
	foreach ( $s->room( $today, $settings, $GLOBALS['protocols'] )['todo']['blocks'] as $block ) {
		if ( ! empty( $block['early'] ) ) {
			$water           = 'temp' === $block['type'] ? 's' . $block['setup_id'] : 'b' . $block['building_id'];
			$grey[ $water ]  = implode( ' ', array_column( $block['early'], 'text' ) );
			$board[ $water ] = implode( ' ', array_column( $block['early'], 'board' ) );
		}
	}
	return array(
		'list'  => (string) ( Early_Qt::list_notes( $s, $today )[ $o ] ?? '' ),
		'page'  => $page['row'],
		'phone' => (string) Unpack_Bag::screen( $s, $o, $today, $settings )['order']['refusal'],
		'grey'  => $grey,
		'board' => $board,
	);
}

/** A rule checked: what is wrong is kept with the row. */
function tb_is( $t, $rule, $true, $what = '' ) {
	if ( ! $true ) {
		$t->bad[] = $rule . ': ' . ( is_string( $what ) ? $what : json_encode( $what, JSON_UNESCAPED_UNICODE ) );
	}
}
/** What every screen says must fit who waits: the first line ($goby), and others of the order. */
function tb_agree( $t, $goby, $now, $apart = false ) {
	global $today;
	$page   = eq_page( $t->s, $t->o, $today );
	$said   = tb_said( $t->s, $t->o, $page );
	$state  = Early_Qt::of( $t->s, $t->o );
	$places = null !== $state && $state['run'] ? Early_Qt::standing( $state['set'], $t->s->tanks() ) : array();
	$any    = $goby || $t->others;
	tb_is( $t, 'agree', $any === ( null !== $state && $state['run'] ), "$now: whether it runs" );
	tb_is( $t, 'agree', $any === ( false !== strpos( $said['list'], 'not checked in yet' ) ), "$now: the list says '{$said['list']}'" );
	tb_is( $t, 'agree', $any === ( 0 === strpos( $said['page'], 'QT running since' ) || 0 === strpos( $said['page'], 'Not checked in yet.' ) ), "$now: the page says '{$said['page']}'" );
	tb_is( $t, 'agree', $any === ( false !== strpos( $said['phone'], 'not checked in yet' ) ), "$now: the phone says '{$said['phone']}'" );
	tb_is( $t, 'agree', $goby === ( false !== strpos( $said['page'], $places ? 'Test Goby' : 'stood in a temporary tank that is taken down' ) ), "$now: the page names '{$said['page']}'" );
	tb_is( $t, 'agree', array_keys( $said['grey'] ) === array_keys( $said['board'] ), array( $now, $said['grey'], $said['board'] ) );
	foreach ( array( 'To do' => $said['grey'], 'the Board' => $said['board'] ) as $who => $texts ) {
		$names = false;
		foreach ( $texts as $text ) {
			$names = $names || false !== strpos( $text, 'Test Goby' ) || ( ( $t->gone || $apart ) && false === strpos( $text, 'Test ' ) ); // (A line with no tank in one of two buildings: the order is named there, not its fish.)
		}
		tb_is( $t, 'agree', ( $goby && $places ) === $names, array( "$now: $who says", $texts ) );
	}
	return $said;
}
/** Everything a Save with nothing typed must leave alone (it works the landed cost out again, as every Save). */
function tb_stored( $t ) {
	$less = static function ( $row ) { return array_diff_key( $row, array( 'landed_cached' => 1, 'landed_cost' => 1, 'updated_at' => 1 ) ); };
	return json_encode( array( array_map( $less, $t->s->order( $t->o )['lines'] ), array_map( $less, $t->s->stays ), count( $t->s->events ), Early_Qt::of( $t->s, $t->o ), $GLOBALS['fh_options'][ Early_Qt::OPTION ] ?? null ) );
}
function tb_same( $t, $now, $asked = true ) {
	global $today;
	$diff = $asked ? eq_diff( $t->view, eq_view( $t->s, $today, $t->water ) ) : '';
	tb_is( $t, 'same', '' === $diff, "$now: $diff" );
}

/** One more bag of the line with the phone, once it is in again. */
function tb_bag( $t ) {
	global $today, $settings;
	$goby  = $t->ids[0];
	$state = Early_Qt::of( $t->s, $t->o );
	$runs  = null !== $state && $state['run'];
	tb_is( $t, 'bag', $runs === ( $t->others && ! $t->stopped ), 'whether it runs before one more bag' );
	$had  = tb_where( $t->s, $goby );
	$was  = count( $t->s->events );
	$tank = (int) $t->s->stay( (int) $t->s->lines[ $goby ]['stay_id'], $today, $settings )['tank_id'];
	tb_tick( $t->s );
	$said = od_bag( $t->s, $t->o, $goby, 1, $today, 'bag0000009', (int) $t->s->tank( $tank )['number'] );
	if ( $runs ) {
		tb_is( $t, 'bag', $was === count( $t->s->events ) && false !== strpos( $said, 'Check those in at the desk first' ), $said );
		return;
	}
	tb_is( $t, 'bag', $was < count( $t->s->events ) && 0 === strpos( $said, 'Line 1 Test Goby: ' ) && $had === tb_where( $t->s, $goby ), $said );
	tb_is( $t, 'quiet', array() === Early_Qt::list_notes( $t->s, $today ), 'one more bag, and the list names the order' );
}

/** The Undo of a row whose QT was stopped before the count, and a plain Save: nothing runs, nobody says that it does. */
function tb_stopped( $t, $waits ) {
	global $today;
	foreach ( array( 'after the Undo', 'after the Save' ) as $now ) {
		$page = eq_page( $t->s, $t->o, $today );
		$said = tb_said( $t->s, $t->o, $page );
		tb_is( $t, 'quiet', array( '', '', array(), array() ) === array( $said['list'], $said['phone'], $said['grey'], $said['board'] ), array( "$now, stopped", $said ) );
		tb_is( $t, 'way', ( ( $waits || $t->others ) ? 'The QT of these fish is stopped: To do asks nothing for them. They are not checked in yet.' : '' ) === $page['row'], "$now, stopped: the page says '{$page['row']}'" );
		if ( 'after the Undo' === $now ) {
			$was = tb_stored( $t );
			tb_plain( $t, 'stopped' );
			tb_is( $t, 'save', $was === tb_stored( $t ), $was . ' <> ' . tb_stored( $t ) );
		}
	}
	if ( $t->gone || 'a temporary tank' === $t->row['where'] ) {
		// As its Tank box shows: a check-in that takes no QT over puts them in the order's building.
		$box        = isset( $page['tanks'][ $t->ids[0] ] ) ? (int) $page['post']['lines'][0]['tank_id'] : 0;
		$t->had[0] = $box > 0 ? Missed::tank_water( $t->s->tank( $box ) ) : 'b6';
		$t->apart  = true;
	}
	$t->gone  = false;
	$t->named = $waits;
	return $waits;
}

/** The Undo of a row, the order closed around it or not, and a plain Save. Returns whether the line then waits for its count. */
function tb_back( $t ) {
	global $today, $qt, $other;
	$row        = $t->row;
	$t->stopped = 'stopped before the count' === $row['qt'];
	$t->apart   = false; // Whether these fish bring a day, or a building, of their own: nothing to compare then.
	$split    = false !== strpos( $row['back'], 'split' );
	$bag      = 'a phone bag' === $row['back'];
	$each     = 'a line in each building' === $row['rest'];
	$waits    = ! in_array( $row['back'], array( 'a part of a split', 'a late bag' ), true );
	$goby     = $t->ids[0];
	$t->gone  = 'a temporary tank gone since' === $row['where'];
	$t->had   = tb_where( $t->s, $goby );
	$t->tang  = $each ? tb_where( $t->s, $t->ids[1] ) : null;
	$theirs   = $bag && ( 'the only line' === $row['rest'] || ( 'others wait' === $row['rest'] && ( $t->gone || 'b6' === $t->had[0] ) ) || ( $each && $t->gone ) );
	// Compared: every water — of a split the first tank's; none that is gone, or where a bag's fish take the day of others.
	$t->water = $theirs ? array( '-' ) : ( $split ? array( $t->gone ? '-' : $t->had[0] ) : ( $t->gone ? array( 'b5', 'b6' ) : array() ) );
	$t->view  = eq_view( $t->s, $today, $t->water );
	$status   = (string) $t->s->order( $t->o )['status'];
	if ( 'open' !== $row['order'] ) {
		tb_save( $t->s, $t->o, array( 'header' => array( 'status' => 'closed' ) ) );
	}
	foreach ( array( $split ? 'move' : 'arrival', in_array( $row['back'], array( 'a split and the check-in', 'a late bag and the check-in' ), true ) ? 'arrival' : '' ) as $type ) {
		$said = '' !== $type ? tb_undo( $t->s, $goby, $type ) : '';
		tb_is( $t, 'undo', '' === $said, $said );
	}
	if ( $each && $waits ) {
		$said = tb_undo( $t->s, $t->ids[1] );
		tb_is( $t, 'undo', '' === $said, $said );
	}
	if ( $t->gone && $waits ) {
		$t->s->close_setup( $t->setup );
	}
	if ( 'open' !== $row['order'] ) {
		$said = tb_said( $t->s, $t->o, eq_page( $t->s, $t->o, $today ) );
		tb_is( $t, 'quiet', array( '', '', array(), array() ) === array( $said['list'], $said['page'], $said['grey'], $said['board'] ), array( 'closed', $said ) );
		tb_save( $t->s, $t->o, array( 'header' => array( 'status' => $status ) ) );
	}
	$t->others = 'others wait' === $row['rest'] || ( $each && $waits );
	if ( $t->stopped ) {
		return tb_stopped( $t, $waits );
	}
	$t->named  = $waits && ! ( $bag && 'blank' === $row['ordered'] ); // A fish nobody ordered whose only bag is taken back: nothing to wait for until a number is typed.
	if ( $bag && 'the only line' === $row['rest'] ) {
		// Nothing ran: the phone takes it again, as ever, and the page offers to run it.
		$page = eq_page( $t->s, $t->o, $today );
		$said = tb_said( $t->s, $t->o, $page );
		tb_is( $t, 'quiet', array( '', '', array(), array() ) === array( $said['list'], $said['phone'], $said['grey'], $said['board'] ), array( 'nothing ran', $said ) );
		tb_is( $t, 'way', $t->named === ( 0 === strpos( $page['row'], 'QT start 12-04-26 kept for the check-in.' ) ), 'nothing ran: ' . $page['row'] );
		tb_tick( $t->s );
		if ( ! $t->named ) {
			od_bag( $t->s, $t->o, $goby, 5, $today, 'bag0000003', $t->gone ? 621 : (int) $t->s->tank( $t->s->lines[ $goby ]['tank_id'] )['number'] );
			tb_is( $t, 'way', $t->gone || $t->had[0] === tb_where( $t->s, $goby )[0], 'the phone takes it no more' );
			return false;
		}
		$told = od_press( $t->s, $t->o, 'early_run', $today, array( 'early_where_save' => '1', 'early_where' => array( 6 ) ) );
		tb_is( $t, 'way', ! empty( $told['message'] ), $told );
		$t->had  = array( $t->gone ? 'b6' : $t->had[0], $qt );
		$t->gone = false; // (Its tank was gone before anything ran: it is one of the ticked building.)
	} elseif ( $theirs ) {
		$t->had = array( 'others wait' === $row['rest'] ? 'b6' : $t->had[0], 'moved' === $row['qt'] ? $other : $qt );
	}
	$said = tb_agree( $t, $t->named, 'after the Undo' );
	if ( $t->named && ! $t->gone ) {
		tb_is( $t, 'water', false !== strpos( $said['grey'][ $t->had[0] ] ?? '', 'Test Goby' ), array( 'after the Undo: was in ' . $t->had[0], $said['grey'] ) );
	} elseif ( $t->named ) {
		tb_is( $t, 'water', false !== strpos( $said['page'], 'taken down' ), "after the Undo: '{$said['page']}'" );
	}
	$t->apart = $t->gone && ( $bag || 'the other did not come' === $row['rest'] ); // (These fish bring their own day into the building they are read in.)
	tb_same( $t, 'after the Undo', ( $t->named || ! $waits ) && ! $t->apart );
	$was = tb_stored( $t );
	tb_plain( $t, 'after the Undo' );
	tb_is( $t, 'save', $was === tb_stored( $t ), $was . ' <> ' . tb_stored( $t ) );
	tb_same( $t, 'after the Save', ( $t->named || ! $waits ) && ! $t->apart );
	return $waits;
}

/** Received as the row says, and Check in received fish again, as the page offers it. */
function tb_again( $t ) {
	global $today;
	$goby = $t->ids[0];
	if ( ! isset( eq_page( $t->s, $t->o, $today )['tanks'][ $goby ] ) ) {
		tb_is( $t, 'way', false, 'the line has no boxes' );
		return;
	}
	if ( 'another building tried' === $t->row['received'] ) {
		tb_elsewhere( $t );
	} elseif ( 'as it was' !== $t->row['received'] ) {
		$typed = 'emptied' === $t->row['received'] ? '' : '0';
		$named = '' === $typed && $t->named;
		tb_save( $t->s, $t->o, array( 'lines' => array( $goby => array( 'qty_received' => $typed ) ) ) );
		tb_is( $t, 'save', ( '' === $typed ? null : 0 ) === $t->s->order( $t->o )['lines'][0]['qty_received'], "Received '$typed' is stored as something else" );
		tb_agree( $t, $named, "Received '$typed'" );
		tb_plain( $t, "Received '$typed'" );
		tb_agree( $t, $named, "Received '$typed', saved again" );
	}
	if ( $t->gone && ! $t->others ) { // "Say where they stand and Save."
		tb_save( $t->s, $t->o, array( 'lines' => array( $goby => array( 'qty_received' => '5' ) ) ) );
		tb_save( $t->s, $t->o, array( 'where' => array( 6 ) ) );
	}
	$counts = array( $goby => array( 5 ) ) + ( $t->tang ? array( $t->ids[1] => array( 4 ) ) : array() );
	tb_tick( $t->s );
	$told = eq_checkin( $t->s, $t->o, $today, $counts );
	tb_is( $t, 'way', count( $counts ) === (int) ( $told['created'] ?? 0 ), $told );
	$now = tb_where( $t->s, $goby );
	tb_is( $t, 'water', $t->gone ? in_array( $now[0], $t->tang ? array( 'b5', 'b6' ) : array( 'b6' ), true ) : $t->had[0] === $now[0], "was in {$t->had[0]}, is in $now[0]" );
	if ( $t->gone && 'the other did not come' === $t->row['rest'] ) {
		$t->had[1] = $GLOBALS['qt']; // (Their tank is gone: they are read in the building of the order's other line, and on its day.)
	}
	tb_is( $t, 'same', $t->had[1] === $now[1], "QT start was {$t->had[1]}, is $now[1]" );
	tb_is( $t, 'same', ! $t->tang || tb_where( $t->s, $t->ids[1] ) === $t->tang, 'the other line is somewhere else, or on another day' );
	tb_same( $t, 'checked in again', ! $t->apart && ( ! $t->gone || $t->others ) );
	$t->others = 'others wait' === $t->row['rest'];
	$was       = tb_stored( $t );
	if ( ! $t->stopped ) {
		tb_agree( $t, false, 'checked in again' );
	}
	tb_plain( $t, 'checked in again' );
	tb_is( $t, 'save', $was === tb_stored( $t ), 'after the check-in' );
}

/** A tank of a building where the QT does not run, and Check in: refused; then a plain Save, and their own tank again. */
function tb_elsewhere( $t ) {
	global $today;
	$goby  = $t->ids[0];
	$state = Early_Qt::of( $t->s, $t->o );
	$free  = array_diff( array( 511 => 'b5', 611 => 'b6' ), array_map( 'strval', array_keys( $state['set'] ) ) );
	if ( $t->gone || ! $free ) {
		return; // (Its QT runs in both, or its tank is gone: any tank typed is an answer to the page's question.)
	}
	$box = eq_page( $t->s, $t->o, $today )['post']['lines'][0]['tank_id'];
	tb_tick( $t->s );
	$told = eq_checkin( $t->s, $t->o, $today, array( $goby => array( 5, 0, key( $free ) ) ) + ( $t->tang ? array( $t->ids[1] => array( 4 ) ) : array() ) );
	tb_is( $t, 'way', empty( $told['created'] ) && 0 === strpos( (string) ( $told['error'] ?? '' ), 'Nothing was checked in. Test Goby (Tank ' . key( $free ) ) && false !== strpos( (string) $told['error'], 'Choose a tank in ' ), $told );
	foreach ( array( 'refused', 'refused, and saved' ) as $now ) {
		tb_agree( $t, true, $now, true );
		tb_is( $t, 'save', $state === Early_Qt::of( $t->s, $t->o ), "$now: the record moved" );
		$said = 'refused' === $now ? (string) tb_save( $t->s, $t->o )['message'] : $said;
	}
	tb_is( $t, 'way', false !== strpos( $said, 'If they stood there all along, tick that building and Save.' ), "the Save says '$said'" );
	tb_save( $t->s, $t->o, array( 'lines' => array( $goby => array( 'tank_id' => $box ) ) ) );
	tb_same( $t, 'their own tank again', ! $t->apart );
}

/** A row's copy of its room, to go on from. */
function tb_copy( $t, array $options, array $row ) {
	$GLOBALS['fh_options'] = $options;
	$t                     = clone $t;
	$t->s                  = clone $t->s;
	$t->row                = $row;
	tb_hook( $t->s );
	return $t;
}

echo "A check-in is taken back: every way\n";
$only = (string) getenv( 'FH_TB_ROW' );
$part = (string) getenv( 'FH_TB_PART' );
if ( '' === $only && '' === $part ) {
	$runs = array();
	$out  = array();
	$got  = array( 0, 0 );
	foreach ( range( 1, 4 ) as $n ) {
		$runs[ $n ] = proc_open( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ), array( 1 => array( 'pipe', 'w' ) ), $pipes, null, array( 'FH_TB_PART' => $n . '/4' ) + getenv() );
		$out[ $n ]  = $pipes[1];
	}
	foreach ( $runs as $n => $run ) {
		$said = (string) stream_get_contents( $out[ $n ] );
		$ok   = 0 === proc_close( $run ) && preg_match( '/(\d+) of (\d+) rows break a rule/', $said, $m );
		$got  = $ok ? array( $got[0] + (int) $m[1], $got[1] + (int) $m[2] ) : $got;
		check( "part $n of 4: every rule kept", (bool) $ok, $said );
	}
	check_same( 'every row was walked', count( tb_rows() ), $got[1] );
	fh_finish();
	return;
}
$part  = array_map( 'intval', explode( '/', '' !== $part ? $part : '1/1' ) );
$nth   = 0; // Rooms.
$walk  = array(); // Rows by room and by order.
$mine  = array(); // Room => whether this part walks it.
foreach ( tb_rows() as $row ) {
	$name = implode( ' | ', $row );
	$room = implode( '|', array_diff_key( $row, array( 'received' => 1, 'order' => 1 ) ) );
	$here = $mine[ $room ] ?? ( $mine[ $room ] = $part[0] % $part[1] === ++$nth % $part[1] );
	if ( '' !== $only ? $only === $name : $here ) {
		$walk[ $room ][ $row['order'] ][ $name ] = $row;
	}
}
$rows  = 0;
$wrong = array();
foreach ( $walk as $orders ) {
	$room                                          = new stdClass();
	$room->bad                                     = array();
	list( $room->s, $room->o, $room->ids, $room->setup ) = tb_room( reset( $orders )[ key( reset( $orders ) ) ] );
	$options                                       = $GLOBALS['fh_options'];
	foreach ( $orders as $list ) {
		$back  = tb_copy( $room, $options, reset( $list ) );
		$waits = tb_back( $back );
		$then  = $GLOBALS['fh_options'];
		foreach ( $list as $name => $row ) {
			$rows++;
			$one = tb_copy( $back, $then, $row );
			if ( $waits ) {
				tb_again( $one );
			}
			tb_bag( $one );
			if ( $one->bad ) {
				$wrong[ $name ] = $one->bad;
			}
		}
	}
}
$said = array();
foreach ( $wrong as $name => $bad ) {
	$said[] = $name . "\n         " . implode( "\n         ", array_slice( $bad, 0, 4 ) );
}
check( count( $wrong ) . " of $rows rows break a rule", ! $wrong && $rows > 0, implode( "\n       ", array_slice( $said, 0, 40 ) ) );
fh_finish();
