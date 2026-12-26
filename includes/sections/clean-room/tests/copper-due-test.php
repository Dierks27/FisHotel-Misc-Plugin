<?php
/**
 * A copper test that is due today is due, not overdue (0.46.43): with a
 * test every 4 days (day 2, 6, 10 and 14) the last reading is 4 days old
 * on every test day, and nothing is late. Overdue, and a warning on the
 * Today page and the phone, only when an earlier test day went by with no
 * reading on it or since: read from the missed steps where they are
 * judged, from the schedule in any other water.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/copper-due-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;
use FisHotel\Misc\Sections\Clean_Room\Todo;

// The schedule with its copper test every 4 days, stored as Settings stores it.
$steps = array();
foreach ( $protocols['templates']['14 Day CM'] as $step ) {
	$step['every'] = Protocol::is_copper_test( $step ) ? 4 : $step['every'];
	$steps[]       = $step;
}
$protocols['templates']['14 Day CM'] = $steps;
$tests = array();
foreach ( range( 1, 30 ) as $day ) {
	foreach ( Protocol::due( $steps, $day, 'spa' ) as $step ) {
		if ( Protocol::is_copper_test( $step ) ) {
			$tests[] = $day;
		}
	}
}
check_same( 'the schedule asks for copper on day 2, 6, 10 and 14', array( 2, 6, 10, 14 ), $tests );

/** Everything but the copper readings done from day 1 through a day, so only copper is asked about. */
function cd_room( array $reads, $through, $bid = 5, $tank = 521 ) {
	$s = fresh();
	group( $s, $tank, 'Test Goby', 4, d( 1 ) );
	cd_work( $s, $bid, $reads, $through );
	return $s;
}
function cd_work( $s, $bid, array $reads, $through ) {
	$skip = array();
	foreach ( range( 1, 30 ) as $day ) {
		if ( ! in_array( $day, $reads, true ) ) {
			$skip[] = 'cu@' . d( $day );
		}
	}
	perfect( $s, $bid, d( 1 ), d( 1 ), d( $through ), $skip );
}
/** The day's list as every screen reads it. */
function cd_list( $s, $day ) {
	global $settings, $protocols;
	$s->clock = d( $day ) . ' 18:00:00';
	return $s->room( d( $day ), $settings, $protocols )['todo'];
}
/** A building's flag in short: '' (none), 'due' or 'overdue'; with 'low ' before it. */
function cd_flag( array $list, $where = 'Building 500' ) {
	foreach ( $list['flags'] as $flag ) {
		if ( $where === $flag['where'] ) {
			return ( $flag['low'] ? 'low ' : '' ) . ( $flag['overdue'] ? 'overdue' : ( $flag['due'] ? 'due' : '' ) );
		}
	}
	return '';
}
function cd_text( array $list, $at = 0 ) {
	return Admin_Temp::flag_text( $list['flags'][ $at ] + array( 'ago' => '3 d' ) );
}
function cd_today( array $list ) {
	return Todo::today_line( Todo::summary( $list, 'u' ) );
}

echo "1. Every test done on its day: due on the next one, never overdue\n";

foreach ( array( 2 => array(), 6 => array( 2 ), 10 => array( 2, 6 ), 14 => array( 2, 6, 10 ) ) as $day => $reads ) {
	$list = cd_list( cd_room( $reads, $day - 1 ), $day );
	check_same( "day $day: due", 'due', cd_flag( $list ) );
	check_same( "day $day: no missed copper test", array(), array_values( preg_grep( '/copper reading/', texts( $list['missed'] ) ) ) );
	$line = cd_today( $list );
	check( "day $day: the Today page has no copper warning and is not red", 0 === Todo::summary( $list, 'u' )['flags'] && 'todo' === $line['tone'] && false === strpos( $line['detail'], 'copper' ), json_encode( $line ) );
}
check_same( 'in words', 'Building 500 · copper reading due today — last one 2.4, 3 d ago', cd_text( $list ) );
check_same( 'the first test of all, nothing read yet', 'Building 500 · copper reading due today — no reading yet', cd_text( cd_list( cd_room( array(), 1 ), 2 ) ) );
foreach ( array( 3, 5, 7, 9, 11, 13 ) as $day ) {
	check_same( "day $day, no test on the list: no flag", '', cd_flag( cd_list( cd_room( array( 2, 6, 10 ), $day - 1 ), $day ) ) );
}
$s = cd_room( array( 2, 6 ), 9 );
cu_read( $s, 5, d( 10 ) );
check_same( 'today\'s test logged: no flag', '', cd_flag( cd_list( $s, 10 ) ) );

