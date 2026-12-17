<?php
/**
 * Missed steps (0.46.39), the pure room: Missed::room() over the fake
 * store — the copper start, a later copper step, one-day steps, the runs
 * (late, broken, the first dose), two QT days in one water, fish added
 * mid-run, a group moved mid-run, a temporary tank, the fences, the
 * 30-day look-back, the answers (the marker written, parsed, stripped)
 * and the option. Every date was worked out by hand first; the comment
 * above each case shows the working.
 *
 * Unless said otherwise: Spa 500 (Building 500, water b5, tanks 511 #18,
 * 512 #19) runs 14 Day CM; a group checked in on 12-01-26 = day 1, so day
 * N = 12-N-26: copper to 2.0 day 1, to 2.4 day 2, copper test days 2–15,
 * Metronidazole days 2, 4 … 12 (5 in a run, the 6th the planned extra),
 * the fluke treatment days 8 and 14, the bath and move day 16. The first
 * day judged ('since') is 11-01-26 and every row was typed on 11-20-26
 * (the fake clock) so nothing is fenced off by its typing day.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-room-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

$settings  = Settings::get();
$protocols = Settings::protocols();
$fk        = Courses::fluke_key();

function d( $day ) {
	return sprintf( '2026-12-%02d', $day );
}

function fresh() {
	$store        = new Fake_Store();
	$store->clock = '2026-11-20 18:00:00';
	return $store;
}

function tank_id( Fake_Store $store, $number ) {
	return (int) $store->tank_by_number( $number )['id'];
}

/**
 * A group checked in on a day (its arrival typed on the fake clock).
 */
function group( Fake_Store $store, $tank, $species, $qty, $date ) {
	global $settings;
	$id = $store->create_stay( array( 'species' => $species, 'checkin_date' => $date, 'tank_id' => tank_id( $store, $tank ) ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => tank_id( $store, $tank ), 'event_at' => Store::site_noon_utc( $date ) ), $date, $settings );
	return $id;
}

function log_on( Fake_Store $store, $building_id, $date, $kind, $note, $value = null ) {
	return $store->log_building( $building_id, array( 'kind' => $kind, 'value' => $value, 'note' => $note, 'logged_at' => Store::site_noon_utc( $date ) ) );
}

function metro( Fake_Store $store, $bid, $date ) {
	return log_on( $store, $bid, $date, 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
}

function fluke( Fake_Store $store, $bid, $date ) {
	global $fk;
	return log_on( $store, $bid, $date, 'dose', Protocol::dose_text( $fk, 2, 'g' ), 2 );
}

function cu_dose( Fake_Store $store, $bid, $date ) {
	return log_on( $store, $bid, $date, 'dose', Protocol::dose_text( 'copper', 34, 'ml' ), 34 );
}

function cu_read( Fake_Store $store, $bid, $date, $value = 2.4 ) {
	return log_on( $store, $bid, $date, 'copper', '', $value );
}

/**
 * Everything 14 Day CM asks of one group started on $start, logged on its
 * day, from $start up to and including $through — except what $skip names
 * ("metro@2026-12-06", "fluke@…", "cudose@…", "cu@…").
 */
function perfect( Fake_Store $store, $bid, $start, $through, array $skip = array() ) {
	for ( $date = $start; strcmp( $date, $through ) <= 0; $date = Replay::add_days( $date, 1 ) ) {
		$day = Replay::day_number( $start, $date );
		$do  = static function ( $what ) use ( $skip, $date ) {
			return ! in_array( $what . '@' . $date, $skip, true );
		};
		if ( ( 1 === $day || 2 === $day ) && $do( 'cudose' ) ) {
			cu_dose( $store, $bid, $date );
		}
		if ( $day >= 2 && $day <= 15 && $do( 'cu' ) ) {
			cu_read( $store, $bid, $date );
		}
		if ( $day >= 2 && $day <= 12 && 0 === $day % 2 && $do( 'metro' ) ) {
			metro( $store, $bid, $date );
		}
		if ( ( 8 === $day || 14 === $day ) && $do( 'fluke' ) ) {
			fluke( $store, $bid, $date );
		}
	}
}

function missed( Fake_Store $store, $today, array $option = array( 'since' => '2026-11-01' ) ) {
	global $settings, $protocols;
	$room = $store->room( $today, $settings, $protocols );
	$ids  = array();
	foreach ( $room['tanks'] as $tank ) {
		foreach ( $tank['occupants'] as $stay ) {
			$ids[] = (int) $stay['id'];
		}
	}
	return Missed::room(
		array(
			'buildings' => $store->buildings(),
			'tanks'     => $room['tanks'],
			'protocols' => $protocols,
			'settings'  => $settings,
			'option'    => $option,
			'logs'      => $store->logs_since( Replay::add_days( $today, -Missed::READ_FLOOR ) ),
			'events'    => $store->clock_events( $ids ),
			'today'     => $today,
		)
	);
}

function texts( array $m ) {
	return array_column( $m['items'], 'text' );
}

function kinds( array $m ) {
	return array_column( $m['items'], 'kind' );
}

/* ------------------------------------------------------------------ */
echo "1. Every step on its day: nothing is missed, nothing moves\n";

$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 16 ) );
$m = missed( $s, d( 17 ) );
check( 'a whole 14 Day CM on time, read on 12-17: nothing missed', 0 === $m['count'] && array() === $m['items'], json_encode( texts( $m ) ) );
check( '…the group\'s finish does not move (shift 0)', 0 === $m['shift'][ $a ] );
$walk = $m['waters']['b5']['courses']['metro']['per_group'][ $a ];
check( '…its Metronidazole run done 12-10, the 6th (12-12) the planned extra, given', 'done' === $walk['state'] && d( 10 ) === $walk['last'] && array( array( 'date' => d( 12 ), 'kind' => 'planned', 'given' => true ) ) === $walk['extras'] );
$fw = $m['waters']['b5']['courses'][ $fk ]['per_group'][ $a ];
check( '…its fluke run done 12-14', 'done' === $fw['state'] && d( 14 ) === $fw['last'] );
$labels = array_column( $m['steps'][ $a ], 'label' );
check( '…its steps now: the run steps out, the rest as planned (the bath on day 16)', ! in_array( 'Metronidazole', $labels, true ) && in_array( 'Copper test', $labels, true ) && 16 === $m['steps'][ $a ][ array_search( 'Bath, then move to the Clean Room', $labels, true ) ]['day'], json_encode( $labels ) );
// The 6th metro (the planned extra, 12-12) not given: optional (the owner's answer) — it lapses quietly.
$s2 = fresh();
$a2 = group( $s2, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s2, 5, d( 1 ), d( 16 ), array( 'metro@' . d( 12 ) ) );
$m2 = missed( $s2, d( 17 ) );
$w2 = $m2['waters']['b5']['courses']['metro']['per_group'][ $a2 ];
check( 'the planned extra (6th) not given: no alert, the run done, the finish where it was', 0 === $m2['count'] && 'done' === $w2['state'] && false === $w2['extras'][0]['given'] && 0 === $m2['shift'][ $a2 ] );
// The feeding is never logged here and the bath (12-16) is not logged: neither is ever missed.
check( 'no feeding logged on any day, the bath not logged: neither is ever missed', 0 === $m['count'] );

