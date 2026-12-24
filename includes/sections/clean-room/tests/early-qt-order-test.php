<?php
/**
 * The QT runs before the count (0.46.42): one fish order, press by press.
 * What the order page's Save starts, keeps and refuses; that nothing of
 * the fish is stored before the count; every odd case — two orders, a
 * building already in quarantine, both buildings, a temporary tank, a line
 * with no water, a QT start changed or withdrawn, another building, Stop
 * and its take back, the order deleted or closed, some lines counted and
 * others not, fish dead before the count, a check-in undone —; the
 * check-in's own checks; the phone; the words. Fish, orders and people are
 * invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/early-qt-order-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';
require_once __DIR__ . '/early-qt-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Early_Qt;
use FisHotel\Misc\Sections\Clean_Room\Early_Qt_Order;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Medications;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Shelf_Need;
use FisHotel\Misc\Sections\Clean_Room\Splits;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;
use FisHotel\Misc\Sections\Clean_Room\Todo;
use FisHotel\Misc\Sections\Clean_Room\Unpack_Bag;

/** A new room on a day; the undo hook of the site on its store. */
function od_room( $today ) {
	Qt_Start::keep_pending( 1, '' );
	foreach ( array( Early_Qt::OPTION, Qt_Start::PENDING_OPTION, Qt_Start::ORDER_DAYS_OPTION, Splits::OPTION ) as $option ) {
		delete_option( $option );
	}
	$s                                = fresh();
	$s->clock                         = $today . ' 14:14:00';
	$GLOBALS['fh_actions']['fishotel_cleanroom_event_recorded'] = array(
		array(
			static function ( $stay_id, $event_id, $data ) use ( $s ) {
				if ( 'arrival' === (string) $data['type'] && 0 === strpos( (string) $data['note'], Replay::NOTE_UNDO ) ) {
					Early_Qt::given_back( $s, $stay_id );
				}
			},
			3,
		),
	);
	return $s;
}
function od_day( $s, $day ) {
	$s->clock = $day . ' 15:00:00';
	return $day;
}
/** The three lines of the design's order. */
function od_lines( $tank = 0 ) {
	return array( array( 'Test Goby', 10, $tank ), array( 'Test Blenny', 6, $tank ), array( 'Test Wrasse', 4, $tank ) );
}
function od_ids( $s, $id ) {
	return array_map( 'intval', array_column( $s->order( $id )['lines'], 'id' ) );
}
/** To do's lines of a water that are open or done, without the feeding: "label" / "label*" (done). */
function od_todo( $s, $day, $water ) {
	$out = array();
	foreach ( eq_view( $s, $day, array( $water ) )['todo'][ $water ]['items'] ?? array() as $item ) {
		if ( 'feed' !== $item[0] ) {
			$out[] = $item[1] . ( $item[7] ? '*' : '' );
		}
	}
	return $out;
}
function od_missed( $s, $day ) {
	return array_map( 'eq_plain', texts( m( $s, $day ) ) );
}
function od_panel( $s, $id, $today ) {
	global $settings;
	$order = $s->order( $id );
	return Early_Qt_Order::panel( $s, $order, Orders::emptied_lines( $s, $order['lines'], $today, $settings ), array( $s->building( 5 ), $s->building( 6 ) ), $today, $settings );
}
function od_press( $s, $id, $op, $today, array $raw = array() ) {
	global $settings;
	return Early_Qt_Order::press( $s, $s->order( $id ), $op, $raw + array( 'early_gen' => od_panel( $s, $id, $today )['gen'] ), $today, $settings, 8 );
}
function od_notes( $s ) {
	return array_values( array_filter( array_map( static function ( $row ) { return 'note' === $row['kind'] ? Early_Qt::strip( $row['note'] ) : ''; }, $s->logs ) ) );
}
/** Copper on the first day, a test a day, metro on its days: a building's work from a start through a day. */
function od_work( $s, $bid, $start, $through ) {
	perfect( $s, $bid, $start, $start, $through );
}

/* ------------------------------------------------------------------ */
echo "1. The Save that starts it: the words, one note, nothing of the fish\n";

