<?php
/**
 * On the shelf (0.46.40) on the real paths: every way a copper reading, a
 * dose or a tick is written (the desk, the phone, voice, the Dose sheet,
 * a missed step answered "It was done") counts, and none of them changes.
 *
 * Nothing shows, is read or is written before the first count. Then: the
 * count under each path; the amount of a tick kept as the line showed it;
 * the panel, its presses and who may press; the one reminder line on the
 * desk, the Tools Today page and the phone; "N tests left" beside the
 * reading box; the queries; and — with everything counted and with nothing
 * counted — every screen's output about doses, ticks and missed steps the
 * same, byte for byte.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/shelf-screens-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';
require_once __DIR__ . '/shelf-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Shelf;
use FisHotel\Misc\Sections\Clean_Room\Shelf_Book;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;

$metro_item = Shelf::MED . 'metro';
$fluke_item = Shelf::MED . $fk;
$copper_med = Shelf::MED . 'copper';

/** The counted items as the screens read them: key => status row. */
function shelf_now( Shelf_Store $s, $today ) {
	global $settings, $protocols;
	$s->room( $today, $settings, $protocols );
	$out = array();
	foreach ( (array) Shelf_Book::status( $s, $today, $settings ) as $row ) {
		$out[ $row['key'] ] = $row;
	}
	return $out;
}
function left( Shelf_Store $s, $today, $item = 'copper_test' ) {
	return shelf_now( $s, $today )[ $item ]['left'] ?? null;
}
/** A room with things counted (at 08:00, before the day's work). */
function counted_room( $day, array $counts, array $how = array() ) {
	delete_option( Shelf_Book::OPTION );
	$s        = shelf_room( $day, $how );
	$s->clock = d( $day ) . ' 14:00:00';
	foreach ( $counts as $item => $qty ) {
		$res = press_shelf( $s, d( $day ), 'count', $item, array( 'qty' => (string) $qty, 'unit' => 'copper_test' === $item ? '' : ( Shelf::MED . 'copper' === $item || Shelf::MED . 'dropaway' === $item ? 'ml' : 'g' ) ) );
		if ( empty( $res['ok'] ) ) {
			throw new RuntimeException( $res['message'] );
		}
	}
	$s->clock = d( $day ) . ' 15:00:00';
	return $s;
}
function phone_act( Shelf_Store $s, $today, $act, $number, array $raw, $source = 'qr' ) {
	global $settings;
	return Front_Desk::perform( $act, array( 'store' => $s, 'settings' => $settings, 'today' => $today, 'tank' => $s->tank_by_number( $number ), 'base' => array( 'actor_id' => 8, 'source' => $source ) ), $raw );
}
function at( Shelf_Store $s, $clock ) {
	$s->clock = substr( $s->clock, 0, 11 ) . $clock;
}
/** A page without the panel, the reminder line and the "N tests left" (what the shelf adds; plain string cuts). */
function without_shelf( $html ) {
	foreach ( array( array( '<section id="fh-shelf"', '</section>' ), array( '<p class="fh-cr-shelf-line">', '</p>' ) ) as $cut ) {
		$at = strpos( $html, $cut[0] );
		if ( false !== $at ) {
			$to   = strpos( $html, $cut[1], $at ) + strlen( $cut[1] );
			$html = substr( $html, 0, $at ) . substr( $html, $to );
		}
	}
	while ( false !== ( $at = strpos( $html, '<span class="fh-cr-tests-left' ) ) ) {
		$html = substr( $html, 0, $at ) . substr( $html, strpos( $html, '</span>', $at ) + 7 );
	}
	return (string) preg_replace( '/\s+/', ' ', $html );
}

/* ------------------------------------------------------------------ */
echo "1. Before the first count\n";

delete_option( Shelf_Book::OPTION );
$s        = shelf_room( 6 );
$s->reads = array();
$xp       = shelf_dom( shelf_page( $s, d( 6 ) ) );
check( 'the desk: one quiet line at the foot with a box, and the medications to choose from', 0 === strpos( shelf_words( $xp->query( '//section[@id="fh-shelf"]' )->item( 0 ) ), 'On the shelf Copper tests on the shelf: not counted yet. Save Count another medication' ), substr( shelf_words( $xp->query( '//section[@id="fh-shelf"]' )->item( 0 ) ), 0, 120 ) );
check( '…it is the last block; no reminder, nothing beside the reading box, nothing red', 0 === $xp->query( '//*[contains(@class,"fh-cr-shelf-line") or contains(@class,"fh-cr-tests-left")]' )->length && 0 === $xp->query( '//section[@id="fh-shelf"]/following-sibling::section' )->length && 1 === $xp->query( '//section[@id="fh-shelf" and contains(@class,"is-quiet")]' )->length );
check( '…not one query for it', ! isset( $s->reads['shelf_rows'] ) );
$screen = Front_Desk::screen_from( $s, 521, $settings, d( 6 ) );
check( 'the phone: no key at all', ! array_key_exists( 'shelf', $screen ) );
phone_act( $s, d( 6 ), 'copper', 521, array( 'value' => '2.4' ) );
press_done( $s, d( 6 ), 'b5', shelf_line( $s, d( 6 ), 'b5', 'Metronidazole' ) );
check( 'readings and ticks write nothing of it', false === get_option( Shelf_Book::OPTION, false ) );
$res = press_shelf( $s, d( 6 ), 'count', 'copper_test', array( 'qty' => '20' ) );
check( 'the first count: 20', ! empty( $res['ok'] ) && 'Counted: 20 copper tests on the shelf.' === $res['message'] && 20.0 === left( $s, d( 6 ) ), json_encode( $res ) );
press_shelf( $s, d( 6 ), 'count', $metro_item, array( 'qty' => '43.2', 'unit' => 'g' ) );
check( '…today\'s reading and tick, from before it, are not taken off', 20.0 === left( $s, d( 6 ) ) && 43200.0 === left( $s, d( 6 ), $metro_item ) );

echo "2. Every path a copper reading takes\n";

$s = counted_room( 6, array( 'copper_test' => 20 ) );
at( $s, '15:00:00' );
shelf_post( $s, d( 6 ), array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => '5', 'value' => '2.4' ) );
check_same( 'the desk\'s Log reading: 19', 19.0, left( $s, d( 6 ) ) );
at( $s, '15:09:00' );
phone_act( $s, d( 6 ), 'copper', 512, array( 'value' => '2.4' ) );
check_same( 'the same number again on the phone, another tank of the building, 9 minutes later: still 19', 19.0, left( $s, d( 6 ) ) );
at( $s, '16:00:00' );
phone_act( $s, d( 6 ), 'copper', 512, array( 'value' => '2.4' ) );
check_same( 'the phone\'s Copper screen an hour later: 18', 18.0, left( $s, d( 6 ) ) );
phone_act( $s, d( 6 ), 'copper', 611, array( 'value' => '2.3' ), 'voice' );
check_same( 'by voice, the other building: 17', 17.0, left( $s, d( 6 ) ) );
at( $s, '17:00:00' );
phone_act( $s, d( 6 ), 'dose', 521, array( 'medication' => 'copper', 'amount' => '10', 'unit' => 'ml', 'whole' => 1, 'calc' => 1, 'now' => '2.2', 'target' => '2.4', 'seen' => '' ) );
check_same( 'the Dose sheet with a new "Now": the reading is one test, the dose is none: 16', 16.0, left( $s, d( 6 ) ) );
phone_act( $s, d( 6 ), 'dose', 511, array( 'medication' => 'copper', 'amount' => '5', 'unit' => 'ml', 'whole' => 1, 'calc' => 1, 'now' => '2.2', 'target' => '2.4', 'seen' => $s->clock ) );
check_same( '…a dose from another tank with that same reading: no second test (R9)', 16.0, left( $s, d( 6 ) ) );
$s->log_building( 5, array( 'kind' => 'copper', 'value' => 2.4, 'source' => 'import' ) );
check_same( 'an imported row: 16', 16.0, left( $s, d( 6 ) ) );

