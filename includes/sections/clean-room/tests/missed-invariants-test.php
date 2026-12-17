<?php
/**
 * Missed steps (0.46.39, round 3): the invariants, checked every morning
 * of random quarantines, and the seven faults of round 2 and the faults
 * the checks of round 3 found (Part A2: a fact judged on the schedule of
 * the water and day it is about) as small cases worked by hand.
 *
 * The invariants (I1–I8, as the round-3 brief names them):
 * - I1 every group whose run is broken, or red on its last day, and not
 *   answered, is covered by exactly one listed line of that kind, until
 *   answered or it leaves quarantine ("Count missed steps from today"
 *   excepted: it takes red lines out by itself);
 *   and a red run line not answered stays listed, however its group moves
 *   (into water whose schedule has no such run too), until a dose of it is
 *   logged;
 * - I2 the ids on a screen are unique (desk, phone, the room read);
 * - I3 every listed line has an answer that is accepted; an accepted
 *   answer closes or changes that line; the same press again is refused
 *   and writes nothing;
 * - I4 every row an answer writes is in a water its group stood in on the
 *   row's day (a dated row: every group of the line; the answer note,
 *   written today: a water one of them stands in today);
 * - I5 a held group is listed, in one line, every day until an answer
 *   other than "QT starts later"; after that answer it is never held
 *   again, however it moves;
 * - I6 these presses change no walk, shift, hold, finish day or dose
 *   words: a schedule template saved unchanged, a building's schedule
 *   changed and changed back, "Count missed steps from today", a later
 *   bag, Received or the QT start retyped to the same day;
 * - I7 a one-day line listed yesterday and not answered is listed today,
 *   unless it was logged, its groups left quarantine, it passed the
 *   look-back, or something that moves the alert line was pressed;
 * - I8 with nothing missed, nothing is listed (the golden tests hold the
 *   payloads).
 *
 * The worlds are invented: Spa 500 (b5, tanks 511–513) on 14 Day CM and
 * Spa 600 (b6, 611, 621) on 14 Day CM, 14 Day CF, CQ or Trifecta, the
 * temporary tank 901 set up for quarantine on 14 Day CM, Tank 121 in the
 * Clean Room. Groups come in on random days,
 * some typed in late, some with no copper on their first day; each day
 * the To do is done with a few steps left out; groups move between the
 * two Spas, into and out of the temporary tank, and to the Clean Room.
 * Each world is the same every run (its seed).
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-invariants-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Layout;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;
use FisHotel\Misc\Sections\Clean_Room\Todo;

$GLOBALS['fh_user_caps'][ \FisHotel\Misc\Sections\Clean_Room\Clean_Room::SETTINGS_CAPABILITY ] = array( 8 );

/** The template the Spas run (they run the default). */
function inv_template( $s, $bid ) {
	global $protocols;
	return 't:' . Protocol::template_for( $s->buildings[ $bid ], $protocols );
}

/** Ids of the lines of a read. */
function inv_ids( array $m ) {
	return array_map( 'strval', array_column( (array) $m['items'], 'id' ) );
}

/** The line of an id ('' none). */
function inv_line( array $m, $id ) {
	foreach ( (array) $m['items'] as $item ) {
		if ( (string) $item['id'] === (string) $id ) {
			return $item;
		}
	}
	return null;
}

/** The water a log row is in ('b5', 's3'). */
function inv_row_water( $s, array $row ) {
	$tank = (int) ( $row['tank_id'] ?? 0 );
	if ( $tank > 0 ) {
		$t = $s->tanks[ $tank ] ?? null;
		if ( null === $t ) {
			return '';
		}
		return Layout::is_slot( $t ) ? 's' . (int) ( $row['setup_id'] ?? 0 ) : 'b' . (int) $t['building_id'];
	}
	return 'b' . (int) ( $row['building_id'] ?? 0 );
}

/** A group's timeline as Missed reads it (events up to the day). */
function inv_timeline( $s, $stay_id, $day ) {
	global $settings;
	$stay = $s->stay( (int) $stay_id, $day, $settings );
	if ( ! $stay ) {
		return array();
	}
	$events = array();
	foreach ( $s->clock_events( array( (int) $stay_id ) ) as $e ) {
		if ( strcmp( Replay::event_day( $e, 'UTC' ), $day ) <= 0 ) {
			$events[] = $e;
		}
	}
	return Missed::timeline( $stay, $events, array_values( $s->tanks() ), 'UTC' );
}

/** Whether a group stands in quarantine water today (open, alive, a Spa tank or a quarantine slot). */
function inv_in_qt( $s, $stay_id, $day ) {
	global $settings;
	$stay = $s->stay( (int) $stay_id, $day, $settings );
	if ( ! $stay || 'in_qt' !== (string) ( $stay['status'] ?? '' ) || (int) ( $stay['qty_live'] ?? 0 ) <= 0 ) {
		return false;
	}
	$tank = $s->tank( (int) $stay['tank_id'] );
	if ( ! $tank ) {
		return false;
	}
	if ( Layout::is_slot( $tank ) ) {
		return ! empty( $tank['setup'] ) && Temp_Tanks::KIND_QUARANTINE === Temp_Tanks::kind( $tank['setup']['kind'] ?? '' );
	}
	return 'spa' === (string) ( $tank['building']['area'] ?? '' );
}

/** Everything a write may change. */
function inv_hash( $s ) {
	return md5( serialize( array( $s->logs, $s->events, $s->stays, $s->setups, get_option( Missed::OPTION ) ) ) );
}

/** What no press of I6 may change: every walk, shift, hold, finish day and the steps (dose words) of today. */
function inv_facts( array $m ) {
	$out          = plan_facts( $m );
	$out['moves'] = $m['moves'];
	ksort( $out );
	return $out;
}

/** The answer an offer is pressed with. */
function inv_raw( array $item, array $offer ) {
	$raw = array(
		'verb' => $offer['verb'],
		'id'   => $item['id'],
		'sig'  => Missed::sig( $item ),
	);
	if ( null !== $offer['date'] ) {
		$raw['date'] = $offer['date']['value'];
	}
	if ( null !== $offer['amount'] ) {
		$raw['amount'] = empty( $offer['amount']['optional'] ) || mt_rand( 0, 1 ) ? '5' : '';
		$raw['unit']   = (string) $offer['amount']['unit'];
	}
	if ( ! empty( $offer['value'] ) ) {
		$raw['value'] = '2.4';
	}
	if ( ! empty( $offer['reason'] ) ) {
		$raw['reason'] = 'pump was down';
	}
	return $raw;
}

/** Missed::answer() at 3 PM of the day. */
function inv_press( $s, $day, array $raw ) {
	global $base, $settings, $protocols;
	$s->clock = $day . ' 15:00:00';
	return Missed::answer( $s, $raw, $base, $day, $settings, $protocols );
}

/** The ids the desk's To do and the phone's red box show. */
function inv_places( $s, $day ) {
	global $settings, $protocols;
	$room = $s->room( $day, $settings, $protocols );
	$desk = isset( $room['todo']['missed'] ) && is_array( $room['todo']['missed'] ) ? $room['todo']['missed'] : array( 'items' => array() );
	return array(
		'desk'  => inv_ids( $desk ),
		'phone' => array_map( 'strval', array_column( (array) ( Missed::screen( $desk, $day, $settings )['items'] ?? array() ), 'id' ) ),
		'room'  => $room,
	);
}

/** What a world did, day by day, when FH_INV_TRACE is set (by hand only). */
function inv_trace( $line ) {
	if ( getenv( 'FH_INV_TRACE' ) ) {
		echo '    · ' . $line . "\n";
	}
}

