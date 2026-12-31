<?php
/**
 * Everything that reads the tank log, once per reader: after an entry is
 * corrected each of them reads the new one and never the old, after it is
 * removed it is gone from all of them, and put back they read as before
 * (0.46.44). The Board and the app's Board, To do and its ticks, the copper
 * chip, the Dose sheet, the phone's tank screen, the red lines and runs,
 * on the shelf, a temporary tank's history, the workbook's import, the
 * record of a fish order not checked in yet, History.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/log-edit-readers-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/log-edit-helpers.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-app-board.php';

use FisHotel\Misc\Sections\Clean_Room\App_Board;
use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Early_Qt;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Log_Edit;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Shelf;
use FisHotel\Misc\Sections\Clean_Room\Shelf_Book;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;

$t = '2026-12-30';

/** What each reader says of Building 500's fluke dose and copper (and of the temporary tank) on a day. */
function lr_read( $s, $today, $setup = 0 ) {
	global $settings, $protocols, $fk;
	$s->clock = "$today 18:00:00";
	$room     = $s->room( $today, $settings, $protocols );
	$app      = App_Board::build( array( 'tanks' => $room['tanks'], 'buildings' => $s->buildings(), 'todo' => $room['todo'], 'settings' => $settings, 'protocols' => $protocols, 'today' => $today ) );
	$tank     = $s->tank_by_number( 521 );
	$phone    = rr_plain( Front_Desk::screen_from( $s, 521, $settings, $today ) );
	$todo     = array();
	foreach ( $room['todo']['blocks'] as $block ) {
		foreach ( $block['items'] as $item ) {
			$todo[] = array( $block['title'], $item['label'], $item['done'], $item['note'] );
		}
	}
	$missed = Missed::for_request( $s, $today, $settings, $protocols );
	return array(
		'Board, last doses'     => Dose::board_doses( $s->latest_doses() ),
		'Board, last reading'   => $s->latest_copper(),
		'the app\'s Board'      => preg_replace( '/"(ago|copper_ago|relative)":"[^"]*"/', '', json_encode( $app ) ),
		'To do'                 => $todo,
		'the Dose sheet'        => Dose::waters( $s, $tank, $today, $settings, $protocols ),
		'the phone\'s screen'   => $phone,
		'red lines and runs'    => plan_facts( $missed ) + array( 'items' => texts( $missed ), 'moves' => $missed['moves'] ),
		'on the shelf'          => array_map( static function ( $item ) {
			return array( $item['key'], $item['left'], $item['unknown'], array_column( $item['uses'], 'qty' ) );
		}, (array) Shelf_Book::status( $s, $today, $settings ) ),
		'the tank\'s history'   => $setup ? Temp_Tanks::history( $s, $s->setup( $setup ) ) : null,
		'the temporary Board'   => $setup ? $s->setup_doses( array( $setup ) ) : null,
	);
}
/** A phone screen without ages by the machine's clock, today's list of entries, and the log ids. */
function rr_plain( array $phone ) {
	unset( $phone['todoList']['blocks'], $phone['tank']['copper']['ago'] );
	return $phone;
}
function lr_differs( array $a, array $b ) {
	$out = array();
	foreach ( $a as $who => $says ) {
		if ( json_encode( $says ) !== json_encode( $b[ $who ] ) ) {
			$out[] = $who;
		}
	}
	return $out;
}

delete_option( Shelf_Book::OPTION );
$make = static function () use ( $fk ) {
	delete_option( Shelf_Book::OPTION );
	$s        = le_week();
	$s->clock = '2026-12-20 18:00:00';
	$setup    = shelf_temp( $s, 'Drops', 10, '2026-12-20' );
	press_shelf( $s, '2026-12-28', 'count', 'tests', array( 'qty' => '25' ) );
	press_shelf( $s, '2026-12-28', 'count', 'med:' . $fk, array( 'qty' => '100', 'unit' => 'g' ) );
	return array( $s, $setup );
};

