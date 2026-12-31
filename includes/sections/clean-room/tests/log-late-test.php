<?php
/**
 * A dose or reading logged on the day it was done (0.46.44): which day is
 * offered first, how far back a day may be, what is written (the row the
 * red box's "It was done on … — log it now" writes), what is asked once,
 * what is refused and in which words, and what the page says after it —
 * the owner's own week first: two Spa buildings, the second fluke dose
 * given on 12-29 and not logged.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/log-late-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/log-edit-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Log_Edit;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Store;

$two = $fname . ' 2';
$one = $fname . ' 1';

/* ---- the owner's week --------------------------------------------- */

$s = le_week();
$t = '2026-12-30';
check_same( 'the day after: the bath has moved', '2027-01-01', le_bath( $s, $t ) );
check_same( 'the day offered first is the day the dose was due', '2026-12-29', le_item( $s, $t, 'b5', $two )['another']['day'] );
$r = le_late_line( $s, $t, 'b5', $two, '', array( 'amounts' => array( $fk => '2' ) ) );
check_same( 'one press: logged for the day it was done, and where the bath is', array( true, "Logged for 12-29-26: $fname 2 g (entered 12-30-26). The bath is back on 12-31-26." ), array( $r['ok'], $r['message'] ) );
check_same( 'the line and the grey bath line are gone', array( null, null ), array( le_item( $s, $t, 'b5', $two ), le_block( $s, $t, 'b5' )['moved'] ?? null ) );
check_same( 'the other building is its own press', '2027-01-01', le_bath( $s, $t, 2 ) );
$r = le_late_line( $s, $t, 'b6', $two );
check( 'and says the same of its own', false !== strpos( $r['message'], 'The bath is back on 12-31-26.' ) );
$row = le_last( $s );
check_same( 'the row is the real one, on its day at noon', array( 'dose', Store::site_noon_utc( '2026-12-29' ), '2026-12-30 18:00:00', $fname . ' 0.95 g · logged late 12-30-26', 8, 'manual' ), array( $row['kind'], $row['logged_at'], $row['created_at'], $row['note'], $row['actor_id'], $row['source'] ) );
$right = le_week();
le_dose( $right, 5, $fk, 2, 'g', '2026-12-29' );
le_dose( $right, 6, $fk, 2, 'g', '2026-12-29' );
foreach ( array( '2026-12-30', '2026-12-31', '2027-01-02' ) as $day ) {
	check_same( "on $day everything reads as if it was logged on 12-29", le_state( $right, $day ), le_state( $s, $day ) );
}

// 12-31, nothing logged: the red box and this line write the same row.
$a = le_week();
$b = le_week();
$t = '2026-12-31';
check_same( 'on 12-31 the line reads as a new run, and offers 12-29 first', '2026-12-29', le_item( $a, $t, 'b5', $one )['another']['day'] );
$a->clock = "$t 15:00:00";
le_late_line( $a, $t, 'b5', $one, '2026-12-29', array( 'amounts' => array( $fk => '2' ) ) );
$item = item_of( m( $b, $t ), 'run', 'b5' );
answer( $b, $t, $item, 'done', array( 'amount' => '2', 'unit' => 'g' ) );
check_same( 'the same row as the red box\'s "log it now", field for field', le_last( $b ), le_last( $a ) );
check_same( 'and the red line is gone', 0, le_red( $a, $t ) );

// The wrong press of 12-31, then its day put right — on the day, and two days later.
foreach ( array( '2026-12-31' => 'The bath is back on 12-31-26.', '2027-01-02' => 'The bath was due on 12-31-26.' ) as $when => $says ) {
	$s = le_week();
	press_dose( $s, $t, 'b5', le_item( $s, $t, 'b5', $one ), array( $fk => '2' ) );
	check_same( 'the wrong press: a week later, and no red line', array( '2027-01-08', 0 ), array( le_bath( $s, $t ), le_red( $s, $t ) ) );
	$id = le_last( $s )['id'];
	$r  = le_change( $s, $when, 'log_edit', $id, array( 'day' => '2026-12-29' ) );
	check_same( "corrected on $when", "Changed: $fname 2 g, 12-31-26 → 12-29-26. $says", $r['message'] );
	$right = le_week();
	le_dose( $right, 5, $fk, 2, 'g', '2026-12-29' );
	check_same( 'everything as if logged right', le_state( $right, '2027-01-03' ), le_state( $s, '2027-01-03' ) );
}
$s = le_week();
$s->clock = "$t 18:00:00";
press_dose( $s, $t, 'b5', le_item( $s, $t, 'b5', $one ), array( $fk => '2' ) );
$id = le_last( $s )['id'];
$r  = le_change( $s, $t, 'log_remove', $id );
check_same( 'removed instead: the red line is open again', array( 1, "Removed: $fname 2 g of 12-31-26. You can put it back in History." ), array( le_red( $s, $t ), substr( $r['message'], 0, strlen( "Removed: $fname 2 g of 12-31-26. You can put it back in History." ) ) ) );