// Over midnight: 2.4 at 23:58, counted at 00:01, the same 2.4 pressed again at 00:04 — the packet was gone when he counted.
$night = static function ( $first, $again ) use ( $settings ) {
	delete_option( Shelf_Book::OPTION );
	$s        = shelf_room( 6 );
	$s->clock = d( 7 ) . ' ' . $first;
	phone_act( $s, d( 6 ), 'copper', 521, array( 'value' => '2.4' ) );
	$s->clock = d( 7 ) . ' 06:01:00';
	press_shelf( $s, d( 7 ), 'count', 'copper_test', array( 'qty' => '20' ) );
	$s->clock = d( 7 ) . ' ' . $again;
	phone_act( $s, d( 7 ), 'copper', 521, array( 'value' => '2.4' ) );
	return left( $s, d( 7 ) );
};
check_same( 'the same test typed again over midnight, a count in between: still 20', 20.0, $night( '05:58:00', '06:04:00' ) );
check_same( '…at the ten minutes exactly (23:54:30 and 00:04:30)', 20.0, $night( '05:54:30', '06:04:30' ) );
check_same( '…more than ten minutes apart: another test', 19.0, $night( '05:53:00', '06:04:00' ) );

// Day 6's reading missed; on day 7 it is answered "It was done". Counted on day 5 / on day 7.
$late = static function ( $count_day ) use ( $settings, $protocols ) {
	delete_option( Shelf_Book::OPTION );
	$s        = shelf_room( 6 );
	$s->clock = d( 5 ) . ' 20:00:00';
	if ( 5 === $count_day ) {
		press_shelf( $s, d( 5 ), 'count', 'copper_test', array( 'qty' => '20' ) );
	}
	$s->clock = d( 6 ) . ' 15:00:00';
	metro( $s, 5, d( 6 ) );
	$s->clock = d( 7 ) . ' 14:00:00';
	if ( 7 === $count_day ) {
		press_shelf( $s, d( 7 ), 'count', 'copper_test', array( 'qty' => '20' ) );
	}
	$item = item_of( m( $s, d( 7 ) ), 'copper_test' );
	return array( $s, $item );
};
list( $s, $item ) = $late( 5 );
$res = $item ? answer( $s, d( 7 ), $item, 'done', array( 'value' => '2.4' ) ) : array();
check( 'a missed test answered "It was done" for day 6, counted on day 5: one test', ! empty( $res['log_ids'] ) && 19.0 === left( $s, d( 7 ) ), json_encode( array( $res, left( $s, d( 7 ) ) ) ) );
list( $s, $item ) = $late( 7 );
answer( $s, d( 7 ), $item, 'done', array( 'value' => '2.4' ) );
check_same( '…counted on day 7: that packet was gone when he counted, still 20', 20.0, left( $s, d( 7 ) ) );
list( $s, $item ) = $late( 5 );
$res = answer( $s, d( 7 ), $item, 'skip', array( 'reason' => 'no tests here' ) );
check( '…answered "Not done": none', ! empty( $res['log_ids'] ) && 20.0 === left( $s, d( 7 ) ), json_encode( $res ) );

echo "3. Every path a dose takes\n";

$s    = counted_room( 4, array( $metro_item => 43.2 ) );
$line = shelf_line( $s, d( 4 ), 'b5', 'Metronidazole' );
press_done( $s, d( 4 ), 'b5', $line );
check( 'Done on the desk, 205 gallons: 43.2 − 5.1 = 38.1 g', 38100.0 === left( $s, d( 4 ), $metro_item ) );
$row = end( $s->logs );
check( '…the row in the log is the plain tick it always was; the amount is in the shelf\'s own option by its id', null === $row['value'] && 'metronidazole' === $row['note'] && array( $row['id'] => array( 'metro' => array( 5.1, 'g' ) ) ) === Shelf_Book::option()['ticks'] );
$s->buildings[5]['system_gallons'] = 100;
check( '…the gallons changed afterwards: still 5.1 g', 38100.0 === left( $s, d( 4 ), $metro_item ) );
$s->buildings[5]['system_gallons'] = 205;
phone_act( $s, d( 4 ), 'dose', 521, array( 'medication' => 'metro', 'amount' => '7', 'unit' => 'g', 'whole' => 1, 'calc' => 1, 'rate' => '25', 'seen' => $s->clock ) );
check( '…then the real amount on the phone\'s Dose sheet: one dose, 7 g', 36200.0 === left( $s, d( 4 ), $metro_item ) );
unset( $s->logs[ max( array_keys( $s->logs ) ) ] );
check( '…that row taken out of the log: the tick\'s 5.1 g again', 38100.0 === left( $s, d( 4 ), $metro_item ) );
unset( $s->logs[ $row['id'] ] );
check( '…the tick taken out too: everything is back', 43200.0 === left( $s, d( 4 ), $metro_item ) );

// A page drawn before the gallons were changed: the owner put in what the line in front of him said.
$s    = counted_room( 4, array( $metro_item => 43.2 ) );
$line = shelf_line( $s, d( 4 ), 'b5', 'Metronidazole' );
$s->buildings[5]['system_gallons'] = 100;
check( 'Done pressed on a page that still showed 5.1 g (it would be 2.5 g now): 5.1 g', '2.5' === shelf_line( $s, d( 4 ), 'b5', 'Metronidazole' )['amounts'][0]['amount'] && ! empty( press_done( $s, d( 4 ), 'b5', $line )['ok'] ) && 38100.0 === left( $s, d( 4 ), $metro_item ), json_encode( Shelf_Book::option()['ticks'] ) );
$s->buildings[5]['system_gallons'] = 205;

$s = counted_room( 4, array( $metro_item => 43.2 ) );
$base_phone = array( 'store' => $s, 'settings' => $settings, 'today' => d( 4 ), 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) );
Temp_Tanks::perform( 'todo_tick', $base_phone, array( 'scope' => 'system', 'building' => '5', 'key' => 'metronidazole', 'kind' => 'dose', 'label' => 'Metronidazole' ) );
check( 'the phone\'s day list (it posts no amount): the same 5.1 g', 38100.0 === left( $s, d( 4 ), $metro_item ) );
phone_act( $s, d( 4 ), 'tick', 521, array( 'key' => 'metronidazole #1', 'kind' => 'dose', 'label' => 'Metronidazole' ) );
check( '…and on the tank\'s own screen as well: one dose', 38100.0 === left( $s, d( 4 ), $metro_item ) );
$s = counted_room( 4, array( $metro_item => 43.2 ) );
phone_act( $s, d( 4 ), 'tick', 521, array( 'key' => 'metronidazole #1', 'kind' => 'dose', 'label' => 'Metronidazole' ) );
check( 'the tank\'s own screen alone: the building\'s 5.1 g', 38100.0 === left( $s, d( 4 ), $metro_item ) );
$s = counted_room( 4, array( $metro_item => 43.2 ) );
press_dose( $s, d( 4 ), 'b5', $line, array( 'metro' => '7' ) );
check( 'the desk\'s Log dose with 7 g: 36.2 g', 36200.0 === left( $s, d( 4 ), $metro_item ) );
$s = counted_room( 4, array( $metro_item => 43.2 ) );
shelf_post( $s, d( 4 ), array( 'act' => 'todo_tick', 'scope' => 'system', 'building' => '5', 'tick_tank' => '0', 'key' => 'metronidazole', 'kind' => 'dose', 'label' => 'Metronidazole', 'shown' => array( 'metro' => 'lots' ) ) );
check( 'a post whose amount is no amount: worked out here', 38100.0 === left( $s, d( 4 ), $metro_item ) );

// Two waters of different gallons, and a temporary tank.
$s = counted_room( 4, array( $metro_item => 43.2, Shelf::MED . 'dropaway' => 10 ) );
group( $s, 611, 'Test Goby', 2, d( 1 ) );
$s->clock = d( 1 ) . ' 18:00:00';
cu_dose( $s, 6, d( 1 ) );
$s->clock = d( 4 ) . ' 15:00:00';
shelf_temp( $s, 'Drops', 500, d( 3 ) );
foreach ( array( 'b5' => 'Metronidazole', 'b6' => 'Metronidazole', 's1' => 'Dropaway' ) as $water => $label ) {
	$one = shelf_line( $s, d( 4 ), $water, $label );
	if ( $one ) {
		press_done( $s, d( 4 ), $water, $one );
	}
}
check( 'two buildings (5.1 and 2.5 g) and a temporary tank (0.5 ml), each its own dose', 35600.0 === left( $s, d( 4 ), $metro_item ) && 9.5 === left( $s, d( 4 ), Shelf::MED . 'dropaway' ), json_encode( array( left( $s, d( 4 ), $metro_item ), left( $s, d( 4 ), Shelf::MED . 'dropaway' ) ) ) );