/* ================================================================== */
/*  Invariant breaks: counted, the first few shown                     */
/* ================================================================== */
$INV = array();
function inv_break( $kind, $detail ) {
	global $INV;
	if ( ! isset( $INV[ $kind ] ) ) {
		$INV[ $kind ] = array();
	}
	if ( count( $INV[ $kind ] ) < 4 ) {
		$INV[ $kind ][] = $detail;
	} else {
		$INV[ $kind ][4] = ( $INV[ $kind ][4] ?? 0 ) + 1;
	}
	$GLOBALS['INV_N'][ $kind ] = ( $GLOBALS['INV_N'][ $kind ] ?? 0 ) + 1;
}

/* ================================================================== */
/*  Part A — the seven faults of round 2, worked by hand               */
/* ================================================================== */
// Spa 500 (b5) and Spa 600 (b6) run 14 Day CM. A group checked in on 12-01-26 is day 1, so day N = 12-N-26:
// copper to 2.0 day 1, to 2.4 day 2, copper test days 2–15, Metronidazole days 2, 4 … 12 (5 in a run, every other
// day, 3 apart still holds), the fluke treatment days 8 and 14, the bath and move day 16. Installed 11-01-26.

echo "A1. A template saved with nothing changed never heals a broken run (FUZZ-2 TS)\n";
// Metro 12-02 and 12-04 given, 12-06 not: 12-04 + 3 = 12-07 was the last day it held, so on 12-08 the run is broken.
// The next dose (12-08 at the earliest) starts a new run: 08, 10, 12, 14, 16 against the planned 5th on 12-10 → the
// finish moves 6 days (bath 12-16 → 12-22). Saving the template on 12-08 changes none of that.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
$before = m( $s, d( 8 ) );
Missed::mark_plan( array( inv_template( $s, 5 ) ), d( 8 ) );
$after = m( $s, d( 8 ) );
check( 'on 12-08: broken, shift 6, one red line', 'broken' === walk( $before, 'b5', 'metro', $g )['state'] && 6 === $before['shift'][ $g ] && 1 === $before['count'], json_encode( texts( $before ) ) );
check_same( '…the template saved unchanged: walk, shift, finish and words the same', inv_facts( $before ), inv_facts( $after ) );
check_same( '…and the red line stays', inv_ids( $before ), inv_ids( $after ) );

echo "A2. The same Save never ends a hold (FUZZ-2 HS, HS2)\n";
// No copper on 12-01, its QT start: held from 12-02, one line, every day, until answered.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
Missed::mark_plan( array( inv_template( $s, 5 ) ), d( 8 ) );
$m8 = m( $s, d( 8 ) );
$m9 = m( $s, d( 9 ) );
check( 'held on 12-08 after the Save and on 12-09, one line each day', array( $g ) === $m8['held'] && array( $g ) === $m9['held'] && 1 === $m8['count'] && 1 === $m9['count'], json_encode( array( $m8['held'], $m9['held'], texts( $m9 ) ) ) );
// Held in Building 600 (its QT start day there), moved to 500 on 12-03; Building 600's schedule changed and changed
// back on 12-09: still held on 12-10, one line, nothing listed for the days it was held.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 511, d( 3 ) );
Missed::mark_plan( array( 'b6' ), d( 9 ) );
$m = m( $s, d( 10 ) );
check( 'Building 600\'s schedule changed and back on 12-09: still held on 12-10, one line', array( $g ) === $m['held'] && 1 === $m['count'], json_encode( texts( $m ) ) );

echo "A3. One group's \"Not done\" never hides another group's break in the same water (REVIEW-2 p9, FUZZ-2 G2)\n";
// Group A (511, day 1 = 12-01) never gets Metronidazole: dose 1 due 12-02, holds to 12-03, broken 12-04 — answered
// "Not done" on 12-04. Group B comes into 512 on 12-05 (its day 1, copper in): its dose 1 is due 12-06 (its day 2),
// the last day it holds is 12-07 (red), and on 12-08 B's run is broken. Both must be listed, for B.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 4 ), array(), false );
$it = null;
foreach ( m( $s, d( 4 ) )['items'] as $i ) {
	$it = 'run' === $i['kind'] && 'metro' === $i['med'] ? $i : $it;
}
$r = null !== $it ? answer( $s, d( 4 ), $it, 'skip', array( 'reason' => 'out of stock' ) ) : array();
check( 'A\'s broken Metronidazole line answered "Not done" on 12-04', isset( $r['message'] ), json_encode( $r ) );
$s->clock = d( 5 ) . ' 08:00:00';
$b        = group( $s, 512, 'Test Blenny', 2, d( 5 ) );
cu_dose( $s, 5, d( 5 ) );
perfect( $s, 5, d( 1 ), d( 5 ), d( 7 ), array(), false );
cu_dose( $s, 5, d( 6 ) );
$runs = static function ( array $m, $state ) use ( $b ) {
	$out = array();
	foreach ( $m['items'] as $i ) {
		if ( 'run' === $i['kind'] && 'metro' === $i['med'] && $state === $i['state'] && in_array( $b, $i['groups'], true ) ) {
			$out[] = $i;
		}
	}
	return $out;
};
check( '12-07: one red line for B\'s dose 1 (due 12-06, last day 12-07)', 1 === count( $runs( m( $s, d( 7 ) ), 'last_day' ) ), json_encode( texts( m( $s, d( 7 ) ) ) ) );
check( '12-08: one broken line for B (A\'s answer stays A\'s)', 1 === count( $runs( m( $s, d( 8 ) ), 'broken' ) ), json_encode( texts( m( $s, d( 8 ) ) ) ) );

echo "A4. Two groups held from one day, one moved: two lines, two ids, each answered (REVIEW-2 p7, FUZZ-2 H2)\n";
// 611 and 621 (both Spa 600) start 12-01 with no copper; 621's group moves to 511 on 12-03. On 12-04 each is held:
// two lines (they stand in different water now), each with an id of its own, each answerable.
$s  = fresh();
$g1 = group( $s, 611, 'Test Goby', 3, d( 1 ) );
$g2 = group( $s, 621, 'Test Blenny', 3, d( 1 ) );
move( $s, $g2, 621, 511, d( 3 ) );
$m   = m( $s, d( 4 ) );
$ids = inv_ids( $m );
check( 'two copper-start lines with two ids', 2 === count( $ids ) && count( array_unique( $ids ) ) === 2, json_encode( $ids ) );
$ok = 0;
foreach ( $m['items'] as $i ) {
	$fresh_item = inv_line( m( $s, d( 4 ) ), $i['id'] );
	$r          = null !== $fresh_item ? answer( $s, d( 4 ), $fresh_item, 'qt_today' ) : array( 'error' => 'gone' );
	$ok        += isset( $r['message'] ) ? 1 : 0;
}
check( '…"QT starts today" accepted on each line', 2 === $ok );

echo "A5. \"The water already had copper\" keeps counting after the group moves again (REVIEW-2 p2 H1)\n";
// The group came into 611 and was moved to 511 on 12-01 (its QT start): no copper in either water that day, a
// reading of 2.40 in Spa 500 on 11-30. Held on 12-02; answered "the water already had copper" on 12-02; moved back to
// 611 on 12-03: not held on 12-03 or 12-04.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 511, d( 1 ) );
cu_read( $s, 5, d( 0 ), 2.4 );
$it = item_of( m( $s, d( 2 ) ), 'copper_start' );
$r  = null !== $it ? answer( $s, d( 2 ), $it, 'hadcu' ) : array();
check( 'answered on 12-02', isset( $r['message'] ), json_encode( $r ) );
move( $s, $g, 511, 611, d( 3 ) );
check( 'moved back to 611 on 12-03: not held on 12-03 nor 12-04', array() === m( $s, d( 3 ) )['held'] && array() === m( $s, d( 4 ) )['held'], json_encode( texts( m( $s, d( 4 ) ) ) ) );

