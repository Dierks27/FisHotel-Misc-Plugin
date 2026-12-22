<?php
/**
 * Missed steps (0.46.39.1): one QT start in one Spa building is one batch,
 * whenever its groups were typed in (the owner: "Same day per building";
 * he types fish in days after they went into the tanks, dated to the day
 * the building's quarantine really started). And the Not checked block:
 * one short line per fish order and reason, with a count. Worked by hand,
 * the dates on paper in the comment over each case.
 *
 * Spa 500 (Building 500, water b5, tanks 511–513) runs 14 Day CM. A group
 * checked in on 12-01-26 is day 1, so day N = 12-N-26: copper to 2.0 day
 * 1, to 2.4 day 2, the copper test days 2–15, Metronidazole days 2, 4, 6,
 * 8, 10 (the 6th, day 12, a planned extra), the fluke treatment days 8 and
 * 14, the bath and move day 16. Installed 11-01-26.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-cases7-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Missed;

/** A group of a fish order (the order made once per ref, one line per group). */
function order_group7( $s, $tank, $species, $qty, $date, $ref ) {
	static $orders = array();
	$key = spl_object_id( $s ) . '|' . $ref;
	if ( ! isset( $orders[ $key ] ) ) {
		$orders[ $key ] = (int) $s->save_order( array( 'ref' => $ref, 'supplier' => 'Test Supplier' ) );
	}
	$before = array_keys( $s->lines );
	$lines  = array();
	foreach ( $s->lines as $id => $row ) {
		if ( (int) $row['order_id'] === $orders[ $key ] ) {
			$lines[] = array( 'id' => (int) $id, 'species' => (string) $row['species'], 'qty_ordered' => (int) $row['qty_ordered'] );
		}
	}
	$lines[] = array( 'species' => $species, 'qty_ordered' => $qty );
	$s->save_order_lines( $orders[ $key ], $lines );
	$new = array_values( array_diff( array_keys( $s->lines ), $before ) );
	$g   = group( $s, $tank, $species, $qty, $date );
	$s->update_stay_fields( $g, array( 'order_line_id' => (int) $new[0] ) );
	return $g;
}

/** Sorted ints. */
function ints7( array $list ) {
	$list = array_map( 'intval', $list );
	sort( $list );
	return $list;
}

/* ================================================================== */
/*  S1: one QT start, one batch                                         */
/* ================================================================== */
echo "\nS1. A group typed two days later, dated to the batch's own QT start\n";

// Test Goby (511) and Test Blenny (512) checked in to Building 500 on 12-01, typed that day: QT start 12-01. On 12-03
// Test Wrasse is typed into 513, dated 12-01 — the fish went in with the others; the owner typed them in later. One QT
// start, one water: one batch. 0.46.39 read the Wrasse as "put in on 12-03-26 (dated 12-01-26) into Building 500, where a
// quarantine was already running" (the Goby's: QT start 12-01 before 12-03, in Building 500 on 12-02 with fish, 12-03 not
// after its move day 12-16). Now it is checked with the others from 12-01.
//
// (a) Every step of Building 500 logged 12-01 … 12-12: on 12-03, 12-05, 12-09, 12-12 no red line, nobody on the Not
//     checked list, all three judged (each has a shift, 0).
// (b) The copper test of 12-05 not logged (after the Wrasse was typed): on 12-09 and 12-12 ONE red line, "No copper reading
//     on 12-05-26.", naming all three; count 1.
// (c) The copper test of 12-02 not logged (before the Wrasse was typed): ONE red line, "No copper reading on 12-02-26.",
//     naming the Goby and the Blenny — the To do of 12-02 never showed the Wrasse (it was not typed yet); the line is not
//     listed twice and counted once.
foreach ( array( 'a' => array(), 'b' => array( 'cu@' . d( 5 ) ), 'c' => array( 'cu@' . d( 2 ) ) ) as $how => $skip ) {
	$s        = fresh();
	$s->clock = d( 1 ) . ' 10:00:00';
	$a        = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	$b        = group( $s, 512, 'Test Blenny', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 2 ), $skip );
	$s->clock = d( 3 ) . ' 09:00:00';
	$c        = group( $s, 513, 'Test Wrasse', 2, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 3 ), d( 12 ), $skip );
	$seen = array();
	foreach ( array( 3, 5, 9, 12 ) as $n ) {
		$s->clock   = d( $n ) . ' 19:00:00';
		$m          = m( $s, d( $n ) );
		$seen[ $n ] = array(
			'red'    => texts( $m ),
			'groups' => array_map( 'ints7', array_column( $m['items'], 'groups' ) ),
			'count'  => $m['count'],
			'nc'     => not_checked_of( $m ),
			'judged' => array( isset( $m['shift'][ $a ] ), isset( $m['shift'][ $b ] ), isset( $m['shift'][ $c ] ) ),
			'held'   => $m['held'],
		);
	}
	$want = array();
	foreach ( array( 3, 5, 9, 12 ) as $n ) {
		$red = array();
		$grp = array();
		if ( 'b' === $how && $n >= 9 ) {
			$red = array( 'Building 500 · No copper reading on 12-05-26.' );
			$grp = array( ints7( array( $a, $b, $c ) ) );
		}
		if ( 'c' === $how ) {
			$red = array( 'Building 500 · No copper reading on 12-02-26.' );
			$grp = array( ints7( array( $a, $b ) ) );
		}
		$want[ $n ] = array(
			'red'    => $red,
			'groups' => $grp,
			'count'  => count( $red ),
			'nc'     => array(),
			'judged' => array( true, true, true ),
			'held'   => array(),
		);
	}
	check_same( "S1 ($how): the Wrasse is checked with the batch on 12-03, 12-05, 12-09, 12-12", $want, $seen );
}

