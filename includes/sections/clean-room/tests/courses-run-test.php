<?php
/**
 * Medication runs (0.46.39, Courses): the rules, the plan a schedule
 * gives, and the walk through the doses that really went in. Every date
 * below was worked out by hand first; the comment above each case shows
 * the working.
 *
 * Unless said otherwise: QT start 12-01-26 (day 1), so day N = 12-N-26.
 * 14 Day CM: Metronidazole days 2, 4, 6, 8, 10, 12 (six — a run is 5, the
 * 6th is the planned extra), the fluke treatment ("… 1" day 8, "… 2" day 14),
 * the bath and move day 16 (12-16-26).
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/courses-run-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Protocol;

$templates = Protocol::templates();
$metro     = Courses::rule( 'metro' );
$fk        = Courses::fluke_key(); // The fluke treatment's medication key.
$fluke     = Courses::rule( $fk );
$cm_metro  = Courses::plan( $templates['14 Day CM'], 'metro', 'spa', $metro );
$cm_fluke  = Courses::plan( $templates['14 Day CM'], $fk, 'spa', $fluke );

function d( $day ) {
	return sprintf( '2026-12-%02d', $day );
}

function ds( array $days ) {
	return array_map( 'd', $days );
}

function counted_dates( array $run ) {
	return array_column( $run['counted'], 'date' );
}

function extras( array $run ) {
	$out = array();
	foreach ( $run['extras'] as $extra ) {
		$out[] = $extra['date'] . ' ' . $extra['kind'] . ( $extra['given'] ? ' given' : '' );
	}
	return $out;
}

function metro_run( array $doses, $today, $fence = '2026-11-01', $join = '', $finish = '', $start = '2026-12-01' ) {
	global $metro, $cm_metro;
	return Courses::run( $metro, $cm_metro, $start, ds( $doses ), d( $today ), $fence, $join, $finish );
}

function fluke_run( array $doses, $today, $start = '2026-12-01', $finish = '' ) {
	global $fluke, $cm_fluke;
	return Courses::run( $fluke, $cm_fluke, $start, ds( $doses ), d( $today ), '2026-11-01', '', $finish );
}

/* ------------------------------------------------------------------ */
echo "1. The rules: seeded in code, switched off or changed in the option\n";

check_same( 'metro: 2 days apart, 3 still holds, 5 in a run, late is red, one extra offered', array( 'gap' => 2, 'slack' => 3, 'run' => 5, 'late_red' => true, 'extra' => true ), $metro );
check_same( 'the fluke treatment: 6 days apart, 7 still fine (not red), 2 in a run, no extra', array( 'gap' => 6, 'slack' => 7, 'run' => 2, 'late_red' => false, 'extra' => false ), $fluke );
check( 'its key is found from the seed list (rate 9.5 mg per gallon); both seeded keys listed', '' !== $fk && 'metro' !== $fk && array( 'metro', $fk ) === Courses::seeded_keys() && null === Courses::rule( 'fluke' ) );
check( 'any other medication has no run', null === Courses::rule( 'formalin' ) && null === Courses::rule( 'copper' ) );
check( '"off" in the option switches a run off', null === Courses::rule( 'metro', array( 'rules' => array( 'metro' => 'off' ) ) ) );
$changed = Courses::rule( 'metro', array( 'rules' => array( 'metro' => array( 'run' => 6 ) ) ) );
check( 'a stored rule changes only what it holds', 6 === $changed['run'] && 2 === $changed['gap'] && 3 === $changed['slack'] && true === $changed['extra'], json_encode( $changed ) );
check( 'a stored rule with no run (0) is no run', null === Courses::rule( 'metro', array( 'rules' => array( 'metro' => array( 'run' => 0 ) ) ) ) );
$other = Courses::rule( 'formalin', array( 'rules' => array( 'formalin' => array( 'gap' => 1, 'slack' => 1, 'run' => 3 ) ) ) );
check( 'a rule typed for another medication is used', 1 === $other['gap'] && 1 === $other['slack'] && 3 === $other['run'], json_encode( $other ) );
check( 'the two owner answers are constants: extras lapse quietly, shared doses count', true === Courses::EXTRAS_OPTIONAL && true === Courses::SHARED_DOSES_COUNT );

