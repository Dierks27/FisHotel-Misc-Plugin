<?php
/**
 * The QT runs before the count (0.46.42): what two checkers of the site
 * and the code found, each as a test. A line on auto and a line that names
 * a tank in the other building; two people pressing at the same moment
 * (each request with the options as they were when it began); the Undo of
 * a check-in after the QT start moved; a second run of one order, and a
 * Received of 0 typed by mistake; buildings on different days and Start QT
 * today; a building ticked and not saved before Check in; the refusal in
 * one sentence; the record gone with the last fish to count; a page left
 * open, its Save and its Check in; the words of Feed; the check-in of fish
 * in a temporary tank taken back and pressed again; that tank taken down
 * before the count; who the grey line names when only some lines have a
 * tank; a line with nothing ordered whose check-in is taken back; the
 * Received date emptied before the check-in; a late bag taken back; the
 * count and a late bag both taken back; a count typed again; the Tank box
 * of a line taken back; two buildings on different days, both taken back.
 * Fish, orders and people are invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/early-qt-again-test.php
 */

/**
 * One request's options: what WordPress loaded when it began. While
 * $GLOBALS['fh_page'] is an array get_option() reads it (wp-stubs.php), as
 * a page does whose options another request has changed since; a deleted
 * cache entry is read again from what is stored.
 */
function wp_load_alloptions() {
	return isset( $GLOBALS['fh_page'] ) ? $GLOBALS['fh_page'] : $GLOBALS['fh_options'];
}
function wp_cache_delete( $key, $group = '' ) {
	if ( 'options' === $group && isset( $GLOBALS['fh_page'] ) ) {
		$GLOBALS['fh_page'] = 'alloptions' === $key ? $GLOBALS['fh_options'] : $GLOBALS['fh_page'];
	}
	return true;
}

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';
require_once __DIR__ . '/early-qt-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Early_Qt;
use FisHotel\Misc\Sections\Clean_Room\Early_Qt_Order;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Splits;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;
use FisHotel\Misc\Sections\Clean_Room\Tie;
use FisHotel\Misc\Sections\Clean_Room\Unpack;
use FisHotel\Misc\Sections\Clean_Room\Unpack_Bag;

/** Two or more presses at the same moment: each reads the options as they were before any of them. */
function ag_at_once( array $presses ) {
	$then = $GLOBALS['fh_options'];
	$out  = array();
	foreach ( $presses as $press ) {
		$GLOBALS['fh_page'] = $then;
		$out[]              = $press();
	}
	unset( $GLOBALS['fh_page'] );
	return $out;
}
/** The QT day of a water, its open one-day lines and runs: "day 4 | …". */
function ag_day( $s, $day, $water ) {
	return (string) ( eq_view( $s, $day, array( $water ) )['todo'][ $water ]['day_text'] ?? '' );
}
/** A temporary quarantine tank set up in slot 901. */
function ag_temp( $s, $day ) {
	global $protocols;
	return $s->insert_setup( array( 'tank_id' => tank_id( $s, 901 ), 'slot' => 1, 'name' => 'Hospital', 'kind' => 'quarantine', 'purpose' => 'test', 'gallons' => 30, 'template' => '14 Day CM', 'steps' => Temp_Tanks::copy_steps( '14 Day CM', $protocols ), 'start_date' => $day ) );
}
/** A line's Split plan, as the order page keeps it: [ qty, tank number ], … */
function ag_plan( $s, $line, array $parts ) {
	Splits::keep( array( $line => array_map( static function ( $part ) use ( $s ) {
		return array( 'qty' => $part[0], 'tank_id' => tank_id( $s, $part[1] ) );
	}, $parts ) ) );
}
/** What the Unpack screen of the phone says instead of taking a bag ('' = it takes one). */
function ag_phone( $s, $o, $day ) {
	global $settings;
	return (string) Unpack_Bag::screen( $s, $o, $day, $settings )['order']['refusal'];
}
/** What the Board shows under each water's header. */
function ag_board( $s, $day ) {
	global $settings, $protocols;
	$out = array();
	foreach ( $s->room( $day, $settings, $protocols )['todo']['blocks'] as $block ) {
		if ( ! empty( $block['early'] ) ) {
			$out[ 'temp' === $block['type'] ? 's' . $block['setup_id'] : 'b' . $block['building_id'] ] = array_column( $block['early'], 'board' );
		}
	}
	return $out;
}
/** The page's Save with one more line typed. */
function ag_add_line( $s, $id, $name, $qty ) {
	$lines   = $s->order( $id )['lines'];
	$lines[] = Orders::normalize_line( array( 'species' => $name, 'qty_ordered' => $qty, 'unit_price' => 10, 'worth' => 40, 'per_box' => 6 ) );
	$s->save_order_lines( $id, $lines );
}

$r = '2026-12-02';

/* ------------------------------------------------------------------ */
echo "1. A line on auto in the ticked building, another that names a tank in the other one\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-A1', array( array( 'Test Goby', 5 ), array( 'Test Blenny', 4, 611 ) ), $r );
$said = eq_save( $s, $o, $r, array( 'qt' => $r, 'where' => array( 5 ) ) );
check( 'the QT runs in both', false !== strpos( $said['message'], 'in Building 500 and Building 600' ) );
foreach ( array( 5, 6 ) as $bid ) {
	od_work( $s, $bid, $r, '2026-12-04' );
}
$day  = od_day( $s, '2026-12-05' );
$ids  = od_ids( $s, $o );
$view = array( eq_view( $s, $day, array( 'b5' ) ), eq_view( $s, $day, array( 'b6' ) ) );
$told = eq_checkin( $s, $o, $day, array( $ids[0] => array( 5 ), $ids[1] => array( 4 ) ) );
$in   = od_where( $s, $o, $day );
check( 'the fish go where the lines say: the one on auto in Building 500, the other in Tank 611', 2 === ( $told['created'] ?? 0 ) && 5 === intdiv( $in['Test Goby'], 100 ) && 611 === $in['Test Blenny'], json_encode( $in ) );
check( 'the line keeps its tank', tank_id( $s, 611 ) === (int) $s->order( $o )['lines'][1]['tank_id'] );
check( 'neither building asks anything else than before', '' === eq_diff( $view[0], eq_view( $s, $day, array( 'b5' ) ) ) && '' === eq_diff( $view[1], eq_view( $s, $day, array( 'b6' ) ) ), eq_diff( $view[1], eq_view( $s, $day, array( 'b6' ) ) ) );

/* ------------------------------------------------------------------ */
echo "2. Two people at the same moment\n";

$two = static function () use ( $r ) {
	$s = od_room( $r );
	return array( $s, eq_order( $s, '2027-B1', od_lines(), $r, 6 ), eq_order( $s, '2027-B2', od_lines(), $r, 5 ) );
};
list( $s, $o1, $o2 ) = $two();
Qt_Start::keep_pending( $o1, $r );
Qt_Start::keep_pending( $o2, $r );
$run = static function ( $s, $id ) use ( $r ) {
	return static function () use ( $s, $id, $r ) {
		return od_press( $s, $id, 'early_run', $r, array( 'early_where_save' => 1, 'early_where' => array( 2027 === $id ? 5 : 6 ), 'early_gen' => 0 ) );
	};
};
$said = ag_at_once( array( $run( $s, $o1 ), $run( $s, $o2 ) ) );
check( '"Run the QT from … now" on two orders: both say so, and both run', ! empty( $said[0]['message'] ) && ! empty( $said[1]['message'] ) && Early_Qt::running( $s, $o1 ) && Early_Qt::running( $s, $o2 ), json_encode( Early_Qt::index() ) );
list( $s, $o1, $o2 ) = $two();
$save = static function ( $s, $id, $post ) use ( $r ) {
	return static function () use ( $s, $id, $post, $r ) {
		return eq_save( $s, $id, $r, $post );
	};
};
ag_at_once( array( $save( $s, $o1, array( 'qt' => $r ) ), $save( $s, $o2, array( 'qt' => $r ) ) ) );
check( 'two Saves: both run, and both days are kept', Early_Qt::running( $s, $o1 ) && Early_Qt::running( $s, $o2 ) && $r === Qt_Start::pending_day( $o1 ) && $r === Qt_Start::pending_day( $o2 ) );
$stop = static function () use ( $s, $o1, $r ) {
	return od_press( $s, $o1, 'early_stop', $r, array( 'early_gen' => 1 ) );
};
$logs = count( $s->logs );
$said = ag_at_once( array( $stop, $stop, $stop ) );
check( 'three Stops of one order: one is taken, the others are told, one note is written', 1 === count( array_filter( array_column( $said, 'message' ) ) ) && 2 === count( array_filter( array_column( $said, 'reload' ) ) ) && $logs + 1 === count( $s->logs ), json_encode( $said ) );
check( 'the other order still runs', Early_Qt::running( $s, $o2 ) );
list( $s, $o1, $o2 ) = $two();
eq_save( $s, $o1, $r, array( 'qt' => $r ) );
$ids = od_ids( $s, $o1 );
ag_at_once( array(
	$save( $s, $o2, array( 'qt' => $r ) ),
	static function () use ( $s, $o1, $ids, $r ) {
		return eq_checkin( $s, $o1, $r, array( $ids[0] => array( 10 ), $ids[1] => array( 6 ), $ids[2] => array( 4 ) ) );
	},
) );
check( 'a check-in of one while the other starts: the one is counted, the other runs', ! Early_Qt::running( $s, $o1 ) && Early_Qt::running( $s, $o2 ), json_encode( Early_Qt::index() ) );
list( $s, $o1, $o2 ) = $two();
$ids  = od_ids( $s, $o1 );
$said = ag_at_once( array(
	$save( $s, $o1, array( 'qt' => $r ) ),
	static function () use ( $s, $o1, $ids, $r ) {
		return eq_checkin( $s, $o1, $r, array( $ids[0] => array( 10 ), $ids[1] => array( 6 ), $ids[2] => array( 4 ) ) );
	},
) );
check( 'a check-in that began before the same order\'s start is told, and nothing is checked in', ! empty( $said[1]['reload'] ) && array() === $s->stays && Early_Qt::running( $s, $o1 ), json_encode( $said[1] ) );
eq_checkin( $s, $o1, $r, array( $ids[0] => array( 10 ), $ids[1] => array( 6 ), $ids[2] => array( 4 ) ) );
check( 'pressed again, it takes the record over', 3 === count( array_filter( $s->events, static function ( $e ) { return null !== Early_Qt::group_note( (string) $e['note'] ); } ) ) );
$s->locks[ Tie::LOCK ] = true;
$s->has_locks          = true;
check( 'the lock never free: said, nothing written', ! empty( od_press( $s, $o2, 'early_run', $r )['error'] ) );
unset( $s->locks[ Tie::LOCK ] );

/* ------------------------------------------------------------------ */
echo "3. The Undo of a check-in after the QT start moved\n";

