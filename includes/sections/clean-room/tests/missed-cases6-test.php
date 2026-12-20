<?php
/**
 * Missed steps (0.46.39, round 6): one batch, one Spa building. A group is
 * judged only when it stood in ONE Spa building's water from its QT start
 * to today and did not come into a quarantine already running there. The
 * other three kinds — in or back from a temporary tank, moved from one Spa
 * building to another, came into a running quarantine — read exactly as on
 * 0.46.38 and are named on the Not checked list while their quarantine
 * runs. Worked by hand, the dates on paper in the comment over each case.
 *
 * Spa 500 (Building 500, water b5, tanks 511–513, 521–524) and Spa 600
 * (b6, 611, 621) run 14 Day CM unless said. A group checked in on 12-01-26
 * is day 1, so day N = 12-N-26: copper to 2.0 day 1, to 2.4 day 2, the
 * copper test days 2–15, Metronidazole days 2, 4, 6, 8, 10 (5 in a run,
 * every other day; 3 apart still holds; the 6th, day 12, a planned extra),
 * the fluke treatment days 8 and 14, the bath and move day 16. Tank 111 is
 * in the Clean Room. Installed 11-01-26 unless said.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-cases6-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;

/** A building's schedule changed in Settings on $day (3 PM), as a save does it (the plan log before and after). */
function sched6( $s, $bid, $template, $day ) {
	global $protocols;
	$s->clock = $day . ' 15:00:00';
	Missed::note_plans( $s, $day, $protocols );
	$s->buildings[ $bid ]['schedule'] = $template;
	Missed::note_plans( $s, $day, $protocols );
}

/** The ids of the lines that name a group. */
function naming6( array $m, $g ) {
	$out = array();
	foreach ( $m['items'] as $item ) {
		if ( in_array( (int) $g, array_map( 'intval', (array) ( $item['groups'] ?? array() ) ), true ) ) {
			$out[] = (string) $item['id'];
		}
	}
	return $out;
}

/* ================================================================== */
/*  The three reasons                                                  */
/* ================================================================== */
echo "\nA. Who is judged: one water from the QT start, not come into a running quarantine\n";

// (1) crjoin (VERIFY-5C M1). Test Goby QT 12-01 in 611 (Building 600, copper in, everything done to 12-03), moved to
// 511 (Building 500) on 12-04: moved. Test Blenny (511) and Test Wrasse (521) checked in to Building 500 on 12-07
// with their copper: Goby's QT (12-01) began before 12-07, it stood in Building 500 on 12-06 with fish, and 12-07 is
// not after its planned move day (12-01 + 15 = 12-16): both came into a running quarantine. Goby goes to the Clean
// Room (111) on 12-10: nothing changes for the other two — still listed, no line names anybody, nobody has a shift,
// on every morning 12-04 … 12-13.
$s = fresh();
$a = group( $s, 611, 'Test Goby', 2, d( 1 ) );
perfect( $s, 6, d( 1 ), d( 1 ), d( 3 ), array(), false );
$s->clock = d( 4 ) . ' 18:00:00';
move( $s, $a, 611, 511, d( 4 ) );
$b    = 0;
$c    = 0;
$seen = array();
for ( $n = 4; $n <= 13; $n++ ) {
	if ( 7 === $n ) {
		$b = group( $s, 511, 'Test Blenny', 2, d( 7 ) );
		$c = group( $s, 521, 'Test Wrasse', 6, d( 7 ) );
		cu_dose( $s, 5, d( 7 ) );
	}
	if ( 10 === $n ) {
		$s->clock = d( 10 ) . ' 18:00:00';
		move( $s, $a, 511, 111, d( 10 ) );
	}
	$s->clock    = d( $n ) . ' 19:00:00';
	$m           = m( $s, d( $n ) );
	$seen[ $n ]  = array( not_checked_of( $m ), count( $m['items'] ), $m['shift'], $m['held'] );
}
$goby_moved = 'Test Goby · moved from Building 600 to Building 500 on 12-04-26';
$came       = static function ( $name ) {
	return "Test $name · came into Building 500 on 12-07-26, where a quarantine was already running";
};
check_same( 'crjoin 12-04: Goby moved, listed, no line', array( array( $a => $goby_moved ), 0, array(), array() ), $seen[4] );
check_same( 'crjoin 12-07: Blenny and Wrasse came into a running quarantine', array( array( $a => $goby_moved, $b => $came( 'Blenny' ), $c => $came( 'Wrasse' ) ), 0, array(), array() ), $seen[7] );
check_same( 'crjoin 12-10 (Goby in the Clean Room): Blenny and Wrasse still listed, no line, no shift', array( array( $b => $came( 'Blenny' ), $c => $came( 'Wrasse' ) ), 0, array(), array() ), $seen[10] );
check_same( 'crjoin 12-13: the same', $seen[10], $seen[13] );
check( 'crjoin 12-13: Blenny and Wrasse read as on 0.46.38', reads_as_before( $s, d( 13 ), $b ) && reads_as_before( $s, d( 13 ), $c ) );

// (2) closejoin (VERIFY-5C M1, seed 140592). As (1) with Building 500 on Trifecta, nothing logged there after 12-07
// but the copper; Goby loses its two fish on 12-10 (closed) instead of moving out. Blenny and Wrasse stay listed and no
// line names them — 12-10 … 12-13 as 12-09.
$s = fresh();
$s->buildings[5]['schedule'] = 'Trifecta';
$a = group( $s, 611, 'Test Goby', 2, d( 1 ) );
perfect( $s, 6, d( 1 ), d( 1 ), d( 3 ), array(), false );
$s->clock = d( 4 ) . ' 18:00:00';
move( $s, $a, 611, 511, d( 4 ) );
$seen = array();
for ( $n = 4; $n <= 13; $n++ ) {
	if ( 7 === $n ) {
		$b = group( $s, 511, 'Test Blenny', 2, d( 7 ) );
		$c = group( $s, 521, 'Test Wrasse', 6, d( 7 ) );
		cu_dose( $s, 5, d( 7 ) );
	}
	if ( 10 === $n ) {
		$s->clock = d( 10 ) . ' 18:00:00';
		$s->record_event( $a, array( 'type' => 'loss', 'qty' => 2, 'event_at' => d( 10 ) . ' 12:00:00' ), d( 10 ), $settings );
	}
	$s->clock   = d( $n ) . ' 19:00:00';
	$m          = m( $s, d( $n ) );
	$seen[ $n ] = array( not_checked_of( $m ), count( $m['items'] ), $m['shift'] );
}
check_same( 'closejoin 12-09: all three listed, no line', array( array( $a => $goby_moved, $b => $came( 'Blenny' ), $c => $came( 'Wrasse' ) ), 0, array() ), $seen[9] );
check_same( 'closejoin 12-10 (Goby lost its fish): Blenny and Wrasse still listed, no line, no shift', array( array( $b => $came( 'Blenny' ), $c => $came( 'Wrasse' ) ), 0, array() ), $seen[10] );
check_same( 'closejoin 12-13: the same', $seen[10], $seen[13] );

