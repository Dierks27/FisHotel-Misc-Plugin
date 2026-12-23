<?php
/**
 * On the shelf (0.46.40), the rules (Shelf, pure): how many copper tests
 * and how much of each medication is left, worked out from the tank log.
 *
 * The count: last counted + added − used since; what is a test (one per
 * reading; the same number again within 10 minutes in the same water, also
 * with the dot in another place, is the same test); what is a dose (a
 * logged amount, or a tick at the amount kept for it — one per water and
 * day when both are there, two when two amounts were logged); "since the
 * count"; the level; the one reminder line; every press with its refusals;
 * the stored shape. The screens are shelf-screens-test.php's, the look
 * ahead shelf-need-test.php's.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/shelf-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Medications;
use FisHotel\Misc\Sections\Clean_Room\Shelf;
use FisHotel\Misc\Sections\Clean_Room\Shelf_Book;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

$store = new Fake_Store();
$by_id = array();
foreach ( $store->tanks() as $tank ) {
	$by_id[ (int) $tank['id'] ] = $tank;
}
$t511 = $store->tank_by_number( 511 );
$t512 = $store->tank_by_number( 512 );
$t611 = $store->tank_by_number( 611 );
$slot = (int) $store->tank_by_number( 901 )['id'];
$b5   = (int) $t511['building_id'];
$b6   = (int) $t611['building_id'];

$fk   = Courses::fluke_key();
$meds = Medications::normalize(
	array_merge(
		array_values( Medications::seed() ),
		array(
			array( 'key' => 'testaway', 'label' => 'Testaway', 'unit' => 'g', 'mode' => 'per_gallon', 'rate' => 0.01, 'per' => 1 ),
			array( 'key' => 'dropaway', 'label' => 'Dropaway', 'unit' => 'ml', 'mode' => 'per_gallon', 'rate' => 1, 'per' => 10 ),
			array( 'key' => 'tabaway', 'label' => 'Tabaway', 'unit' => 'each', 'mode' => 'typed' ),
			array( 'key' => 'oldaway', 'label' => 'Oldaway', 'unit' => 'g', 'mode' => 'typed', 'retired' => 1 ),
		)
	)
);

$zone  = new DateTimeZone( 'UTC' );
$count = '2026-12-18 15:00:00'; // The count, row 100 was the last one then.

function item( $qty, array $more = array() ) {
	global $count;
	return array_merge( array( 'unit' => 'test', 'qty' => (float) $qty, 'at' => $count, 'id' => 100, 'added' => 0.0, 'remind' => null, 'ordered' => '', 'rev' => 1, 'log' => array() ), $more );
}
function row( $id, $kind, $at, $value, array $where, $note = '' ) {
	return array( 'id' => $id, 'kind' => $kind, 'logged_at' => 19 === strlen( $at ) ? $at : '2026-12-18 ' . $at, 'value' => $value, 'note' => $note ) + $where + array( 'tank_id' => 0, 'building_id' => null, 'setup_id' => null );
}
function in_b( $building ) {
	return array( 'building_id' => (int) $building );
}
function in_t( $tank ) {
	return array( 'tank_id' => (int) ( is_array( $tank ) ? $tank['id'] : $tank ) );
}
function tests_left( $qty, array $rows, array $more = array() ) {
	global $by_id, $meds, $zone;
	$status = Shelf::status( Shelf::normalize( array( 'items' => array( Shelf::TESTS => item( $qty, $more ) ) ) ), $rows, $by_id, $meds, array(), $zone );
	return $status[0];
}
/** One medication's row: counted $qty g (or its unit), with ticks and rows. */
function med_row( $med, $qty, array $rows, array $ticks = array(), array $needs = array(), array $more = array() ) {
	global $by_id, $meds, $zone;
	$option = Shelf::normalize( array( 'items' => array( Shelf::MED . $med => item( $qty, array_merge( array( 'unit' => $meds[ $med ]['unit'] ), $more ) ) ), 'ticks' => $ticks ) );
	return Shelf::status( $option, $rows, $by_id, $meds, $needs, $zone )[0] ?? null;
}
function near( $a, $b ) {
	return abs( (float) $a - (float) $b ) < 0.00005;
}

/* ------------------------------------------------------------------ */
echo "1. Copper tests: what counts\n";

