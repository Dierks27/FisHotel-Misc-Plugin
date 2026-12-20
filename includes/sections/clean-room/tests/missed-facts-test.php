<?php
/**
 * Missed steps (0.46.39, round 3), the cases worked by hand. Every date
 * below was worked on paper first; the comment over each case shows it.
 *
 * - Only the install day is ever an assumption line: a schedule save, a
 *   building's schedule changed, the day a group was typed in never make
 *   a missing dose count as given or a QT count as started.
 * - An alert is a fact about a group (a run: medication, kind, the due
 *   day missed; the copper start: its QT start) or about a water and a day
 *   (a one-day step): never keyed by where the group stands now.
 * - An answer reads and writes in the water the group stood in on the day
 *   it is about; an answer to the copper start ends the hold by itself.
 *
 * Spa 500 (Building 500, water b5, tanks 511–513) and Spa 600 (b6, tanks
 * 611, 621) run 14 Day CM. A group checked in on 12-01-26 is day 1, so
 * day N = 12-N-26: copper to 2.0 day 1, to 2.4 day 2, the copper test days
 * 2–15, Metronidazole days 2, 4, 6, 8, 10 (5 in a run, every other day; 3
 * apart still holds; the 6th, day 12, a planned extra), the fluke
 * treatment days 8 and 14 (6 days apart, 7 still fine), the bath and move
 * day 16. Installed 11-01-26 unless said; rows typed on 11-20-26 (the fake
 * clock) unless said.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-facts-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Store;

/** The run lines of a read for one medication. */
function run_lines( array $m, $med ) {
	return array_values( array_filter( $m['items'], static function ( $i ) use ( $med ) {
		return 'run' === $i['kind'] && $med === $i['med'];
	} ) );
}

/** The ids of a read. */
function ids( array $m ) {
	return array_column( $m['items'], 'id' );
}

/** The template every Spa runs. */
/**
 * A press that changes no schedule (0.46.39 round 4: recorded in the plan log, as Settings records it): Building
 * 500's template saved with nothing changed, or Building 500's schedule changed to CQ and back on the same day.
 */
function press_unchanged( $s, $what, $day ) {
	global $protocols;
	Missed::note_plans( $s, $day, $protocols );
	if ( 'template' === $what ) {
		$name      = Protocol::template_for( $s->buildings[5], $protocols );
		$r         = \FisHotel\Misc\Sections\Clean_Room\Settings::apply_protocol_op( $protocols, 'save', array( 'template' => $name, 'steps' => $protocols['templates'][ $name ] ) );
		$protocols = \FisHotel\Misc\Sections\Clean_Room\Settings::save_protocols( $r['protocols'] );
	} else {
		$was                         = $s->buildings[5]['schedule'];
		$s->buildings[5]['schedule'] = 'CQ';
		Missed::note_plans( $s, $day, $protocols );
		$s->buildings[5]['schedule'] = $was;
	}
	Missed::note_plans( $s, $day, $protocols );
}

/* ------------------------------------------------------------------ */
echo "1. The owner's runs\n";

// Metro on time: 02, 04, 06, 08, 10 — done on 12-10, never a red line, the finish where it was planned.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 15 ) );
$all = 0;
for ( $n = 2; $n <= 16; $n++ ) {
	$all += m( $s, d( $n ) )['count'];
}
$w = walk( m( $s, d( 16 ) ), 'b5', 'metro', $g );
check( 'metro on time: done (02 04 06 08 10), no red line on any day 12-02 … 12-16, shift 0', 'done' === $w['state'] && '12-02 12-04 12-06 12-08 12-10' === counted( $w ) && 0 === $all && 0 === m( $s, d( 16 ) )['shift'][ $g ] );

