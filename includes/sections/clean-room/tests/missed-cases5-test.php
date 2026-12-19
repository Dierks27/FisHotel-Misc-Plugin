<?php
/**
 * Missed steps (0.46.39, round 5): only fish in Spa buildings are judged.
 * A group that is or was in a temporary tank during its quarantine, and a
 * past order, read exactly as on 0.46.38; the Not checked list names the
 * first kind. Then the round-4 findings that stay in scope, each worked by
 * hand with its dates on paper in the comment over it.
 *
 * Spa 500 (Building 500, water b5, tanks 511–513) and Spa 600 (b6, tanks
 * 611, 621) run 14 Day CM unless said. A group checked in on 12-01-26 is
 * day 1, so day N = 12-N-26: copper to 2.0 day 1, to 2.4 day 2, the copper
 * test days 2–15, Metronidazole days 2, 4, 6, 8, 10 (5 in a run, every
 * other day; 3 apart still holds; the 6th, day 12, a planned extra), the
 * fluke treatment days 8 and 14, the bath and move day 16. TEMP 1 · 901 is
 * the temporary tank. Installed 11-01-26 unless said.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-cases5-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Store;

/** The temporary tank 901 set up for quarantine on $day on $template, its first copper logged. */
function tank5( $s, $day, $template = '14 Day CM' ) {
	global $settings;
	$s->clock = $day . ' 07:30:00';
	Front_Desk::perform( 'setup', array( 'store' => $s, 'settings' => $settings, 'today' => $day, 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => $template, 'start_date' => $day ) );
	$t = $s->tank_by_number( 901 );
	$s->log_tank( (int) $t['id'], array( 'kind' => 'dose', 'value' => 30, 'note' => Protocol::dose_text( 'copper', 30, 'ml' ), 'logged_at' => Store::site_noon_utc( $day ) ) );
	$s->clock = '2026-11-20 18:00:00';
}

/** A building's schedule changed in Settings on $day (3 PM), as a save does it (the plan log before and after). */
function sched5( $s, $bid, $template, $day ) {
	global $protocols;
	$s->clock = $day . ' 15:00:00';
	Missed::note_plans( $s, $day, $protocols );
	$s->buildings[ $bid ]['schedule'] = $template;
	Missed::note_plans( $s, $day, $protocols );
}

/** The ids of the lines that name a group. */
function naming5( array $m, $g ) {
	$out = array();
	foreach ( $m['items'] as $item ) {
		if ( in_array( (int) $g, array_map( 'intval', (array) ( $item['groups'] ?? array() ) ), true ) ) {
			$out[] = (string) $item['id'];
		}
	}
	return $out;
}

/** The temporary tank's To do block as drawn, with the missed-steps code on ($off false) or switched off. */
function tank_block5( $s, $day, $off = false ) {
	global $settings, $protocols;
	$s->missed_off = $off;
	$room          = $s->room( $day, $settings, $protocols );
	$s->missed_off = false;
	foreach ( (array) ( $room['todo']['blocks'] ?? array() ) as $b ) {
		if ( 'temp' === $b['type'] ) {
			return $b;
		}
	}
	return null;
}

/** A group's planned Clean Room day and its past-due words as the room's tanks carry them. */
function due5( $s, $day, $g ) {
	global $settings, $protocols;
	foreach ( $s->room( $day, $settings, $protocols )['tanks'] as $t ) {
		foreach ( $t['occupants'] as $o ) {
			if ( (int) $o['id'] === (int) $g ) {
				return array( (string) ( $o['finish_planned'] ?? '' ), json_encode( $o['past_due'] ?? array() ) );
			}
		}
	}
	return array( '', '' );
}

/** "state [counted]" of a group's walk of a medication in a water. */
function w5( array $m, $water, $med, $g ) {
	$w = walk( $m, $water, $med, $g );
	return null === $w ? '-' : $w['state'] . ' [' . counted( $w ) . ']';
}

/** Every step a building's To do block shows on a day, done as asked (the feeding aside, and medication $but); returns the labels shown. */
function do5( $s, $bid, $day, $but = '' ) {
	global $settings, $protocols;
	$labels = array();
	foreach ( $s->room( $day, $settings, $protocols )['todo']['blocks'] as $b ) {
		if ( 'system' !== $b['type'] || (int) $bid !== (int) $b['building_id'] ) {
			continue;
		}
		foreach ( $b['items'] as $it ) {
			$labels[] = (string) $it['label'];
			if ( 'feed' === $it['kind'] || ! empty( $it['done'] ) ) {
				continue;
			}
			$med = Protocol::medication_key( (string) $it['label'] );
			if ( '' !== $but && $but === $med ) {
				continue;
			}
			if ( 'test' === $it['kind'] ) {
				cu_read( $s, $bid, $day );
			} elseif ( 'dose' === $it['kind'] ) {
				log_on( $s, $bid, $day, 'dose', Protocol::dose_text( null !== $med ? $med : 'copper', 2, 'g' ), 2 );
			} else {
				log_on( $s, $bid, $day, $it['kind'], Protocol::tick_key( (string) $it['label'] ) );
			}
		}
	}
	return $labels;
}

echo "A. The gate: Spa buildings only (ROUND-5 S1–S4)\n";