foreach ( array( 'the QT start card', 'QT starts today under Missed' ) as $how ) {
	$s = od_room( $r );
	$o = eq_order( $s, '2027-C1', od_lines(), $r, 6 );
	eq_save( $s, $o, $r, array( 'qt' => $r ) );
	$ids = od_ids( $s, $o );
	$day = od_day( $s, '2026-12-04' );
	eq_checkin( $s, $o, $day, array( $ids[0] => array( 10 ), $ids[1] => array( 6 ), $ids[2] => array( 4 ) ) );
	if ( 'the QT start card' === $how ) {
		Qt_Start::set_for_order( $s, $s->order( $o ), $day, $base, $day, $settings );
	} else {
		answer( $s, $day, m( $s, $day )['items'][0], 'qt_today' );
	}
	cu_dose( $s, 6, $day );
	$day  = od_day( $s, '2026-12-05' );
	$view = eq_view( $s, $day );
	check( "$how: day 2, and the copper of day 1 is in", 'day 2' === ag_day( $s, $day, 'b6' ) && array() === m( $s, $day )['held'] );
	od_undo( $s, $s->order( $o )['lines'][0], $day );
	check( "$how: one arrival taken back: the lists stay, the fish are not checked in yet on the moved day", '' === eq_diff( $view, eq_view( $s, $day ) ) && false !== strpos( eq_grey( $s, $day )['b6'][0] ?? '', '— Test Goby. QT day 2, since 12-04-26.' ), eq_diff( $view, eq_view( $s, $day ) ) . json_encode( eq_grey( $s, $day ) ) );
	od_undo( $s, $s->order( $o )['lines'][1], $day );
	od_undo( $s, $s->order( $o )['lines'][2], $day );
	check( "$how: all three taken back: the same", '' === eq_diff( $view, eq_view( $s, $day ) ), eq_diff( $view, eq_view( $s, $day ) ) );
	$told = eq_checkin( $s, $o, $day, array( $ids[0] => array( 9 ), $ids[1] => array( 6 ), $ids[2] => array( 4 ) ) );
	check( "$how: counted again: the groups are on 12-04, the lists stay", array( '2026-12-04' ) === array_values( array_unique( array_column( array_map( static function ( $line ) use ( $s, $day, $settings ) { return $s->stay( $line['stay_id'], $day, $settings ); }, $s->order( $o )['lines'] ), 'qt_start_date' ) ) ) && '' === eq_diff( $view, eq_view( $s, $day ) ), json_encode( $told ) . eq_diff( $view, eq_view( $s, $day ) ) );
}
foreach ( array( 'at once' => 0, 'the day after' => 1 ) as $when => $later ) {
	$s = od_room( $r );
	$o = eq_order( $s, '2027-C4', od_lines(), $r, 6 );
	eq_save( $s, $o, $r, array( 'qt' => $r ) );
	cu_dose( $s, 6, $r );
	$ids = od_ids( $s, $o );
	$day = od_day( $s, '2026-12-06' );
	$was = count( od_missed( $s, $day ) );
	eq_checkin( $s, $o, $day, array( $ids[0] => array( 10 ), $ids[1] => array( 6 ), $ids[2] => array( 4 ) ) );
	Qt_Start::set_for_order( $s, $s->order( $o ), '2026-12-04', $base, $day, $settings );
	$day = od_day( $s, FisHotel\Misc\Sections\Clean_Room\Replay::add_days( $day, $later ) );
	Qt_Start::set_for_order( $s, $s->order( $o ), $r, $base, $day, $settings );
	$view = eq_view( $s, $day );
	check( "the QT start moved on its card and $when back to its first day: its old days are not judged again", $was > 1 && count( $view['missed'] ) < $was, $was . ' ' . json_encode( $view['missed'] ) );
	foreach ( $s->order( $o )['lines'] as $n => $line ) {
		od_undo( $s, $line, $day );
		check_same( "$when: arrival " . ( $n + 1 ) . ' taken back: no line comes back that was not on the screen', '', eq_diff( $view, eq_view( $s, $day ) ) );
	}
	$told = eq_checkin( $s, $o, $day, array( $ids[0] => array( 10 ), $ids[1] => array( 6 ), $ids[2] => array( 4 ) ) );
	check( "$when: counted again: the same", 3 === ( $told['created'] ?? 0 ) && '' === eq_diff( $view, eq_view( $s, $day ) ), json_encode( $told ) . eq_diff( $view, eq_view( $s, $day ) ) );
}
$s = od_room( $r );
$o = eq_order( $s, '2027-C2', od_lines(), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
od_work( $s, 6, $r, '2026-12-03' );
$ids = od_ids( $s, $o );
$day = od_day( $s, '2026-12-04' );
eq_checkin( $s, $o, $day, array( $ids[0] => array( 10 ), $ids[1] => array( 6 ), $ids[2] => array( 4 ) ) );
$logs = count( $s->logs );
od_undo( $s, $s->order( $o )['lines'][0], $day );
check( 'the QT start never moved: the Undo writes nothing on the record', $logs === count( $s->logs ) && Early_Qt::running( $s, $o ) );

$s = od_room( $r );
$o = eq_order( $s, '2027-C3', od_lines(), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
$ids = od_ids( $s, $o );
eq_checkin( $s, $o, $r, array( $ids[0] => array( 10 ), $ids[1] => array( 6 ), $ids[2] => array( 4 ) ) );
$day = od_day( $s, '2026-12-03' );
od_undo( $s, $s->order( $o )['lines'][0], $day );
Qt_Start::set_for_order( $s, $s->order( $o ), $day, $base, $day, $settings );
check( 'an arrival taken back, then the QT start of the order moved: its emptied group is not a second quarantine there', array() === $s->room( $day, $settings, $protocols )['todo']['missed']['not_checked'] );

/* ------------------------------------------------------------------ */
echo "4. A second run of one order, and a 0 typed by mistake\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-D1', array( array( 'Test Goby', 5 ) ), $r );
eq_save( $s, $o, $r, array( 'qt' => $r, 'where' => array( 6 ) ) );
od_day( $s, '2026-12-03' );
eq_checkin( $s, $o, '2026-12-03', array( od_ids( $s, $o )[0] => array( 5 ) ) );
$day = od_day( $s, '2026-12-04' );
ag_add_line( $s, $o, 'Test Tang', 3 );
check( 'a line added after everything was counted: nothing runs for it by itself, looking at the page either', array() === eq_grey( $s, $day ) && ! od_panel( $s, $o, $day )['running'] && ! isset( Early_Qt::index()[ $o ] ) );
$said = eq_save( $s, $o, $day, array( 'qt' => '2026-12-08', 'where' => array() ) );
check( 'its QT start kept without a building: still nothing runs, also after the page is looked at', false !== strpos( $said['qt_late_note'], '1 line has no water' ) && ! od_panel( $s, $o, $day )['running'] && array() === eq_grey( $s, $day ), json_encode( $said['qt_late_note'] ) );
$said = eq_save( $s, $o, $day, array( 'qt' => '2026-12-08', 'where' => array( 6 ) ) );
check( 'its own QT start: the order\'s second press, not a second first one', false !== strpos( $said['message'], 'QT runs from Tue 12-08-26' ) && 2 === Early_Qt::of( $s, $o )['gen'], json_encode( Early_Qt::of( $s, $o ) ) );
$day = od_day( $s, '2026-12-09' );
eq_checkin( $s, $o, $day, array( od_ids( $s, $o )[1] => array( 3 ) ) );
od_undo( $s, $s->order( $o )['lines'][1], $day );
check( 'counted and taken back: it is on 12-08 again, not on the first fish\'s 12-02', false !== strpos( eq_grey( $s, $day )['b6'][0] ?? '', '— Test Tang. QT ' ) && '2026-12-08' === Early_Qt::main_day( Early_Qt::of( $s, $o )['set'] ), json_encode( eq_grey( $s, $day ) ) );

$zero = static function () use ( $r ) {
	$s = od_room( $r );
	$o = eq_order( $s, '2027-D2', array( array( 'Test Goby', 5 ) ), $r, 6 );
	eq_save( $s, $o, $r, array( 'qt' => $r ) );
	cu_dose( $s, 6, $r );
	return array( $s, $o );
};
list( $s, $o ) = $zero();
$day = od_day( $s, '2026-12-08' );
$was = texts( m( $s, $day ) );
$id  = od_ids( $s, $o )[0];
$got = static function ( $s, $o, $id, $n, $more = array() ) {
	return eq_save( $s, $o, '2026-12-08', $more + array( 'lines' => array( $id => array( 'qty_received' => (string) $n ) ) ) );
};
$said = $got( $s, $o, $id, 0 );
check( 'Received 0: the fish did not come, nothing is asked for them, nothing is read for them', count( $was ) > 1 && array() === eq_grey( $s, $day ) && array() === od_missed( $s, $day ) && array() === Early_Qt::index() );
check( 'and the page is drawn again without the row', true === $said['reload'] && '' === od_panel( $s, $o, $day )['text'] );
$got( $s, $o, $id, 5 );
check_same( 'corrected to 5: every missed line of the days before is there again', $was, texts( m( $s, $day ) ) );
check( 'it is the same press, known since the same day', 1 === Early_Qt::of( $s, $o )['gen'] && $r === Early_Qt::of( $s, $o )['set']['b6']['first'] );
list( $s, $o ) = $zero();
od_day( $s, $day );
$id = od_ids( $s, $o )[0];
$got( $s, $o, $id, 0 );
$told = eq_checkin( $s, $o, $day, array( $id => array( 5 ) ) );
check( 'corrected with Check in at once: the page knew of no record, its own Save hands it on, and the fish are checked in', 1 === ( $told['created'] ?? 0 ) && 1 === count( $s->stays ), json_encode( $told ) );
check_same( 'the same lines, for the group', array_map( 'eq_plain', $was ), od_missed( $s, $day ) );
list( $s, $o ) = $zero();
od_day( $s, $day );
$got( $s, $o, od_ids( $s, $o )[0], 0 );
$words = 'The QT of fish order 2027-D2 has run since 12-02-26, and its fish are not checked in yet. Check them in at the desk: Systems, Fish orders, this order, Check in received fish.';
check_same( 'the phone does not bring it back either: at the desk', $words, Unpack_Bag::not_came( $s, $o, od_ids( $s, $o )[0], true, $day, $settings )['error'] ?? '' );
$s->update_order_fields( $o, array( 'status' => 'closed' ) );
eq_save( $s, $o, $day );
$s->delete_order( $o );
Early_Qt_Order::settle( $s, $o, $day, $settings );
check( 'the order deleted: no option is left', ! array_key_exists( Early_Qt::OPTION, $GLOBALS['fh_options'] ) );
list( $s, $o ) = $zero();
od_day( $s, $day );
$lines = $s->order( $o )['lines'];
$s->save_order_lines( $o, array( Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 5, 'unit_price' => 10, 'worth' => 40, 'per_box' => 6 ) ) ) );
Early_Qt::keep_index( $o, array() );
Qt_Start::forget_pending( $o );
$said = eq_save( $s, $o, $day, array( 'qt' => $r, 'where' => array( 6 ) ) );
check( 'the index gone and the QT started again: it goes on from its notes', 2 === ( Early_Qt::of( $s, $o )['gen'] ?? 0 ) && $r === Early_Qt::of( $s, $o )['set']['b6']['first'] && $was === texts( m( $s, $day ) ), json_encode( Early_Qt::of( $s, $o ) ) );

/* ------------------------------------------------------------------ */
echo "5. Two buildings on different days\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-E1', array( array( 'Test Goby', 5 ), array( 'Test Tang', 5 ) ), $r );
eq_save( $s, $o, $r, array( 'qt' => $r, 'where' => array( 5, 6 ) ) );
cu_dose( $s, 5, $r );
od_day( $s, '2026-12-03' );
answer( $s, '2026-12-03', item_of( m( $s, '2026-12-03' ), 'copper_start' ), 'qt_later', array( 'date' => '2026-12-06' ) );
$day = od_day( $s, '2026-12-04' );
check_same( 'the order page says both days', 'QT running since 12-02-26 in Building 500; QT starts Sun 12-06-26 in Building 600 — not checked in yet. Test Goby, Test Tang, received 12-02-26. Another day saved above changes Building 600 only.', od_panel( $s, $o, $day )['text'] );
$told = Early_Qt_Order::start_today( $s, $o, $base, $day, $settings );
check_same( 'Start QT today beside Building 600 starts Building 600', 'QT started today in Building 600 for fish order 2027-E1 (not checked in yet). Received stays 12-02-26.', $told['message'] . $told['error'] );
check( 'Building 500 stays on its day', 'day 3' === ag_day( $s, $day, 'b5' ) && 'day 1' === ag_day( $s, $day, 'b6' ) );
check( 'started: the press is refused from an old page', '' !== Early_Qt_Order::start_today( $s, $o, $base, '2026-12-05', $settings )['error'] );

$s = od_room( $r );
$o = eq_order( $s, '2027-E2', array( array( 'Test Goby', 5 ), array( 'Test Tang', 5 ) ), $r );
eq_save( $s, $o, $r, array( 'qt' => $r, 'where' => array( 5, 6 ) ) );
cu_dose( $s, 5, $r );
od_day( $s, '2026-12-03' );
answer( $s, '2026-12-03', item_of( m( $s, '2026-12-03' ), 'copper_start' ), 'qt_later', array( 'date' => '2026-12-06' ) );
$said = eq_save( $s, $o, '2026-12-03', array( 'qt' => '2026-12-07' ) );
$set  = Early_Qt::of( $s, $o )['set'];
check( 'another day saved on the order page moves only the building whose QT is still to start, and says so', array( '2026-12-02', '2026-12-07' ) === array( $set['b5']['qt'], $set['b6']['qt'] ) && false !== strpos( $said['message'], 'QT runs from Mon 12-07-26 for fish order 2027-E2 in Building 600 — not checked in yet.' ) && false !== strpos( $said['message'], 'Building 500 stays on 12-02-26.' ), $said['message'] );

/* ------------------------------------------------------------------ */
echo "6. A building ticked and not saved, then Check in\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-F1', array( array( 'Test Goby', 5 ) ), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
$id = od_ids( $s, $o )[0];
$day = od_day( $s, '2026-12-03' );
eq_save( $s, $o, $day, array( 'where' => array( 5 ), 'then' => 'checkin', 'lines' => array( $id => array( 'qty_received' => '5' ) ) ) );
$page = array( 'different' => array( $id ), 'qt_start' => $r, 'early_where_save' => '1', 'early_where_drawn' => '6', 'early_gen' => '1' );
$told = Admin_Workbook::checkin_request( $s, $s->order( $o ), $page + array( 'early_where' => array( '5' ) ), $day, $settings, 8 );
check_same( 'refused, and why', 'Nothing was checked in. The building ticked on this page was changed and not saved: the QT of these fish runs in Building 600. Press Save first, then Check in received fish.', $told['error'] ?? '' );
check( 'nothing is written, the refusal stays on the page', array() === $s->stays && ! empty( $told['stay'] ) );
$told = Admin_Workbook::checkin_request( $s, $s->order( $o ), $page + array( 'early_where' => array( '6' ) ), $day, $settings, 8 );
check( 'the boxes as saved: checked in', 1 === ( $told['created'] ?? 0 ) );