echo "2. A test day that went by\n";

$s    = cd_room( array( 2 ), 9 ); // Day 6 forgotten.
$list = cd_list( $s, 10 );
check_same( 'day 6 forgotten: on day 10 it is overdue', 'overdue', cd_flag( $list ) );
check_same( 'in words', 'Building 500 · copper reading overdue — last one 2.4, 3 d ago', cd_text( $list ) );
$line = cd_today( $list );
check( 'and the Today page counts it, in red', 'bad' === $line['tone'] && 0 === strpos( $line['detail'], '1 copper warning' ), json_encode( $line ) );
check( 'the red list names the day', null !== item_of( $list['missed'], 'copper_test', 'b5' ) && d( 6 ) === item_of( $list['missed'], 'copper_test', 'b5' )['due'] );
$told = answer( $s, d( 10 ), item_of( $list['missed'], 'copper_test', 'b5' ), 'skip', array( 'reason' => 'Test: out of reagent' ) );
check( 'answered "Not done": only due', 'due' === cd_flag( cd_list( $s, 10 ) ), json_encode( $told ) . cd_flag( cd_list( $s, 10 ) ) );
$s = cd_room( array( 2, 7 ), 9 );
check_same( 'day 6 forgotten and read on day 7: only due on day 10', 'due', cd_flag( cd_list( $s, 10 ) ) );
$s = cd_room( array( 2, 5 ), 9 );
check_same( 'read the day before the test day, not on it or since: overdue', 'overdue', cd_flag( cd_list( $s, 10 ) ) );
$s = cd_room( array( 2 ), 9 );
$s->log_building( 5, array( 'kind' => 'tick', 'note' => 'copper test', 'logged_at' => \FisHotel\Misc\Sections\Clean_Room\Store::site_noon_utc( d( 6 ) ) ) );
check_same( 'day 6 ticked Done with no number: only due', 'due', cd_flag( cd_list( $s, 10 ) ) );
$s = cd_room( array( 2 ), 13 );
check_same( 'two in a row forgotten: overdue on day 14', 'overdue', cd_flag( cd_list( $s, 14 ) ) );
$s = cd_room( array( 2, 7 ), 13 );
check_same( 'day 6 read late, day 10 forgotten: the last one counts, overdue on day 14', 'overdue', cd_flag( cd_list( $s, 14 ) ) );
$s = cd_room( array( 2, 6 ), 9 );
cu_read( $s, 5, d( 9 ), 2.1 );
$list = cd_list( $s, 10 );
check( 'a low reading is still a warning beside "due today"', 'low due' === cd_flag( $list ) && 1 === Todo::summary( $list, 'u' )['flags'] && 'bad' === cd_today( $list )['tone'], cd_flag( $list ) );

echo "3. Two buildings, each on its own\n";

$s = cd_room( array( 2, 6 ), 9 );
group( $s, 621, 'Test Tang', 2, d( 1 ) );
cd_work( $s, 6, array( 2 ), 9 );
$list = cd_list( $s, 10 );
check_same( 'one is due, the other, with day 6 forgotten, overdue; one warning', array( 'due', 'overdue', 1 ), array( cd_flag( $list ), cd_flag( $list, 'Building 600' ), Todo::summary( $list, 'u' )['flags'] ) );

echo "4. Waters whose missed steps are not judged: read from the schedule\n";