// 3 apart: 02, 04, then 07 (06 missed). 12-07 morning: dose 3 was due 12-06, 12-07 is the last day it holds — red;
// the doses after it move one day: 07, 09, 11 → the bath 12-16 + 1 = 12-17.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 6 ), array( 'metro@' . d( 6 ) ) );
$m = m( $s, d( 7 ) );
check_same( '3 apart: on 12-07 one red line, its day and the moved bath', array( 'Building 500 · Metronidazole dose 3 of 5 was due 12-06-26 and is not logged. Today is the last day this run holds; the doses after it move one day later. The bath moves to 12-17-26.' ), texts( $m ) );
metro( $s, 5, d( 7 ) );
cu_read( $s, 5, d( 7 ) );
$w = walk( m( $s, d( 8 ) ), 'b5', 'metro', $g );
check( '…given 12-07: counted 02 04 07 (late), next 12-09, shift 1, no line', '12-02 12-04 12-07' === counted( $w ) && d( 9 ) === $w['next_due'] && 1 === $w['shift'] && 0 === m( $s, d( 8 ) )['count'], json_encode( $w ) );

// 4 apart: 02, 04, nothing on 06 or 07. 12-08: broken; a new run from the next dose: 08 … 16 against the planned
// 5th on 12-10 → shift 6, the bath 12-22. Given 12-08: run 2.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
$m = m( $s, d( 8 ) );
check_same( '4 apart: on 12-08 one broken line', array( 'Building 500 · Metronidazole: no dose since 12-04-26 — the run is broken. The next dose starts a new run: it and 4 more, every other day. The bath moves to 12-22-26.' ), texts( $m ) );
metro( $s, 5, d( 8 ) );
$w = walk( m( $s, d( 9 ) ), 'b5', 'metro', $g );
check( '…given 12-08: run 2 from 12-08, next 12-10, shift 6', 2 === $w['run_no'] && d( 10 ) === $w['next_due'] && 6 === $w['shift'], json_encode( $w ) );

// The fluke treatment: first 12-08. Second on 12-14 (day 6): done, nothing said.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 15 ) );
check( 'fluke 08 and 14 (6 days): done, no line on 12-15', 'done' === walk( m( $s, d( 15 ) ), 'b5', $fk, $g )['state'] && 0 === m( $s, d( 15 ) )['count'] );
// Second on 12-15 (day 7): 12-15 is the last day that still counts — no red line, the grey words; given, done; the
// bath one day later (15 against the planned 14 → 12-17).
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 14 ), array( 'fluke@' . d( 14 ) ) );
$m = m( $s, d( 15 ) );
check( 'fluke second on day 7 (12-15): no red line, the block says the last day that still counts', 0 === $m['count'] && says( $m, $g, $fk, 'Dose 2 of 2: today is day 7, the last day that still counts.' ), json_encode( texts( $m ) ) );
fluke( $s, 5, d( 15 ) );
$m = m( $s, d( 16 ) );
check( '…given 12-15: done, shift 1', 'done' === walk( $m, 'b5', $fk, $g )['state'] && 1 === $m['shift'][ $g ] );
// Nothing by day 9 (12-17): 12-16 the run is broken (12-15 was its last day): one red line; the next dose is a new
// first, the second 6 to 7 days after it. Given 12-17 → the second due 12-23 (by 12-24).
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 16 ), array( 'fluke@' . d( 14 ) ) );
$fl = run_lines( m( $s, d( 16 ) ), $fk );
check( 'fluke nothing by 12-16: one red line "was due by 12-15-26 (7 days after 12-08-26)"', 1 === count( $fl ) && false !== strpos( $fl[0]['text'], 'dose 2 was due by 12-15-26 (7 days after 12-08-26). The next dose counts as a new first dose' ), json_encode( texts( m( $s, d( 16 ) ) ) ) );
fluke( $s, 5, d( 17 ) );
$w = walk( m( $s, d( 18 ) ), 'b5', $fk, $g );
check( '…given 12-17 (day 9): a new first dose, the second due 12-23', 2 === $w['run_no'] && d( 23 ) === $w['next_due'], json_encode( $w ) );