check( 'counted 27, nothing used: 27', 27.0 === tests_left( 27, array() )['left'] );
check( 'one reading on a tank of the building: 26', 26.0 === tests_left( 27, array( row( 101, 'copper', '16:00:00', 2.4, in_t( $t511 ) ) ) )['left'] );
check( 'two buildings in the same minute: two tests', 25.0 === tests_left( 27, array( row( 101, 'copper', '16:00:00', 2.4, in_b( $b5 ) ), row( 102, 'copper', '16:00:20', 2.4, in_b( $b6 ) ) ) )['left'] );
check( 'a dose, a tick of a test without a number and a note never count', 27.0 === tests_left( 27, array( row( 101, 'dose', '16:00:00', 34, in_b( $b5 ), 'Copper Power 34 ml' ), row( 102, 'test', '16:00:00', null, in_b( $b5 ), 'copper test' ), row( 103, 'note', '16:00:00', null, in_b( $b5 ), 'Not done: no tests (Copper test, due 12-17-26)' ), row( 104, 'copper', '16:00:00', null, in_b( $b5 ) ) ) )['left'] );
check( 'an imported reading never counts', 27.0 === tests_left( 27, array( row( 101, 'copper', '16:00:00', 2.4, in_b( $b5 ) ) + array( 'source' => 'import' ) ) )['left'] );
$over = tests_left( 1, array( row( 101, 'copper', '16:00:00', 2.4, in_b( $b5 ) ), row( 102, 'copper', '17:00:00', 2.4, in_b( $b5 ) ) ) );
check( 'more used than counted: 0, never below, and it says to count them again', 0.0 === $over['left'] && -1.0 === $over['raw'] && '0 left — count them again' === Shelf::left_text( $over ) );
check( 'used up exactly: "0 left", nothing to count again', '0 left' === Shelf::left_text( tests_left( 1, array( row( 101, 'copper', '16:00:00', 2.4, in_b( $b5 ) ) ) ) ) );

echo "2. The same test typed again\n";

$pair = static function ( $a, $b, $seconds, $where_a, $where_b ) {
	$at = gmdate( 'H:i:s', strtotime( '2026-12-18 16:00:00 UTC' ) + $seconds );
	return 27 - (int) tests_left( 27, array( row( 101, 'copper', '16:00:00', $a, $where_a ), row( 102, 'copper', $at, $b, $where_b ) ) )['left'];
};
check_same( 'the same number 10 minutes apart: one test', 1, $pair( 2.4, 2.4, 600, in_b( $b5 ), in_b( $b5 ) ) );
check_same( '…a second later than that: two', 2, $pair( 2.4, 2.4, 601, in_b( $b5 ), in_b( $b5 ) ) );
check_same( '…on tank 512 of the same building: one water, one test', 1, $pair( 2.4, 2.4, 60, in_b( $b5 ), in_t( $t512 ) ) );
check_same( '…in another building: two', 2, $pair( 2.4, 2.4, 60, in_b( $b5 ), in_b( $b6 ) ) );
check_same( '24, then 2.4: the dot was missed, one test', 1, $pair( 24, 2.4, 60, in_b( $b5 ), in_b( $b5 ) ) );
check_same( '2.4, then 2.5: another number is another test', 2, $pair( 2.4, 2.5, 60, in_b( $b5 ), in_b( $b5 ) ) );
check_same( '2.04 is not 2.4: two', 2, $pair( 2.04, 2.4, 60, in_b( $b5 ), in_b( $b5 ) ) );
check_same( 'two setups of one temporary slot are two waters', 2, $pair( 2.4, 2.4, 60, in_t( $slot ) + array( 'setup_id' => 1 ), in_t( $slot ) + array( 'setup_id' => 2 ) ) );
check_same( 'typed again AFTER the count: the packet was gone when he counted', 27.0, tests_left( 27, array( row( 100, 'copper', '14:55:00', 2.4, in_b( $b5 ) ), row( 101, 'copper', '15:02:00', 2.4, in_b( $b5 ) ) ) )['left'] );

echo "3. Since the count: entered after it, and not done before it\n";

check_same( 'entered before the count (id 100): not counted again', 27.0, tests_left( 27, array( row( 100, 'copper', '15:00:00', 2.4, in_b( $b5 ) ) ) )['left'] );
check_same( 'in the count\'s own second, entered after it: counted', 26.0, tests_left( 27, array( row( 101, 'copper', '15:00:00', 2.4, in_b( $b5 ) ) ) )['left'] );
check_same( '"It was done" for the day before the count, entered after it: the packet was gone when he counted', 27.0, tests_left( 27, array( row( 101, 'copper', '2026-12-17 12:00:00', 2.4, in_b( $b5 ) ) ) )['left'] );
check_same( '…for the day after the count: counted', 26.0, tests_left( 27, array( row( 101, 'copper', '2026-12-19 12:00:00', 2.4, in_b( $b5 ) ) ) )['left'] );

echo "4. Doses with an amount\n";