$r = '2026-12-02';
$q = '2026-12-04';
$s = od_room( $r );
$o = eq_order( $s, '2027-A1', od_lines(), $r, 6 );
$was  = eq_stored( $s );
$said = eq_save( $s, $o, $r, array( 'qt' => $q ) );
check_same( 'the notice after Save', 'Fish order saved. QT runs from Fri 12-04-26 for fish order 2027-A1 in Building 600 — not checked in yet. The To do asks for their steps from that day. Shop stock, prices and what customers read do not change until you check them in.', $said['message'] );
check( 'the page reloads on it; the choice is kept for the check-in too', true === $said['reload'] && 'kept' === $said['qt_late'] && $q === Qt_Start::pending_day( $o ) );
$now = eq_stored( $s );
unset( $was['orders'][ $o ]['updated_at'], $now['orders'][ $o ]['updated_at'] );
check( 'no group, no event, no line and no order field changed', array_map( 'serialize', array( $was['stays'], $was['events'], $was['orders'] ) ) === array_map( 'serialize', array( $now['stays'], $now['events'], $now['orders'] ) ) && array_column( $was['lines'], 'qty_received' ) === array_column( $now['lines'], 'qty_received' ) );
check_same( 'one note on Building 600, as History shows it', array( 'QT runs from 12-04-26 for fish order 2027-A1 — not checked in yet (Test Goby, Test Blenny, Test Wrasse)' ), od_notes( $s ) );
check( 'History never shows the marker, nor "note:"', 'QT runs from 12-04-26 for fish order 2027-A1 — not checked in yet (Test Goby, Test Blenny, Test Wrasse) · Building 600, whole system' === Admin::log_text( array( 'kind' => 'note', 'note' => $s->logs[1]['note'], 'building_id' => 6, 'building_number' => 600, 'tank_id' => 0 ) ) );
check_same( 'the grey line while it waits', array( 'b6' => array( 'Not checked in yet: fish order 2027-A1 (Reef Supply Co) — Test Goby, Test Blenny, Test Wrasse. QT starts Fri 12-04-26. Fed; nothing is dosed for them yet.' ) ), eq_grey( $s, $r ) );
check( 'only the feeding is on the list', array() === od_todo( $s, $r, 'b6' ) && 1 === count( eq_view( $s, $r )['todo']['b6']['items'] ) );
$panel = od_panel( $s, $o, $r );
check_same( 'the order page\'s row', 'QT starts Fri 12-04-26 — not checked in yet. Test Goby, Test Blenny, Test Wrasse in Building 600 since Received 12-02-26.', $panel['text'] );
check( 'with Stop, Take back and when it was saved', array( 'early_stop', 'early_back' ) === array_column( $panel['buttons'], 'op' ) && 0 === strpos( $panel['sub'], 'Saved 12-02-26' ) );
check( 'the box of Building 600 is ticked', array( false, true ) === array_column( $panel['boxes'], 'on' ) );
$logs = count( $s->logs );
$said = eq_save( $s, $o, $r );
check( 'saved again with nothing changed: no new note, no words', count( $s->logs ) === $logs && 'Fish order saved.' === $said['message'] && false === $said['reload'] );

od_day( $s, $q );
check_same( 'on its day: the copper of day 1 is asked', array( 'Copper Power to 2.0' ), od_todo( $s, $q, 'b6' ) );
check_same( 'the grey line on its day', 'Not checked in yet: fish order 2027-A1 (Reef Supply Co) — Test Goby, Test Blenny, Test Wrasse. QT day 1, since 12-04-26. Their steps are on this list. Check them in when you have counted them.', eq_grey( $s, $q )['b6'][0] );
$room = $s->room( $q, $settings, $protocols );
check( 'no tank has a fish, no block counts one', array() === array_merge( ...array_column( $room['tanks'], 'occupants' ) ) && array( 0, 0 ) === array_values( array_unique( array_merge( array_column( $room['todo']['blocks'], 'fish' ), array( 0 ) ) ) ) + array( 1 => 0 ) );
check_same( 'the Board says it under the building', array( 'Fish order 2027-A1 — QT day 1, not checked in yet (Test Goby, Test Blenny, Test Wrasse · 20 ordered, not counted)' ), Todo::early_board( $room['todo'], 'b6' ) );
$feed = array_values( array_filter( $room['todo']['blocks'][1]['items'], static function ( $i ) { return 'feed' === $i['kind']; } ) )[0];
check( 'Feed names them, open until the building is fed', 'Feed — fish order 2027-A1, not checked in yet' === \FisHotel\Misc\Sections\Clean_Room\Admin_Temp::feed_text( $feed ) && ! $feed['done'] );
$s->log_building( 6, array( 'kind' => 'feed', 'note' => $feed['key'] ) );
$feed = array_values( array_filter( $s->room( $q, $settings, $protocols )['todo']['blocks'][1]['items'], static function ( $i ) { return 'feed' === $i['kind']; } ) )[0];
check( 'fed with one tick', true === $feed['done'] );