$s = od_room( $r );
$o = eq_order( $s, '2027-F2', array( array( 'Test Goby', 5 ) ), $r );
$id = od_ids( $s, $o )[0];
$s->lines[ $id ]['qty_received'] = 5;
$page = array( 'different' => array( $id ), 'qt_start' => '2026-12-04', 'early_where_save' => '1', 'early_where_drawn' => '', 'early_gen' => '0' );
$told = Admin_Workbook::checkin_request( $s, $s->order( $o ), $page + array( 'early_where' => array( '6' ) ), $r, $settings, 8 );
check_same( 'an order whose QT does not run yet: a building ticked and not saved is said too', 'Nothing was checked in. The building ticked on this page is not saved. Press Save first, then Check in received fish.', $told['error'] ?? '' );
$s->update_order_fields( $o, array( 'building_id' => 6 ) );
$told = Admin_Workbook::checkin_request( $s, $s->order( $o ), $page + array( 'early_where' => array( '6' ) ), $r, $settings, 8 );
check( 'the order\'s own building ticked: the check-in goes there anyway', 1 === ( $told['created'] ?? 0 ) && 6 === intdiv( od_where( $s, $o, $r )['Test Goby'], 100 ), json_encode( $told ) );

/* ------------------------------------------------------------------ */
echo "7. Fish in another building than their QT: one sentence\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-G1', array( array( 'Test Goby', 5 ), array( 'Test Blenny', 5 ), array( 'Test Wrasse', 5 ), array( 'Test Dart', 5 ), array( 'Test Tang', 5 ), array( 'Test Dory', 5 ) ), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
$day  = od_day( $s, '2026-12-04' );
$ids  = od_ids( $s, $o );
$in   = array( 511, 512, 513, 511, 512, 513 );
$told = eq_checkin( $s, $o, $day, array_combine( $ids, array_map( static function ( $tank ) { return array( 5, 0, $tank ); }, $in ) ) );
check_same( 'six lines wrong in the same way are said once', 'Nothing was checked in. Test Goby (Tank 511), Test Blenny (Tank 512), Test Wrasse (Tank 513) and 3 more are in Building 500, but their QT has run in Building 600 since 12-02-26. Choose tanks in Building 600, or check them in there and then move them.', $told['error'] ?? '' );
check( 'it stays on the page', ! empty( $told['stay'] ) );
$s = od_room( $r );
$o = eq_order( $s, '2027-G2', array( array( 'Test Goby', 5 ) ), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => '2026-12-06' ) );
$told = eq_checkin( $s, $o, od_day( $s, '2026-12-04' ), array( od_ids( $s, $o )[0] => array( 5, 0, 511 ) ), '2026-12-06' );
check_same( 'one line, before its QT start', 'Nothing was checked in. Test Goby (Tank 511) is in Building 500, but its QT starts in Building 600 on 12-06-26. Choose a tank in Building 600, or check it in there and then move it.', $told['error'] ?? '' );

/* ------------------------------------------------------------------ */
echo "8. Nothing left to count: the record is not read any more\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-H1', array( array( 'Test Goby', 5 ) ), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
od_press( $s, $o, 'early_stop', $r );
eq_checkin( $s, $o, '2026-12-03', array( od_ids( $s, $o )[0] => array( 5 ) ), $r );
check( 'stopped, then checked in', array() === Early_Qt::index() );
$s = od_room( $r );
$o = eq_order( $s, '2027-H2', array( array( 'Test Goby', 5 ) ), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
$g = group( $s, 611, 'Test Goby', 5, $r );
$s->lines[ od_ids( $s, $o )[0] ]['qty_received'] = 5;
$s->stays[ $g ]['source'] = 'manual';
$told = Tie::tie( $s, $o, array( od_ids( $s, $o )[0] => array( $g ) ), $base, $r, $settings );
check( 'its last line tied to a group typed by hand', ! empty( $s->order( $o )['lines'][0]['stay_id'] ) && array() === Early_Qt::index() && ! Early_Qt::running( $s, $o ), json_encode( $told ) );

/* ------------------------------------------------------------------ */
echo "9. A page left open\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-I1', od_lines(), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
od_press( $s, $o, 'early_stop', $r );
$said = eq_save( $s, $o, $r, array( 'gen' => 1, 'qt' => $r ) );
check( 'its QT stopped in another window: the Save says so and the page is drawn again', 'changed' === $said['qt_late'] && true === $said['reload'] && 'The QT of this order was changed in another window: this page was reloaded.' === $said['qt_late_note'] && ! Early_Qt::running( $s, $o ), json_encode( $said ) );
$said = eq_save( $s, $o, $r );
check( 'the page as it is now: a Save changes nothing', 'kept' === $said['qt_late'] && ! $said['reload'] );

/* ------------------------------------------------------------------ */
echo "10. Feed\n";

$feed = static function ( $s, $day ) use ( $settings, $protocols ) {
	foreach ( $s->room( $day, $settings, $protocols )['todo']['blocks'] as $block ) {
		foreach ( 6 === (int) $block['building_id'] ? $block['items'] : array() as $item ) {
			if ( 'feed' === $item['kind'] ) {
				return Admin_Temp::feed_text( $item );
			}
		}
	}
	return '';
};
$s = od_room( $r );
$o = eq_order( $s, '2027-J1', array( array( 'Test Goby', 5, 611 ) ), $r );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
check_same( 'fish in a named tank, not counted: no tank with fish is claimed', 'Feed — fish order 2027-J1, not checked in yet', $feed( $s, $r ) );
group( $s, 611, 'Test Tang', 3, $r );
check_same( 'beside fish of another batch in that tank', 'Feed — 1 tank with fish and fish order 2027-J1, not checked in yet', $feed( $s, $r ) );

/* ------------------------------------------------------------------ */
echo "11. The list of fish orders, and the phone's list of orders to unpack\n";

$s  = od_room( $r );
$o1 = eq_order( $s, '2027-K1', od_lines(), $r, 6 );
$o2 = eq_order( $s, '2027-K2', od_lines(), $r, 6 );
$o3 = eq_order( $s, '2027-K3', od_lines(), $r, 6 );
$s->reads = array();
$all = Unpack_Bag::waiting_orders( $s, $r, $settings );
check( 'none runs: nothing said, nothing read, and the phone\'s list has no such key', array() === Early_Qt::list_notes( $s, $r ) && array() === $s->reads && array() === array_filter( array_column( $all, 'desk' ) ) );
eq_save( $s, $o3, $r, array( 'qt' => $r ) );
eq_save( $s, $o2, $r, array( 'qt' => '2026-12-04' ) );
check_same( 'a word beside the order', array( $o2 => 'QT starts 12-04-26 · not checked in yet', $o3 => 'QT since 12-02-26 · not checked in yet' ), array_replace( array( $o2 => '', $o3 => '' ), Early_Qt::list_notes( $s, $r ) ) );
$all = Unpack_Bag::waiting_orders( $s, $r, $settings );
check( 'the phone says of the two that the desk checks them in, after the one it can unpack', $o1 === $all[0]['id'] && array( true, true ) === array_column( $all, 'desk' ) && 3 === count( $all ), json_encode( $all ) );

/* ------------------------------------------------------------------ */
echo "12. Check in pressed on a page left open\n";

$behind = 'Nothing was checked in. The QT of this order was changed in another window: this page was reloaded. Look at its QT start, then press Check in received fish again.';
$late   = '2026-12-06'; // Saved: QT starts on the 6th, on a page left open.
$open   = static function ( $ref ) use ( $r, $late ) {
	$s  = od_room( $r );
	$o  = eq_order( $s, $ref, array( array( 'Test Goby', 5 ) ), $r, 6 );
	eq_save( $s, $o, $r, array( 'qt' => $late ) );
	return array( $s, $o, od_ids( $s, $o )[0] );
};
list( $s, $o, $id ) = $open( '2027-L1' );
$day = od_day( $s, '2026-12-04' );
Early_Qt_Order::start_today( $s, $o, $base, $day, $settings );
cu_dose( $s, 6, $day );
$was  = array( eq_view( $s, $day ), $s->logs, $s->stays, $s->events, $GLOBALS['fh_options'] );
$told = eq_checkin( $s, $o, $day, array( $id => array( 5 ) ), $late, 1 );
check_same( 'Start QT today pressed in another tab: the check-in of the page left open is refused', $behind, $told['error'] ?? '' );
check( 'the page is drawn again, and nothing is written: no group, no note, neither option', true === ( $told['reload'] ?? null ) && array( $s->logs, $s->stays, $s->events, $GLOBALS['fh_options'] ) === array_slice( $was, 1 ) );
check( 'the count typed there is saved', 5 === (int) $s->order( $o )['lines'][0]['qty_received'] );
check_same( 'To do asks what it asked', '', eq_diff( $was[0], eq_view( $s, $day ) ) );
$told = eq_checkin( $s, $o, $day, array( $id => array( 5 ) ), $day );
check( 'the page as it is now: checked in on the day the QT started, the copper still ticked', 1 === ( $told['created'] ?? 0 ) && $day === $s->stay( 1, $day, $settings )['qt_start_date'] && '' === eq_diff( $was[0], eq_view( $s, $day ) ), json_encode( $told ) . eq_diff( $was[0], eq_view( $s, $day ) ) );

list( $s, $o, $id ) = $open( '2027-L2' );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
$day  = od_day( $s, '2026-12-04' );
$item = m( $s, $day )['items'][0];
answer( $s, $day, $item, 'qt_today' );
$told = eq_checkin( $s, $o, $day, array( $id => array( 5 ) ), $r, 2 );
check( '"QT starts today" answered under Missed meanwhile: refused too', $behind === ( $told['error'] ?? '' ) && array() === $s->stays && $day === Early_Qt::main_day( Early_Qt::of( $s, $o )['set'] ), json_encode( $told ) );

list( $s, $o, $id ) = $open( '2027-L3' );
od_press( $s, $o, 'early_stop', $r );
$told = eq_checkin( $s, $o, $r, array( $id => array( 5 ) ), $late, 1 );
check( 'stopped meanwhile: refused', $behind === ( $told['error'] ?? '' ) && array() === $s->stays );
$told = eq_checkin( $s, $o, $r, array( $id => array( 5 ) ) );
check( 'the page as it is now, stopped: checked in as ever', 1 === ( $told['created'] ?? 0 ) );

list( $s, $o, $id ) = $open( '2027-L4' );
od_press( $s, $o, 'early_back', $r );
eq_save( $s, $o, $r, array( 'qt' => null ) );
check( 'taken back and the day taken off: none is kept', '' === Qt_Start::pending_day( $o ) );
$told = eq_checkin( $s, $o, $r, array( $id => array( 5 ) ), $late, 1 ); // That page still has the tick and the 6th, and posts both with its Save.
check( 'taken back and the day taken off meanwhile: refused, and the Save before it does not keep the old day again', $behind === ( $told['error'] ?? '' ) && array() === $s->stays && '' === Qt_Start::pending_day( $o ), json_encode( $told ) . Qt_Start::pending_day( $o ) );

$s  = od_room( $r );
$o  = eq_order( $s, '2027-L5', array( array( 'Test Goby', 5 ) ), $r, 6 );
$id = od_ids( $s, $o )[0];
eq_save( $s, $o, $r, array( 'qt' => $r ) );
$told = eq_checkin( $s, $o, $r, array( $id => array( 5 ) ), '', 0 );
check( 'a page from before the QT was started: refused', $behind === ( $told['error'] ?? '' ) && array() === $s->stays );
$told = Admin_Workbook::checkin_request( $s, $s->order( $o ), array( 'different' => array( $id ) ), $r, $settings, 8 );
check( 'and one that says nothing of it (drawn before the update)', $behind === ( $told['error'] ?? '' ) && array() === $s->stays );
$told = Admin_Workbook::checkin_request( $s, $s->order( $o ), array( 'different' => array( $id ), 'early_gen' => '0', 'sale' => array( 'date' => '2027-01-22', 'nonce' => 'x' ) ), $r, $settings, 8 );
check_same( 'a Ready to ship day typed there and not saved is said', $behind . ' The Ready to ship day you typed was not saved.', $told['error'] ?? '' );
$told = eq_checkin( $s, $o, $r, array( $id => array( 5 ) ) );
check( 'the page as it is now: checked in', 1 === ( $told['created'] ?? 0 ) );

$s   = od_room( $r );
$o   = eq_order( $s, '2027-L6', array( array( 'Test Goby', 5 ), array( 'Test Blenny', 4 ) ), $r, 6 );
$ids = od_ids( $s, $o );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
eq_checkin( $s, $o, $r, array( $ids[0] => array( 5 ) ) );
$told = eq_checkin( $s, $o, $r, array( $ids[1] => array( 4 ) ), $r, 1 );
check( 'some fish checked in meanwhile, the QT as it was: the rest go in', 1 === ( $told['created'] ?? 0 ) );

list( $s, $o, $id ) = $open( '2027-L7' );
od_press( $s, $o, 'early_stop', $r );
$said = eq_save( $s, $o, $r, array( 'lines' => array( $id => array( 'qty_received' => '5', 'tank_id' => (string) tank_id( $s, 611 ) ) ) ) );
check( 'stopped, then a count and a tank typed for the check-in and saved: it stays stopped, and nothing is asked for', ! Early_Qt::running( $s, $o ) && 'Fish order saved. Start QT late kept for Check in received fish: QT starts Sun 12-06-26.' === $said['message'] && '' === $said['qt_late_note'], json_encode( $said['message'] ) );
$said = eq_save( $s, $o, $r, array( 'qt' => '2026-12-05' ) );
check( 'another day saved starts it', Early_Qt::running( $s, $o ) && false !== strpos( $said['message'], 'QT runs from Sat 12-05-26' ), $said['message'] );
od_press( $s, $o, 'early_stop', $r );
$s->lines[ $id ]['tank_id'] = null;
eq_save( $s, $o, $r, array( 'where' => array( 5 ) ) );
check( 'so does another building ticked', array( 'b5' ) === array_keys( Early_Qt::of( $s, $o )['set'] ) );

/* ------------------------------------------------------------------ */
echo "13. Fish in a temporary tank: the check-in taken back, and pressed again\n";

foreach ( array( 'beside a line on auto in Building 600' => true, 'the only place of the order' => false ) as $name => $beside ) {
	$s     = od_room( $r );
	$setup = ag_temp( $s, $r );
	$o     = eq_order( $s, '2027-M' . ( $beside ? 1 : 2 ), $beside ? array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ) : array( array( 'Test Goby', 5 ) ), $r, $beside ? 6 : 0 );
	$ids   = od_ids( $s, $o );
	ag_plan( $s, $ids[0], array( array( 5, 901 ) ) );
	eq_save( $s, $o, $r, array( 'qt' => $r ) );
	$day    = od_day( $s, '2026-12-05' );
	$counts = $beside ? array( $ids[0] => array( 5 ), $ids[1] => array( 4 ) ) : array( $ids[0] => array( 5 ) );
	$view   = eq_view( $s, $day );
	eq_checkin( $s, $o, $day, $counts );
	$first = od_where( $s, $o, $day );
	$undo  = od_undo( $s, $s->order( $o )['lines'][0], $day );
	$grey  = eq_grey( $s, $day );
	check( $name . ': taken back, they are not checked in yet in the temporary tank', 901 === $first['Test Goby'] && $undo && array( 's' . $setup ) === array_keys( $grey ) && false !== strpos( $grey[ 's' . $setup ][0], 'Test Goby' ), json_encode( $grey ) );
	$told = eq_checkin( $s, $o, $day, array( $ids[0] => array( 5 ) ) );
	check( $name . ': checked in again, they are in that tank', 1 === ( $told['created'] ?? 0 ) && $first === od_where( $s, $o, $day ), json_encode( $told ) . json_encode( od_where( $s, $o, $day ) ) );
	check_same( $name . ': the lists as before the count', '', eq_diff( $view, eq_view( $s, $day ) ) );
}