echo "A6. A missed one-day step stays listed when the group moves to the other Spa (REVIEW-2 p1 M1)\n";
// In 611 from 12-01, everything done but the copper reading of 12-05. Moved to 511 on 12-06 morning, everything done
// there. The 12-05 reading is listed on 12-06, 12-07 and 12-08 — under Spa 500, where the group is — until answered.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
perfect( $s, 6, d( 1 ), d( 1 ), d( 5 ), array( 'cu@' . d( 5 ) ) );
move( $s, $g, 611, 511, d( 6 ) );
perfect( $s, 5, d( 1 ), d( 6 ), d( 7 ) );
$seen = array();
foreach ( array( 6, 7, 8 ) as $n ) {
	$seen[] = implode( ',', inv_ids( m( $s, d( $n ) ) ) );
}
check( 'the 12-05 reading listed on 12-06, 12-07, 12-08 (same id each day)', 1 === count( array_unique( $seen ) ) && false !== strpos( $seen[0], 'copper test|' . d( 5 ) ), json_encode( $seen ) );
$it = inv_line( m( $s, d( 8 ) ), explode( ',', $seen[0] )[0] );
check( '…listed under Spa 500 and naming Spa 600', null !== $it && 'b5' === $it['water'] && false !== strpos( $it['text'], 'Building 600' ), json_encode( $it ) );

echo "A7. \"Copper went in on this day\" writes in the water the group stood in that day (REVIEW-2 p5, FUZZ-2 QO)\n";
// Held: QT start 12-01 in 611 (Spa 600) with no copper; moved to 511 (Spa 500) on 12-03. On 12-05 the answer
// "copper went in on 12-04", 5 ml: the group stood in Spa 500 on 12-04, so the dose is written in Spa 500 on 12-04,
// the QT start is 12-04, and the group is not held on 12-05 or 12-06.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 511, d( 3 ) );
$it = item_of( m( $s, d( 5 ) ), 'copper_start' );
$n0 = count( $s->logs );
$r  = null !== $it ? answer( $s, d( 5 ), $it, 'qt_on', array( 'date' => d( 4 ), 'amount' => '5', 'unit' => 'ml' ) ) : array();
$new = array_slice( array_values( $s->logs ), $n0 );
$cu  = array_values( array_filter( $new, static function ( $row ) { return 'dose' === $row['kind']; } ) );
check( 'accepted; the copper dose is written in Spa 500 on 12-04', isset( $r['message'] ) && 1 === count( $cu ) && 5 === (int) $cu[0]['building_id'] && 0 === strpos( (string) $cu[0]['logged_at'], d( 4 ) ), json_encode( array( $r, $cu ) ) );
check( '…QT start 12-04; not held on 12-05 nor 12-06', d( 4 ) === $s->stay( $g, d( 5 ), $settings )['qt_start_date'] && array() === m( $s, d( 5 ) )['held'] && array() === m( $s, d( 6 ) )['held'] );

/* ================================================================== */
/*  Part A2 — round 3's checks: a fact is judged in the water and on    */
/*  the plan of the day it is about, never of the water it is in now    */
/* ================================================================== */

/** Everything the To do asks on a day, done (the shop's work with nothing left out). */
function inv_all( $s, $day ) {
	global $settings, $protocols;
	$s->clock = $day . ' 15:00:00';
	inv_work( $s, $day, $s->room( $day, $settings, $protocols ), 1.0, 1.0 );
}

/** The run lines of a medication that cover a group: "subject|due" each. */
function inv_runs( array $m, $stay, $med ) {
	$out = array();
	foreach ( $m['items'] as $item ) {
		if ( 'run' === $item['kind'] && $med === $item['med'] && in_array( (int) $stay, array_map( 'intval', $item['groups'] ), true ) ) {
			$out[] = $item['subject'] . '|' . $item['due'];
		}
	}
	return $out;
}

/** Building 600's schedule (a template name; '' = the default 14 Day CM), set before anything happened. */
function inv_b6( $s, $template ) {
	$s->buildings[6]['schedule'] = $template;
	Missed::mark_plan( array( 'b6' ), '2026-11-02' );
}

echo "A8. A hold is judged in its QT start day's water, never the water it stands in now (REVIEW-3 MUST-1, READY-3 W9)\n";
// Building 600 on Trifecta (it starts without copper). The group came into 611 and was moved to 511 on 12-01 (its QT
// start), no copper anywhere: Building 500 starts with copper, so it is held — every day, one line, however it moves.
$s = fresh();
inv_b6( $s, 'Trifecta' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 511, d( 1 ) );
$seen = array( 2 => m( $s, d( 2 ) ) );
move( $s, $g, 511, 621, d( 3 ) );
$seen[3] = m( $s, d( 3 ) );
$seen[4] = m( $s, d( 4 ) );
move( $s, $g, 621, 512, d( 5 ) );
$seen[5] = m( $s, d( 5 ) );
$ok      = true;
foreach ( $seen as $n => $m ) {
	$ok = $ok && array( $g ) === $m['held'] && 1 === count( array_filter( $m['items'], static function ( $i ) { return 'copper_start' === $i['kind']; } ) );
}
check( 'held on 12-02 (in 500), 12-03 and 12-04 (moved to Trifecta 600), 12-05 (back in 500): one line each day', $ok, json_encode( array_map( static function ( $m ) { return array( $m['held'], texts( $m ) ); }, $seen ) ) );
check( '…and nothing of the days it was held is listed', 1 === $seen[4]['count'], json_encode( texts( $seen[4] ) ) );
// The reverse: into 511 and moved to 611 the same day: held in 600 too, and still after it moves back to 500.
$s = fresh();
inv_b6( $s, 'Trifecta' );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 511, 611, d( 1 ) );
$m2 = m( $s, d( 2 ) );
move( $s, $g, 611, 512, d( 3 ) );
$m3 = m( $s, d( 3 ) );
check( 'into 500 and on to Trifecta 600 on its QT start: held in 600 on 12-02 and in 500 on 12-03', array( $g ) === $m2['held'] && array( $g ) === $m3['held'], json_encode( array( texts( $m2 ), texts( $m3 ) ) ) );