$dose = static function ( $id, $at, $med, $amount, $unit, $where, $more = '' ) use ( $meds ) {
	return row( $id, 'dose', $at, $amount, $where, $meds[ $med ]['label'] . ' ' . Dose::num( $amount, 2 ) . ' ' . $unit . $more );
};
check( '43.2 g less 5.1 g (kept in mg, the medication\'s unit): 38.1 g', '38.1 g left' === Shelf::left_text( med_row( 'metro', 43200, array( $dose( 101, '16:00:00', 'metro', 5.1, 'g', in_b( $b5 ), ' · 25 mg per gallon, 205 gal' ) ) ) ) );
check( '…another medication\'s dose changes nothing', '43.2 g left' === Shelf::left_text( med_row( 'metro', 43200, array( $dose( 101, '16:00:00', $fk, 2, 'g', in_b( $b5 ) ) ) ) ) );
check( 'two logged doses in one water on one day are two doses', near( 33000, med_row( 'metro', 43200, array( $dose( 101, '16:00:00', 'metro', 5.1, 'g', in_b( $b5 ) ), $dose( 102, '18:00:00', 'metro', 5.1, 'g', in_b( $b5 ) ) ) )['left'] ) );
$r = med_row( 'testaway', 100, array( $dose( 101, '16:00:00', 'testaway', 500, 'mg', in_b( $b5 ) ), $dose( 102, '16:00:00', 'testaway', 2, 'tsp', in_b( $b6 ) ) ) );
check( 'mg converts to g; tsp does not: not taken off, and listed as not counted', near( 99.5, $r['left'] ) && array( '', 'unit' ) === array_column( $r['uses'], 'why' ) && false !== strpos( Shelf_Book::use_text( $r['uses'][1], $r, array() ), '2 tsp · not counted: this unit does not convert to g' ), json_encode( $r['uses'] ) );
check( 'pieces: 5 less 2 is 3', '3 left' === Shelf::left_text( med_row( 'tabaway', 5, array( $dose( 101, '16:00:00', 'tabaway', 2, 'each', in_b( $b5 ) ) ) ) ) );
check( 'more than there was: "0 g left — count again"', '0 g left — count again' === Shelf::left_text( med_row( 'testaway', 1, array( $dose( 101, '16:00:00', 'testaway', 2, 'g', in_b( $b5 ) ) ) ) ) );
check( 'a dose before the count, imported, or logged late for a day before it: not taken off', near( 100, med_row( 'testaway', 100, array( $dose( 99, '14:00:00', 'testaway', 2, 'g', in_b( $b5 ) ), $dose( 101, '16:00:00', 'testaway', 2, 'g', in_b( $b5 ) ) + array( 'source' => 'import' ), $dose( 102, '2026-12-17 12:00:00', 'testaway', 2, 'g', in_b( $b6 ) ) ) )['left'] ) );

echo "5. A dose ticked Done\n";