// Five days after the first dose: the run does not count it.
$s = le_week();
$r = le_late_line( $s, '2026-12-30', 'b5', $two, '2026-12-28', array( 'amounts' => array( $fk => '2' ) ) );
check_same( 'too close: said, the line stays open', array( "Logged for 12-28-26: $fname 2 g (entered 12-30-26). The run does not count it: its doses are 6 days apart or more.", false ), array( $r['message'], le_item( $s, '2026-12-30', 'b5', $two )['done'] ) );
$r = le_change( $s, '2026-12-30', 'log_edit', le_last( $s )['id'], array( 'day' => '2026-12-29' ) );
check( 'moved a day on: back on the plan', false !== strpos( $r['message'], 'The bath is back on 12-31-26.' ) );

/* ---- lines of several medications, a line with none --------------- */

$t = '2026-12-30'; // Day 15.
$s = le_week( 'With two' );
$combo = le_item( $s, $t, 'b5', 'Testaway + Dropaway' );
check_same( 'one box per medication, filled as the line fills it', array( array( 'testaway', 'Testaway', '2.1', 'g' ), array( 'dropaway', 'Dropaway' ) ), array( array_values( array_intersect_key( $combo['another']['boxes'][0], array_flip( array( 'med', 'name', 'amount', 'unit' ) ) ) ), array_values( array_intersect_key( $combo['another']['boxes'][1], array_flip( array( 'med', 'name' ) ) ) ) ) );
check_same( 'nothing missed: yesterday first', '2026-12-29', $combo['another']['day'] );
$n = count( $s->logs );
$r = le_late_line( $s, $t, 'b5', 'Testaway + Dropaway', '', array( 'amounts' => array( 'testaway' => '2', 'dropaway' => '' ) ) );
check_same( 'one amount missing: nothing is written, and it says which', array( false, 'Dropaway: How much? An amount above 0 and at most 9999.', $n ), array( $r['ok'], $r['message'], count( $s->logs ) ) );
$s->fail_after = $s->next_id() + 1;
$r = le_late_line( $s, $t, 'b5', 'Testaway + Dropaway' );
check_same( 'the second cannot be written: neither is', array( false, 'It could not be saved. Nothing was changed. Try again.', $n ), array( $r['ok'], $r['message'], count( $s->logs ) ) );
$s->fail_after = 0;
$r = le_late_line( $s, $t, 'b5', 'Testaway + Dropaway' );
check_same( 'both go in together', array( true, $n + 2 ), array( $r['ok'], count( $s->logs ) ) );
$n = count( $s->logs );
$r = le_late( $s, $t, 'b5', 'line', '2026-12-28', array( 'key' => 'dropaway + kanamycin', 'amounts' => array( 'dropaway' => '0.2' ), 'units' => array( 'dropaway' => 'ml' ) ) );
check_same( 'a part that is on no list has no box: the line is ticked with the dose, so it is done', array( true, $n + 2, 'dropaway + kanamycin', null ), array( $r['ok'], count( $s->logs ), le_last( $s )['note'], le_last( $s )['value'] ) );
$tick = le_item( $s, $t, 'b5', 'Carbon out' );
check_same( 'a dose line that names no medication: no box', array(), $tick['another']['boxes'] );
$r = le_late_line( $s, $t, 'b5', 'Carbon out' );
check_same( 'it is ticked on that day', array( 'Logged for 12-29-26: carbon out (entered 12-30-26).', 'dose', null, 'carbon out', Store::site_noon_utc( '2026-12-29' ) ), array( $r['message'], le_last( $s )['kind'], le_last( $s )['value'], le_last( $s )['note'], le_last( $s )['logged_at'] ) );
$r = le_late_line( $s, $t, 'b5', 'Carbon out' );
check_same( 'and not twice', 'It is already logged for 12-29-26.', $r['message'] );