echo "A9. A run's red line stays when the group moves into water whose schedule has no such run (REVIEW-3 MUST-2, FUZZ-3 R3W, READY-3 W8)\n";
// Building 600 on 14 Day CF or CQ (no Metronidazole run). In 511 from 12-01, everything done but Metronidazole on 12-06
// and 12-08: on 12-10 the run is broken (due 12-06). Moved to 611 on 12-10: the line stays, unanswered, and the
// bath day it put in force stays (12-24); answered "Not done", it goes.
foreach ( array( '14 Day CF', 'CQ' ) as $tpl ) {
	$s = fresh();
	inv_b6( $s, $tpl );
	$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
	$before = m( $s, d( 10 ) );
	move( $s, $g, 511, 611, d( 10 ) );
	$after = array( m( $s, d( 10 ) ), m( $s, d( 11 ) ), m( $s, d( 14 ) ) );
	$want  = array( 'broken:metro|' . d( 6 ) );
	$ok    = $want === inv_runs( $before, $g, 'metro' );
	foreach ( $after as $m ) {
		$ok = $ok && $want === inv_runs( $m, $g, 'metro' ) && 8 === (int) ( $m['shift'][ $g ] ?? 0 );
	}
	check( "Building 600 on $tpl: the broken Metronidazole line of 12-06 listed on 12-10 before and after the move, 12-11 and 12-14; shift 8", $ok, json_encode( array_map( static function ( $m ) { return array( $m['shift'], texts( $m ) ); }, $after ) ) );
	$it = null;
	foreach ( $after[1]['items'] as $i ) {
		$it = 'run' === $i['kind'] && 'metro' === $i['med'] ? $i : $it;
	}
	check( '…it names Building 500, where it was due', null !== $it && false !== strpos( $it['text'], 'Building 500' ), json_encode( $it ) );
	$r = null !== $it ? answer( $s, d( 11 ), $it, 'skip', array( 'reason' => 'out of stock' ) ) : array();
	check( '…answered "Not done" on 12-11: gone on 12-12', isset( $r['message'] ) && array() === inv_runs( m( $s, d( 12 ) ), $g, 'metro' ), json_encode( array( $r, texts( m( $s, d( 12 ) ) ) ) ) );
}
// The last day: Metronidazole of 12-08 missed, red on 12-09 (the last day it holds), moved to 611 on 12-09: on 12-10
// it is still listed (now broken, as it would be in Building 500).
$s = fresh();
inv_b6( $s, '14 Day CF' );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 8 ), array( 'metro@' . d( 8 ) ) );
$m9 = m( $s, d( 9 ) );
move( $s, $g, 511, 611, d( 9 ) );
$m10 = m( $s, d( 10 ) );
check( 'the dose of 12-08: red on 12-09, still listed on 12-10 after the move', array( 'course:metro|' . d( 8 ) ) === inv_runs( $m9, $g, 'metro' ) && array( 'broken:metro|' . d( 8 ) ) === inv_runs( $m10, $g, 'metro' ), json_encode( array( texts( $m9 ), texts( $m10 ) ) ) );
// A run that was on time when the group moved is never red for a dose the new water's To do never asked.
$s = fresh();
inv_b6( $s, 'CQ' );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 5 ) );
move( $s, $g, 511, 611, d( 5 ) );
check( 'on time when moved to CQ 600 on 12-05: no Metronidazole line on 12-09 or 12-15', array() === inv_runs( m( $s, d( 9 ) ), $g, 'metro' ) && array() === inv_runs( m( $s, d( 15 ) ), $g, 'metro' ), json_encode( texts( m( $s, d( 15 ) ) ) ) );

echo "A10. A copper test missed in the temporary tank stays listed when the group leaves it (REVIEW-3 MUST-3)\n";
// TEMP 1 · 901 on 14 Day CM from 12-01, its runs never given (its finish moves, so its copper tests run past day 15).
// Test Blenny comes from 511 into the tank on 12-20; the tests of 12-20 and 12-21 are not logged. Moved out to 621 on
// 12-22: both stay listed on 12-22 and 12-23.
$s        = fresh();
$s->clock = d( 1 ) . ' 07:30:00';
Front_Desk::perform( 'setup', array( 'store' => $s, 'settings' => $settings, 'today' => d( 1 ), 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => '14 Day CM', 'start_date' => d( 1 ) ) );
$t = $s->tank_by_number( 901 );
$a = group( $s, 901, 'Test Goby', 3, d( 1 ) );
$s->log_tank( $t['id'], array( 'kind' => 'dose', 'value' => 30, 'note' => Protocol::dose_text( 'copper', 30, 'ml' ), 'logged_at' => Store::site_noon_utc( d( 1 ) ) ) );
move( $s, $a, 901, 611, d( 2 ) );
perfect( $s, 6, d( 1 ), d( 1 ), d( 23 ) );
$b = group( $s, 511, 'Test Blenny', 2, d( 10 ) );
perfect( $s, 5, d( 10 ), d( 10 ), d( 23 ) );
move( $s, $b, 511, 901, d( 20 ) );
$tests = static function ( array $m ) {
	return array_values( array_filter( inv_ids( $m ), static function ( $id ) { return false !== strpos( $id, '|copper test|' ); } ) );
};
$in = $tests( m( $s, d( 22 ) ) );
move( $s, $b, 901, 621, d( 22 ) );
$out = array( $tests( m( $s, d( 22 ) ) ), $tests( m( $s, d( 23 ) ) ) );
$want = array( 's1|copper test|' . d( 20 ), 's1|copper test|' . d( 21 ) );
check( 'the tank\'s tests of 12-20 and 12-21 listed on 12-22 in the tank, and after the move on 12-22 and 12-23', $want === array_values( array_intersect( $in, $want ) ) && $want === array_values( array_intersect( $out[0], $want ) ) && $want === array_values( array_intersect( $out[1], $want ) ), json_encode( array( $in, $out ) ) );

echo "A11. Missed one-day steps of a water stay listed after a move, on that water's shift (FUZZ-3 R3V)\n";
// No Metronidazole or fluke treatment ever in 511: the runs wait, the finish moves, the copper tests run on past
// day 15. The tests of 12-16 and 12-17 not logged; moved to 611 (CQ) on 12-18: on 12-19 all four lines are listed.
$s = fresh();
inv_b6( $s, 'CQ' );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 15 ), array(), false ); // The finish moved: the tests of 12-16 and 12-17 are asked too.
$m18 = m( $s, d( 18 ) );
move( $s, $g, 511, 611, d( 18 ) );
$m19 = m( $s, d( 19 ) );
// (Its copper test of 12-18 in Building 600, the day it came, is that water's own: not logged here, so listed too.)
$fact = static function ( $id ) {
	return substr( $id, strpos( $id, '|' ) );
};
check( '12-18 before the move: four lines; 12-19 after it: the same four still listed', 4 === $m18['count'] && array() === array_diff( array_map( $fact, inv_ids( $m18 ) ), array_map( $fact, inv_ids( $m19 ) ) ), json_encode( array( texts( $m18 ), texts( $m19 ) ) ) );
check( '…and the shift stays', (int) $m18['shift'][ $g ] === (int) ( $m19['shift'][ $g ] ?? -1 ), json_encode( array( $m18['shift'], $m19['shift'] ) ) );

echo "A12. Done is done: a group that finished in CQ water is judged for nothing more when it moves (FUZZ-3 R3X)\n";
// The whole QT in 611 on CQ (no runs), everything done; its bath day (12-16) passes; moved to 511 (14 Day CM) on
// 12-18, back to 611 on 12-20: nothing listed on 12-19, 12-20, 12-21, and its finish stays.
$s = fresh();
inv_b6( $s, 'CQ' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 17; $n++ ) {
	inv_all( $s, d( $n ) );
}
$m17 = m( $s, d( 17 ) );
move( $s, $g, 611, 511, d( 18 ) );
inv_all( $s, d( 18 ) );
$m19 = m( $s, d( 19 ) );
inv_all( $s, d( 19 ) );
$m20 = m( $s, d( 20 ) );
move( $s, $g, 511, 611, d( 20 ) );
$m21 = m( $s, d( 21 ) );
check( 'nothing listed on 12-17, 12-19, 12-20, 12-21', 0 === $m17['count'] + $m19['count'] + $m20['count'] + $m21['count'], json_encode( array( texts( $m19 ), texts( $m20 ), texts( $m21 ) ) ) );
check( '…and the shift stays 0 in Building 500', 0 === (int) ( $m19['shift'][ $g ] ?? 0 ) && 0 === (int) ( $m20['shift'][ $g ] ?? 0 ), json_encode( array( $m19['shift'], $m20['shift'] ) ) );