/* ------------------------------------------------------------------ */
echo "2. Copper starts the QT (first day only)\n";

// No copper on 12-01 (S). On 12-02 the day is over: held. Nothing else of the group is judged.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$m = missed( $s, d( 2 ) );
check( 'no copper on the QT start day: on 12-02 one item, the copper start of 12-01', array( 'copper_start' ) === kinds( $m ) && d( 1 ) === $m['items'][0]['due'] && array( $a ) === $m['items'][0]['groups'] && array( $a ) === $m['waters']['b5']['held'], json_encode( $m['items'] ) );
check_same( '…in his words', array( 'Building 500 · QT has not started for 4 × Test Goby, Tank 511: no copper was logged on 12-01-26, their QT start day. Nothing else is due for them until it starts.' ), texts( $m ) );
check( '…a held group has no steps and no runs here', ! isset( $m['steps'][ $a ] ) && ! isset( $m['waters']['b5']['courses']['metro']['per_group'][ $a ] ) );
// Three days: 12-04 → still one item, "since 12-01-26 (3 days)"; a copper dose on 12-03 does not start it by itself.
cu_dose( $s, 5, d( 3 ) );
$m = missed( $s, d( 4 ) );
check_same( 'three days on (copper went in 12-03, the QT start not moved): one item, 3 days', array( 'Building 500 · QT has not started for 4 × Test Goby, Tank 511: no copper since 12-01-26, their QT start day (3 days). Nothing else is due for them until it starts.' ), texts( $m ) );
check( '…it knows copper went in on 12-03', d( 3 ) === $m['items'][0]['copper']['went_in'] && 3 === $m['items'][0]['copper']['days'] );
// On the QT start day itself: not over yet, not held.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$m = missed( $s, d( 1 ) );
check( 'on the QT start day itself: nothing yet', 0 === $m['count'] && array() === $m['waters']['b5']['held'] );
// A reading of 2.1 (≥ the 2.0 of "Copper Power to 2.0") on S: it went in. 1.6: held.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
cu_read( $s, 5, d( 1 ), 2.1 );
perfect( $s, 5, d( 2 ), d( 2 ) ); // (day 1 of this list is 12-02: a copper dose and a metro on 12-02 would be day 1 — log day 2's by hand)
$m = missed( $s, d( 2 ) );
check( 'a reading of 2.1 on the QT start day: QT started', array() === $m['waters']['b5']['held'] );
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
cu_read( $s, 5, d( 1 ), 1.6 );
$m = missed( $s, d( 2 ) );
check( 'a reading of 1.6 on the QT start day: held', array( $a ) === $m['waters']['b5']['held'] && 1.6 === $m['items'][0]['copper']['last_reading']['value'] );
// The QT start moved to 12-02 (a qt_start: note, as Qt_Start::set() writes), copper on 12-02: it started.
// Metro then plans from day 2 = 12-03.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$s->record_event( $a, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . d( 2 ), 'event_at' => Store::site_noon_utc( d( 2 ) ) ), d( 2 ), $settings );
cu_dose( $s, 5, d( 2 ) );
$m = missed( $s, d( 3 ) );
$walk = $m['waters']['b5']['courses']['metro']['per_group'][ $a ];
check( 'QT start moved to 12-02 with copper that day: not held; metro dose 1 due 12-03', array() === $m['waters']['b5']['held'] && 'due' === $walk['state'] && d( 3 ) === $walk['next_due'], json_encode( $walk ) );
// Before the first day judged: assumed in. The 30-day look-back too.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$m = missed( $s, d( 4 ), array( 'since' => d( 2 ) ) );
check( 'a QT start before the first day judged: not held', array() === $m['waters']['b5']['held'] );
// The copper start does not wait for the typing day: a group typed in on 12-03 for fish received 12-01, no copper on 12-01.
$s        = fresh();
$s->clock = '2026-12-03 18:00:00';
$a        = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$m        = missed( $s, d( 4 ) );
check( 'typed in on 12-03 for fish received 12-01 with no copper that day: held all the same', array( $a ) === $m['waters']['b5']['held'] && array( 'copper_start' ) === kinds( $m ) );

/* ------------------------------------------------------------------ */
echo "3. Copper after the first day: an alert only, ended by a reading at the floor\n";

// 12-01 copper in; 12-02 metro and a reading of 2.1 (the copper test is done) but no copper dose: "to 2.4" missed.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
cu_dose( $s, 5, d( 1 ) );
metro( $s, 5, d( 2 ) );
cu_read( $s, 5, d( 2 ), 2.1 );
$m = missed( $s, d( 3 ) );
check_same( 'on 12-03: "Copper Power to 2.4" of 12-02, and the schedule does not move', array( 'Building 500 · Copper Power to 2.4 was due 12-02-26 and is not logged. Copper does not move the schedule: dose it back up.' ), texts( $m ) );
check( '…an alert only: the QT start and the finish stay', 'copper_step' === $m['items'][0]['kind'] && array() === $m['waters']['b5']['held'] && 0 === $m['shift'][ $a ] );
$low = cu_read( $s, 5, d( 3 ), 2.10 );
check( 'a reading of 2.10 on 12-03 (below 2.25): it stays', 1 === missed( $s, d( 3 ) )['count'] );
cu_read( $s, 5, d( 3 ), 2.31 );
check( 'a reading of 2.31 on 12-03: back at level, the alert ends by itself', 0 === missed( $s, d( 3 ) )['count'] );