echo "\nS1 with a hold: the building's copper on the QT start day\n";

// Test Goby (511) typed and checked in on 12-01 (QT start 12-01); Test Wrasse (513) typed on 12-03, dated 12-01.
// (a) No copper logged at all: one hold line for both on 12-03 ("QT has not started for 3 × Test Goby, Tank 511; 2 ×
//     Test Wrasse, Tank 513: no copper since 12-01-26, their QT start day (2 days). …"), both held, nobody listed.
// (b) Copper Power logged on 12-01 for Building 500 (the batch's QT start day): the Wrasse is not held — same water, same
//     day; it reads with the Goby (the steps of 12-02 not logged are red for the batch), nobody held, nobody listed.
foreach ( array( 'no copper', 'copper 12-01' ) as $how ) {
	$s        = fresh();
	$s->clock = d( 1 ) . ' 10:00:00';
	$a        = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	if ( 'copper 12-01' === $how ) {
		cu_dose( $s, 5, d( 1 ) );
	}
	$s->clock = d( 3 ) . ' 09:00:00';
	$c        = group( $s, 513, 'Test Wrasse', 2, d( 1 ) );
	$s->clock = d( 3 ) . ' 19:00:00';
	$m        = m( $s, d( 3 ) );
	if ( 'no copper' === $how ) {
		check_same( 'hold (no copper): one hold line names both', array( 'Building 500 · QT has not started for 3 × Test Goby, Tank 511; 2 × Test Wrasse, Tank 513: no copper since 12-01-26, their QT start day (2 days). Nothing else is due for them until it starts.' ), texts( $m ) );
		check_same( 'hold (no copper): both held, nobody listed', array( ints7( array( $a, $c ) ), array() ), array( ints7( $m['held'] ), not_checked_of( $m ) ) );
	} else {
		check_same( 'hold (copper 12-01): nobody held, nobody listed, both judged', array( array(), array(), true, true ), array( $m['held'], not_checked_of( $m ), isset( $m['shift'][ $a ] ), isset( $m['shift'][ $c ] ) ) );
		check( 'hold (copper 12-01): the missed copper test of 12-02 is one red line', 1 === count( array_keys( texts( $m ), 'Building 500 · No copper reading on 12-02-26.', true ) ), json_encode( texts( $m ) ) );
	}
}

echo "\nS1, the owner's own shape: two fish orders, one Spa building, one QT start\n";

// Fish order TEST-A: Test Goby (511) and Test Blenny (512) typed on 12-16 with QT start 12-16 (day 1 = 12-16, day N =
// 12-(15+N)). Fish order TEST-B: Test Wrasse (513) and Test Damsel (513) typed on 12-18, dated 12-16 into the same
// building. Every step logged 12-16 … 12-27. On 12-18, 12-20, 12-24 and 12-27: both orders checked (each group has a
// shift), no red line, no Not checked line.
$s        = fresh();
$s->clock = d( 16 ) . ' 10:00:00';
$g1       = order_group7( $s, 511, 'Test Goby', 2, d( 16 ), 'TEST-A' );
$g2       = order_group7( $s, 512, 'Test Blenny', 2, d( 16 ), 'TEST-A' );
perfect( $s, 5, d( 16 ), d( 16 ), d( 17 ) );
$s->clock = d( 18 ) . ' 08:00:00';
$g3       = order_group7( $s, 513, 'Test Wrasse', 1, d( 16 ), 'TEST-B' );
$g4       = order_group7( $s, 513, 'Test Damsel', 1, d( 16 ), 'TEST-B' );
perfect( $s, 5, d( 16 ), d( 18 ), d( 27 ) );
$seen = array();
foreach ( array( 18, 20, 24, 27 ) as $n ) {
	$s->clock   = d( $n ) . ' 19:00:00';
	$m          = m( $s, d( $n ) );
	$seen[ $n ] = array( texts( $m ), Missed::not_checked_text( $m ), isset( $m['shift'][ $g1 ], $m['shift'][ $g2 ], $m['shift'][ $g3 ], $m['shift'][ $g4 ] ) );
}
check_same( "owner's shape: both orders checked, nothing red, no Not checked line", array_fill_keys( array( 18, 20, 24, 27 ), array( array(), '', true ) ), $seen );