// (3) latejoin (VERIFY-5C M2; D1: "running" means inside its planned days). Test Goby (511) QT 12-01: Metronidazole
// 12-02, 12-04, then none until 12-12 (the run broke on 12-08): a new run 12-12, 14, 16, 18, 20 — its bath moves 10 days
// to 12-26. Test Blenny checked in to 512 on 12-17 with its copper: Goby's planned move day there is 12-16 (no shift),
// 12-17 is after it — Blenny came in beside a quarantine running late, not into a running one: judged.
// Blenny's days: 2 = 12-18, Metronidazole days 2, 4, 6 … = 12-18, 12-20, 12-22 …; the doses of 12-18 and 12-20 went
// into Building 500 (for Goby) on or after Blenny's QT start: they count for it (the owner's rule). 12-22 is not
// logged: on 12-23 (12-20 + 3, the last day it holds) one red line, dose 3 of 5, naming Blenny only (Goby's run was
// done on 12-20); on 12-24 the run is broken (no dose since 12-20). Goby keeps its bath day, 12-26 (shift 10).
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 26 ), array(), false );
foreach ( array( 2, 4, 12, 14, 16, 18, 20 ) as $n ) {
	metro( $s, 5, d( $n ) );
}
fluke( $s, 5, d( 8 ) );
fluke( $s, 5, d( 14 ) );
for ( $k = 16; $k <= 30; $k++ ) {
	cu_read( $s, 5, d( $k ) );
}
$b = group( $s, 512, 'Test Blenny', 2, d( 17 ) );
cu_dose( $s, 5, d( 17 ) );
$m17 = m( $s, d( 17 ) );
$m23 = m( $s, d( 23 ) );
$m24 = m( $s, d( 24 ) );
$run = static function ( array $m ) {
	return array_values( array_map( static function ( $i ) {
		return array( $i['kind'], $i['due'], $i['groups'] );
	}, $m['items'] ) );
};
check_same( 'latejoin 12-17: Blenny judged (not listed), Goby shift 10', array( array(), 10 ), array( not_checked_of( $m17 ), $m17['shift'][ $a ] ?? null ) );
check_same( 'latejoin 12-23: one line, Metronidazole due 12-22, Blenny only', array( array( 'run', d( 22 ), array( $b ) ) ), $run( $m23 ) );
check( 'latejoin 12-23: its words — dose 3 of 5 due 12-22-26', 0 === strpos( (string) ( $m23['items'][0]['text'] ?? '' ), 'Building 500 · Metronidazole dose 3 of 5 was due 12-22-26 and is not logged.' ), json_encode( texts( $m23 ) ) );
check( 'latejoin 12-24: the run broken (no dose since 12-20-26), Blenny only; Goby still shift 10', 1 === count( $m24['items'] ) && array( $b ) === $m24['items'][0]['groups'] && false !== strpos( $m24['items'][0]['text'], 'no dose since 12-20-26' ) && 10 === ( $m24['shift'][ $a ] ?? null ), json_encode( array( texts( $m24 ), $m24['shift'] ) ) );

// (4) heldjoin (D2: a held group counts as running from its stored QT start). Test Goby checked in to 511 on 12-01, no
// copper that day: held from 12-02. Test Blenny into 512 on 12-03 with copper: Goby's QT start (12-01) came before
// 12-03 — Blenny came into a running quarantine: listed, no line. Goby held as before (one line).
// The hold answered on 12-05 "copper went in on 12-03" (Goby's QT start moves to 12-03, the day of Blenny's): from
// then neither came in after the other — both judged, nobody listed.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 2, d( 1 ) );
$s->clock = d( 3 ) . ' 08:00:00';
$b = group( $s, 512, 'Test Blenny', 2, d( 3 ) );
cu_dose( $s, 5, d( 3 ) );
$m4 = m( $s, d( 4 ) );
check_same( 'heldjoin 12-04: Blenny listed, Goby held (one line)', array( array( $b => 'Test Blenny · came into Building 500 on 12-03-26, where a quarantine was already running' ), array( $a ), '' ), array( not_checked_of( $m4 ), $m4['held'], judged_in( $m4, $b ) ) );
$m5   = m( $s, d( 5 ) );
$held = item_of( $m5, 'copper_start' );
$r    = null === $held ? array() : answer( $s, d( 5 ), $held, 'qt_on', array( 'date' => d( 3 ) ) );
$m6   = m( $s, d( 6 ) );
check( 'heldjoin: the hold answered "copper went in on 12-03"', isset( $r['message'] ), json_encode( $r ) );
check_same( 'heldjoin 12-06: both judged, nobody listed, nobody held', array( array(), array() ), array( not_checked_of( $m6 ), $m6['held'] ) );

// (5) leftchange (READY-5C must). Test Goby (511) from 12-01, everything done; moved to 611 (Building 600, 14 Day CM)
// on 12-15 at 8 AM; at 3 PM Building 500 (which it left) is changed to 14 Day CF / Trifecta. Goby moved: not judged,
// listed "moved from Building 500 to Building 600 on 12-15-26"; its bath day is 0.46.38's (Building 600's day 16:
// 12-16) and on 12-16 its card has no "Clean Room move was due" line — as 0.46.38 on the same data.
foreach ( array( '14 Day CF', 'Trifecta' ) as $tpl ) {
	$s = fresh();
	$a = group( $s, 511, 'Test Goby', 2, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 14 ) );
	$s->clock = d( 15 ) . ' 08:00:00';
	$s->record_event( $a, array( 'type' => 'move', 'from_tank_id' => tank_id( $s, 511 ), 'to_tank_id' => tank_id( $s, 611 ), 'event_at' => d( 15 ) . ' 14:00:00' ), d( 15 ), $settings );
	m( $s, d( 15 ) );
	sched6( $s, 5, $tpl, d( 15 ) );
	$m15  = m( $s, d( 15 ) );
	$m16  = m( $s, d( 16 ) );
	$card = share_of( $s, d( 16 ), $a );
	check_same( "leftchange ($tpl): moved, listed, nothing of it judged", array( array( $a => 'Test Goby · moved from Building 500 to Building 600 on 12-15-26' ), '', '' ), array( not_checked_of( $m15 ), judged_in( $m15, $a ), judged_in( $m16, $a ) ) );
	check_same( "leftchange ($tpl) 12-16: bath 12-16, no past-due line", array( d( 16 ), array() ), array( $card[0]['finish_planned'] ?? null, $card[0]['past_due'] ?? null ) );
	check( "leftchange ($tpl) 12-15 and 12-16: as on 0.46.38", reads_as_before( $s, d( 15 ), $a ) && reads_as_before( $s, d( 16 ), $a ) );
}
// A short schedule (bath and move on day 6) in Building 500 from 12-10, after Goby left on its day 10: as 0.46.38.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 2, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ) );
$s->clock = d( 10 ) . ' 08:00:00';
$s->record_event( $a, array( 'type' => 'move', 'from_tank_id' => tank_id( $s, 511 ), 'to_tank_id' => tank_id( $s, 611 ), 'event_at' => d( 10 ) . ' 14:00:00' ), d( 10 ), $settings );
m( $s, d( 10 ) );
sched6( $s, 5, 'Trifecta', d( 10 ) );
$m11 = m( $s, d( 11 ) );
check_same( 'leftchange (day 10): no finish, no shift, listed', array( '', array( $a ) ), array( judged_in( $m11, $a ), array_keys( not_checked_of( $m11 ) ) ) );
check( 'leftchange (day 10) 12-11: as on 0.46.38', reads_as_before( $s, d( 11 ), $a ) );

/* ================================================================== */
/*  D5: a judged group moved to another Spa building                   */
/* ================================================================== */
echo "\nB. A judged group moved to another Spa building loses the lines that name only it\n";