$tick = static function ( $id, $at, $key, $where ) {
	return row( $id, 'dose', $at, null, $where, $key );
};
$kept = array( 101 => array( 'metro' => array( 5.1, 'g' ) ) );
$r    = med_row( 'metro', 43200, array( $tick( 101, '16:00:00', 'metronidazole', in_b( $b5 ) ) ), $kept );
check( 'a tick alone: the amount kept for it', near( 38100, $r['left'] ) && 'tick' === $r['uses'][0]['why'] && 0 === $r['unknown'] );
check( '…a tick, then the amount logged: one dose, the logged amount', near( 36200, med_row( 'metro', 43200, array( $tick( 101, '16:00:00', 'metronidazole', in_b( $b5 ) ), $dose( 102, '17:00:00', 'metro', 7, 'g', in_b( $b5 ) ) ), $kept )['left'] ) );
check( '…the amount logged, then a tick: the same', near( 36200, med_row( 'metro', 43200, array( $dose( 100 + 1, '16:00:00', 'metro', 7, 'g', in_b( $b5 ) ), $tick( 102, '17:00:00', 'metronidazole', in_b( $b5 ) ) ), array( 102 => array( 'metro' => array( 5.1, 'g' ) ) ) )['left'] ) );
check( '…on tank 512\'s own screen ("#12") the same water, the same dose', near( 38100, med_row( 'metro', 43200, array( $tick( 101, '16:00:00', 'metronidazole', in_b( $b5 ) ), $tick( 102, '16:01:00', 'metronidazole #12', in_t( $t512 ) ) ), $kept + array( 102 => array( 'metro' => array( 5.1, 'g' ) ) ) )['left'] ) );
check( '…in another building: another dose', near( 35600, med_row( 'metro', 43200, array( $tick( 101, '16:00:00', 'metronidazole', in_b( $b5 ) ), $tick( 102, '16:01:00', 'metronidazole', in_b( $b6 ) ) ), $kept + array( 102 => array( 'metro' => array( 2.5, 'g' ) ) ) )['left'] ) );
check( '…the next day: another dose', near( 33000, med_row( 'metro', 43200, array( $tick( 101, '16:00:00', 'metronidazole', in_b( $b5 ) ), $tick( 102, '2026-12-19 16:01:00', 'metronidazole', in_b( $b5 ) ) ), $kept + array( 102 => array( 'metro' => array( 5.1, 'g' ) ) ) )['left'] ) );
$r = med_row( 'metro', 43200, array( $tick( 101, '16:00:00', 'metronidazole', in_b( $b5 ) ) ) );
check( 'a tick with no amount known: nothing guessed, and the row says it', near( 43200, $r['left'] ) && '1 dose with no amount — take it off by hand.' === Shelf::unknown_text( $r ) );
$hand = static function ( $id, array $rows, array $ticks ) {
	$r = med_row( 'metro', 43200, $rows, $ticks, array(), array( 'hand' => $id, 'added' => -5000 ) );
	return array( $r['left'], $r['unknown'], implode( ',', array_column( $r['uses'], 'why' ) ) );
};
$two = array( $tick( 101, '16:00:00', 'metronidazole', in_b( $b5 ) ), $tick( 103, '16:30:00', 'metronidazole #12', in_t( $t512 ) ) );
check_same( '…taken off by hand since (5 g): not asked for again', array( 38200.0, 0, 'hand' ), $hand( 101, array( $two[0] ), array() ) );
check_same( '…ticked again after that, now with an amount: the same dose, not taken off a second time', array( 38200.0, 0, 'hand' ), $hand( 101, $two, array( 103 => array( 'metro' => array( 5.1, 'g' ) ) ) ) );
check_same( '…its amount was known when another dose was taken off by hand: it counts at that amount', array( 33100.0, 0, 'tick' ), $hand( 104, $two, array( 103 => array( 'metro' => array( 5.1, 'g' ) ) ) ) );
check_same( '…a tick after the one taken off, in another water: still to take off', array( 38200.0, 1, 'hand,none' ), $hand( 101, array( $two[0], $tick( 102, '16:10:00', 'metronidazole', in_b( $b6 ) ) ), array() ) );
check( 'a tick from before the count: nothing', near( 43200, med_row( 'metro', 43200, array( $tick( 99, '14:00:00', 'metronidazole', in_b( $b5 ) ) ), array( 99 => array( 'metro' => array( 5.1, 'g' ) ) ) )['left'] ) );
check( 'ticked before the count, its amount typed after it: one dose, from before', near( 43200, med_row( 'metro', 43200, array( $tick( 99, '14:00:00', 'metronidazole', in_b( $b5 ) ), $dose( 101, '16:00:00', 'metro', 7, 'g', in_b( $b5 ) ) ), array() )['left'] ) );
check( '…a second dose after that is a dose', near( 41200, med_row( 'metro', 43200, array( $tick( 99, '14:00:00', 'metronidazole', in_b( $b5 ) ), $dose( 101, '16:00:00', 'metro', 7, 'g', in_b( $b5 ) ), $dose( 102, '17:00:00', 'metro', 2, 'g', in_b( $b5 ) ) ), array() )['left'] ) );
check( 'the row taken out of the log: its amount is back', near( 43200, med_row( 'metro', 43200, array(), $kept )['left'] ) );
$combo = 'metronidazole + testaway + unlisted thing';
$ticks = array( 101 => array( 'metro' => array( 0.25, 'g' ), 'testaway' => array( 0.1, 'g' ) ) );
check( 'a line of several: each at its own amount', near( 9750, med_row( 'metro', 10000, array( $tick( 101, '16:00:00', $combo, in_b( $b5 ) ) ), $ticks )['left'] ) && near( 9.9, med_row( 'testaway', 10, array( $tick( 101, '16:00:00', $combo, in_b( $b5 ) ) ), $ticks )['left'] ) );
check( '…one of them logged too: that one by the logged amount, the other by the tick', near( 9000, med_row( 'metro', 10000, array( $tick( 101, '16:00:00', $combo, in_b( $b5 ) ), $dose( 102, '16:10:00', 'metro', 1, 'g', in_b( $b5 ) ) ), $ticks )['left'] ) && near( 9.9, med_row( 'testaway', 10, array( $tick( 101, '16:00:00', $combo, in_b( $b5 ) ), $dose( 102, '16:10:00', 'metro', 1, 'g', in_b( $b5 ) ) ), $ticks )['left'] ) );
check( 'a retired medication has no row', null === med_row( 'oldaway', 5, array() ) );