/* ------------------------------------------------------------------ */
echo "2. What a Save does not start, and says\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-B1', array( array( 'Test Goby', 10 ), array( 'Test Blenny', 6 ) ), $r );
$said = eq_save( $s, $o, $r, array( 'qt' => $q ) );
check_same( 'no building, no tank: kept for the check-in, and what to do', 'Fish order saved. Start QT late kept for Check in received fish: QT starts Fri 12-04-26. To run the QT before the fish are checked in, tick the building they are in (or choose a Tank on each line) and Save again: 2 lines have no water.', $said['message'] );
check( 'nothing runs', array() === eq_grey( $s, $r ) && array() === $s->logs && null === Early_Qt::of( $s, $o ) );
$said = eq_save( $s, $o, $r, array( 'where' => array( 6 ) ) );
check( 'a building ticked and saved again: it runs', false !== strpos( $said['message'], 'QT runs from Fri 12-04-26 for fish order 2027-B1 in Building 600' ) );
$s = od_room( $r );
$o = eq_order( $s, '2027-B2', od_lines(), null, 6 );
$said = eq_save( $s, $o, $r, array( 'qt' => $q ) );
check( 'no Received: kept, never guessed', false !== strpos( $said['message'], 'To run the QT before the fish are checked in, type the Received date and Save again.' ) && null === Early_Qt::of( $s, $o ) );
eq_save( $s, $o, $r, array( 'header' => array( 'received_date' => $r ) ) );
check( 'Received typed and saved: it runs', Early_Qt::running( $s, $o ) );
foreach ( array( array( '2026-12-01', 'QT cannot start before the fish were received (12-02-26).' ), array( '2026-12-17', 'QT can start at most 14 days after the fish were received. Check the date.' ) ) as $case ) {
	$s    = od_room( $r );
	$o    = eq_order( $s, '2027-B3', od_lines(), $r, 6 );
	$said = eq_save( $s, $o, $r, array( 'qt' => $case[0] ) );
	check( 'refused in the check-in\'s words: ' . $case[1], false !== strpos( $said['qt_late_note'], $case[1] ) && null === Early_Qt::of( $s, $o ) && array() === $s->logs );
}
$s = od_room( '2026-12-02' );
$o = eq_order( $s, '2027-B4', od_lines(), '2026-12-02', 6 );
check( 'a Save that goes first for the check-in starts nothing', 'kept' === eq_save( $s, $o, $r, array( 'qt' => $q, 'then' => 'checkin' ) )['qt_late'] && null === Early_Qt::of( $s, $o ) );
check( 'a page without the control neither', '' === eq_save( $s, $o, $r, array( 'control' => false ) )['qt_late'] && null === Early_Qt::of( $s, $o ) );

/* ------------------------------------------------------------------ */
echo "3. A day saved before this update: one press\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-C1', od_lines(), $r, 6 );
Qt_Start::keep_pending( $o, $q );
$panel = od_panel( $s, $o, $r );
check( 'it starts nothing by itself', array() === eq_grey( $s, $q ) && 0 === count( $s->logs ) );
check( 'the row says so, with one button', 'QT start 12-04-26 kept for the check-in. These fish are not checked in yet, and To do asks nothing for them.' === $panel['text'] && array( 'Run the QT from 12-04-26 now' ) === array_column( $panel['buttons'], 'label' ) );
eq_save( $s, $o, $r );
check( 'a Save about something else does not start it either', null === Early_Qt::of( $s, $o ) );
$said = od_press( $s, $o, 'early_run', $r, array( 'early_where_save' => 1, 'early_where' => array( 6 ) ) );
check( 'the press runs it', false !== strpos( $said['message'], 'QT runs from Fri 12-04-26' ) && Early_Qt::running( $s, $o ) );
$again = od_press( $s, $o, 'early_run', $r, array( 'early_gen' => 0 ) );
check( 'pressed twice, or in a page left open: refused, the page reloads', ! empty( $again['reload'] ) && 1 === count( $s->logs ) );

/* ------------------------------------------------------------------ */
echo "4. Two orders at once, in a building already in quarantine\n";

$s = od_room( '2026-12-01' );
group( $s, 611, 'Test Tang', 3, '2026-12-01' );
od_work( $s, 6, '2026-12-01', '2026-12-08' );
od_day( $s, '2026-12-03' );
$o1 = eq_order( $s, '2027-D1', od_lines(), '2026-12-03', 6 );
eq_save( $s, $o1, '2026-12-03', array( 'qt' => '2026-12-04' ) );
$o2 = eq_order( $s, '2027-D2', array( array( 'Test Dart', 5 ) ), '2026-12-03', 6 );
eq_save( $s, $o2, '2026-12-03', array( 'qt' => '2026-12-05' ) );
$day = od_day( $s, '2026-12-09' );
$block = eq_view( $s, $day )['todo']['b6'];
check( 'one list for the water, each day named', 'days 5, 6 and 9' === $block['day_text'] && 1 === count( array_filter( $block['items'], static function ( $i ) { return 'Copper test' === $i[1]; } ) ) );
check( 'one grey line per order', 2 === count( eq_grey( $s, $day )['b6'] ) );
$apart = $s->room( $day, $settings, $protocols )['todo']['missed']['not_checked_lines'];
check( 'they came into a running quarantine: named under Not checked as "not checked in yet", as a counted group would be', array( 'Fish order 2027-D1 · not checked in yet · started QT in Building 600 on 12-04-26, where Test Tang was already in quarantine (QT start 12-01-26)' ) === array_slice( array_column( $apart, 'text' ), 0, 1 ) && 2 === count( $apart ) );

