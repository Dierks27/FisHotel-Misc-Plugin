<?php
/**
 * Unpack on the phone (0.46.36) — the pure rules (Unpack) and the new
 * options of Orders::check_in(): the bag note read and written; the
 * Undo rule (arrival_undo_blocked()) gives exactly the old answer
 * (Front_Desk::split_on()) for every group with one arrival, and allows
 * more only for a group with two; a line's state; the numbers of a bag;
 * and check_in() with only_line_ids / parts / status / arrival_note /
 * expected — without them it writes what it always wrote, plus
 * doa_event_id on each created row.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/unpack-rules-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Tie;
use FisHotel\Misc\Sections\Clean_Room\Unpack;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

$today    = Replay::date_in_zone( time(), wp_timezone() );
$settings = Settings::get();

echo "1. The bag note\n";
check( 'written: key, inches, cost', 'bag:k7F3qZ01 · 6 in · cost 12.40' === Unpack::bag_note( 'k7F3qZ01', 6.0, 12.4 ) && 'bag:k7F3qZ01' === Unpack::bag_note( 'k7F3qZ01' ) && 'bag:k7F3qZ01 · 2.5 in' === Unpack::bag_note( 'k7F3qZ01', 2.5 ) );
check( 'read back', array( 'key' => 'k7F3qZ01', 'inches' => 6.0, 'cost' => 12.4 ) === Unpack::parse_bag_note( 'bag:k7F3qZ01 · 6 in · cost 12.40' ) && null === Unpack::parse_bag_note( ' bag:k7F3qZ01' ) && null === Unpack::parse_bag_note( 'split from #3' ) && null === Unpack::parse_bag_note( 'bag:x' ) );
check( 'keys: letters and digits, 6 to 32', Unpack::key_ok( 'abcDEF12' ) && ! Unpack::key_ok( 'abc' ) && ! Unpack::key_ok( 'abc def1' ) && ! Unpack::key_ok( str_repeat( 'a', 33 ) ) );
check( 'a typed note that starts like a bag note gets a space in front (Tie::typed_note())', ' bag:abcdef12' === Tie::typed_note( 'bag:abcdef12' ) && 'a bag of food' === Tie::typed_note( 'a bag of food' ) );

echo "2. The Undo rule: the old answer for one arrival\n";
$ev = static function ( $id, $type, $qty, $note = '' ) {
	return array( 'id' => $id, 'type' => $type, 'qty' => $qty, 'note' => $note );
};
$fixtures = array(
	'one arrival, no split'               => array( $ev( 1, 'arrival', 4 ) ),
	'one arrival, a standing split'       => array( $ev( 1, 'arrival', 4 ), $ev( 2, 'move', 2, 'split to #9' ) ),
	'one arrival, the split undone'       => array( $ev( 1, 'arrival', 4 ), $ev( 2, 'move', 2, 'split to #9' ), $ev( 3, 'move', -2, 'undo of #2' ) ),
	'one arrival, a DOA, two splits'      => array( $ev( 1, 'arrival', 6 ), $ev( 2, 'loss', 1, 'doa' ), $ev( 3, 'move', 1, 'split to #8' ), $ev( 4, 'move', 2, 'split to #9 · bullying' ) ),
	'one arrival, a plain move'           => array( $ev( 1, 'arrival', 4 ), $ev( 2, 'move', null, '' ) ),
);
$same = true;
foreach ( $fixtures as $label => $events ) {
	if ( Unpack::arrival_undo_blocked( $events, 1 ) !== Front_Desk::split_on( $events ) ) {
		$same = false;
		echo "     differs: $label\n";
	}
}
check( 'every one-arrival group: arrival_undo_blocked() = split_on()', $same );
$two = array( $ev( 1, 'arrival', 3, 'bag:aaaaaa01' ), $ev( 2, 'move', 1, 'split to #9' ), $ev( 3, 'arrival', 2, 'bag:bbbbbb02' ) );
check( 'two bags, the first split 1 on: bag 2 can be given back (3 others ≥ 1 split)', false === Unpack::arrival_undo_blocked( $two, 3 ) );
check( '…bag 1 not: the split right after it is its own fish, and it still stands', true === Unpack::arrival_undo_blocked( $two, 1 ) );
$gone = array_merge( $two, array( $ev( 5, 'move', -1, 'undo of #2' ) ) );
check( '…once bag 1\'s split is undone, bag 1 may go', false === Unpack::arrival_undo_blocked( $gone, 1 ) );
$later = array( $ev( 1, 'arrival', 3, 'bag:aaaaaa01' ), $ev( 2, 'arrival', 2, 'bag:bbbbbb02' ), $ev( 3, 'move', 1, 'split to #9' ) );
check( 'a split made after bag 2: bag 2 may not go alone, bag 1 may (3 others ≥ 1 split)', true === Unpack::arrival_undo_blocked( $later, 2 ) && false === Unpack::arrival_undo_blocked( $later, 1 ) );
$later[] = $ev( 4, 'move', 3, 'split to #10' );
check( 'with 4 fish split on after bag 2: bag 1 (2 others < 4) may not go either', true === Unpack::arrival_undo_blocked( $later, 1 ) );

echo "3. A line's state\n";
check( 'waiting: nothing typed, typed received, a group with nothing in', 'waiting' === Unpack::line_state( array( 'qty_ordered' => 3, 'qty_received' => null ), 0 ) && 'waiting' === Unpack::line_state( array( 'qty_ordered' => 3, 'qty_received' => 3 ), 0 ) && 'waiting' === Unpack::line_state( array( 'qty_ordered' => 3, 'qty_received' => null, 'stay_id' => 9 ), 0 ) );
check( 'in: a group with fish arrived (short or more than ordered)', 'in' === Unpack::line_state( array( 'qty_ordered' => 3, 'qty_received' => 2, 'stay_id' => 9 ), 2 ) && 'in' === Unpack::line_state( array( 'qty_ordered' => 3, 'qty_received' => 5, 'stay_id' => 9 ), 5 ) );
check( 'none: did not come; a fish not ordered whose bag was taken back', 'none' === Unpack::line_state( array( 'qty_ordered' => 3, 'qty_received' => 0 ), 0 ) && 'none' === Unpack::line_state( array( 'qty_ordered' => 0, 'qty_received' => null, 'stay_id' => 9 ), 0 ) );
check( 'expected: the typed count, else ordered', 5 === Unpack::expected( array( 'qty_ordered' => 6, 'qty_received' => 5 ) ) && 6 === Unpack::expected( array( 'qty_ordered' => 6, 'qty_received' => null ) ) );

echo "4. The numbers of a bag\n";
$n = Unpack::check_numbers( array( 'qty' => 4, 'dead' => 1, 'parts' => array( array( 'tank' => 511, 'qty' => 0 ), array( 'tank' => 512, 'qty' => 1 ) ) ) );
check( 'the first tank takes the rest: 2 + 1', '' === $n['error'] && 2 === $n['parts'][0]['qty'] );
$n = Unpack::check_numbers( array( 'qty' => 2, 'dead' => 2, 'parts' => array() ) );
check( 'all dead: no tank needed', '' === $n['error'] && array() === $n['parts'] );
$n = Unpack::check_numbers( array( 'qty' => 2, 'dead' => 3, 'parts' => array() ) );
check( 'more dead than in the bag: refused', '' !== $n['error'] );
$n = Unpack::check_numbers( array( 'qty' => 2, 'dead' => 0, 'parts' => array( array( 'tank' => 511, 'qty' => 1 ), array( 'tank' => 511, 'qty' => 1 ) ) ) );
check( 'one tank twice: refused', false !== strpos( $n['error'], 'named twice' ) );
$n = Unpack::check_numbers( array( 'qty' => 0, 'dead' => 0, 'parts' => array() ) );
check( 'an empty bag: refused', '' !== $n['error'] );

echo "5. check_in() with the bag's options\n";
$store = new Fake_Store( array( 21 => 'Blonde Test Tang' ) );
$oid   = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-14', 'supplier' => 'Reef Supply Co', 'status' => 'ordered' ) ) );
$store->save_order_lines( $oid, Orders::normalize_lines( array( array( 'species' => 'Blonde Test Tang', 'qty_ordered' => 3, 'qty_received' => 3, 'qty_doa' => 1, 'unit_price' => 10, 'worth' => 40 ), array( 'species' => 'Test Goby', 'qty_ordered' => 4, 'qty_received' => 4, 'unit_price' => 5, 'worth' => 20 ) ) ) );
$lines = $store->order( $oid )['lines'];
$t511  = (int) $store->tank_by_number( 511 )['id'];
$t521  = (int) $store->tank_by_number( 521 )['id'];
$r     = Orders::check_in( $store, $store->order( $oid ), $today, $settings, array( 'actor_id' => 1 ), 8, array( 'only_line_ids' => array( (int) $lines[0]['id'] ), 'parts' => array( (int) $lines[0]['id'] => array( array( 'qty' => 1, 'tank_id' => $t511 ), array( 'qty' => 1, 'tank_id' => $t521 ) ) ), 'status' => false, 'arrival_note' => 'bag:abcdef12', 'expected' => true ) );
check( 'only that line: one group, the other line neither checked in nor counted as skipped', 1 === count( $r['created'] ) && 0 === $r['skipped'] && null === $store->order( $oid )['lines'][1]['stay_id'] );
check( 'into the bag\'s tanks: 511, a split of 1 to 521', 511 === $r['created'][0]['tank'] && 521 === $r['created'][0]['splits'][0]['tank'] );
$events = $store->events( $r['created'][0]['stay_id'] );
check( 'the arrival carries the bag\'s note; the DOA loss and its id come back', 'bag:abcdef12' === $events[0]['note'] && ! empty( $r['created'][0]['doa_event_id'] ) && 'loss' === $store->event( $r['created'][0]['doa_event_id'] )['type'] );
check( 'status false: the order stays ordered, its Received day filled', 'ordered' === $store->order( $oid )['status'] && $today === $store->order( $oid )['received_date'] );
$store2 = new Fake_Store( array( 21 => 'Blonde Test Tang' ) );
$oid2   = $store2->save_order( Orders::normalize_order( array( 'ref' => '2026-15', 'status' => 'ordered' ) ) );
$store2->save_order_lines( $oid2, Orders::normalize_lines( array( array( 'species' => 'Blonde Test Tang', 'qty_ordered' => 3, 'qty_received' => 3, 'qty_doa' => 1, 'unit_price' => 10, 'worth' => 40 ) ) ) );
$r2 = Orders::check_in( $store2, $store2->order( $oid2 ), $today, $settings, array( 'actor_id' => 1 ) );
$e2 = $store2->events( $r2['created'][0]['stay_id'] );
check( 'without the options: the arrival has no note, the order is received, doa_event_id is there', '' === $e2[0]['note'] && 'received' === $store2->order( $oid2 )['status'] && ! empty( $r2['created'][0]['doa_event_id'] ) && array( 'line_id', 'stay_id', 'species', 'qty', 'doa', 'tank', 'tank_id', 'event_id', 'splits', 'doa_event_id' ) === array_keys( $r2['created'][0] ) );

echo "The bag sheet's first tank when no Spa tank is empty (what the README says)\n";
$spa_full = array( array( 'id' => 1, 'number' => 511, 'building_id' => 5 ), array( 'id' => 2, 'number' => 512, 'building_id' => 5 ), array( 'id' => 3, 'number' => 611, 'building_id' => 6 ) );
check( 'every Spa tank holds fish: the lowest of the order\'s building (Tank 611 for building 600), even though it is full', 611 === Orders::pick_tank( $spa_full, array( 1, 2, 3 ), 6, null )['number'] );
check( '…and with no building on the order: the lowest Spa tank of all (Tank 511)', 511 === Orders::pick_tank( $spa_full, array( 1, 2, 3 ), null, null )['number'] );
check( 'an empty tank wins over a full one (the building first, then any)', 512 === Orders::pick_tank( $spa_full, array( 1, 3 ), 6, null )['number'] && 611 === Orders::pick_tank( $spa_full, array( 1 ), 6, null )['number'] );
$readme = (string) file_get_contents( dirname( __DIR__ ) . '/README.md' );
check( 'the README says what happens when no Spa tank is empty', false !== strpos( $readme, 'When no Spa tank is empty it' ) && false !== strpos( $readme, 'even when that tank already holds' ) );

fh_finish();