/* ------------------------------------------------------------------ */
echo "2. The plan a schedule gives\n";

// 14 Day CM metro: day 2 every 2 until 12 = 2, 4, 6, 8, 10, 12. Six; a run is 5 → 1 planned extra. All 2 apart → fits.
check_same( '14 Day CM metro: six days, 5 needed, the 6th a planned extra', array( 'key' => 'metro', 'days' => array( 2, 4, 6, 8, 10, 12 ), 'labels' => array_fill( 0, 6, 'Metronidazole' ), 'needed' => 5, 'planned_extras' => 1, 'fits' => true ), $cm_metro );
// 14 Day CM fluke doses: days 8 and 14 (its steps 6 and 7), 6 apart → fits; 2 needed, no extra.
check_same( '14 Day CM fluke doses: days 8 and 14, labels of each, fits', array( 'key' => $fk, 'days' => array( 8, 14 ), 'labels' => array( $templates['14 Day CM'][5]['label'], $templates['14 Day CM'][6]['label'] ), 'needed' => 2, 'planned_extras' => 0, 'fits' => true ), $cm_fluke );
// 14 Day CF fluke doses: days 7, 12, 14 → 5 and 2 apart: not a run there (its own days are followed).
$cf = Courses::plan( $templates['14 Day CF'], $fk, 'spa', $fluke );
check( '14 Day CF fluke doses (5 and 2 days apart) do not fit the rule: not a run', array( 7, 12, 14 ) === $cf['days'] && false === $cf['fits'], json_encode( $cf ) );
check( 'a schedule with no dose of it: no plan', null === Courses::plan( $templates['14 Day CF'], 'metro', 'spa', $metro ) );
// Trifecta names metro only inside a combo ("Metronidazole + Kanamycin + Furan-2"): not a plain dose.
check( 'a combo naming it is not a plain dose of it', null === Courses::plan( $templates['Trifecta'], 'metro', 'spa', $metro ) );
// Metro is a 'spa' step: in the Clean Room it is not on the plan.
check( 'a step for the Spa only is not on a Clean Room plan', null === Courses::plan( $templates['14 Day CM'], 'metro', 'clean', $metro ) );

/* ------------------------------------------------------------------ */
echo "3. Metronidazole on time\n";

// 02, 04, 06, 08, 10: five in a row, each 2 apart → done 12-10. Planned 5th = day 10 = 12-10 → shift 0.
// The 6th (planned extra) = 12-10 + 2 = 12-12.
$r = metro_run( array( 2, 4, 6, 8, 10 ), 10 );
check( 'on time: done on 12-10, shift 0', 'done' === $r['state'] && d( 10 ) === $r['last'] && 0 === $r['shift'] && 5 === $r['n'] && 1 === $r['run_no'], json_encode( $r ) );
check_same( '…the planned extra (6th) on 12-12', array( d( 12 ) . ' planned' ), extras( $r ) );
check( '…nothing late, nothing broken', array() === $r['late'] && array() === $r['breaks'] );
// The 6th given on 12-12: the extra is given; the run is unchanged.
$r = metro_run( array( 2, 4, 6, 8, 10, 12 ), 12 );
check_same( 'the planned extra given on 12-12', array( d( 12 ) . ' planned given' ), extras( $r ) );
check( '…the run is still done on 12-10, shift 0', 'done' === $r['state'] && d( 10 ) === $r['last'] && 0 === $r['shift'] );
// Not given, 12-13: it lapses quietly — still listed as not given, the run stays done.
$r = metro_run( array( 2, 4, 6, 8, 10 ), 13 );
check( 'the planned extra not given: the run stays done, the extra not given', 'done' === $r['state'] && array( d( 12 ) . ' planned' ) === extras( $r ) );

