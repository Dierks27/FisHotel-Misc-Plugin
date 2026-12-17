<?php
/**
 * Missed steps (0.46.39, round 2, second part): what the rules check and
 * the round-2 list found after the two lines were built, each as the owner
 * would see it, with the working of each date by hand. Same world as
 * missed-lines-test.php (missed-helpers.php): Spa 500 (b5, tanks 511, 512)
 * and Spa 600 (b6, tanks 611, 621) on 14 Day CM; a group checked in on
 * 12-01-26 = day 1, so day N = 12-N-26: copper day 1 and 2, copper test
 * days 2–15, Metronidazole days 2, 4 … 12 (5 in a run, the 6th the planned
 * extra), the fluke treatment days 8 and 14, the bath and move day 16.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-alert-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Store;

/** The broken-run lines of one medication. */
function broken_lines( array $m, $med ) {
	return array_values(
		array_filter(
			$m['items'],
			static function ( $i ) use ( $med ) {
				return 'run' === $i['kind'] && $med === ( $i['med'] ?? '' ) && 'broken' === ( $i['state'] ?? '' );
			}
		)
	);
}

/* ------------------------------------------------------------------ */
echo "1. The alert line moves only by the four fences and a changed day 1 (RULES-CHECK-2)\n";

// Metro 02, 04 given; 06 missed; nothing on 07: on 12-08 the run is broken (04 + 3 = 07 was the last day it held).
// The broken line stays until answered, whatever is typed for the group afterwards that leaves its day 1 alone.
foreach ( array(
	'a bag of one more fish typed on 12-08 before the list is read' => static function ( $s, $g ) {
		global $settings;
		$s->clock = d( 8 ) . ' 13:00:00';
		$s->record_event( $g, array( 'type' => 'arrival', 'qty' => 1, 'to_tank_id' => tank_id( $s, 511 ), 'event_at' => Store::site_noon_utc( d( 8 ) ) ), d( 8 ), $settings );
	},
	'the Received day retyped to the same day on 12-09' => static function ( $s, $g ) {
		global $settings;
		$s->clock = d( 9 ) . ' 13:00:00';
		$s->record_event( $g, array( 'type' => 'note', 'note' => Replay::NOTE_CHECKIN . d( 1 ), 'event_at' => Store::site_noon_utc( d( 9 ) ) ), d( 9 ), $settings );
	},
	'the QT start retyped to the same day on 12-09' => static function ( $s, $g ) {
		global $settings;
		$s->clock = d( 9 ) . ' 13:00:00';
		$s->record_event( $g, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . d( 1 ), 'event_at' => Store::site_noon_utc( d( 9 ) ) ), d( 9 ), $settings );
	},
) as $label => $type ) {
	$s = fresh();
	$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 10 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ), 'metro@' . d( 10 ) ) );
	$was = m( $s, d( 8 ) );
	$type( $s, $g );
	foreach ( array( 8, 9, 10 ) as $day ) {
		$m = m( $s, d( $day ) );
		check( $label . ': on ' . d( $day ) . ' the broken metro line is still listed (once)', 1 === count( broken_lines( $m, 'metro' ) ), json_encode( texts( $m ) ) );
	}
	check_same( '…and the walk, the shift and the block\'s words are those of 12-08 before it', plan_facts( $was ), plan_facts( m( $s, d( 8 ) ) ) );
}

// A changed day 1 is new plan for that group: a held group answered "Copper went in on this day" (12-03) on 12-06.
// Its days 12-04 and 12-05 were never shown with anything due (it was held: fed only), so nothing of them is listed.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 5, d( 3 ) );
$m = m( $s, d( 6 ) );
$r = answer( $s, d( 6 ), item_of( $m, 'copper_start' ), 'qt_on', array( 'date' => d( 3 ) ) );
check( 'held, answered on 12-06 "copper went in on 12-03": taken', isset( $r['message'] ), json_encode( $r ) );
$m = m( $s, d( 6 ) );
check( '…on 12-06 nothing of 12-04 or 12-05 is listed (QT start moved: day 1 is new)', array() === $m['held'] && 0 === $m['count'], json_encode( texts( $m ) ) );
$m = m( $s, d( 7 ) );
check( '…on 12-07 the copper test of 12-06 is (a day after the answer)', 1 === count( array_filter( $m['items'], static function ( $i ) {
	return 'copper_test' === $i['kind'] && d( 6 ) === $i['due'];
} ) ) && 0 === count( array_filter( $m['items'], static function ( $i ) {
	return strcmp( (string) $i['due'], d( 6 ) ) < 0;
} ) ), json_encode( texts( $m ) ) );

// day_one_changed() by itself: a bag, the same day retyped and a move never count; another day does; its undo too.
$s  = fresh();
$g  = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$ev = static function () use ( $s, $g ) {
	return $s->clock_events( array( $g ) );
};
$st = $s->stay( $g, d( 9 ), $settings );
check( 'day 1 never changed: ""', '' === Missed::day_one_changed( $st, $ev(), d( 9 ), 'UTC' ) );
$s->clock = d( 3 ) . ' 15:00:00';
$s->record_event( $g, array( 'type' => 'arrival', 'qty' => 1, 'to_tank_id' => tank_id( $s, 511 ), 'event_at' => Store::site_noon_utc( d( 3 ) ) ), d( 3 ), $settings );
move( $s, $g, 511, 512, d( 3 ) );
$s->record_event( $g, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . d( 1 ), 'event_at' => Store::site_noon_utc( d( 3 ) ) ), d( 3 ), $settings );
check( '…a bag, a move and the QT start retyped to the same day: still ""', '' === Missed::day_one_changed( $st, $ev(), d( 9 ), 'UTC' ) );
$s->clock = d( 5 ) . ' 15:00:00';
$s->record_event( $g, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . d( 2 ), 'event_at' => Store::site_noon_utc( d( 5 ) ) ), d( 5 ), $settings );
check( '…the QT start retyped to 12-02 on 12-05: 12-05', d( 5 ) === Missed::day_one_changed( $st, $ev(), d( 9 ), 'UTC' ) );
$s->clock = d( 7 ) . ' 15:00:00';
$last     = $ev();
$s->undo_event( $s->stay( $g, d( 7 ), $settings ), end( $last ), $base, d( 7 ), $settings );
check( '…and taken back on 12-07: 12-07 (day 1 is 12-01 again: changed once more)', d( 7 ) === Missed::day_one_changed( $st, $ev(), d( 9 ), 'UTC' ) );

fh_finish();