/* ---- a reading, and what is on no line ---------------------------- */

$s = le_week();
$r = le_late( $s, $t, 'b5', 'reading', '2026-12-28', array( 'value' => '2.3' ) );
check_same( 'a reading of an off day', array( 'Logged for 12-28-26: copper 2.3 (entered 12-30-26).', 'copper', 2.3, 'logged late 12-30-26' ), array( $r['message'], le_last( $s )['kind'], le_last( $s )['value'], le_last( $s )['note'] ) );
$r = le_late( $s, $t, 'b5', 'reading', '2026-12-28', array( 'value' => '2.4' ) );
check_same( 'a second one of that day is asked about', 'A copper reading of 2.3 is logged for 12-28-26 in Building 500 already. Press again to log another one.', $r['message'] );
$r = le_late( $s, $t, 'b5', 'reading', '2026-12-28', array( 'value' => '2.4', 'sure' => $r['ask'] ) );
check( 'and goes through', $r['ok'] );
$miss = le_week();
foreach ( $miss->logs as $id => $row ) {
	if ( 'copper' === $row['kind'] && 5 === $row['building_id'] && 0 === strpos( $row['logged_at'], '2026-12-25' ) ) {
		unset( $miss->logs[ $id ] );
	}
}
check_same( 'a reading missed on 12-25: the reading box offers that day', '2026-12-25', le_block( $miss, $t, 'b5' )['late']['reading_day'] );
$r = le_late( $miss, $t, 'b5', 'reading', '2026-12-25', array( 'value' => '2.4' ) );
check_same( 'logged for it: its red line is gone', 'Logged for 12-25-26: copper 2.4 (entered 12-30-26). Its red line is gone.', $r['message'] );
$r = le_late( $s, $t, 'b5', 'med:copper', '2026-12-28', array( 'amount' => '12.5', 'unit' => 'ml' ) );
check_same( 'a medication dosed to a level: the amount as typed', array( true, 'dose', 12.5 ), array( $r['ok'], le_last( $s )['kind'], le_last( $s )['value'] ) );

/* ---- questions ---------------------------------------------------- */

$s = le_week();
$r = le_late_line( $s, $t, 'b5', $two, '', array( 'amounts' => array( $fk => '3.5' ) ) );
check_same( 'far from the suggestion: asked once', 'That is 1.8 times the suggested 1.9 g. Press again if it is right.', $r['message'] );
$r2 = le_late_line( $s, $t, 'b5', $two, '', array( 'amounts' => array( $fk => '3.6' ), 'sure' => $r['ask'] ) );
check( 'another amount is asked about again', ! $r2['ok'] && ! empty( $r2['ask'] ) );
$r = le_late_line( $s, $t, 'b5', $two, '', array( 'amounts' => array( $fk => '3.5' ), 'sure' => $r['ask'] ) );
check( 'the same again goes through', $r['ok'] );
$r = le_late( $s, $t, 'b5', 'med:' . $fk, '2026-12-29', array( 'amount' => '1.9', 'unit' => 'g' ) );
check_same( 'the same dose twice for one day', "$fname 3.5 g is logged for 12-29-26 in Building 500 already. Press again to log a second dose of that day.", $r['message'] );
$other = le_dose( $s, 5, $fk, 1, 'g', '2026-12-29', $t );
$r2    = le_late( $s, $t, 'b5', 'med:' . $fk, '2026-12-29', array( 'amount' => '1.9', 'unit' => 'g', 'sure' => $r['ask'] ) );
check( 'one more logged by somebody else since the question: asked again', ! $r2['ok'] && $r2['ask'] !== $r['ask'] );
$r = le_late( $s, $t, 'b5', 'med:' . $fk, '2026-12-29', array( 'amount' => '9', 'unit' => 'g' ) );
check( 'both at once: both sentences, one press again', 0 === strpos( $r['message'], 'That is 4.6 times the suggested 1.9 g. ' ) && 1 === substr_count( $r['message'], 'Press again' ) );
$s = le_week();
$s->log_building( 5, array( 'kind' => 'dose', 'note' => Protocol::tick_key( $two ), 'logged_at' => Store::site_noon_utc( '2026-12-29' ) ) );
$r = le_late( $s, $t, 'b5', 'med:' . $fk, '2026-12-29', array( 'amount' => '1.9', 'unit' => 'g' ) );
check_same( 'a tick of that day: the two count as one dose', "$fname is ticked done for 12-29-26 in Building 500 already. Press again to add the amount: the two count as one dose.", $r['message'] );