/* ------------------------------------------------------------------ */
echo "14. The temporary tank taken down before the count\n";

foreach ( array( 'taken down' => false, 'another one set up in its place' => true ) as $name => $new ) {
	$s     = od_room( $r );
	$setup = ag_temp( $s, $r );
	$o     = eq_order( $s, '2027-N1', array( array( 'Test Goby', 5 ) ), $r );
	$id    = od_ids( $s, $o )[0];
	ag_plan( $s, $id, array( array( 5, 901 ) ) );
	eq_save( $s, $o, $r, array( 'qt' => $r ) );
	$s->close_setup( $setup );
	if ( $new ) {
		ag_temp( $s, '2026-12-04' );
	}
	$day  = od_day( $s, '2026-12-05' );
	$told = eq_checkin( $s, $o, $day, array( $id => array( 5 ) ) );
	$gone = 'The fish of order 2027-N1 stood in a temporary tank that is taken down: To do asks nothing for them now. ' . ( $new ? '' : 'Press Edit split on the line of Test Goby and choose Keep together, or other tanks. ' ) . 'Say where they stand and Save. Their QT start stays 12-02-26.';
	check_same( $name . ': the row does not say that the QT runs, and says how to go on', 'Not checked in yet. ' . $gone, od_panel( $s, $o, $day )['text'] );
	if ( $new ) {
		$t = clone $s;
		$g = $GLOBALS['fh_options'];
		eq_save( $t, $o, $day );
		check( $name . ': saved as it is, their split names that tank: the QT runs there', 1 === count( eq_grey( $t, $day ) ) && 's' === array_key_first( eq_grey( $t, $day ) )[0], json_encode( eq_grey( $t, $day ) ) );
		$GLOBALS['fh_options'] = $g;
	}
	check( $name . ': To do asks nothing for them, and the list of fish orders does not say that it runs', array() === eq_grey( $s, $day ) && array( $o => 'QT start 12-02-26 · not checked in yet' ) === Early_Qt::list_notes( $s, $day ), json_encode( Early_Qt::list_notes( $s, $day ) ) );
	check_same( $name . ': the check-in says what the row says, or its Save what is wrong with the split', $new ? 'Nothing was checked in. ' . $gone : 'Line 1 (Test Goby): a part of the split names a tank that takes no arrivals (Spa tanks and quarantine temporary tanks only). Nothing was saved.', $told['error'] ?? json_encode( $told ) );
}
Splits::keep( array( $id => array() ) ); // Edit split, Keep together.
check_same( 'the split taken off: only where they stand is still to say', 'Not checked in yet. The fish of order 2027-N1 stood in a temporary tank that is taken down: To do asks nothing for them now. Say where they stand and Save. Their QT start stays 12-02-26.', od_panel( $s, $o, $day )['text'] );
eq_save( $s, $o, $day, array( 'where' => array( 6 ) ) );
check( 'said and saved: the QT runs there, on its own day', 0 === strpos( od_panel( $s, $o, $day )['text'], 'QT running since 12-02-26 — not checked in yet. Test Goby in Building 600' ), od_panel( $s, $o, $day )['text'] );
$told = eq_checkin( $s, $o, $day, array( $id => array( 5 ) ) );
check( 'and checked in there', 1 === ( $told['created'] ?? 0 ) && 6 === intdiv( od_where( $s, $o, $day )['Test Goby'], 100 ), json_encode( $told ) );

$s     = od_room( $r );
$setup = ag_temp( $s, $r );
$o     = eq_order( $s, '2027-N2', array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), $r, 6 );
$ids   = od_ids( $s, $o );
ag_plan( $s, $ids[0], array( array( 5, 901 ) ) );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
$s->close_setup( $setup );
check_same( 'one of two waters gone: the row says to open that line\'s split too', 'QT running since 12-02-26 — not checked in yet. Test Goby, Test Tang in Building 600 since Received 12-02-26 (QT day 1 today). Press Edit split on the line of Test Goby and choose Keep together, or other tanks.', od_panel( $s, $o, $r )['text'] );
eq_save( $s, $o, $r, array( 'lines' => array( $ids[0] => array( 'split' => '' ) ) ) ); // Keep together, as the row says.
$told = eq_checkin( $s, $o, $r, array( $ids[1] => array( 4, 0, 512 ) ) );
check_same( 'one of two waters gone: only the one that is there is offered', 'Nothing was checked in. Test Tang (Tank 512) is in Building 500, but its QT has run in Building 600 since 12-02-26. Choose a tank in Building 600, or check it in there and then move it.', $told['error'] ?? json_encode( $told ) );