/* ------------------------------------------------------------------ */
echo "5. Both buildings: the fish stand in one of them, and nobody says which\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-E1', od_lines(), $r );
$said = eq_save( $s, $o, $r, array( 'qt' => $q, 'where' => array( 5, 6 ) ) );
check( 'the QT runs in both', false !== strpos( $said['message'], 'in Building 500 and Building 600' ) && 2 === count( od_notes( $s ) ) );
foreach ( array( 5, 6 ) as $bid ) {
	od_work( $s, $bid, $q, '2026-12-09' );
}
$day  = od_day( $s, '2026-12-10' );
$grey = eq_grey( $s, $day );
check_same( 'each building has its own grey line, naming the order and no fish', array( 'b5', 'b6' ), array_keys( $grey ) );
check_same( 'its words', 'Not checked in yet: fish order 2027-E1 (Reef Supply Co). QT day 7, since 12-04-26. Their steps are on this list. Check them in when you have counted them.', $grey['b5'][0] );
$ids   = od_ids( $s, $o );
$views = array( eq_view( $s, $day, array( 'b5' ) ), eq_view( $s, $day, array( 'b6' ) ) );
$told  = eq_checkin( $s, $o, $day, array( $ids[0] => array( 10, 0, 511 ), $ids[1] => array( 6, 0, 512 ) ) );
check( 'two lines checked in to Building 500, the third not counted: no line, answer or dose changes in either water', 2 === $told['created'] && '' === eq_diff( $views[0], eq_view( $s, $day, array( 'b5' ) ) ) && '' === eq_diff( $views[1], eq_view( $s, $day, array( 'b6' ) ) ), json_encode( $told ) . eq_diff( $views[1], eq_view( $s, $day, array( 'b6' ) ) ) );
check( 'both buildings still say the rest is not checked in', array( 'b5', 'b6' ) === array_keys( eq_grey( $s, $day ) ) );
eq_checkin( $s, $o, $day, array( $ids[2] => array( 4, 0, 513 ) ) );
check( 'the last line in Building 500 too: Building 600 stops asking, and nothing turns red for it', array() === eq_grey( $s, $day ) && array() === od_todo( $s, $day, 'b6' ) && '' === eq_diff( $views[0], eq_view( $s, $day, array( 'b5' ) ) ) && array() === od_missed( $s, '2026-12-10' ) );
check( 'the index forgets the order, its notes stay', ! isset( Early_Qt::index()[ $o ] ) && 2 === count( od_notes( $s ) ) );

/* ------------------------------------------------------------------ */
echo "6. A temporary tank, and one taken down before the count\n";

$s = od_room( $r );
$setup = static function ( $s ) use ( $protocols ) {
	return $s->insert_setup( array( 'tank_id' => tank_id( $s, 903 ), 'slot' => 3, 'name' => 'Hospital', 'kind' => 'quarantine', 'purpose' => 'test', 'gallons' => 30, 'template' => '14 Day CM', 'steps' => Temp_Tanks::copy_steps( '14 Day CM', $protocols ), 'start_date' => '2026-12-04' ) );
};
$sid = $setup( $s );
$o   = eq_order( $s, '2027-F1', array( array( 'Test Goby', 10 ) ), $r );
Splits::keep( array( od_ids( $s, $o )[0] => array( array( 'qty' => 10, 'tank_id' => tank_id( $s, 903 ) ) ) ) );
$said = eq_save( $s, $o, $r, array( 'qt' => $q ) );
check( 'a line planned into TEMP 3: its QT runs there', false !== strpos( $said['message'], 'in TEMP 3' ), $said['message'] );
$day = od_day( $s, '2026-12-06' );
check( 'its block has the grey line and Feed', 1 === count( eq_grey( $s, $day )[ 's' . $sid ] ?? array() ) && in_array( array( 'feed', 'feed' ), eq_view( $s, $day )['todo'][ 's' . $sid ]['items'], true ) );
check( 'temporary tanks are not checked for missed steps: it says so of them', 'Fish order 2027-F1 · not checked in yet · in TEMP 3 · 903 · Hospital since 12-02-26' === ( $s->room( $day, $settings, $protocols )['todo']['missed']['not_checked_lines'][0]['text'] ?? '' ), json_encode( $s->room( $day, $settings, $protocols )['todo']['missed']['not_checked_lines'] ) );
$s->close_setup( $sid );
check( 'taken down: nothing asks for them any more', array() === eq_grey( $s, $day ) );
check_same( 'and the order page asks where they are', 'QT running since 12-04-26 — not checked in yet. The QT of fish order 2027-F1 ran in a temporary tank that is taken down. Say where they stand and Save.', od_panel( $s, $o, $day )['text'] );
$said = eq_save( $s, $o, $day, array( 'where' => array( 6 ) ) );
check( 'a building ticked and saved: it runs there', array( 'b6' ) === array_keys( eq_grey( $s, $day ) ), json_encode( $said['message'] ) );