/* ---- a line of the schedule that is no choice of its own ---------- */

$s        = le_week();
$s->clock = '2026-12-20 18:00:00';
$setup    = shelf_temp( $s, 'Trifecta', 10, '2026-12-20' );
$water    = 's' . $setup;
$combo    = '25 % water change, then the combo';
$s->clock = '2026-12-23 18:00:00'; // Day 4: the line of day 3 is not on today's list.
check_same( 'yesterday\'s line is not on today\'s list', null, le_item( $s, '2026-12-23', $water, $combo ) );
$steps = le_block( $s, '2026-12-23', $water )['late']['steps'];
check( 'the folded line offers it, and the one whose medications are not on the list', array() === array_diff( array( $combo, 'Furan-2' ), array_column( $steps, 'label' ) ), json_encode( $steps ) );
check_same( 'the shop\'s 14 Day CM has none: every dose of it is a medication of the list', array(), le_block( $s, '2026-12-23', 'b5' )['late']['steps'] );
$was = \FisHotel\Misc\Sections\Clean_Room\Medications::current();
check_same( 'a dose line of a medication no longer in use is offered as a line', array( array(), array( 'testaway' ) ), array_map( static function ( $meds ) {
	return array_keys( Log_Edit::step_lines( array( Protocol::step( 'Testaway', 'dose', 5, 0, null, 'any', '' ) ), $meds ) );
}, array( $was, array_merge( $was, array( 'testaway' => array( 'retired' => true ) + $was['testaway'] ) ) ) ) );
$r = le_late( $s, '2026-12-23', $water, 'step', '2026-12-22', array( 'key' => Protocol::tick_key( $combo ) ) );
check_same( 'ticked on that day, as its Done ticks it', array( "Logged for 12-22-26: $combo (entered 12-23-26).", 'water_change', null, $combo, Store::site_noon_utc( '2026-12-22' ), (int) $setup ), array( $r['message'], le_last( $s )['kind'], le_last( $s )['value'], le_last( $s )['note'], le_last( $s )['logged_at'], (int) le_last( $s )['setup_id'] ) );
$n = count( $s->logs );
check_same( 'once', 'It is already logged for 12-22-26.', le_late( $s, '2026-12-23', $water, 'step', '2026-12-22', array( 'key' => Protocol::tick_key( $combo ) ) )['message'] );
check_same( 'a line of another schedule', 'That line is not on the schedule of this water.', le_late( $s, '2026-12-23', 'b5', 'step', '2026-12-22', array( 'key' => Protocol::tick_key( $combo ) ) )['message'] );
check_same( 'neither wrote a row', $n, count( $s->logs ) );
$r = le_phone( $s, '2026-12-23', array( 'act' => 'log_late', 'what' => 'step', 'key' => 'furan-2', 'scope' => 'tank', 'late_tank' => '901', 'tank' => '521', 'water' => $water, 'day' => '2026-12-21' ), 521 );
check_same( 'the same on the phone', array( 'dose', 'furan-2' ), array( le_last( $s )['kind'], le_last( $s )['note'] ) );

/* ---- days, refusals ----------------------------------------------- */