// A held group answered each way. No copper on 12-01 (its QT start): held from 12-02. Answered on 12-03:
// - "Copper went in today": QT 12-03; 12-04 not held.
// - "Copper went in on 12-02", 30 ml: written in Spa 500 on 12-02, QT 12-02; 12-04 not held.
// - "It went in on 12-01 — log it now", 30 ml: written in Spa 500 on 12-01, QT stays 12-01; 12-04 not held.
// - "The water already had copper" (2.40 on 11-30): QT stays 12-01; 12-04 not held.
// - "QT starts later, on 12-05": waits until 12-05; 12-05 nothing logged → held again on 12-06 (that is what it says).
foreach ( array(
	'qt_today' => array( array(), d( 3 ) ),
	'qt_on'    => array( array( 'date' => d( 2 ), 'amount' => '30', 'unit' => 'ml' ), d( 2 ) ),
	'logcu'    => array( array( 'amount' => '30', 'unit' => 'ml' ), d( 1 ) ),
	'hadcu'    => array( array(), d( 1 ) ),
) as $verb => $how ) {
	$s = fresh();
	cu_read( $s, 5, '2026-11-30', 2.4 );
	$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	$r = answer( $s, d( 3 ), item_of( m( $s, d( 3 ) ), 'copper_start' ), $verb, $how[0] );
	check( 'held, answered "' . $verb . '" on 12-03: QT start ' . $how[1] . ', not held on 12-04', isset( $r['message'] ) && $how[1] === $s->stay( $g, d( 4 ), $settings )['qt_start_date'] && array() === m( $s, d( 4 ) )['held'], json_encode( array( $r, texts( m( $s, d( 4 ) ) ) ) ) );
}
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$r = answer( $s, d( 3 ), item_of( m( $s, d( 3 ) ), 'copper_start' ), 'qt_later', array( 'date' => d( 5 ) ) );
check( 'answered "QT starts later, on 12-05": waits on 12-04, held again on 12-06 with nothing logged on 12-05', isset( $r['message'] ) && array() === m( $s, d( 4 ) )['held'] && 0 === m( $s, d( 4 ) )['count'] && array( $g ) === m( $s, d( 6 ) )['held'] );

/* ------------------------------------------------------------------ */
echo "2. The install day is the only assumption line\n";

// (a) Installed 12-06, no Metronidazole ever logged before it: the plan doses whose window closed before 12-06 count
// as given — 02 (held to 03), 04 (held to 05); dose 3 is due on 12-06 itself. Nothing red; the run on its days.
$s = fresh( array( 'since' => d( 6 ) ) );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 5 ), array( 'metro@' . d( 2 ), 'metro@' . d( 4 ) ) );
$m = m( $s, d( 6 ) );
$w = walk( $m, 'b5', 'metro', $g );
check( '(a) installed 12-06, no dose before: 02a 04a, dose 3 due today, no red line, shift 0', '12-02a 12-04a' === counted( $w ) && 'due' === $w['state'] && 0 === $m['count'] && 0 === $m['shift'][ $g ], json_encode( array( $w, texts( $m ) ) ) );
// (b) Installed 12-06, 12-02 logged and 12-04 not: the log is the record, nothing is assumed — 12-04 was due, held to
// 12-05: broken on 12-06, said in red (a run's line is never fenced by the install day). A new run from 12-06:
// 06 … 14 against the planned 12-10 → shift 4, the bath 12-20.
$s = fresh( array( 'since' => d( 6 ) ) );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 5 ), array( 'metro@' . d( 4 ) ) );
$m = m( $s, d( 6 ) );
$w = walk( $m, 'b5', 'metro', $g );
check_same( '(b) installed 12-06, 12-02 logged and 12-04 not: broken, one red line', array( 'Building 500 · Metronidazole: no dose since 12-02-26 — the run is broken. The next dose starts a new run: it and 4 more, every other day. The bath moves to 12-20-26.' ), texts( $m ) );
check( '…nothing assumed: counted 02 only, shift 4', '12-02' === counted( $w ) && 4 === $m['shift'][ $g ], json_encode( $w ) );