echo "1. A dose pressed on 12-30, moved to 12-29, and its amount\n";
list( $s, $setup ) = $make();
$plain = lr_read( $s, $t, $setup );
$id    = le_dose( $s, 5, $fk, 3, 'g', $t );
$wrong = lr_read( $s, $t, $setup );
le_change( $s, $t, 'log_edit', $id, array( 'day' => '2026-12-29', 'amount' => '2' ) );
$is = lr_read( $s, $t, $setup );
list( $r )       = $make();
$rid             = le_dose( $r, 5, $fk, 2, 'g', '2026-12-29', $t );
$right           = lr_read( $r, $t, $setup );
check_same( 'every reader reads the dose of 12-29, 2 g — as if it had been logged so', array(), lr_differs( $right, $is ) );
check( 'and the wrong press had been in most of them', count( lr_differs( $wrong, $is ) ) >= 6, json_encode( lr_differs( $wrong, $is ) ) );
le_change( $s, $t, 'log_remove', $id );
check_same( 'removed: every reader reads the log without it', array(), lr_differs( $plain, lr_read( $s, $t, $setup ) ) );
le_change( $s, $t, 'log_back', $id );
check_same( 'put back: as before', array(), lr_differs( $is, lr_read( $s, $t, $setup ) ) );

echo "2. The copper reading of today\n";
list( $s, $setup ) = $make();
$plain = lr_read( $s, $t, $setup );
$id    = cu_read( $s, 5, $t, 24 );
le_change( $s, $t, 'log_edit', $id, array( 'value' => '2.1' ) );
list( $r ) = $make();
cu_read( $r, 5, $t, 2.1 );
check_same( 'corrected: 2.1 in every one of them', array(), lr_differs( lr_read( $r, $t, $setup ), lr_read( $s, $t, $setup ) ) );
check_same( 'the chip and its flag', 'low', le_block( $s, $t, 'b5' )['copper']['state'] );
le_change( $s, $t, 'log_remove', $id );
check_same( 'removed: the reading before it stands again everywhere', array(), lr_differs( $plain, lr_read( $s, $t, $setup ) ) );

echo "3. A tick\n";
list( $s, $setup ) = $make();
$test  = '2026-12-25'; // Day 10: a copper test is due.
$tests = 'Copper test';
foreach ( $s->logs as $k => $one ) {
	if ( strcmp( $one['logged_at'], '2026-12-25' ) >= 0 ) {
		unset( $s->logs[ $k ] );
	}
}
foreach ( array( $tests => 'test' ) as $label => $kind ) {
	$label = (string) current( array_filter( array_column( le_block( $s, $test, 'b5' )['items'], 'label' ), static function ( $one ) {
		return false !== stripos( $one, 'copper' );
	} ) );
	$id = $s->log_building( 5, array( 'kind' => $kind, 'note' => strtolower( $label ), 'logged_at' => "$test 18:00:00" ) );
	check( "$label: ticked", le_item( $s, $test, 'b5', $label )['done'] );
	check_same( 'its line leads to that very row', $id, le_item( $s, $test, 'b5', $label )['entry'] );
	le_change( $s, $test, 'log_remove', $id );
	check( 'removed: the line is open again (its old text ticks nothing)', ! le_item( $s, $test, 'b5', $label )['done'] );
	le_change( $s, $test, 'log_back', $id );
	check( 'put back: done', le_item( $s, $test, 'b5', $label )['done'] );
	le_change( $s, $test, 'log_edit', $id, array( 'day' => '2026-12-24' ) );
	check( 'moved to the day before: open today', ! le_item( $s, $test, 'b5', $label )['done'] );
}

echo "4. A step that puts medications in without an amount\n";
$ticks = array( 9 => array( 'metro' => array( null, '' ) ) );
$one   = array( 'id' => 9, 'tank_id' => 0, 'building_id' => 5, 'setup_id' => null, 'kind' => 'water_change', 'value' => null, 'note' => '25 % water change, then the combo', 'logged_at' => '2026-12-21 18:00:00' );
$item  = array( 'qty' => 10, 'at' => '2026-12-20 12:00:00', 'id' => 5, 'unit' => 'g', 'hand' => 0 );
$used  = static function ( array $row ) use ( $item, $ticks ) {
	return Shelf::doses_used( array( $row ), array(), $item, 'metro', \FisHotel\Misc\Sections\Clean_Room\Medications::current(), $ticks )['unknown'];
};
check_same( 'ticked: one dose with no amount; removed: none', array( 1, 0 ), array( $used( $one ), $used( array( 'kind' => 'note', 'note' => 'Removed: 25 % water change, then the combo · logedit:removed' ) + $one ) ) );