// Test Goby (511) and Test Blenny (512), both from 12-01, everything done but the copper test of 12-03 and the
// Metronidazole of 12-04: on 12-05 two lines name both — the test of 12-03, and the run (dose 2 due 12-04, red: 12-02
// + 3 = 12-05 is the last day it holds). Goby moved to 611 on 12-05 at 4 PM: on 12-06 the lines are those of the same
// world without the move (the test of 12-03; the run now broken: no dose since 12-02), naming Blenny only; Goby is
// listed "moved … on 12-05-26", no line names it, it reads as on 0.46.38.
$d5 = static function ( $move ) {
	$s = fresh();
	$a = group( $s, 511, 'Test Goby', 2, d( 1 ) );
	$b = group( $s, 512, 'Test Blenny', 2, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 8 ), array( 'cu@' . d( 3 ), 'metro@' . d( 4 ), 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
	$m5 = m( $s, d( 5 ) );
	if ( $move ) {
		$s->clock = d( 5 ) . ' 16:00:00';
		move( $s, $a, 511, 611, d( 5 ) );
	}
	return array( $s, $a, $b, $m5, m( $s, d( 6 ) ) );
};
list( $s, $a, $b, $m5, $m6 ) = $d5( true );
$still                       = $d5( false )[4];
$lines6                      = static function ( array $m ) {
	return array_map( static function ( $i ) {
		return array( $i['id'], array_values( array_map( 'intval', (array) $i['groups'] ) ) );
	}, $m['items'] );
};
check_same( 'D5 12-05: two lines, each naming both', array( 2, array( $a, $b ), array( $a, $b ) ), array( count( $m5['items'] ), array_values( array_map( 'intval', $m5['items'][0]['groups'] ) ), array_values( array_map( 'intval', $m5['items'][1]['groups'] ) ) ) );
check_same( 'D5 12-06: the lines of the world without the move, naming Blenny only', array_map( static function ( $l ) use ( $b ) {
	return array( $l[0], array( $b ) );
}, $lines6( $still ) ), $lines6( $m6 ) );
check_same( 'D5 12-06: two lines; Goby listed', array( 2, array( $a => 'Test Goby · moved from Building 500 to Building 600 on 12-05-26' ) ), array( count( $m6['items'] ), not_checked_of( $m6 ) ) );
check_same( 'D5 12-06: nothing of Goby judged; it reads as on 0.46.38', array( '', true ), array( judged_in( $m6, $a ), reads_as_before( $s, d( 6 ), $a ) ) );
// Goby alone in Building 500: its two lines go with it (the one allowed way a line goes unanswered).
$s = fresh();
$a = group( $s, 511, 'Test Goby', 2, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 8 ), array( 'cu@' . d( 3 ), 'metro@' . d( 4 ), 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
$m5 = m( $s, d( 5 ) );
$s->clock = d( 5 ) . ' 16:00:00';
move( $s, $a, 511, 611, d( 5 ) );
$m6 = m( $s, d( 6 ) );
check_same( 'D5 alone: two lines on 12-05, none on 12-06', array( 2, 0 ), array( count( $m5['items'] ), count( $m6['items'] ) ) );

/* ================================================================== */
/*  One batch of three, one QT start, a schedule change mid-run         */
/* ================================================================== */
echo "\nC. One batch of three groups in one building: all judged, the rules as before\n";

// Test Goby (511), Test Blenny (512), Test Wrasse (513), all from 12-01, everything done but Metronidazole of 12-06
// (dose 3) and the copper test of 12-05. On 12-07 dose 3 is red (12-04 + 3 = 12-07 is its last day) and the 12-05 test
// is listed — one line each, naming all three. After that morning Building 500 is changed to CQ (no Metronidazole
// run): 12-01 … 12-06 keep 14 Day CM. On 12-08 the run line is still listed, now broken, naming all three; the test
// still listed; nobody on the Not checked list. The shift each had on the day of the change stays: 07, 09, 11 against
// the planned fifth on 12-10: 1 (bath 12-17) — as for one group alone.
$s   = fresh();
$gs  = array( group( $s, 511, 'Test Goby', 2, d( 1 ) ), group( $s, 512, 'Test Blenny', 2, d( 1 ) ), group( $s, 513, 'Test Wrasse', 2, d( 1 ) ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 6 ), array( 'metro@' . d( 6 ), 'cu@' . d( 5 ) ) );
$m7 = m( $s, d( 7 ) );
sched6( $s, 5, 'CQ', d( 7 ) );
cu_read( $s, 5, d( 7 ) );
$m8   = m( $s, d( 8 ) );
$all  = static function ( array $m ) {
	return array_map( static function ( $i ) {
		$g = array_map( 'intval', (array) $i['groups'] );
		sort( $g );
		return array( $i['kind'], $i['due'], $g );
	}, $m['items'] );
};
$want = array( 'run', d( 6 ), $gs );
check( 'batch of three 12-07: the run line (due 12-06) and the test of 12-05, each naming all three; nobody listed', in_array( $want, $all( $m7 ), true ) && in_array( array( 'copper_test', d( 5 ), $gs ), $all( $m7 ), true ) && 2 === count( $m7['items'] ) && array() === not_checked_of( $m7 ), json_encode( $all( $m7 ) ) );
check( 'batch of three 12-08 (CQ since 12-07): the same two lines, naming all three; the run now broken', in_array( $want, $all( $m8 ), true ) && in_array( array( 'copper_test', d( 5 ), $gs ), $all( $m8 ), true ) && 2 === count( $m8['items'] ) && array() === not_checked_of( $m8 ), json_encode( texts( $m8 ) ) );
check_same( 'batch of three 12-08: each shift 1', array( 1, 1, 1 ), array( $m8['shift'][ $gs[0] ] ?? null, $m8['shift'][ $gs[1] ] ?? null, $m8['shift'][ $gs[2] ] ?? null ) );

/* ================================================================== */
/*  Round 6, pass B                                                    */
/* ================================================================== */
echo "\nE. The finish tick keeps the install day's assumption; a move inside a building changes no word\n";

// (TA, seed 602755) Installed 12-04. Test Goby in 611 (Building 600) from 12-01; Metronidazole dose 1 (12-02) is not in
// the log and came before the install day with no dose of it logged before then: taken as given (12-02a); dose 2 given
// 12-04. On the evening of 12-05 the finish tick is switched (off, and in a second world on). Doses 12-06, 12-08, 12-10
// given, 12-12 (the planned extra) not. The tick moves bath days only: 12-06 still counts 02a 04; the run is done on
// 12-10 (02a 04 06 08 10), and on 12-13 and 12-14 no Metronidazole line names the Goby — as without the switch.
foreach ( array( '0' => 'off', '1' => 'on' ) as $to => $word ) {
	$s = fresh( array( 'since' => d( 4 ) ) + ( '1' === $to ? array( 'finish_follows' => false ) : array() ) );
	$g = group( $s, 611, 'Test Goby', 2, d( 1 ) );
	cu_dose( $s, 6, d( 1 ) );
	cu_dose( $s, 6, d( 2 ) );
	metro( $s, 6, d( 4 ) );
	$s->clock = d( 4 ) . ' 09:00:00';
	m( $s, d( 4 ) );
	$s->clock = d( 5 ) . ' 09:00:00';
	$before   = counted( walk( m( $s, d( 5 ) ), 'b6', 'metro', $g ) );
	$s->clock = d( 5 ) . ' 19:00:00';
	$o        = Missed::stored();
	$o['finish_follows'] = '1' === $to;
	Missed::store( $o );
	$same     = counted( walk( m( $s, d( 5 ) ), 'b6', 'metro', $g ) );
	$s->clock = d( 6 ) . ' 09:00:00';
	$m6       = m( $s, d( 6 ) );
	foreach ( array( 6, 8, 10 ) as $n ) {
		metro( $s, 6, d( $n ) );
	}
	$m13 = m( $s, d( 13 ) );
	$m14 = m( $s, d( 14 ) );
	check_same( "TA tick $word 12-05: the counted doses before and after the switch, and on 12-06", array( '12-02a 12-04', '12-02a 12-04', '12-02a 12-04' ), array( $before, $same, counted( walk( $m6, 'b6', 'metro', $g ) ) ) );
	check_same( "TA tick $word 12-13: the run done on 12-10 (02a 04 06 08 10)", array( 'done', '12-02a 12-04 12-06 12-08 12-10' ), array( (string) ( walk( $m13, 'b6', 'metro', $g )['state'] ?? '' ), counted( walk( $m13, 'b6', 'metro', $g ) ) ) );
	$metro = static function ( array $m ) use ( $g ) {
		return array_values( array_filter( naming6( $m, $g ), static function ( $id ) {
			return false !== strpos( $id, 'metro' );
		} ) );
	};
	check_same( "TA tick $word 12-13 and 12-14: no Metronidazole line", array( array(), array() ), array( $metro( $m13 ), $metro( $m14 ) ) );
}

// (J6H, seed 600055) Building 600. Test Goby in 621 from 12-01, everything done but Metronidazole until a new run
// starts 12-16 (doses 12-16, 12-18). Test Blenny checked in to 621 on 12-19 with its copper (after the Goby's planned
// move day 12-16 while the Goby runs late: judged, D1). Both miss Metronidazole due 12-20: on 12-22 one line names both,
// b6|broken:metro|2026-12-20, speaking for the group entered first (the Goby: "no dose since 12-18-26 — the run is
// broken"). In a second world the Goby was moved 621 → 611 on 12-13 (inside Building 600): the same words, the tanks
// and the order of the groups in the brackets aside.
$j6h     = array();
$sorted6 = static function ( array $ids ) {
	$ids = array_map( 'intval', $ids );
	sort( $ids );
	return $ids;
};
foreach ( array( 'stay', 'moved' ) as $how ) {
	$s = fresh();
	$a = group( $s, 621, 'Test Goby', 5, d( 1 ) );
	perfect( $s, 6, d( 1 ), d( 1 ), d( 23 ), array(), false );
	metro( $s, 6, d( 16 ) );
	metro( $s, 6, d( 18 ) );
	if ( 'moved' === $how ) {
		$s->clock = d( 13 ) . ' 18:00:00';
		move( $s, $a, 621, 611, d( 13 ) );
	}
	$s->clock = d( 19 ) . ' 10:00:00';
	$b        = group( $s, 621, 'Test Blenny', 5, d( 19 ) );
	cu_dose( $s, 6, d( 19 ) );
	cu_dose( $s, 6, d( 20 ) );
	$s->clock = d( 22 ) . ' 09:00:00';
	$m        = m( $s, d( 22 ) );
	$line     = null;
	foreach ( $m['items'] as $item ) {
		if ( 'b6|broken:metro|' . d( 20 ) === $item['id'] ) {
			$line = $item;
		}
	}
	$j6h[ $how ] = null === $line ? '' : (string) strtok( (string) $line['text'], '(' );
	check( "J6H ($how) 12-22: one broken Metronidazole line names both, the Goby's words", null !== $line && false !== strpos( (string) $line['text'], 'no dose since 12-18-26 — the run is broken' ) && array( $a, $b ) === $sorted6( (array) $line['groups'] ), null === $line ? json_encode( texts( $m ) ) : (string) $line['text'] );
}
check_same( 'J6H: the words before the brackets are the same with and without the move', $j6h['stay'], $j6h['moved'] );

/* ================================================================== */
/*  A group put in later, dated back                                    */
/* ================================================================== */
echo "\nC2. A group put in later, dated back (the phone unpack of 0.46.38.1 dates the fish the Received day)\n";

// Test Goby (511) and Test Blenny (512) checked in to Building 500 on 12-01, typed that day; everything done but the
// copper test of 12-08: on 12-09 one red line, "No copper reading on 12-08-26", naming both. On 12-10 Test Wrasse is
// put into 513, dated 11-28 (typed 12-10) — or, the other way the owner may choose, dated 12-10. Either way the
// Goby and the Blenny were checked, and asked, before the Wrasse was typed: they stay judged and the red line stays
// until it is answered (ROUND-6 D5: only a move takes a line away unanswered). The Wrasse is the one that came into a
// quarantine already running (the Goby's: QT 12-01, planned move day 12-16; it stood in Building 500 on 12-09 with
// fish): listed, no line, no hold.
foreach ( array( '2026-11-28', '2026-12-10' ) as $dated ) {
	$s        = fresh();
	$s->clock = d( 1 ) . ' 10:00:00';
	$a        = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	$b        = group( $s, 512, 'Test Blenny', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ), array( 'cu@' . d( 8 ) ) );
	$s->clock = d( 9 ) . ' 19:00:00';
	$m9       = m( $s, d( 9 ) );
	$s->clock = d( 10 ) . ' 09:00:00';
	$c        = group( $s, 513, 'Test Wrasse', 2, $dated );
	$m10      = m( $s, d( 10 ) );
	$words    = '2026-11-28' === $dated ? 'Test Wrasse · put in on 12-10-26 (dated 11-28-26) into Building 500, where a quarantine was already running' : 'Test Wrasse · came into Building 500 on 12-10-26, where a quarantine was already running';
	check_same( "dated $dated, 12-09: one red line", array( 'Building 500 · No copper reading on 12-08-26.' ), texts( $m9 ) );
	check_same( "dated $dated, 12-10: the red line stays, nothing else", array( 'Building 500 · No copper reading on 12-08-26.' ), texts( $m10 ) );
	check( "dated $dated, 12-10: the red line still names the Goby and the Blenny", array( $a, $b ) === $sorted6( (array) ( $m10['items'][0]['groups'] ?? array() ) ) );
	check_same( "dated $dated, 12-10: only the Wrasse is on the Not checked list", array( $c => $words ), not_checked_of( $m10 ) );
	check_same( "dated $dated, 12-10: nothing held", array(), $m10['held'] );
}

echo "\nC3. A group typed before its own QT start (Start QT late, a hold answer, a QT-start edit)\n";

// Test Goby (511) checked in to Building 500 (14 Day CM) on 12-01, typed that day, with no step logged; its QT start is
// set to 12-10 — on 12-10, or already on 12-01 for 12-10 — or to 12-06 (set on 12-10). Test Blenny (512) is checked in
// on 12-05 (typed 12-05, QT 12-05) and every step of its schedule is logged from 12-05 to 12-22. The Blenny's
// quarantine runs from 12-05 to its planned move day 12-20 (day 16); on 12-09 (or 12-05 for a QT start of 12-06) the
// Blenny stood in Building 500 with fish. So the Goby started its QT in a quarantine already running: not judged, the
// same words as 0.46.39 alone ("started QT in Building 500 on 12-10-26 …", it stood there before), no red line on
// any day up to 12-21, nothing held. Typing order does not change this: the Blenny was typed (12-05) after the Goby
// (12-01) but before the Goby's QT start, so it is not a group put in later and dated back.
foreach ( array( 'set 12-10 for 12-10' => array( 10, 10 ), 'set 12-01 for 12-10' => array( 1, 10 ), 'set 12-10 for 12-06' => array( 10, 6 ) ) as $how => $when ) {
	$s        = fresh();
	$s->clock = d( 1 ) . ' 10:00:00';
	$a        = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	if ( 1 === $when[0] ) {
		\FisHotel\Misc\Sections\Clean_Room\Qt_Start::set( $s, array( $a ), d( $when[1] ), array( 'actor_id' => 8, 'source' => 'manual' ), d( 1 ), $settings );
	}
	$s->clock = d( 5 ) . ' 10:00:00';
	$b        = group( $s, 512, 'Test Blenny', 3, d( 5 ) );
	perfect( $s, 5, d( 5 ), d( 5 ), d( 22 ) );
	if ( 10 === $when[0] ) {
		$s->clock = d( 10 ) . ' 10:00:00';
		\FisHotel\Misc\Sections\Clean_Room\Qt_Start::set( $s, array( $a ), d( $when[1] ), array( 'actor_id' => 8, 'source' => 'manual' ), d( 10 ), $settings );
	}
	$s->clock = d( 21 ) . ' 19:00:00';
	$words    = 'Test Goby · started QT in Building 500 on ' . ( 10 === $when[1] ? '12-10-26' : '12-06-26' ) . ', where a quarantine was already running';
	$red      = array();
	foreach ( array( 11, 13, 15, 18, 21 ) as $day ) {
		$red = array_merge( $red, texts( m( $s, d( $day ) ) ) );
	}
	check_same( "$how: no red line from 12-11 to 12-21", array(), $red );
	check_same( "$how: the Goby is not judged and listed in 0.46.39's words, reads as 0.46.38", '', apart_on( $s, $a, array( d( 11 ), d( 15 ), d( 21 ) ), $words ) );
	check( "$how: the Blenny is judged (not listed)", ! isset( not_checked_of( m( $s, d( 15 ) ) )[ $b ] ) );
}

echo "\nC4. Two batches typed the same day into one building, one dated back further\n";

// Test Goby and Test Blenny typed on 12-10 into 511, dated 12-01, every step logged 12-01..12-09; Test Wrasse typed
// the same day 12-10 into 513, dated 11-28, no copper. Typing order cannot tell them apart (one day), so the QT-start
// order of 0.46.39 alone decides, exactly: the Wrasse (QT 11-28) is judged and held ("QT has not started … no copper
// since 11-28-26 … (12 days)" on 12-10); the Goby and the Blenny (QT 12-01) came into its quarantine (it stood in
// Building 500 on 11-30 with fish; its planned move day is 12-13): listed "came into Building 500 on 12-01-26 …".
$s        = fresh();
$s->clock = d( 10 ) . ' 09:00:00';
$a        = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$b        = group( $s, 511, 'Test Blenny', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ), array( 'cu@' . d( 8 ) ) );
$s->clock = d( 10 ) . ' 10:00:00';
$c        = group( $s, 513, 'Test Wrasse', 2, '2026-11-28' );
$m10      = m( $s, d( 10 ) );
check_same( 'same day: the Wrasse (dated furthest back) is held, as on 0.46.39 alone', array( 'Building 500 · QT has not started for 2 × Test Wrasse, Tank 513: no copper since 11-28-26, their QT start day (12 days). Nothing else is due for them until it starts.' ), texts( $m10 ) );
check_same(
	'same day: the Goby and the Blenny are listed, as on 0.46.39 alone',
	array(
		$a => 'Test Goby · came into Building 500 on 12-01-26, where a quarantine was already running',
		$b => 'Test Blenny · came into Building 500 on 12-01-26, where a quarantine was already running',
	),
	not_checked_of( $m10 )
);