$s = le_week();
$n = count( $s->logs );
$no = static function ( $day, array $more = array(), $what = '' ) use ( $s, $t, $fk ) {
	$r = le_late( $s, $t, 'b5', '' !== $what ? $what : 'med:' . $fk, $day, $more + array( 'amount' => '2', 'unit' => 'g', 'value' => '2.4' ) );
	return $r['ok'] ? 'OK' : $r['message'];
};
check_same( 'a building: 30 days back', array( '2026-11-30', '2026-12-29' ), array( le_block( $s, $t, 'b5' )['late']['min'], le_block( $s, $t, 'b5' )['late']['max'] ) );
check_same( 'the day after the last', 'That day has not come yet.', $no( '2026-12-31' ) );
check_same( 'today is the line\'s own button', 'Pick a day between 11-30-26 and 12-29-26.', $no( $t ) );
check_same( 'one day too far back', 'Pick a day between 11-30-26 and 12-29-26.', $no( '2026-11-29' ) );
check_same( 'no day', 'Pick a day between 11-30-26 and 12-29-26.', $no( '' ) );
check_same( 'no such day', 'Pick a day between 11-30-26 and 12-29-26.', $no( '2026-12-32' ) );
check_same( 'the amount', 'How much? An amount above 0 and at most 9999.', $no( '2026-12-28', array( 'amount' => '0' ) ) );
check_same( 'the unit', 'Which unit? mg, g, ml, tsp, drops or each.', $no( '2026-12-28', array( 'unit' => 'cup' ) ) );
check_same( 'the medication', 'Which medication? Pick one.', $no( '2026-12-28', array(), 'med:nothing' ) );
check_same( 'nothing chosen', 'Which medication? Pick one.', $no( '2026-12-28', array(), 'x' ) );
check_same( 'the reading', 'How much? A reading like 2.4.', $no( '2026-12-28', array( 'value' => '100' ), 'reading' ) );
check_same( 'another water than the page showed', 'The water of 12-28-26 is no longer set up: nothing can be logged in it.', $no( '2026-12-28', array( 'water' => 's7' ) ) );
check_same( 'a building that is not there', 'That building is not in the layout.', $no( '2026-12-28', array( 'building' => '99', 'water' => '' ) ) );
check_same( 'none of these wrote a row', $n, count( $s->logs ) );
check( 'the first day itself is fine', 'OK' === $no( '2026-11-30' ) );
$s->locks['desk-dose'] = true;
check_same( 'a press while another is being saved', 'Another press on a dose is being saved. Look at the line, then press again if it is still open.', $no( '2026-12-28' ) );
unset( $s->locks['desk-dose'] );

// A long quarantine: back to three days before it began.
$long = new Shelf_Store();
$long->clock = '2026-11-10 18:00:00';
group( $long, 521, 'Test Goby', 2, '2026-11-10' );
check_same( 'a quarantine longer than 30 days: three days before it began', '2026-11-07', le_block( $long, $t, 'b5' )['late']['min'] );

// A temporary tank: from the day it was set up; never before; none on that day itself.
$s        = le_week();
$s->clock = '2026-12-20 18:00:00';
$setup    = shelf_temp( $s, 'Drops', 10, '2026-12-20' );
$water    = 's' . (int) $setup;
check_same( 'the day it is set up: no earlier day is offered', array( false, false ), array( isset( le_block( $s, '2026-12-20', $water )['late'] ), isset( le_item( $s, '2026-12-20', $water, 'Dropaway' )['another'] ) ) );
$r = le_late( $s, '2026-12-20', $water, 'med:dropaway', '2026-12-19', array( 'amount' => '1', 'unit' => 'ml' ) );
check_same( 'nor taken', 'This tank was set up today: it has no earlier day.', $r['message'] );
$r = le_late( $s, '2026-12-22', $water, 'med:dropaway', '2026-12-19', array( 'amount' => '1', 'unit' => 'ml' ) );
check_same( 'before it stood there it was other water', 'Pick a day between 12-20-26 and 12-21-26.', $r['message'] );
$r = le_late( $s, '2026-12-22', $water, 'med:dropaway', '2026-12-20', array( 'amount' => '0.01', 'unit' => 'ml' ) );
check_same( 'from its first day on: on its slot, in its setup', array( true, tank_id( $s, 901 ), (int) $setup ), array( $r['ok'], le_last( $s )['tank_id'], le_last( $s )['setup_id'] ) );
$s->close_setup( $setup );
$r = le_late( $s, '2026-12-22', $water, 'med:dropaway', '2026-12-21', array( 'amount' => '1', 'unit' => 'ml' ) );
check_same( 'taken down since', 'Only a temporary tank that is set up is its own water. A rack tank shares its building\'s water.', $r['message'] );

/* ---- the sentence after it ---------------------------------------- */