/* ------------------------------------------------------------------ */
echo "15. Both buildings ticked, a tank typed on only some of the lines\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-O1', array( array( 'Test Chromis', 6, 611 ), array( 'Test Tang', 2, 523 ), array( 'Test Goby', 5 ), array( 'Test Blenny', 4 ), array( 'Test Wrasse', 8 ), array( 'Test Dart', 3 ) ), $r );
eq_save( $s, $o, $r, array( 'qt' => $r, 'where' => array( 5, 6 ) ) );
$grey  = 'Not checked in yet: fish order 2027-O1 (Reef Supply Co). QT day 1, since 12-02-26. Their steps are on this list. Check them in when you have counted them.';
$board = 'Fish order 2027-O1 — QT day 1, not checked in yet';
check_same( 'To do names the order, not a part of its fish', array( 'b5' => array( $grey ), 'b6' => array( $grey ) ), eq_grey( $s, $r ) );
check_same( 'the Board shows no count of a part', array( 'b5' => array( $board ), 'b6' => array( $board ) ), ag_board( $s, $r ) );
$ids = od_ids( $s, $o );
eq_checkin( $s, $o, $r, array( $ids[2] => array( 5 ), $ids[3] => array( 4 ), $ids[4] => array( 8 ), $ids[5] => array( 3 ) ) );
check_same( 'the lines with no tank counted: now each building names its own', array( 'b5' => array( $board . ' (Test Tang · 2 ordered, not counted)' ), 'b6' => array( $board . ' (Test Chromis · 6 ordered, not counted)' ) ), ag_board( $s, $r ) );
$s = od_room( $r );
$o = eq_order( $s, '2027-O2', array( array( 'Test Chromis', 6, 611 ), array( 'Test Goby', 5 ) ), $r, 5 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
check_same( 'one building ticked: nobody guesses, both are named', array( 'b5' => array( 'Fish order 2027-O2 — QT day 1, not checked in yet (Test Goby · 5 ordered, not counted)' ), 'b6' => array( 'Fish order 2027-O2 — QT day 1, not checked in yet (Test Chromis · 6 ordered, not counted)' ) ), ag_board( $s, $r ) );

/* ------------------------------------------------------------------ */
echo "16. A line split over two waters is counted once\n";

$s     = od_room( $r );
$setup = ag_temp( $s, $r );
$o     = eq_order( $s, '2027-P1', array( array( 'Test Goby', 5 ), array( 'Test Tang', 23 ) ), $r, 6 );
$ids   = od_ids( $s, $o );
ag_plan( $s, $ids[0], array( array( 2, 901 ), array( 1, 611 ), array( 1, 621 ) ) ); // One fish more than the plan says: it stays in the first tank.
eq_save( $s, $o, $r, array( 'qt' => $r ) );
$board = 'Fish order 2027-P1 — QT day 1, not checked in yet';
check_same( 'the parts of each water: 25 and 3 of 28', array( 'b6' => array( $board . ' (Test Goby, Test Tang · 25 ordered, not counted)' ), 's' . $setup => array( $board . ' (Test Goby · 3 ordered, not counted)' ) ), ag_board( $s, $r ) );

/* ------------------------------------------------------------------ */
echo "17. A line with nothing ordered, its check-in taken back\n";

$qt  = '2026-12-03';
$day = '2026-12-05'; // Day 3 of the QT: the first dose of the medication is due.
foreach ( array( 'the only line' => array( array( 'Test Dart', 0 ) ), 'two such lines' => array( array( 'Test Dart', 0 ), array( 'Test Tang', 0 ) ), 'beside a line that was ordered' => array( array( 'Test Dart', 0 ), array( 'Test Tang', 4 ) ) ) as $name => $lines ) {
	$s   = od_room( $r );
	$o   = eq_order( $s, '2027-Q1', $lines, $r, 6 );
	$ids = od_ids( $s, $o );
	eq_save( $s, $o, $r, array( 'qt' => $qt ) );
	cu_dose( $s, 6, $qt );
	od_day( $s, $day );
	$view   = eq_view( $s, $day );
	$counts = array_fill_keys( $ids, array( 3 ) );
	eq_checkin( $s, $o, $day, $counts );
	foreach ( $ids as $n => $id ) {
		check( "$name: arrival " . ( $n + 1 ) . ' is taken back', od_undo( $s, $s->order( $o )['lines'][ $n ], $day ) );
		check_same( "$name: To do asks what it asked", '', eq_diff( $view, eq_view( $s, $day ) ) );
		check( "$name: they are not checked in yet, by name", false !== strpos( eq_grey( $s, $day )['b6'][0] ?? '', $lines[ $n ][0] ), json_encode( eq_grey( $s, $day ) ) );
		$panel = od_panel( $s, $o, $day );
		check( "$name: the order page has its row and its day", $panel['running'] && $qt === $panel['day'] && 0 === strpos( $panel['text'], 'QT running since 12-03-26 — not checked in yet.' ), $panel['text'] );
	}
	$told = eq_checkin( $s, $o, $day, $counts );
	$days = array_unique( array_map( static function ( $line ) use ( $s, $day, $settings ) { return $s->stay( $line['stay_id'], $day, $settings )['qt_start_date']; }, $s->order( $o )['lines'] ) );
	check( "$name: counted again: on the QT start they had, not on Received", count( $ids ) === ( $told['created'] ?? 0 ) && array( $qt ) === array_values( $days ), json_encode( $told ) . json_encode( $days ) );
	check_same( "$name: and nothing done so far is asked again or lost", '', eq_diff( $view, eq_view( $s, $day ) ) );
}
od_undo( $s, $s->order( $o )['lines'][0], $day );
$id = $ids[0];
$s->set_line_received( $id, null ); // "Did not come", then "it came after all", as the phone leaves it.
check( 'no Received number either: it still waits', false !== strpos( eq_grey( $s, $day )['b6'][0] ?? '', '— Test Dart.' ) && od_panel( $s, $o, $day )['running'], json_encode( eq_grey( $s, $day ) ) );
$s->set_line_received( $id, 0 ); // "Did not come".
Early_Qt_Order::settle( $s, $o, $day, $settings );
check( 'Received 0: it did not come, nothing is asked for it', array() === eq_grey( $s, $day ) && ! od_panel( $s, $o, $day )['running'] && array() === Early_Qt::index() );

// A bag of a fish nobody ordered, put in with the phone and taken back there: no fish to wait for, as the phone says.
$s = od_room( $r );
$o = eq_order( $s, '2027-Q2', array( array( 'Test Dart', 0 ), array( 'Test Tang', 4 ) ), $r, 6 );
$id = od_ids( $s, $o )[0];
$s->set_line_received( $id, 2 );
Orders::check_in( $s, $s->order( $o ), $r, $settings, $base, 6, array( 'only_line_ids' => array( $id ), 'status' => false, 'arrival_note' => Unpack::bag_note( 'abcdef' ) ) );
check( 'a bag of a fish nobody ordered, taken back on the phone', od_undo( $s, $s->order( $o )['lines'][0], $r ) );
$s->set_line_counts( $id, null, 0 ); // Unpack_Bag::sync_line().
eq_save( $s, $o, $r, array( 'qt' => $r ) );
check( 'History names the one that waits', false !== strpos( json_encode( od_notes( $s ), JSON_UNESCAPED_UNICODE ), 'not checked in yet (Test Tang)' ), json_encode( od_notes( $s ) ) );
check( 'the QT of the order then started: only the fish that wait are named', false !== strpos( eq_grey( $s, $r )['b6'][0] ?? '', '— Test Tang. QT day 1' ) && false === strpos( od_panel( $s, $o, $r )['text'], 'Test Dart' ), json_encode( eq_grey( $s, $r ) ) );
eq_checkin( $s, $o, $r, array( od_ids( $s, $o )[1] => array( 4 ) ) );
check( 'and with those counted nothing waits any more', array() === eq_grey( $s, $r ) && ! od_panel( $s, $o, $r )['running'] );

/* ------------------------------------------------------------------ */
echo "18. The Received date emptied, then Check in\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-R1', array( array( 'Test Goby', 5 ) ), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
$id = od_ids( $s, $o )[0];
foreach ( array( $r => $r, '2026-12-06' => '2026-12-05' ) as $start => $on ) {
	od_day( $s, $on );
	$s->update_order_fields( $o, array( 'received_date' => $r ) );
	eq_save( $s, $o, $on, array( 'qt' => $start ) );
	$s->update_order_fields( $o, array( 'received_date' => null ) );
	$told = eq_checkin( $s, $o, $on, array( $id => array( 5 ) ) );
	check_same( "QT start $start, on $on: it says what to do", 'Nothing was checked in. Type the Received date and Save first.', $told['error'] ?? json_encode( $told ) );
	check( 'nothing is written, and it stays on the page', array() === $s->stays && ! empty( $told['stay'] ) );
}
$s->update_order_fields( $o, array( 'received_date' => $r ) );
$told = eq_checkin( $s, $o, $on, array( $id => array( 5 ) ) );
check( 'typed again: checked in, received on that day', 1 === ( $told['created'] ?? 0 ) && $r === $s->stay( 1, $on, $settings )['checkin_date'], json_encode( $told ) );

/* ------------------------------------------------------------------ */
echo "19. A late bag taken back\n";

$qt   = '2026-12-04';
$day  = '2026-12-06';
$desk = 'The QT of fish order %s has run since 12-04-26, and its fish are not checked in yet. Check them in at the desk: Systems, Fish orders, this order, Check in received fish.';
/** An order whose QT ran from the 4th before its count on the 6th: the first $counts lines checked in at the desk. */
$late = static function ( $ref, array $lines, array $counts ) use ( $r, $qt, $day ) {
	$s = od_room( $r );
	$o = eq_order( $s, $ref, $lines, $r, 6 );
	eq_save( $s, $o, $r, array( 'qt' => $qt ) );
	od_work( $s, 6, $qt, '2026-12-05' );
	od_day( $s, $day );
	$ids = od_ids( $s, $o );
	eq_checkin( $s, $o, $day, array_combine( array_slice( $ids, 0, count( $counts ) ), array_map( static function ( $n ) { return array( $n ); }, $counts ) ) );
	return array( $s, $o, $ids );
};
foreach ( array( 'the QT start as it was' => '', 'the QT start moved on its card' => '2026-12-05' ) as $name => $moved ) {
	list( $s, $o, $ids ) = $late( '2027-S1', array( array( 'Test Goby', 5 ) ), array( 5 ) );
	if ( '' !== $moved ) {
		Qt_Start::set_for_order( $s, $s->order( $o ), $moved, $base, $day, $settings );
	}
	$notes = od_notes( $s );
	$view  = eq_view( $s, $day );
	$said  = od_bag( $s, $o, $ids[0], 1, $day, 'bag0000001' );
	check( "$name: every fish checked in, one more bag goes in", 0 === strpos( $said, 'Line 1 Test Goby: ' ) && 6 === (int) $s->order( $o )['lines'][0]['qty_received'], $said );
	check( "$name: and is taken back", od_undo_last( $s, $o, $ids[0], $day ) && 5 === (int) $s->order( $o )['lines'][0]['qty_received'] );
	check( "$name: no screen says that the order is not checked in yet", array() === Early_Qt::list_notes( $s, $day ) && array() === eq_grey( $s, $day ) && '' === ag_phone( $s, $o, $day ) && ! od_panel( $s, $o, $day )['running'] && array() === Early_Qt::index(), json_encode( Early_Qt::list_notes( $s, $day ) ) . ag_phone( $s, $o, $day ) );
	check_same( "$name: History gets no line about it", $notes, od_notes( $s ) );
	check_same( "$name: To do asks what it asked", '', eq_diff( $view, eq_view( $s, $day ) ) );
	$said = od_bag( $s, $o, $ids[0], 1, $day, 'bag0000002' );
	check( "$name: the next bag goes in", 0 === strpos( $said, 'Line 1 Test Goby: ' ), $said );
}
foreach ( array( 'the QT start as it was' => '', 'the QT start moved on its card' => '2026-12-05' ) as $name => $moved ) {
	list( $s, $o, $ids ) = $late( '2027-S2', array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), array( 5 ) );
	if ( '' !== $moved ) {
		Qt_Start::set_for_order( $s, $s->order( $o ), $moved, $base, $day, $settings );
	}
	$note = array( 'type' => 'arrival', 'qty' => 1, 'note' => Unpack::bag_note( 'bag0000003' ) ) + $base; // A bag of the counted line that went in before (the phone takes none while the others wait).
	$s->record_event( (int) $s->order( $o )['lines'][0]['stay_id'], $note, $day, $settings );
	$was = array( Early_Qt::list_notes( $s, $day ), eq_grey( $s, $day ), od_panel( $s, $o, $day )['text'], od_notes( $s ), Early_Qt::index() );
	check( "$name: another line still waits, and the row names it alone", array() !== $was[0] && false !== strpos( $was[2], 'Test Tang in Building 600' ), $was[2] );
	od_undo_last( $s, $o, $ids[0], $day );
	check_same( "$name: a bag of the counted line taken back changes nothing of it", json_encode( $was ), json_encode( array( Early_Qt::list_notes( $s, $day ), eq_grey( $s, $day ), od_panel( $s, $o, $day )['text'], od_notes( $s ), Early_Qt::index() ) ) );
}
list( $s, $o, $ids ) = $late( '2027-S3', array( array( 'Test Goby', 5 ) ), array( 5 ) );
ag_add_line( $s, $o, 'Test Tang', 3 );
od_bag( $s, $o, $ids[0], 1, $day, 'bag0000004' );
od_undo_last( $s, $o, $ids[0], $day );
check( 'a line typed after everything was counted: a late bag taken back starts nothing for it', array() === eq_grey( $s, $day ) && array() === Early_Qt::index() );
list( $s, $o, $ids ) = $late( '2027-S4', array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), array( 5 ) );
eq_save( $s, $o, $day, array( 'lines' => array( $ids[1] => array( 'qty_received' => '0' ) ) ) );
$asleep = $GLOBALS['fh_options'][ Early_Qt::OPTION ];
od_bag( $s, $o, $ids[0], 1, $day, 'bag0000005' );
od_undo_last( $s, $o, $ids[0], $day );
check( 'beside a line that did not come: it stays as it was', $asleep === $GLOBALS['fh_options'][ Early_Qt::OPTION ] && array() === Early_Qt::list_notes( $s, $day ), json_encode( $GLOBALS['fh_options'][ Early_Qt::OPTION ] ) );

// The part of a split that went to another tank: its own Undo is no count taken back either.
$s = od_room( $r );
$o = eq_order( $s, '2027-S5', array( array( 'Test Goby', 5 ) ), $r, 6 );
$id = od_ids( $s, $o )[0];
ag_plan( $s, $id, array( array( 3, 611 ), array( 2, 621 ) ) );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
eq_checkin( $s, $o, $r, array( $id => array( 5 ) ) );
$own  = (int) $s->order( $o )['lines'][0]['stay_id'];
$part = array_values( array_diff( array_keys( $s->stays ), array( $own ) ) );
$got  = array_values( array_filter( $s->events( (int) ( $part[0] ?? 0 ) ), static function ( $e ) { return 'arrival' === (string) $e['type']; } ) );
check( 'a split check-in: the part in the other tank taken back', 1 === count( $part ) && $s->undo_event( $s->stay( $part[0], $r, $settings ), $got[0], $base, $r, $settings ) );
check( 'the line is still in: nothing says that it is not', array() === Early_Qt::list_notes( $s, $r ) && array() === Early_Qt::index() );

echo "20. A closed order whose check-in is taken back\n";