/* ================================================================== */
/*  A schedule the water had for a night or a few days                 */
/* ================================================================== */
echo "\nF. A run that began when the water came onto a schedule, and that never had a dose\n";

/** Building 600's schedule set at a time of a day, as a Settings save does it (the plan log before and after). */
function at6( $s, $template, $day, $time ) {
	global $protocols;
	$s->clock = $day . ' ' . $time . ':00';
	Missed::note_plans( $s, $day, $protocols );
	$s->buildings[6]['schedule'] = $template;
	Missed::note_plans( $s, $day, $protocols );
}

/** Everything Building 600's To do asks on a day, logged at noon — but the doses of the medications in $not. */
function todo6( $s, $day, array $not = array() ) {
	global $settings, $protocols;
	$s->clock = $day . ' 09:00:00';
	$room     = $s->room( $day, $settings, $protocols );
	foreach ( $room['todo']['blocks'] as $block ) {
		if ( 'system' !== $block['type'] || 6 !== (int) $block['building_id'] ) {
			continue;
		}
		foreach ( $block['items'] as $it ) {
			$med = Protocol::medication_key( (string) $it['label'] );
			if ( ! empty( $it['done'] ) || 'feed' === $it['kind'] || in_array( $med, $not, true ) ) {
				continue;
			}
			if ( 'test' === $it['kind'] ) {
				$log = array( 'kind' => 'copper', 'value' => 2.4, 'note' => '' );
			} elseif ( 'dose' === $it['kind'] && null !== $med && ! \FisHotel\Misc\Sections\Clean_Room\Todo::combo( $it['label'] ) ) {
				$log = array( 'kind' => 'dose', 'value' => 2, 'note' => Protocol::dose_text( $med, 2, 'g' ) );
			} else {
				$log = array( 'kind' => in_array( $it['kind'], \FisHotel\Misc\Sections\Clean_Room\Todo::TICK_KINDS, true ) ? $it['kind'] : 'other', 'value' => null, 'note' => Protocol::tick_key( $it['label'] ) );
			}
			$s->log_building( 6, $log + array( 'actor_id' => 8, 'source' => 'manual', 'logged_at' => \FisHotel\Misc\Sections\Clean_Room\Store::site_noon_utc( $day ) ) );
		}
	}
}