/* ------------------------------------------------------------------ */
echo "4. One-day steps\n";

// Copper test not read on 12-05 → "No copper reading on 12-05-26." from 12-06.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 6 ), array( 'cu@' . d( 5 ) ) );
check( 'on 12-05 itself it is due, not missed', 0 === missed( $s, d( 5 ) )['count'] );
$m = missed( $s, d( 6 ) );
check_same( 'from 12-06: no copper reading on 12-05', array( 'Building 500 · No copper reading on 12-05-26.' ), texts( $m ) );
check( '…kind copper_test, subject its key, the group named', 'copper_test' === $m['items'][0]['kind'] && 'copper test' === $m['items'][0]['subject'] && 'b5|copper test|' . d( 5 ) === $m['items'][0]['id'] && array( $a ) === $m['items'][0]['groups'] );
// A late entry: the reading written on 12-06 for 12-05 (logged_at 12-05) closes it — the same code To do uses.
$s->log_building( 5, array( 'kind' => 'copper', 'value' => 2.4, 'note' => 'logged late 12-06-26', 'logged_at' => Store::site_noon_utc( d( 5 ) ), 'created_at' => '2026-12-06 15:00:00' ) );
check( 'the reading logged late, dated 12-05: closed', 0 === missed( $s, d( 6 ) )['count'] );

// A combo needs every part or a tick: Building 600 on Trifecta; the day-1 combo with metro only → missed.
$s = fresh();
$s->buildings[6]['schedule'] = 'Trifecta';
$t = group( $s, 611, 'Test Blenny', 2, d( 1 ) );
log_on( $s, 6, d( 1 ), 'dose', Protocol::dose_text( 'metro', 2.5, 'g' ), 2.5 );
$m = missed( $s, d( 2 ) );
check( 'Trifecta day 1: Metronidazole alone does not do "Metronidazole + Kanamycin + Furan-2"', 1 === $m['count'] && 'Metronidazole + Kanamycin + Furan-2' === $m['items'][0]['step'] && 'step' === $m['items'][0]['kind'], json_encode( texts( $m ) ) );
check( '…and Trifecta has no copper on day 1: nothing is held, no run (the combo is no plain dose)', array() === $m['waters']['b6']['held'] && array() === $m['waters']['b6']['courses'] );
log_on( $s, 6, d( 1 ), 'dose', 'metronidazole + kanamycin + furan-2' );
check( '…ticked (its key as the note): done', 0 === missed( $s, d( 2 ) )['count'] );

/* ------------------------------------------------------------------ */
echo "5. Metronidazole: late, broken, the first dose\n";

// Everything on time but metro on 12-06. Today 12-07: last day (04 + 3). Projected 5th = 07 + 2×2 = 11 → shift 1.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 6 ), array( 'metro@' . d( 6 ) ) );
$m = missed( $s, d( 7 ) );
check_same( 'one day late, on 12-07: the run line, in his words', array( 'Building 500 · Metronidazole dose 3 of 5 was due 12-06-26 and is not logged. Today is the last day this run holds; the doses after it move one day later. The bath moves to 12-17-26.' ), texts( $m ) );
check( '…kind run, red, subject course:metro, due 12-06; the finish moves 1 day', 'run' === $m['items'][0]['kind'] && true === $m['items'][0]['red'] && 'course:metro' === $m['items'][0]['subject'] && d( 6 ) === $m['items'][0]['due'] && 1 === $m['shift'][ $a ] );
$steps = array_column( $m['steps'][ $a ], null, 'label' );
check( '…the bath moves to day 17 (12-17), the copper test runs on to day 16', 17 === $steps['Bath, then move to the Clean Room']['day'] && 16 === $steps['Copper test']['until'] );
// Dosed on 12-07: the alert ends; the shift stays 1 (09, 11).
metro( $s, 5, d( 7 ) );
cu_read( $s, 5, d( 7 ) );
$m = missed( $s, d( 8 ) );
check( 'dosed on 12-07: no alert; still one day later', 0 === $m['count'] && 1 === $m['shift'][ $a ] );
// Not dosed by 12-08: broken. Projected = 08 + 4×2 = 16 → shift 6.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
$m = missed( $s, d( 8 ) );
check_same( 'two days late, on 12-08: broken', array( 'Building 500 · Metronidazole: no dose since 12-04-26 — the run is broken. The next dose starts a new run: it and 4 more, every other day. The bath moves to 12-22-26.' ), texts( $m ) );
check( '…the finish moves 6 days', 6 === $m['shift'][ $a ] && 'broken' === $m['items'][0]['state'] );
// The first dose missed: 12-02 no metro; on 12-03 the last day for dose 1, on 12-04 the next dose starts the run.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 3 ), array( 'metro@' . d( 2 ) ) );
check_same( 'the first dose missed, on 12-03', array( 'Building 500 · Metronidazole dose 1 of 5 was due 12-02-26 and is not logged. Today is the last day this run holds; the doses after it move one day later. The bath moves to 12-17-26.' ), texts( missed( $s, d( 3 ) ) ) );
check_same( '…on 12-04', array( 'Building 500 · Metronidazole dose 1 of 5 was due 12-02-26 and is not logged. The next dose starts the run: it and 4 more, every other day. The bath moves to 12-18-26.' ), texts( missed( $s, d( 4 ) ) ) );

/* ------------------------------------------------------------------ */
echo "6. The fluke treatment: day 7 is fine, day 8 starts over\n";