// A line of three, ticked.
$s = counted_room( 3, array( $metro_item => 10, Shelf::MED . 'testaway' => 10 ) );
shelf_temp( $s, 'Three', 10, d( 3 ) );
press_done( $s, d( 3 ), 's1', shelf_line( $s, d( 3 ), 's1', 'Metronidazole + Testaway + Kanamycin' ) );
check( 'a line of three ticked: each at its own amount (0.25 and 0.1 g)', 9750.0 === left( $s, d( 3 ), $metro_item ) && 9.9 === left( $s, d( 3 ), Shelf::MED . 'testaway' ) );
$s = counted_room( 3, array( $metro_item => 10 ) );
shelf_temp( $s, 'Three', 0, d( 3 ) );
press_done( $s, d( 3 ), 's1', shelf_line( $s, d( 3 ), 's1', 'Metronidazole + Testaway + Kanamycin' ) );
$xp = shelf_dom( shelf_page( $s, d( 3 ) ) );
check( 'a tank whose gallons are not known: nothing guessed, the panel says "1 dose with no amount — take it off by hand."', 10000.0 === left( $s, d( 3 ), $metro_item ) && false !== strpos( shelf_words( $xp->query( '//section[@id="fh-shelf"]' )->item( 0 ) ), '1 dose with no amount — take it off by hand.' ) );

// One medication of that line counted again: the ticked amount of the other one is not touched.
$s = counted_room( 3, array( $metro_item => 10, Shelf::MED . 'testaway' => 10 ) );
shelf_temp( $s, 'Three', 10, d( 3 ) );
press_done( $s, d( 3 ), 's1', shelf_line( $s, d( 3 ), 's1', 'Metronidazole + Testaway + Kanamycin' ) );
press_shelf( $s, d( 3 ), 'count', $metro_item, array( 'qty' => '9', 'unit' => 'g' ) );
$row = shelf_now( $s, d( 3 ) );
check( '…one of them counted again: 9 g; the other keeps its ticked 0.1 g, with no note', 9000.0 === $row[ $metro_item ]['left'] && 9.9 === $row[ Shelf::MED . 'testaway' ]['left'] && 0 === $row[ Shelf::MED . 'testaway' ]['unknown'], json_encode( array( $row[ $metro_item ]['left'], $row[ Shelf::MED . 'testaway' ]['left'], $row[ Shelf::MED . 'testaway' ]['unknown'] ) ) );

// "25 % water change, then the combo" (Trifecta, days 3 to 15): the medications go in again, and no step says how much.
$again = '25 % water change, then the combo';
$combo = static function ( $day, $template = 'Trifecta', array $counts = array() ) use ( $metro_item ) {
	$s = counted_room( 4, $counts + array( $metro_item => 40 ) );
	shelf_temp( $s, $template, 30, d( 5 - $day ) );
	return $s;
};
$said = static function ( Shelf_Store $s, $item ) {
	$node = shelf_dom( shelf_page( $s, d( 4 ) ) )->query( '//div[@data-item="' . $item . '"]' )->item( 0 );
	return $node ? shelf_words( $node ) : '';
};
$s = $combo( 1 );
press_done( $s, d( 4 ), 's1', shelf_line( $s, d( 4 ), 's1', 'Metronidazole + Kanamycin + Furan-2' ) );
check( 'Trifecta day 1, 30 gallons, ticked: 0.75 g', 39250.0 === left( $s, d( 4 ), $metro_item ) );
$ways = array(
	'the desk'                => static function ( $s ) use ( $again ) { press_done( $s, d( 4 ), 's1', shelf_line( $s, d( 4 ), 's1', $again ) ); },
	'the phone\'s day list'   => static function ( $s ) use ( $again, $settings ) { Temp_Tanks::perform( 'todo_tick', array( 'store' => $s, 'settings' => $settings, 'today' => d( 4 ), 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'scope' => 'tank', 'tick_tank' => '901', 'key' => strtolower( $again ) . ' #0', 'kind' => 'water_change', 'label' => $again ) ); },
	'the tank\'s own screen' => static function ( $s ) use ( $again ) { phone_act( $s, d( 4 ), 'tick', 901, array( 'key' => strtolower( $again ) . ' #0', 'kind' => 'water_change', 'label' => $again ) ); },
);
foreach ( $ways as $where => $tick ) {
	$s = $combo( 3, 'Trifecta', array( Shelf::MED . 'testaway' => 5 ) );
	check( "…day 3: the line is there ($where)", null !== shelf_line( $s, d( 4 ), 's1', $again ) );
	$tick( $s );
	$row = shelf_now( $s, d( 4 ) );
	check( "…ticked on $where: nothing guessed, 1 dose with no amount — and only for a medication of the combo", 'water_change' === end( $s->logs )['kind'] && 40000.0 === $row[ $metro_item ]['left'] && 1 === $row[ $metro_item ]['unknown'] && 0 === $row[ Shelf::MED . 'testaway' ]['unknown'], json_encode( array( end( $s->logs ), $row[ $metro_item ]['unknown'] ) ) );
}
$words = $said( $s, $metro_item );
check( '…the panel says so, and the list which', false !== strpos( $words, '1 dose with no amount — take it off by hand.' ) && false !== strpos( $words, 'TEMP 1 · 901 · ticked Done, no amount known: not counted' ) && false === strpos( $words, 'None yet.' ), $words );
$tick_row = end( $s->logs );
$tick( $s );
check( '…ticked twice: one dose', 1 === shelf_now( $s, d( 4 ) )[ $metro_item ]['unknown'] );
phone_act( $s, d( 4 ), 'dose', 901, array( 'medication' => 'metro', 'amount' => '0.75', 'unit' => 'g', 'whole' => 0, 'seen' => '' ) );
$row = shelf_now( $s, d( 4 ) )[ $metro_item ];
check( '…its amount logged on the Dose sheet: 0.75 g, and nothing left to take off by hand', 39250.0 === $row['left'] && 0 === $row['unknown'], json_encode( $row['uses'] ) );
foreach ( $s->logs as $id => $one ) {
	if ( $id >= $tick_row['id'] ) {
		unset( $s->logs[ $id ] );
	}
}
$row = shelf_now( $s, d( 4 ) )[ $metro_item ];
check( '…the rows taken out of the log: as before', 40000.0 === $row['left'] && 0 === $row['unknown'] );
$tick( $s );
press_shelf( $s, d( 4 ), 'count', $metro_item, array( 'qty' => '39', 'unit' => 'g' ) );
$row = shelf_now( $s, d( 4 ) )[ $metro_item ];
check( 'counted again after it: the note is gone', 39000.0 === $row['left'] && 0 === $row['unknown'], json_encode( $row['uses'] ) );