/** The days Building 600's To do asks the move to the Clean Room, from day $a to day $b. */
function move_days6( $s, $a, $b ) {
	global $settings, $protocols;
	$out = array();
	for ( $n = $a; $n <= $b; $n++ ) {
		foreach ( $s->room( d( $n ), $settings, $protocols )['todo']['blocks'] as $block ) {
			foreach ( 'system' === $block['type'] && 6 === (int) $block['building_id'] ? $block['items'] : array() as $it ) {
				if ( 1 === preg_match( \FisHotel\Misc\Sections\Clean_Room\Line_Dates::MOVE_STEP, (string) $it['label'] ) ) {
					$out[] = d( $n );
				}
			}
		}
	}
	return $out;
}

/**
 * Test Goby (621, Building 600) checked in 12-05 = day 1 on 14 Day CF (no Metronidazole; its move day is day 15 =
 * 12-19), every step its To do asks done each morning at 9 AM, but the Metronidazole doses of $not. $changes: the
 * schedule set on a day (12-N-26 = N) at a time. $ans: [ N, verb, fields ] — the first run line of Building 600
 * answered that day at 3 PM, after the day's To do. Returns [ store, group, red lines by day 12-05 … 12-24, answer ].
 */
function cf_cm6( array $changes, array $not = array(), array $ans = array() ) {
	$s = fresh();
	at6( $s, '14 Day CF', d( 1 ), '08:00' );
	$s->clock = d( 5 ) . ' 08:00:00';
	$g        = group( $s, 621, 'Test Goby', 2, d( 5 ) );
	$red      = array();
	for ( $n = 5; $n <= 24; $n++ ) {
		foreach ( $changes as $c ) {
			if ( $n === $c[0] && strcmp( $c[1], '09:00' ) < 0 ) {
				at6( $s, $c[2], d( $n ), $c[1] );
			}
		}
		$red[ d( $n ) ] = texts( m( $s, d( $n ) ) );
		todo6( $s, d( $n ), in_array( $n, $not, true ) ? array( 'metro' ) : array() );
		if ( $ans && $n === $ans[0] ) {
			$item = item_of( m( $s, d( $n ) ), 'run', 'b6' );
			$said = null === $item ? null : answer( $s, d( $n ), $item, $ans[1], $ans[2] );
		}
		foreach ( $changes as $c ) {
			if ( $n === $c[0] && strcmp( $c[1], '09:00' ) >= 0 ) {
				at6( $s, $c[2], d( $n ), $c[1] );
			}
		}
	}
	return array( $s, $g, $red, $said ?? null );
}

// (1) The evening / morning pair (the site prover's case). 12-14 (day 10) at 7 PM Building 600 is set to 14 Day CM, on
// 12-15 at 7 AM back to 14 Day CF, before that morning's To do: no To do ever asked Metronidazole. The day 12-14 ended
// on CM, so a run began on 12-14 (first dose shown 12-15, open_day()); it never had a dose, and 12-15 left CM: it ends
// there. From 12-15 the Goby reads as 0.46.38: no red line, the move asked on 12-19 (day 15 of 14 Day CF), its card and
// To do as with the missed-steps code switched off. (0.46.39 before this pass asked the move on 12-24.)
// (2) The same pair inside one day: 11 AM CM, 5 PM CF on 12-14 — a day that ends on the schedule it began with is no
// change (ROUND-6D D6); also as 0.46.38.
foreach ( array(
	'evening / morning' => array( array( 14, '19:00', '14 Day CM' ), array( 15, '07:00', '14 Day CF' ) ),
	'one day'           => array( array( 14, '11:00', '14 Day CM' ), array( 14, '17:00', '14 Day CF' ) ),
) as $how => $changes ) {
	list( $s, $g, $red ) = cf_cm6( $changes );
	check_same( "$how: no red line 12-05 … 12-24", array(), array_merge( ...array_values( $red ) ) );
	check_same( "$how: the move asked on 12-19 (day 15 of 14 Day CF), as 0.46.38", array( d( 19 ) ), move_days6( $s, 15, 40 ) );
	$differ = array();
	foreach ( array( 15, 17, 19, 20, 22 ) as $n ) {
		if ( ! reads_as_before( $s, d( $n ), $g ) ) {
			$differ[] = d( $n );
		}
	}
	check_same( "$how: card and To do as 0.46.38 on 12-15 … 12-22", array(), $differ );
}

// (3) Three days on 14 Day CM with no Metronidazole. 12-10 (day 6) at 7 PM CM; 12-13 at 7 AM back to CF. The To do
// asked Metronidazole on 12-11 (the run's dose 1, the day after the change: open_day()) and 12-12; neither given (the
// fluke dose of 12-12 was). 12-12 (still CM): "dose 1 of 5 was due 12-11-26 … Today is the last day this run holds" (as
// before this pass). From 12-13 the water has left CM and the run never had a dose: it ends — it asks nothing and moves
// no bath or move day; its open red line stays listed (ROUND-6 D5), without "The bath moves to …" (the bath does not
// move). The move is asked on 12-19, as 0.46.38. Answering "Not done" takes the line away and moves nothing; answering
// "It was done on 12-11-26 — log it now" logs a real dose: then the run is one with a dose (below, (4)).
list( $s, $g, $red ) = cf_cm6( array( array( 10, '19:00', '14 Day CM' ), array( 13, '07:00', '14 Day CF' ) ), array( 11, 12 ) );
$open = 'Building 600 · Metronidazole dose 1 of 5 was due 12-11-26 and is not logged. The schedule of Building 600 has no Metronidazole run now: nothing more of this run is asked there.';
check_same( 'three days on CM, no dose: 12-12 (on CM) as before this pass', array( 'Building 600 · Metronidazole dose 1 of 5 was due 12-11-26 and is not logged. Today is the last day this run holds; the doses after it move one day later. The bath moves to 12-26-26.' ), $red[ d( 12 ) ] );
check_same( 'three days on CM, no dose: 12-13 and 12-24 the open line stays, the bath not moved', array( array( $open ), array( $open ) ), array( $red[ d( 13 ) ], $red[ d( 24 ) ] ) );
check_same( 'three days on CM, no dose: the move asked on 12-19, as 0.46.38', array( d( 19 ) ), move_days6( $s, 13, 40 ) );
check( 'three days on CM, no dose: card and To do as 0.46.38 on 12-16', reads_as_before( $s, d( 16 ), $g ) );
$item = item_of( m( $s, d( 16 ) ), 'run', 'b6' );
check_same( 'three days on CM, no dose: the line offers log it now / Not done', array( 'done', 'skip' ), null === $item ? null : verbs( $item, d( 16 ) ) );
$skip = clone $s;
answer( $skip, d( 16 ), $item, 'skip', array( 'reason' => 'none in stock' ) );
check_same( '…"Not done": the line goes, nothing red, the move still 12-19', array( array(), array( d( 19 ) ) ), array( texts( m( $skip, d( 17 ) ) ), move_days6( $skip, 16, 40 ) ) );
answer( $s, d( 16 ), $item, 'done', array( 'amount' => '5.1', 'unit' => 'g' ) );
$done_moves = move_days6( $s, 16, 40 );