// A group typed in three days late (Received and QT start 12-01, typed on 12-04 with its copper of 12-01). Its
// Metronidazole dose 1 (due 12-02, held to 12-03) was never given: on 12-04 the run is broken and said in red with
// "log it now", which writes in Spa 500 on 12-02 (where it stood that day). The one-day steps of 12-02 and 12-03 are
// not listed (it was typed on 12-04).
$s        = fresh();
$s->clock = d( 4 ) . ' 08:00:00';
$g        = group( $s, 511, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 5, d( 1 ) );
$m  = m( $s, d( 4 ) );
$ml = run_lines( $m, 'metro' );
check( 'typed in on 12-04, three days late: one red Metronidazole line (dose 1 due 12-02), "log it now" offered; no step of 12-02 or 12-03', 1 === $m['count'] && 1 === count( $ml ) && d( 2 ) === $ml[0]['due'] && in_array( 'done', verbs( $ml[0], d( 4 ) ), true ), json_encode( texts( $m ) ) );
$n = count( $s->logs );
$r = answer( $s, d( 4 ), $ml[0], 'done', array( 'amount' => '5.1', 'unit' => 'g' ) );
$new = array_slice( array_values( $s->logs ), $n );
check( '…"It was done on 12-02 — log it now": one dose in Spa 500 on 12-02; the run counts it, dose 2 due today', isset( $r['message'] ) && 1 === count( $new ) && 5 === (int) $new[0]['building_id'] && 0 === strpos( $new[0]['logged_at'], d( 2 ) ) && 'due' === walk( m( $s, d( 4 ) ), 'b5', 'metro', $g )['state'] && 0 === m( $s, d( 4 ) )['count'], json_encode( array( $r, $new ) ) );

/* ------------------------------------------------------------------ */
echo "3. Presses that change nothing, and a schedule that really changed\n";

// The 4-apart run above (broken on 12-08, shift 6). The template saved with nothing changed, Building 500's schedule
// changed and changed back, on 12-08: walk, shift, finish, the block's words and the red line all stay.
foreach ( array( 'template', 'schedule' ) as $label ) {
	$s      = fresh();
	$g      = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
	$before = m( $s, d( 8 ) );
	press_unchanged( $s, $label, d( 8 ) );
	$after = m( $s, d( 8 ) );
	check_same( 'broken run, ' . $label . ' saved unchanged on 12-08: nothing changes', array( plan_facts( $before ), ids( $before ) ), array( plan_facts( $after ), ids( $after ) ) );
}
// A held group (no copper on 12-01): the same two presses on 12-05: still held, one line, on 12-05 and 12-06.
foreach ( array( 'template', 'schedule' ) as $label ) {
	$s = fresh();
	$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	press_unchanged( $s, $label, d( 5 ) );
	check( 'held group, ' . $label . ' saved unchanged on 12-05: held and listed on 12-05 and 12-06', array( $g ) === m( $s, d( 5 ) )['held'] && array( $g ) === m( $s, d( 6 ) )['held'] && 1 === m( $s, d( 6 ) )['count'] );
}

// A schedule that really changed: Building 500 is given "Early M" on 12-04 — 14 Day CM with Metronidazole from day 1
// (days 1, 3, 5, 7, 9, 11). The group came in on 12-03 (day 1 = 12-03), copper logged; no metro. Under the old plan
// its dose 1 was due 12-04 (today). Round 4 (a schedule change never asks for a step on a day already gone; the day
// of the change is the new schedule's): Early M's day 1 (12-03) was a day of the old schedule, which asked nothing
// of Metronidazole that day; the run begins on Early M's first Metronidazole day on or after 12-04 — its day 3,
// 12-05. Nothing is red on 12-04; five doses 05, 07, 09, 11, 13 against the planned fifth on day 9 (12-11): the bath
// (day 16, 12-18) moves 2 days, to 12-20.
$s     = fresh();
$early = array();
foreach ( $protocols['templates']['14 Day CM'] as $step ) {
	if ( 'Metronidazole' === $step['label'] ) {
		$step['day']   = 1;
		$step['until'] = 11;
	}
	$early[] = $step;
}
$protocols_early                         = $protocols;
$protocols_early['templates']['Early M'] = $early;
$g                                       = group( $s, 511, 'Test Goby', 3, d( 3 ) );
cu_dose( $s, 5, d( 3 ) );
$before = Missed::for_request( $s, d( 4 ), $settings, $protocols );
$s->buildings[5]['schedule'] = 'Early M';
$m  = Missed::for_request( $s, d( 4 ), $settings, $protocols_early );
$ml = run_lines( $m, 'metro' );
$w  = walk( $m, 'b5', 'metro', $g );
check( 'the old plan: dose 1 due today (12-04), nothing red', 0 === count( run_lines( $before, 'metro' ) ) && 'due' === walk( $before, 'b5', 'metro', $g )['state'] );
check( 'the new plan from 12-04: nothing red, dose 1 due 12-05 (its day 3), the bath moves to 12-20', 0 === count( $ml ) && 'upcoming' === $w['state'] && d( 5 ) === $w['next_due'] && 2 === (int) $m['shift'][ $g ] && d( 20 ) === $m['moves'][ $g ]['now'], json_encode( array( texts( $m ), $w['state'], $w['next_due'], $m['shift'], $m['moves'] ) ) );