// Fluke 1 on 12-08; none on 12-14. On 12-15 (7 days): no alert (not red). On 12-16: the item.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 15 ), array( 'fluke@' . d( 14 ) ) );
$m = missed( $s, d( 15 ) );
check( 'second fluke dose not given by 12-15 (day 7 after 12-08): no alert yet', 0 === $m['count'], json_encode( texts( $m ) ) );
$m = missed( $s, d( 16 ) );
$name = Protocol::medication_label( $fk );
check_same( 'on 12-16 (day 8): the item', array( 'Building 500 · ' . $name . ': dose 2 was due by 12-15-26 (7 days after 12-08-26). The next dose counts as a new first dose; another follows 6 to 7 days after it. The bath moves to 12-24-26.' ), texts( $m ) );
// Projected: a new first dose today 12-16, the second 12-22 → planned 12-14 → shift 8. The bath day 16 + 8 = 24.
check( '…the finish moves 8 days', 8 === $m['shift'][ $a ] );
// Given on 12-15 (day 7): fine; the bath keeps its 2 days → shift 1.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 15 ), array( 'fluke@' . d( 14 ) ) );
fluke( $s, 5, d( 15 ) );
$m = missed( $s, d( 16 ) );
check( 'given on 12-15: no alert, the bath one day later', 0 === $m['count'] && 1 === $m['shift'][ $a ] );
// The FIRST fluke dose (12-08) not given. Day 7 is the grace of the SECOND dose only: a missed first dose is a
// red alert the morning after (12-09), as metro's is. Window 08..09 (slack 7 − gap 6 = 1 day): last_day.
// (Rules check cases A26 and B16.)
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 9 ), array( 'fluke@' . d( 8 ) ) );
$m = missed( $s, d( 8 ) );
check( 'the first fluke dose on its own day (12-08): due, no alert', 0 === $m['count'], json_encode( texts( $m ) ) );
$m = missed( $s, d( 9 ) );
check_same( 'the first fluke dose not given on 12-08: a red alert on 12-09', array( 'Building 500 · ' . $name . ' dose 1 of 2 was due 12-08-26 and is not logged. Today is the last day this run holds; the doses after it move one day later. The bath moves to 12-17-26.' ), texts( $m ) );
check( '…kind run, red, last_day, subject course:<fluke>, due 12-08', 1 === $m['count'] && 'run' === $m['items'][0]['kind'] && true === $m['items'][0]['red'] && 'last_day' === $m['items'][0]['state'] && 'course:' . $fk === $m['items'][0]['subject'] && d( 8 ) === $m['items'][0]['due'] );
// Metro dose 4 (12-08) skipped too: two alerts on 12-09, one per medication (rules check case B4).
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 9 ), array( 'fluke@' . d( 8 ), 'metro@' . d( 8 ) ) );
$m = missed( $s, d( 9 ) );
check( 'metro dose 4 and the first fluke dose both missed on 12-08: two red alerts on 12-09', array( 'course:metro', 'course:' . $fk ) === array_column( $m['items'], 'subject' ) && array( true, true ) === array_column( $m['items'], 'red' ) && array( d( 8 ), d( 8 ) ) === array_column( $m['items'], 'due' ), json_encode( texts( $m ) ) );
// The day-7 grace of the second dose is unchanged (above: no alert on 12-15).

/* ------------------------------------------------------------------ */
echo "7. Two QT days in one water: one rhythm\n";

// A starts 12-01 (511), B starts 12-04 (512). The water doses metro 02, 04 … 14; copper read 2.4 every day.
// A: 02 04 06 08 10 → done 12-10. B counts 04 (its QT start day) as its first: 04 06 08 10 12 → done 12-12.
// B's "Copper Power to 2.4" (its day 2 = 12-05) is not dosed, but 2.4 is read every day after: back at level.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$b = group( $s, 512, 'Test Clownfish', 2, d( 4 ) );
cu_dose( $s, 5, d( 1 ) );
cu_dose( $s, 5, d( 2 ) );
for ( $i = 1; $i <= 15; $i++ ) {
	cu_read( $s, 5, d( $i ) );
}
foreach ( array( 2, 4, 6, 8, 10, 12, 14 ) as $i ) {
	metro( $s, 5, d( $i ) );
}
fluke( $s, 5, d( 8 ) );
fluke( $s, 5, d( 14 ) );
$m  = missed( $s, d( 15 ) );
$wa = $m['waters']['b5']['courses']['metro']['per_group'][ $a ];
$wb = $m['waters']['b5']['courses']['metro']['per_group'][ $b ];
check( 'A done 12-10; B (QT start 12-04) done 12-12 — one rhythm, metro never daily', d( 10 ) === $wa['last'] && d( 12 ) === $wb['last'] && 'done' === $wb['state'] && array( d( 4 ), d( 6 ), d( 8 ), d( 10 ), d( 12 ) ) === array_column( $wb['counted'], 'date' ) );
// B's fluke: A's dose on 12-08 is on or after B's QT start → B's first; 12-14 its second (6 apart). Done.
$fb = $m['waters']['b5']['courses'][ $fk ]['per_group'][ $b ];
check( 'B\'s fluke run: the water\'s 12-08 and 12-14', 'done' === $fb['state'] && array( d( 8 ), d( 14 ) ) === array_column( $fb['counted'], 'date' ) );
check( 'nothing missed for either group; neither finish moves', 0 === $m['count'] && 0 === $m['shift'][ $a ] && 0 === $m['shift'][ $b ], json_encode( texts( $m ) ) );
// The "for" words: copper read 2.1 every day (the tests done, never at level). A's "to 2.4" (12-02) and B's (12-05) missed.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$b = group( $s, 512, 'Test Clownfish', 2, d( 4 ) );
cu_dose( $s, 5, d( 1 ) );
foreach ( array( 2, 4 ) as $i ) {
	metro( $s, 5, d( $i ) );
}
for ( $i = 1; $i <= 5; $i++ ) {
	cu_read( $s, 5, d( $i ), 2.1 );
}
$m = missed( $s, d( 6 ) );
check_same( 'a step due for one group of two days: "for the day 2 group"; a day with one group: no words', array( 'Building 500 · Copper Power to 2.4 was due 12-02-26 and is not logged. Copper does not move the schedule: dose it back up.', 'Building 500 · Copper Power to 2.4 was due 12-05-26 and is not logged. Copper does not move the schedule: dose it back up — for the day 2 group.' ), texts( $m ) );
check( '…each names its group', array( array( $a ), array( $b ) ) === array_column( $m['items'], 'groups' ) );

