<?php
/**
 * Missed steps (0.46.39, round 2): the two lines and the water a group
 * really stood in. Every case below was a fault of the first build, kept
 * here as the owner would see it, with the working of each date by hand.
 *
 * - The ALERT line (the install day, "Count missed steps from today", a
 *   schedule save, the day a group was typed in) only decides what is
 *   LISTED in the red box. It never changes a walk, a shift, a finish day
 *   or the words "dose N of M".
 * - The ASSUMPTION line is the install day and nothing else (round 3):
 *   with no dose of a medication logged before it, the plan doses whose
 *   window closed before it count as given — and a real dose closer than
 *   the rule's gap wins over an assumed one. A schedule change or the day
 *   a group was typed in never assumes anything.
 * - A group is judged day by day in the water it stood in: a run line, a
 *   one-day step and the copper start belong to the water of their day;
 *   "log it now" writes there, once.
 * - The doses a run needs are read however long ago they went in.
 * - One red line per medication per water; the last-day line and the
 *   broken-run line are different lines.
 *
 * Spa 500 (Building 500, water b5, tanks 511, 512) and Spa 600 (b6, tanks
 * 611, 621) run 14 Day CM unless said otherwise; Tank 121 is in the Clean
 * Room (b1). A group checked in on 12-01-26 = day 1, so day N = 12-N-26:
 * copper to 2.0 day 1, to 2.4 day 2, copper test days 2–15, Metronidazole
 * days 2, 4 … 12 (5 in a run, the 6th the planned extra), the fluke
 * treatment days 8 and 14, the bath and move day 16. Rows are typed on
 * 11-20-26 (the fake clock) unless said otherwise; the first day judged
 * ('since') is 11-01-26.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-lines-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

/* ------------------------------------------------------------------ */
echo "1. A fence never heals a broken run (REVIEW MUST 1)\n";

// Metro 02, 04 given; 06 missed; nothing by 12-08: broken (04 + 3 = 07 was the last day). A new run from the
// next dose: 08 + 4 × 2 = 16 against the planned 5th on 12-10 → shift 6; the bath day 16 + 6 = 22.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
$before = m( $s, d( 8 ) );
$w      = walk( $before, 'b5', 'metro', $g );
check( 'on 12-08 the run is broken: one red line, the new run asked, shift 6', 'broken' === $w['state'] && 6 === $before['shift'][ $g ] && 1 === $before['count'], json_encode( texts( $before ) ) );
check( '…the block says a new run starts', says( $before, $g, 'metro', 'New run, dose 1 of 5 (no dose since 12-04-26).' ), (string) line_of( $before, $g, 'metro' ) );
opt( array( 'since' => '2026-11-01', 'reset' => d( 8 ) ) );
$after = m( $s, d( 8 ) );
check( '"Count missed steps from today" on 12-08: the red line goes', 0 === $after['count'], json_encode( texts( $after ) ) );
check_same( '…the walk, the shift and the block\'s words stay exactly as they were', plan_facts( $before ), plan_facts( $after ) );
// A metro dose that afternoon is dose 1 of a new run, not an on-time dose 3.
metro( $s, 5, d( 8 ) );
$w = walk( m( $s, d( 9 ) ), 'b5', 'metro', $g );
check( '…the dose given that day is dose 1 of the new run (run 2), the next 12-10', 2 === $w['run_no'] && d( 10 ) === $w['next_due'] && '12-02 12-04 12-08' === counted( $w ), json_encode( $w ) );

// The same broken run with a later bag (one more fish of the line typed on 12-08) and with the Received day retyped.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
$before   = plan_facts( m( $s, d( 8 ) ) );
$s->clock = d( 8 ) . ' 15:00:00';
$s->record_event( $g, array( 'type' => 'arrival', 'qty' => 1, 'to_tank_id' => tank_id( $s, 511 ), 'event_at' => Store::site_noon_utc( d( 8 ) ) ), d( 8 ), $settings );
check_same( 'a later bag typed on 12-08: the walk and the shift stay', $before, plan_facts( m( $s, d( 8 ) ) ) );
$s->record_event( $g, array( 'type' => 'note', 'note' => Replay::NOTE_CHECKIN . d( 1 ), 'event_at' => Store::site_noon_utc( d( 8 ) ) ), d( 8 ), $settings );
check_same( '…and the Received day retyped (the same day) on 12-08', $before, plan_facts( m( $s, d( 8 ) ) ) );