// Dose 3 due on 12-06: on 12-06 with 02 and 04 logged → due, n 3; 12-06 + 1 = 12-07 still holds.
// Projected 5th: 12-06 + (5 − 3) × 2 = 12-10 → shift 0.
$r = metro_run( array( 2, 4 ), 6 );
check( 'the due day itself: due, dose 3, holds to 12-07, shift 0', 'due' === $r['state'] && 3 === $r['n'] && d( 6 ) === $r['next_due'] && d( 7 ) === $r['last_ok'] && d( 10 ) === $r['projected_last'] && 0 === $r['shift'], json_encode( $r ) );
// On 12-05: upcoming.
$r = metro_run( array( 2, 4 ), 5 );
check( 'the day before: upcoming', 'upcoming' === $r['state'] && 3 === $r['n'] && 0 === $r['shift'] );

/* ------------------------------------------------------------------ */
echo "4. One day late, two days late, late twice, a restart then late again\n";

// 02, 04, nothing on 06, today 07: the last day this run holds (04 + 3). Projected 5th = 07 + 2 × 2 = 11 → shift 1.
$r = metro_run( array( 2, 4 ), 7 );
check( 'one day late, before the dose: last day, dose 3 was due 12-06, shift 1', 'last_day' === $r['state'] && 3 === $r['n'] && d( 6 ) === $r['next_due'] && d( 7 ) === $r['last_ok'] && d( 11 ) === $r['projected_last'] && 1 === $r['shift'], json_encode( $r ) );

// 02, 04, 07 (3 apart: late, counted), 09, 11 → done 12-11. Planned 5th 12-10 → shift 1; the bath 16 + 1 = 12-17.
// Extras: the planned (6th) 11 + 2 = 12-13; one offered for the late dose 13 + 2 = 12-15. Both before 12-17.
$r = metro_run( array( 2, 4, 7, 9, 11 ), 11, '2026-11-01', '', d( 17 ) );
check( 'one day late: 12-07 counted and late, done 12-11, shift 1', 'done' === $r['state'] && d( 11 ) === $r['last'] && 1 === $r['shift'] && ds( array( 7 ) ) === $r['late'] && ds( array( 2, 4, 7, 9, 11 ) ) === counted_dates( $r ), json_encode( $r ) );
check_same( '…planned extra 12-13, offered extra 12-15 (both before the bath 12-17)', array( d( 13 ) . ' planned', d( 15 ) . ' offered' ), extras( $r ) );
// The same with a bath on 12-15: the offered extra on 12-15 is not before it → not offered.
$r = metro_run( array( 2, 4, 7, 9, 11 ), 11, '2026-11-01', '', d( 15 ) );
check_same( 'an offered extra that does not fit before the finish is not listed', array( d( 13 ) . ' planned' ), extras( $r ) );
// 02, 04, 07, then on time: 12-09 is dose 4 due, projected 09 + 2 = 11.
$r = metro_run( array( 2, 4, 7 ), 8 );
check( '02, 04, 07: next is dose 4 on 12-09, the 5th 12-11, shift 1', 'upcoming' === $r['state'] && 4 === $r['n'] && d( 9 ) === $r['next_due'] && d( 11 ) === $r['projected_last'] && 1 === $r['shift'] );