/* ------------------------------------------------------------------ */
echo "8. Fish added mid-run join the water's next dose\n";

// A starts 12-01: metro 02, 04. B starts 12-06 (the water's next dose day); its own first would be 12-07.
// On 12-06: B's dose 1 is due today (the water's day), not 12-07.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 5 ) );
$b = group( $s, 512, 'Test Clownfish', 2, d( 6 ) );
cu_read( $s, 5, d( 6 ) );
$m  = missed( $s, d( 6 ) );
$wb = $m['waters']['b5']['courses']['metro']['per_group'][ $b ];
check( 'B (QT start 12-06): dose 1 due 12-06 with the water, not its own 12-07', 'due' === $wb['state'] && d( 6 ) === $wb['next_due'] && d( 6 ) === $wb['join'], json_encode( $wb ) );
metro( $s, 5, d( 6 ) );
$m  = missed( $s, d( 7 ) );
$wb = $m['waters']['b5']['courses']['metro']['per_group'][ $b ];
$wa = $m['waters']['b5']['courses']['metro']['per_group'][ $a ];
check( '…dosed 12-06: it counts for both; both next on 12-08', array( d( 6 ) ) === array_column( $wb['counted'], 'date' ) && d( 8 ) === $wb['next_due'] && d( 8 ) === $wa['next_due'] );

/* ------------------------------------------------------------------ */
echo "9. A group moved mid-run counts each water's doses on its days there\n";

// G in Spa 500 from 12-01: metro 02, 04 there. Moved to 611 (Spa 600) on 12-05. Spa 600 doses metro on 12-05
// and 12-07. Round 2 (ROUND-2 S2, FUZZ E): a dose in water G came into that day counts for G — Spa 600's 05
// takes the place of G's 04 (one dose, on the new water's day), so G runs with Spa 600: its next dose is 12-07,
// due today on 12-07, not late; Spa 600 is never dosed two days running because G came in. (Round 1 ignored 05
// and called 12-07 a late dose 3.)
$s = fresh();
$g = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 4 ) );
$s->record_event( $g, array( 'type' => 'move', 'from_tank_id' => tank_id( $s, 511 ), 'to_tank_id' => tank_id( $s, 611 ), 'event_at' => Store::site_noon_utc( d( 5 ) ) ), d( 5 ), $settings );
metro( $s, 6, d( 5 ) );
for ( $i = 5; $i <= 7; $i++ ) {
	cu_read( $s, 6, d( $i ) );
}
$m = missed( $s, d( 7 ) );
$w = $m['waters']['b6']['courses']['metro']['per_group'][ $g ];
check( 'on 12-07: nothing missed; dose 3 of 5 is due today with Spa 600 (05 took the place of 04)', 0 === $m['count'] && 'due' === $w['state'] && d( 7 ) === $w['next_due'] && 3 === $w['n'], json_encode( array( texts( $m ), $w ) ) );
check( '…nothing of G is left in Spa 500 (it is not there today); its copper start was read in Spa 500', ! isset( $m['waters']['b5'] ) && array() === $m['waters']['b6']['held'] );
metro( $s, 6, d( 7 ) );
$m = missed( $s, d( 8 ) );
$w = $m['waters']['b6']['courses']['metro']['per_group'][ $g ];
// 02, 05 (in the place of 04), 07 → next 09, projected 09 + 2 = 11 → shift 1.
check( 'dosed in Spa 600 on 12-07: 02, 05 (for 04), 07 counted, next 12-09, shift 1', array( d( 2 ), d( 5 ), d( 7 ) ) === array_column( $w['counted'], 'date' ) && d( 4 ) === $w['counted'][1]['was'] && d( 9 ) === $w['next_due'] && 1 === $m['shift'][ $g ] && 0 === $m['count'], json_encode( $w ) );

/* ------------------------------------------------------------------ */
echo "10. A temporary quarantine tank runs on its own clock\n";

$s     = fresh();
$r     = \FisHotel\Misc\Sections\Clean_Room\Front_Desk::perform( 'setup', array( 'store' => $s, 'settings' => $settings, 'today' => d( 1 ), 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => '14 Day CM', 'start_date' => d( 1 ) ) );
$setup = $s->tank_by_number( 901 )['setup'];
check( 'a quarantine setup in slot 901, 14 Day CM from 12-01', ! empty( $setup['id'] ) && d( 1 ) === $setup['start_date'], json_encode( $r ) );
$h = group( $s, 901, 'Test Wrasse', 1, d( 1 ) );
$m = missed( $s, d( 2 ) );
check_same( 'no copper in it on 12-01: held, in the tank\'s words', array( 'TEMP 1 · 901 · Hospital · QT has not started: no copper was logged on 12-01-26, the tank\'s first treatment day. Nothing else is due until it starts.' ), texts( $m ) );
check( '…its water is the setup (s<id>), its fish held', isset( $m['waters'][ 's' . $setup['id'] ] ) && array( $h ) === $m['waters'][ 's' . $setup['id'] ]['held'] );
$s->log_tank( tank_id( $s, 901 ), array( 'kind' => 'dose', 'value' => 1.4, 'note' => Protocol::dose_text( 'copper', 1.4, 'ml' ), 'logged_at' => Store::site_noon_utc( d( 1 ) ) ) );
$m = missed( $s, d( 2 ) );
check( 'copper logged on the tank on 12-01: not held, nothing missed', 0 === $m['count'] && array() === $m['waters'][ 's' . $setup['id'] ]['held'] );
// A clean setup never raises anything.
$s = fresh();
\FisHotel\Misc\Sections\Clean_Room\Front_Desk::perform( 'setup', array( 'store' => $s, 'settings' => $settings, 'today' => d( 1 ), 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 902, 'kind' => 'clean', 'gallons' => 10, 'template' => '14 Day CM', 'start_date' => d( 1 ) ) );
group( $s, 902, 'Test Wrasse', 1, d( 1 ) );
check( 'a clean temporary tank: nothing, ever', 0 === missed( $s, d( 9 ) )['count'] );
// Clean Room water never raises anything either.
$s = fresh();
group( $s, 121, 'Test Wrasse', 1, d( 1 ) );
check( 'a group in the Clean Room: nothing', 0 === missed( $s, d( 9 ) )['count'] );