phone_act( $s, d( 4 ), 'dose', 901, array( 'medication' => 'metro', 'amount' => '0.8', 'unit' => 'g', 'whole' => 0, 'seen' => '' ) );
check( '…its amount logged after that count: it was gone when he counted, still 39 g', 39000.0 === left( $s, d( 4 ), $metro_item ), json_encode( shelf_now( $s, d( 4 ) )[ $metro_item ]['uses'] ) );
phone_act( $s, d( 4 ), 'dose', 901, array( 'medication' => 'metro', 'amount' => '0.5', 'unit' => 'g', 'whole' => 0, 'seen' => $s->clock ) );
check( '…a second dose logged is a dose', 38500.0 === left( $s, d( 4 ), $metro_item ) );
foreach ( $ways as $where => $press ) {
	$s = $combo( 3 );
	$press( $s );
	press_shelf( $s, d( 4 ), 'count', $metro_item, array( 'qty' => '39', 'unit' => 'g' ) );
	$tick( $s );
	$row = shelf_now( $s, d( 4 ) )[ $metro_item ];
	check( "ticked on $where, counted, ticked again: a dose from before the count, no note", 39000.0 === $row['left'] && 0 === $row['unknown'], json_encode( $row['uses'] ) );
}
delete_option( Shelf_Book::OPTION ); // Ticked before anything was counted at all: nothing is kept then.
$tick( $s );
press_shelf( $s, d( 4 ), 'count', $metro_item, array( 'qty' => '39', 'unit' => 'g' ) );
phone_act( $s, d( 4 ), 'dose', 901, array( 'medication' => 'metro', 'amount' => '0.8', 'unit' => 'g', 'whole' => 0, 'seen' => '' ) );
check( 'the very first count after such a tick: the same, still 39 g', 39000.0 === left( $s, d( 4 ), $metro_item ) );
$s->buildings[6]['schedule'] = 'Trifecta';
press_shelf( $s, d( 4 ), 'count', Shelf::MED . 'testaway', array( 'qty' => '5', 'unit' => 'g' ) );
$s->log_building( 6, array( 'kind' => 'water_change', 'value' => null, 'note' => strtolower( $again ) ) );
press_shelf( $s, d( 4 ), 'count', $metro_item, array( 'qty' => '39', 'unit' => 'g' ) );
phone_act( $s, d( 4 ), 'dose', 611, array( 'medication' => 'metro', 'amount' => '2.5', 'unit' => 'g', 'whole' => 1, 'seen' => '' ) );
check( '…ticked on a Spa building: the same; and never a medication that is not of the combo', 39000.0 === left( $s, d( 4 ), $metro_item ) && 0 === shelf_now( $s, d( 4 ) )[ Shelf::MED . 'testaway' ]['unknown'] );
unset( $s->buildings[6]['schedule'] );
$s->clock = d( 5 ) . ' 14:00:00';
press_shelf( $s, d( 5 ), 'count', $metro_item, array( 'qty' => '38', 'unit' => 'g' ) );
check( 'the next day\'s count keeps nothing of the days before', array() === Shelf_Book::option()['ticks'], json_encode( Shelf_Book::option()['ticks'] ) );

// In the evening at the shop it is the next day in UTC already: the day of a count is the shop's day.
$s        = $combo( 3 );
$s->clock = d( 5 ) . ' 01:00:00'; // 7 PM in Chicago, still day 4.
$tick( $s );
$s->clock = d( 5 ) . ' 02:00:00'; // 8 PM.
press_shelf( $s, d( 4 ), 'count', $metro_item, array( 'qty' => '39', 'unit' => 'g' ) );
$s->clock = d( 5 ) . ' 02:10:00';
phone_act( $s, d( 4 ), 'dose', 901, array( 'medication' => 'metro', 'amount' => '0.8', 'unit' => 'g', 'whole' => 0, 'seen' => '' ) );
$row = shelf_now( $s, d( 4 ) )[ $metro_item ];
check( 'ticked at 7 PM, counted at 8 PM, then its amount logged: gone when he counted, still 39 g', 39000.0 === $row['left'] && 0 === $row['unknown'], json_encode( $row['uses'] ) );

// A slot closed and set up again on the same day: the combo of the earlier setup (Trifecta) is not the new schedule's combo.
$s = $combo( 3, 'Trifecta', array( Shelf::MED . 'testaway' => 5 ) );
$tick( $s );
$old = (int) end( $s->logs )['id'];
$s->close_setup( 1 );
$s->clock = d( 4 ) . ' 17:00:00';
shelf_temp( $s, 'Apart', 30, d( 3 ) );
press_done( $s, d( 4 ), 's2', array( 'building_id' => 0, 'tank' => 901, 'key' => 'the combo again', 'label' => 'The combo again', 'kind' => 'other' ) );
$new = (int) end( $s->logs )['id'];
press_shelf( $s, d( 4 ), 'count', Shelf::MED . 'testaway', array( 'qty' => '4', 'unit' => 'g' ) );
check( 'counted after both: the new setup\'s combo is remembered, the earlier one\'s is not read with the new schedule', 1 === $s->logs[ $old ]['setup_id'] && 2 === $s->logs[ $new ]['setup_id'] && ! isset( Shelf_Book::option()['ticks'][ $old ]['testaway'] ) && isset( Shelf_Book::option()['ticks'][ $new ]['testaway'] ), json_encode( Shelf_Book::option()['ticks'] ) );

// Such a dose taken off by hand ("Used some, not logged"): the panel no longer asks for it.
$used = static function ( Shelf_Store $s, $today, $grams, array $more = array() ) use ( $metro_item ) {
	return press_shelf( $s, $today, 'used', $metro_item, $more + array( 'qty' => $grams, 'unit' => 'g' ) );
};
$noted = static function ( Shelf_Store $s, $today ) use ( $metro_item ) {
	$input = shelf_dom( shelf_page( $s, $today ) )->query( '//div[@data-item="' . $metro_item . '"]//form[@data-verb="used"]//input[@name="noted"]' )->item( 0 );
	return $input ? $input->getAttribute( 'value' ) : null;
};
$s = $combo( 3 );
$tick( $s );
$res = $used( $s, d( 4 ), '0.75' );
$row = shelf_now( $s, d( 4 ) )[ $metro_item ];
check( 'its 0.75 g taken off by hand: 39.25 g, and no dose is left to take off', 39250.0 === $row['left'] && 0 === $row['unknown'] && false === strpos( $said( $s, $metro_item ), 'no amount —' ), $said( $s, $metro_item ) );
check_same( '…the answer says so, and not to log it as well', 'Taken off: 0.75 g of Metronidazole. You now have 39.25 g. That settles the dose with no amount: do not log it as well.', $res['message'] );
check( '…the list says what became of it', false !== strpos( $said( $s, $metro_item ), 'TEMP 1 · 901 · ticked Done, no amount known: taken off by hand' ), $said( $s, $metro_item ) );
$tick( $s );
check( '…the same line ticked again: still that dose, no new note', 0 === shelf_now( $s, d( 4 ) )[ $metro_item ]['unknown'] );
$s->clock = d( 6 ) . ' 15:00:00';
press_done( $s, d( 6 ), 's1', shelf_line( $s, d( 6 ), 's1', $again ) );
$row = shelf_now( $s, d( 6 ) )[ $metro_item ];
check( 'the next one, two days later: 1 dose with no amount, not 2', 39250.0 === $row['left'] && 1 === $row['unknown'], json_encode( $row['uses'] ) );
$page     = $noted( $s, d( 6 ) );
$s->clock = d( 8 ) . ' 15:00:00';
press_done( $s, d( 8 ), 's1', shelf_line( $s, d( 8 ), 's1', $again ) );
check( '…and one more: 2', 2 === shelf_now( $s, d( 8 ) )[ $metro_item ]['unknown'] );
$res = $used( $s, d( 8 ), '0.75', array( 'noted' => $page ) );
$row = shelf_now( $s, d( 8 ) )[ $metro_item ];
check( 'pressed on a page from before the last one was ticked: that page named one, so one is still to take off', ! empty( $res['ok'] ) && 38500.0 === $row['left'] && 1 === $row['unknown'], json_encode( array( $page, $res ) ) );
$s->clock = d( 10 ) . ' 15:00:00';
press_done( $s, d( 10 ), 's1', shelf_line( $s, d( 10 ), 's1', $again ) );
$res = $used( $s, d( 10 ), '1.5', array( 'noted' => $noted( $s, d( 10 ) ) ) );
$row = shelf_now( $s, d( 10 ) )[ $metro_item ];
check( 'two at once: both, and the answer says what to do when it was only one', 37000.0 === $row['left'] && 0 === $row['unknown'] && false !== strpos( $res['message'], 'That settles the 2 doses with no amount: if it was for one of them only, take the rest off too. Do not log them as well.' ), $res['message'] );
$res = $used( $s, d( 10 ), '1', array( 'noted' => $noted( $s, d( 10 ) ) ) );
check_same( 'with no such dose on the panel the answer is as before', 'Taken off: 1 g of Metronidazole. You now have 36 g.', $res['message'] );
$s->clock = d( 12 ) . ' 15:00:00';
press_done( $s, d( 12 ), 's1', shelf_line( $s, d( 12 ), 's1', $again ) );
check( '…and it settles nothing that comes later', 1 === shelf_now( $s, d( 12 ) )[ $metro_item ]['unknown'] );
$res = $used( $s, d( 12 ), '500' );
check( 'a press that is refused settles nothing', empty( $res['ok'] ) && 1 === shelf_now( $s, d( 12 ) )[ $metro_item ]['unknown'], $res['message'] );
$s = $combo( 2, 'Apart', array( Shelf::MED . 'testaway' => 5, $copper_med => 100 ) );
press_done( $s, d( 4 ), 's1', array( 'building_id' => 0, 'tank' => 901, 'key' => 'the combo again', 'label' => 'The combo again', 'kind' => 'other' ) );
$row = shelf_now( $s, d( 4 ) );
check( 'a schedule of single doses and "The combo again": each of its medications, never the copper product', 1 === $row[ $metro_item ]['unknown'] && 1 === $row[ Shelf::MED . 'testaway' ]['unknown'] && 0 === $row[ $copper_med ]['unknown'] );
press_shelf( $s, d( 4 ), 'count', Shelf::MED . 'testaway', array( 'qty' => '4', 'unit' => 'g' ) );
phone_act( $s, d( 4 ), 'dose', 901, array( 'medication' => 'testaway', 'amount' => '0.3', 'unit' => 'g', 'whole' => 0, 'seen' => '' ) );
check( '…one of them counted, then its amount logged: by the tank\'s own schedule that dose was from before the count', 4.0 === left( $s, d( 4 ), Shelf::MED . 'testaway' ) );
$s = $combo( 3, 'Apart', array( Shelf::MED . 'testaway' => 5 ) );
foreach ( array( '10 % water change, then Metronidazole', '50 % water change' ) as $label ) {
	press_done( $s, d( 4 ), 's1', array( 'building_id' => 0, 'tank' => 901, 'key' => strtolower( $label ), 'label' => $label, 'kind' => 'water_change' ) );
}
$row = shelf_now( $s, d( 4 ) );
check( 'a water change that names the medication it is followed by: that one; a plain water change: none', 1 === $row[ $metro_item ]['unknown'] && 0 === $row[ Shelf::MED . 'testaway' ]['unknown'] );