// (4) The same three days with the dose of 12-11 given (and 12-12's not): a run with a real dose keeps its rule (not
// changed by this pass). Dose 1 on 12-11 (day 7); its 5 doses every other day end 12-19, 5 days after 14 Day CM's last
// Metronidazole day (day 10 = 12-14): shift 5, the move asked on 12-24 (12-19 + 5), as 0.46.39 read it before this
// pass — the same after "log it now" above.
list( $s4, $g4, $red4 ) = cf_cm6( array( array( 10, '19:00', '14 Day CM' ), array( 13, '07:00', '14 Day CF' ) ), array( 12 ) );
check_same( 'one dose given on CM: the move day as before this pass (12-24), and as after "log it now"', array( array( d( 24 ) ), array( d( 24 ) ) ), array( move_days6( $s4, 13, 40 ), $done_moves ) );

// (5) The only real dose given on the day the water left 14 Day CM (VERIFY-F must 1, driver seed 961620). 12-10 (day 6)
// at 7 PM CM; 12-11 back to CF at 7 PM (or 3 PM): the day 12-11 ended on CF, but its To do was drawn at 9 AM on CM
// and asked Metronidazole dose 1 (the day after the change, open_day()), and it was given at noon. 14 Day CF asks no
// Metronidazole that day, so that dose is this run's: a run with a real dose, read as in (4): dose 1 on 12-11, 5 doses
// every other day end 12-19, 5 days past CM's last Metronidazole day 12-14 — the move asked on 12-24 (12-19 + 5), as
// 0.46.39 read it before pass F (efd7c7b). (Pass F read it as a run with no dose: 12-19.)
// The same with dose 1 missed on 12-11 and given on 12-12, the day the water left (7 PM): red on 12-12 "Today is the
// last day this run holds" (as before), dose 1 on 12-12, the run ends 12-20, shift 6: the move asked on 12-25.
foreach ( array( '19:00', '15:00' ) as $back ) {
	list( $s5 ) = cf_cm6( array( array( 10, '19:00', '14 Day CM' ), array( 11, $back, '14 Day CF' ) ) );
	check_same( "dose given on the day it left CM (back at $back): the move asked on 12-24, as a run with a dose", array( d( 24 ) ), move_days6( $s5, 12, 40 ) );
}
list( $s5 ) = cf_cm6( array( array( 10, '19:00', '14 Day CM' ), array( 12, '19:00', '14 Day CF' ) ), array( 11 ) );
check_same( 'dose 1 missed, given late on the day it left CM: the move asked on 12-25', array( d( 25 ) ), move_days6( $s5, 13, 40 ) );

// (6) (3)'s world, its open line answered "It was done on 12-11-26 — log it now" only on or after the move day 12-19, the
// fish still in the Spa (SITE-F must: answered on 12-27 for the dose of 12-22 it moved the bath to 01-04-27 and listed
// "Formalin was due 12-26-26", a step no To do asked — the To do of 12-26 asked the move). The To do of 12-19 asked the
// move and nothing after: finished is finished. The dose is logged on its day (the record), the line goes, and the move
// day stays 12-19; nothing is red on the days after the answer. Answered on 12-21 (move due 12-19, 2 days ago) and on
// 12-19 itself (after that day's To do, which asked the move). (Before the move day, (3): the bath moves, 12-24.)
foreach ( array( 21, 19 ) as $n ) {
	list( $s6, $g6, $red6, $said6 ) = cf_cm6( array( array( 10, '19:00', '14 Day CM' ), array( 13, '07:00', '14 Day CF' ) ), array( 11, 12 ), array( $n, 'done', array( 'amount' => '5.1', 'unit' => 'g' ) ) );
	$after = array();
	for ( $k = $n + 1; $k <= 24; $k++ ) {
		$after = array_merge( $after, $red6[ d( $k ) ] );
	}
	check_same(
		"log it now on 12-$n (after the move day's To do): logged, nothing red after, the move still 12-19",
		array( 'Logged for 12-11-26: Metronidazole 5.1 g (entered 12-' . $n . '-26).', array(), array( d( 19 ) ) ),
		array( is_array( $said6 ) ? ( $said6['message'] ?? '' ) : $said6, $after, move_days6( $s6, 13, 40 ) )
	);
}

// (7) The open line through more changes, the water coming back onto 14 Day CM on the day the Goby reached its bath and
// move day (ROUND-6E R11; invariants seed 999866). 12-13 (day 9) at 7 PM to 14 Day CM: the run's dose 1 is shown on
// 12-14 (day 10, CM's last Metronidazole day; open_day()), never given (nor any later Metronidazole). 12-15: "Today is
// the last day this run holds"; 12-16: the run is broken (due 12-14). 12-16 at 7 PM back to 14 Day CF: the run never
// had a dose and ends (F2); its line stays, "has no Metronidazole run now". 12-18 at 3 PM to Trifecta, still listed.
// 12-19 (day 15) is the bath and move day of CF and of Trifecta; that evening (or at 7 AM, before that day's To do)
// back to 14 Day CM: a day it reached its bath and move day, so CM asks no Metronidazole (done is done) and its bath
// and move day is CM's day 16 = 12-20, as before this pass. The broken line of 12-14 stays listed every day until
// answered — the fish are still in 621 — now "Building 600 asks nothing more of this run." (CM has a Metronidazole run;
// none is asked). Before this pass it was gone from 12-20 (12-19 for the 7 AM change), unanswered.
// Answered on 12-21 (after the move day's To do): "Not done" takes the line away and moves nothing; "log it now" logs
// the dose on 12-14, the line goes, nothing is red after and the move day stays 12-20 (finished is finished, pass G
// (C)). The same answered on 12-19, the day it reached CF's bath and move day: the move day stays 12-20.
$cm7     = array(
	'evening' => array( array( 13, '19:00', '14 Day CM' ), array( 16, '19:00', '14 Day CF' ), array( 18, '15:00', 'Trifecta' ), array( 19, '19:00', '14 Day CM' ) ),
	'7 AM'    => array( array( 13, '19:00', '14 Day CM' ), array( 16, '19:00', '14 Day CF' ), array( 19, '07:00', '14 Day CM' ) ),
);
$open7   = 'Building 600 · Metronidazole dose 1 of 5 was due 12-14-26 and is not logged. The schedule of Building 600 has no Metronidazole run now: nothing more of this run is asked there.';
$over7   = 'Building 600 · Metronidazole dose 1 of 5 was due 12-14-26 and is not logged. Building 600 asks nothing more of this run.';
$no7     = range( 14, 24 );
foreach ( $cm7 as $how => $changes ) {
	list( $s7, , $red7 ) = cf_cm6( $changes, $no7 );
	$want = array();
	for ( $n = 17; $n <= 24; $n++ ) {
		$want[ d( $n ) ] = array( $n < ( 'evening' === $how ? 20 : 19 ) ? $open7 : $over7 );
	}
	check_same( "back on 14 Day CM on its bath and move day ($how): the broken line of 12-14 listed every day 12-17 … 12-24", $want, array_slice( $red7, 12, 8, true ) );
	check_same( "…($how) the move asked on 12-20, as before this pass", array( d( 20 ) ), move_days6( $s7, 13, 40 ) );
	foreach ( array( 21, 19 ) as $n ) {
		foreach ( array( 'skip' => array( 'reason' => 'none in stock' ), 'done' => array( 'amount' => '5.1', 'unit' => 'g' ) ) as $verb => $more ) {
			list( $s7a, , $red7a, $said7 ) = cf_cm6( $changes, $no7, array( $n, $verb, $more ) );
			$after = array();
			for ( $k = $n + 1; $k <= 24; $k++ ) {
				$after = array_merge( $after, $red7a[ d( $k ) ] );
			}
			$msg = 'skip' === $verb ? 'Answered: Metronidazole dose 1 of 12-14-26 — not done: none in stock.' : 'Logged for 12-14-26: Metronidazole 5.1 g (entered 12-' . $n . '-26).';
			check_same( "…($how) answered \"$verb\" on 12-$n: nothing red after, the move still 12-20", array( $msg, array(), array( d( 20 ) ) ), array( is_array( $said7 ) ? ( $said7['message'] ?? '' ) : $said7, $after, move_days6( $s7a, 13, 40 ) ) );
		}
	}
}