foreach ( array( 'the QT start as it was' => $qt, 'the QT start moved on its card' => '2026-12-05' ) as $name => $start ) {
	list( $s, $o, $ids ) = $late( '2027-T1', array( array( 'Test Goby', 5 ) ), array( 5 ) );
	if ( $qt !== $start ) {
		Qt_Start::set_for_order( $s, $s->order( $o ), $start, $base, $day, $settings );
	}
	$view = eq_view( $s, $day );
	eq_save( $s, $o, $day, array( 'header' => array( 'status' => 'closed' ) ) );
	$notes = od_notes( $s );
	check( "$name: taken back", od_undo_last( $s, $o, $ids[0], $day ) );
	check( "$name: the list and To do say nothing of a closed order, and History gets no line", array() === Early_Qt::list_notes( $s, $day ) && array() === eq_grey( $s, $day ) && '' === od_panel( $s, $o, $day )['text'] && $notes === od_notes( $s ), json_encode( Early_Qt::list_notes( $s, $day ) ) );
	eq_save( $s, $o, $day, array( 'header' => array( 'status' => 'received' ) ) );
	check( "$name: opened again, its fish are not checked in yet, on the QT start they had", array( $o => 'QT since ' . FisHotel\Misc\Dates::us( $start ) . ' · not checked in yet' ) === Early_Qt::list_notes( $s, $day ), json_encode( Early_Qt::list_notes( $s, $day ) ) );
	check_same( "$name: and To do asks what it asked", '', eq_diff( $view, eq_view( $s, $day ) ) );
	$told = eq_checkin( $s, $o, $day, array( $ids[0] => array( 5 ) ) );
	check( "$name: counted again: on that day", 1 === ( $told['created'] ?? 0 ) && $start === $s->stay( (int) $s->order( $o )['lines'][0]['stay_id'], $day, $settings )['qt_start_date'] && '' === eq_diff( $view, eq_view( $s, $day ) ), json_encode( $told ) );
}
// Both lines of a closed order taken back, their QT start moved before: opened again, both are on that day.
list( $s, $o, $ids ) = $late( '2027-T3', array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), array( 5, 4 ) );
Qt_Start::set_for_order( $s, $s->order( $o ), '2026-12-05', $base, $day, $settings );
$view = eq_view( $s, $day );
eq_save( $s, $o, $day, array( 'header' => array( 'status' => 'closed' ) ) );
od_undo_last( $s, $o, $ids[0], $day );
od_undo_last( $s, $o, $ids[1], $day );
eq_save( $s, $o, $day, array( 'header' => array( 'status' => 'received' ) ) );
check( 'two lines taken back while it was closed: opened again, both wait on the day they had', false !== strpos( eq_grey( $s, $day )['b6'][0] ?? '', '— Test Goby, Test Tang. QT day 2, since 12-05-26.' ) && '' === eq_diff( $view, eq_view( $s, $day ) ), json_encode( eq_grey( $s, $day ) ) );
// The day is the group's only once: another day chosen later is not put back by a line that did not come and then came.
list( $s, $o, $ids ) = $late( '2027-T2', array( array( 'Test Goby', 5 ) ), array( 5 ) );
od_undo_last( $s, $o, $ids[0], $day );
od_day( $s, '2026-12-07' );
eq_save( $s, $o, '2026-12-07', array( 'qt' => '2026-12-05' ) );
eq_save( $s, $o, '2026-12-07', array( 'lines' => array( $ids[0] => array( 'qty_received' => '0' ) ) ) );
check( 'taken back, another day saved, Received 0: nothing is asked', array() === eq_grey( $s, '2026-12-07' ) && array() === Early_Qt::index() );
eq_save( $s, $o, '2026-12-07', array( 'lines' => array( $ids[0] => array( 'qty_received' => '5' ) ) ) );
check( 'and corrected: on the day that was saved', '2026-12-05' === Early_Qt::main_day( Early_Qt::of( $s, $o )['set'] ?? array() ), json_encode( Early_Qt::of( $s, $o ) ) );

echo "21. The count and a late bag of the same line both taken back: counted again at the desk\n";

foreach ( array( 'five ordered' => 5, 'nothing ordered' => 0 ) as $name => $ordered ) {
	list( $s, $o, $ids ) = $late( '2027-U1', array( array( 'Test Dart', $ordered ) ), array( 3 ) );
	$view = eq_view( $s, $day );
	$none = array_keys( od_panel( $s, $o, $day )['again'] );
	od_bag( $s, $o, $ids[0], 2, $day, 'bag0000006' );
	od_undo_last( $s, $o, $ids[0], $day );
	od_undo_last( $s, $o, $ids[0], $day );
	$panel = od_panel( $s, $o, $day );
	check( "$name: both taken back, no Received number is left", null === $s->order( $o )['lines'][0]['qty_received'] );
	check( "$name: To do names them, and the row is there", false !== strpos( eq_grey( $s, $day )['b6'][0] ?? '', '— Test Dart. QT day 3' ) && $panel['running'], json_encode( eq_grey( $s, $day ) ) );
	check_same( "$name: the phone sends to the desk", sprintf( $desk, '2027-U1' ), ag_phone( $s, $o, $day ) );
	check_same( "$name: and there the line has its boxes again, only now", array( array(), $ids ), array( $none, array_keys( $panel['again'] ) ) );
	$told = eq_checkin( $s, $o, $day, array( $ids[0] => array( 4, 1, 621 ) ) );
	$stay = $s->stay( (int) $s->order( $o )['lines'][0]['stay_id'], $day, $settings );
	check( "$name: another count, one dead and another tank typed there: checked in so", 1 === ( $told['created'] ?? 0 ) && 3 === (int) $stay['qty_live'] && $qt === $stay['qt_start_date'] && array( 'Test Dart' => 621 ) === od_where( $s, $o, $day ), json_encode( $told ) . json_encode( $stay['qty_live'] ) );
	check_same( "$name: and nothing is asked again", '', eq_diff( $view, eq_view( $s, $day ) ) );
	check( "$name: in again, its boxes are gone", array() === array_keys( od_panel( $s, $o, $day )['again'] ) );
	eq_save( $s, $o, $day, array( 'old_page' => true, 'lines' => array( $ids[0] => array( 'qty_received' => '9', 'qty_doa' => '0', 'tank_id' => (string) tank_id( $s, 611 ) ) ) ) );
	check( "$name: a page left open that still has them changes no line that is in", 4 === (int) $s->order( $o )['lines'][0]['qty_received'] && array( 'Test Dart' => 621 ) === od_where( $s, $o, $day ) && tank_id( $s, 621 ) === (int) $s->order( $o )['lines'][0]['tank_id'] );
}
// Beside a line that is in: only the line that waits is typed again, and only by a page that has its boxes.
list( $s, $o, $ids ) = $late( '2027-U5', array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), array( 5, 4 ) );
od_undo_last( $s, $o, $ids[1], $day );
check( 'one of two lines taken back: only that one has its boxes', array( $ids[1] ) === array_keys( od_panel( $s, $o, $day )['again'] ) );
eq_save( $s, $o, $day, array( 'old_page' => true, 'lines' => array( $ids[0] => array( 'qty_received' => '9', 'qty_doa' => '0', 'tank_id' => '' ), $ids[1] => array( 'qty_received' => '3' ) ) ) );
check_same( 'a number posted for the one that is in is not taken', array( 5, 3 ), array_column( $s->order( $o )['lines'], 'qty_received' ) );
$page = array();
foreach ( $s->order( $o )['lines'] as $line ) {
	$page[] = array( 'id' => (string) $line['id'], 'species' => $line['species'], 'qty_ordered' => (string) $line['qty_ordered'] ); // Both rows as they are drawn for lines that are in.
}
eq_save( $s, $o, $day, array( 'header' => array( 'lines' => $page ) ) );
check_same( 'a page drawn before it was taken back has no boxes, and its Save empties nothing', array( 5, 3 ), array_column( $s->order( $o )['lines'], 'qty_received' ) );
// A bag put in and taken back BEFORE the QT was started: from then on the phone sends to the desk, so the desk takes the count.
$s  = od_room( $r );
$o  = eq_order( $s, '2027-U2', array( array( 'Test Goby', 5 ) ), $r, 6 );
$id = od_ids( $s, $o )[0];
od_bag( $s, $o, $id, 2, $r, 'bag0000007' );
od_undo_last( $s, $o, $id, $r );
check( 'an order whose QT does not run: no box, the phone takes its bags, as before', array() === array_keys( od_panel( $s, $o, $r )['again'] ) && '' === ag_phone( $s, $o, $r ) );
eq_save( $s, $o, $r, array( 'old_page' => true, 'lines' => array( $id => array( 'qty_received' => '4', 'qty_doa' => '0', 'tank_id' => '' ) ) ) );
check( 'and a number posted for such a line is not taken, as before', null === $s->order( $o )['lines'][0]['qty_received'] );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
check( 'its QT started: the line has its boxes', array( $id ) === array_keys( od_panel( $s, $o, $r )['again'] ) );
$said = eq_save( $s, $o, $r, array( 'lines' => array( $id => array( 'qty_received' => '5' ) ) ) );
check( 'Received typed and saved: Check in received fish can be pressed', true === $said['can_checkin'] && 5 === (int) $s->order( $o )['lines'][0]['qty_received'] );
$told = eq_checkin( $s, $o, $r, array( $id => array( 5 ) ) );
check( 'and pressed: checked in', 1 === ( $told['created'] ?? 0 ) && 5 === (int) $s->stay( (int) $s->order( $o )['lines'][0]['stay_id'], $r, $settings )['qty_live'], json_encode( $told ) );
// The same, that bag in a tank of the other building: the Tank box is where it is put right.
$s  = od_room( $r );
$o  = eq_order( $s, '2027-U6', array( array( 'Test Goby', 5 ) ), $r );
$id = od_ids( $s, $o )[0];
od_bag( $s, $o, $id, 2, $r, 'bag0000009', 511 );
od_undo_last( $s, $o, $id, $r );
eq_save( $s, $o, $r, array( 'qt' => $r, 'where' => array( 6 ) ) );
check( 'the bag stood in Tank 511: the QT runs in Building 500, and the row says so', false !== strpos( od_panel( $s, $o, $r )['text'], 'Test Goby in Building 500 since' ), od_panel( $s, $o, $r )['text'] );
eq_save( $s, $o, $r, array( 'where' => array( 6 ), 'lines' => array( $id => array( 'qty_received' => '5', 'tank_id' => '' ) ) ) );
check( 'Tank put on auto, Building 600 ticked and saved: it runs there alone', array( 'b6' ) === array_keys( eq_grey( $s, $r ) ) && false !== strpos( od_panel( $s, $o, $r )['text'], 'Test Goby in Building 600 since' ), od_panel( $s, $o, $r )['text'] );
$told = eq_checkin( $s, $o, $r, array( $id => array( 5 ) ) );
check( 'and checked in there', 1 === ( $told['created'] ?? 0 ) && 6 === intdiv( od_where( $s, $o, $r )['Test Goby'], 100 ), json_encode( $told ) . json_encode( od_where( $s, $o, $r ) ) );
// "Did not come" by mistake on such a line: its box stays, so the number can be corrected.
list( $s, $o, $ids ) = $late( '2027-U3', array( array( 'Test Goby', 5 ) ), array( 5 ) );
od_undo_last( $s, $o, $ids[0], $day );
eq_save( $s, $o, $day, array( 'lines' => array( $ids[0] => array( 'qty_received' => '0' ) ) ) );
check( 'Received 0 typed: nothing is asked for them, and the box is still there', array() === eq_grey( $s, $day ) && $ids === array_keys( od_panel( $s, $o, $day )['again'] ) );
eq_save( $s, $o, $day, array( 'lines' => array( $ids[0] => array( 'qty_received' => '5' ) ) ) );
check( 'corrected: not checked in yet again', false !== strpos( eq_grey( $s, $day )['b6'][0] ?? '', '— Test Goby. QT day 3' ) );
$view_src = (string) file_get_contents( dirname( __DIR__ ) . '/views/order.php' );
check( 'the page draws Received, DOA and Tank as boxes for these lines', 3 === substr_count( $view_src, '<?php if ( $linked && ! $again ) : ?>' ) );

// A fish nobody ordered, its only bag taken back, and a Received number typed for it since: it is there, so it waits.
$s  = od_room( $r );
$o  = eq_order( $s, '2027-U4', array( array( 'Test Dart', 0 ), array( 'Test Tang', 4 ) ), $r, 6 );
$id = od_ids( $s, $o )[0];
od_bag( $s, $o, $id, 2, $r, 'bag0000008' );
od_undo_last( $s, $o, $id, $r );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
check( 'a bag of a fish nobody ordered taken back: it is not waited for', false === strpos( json_encode( eq_grey( $s, $r ) ), 'Test Dart' ) );
eq_save( $s, $o, $r, array( 'lines' => array( $id => array( 'qty_received' => '2' ) ) ) );
check( 'Received 2 typed for it: To do and the row name it', false !== strpos( eq_grey( $s, $r )['b6'][0] ?? '', '— Test Dart, Test Tang.' ) && false !== strpos( od_panel( $s, $o, $r )['text'], 'Test Dart, Test Tang in Building 600' ), json_encode( eq_grey( $s, $r ) ) );

// The same in the other building: a wrong fish, its bag taken back. It waits for nothing, so no Save says it stands
// there, and no Save adds that building — whether the QT runs already or is still to start.
foreach ( array( 'it runs' => $r, 'it is still to start' => '2026-12-04' ) as $when => $start ) {
	$s   = od_room( $r );
	$o   = eq_order( $s, '2027-U5', array( array( 'Test Dart', 0 ), array( 'Test Tang', 4 ) ), $r, 6 );
	$ids = od_ids( $s, $o );
	od_bag( $s, $o, $ids[0], 2, $r, 'bag0000009', 511 );
	check( "$when: the wrong fish is taken back out of the other building", od_undo_last( $s, $o, $ids[0], $r ) && tank_id( $s, 511 ) === (int) $s->order( $o )['lines'][0]['tank_id'] );
	$said = (string) eq_save( $s, $o, $r, array( 'qt' => $start ) )['message'];
	check( "$when: the Save that starts it names Building 600 only", false !== strpos( $said, 'Building 600' ) && false === strpos( $said, 'Building 500' ) && false === strpos( $said, 'Test Dart' ), $said );
	$gen = Early_Qt::of( $s, $o )['gen'];
	foreach ( array( 'the next Save', 'and the one after' ) as $again ) {
		check_same( "$when: $again has nothing to say", 'Fish order saved.', (string) eq_save( $s, $o, $r )['message'] );
	}
	check_same( "$when: and nothing is written", array( $gen, array( 'b6' ) ), array( Early_Qt::of( $s, $o )['gen'], array_keys( Early_Qt::of( $s, $o )['set'] ) ) );
	od_day( $s, $start );
	check_same( "$when: only Building 600 is asked for it", array( 'b6' ), array_keys( eq_grey( $s, $start ) ) );
	eq_save( $s, $o, $start, array( 'lines' => array( $ids[0] => array( 'qty_received' => '2' ) ) ) );
	check( "$when: a number typed for it: it is there after all, and the page says where", false !== strpos( (string) eq_save( $s, $o, $start )['message'] . od_panel( $s, $o, $start )['text'], 'Building 500' ) );
}