// Missed on a Spa building and answered the next day "It was done": what it stood for is known to the shelf too.
$missed_day = static function ( $template, $start, $label ) use ( $metro_item, $settings, $protocols ) {
	delete_option( Shelf_Book::OPTION );
	fresh();
	$s                            = new Shelf_Store();
	$s->clock                     = '2026-11-20 18:00:00';
	$s->buildings[5]['schedule']  = $template;
	group( $s, 521, 'Test Goby', 2, d( $start ) );
	$s->clock = d( 3 ) . ' 14:00:00';
	foreach ( array( $metro_item => '40', Shelf::MED . 'testaway' => '5' ) as $item => $qty ) {
		press_shelf( $s, d( 3 ), 'count', $item, array( 'qty' => $qty, 'unit' => 'g' ) );
	}
	foreach ( m( $s, d( 5 ) )['items'] as $item ) {
		if ( $label === ( $item['step'] ?? '' ) && d( 4 ) === $item['due'] ) {
			$res = answer( $s, d( 5 ), $item, 'done' );
			return array( shelf_now( $s, d( 5 ) ), $res, end( $s->logs ) );
		}
	}
	return array( null, m( $s, d( 5 ) )['items'], null );
};
list( $row, $res, $log ) = $missed_day( 'Three', 4, 'Metronidazole + Testaway + Kanamycin' );
check( 'a missed line of several medications answered "It was done": each at its own amount for 205 gallons (5.1 and 2.1 g)', null !== $row && 34900.0 === $row[ $metro_item ]['left'] && 2.9 === $row[ Shelf::MED . 'testaway' ]['left'] && 0 === $row[ $metro_item ]['unknown'], json_encode( array( $res, $log ) ) );
list( $row, $res, $log ) = $missed_day( 'Trifecta', 2, $again );
check( 'a missed "…, then the combo" answered so: 1 dose with no amount', null !== $row && 40000.0 === $row[ $metro_item ]['left'] && 1 === $row[ $metro_item ]['unknown'] && 0 === $row[ Shelf::MED . 'testaway' ]['unknown'], json_encode( array( $res, $log ) ) );

// The copper product itself, dosed to a level.
$s = counted_room( 2, array( $copper_med => 500 ), array( 'tank' => 521 ) );
phone_act( $s, d( 2 ), 'dose', 521, array( 'medication' => 'copper', 'amount' => '34', 'unit' => 'ml', 'whole' => 1, 'seen' => '' ) );
$c = shelf_now( $s, d( 2 ) )[ $copper_med ];
check( 'the copper product can be counted: 34 ml logged, 466 left; its need is not told', 466.0 === $c['left'] && null === $c['need'] );

// Its line ticked Done counts as what the line said (on the day Clean_Room::today() gives here: that line reads today's reading).
$now  = Clean_Room::today();
$real = static function ( $value ) use ( $now, $settings, $copper_med ) {
	delete_option( Shelf_Book::OPTION );
	fresh();
	$s        = new Shelf_Store();
	$s->clock = $now . ' 15:00:00';
	group( $s, 521, 'Test Goby', 2, \FisHotel\Misc\Sections\Clean_Room\Replay::add_days( $now, -1 ) );
	press_shelf( $s, $now, 'count', $copper_med, array( 'qty' => '500', 'unit' => 'ml' ) );
	if ( null !== $value ) {
		$s->log_building( 5, array( 'kind' => 'copper', 'value' => $value ) );
	}
	shelf_post( $s, $now, array( 'act' => 'todo_tick', 'scope' => 'system', 'building' => '5', 'tick_tank' => '0', 'key' => 'copper power to 2.0', 'kind' => 'dose', 'label' => 'Copper Power to 2.0' ) );
	return shelf_now( $s, $now )[ $copper_med ];
};
$c = $real( 1.76 );
check( '…ticked Done at "now 1.76 → 2.00: add 34 ml for 205 gal": 34 ml', 466.0 === $c['left'] && 0 === $c['unknown'], json_encode( array( $c['left'], $c['uses'] ) ) );
$c = $real( 2.1 );
check( '…at "nothing to add": nothing', 500.0 === $c['left'] && 0 === $c['unknown'] );
$c = $real( null );
check( '…with no reading today: not guessed, "1 dose with no amount"', 500.0 === $c['left'] && 1 === $c['unknown'] );

// A missed dose answered "It was done", with its amount.
delete_option( Shelf_Book::OPTION );
$s        = shelf_room( 6 );
$s->clock = d( 5 ) . ' 20:00:00';
press_shelf( $s, d( 5 ), 'count', $metro_item, array( 'qty' => '43.2', 'unit' => 'g' ) );
$s->clock = d( 7 ) . ' 14:00:00';
$run      = item_of( m( $s, d( 7 ) ), 'run' );
$res      = $run ? answer( $s, d( 7 ), $run, 'done', array( 'amount' => '6', 'unit' => 'g' ) ) : array();
check( 'a missed dose answered "It was done" with 6 g: 37.2 g', ! empty( $res['log_ids'] ) && 37200.0 === left( $s, d( 7 ), $metro_item ), json_encode( $res ) );

echo "4. The panel\n";