/* ================================================================== */
/*  N: the Not checked block, one line per fish order and reason       */
/* ================================================================== */
echo "\nN. 45 groups of one fish order: ONE line\n";

// Fish order TEST-A: Test Goby (511) typed and checked in on 12-11 (QT start 12-11; its move day 12-26). Fish order
// TEST-C: 45 groups (9 each of five fish, tanks 511–513 and 521–524) typed on 12-18 and dated 12-09 — before TEST-A's
// QT start: the dated-back case (missed-cases6 C2), each group "put in on 12-18-26 (dated 12-09-26) into Building 500"
// (TEST-A started 12-11, before 12-18; it stood in Building 500 on 12-17 with fish; 12-18 is not after 12-26). On 12-19:
// 45 entries in room()'s not_checked, ONE line naming TEST-A and its QT start, the fish behind it by name.
$s        = fresh();
$s->clock = d( 11 ) . ' 10:00:00';
$ga       = order_group7( $s, 511, 'Test Goby', 2, d( 11 ), 'TEST-A' );
perfect( $s, 5, d( 11 ), d( 11 ), d( 18 ) );
$s->clock = d( 18 ) . ' 08:00:00';
$fish7    = array( 'Test Wrasse', 'Test Blenny', 'Test Damsel', 'Test Angel', 'Test Chromis' );
$tanks7   = array( 511, 512, 513, 521, 522, 523, 524 );
$ids7     = array();
for ( $i = 0; $i < 45; $i++ ) {
	$ids7[] = order_group7( $s, $tanks7[ $i % 7 ], $fish7[ $i % 5 ], 1, '2026-12-09', 'TEST-C' );
}
$s->clock = d( 19 ) . ' 19:00:00';
$m19      = m( $s, d( 19 ) );
$lines    = Missed::not_checked_lines( $m19 );
$line7    = 'Fish order TEST-C · 45 groups · put in on 12-18-26 (dated 12-09-26) into Building 500, where fish order TEST-A was already in quarantine (QT start 12-11-26)';
check_same( '45 entries stay in room()\'s not_checked, one per group', ints7( $ids7 ), ints7( array_column( $m19['not_checked'], 'id' ) ) );
check_same( '…the per-group words as on 0.46.39', 'Test Wrasse · order TEST-C · put in on 12-18-26 (dated 12-09-26) into Building 500, where a quarantine was already running', not_checked_of( $m19 )[ $ids7[0] ] ?? '' );
check_same( 'ONE line, naming the batch that was already there and its QT start', array( $line7 ), array_column( $lines, 'text' ) );
check_same( '…room() carries the same lines', $lines, $m19['not_checked_lines'] );
check_same( '…its count, and the fish behind it by name with how many groups', array( 45, 'Show the 45 groups', array( 'Test Angel × 9 groups', 'Test Blenny × 9 groups', 'Test Chromis × 9 groups', 'Test Damsel × 9 groups', 'Test Wrasse × 9 groups' ) ), array( $lines[0]['count'], $lines[0]['more'], array_column( $lines[0]['fish'], 'text' ) ) );
check_same( 'the text: the opening words, the line, "Count their doses by hand." once', 'Not checked for missed steps: ' . $line7 . '. Count their doses by hand.', Missed::not_checked_text( $m19 ) );
$html = Missed::not_checked_html( $m19 );
check( 'the desk: one line, a closed details "Show the 45 groups", the five fish, the last words once', 1 === substr_count( $html, '<li>Fish order TEST-C' ) && 1 === substr_count( $html, '<details class="fh-cr-missed-unchecked__fish"><summary>Show the 45 groups</summary>' ) && false === strpos( $html, ' open' ) && 1 === substr_count( $html, '<li>Test Angel × 9 groups</li>' ) && 1 === substr_count( $html, 'Count their doses by hand.' ) && 6 === substr_count( $html, '<li>' ), $html );
check( 'TEST-A is judged, the red box is empty', isset( $m19['shift'][ $ga ] ) && array() === texts( $m19 ), json_encode( texts( $m19 ) ) );
$phone = \FisHotel\Misc\Sections\Clean_Room\Front_Desk::todo_screen( $s->room( d( 19 ), $settings, $protocols )['todo'], $settings );
check_same( 'the phone: the block as lines, the same words', array( 'head' => 'Not checked for missed steps:', 'lines' => array( array( 'text' => $line7, 'more' => 'Show the 45 groups', 'fish' => array( 'Test Angel × 9 groups', 'Test Blenny × 9 groups', 'Test Chromis × 9 groups', 'Test Damsel × 9 groups', 'Test Wrasse × 9 groups' ) ) ), 'foot' => 'Count their doses by hand.' ), $phone['not_checked'] ?? null );
check_same( '…and the text key as before, the same words as the desk', Missed::not_checked_text( $m19 ), $phone['not_checked_text'] ?? '' );