echo "6. Low, red, ordered\n";

foreach ( array( array( 11, false ), array( 10, true ), array( 9, true ), array( 0, true ) ) as $case ) {
	$r = tests_left( $case[0], array() );
	check( $case[0] . ' tests at the default level of 10: ' . ( $case[1] ? 'low and red' : 'not low' ), $case[1] === $r['low'] && $case[1] === $r['red'] );
}
check( 'a level of 0: never, not even at 0 left', false === tests_left( 0, array(), array( 'remind' => 0 ) )['low'] );
$r = tests_left( 5, array(), array( 'ordered' => '2026-12-18' ) );
check( 'ordered: low, not red', true === $r['low'] && false === $r['red'] );
check( '…at 0 left: red again', true === tests_left( 0, array(), array( 'ordered' => '2026-12-18' ) )['red'] );
$need = static function ( $qty, $n ) use ( $by_id, $meds, $zone ) {
	return Shelf::status( Shelf::normalize( array( 'items' => array( Shelf::TESTS => item( $qty ) ) ) ), array(), $by_id, $meds, array( 'copper_tests' => $n ), $zone )[0];
};
check( 'the quarantines need 14, 12 left: said in one sentence, nothing red', false === $need( 12, 14 )['low'] && 'The quarantines running now need 14 more tests. That is more than the 12 left.' === Shelf::need_text( $need( 12, 14 ) ) );
check( '…6 needed: the fact alone; 0, or not known: nothing', 'The quarantines running now need 6 more tests.' === Shelf::need_text( $need( 12, 6 ) ) && 'The quarantines running now need 1 more test.' === Shelf::need_text( $need( 12, 1 ) ) && '' === Shelf::need_text( $need( 12, 0 ) ) && '' === Shelf::need_text( $need( 12, null ) ) );
check( 'a medication: low when less is left than is needed, not at exactly as much', true === med_row( 'metro', 25400, array(), array(), array( 'meds' => array( 'metro' => 25500 ) ) )['low'] && false === med_row( 'metro', 25500, array(), array(), array( 'meds' => array( 'metro' => 25500 ) ) )['low'] );
check( '…low at its own level; blank and nothing needed: never', true === med_row( 'metro', 20000, array(), array(), array(), array( 'remind' => 20000 ) )['low'] && false === med_row( 'metro', 20010, array(), array(), array(), array( 'remind' => 20000 ) )['low'] && false === med_row( 'metro', 0, array() )['low'] );
check( '…its need in grams', 'The quarantines running now need 25.5 g more.' === Shelf::need_text( med_row( 'metro', 43200, array(), array(), array( 'meds' => array( 'metro' => 25500 ) ) ) ) );

// Settings changed the medication's unit from g to mg after the count: the need is told in mg, the count stays in g.
$g = static function ( array $needs ) {
	return med_row( 'metro', 43.2, array(), array(), $needs, array( 'unit' => 'g' ) );
};
$r = $g( array( 'meds' => array( 'metro' => 25500 ) ) );
check( 'counted 43.2 in g, the need told in mg: 25.5 g more, not low', near( 25.5, $r['need'] ) && false === $r['low'] && 'The quarantines running now need 25.5 g more.' === Shelf::need_text( $r ), json_encode( $r['need'] ) );
check( '…a need of 50 g: low', true === $g( array( 'meds' => array( 'metro' => 50000 ) ) )['low'] );
check( '…the part of a need that is known: 25.5 g is not more than is left, 50 g is', false === $g( array( 'least' => array( 'metro' => 25500 ) ) )['low'] && true === $g( array( 'least' => array( 'metro' => 50000 ) ) )['low'] );

echo "7. One line in all\n";