$s    = counted_room( 6, array( 'copper_test' => 23, $metro_item => 43.2 ) );
$html = shelf_page( $s, d( 6 ) );
$xp   = shelf_dom( $html );
$row  = static function ( $xp, $item ) {
	$node = $xp->query( '//section[@id="fh-shelf"]//div[@data-item="' . $item . '"]' )->item( 0 );
	return $node ? shelf_words( $node ) : '';
};
check( 'one row per counted thing, the tests first', 0 === strpos( $row( $xp, 'copper_test' ), 'Copper tests: 23 left' ) && 0 === strpos( $row( $xp, $metro_item ), 'Metronidazole: 43.2 g left' ) && 2 === $xp->query( '//section[@id="fh-shelf"]//div[contains(@class,"fh-cr-shelf__item")]' )->length );
check( '…what the quarantines need', false !== strpos( $row( $xp, 'copper_test' ), 'The quarantines running now need 3 more tests.' ) && false !== strpos( $row( $xp, $metro_item ), 'The quarantines running now need 20.4 g more.' ), $row( $xp, $metro_item ) );
foreach ( array( 'Count them', 'Boxes of 25', 'Add boxes', 'Used one, not logged', 'I ordered more', 'Remind me at' ) as $words ) {
	check( "…the tests' row has \"$words\"", false !== strpos( $row( $xp, 'copper_test' ), $words ) );
}
foreach ( array( 'Count ', 'Came in', 'Used some, not logged', 'I ordered more', 'Remind me at' ) as $words ) {
	check( "…a medication's row has \"$words\"", false !== strpos( $row( $xp, $metro_item ), $words ) );
}
check( '…the list is closed; it holds the count', 2 === $xp->query( '//section[@id="fh-shelf"]//details[contains(@class,"fh-cr-shelf__list") and not(@open)]' )->length && false !== strpos( $row( $xp, 'copper_test' ), '12-06-26 08:00 · counted: 23' ), $row( $xp, 'copper_test' ) );
$foot = shelf_words( $xp->query( '//section[@id="fh-shelf"]' )->item( 0 ) );
check( '…a copper test ticked with no number takes none off: the panel says it, and what to do', 1 === substr_count( $foot, 'A copper test ticked Done with no number (also "Done late, on this day") takes no test off: type the reading, or press "Used one, not logged".' ), $foot );
check( '…the two rules, once each', 1 === substr_count( $foot, 'The same number typed again in the same water within 10 minutes is the same test' ) && 1 === substr_count( $foot, 'A dose ticked Done counts as the suggested amount. If you used more or less, type the amount on the dose line before you press.' ) );
$more = array();
foreach ( $xp->query( '//section[@id="fh-shelf"]//select[@name="item"]/option' ) as $o ) {
	$more[] = $o->getAttribute( 'value' );
}
check( '…the medications not counted yet, by the plugin\'s own list', ! in_array( $metro_item, $more, true ) && in_array( $fluke_item, $more, true ) && in_array( Shelf::MED . 'salt', $more, true ), json_encode( $more ) );
check( 'beside the reading box: "23 tests left", quiet', '23 tests left' === shelf_words( $xp->query( '//form[@class="fh-cr-reading"]//span[contains(@class,"fh-cr-tests-left") and not(contains(@class,"is-red"))]' )->item( 0 ) ) );
check( '…nothing low: no reminder line', 0 === $xp->query( '//*[contains(@class,"fh-cr-shelf-line")]' )->length );
shelf_post( $s, d( 6 ), array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => '5', 'value' => '2.4' ) );
$xp = shelf_dom( shelf_page( $s, d( 6 ) ) );
check( 'after a reading: 22, and the list says which', 0 === strpos( $row( $xp, 'copper_test' ), 'Copper tests: 22 left' ) && false !== strpos( $row( $xp, 'copper_test' ), '12-06-26 09:00 · Building 500 · copper 2.4 · 1 test' ), $row( $xp, 'copper_test' ) );
$opt = Shelf_Book::option();
$a   = press_shelf( $s, d( 6 ), 'add', 'copper_test', array( 'boxes' => '1' ) );
$b   = press_shelf( $s, d( 6 ), 'add', 'copper_test', array( 'boxes' => '1', 'rev' => (string) $opt['items']['copper_test']['rev'] ) );
check( 'a box added; the same press again adds nothing, says so and reloads', 'Added 25 copper tests. You now have 47.' === $a['message'] && empty( $b['ok'] ) && ! empty( $b['reload'] ) && 47.0 === left( $s, d( 6 ) ), json_encode( $b ) );
$xp = shelf_dom( shelf_page( $s, d( 6 ) ) );
check( '…the answer stands on the panel after the reload', 1 === $xp->query( '//section[@id="fh-shelf"]//*[contains(@class,"fh-cr-shelf__kept") and @role="alert"]' )->length );
$raw = array( 'act' => 'todo_shelf', 'verb' => 'count', 'item' => 'copper_test', 'qty' => '5', 'rev' => (string) Shelf_Book::option()['items']['copper_test']['rev'] );
$bad = Admin_Temp::request( $s, $raw + array( 'nonce' => 'no' ), d( 6 ), $settings );
$GLOBALS['fh_current_user'] = 9;
$who = Admin_Temp::request( $s, $raw + array( 'nonce' => wp_create_nonce( Admin::NONCE_AJAX ) ), d( 6 ), $settings );
$GLOBALS['fh_current_user'] = 8;
check( 'without the nonce, or without the capability: 403, nothing changed', 403 === $bad['status'] && 403 === $who['status'] && 47.0 === left( $s, d( 6 ) ) );
check( 'the phone cannot press it: it is no act of the phone\'s', ! in_array( 'todo_shelf', Temp_Tanks::ACTS, true ) && ! empty( phone_act( $s, d( 6 ), 'todo_shelf', 521, $raw )['error'] ) );
$evil = $settings;
$evil['medications'][ $fk ]['label'] = 'Bad <script>alert(1)</script> & "Med"';
$panel = Shelf_Book::panel( Shelf_Book::status( $s, d( 6 ), $evil ), $evil, $s );
check( 'a name with markup in it is printed escaped', false === strpos( $html, '<script' ) && is_array( $panel ) );

// A box that cuts a number short saves another number than was typed: every one holds more than any that is taken.
$boxes = static function ( Shelf_Store $s ) {
	$out = array();
	foreach ( shelf_dom( shelf_page( $s, d( 6 ) ) )->query( '//section[@id="fh-shelf"]//input[@type="text"]' ) as $input ) {
		$out[ $input->getAttribute( 'id' ) ] = (int) $input->getAttribute( 'maxlength' );
	}
	return $out;
};
delete_option( Shelf_Book::OPTION );
$s     = shelf_room( 6 );
$first = $boxes( $s );
$res   = array();
foreach ( array( '100000', '10000000000', '1e3', '-1', '2.5' ) as $typed ) {
	$cut           = substr( $typed, 0, max( 1, $first['fh-shelf-first'] ) ); // What the browser lets into the box.
	$res[ $typed ] = press_shelf( $s, d( 6 ), 'count', 'copper_test', array( 'qty' => $cut ) )['message'];
}
check( 'a first count of 100000 (and other nonsense) typed into the box: a plain sentence, nothing stored', array( 'How many tests are on the shelf? A whole number from 0 to 9999.' ) === array_values( array_unique( $res ) ) && false === get_option( Shelf_Book::OPTION, false ), json_encode( $res ) );
$s     = counted_room( 6, array( 'copper_test' => 23, $metro_item => 43.2 ) );
$all   = $boxes( $s ) + $first;
check( 'every number box of the panel holds 10 characters', $all && array( 10 ) === array_values( array_unique( $all ) ), json_encode( $all ) );
$tests = shelf_dom( shelf_page( $s, d( 6 ) ) )->query( '//div[@data-item="copper_test"]//input' );
$say   = array();
foreach ( $tests as $input ) {
	$form  = $input;
	while ( 'form' !== $form->nodeName ) {
		$form = $form->parentNode;
	}
	$post = array( $input->getAttribute( 'name' ) => substr( '100000', 0, (int) $input->getAttribute( 'maxlength' ) ) );
	$res  = press_shelf( $s, d( 6 ), $form->getAttribute( 'data-verb' ), 'copper_test', $post + ( 'box' === $input->getAttribute( 'name' ) ? array( 'qty' => '10' ) : array() ) );
	$say[ $input->getAttribute( 'name' ) . ' ' . $form->getAttribute( 'data-verb' ) ] = empty( $res['ok'] ) ? $res['message'] : 'SAVED: ' . $res['message'];
}
check_same(
	'100000 typed into each box of the tests\' row: refused with what to type',
	array(
		'qty count'  => 'How many tests are on the shelf? A whole number from 0 to 9999.',
		'boxes add'  => 'How many boxes? A whole number from 1 to 100.',
		'qty remind' => 'Remind me at how many? A whole number from 0 to 9999 (0 = never).',
		'box remind' => 'How many tests are in a box? A whole number from 1 to 1000.',
	),
	$say
);
check( '…and nothing of it is saved', 23.0 === left( $s, d( 6 ) ) && 25 === Shelf_Book::option()['box'] );