/* ------------------------------------------------------------------ */
echo "4. The copper start\n";

// Held from 12-01 in 611 (Spa 600), with a reading of 2.40 in Spa 600 on 11-30. Moved to 621 on 12-02, to 611 on
// 12-03 (one building: one water). Answered on 12-04 "the water already had copper"; moved to 621 on 12-05. Never held
// again: 12-04 after the answer, 12-05, 12-06. QT start stays 12-01. (Round 6: the same moves through Spa 500 — 511 on
// 12-02, 621 on 12-03, 512 on 12-05 — make it a group moved between Spa buildings: not judged, never held, listed,
// as 0.46.38.)
$s = fresh();
cu_read( $s, 6, '2026-11-30', 2.4 );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 621, d( 2 ) );
move( $s, $g, 621, 611, d( 3 ) );
$it = item_of( m( $s, d( 4 ) ), 'copper_start' );
$r  = null !== $it ? answer( $s, d( 4 ), $it, 'hadcu' ) : array();
move( $s, $g, 611, 621, d( 5 ) );
check( 'moved twice, "the water already had copper" on 12-04, moved again on 12-05: never held again', isset( $r['message'] ) && array() === m( $s, d( 4 ) )['held'] && array() === m( $s, d( 5 ) )['held'] && array() === m( $s, d( 6 ) )['held'] && d( 1 ) === $s->stay( $g, d( 6 ), $settings )['qt_start_date'], json_encode( array( $r, texts( m( $s, d( 6 ) ) ) ) ) );
$s = fresh();
cu_read( $s, 6, '2026-11-30', 2.4 );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 511, d( 2 ) );
move( $s, $g, 511, 621, d( 3 ) );
check_same( '…through Spa 500 instead: not judged, listed, as 0.46.38 on 12-02 … 12-04', '', apart_on( $s, $g, array( d( 2 ), d( 3 ), d( 4 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-02-26' ) );

// "QT starts today" on 12-03 with no copper logged: the answer says to log it; 12-04 the group is not held, and the
// day-1 copper step of 12-03 (Copper Power to 2.0) is listed like any step missed.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$r = answer( $s, d( 3 ), item_of( m( $s, d( 3 ) ), 'copper_start' ), 'qt_today' );
check( '"QT starts today" with no copper: the answer says to log today\'s copper', false !== strpos( (string) ( $r['message'] ?? '' ), 'Log today\'s copper on the To do list.' ), json_encode( $r ) );
$m = m( $s, d( 4 ) );
check_same( '…12-04: not held; the copper of 12-03 is one red line', array( array(), array( 'Building 500 · Copper Power to 2.0 was due 12-03-26 and is not logged. Copper does not move the schedule: dose it back up.' ) ), array( $m['held'], texts( $m ) ) );

// Held 20 days (QT start 12-01, no copper ever); on 12-21 "it went in on 12-01 — log it now", 30 ml. The answer
// says how long ago and that the medication doses since then are not logged. Listed after it: the two runs (metro
// dose 1 due 12-02, the fluke's first due 12-08 — both broken), nothing of the days it was held — only the copper
// test of 12-21 itself, the answer day (the bath waits for the runs: 12-02 … a new run from 12-22 ends 12-30 → shift
// 20, so the copper test runs on past day 15).
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$m = m( $s, d( 21 ) );
check( 'held 20 days: one line "(20 days)"', array( $g ) === $m['held'] && 1 === $m['count'] && false !== strpos( $m['items'][0]['text'], '(20 days)' ), json_encode( texts( $m ) ) );
$r = answer( $s, d( 21 ), $m['items'][0], 'logcu', array( 'amount' => '30', 'unit' => 'ml' ) );
check_same( '…"log it now" on 12-21: its words', 'Logged for 12-01-26: Copper Power 30 ml. QT start stays 12-01-26. Their QT start 12-01-26 is 20 days ago. The medication doses since then are not logged: 2 red lines say which.', $r['message'] ?? $r );
$m = m( $s, d( 22 ) );
check( '…12-22: not held; one red line per medication and the copper test of the answer day, nothing of the held days', array() === $m['held'] && 3 === $m['count'] && 1 === count( run_lines( $m, 'metro' ) ) && 1 === count( run_lines( $m, $fk ) ) && 'Building 500 · No copper reading on 12-21-26.' === $m['items'][2]['text'], json_encode( texts( $m ) ) );

// Two groups held from 12-01: Goby in Spa 600, Blenny in Spa 500: two lines, each answered on its own. (Round 6: a
// group held in Spa 600 and moved to Spa 500 is not judged — see the invariants test, A4.)
$s  = fresh();
$g1 = group( $s, 611, 'Test Goby', 3, d( 1 ) );
$g2 = group( $s, 511, 'Test Blenny', 3, d( 1 ) );
$m  = m( $s, d( 4 ) );
check_same( 'two held from one day in two buildings: two lines, two ids', array( 'b5|copper start|2026-12-01|' . $g2, 'b6|copper start|2026-12-01|' . $g1 ), ids( $m ) );
$r = answer( $s, d( 4 ), $m['items'][1], 'qt_today' );
check( '…the line of 611 answered alone: 611 not held, 511 still held and listed', isset( $r['message'] ) && array( $g2 ) === m( $s, d( 4 ) )['held'] && array( 'b5|copper start|2026-12-01|' . $g2 ) === ids( m( $s, d( 4 ) ) ) );

// The temporary tank 901 (set up 12-01 for quarantine on 14 Day CM, its copper logged that day). A group held in Spa
// 600 (QT start 12-01, no copper there) is moved into it on 12-03. Round 5 (S3): from the first read after the move it
// is not judged — its hold and its line go (the one way a line goes unanswered), it is on the Not checked list.
$s = fresh();
\FisHotel\Misc\Sections\Clean_Room\Front_Desk::perform( 'setup', array( 'store' => $s, 'settings' => $settings, 'today' => d( 1 ), 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => '14 Day CM', 'start_date' => d( 1 ) ) );
$tank = $s->tank_by_number( 901 );
$s->log_tank( (int) $tank['id'], array( 'kind' => 'dose', 'value' => 1.4, 'note' => Protocol::dose_text( 'copper', 1.4, 'ml' ), 'logged_at' => Store::site_noon_utc( d( 1 ) ) ) );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
check( 'held in Spa 600 on 12-02', array( $g ) === m( $s, d( 2 ) )['held'] );
move( $s, $g, 611, 901, d( 3 ) );
$m = m( $s, d( 4 ) );
check( '…moved into the temporary tank on 12-03: on 12-04 not held, no line, on the Not checked list', array() === $m['held'] && 0 === $m['count'] && array( $g ) === array_map( 'intval', array_column( $m['not_checked'], 'id' ) ), json_encode( texts( $m ) ) );
// A group in the tank from its first day, no copper on it, moved to 511 on 12-03: never judged (it was in a tank),
// never held, before or after the move.
$s = fresh();
\FisHotel\Misc\Sections\Clean_Room\Front_Desk::perform( 'setup', array( 'store' => $s, 'settings' => $settings, 'today' => d( 1 ), 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => '14 Day CM', 'start_date' => d( 1 ) ) );
$g = group( $s, 901, 'Test Goby', 3, d( 1 ) );
$m2 = m( $s, d( 2 ) );
move( $s, $g, 901, 511, d( 3 ) );
check( 'a group of the tank from its first day, no copper: no line, not held on 12-02, 12-03, 12-04 (moved to Spa 500 on 12-03)', null === item_of( $m2, 'copper_start' ) && array() === $m2['held'] && array() === m( $s, d( 3 ) )['held'] && array() === m( $s, d( 4 ) )['held'] && 0 === m( $s, d( 4 ) )['count'], json_encode( texts( m( $s, d( 4 ) ) ) ) );

// A QT start older than the log is read (400 days): started, judged for nothing.
$s        = fresh();
$s->clock = '2025-10-01 18:00:00';
$g        = group( $s, 511, 'Test Goby', 3, '2025-10-01' );
$m        = m( $s, d( 10 ) );
check( 'QT start 10-01-25, 435 days ago, no rows: not held, nothing listed', array() === $m['held'] && 0 === $m['count'], json_encode( texts( $m ) ) );

// A held group past its Clean Room day: the Board and Today say "QT not started", never "Clean Room move was due".
$s    = fresh();
$g    = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$room = $s->room( d( 20 ), $settings, $protocols );
$card = null;
foreach ( $room['tanks'] as $tank ) {
	foreach ( (array) $tank['occupants'] as $stay ) {
		$card = (int) $stay['id'] === $g ? $stay : $card;
	}
}
$heads = array_column( Past_Due::of( (array) $card ), 'head' );
check( 'held on 12-20 (its Clean Room day 12-16 passed): no "Clean Room move was due" reason; the card is held', ! empty( $card['qt_held'] ) && ! in_array( 'Clean Room move was due 12-16-26 — still in the Spa', $heads, true ), json_encode( $heads ) );
$fish = Past_Due::annotate_from_store( $s, array( $s->stay( $g, d( 20 ), $settings ) ), d( 20 ) );
check( '…the Fish groups tab too', ! empty( $fish[0]['qt_held'] ) && ! in_array( 'finish', array_column( Past_Due::of( $fish[0] ), 'case' ), true ), json_encode( Past_Due::of( $fish[0] ) ) );

/* ------------------------------------------------------------------ */
echo "5. Groups and lines\n";

// Group A (511) broken since 12-04 (dose 1 due 12-02), answered "Not done" on 12-04. Group B in 611 from 12-05 (a
// group in 512 then would have come into Building 500's running quarantine: not judged, ROUND-5 B1) never gets
// Metronidazole: 12-07 its dose 1 (due 12-06) on its last day, 12-08 broken — each listed for B.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 4 ), array(), false );
$r = answer( $s, d( 4 ), run_lines( m( $s, d( 4 ) ), 'metro' )[0], 'skip', array( 'reason' => 'out of stock' ) );
$b = group( $s, 611, 'Test Blenny', 2, d( 5 ) );
cu_dose( $s, 6, d( 5 ) );
cu_dose( $s, 6, d( 6 ) );
perfect( $s, 5, d( 1 ), d( 5 ), d( 7 ), array(), false );
check( 'A answered; B\'s last day 12-07 and its broken run 12-08 each one line for B', isset( $r['message'] ) && array( array( $b ) ) === array_column( run_lines( m( $s, d( 7 ) ), 'metro' ), 'groups' ) && array( array( $b ) ) === array_column( run_lines( m( $s, d( 8 ) ), 'metro' ), 'groups' ), json_encode( array( texts( m( $s, d( 7 ) ) ), texts( m( $s, d( 8 ) ) ) ) ) );
// The broken line's answer names the dose that was missed: for 4 apart above it is dose 3, never "dose 1".
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
$r = answer( $s, d( 8 ), run_lines( m( $s, d( 8 ) ), 'metro' )[0], 'skip', array( 'reason' => 'out of stock' ) );
check_same( '"Not done" on the broken line (dose 3 due 12-06): its words name dose 3', 'Answered: Metronidazole dose 3 of 12-06-26 — not done: out of stock.', $r['message'] ?? $r );
// The last dose of the run late: no doses after it, so none "move one day later". Metro 02 … 08, 10 missed:
// 12-11 its last day; the run's 5th → 12-11, the bath 12-17.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 10 ), array( 'metro@' . d( 10 ) ) );
check_same( 'dose 5 of 5 late: no "doses after it" in its words', array( 'Building 500 · Metronidazole dose 5 of 5 was due 12-10-26 and is not logged. Today is the last day this run holds. The bath moves to 12-17-26.' ), texts( m( $s, d( 11 ) ) ) );
// A copper step with a reading at its level logged that day is not "not logged": Copper Power to 2.4 (12-02) not
// dosed, the reading of 12-02 is 2.45.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 2 ), array( 'cudose@' . d( 2 ), 'cu@' . d( 2 ) ) );
cu_read( $s, 5, d( 2 ), 2.45 );
check( 'Copper Power to 2.4 not dosed on 12-02, 2.45 read that day: nothing listed on 12-03', 0 === m( $s, d( 3 ) )['count'], json_encode( texts( m( $s, d( 3 ) ) ) ) );

// A copper test missed in Spa 600 on 12-05; the group moved to 621 (the same building) on 12-06 morning: the line
// stays; "log it now" writes the reading in Spa 600 on 12-05. (Round 6: moved to Spa 500 instead, the group is not
// judged — the line named only it and goes; listed "moved", as 0.46.38.)
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
perfect( $s, 6, d( 1 ), d( 1 ), d( 5 ), array( 'cu@' . d( 5 ) ) );
move( $s, $g, 611, 621, d( 6 ) );
perfect( $s, 6, d( 1 ), d( 6 ), d( 7 ) );
$m = m( $s, d( 8 ) );
check_same( 'copper test of 12-05 in Spa 600, moved to 621 on 12-06: listed on 12-08', array( 'Building 600 · No copper reading on 12-05-26.' ), texts( $m ) );
$n = count( $s->logs );
$r = answer( $s, d( 8 ), $m['items'][0], 'done', array( 'value' => '2.4' ) );
$new = array_slice( array_values( $s->logs ), $n );
check( '…"log it now" 2.40: written in Spa 600 on 12-05; the line ends', isset( $r['message'] ) && 1 === count( $new ) && 6 === (int) $new[0]['building_id'] && 0 === strpos( $new[0]['logged_at'], d( 5 ) ) && 0 === m( $s, d( 8 ) )['count'], json_encode( array( $r, $new ) ) );
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
perfect( $s, 6, d( 1 ), d( 1 ), d( 5 ), array( 'cu@' . d( 5 ) ) );
move( $s, $g, 611, 511, d( 6 ) );
perfect( $s, 5, d( 1 ), d( 6 ), d( 7 ) );
check_same( '…moved to Spa 500 on 12-06 instead: not judged, listed, as 0.46.38 on 12-08', '', apart_on( $s, $g, array( d( 8 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-06-26' ) );

// Done is done: Building 600 runs "Short M" — 14 Day CM with three Metronidazole doses (days 2, 4, 6: a run of 3).
// The group finished it there (02, 04, 06), had its fluke 08 and 14, and on its bath day (12-16) was moved into
// Spa 500 (14 Day CM: a run of 5). Round 5: finished, nothing listed. Round 6: it stood in two Spa buildings from its
// QT start (on its bath day) — not judged: nothing listed, no walk, no shift, as 0.46.38; listed on 12-16 (0.46.38's
// own move day there), not after.
$s     = fresh();
$short = array();
foreach ( $protocols['templates']['14 Day CM'] as $step ) {
	if ( 'Metronidazole' === $step['label'] ) {
		$step['until'] = 6;
	}
	$short[] = $step;
}
$protocols_short                         = $protocols;
$protocols_short['templates']['Short M'] = $short;
$s->buildings[6]['schedule']             = 'Short M';
$g                                       = group( $s, 611, 'Test Goby', 3, d( 1 ) );
perfect( $s, 6, d( 1 ), d( 1 ), d( 15 ), array( 'metro@' . d( 8 ), 'metro@' . d( 10 ), 'metro@' . d( 12 ) ) );
move( $s, $g, 611, 511, d( 16 ) );
$protocols_keep = $protocols;
$protocols      = $protocols_short;
foreach ( array( 16, 17, 20 ) as $n ) {
	check_same( 'finished in Spa 600 (Short M), moved into Spa 500 on 12-16: on ' . d( $n ) . ' not judged, nothing listed, as 0.46.38', '', apart_on( $s, $g, array( d( $n ) ), 16 === $n ? 'Test Goby · moved from Building 600 to Building 500 on 12-16-26' : null ) );
}
$protocols = $protocols_keep;

fh_finish();