// Test Goby (511) and Test Blenny (512) from 12-01; everything done but the Metronidazole of 12-06 and 12-08 (dose 3
// of 5): 12-07 is the last day it holds, 12-08 the run is broken — one line naming both. TEMP 1 · 901 (14 Day CM) set up on
// 12-01. Goby moves into the tank on 12-07 (noon): from 12-08 it is not judged — the line names Blenny only, Goby has
// no hold, shift, finish or steps of the missed-steps code, and the Not checked block names it, "since 12-07-26".
// The tank's To do is what the To do builds with the missed-steps code switched off. Goby moves back to 511 on 12-09:
// still not judged ("back in Building 500, was in TEMP 1"). Its 0.46.38 bath day is 12-16: listed to 12-16, not on 12-17.
$s     = fresh();
tank5( $s, d( 1 ) );
$goby  = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$blen  = group( $s, 512, 'Test Blenny', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 20 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
$m7 = m( $s, d( 7 ) );
check( '12-07: the last-day Metronidazole line names both groups', 1 === count( naming5( $m7, $goby ) ) && naming5( $m7, $goby ) === naming5( $m7, $blen ), json_encode( texts( $m7 ) ) );
move( $s, $goby, 511, 901, d( 7 ) );
$m8 = m( $s, d( 8 ) );
check( '12-08: no line names Goby (it went into the tank)', array() === naming5( $m8, $goby ), json_encode( texts( $m8 ) ) );
check( '12-08: the broken Metronidazole line names Blenny', 1 === count( naming5( $m8, $blen ) ), json_encode( texts( $m8 ) ) );
check( '12-08: Goby has no hold, shift, finish or steps of its own', ! in_array( $goby, $m8['held'], true ) && ! isset( $m8['shift'][ $goby ] ) && ! isset( $m8['finished'][ $goby ] ) && ! isset( $m8['todo_steps'][ $goby ] ) && ! isset( $m8['shift_why'][ $goby ] ), json_encode( array( $m8['shift'], $m8['held'] ) ) );
check( '12-08: no line is about the tank', array() === array_filter( $m8['items'], static function ( $i ) { return 0 === strpos( (string) $i['water'], 's' ); } ) );
check( '12-08: Not checked names Goby only', array( $goby ) === array_map( 'intval', array_column( (array) ( $m8['not_checked'] ?? array() ), 'id' ) ), json_encode( $m8['not_checked'] ?? null ) );
$nc = method_exists( Missed::class, 'not_checked_text' ) ? Missed::not_checked_text( $m8 ) : ''; // (Not on b7c1f15.)
check_contains( '12-08: the words name it and the day it went in', 'Test Goby · in TEMP 1', $nc );
check_contains( '12-08: … since 12-07-26', 'since 12-07-26', $nc );
check_contains( '12-08: … and say what to do', 'Count their doses by hand.', $nc );
$phone = Front_Desk::todo_screen( $s->room( d( 8 ), $settings, $protocols )['todo'], $settings );
check_same( '12-08: the phone\'s list carries the block under its own key, the same words', $nc, $phone['not_checked_text'] ?? '' );
check( '…and the red box carries none of it', false === strpos( json_encode( $phone['missed'] ?? array() ), 'Not checked' ) );
check( '12-08: the Not checked block is counted nowhere (count = the red lines)', count( $m8['items'] ) === (int) $m8['count'] && 1 === (int) $m8['count'], (string) $m8['count'] );
for ( $n = 8; $n <= 12; $n++ ) {
	check_same( '12-' . sprintf( '%02d', $n ) . ": the tank's To do block is 0.46.38's", tank_block5( $s, d( $n ), true ), tank_block5( $s, d( $n ) ) );
}
move( $s, $goby, 901, 511, d( 9 ) );
$m10 = m( $s, d( 10 ) );
check( '12-10: back in Building 500, still not judged', array() === naming5( $m10, $goby ) && ! isset( $m10['shift'][ $goby ] ) && ! isset( $m10['todo_steps'][ $goby ] ) );
check_contains( '12-10: Not checked says where it is and where it was', 'Test Goby · back in Building 500, was in TEMP 1', method_exists( Missed::class, 'not_checked_text' ) ? Missed::not_checked_text( $m10 ) : '' );
check( "12-16: listed on its 0.46.38 bath day", array( $goby ) === array_map( 'intval', array_column( (array) ( m( $s, d( 16 ) )['not_checked'] ?? array() ), 'id' ) ) );
check( "12-17: not listed after it", array() === (array) ( m( $s, d( 17 ) )['not_checked'] ?? array() ) );

// A group that came into the tank on its QT start day and stands there: never judged, its tank's To do is 0.46.38's
// whatever is missed (no copper on the tank's day 1 either — 0.46.38 holds nothing).
$s = fresh();
$s->clock = d( 1 ) . ' 07:30:00';
Front_Desk::perform( 'setup', array( 'store' => $s, 'settings' => $settings, 'today' => d( 1 ), 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => '14 Day CM', 'start_date' => d( 1 ) ) );
$t1 = group( $s, 901, 'Test Wrasse', 2, d( 1 ) );
$bad = array();
for ( $n = 1; $n <= 18; $n++ ) {
	$mm = m( $s, d( $n ) );
	if ( $mm['count'] > 0 || $mm['held'] || $mm['shift'] || ! empty( $mm['water_steps'] ) ) {
		$bad[] = d( $n ) . ' ' . json_encode( array( texts( $mm ), $mm['held'], $mm['shift'] ) );
	}
	if ( tank_block5( $s, d( $n ), true ) !== tank_block5( $s, d( $n ) ) ) {
		$bad[] = d( $n ) . ' tank block differs';
	}
}
check( 'nothing logged in the tank for 18 days: no line, no hold, no shift, the To do as on 0.46.38', array() === $bad, implode( "\n", $bad ) );

echo "\nB. Round-4 findings in scope (ROUND-5 S6)\n";

// S6.1 A1 — a past order. Installed 12-20 (since). Test Goby from 12-01: day 20 of a 16-day schedule on the install
// day (its bath and move day 12-16 came before 12-20). Copper as asked to 12-19, one Metronidazole dose (12-02), four
// not. On 12-20 and 12-22: nothing names it, no shift, its Clean Room day is still 12-16 and 0.46.38's past-due line
// "Clean Room move was due 12-16-26" is there. Test Blenny from 12-11 (day 10 on the install day), the same log: judged
// from the log — its run is broken (no dose since 12-12).
foreach ( array( 'Goby day 20' => 1, 'Blenny day 10' => 11 ) as $label => $start ) {
	$s = fresh( array( 'since' => d( 20 ) ) );
	$g = group( $s, 511, 'Test Goby', 3, d( $start ) );
	perfect( $s, 5, d( $start ), d( $start ), d( 19 ), array(), false );
	metro( $s, 5, d( $start + 1 ) );
	foreach ( array( 20, 22 ) as $n ) {
		$mm  = m( $s, d( $n ) );
		$due = due5( $s, d( $n ), $g );
		if ( 1 === $start ) {
			check( "A1 $label, 12-$n: nothing names it, no shift", array() === naming5( $mm, $g ) && ! isset( $mm['shift'][ $g ] ), json_encode( texts( $mm ) ) );
			check( "A1 $label, 12-$n: its Clean Room day is 12-16 and the 0.46.38 past-due line is there", '2026-12-16' === $due[0] && false !== strpos( $due[1], 'Clean Room move was due' ), json_encode( $due ) );
			check( "A1 $label, 12-$n: not on the Not checked list", array() === (array) ( $mm['not_checked'] ?? array() ) );
		} else {
			check( "A1 $label, 12-$n: judged from the log — the run is broken", false !== strpos( implode( ' / ', texts( $mm ) ), 'Metronidazole: no dose since 12-12-26 — the run is broken' ), json_encode( texts( $mm ) ) );
		}
	}
}

// B6 (REVIEW-5 must 3) — the install-day plan is never pruned while a group open on the install day is still open.
// Installed 12-20. Test Goby (511) from 12-01, one Metronidazole dose (12-02): a past order. On 12-22 Building 500
// changes to a custom schedule with the bath and move on day 45. Test Blenny comes into 611 (Building 600) on 01-19
// (judged, it alone in its water). The log is read from 30 days back: from 01-22 a log cut there would know Building
// 500 only from 12-22 on, the 45-day schedule — Goby would then be judged on it. It is not: to 02-13 nothing names
// Goby, it has no shift, and Building 500's log keeps its install-day entry.
$s    = fresh( array( 'since' => d( 20 ) ) );
$g    = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 19 ), array(), false );
metro( $s, 5, d( 2 ) );
$keep = $protocols;
$long = $protocols['templates']['14 Day CM'];
foreach ( $long as $i => $st ) {
	if ( 1 === preg_match( \FisHotel\Misc\Sections\Clean_Room\Line_Dates::MOVE_STEP, (string) $st['label'] ) ) {
		$long[ $i ]['day'] = 45;
	}
}
$protocols['templates']['Long Test'] = $long;
$named = array();
$shift = array();
for ( $n = 20; $n <= 75; $n++ ) {
	$s->clock = d( $n ) . ' 15:00:00';
	if ( 22 === $n ) {
		Missed::note_plans( $s, d( $n ), $protocols );
		$s->buildings[5]['schedule'] = 'Long Test';
		Missed::note_plans( $s, d( $n ), $protocols );
	}
	if ( 50 === $n ) {
		group( $s, 611, 'Test Blenny', 3, d( 50 ) );
	}
	$mm = Missed::for_request( $s, d( $n ), $settings, $protocols );
	if ( naming5( $mm, $g ) ) {
		$named[] = d( $n );
	}
	if ( isset( $mm['shift'][ $g ] ) ) {
		$shift[] = d( $n );
	}
}
$protocols = $keep;
check_same( 'B6 a past order after the log is read from past the install day: nothing names it', array(), $named );
check_same( 'B6 …no shift', array(), $shift );
check_same( 'B6 …Building 500 keeps its install-day entry', '', (string) ( get_option( Missed::OPTION )['plans']['b5']['log'][0][0] ?? 'x' ) );

// READY-5 M1 — day one, "log it now" never gives a later bath than "Not done". Installed 12-18. Test Goby (511) QT
// 12-14, copper as asked, no Metronidazole logged before the install day: its dose 1 of 12-15 (window closed before
// 12-18) is taken as given; dose 2 (12-17) holds to 12-18 — red. Answered "It was done on 12-17-26 — log it now" (a
// row dated 12-17, entered 12-18): 12-15 still counts as given (an entry made on or after the install day is not a log
// the install day had), so the run is 12-15, 12-17 — on time, shift 0, bath 12-29. Answered "Not done": shift 1 (read
// again on 12-18, after each answer).
$shifts = array();
foreach ( array( 'done', 'skip' ) as $verb ) {
	$s = fresh( array( 'since' => d( 18 ) ) );
	$g = group( $s, 511, 'Test Goby', 3, d( 14 ) );
	perfect( $s, 5, d( 14 ), d( 14 ), d( 17 ), array(), false );
	$mm   = m( $s, d( 18 ) );
	$item = null;
	foreach ( $mm['items'] as $it ) {
		$item = 'run' === $it['kind'] && 'metro' === $it['med'] ? $it : $item;
	}
	check( "M1 12-18: one red Metronidazole line, dose 2 of 5 due 12-17 ($verb)", null !== $item && false !== strpos( (string) $item['text'], 'dose 2 of 5 was due 12-17-26' ), json_encode( texts( $mm ) ) );
	$r = null !== $item ? answer( $s, d( 18 ), $item, $verb, 'done' === $verb ? array( 'amount' => '5.1', 'unit' => 'g' ) : array( 'reason' => 'ran out of it' ) ) : array();
	check( "M1 \"$verb\" is taken", isset( $r['message'] ), json_encode( $r ) );
	$mm               = m( $s, d( 18 ) );
	$shifts[ $verb ]  = (int) ( $mm['shift'][ $g ] ?? 0 );
	if ( 'done' === $verb ) {
		check_same( 'M1 log it now: 12-15 (taken as given) and 12-17 count, next 12-19', 'upcoming [12-15a 12-17]', w5( $mm, 'b5', 'metro', $g ) );
	}
}
check_same( 'M1 shifts: log it now 0, Not done 1', array( 'done' => 0, 'skip' => 1 ), $shifts );