echo "A13. The steps of the bath and move day itself are judged (FUZZ-3 R3Y)\n";
// 14 Day CF in 611 (no runs), everything done to 12-14; on 12-15 the To do asks the copper test (and the move); not
// logged: listed on 12-16 and 12-17.
$s = fresh();
inv_b6( $s, '14 Day CF' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 14; $n++ ) {
	inv_all( $s, d( $n ) );
}
$want = 'b6|copper test|' . d( 15 );
check( 'the copper test of 12-15 listed on 12-16 and 12-17', in_array( $want, inv_ids( m( $s, d( 16 ) ) ), true ) && in_array( $want, inv_ids( m( $s, d( 17 ) ) ), true ), json_encode( array( texts( m( $s, d( 16 ) ) ), texts( m( $s, d( 17 ) ) ) ) ) );

echo "A14. A held group in water dosed for others stays held past its bath day, a Save pressed or not (FUZZ-3 R3Z, decided)\n";
// 512's group came in with 511's on 12-01, no copper on its QT start: held. Building 500 is dosed for 511's group on
// every day of the plan (those doses would count for it too). On 12-20 the template is saved unchanged: still held on
// 12-20 and 12-21, one line. (A schedule that really changed after a group finished is read against the new plan,
// as ROUND-3 T2.4 says: the plan fences are never read by the copper-start check, T2.6.)
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$g = group( $s, 512, 'Test Blenny', 2, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 2 ), d( 19 ), array(), true );
$before = m( $s, d( 20 ) );
Missed::mark_plan( array( inv_template( $s, 5 ) ), d( 20 ) );
$after = array( m( $s, d( 20 ) ), m( $s, d( 21 ) ) );
check( 'held on 12-20 before and after the Save, and on 12-21', in_array( $g, $before['held'], true ) && in_array( $g, $after[0]['held'], true ) && in_array( $g, $after[1]['held'], true ), json_encode( array( $before['held'], $after[0]['held'], $after[1]['held'] ) ) );
check_same( '…the Save changes no walk, shift or hold', inv_facts( $before ), inv_facts( $after[0] ) );

echo "A15. Done is done on a schedule with no move step: Trifecta ends on its last step's day (FUZZ-3 R3X family)\n";
// The whole of Trifecta in 611 (its last step on day 15, 12-15), everything done; moved to 511 (14 Day CM) on 12-18:
// nothing listed on 12-19 or 12-22, and its To do there asks no Metronidazole or fluke treatment.
$s = fresh();
inv_b6( $s, 'Trifecta' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 17; $n++ ) {
	inv_all( $s, d( $n ) );
}
move( $s, $g, 611, 511, d( 18 ) );
$m19 = m( $s, d( 19 ) );
$m22 = m( $s, d( 22 ) );
check( 'nothing listed on 12-19 nor 12-22; no run dose asked', 0 === $m19['count'] + $m22['count'] && null === line_of( $m19, $g, 'metro' ) && null === line_of( $m22, $g, $fk ), json_encode( array( texts( $m19 ), texts( $m22 ), $m22['todo_steps'][ $g ] ?? null ) ) );

/* ================================================================== */
/*  Part B — random quarantines                                        */
/* ================================================================== */
// 32 worlds in CI (about 20 seconds); FH_INV_WORLDS / FH_INV_FROM run more by hand.
define( 'INV_WORLDS', max( 1, (int) ( getenv( 'FH_INV_WORLDS' ) ?: 32 ) ) );
define( 'INV_FROM', max( 1, (int) ( getenv( 'FH_INV_FROM' ) ?: 1 ) ) );
const INV_DAYS = 24;

/** Today's To do done (all but what $p leaves out), as the shop would: a dose logged, a reading, or a tick. */
function inv_work( $s, $day, array $room, $p, $p_cu1 ) {
	foreach ( (array) ( $room['todo']['blocks'] ?? array() ) as $block ) {
		$bid  = 'system' === $block['type'] ? (int) $block['building_id'] : 0;
		$slot = 0;
		if ( 'system' !== $block['type'] ) {
			foreach ( $s->tanks() as $t ) {
				if ( Layout::is_slot( $t ) && ! empty( $t['setup']['id'] ) && (int) $t['setup']['id'] === (int) ( $block['setup_id'] ?? 0 ) ) {
					$slot = (int) $t['id'];
				}
			}
			if ( 0 === $slot ) {
				continue;
			}
		}
		foreach ( (array) $block['items'] as $item ) {
			if ( 'feed' === $item['kind'] || ! empty( $item['done'] ) ) {
				continue;
			}
			$label = (string) $item['label'];
			$med   = Protocol::medication_key( $label );
			$roll  = mt_rand( 0, 999 ) / 1000;
			if ( $roll >= ( 0 === strpos( $label, 'Copper Power to 2.0' ) ? $p_cu1 : $p ) ) {
				continue;
			}
			$log = array( 'actor_id' => 8, 'source' => 'manual', 'logged_at' => Store::site_noon_utc( $day ) );
			if ( 'test' === $item['kind'] ) {
				$log += array( 'kind' => 'copper', 'value' => mt_rand( 225, 260 ) / 100, 'note' => '' );
			} elseif ( 'dose' === $item['kind'] && null !== $med && ! Todo::combo( $label ) ) {
				$log += array( 'kind' => 'dose', 'value' => 2, 'note' => Protocol::dose_text( $med, 2, 'g' ) );
			} else {
				$log += array( 'kind' => in_array( $item['kind'], Todo::TICK_KINDS, true ) ? $item['kind'] : 'other', 'value' => null, 'note' => Protocol::tick_key( $label ) );
			}
			if ( $slot > 0 ) {
				$s->log_tank( $slot, $log );
			} else {
				$s->log_building( $bid, $log );
			}
		}
	}
}

/** Set up the temporary tank 901 for quarantine (14 Day CM) from a day. */
function inv_setup( $s, $day ) {
	global $settings;
	if ( ! empty( $s->tank_by_number( 901 )['setup'] ) ) {
		return;
	}
	$s->clock = $day . ' 07:30:00';
	Front_Desk::perform( 'setup', array( 'store' => $s, 'settings' => $settings, 'today' => $day, 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => '14 Day CM', 'start_date' => $day ) );
}