/* ------------------------------------------------------------------ */
echo "11. No flood: the first day judged, the typing day, the 30-day look-back, a group gone\n";

// A history with every reading missing from 12-02 to 12-09 (8 misses), metro broken (nothing since day 1: dose 1
// due 12-02 held to 12-03) and the first fluke dose (due 12-08, held to 12-09) not given: 10 items.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
cu_dose( $s, 5, d( 1 ) );
cu_dose( $s, 5, d( 2 ) );
$m = missed( $s, d( 10 ) );
check( 'a bad history, judged since 11-01: copper tests 12-02 … 12-09 and the two runs', 10 === $m['count'] && 8 === count( array_keys( kinds( $m ), 'copper_test', true ) ), json_encode( texts( $m ) ) );
check( 'the first day judged is today: nothing at all', 0 === missed( $s, d( 10 ), array( 'since' => d( 10 ) ) )['count'] );
check( '"Count missed steps from today" (reset) does the same', 0 === missed( $s, d( 10 ), array( 'since' => '2026-11-01', 'reset' => d( 10 ) ) )['count'] );
// Round 4: a schedule save is no fence (each day keeps the schedule it had: the plan log). An option a round-3 build
// stored, with its plan fences (plan{}), is read without them: the same 10 items, the first day judged 11-01.
$m = missed( $s, d( 10 ), array( 'since' => '2026-11-01', 'plan' => array( 't:14 Day CM' => d( 6 ) ) ) );
check( 'a stored round-3 plan fence of 12-06 is not read: the same 10 items, judged since 11-01', 10 === $m['count'] && '2026-11-01' === $m['waters']['b5']['fence'], json_encode( texts( $m ) ) );
check( '…nor a building\'s', 10 === missed( $s, d( 10 ), array( 'since' => '2026-11-01', 'plan' => array( 'b5' => d( 6 ) ) ) )['count'] );
// Typed on 12-07 (the Received day written then): no one-day step before 12-07 for that group: tests 07, 08, 09;
// the runs from the real doses (the typing day is never an assumption line): metro broken since its dose 1 (due
// 02), shown; the fluke's first: 5.
$s        = fresh();
$s->clock = '2026-12-07 18:00:00';
$a        = group( $s, 511, 'Test Goby', 4, d( 1 ) );
cu_dose( $s, 5, d( 1 ) );
cu_dose( $s, 5, d( 2 ) );
$m = missed( $s, d( 10 ) );
check( 'typed in on 12-07: nothing before 12-07 (three tests and the two runs)', 5 === $m['count'], json_encode( texts( $m ) ) );
// The 30-day look-back: a group from 10-20 with its tests never read; today 11-25 → only from 10-26.
$s = fresh();
$s->clock = '2026-10-01 18:00:00';
$o = group( $s, 511, 'Test Goby', 4, '2026-10-20' );
cu_dose( $s, 5, '2026-10-20' );
$m = missed( $s, '2026-11-25', array( 'since' => '2026-10-01' ) );
$dues = array();
foreach ( $m['items'] as $item ) {
	if ( 'run' !== $item['kind'] ) {
		$dues[] = $item['due'];
	}
}
sort( $dues );
check( 'no one-day step older than 30 days is shown (the oldest is 10-26)', '2026-10-26' === $dues[0], json_encode( $dues ) );
// Round 2: a broken run is said once and stays until answered, however long ago it broke (one line each).
check( '…the two broken runs are listed, once each', array( 'broken:metro', 'broken:' . $fk ) === array_column( array_values( array_filter( $m['items'], static function ( $i ) {
	return 'run' === $i['kind'];
} ) ), 'subject' ), json_encode( texts( $m ) ) );
// A group gone from the water: its items are gone.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
cu_dose( $s, 5, d( 1 ) );
$s->record_event( $a, array( 'type' => 'loss', 'qty' => 4, 'event_at' => Store::site_noon_utc( d( 5 ) ) ), d( 5 ), $settings );
check( 'every fish of the group lost: nothing left to miss', 0 === missed( $s, d( 6 ) )['count'] );

/* ------------------------------------------------------------------ */
echo "12. Answers: the marker written, parsed, stripped; the newest wins; taken back\n";

$marker = Missed::marker( 'skip', 'b5', 'copper test', '2026-12-14' );
check_same( 'the marker: verb, water, subject (url-encoded), due', ' · missed:skip|b5|copper%20test|2026-12-14', $marker );
check_same( '…a late answer carries its day', ' · missed:late|b5|water%20change%2025%20%25|2026-12-14|2026-12-15', Missed::marker( 'late', 'b5', 'water change 25 %', '2026-12-14', '2026-12-15' ) );
check_same( '…the copper start\'s carries stay ids', ' · missed:hadcu|b5|copper%20start|2026-12-01|345%2C346', Missed::marker( 'hadcu', 'b5', Missed::COPPER_START, '2026-12-01', '345,346' ) );
check_same( '…taken back names the row', ' · missed:off|#8812', Missed::marker_off( 8812 ) );
$note = 'Not done: test kit empty (Copper test, due 12-14-26)' . $marker;
check_same( 'parsed', array( 'verb' => 'skip', 'water' => 'b5', 'subject' => 'copper test', 'due' => '2026-12-14', 'extra' => '', 'of' => 0 ), Missed::parse( $note ) );
check_same( 'a course subject comes back whole', 'course:metro', Missed::parse( 'No extra dose' . Missed::marker( 'noextra', 's40', 'course:metro', '2026-12-15' ) )['subject'] );
check_same( 'stripped: the sentence alone', 'Not done: test kit empty (Copper test, due 12-14-26)', Missed::strip( $note ) );
check( 'a note without a marker, or with a broken one, is an ordinary note', null === Missed::parse( 'copper test' ) && null === Missed::parse( 'x · missed:maybe|b5|a|2026-12-14' ) && null === Missed::parse( 'x · missed:skip|z5|a|2026-12-14' ) && null === Missed::parse( 'x · missed:skip|b5|a|12-14-26' ) && null === Missed::parse( 'x · missed:off|8812' ) && 'copper test' === Missed::strip( 'copper test' ) );
check( 'a marker note never ticks a step: no key holds " · missed:"', false === strpos( Protocol::tick_key( 'Copper test' ), 'missed:' ) && Protocol::tick_key( $note ) !== 'copper test' );