// S6.2 RF — a run done is done with the doses it counted, also after its rule changes. Test Goby (511) from 12-01:
// Metronidazole 12-02, 04, 07 (3 apart: allowed, one day late), 09, 11 — done on 12-11 (planned last 12-10: shift 1,
// bath 12-17); the fluke treatment 12-08 and 12-14. Test Blenny (512) from 12-10 gets its own doses 12-13, 15, 17
// (12-11 was Goby's). On 12-13 Settings → Medications: Metronidazole "still holds up to" 2 days. Goby's run stays done
// with 02 04 07 09 11, shift 1, bath 12-17 on every morning after (Blenny's doses never re-read it).
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 16 ), array(), false );
foreach ( array( 2, 4, 7, 9, 11 ) as $n ) {
	metro( $s, 5, d( $n ) );
}
fluke( $s, 5, d( 8 ) );
fluke( $s, 5, d( 14 ) );
cu_read( $s, 5, d( 16 ) ); // Its shift 1 runs its copper test to day 16.
$b = group( $s, 512, 'Test Blenny', 3, d( 10 ) );
foreach ( array( 13, 15, 17 ) as $n ) {
	metro( $s, 5, d( $n ) );
}
m( $s, d( 13 ) );
$r = Missed::rule_from_form( array( 'gap' => '2', 'slack' => '2', 'run' => '5', 'late_red' => '1', 'extra' => '1' ) );
Missed::store( Missed::with_rule( Missed::stored(), 'metro', $r['rule'] ) );
Missed::note_plans( $s, d( 13 ), $protocols ); // Settings → Medications writes the plan log (S6.2: the save does it).
foreach ( array( 14, 16, 17, 18 ) as $n ) {
	$mm = m( $s, d( $n ) );
	check_same( "RF 12-$n: Goby's run is done with the doses it counted", 'done [12-02 12-04 12-07 12-09 12-11]', w5( $mm, 'b5', 'metro', $a ) );
	check_same( "RF 12-$n: Goby's shift stays 1 (bath 12-17)", 1, (int) ( $mm['shift'][ $a ] ?? 0 ) );
	check_same( "RF 12-$n: its Clean Room day stays 12-17", '2026-12-17', due5( $s, d( $n ), $a )[0] );
}
check( 'RF 12-18: no line names Goby', array() === naming5( m( $s, d( 18 ) ), $a ), json_encode( texts( m( $s, d( 18 ) ) ) ) );

// S6.3 Words — Building 500 on 14 Day CF (no Metronidazole run) from before 12-01, changed to 14 Day CM on 12-07 (3 PM).
// Test Goby from 12-01: CM's Metronidazole run starts with the change — its first day on or after 12-07 is 12-08 (day
// 8), then 12-10, 12, 14, 16; planned last 12-10 → shift 6. No dose was late: the reason is "the Metronidazole run
// began on 12-08-26", never "a Metronidazole dose was late", and the To do never says "late dose".
$s = fresh();
$s->buildings[5]['schedule'] = '14 Day CF';
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
m( $s, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array(), false );
sched5( $s, 5, '', d( 7 ) );
$words = array();
foreach ( array( 8, 10, 12, 14 ) as $n ) {
	$mm      = m( $s, d( $n ) );
	$words[] = (string) ( $mm['shift_why'][ $g ] ?? '' ) . ' | ' . (string) line_of( $mm, $g, 'metro' );
	metro( $s, 5, d( $n ) );
	perfect( $s, 5, d( 1 ), d( $n ), d( $n + 1 ), array(), false );
}
check( 'words: the reason never says a dose was late', array() === array_filter( $words, static function ( $w ) { return false !== strpos( $w, 'was late' ) || false !== strpos( $w, 'late dose' ); } ), implode( "\n", $words ) );
check_contains( 'words: the reason says when the run began', 'the Metronidazole run began on 12-08-26', $words[1] );
// And a dose that really was late still says so: Test Blenny (512) from 12-01 on 14 Day CM, Metronidazole 12-02, 04,
// 07 (one day late), 09: on 12-10 its reason is "a Metronidazole dose was late" and the To do says the run moved.
$s = fresh();
$g = group( $s, 512, 'Test Blenny', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 10 ), array(), false );
foreach ( array( 2, 4, 7, 9 ) as $n ) {
	metro( $s, 5, d( $n ) );
}
fluke( $s, 5, d( 8 ) );
$mm = m( $s, d( 11 ) );
check_same( 'words: a late dose is said', 'a Metronidazole dose was late', (string) ( $mm['shift_why'][ $g ] ?? '' ) );

// S6.4 Day one — installed 12-18. Test Goby (511) QT 12-09: Metronidazole days 2, 4, 6, 8 = 12-10, 12, 14, 16, none
// logged — each window closed before 12-18, so all four are taken as given (the install day assumption); dose 5 is due
// 12-18. Test Blenny (512) QT 12-16 in the same water: it came into a quarantine running since 12-09 (ROUND-5 Addendum
// B1, a joiner; REVIEW-5 must 2 is such a case, B5): it is not judged — no walk, nothing names it, on the Not checked
// list ("… came into Building 500 on 12-16-26 …"). Nothing is red on day one.
$s = fresh( array( 'since' => d( 18 ) ) );
$a = group( $s, 511, 'Test Goby', 3, d( 9 ) );
$b = group( $s, 512, 'Test Blenny', 3, d( 16 ) );
perfect( $s, 5, d( 9 ), d( 9 ), d( 17 ), array(), false );
cu_dose( $s, 5, d( 16 ) );
cu_dose( $s, 5, d( 17 ) );
foreach ( array( 18, 19, 20, 21 ) as $n ) {
	if ( 19 === $n || 21 === $n ) {
		metro( $s, 5, d( $n - 1 ) ); // The water's run: 12-18, 12-20.
	}
	$mm = m( $s, d( $n ) );
	if ( 18 === $n ) {
		check_same( "day one: Goby's doses before the install day are taken as given", 'due [12-10a 12-12a 12-14a 12-16a]', w5( $mm, 'b5', 'metro', $a ) );
	}
	check_same( "day one 12-$n: Blenny is not judged (no walk, no shift)", '-', w5( $mm, 'b5', 'metro', $b ) . ( isset( $mm['shift'][ $b ] ) ? ' shift' : '' ) );
	check_same( "day one 12-$n: Blenny on the Not checked list", array( 'Test Blenny · came into Building 500 on 12-16-26, where a quarantine was already running' ), array_column( $mm['not_checked'], 'text' ) );
	check( "day one 12-$n: no line names Blenny", array() === naming5( $mm, $b ), json_encode( texts( $mm ) ) );
}
check( 'day one: nothing is listed on 12-18', 0 === (int) m( $s, d( 18 ) )['count'], json_encode( texts( m( $s, d( 18 ) ) ) ) );

// Random test seed 97490. Test Goby (511) QT 12-01 goes to the Clean Room (122) on 12-05. Test Blenny is received into
// the Clean Room on 12-06 (its QT start) and moves to 512 on 12-08. Round 5 judged Blenny in Building 500. Round 6:
// from its QT start it stood in two waters (the Clean Room's, then Building 500's) — not judged, listed "moved from
// Building 100 to Building 500 on 12-08-26", as 0.46.38.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
move( $s, $a, 511, 122, d( 5 ) );
$b = group( $s, 122, 'Test Blenny', 3, d( 6 ) );
move( $s, $b, 122, 512, d( 8 ) );
check_same( 'Clean Room, then Building 500: Blenny not judged, listed, as 0.46.38 on 12-10', '', apart_on( $s, $b, array( d( 10 ) ), 'Test Blenny · moved from Building 100 to Building 500 on 12-08-26' ) );