/* ------------------------------------------------------------------ */
echo "7. The QT start changed, withdrawn; another building; Stop and its take back\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-G1', od_lines(), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $q ) );
od_day( $s, $q );
cu_dose( $s, 6, $q );
$day  = od_day( $s, '2026-12-06' );
$said = eq_save( $s, $o, $day, array( 'qt' => '2026-12-05' ) );
check( 'changed to another day: it says what that means', false !== strpos( $said['message'], 'QT runs from Sat 12-05-26' ) && false !== strpos( $said['message'], 'The days already gone are judged on the new day.' ) );
check( 'day 2 now; the choice kept for the check-in follows', 'day 2' === eq_view( $s, $day )['todo']['b6']['day_text'] || 1 === count( m( $s, $day )['held'] ) );
$said = eq_save( $s, $o, $day, array( 'qt' => '2026-12-20' ) );
check( 'a day the check-in would refuse: not changed, and why', false !== strpos( $said['qt_late_note'], 'The QT start of these fish was not changed: QT can start at most 14 days after' ) && '2026-12-05' === Early_Qt::main_day( Early_Qt::of( $s, $o )['set'] ) );
$logs = count( $s->logs );
$said = eq_save( $s, $o, $day, array( 'qt' => null ) );
check( 'unticked and saved: refused, it says where Stop is, the page reloads', 'The QT of this order is running. Press Stop on the QT row to stop it.' === $said['qt_late_note'] && $said['reload'] && $logs === count( $s->logs ) && Early_Qt::running( $s, $o ) );
$said = eq_save( $s, $o, $day, array( 'gen' => 1, 'qt' => '2026-12-06' ) );
check( 'a page drawn before another window changed it: nothing changes', 'changed' === $said['qt_late'] && $logs === count( $s->logs ) );
$said = od_press( $s, $o, 'early_back', $day );
check( 'the change taken back: the day before it', false !== strpos( $said['message'], 'QT runs from Fri 12-04-26' ) && 'day 3' === eq_view( $s, $day )['todo']['b6']['day_text'] );
check( 'only the last press can be taken back', ! empty( od_press( $s, $o, 'early_back', $day )['error'] ) );

$day  = od_day( $s, '2026-12-07' );
$said = eq_save( $s, $o, $day, array( 'where' => array( 5 ) ) );
check( 'another building ticked: read as there all along, and what to do if they moved', false !== strpos( $said['message'], 'in Building 500' ) && false !== strpos( $said['message'], 'Read as in Building 500 since Received 12-02-26. If they moved today, check them in first and then move them.' ) );
check( 'Building 600 asks nothing, Building 500 does', array( 'b5' ) === array_keys( eq_grey( $s, $day ) ) && array() === od_todo( $s, $day, 'b6' ) );
check( 'Building 600\'s History says so', in_array( 'Fish order 2027-G1, not checked in yet, is not here: its QT runs in Building 500', od_notes( $s ), true ) );
check( 'no one-day step of the days before is red there: To do never asked them', array( 'copper_start' ) === array_values( array_unique( array_column( m( $s, $day )['items'], 'kind' ) ) ) );