$room  = static function ( array $moves, array $more = array() ) {
	return array( 'waters' => array( 'b5' => $more + array( 'held' => array(), 'courses' => array() ) ), 'moves' => $moves, 'items' => array() );
};
$plan  = '2026-12-31';
$at    = static function ( $now ) use ( $plan ) {
	return array( 'planned' => $plan, 'now' => $now );
};
$t     = '2026-12-30';
check_same( 'nothing changed: nothing said', '', Log_Edit::outcome( $room( array() ), $room( array() ), 'b5', $t ) );
check_same( 'later', 'The bath moves to 01-08-27.', Log_Edit::outcome( $room( array() ), $room( array( 1 => $at( '2027-01-08' ) ) ), 'b5', $t ) );
check_same( 'earlier, not yet on the plan', 'The bath moves to 01-02-27.', Log_Edit::outcome( $room( array( 1 => $at( '2027-01-08' ) ) ), $room( array( 1 => $at( '2027-01-02' ) ) ), 'b5', $t ) );
check_same( 'groups on different days', 'The baths are now 12-31-26 and 01-02-27.', Log_Edit::outcome( $room( array( 1 => $at( '2027-01-08' ), 2 => $at( '2027-01-08' ) ) ), $room( array( 2 => $at( '2027-01-02' ) ) ), 'b5', $t ) );
$close = array( 'courses' => array( 'x' => array( 'rule' => array( 'gap' => 6 ), 'per_group' => array( array( 'counted' => array( array( 'date' => '2026-12-23' ) ) ) ) ) ) );
check_same( 'a dose too early for the run moves the bath: the reason in front', 'The run does not count it: its doses are 6 days apart or more. The bath moves to 01-08-27.', Log_Edit::outcome( $room( array() ), $room( array( 1 => $at( '2027-01-08' ) ), $close ), 'b5', $t, array( 'x' ), '2026-12-28' ) );
check_same( 'held now', 'These fish read “QT not started” now: the red box asks.', Log_Edit::outcome( $room( array() ), $room( array(), array( 'held' => array( 1 ) ) ), 'b5', $t ) );
check_same( 'held no longer', 'Their QT counts as started.', Log_Edit::outcome( $room( array(), array( 'held' => array( 1 ) ) ), $room( array() ), 'b5', $t ) );
check_same( 'a red line again', 'A red line is open again at the top of To do.', Log_Edit::outcome( $room( array() ), array( 'items' => array( array( 'water' => 'b5' ) ) ) + $room( array() ), 'b5', $t ) );
check_same( 'a temporary tank is never read for missed steps', '', Log_Edit::outcome( $room( array() ), $room( array() ), 's1', $t ) );

/* ---- on the phone ------------------------------------------------- */

$s   = le_week();
$t   = '2026-12-30';
$one = le_item( $s, $t, 'b5', $two, true );
$r   = le_phone( $s, $t, array( 'act' => 'log_late', 'what' => 'line', 'scope' => 'system', 'building' => '5', 'late_tank' => '0', 'water' => 'b5', 'key' => $one['key'], 'day' => '2026-12-29', 'amounts' => array( $fk => '2' ), 'units' => array( $fk => 'g' ) ), 521 );
check_same( 'the same writer, the same words', array( "Logged for 12-29-26: $fname 2 g (entered 12-30-26). The bath is back on 12-31-26.", 'qr' ), array( $r['message'] ?? $r['error'], le_last( $s )['source'] ) );
$setup = shelf_temp( $s, 'Drops', 10, '2026-12-20' );
$s->setups[ $setup ]['created_at'] = '2026-12-20 18:00:00';
$r     = le_phone( $s, $t, array( 'act' => 'log_late', 'what' => 'med:dropaway', 'scope' => 'tank', 'late_tank' => '901', 'tank' => '521', 'water' => 's' . $setup, 'day' => '2026-12-29', 'amount' => '0.01', 'unit' => 'ml' ), 521 );
check_same( 'from a rack tank\'s page into the temporary tank the list names', array( true, tank_id( $s, 901 ) ), array( isset( $r['message'] ), le_last( $s )['tank_id'] ) );
$screen = \FisHotel\Misc\Sections\Clean_Room\Front_Desk::screen_from( $s, 521, $settings, $t );
check_same( 'the Copper screen of a tank knows its building\'s days', array( 'b5', 'system', '2026-12-29' ), array( $screen['tank']['late']['water'], $screen['tank']['late']['scope'], $screen['tank']['late']['max'] ) );
fh_finish();