echo "\nN2. The lines, pure\n";

// Entries as room() gives them: two reasons for fish order TEST-B (a tank, a move), two groups of one fish with no fish
// order, one group of a fish order alone, and an old-shape entry (no reason): each kept apart, in the order listed.
$entries = array(
	array( 'id' => 1, 'text' => 'x', 'name' => 'Test Goby', 'ref' => 'TEST-B', 'reason' => 'in TEMP 1 · 901 since 12-13-26' ),
	array( 'id' => 2, 'text' => 'x', 'name' => 'Test Goby', 'ref' => 'TEST-B', 'reason' => 'moved from Building 500 to Building 600 on 12-15-26' ),
	array( 'id' => 3, 'text' => 'x', 'name' => 'Test Blenny', 'ref' => 'TEST-B', 'reason' => 'in TEMP 1 · 901 since 12-13-26' ),
	array( 'id' => 4, 'text' => 'x', 'name' => 'Test Damsel', 'ref' => '', 'reason' => 'came into Building 500 on 12-16-26, where Test Goby was already in quarantine (QT start 12-10-26)' ),
	array( 'id' => 5, 'text' => 'x', 'name' => 'Test Damsel', 'ref' => '', 'reason' => 'came into Building 500 on 12-16-26, where Test Goby was already in quarantine (QT start 12-10-26)' ),
	array( 'id' => 6, 'text' => 'x', 'name' => 'Test Angel', 'ref' => 'TEST-D', 'reason' => 'back in Building 500, was in TEMP 2 · 902' ),
	array( 'id' => 7, 'text' => 'Test Chromis · moved from Building 500 to Building 600 on 12-15-26' ),
);
$got = Missed::not_checked_lines( array( 'not_checked' => $entries ) );
check_same(
	'one line per fish order and reason, a fish with no order under its name, an old entry as it is',
	array(
		'Fish order TEST-B · 2 groups · in TEMP 1 · 901 since 12-13-26',
		'Fish order TEST-B · Test Goby · moved from Building 500 to Building 600 on 12-15-26',
		'Test Damsel · 2 groups · came into Building 500 on 12-16-26, where Test Goby was already in quarantine (QT start 12-10-26)',
		'Fish order TEST-D · Test Angel · back in Building 500, was in TEMP 2 · 902',
		'Test Chromis · moved from Building 500 to Building 600 on 12-15-26',
	),
	array_column( $got, 'text' )
);
check_same( '…"Show the N groups" only under a line of several groups of one fish order', array( 'Show the 2 groups', '', '', '', '' ), array_column( $got, 'more' ) );
check_same( '…the fish by name', array( 'Test Blenny', 'Test Goby' ), array_column( $got[0]['fish'], 'text' ) );
$bad  = array( array( 'id' => 8, 'text' => 'x', 'name' => 'Test <b>Goby</b> & "Co"', 'ref' => 'TEST-<i>', 'reason' => 'in <script>x</script>' ), array( 'id' => 9, 'text' => 'x', 'name' => 'Test <b>Goby</b> & "Co"', 'ref' => 'TEST-<i>', 'reason' => 'in <script>x</script>' ) );
$html = Missed::not_checked_html( array( 'not_checked' => $bad ) );
check( 'the desk escapes every word', false === strpos( $html, '<b>' ) && false === strpos( $html, '<script>' ) && false === strpos( $html, '<i>' ) && false !== strpos( $html, '&lt;script&gt;' ) && false !== strpos( $html, '&quot;Co&quot;' ), $html );
check_same( 'nobody listed: no block', array( '', '', array() ), array( Missed::not_checked_html( array( 'not_checked' => array() ) ), Missed::not_checked_text( array() ), Missed::not_checked_lines( array() ) ) );

fh_finish();