// S6.5 A change day — Test Goby in 611 from 12-03 (day N = 12-(N+2)), every step of 14 Day CM done to 12-17 but the
// copper reading of 12-15. Building 600 changed to 14 Day CF on 12-15 at 3 PM (its To do that morning was CM's). CF
// asks Formalin daily on days 5–14: day 13 is 12-15 — never on the To do that day, so never red. The copper test of
// 12-15 (day 13) both schedules asked: listed on 12-16.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 3 ) );
perfect( $s, 6, d( 3 ), d( 3 ), d( 17 ), array( 'cu@' . d( 15 ) ) );
m( $s, d( 15 ) );
sched5( $s, 6, '14 Day CF', d( 15 ) );
$mm  = m( $s, d( 16 ) );
$all = implode( ' / ', texts( $mm ) );
check( 'change day: Formalin of 12-15 (never on that day\'s To do) is not red', false === strpos( $all, 'Formalin was due 12-15-26' ), $all );
check_contains( 'change day: the copper reading of 12-15 (both schedules asked it) is listed', 'No copper reading on 12-15-26', $all );

// S6.6 The finish tick — Test Goby (511) from 12-01, every step done but the Metronidazole of 12-06, given 12-07 (one
// day late): the run counts 02 04 07 10 12 (12-08 is closer than the gap to 12-07), done 12-12, planned last 12-10 →
// shift 2, bath 12-18; the copper tests run to 12-17 and 12-16/12-17 are not logged. On 12-18 the tick "the bath day
// follows the runs" is switched off, on 12-20 on again. Goby finished on 12-18 (with the tick as it was then) and stays
// so; the line listed on 12-17 is still listed on 12-18 (unanswered).
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 30 ), array( 'metro@' . d( 6 ) ) );
metro( $s, 5, d( 7 ) );
$ids17 = array_column( m( $s, d( 17 ) )['items'], 'id' );
$fins  = array();
foreach ( array( 18, 19, 20, 21 ) as $n ) {
	if ( 18 === $n || 20 === $n ) {
		$o                   = Missed::stored();
		$o['finish_follows'] = 20 === $n;
		Missed::store( $o );
		Missed::note_plans( $s, d( $n ), $protocols ); // The Settings save writes the plan log (the tick is part of it).
	}
	$mm     = m( $s, d( $n ) );
	$fins[] = d( $n ) . ' ' . json_encode( $mm['finished'][ $g ] ?? null ) . ' ' . due5( $s, d( $n ), $g )[0];
	if ( 18 === $n ) {
		check( 'finish tick: the line of 12-17 is still listed on 12-18', array() === array_diff( $ids17, array_column( $mm['items'], 'id' ) ), json_encode( array( $ids17, texts( $mm ) ) ) );
	}
}
check_same( 'finish tick: finished on 12-18, shown 12-18, every morning, off and on', array( '2026-12-18 "2026-12-18" 2026-12-18', '2026-12-19 "2026-12-18" 2026-12-18', '2026-12-20 "2026-12-18" 2026-12-18', '2026-12-21 "2026-12-18" 2026-12-18' ), $fins );

// The finish tick switched off before a late group's moved bath day (driver seed 95378): Test Goby (511) from 12-01,
// Metronidazole 12-07 one day late (shift 2: bath 12-18), its copper tests asked to 12-17; the reading of 12-16 not
// logged. On 12-17 the tick goes off: with it off its bath day would be 12-16, a day already gone that the days before
// (tick on) never made its bath day. It finished on 12-17, the day the change came, and every screen shows 12-17; the
// line of 12-16 stays.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 30 ), array( 'metro@' . d( 6 ), 'cu@' . d( 16 ) ) );
metro( $s, 5, d( 7 ) );
m( $s, d( 16 ) );
$o                   = Missed::stored();
$o['finish_follows'] = false;
Missed::store( $o );
Missed::note_plans( $s, d( 17 ), $protocols );
$mm = m( $s, d( 17 ) );
check_same( 'tick off after its planned day: finished on 12-17 (the day of the change), shown 12-17', array( '2026-12-17', '2026-12-17' ), array( (string) ( $mm['finished'][ $g ] ?? '' ), due5( $s, d( 17 ), $g )[0] ) );
check( '…the copper reading of 12-16 is still listed', in_array( 'b5|copper test|' . d( 16 ), array_column( $mm['items'], 'id' ), true ), json_encode( texts( $mm ) ) );

// Driver seed 95872: Building 500 on Trifecta (no run; its last step day 15). Test Goby received 12-01 into the Clean
// Room (Tank 121), moved into 511 on 12-17, to 611 (14 Day CM) on 12-19. Round 5 judged it finished on 12-17. Round 6:
// from its QT start (12-01) it stood in more than one water — not judged; its planned days over by 0.46.38's own day,
// it is not listed; as 0.46.38 on 12-18 and 12-20.
$s                           = fresh();
$s->buildings[5]['schedule'] = 'Trifecta';
$g                           = group( $s, 121, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 121, 511, d( 17 ) );
$f18 = apart_on( $s, $g, array( d( 18 ) ), null );
move( $s, $g, 511, 611, d( 19 ) );
check_same( 'came in after the plan had ended, from the Clean Room: not judged, as 0.46.38 on 12-18 and 12-20', array( '', '' ), array( $f18, apart_on( $s, $g, array( d( 20 ) ), null ) ) );

// Done is done through a rule change AND a move (driver seed 95234): Test Goby (511) from 12-01, Metronidazole 12-02,
// 04, 06, 08, 10 — done on 12-10 with five; on 12-12 Settings make a full run 4 doses; on 12-13 Goby moves to 611
// (Building 600 on Trifecta, no Metronidazole run). On 12-14 its run is still the five-dose run done on 12-10.
$s                           = fresh();
$s->buildings[6]['schedule'] = 'Trifecta';
$g                           = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 12 ) );
m( $s, d( 11 ) );
$r = Missed::rule_from_form( array( 'gap' => '2', 'slack' => '3', 'run' => '4', 'late_red' => '1', 'extra' => '1' ) );
Missed::store( Missed::with_rule( Missed::stored(), 'metro', $r['rule'] ) );
Missed::note_plans( $s, d( 12 ), $protocols );
m( $s, d( 12 ) );
move( $s, $g, 511, 512, d( 13 ) );
$mm = m( $s, d( 14 ) );
check_same( 'done before a rule change, then moved to 512: still the run it was done with', 'done [12-02 12-04 12-06 12-08 12-10]', w5( $mm, 'b5', 'metro', $g ) );
check_same( '…its shift stays 0', 0, (int) ( $mm['shift'][ $g ] ?? 0 ) );
// (Round 6: moved to 611 — Building 600 on Trifecta — on 12-13 instead, it is not judged from then: listed, as 0.46.38.)
move( $s, $g, 512, 611, d( 14 ) );
check_same( '…moved on to 611 on 12-14: not judged, listed, as 0.46.38 on 12-14', '', apart_on( $s, $g, array( d( 14 ) ), 'Test Goby · moved from Building 500 to Building 600 on 12-14-26' ) );
// (Settings back as they were for the cases below.)
Missed::store( Missed::with_rule( Missed::stored(), 'metro', \FisHotel\Misc\Sections\Clean_Room\Courses::seed_rule( 'metro' ) ) );

// The finish tick off and on again keeps a run's number: Test Goby (511) from 12-01, Metronidazole 12-02, 12-04, then
// none until 12-09 (broken: run 2 begins 12-09), 12-11, 12-13. Tick off on 12-10, on again on 12-12: on 12-14 its run is
// still run 2 (12-09 12-11 12-13), never run 1 again.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 16 ), array(), false );
foreach ( array( 2, 4, 9, 11, 13 ) as $n ) {
	metro( $s, 5, d( $n ) );
}
foreach ( array( 10 => false, 12 => true ) as $n => $on ) {
	m( $s, d( $n ) );
	$o                   = Missed::stored();
	$o['finish_follows'] = $on;
	Missed::store( $o );
	Missed::note_plans( $s, d( $n ), $protocols );
}
$w = walk( m( $s, d( 14 ) ), 'b5', 'metro', $g );
check_same( 'the tick off and on: the run keeps its number (run 2 of 12-09 12-11 12-13)', 'run 2 [12-09 12-11 12-13]', 'run ' . $w['run_no'] . ' [' . counted( $w ) . ']' );