$all = Shelf::status(
	Shelf::normalize(
		array(
			'items' => array(
				Shelf::MED . 'testaway' => item( 5, array( 'unit' => 'g', 'remind' => 5, 'ordered' => '2026-12-18' ) ),
				Shelf::MED . 'metro'    => item( 4100, array( 'unit' => 'mg' ) ),
				Shelf::MED . 'dropaway' => item( 500, array( 'unit' => 'ml' ) ),
				Shelf::TESTS            => item( 2 ),
			),
		)
	),
	array(),
	$by_id,
	$meds,
	array( 'meds' => array( 'metro' => 5000 ) ),
	$zone
);
$line = Shelf::line( $all );
check_same( 'what to order, the tests first, what is not low left out', 'Time to order: copper tests (2 left), Metronidazole (4.1 g left).', $line['red'] );
check_same( '…what is ordered in the quiet part', 'Ordered: Testaway (5 g left) 12-18-26.', $line['quiet'] );
check( '…nothing low: no line', 'Dropaway' === $all[3]['name'] && null === Shelf::line( array( $all[3] ) ) );
check( '…nothing counted: no line, nothing beside the reading box', null === Shelf::line( array() ) && null === Shelf::beside_reading( array() ) );
$t = Shelf_Book::today_line( $all, 'https://example.test/todo' );
check( 'the Today line: one, under Fish room, red, linked to the panel', 'fish-room' === $t['group'] && 'bad' === $t['tone'] && $line['red'] === $t['text'] && $line['quiet'] === $t['detail'] && 2 === $t['count'] && 'https://example.test/todo#fh-shelf' === $t['url'] );
$t = Shelf_Book::today_line( array( $all[2] ), 'u' );
check( '…only something ordered: the quiet line, not red', 'todo' === $t['tone'] && $line['quiet'] === $t['text'] && 0 === $t['count'], json_encode( $t ) );
check_same( 'beside the box', array( 'text' => '1 test left', 'red' => true ), Shelf::beside_reading( array( tests_left( 1, array() ) ) ) );
check_same( '…above the level', array( 'text' => '23 tests left', 'red' => false ), Shelf::beside_reading( array( tests_left( 23, array() ) ) ) );

echo "8. The presses\n";

$opt  = Shelf::normalize( null );
$last = 500;
$go   = static function ( array $raw, $now = '2026-12-18 15:00:00' ) use ( &$opt, &$last, $by_id, $meds, $zone ) {
	$key = $raw['item'] ?? '';
	$row = null;
	if ( isset( $opt['items'][ $key ] ) ) {
		$raw += array( 'rev' => $opt['items'][ $key ]['rev'] );
		foreach ( Shelf::status( $opt, array(), $by_id, $meds, array(), $zone ) as $one ) {
			$row = $key === $one['key'] ? $one : $row;
		}
	}
	$res = Shelf::press( $opt, $raw + array( 'rev' => '0' ), array( 'now' => $now, 'today' => '2026-12-18', 'by' => 8, 'last_id' => $last, 'meds' => $meds, 'row' => $row ) );
	$opt = isset( $res['option'] ) ? Shelf::normalize( $res['option'] ) : $opt; // As it comes back from the database.
	return $res['message'] ?? 'NO ' . $res['error'];
};
$m = Shelf::MED . 'metro';
check( 'nothing but a count comes first', 0 === strpos( $go( array( 'verb' => 'add', 'item' => 'copper_test', 'boxes' => '1' ) ), 'NO Count it first' ) );
foreach ( array( '', 'two', '-1', '2.5', '10000', '1e3', ' ', '0x10' ) as $bad ) {
	check( 'a count of "' . $bad . '" is refused in a plain sentence', 'NO How many tests are on the shelf? A whole number from 0 to 9999.' === $go( array( 'verb' => 'count', 'item' => 'copper_test', 'qty' => $bad ) ) );
}
check( '…and nothing was stored', array() === $opt['items'] );
check_same( 'counted 2', 'Counted: 2 copper tests on the shelf.', $go( array( 'verb' => 'count', 'item' => 'copper_test', 'qty' => ' 2 ' ) ) );
check( '…from the last log row, with the default level, box 25', 500 === $opt['items']['copper_test']['id'] && 10.0 === $opt['items']['copper_test']['remind'] && 25 === $opt['box'] );
check_same( 'I ordered more', 'Noted: more copper tests ordered 12-18-26.', $go( array( 'verb' => 'ordered', 'item' => 'copper_test' ) ) );
check_same( 'one box: You now have 27', 'Added 25 copper tests. You now have 27.', $go( array( 'verb' => 'add', 'item' => 'copper_test', 'boxes' => '1' ) ) );
check( '…"ordered" is gone', '' === $opt['items']['copper_test']['ordered'] );
$rev = $opt['items']['copper_test']['rev'] - 1;
check( 'the same press again from the same page: refused, the box added once', 0 === strpos( $go( array( 'verb' => 'add', 'item' => 'copper_test', 'boxes' => '1', 'rev' => $rev ) ), 'NO This was pressed twice' ) && 25.0 === $opt['items']['copper_test']['added'] );
check_same( 'used one, not logged', 'One copper test taken off. You now have 26.', $go( array( 'verb' => 'used', 'item' => 'copper_test' ) ) );
foreach ( array( '0', '101', '1.5', 'x', '' ) as $bad ) {
	check( 'boxes "' . $bad . '": refused', 'NO How many boxes? A whole number from 1 to 100.' === $go( array( 'verb' => 'add', 'item' => 'copper_test', 'boxes' => $bad ) ) );
}
check( 'the settings: level and box', 'Saved: the reminder comes at 6 copper tests left. A box holds 50.' === $go( array( 'verb' => 'remind', 'item' => 'copper_test', 'qty' => '6', 'box' => '50' ) ) && 'Added 100 copper tests. You now have 126.' === $go( array( 'verb' => 'add', 'item' => 'copper_test', 'boxes' => '2' ) ) );
check( '…0 = never; a half, a word and an empty level refused; a box of 0 refused', 0 === strpos( $go( array( 'verb' => 'remind', 'item' => 'copper_test', 'qty' => '0', 'box' => '25' ) ), 'Saved: no reminder' ) && 0 === strpos( $go( array( 'verb' => 'remind', 'item' => 'copper_test', 'qty' => '1.5' ) ), 'NO Remind me at how many?' ) && 0 === strpos( $go( array( 'verb' => 'remind', 'item' => 'copper_test', 'qty' => '' ) ), 'NO Remind' ) && 0 === strpos( $go( array( 'verb' => 'remind', 'item' => 'copper_test', 'qty' => '5', 'box' => '0' ) ), 'NO How many tests are in a box?' ) );
$go( array( 'verb' => 'remind', 'item' => 'copper_test', 'qty' => '10', 'box' => '25' ) );
$said = static function ( $n ) use ( &$opt ) {
	$out = array();
	foreach ( array_slice( $opt['items']['copper_test']['log'], 0, $n ) as $entry ) {
		$out[] = explode( ' · ', Shelf_Book::change_text( $entry, array( 'unit' => 'test' ) ) )[1];
	}
	return $out;
};
$go( array( 'verb' => 'remind', 'item' => 'copper_test', 'qty' => '10', 'box' => '50' ) );
check_same( 'a new box size alone: the list of changes says that, not "remind me at"', array( 'a box holds: 50' ), $said( 1 ) );
$go( array( 'verb' => 'remind', 'item' => 'copper_test', 'qty' => '8', 'box' => '25' ) );
check_same( '…the level and the box size in one press: both', array( 'remind me at: 8', 'a box holds: 25', 'a box holds: 50' ), $said( 3 ) );
$go( array( 'verb' => 'remind', 'item' => 'copper_test', 'qty' => '10', 'box' => '25' ) );
check_same( '…the level alone: only that', array( 'remind me at: 10', 'remind me at: 8' ), $said( 2 ) );
$go( array( 'verb' => 'ordered', 'item' => 'copper_test' ) );
$go( array( 'verb' => 'count', 'item' => 'copper_test', 'qty' => '10' ) );
$still = $opt['items']['copper_test']['ordered'];
$go( array( 'verb' => 'count', 'item' => 'copper_test', 'qty' => '11' ) );
check( 'a count at the level keeps "ordered", one above it ends it', '2026-12-18' === $still && '' === $opt['items']['copper_test']['ordered'] );
check( 'used one with none left: refused', 0 === strpos( $go( array( 'verb' => 'count', 'item' => 'copper_test', 'qty' => '0' ) ), 'Counted: 0' ) && 0 === strpos( $go( array( 'verb' => 'used', 'item' => 'copper_test' ) ), 'NO Only 0 left here.' ) );