// More was used than was counted: what comes in counts from an empty shelf, as the answer says.
$s = counted_room( 6, array( 'copper_test' => 1, $metro_item => 1 ) );
foreach ( array( '2.4', '2.3', '2.2' ) as $value ) {
	phone_act( $s, d( 6 ), 'copper', 521, array( 'value' => $value ) );
}
press_done( $s, d( 6 ), 'b5', shelf_line( $s, d( 6 ), 'b5', 'Metronidazole' ) );
$row_now = shelf_now( $s, d( 6 ) );
check( '1 counted, 3 readings since; 1 g counted, 5.1 g ticked: both at 0', -2.0 === $row_now['copper_test']['raw'] && -4100.0 === $row_now[ $metro_item ]['raw'] );
$a = press_shelf( $s, d( 6 ), 'add', 'copper_test', array( 'boxes' => '1' ) );
$b = press_shelf( $s, d( 6 ), 'add', $metro_item, array( 'qty' => '10', 'unit' => 'g' ) );
check( '…a box and 10 g come in: "You now have 25." and "10 g", and the panel says the same', 'Added 25 copper tests. You now have 25.' === $a['message'] && 'Added 10 g of Metronidazole. You now have 10 g.' === $b['message'] && 25.0 === left( $s, d( 6 ) ) && 10000.0 === left( $s, d( 6 ), $metro_item ), json_encode( array( $a['message'], left( $s, d( 6 ) ), $b['message'], left( $s, d( 6 ), $metro_item ) ) ) );

// The two lists: who pressed, and the name of a building.
$opt = Shelf_Book::option();
$opt['items']['copper_test']['log'][0]['who'] = 'Pat <img src=x>';
update_option( Shelf_Book::OPTION, $opt );
$name                       = $s->buildings[5]['name'];
$s->buildings[5]['name'] = 'Spa <img src=y>';
$html                    = shelf_page( $s, d( 6 ) );
$html                    = substr( $html, (int) strpos( $html, '<section id="fh-shelf"' ) );
$s->buildings[5]['name'] = $name;
check( 'the lists of changes and of readings print a name with markup in it escaped', false === strpos( $html, '<img' ) && false !== strpos( $html, 'Pat &lt;img src=x&gt;' ) && false !== strpos( $html, 'Spa &lt;img src=y&gt;' ) );

echo "5. The one reminder line, on the desk, Today and the phone\n";

$s = counted_room( 4, array( 'copper_test' => 2, $metro_item => 4.1, $fluke_item => 100 ) );
group( $s, 611, 'Test Goby', 2, d( 4 ) );
$say  = 'Time to order: copper tests (2 left), Metronidazole (4.1 g left).';
$html = shelf_page( $s, d( 4 ) );
$xp   = shelf_dom( $html );
check( 'two things low, two buildings: one line, at the top, linked to the panel', 1 === $xp->query( '//p[@class="fh-cr-shelf-line"]' )->length && $say . ' On the shelf ↓' === shelf_words( $xp->query( '//p[@class="fh-cr-shelf-line"]' )->item( 0 ) ) && 1 === substr_count( $html, 'Time to order:' ) && strpos( $html, 'fh-cr-shelf-line' ) < strpos( $html, 'fh-cr-todo-block' ) && 1 === $xp->query( '//p[@class="fh-cr-shelf-line"]/a[@href="#fh-shelf"]' )->length );
$screen = Front_Desk::screen_from( $s, 521, $settings, d( 4 ) );
check( 'the phone: the same line once, one line per item, the tests beside its Copper box', $say === $screen['shelf']['red'] && '' === $screen['shelf']['quiet'] && 3 === count( $screen['shelf']['items'] ) && 'Copper tests: 2 left' === $screen['shelf']['items'][0]['text'] && array( 'text' => '2 tests left', 'red' => true ) === $screen['shelf']['copper_tests'] );
$today_lines = static function ( Shelf_Store $s, $today ) use ( $settings, $protocols ) {
	Clean_Room::line_tanks_reset();
	foreach ( array( 'booted' => true, 'today_room' => $s->room( $today, $settings, $protocols ), 'today_store' => $s ) as $name => $value ) {
		$prop = new ReflectionProperty( Clean_Room::class, $name );
		$prop->setAccessible( true );
		$prop->setValue( null, $value );
	}
	$status = Shelf_Book::status( $s, $today, $settings );
	return null === $status ? null : Shelf_Book::today_line( $status, Clean_Room::todo_url() );
};
$t = $today_lines( $s, d( 4 ) );
check( 'Tools → Today: one red line under Fish room, linked to the panel', $say === $t['text'] && 'fish-room' === $t['group'] && 'bad' === $t['tone'] && '#fh-shelf' === substr( $t['url'], -9 ), json_encode( $t ) );
press_shelf( $s, d( 4 ), 'ordered', 'copper_test' );
$xp = shelf_dom( shelf_page( $s, d( 4 ) ) );
check( '"I ordered more": it moves to the quiet part with its day; its row says so and is not red', 'Time to order: Metronidazole (4.1 g left). Ordered: copper tests (2 left) 12-04-26. On the shelf ↓' === shelf_words( $xp->query( '//p[@class="fh-cr-shelf-line"]' )->item( 0 ) ) && 1 === $xp->query( '//div[@data-item="copper_test" and not(contains(@class,"is-red"))]' )->length && false !== strpos( $row( $xp, 'copper_test' ), 'ordered 12-04-26' ), shelf_words( $xp->query( '//p[@class="fh-cr-shelf-line"]' )->item( 0 ) ) );
press_shelf( $s, d( 4 ), 'ordered', $metro_item );
$t = $today_lines( $s, d( 4 ) );
check( '…everything ordered: Today says so, quietly', 'todo' === $t['tone'] && 0 === strpos( $t['text'], 'Ordered: copper tests (2 left) 12-04-26, Metronidazole' ) );
press_shelf( $s, d( 4 ), 'add', 'copper_test', array( 'boxes' => '1' ) );
press_shelf( $s, d( 4 ), 'add', $metro_item, array( 'qty' => '100', 'unit' => 'g' ) );
check( '…the box and the bag are here: no line anywhere', null === $today_lines( $s, d( 4 ) ) && 0 === shelf_dom( shelf_page( $s, d( 4 ) ) )->query( '//p[@class="fh-cr-shelf-line"]' )->length );

// The whole need cannot be told (a hospital tank's "…, then the combo"), but what is known of it is more than is left.
foreach ( array( '4.1' => true, '60' => false ) as $grams => $low ) {
	$s = counted_room( 4, array( $metro_item => $grams ) );
	shelf_temp( $s, 'Trifecta', 30, d( 4 ) );
	$row_now = shelf_now( $s, d( 4 ) )[ $metro_item ];
	check( "$grams g left, a need that cannot be told whole: " . ( $low ? 'low all the same (five doses of 5.1 g are known); the panel says why, without a number' : 'not low, and no sentence about it' ), $low === $row_now['low'] && null === $row_now['need'] && ( $low ? 0 === strpos( $row( shelf_dom( shelf_page( $s, d( 4 ) ) ), $metro_item ), 'Metronidazole: 4.1 g left The quarantines running now need more than that. Count' ) : false === strpos( $row( shelf_dom( shelf_page( $s, d( 4 ) ) ), $metro_item ), 'The quarantines running now need' ) ), json_encode( array( $row_now['need'], $row_now['least'] ) ) . $row( shelf_dom( shelf_page( $s, d( 4 ) ) ), $metro_item ) );
}

// The Today filter itself, against the class's own reads.
$s = counted_room( 4, array( 'copper_test' => 2 ) );
$today_lines( $s, Clean_Room::today() );
$filter = static function () {
	return array_values( array_filter( Clean_Room::filter_today_lines( array( array( 'key' => 'other', 'text' => 'x' ) ) ), static function ( $l ) { return 'clean-room-shelf' === $l['key']; } ) );
};
$lines = $filter();
check( 'the filter the Today page runs: one line, the other lines kept', 1 === count( $lines ) && 'Time to order: copper tests (2 left).' === $lines[0]['text'], json_encode( $lines ) );
$GLOBALS['fh_current_user'] = 9;
check( '…nothing for someone without the capability', array() === $filter() );
$GLOBALS['fh_current_user'] = 8;
Clean_Room::line_tanks_reset();
$prop = new ReflectionProperty( Clean_Room::class, 'booted' );
$prop->setAccessible( true );
$prop->setValue( null, false );
check( '…nothing while Systems is switched off', array() === $filter() );