// 02, 04, nothing 06 or 07; today 08: broken (08 > 04 + 3). The next dose is dose 1 of a new run:
// projected 5th = 08 + 4 × 2 = 16 → shift 6; the bath 12-22.
$r = metro_run( array( 2, 4 ), 8 );
check( 'two days late (today 12-08, nothing since 12-04): broken, the next is dose 1, shift 6', 'broken' === $r['state'] && 1 === $r['n'] && d( 4 ) === $r['last'] && d( 16 ) === $r['projected_last'] && 6 === $r['shift'], json_encode( $r ) );
// The dose on 12-08: run 2, dose 1 counted, dose 2 next on 12-10.
$r = metro_run( array( 2, 4, 8 ), 8 );
check( '…12-08 dosed: run 2, dose 2 next on 12-10, shift 6', 'upcoming' === $r['state'] && 2 === $r['run_no'] && 2 === $r['n'] && d( 10 ) === $r['next_due'] && 6 === $r['shift'] && array( array( 'after' => d( 4 ), 'due' => d( 6 ), 'by' => d( 8 ) ) ) === $r['breaks'], json_encode( $r ) );
// 08, 10, 12, 14, 16 → done 12-16, shift 6. Planned extra 16 + 2 = 18 (bath 22): listed. No offered (a restart is not a late dose).
$r = metro_run( array( 2, 4, 8, 10, 12, 14, 16 ), 16, '2026-11-01', '', d( 22 ) );
check( '…08, 10, 12, 14, 16: done 12-16, shift 6, planned extra 12-18, nothing offered', 'done' === $r['state'] && d( 16 ) === $r['last'] && 6 === $r['shift'] && array( d( 18 ) . ' planned' ) === extras( $r ), json_encode( extras( $r ) ) );

// Late twice: 02, 04, 07 (late), 09, 12 (late) → done 12-12, shift 2, bath 12-18.
// Extras: planned 12-14; offered 12-16 and 12-18; 12-18 is not before the bath → dropped.
$r = metro_run( array( 2, 4, 7, 9, 12 ), 12, '2026-11-01', '', d( 18 ) );
check( 'late twice: done 12-12, shift 2, late 12-07 and 12-12', 'done' === $r['state'] && d( 12 ) === $r['last'] && 2 === $r['shift'] && ds( array( 7, 12 ) ) === $r['late'] );
check_same( '…planned 12-14, offered 12-16; none on 12-18 (the bath)', array( d( 14 ) . ' planned', d( 16 ) . ' offered' ), extras( $r ) );

// Restart then late: 02, 04, 08 (4 apart: broken, run 2 dose 1), 11 (late), 13, 15, 17 → done 12-17, shift 7, bath 12-23.
// Extras: planned 19, offered 21 (one late dose in the run that completed). Both before 12-23.
$r = metro_run( array( 2, 4, 8, 11, 13, 15, 17 ), 17, '2026-11-01', '', d( 23 ) );
check( 'restart then late: run 2 from 12-08, 12-11 late, done 12-17, shift 7', 'done' === $r['state'] && 2 === $r['run_no'] && d( 17 ) === $r['last'] && 7 === $r['shift'] && ds( array( 11 ) ) === $r['late'] && 1 === count( $r['breaks'] ), json_encode( $r ) );
check_same( '…extras 12-19 planned, 12-21 offered', array( d( 19 ) . ' planned', d( 21 ) . ' offered' ), extras( $r ) );
// A late dose in the BROKEN run offers nothing: 02, 05 (late), then 09 (4 apart: broken) 11 13 15 17.
$r = metro_run( array( 2, 5, 9, 11, 13, 15, 17 ), 17 );
check( 'a late dose in a run that broke offers no extra', 'done' === $r['state'] && array( d( 19 ) . ' planned' ) === extras( $r ), json_encode( extras( $r ) ) );

/* ------------------------------------------------------------------ */
echo "5. A dose that does not count; days before the fence\n";