check_same( 'a medication: 43.2 g', 'Counted: 43.2 g of Metronidazole on the shelf.', $go( array( 'verb' => 'count', 'item' => $m, 'qty' => '43.2', 'unit' => 'g' ) ) );
check( '…kept in its own unit (mg)', near( 43200, $opt['items'][ $m ]['qty'] ) && 'mg' === $opt['items'][ $m ]['unit'] && null === $opt['items'][ $m ]['remind'] );
check_same( '…100 g came in', 'Added 100 g of Metronidazole. You now have 143.2 g.', $go( array( 'verb' => 'add', 'item' => $m, 'qty' => '100', 'unit' => 'g' ) ) );
check_same( '…500 mg used, not logged', 'Taken off: 0.5 g of Metronidazole. You now have 142.7 g.', $go( array( 'verb' => 'used', 'item' => $m, 'qty' => '500', 'unit' => 'mg' ) ) );
foreach ( array( '0', '1.234', '-2', '1e5', 'abc', '', '100001', '1000000' ) as $bad ) {
	check_same( 'an amount of "' . $bad . '" came in: refused, and the sentence names the most it may be', "NO How much? A number up to 100000, like 43.2 (at most two decimals), in the medication's unit.", $go( array( 'verb' => 'add', 'item' => $m, 'qty' => $bad, 'unit' => 'g' ) ) );
}
check( '…a unit that does not convert, or none there is: refused', 0 === strpos( $go( array( 'verb' => 'add', 'item' => $m, 'qty' => '5', 'unit' => 'ml' ) ), 'NO How much?' ) && 0 === strpos( $go( array( 'verb' => 'add', 'item' => $m, 'qty' => '5', 'unit' => '<b>' ) ), 'NO How much?' ) );
check( '…its level: 20 g, then blank', 0 === strpos( $go( array( 'verb' => 'remind', 'item' => $m, 'qty' => '20', 'unit' => 'g' ) ), 'Saved: Metronidazole reminds you at 20 g left' ) && near( 20000, $opt['items'][ $m ]['remind'] ) && 0 === strpos( $go( array( 'verb' => 'remind', 'item' => $m, 'qty' => '' ) ), 'Saved: Metronidazole reminds you when' ) && null === $opt['items'][ $m ]['remind'] );
foreach ( array( Shelf::MED . 'nothing', Shelf::MED . 'oldaway', 'copper_tests', '' ) as $bad ) {
	check( 'item "' . $bad . '": refused', 0 === strpos( $go( array( 'verb' => 'count', 'item' => $bad, 'qty' => '1' ) ), 'NO That cannot be counted.' ) );
}
check( 'an unknown verb, or an array for a number: refused, no error', 0 === strpos( $go( array( 'verb' => 'burn', 'item' => $m ) ), 'NO ' ) && 0 === strpos( $go( array( 'verb' => 'count', 'item' => $m, 'qty' => array( '5' ), 'unit' => 'g' ) ), 'NO How much?' ) );