// S6.7 Done is done after a move — Test Goby (511) from 12-01: Metronidazole 12-02, 04, 07 (late), 09, 11 — done on
// 12-11, shift 1. Building 600 doses its own run (as for a group from 12-05) on 12-06, 08, 10, 12, 14. Goby moves to
// 621 on 12-12. Round 5: its run stayed done, shift 1. Round 6: moved between Spa buildings — not judged from 12-12:
// no walk, no shift, listed while 0.46.38's own day (12-16 in Building 600) has not passed, as 0.46.38. Moved to 512
// instead (its own building): its run stays done with 02 04 07 09 11, shift 1, every morning after.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 11 ), array(), false );
foreach ( array( 2, 4, 7, 9, 11 ) as $n ) {
	metro( $s, 5, d( $n ) );
}
fluke( $s, 5, d( 8 ) );
perfect( $s, 6, d( 5 ), d( 5 ), d( 20 ) ); // Building 600's own run (no fish there: Goby joins no quarantine, ROUND-5 B1).
fluke( $s, 6, d( 14 ) );
$t = unserialize( serialize( $s ) );
move( $s, $a, 511, 621, d( 12 ) );
foreach ( array( 13, 15, 17 ) as $n ) {
	check_same( "moved to 621, 12-$n: not judged, as 0.46.38", '', apart_on( $s, $a, array( d( $n ) ), 17 === $n ? null : 'Test Goby · moved from Building 500 to Building 600 on 12-12-26' ) );
}
$s = $t;
fluke( $s, 5, d( 14 ) ); // (In its own building its second fluke dose is Building 500's.)
move( $s, $a, 511, 512, d( 12 ) );
foreach ( array( 13, 15, 17 ) as $n ) {
	$mm = m( $s, d( $n ) );
	check_same( "done, then moved to 512, 12-$n: the run stays as it was done", 'done [12-02 12-04 12-07 12-09 12-11]', w5( $mm, 'b5', 'metro', $a ) );
	check_same( "done, then moved to 512, 12-$n: shift 1", 1, (int) ( $mm['shift'][ $a ] ?? 0 ) );
}


echo "\nD. Round-5 checks (FUZZ-5 MC, SC): only what that day's To do showed turns red\n";