/** One random world, checked every morning. */
function inv_world( $seed ) {
	global $settings, $protocols, $fk;
	mt_srand( $seed );
	$since = d( -2 );
	update_option( Missed::OPTION, array( 'since' => $since ) );
	$s        = new Lines_Store();
	$s->clock = $since . ' 07:00:00';
	$perfect  = 0 === $seed % 8;
	$p        = $perfect ? 1.0 : 0.86;
	$p_cu1    = $perfect ? 1.0 : 0.75;
	$p_move   = $perfect ? 0.0 : ( mt_rand( 0, 99 ) < 30 ? 0.35 : 0.14 );
	$use_temp = ! $perfect && mt_rand( 0, 99 ) < 30;
	// Building 600 on its own schedule in some worlds (runs and a copper start that Building 500's 14 Day CM has
	// not, or none): a group moved between them is judged on the schedule of each day's water.
	$b6 = array( '', '', '14 Day CF', 'CQ', 'Trifecta' )[ mt_rand( 0, 4 ) ];
	if ( '' !== $b6 ) {
		$s->buildings[6]['schedule'] = $b6;
		Missed::mark_plan( array( 'b6' ), d( -10 ) );
	}

	$plan = array();
	$n    = mt_rand( 2, 4 );
	for ( $k = 0; $k < $n; $k++ ) {
		$enter  = mt_rand( 1, 8 );
		$tank   = $use_temp && 0 === $k ? 901 : array( 511, 512, 513, 611, 621 )[ mt_rand( 0, 4 ) ];
		$plan[] = array(
			'enter' => $enter,
			'typed' => 901 !== $tank && ! $perfect && mt_rand( 0, 99 ) < 20 ? $enter + mt_rand( 1, 3 ) : $enter,
			'tank'  => $tank,
			'name'  => array( 'Test Goby', 'Test Blenny', 'Test Wrasse', 'Test Tang' )[ $k ],
		);
	}

	$where     = array(); // stay => tank number
	$ever_held = array();
	$ended     = array(); // stay => true once a copper-start answer other than "later" was accepted
	$answered  = array(); // "stay|kind|due" of run lines answered Not done
	$asked     = array(); // ids answered today
	$yesterday = array(); // one-day lines listed this morning: id => item
	$run_was   = array(); // "stay|med" => the id of the run line that covered it this morning
	$logs_was  = 0;
	$held_was  = array();
	$qt_was    = array();
	$reset     = '';
	$fenced    = false;   // something that moves the alert line was pressed (or a hold ended) since yesterday
	$copper_by = false;   // an answer since yesterday wrote copper on a past day (it may start another group too)
	$redosed   = array(); // groups whose run an answer since yesterday logged a dose for (their finish may move back)
	for ( $n = 1; $n <= INV_DAYS; $n++ ) {
		$day      = d( $n );
		$s->clock = $day . ' 07:00:00';
		// Groups typed in today (some days after they came).
		foreach ( $plan as $k => $pg ) {
			if ( $pg['typed'] !== $n ) {
				continue;
			}
			$in = d( $pg['enter'] );
			if ( 901 === $pg['tank'] ) {
				inv_setup( $s, $in );
			}
			$s->clock = $day . ' 07:40:00';
			$id       = $s->create_stay( array( 'species' => $pg['name'], 'checkin_date' => $in, 'tank_id' => tank_id( $s, $pg['tank'] ) ) );
			$s->record_event( $id, array( 'type' => 'arrival', 'qty' => 3, 'to_tank_id' => tank_id( $s, $pg['tank'] ), 'event_at' => Store::site_noon_utc( $in ) ), $in, $settings );
			$where[ $id ] = $pg['tank'];
			inv_trace( "$day typed group $id into {$pg['tank']}, in on $in" );
			if ( $pg['typed'] > $pg['enter'] && mt_rand( 0, 1 ) ) {
				// The copper of its first day went in and is typed now, on its day.
				log_on( $s, (int) $s->tank_by_number( $pg['tank'] )['building_id'], $in, 'dose', Protocol::dose_text( 'copper', 30, 'ml' ), 30 );
				$copper_by = true; // It may start another group of that water on that day too.
			}
		}

		// ---- The morning: what every screen shows.
		$m      = m( $s, $day );
		inv_trace( "$day held " . json_encode( $m['held'] ) . ' lines ' . json_encode( inv_ids( $m ) ) );
		$places = inv_places( $s, $day );
		$ids    = inv_ids( $m );
		if ( count( $ids ) !== count( array_unique( $ids ) ) ) {
			inv_break( 'I2', "seed $seed $day: " . json_encode( $ids ) );
		}
		if ( $places['desk'] !== $ids || $places['phone'] !== $ids ) {
			inv_break( 'places', "seed $seed $day: room " . json_encode( $ids ) . ' desk ' . json_encode( $places['desk'] ) . ' phone ' . json_encode( $places['phone'] ) );
		}
		if ( $perfect && $m['count'] > 0 ) {
			inv_break( 'I8', "seed $seed $day: " . json_encode( texts( $m ) ) );
		}
		$open = array();
		foreach ( array_keys( $where ) as $id ) {
			if ( inv_in_qt( $s, $id, $day ) ) {
				$open[ $id ] = true;
			}
		}

		// I1: every broken (or red last-day) run not answered is in exactly one line of its kind.
		foreach ( (array) $m['waters'] as $w => $water ) {
			foreach ( (array) ( $water['courses'] ?? array() ) as $med => $run ) {
				foreach ( (array) $run['per_group'] as $stay => $walk ) {
					$red = 'broken' === $walk['state'] || ( 'last_day' === $walk['state'] && ( ! empty( $run['rule']['late_red'] ) || '' === (string) $walk['last'] ) );
					if ( ! $red || ! isset( $open[ $stay ] ) || ( '' !== $reset && strcmp( (string) $walk['last_ok'], $reset ) < 0 ) ) {
						continue;
					}
					if ( isset( $answered[ $stay . '|' . $walk['state'] . '|' . $walk['next_due'] ] ) ) {
						continue;
					}
					$cover = 0;
					foreach ( $m['items'] as $item ) {
						if ( 'run' === $item['kind'] && $med === $item['med'] && in_array( (int) $stay, array_map( 'intval', $item['groups'] ), true ) && 0 === strpos( $item['subject'], 'broken' === $walk['state'] ? 'broken:' : 'course:' ) ) {
							$cover++;
						}
					}
					if ( 1 !== $cover ) {
						inv_break( 'I1', "seed $seed $day: group $stay $med {$walk['state']} due {$walk['next_due']} covered by $cover lines: " . json_encode( texts( $m ) ) );
					}
				}
			}
		}

		// I5: a held group is in exactly one line, every day, until answered; never held again after an answer.
		foreach ( (array) $m['held'] as $stay ) {
			$ever_held[ $stay ] = true;
			if ( isset( $ended[ $stay ] ) ) {
				inv_break( 'I5-again', "seed $seed $day: group $stay held again after its answer" );
			}
			$cover = 0;
			foreach ( $m['items'] as $item ) {
				$cover += 'copper_start' === $item['kind'] && in_array( (int) $stay, array_map( 'intval', $item['groups'] ), true ) ? 1 : 0;
			}
			if ( 1 !== $cover ) {
				inv_break( 'I5-lines', "seed $seed $day: held group $stay in $cover lines" );
			}
		}
		foreach ( $held_was as $stay => $true ) {
			$stay_row = $s->stay( (int) $stay, $day, $settings );
			$waiting  = $stay_row && strcmp( (string) $stay_row['qt_start_date'], $day ) >= 0;
			// A group in the temporary tank runs on the tank's own clock (the owner's rule): the tank's start is its.
			if ( ! in_array( (int) $stay, array_map( 'intval', $m['held'] ), true ) && ! isset( $ended[ $stay ] ) && isset( $open[ $stay ] ) && ! $waiting && ! $copper_by && 901 !== (int) $where[ $stay ] ) {
				inv_break( 'I5-ended', "seed $seed $day: group $stay no longer held, no answer" );
			}
		}

		// I1 (a run fact stays): a group's red run line of yesterday, not answered, is covered by a line of that
		// medication today — unless a dose of it was logged since in a water the group stood in, or it left quarantine.
		foreach ( $run_was as $k => $id ) {
			list( $stay, $med ) = explode( '|', $k );
			if ( isset( $asked[ $id ] ) || $fenced || isset( $redosed[ (int) $stay ] ) || ! isset( $open[ (int) $stay ] ) || array() !== inv_runs( $m, (int) $stay, $med ) ) {
				continue;
			}
			$dosed = false;
			$line  = inv_timeline( $s, (int) $stay, $day );
			foreach ( $s->logs as $lid => $row ) {
				$rday = substr( (string) $row['logged_at'], 0, 10 );
				if ( $lid > $logs_was && 'dose' === $row['kind'] && $med === Protocol::medication_key( (string) $row['note'] ) && in_array( inv_row_water( $s, $row ), Missed::waters_on( $line, $rday ), true ) ) {
					$dosed = true;
				}
			}
			if ( ! $dosed ) {
				inv_break( 'I1-stays', "seed $seed $day: $id (group $stay) vanished unanswered" );
			}
		}
		$run_was  = array();
		$logs_was = $s->logs ? max( array_keys( $s->logs ) ) : 0; // The rows written from here on (today's, or dated earlier).
		foreach ( $m['items'] as $item ) {
			if ( 'run' === $item['kind'] ) {
				foreach ( (array) $item['groups'] as $stay ) {
					$run_was[ (int) $stay . '|' . $item['med'] ] = $item['id'];
				}
			}
		}

		// I7: yesterday's one-day lines.
		foreach ( $yesterday as $id => $item ) {
			if ( null !== inv_line( $m, $id ) || isset( $asked[ $id ] ) || $fenced ) {
				continue;
			}
			$at    = (string) ( $item['at'] ?? $item['water'] );
			$gone  = true;
			foreach ( (array) $item['groups'] as $stay ) {
				$gone = $gone && ! isset( $open[ (int) $stay ] );
			}
			$logged = false;
			foreach ( $s->logs as $row ) {
				if ( inv_row_water( $s, $row ) === $at && ( 0 === strpos( (string) $row['logged_at'], $item['due'] ) || ( 'copper' === $row['kind'] && strcmp( substr( (string) $row['logged_at'], 0, 10 ), $item['due'] ) > 0 ) ) ) {
					$logged = true;
				}
			}
			$moved_day = false;
			foreach ( (array) $item['groups'] as $stay ) {
				$row       = $s->stay( (int) $stay, $day, $settings );
				$moved_day = $moved_day || ( $row && ( $qt_was[ $stay ] ?? '' ) !== (string) $row['qt_start_date'] );
			}
			foreach ( (array) $item['groups'] as $stay ) {
				$moved_day = $moved_day || isset( $redosed[ (int) $stay ] ); // A late dose logged: the steps after it moved.
			}
			if ( ! $gone && ! $logged && ! $moved_day && strcmp( $item['due'], Replay::add_days( $day, -Missed::LOOK_BACK ) ) >= 0 ) {
				inv_break( 'I7', "seed $seed $day: $id vanished unanswered" );
			}
		}
		$yesterday = array();
		foreach ( $m['items'] as $item ) {
			if ( in_array( $item['kind'], array( 'step', 'copper_test', 'copper_step' ), true ) ) {
				$yesterday[ $item['id'] ] = $item;
			}
		}
		$held_was = array_fill_keys( array_map( 'intval', $m['held'] ), true );
		$qt_was   = array();
		foreach ( array_keys( $where ) as $stay ) {
			$row             = $s->stay( (int) $stay, $day, $settings );
			$qt_was[ $stay ] = $row ? (string) $row['qt_start_date'] : '';
		}
		$asked     = array();
		$fenced    = false;
		$copper_by = false;
		$redosed   = array();

		// ---- I3 / I4 on a copy of the store, for every line; then some answers for real.
		foreach ( $m['items'] as $item ) {
			// As the page now shows it (an answer kept for real a moment ago may have closed or changed it).
			$item = inv_line( m( $s, $day ), $item['id'] );
			if ( null === $item ) {
				continue;
			}
			$offers = Missed::offers( $item, $day, $settings );
			shuffle( $offers );
			$taken = null;
			$why   = array();
			foreach ( $offers as $offer ) {
				$c      = clone $s;
				$raw    = inv_raw( $item, $offer );
				$h0     = inv_hash( $c );
				$logs0  = array_keys( $c->logs );
				$r      = inv_press( $c, $day, $raw );
				if ( ! isset( $r['message'] ) ) {
					$why[] = $offer['verb'] . ': ' . (string) ( $r['error'] ?? '' );
					if ( inv_hash( $c ) !== $h0 ) {
						inv_break( 'I3-refused-wrote', "seed $seed $day {$item['id']} {$offer['verb']}: " . json_encode( $r ) );
					}
					continue;
				}
				$taken = array( $offer, $raw );
				// I4: the rows it wrote.
				foreach ( array_diff( array_keys( $c->logs ), $logs0 ) as $lid ) {
					$row  = $c->logs[ $lid ];
					$rw   = inv_row_water( $c, $row );
					$rday = substr( (string) $row['logged_at'], 0, 10 );
					if ( 'note' === $row['kind'] ) {
						$ok = false;
						foreach ( (array) $item['groups'] as $stay ) {
							$ok = $ok || Missed::water_on( inv_timeline( $c, $stay, $day ), $day ) === $rw;
						}
						$ok = $ok || ( 0 === strpos( $rw, 's' ) && 0 === strpos( (string) $item['water'], 's' ) );
					} elseif ( in_array( $rw, array_keys( (array) ( $item['members'] ?? array() ) ), true ) || in_array( $rw, array_map( 'strval', (array) ( $item['members'] ?? array() ) ), true ) ) {
						$ok = true; // A temporary tank on its own clock: the line is the tank's (its treatment day 1).
					} else {
						$every = in_array( $item['kind'], array( 'run', 'copper_start' ), true );
						$ok    = $every;
						foreach ( (array) $item['groups'] as $stay ) {
							$stood = in_array( $rw, Missed::waters_on( inv_timeline( $c, $stay, $day ), $rday ), true );
							$ok    = $every ? $ok && $stood : $ok || $stood;
						}
					}
					if ( ! $ok ) {
						inv_break( 'I4', "seed $seed $day {$item['id']} {$offer['verb']}: row in $rw on $rday, groups " . json_encode( $item['groups'] ) );
					}
				}
				// I3: the line closed or changed; the same press again refused and nothing written.
				$again = inv_line( m( $c, $day ), $item['id'] );
				if ( null !== $again && Missed::sig( $again ) === Missed::sig( $item ) ) {
					inv_break( 'I3-still-open', "seed $seed $day {$item['id']} {$offer['verb']}" );
				}
				$h1 = inv_hash( $c );
				$r2 = inv_press( $c, $day, $raw );
				if ( isset( $r2['message'] ) || inv_hash( $c ) !== $h1 ) {
					inv_break( 'I3-twice', "seed $seed $day {$item['id']} {$offer['verb']}" );
				}
				break;
			}
			if ( null === $taken ) {
				inv_break( 'I3-unanswerable', "seed $seed $day {$item['id']}: " . $item['text'] . ' — ' . implode( ' | ', $why ) );
				continue;
			}
			if ( mt_rand( 0, 99 ) < 35 ) {
				$now = inv_line( m( $s, $day ), $item['id'] );
				if ( null === $now ) {
					continue; // An earlier answer of today closed it too.
				}
				$raw = inv_raw( $now, $taken[0] );
				$r   = inv_press( $s, $day, $raw );
				inv_trace( "$day answered {$now['id']} " . json_encode( $raw ) . ' → ' . json_encode( $r ) );
				if ( isset( $r['message'] ) ) {
					$asked[ $item['id'] ] = true;
					foreach ( (array) ( $r['log_ids'] ?? array() ) as $lid ) {
						$row       = $s->logs[ (int) $lid ] ?? array();
						$copper_by = $copper_by || ( 'copper' === ( $row['kind'] ?? '' ) || ( 'dose' === ( $row['kind'] ?? '' ) && 'copper' === Protocol::medication_key( (string) $row['note'] ) ) );
						if ( 'run' === $item['kind'] && 'dose' === ( $row['kind'] ?? '' ) ) {
							foreach ( (array) $now['groups'] as $stay ) {
								$redosed[ (int) $stay ] = true;
							}
						}
					}
					if ( 'copper_start' === $item['kind'] ) {
						$fenced = true;
						foreach ( (array) $item['groups'] as $stay ) {
							if ( 'qt_later' !== $raw['verb'] ) {
								$ended[ (int) $stay ] = true;
							}
							unset( $held_was[ (int) $stay ] );
						}
					}
					if ( 'run' === $item['kind'] && 'skip' === $raw['verb'] ) {
						foreach ( (array) $now['groups'] as $stay ) {
							foreach ( (array) $m['waters'] as $water ) {
								$walk = $water['courses'][ $now['med'] ]['per_group'][ $stay ] ?? null;
								if ( null !== $walk ) {
									$answered[ $stay . '|' . $walk['state'] . '|' . $walk['next_due'] ] = true;
								}
							}
						}
					}
				}
			}
		}

		// ---- I6: the presses that change nothing, on a copy.
		if ( ! $perfect && $where && mt_rand( 0, 99 ) < 25 ) {
			$kinds  = array( 'template', 'schedule', 'button', 'bag', 'received', 'qtstart' );
			$kind   = $kinds[ mt_rand( 0, count( $kinds ) - 1 ) ];
			$stays  = array_keys( $where );
			$stay   = $stays[ mt_rand( 0, count( $stays ) - 1 ) ];
			$real   = mt_rand( 0, 99 ) < 40;
			$c      = $real ? $s : clone $s;
			$keep   = get_option( Missed::OPTION );
			$before = inv_facts( m( $c, $day ) );
			$row    = $c->stay( (int) $stay, $day, $settings );
			$c->clock = $day . ' 09:00:00';
			if ( 'template' === $kind ) {
				Missed::mark_plan( array( inv_template( $c, 5 ) ), $day );
			} elseif ( 'schedule' === $kind ) {
				Missed::mark_plan( array( mt_rand( 0, 1 ) ? 'b5' : 'b6' ), $day );
			} elseif ( 'button' === $kind ) {
				$o          = Missed::option();
				$o['reset'] = $day;
				Missed::store( $o );
			} elseif ( $row && 'bag' === $kind ) {
				$c->record_event( (int) $stay, array( 'type' => 'arrival', 'qty' => 1, 'to_tank_id' => (int) $row['tank_id'], 'event_at' => Store::site_noon_utc( $day ) ), $day, $settings );
			} elseif ( $row && 'received' === $kind ) {
				$c->record_event( (int) $stay, array( 'type' => 'note', 'note' => Replay::NOTE_CHECKIN . $row['checkin_date'], 'event_at' => Store::site_noon_utc( $day ) ), $day, $settings );
			} elseif ( $row && 'qtstart' === $kind ) {
				$c->record_event( (int) $stay, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . $row['qt_start_date'], 'event_at' => Store::site_noon_utc( $day ) ), $day, $settings );
			}
			$after = inv_facts( m( $c, $day ) );
			if ( $before !== $after ) {
				$diff = array();
				foreach ( $before as $k => $v ) {
					if ( ( $after[ $k ] ?? null ) !== $v ) {
						$diff[ $k ] = array( $v, $after[ $k ] ?? null );
					}
				}
				foreach ( $after as $k => $v ) {
					if ( ! array_key_exists( $k, $before ) ) {
						$diff[ $k ] = array( null, $v );
					}
				}
				inv_break( 'I6', "seed $seed $day $kind: " . substr( json_encode( $diff ), 0, 600 ) );
			}
			if ( $real ) {
				inv_trace( "$day pressed $kind (group $stay)" );
				$fenced = true;
				if ( 'button' === $kind ) {
					$reset = $day;
				}
			} else {
				update_option( Missed::OPTION, $keep );
			}
		}

		// ---- The day's work, then moves.
		$room = $s->room( $day, $settings, $protocols );
		inv_work( $s, $day, $room, $p, $p_cu1 );
		if ( $where && mt_rand( 0, 999 ) / 1000 < $p_move ) {
			$stays = array_keys( $where );
			$stay  = $stays[ mt_rand( 0, count( $stays ) - 1 ) ];
			$from  = $where[ $stay ];
			$roll  = mt_rand( 0, 99 );
			if ( $roll < 8 ) {
				$to = 121; // Out to the Clean Room: it leaves quarantine.
			} elseif ( $roll < 20 && ! empty( $s->tank_by_number( 901 )['setup'] ) && 901 !== $from ) {
				$to = 901;
			} else {
				$to = $from >= 600 && $from < 900 ? array( 511, 512, 513 )[ mt_rand( 0, 2 ) ] : array( 611, 621 )[ mt_rand( 0, 1 ) ];
			}
			if ( 121 !== $from && $to !== $from ) {
				$s->clock = $day . ' 16:00:00';
				$s->record_event( (int) $stay, array( 'type' => 'move', 'from_tank_id' => tank_id( $s, $from ), 'to_tank_id' => tank_id( $s, $to ), 'event_at' => Store::site_noon_utc( $day ) ), $day, $settings );
				inv_trace( "$day moved group $stay $from → $to" );
				$where[ $stay ] = $to;
			}
		}
	}
}