$ml = $meds;
$ml['metro']['unit'] = 'ml';
$row = Shelf::status( $opt, array(), $by_id, $ml, array(), $zone );
$row = end( $row );
$res = Shelf::press( $opt, array( 'verb' => 'add', 'item' => $m, 'qty' => '5', 'unit' => 'ml', 'rev' => $opt['items'][ $m ]['rev'] ), array( 'now' => $count, 'today' => '2026-12-18', 'by' => 8, 'last_id' => 1, 'meds' => $ml, 'row' => $row ) );
$new = Shelf::press( $opt, array( 'verb' => 'count', 'item' => $m, 'qty' => '5', 'unit' => 'ml', 'rev' => $opt['items'][ $m ]['rev'] ), array( 'now' => $count, 'today' => '2026-12-18', 'by' => 8, 'last_id' => 1, 'meds' => $ml, 'row' => $row ) );
check( 'Settings changed its unit to one that does not convert: millilitres are never added to grams, a new count takes the new unit', 'Metronidazole is measured in ml now (Settings). Count it again first.' === $res['error'] && 'ml' === $row['type_in'] && 'ml' === $new['option']['items'][ $m ]['unit'] );

echo "9. What is stored\n";

for ( $n = 0; $n < 25; $n++ ) {
	$go( array( 'verb' => 'count', 'item' => $m, 'qty' => (string) $n, 'unit' => 'g' ) );
}
$log = $opt['items'][ $m ]['log'];
check( 'the last 20 changes, the newest first, with day, who and what', 20 === count( $log ) && 24000.0 === $log[0]['qty'] && 8 === $log[0]['by'] && 'count' === $log[0]['what'] && '2026-12-18 15:00:00' === $log[0]['at'] );
check_same( '…in words, on the shop\'s clock', '12-18-26 09:00 · counted: 24 g', Shelf_Book::change_text( array_merge( $log[0], array( 'by' => 0 ) ), array( 'unit' => 'mg' ) ) );
$opt['ticks'] = array( 400 => array( 'metro' => array( 5.1, 'g' ) ), 900 => array( 'metro' => array( 5.1, 'g' ), 'testaway' => array( 1, 'g' ) ) );
check_same( 'the amounts of ticks from before the count, or of nothing counted, are dropped', array( 900 => array( 'metro' => array( 5.1, 'g' ) ) ), Shelf::prune( $opt )['ticks'] );
foreach ( array( null, false, '', 'x', 5, array( 'items' => 'x', 'ticks' => 3, 'box' => 'y' ), array( 'items' => array( 'copper_test' => array( 'qty' => 'many' ), 'med:' => array(), 'other' => item( 3 ) ), 'ticks' => array( 'a' => array( 'metro' => 'x' ), 5 => array( 'metro' => array( 'x', 'g' ) ) ) ) ) as $junk ) {
	check( 'junk stored reads as "not counted yet": ' . json_encode( $junk ), array( 'box' => 25, 'items' => array(), 'ticks' => array() ) === Shelf::normalize( $junk ) );
}
check( 'what normalize() makes, it reads back the same', Shelf::normalize( $opt ) === Shelf::normalize( Shelf::normalize( $opt ) ) );

fh_finish();