$s = od_room( $r );
$o = eq_order( $s, '2027-G2', od_lines(), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
cu_dose( $s, 6, $r );
$day  = od_day( $s, '2026-12-03' );
$said = od_press( $s, $o, 'early_stop', $day );
check( 'Stop: To do asks nothing more, the missed list has nothing of it', false !== strpos( $said['message'], 'QT stopped for fish order 2027-G2' ) && array() === eq_grey( $s, $day ) && array() === od_missed( $s, '2026-12-06' ) );
$panel = od_panel( $s, $o, $day );
check( 'the row says so and offers the take back', 'The QT of these fish is stopped: To do asks nothing for them. They are not checked in yet.' === $panel['text'] && array( 'Take back the Stop' ) === array_column( $panel['buttons'], 'label' ) );
check( 'a Save about something else does not start it again', 'kept' === eq_save( $s, $o, $day )['qt_late'] && ! Early_Qt::running( $s, $o ) );
$day = od_day( $s, '2026-12-08' );
od_press( $s, $o, 'early_back', $day );
check( 'the Stop taken back five days later: it runs on the same day', 'day 7' === eq_view( $s, $day )['todo']['b6']['day_text'] );
check( 'and no copper test of the days nothing was asked is red', array() === array_filter( m( $s, $day )['items'], static function ( $i ) { return 'run' !== $i['kind']; } ) );

/* ------------------------------------------------------------------ */
echo "8. Deleted, closed, and an index that is lost\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-H1', od_lines(), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $r ) );
$s->update_order_fields( $o, array( 'status' => 'closed' ) );
check( 'closed: nothing asks for its fish', array() === eq_grey( $s, $r ) );
$s->update_order_fields( $o, array( 'status' => 'ordered' ) );
delete_option( Early_Qt::OPTION );
check( 'the index lost: quiet, never wrong', array() === eq_grey( $s, $r ) );
$panel = od_panel( $s, $o, $r );
check( 'the order page finds it again from the notes', $panel['running'] && array( 'b6' ) === array_keys( eq_grey( $s, $r ) ) );
$s->delete_order( $o );
check( 'the order deleted: nothing of it is asked, its note stays', array() === eq_grey( $s, $r ) && 1 === count( od_notes( $s ) ) );

/* ------------------------------------------------------------------ */
echo "9. Some lines counted; fish dead before the count; a check-in undone\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-I1', od_lines(), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $q ) );
od_work( $s, 6, $q, '2026-12-08' );
$ids  = od_ids( $s, $o );
$day  = od_day( $s, '2026-12-09' );
$view = eq_view( $s, $day );
$told = eq_checkin( $s, $o, $day, array( $ids[0] => array( 10, 3 ) ) );
$stay = $s->stay( $s->order( $o )['lines'][0]['stay_id'], $day, $settings );
check( 'three of ten died before the count: typed as DOA, seven live, received the day they came, on the same QT day', 7 === (int) $stay['qty_live'] && $r === $stay['checkin_date'] && $q === $stay['qt_start_date'] && 6 === (int) $stay['day'] );
check( 'nothing else changed on any list', '' === eq_diff( $view, eq_view( $s, $day ) ), eq_diff( $view, eq_view( $s, $day ) ) );
check( 'the grey line names the two left', false !== strpos( eq_grey( $s, $day )['b6'][0], '— Test Blenny, Test Wrasse.' ) );
check( 'the start cannot be taken back now; Stop still can be pressed', array( 'early_stop' ) === array_column( od_panel( $s, $o, $day )['buttons'], 'op' ) && ! empty( od_press( $s, $o, 'early_back', $day )['error'] ) );
$card = Qt_Start::set_for_order( $s, $s->order( $o ), '2026-12-05', array( 'actor_id' => 8 ), $day, $settings );
check( 'the order\'s QT start card moves the fish not counted too', false !== strpos( $card['message'], 'The same for the fish of fish order 2027-I1 (not checked in yet).' ) && 'day 5' === eq_view( $s, $day )['todo']['b6']['day_text'] );

$s = od_room( $r );
$o = eq_order( $s, '2027-I2', od_lines(), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $q ) );
od_work( $s, 6, $q, '2026-12-06' ); // Metronidazole of 12-07 is forgotten.
cu_read( $s, 6, '2026-12-08' );
$ids  = od_ids( $s, $o );
$day  = od_day( $s, '2026-12-08' );
$item = item_of( m( $s, $day ), 'run' );
$page = array( 'id' => $item['id'], 'sig' => Missed::sig( $item ) );
eq_checkin( $s, $o, $day, array( $ids[0] => array( 10 ), $ids[1] => array( 6 ), $ids[2] => array( 4 ) ) );
$s->clock = $day . ' 16:00:00';
$told     = Missed::answer( $s, array( 'verb' => 'skip', 'reason' => 'was away' ) + $page, $base, $day, $settings, $protocols );
check( 'an answer pressed on a page drawn before the check-in is taken after it', empty( $told['error'] ), json_encode( $told ) );
$s->clock = $day . ' 17:00:00';
$stay     = $s->stay( $s->order( $o )['lines'][0]['stay_id'], $day, $settings );
$arrival  = array_values( array_filter( $s->events( $stay['id'] ), static function ( $e ) { return 'arrival' === $e['type']; } ) )[0];
$s->undo_event( $stay, $arrival, $base, $day, $settings );
check( 'the check-in of Test Goby undone: not checked in yet again', false !== strpos( eq_grey( $s, $day )['b6'][0] ?? '', '— Test Goby.' ), json_encode( eq_grey( $s, $day ) ) );
$open = array_filter( m( $s, $day )['items'], static function ( $i ) { return 'run' === $i['kind']; } );
check( 'and what was answered for it stays answered', array() === $open, json_encode( texts( m( $s, $day ) ) ) );
$view = eq_view( $s, $day );
eq_checkin( $s, $o, $day, array( $ids[0] => array( 10 ) ) );
check( 'checked in again: the same group, the same lists', (int) $stay['id'] === (int) $s->order( $o )['lines'][0]['stay_id'] && 10 === (int) $s->stay( $stay['id'], $day, $settings )['qty_live'] && '' === eq_diff( $view, eq_view( $s, $day ) ), eq_diff( $view, eq_view( $s, $day ) ) );

/* ------------------------------------------------------------------ */
echo "10. The check-in's own checks\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-J1', od_lines(), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $q ) );
$ids  = od_ids( $s, $o );
$day  = od_day( $s, '2026-12-08' );
$was  = array( $s->stays, $s->events, $s->logs );
$told = eq_checkin( $s, $o, $day, array( $ids[0] => array( 10, 0, 512 ), $ids[1] => array( 6 ) ) );
check_same( 'a tank in another building: refused in these words', 'Test Goby (Tank 512) is in Building 500, but its QT has run in Building 600 since 12-04-26. Choose a tank in Building 600, or check it in there and then move it. Nothing was checked in.', $told['error'] ?? '' );
check( 'and nothing was written, not even the other line', $was === array( $s->stays, $s->events, $s->logs ) && array() === eq_missing( $s, $o ) );
$said = eq_save( $s, $o, $day );
check( 'a plain Save says the same of that tank, and moves nothing', false !== strpos( $said['qt_late_note'], 'Test Goby (Tank 512) is in Building 500, but its QT has run in Building 600 since 12-04-26. If they stood there all along, tick that building and Save.' ) && array( 'b6' ) === array_keys( eq_grey( $s, $day ) ) );
eq_save( $s, $o, $day, array( 'lines' => array( $ids[0] => array( 'tank_id' => '' ) ) ) );
$told = eq_checkin( $s, $o, $day, array( $ids[0] => array( 10 ), $ids[1] => array( 6 ), $ids[2] => array( 4 ) ) );
$in   = array_map( static function ( $line ) use ( $s ) { return (int) $s->tank( $line['tank_id'] )['building_id']; }, $s->order( $o )['lines'] );
check( 'left on auto, every line goes into Building 600, though it has two tanks', array( 6, 6, 6 ) === $in && 'QT started Fri 12-04-26 for these 3 groups.' === substr( $told['message'], -strlen( 'QT started Fri 12-04-26 for these 3 groups.' ) ), $told['message'] );