echo "\nB. Random quarantines: " . INV_WORLDS . ' worlds × ' . INV_DAYS . " days, every morning\n";
$GLOBALS['INV_N'] = array();
$t0               = microtime( true );
for ( $seed = INV_FROM; $seed < INV_FROM + INV_WORLDS; $seed++ ) {
	inv_world( $seed );
}
$names = array(
	'I1'               => 'I1 every broken or red last-day run not answered is in exactly one line of its kind',
	'I1-stays'         => 'I1 a red run line not answered stays listed while its group is in quarantine, however it moves',
	'I2'               => 'I2 the ids of a screen are unique',
	'places'           => 'the desk, the phone and the room read show the same lines, same ids',
	'I3-unanswerable'  => 'I3 every listed line has an answer that is accepted',
	'I3-still-open'    => 'I3 an accepted answer closes or changes its line',
	'I3-twice'         => 'I3 the same press again is refused and writes nothing',
	'I3-refused-wrote' => 'I3 a refused answer writes nothing',
	'I4'               => 'I4 every row an answer writes is in a water its group stood in that day',
	'I5-lines'         => 'I5 a held group is in exactly one line',
	'I5-ended'      => 'I5 a hold ends only by an answer',
	'I5-again'         => 'I5 never held again after its answer',
	'I6'               => 'I6 template Save, schedule changed back, the button, a bag, a day retyped: no walk, shift, hold or finish changes',
	'I7'               => 'I7 an unanswered one-day line stays listed',
	'I8'               => 'I8 nothing missed: nothing listed',
);
foreach ( $names as $kind => $label ) {
	$n    = (int) ( $GLOBALS['INV_N'][ $kind ] ?? 0 );
	$show = array();
	foreach ( (array) ( $INV[ $kind ] ?? array() ) as $at => $detail ) {
		$show[] = 4 === $at ? '… and ' . $detail . ' more' : $detail;
	}
	check( $label . " ($n breaks)", 0 === $n, implode( "\n       ", $show ) );
}
echo '  (' . round( microtime( true ) - $t0, 1 ) . " s)\n";

fh_finish();