// MC (FUZZ-5 seed 12) — Building 600 on CQ (no Metronidazole), Building 500 on 14 Day CM. Test Goby in 611 from 12-01,
// everything Building 600's To do shows done through 12-06 (the copper reading of 12-06 too), moved to 511 in the
// evening of 12-06 (Building 500's To do that day had no fish). 12-06 is judged by what that day's To do showed: the
// reading was taken in Building 600 — nothing to say; Building 500's Metronidazole (its day 6) was never on a To do
// that day: the run starts the day after (12-07), not late. 12-07: nothing listed.
$s = fresh();
$s->buildings[6]['schedule'] = 'CQ';
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 6; $n++ ) {
	$s->clock = d( $n ) . ' 09:00:00';
	do5( $s, 6, d( $n ) );
}
$s->clock = d( 6 ) . ' 18:00:00';
move( $s, $g, 611, 511, d( 6 ) );
// Round 6: a group moved from one Spa building to another is not judged — nothing listed, no walk, listed "moved", its
// To do as 0.46.38, on 12-07, 12-08 and 12-09.
$mm = m( $s, d( 7 ) );
check_same( 'MC 12-07: nothing listed', array(), texts( $mm ) );
$mc = array( apart_on( $s, $g, array( d( 7 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-06-26' ) );
$s->clock = d( 7 ) . ' 09:00:00';
do5( $s, 5, d( 7 ) );
$mm = m( $s, d( 8 ) );
check_same( 'MC 12-08: nothing listed', array(), texts( $mm ) );
$mc[]     = apart_on( $s, $g, array( d( 8 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-06-26' );
$s->clock = d( 8 ) . ' 09:00:00';
do5( $s, 5, d( 8 ) );
$mc[] = apart_on( $s, $g, array( d( 9 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-06-26' );
check_same( 'MC 12-07, 12-08, 12-09: not judged, listed, as 0.46.38', array( '', '', '' ), $mc );

// SC (FUZZ-5 seed 156) — Test Goby in 511 from 12-01 on 14 Day CM; its To do of 12-01 showed "Copper Power to 2.0"
// (given). Building 500 changed to Trifecta in the evening of 12-01 (A: the first read of the missed steps that day;
// B: read once on 11-30 too). Trifecta's day-1 combo was on no To do: nothing is red on 12-02.
foreach ( array( 'A', 'B' ) as $variant ) {
	$GLOBALS['fh_options'] = array_intersect_key( $GLOBALS['fh_options'], array( 'fishotel_cleanroom_db_version' => 1 ) );
	update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
	$s = fresh();
	if ( 'B' === $variant ) {
		$s->clock = d( 0 ) . ' 09:00:00';
		m( $s, d( 0 ) );
	}
	$g        = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	$s->clock = d( 1 ) . ' 09:00:00';
	do5( $s, 5, d( 1 ) );
	sched5( $s, 5, 'Trifecta', d( 1 ) );
	$s->clock = d( 2 ) . ' 09:00:00';
	check_same( "SC $variant 12-02: nothing listed (Trifecta's day 1 was on no To do)", array(), texts( m( $s, d( 2 ) ) ) );
}

// SC (FUZZ-5 seed 50015) — Test Goby in 511 from 12-01 on 14 Day CM, everything on time; 12-16's To do: "Bath, then
// move to the Clean Room". Building 500 changed to 14 Day CF in the evening of 12-16. 12-17: finished 12-16, nothing
// listed (CF's copper reading of day 16 was on no To do).
$GLOBALS['fh_options'] = array_intersect_key( $GLOBALS['fh_options'], array( 'fishotel_cleanroom_db_version' => 1 ) );
update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 16; $n++ ) {
	$s->clock = d( $n ) . ' 09:00:00';
	m( $s, d( $n ) );
	perfect( $s, 5, d( 1 ), d( $n ), d( $n ) );
}
sched5( $s, 5, '14 Day CF', d( 16 ) );
$mm = m( $s, d( 17 ) );
check_same( 'SC 12-17: nothing listed', array(), texts( $mm ) );
check_same( 'SC 12-17: finished 12-16', d( 16 ), (string) ( $mm['finished'][ $g ] ?? '' ) );


// TB (FUZZ-5 seed 50792, ROUND-3 T3.3) — Test Goby in 511 from 12-01 with no copper that day: held, its To do of 12-02
// and 12-03 "Feed" only. 12-04 the hold is answered "It went in on 12-01-26 — log it now" (a copper row dated 12-01,
// entered 12-04); copper read from 12-04 on. 12-06 that answer is taken back: the copper row stays (a log row is the
// record), so the group stays started — and the days its To do showed "Feed" only (12-02, 12-03) are never red.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$mm   = m( $s, d( 4 ) );
$hold = item_of( $mm, 'copper_start' );
check( 'TB 12-04: held', null !== $hold && in_array( $g, $mm['held'], true ), json_encode( texts( $mm ) ) );
$r = null !== $hold ? answer( $s, d( 4 ), $hold, 'logcu', array( 'amount' => '3.3', 'unit' => 'ml' ) ) : array();
check( 'TB "log it now" taken', isset( $r['message'] ), json_encode( $r ) );
cu_read( $s, 5, d( 4 ) );
cu_read( $s, 5, d( 5 ) );
$mm = m( $s, d( 6 ) );
foreach ( (array) $mm['answered'] as $ans ) {
	$s->clock = d( 6 ) . ' 15:00:00';
	$r        = Missed::answer( $s, array( 'verb' => 'off', 'row' => (string) $ans['id'] ), $base, d( 6 ), $settings, $protocols );
	check( 'TB 12-06 the answer taken back', isset( $r['message'] ), json_encode( $r ) );
}
cu_read( $s, 5, d( 6 ) );
$mm   = m( $s, d( 7 ) );
$feed = array_values( array_filter( texts( $mm ), static function ( $t ) {
	return false !== strpos( $t, '12-02-26' ) && false === strpos( $t, 'Metronidazole' ) || false !== strpos( $t, '12-03-26' );
} ) );
check_same( 'TB 12-07: nothing red for 12-02 or 12-03 but the run line (the To do showed "Feed" only)', array(), $feed );


// REVIEW-5 should 2 — the gate's boundary: a group that leaves the temporary tank on its QT start day stood in it that
// morning: not judged (the safe side, 0.46.38), on the Not checked list "back in Building 500, was in TEMP 1".
$s = fresh();
tank5( $s, d( 1 ) );
$g = group( $s, 901, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 901, 511, d( 1 ) );
cu_dose( $s, 5, d( 1 ) );
$mm = m( $s, d( 3 ) );
check( 'tank on its QT start day only: not judged, back from the tank on the Not checked list', ! isset( $mm['shift'][ $g ] ) && array() === naming5( $mm, $g ) && 1 === count( $mm['not_checked'] ) && false !== strpos( (string) $mm['not_checked'][0]['text'], 'back in Building 500, was in TEMP 1' ), json_encode( $mm['not_checked'] ) );

echo "\nC. Shoulds of round 4 (ROUND-5 S7)\n";

// REVIEW-4 should 5 — a custom schedule "Metro every 3": 14 Day CM with Metronidazole on days 2, 5, 8, 11, 14 (3 apart,
// farther than the rule's 2). Building 500 runs it; Test Goby from 12-01 gets every dose on the schedule's days. It is
// asked day by day as before 0.46.39: no run is read, its To do asks Metronidazole on 12-05, not on 12-04, and nothing
// is ever listed.
$tpl = array();
foreach ( $protocols['templates']['14 Day CM'] as $step ) {
	if ( 'Metronidazole' === $step['label'] ) {
		$step['every'] = 3;
		$step['until'] = 14;
	}
	$tpl[] = $step;
}
$keep_protocols                       = $protocols;
$protocols['templates']['Metro every 3'] = $tpl;
$protocols                            = \FisHotel\Misc\Sections\Clean_Room\Settings::save_protocols( $protocols );
$s                                    = fresh();
$s->buildings[5]['schedule']          = 'Metro every 3';
$g                                    = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 16 ), array(), false );
foreach ( array( 2, 5, 8, 11, 14 ) as $n ) {
	metro( $s, 5, d( $n ) );
}
fluke( $s, 5, d( 8 ) );
fluke( $s, 5, d( 14 ) );
$listed = array();
for ( $n = 2; $n <= 17; $n++ ) {
	$mm = m( $s, d( $n ) );
	if ( isset( $mm['waters']['b5']['courses']['metro'] ) || $mm['count'] > 0 ) {
		$listed[] = d( $n ) . ' ' . json_encode( texts( $mm ) );
	}
}
check( 'Metronidazole every 3 days: no run is read, nothing listed', array() === $listed, implode( "\n", $listed ) );
$asks = static function ( $day ) use ( $s ) {
	global $settings, $protocols;
	foreach ( $s->room( $day, $settings, $protocols )['todo']['blocks'] as $blk ) {
		if ( 5 === (int) ( $blk['building_id'] ?? 0 ) ) {
			return in_array( 'Metronidazole', array_column( $blk['items'], 'label' ), true );
		}
	}
	return null;
};
check( '…its To do asks it on the schedule\'s days: 12-05 yes, 12-04 no', true === $asks( d( 5 ) ) && false === $asks( d( 4 ) ) );
$protocols = \FisHotel\Misc\Sections\Clean_Room\Settings::save_protocols( $keep_protocols );

// ROUND-5 B1, "still in quarantine there ... with its QT running" (verify5b heldjoin / turn, site proof J-PAST). The
// group that was there first counts only while its quarantine runs: copper went into its water on or after its QT
// start (a day before the install day is taken as in), and the entry day is not after its bath / move day (its QT start
// + the schedule's end day − 1, on the schedule the water had the evening before; no shift).
// (a) Test Goby (511) checked in 12-01, no copper ever: its QT has not started (held). Test Blenny (512) checked in
// 12-03, copper from 12-03 on, every step of its To do done. ROUND-6 D2: a held group counts as running from its stored
// QT start — Blenny came into a running quarantine: listed 12-03 … 12-06, never judged; Goby stays held.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$b = group( $s, 512, 'Test Blenny', 3, d( 3 ) );
perfect( $s, 5, d( 3 ), d( 3 ), d( 6 ) );
$nc = array();
foreach ( array( 3, 4, 5, 6 ) as $n ) {
	$mm = m( $s, d( $n ) );
	foreach ( $mm['not_checked'] as $e ) {
		$nc[] = d( $n ) . ' ' . $e['text'];
	}
}
check_same( 'held first group: Blenny is on the Not checked list (D2)', array( '2026-12-03 Test Blenny · came into Building 500 on 12-03-26, where a quarantine was already running', '2026-12-04 Test Blenny · came into Building 500 on 12-03-26, where a quarantine was already running', '2026-12-05 Test Blenny · came into Building 500 on 12-03-26, where a quarantine was already running', '2026-12-06 Test Blenny · came into Building 500 on 12-03-26, where a quarantine was already running' ), $nc );
check_same( '…and nothing of Blenny is judged on 12-06', '', judged_in( $mm, $b ) );
check( '…Goby is still held on 12-06', in_array( (int) $a, array_map( 'intval', (array) $mm['held'] ), true ), json_encode( $mm['held'] ) );
// (b) Batch turnover. Test Goby (511) QT 12-01, every step done, bath and move day 12-16. Test Blenny (512) checked in
// 12-17 (or 12-18), while Goby still sits in the building (moved to the Clean Room 12-17, 12-18 or 12-20): Goby's
// quarantine was over (its bath day 12-16 came before Blenny's entry day) — Blenny is judged, not listed. Goby out
// 12-16, Blenny in 12-17: the same.
foreach ( array( array( 16, 17 ), array( 17, 17 ), array( 18, 17 ), array( 20, 18 ) ) as $c ) {
	$s = fresh();
	$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 16 ) );
	$b  = 0;
	$nc = array();
	for ( $n = 16; $n <= 21; $n++ ) {
		if ( $n === $c[1] ) {
			$s->clock = d( $n ) . ' 08:00:00';
			$b        = group( $s, 512, 'Test Blenny', 3, d( $n ) );
		}
		if ( $n === $c[0] ) {
			$s->clock = d( $n ) . ' 16:00:00';
			move( $s, $a, 511, 122, d( $n ) );
		}
		if ( $b ) {
			perfect( $s, 5, d( $c[1] ), d( $n ), d( $n ) );
		}
		$s->clock = d( $n ) . ' 18:00:00';
		foreach ( m( $s, d( $n ) )['not_checked'] as $e ) {
			$nc[] = d( $n ) . ' ' . $e['text'];
		}
	}
	check_same( "turnover: Goby out 12-{$c[0]}, Blenny in 12-{$c[1]}: Blenny is judged, nobody listed", array(), $nc );
}
// (c) The same with Blenny checked in 12-10, while Goby's quarantine runs: Blenny came into it (a joiner, listed).
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 12 ) );
$b = group( $s, 512, 'Test Blenny', 3, d( 10 ) );
check_same( 'a running quarantine: Blenny (12-10) is listed', array( 'Test Blenny · came into Building 500 on 12-10-26, where a quarantine was already running' ), array_column( m( $s, d( 12 ) )['not_checked'], 'text' ) );
// (d) Driver seed 120638's shape. Test Goby (511) checked in 12-01, no copper (held). Test Blenny (512) checked in
// 12-02, copper from 12-02, every step done. D2: Goby (held) runs from its stored QT start 12-01 — Blenny came into a
// running quarantine: listed 12-02 … 12-04. On 12-05 Goby's QT start is set to 12-05 ("QT starts today"): now Blenny
// was there first (D3: a QT start changed) — Blenny judged, Goby came into Blenny's running quarantine (listed from
// 12-05). Blenny is never held. Goby stood in Building 500 from 12-01: it "started QT" there on 12-05 (it did not come
// then; FIXED-6B should 1).
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$b = group( $s, 512, 'Test Blenny', 3, d( 2 ) );
perfect( $s, 5, d( 2 ), d( 2 ), d( 4 ) );
$seen = array();
foreach ( array( 2, 3, 4, 5, 6, 7 ) as $n ) {
	if ( 5 === $n ) {
		\FisHotel\Misc\Sections\Clean_Room\Qt_Start::set( $s, array( $a ), d( 5 ), array( 'actor_id' => 8, 'source' => 'manual' ), d( 5 ), $settings );
	}
	if ( $n >= 5 ) {
		perfect( $s, 5, d( 2 ), d( $n ), d( $n ) );
	}
	$mm     = m( $s, d( $n ) );
	$seen[] = d( $n ) . ' ' . json_encode( array_column( $mm['not_checked'], 'text' ), JSON_UNESCAPED_UNICODE ) . ( in_array( (int) $b, array_map( 'intval', (array) $mm['held'] ), true ) ? ' Blenny held' : '' );
}
check_same(
	'QT start set later: Blenny listed to 12-04, Goby listed from 12-05',
	array(
		'2026-12-02 ["Test Blenny · came into Building 500 on 12-02-26, where a quarantine was already running"]',
		'2026-12-03 ["Test Blenny · came into Building 500 on 12-02-26, where a quarantine was already running"]',
		'2026-12-04 ["Test Blenny · came into Building 500 on 12-02-26, where a quarantine was already running"]',
		'2026-12-05 ["Test Goby · started QT in Building 500 on 12-05-26, where a quarantine was already running"]',
		'2026-12-06 ["Test Goby · started QT in Building 500 on 12-05-26, where a quarantine was already running"]',
		'2026-12-07 ["Test Goby · started QT in Building 500 on 12-05-26, where a quarantine was already running"]',
	),
	$seen
);

// P3, finished is finished — a day a change came in the morning (verify5b finmove3, driver seed 120267; FR, driver
// seed 52912), in one building. Test Goby (511) from 12-01, Metronidazole 12-07 one day late (shift 2: bath 12-18),
// every other step done, the copper reading of 12-16 not logged. On the morning of 12-17 "the bath day follows the
// runs" is switched off: that morning the group reads finished on 12-17 (S6.6). That evening (a) it is moved to 512
// (its own building), or (b) Building 500 is changed to Trifecta, or (c) nothing happens. On 12-18, 12-19 and 12-20 it is
// still finished on 12-17, its bath and move day shown 12-17, and the line of 12-16 stays — in (b) because the schedule
// the day ended on (Trifecta, the tick off: its day 15 is 12-15, before the day it came in force) finishes it on 12-17
// too (ROUND-6D D6: the finish follows the schedule the day ended on; A36 c1 has an evening schedule that reads later).
foreach ( array( 'move', 'change', 'none' ) as $how ) {
	$s = fresh();
	$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 30 ), array( 'metro@' . d( 6 ), 'cu@' . d( 16 ) ) );
	metro( $s, 5, d( 7 ) );
	m( $s, d( 16 ) );
	$s->clock            = d( 17 ) . ' 07:00:00';
	$o                   = Missed::stored();
	$o['finish_follows'] = false;
	Missed::store( $o );
	Missed::note_plans( $s, d( 17 ), $protocols );
	$fins = array();
	for ( $n = 17; $n <= 20; $n++ ) {
		$s->clock = d( $n ) . ' 09:00:00';
		$mm       = m( $s, d( $n ) );
		$fins[]   = json_encode( $mm['finished'][ $g ] ?? null ) . ' ' . due5( $s, d( $n ), $g )[0] . ' ' . json_encode( in_array( 'b5|copper test|' . d( 16 ), array_column( $mm['items'], 'id' ), true ) );
		if ( 17 === $n && 'move' === $how ) {
			$s->clock = d( $n ) . ' 17:00:00';
			move( $s, $g, 511, 512, d( $n ) );
		}
		if ( 17 === $n && 'change' === $how ) {
			sched5( $s, 5, 'Trifecta', d( $n ) );
		}
	}
	check_same( "finished on a morning ($how that evening): still 12-17 every morning after, the line of 12-16 stays", array_fill( 0, 4, '"2026-12-17" 2026-12-17 true' ), $fins );
}
Missed::store( array_merge( Missed::stored(), array( 'finish_follows' => true ) ) );
// The round-5 shape: Test Goby in 611 (Building 600) from 12-01, moved to 511 (Building 500 on Trifecta) on 12-10, the
// tick off on 12-22. Moved between Spa buildings: not judged — never finished by the missed steps, no line, its day as
// 0.46.38 (Trifecta's day 15: 12-15, passed: not listed), 12-22 … 12-25.
$s = fresh();
$s->buildings[5]['schedule'] = 'Trifecta';
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
perfect( $s, 6, d( 1 ), d( 1 ), d( 9 ), array(), false );
metro( $s, 6, d( 2 ) );
metro( $s, 6, d( 4 ) );
$s->clock = d( 10 ) . ' 08:00:00';
move( $s, $g, 611, 511, d( 10 ) );
$o                   = Missed::stored();
$o['finish_follows'] = false;
Missed::store( $o );
Missed::note_plans( $s, d( 22 ), $protocols );
check_same( 'the round-5 shape (moved from Building 600 on 12-10): not judged, as 0.46.38, 12-22 … 12-25', '', apart_on( $s, $g, array( d( 22 ), d( 23 ), d( 24 ), d( 25 ) ), null ) );
$o['finish_follows'] = true;
Missed::store( $o );
// …and a change made and undone the same day changes no day's schedule (I6): Building 500 to 14 Day CF on 12-14 at 3 PM
// and back to Trifecta at 4 PM — every day reads Trifecta; the log keeps 14 Day CF before Trifecta on 12-14 only as
// what that day's To do may have been drawn on (round 6, ROUND-5 S6.5: its one-day facts are those both asked).
$s = fresh();
$s->buildings[5]['schedule'] = 'Trifecta';
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
m( $s, d( 13 ) );
$before = Missed::stored()['plans']['b5']['log'];
sched5( $s, 5, '14 Day CF', d( 14 ) );
m( $s, d( 14 ) );
sched5( $s, 5, 'Trifecta', d( 14 ) );
m( $s, d( 14 ) );
$undone = Missed::stored();
$cf_sig = array_values( array_diff( array_column( $undone['plans']['b5']['log'], 1 ), array_column( $before, 1 ) ) );
check_same( 'a change undone the same day: the log as before, then 14 Day CF and Trifecta dated 12-14', array_merge( $before, array( array( d( 14 ), $cf_sig[0] ?? '?' ), array( d( 14 ), $before[ count( $before ) - 1 ][1] ) ) ), $undone['plans']['b5']['log'] );
check( '…every day reads Trifecta', $before[ count( $before ) - 1 ][1] === Missed::plan_at( $undone, 'b5', d( 13 ) )['sig'] && $before[ count( $before ) - 1 ][1] === Missed::plan_at( $undone, 'b5', d( 14 ) )['sig'] && $before[ count( $before ) - 1 ][1] === Missed::plan_at( $undone, 'b5', d( 15 ) )['sig'] );
// …also after a real change earlier that day (driver seed 131653, a fence check): Building 500 to 14 Day CF at 9 AM on
// 12-15 (read), then to CQ at 3 PM (read) and back to 14 Day CF: every day reads as after 9 AM, the day ends on 14 Day
// CF, CQ kept before it.
sched5( $s, 5, '14 Day CF', d( 15 ) );
m( $s, d( 15 ) );
$after9 = Missed::stored()['plans']['b5']['log'];
sched5( $s, 5, 'CQ', d( 15 ) );
m( $s, d( 15 ) );
sched5( $s, 5, '14 Day CF', d( 15 ) );
m( $s, d( 15 ) );
$after3 = Missed::stored();
$read9  = array();
$read3  = array();
foreach ( array( 13, 14, 15, 16 ) as $n ) {
	$read9[] = Missed::plan_at( array( 'plans' => array( 'b5' => array( 'log' => $after9 ) ) ) + $after3, 'b5', d( $n ) )['sig'];
	$read3[] = Missed::plan_at( $after3, 'b5', d( $n ) )['sig'];
}
$last15 = array_values( array_filter( $after3['plans']['b5']['log'], static function ( $e ) { return d( 15 ) === $e[0]; } ) );
check( 'a change undone the same day after a real one: every day reads as after the real one; 12-15 ends on 14 Day CF with CQ before it', $read9 === $read3 && 2 === count( $last15 ) && $after9[ count( $after9 ) - 1 ] === $last15[1] && $last15[0][1] !== $last15[1][1], json_encode( array( $read9, $read3, $after3['plans']['b5']['log'] ) ) );

// S6.2 RF, done is done when a run is switched off and on (verify5b rfmove, driver seed 120121). Test Goby in 511 from
// 12-01, QT 12-03 (day N = 12-(N+2)); moved to 512 on 12-10 at 5 PM, back to 511 on 12-13 at 7 AM (one building).
// Metronidazole 12-04, 12-06, 12-09, 12-12, 12-15 (all in Building 500). On 12-07 the Metronidazole run is switched off in
// Settings → Medications; on 12-19 it is switched on again with other numbers (4 in a run, 3 days apart allowed). Done
// on 12-15 with 04 06 09 12 15 — planned last 12-12 (day 10), so shift 3, bath 12-21: the run that was done stays done
// with the doses it counted, the bath stays 12-21, and the group is not finished before 12-21. (Round 5 had it moved to
// 611 — Building 600 — and back; round 6: such a group is not judged: listed, as 0.46.38, from 12-10.)
$rf = static function ( $to ) {
	$s = fresh();
	$g = group( $s, 511, 'Test Goby', 3, d( 3 ) );
	perfect( $s, 5, d( 3 ), d( 3 ), d( 30 ), array(), false );
	foreach ( array( 4, 6, 9, 12, 15 ) as $n ) {
		metro( $s, 5, d( $n ) );
	}
	fluke( $s, 5, d( 10 ) );
	fluke( $s, 5, d( 16 ) );
	return array( $s, $g, $to );
};
list( $s, $g ) = $rf( 512 );
$got           = array();
for ( $n = 4; $n <= 22; $n++ ) {
	if ( 10 === $n ) {
		$s->clock = d( $n ) . ' 17:00:00';
		move( $s, $g, 511, 512, d( $n ) );
	}
	if ( 13 === $n ) {
		$s->clock = d( $n ) . ' 07:00:00';
		move( $s, $g, 512, 511, d( $n ) );
	}
	$o = Missed::stored();
	if ( 7 === $n ) {
		$o['rules']['metro'] = 'off';
		Missed::store( $o );
	}
	if ( 19 === $n ) {
		$o['rules']['metro'] = array( 'gap' => 2, 'slack' => 3, 'run' => 4, 'late_red' => true, 'extra' => true );
		Missed::store( $o );
	}
	$s->clock = d( $n ) . ' 18:00:00';
	$mm       = m( $s, d( $n ) );
	if ( $n >= 15 ) {
		$w     = walk( $mm, 'b5', 'metro', $g );
		$got[] = d( $n ) . ' ' . ( $w ? $w['state'] . ' [' . counted( $w ) . ']' : '-' ) . ' shift ' . json_encode( $mm['shift'][ $g ] ?? null ) . ' fin ' . json_encode( $mm['finished'][ $g ] ?? null ) . ' ' . due5( $s, d( $n ), $g )[0];
	}
}
$want = array();
for ( $n = 15; $n <= 22; $n++ ) {
	$want[] = d( $n ) . ' done [12-04 12-06 12-09 12-12 12-15] shift 3 fin ' . ( $n >= 21 ? '"2026-12-21"' : 'null' ) . ' 2026-12-21';
}
check_same( 'RF off and on again: the run done on 12-15 stays done with its doses; bath 12-21', $want, $got );
Missed::store( array_merge( Missed::stored(), array( 'rules' => array() ) ) );
list( $s, $g ) = $rf( 611 );
$s->clock      = d( 10 ) . ' 17:00:00';
move( $s, $g, 511, 611, d( 10 ) );
$s->clock = d( 13 ) . ' 07:00:00';
move( $s, $g, 611, 511, d( 13 ) );
check_same( '…moved to 611 and back instead: not judged, listed, as 0.46.38 on 12-15', '', apart_on( $s, $g, array( d( 15 ) ), 'Test Goby · moved from Building 500 to Building 600 on 12-10-26' ) );

// verify5b should: the groups closed since the log is read from are read newest first — past 500 of them, the oldest go
// (they are the ones no entry day can still reach).
check( 'Store::missed_closed() keeps the newest when there are more than 500', false !== strpos( (string) file_get_contents( dirname( __DIR__ ) . '/class-store.php' ), "closed_date >= %s ORDER BY closed_date DESC, id DESC LIMIT 500" ) );

// Take back of a hold answer that logged the copper (FUZZ-5 TB, rp/takeback5): Test Goby (511) checked in 12-01, no
// copper — held on 12-04; answered "It went in on 12-01-26 — log it now" (a copper dose logged for 12-01). Taken back
// on 12-06: the note goes, the copper entry stays and keeps the QT started, so the answer says that (not "open again").
$s    = fresh();
$a    = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$s->clock = d( 4 ) . ' 15:00:00';
$hold = item_of( m( $s, d( 4 ) ), 'copper_start' );
$r    = answer( $s, d( 4 ), $hold, 'logcu', array( 'amount' => '3.3', 'unit' => 'ml' ) );
$back = array();
$s->clock = d( 6 ) . ' 15:00:00';
foreach ( (array) m( $s, d( 6 ) )['answered'] as $ans ) {
	$back[] = Missed::answer( $s, array( 'verb' => 'off', 'row' => (string) $ans['id'] ), array( 'actor_id' => 8, 'source' => 'manual' ), d( 6 ), $settings, $protocols )['message'] ?? '';
}
check_same( 'take back of "log it now" on a hold: says the copper entry stays', array( 'Taken back. The copper it logged for 12-01-26 stays in the log, so these fish are not held again; delete that entry if no copper went in.' ), $back );
check( '…and so it is: not held on 12-07', array() === (array) m( $s, d( 7 ) )['held'] );

// The shift's reason when the next dose is what is behind (verify5b m1, should). Installed 12-18. Test Goby (511) QT
// 12-14: Metronidazole dose 1 (day 2, 12-15) taken as given on the install day; dose 2 was planned for day 4 (12-17)
// and is not logged on 12-18, the last day the run holds — the bath is one day later. The reason is that dose, not
// "the run began on 12-15-26" (it began on its planned day).
$s = fresh( array( 'since' => d( 18 ) ) );
$g = group( $s, 511, 'Test Goby', 3, d( 14 ) );
perfect( $s, 5, d( 14 ), d( 14 ), d( 17 ), array(), false );
$s->clock = d( 18 ) . ' 10:00:00';
$mm = m( $s, d( 18 ) );
check_same( 'the shift\'s reason: the dose that is behind', array( 1, 'Metronidazole dose 2 was due 12-17-26 and is not logged yet' ), array( (int) ( $mm['shift'][ $g ] ?? 0 ), (string) ( $mm['shift_why'][ $g ] ?? '' ) ) );

// Batch turnover, the runs (review2 probe p4's shape). Test Goby (511) QT 12-01, every step done (the fluke treatment
// 12-08 and 12-14), moved to the Clean Room 12-17 at 4 PM. Test Blenny checked into 512 on 12-17 (judged: Goby's
// quarantine was over) and every step of its own schedule done: the fluke treatment on its days 8 and 14 (12-24,
// 12-30). The water's doses of Goby's quarantine (before Blenny's QT start) are not a run Blenny joins: nothing is red,
// its first fluke dose is due 12-24.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 16 ) );
$s->clock = d( 17 ) . ' 08:00:00';
$b        = group( $s, 512, 'Test Blenny', 3, d( 17 ) );
$s->clock = d( 17 ) . ' 16:00:00';
move( $s, $a, 511, 122, d( 17 ) );
$red   = array();
$first = '';
for ( $n = 17; $n <= 31; $n++ ) {
	perfect( $s, 5, d( 17 ), d( $n ), d( $n ) );
	$s->clock = d( $n ) . ' 18:00:00';
	$mm       = m( $s, d( $n ) );
	foreach ( $mm['items'] as $it ) {
		$red[] = d( $n ) . ' ' . $it['text'];
	}
	if ( 17 === $n ) {
		$first = (string) ( walk( $mm, 'b5', $fk, $b )['next_due'] ?? '' );
	}
}
check_same( 'turnover: the new batch\'s fluke run is its own (first due 12-24), nothing red', array( '2026-12-24', array() ), array( $first, $red ) );

// REVIEW-4 should 2 — two writers of the plan log. A screen reads the room on 12-05 (Building 600 on 14 Day CM, its
// schedule changed by nobody); while it works, Settings changes Building 600 to 14 Day CF and logs it (12-05). The
// screen then stores what it worked out: the Settings entry stays (read, merge, write), and a later read keeps it.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
m( $s, d( 4 ) );
$stays = $s->open_stays( array(), d( 5 ), $settings );
$tanks = $s->tanks();
foreach ( $tanks as $at => $tank ) {
	$tanks[ $at ]['occupants'] = array_values( array_filter( $stays, static function ( $st ) use ( $tank ) { return (int) $st['tank_id'] === (int) $tank['id']; } ) );
}
$hist  = Store::missed_history( $s, d( 5 ), $stays, $tanks );
$early = Missed::room( array( 'buildings' => $s->buildings(), 'tanks' => $tanks, 'protocols' => $protocols, 'settings' => $settings, 'option' => $hist['option'], 'logs' => $hist['logs'], 'events' => $hist['events'], 'today' => d( 5 ) ) );
sched5( $s, 6, '14 Day CF', d( 5 ) );
$logged = Missed::stored()['plans']['b6']['log'];
$early['plans_changed'] = true; // (As if this read had a change of its own to store.)
Missed::keep_plans( $early );
check_same( 'the screen\'s store keeps the entry Settings logged meanwhile', $logged, Missed::stored()['plans']['b6']['log'] );
check( '…and it is a real entry dated 12-05', 2 === count( $logged ) && d( 5 ) === $logged[1][0], json_encode( $logged ) );

fh_finish();