echo "\nG. A known limit: a schedule changed on the finish day and on the next days (accepted, ROUND-6E R7)\n";

/**
 * Test Goby (621, Building 600) checked in 12-05 = day 1 on Trifecta, every step its To do asks done each morning at
 * 9 AM (none on 12-20 when $quiet20). $changes as cf_cm6() ('' = the default, 14 Day CM). Returns [ store, group,
 * by day 12-19 … 12-24: [ the "move was due" date of its card ('' none), the same with the missed-steps code
 * switched off (0.46.38), its red lines, held ], the labels of the 12-20 To do ].
 */
function known6( array $changes, $quiet20 = false ) {
	$s = fresh();
	at6( $s, 'Trifecta', d( 1 ), '08:00' );
	$s->clock = d( 5 ) . ' 08:00:00';
	$g        = group( $s, 621, 'Test Goby', 2, d( 5 ) );
	$by       = array();
	$asked20  = array();
	$due      = static function ( $occ ) {
		foreach ( (array) ( $occ['past_due'] ?? array() ) as $p ) {
			if ( 'finish' === ( $p['case'] ?? '' ) ) {
				return (string) ( $p['due'] ?? '' );
			}
		}
		return '';
	};
	for ( $n = 5; $n <= 24; $n++ ) {
		foreach ( $changes as $c ) {
			if ( $n === $c[0] && strcmp( $c[1], '09:00' ) < 0 ) {
				at6( $s, $c[2], d( $n ), $c[1] );
			}
		}
		if ( $n >= 19 ) {
			$s->clock = d( $n ) . ' 09:00:00';
			$mm       = m( $s, d( $n ) );
			$on       = share_of( $s, d( $n ), $g );
			$off      = share_of( $s, d( $n ), $g, true );
			$by[ d( $n ) ] = array( $due( $on[0] ?? array() ), $due( $off[0] ?? array() ), texts( $mm ), in_array( (int) $g, array_map( 'intval', (array) $mm['held'] ), true ) );
		}
		if ( 20 === $n ) {
			$asked20 = move_days6( $s, 20, 20 );
		}
		if ( ! ( $quiet20 && 20 === $n ) ) {
			todo6( $s, d( $n ) );
		}
		foreach ( $changes as $c ) {
			if ( $n === $c[0] && strcmp( $c[1], '09:00' ) >= 0 ) {
				at6( $s, $c[2], d( $n ), $c[1] );
			}
		}
	}
	return array( $s, $g, $by, $asked20 );
}

// The pinned behaviour of 0.46.39 — an accepted known limit (ROUND-6E R7), not a promise: a later change that moves
// these dates is seen here. QT 12-05 = day 1. Trifecta's Clean Room day is day 15 = 12-19; 14 Day CM's (the default,
// schedule '') bath and move day is day 16 = 12-20. Nothing is missed, the Goby is past its move day and still in the
// Spa.
// H1 (invariants seed 992558): 12-19 3 PM off (14 Day CM); 12-20 7 AM Trifecta again, before that day's To do (Trifecta
// day 16 asks nothing), 3 PM off again; 12-21 3 PM Trifecta again. Card: "move was due" 12-19 on 12-20; 12-20 from
// 12-21 on, for good (12-20 is the day CM's To do would ask the move; the clamp, R1). 0.46.38 shows 12-19 on 12-20,
// 12-20 on 12-21 and 12-19 again from 12-22.
// H2: the same, but the Trifecta interlude of 12-20 is at 10 AM – 11 AM, after that day's To do, which was drawn on 14
// Day CM (day 16) and asked "Bath, then move to the Clean Room": no "due" date on 12-20, then 12-20 from 12-21 on, for
// good (0.46.38 goes back to 12-19 from 12-22, against done is done).
// With nothing logged on 12-20 the stored plan log and rows are the same in H1 and H2 (the plan log keeps days, not
// times), so one of the two must differ from the day first seen; 0.46.39 keeps H2 right and H1 one day later than
// 0.46.38 (nothing red, nothing held). The invariants test (I11) accepts such a move once, by one day, only when the
// schedule changed on two later days or more.
$h1 = array( array( 19, '15:00', '' ), array( 20, '07:00', 'Trifecta' ), array( 20, '15:00', '' ), array( 21, '15:00', 'Trifecta' ) );
$h2 = array( array( 19, '15:00', '' ), array( 20, '10:00', 'Trifecta' ), array( 20, '11:00', '' ), array( 21, '15:00', 'Trifecta' ) );
list( , , $k1, $a1 ) = known6( $h1 );
list( , , $k2, $a2 ) = known6( $h2 );
$col = static function ( array $by, $i ) {
	$out = array();
	foreach ( $by as $day => $row ) {
		$out[ substr( $day, 5 ) ] = $row[ $i ];
	}
	return $out;
};
$none = array( '12-19' => array(), '12-20' => array(), '12-21' => array(), '12-22' => array(), '12-23' => array(), '12-24' => array() );
$no   = array( '12-19' => false, '12-20' => false, '12-21' => false, '12-22' => false, '12-23' => false, '12-24' => false );
check_same( 'H1 (known): "move was due" 12-19 on 12-20, then 12-20 from 12-21 for good', array( '12-19' => '', '12-20' => d( 19 ), '12-21' => d( 20 ), '12-22' => d( 20 ), '12-23' => d( 20 ), '12-24' => d( 20 ) ), $col( $k1, 0 ) );
check_same( 'H1: 0.46.38 shows 12-19, 12-20, then 12-19 again', array( '12-19' => '', '12-20' => d( 19 ), '12-21' => d( 20 ), '12-22' => d( 19 ), '12-23' => d( 19 ), '12-24' => d( 19 ) ), $col( $k1, 1 ) );
check_same( 'H1: nothing red, nothing held; the 12-20 To do asks no move', array( $none, $no, array() ), array( $col( $k1, 2 ), $col( $k1, 3 ), $a1 ) );
check_same( 'H2: the 12-20 To do asks the move; "move was due" 12-20 from 12-21 for good', array( array( d( 20 ) ), array( '12-19' => '', '12-20' => '', '12-21' => d( 20 ), '12-22' => d( 20 ), '12-23' => d( 20 ), '12-24' => d( 20 ) ) ), array( $a2, $col( $k2, 0 ) ) );
check_same( 'H2: 0.46.38 goes back to 12-19 from 12-22', array( '12-19' => '', '12-20' => '', '12-21' => d( 20 ), '12-22' => d( 19 ), '12-23' => d( 19 ), '12-24' => d( 19 ) ), $col( $k2, 1 ) );
check_same( 'H2: nothing red, nothing held', array( $none, $no ), array( $col( $k2, 2 ), $col( $k2, 3 ) ) );
// Why both cannot hold: with nothing logged on 12-20, the stored plan log and rows are the same after 12-21.
list( $q1 ) = known6( $h1, true );
$st1        = array( get_option( Missed::OPTION ), $q1->logs );
list( $q2 ) = known6( $h2, true );
$st2        = array( get_option( Missed::OPTION ), $q2->logs );
check( 'H1 and H2 with nothing logged on 12-20: the same stored plan log and rows', $st1 === $st2, json_encode( array( $st1, $st2 ) ) );

echo "\nH. The finish tick after a change back onto a schedule whose Metronidazole days are gone (I6)\n";