/** A temporary tank set up on day 1 with fish in it; read on these days. */
function cd_temp( array $reads ) {
	global $protocols;
	$s     = fresh();
	$setup = $s->insert_setup( array( 'tank_id' => tank_id( $s, 901 ), 'slot' => 1, 'name' => 'Hospital', 'kind' => 'quarantine', 'purpose' => 'test', 'gallons' => 30, 'template' => '14 Day CM', 'steps' => Temp_Tanks::copy_steps( '14 Day CM', $protocols ), 'start_date' => d( 1 ) ) );
	group( $s, 901, 'Test Blenny', 2, d( 1 ) );
	foreach ( $reads as $day ) {
		$s->log_tank( tank_id( $s, 901 ), array( 'kind' => 'copper', 'value' => 2.4, 'note' => '', 'setup_id' => $setup, 'logged_at' => \FisHotel\Misc\Sections\Clean_Room\Store::site_noon_utc( d( $day ) ) ) );
	}
	return $s;
}
$where = cd_list( cd_temp( array() ), 2 )['flags'][0]['where'] ?? '';
check( 'the temporary tank has its flag', 0 === strpos( $where, 'TEMP 1' ), $where );
foreach ( array( 'the first test' => array( 2, array(), 'due' ), 'day 6 done' => array( 10, array( 2, 6 ), 'due' ), 'day 6 read a day late' => array( 10, array( 2, 7 ), 'due' ), 'day 6 forgotten' => array( 10, array( 2 ), 'overdue' ), 'never read' => array( 6, array(), 'overdue' ) ) as $name => $case ) {
	check_same( "a temporary tank, $name: {$case[2]}", $case[2], cd_flag( cd_list( cd_temp( $case[1] ), $case[0] ), $where ) );
}
// Its fish wait for a later QT start: the tank's own test days still count.
$s        = cd_temp( array( 2 ) );
$s->clock = d( 9 ) . ' 18:00:00';
$told     = Qt_Start::set( $s, array( max( array_keys( $s->stays ) ) ), d( 12 ), $base, d( 9 ), $settings );
check( 'the QT start of the fish in the temporary tank is moved', '' === $told['error'] && 1 === count( $told['set'] ), json_encode( $told ) );
check_same( 'a temporary tank whose fish start their QT later, day 6 forgotten: overdue', 'overdue', cd_flag( cd_list( $s, 10 ), $where ) );
// The block worked out with no missed steps at all.
$block = static function ( array $reads, $day ) use ( $settings, $protocols ) {
	$s     = cd_room( $reads, $day - 1 );
	$room  = $s->room( d( $day ), $settings, $protocols );
	$tanks = array_values( array_filter( $room['tanks'], static function ( $tank ) { return 5 === (int) $tank['building_id']; } ) );
	return Todo::system_block( $tanks[0]['building'], $tanks, $protocols, array(), d( $day ), $settings )['flag'];
};
check( 'a building with no missed steps to read: day 6 done is due, day 6 forgotten is overdue', false === $block( array( 2, 6 ), 10 )['overdue'] && true === $block( array( 2 ), 10 )['overdue'] );

echo "5. The numbers in the flag\n";

$copper = array( 'value' => 2.4, 'logged_at' => \FisHotel\Misc\Sections\Clean_Room\Store::site_noon_utc( d( 6 ) ), 'state' => 'ok' );
check_same( 'due, its last reading 4 days ago, is not overdue by its age', array( true, false, 4 ), array_values( array_intersect_key( Todo::copper_flag( 'x', $copper, true, d( 10 ), wp_timezone() ), array_flip( array( 'due', 'overdue', 'days_ago' ) ) ) ) );
check_same( 'a reading on the late day itself counts; one before it does not', array( false, true ), array( Todo::copper_flag( 'x', $copper, true, d( 10 ), wp_timezone(), true, d( 6 ) )['overdue'], Todo::copper_flag( 'x', $copper, true, d( 10 ), wp_timezone(), true, d( 7 ) )['overdue'] ) );
check_same( 'warnings: low or overdue, never only due', 2, Todo::copper_warnings( array( 'flags' => array( array( 'low' => true, 'due' => false, 'overdue' => false ), array( 'low' => false, 'due' => true, 'overdue' => true ), array( 'low' => false, 'due' => true, 'overdue' => false ) ) ) ) );

$js = (string) file_get_contents( dirname( __DIR__ ) . '/js/front-desk.js' );
check( 'the phone\'s first line counts the warnings, not every flag', false !== strpos( $js, 'var flags = copperWarnings(list);' ) );
fh_finish();