$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 6 ), array( 'cu@' . d( 5 ) ) );
check( 'the copper test of 12-05 is open on 12-06', 1 === missed( $s, d( 6 ) )['count'] );
$s->clock = '2026-12-06 15:00:00';
$first    = log_on( $s, 5, d( 6 ), 'note', 'Not done: test kit empty (Copper test, due 12-05-26)' . Missed::marker( 'skip', 'b5', 'copper test', d( 5 ) ) );
$m        = missed( $s, d( 6 ) );
check( 'answered "not done": closed, listed under answered lately with its sentence', 0 === $m['count'] && 1 === count( $m['answered'] ) && 'Not done: test kit empty (Copper test, due 12-05-26)' === $m['answered'][0]['text'] );
log_on( $s, 5, d( 6 ), 'note', 'Taken back' . Missed::marker_off( $first ) );
check( 'taken back: open again', 1 === missed( $s, d( 6 ) )['count'] );
log_on( $s, 5, d( 6 ), 'note', 'Done late on 12-06-26 (Copper test, due 12-05-26)' . Missed::marker( 'late', 'b5', 'copper test', d( 5 ), d( 6 ) ) );
check( 'answered again ("done late"): closed', 0 === missed( $s, d( 6 ) )['count'] );
$s2 = fresh();
$a2 = group( $s2, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s2, 5, d( 1 ), d( 6 ), array( 'cu@' . d( 5 ) ) );
log_on( $s2, 5, d( 6 ), 'note', 'x' . Missed::marker( 'skip', 'b6', 'copper test', d( 5 ) ) );
log_on( $s2, 5, d( 6 ), 'note', 'x' . Missed::marker( 'skip', 'b5', 'copper test', d( 4 ) ) );
check( 'an answer naming another water or another day closes nothing', 1 === missed( $s2, d( 6 ) )['count'] );
// A run alert answered "not done" for its due day — for the group the line named (round 3: an answer is stored for
// each group of its line); the run itself still follows the doses.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 6 ), array( 'metro@' . d( 6 ) ) );
log_on( $s, 5, d( 7 ), 'note', 'Not done: out of stock' . Missed::marker( 'skip', 'b5', 'course:metro', d( 6 ), (string) $a ) );
$m = missed( $s, d( 7 ) );
check( 'a run alert answered "not done": closed; the run still one day late', 0 === $m['count'] && 1 === $m['shift'][ $a ] );
// The copper start answered "the water already had copper": closed.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
log_on( $s, 5, d( 2 ), 'note', 'The water already had copper' . Missed::marker( 'hadcu', 'b5', Missed::COPPER_START, d( 1 ), (string) $a ) );
check( 'the copper start answered "the water already had copper": closed', 0 === missed( $s, d( 2 ) )['count'] );

/* ------------------------------------------------------------------ */
echo "13. The option and the plan log it holds\n";

check_same( 'nothing stored: no first day, the finish follows the runs, no plan log', array( 'since' => '', 'reset' => '', 'rules' => array(), 'finish_follows' => true, 'plans' => array(), 'bodies' => array() ), Missed::normalize_option( null ) );
check_same( 'an option from a round-3 build (its plan{} fences) is read without them, and without a notice', array( 'since' => d( 3 ), 'reset' => '', 'rules' => array(), 'finish_follows' => true, 'plans' => array(), 'bodies' => array() ), Missed::normalize_option( array( 'since' => d( 3 ), 'plan' => array( 'b5' => d( 4 ), 't:14 Day CM' => d( 5 ) ) ) ) );
$GLOBALS['fh_options'] = array();
$o = Missed::ensure_since( d( 17 ) );
check( 'the first boot writes since = today, once', d( 17 ) === $o['since'] && d( 17 ) === get_option( Missed::OPTION )['since'] );
$o = Missed::ensure_since( d( 20 ) );
check( '…a later boot keeps it', d( 17 ) === $o['since'] );
check( 'the first day judged: the latest of since and "Count missed steps from today"', d( 17 ) === Missed::fence( $o ) && d( 19 ) === Missed::fence( array( 'since' => d( 17 ), 'reset' => d( 19 ) ) ) );