// 02, 03, 04, 06, 08, 10: 03 is 1 after 02 (< gap 2) → ignored, nothing broken; 04 is dose 2. Done 12-10.
$r = metro_run( array( 2, 3, 4, 6, 8, 10 ), 10 );
check( 'a dose closer than the gap is ignored: 12-03 not counted, done 12-10, shift 0', 'done' === $r['state'] && ds( array( 2, 4, 6, 8, 10 ) ) === counted_dates( $r ) && 0 === $r['shift'] && array() === $r['breaks'] );
// Duplicate rows the same day and a dose before the QT start change nothing.
$r = metro_run( array( 1, 2, 2, 4, 4, 6, 8, 10 ), 10, '2026-11-01', '', '', '2026-12-02' );
// Start 12-02: plan day 2 = 12-03 → the first dose ON or after 12-02 is 12-02 itself (shared doses count): 02, 04, 06, 08, 10 → done.
check( 'the same day twice counts once; a dose before the QT start is not counted', 'done' === $r['state'] && ds( array( 2, 4, 6, 8, 10 ) ) === counted_dates( $r ), json_encode( counted_dates( $r ) ) );
// Fence 12-05; logged 04, 06, 08, 10. The first window (due 02, holds to 03) closed before the fence with
// no dose → assumed on 12-02; 04 is dose 2 … 10 dose 5 → done 12-10.
$r = metro_run( array( 4, 6, 8, 10 ), 10, d( 5 ) );
check( 'before the fence a missing dose is assumed given on its due day', 'done' === $r['state'] && ds( array( 2, 4, 6, 8, 10 ) ) === counted_dates( $r ) && 'assumed' === $r['counted'][0]['how'] && 'logged' === $r['counted'][1]['how'] && 0 === $r['shift'] );
// Fence 12-08 and nothing logged at all, today 12-08: 02, 04 assumed (their windows closed by 12-05);
// dose 3 (due 06, holds to 07) closed before the fence too → assumed; dose 4 due 12-08 = today: due.
$r = metro_run( array(), 8, d( 8 ) );
check( 'nothing logged before the fence: the days before it are assumed, today is due', 'due' === $r['state'] && 4 === $r['n'] && ds( array( 2, 4, 6 ) ) === counted_dates( $r ), json_encode( $r ) );
// A break before the fence is not judged: 02, then 07 (5 apart), fence 12-08 → 04 assumed, then 07 is 3 apart: late, counted.
$r = metro_run( array( 2, 7 ), 8, d( 8 ) );
check( 'a gap before the fence is filled, not a break', 1 === $r['run_no'] && ds( array( 2, 4, 7 ) ) === counted_dates( $r ) && array() === $r['breaks'], json_encode( $r ) );

/* ------------------------------------------------------------------ */
echo "6. The first dose\n";

// Nothing on 12-02 (due), today 12-03: still holds today (02 + 1); 12-04: broken (the next dose is dose 1).
$r = metro_run( array(), 3 );
check( 'first dose missed: last day on 12-03', 'last_day' === $r['state'] && 1 === $r['n'] && d( 2 ) === $r['next_due'] );
$r = metro_run( array(), 4 );
check( '…12-04: broken, projected 12-04 + 8 = 12-12, shift 2', 'broken' === $r['state'] && 1 === $r['n'] && d( 12 ) === $r['projected_last'] && 2 === $r['shift'] && array() === $r['breaks'] );
$r = metro_run( array( 4 ), 4 );
check( '…dosed on 12-04: dose 1 of run 1 (no run to break), next 12-06', 'upcoming' === $r['state'] && 1 === $r['run_no'] && 2 === $r['n'] && d( 6 ) === $r['next_due'] && 2 === $r['shift'] && array() === $r['late'] );
// A start in the future: waiting, shift 0.
$r = metro_run( array(), 17, '2026-11-01', '', '', '2026-12-20' );
check( 'QT start still to come: waiting, shift 0', 'waiting' === $r['state'] && 0 === $r['shift'] );

/* ------------------------------------------------------------------ */
echo "7. The fluke treatment: day 5, 6, 7, 8 and the owner's own example\n";