// Dead on arrival, on a line that is typed again: its box shows the number that is stored, and no Save changes it.
$doa = static function ( $s, $o, $day ) {
	return array( (int) $s->order( $o )['lines'][0]['qty_doa'], (int) eq_page( $s, $o, $day )['post']['lines'][0]['qty_doa'] );
};
list( $s, $o, $ids ) = $late( '2027-U7', array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), array() );
eq_checkin( $s, $o, $day, array( $ids[0] => array( 5, 1 ) ) );
check( 'five came, one dead: the loss and the check-in taken back', od_undo_last( $s, $o, $ids[0], $day, 'loss' ) && od_undo_last( $s, $o, $ids[0], $day ) );
check_same( 'its DOA box shows the one that is stored', array( 1, 1 ), $doa( $s, $o, $day ) );
eq_save( $s, $o, $day, array( 'lines' => array( $ids[0] => array( 'qty_received' => '5', 'qty_doa' => '2' ) ) ) );
check_same( 'two typed and saved: two on the page opened again', array( 2, 2 ), $doa( $s, $o, $day ) );
eq_save( $s, $o, $day );
check_same( 'and a Save with nothing typed keeps them', array( 2, 2 ), $doa( $s, $o, $day ) );
$told = eq_checkin( $s, $o, $day, array( $ids[0] => array( (int) eq_page( $s, $o, $day )['post']['lines'][0]['qty_received'], (int) eq_page( $s, $o, $day )['post']['lines'][0]['qty_doa'] ) ) );
check_same( 'checked in as the page stands: three are alive', array( 1, 3 ), array( $told['created'] ?? 0, (int) $s->stay( (int) $s->order( $o )['lines'][0]['stay_id'], $day, $settings )['qty_live'] ) );

echo "22. The Tank box of a line taken back\n";

// (Every other way a check-in is taken back: early-qt-taken-back-test.php.)
$s     = od_room( $r );
$setup = ag_temp( $s, $r );
$o     = eq_order( $s, '2027-V1', array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), $r, 6 );
$ids   = od_ids( $s, $o );
ag_plan( $s, $ids[0], array( array( 5, 901 ) ) );
eq_save( $s, $o, $r, array( 'qt' => $qt ) );
od_day( $s, $day );
$auto = eq_page( $s, $o, $day )['tanks'][ $ids[1] ];
eq_checkin( $s, $o, $day, array( $ids[0] => array( 5 ), $ids[1] => array( 4 ) ) );
od_undo_last( $s, $o, $ids[0], $day );
$page = eq_page( $s, $o, $day );
check_same( 'it offers the temporary tank its QT runs in, after the Spa tanks, and shows it as chosen', array( $auto + array( '901' => (string) tank_id( $s, 901 ) ), (string) tank_id( $s, 901 ) ), array( $page['tanks'][ $ids[0] ], $page['post']['lines'][0]['tank_id'] ) );
check( 'a line that is in has no box', ! isset( $page['tanks'][ $ids[1] ] ) );
od_undo_last( $s, $o, $ids[1], $day );
$page = eq_page( $s, $o, $day );
check_same( 'the other line, taken back too, is offered it as well and still shows its own', array( $auto + array( '901' => (string) tank_id( $s, 901 ) ), (string) $s->order( $o )['lines'][1]['tank_id'] ), array( $page['tanks'][ $ids[1] ], $page['post']['lines'][1]['tank_id'] ) );
$said = eq_save( $s, $o, $day );
check( 'Save with nothing typed: they stay there, and nothing is written', 'Fish order saved.' === $said['message'] && tank_id( $s, 901 ) === (int) $s->order( $o )['lines'][0]['tank_id'] && array( 'b6', 's' . $setup ) === array_keys( eq_grey( $s, $day ) ) && 1 === Early_Qt::of( $s, $o )['gen'], json_encode( $said['message'] ) );
eq_save( $s, $o, $day, array( 'lines' => array( $ids[0] => array( 'tank_id' => (string) tank_id( $s, 621 ) ) ) ) );
check( 'only the Tank changed, and saved: they are read there', 621 === (int) $s->tank( $s->order( $o )['lines'][0]['tank_id'] )['number'] && array( 'b6' ) === array_keys( eq_grey( $s, $day ) ), json_encode( eq_grey( $s, $day ) ) );
eq_save( $s, $o, $day, array( 'header' => array( 'status' => 'closed' ) ) );
check( 'closed: no line has boxes', array() === eq_page( $s, $o, $day )['tanks'] && array() === od_panel( $s, $o, $day )['again'] );
eq_save( $s, $o, $day, array( 'header' => array( 'status' => 'received' ) ) );
check_same( 'opened again: both have them', $ids, array_keys( eq_page( $s, $o, $day )['tanks'] ) );
$told = eq_checkin( $s, $o, $day, array( $ids[0] => array( 5 ), $ids[1] => array( 4 ) ) );
check( 'and are checked in from there', 2 === ( $told['created'] ?? 0 ) && 621 === od_where( $s, $o, $day )['Test Goby'], json_encode( $told ) );

// Stopped: the check-in goes where it always did, so the box shows no temporary tank; the Stop taken back, it is there again.
$s = od_room( $r );
ag_temp( $s, $r );
$o  = eq_order( $s, '2027-V2', array( array( 'Test Goby', 5 ) ), $r );
$id = od_ids( $s, $o )[0];
ag_plan( $s, $id, array( array( 5, 901 ) ) );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
eq_checkin( $s, $o, $r, array( $id => array( 5 ) ) );
od_undo_last( $s, $o, $id, $r );
od_press( $s, $o, 'early_stop', $r );
$page = eq_page( $s, $o, $r );
eq_save( $s, $o, $r );
check( 'its QT stopped: auto', '' === $page['post']['lines'][0]['tank_id'] && ! isset( $page['tanks'][ $id ]['901'] ) );
od_press( $s, $o, 'early_back', $r );
check_same( 'the Stop taken back after a Save: in its tank again', (string) tank_id( $s, 901 ), eq_page( $s, $o, $r )['post']['lines'][0]['tank_id'] );
eq_save( $s, $o, $r, array( 'lines' => array( $id => array( 'qty_received' => '0' ) ) ) );
check_same( 'Received 0, nothing runs: the box still says where they go if they came after all', array( array(), (string) tank_id( $s, 901 ) ), array( Early_Qt::index(), eq_page( $s, $o, $r )['post']['lines'][0]['tank_id'] ) );
$told = eq_checkin( $s, $o, $r, array( $id => array( 5 ) ) );
check( 'and Check in puts them there', 1 === ( $told['created'] ?? 0 ) && 901 === od_where( $s, $o, $r )['Test Goby'], json_encode( $told ) );

echo "23. Two buildings on different days, both check-ins taken back\n";