echo "6. The queries\n";

// The option is one query (it is not autoloaded); beside it only the rows since the count. The tanks, the buildings and
// the day's log are what the room was just read from; who pressed is in the change itself.
$cost = static function ( Shelf_Store $s ) use ( $settings, $protocols ) {
	$out = array();
	foreach (
		array(
			'desk'  => static function () use ( $s ) { shelf_page( $s, d( 6 ) ); },
			'phone' => static function () use ( $s, $settings ) { Front_Desk::screen_from( $s, 521, $settings, d( 6 ) ); },
			'today' => static function () use ( $s, $settings, $protocols ) {
				$s->room( d( 6 ), $settings, $protocols );
				$status = Shelf_Book::status( $s, d( 6 ), $settings );
				null === $status ? null : Shelf_Book::today_line( $status, '' );
			},
		) as $screen => $draw
	) {
		$s->calls                     = array();
		$GLOBALS['fh_userdata_calls'] = 0;
		$draw();
		$out[ $screen ] = $s->calls + array( 'shelf_rows' => 0, 'users' => $GLOBALS['fh_userdata_calls'] );
		ksort( $out[ $screen ] );
	}
	return $out;
};
$s = counted_room( 6, array( 'copper_test' => 20, $metro_item => 43.2, $fluke_item => 10 ) );
shelf_post( $s, d( 6 ), array( 'act' => 'todo_reading', 'scope' => 'system', 'building' => '5', 'value' => '2.4' ) );
press_done( $s, d( 6 ), 'b5', shelf_line( $s, d( 6 ), 'b5', 'Metronidazole' ) );
$cost( $s ); // What a first screen of a request keeps is kept: only the count differs between the next two.
$counted = $cost( $s );
$option  = get_option( Shelf_Book::OPTION );
delete_option( Shelf_Book::OPTION );
$nothing = $cost( $s );
update_option( Shelf_Book::OPTION, $option );
$GLOBALS['fh_autoload'] = array();
press_shelf( $s, d( 6 ), 'used', 'copper_test' );
$pressed                = $GLOBALS['fh_autoload'];
$GLOBALS['fh_autoload'] = array();
Shelf_Book::ticked( $s, 999, 'dose', 'metronidazole', 5, 0 );
check( 'a press and a tick both write the option, and never to be loaded on every page', array( Shelf_Book::OPTION => false ) === array_intersect_key( $pressed, array( Shelf_Book::OPTION => 1 ) ) && array( Shelf_Book::OPTION => false ) === array_intersect_key( $GLOBALS['fh_autoload'], array( Shelf_Book::OPTION => 1 ) ), json_encode( array( $pressed, $GLOBALS['fh_autoload'] ) ) );
update_option( Shelf_Book::OPTION, $option );
foreach ( $counted as $screen => $calls ) {
	$more = array();
	foreach ( $calls as $what => $n ) {
		if ( $n !== ( $nothing[ $screen ][ $what ] ?? 0 ) ) {
			$more[ $what ] = $n - ( $nothing[ $screen ][ $what ] ?? 0 );
		}
	}
	check_same( "three things counted, a reading and a dose since: $screen reads the rows since the count and nothing more", array( 'shelf_rows' => 1 ), $more );
}
check( '…and the day\'s log once for the whole To do (as the room reads it)', ( $counted['desk']['day_logs'] ?? 0 ) === ( $counted['today']['day_logs'] ?? 0 ), json_encode( $counted ) );
check( 'a change says who made it', false !== strpos( shelf_page( $s, d( 6 ) ), 'counted: 20 · Test Keeper' ) );
$src = (string) file_get_contents( dirname( __DIR__ ) . '/class-store.php' );
check( '…the one of the store: what it reads, never the imported rows', false !== strpos( $src, "WHERE logged_at >= %s AND (kind IN ('copper','dose')\" . \$or . \") AND source <> 'import'" ) );
$where = array();
foreach ( glob( dirname( __DIR__ ) . '/{class-*.php,views/*.php}', GLOB_BRACE ) as $file ) {
	$code = (string) file_get_contents( $file );
	if ( 1 === preg_match( '/Shelf_Book::(?:status|ticked)\( /', $code ) ) {
		$where[] = basename( $file );
	}
}
sort( $where );
check_same( 'it is read or written by the desk\'s To do, the phone, Today and the four places a tick is written — nowhere else', array( 'class-admin-temp.php', 'class-clean-room.php', 'class-front-desk.php', 'class-log-edit.php', 'class-missed.php', 'class-todo.php' ), $where );
check( 'never the shop\'s: no product, price or stock function in its three files', 0 === preg_match( '/wc_|get_post|update_post|_stock|_price|WC_/', implode( '', array_map( 'file_get_contents', glob( dirname( __DIR__ ) . '/class-shelf*.php' ) ) ) ) );

echo "7. Nothing else reads otherwise, with and without counts\n";

$play = static function ( $counted ) use ( $settings, $metro_item, $fluke_item, $copper_med ) {
	delete_option( Shelf_Book::OPTION );
	$s   = shelf_room( 3 );
	$out = array();
	if ( $counted ) {
		foreach ( array( 'copper_test' => '9', $metro_item => '20', $fluke_item => '1', $copper_med => '500' ) as $item => $qty ) {
			press_shelf( $s, d( 3 ), 'count', $item, array( 'qty' => $qty, 'unit' => $copper_med === $item ? 'ml' : 'g' ) );
		}
		shelf_page( $s, d( 3 ) ); // The answer of the last press is shown once.
	}
	$look = static function ( $day ) use ( $s, &$out ) {
		$out[ "everything $day" ] = shelf_everything( $s, d( $day ) );
		$out[ "page $day" ]       = without_shelf( shelf_page( $s, d( $day ) ) );
	};
	$look( 3 );
	$s->clock = d( 4 ) . ' 15:00:00';
	$out[]    = press_done( $s, d( 4 ), 'b5', shelf_line( $s, d( 4 ), 'b5', 'Metronidazole' ) );
	$look( 4 );
	$s->clock = d( 6 ) . ' 15:00:00';
	$out[]    = phone_act( $s, d( 6 ), 'copper', 512, array( 'value' => '2.4' ) );
	$look( 6 );
	$s->clock = d( 7 ) . ' 15:00:00'; // Day 6's Metronidazole was missed.
	$look( 7 );
	$run      = item_of( m( $s, d( 7 ) ), 'run' );
	$out[]    = answer( $s, d( 7 ), $run, 'done', array( 'amount' => '6', 'unit' => 'g' ) );
	$look( 7 );
	$s->clock = d( 8 ) . ' 15:00:00';
	$out[]    = press_dose( $s, d( 8 ), 'b5', shelf_line( $s, d( 8 ), 'b5', 'Metronidazole' ), array( 'metro' => '5.2' ) );
	$out[]    = phone_act( $s, d( 8 ), 'tick', 521, array( 'key' => strtolower( \FisHotel\Misc\Sections\Clean_Room\Protocol::medication_label( \FisHotel\Misc\Sections\Clean_Room\Courses::fluke_key() ) ) . ' 1 #1', 'kind' => 'dose' ) );
	$look( 8 );
	$out['logs'] = $s->logs;
	return $out;
};
$with    = $play( true );
$without = $play( false );
$differ  = array();
foreach ( $with as $key => $value ) {
	if ( ( $without[ $key ] ?? null ) !== $value ) {
		$differ[] = $key;
	}
}
check( 'six days of ticks, doses, readings, a missed dose and its answer: every row, answer, room, run, Board, History, Dose sheet and phone screen, and the desk\'s page without the shelf\'s own parts — the same', ! $differ && array_keys( $with ) === array_keys( $without ), implode( ', ', $differ ) );
delete_option( Shelf_Book::OPTION );
check( 'the option deleted: "not counted yet" again', false !== strpos( shelf_page( shelf_room( 4 ), d( 4 ) ), 'Copper tests on the shelf: not counted yet.' ) );

fh_finish();