// First 12-08 (day 8). Second due 12-14 (6 apart); 12-15 (7 apart) still fine; 12-16 is a new first dose.
$r = fluke_run( array( 8, 14 ), 14 );
check( 'day 6: done 12-14, shift 0', 'done' === $r['state'] && 0 === $r['shift'] && array() === $r['extras'] );
$r = fluke_run( array( 8, 15 ), 15 );
check( 'day 7: done 12-15, shift 1 (the bath keeps its 2 days), late but not red, nothing offered', 'done' === $r['state'] && 1 === $r['shift'] && ds( array( 15 ) ) === $r['late'] && array() === $r['extras'] && false === $fluke['late_red'] );
$r = fluke_run( array( 8, 16 ), 16 );
// 16 − 08 = 8 > 7: a new first dose; the second 16 + 6 = 22 (to 23). Projected 22, planned 14 → shift 8.
check( 'day 8: a new first dose, second due 12-22 (holds to 12-23), shift 8', 'upcoming' === $r['state'] && 2 === $r['run_no'] && 2 === $r['n'] && d( 22 ) === $r['next_due'] && d( 23 ) === $r['last_ok'] && 8 === $r['shift'], json_encode( $r ) );
$r = fluke_run( array( 8, 13 ), 13 );
check( 'day 5: does not count; the second is still due 12-14', 'upcoming' === $r['state'] && 2 === $r['n'] && d( 14 ) === $r['next_due'] && ds( array( 8 ) ) === counted_dates( $r ) );
$r = fluke_run( array( 8 ), 15 );
check( 'nothing by 12-15: the last day (7 days after 12-08)', 'last_day' === $r['state'] && d( 14 ) === $r['next_due'] && d( 15 ) === $r['last_ok'] );
$r = fluke_run( array( 8 ), 16 );
check( 'nothing by 12-16: broken', 'broken' === $r['state'] && 1 === $r['n'] );
// The owner: first 12-10, second due 12-16 or 12-17; dosed 12-19 → a first; next 12-25 or 12-26.
// Day 8 = 12-10 → QT start 12-03.
$r = fluke_run( array( 10 ), 12, '2026-12-03' );
check( 'owner\'s example: first 12-10, second due 12-16, still fine 12-17', d( 16 ) === $r['next_due'] && d( 17 ) === $r['last_ok'] );
$r = fluke_run( array( 10, 19 ), 19, '2026-12-03' );
check( '…dosed 12-19: it counts as a first, next due 12-25, holds to 12-26', 2 === $r['run_no'] && 2 === $r['n'] && d( 25 ) === $r['next_due'] && d( 26 ) === $r['last_ok'], json_encode( $r ) );

/* ------------------------------------------------------------------ */
echo "8. Two QT days in one water: the later group joins the water's rhythm\n";

// Group B starts 12-04; its own plan's first metro is day 2 = 12-05; the water (group A, start 12-01) doses on
// 02, 04, 06, 08, 10, 12, 14. B counts doses from 12-04: 04, 06, 08, 10, 12 → done 12-12. B's planned 5th is
// day 10 = 12-13; 12-12 is earlier → shift 0. B's planned extra 12-14.
$r = metro_run( array( 2, 4, 6, 8, 10, 12, 14 ), 14, '2026-11-01', d( 4 ), '', '2026-12-04' );
check( 'B (start 12-04) counts 12-04 as its first: done 12-12, shift 0, extra 12-14 given', 'done' === $r['state'] && d( 12 ) === $r['last'] && 0 === $r['shift'] && array( d( 14 ) . ' planned given' ) === extras( $r ), json_encode( $r ) );
// On 12-04 before anything is logged, with the water's next dose 12-04 (join): B's dose 1 is due today, not 12-05.
$r = metro_run( array( 2 ), 4, '2026-11-01', d( 4 ), '', '2026-12-04' );
check( 'B on its QT start day: dose 1 due today (the water\'s day), not its own 12-05', 'due' === $r['state'] && 1 === $r['n'] && d( 4 ) === $r['next_due'] );
// Without a join: its own day 2.
$r = metro_run( array(), 4, '2026-11-01', '', '', '2026-12-04' );
check( 'alone in its water: its own planned first day 12-05', 'upcoming' === $r['state'] && d( 5 ) === $r['next_due'] );

fh_finish();