echo "5. A temporary tank's history and its Board\n";
list( $s, $setup ) = $make();
$bare = lr_read( $s, $t, $setup );
$id   = $s->log_tank( tank_id( $s, 901 ), array( 'kind' => 'dose', 'value' => 0.01, 'note' => 'Dropaway 0.01 ml', 'logged_at' => '2026-12-28 18:00:00' ) );
le_change( $s, $t, 'log_edit', $id, array( 'day' => '2026-12-22' ) );
$history = Temp_Tanks::history( $s, $s->setup( $setup ) );
check_same( 'the dose on its day, and the step ticked on that day', array( array( '2026-12-22' ), array( 3 ) ), array( array_column( $history['doses'], 'date' ), $history['run'][1]['done'] ) );
check_same( 'the change is a tank note in words', array( 'Changed: Dropaway 0.01 ml on 12-28-26 is now Dropaway 0.01 ml on 12-22-26' ), array_column( $history['notes'], 'text' ) );
le_change( $s, $t, 'log_remove', $id );
$history = Temp_Tanks::history( $s, $s->setup( $setup ) );
check_same( 'removed: no dose, no day done, and never the row itself among the notes', array( array(), array(), array( 'Changed: Dropaway 0.01 ml on 12-28-26 is now Dropaway 0.01 ml on 12-22-26', 'Removed: Dropaway 0.01 ml of 12-22-26' ) ), array( $history['doses'], $history['run'][1]['done'], array_column( $history['notes'], 'text' ) ) );
check_same( 'every other reader as without it', array( 'the tank\'s history' ), lr_differs( $bare, lr_read( $s, $t, $setup ) ) );

echo "6. What is never offered\n";
list( $s ) = $make();
$id = $s->log_building( 5, array( 'kind' => 'note', 'note' => 'QT runs from 12-30-26' . Early_Qt::marker( 'run', 41, 1, $t, array( 'b5' => array( 'tick' => 1, 'qt' => $t ) ) ), 'logged_at' => "$t 18:00:00" ) );
check_same( 'the record of a fish order not checked in yet', array( 'early', 'This belongs to a fish order not checked in yet. Change it on the fish order.' ), array( Log_Edit::kind_of( $s->logs[ $id ] ), le_change( $s, $t, 'log_remove', $id )['message'] ) );
$item = item_of( m( $s, '2026-12-31' ), 'run', 'b5' );
answer( $s, '2026-12-31', $item, 'skip', array( 'reason' => 'no time' ) );
$id = le_last( $s )['id'];
check_same( 'an answer of the red box', 'This is an answer from the red box. Take it back on To do, under “Answered lately”.', le_change( $s, '2026-12-31', 'log_edit', $id )['message'] );
check_same( 'nor are they among today\'s entries', array(), array_values( array_filter( array_column( (array) ( le_block( $s, '2026-12-31', 'b5', true )['logged'] ?? array() ), 'text' ), static function ( $text ) {
	return false !== strpos( $text, 'Not done' );
} ) ) );
check( 'the red box takes it back itself', '' === ( Missed::answer( $s, array( 'verb' => 'off', 'row' => (string) $id ), $base, '2026-12-31', $settings )['error'] ?? '' ) );

echo "7. Going back to 0.46.43\n";
// What that version knows of a changed and a removed row: its kind, number, text and day.
list( $s ) = $make();
$id = le_dose( $s, 5, $fk, 2, 'g', $t );
le_change( $s, $t, 'log_edit', $id, array( 'day' => '2026-12-29' ) );
$gone = le_dose( $s, 5, 'metro', 5, 'g', $t );
le_change( $s, $t, 'log_remove', $gone );
check_same( 'a corrected row is a true row of its day; a removed one a plain note, a change one too', array( array( 'dose', 2.0, Store::site_noon_utc( '2026-12-29' ) ), 'note', 'note' ), array( array( $s->logs[ $id ]['kind'], $s->logs[ $id ]['value'], $s->logs[ $id ]['logged_at'] ), $s->logs[ $gone ]['kind'], le_last( $s )['kind'] ) );
$named = array();
foreach ( array( $s->logs[ $gone ]['note'], le_last( $s )['note'] ) as $note ) {
	$named[] = array( Missed::parse( $note ), Early_Qt::parse( $note ), \FisHotel\Misc\Sections\Clean_Room\Import::marker_of( $note ) );
}
check_same( 'neither can be taken for an answer, a fish order\'s record or an import', array( array( null, null, '' ), array( null, null, '' ) ), $named );
fh_finish();