$s = od_room( $r );
$o = eq_order( $s, '2027-J2', array( array( 'Test Goby', 6 ) ), $r );
Splits::keep( array( od_ids( $s, $o )[0] => array( array( 'qty' => 4, 'tank_id' => tank_id( $s, 511 ) ), array( 'qty' => 2, 'tank_id' => tank_id( $s, 611 ) ) ) ) );
eq_save( $s, $o, $r, array( 'qt' => $q ) );
$day = od_day( $s, '2026-12-08' );
check( 'a Split plan over both buildings: a grey line in each, naming the fish', 2 === count( eq_grey( $s, $day ) ) && false !== strpos( eq_grey( $s, $day )['b6'][0], '— Test Goby.' ) );
eq_checkin( $s, $o, $day, array( od_ids( $s, $o )[0] => array( 6 ) ) );
$moves = array_values( array_filter( $s->events, static function ( $e ) { return 'move' === $e['type']; } ) );
check( 'its split is dated with the arrival, on the Received day', 2 === count( $moves ) && array( $r . ' 18:00:00' ) === array_values( array_unique( array_column( $moves, 'event_at' ) ) ), json_encode( array_column( $moves, 'event_at' ) ) );
check( 'neither part is "moved between buildings"', array() === $s->room( $day, $settings, $protocols )['todo']['missed']['not_checked'] );

$s = od_room( $r );
$o = eq_order( $s, '2027-J3', array( array( 'Test Goby', 6 ) ), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $q ) );
od_work( $s, 6, $q, '2026-12-07' );
$day  = od_day( $s, '2026-12-08' );
eq_checkin( $s, $o, $day, array( od_ids( $s, $o )[0] => array( 6 ) ), '2026-12-05' );
$stay = $s->stay( $s->order( $o )['lines'][0]['stay_id'], $day, $settings );
check( 'another day typed at the check-in is a QT start changed today', '2026-12-05' === $stay['qt_start_date'] && 4 === (int) $stay['day'] );

/* ------------------------------------------------------------------ */
echo "11. No copper on the QT start day: the answers, before the count\n";

foreach ( array( 'qt_today' => '2026-12-06', 'qt_on' => '2026-12-05', 'logcu' => $q, 'qt_later' => '2026-12-07' ) as $verb => $start ) {
	$s = od_room( $r );
	$o = eq_order( $s, '2027-K1', od_lines(), $r, 6 );
	eq_save( $s, $o, $r, array( 'qt' => $q ) );
	$day  = od_day( $s, '2026-12-06' );
	$item = item_of( m( $s, $day ), 'copper_start' );
	if ( 'qt_today' === $verb ) {
		check_same( 'the hold names them', 'Building 600 · QT has not started for fish order 2027-K1 (not checked in yet): no copper since 12-04-26, their QT start day (2 days). Nothing else is due for them until it starts.', $item['text'] );
		check_same( 'one grey line, not two', array( 'Not checked in yet: fish order 2027-K1 (Reef Supply Co) — Test Goby, Test Blenny, Test Wrasse. QT not started (no copper on 12-04-26): answer it under Missed. Fed; nothing else is due for them.' ), eq_grey( $s, $day )['b6'] );
	}
	$told = answer( $s, $day, $item, $verb, array( 'date' => $start, 'amount' => '30', 'unit' => 'ml' ) );
	check( "$verb: taken, the record moves to " . $start . ', no group is written', empty( $told['error'] ) && $start === Early_Qt::main_day( Early_Qt::of( $s, $o )['set'] ) && array() === $s->stays && false !== strpos( $told['message'], 'ish order 2027-K1 (not checked in yet)' ), json_encode( $told ) );
	check( "$verb: not held the next day" . ( 'qt_later' === $verb ? ', it waits' : '' ), array() === m( $s, 'qt_later' === $verb ? $day : '2026-12-07' )['held'] );
}

/* ------------------------------------------------------------------ */
echo "12. Start QT today, for a whole order: desk and phone\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-L1', od_lines(), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => '2026-12-06' ) );
$day  = od_day( $s, '2026-12-03' );
$list = Front_Desk::todo_screen( $s->room( $day, $settings, $protocols )['todo'], $settings );
$line = $list['blocks'][1]['early'][0];
check( 'the line offers it, with its question', true === $line['start'] && 'Start QT today for fish order 2027-L1 (not checked in yet)? Its schedule counts from today; Received stays 12-02-26.' === $line['confirm'] );
$ctx  = array( 'store' => $s, 'settings' => $settings, 'today' => $day, 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) );
$told = Front_Desk::perform( 'qtstart', $ctx, array( 'early_order' => (string) $o ) );
check( 'pressed on the phone', 'QT started today for fish order 2027-L1 (not checked in yet). Received stays 12-02-26.' === $told['message'] && 'day 1' === eq_view( $s, $day )['todo']['b6']['day_text'] && array() === $s->events );
$told = Front_Desk::perform( 'qtstart', $ctx, array( 'early_order' => (string) $o ) );
check( 'pressed again: nothing changed, nothing written', 'Nothing changed: the QT of fish order 2027-L1 starts today already.' === $told['message'] && 2 === count( od_notes( $s ) ) );
$ctx['today'] = od_day( $s, '2026-12-05' );
check( 'from a page two days old: refused', ! empty( Front_Desk::perform( 'qtstart', $ctx, array( 'early_order' => (string) $o ) )['error'] ) );