// (Hot invariants seed 911561) Test Goby (611, Building 600, 14 Day CM) from 12-01 = day 1: everything done to 12-09 —
// Metronidazole 12-02, 12-04, 12-06, 12-08 (doses 1–4), the fluke treatment 12-08. Day 10 = 12-10: the To do asks dose
// 5; at 3 PM Building 600 is changed to $to (no Metronidazole run): dose 5 not given. 12-13 (day 13) at 3 PM back to 14
// Day CM: every Metronidazole day of it (2 … 12, the extra on day 12 too) is gone, so the change starts no run (ROUND-6E
// R3): from 12-14 no Metronidazole walk. A Metronidazole dose is logged on 12-14 all the same. On the evening of 12-15
// the finish tick is switched off: a change of the plan that leaves the run as it was. The tick moves bath days only —
// never a dose counted (ROUND-3 T2.2, invariants I6): on 12-15 after the switch and on 12-16 there is still no
// Metronidazole walk (before this case's fix the walk came back as run 2: 12-02 … 12-08 and 12-14 counted).
foreach ( array( 'Trifecta', '14 Day CF' ) as $to ) {
	$s = fresh();
	$g = group( $s, 611, 'Test Goby', 2, d( 1 ) );
	perfect( $s, 6, d( 1 ), d( 1 ), d( 9 ) );
	$all = static function ( array $m ) {
		$out = array();
		foreach ( (array) $m['waters'] as $w => $water ) {
			foreach ( (array) ( $water['courses'] ?? array() ) as $med => $c ) {
				foreach ( (array) $c['per_group'] as $id => $one ) {
					$out[ "$w|$med|$id" ] = $one['state'] . ' ' . counted( $one ) . ' run ' . (int) ( $one['run_no'] ?? 0 );
				}
			}
		}
		ksort( $out );
		return $out;
	};
	$seen = array();
	for ( $n = 1; $n <= 16; $n++ ) {
		$s->clock = d( $n ) . ' 09:00:00';
		$mm       = m( $s, d( $n ) );
		if ( $n >= 14 ) {
			$seen[ d( $n ) ] = $all( $mm );
		}
		if ( 10 === $n ) {
			at6( $s, $to, d( 10 ), '15:00' );
		}
		if ( 13 === $n ) {
			at6( $s, '', d( 13 ), '15:00' );
		}
		if ( 14 === $n ) {
			metro( $s, 6, d( 14 ) );
		}
		if ( 15 === $n ) {
			$s->clock            = d( 15 ) . ' 19:00:00';
			$o                   = Missed::stored();
			$o['finish_follows'] = false;
			Missed::store( $o );
			Missed::note_plans( $s, d( 15 ), $protocols );
			$seen['tick'] = $all( m( $s, d( 15 ) ) );
		}
	}
	$no_metro = static function ( array $walks ) {
		return array() === array_filter( array_keys( $walks ), static function ( $k ) {
			return false !== strpos( $k, '|metro|' );
		} );
	};
	check( "($to) back on 14 Day CM after its Metronidazole days: no Metronidazole walk on 12-14 and 12-15", $no_metro( $seen[ d( 14 ) ] ) && $no_metro( $seen[ d( 15 ) ] ), json_encode( $seen ) );
	check_same( "($to) the finish tick off on the evening of 12-15: every walk as before it", $seen[ d( 15 ) ], $seen['tick'] );
	check( "($to) …and on 12-16 still no Metronidazole walk", $no_metro( $seen[ d( 16 ) ] ), json_encode( $seen[ d( 16 ) ] ) );
}

echo "\nI. A dose typed in after the bath and move day moves nothing (finished is finished, ROUND-6E R8)\n";

/**
 * Test Goby (621, Building 600) checked in 12-05 = day 1 on CQ (the fluke medication on days 7, 11, 13; the freshwater
 * bath and move day 16 = 12-20), every step its To do asks done each morning at 9 AM but the second fluke dose (day 11
 * = 12-15). At
 * 3 PM on 12-17 (day 13) Building 600 is set to 14 Day CM (its fluke run: days 8 and 14), at 3 PM on 12-20 (day 16,
 * the bath and move day of both) back to CQ — or, $back false, it stays on 14 Day CM (whose run the To do walks).
 * The red line of 12-15 answered on day $ans at 3 PM ($verb). Returns by day 12-19 … 12-25: [ finished, shift, red
 * line ids ].
 */
function late6( $ans, $verb, $back = true ) {
	global $fk;
	$s = fresh();
	at6( $s, 'CQ', d( 1 ), '08:00' );
	$s->clock = d( 5 ) . ' 08:00:00';
	$g        = group( $s, 621, 'Test Goby', 2, d( 5 ) );
	$by       = array();
	for ( $n = 5; $n <= 25; $n++ ) {
		$s->clock = d( $n ) . ' 08:30:00';
		$mm       = m( $s, d( $n ) );
		if ( $n >= 19 ) {
			$by[ substr( d( $n ), 5 ) ] = array( (string) ( $mm['finished'][ $g ] ?? '' ), (int) ( $mm['shift'][ $g ] ?? -1 ), array_column( $mm['items'], 'id' ) );
		}
		todo6( $s, d( $n ), 15 === $n ? array( $fk ) : array() );
		if ( $n === $ans ) {
			foreach ( m( $s, d( $n ) )['items'] as $item ) {
				if ( late6_id() === (string) $item['id'] ) {
					answer( $s, d( $n ), $item, $verb, 'done' === $verb ? array( 'amount' => '2', 'unit' => 'g' ) : array( 'reason' => 'none in stock' ) );
				}
			}
		}
		if ( 17 === $n ) {
			at6( $s, '', d( 17 ), '15:00' );
		}
		if ( 20 === $n && $back ) {
			at6( $s, 'CQ', d( 20 ), '15:00' );
		}
	}
	return $by;
}

/** The id of the red line of the second fluke dose of CQ (day 11 = 12-15), as the To do names that step. */
function late6_id() {
	global $fk;
	foreach ( Protocol::templates()['CQ'] as $step ) {
		if ( 'dose' === $step['kind'] && 11 === (int) $step['day'] && $fk === Protocol::medication_key( (string) $step['label'] ) ) {
			return 'b6|' . Protocol::tick_key( (string) $step['label'] ) . '|' . d( 15 );
		}
	}
	return '';
}

// (Hot invariants seeds 912949, 915452) Logged on 12-20 (the bath and move day, after its To do), 12-21 or 12-23:
// before this case's fix the late dose read the 14 Day CM fluke run again (dose 1 on 12-15, dose 2 due 12-21: shift 3),
// the group was not finished any more and the copper tests of 12-20 … 12-22, which no To do had asked (the group had
// finished), were red. Now: finished on 12-20 every morning, shift 0, nothing red after the answer.
$open = array( late6_id() );
foreach ( array( 20, 21, 23 ) as $ans ) {
	$by   = late6( $ans, 'done' );
	$want = array();
	for ( $n = 19; $n <= 25; $n++ ) {
		$want[ substr( d( $n ), 5 ) ] = array( $n >= 20 ? d( 20 ) : '', 0, $n <= $ans ? $open : array() );
	}
	check_same( "\"log it now\" on 12-$ans: finished on 12-20 every morning, shift 0, nothing red after the answer", $want, $by );
}
// The same with Building 600 left on 14 Day CM (hot invariants seed 1112820: the To do walks that run itself): before
// this case's fix the late dose put the bath and move day four days later (12-24) and the copper tests of 12-20 and
// 12-21 were red; now finished on 12-20, nothing red after the answer.
foreach ( array( 21, 23 ) as $ans ) {
	$by   = late6( $ans, 'done', false );
	$want = array();
	for ( $n = 19; $n <= 25; $n++ ) {
		$want[ substr( d( $n ), 5 ) ] = array( $n >= 20 ? d( 20 ) : '', 0, $n <= $ans ? $open : array() );
	}
	check_same( "(14 Day CM kept) \"log it now\" on 12-$ans: finished on 12-20 every morning, shift 0, nothing red after the answer", $want, $by );
}
// Logged on 12-19, the day before the bath and move day: the To do of 12-20 was read with it — as before this case's
// fix, the fluke run of 14 Day CM goes on (dose 2 due 12-21) and the bath and move day moves to 12-23; nothing red.
$by = late6( 19, 'done' );
check_same( '"log it now" on 12-19: as before — finished on 12-23 (shift 3), nothing red', array( '12-19' => array( '', 0, $open ), '12-20' => array( '', 3, array() ), '12-23' => array( d( 23 ), 3, array() ), '12-25' => array( d( 23 ), 3, array() ) ), array_intersect_key( $by, array_flip( array( '12-19', '12-20', '12-23', '12-25' ) ) ) );
// "Not done" on 12-21: nothing moves.
$by   = late6( 21, 'skip' );
$want = array();
for ( $n = 19; $n <= 25; $n++ ) {
	$want[ substr( d( $n ), 5 ) ] = array( $n >= 20 ? d( 20 ) : '', 0, $n <= 21 ? $open : array() );
}
check_same( '"Not done" on 12-21: finished on 12-20, nothing red after', $want, $by );

/* ================================================================== */
/*  The list's words                                                   */
/* ================================================================== */
echo "\nD. The Not checked block\n";
$text = Missed::not_checked_text( array( 'not_checked' => array( array( 'id' => 1, 'text' => 'Test Goby · moved from Building 500 to Building 600 on 12-15-26' ) ) ) );
check( 'the heading names all three kinds and ends with what to do', false !== strpos( $text, 'temporary tank' ) && false !== strpos( $text, 'moved from one Spa building to another' ) && false !== strpos( $text, 'came into a quarantine already running' ) && 'Count their doses by hand.' === substr( $text, -strlen( 'Count their doses by hand.' ) ), $text );

fh_finish();