// Metro 06 missed, 08 given (4 apart): a new run 08, 10, 12, 14, 16 → shift 6. Pressing the button, or one more
// bag, on 12-09 changes none of it.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ), array( 'metro@' . d( 6 ) ) );
$m = m( $s, d( 9 ) );
$w = walk( $m, 'b5', 'metro', $g );
check( '4 apart (04 → 08): a new run from 08, next 12-10, the finish 6 days later', 2 === $w['run_no'] && d( 10 ) === $w['next_due'] && 6 === $m['shift'][ $g ], json_encode( $w ) );
opt( array( 'since' => '2026-11-01', 'reset' => d( 9 ) ) );
check_same( '…"Count missed steps from today" on 12-09 changes nothing of it', plan_facts( $m ), plan_facts( m( $s, d( 9 ) ) ) );
// Round 3: a schedule saved (here unchanged) is never an assumption line — only the install day is. The run read from
// the real doses stays broken: 02 04, then 08 (4 apart) starts run 2.
opt( array( 'since' => '2026-11-01', 'plan' => array( 't:14 Day CM' => d( 9 ) ) ) );
check_same( '…the schedule saved on 12-09 changes nothing of it either (run 2 from 08, shift 6)', plan_facts( $m ), plan_facts( m( $s, d( 9 ) ) ) );

/* ------------------------------------------------------------------ */
echo "2. A real dose wins over an assumed one (FUZZ D)\n";

// The fluke treatment's first dose was planned for 12-08 and went in on 12-10 (2 days late). Day 7 after it is
// 12-16/12-17. Whatever is pressed on 12-11 (the button, the install day, a schedule save), the second is asked
// on 12-16, never 12-14.
foreach ( array(
	'no fence'                       => array( 'since' => '2026-11-01' ),
	'Count missed steps from today' => array( 'since' => '2026-11-01', 'reset' => d( 11 ) ),
	'the install day'                => array( 'since' => d( 11 ) ),
	'the schedule saved'             => array( 'since' => '2026-11-01', 'plan' => array( 'b5' => d( 11 ) ) ),
) as $label => $option ) {
	$s = fresh();
	$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 15 ), array( 'fluke@' . d( 8 ), 'fluke@' . d( 14 ) ) );
	fluke( $s, 5, d( 10 ) );
	opt( $option );
	$w14 = walk( m( $s, d( 14 ) ), 'b5', $fk, $g );
	$m16 = m( $s, d( 16 ) );
	$w16 = walk( $m16, 'b5', $fk, $g );
	check( $label . ': the first dose is the real one of 12-10; nothing asked 12-14; the second due 12-16', '12-10' === counted( $w16 ) && 'upcoming' === $w14['state'] && 'due' === $w16['state'] && d( 16 ) === $w16['next_due'], json_encode( array( $w14['state'], $w16 ) ) );
	check( '…and asked on 12-16 as dose 2 of 2', null !== line_of( $m16, $g, $fk ) );
}
// The same with metro: a whole run assumed before the install day, then real doses: no dose is assumed within
// the gap of a real one (a schedule whose run was given on its days reads the same as without a fence).
$s = fresh( array( 'since' => d( 7 ) ) );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ) );
$w = walk( m( $s, d( 9 ) ), 'b5', 'metro', $g );
check( 'every dose given on its day, install day 12-07: nothing assumed', '12-02 12-04 12-06 12-08' === counted( $w ) && 0 === m( $s, d( 9 ) )['shift'][ $g ], json_encode( $w ) );

/* ------------------------------------------------------------------ */
echo "3. The doses of a finished run are read however long ago (REVIEW MUST 2)\n";