/* ------------------------------------------------------------------ */
echo "13. The phone's bags: it says where to count them\n";

$words  = 'The QT of fish order 2027-L1 has run since 12-03-26, and its fish are not checked in yet. Check them in at the desk: Systems, Fish orders, this order, Check in received fish.';
$screen = Unpack_Bag::screen( $s, $o, '2026-12-05', $settings );
check( 'the order opens on that sentence', $words === $screen['order']['refusal'] && $words === $screen['order']['desk'] );
$was  = eq_stored( $s );
$told = Unpack_Bag::put( $s, $o, array( 'line_id' => od_ids( $s, $o )[0], 'qty' => 3, 'dead' => 0, 'parts' => array( array( 'tank' => 611, 'qty' => 3 ) ), 'key' => 'bag0000001' ), $base, '2026-12-05', $settings );
check( 'a bag is refused with it, nothing written', $words === ( $told['error'] ?? '' ) && $was === eq_stored( $s ) );
check( '"did not come" too', $words === ( Unpack_Bag::not_came( $s, $o, od_ids( $s, $o )[0], false, '2026-12-05', $settings )['error'] ?? '' ) && $words === ( Unpack_Bag::rest_not_came( $s, $o, '2026-12-05', $settings )['error'] ?? '' ) && $was === eq_stored( $s ) );
$other = eq_order( $s, '2027-L2', od_lines(), '2026-12-05', 6 );
check( 'an order whose QT does not run: no such key', ! array_key_exists( 'desk', Unpack_Bag::screen( $s, $other, '2026-12-05', $settings )['order'] ) );

/* ------------------------------------------------------------------ */
echo "14. The shelf, and what it costs to read\n";

$s = od_room( $r );
$o = eq_order( $s, '2027-M1', od_lines(), $r, 6 );
eq_save( $s, $o, $r, array( 'qt' => $q ) );
$meds = Medications::from_settings( $settings );
$need = static function ( $s, $day ) use ( $settings, $protocols, $meds, $fk ) {
	$s->room( $day, $settings, $protocols );
	return Shelf_Need::look( $s->room_seen(), $day, $settings, $protocols, true, array( 'metro', $fk ), $meds );
};
$look = $need( $s, $r );
check( 'the quarantines running now need theirs too: fourteen tests, six Metronidazole doses, two of the fluke medication', 14 === $look['copper_tests'] && 6 === count( array_filter( $look['days'], static function ( $d ) { return isset( $d['b6']['metro'] ); } ) ) && 2 === count( array_filter( $look['days'], static function ( $d ) use ( $fk ) { return isset( $d['b6'][ $fk ] ); } ) ), json_encode( $look ) );
od_work( $s, 6, $q, '2026-12-08' );
$day = od_day( $s, '2026-12-09' );
$was = $need( $s, $day );
eq_checkin( $s, $o, $day, array_fill_keys( od_ids( $s, $o ), array( 4 ) ) );
check( 'the same need after the check-in', $was === $need( $s, $day ) );

$s = od_room( $r );
foreach ( range( 1, 3 ) as $n ) {
	$o = eq_order( $s, '2027-N' . $n, od_lines(), $r, 6 );
	eq_save( $s, $o, $r, array( 'qt' => $q ) );
}
$s->reads = array();
$s->room( $q, $settings, $protocols );
m( $s, $q );
check( 'three orders waiting: their notes are read once for a page', 1 === $s->reads['early_rows'] && empty( $s->reads['early_notes'] ), json_encode( $s->reads ) );
$s        = od_room( $r );
$s->reads = array();
eq_order( $s, '2027-N9', od_lines(), $r, 6 );
$s->room( $q, $settings, $protocols );
check( 'none: nothing is read for it', ! isset( $s->reads['early_rows'] ) && ! isset( $s->reads['logs_since'] ) );

/* ------------------------------------------------------------------ */
echo "15. The lines the To do counts and the words of History\n";

check_same( 'a group\'s own history', 'QT start 12-04-26, set before the check-in', Admin::event_text( array( 'type' => 'note', 'note' => 'early_qt:o1b6|2026-12-02|2026-12-02|2026-12-04', 'id' => 5, 'qty' => null ) ) );
check_same( 'its tag', 'QT start', Admin::event_tag( array( 'type' => 'note', 'note' => 'early_qt:o1b6|2026-12-02|2026-12-02|2026-12-04', 'id' => 5 ) ) );

/** Lines of the order that have a group (none after a refusal). */
function eq_missing( $s, $id ) {
	return array_values( array_filter( array_column( $s->order( $id )['lines'], 'stay_id' ) ) );
}

fh_finish();