foreach ( array( 'open' => false, 'while the order was closed' => true ) as $name => $closed ) {
	foreach ( array( 'both counted again' => false, 'one of them typed as "did not come" first' => true ) as $how => $zero ) {
		$s   = od_room( $r );
		$o   = eq_order( $s, '2027-W1', array( array( 'Test Goby', 5, 611 ), array( 'Test Tang', 4, 511 ) ), $r );
		$ids = od_ids( $s, $o );
		eq_save( $s, $o, $r, array( 'qt' => $qt ) );
		od_work( $s, 6, $qt, '2026-12-05' );
		od_day( $s, '2026-12-05' );
		Early_Qt_Order::set_day( $s, $o, '2026-12-05', array( 'b5' ), $base, '2026-12-05', $settings );
		od_work( $s, 5, '2026-12-05', '2026-12-05' );
		od_day( $s, $day );
		$view   = eq_view( $s, $day );
		$counts = array( $ids[0] => array( 5 ), $ids[1] => array( 4 ) );
		eq_checkin( $s, $o, $day, $counts );
		if ( $closed ) {
			eq_save( $s, $o, $day, array( 'header' => array( 'status' => 'closed' ) ) );
		}
		od_undo_last( $s, $o, $ids[0], $day );
		if ( $zero && ! $closed ) {
			eq_save( $s, $o, $day, array( 'lines' => array( $ids[0] => array( 'qty_received' => '0' ) ) ) );
		}
		od_undo_last( $s, $o, $ids[1], $day );
		if ( $closed ) {
			eq_save( $s, $o, $day, array( 'header' => array( 'status' => 'received' ) ) );
		}
		if ( $zero ) {
			eq_save( $s, $o, $day, array( 'lines' => array( $ids[0] => array( 'qty_received' => '0' ) ) ) );
			check( "$name, $how: only the other building asks", array( 'b5' ) === array_keys( eq_grey( $s, $day ) ) );
			check( "$name, $how: and the row says its day", 0 === strpos( eq_page( $s, $o, $day )['row'], 'QT running since 12-05-26 — not checked in yet. Test Tang in Building 500 since Received 12-02-26 (QT day 2 today).' ), eq_page( $s, $o, $day )['row'] );
			$said = eq_save( $s, $o, $day );
			check_same( "$name, $how: a Save says nothing of it", 'Fish order saved.', $said['message'] );
			eq_save( $s, $o, $day, array( 'lines' => array( $ids[0] => array( 'qty_received' => '5' ) ) ) );
		}
		check_same( "$name, $how: each building has its own day", array( 'b5' => '2026-12-05', 'b6' => $qt ), array_map( static function ( $info ) { return $info['qt']; }, Early_Qt::of( $s, $o )['set'] ) );
		$told = eq_checkin( $s, $o, $day, $counts );
		check( "$name, $how: checked in, as it was", 2 === ( $told['created'] ?? 0 ) && '' === eq_diff( $view, eq_view( $s, $day ) ), json_encode( $told ) . eq_diff( $view, eq_view( $s, $day ) ) );
	}
}
// Two groups of one building on different days: one order has one QT start there, the first one's.
foreach ( array( 'open' => false, 'while the order was closed' => true ) as $name => $closed ) {
	list( $s, $o, $ids ) = $late( '2027-W3', array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), array( 5, 4 ) );
	$s->record_event( (int) $s->order( $o )['lines'][1]['stay_id'], array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . '2026-12-05' ) + $base, $day, $settings );
	if ( $closed ) {
		eq_save( $s, $o, $day, array( 'header' => array( 'status' => 'closed' ) ) );
	}
	od_undo_last( $s, $o, $ids[0], $day );
	od_undo_last( $s, $o, $ids[1], $day );
	if ( $closed ) {
		eq_save( $s, $o, $day, array( 'header' => array( 'status' => 'received' ) ) );
	}
	check_same( "$name, two days in one building: the first line's", $qt, Early_Qt::main_day( Early_Qt::of( $s, $o )['set'] ) );
}
// A line that "did not come" keeps its building's day while the other one's QT start moved.
$s   = od_room( $r );
$o   = eq_order( $s, '2027-W4', array( array( 'Test Goby', 5, 611 ), array( 'Test Tang', 4, 511 ) ), $r );
$ids = od_ids( $s, $o );
eq_save( $s, $o, $r, array( 'qt' => $qt ) );
od_day( $s, $day );
eq_checkin( $s, $o, $day, array( $ids[0] => array( 5 ), $ids[1] => array( 4 ) ) );
$s->record_event( (int) $s->order( $o )['lines'][1]['stay_id'], array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . '2026-12-05' ) + $base, $day, $settings );
od_undo_last( $s, $o, $ids[0], $day );
eq_save( $s, $o, $day, array( 'lines' => array( $ids[0] => array( 'qty_received' => '0' ) ) ) );
od_undo_last( $s, $o, $ids[1], $day );
eq_save( $s, $o, $day, array( 'lines' => array( $ids[0] => array( 'qty_received' => '5' ) ) ) );
check_same( 'one "did not come", the other moved and taken back, the first corrected: each on its own day', array( 'b5' => '2026-12-05', 'b6' => $qt ), array_map( static function ( $info ) { return $info['qt']; }, Early_Qt::of( $s, $o )['set'] ) );
// A line that "did not come" stands nowhere: a Save does not say that its tank is in another building.
$s   = od_room( $r );
$o   = eq_order( $s, '2027-W2', array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), $r, 6 );
$ids = od_ids( $s, $o );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
$said = eq_save( $s, $o, $r, array( 'lines' => array( $ids[0] => array( 'qty_received' => '0', 'tank_id' => (string) tank_id( $s, 511 ) ) ) ) );
check_same( 'Received 0 and a tank in the other building: nothing to say', 'Fish order saved.', $said['message'] );
check( 'and the QT stays where it was', array( 'b6' ) === array_keys( Early_Qt::of( $s, $o )['set'] ) );
eq_save( $s, $o, $r, array( 'qt' => '2026-12-03' ) );
$notes = od_notes( $s );
check_same( 'another day saved: History names only the fish that wait', 'QT runs from 12-03-26 for fish order 2027-W2 — not checked in yet (Test Tang)', end( $notes ) );
// A tank typed outside the buildings of the QT, saved twice after another line was counted: the record stays as it is.
$s = od_room( $r );
ag_temp( $s, $r );
$o   = eq_order( $s, '2027-W5', array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), $r, 6 );
$ids = od_ids( $s, $o );
ag_plan( $s, $ids[1], array( array( 4, 901 ) ) );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
eq_checkin( $s, $o, $r, array( $ids[1] => array( 4 ) ) );
foreach ( array( 'typed' => array( 'lines' => array( $ids[0] => array( 'tank_id' => (string) tank_id( $s, 511 ) ) ) ), 'saved again' => array() ) as $name => $post ) {
	$said = eq_save( $s, $o, $r, $post );
	check( "a tank in the other building, $name: said, and nothing is written", false !== strpos( $said['message'], 'Test Goby (Tank 511) is in Building 500' ) && 1 === Early_Qt::of( $s, $o )['gen'], $said['message'] );
}
// A bag from before the QT, the rest counted, a line added since: the bag taken back is waited for again.
$s   = od_room( $r );
$o   = eq_order( $s, '2027-W6', array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), $r, 6 );
$ids = od_ids( $s, $o );
od_bag( $s, $o, $ids[0], 5, $r, 'bag0000010', 611 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
eq_checkin( $s, $o, $r, array( $ids[1] => array( 4 ) ) );
check( 'everything is in: no screen says otherwise', array() === Early_Qt::index() && array() === Early_Qt::list_notes( $s, $r ) );
ag_add_line( $s, $o, 'Test Dart', 3 );
eq_save( $s, $o, $r );
check( 'a line added starts nothing', array() === eq_grey( $s, $r ) );
od_undo_last( $s, $o, $ids[0], $r );
check( 'the bag taken back: not checked in yet, in its building', false !== strpos( eq_grey( $s, $r )['b6'][0] ?? '', 'Test Goby' ), json_encode( eq_grey( $s, $r ) ) );

echo "24. One more bag, once every line is in\n";

$s   = od_room( $r );
$o   = eq_order( $s, '2027-X1', array( array( 'Test Goby', 10 ), array( 'Test Tang', 4 ) ), $r, 6 );
$ids = od_ids( $s, $o );
od_bag( $s, $o, $ids[0], 5, $r, 'bag0000011', 611 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
$said = od_bag( $s, $o, $ids[0], 5, $r, 'bag0000012', 611 );
check_same( 'the other line still waits: the phone says what comes first', 'The QT of fish order 2027-X1 has run since 12-02-26, and some of its fish are not checked in yet. Check those in at the desk first: Systems, Fish orders, this order, Check in received fish. Then the phone takes more bags of the others.', $said );
eq_checkin( $s, $o, $r, array( $ids[1] => array( 4 ) ) );
$said = od_bag( $s, $o, $ids[0], 5, $r, 'bag0000012', 611 );
check( 'that one counted at the desk: the second bag of 5 goes in', 0 === strpos( $said, 'Line 1 Test Goby: ' ) && 10 === (int) $s->order( $o )['lines'][0]['qty_received'], $said );
check( 'and no screen says that the order is not checked in yet', array() === Early_Qt::list_notes( $s, $r ) && array() === eq_grey( $s, $r ) && '' === ag_phone( $s, $o, $r ) );
$s   = od_room( $r );
$o   = eq_order( $s, '2027-X2', array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), $r, 6 );
$ids = od_ids( $s, $o );
od_bag( $s, $o, $ids[0], 5, $r, 'bag0000013', 611 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
eq_save( $s, $o, $r, array( 'lines' => array( $ids[1] => array( 'qty_received' => '0' ) ) ) );
$said = od_bag( $s, $o, $ids[0], 1, $r, 'bag0000014', 611 );
check( 'the other line did not come: a late bag goes in', 0 === strpos( $said, 'Line 1 Test Goby: ' ), $said );
$said = od_bag( $s, $o, $ids[1], 4, $r, 'bag0000015', 621 );
check( 'one of the line that did not come is for the desk', false !== strpos( $said, 'Check those in at the desk first' ), $said );
$stay = (int) $s->order( $o )['lines'][0]['stay_id'];
$s->set_line_stay( $ids[1], $stay, tank_id( $s, 611 ) ); // As Tie does it: the line is its fish now.
$s->set_line_counts( $ids[1], 4, 0 );
Early_Qt_Order::settle( $s, $o, $r, $settings );
check_same( 'tied to fish in a tank: the phone does not send to the desk for it any more', '', Early_Qt::phone_text( $s, $s->order( $o ), $r, $ids[1] ) );

echo "25. Stopped, or taken back, and a check-in taken back in between: a plain Save starts nothing\n";

foreach ( array( 'the only line' => 1, 'the other one still in' => 2 ) as $name => $lines ) {
	foreach ( array( 'QT still to start' => '2026-12-08', 'QT running' => $qt ) as $when => $start ) {
		$s   = od_room( $r );
		$o   = eq_order( $s, '2027-Y1', array_slice( array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), 0, $lines ), $r, 6 );
		$ids = od_ids( $s, $o );
		eq_save( $s, $o, $r, array( 'qt' => $start ) );
		od_day( $s, $day );
		od_press( $s, $o, 'early_stop', $day );
		eq_checkin( $s, $o, $day, 1 === $lines ? array( $ids[0] => array( 5 ) ) : array( $ids[0] => array( 5 ), $ids[1] => array( 4 ) ), $start );
		od_undo_last( $s, $o, $ids[0], $day );
		$notes = od_notes( $s );
		foreach ( array( 'saved', 'saved again' ) as $how ) {
			$said = eq_save( $s, $o, $day );
			check( "stopped, counted, $name, $when: $how, nothing runs", ! Early_Qt::running( $s, $o ) && $notes === od_notes( $s ) && array() === eq_grey( $s, $day ), $said['message'] );
		}
		$page = eq_page( $s, $o, $day );
		check( "stopped, counted, $name, $when: the page says that it is stopped, on the day they had", 0 === strpos( $page['row'], 'The QT of these fish is stopped' ) && $start === $page['post']['qt_late_day'], $page['row'] . $page['post']['qt_late_day'] );
		od_press( $s, $o, 'early_back', $day );
		check( "stopped, counted, $name, $when: the Stop taken back, it runs on", $start === Early_Qt::main_day( Early_Qt::of( $s, $o )['set'] ?? array() ) );
	}
}
foreach ( array( 'QT still to start' => '2026-12-08', 'QT running' => $qt ) as $when => $start ) {
	$s  = od_room( $r );
	$o  = eq_order( $s, '2027-Y2', array( array( 'Test Goby', 5 ) ), $r, 6 );
	$id = od_ids( $s, $o )[0];
	eq_save( $s, $o, $r, array( 'qt' => $start ) );
	od_day( $s, $day );
	eq_checkin( $s, $o, $day, array( $id => array( 5 ) ), $start );
	od_undo_last( $s, $o, $id, $day );
	$told = od_press( $s, $o, 'early_back', $day );
	$kept = 'QT start ' . FisHotel\Misc\Dates::us( $start ) . ' kept for the check-in.';
	check( "counted, undone, taken back, $when: the page offers to run it", 0 === strpos( eq_page( $s, $o, $day )['row'], $kept ), json_encode( $told ) . eq_page( $s, $o, $day )['row'] );
	eq_save( $s, $o, $day );
	check( "counted, undone, taken back, $when: a plain Save starts nothing", ! Early_Qt::running( $s, $o ) && 0 === strpos( eq_page( $s, $o, $day )['row'], $kept ) );
	eq_checkin( $s, $o, $day, array( $id => array( 5 ) ), $start );
	od_undo_last( $s, $o, $id, $day );
	eq_save( $s, $o, $day );
	check( "taken back, counted and undone, $when: nor does this one", ! Early_Qt::running( $s, $o ) && array() === eq_grey( $s, $day ) );
	od_press( $s, $o, 'early_run', $day, array( 'early_where_save' => '1', 'early_where' => array( 6 ) ) );
	check( "$when: its button does", $start === Early_Qt::main_day( Early_Qt::of( $s, $o )['set'] ?? array() ) );
}
// Some counted on a later QT start, no QT ever run before the count: the page draws the tick with their day, and a Save starts nothing by itself.
$s   = od_room( $r );
$o   = eq_order( $s, '2027-Y3', array( array( 'Test Goby', 5 ), array( 'Test Tang', 4 ) ), $r, 6 );
$ids = od_ids( $s, $o );
eq_checkin( $s, $o, $r, array( $ids[0] => array( 5 ) ), $qt );
$page = eq_page( $s, $o, $r );
$said = eq_save( $s, $o, $r );
check( 'some counted, a plain Save: the day is kept, nothing runs', $qt === $page['post']['qt_late_day'] && array() === Early_Qt::index() && 0 === strpos( eq_page( $s, $o, $r )['row'], 'QT start 12-04-26 kept for the check-in.' ), $said['message'] );

echo "26. What History says in a building: its own fish\n";

$s   = od_room( $r );
$o   = eq_order( $s, '2027-Z1', array( array( 'Test Goby', 5, 611 ), array( 'Test Tang', 4, 511 ) ), $r );
$ids = od_ids( $s, $o );
eq_save( $s, $o, $r, array( 'qt' => $qt ) );
$notes = od_notes( $s );
check_same( 'each building names the fish that stand there', array( 'QT runs from 12-04-26 for fish order 2027-Z1 — not checked in yet (Test Tang)', 'QT runs from 12-04-26 for fish order 2027-Z1 — not checked in yet (Test Goby)' ), $notes );
eq_save( $s, $o, $r, array( 'lines' => array( $ids[1] => array( 'qty_received' => '0' ) ) ) );
$said = eq_save( $s, $o, $r, array( 'qt' => '2026-12-05' ) );
check( 'one did not come, another day saved: only the other building is named', false !== strpos( $said['message'], 'QT runs from Sat 12-05-26 for fish order 2027-Z1 in Building 600 —' ), $said['message'] );
check_same( 'and only there History gets a line', array( 'QT runs from 12-05-26 for fish order 2027-Z1 — not checked in yet (Test Goby)' ), array_slice( od_notes( $s ), 2 ) );
od_press( $s, $o, 'early_stop', $r );
od_press( $s, $o, 'early_back', $r );
check_same( 'Stop and its Take back: a line each, there too', array( 'QT stopped for fish order 2027-Z1 — not checked in yet', 'Stop taken back: the QT of fish order 2027-Z1 runs again — not checked in yet' ), array_slice( od_notes( $s ), 3 ) );
eq_save( $s, $o, $r, array( 'lines' => array( $ids[1] => array( 'qty_received' => '4' ) ) ) );
check( 'corrected: its building has them again, on that day', false !== strpos( eq_grey( $s, $r )['b5'][0] ?? '', '— Test Tang. QT starts Sat 12-05-26' ), json_encode( eq_grey( $s, $r ) ) );

// The QT still to start, the only fish of a building moved to a tank in the other one: the record leaves that building.
$s   = od_room( $r );
$o   = eq_order( $s, '2027-Z2', array( array( 'Test Goby', 5, 511 ), array( 'Test Tang', 4, 621 ) ), $r );
$ids = od_ids( $s, $o );
eq_save( $s, $o, $r, array( 'qt' => $qt ) );
eq_save( $s, $o, $r, array( 'lines' => array( $ids[0] => array( 'tank_id' => (string) tank_id( $s, 611 ) ) ) ) );
check_same( 'a building nobody is in any more: History there says where they are', 'Fish order 2027-Z2, not checked in yet, is not here: its QT runs in Building 600', array_values( array_filter( od_notes( $s ), static function ( $note ) { return false !== strpos( $note, 'is not here' ); } ) )[0] ?? '' );
check_same( 'and its QT does not run there', array( 'b6' ), array_keys( Early_Qt::of( $s, $o )['set'] ) );

fh_finish();