$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 16 ) );
foreach ( array( 17, 31, 61, 66, 70, 120, 200 ) as $day ) {
	$m = m( $s, d( $day ) );
	$w = walk( $m, 'b5', 'metro', $g );
	check( 'still in the Spa on day ' . $day . ' (' . d( $day ) . '): nothing listed, the run done, shift 0', 0 === $m['count'] && 'done' === $w['state'] && 0 === $m['shift'][ $g ] && 'done' === walk( $m, 'b5', $fk, $g )['state'], json_encode( array( texts( $m ), $m['shift'] ) ) );
}
// The read starts three days before the earliest open QT start, never more than 400 days back.
check( 'the read starts 3 days before the earliest QT start', method_exists( Store::class, 'missed_read_from' ) );
check( '…from it', ! method_exists( Store::class, 'missed_read_from' ) ? false : Replay::add_days( d( 1 ), -3 ) === Store::missed_read_from( d( 120 ), array( array( 'qt_start_date' => d( 1 ), 'checkin_date' => d( 1 ) ) ) ) );
check( '…never more than 400 days back', ! method_exists( Store::class, 'missed_read_from' ) ? false : Replay::add_days( d( 900 ), -400 ) === Store::missed_read_from( d( 900 ), array( array( 'qt_start_date' => d( 1 ), 'checkin_date' => d( 1 ) ) ) ) );

/* ------------------------------------------------------------------ */
echo "4. The copper start is judged in the water of its day (FUZZ A, A2, C)\n";