// The plan log (round 4): the schedule each water had on each day.
$cm   = Protocol::templates()['14 Day CM'];
$cq   = Protocol::templates()['CQ'];
$spa  = static function ( array $steps ) {
	return array(
		'steps'      => $steps,
		'area'       => 'spa',
		'quarantine' => true,
		'type'       => 'system',
		'start'      => '',
	);
};
$opt  = Missed::normalize_option( array( 'since' => d( 1 ) ) );
$bcm  = Missed::plan_body( $spa( $cm ), $opt );
$bcq  = Missed::plan_body( $spa( $cq ), $opt );
$now  = static function ( array $body ) {
	return array( 'b5' => $body + array( 'label' => 'Building 500', 'type' => 'system' ) );
};
$renamed = $cm;
$renamed[3]['label'] = strtoupper( $renamed[3]['label'] );
$renamed[3]['note']  = 'another note';
$late = $cm;
$late[4]['day'] = 4;
check( 'the signature: a label in other letters or a note is the same schedule; a step on another day is not', $bcm['sig'] === Missed::plan_body( $spa( array_reverse( $renamed ) ), $opt )['sig'] && $bcm['sig'] !== Missed::plan_body( $spa( $late ), $opt )['sig'] && $bcm['sig'] !== $bcq['sig'] );
$ruled = Missed::with_rule( $opt, 'metro', array( 'gap' => 2, 'slack' => 4, 'run' => 5 ) );
check( '…a run rule changed is another schedule too (it is judged)', $bcm['sig'] !== Missed::plan_body( $spa( $cm ), $ruled )['sig'] );
$o1 = Missed::with_plans( $opt, $now( $bcm ), d( 5 ) );
check( 'a water seen the first time: logged since ever', array( array( '', $bcm['sig'] ) ) === $o1['plans']['b5']['log'] && isset( $o1['bodies'][ $bcm['sig'] ] ) );
$o2 = Missed::with_plans( $o1, $now( $bcq ), d( 8 ) );
check( 'changed on 12-08: an entry dated 12-08; 12-07 keeps 14 Day CM, 12-08 on is CQ', array( array( '', $bcm['sig'] ), array( d( 8 ), $bcq['sig'] ) ) === $o2['plans']['b5']['log'] && $bcm['sig'] === Missed::plan_at( $o2, 'b5', d( 7 ) )['sig'] && $bcq['sig'] === Missed::plan_at( $o2, 'b5', d( 8 ) )['sig'] && $bcm['sig'] === Missed::plan_at( $o2, 'b5', '2026-01-01' )['sig'] );
check( '…and back the same day: nothing left of it', $o1['plans'] === Missed::with_plans( $o2, $now( $bcm ), d( 8 ) )['plans'] );
$o3 = Missed::with_plans( Missed::with_plans( $o2, $now( $bcm ), d( 11 ) ), $now( $bcq ), d( 11 ) );
check( '…changed back on 12-11 and again the same day: the last of the day wins (CQ goes on)', $o2['plans'] === $o3['plans'] );
$o4 = Missed::with_plans( $o2, $now( $bcm ), d( 11 ) );
check( 'three days on CQ and back: 12-08 … 12-10 judged on CQ, 12-11 on 14 Day CM', $bcq['sig'] === Missed::plan_at( $o4, 'b5', d( 10 ) )['sig'] && $bcm['sig'] === Missed::plan_at( $o4, 'b5', d( 11 ) )['sig'] );
check( 'a screen reading a day before the last change writes nothing', $o2['plans'] === Missed::with_plans( $o2, $now( $bcm ), d( 6 ) )['plans'] );
$pruned = Missed::with_plans( $o4, $now( $bcm ), d( 30 ), d( 9 ) );
check( 'pruned to the earliest day an open group can reach (12-09): the entry in force then is kept', array( array( d( 8 ), $bcq['sig'] ), array( d( 11 ), $bcm['sig'] ) ) === $pruned['plans']['b5']['log'] );
$gone = $o4;
$gone['plans']['s7'] = array( 'label' => 'TEMP 1 · 901', 'type' => 'temp', 'log' => array( array( '', $bcq['sig'] ) ) );
check( 'a water gone is dropped once no open group stood in it; kept while one did', ! isset( Missed::with_plans( $gone, $now( $bcm ), d( 30 ), d( 9 ) )['plans']['s7'] ) && isset( Missed::with_plans( $gone, $now( $bcm ), d( 30 ), d( 9 ), array( 's7' ) )['plans']['s7'] ) );
check( '…and the bodies no entry names go', array( $bcm['sig'] ) === array_keys( Missed::with_plans( $o1, $now( $bcm ), d( 30 ), d( 9 ) )['bodies'] ) );

// The saves that record it (the AJAX handlers are not run here: read from the source).
$GLOBALS['fh_options'] = array();
$fresh_store           = new Fake_Store();
Missed::note_plans( $fresh_store, d( 12 ), $protocols );
$stored = get_option( Missed::OPTION );
check( 'Missed::note_plans(): the first day judged and every water\'s schedule, since ever', d( 12 ) === $stored['since'] && isset( $stored['plans']['b5'], $stored['plans']['b6'] ) && '' === $stored['plans']['b5']['log'][0][0] );
$src = file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-settings.php' );
check( 'Settings → Schedules records the schedules before and after a change', false !== strpos( $src, "self::note_plans( \$store ); // The schedules as they were" ) && false !== strpos( $src, "self::note_plans( \$store ); // And as they are from today." ) );
check( 'Settings → Layout records a building whose schedule or area changed, before and after', false !== strpos( $src, "self::note_plans( \$store ); // The schedule it had" ) && false !== strpos( $src, "self::note_plans( \$store ); // From today on, the new one." ) );
$src = file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-temp-tanks.php' );
check( 'a temporary tank\'s day 1 or steps changed: recorded before and after', 4 === substr_count( $src, 'Missed::note_plans( $store,' ) );
check( 'the fences of round 3 are gone', ! method_exists( Missed::class, 'mark_plan' ) && ! method_exists( Missed::class, 'with_plan' ) && ! method_exists( Missed::class, 'protocol_fences' ) && ! method_exists( Settings::class, 'fence_missed' ) );

/* ------------------------------------------------------------------ */
echo "14. effective_steps() and copper_start() on their own\n";

$cm  = Protocol::templates()['14 Day CM'];
$eff = Missed::effective_steps( $cm, array( 'metro', $fk ), 0, 16 );
check( 'shift 0: only the run steps are taken out', count( $cm ) - 3 === count( $eff ) && array_values( array_filter( $cm, static function ( $st ) use ( $fk ) { return ! Courses::names_only( $st, 'metro' ) && ! Courses::names_only( $st, $fk ); } ) ) === $eff );
$eff = array_column( Missed::effective_steps( $cm, array( 'metro' ), 2, 16 ), null, 'label' );
check( 'shift 2: the bath day 18, the copper test until 17; the fluke doses (not a run here) and copper days stay', 18 === $eff['Bath, then move to the Clean Room']['day'] && 17 === $eff['Copper test']['until'] && 14 === $eff[ $cm[6]['label'] ]['day'] && 1 === $eff['Copper Power to 2.0']['day'] && null === $eff['Feed']['until'] );
$cs = Missed::copper_start( array( 'start' => d( 1 ) ), array( d( 1 ) => array( array( 'kind' => 'copper', 'value' => 1.9 ) ), '2026-11-30' => array( array( 'kind' => 'copper', 'value' => 2.31 ) ) ), 2.0, d( 2 ) );
check( 'copper_start(): held, with the last reading on or before S', 'held' === $cs['state'] && array( 'value' => 1.9, 'date' => d( 1 ) ) === $cs['last_reading'] && '' === $cs['went_in'] && 1 === $cs['days'] );
$cs = Missed::copper_start( array( 'start' => d( 3 ) ), array(), 2.0, d( 2 ) );
check( '…a QT start still to come: waiting', 'waiting' === $cs['state'] );

fh_finish();