// A: in Spa 600 on its QT start day (12-01), nothing ever logged there; copper went into Spa 500 that day. Moved to
// Spa 500 on 12-02. Still held on 12-03: no copper in the water it stood in on 12-01.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 5, d( 1 ) );
$m = m( $s, d( 2 ) );
check( 'A: held on 12-02 in Spa 600', array( $g ) === $m['held'] && 'b6' === $m['items'][0]['water'] );
// Round 6: moved to Spa 500 on 12-02 (round 3 held it there, judged in Spa 600), it stood in two Spa buildings from
// its QT start — not judged: never held, no line, listed, as 0.46.38 on 12-03.
move( $s, $g, 611, 511, d( 2 ) );
cu_read( $s, 5, d( 2 ) );
check_same( 'A: moved to Spa 500 on 12-02: not judged, listed, as 0.46.38 on 12-03', '', apart_on( $s, $g, array( d( 3 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-02-26' ) );
// A2: the other way: Spa 500 had nothing on 12-01 (the copper went into Spa 600), moved to Spa 600 on 12-03 — round 6:
// not judged on 12-12 and 12-13 (a reading logged in Spa 500 on 12-12 changes nothing).
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 6, d( 1 ) );
move( $s, $g, 511, 611, d( 3 ) );
for ( $i = 3; $i <= 11; $i++ ) {
	cu_read( $s, 6, d( $i ) );
}
$a2 = apart_on( $s, $g, array( d( 12 ) ), 'Test Goby · moved from Building 500 to Building 600 on 12-03-26' );
cu_read( $s, 5, d( 12 ), 1.6 );
check_same( 'A2: not judged, listed, as 0.46.38 on 12-12 and 12-13', array( '', '' ), array( $a2, apart_on( $s, $g, array( d( 13 ) ), 'Test Goby · moved from Building 500 to Building 600 on 12-03-26' ) ) );
// One water: held from the start in 511 (Spa 500 had nothing on 12-01; the copper went into Spa 600), moved to 512 on
// 12-03; a reading logged in Spa 500 on 12-12 (1.6, below the 2.0 the start asks): held on 12-12 and 12-13 alike.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 6, d( 1 ) );
move( $s, $g, 511, 512, d( 3 ) );
$m12 = m( $s, d( 12 ) );
cu_read( $s, 5, d( 12 ), 1.6 );
$m13 = m( $s, d( 13 ) );
check( 'held in Building 500 on 12-12 and 12-13 alike, one line each day', array( $g ) === $m12['held'] && array( $g ) === $m13['held'] && 1 === $m12['count'] && 1 === $m13['count'] && 'b5' === $m13['items'][0]['water'], json_encode( array( texts( $m12 ), texts( $m13 ) ) ) );
// A move on the QT start day: copper in the morning water counts.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 5, d( 1 ) );
move( $s, $g, 511, 611, d( 1 ) );
check( 'moved to Spa 600 on its QT start day, copper went into Spa 500 that morning: started', array() === m( $s, d( 2 ) )['held'] );
// A group received into the Clean Room (no quarantine water) on 12-01, its QT start that day, moved into Spa 500 on
// 12-03. Round 6: it stood in two waters from its QT start — not judged: never held, listed "moved from Building 100
// to Building 500 on 12-03-26", as 0.46.38 (with or without copper in Spa 500 on 12-03).
$s = fresh();
$g = group( $s, 121, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 121, 511, d( 3 ) );
$c1 = apart_on( $s, $g, array( d( 4 ) ), 'Test Goby · moved from Building 100 to Building 500 on 12-03-26' );
cu_dose( $s, 5, d( 3 ) );
check_same( 'in the Clean Room on its QT start day, into Spa 500 on 12-03: not judged, listed, as 0.46.38, copper or not', array( '', '' ), array( $c1, apart_on( $s, $g, array( d( 4 ) ), 'Test Goby · moved from Building 100 to Building 500 on 12-03-26' ) ) );
// C: "The water already had copper" ends the hold (it used to hide the line and leave the fish fed only, for good).
$s = fresh();
cu_read( $s, 5, '2026-11-30', 2.39 );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$m = m( $s, d( 2 ) );
$r = answer( $s, d( 2 ), $m['items'][0], 'hadcu' );
check( 'C: the answer is taken', isset( $r['message'] ), json_encode( $r ) );
cu_read( $s, 5, d( 2 ) );
$m = m( $s, d( 3 ) );
check( '…on 12-03 the group is not held: its copper test and runs are judged', array() === $m['held'] && 'upcoming' !== walk( $m, 'b5', 'metro', $g )['state'] && in_array( 'Copper test', array_column( $m['todo_steps'][ $g ], 'label' ), true ), json_encode( array( $m['held'], texts( $m ) ) ) );
// A held group is held however long ago its day was: 45 days on, still held, still one line.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$m = m( $s, d( 46 ) );
check( 'no copper ever, 45 days on: still held, one line', array( $g ) === $m['held'] && 1 === $m['count'] && 'copper_start' === $m['items'][0]['kind'], json_encode( texts( $m ) ) );
opt( array( 'since' => '2026-11-01', 'reset' => d( 46 ) ) );
check( '…"Count missed steps from today" does not start a QT: still held and listed', array( $g ) === m( $s, d( 46 ) )['held'] && 1 === m( $s, d( 46 ) )['count'] );
// "It went in on 12-01 — log it now" for a group that has moved since (to another tank of its building; round 6: a
// group moved to the other Spa building is not judged): written in the water of 12-01, once.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 621, d( 2 ) );
$m      = m( $s, d( 3 ) );
$item   = item_of( $m, 'copper_start' );
$before = count( $s->logs );
$r1     = answer( $s, d( 3 ), $item, 'logcu', array( 'amount' => '30', 'unit' => 'ml' ) );
$r2     = answer( $s, d( 3 ), $item, 'logcu', array( 'amount' => '30', 'unit' => 'ml' ) );
$rows   = array_slice( $s->logs, $before );
// Round 3: the answer note (the record that it started) is written where the group is (Spa 600); the words say the
// QT start is 2 days ago and that a medication run got no dose since (metro dose 1 was due 12-02).
check( '"log it now" for the copper start: one copper row, in Spa 600 on 12-01, and the answer note in Spa 600; the same press again is refused', isset( $r1['message'] ) && isset( $r2['error'] ) && 2 === count( $rows ) && 6 === (int) $rows[0]['building_id'] && 'dose' === $rows[0]['kind'] && 0 === strpos( $rows[0]['logged_at'], d( 1 ) ) && 6 === (int) $rows[1]['building_id'] && 'note' === $rows[1]['kind'], json_encode( array( $r1, $r2, $rows ) ) );
check_same( '…its words', 'Logged for 12-01-26: Copper Power 30 ml. QT start stays 12-01-26. Their QT start 12-01-26 is 2 days ago. The medication doses since then are not logged: 1 red line says which.', $r1['message'] ?? '' );
check( '…and the group is not held any more', array() === m( $s, d( 3 ) )['held'] );

/* ------------------------------------------------------------------ */
echo "5. A run line belongs to the water of its day (FUZZ B, B2; round 6: a group moved to the other Spa is not judged)\n";

// B: Spa 600 on CQ (no Metronidazole) from 12-01, moved to Spa 500 (14 Day CM) on 12-08. Round 5 started its run in
// Spa 500 on 12-09 and listed dose 1 on 12-10. Round 6: it stood in two Spa buildings from its QT start — not judged:
// no line, no shift, listed "moved from Building 600 to Building 500 on 12-08-26", its card and To do as 0.46.38, on
// 12-09 and 12-10.
$s                           = fresh();
$s->buildings[6]['schedule'] = 'CQ';
$g                           = group( $s, 611, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 6, d( 1 ) );
for ( $i = 2; $i <= 7; $i++ ) {
	cu_read( $s, 6, d( $i ) );
}
move( $s, $g, 611, 511, d( 8 ) );
cu_read( $s, 5, d( 8 ) );
cu_read( $s, 5, d( 9 ) );
check_same( 'B: not judged, listed, as 0.46.38 on 12-09 and 12-10', '', apart_on( $s, $g, array( d( 9 ), d( 10 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-08-26' ) );
// B2: both on 14 Day CM. Metro due 12-02 missed in Spa 600; moved to Spa 500 on 12-03. Round 3 listed the run line in
// Spa 500 (naming Spa 600). Round 6: not judged from the move — no line on 12-03 or 12-04, listed, as 0.46.38.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 6, d( 1 ) );
cu_dose( $s, 6, d( 2 ) );
cu_read( $s, 6, d( 2 ) );
move( $s, $g, 611, 511, d( 3 ) );
cu_read( $s, 5, d( 3 ) );
check_same( 'B2: not judged, listed, as 0.46.38 on 12-03 and 12-04', '', apart_on( $s, $g, array( d( 3 ), d( 4 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-03-26' ) );
// The same within one building: Metro due 12-02 missed in 611, moved to 621 on 12-03: on 12-03 the last-day line, on
// 12-04 one broken line; "It was done on 12-02 — log it now" writes in Spa 600 on 12-02.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 6, d( 1 ) );
cu_dose( $s, 6, d( 2 ) );
cu_read( $s, 6, d( 2 ) );
move( $s, $g, 611, 621, d( 3 ) );
cu_read( $s, 6, d( 3 ) );
$m3   = m( $s, d( 3 ) );
$m4   = m( $s, d( 4 ) );
$item = item_of( $m3, 'run' );
check( 'moved 611 → 621: on 12-03 one last-day line in Spa 600 for 12-02, "log it now" offered', 1 === $m3['count'] && null !== $item && 'b6' === $item['water'] && 'last_day' === $item['state'] && in_array( 'done', verbs( $item, d( 3 ) ), true ), json_encode( texts( $m3 ) ) );
$item = item_of( $m4, 'run' );
check( '…on 12-04 one broken line in Spa 600', 1 === count( array_filter( $m4['items'], static function ( $i ) {
	return 'run' === $i['kind'];
} ) ) && 'b6' === $item['water'] && 'broken' === $item['state'], json_encode( texts( $m4 ) ) );
$before = count( $s->logs );
$r      = answer( $s, d( 4 ), $item, 'done', array( 'amount' => '5', 'unit' => 'g' ) );
$rows   = array_slice( $s->logs, $before );
check( '…"It was done on 12-02 — log it now": written in Spa 600 on 12-02', isset( $r['message'] ) && 1 === count( $rows ) && 6 === (int) $rows[0]['building_id'] && 0 === strpos( $rows[0]['logged_at'], d( 2 ) ), json_encode( array( $r, $rows ) ) );
// A group moved to the other Spa the day after a missed dose (metro 06 missed in Spa 500, moved to Spa 600 on 12-07):
// red on 12-06's last day before the move; not judged from 12-07 (its line named only it: it goes, ROUND-6 D5).
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 6 ), array( 'metro@' . d( 6 ) ) );
$m7 = m( $s, d( 7 ) );
move( $s, $g, 511, 611, d( 7 ) );
cu_read( $s, 6, d( 7 ) );
cu_read( $s, 6, d( 8 ) );
check( 'moved the day after a missed dose: on 12-07 before the move one last-day line', 1 === $m7['count'] && 'last_day' === $m7['items'][0]['state'], json_encode( texts( $m7 ) ) );
check_same( '…not judged from the move, listed, as 0.46.38 on 12-07 and 12-08', '', apart_on( $s, $g, array( d( 7 ), d( 8 ) ), 'Test Goby · moved from Building 500 to Building 600 on 12-07-26' ) );
// A run line of a day it stood here: "log it now" writes here, once; the row already there is never written twice.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 6 ), array( 'metro@' . d( 6 ) ) );
$m      = m( $s, d( 7 ) );
$item   = item_of( $m, 'run' );
$before = count( $s->logs );
$r1     = answer( $s, d( 7 ), $item, 'done', array( 'amount' => '5', 'unit' => 'g' ) );
$r2     = answer( $s, d( 7 ), $item, 'done', array( 'amount' => '5', 'unit' => 'g' ) );
check( 'metro due 12-06 logged late on 12-07: one row; the same press again refused', isset( $r1['message'] ) && isset( $r2['error'] ) && 1 === count( $s->logs ) - $before && 0 === m( $s, d( 7 ) )['count'] );

/* ------------------------------------------------------------------ */
echo "6. A group moved into another Spa's run (FUZZ E; round 6: not judged)\n";

// G in Spa 500 from 12-01: metro 02, 04. Spa 600 runs its own metro on 03, 05, 07 … (no fish there), dosed 03 and 05.
// G moves to Spa 600 on 12-05 (dosed that day). Round 4 counted Spa 600's 05 for G. Round 6: G moved between Spa
// buildings — not judged: no walk, no shift, listed, as 0.46.38 on 12-06; the same when it moves on 12-04.
foreach ( array( 5, 4 ) as $day ) {
	$s = fresh();
	$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 4 ) );
	perfect( $s, 6, d( 2 ), d( 2 ), d( 5 ) );
	move( $s, $g, 511, 611, d( $day ) );
	cu_read( $s, 6, d( 6 ) );
	check_same( "G into Spa 600 on 12-0$day: not judged, listed, as 0.46.38 on 12-06", '', apart_on( $s, $g, array( d( 6 ) ), "Test Goby · moved from Building 500 to Building 600 on 12-0$day-26" ) );
}
// G's first fluke dose 12-08 in Spa 500, moved to Spa 600 on 12-09 (its first there 12-12): not judged on 12-13.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 8 ) );
perfect( $s, 6, d( 5 ), d( 5 ), d( 12 ) );
move( $s, $g, 511, 611, d( 9 ) );
check_same( 'G moved to Spa 600 on 12-09: not judged, listed, as 0.46.38 on 12-13', '', apart_on( $s, $g, array( d( 13 ) ), 'Test Goby · moved from Building 500 to Building 600 on 12-09-26' ) );

// After the run, an extra follows the water's days: A's run is done on 12-10 (planned extra 12-12); the water is dosed
// on 12-11 (C, coming in on 12-11, would have come into a running quarantine: not judged, ROUND-5 B1 — the water's dose
// is what counts here). A's extra moves to 12-13 — never asked on 12-12.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 11 ) );
metro( $s, 5, d( 11 ) );
$m  = m( $s, d( 12 ) );
$wa = walk( $m, 'b5', 'metro', $a );
check( 'A\'s planned extra follows the water (12-13), nothing asked on 12-12', null === line_of( $m, $a, 'metro' ) && d( 13 ) === $wa['extras'][0]['date'], json_encode( array( $wa['extras'] ) ) );

/* ------------------------------------------------------------------ */
echo "7. One red line per medication, water and kind; last day and broken are two lines (FUZZ F, G)\n";

// F: metro 02, 04; 06 not given. 12-07 the last-day line, answered "Not done". 12-08 the run is broken: its own line.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
$item = item_of( m( $s, d( 7 ) ), 'run' );
$r    = answer( $s, d( 7 ), $item, 'skip', array( 'reason' => 'ran out of it' ) );
check( 'F: "Not done" on the last day is taken', isset( $r['message'] ) && 'last_day' === $item['state'] );
$m8 = m( $s, d( 8 ) );
check( '…12-08: the broken run is its own red line', 1 === $m8['count'] && 'broken' === $m8['items'][0]['state'] && $m8['items'][0]['id'] !== $item['id'], json_encode( texts( $m8 ) ) );
$r = $m8['items'] ? answer( $s, d( 8 ), $m8['items'][0], 'skip', array( 'reason' => 'still out of it' ) ) : array();
check( '…answered, it stays answered while the run waits (12-09, 12-10)', isset( $r['message'] ) && 0 === m( $s, d( 9 ) )['count'] && 0 === m( $s, d( 10 ) )['count'] );
check( '…and the block still asks a new run', says( m( $s, d( 10 ) ), $g, 'metro', 'New run, dose 1 of 5 (no dose since 12-04-26).' ) );
// G: two groups in one water at different points of their runs (round 6: one water each, neither came into a running
// quarantine — Test Blenny comes into 512 on 12-18, after Test Goby's planned move day 12-16; Goby runs late). Round 3:
// one line per medication and KIND. Goby (511, day 1 = 12-01): Metronidazole 02, 04, then a new run 12, 14, 16 — dose 4
// due 12-18. Blenny (day 1 = 12-18): its dose 1 due 12-19. No Metronidazole from 12-17. 12-19: Goby's dose 4 (due 18) on
// its last day (16 + 3) — one line; Blenny's is due today. 12-20: Goby broken, Blenny on its last day (due 19) — two
// lines. 12-21: both broken — one line naming both. One dose on 12-21 answers it for both: next 12-23 for each.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 15 ), array(), false );
foreach ( array( 2, 4, 12, 14, 16 ) as $n ) {
	metro( $s, 5, d( $n ) );
}
fluke( $s, 5, d( 8 ) );
fluke( $s, 5, d( 14 ) );
$b = group( $s, 512, 'Test Blenny', 2, d( 18 ) );
cu_dose( $s, 5, d( 18 ) );
for ( $n = 16; $n <= 21; $n++ ) {
	cu_read( $s, 5, d( $n ) );
}
foreach ( array( 19, 20, 21 ) as $day ) {
	$m    = m( $s, d( $day ) );
	$runs = array_values( array_filter( $m['items'], static function ( $i ) {
		return 'run' === $i['kind'] && 'metro' === $i['med'];
	} ) );
	$want = array( 19 => array( array( $a ) ), 20 => array( array( $a ), array( $b ) ), 21 => array( array( $a, $b ) ) );
	check( 'G: on ' . d( $day ) . ' the Metronidazole lines of Spa 500, one per kind, naming the groups they are for', $want[ $day ] === array_column( $runs, 'groups' ) && array() === $m['not_checked'], json_encode( texts( $m ) ) );
}
metro( $s, 5, d( 21 ) );
$m = m( $s, d( 21 ) );
check( '…one dose on 12-21 answers it for both', 0 === count( array_filter( $m['items'], static function ( $i ) {
	return 'run' === $i['kind'];
} ) ) && d( 23 ) === walk( $m, 'b5', 'metro', $a )['next_due'] && d( 23 ) === walk( $m, 'b5', 'metro', $b )['next_due'], json_encode( texts( $m ) ) );

/* ------------------------------------------------------------------ */
echo "8. The owner's runs, worked by hand\n";

// Metro on time: 02 04 06 08 10, the 6th (12) the planned extra.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 16 ) );
$m = m( $s, d( 16 ) );
$w = walk( $m, 'b5', 'metro', $g );
check( 'metro on time: done 12-10, the planned extra 12-12 given, shift 0', 'done' === $w['state'] && d( 10 ) === $w['last'] && 0 === $m['shift'][ $g ] && 0 === $m['count'] );
// 3 apart: 02 04 07 (late, still holds) 09 11 → the rest one day later, one extra offered on 13 (bath 17).
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 16 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ), 'metro@' . d( 10 ), 'metro@' . d( 12 ) ) );
foreach ( array( 7, 9, 11 ) as $day ) {
	metro( $s, 5, d( $day ) );
}
$m = m( $s, d( 13 ) );
$w = walk( $m, 'b5', 'metro', $g );
check( '3 apart (04 → 07): red that day, the rest one day later, done 12-11, shift 1', 'done' === $w['state'] && d( 11 ) === $w['last'] && 1 === $m['shift'][ $g ] && array( d( 7 ) ) === $w['late'], json_encode( $w ) );
check( '…the planned extra 12-13 and one offered extra 12-15, both before the bath (12-17)', array( array( d( 13 ), 'planned' ), array( d( 15 ), 'offered' ) ) === array_map( static function ( $e ) {
	return array( $e['date'], $e['kind'] );
}, $w['extras'] ), json_encode( $w['extras'] ) );
// 4 apart: 02 04 08 → dose 1 of a new run: 08 10 12 14 16 → shift 6.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ), array( 'metro@' . d( 6 ) ) );
$w = walk( m( $s, d( 9 ) ), 'b5', 'metro', $g );
check( '4 apart (04 → 08): a new run of 5 from 12-08 (to 12-16), shift 6', 2 === $w['run_no'] && d( 16 ) === $w['projected_last'] && 6 === $w['shift'] );
// The fluke treatment, the second dose 6, 7 or 9 days after the first (12-08).
foreach ( array( 14 => array( 'done', 0, '' ), 15 => array( 'done', 1, '' ), 17 => array( 'upcoming', 9, d( 23 ) ) ) as $day => $want ) {
	$s = fresh();
	$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 17 ), array( 'fluke@' . d( 14 ) ) );
	fluke( $s, 5, d( $day ) );
	$m = m( $s, d( 18 ) );
	$w = walk( $m, 'b5', $fk, $g );
	check( 'fluke 12-08 then ' . d( $day ) . ': ' . $want[0] . ', shift ' . $want[1] . ( '' !== $want[2] ? ', the next 6–7 days later (' . $want[2] . ')' : '' ), $want[0] === $w['state'] && $want[1] === $w['shift'] && $want[2] === (string) $w['next_due'], json_encode( $w ) );
}
// The first fluke dose 2 days late (12-10), "Count missed steps from today" the next day: the second 12-16/12-17.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 17 ), array( 'fluke@' . d( 8 ), 'fluke@' . d( 14 ) ) );
fluke( $s, 5, d( 10 ) );
opt( array( 'since' => '2026-11-01', 'reset' => d( 11 ) ) );
$w = walk( m( $s, d( 17 ) ), 'b5', $fk, $g );
check( 'first fluke dose 12-10, the button on 12-11: on 12-17 the second is still asked (last day)', 'last_day' === $w['state'] && d( 16 ) === $w['next_due'] && d( 17 ) === $w['last_ok'] );
// Two groups a day apart in one water: one rhythm, never metro two days running.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$b = group( $s, 512, 'Test Blenny', 2, d( 2 ) );
cu_dose( $s, 5, d( 1 ) );
cu_dose( $s, 5, d( 2 ) );
$asked = array();
for ( $day = 2; $day <= 14; $day++ ) {
	cu_read( $s, 5, d( $day ) );
	$m = m( $s, d( $day ) );
	if ( null !== line_of( $m, $a, 'metro' ) || null !== line_of( $m, $b, 'metro' ) ) {
		$asked[] = $day;
		metro( $s, 5, d( $day ) );
	}
	if ( null !== line_of( $m, $a, $fk ) || null !== line_of( $m, $b, $fk ) ) {
		fluke( $s, 5, d( $day ) );
	}
	check( 'two groups a day apart, ' . d( $day ) . ': no red line', 0 === $m['count'], json_encode( texts( $m ) ) );
}
$two = false;
for ( $i = 1; $i < count( $asked ); $i++ ) {
	$two = $two || 1 === $asked[ $i ] - $asked[ $i - 1 ];
}
check( '…metro asked every other day, never two days running (five and the planned extra)', ! $two && array( 2, 4, 6, 8, 10, 12 ) === $asked, json_encode( $asked ) );

fh_finish();
