<?php
/**
 * Fish already in tanks, tied to their fish order after the fact (Tie),
 * and the guard on "Check in received fish" — on the in-memory
 * Fake_Store:
 *
 *   1. the tie note (pure): encode / decode, only a real tie reads as one,
 *      a typed note never poses as one;
 *   2. the groups added by hand, as families (a group and what was split
 *      off it), and which lines they could be / likely are (pure);
 *   3. the count sentences (pure);
 *   4. the tie: what it writes and what it never writes, the refusals,
 *      the lock, a write that fails half way;
 *   5. the order's figures and stats count a tied group (DOA once);
 *   6. the Undo: everything back, idempotent, its refusals and words;
 *   7. the guard on Check in, and the day the check-in really uses;
 *   8. what customers see, the shop and the fish: unchanged (proof);
 *   9. the History's words and the "Fish already here" card;
 *  10. the AJAX op: capability, nonce, the request.
 *
 * Fish, names, numbers and dates are invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/tie-order-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Costing;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Stats;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tie;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

$GLOBALS['fh_now'] = '2026-12-12 09:00:00';
$today             = '2026-12-12';
$settings          = Settings::get();
$base              = array( 'actor_id' => 8, 'source' => 'manual' );

if ( ! class_exists( Tie::class ) ) {
	check( 'class Tie exists (class-tie.php)', false );
	fh_finish();
}

/**
 * A hand group: a stay that is not on any order line, with its arrival.
 */
function fh_hand( Fake_Store $store, $product, $species, $size, $qty, $tank_number, $received, $source = 'existing', array $more = array() ) {
	global $today, $settings;
	$tank = $store->tank_by_number( $tank_number );
	$id   = $store->create_stay(
		array_merge(
			array(
				'product_id'   => $product,
				'species'      => $species,
				'size_slug'    => $size,
				'size_label'   => $size ? strtoupper( $size ) : null,
				'checkin_date' => $received,
				'tank_id'      => (int) $tank['id'],
				'source'       => $source,
			),
			$more
		)
	);
	$store->record_event(
		$id,
		array(
			'type'       => 'arrival',
			'qty'        => $qty,
			'to_tank_id' => (int) $tank['id'],
			'note'       => null === $received ? Replay::NOTE_ARRIVED_UNKNOWN : '',
			'event_at'   => null === $received ? gmdate( 'Y-m-d H:i:s' ) : Store::site_noon_utc( $received ),
			'actor_id'   => 8,
			'source'     => $source,
		),
		$today,
		$settings
	);
	return $id;
}

function fh_stay( Fake_Store $store, $id ) {
	global $today, $settings;
	return $store->stay( (int) $id, $today, $settings );
}

function fh_line( Fake_Store $store, $id ) {
	foreach ( $store->lines as $row ) {
		if ( (int) $row['id'] === (int) $id ) {
			return $row;
		}
	}
	return null;
}

/**
 * The world: one order of three lines, four groups added by hand.
 */
function fh_world() {
	global $today, $settings, $base;
	$store = new Fake_Store( array( 12 => 'Test Tang', 13 => 'Test Goby', 14 => 'Test Blenny' ) );
	$o     = $store->save_order(
		Orders::normalize_order(
			array(
				'ref'           => '2026-3',
				'supplier'      => 'Test Ocean Co',
				'origin'        => 'Test Island',
				'order_date'    => '2026-11-20',
				'received_date' => '2026-12-01',
				'status'        => 'ordered',
				'cost_mode'     => 'box',
				'boxes'         => 1,
				'import_fees'   => 50,
			)
		)
	);
	$store->save_order_lines(
		$o,
		Orders::normalize_lines(
			array(
				array( 'species' => 'Test Tang', 'size_slug' => 'm', 'size_label' => 'M', 'qty_ordered' => 6, 'qty_received' => 6, 'qty_doa' => 1, 'unit_price' => 20, 'per_box' => 10 ),
				array( 'species' => 'Test Goby', 'qty_ordered' => 3, 'qty_received' => 3, 'qty_doa' => 0, 'unit_price' => 8, 'per_box' => 10 ),
				array( 'species' => 'Test Blenny', 'qty_ordered' => 4, 'qty_received' => 4, 'qty_doa' => 0, 'unit_price' => 5, 'per_box' => 10 ),
			)
		)
	);
	$ids = array_column( $store->order( $o )['lines'], 'id' );
	$w   = array(
		'store' => $store,
		'order' => $o,
		'tang'  => $ids[0],
		'goby'  => $ids[1],
		'blen'  => $ids[2],
	);
	// The tang, 5 of the 6 (one died in the bag), added as already here, then 2 split off into another tank.
	$w['h1'] = fh_hand( $store, 12, 'Test Tang', 'm', 5, 121, '2026-12-01', 'existing', array( 'supplier' => 'Test Reef Co' ) );
	$split   = $store->split_stay( fh_stay( $store, $w['h1'] ), 2, $store->tank_by_number( 122 ), $base, $today, $settings );
	$w['c1'] = (int) $split['stay_id'];
	// The goby, on the phone's Arrival, the day after.
	$w['h2'] = fh_hand( $store, 13, 'Test Goby', null, 3, 311, '2026-12-02', 'qr' );
	// A tang in another size, received day unknown: could be, never likely.
	$w['h3'] = fh_hand( $store, 12, 'Test Tang', 'l', 2, 123, null );
	// An old goby, long before the order was placed: never offered for this order.
	$w['h4'] = fh_hand( $store, 13, 'Test Goby', null, 4, 312, '2026-01-05' );
	return $w;
}

/* ================================================================== */
echo "1. The tie note (pure)\n";

$note = Tie::encode( array( 'order' => 3, 'line' => 7, 'members' => array( 45, 52 ), 'own' => true ) );
check( 'a tie note starts with "tied:" and is JSON', 0 === strpos( $note, Tie::NOTE ) && is_array( json_decode( substr( $note, strlen( Tie::NOTE ) ), true ) ) );
$data = Tie::decode( $note );
check( 'decode reads it back: version 1, the order, the line, the members', is_array( $data ) && 1 === $data['v'] && 3 === $data['order'] && 7 === $data['line'] && array( 45, 52 ) === $data['members'] && true === $data['own'] );
check( 'Tie::is_note', Tie::is_note( $note ) && ! Tie::is_note( 'tied: my notes' ) && ! Tie::is_note( 'sale_ready:2026-12-20' ) && ! Tie::is_note( '' ) );
check( 'a "tie" with no line, no order or members that are not numbers is no tie', null === Tie::decode( 'tied:{"v":1,"order":3,"members":[45]}' ) && null === Tie::decode( 'tied:{"v":1,"order":3,"line":7,"members":["x"]}' ) && null === Tie::decode( 'tied:{"v":2,"order":3,"line":7,"members":[45]}' ) && null === Tie::decode( 'tied:{"v":1,"order":3,"line":7,"members":[]}' ) );
check( 'a typed note that starts like a tie is kept from posing as one', 0 !== strpos( Tie::typed_note( $note ), Tie::NOTE ) && 0 !== strpos( Tie::typed_note( 'tied with #5' ), Tie::NOTE_WITH ) && 'feeding well' === Tie::typed_note( 'feeding well' ) );
check( 'a member\'s note points at the tie entry', 12 === Tie::member_of( Tie::NOTE_WITH . '12' ) && 0 === Tie::member_of( 'tied with #x' ) && 0 === Tie::member_of( 'hello' ) );

/* ================================================================== */
echo "2. Groups added by hand, as families, and which lines they could be (pure)\n";

$w     = fh_world();
$store = $w['store'];
$hand  = $store->hand_stays( $today, $settings );
check( 'hand_stays: every group with fish that is on no fish order line', array( $w['h4'], $w['h3'], $w['h2'], $w['c1'], $w['h1'] ) === array_map( 'intval', array_column( $hand, 'id' ) ) );
$fam = Tie::families( $hand );
check( 'families: the split-off goes with the group it came from', isset( $fam[ $w['h1'] ] ) && array( $w['h1'], $w['c1'] ) === $fam[ $w['h1'] ]['members'] && ! isset( $fam[ $w['c1'] ] ) );
check( 'a family\'s fish: arrived = the head\'s arrival (5), alive in both tanks (3 + 2)', 5 === $fam[ $w['h1'] ]['arrived'] && 5 === $fam[ $w['h1'] ]['live'] && $store->tank_by_number( 121 )['id'] === $fam[ $w['h1'] ]['tank_id'] );
$orphan = Tie::families( array_values( array_filter( $hand, static function ( $s ) use ( $w ) { return (int) $s['id'] !== $w['h1']; } ) ) );
check( 'a split-off whose group is not in the list (cut off by the limit) is not offered alone', ! isset( $orphan[ $w['c1'] ] ) );

$order = $store->order( $w['order'] );
$panel = Tie::panel( $order, $fam, $store->fish_product_names(), $today );
$by    = array();
foreach ( $panel['lines'] as $row ) {
	$by[ $row['id'] ] = $row;
}
$heads = static function ( $row ) {
	return array_map( 'intval', array_column( $row['could'], 'head' ) );
};
check( 'the tang line: the tang group of its size first and ticked; the other size could be, not ticked', array( $w['h1'], $w['h3'] ) === $heads( $by[ $w['tang'] ] ) && $by[ $w['tang'] ]['could'][0]['likely'] && $by[ $w['tang'] ]['could'][0]['ticked'] && ! $by[ $w['tang'] ]['could'][1]['likely'] && ! $by[ $w['tang'] ]['could'][1]['ticked'] );
check_contains( 'why the other size is not ticked: its size, and its Received day unknown', 'size L here, the line is M', $by[ $w['tang'] ]['could'][1]['why'] );
check_contains( 'the Received day unknown is said', 'Received day unknown', $by[ $w['tang'] ]['could'][1]['why'] );
check( 'the goby line: the goby received the day after the order, ticked; the old goby (January) is not offered', array( $w['h2'] ) === $heads( $by[ $w['goby'] ] ) && $by[ $w['goby'] ]['could'][0]['ticked'] );
check( 'the blenny line: nothing looks like it', array() === $heads( $by[ $w['blen'] ] ) && '' !== $by[ $w['blen'] ]['note'] );
check( 'Another group…: every group added by hand that is on no order, by family', array( $w['h4'], $w['h3'], $w['h2'], $w['h1'] ) === array_map( 'intval', array_keys( $panel['others'] ) ) );
check_contains( 'a family\'s words: its fish, its tanks and the split-off', '+ 2 split off into Tank 122', $panel['others'][ $w['h1'] ] );
$looks = Tie::looks_here( $order, $fam, $store->fish_product_names(), $today );
check( 'the guard: the lines whose fish could already be in tanks — tang and goby, not the blenny', array( $w['tang'], $w['goby'] ) === array_map( 'intval', array_keys( $looks ) ) && in_array( $w['h3'], $looks[ $w['tang'] ], true ) );
// Could be, by name, with another product; any size.
$lineish = array( 'id' => 99, 'species' => 'test tang', 'size_slug' => 's', 'qty_received' => 2 );
check( 'could be: same name, any size; a "??" line is never guessed from a named group', Tie::could_be( $lineish, $fam[ $w['h1'] ], $order, null, $today ) && ! Tie::could_be( array_merge( $lineish, array( 'needs_id' => true, 'species' => '?? small tang' ) ), $fam[ $w['h1'] ], $order, null, $today ) );
check( 'never: a group made before the order was placed', ! Tie::could_be( array( 'species' => 'Test Goby', 'qty_received' => 3 ), $fam[ $w['h4'] ], $order, 13, $today ) );
check( 'never: a group put in a tank more than 60 days after the order arrived (an old order does not list every later group)', ! Tie::could_be( array( 'species' => 'Test Tang', 'qty_received' => 3 ), $fam[ $w['h1'] ], array( 'order_date' => '2026-06-01', 'received_date' => '2026-06-10' ), 12, $today ) && '2026-08-09' === Tie::upper_bound( array( 'received_date' => '2026-06-10' ) ) );
check( 'an order with no order date: 60 days before its Received date is the line', Tie::lower_bound( array( 'order_date' => null, 'received_date' => '2026-12-01', 'created_at' => '2026-11-01 10:00:00' ) ) === '2026-10-02' && Tie::lower_bound( array( 'order_date' => null, 'received_date' => null, 'created_at' => '2026-11-01 10:00:00' ) ) === '2026-09-02' );
// Two lines of one fish, the group unsized: likely for neither (size), never pre-ticked.
$two = $order;
$two['lines'][] = array_merge( $order['lines'][0], array( 'id' => 999, 'size_slug' => 'l', 'size_label' => 'L', 'sort' => 9 ) );
$p2  = Tie::panel( $two, $fam, $store->fish_product_names(), $today );
foreach ( $p2['lines'] as $row ) {
	if ( 999 === (int) $row['id'] ) {
		check( 'the L line: the L tang is likely but its Received day is unknown — not ticked', array( $w['h1'], $w['h3'] ) === $heads( $row ) && ! $row['could'][1]['ticked'] );
	}
}

/* ================================================================== */
echo "3. The count sentences (pure)\n";

check_contains( 'fits: what went into tanks', '5 fish in the ticked group', Tie::count_text( 6, 1, 5, 1 ) );
check_contains( 'fits too when every received fish went in (the dead one logged on the group)', 'fits', Tie::count_text( 6, 1, 6, 1 ) );
check_contains( 'more', 'more than the 6 this line received', Tie::count_text( 6, 1, 7, 1 ) );
check_contains( 'fewer', '3 more may stand in another group', Tie::count_text( 6, 1, 2, 1 ) );
check_contains( 'two groups for one line', '2 groups for this line', Tie::count_text( 3, 0, 3, 2 ) );
$fx = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/tie-counts.json' ), true );
check( 'the page\'s script and the server share the count templates (fixtures/tie-counts.json)', is_array( $fx ) && $fx['words'] === Tie::count_words() && Tie::count_words() === Tie::js_words()['tieCount'] );
$fx_ok = true;
foreach ( (array) $fx['cases'] as $c ) {
	if ( Tie::count_text( $c['received'], $c['doa'], $c['total'], $c['groups'] ) !== $c['text'] || Tie::count_kind( $c['received'], $c['doa'], $c['total'] ) !== $c['kind'] ) {
		$fx_ok = false;
	}
}
foreach ( (array) $fx['days'] as $c ) {
	if ( array( 'ymd' => $c['ymd'], 'why' => $c['why'] ) !== Tie::checkin_day( $c['received'], $c['today'] ) ) {
		$fx_ok = false;
	}
}
check( 'every count sentence and check-in day of the fixture, as the server says it', $fx_ok );
check_same( 'the kind', array( 'fits', 'fits', 'more', 'fewer', 'none' ), array( Tie::count_kind( 6, 1, 5 ), Tie::count_kind( 6, 1, 6 ), Tie::count_kind( 6, 1, 7 ), Tie::count_kind( 6, 1, 2 ), Tie::count_kind( 6, 1, 0 ) ) );

/* ================================================================== */
echo "4. The tie\n";

$w     = fh_world();
$store = $w['store'];
$store->update_order_fields( $w['order'], array( 'sale_date' => '2026-12-20' ) );
$rows_before   = $store->stays;
$events_before = $store->events;
$lines_before  = $store->lines;
$orders_before = $store->orders;
$opts_before   = $GLOBALS['fh_options'];

$res = Tie::tie( $store, $w['order'], array( $w['tang'] => array( $w['h1'] ), $w['goby'] => array( $w['h2'] ) ), $base, $today, $settings );
check( 'two groups tied, nothing refused', '' === $res['error'] && 2 === count( $res['tied'] ) && array() === $res['refused'], fh_test_export( $res ) );
check_contains( 'the message names the groups and lines', '2 groups tied to fish order 2026-3', $res['message'] );
check_contains( 'and where each Undo is', 'Undo', $res['message'] );
$resolved = Orders::resolve( $store->order( $w['order'] ), Orders::figures_for( $store, array( $w['h1'], $w['h2'] ) ) );
$landed   = Costing::cents( $resolved['lines'][0]['landed_per_fish'] );
$s1       = $store->stays[ $w['h1'] ];
$sc       = $store->stays[ $w['c1'] ];
check( 'the group and its split-off carry the line, the supplier, the ref and the landed cost per fish', $w['tang'] === (int) $s1['order_line_id'] && $w['tang'] === (int) $sc['order_line_id'] && 'Test Ocean Co' === $s1['supplier'] && '2026-3' === $s1['order_ref'] && '2026-3' === $sc['order_ref'] && abs( (float) $s1['landed_cost'] - (float) $landed ) < 0.001 && null !== $landed );
check( 'the line counts the group as its own, in the tank with the most fish', $w['h1'] === (int) fh_line( $store, $w['tang'] )['stay_id'] && (int) $store->tank_by_number( 121 )['id'] === (int) fh_line( $store, $w['tang'] )['tank_id'] );
$new_events = array_diff_key( $store->events, $events_before );
check( 'History: one entry per group — the tie on the head, a pointer on the split-off, nothing but notes', 3 === count( $new_events ) && array( 'note' ) === array_values( array_unique( array_column( $new_events, 'type' ) ) ) );
$e1 = null;
foreach ( $new_events as $ev ) {
	if ( (int) $ev['stay_id'] === $w['h1'] ) {
		$e1 = $ev;
	}
}
check( 'the head\'s entry is the tie; the split-off\'s points at it', $e1 && Tie::is_note( $e1['note'] ) && in_array( Tie::member_note( $e1['id'], $w['h1'] ), array_column( $new_events, 'note' ), true ) );
$d1 = Tie::decode( $e1['note'] );
check( 'the tie keeps what was there before: supplier typed by hand, no ref, no cost; the line had no group and no tank', 'Test Reef Co' === $d1['before'][ $w['h1'] ]['supplier'] && null === $d1['before'][ $w['h1'] ]['order_ref'] && null === $d1['before'][ $w['h1'] ]['landed_cost'] && true === $d1['own'] && null === $d1['line_stay_before'] && null === $d1['line_tank_before'] );
// Never written by a tie.
$same_cols = true;
foreach ( $rows_before as $id => $row ) {
	foreach ( $row as $key => $value ) {
		if ( in_array( $key, array( 'order_line_id', 'supplier', 'order_ref', 'landed_cost', 'updated_at' ), true ) ) {
			continue;
		}
		if ( $store->stays[ $id ][ $key ] !== $value ) {
			$same_cols = false;
			echo "       changed: #$id $key\n";
		}
	}
}
check( 'the fish do not move: tank, counts, Received / Finished QT / own Ready to ship days, status, product, size, source — every other column as it was', $same_cols );
check( 'the order row: as it was (status, dates, money)', $orders_before === $store->orders );
$line_same = true;
foreach ( $lines_before as $id => $row ) {
	foreach ( $row as $key => $value ) {
		if ( in_array( $id, array( $w['tang'], $w['goby'] ), true ) && in_array( $key, array( 'stay_id', 'tank_id' ), true ) ) {
			continue;
		}
		if ( $store->lines[ $id ][ $key ] !== $value ) {
			$line_same = false;
		}
	}
}
check( 'the lines: only the group and tank link of the two tied lines changed', $line_same );
check( 'no option written', $opts_before === $GLOBALS['fh_options'] );

// The same press again: nothing more.
$again = Tie::tie( $store, $w['order'], array( $w['tang'] => array( $w['h1'] ) ), $base, $today, $settings );
check( 'a second press with the same ticks ties nothing', 0 === count( $again['tied'] ) && 1 === count( $again['refused'] ) );
check_contains( 'and says why', 'already tied to fish order 2026-3', $again['refused'] );

// Refusals.
$w2    = fh_world();
$s2    = $w2['store'];
$ref   = Tie::tie( $s2, $w2['order'], array( $w2['tang'] => array( $w2['h1'] ), $w2['goby'] => array( $w2['h1'] ) ), $base, $today, $settings );
check( 'one group ticked on two lines: refused on both', 0 === count( $ref['tied'] ) && 2 === count( $ref['refused'] ) );
check_contains( 'and said', 'ticked on two lines', $ref['refused'] );
$ref = Tie::tie( $s2, $w2['order'], array( 555 => array( $w2['h1'] ) ), $base, $today, $settings );
check_contains( 'a line of another order: refused', 'not a line of this order', $ref['refused'] );
$ref = Tie::tie( $s2, $w2['order'], array( $w2['tang'] => array( $w2['c1'] ) ), $base, $today, $settings );
check_contains( 'a split-off on its own: refused (its family ties as one)', 'split off group #' . $w2['h1'], $ref['refused'] );
$s2->lines[ $w2['blen'] ]['qty_received'] = 0;
$ref = Tie::tie( $s2, $w2['order'], array( $w2['blen'] => array( $w2['h3'] ) ), $base, $today, $settings );
check_contains( 'nothing received on the line: refused', 'received no fish', $ref['refused'] );
// The lock.
$s2->locks[ Tie::LOCK ] = true;
$busy = Tie::tie( $s2, $w2['order'], array( $w2['tang'] => array( $w2['h1'] ) ), $base, $today, $settings );
check( 'another request holds the lock: nothing tied, said plainly', '' !== $busy['error'] && null === $s2->stays[ $w2['h1'] ]['order_line_id'] );
check_contains( 'the words', 'Try again in a moment', $busy['error'] );
unset( $s2->locks[ Tie::LOCK ] );
$s2->has_locks = false;
$nolock        = Tie::tie( $s2, $w2['order'], array( $w2['tang'] => array( $w2['h1'] ) ), $base, $today, $settings );
check( 'a database that cannot lock: the tie goes on (the conditional write is the guard)', 1 === count( $nolock['tied'] ) );
$s2->has_locks = true;
// A group tied to another order meanwhile (two pages at once): the conditional write refuses it.
$w3                 = fh_world();
$s3                 = $w3['store'];
$s3->claim_race_ids = array( $w3['h1'] => 777 ); // Another order's line takes the group between the read and the write.
$race               = Tie::tie( $s3, $w3['order'], array( $w3['tang'] => array( $w3['h1'] ) ), $base, $today, $settings );
check( 'tied elsewhere between the read and the write: refused, nothing of ours written', 0 === count( $race['tied'] ) && 777 === (int) $s3->stays[ $w3['h1'] ]['order_line_id'] && null === $s3->stays[ $w3['c1'] ]['order_line_id'] && null === fh_line( $s3, $w3['tang'] )['stay_id'] );
$tie_notes = array_filter( $s3->events, static function ( $e ) { return Tie::is_note( $e['note'] ); } );
$undone    = array_filter( $s3->events, static function ( $e ) { return 0 === strpos( $e['note'], Replay::NOTE_UNDO ); } );
check( 'its History entry is written first and taken back at once (no tie without its Undo, no Undo left for nothing)', 1 === count( $tie_notes ) && 1 === count( $undone ) );
// A write that fails half way.
$w4               = fh_world();
$s4               = $w4['store'];
$s4->fail_set_line_stay = true;
$half             = Tie::tie( $s4, $w4['order'], array( $w4['tang'] => array( $w4['h1'] ) ), $base, $today, $settings );
check( 'the line could not be linked: the group and its split-off are put back exactly', 0 === count( $half['tied'] ) && null === $s4->stays[ $w4['h1'] ]['order_line_id'] && 'Test Reef Co' === $s4->stays[ $w4['h1'] ]['supplier'] && null === $s4->stays[ $w4['c1'] ]['order_line_id'] );
check_contains( 'and said', 'could not be tied. Nothing was changed', $half['refused'] );

/* ================================================================== */
echo "5. The order's figures count a tied group — DOA once\n";

$resolved = Admin_Workbook::resolve_order( $store, $store->order( $w['order'] ) );
$tang     = $resolved['lines'][0];
check( 'tang: linked, DOA 1 (died in the bag), survived 5, alive 5 (both tanks)', $tang['linked'] && 1 === $tang['doa'] && 5 === $tang['survived'] && 5 === $tang['live'], fh_test_export( array( $tang['doa'], $tang['survived'], $tang['live'] ) ) );
// A check-in of the same fish gives the same figures.
$wc     = fh_world();
$sc_    = $wc['store'];
foreach ( array( 'h1', 'c1', 'h2', 'h3', 'h4' ) as $k ) {
	unset( $sc_->stays[ $wc[ $k ] ] );
}
$sc_->events = array();
Orders::check_in( $sc_, $sc_->order( $wc['order'] ), $today, $settings, $base );
$checked = Admin_Workbook::resolve_order( $sc_, $sc_->order( $wc['order'] ) );
check( 'the same numbers as a check-in of these fish: DOA, survived, the DOA cost of the line', $checked['lines'][0]['doa'] === $tang['doa'] && $checked['lines'][0]['survived'] === $tang['survived'] && abs( (float) $checked['lines'][0]['doa_cost'] - (float) $tang['doa_cost'] ) < 0.001, fh_test_export( array( $checked['lines'][0]['doa'], $checked['lines'][0]['survived'], $checked['lines'][0]['doa_cost'], $tang['doa_cost'] ) ) );
// The other shape: every received fish put in, the dead one logged on the phone as DOA.
$w5 = fh_world();
$s5 = $w5['store'];
$h6 = fh_hand( $s5, 14, 'Test Blenny', null, 4, 313 - 1, '2026-12-01' );
$s5->record_event( $h6, array( 'type' => 'loss', 'qty' => 1, 'note' => 'doa', 'event_at' => Store::site_noon_utc( '2026-12-01' ), 'source' => 'qr' ), $today, $settings );
$s5->lines[ $w5['blen'] ]['qty_doa'] = 1;
$r5 = Tie::tie( $s5, $w5['order'], array( $w5['blen'] => array( $h6 ) ), $base, $today, $settings );
$b5 = Admin_Workbook::resolve_order( $s5, $s5->order( $w5['order'] ) )['lines'][2];
check( 'all 4 put in, 1 logged "dead on arrival": DOA 1, never 2; survived 3', 1 === count( $r5['tied'] ) && 1 === $b5['doa'] && 3 === $b5['survived'], fh_test_export( array( $b5['doa'], $b5['survived'] ) ) );
// Two groups for one line: arrived adds up; a split-off's does not.
$w6  = fh_world();
$s6  = $w6['store'];
$h7  = fh_hand( $s6, 12, 'Test Tang', 'm', 1, 321, '2026-12-01' );
$r6  = Tie::tie( $s6, $w6['order'], array( $w6['tang'] => array( $w6['h1'], $h7 ) ), $base, $today, $settings );
$t6  = Admin_Workbook::resolve_order( $s6, $s6->order( $w6['order'] ) )['lines'][0];
check( 'two groups for the tang line (5 + 1): survived 6, alive 6, DOA 0 — the second group is not "own"', 2 === count( $r6['tied'] ) && 6 === $t6['survived'] && 6 === $t6['live'] && 0 === $t6['doa'], fh_test_export( array( $t6['survived'], $t6['live'], $t6['doa'] ) ) );
$n7 = null;
foreach ( $s6->events as $ev ) {
	if ( (int) $ev['stay_id'] === $h7 && Tie::is_note( $ev['note'] ) ) {
		$n7 = Tie::decode( $ev['note'] );
	}
}
check( 'the second group\'s tie is not the line\'s own', $n7 && false === $n7['own'] && $w6['h1'] === (int) fh_line( $s6, $w6['tang'] )['stay_id'] );
// Stats per batch and the order's day.
$stats = Stats::build( Admin_Workbook::resolved_orders( $store ) );
$whole = Admin_Workbook::resolve_order( $store, $store->order( $w['order'] ) );
check( 'stats per batch count the tied fish: the order\'s row reads the resolved figures (survived 5 + 3 from the tanks)', isset( $stats['orders'][0]['survived'] ) && (int) $stats['orders'][0]['survived'] === (int) $whole['costing']['survived'] && 1 === (int) $whole['costing']['doa'] && 5 === (int) $whole['lines'][0]['survived'] && 3 === (int) $whole['lines'][1]['survived'], fh_test_export( $stats['orders'][0] ?? array() ) );
$h1now = fh_stay( $store, $w['h1'] );
$h2now = fh_stay( $store, $w['h2'] );
check( 'the order\'s Ready to ship day (12-20-26) now applies to the tied groups', '2026-12-20' === $h1now['batch_sale_date'] && '2026-12-20' === $h2now['batch_sale_date'] && $w['order'] === (int) $h1now['batch_order_id'] );
check( 'the "On sale" counts see them', 3 === (int) ( $store->batch_sale_counts()[ $w['order'] ]['open'] ?? 0 ) );
// The check-in skips the tied lines.
$store->lines[ $w['blen'] ]['qty_received'] = 4;
$after = Orders::check_in( $store, $store->order( $w['order'] ), $today, $settings, $base );
check( 'Check in after the tie: only the blenny (the tied lines are skipped)', 1 === count( $after['created'] ) && $w['blen'] === $after['created'][0]['line_id'] && 2 === $after['skipped'] );

/* ================================================================== */
echo "6. The Undo\n";

$w     = fh_world();
$store = $w['store'];
$store->update_order_fields( $w['order'], array( 'sale_date' => '2026-12-20' ) );
$snap_stays = $store->stays;
$snap_lines = $store->lines;
$res        = Tie::tie( $store, $w['order'], array( $w['tang'] => array( $w['h1'] ) ), $base, $today, $settings );
$e1         = null;
foreach ( $store->events as $ev ) {
	if ( Tie::is_note( $ev['note'] ) ) {
		$e1 = $store->event( $ev['id'] );
	}
}
// A split made after the tie goes with the family.
$split2 = $store->split_stay( fh_stay( $store, $w['h1'] ), 1, $store->tank_by_number( 123 ), $base, $today, $settings );
$late   = (int) $split2['stay_id'];
check( 'a split made after the tie carries the line (as every split does)', $w['tang'] === (int) $store->stays[ $late ]['order_line_id'] );
$u = Tie::undo( $store, fh_stay( $store, $w['h1'] ), $e1, $base, $today, $settings );
check( 'Undo: done', '' === $u['error'] && $u['ok'], fh_test_export( $u ) );
check_contains( 'its words', 'Tie to fish order 2026-3 taken back', $u['message'] );
$exact = true;
foreach ( $snap_stays as $id => $row ) {
	foreach ( $row as $key => $value ) {
		if ( 'updated_at' === $key || ( $id === $w['h1'] && in_array( $key, array( 'qty_live' ), true ) ) ) {
			continue; // The later split moved a fish: that is the split's, not the tie's.
		}
		if ( $store->stays[ $id ][ $key ] !== $value ) {
			$exact = false;
			echo "       differs: #$id $key\n";
		}
	}
}
check( 'every column of every group back as before the tie (supplier typed by hand again, no ref, no cost, no line)', $exact );
check( 'the split made after the tie is untied too', null === $store->stays[ $late ]['order_line_id'] );
check( 'the line: no group, no tank — as before', $snap_lines[ $w['tang'] ]['stay_id'] === $store->lines[ $w['tang'] ]['stay_id'] && $snap_lines[ $w['tang'] ]['tank_id'] === $store->lines[ $w['tang'] ]['tank_id'] );
$u2 = Tie::undo( $store, fh_stay( $store, $w['h1'] ), $e1, $base, $today, $settings );
check( 'a second Undo: "Already undone."', 'Already undone.' === $u2['error'] );
check( 'the History keeps both: the tie and its undo', Replay::is_undone( fh_stay( $store, $w['h1'] )['events'], (int) $e1['id'] ) );
// Through the History tab's request (Admin::stay_undo()).
$w     = fh_world();
$store = $w['store'];
Tie::tie( $store, $w['order'], array( $w['tang'] => array( $w['h1'] ) ), $base, $today, $settings );
foreach ( $store->events as $ev ) {
	if ( Tie::is_note( $ev['note'] ) ) {
		$e1 = $store->event( $ev['id'] );
	}
	if ( Tie::member_of( $ev['note'] ) > 0 ) {
		$em = $store->event( $ev['id'] );
	}
}
$out = Admin::stay_undo( $store, fh_stay( $store, $w['c1'] ), $em, $base, $today, $settings );
check_contains( 'the split-off\'s pointer has no Undo of its own: it says where the Undo is', 'History entry of group #' . $w['h1'], $out['error'] );
// A field typed by hand after the tie is kept, and said.
$store->update_stay_fields( $w['h1'], array( 'supplier' => 'Test Lagoon Co' ) );
$out = Admin::stay_undo( $store, fh_stay( $store, $w['h1'] ), $e1, $base, $today, $settings );
check( 'Undo through the History tab', '' === $out['error'] && null === $store->stays[ $w['h1'] ]['order_line_id'] );
check( 'a supplier typed after the tie stays; the split-off, untouched since, gets its own back', 'Test Lagoon Co' === $store->stays[ $w['h1'] ]['supplier'] && 'Test Reef Co' === $store->stays[ $w['c1'] ]['supplier'] );
check_contains( 'and it is said', 'keeps the supplier typed after the tie: Test Lagoon Co', $out['message'] );
// A landed cost read back as "12.40" is the 12.4 the tie wrote.
check( 'money compares to the cent, text trimmed, empty = none', Tie::same_value( '12.40', 12.4, 'landed_cost' ) && Tie::same_value( '', null, 'supplier' ) && Tie::same_value( ' Test Ocean Co ', 'Test Ocean Co', 'supplier' ) && ! Tie::same_value( '12.41', 12.4, 'landed_cost' ) );
// Its own day dropped after the tie: the Undo names it.
$w     = fh_world();
$store = $w['store'];
$store->update_order_fields( $w['order'], array( 'sale_date' => '2026-12-20' ) );
$store->record_event( $w['h2'], array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . '2026-12-18' ), $today, $settings );
$res = Tie::tie( $store, $w['order'], array( $w['goby'] => array( $w['h2'] ) ), $base, $today, $settings );
check_contains( 'a group with its own day keeps it; the message says so and how to drop it', 'keeps its own Ready to ship day 12-18-26', $res['message'] );
check_contains( 'the button\'s words', 'Use the fish order\'s date', $res['message'] );
$store->record_event( $w['h2'], array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY ), $today, $settings );
foreach ( $store->events as $ev ) {
	if ( Tie::is_note( $ev['note'] ) ) {
		$e2 = $store->event( $ev['id'] );
	}
}
$u = Tie::undo( $store, fh_stay( $store, $w['h2'] ), $e2, $base, $today, $settings );
check_contains( 'Undo after "Use the fish order\'s date": says the own day was dropped after the tie', 'own Ready to ship day 12-18-26 was dropped after the tie', $u['message'] );
// Two ties on one line: the line's own is undone last.
$w     = fh_world();
$store = $w['store'];
$h7    = fh_hand( $store, 12, 'Test Tang', 'm', 1, 321, '2026-12-01' );
Tie::tie( $store, $w['order'], array( $w['tang'] => array( $w['h1'], $h7 ) ), $base, $today, $settings );
foreach ( $store->events as $ev ) {
	if ( Tie::is_note( $ev['note'] ) ) {
		$en[ (int) $ev['stay_id'] ] = $store->event( $ev['id'] );
	}
}
$u = Tie::undo( $store, fh_stay( $store, $w['h1'] ), $en[ $w['h1'] ], $base, $today, $settings );
check_contains( 'the line\'s own tie while another one stands: refused, and said', 'Group #' . $h7 . ' is tied to this line too', $u['error'] );
$u = Tie::undo( $store, fh_stay( $store, $h7 ), $en[ $h7 ], $base, $today, $settings );
check( 'the other one first: done; the line keeps its own', '' === $u['error'] && null === $store->stays[ $h7 ]['order_line_id'] && $w['h1'] === (int) fh_line( $store, $w['tang'] )['stay_id'] );
// The undo marker could not be written: Undo is still offered and does nothing twice.
$w     = fh_world();
$store = $w['store'];
Tie::tie( $store, $w['order'], array( $w['goby'] => array( $w['h2'] ) ), $base, $today, $settings );
foreach ( $store->events as $ev ) {
	if ( Tie::is_note( $ev['note'] ) ) {
		$e3 = $store->event( $ev['id'] );
	}
}
$store->fail_notes = true;
$u                 = Tie::undo( $store, fh_stay( $store, $w['h2'] ), $e3, $base, $today, $settings );
$store->fail_notes = false;
check( 'fields back even when the marker is not written', null === $store->stays[ $w['h2'] ]['order_line_id'] && null === fh_line( $store, $w['goby'] )['stay_id'] );
check( 'the tie no longer counts (in force = not undone AND the group still on its line)', ! Tie::in_force( $e3, fh_stay( $store, $w['h2'] )['events'], null ) );
$u = Tie::undo( $store, fh_stay( $store, $w['h2'] ), $e3, $base, $today, $settings );
check( 'Undo again: no false "kept" words, the marker written now', '' === $u['error'] && false === strpos( $u['message'], 'keeps' ) && Replay::is_undone( fh_stay( $store, $w['h2'] )['events'], (int) $e3['id'] ) );
// A duplicate check-in undone first, then the tie (the line's link is not lost for good).
$w     = fh_world();
$store = $w['store'];
$ci    = Orders::check_in( $store, $store->order( $w['order'] ), $today, $settings, $base, Costing::DEFAULT_PER_BOX, array( 'skip_line_ids' => array( $w['goby'], $w['blen'] ) ) );
$dup   = (int) $ci['created'][0]['stay_id'];
$blocked = Tie::tie( $store, $w['order'], array( $w['tang'] => array( $w['h1'] ) ), $base, $today, $settings );
check_contains( 'a line checked in from the order whose group still holds fish: refused, with the way out', 'undo #' . $dup . '\'s entries on the History tab first', $blocked['refused'] );
foreach ( array_reverse( fh_stay( $store, $dup )['events'] ) as $ev ) {
	if ( ! Replay::is_reversal( $ev ) ) {
		Admin::stay_undo( $store, fh_stay( $store, $dup ), $ev, $base, $today, $settings );
	}
}
$ok = Tie::tie( $store, $w['order'], array( $w['tang'] => array( $w['h1'] ) ), $base, $today, $settings );
check( 'its arrival and DOA undone: the tie takes the line over', 1 === count( $ok['tied'] ) && $w['h1'] === (int) fh_line( $store, $w['tang'] )['stay_id'] );
$t = Admin_Workbook::resolve_order( $store, $store->order( $w['order'] ) )['lines'][0];
check( 'and the line counts DOA once, survived 5', 1 === $t['doa'] && 5 === $t['survived'], fh_test_export( array( $t['doa'], $t['survived'] ) ) );
foreach ( $store->events as $ev ) {
	if ( Tie::is_note( $ev['note'] ) ) {
		$e4 = $store->event( $ev['id'] );
	}
}
Tie::undo( $store, fh_stay( $store, $w['h1'] ), $e4, $base, $today, $settings );
check( 'its Undo gives the line its old (empty) group back', $dup === (int) fh_line( $store, $w['tang'] )['stay_id'] );

/* ================================================================== */
echo "7. The guard on Check in, and the day it uses\n";

$w     = fh_world();
$store = $w['store'];
$res   = Admin_Workbook::checkin_request( $store, $store->order( $w['order'] ), array(), $today, $settings, 8 );
check( 'Check in with fish that look like they are in tanks: only the blenny', 1 === (int) $res['created'] && null === fh_line( $store, $w['tang'] )['stay_id'] && null === fh_line( $store, $w['goby'] )['stay_id'] );
check_contains( 'and the message says what was held back and where to tie them', '2 lines not checked in', $res['message'] );
check_contains( 'pointing at the panel', 'Fish of this order that are already in tanks', $res['message'] );
$res = Admin_Workbook::checkin_request( $store, $store->order( $w['order'] ), array( 'different' => array( $w['goby'] ) ), $today, $settings, 8 );
check( '"these are different fish": the goby is checked in too; the tang still held', 1 === (int) $res['created'] && null !== fh_line( $store, $w['goby'] )['stay_id'] && null === fh_line( $store, $w['tang'] )['stay_id'] );
$store->locks[ Tie::LOCK ] = true;
$res                       = Admin_Workbook::checkin_request( $store, $store->order( $w['order'] ), array( 'different' => array( $w['tang'] ) ), $today, $settings, 8 );
check_contains( 'Check in takes the same lock as a tie', 'Try again in a moment', $res['error'] ?? '' );
unset( $store->locks[ Tie::LOCK ] );
$wp    = fh_world();
$plain = Orders::check_in( $wp['store'], $wp['store']->order( $wp['order'] ), $today, $settings, $base );
check( 'Orders::check_in() without the option is unchanged (the workbook import): every line checked in, nothing held', 3 === count( $plain['created'] ) && empty( $plain['held'] ) );
check_same( 'the day: the order\'s Received date when it is filled', array( '2026-12-01', 'order' ), array_values( Tie::checkin_day( '2026-12-01', '2026-12-12' ) ) );
check_same( 'the day: today when it is empty', array( '2026-12-12', 'today' ), array_values( Tie::checkin_day( '', '2026-12-12' ) ) );
check_same( 'the day: today when it is still to come', array( '2026-12-12', 'future' ), array_values( Tie::checkin_day( '2026-12-20', '2026-12-12' ) ) );

/* ================================================================== */
echo "8. What customers see, the shop and the fish: unchanged\n";

$w     = fh_world();
$store = $w['store'];
$store->update_order_fields( $w['order'], array( 'sale_date' => '2026-12-20' ) );
// One group with its own day.
$store->record_event( $w['h2'], array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . '2026-12-18' ), $today, $settings );
$facts_before = array( 12 => $store->product_facts( 12, $today, $settings ), 13 => $store->product_facts( 13, $today, $settings ) );
$GLOBALS['fh_meta'] = $GLOBALS['fh_meta'] ?? array();
$meta_before        = $GLOBALS['fh_meta'];
$opts_before        = $GLOBALS['fh_options'];
$replay_before      = array();
foreach ( array( $w['h1'], $w['c1'], $w['h2'] ) as $id ) {
	$st                   = fh_stay( $store, $id );
	$state                = Replay::state( array_merge( $st, array( 'batch_sale_date' => null ) ), $st['events'], $today, $store->replay_opts( $settings ) );
	unset( $state['last_event_at'] );
	$replay_before[ $id ] = $state;
}
Tie::tie( $store, $w['order'], array( $w['tang'] => array( $w['h1'] ), $w['goby'] => array( $w['h2'] ) ), $base, $today, $settings );
$same = true;
foreach ( $replay_before as $id => $state ) {
	$st  = fh_stay( $store, $id );
	$now = Replay::state( array_merge( $st, array( 'batch_sale_date' => null ) ), $st['events'], $today, $store->replay_opts( $settings ) );
	unset( $now['last_event_at'] );
	if ( $now !== $state ) {
		$same = false;
	}
	$row = $store->stays[ $id ];
	$store->replay( $id, $today, $settings );
	foreach ( array( 'qty_arrived', 'qty_live', 'checkin_date', 'cleared_date', 'sale_ready_date', 'closed_date', 'status', 'tank_id' ) as $key ) {
		if ( $row[ $key ] !== $store->stays[ $id ][ $key ] ) {
			$same = false;
		}
	}
}
check( 'the Replay of every tied group reads the same (last_event_at aside), and rebuilds the same row', $same );
check( 'no post meta (stock, price, product) and no option written', $meta_before === $GLOBALS['fh_meta'] && $opts_before === $GLOBALS['fh_options'] );
$facts_after = array( 12 => $store->product_facts( 12, $today, $settings ), 13 => $store->product_facts( 13, $today, $settings ) );
check( 'a group with its own day: its product\'s facts identical (the goby keeps 12-18-26)', $facts_before[13] === $facts_after[13], fh_test_export( array( $facts_before[13], $facts_after[13] ) ) );
/**
 * The leaf keys whose values differ between two nested arrays.
 */
function fh_leaf_diff( $a, $b, $key = '' ) {
	if ( ! is_array( $a ) || ! is_array( $b ) ) {
		return $a === $b ? array() : array( $key );
	}
	$out = array();
	foreach ( array_unique( array_merge( array_keys( $a ), array_keys( $b ) ) ) as $k ) {
		$out = array_merge( $out, fh_leaf_diff( $a[ $k ] ?? null, $b[ $k ] ?? null, is_int( $k ) ? $key : (string) $k ) );
	}
	return array_values( array_unique( $out ) );
}
$diff = fh_leaf_diff( $facts_before[12], $facts_after[12] );
check( 'a group with no day of its own, the order with one: only its Ready to ship day (and whether it is ready) differs in its product\'s facts — Received and Finished QT days identical', array() !== $diff && array() === array_diff( $diff, array( 'sale_ready_date', 'sale_date_source', 'sale_ready', 'ready' ) ), fh_test_export( $diff ) );
check( 'with the switch off (the default), customers are shown no facts at all', empty( $settings['public_dates'] ) );
check_contains( 'the panel says what customers may see before the tie', 'customer', Tie::customer_text( array( 'public_dates' => true, 'public_origin' => true ), 2, '2026-12-20', 'Test Island' ) );
check_contains( 'requests that follow the line are named', '2 customer requests', Tie::customer_text( array(), 2, '2026-12-20', '' ) );
check_contains( 'the origin is named when it is shown', 'Test Island', Tie::customer_text( array( 'public_dates' => true, 'public_origin' => true ), 0, '2026-12-20', 'Test Island' ) );
check( 'with nothing that follows, the sentence says nothing changes for customers', false === stripos( Tie::customer_text( array(), 0, '', '' ), 'request' ) );
// Requests follow the line: the step it takes is the step a check-in would have taken (Follow::plan(), pure).
$req_dir = dirname( __DIR__, 2 ) . '/requests/';
if ( file_exists( $req_dir . 'class-follow.php' ) && file_exists( $req_dir . 'class-rules.php' ) ) {
	require_once $req_dir . 'class-rules.php';
	require_once $req_dir . 'class-follow.php';
	$reqs  = array( array( 'id' => 1, 'state' => 'on_order', 'line_id' => 50, 'fish' => 'Test Goby', 'created_at' => '2026-11-01 10:00:00', 'link_manual' => 1 ) );
	$snap  = static function ( $stays ) {
		return array( array( 'id' => 9, 'ref' => '2026-3', 'status' => 'ordered', 'date' => '2026-11-20', 'lines' => array( array( 'id' => 50, 'species' => 'Test Goby', 'qty_ordered' => 3, 'stay_id' => $stays ? 77 : null, 'stays' => $stays ) ) ) );
	};
	$plan_before = \FisHotel\Misc\Sections\Requests\Follow::plan( $reqs, $snap( array() ) );
	$plan_after  = \FisHotel\Misc\Sections\Requests\Follow::plan( $reqs, $snap( array( array( 'id' => 77, 'qty_live' => 3, 'sale_ready' => false, 'alive' => 3, 'open' => true, 'product_id' => 13, 'tank' => 311 ) ) ) );
	check( 'requests: before the tie nothing moves; after it the request moves to "in quarantine" (no e-mail at this step) — what a check-in does', array() === $plan_before && 1 === count( $plan_after ) && 'in_quarantine' === $plan_after[0]['to'], fh_test_export( $plan_after ) );
}
// What the tie code may call: nothing of the shop.
$src = file_get_contents( dirname( __DIR__ ) . '/class-tie.php' );
foreach ( array( 'update_post_meta', 'wc_update_product_stock', 'set_stock', 'wc_get_order', 'update_meta_data', 'Loss_Stock::', 'Reserve_Shop::', '->save(', 'update_option', 'wp_mail', 'Holds::' ) as $needle ) {
	check( 'class-tie.php never calls ' . $needle, false === strpos( $src, $needle ) );
}
preg_match_all( "/'type'\s*=>\s*'([a-z]+)'/", $src, $types );
check( 'class-tie.php records only notes', array( 'note' ) === array_values( array_unique( $types[1] ) ), fh_test_export( $types[1] ) );

/* ================================================================== */
echo "9. History words and the \"Fish already here\" card\n";

$w     = fh_world();
$store = $w['store'];
Tie::tie( $store, $w['order'], array( $w['tang'] => array( $w['h1'] ) ), $base, $today, $settings );
foreach ( $store->events as $ev ) {
	if ( Tie::is_note( $ev['note'] ) ) {
		$e1 = $store->event( $ev['id'] );
	}
	if ( Tie::member_of( $ev['note'] ) > 0 ) {
		$em = $store->event( $ev['id'] );
	}
}
check_same( 'tag', 'Tied to order', Admin::event_tag( $e1 ) );
check_contains( 'text', 'Tied to fish order 2026-3, line 1 (Test Tang · M)', Admin::event_text( $e1 ) );
check( 'the History never shows the JSON', false === strpos( Admin::event_text( $e1 ), '{' ) && false === strpos( Admin::event_text( $em ), '#' . $em['id'] ) );
check_contains( 'the split-off\'s entry', 'Tied to the fish order with group #' . $w['h1'], Admin::event_text( $em ) );
check( 'History offers Undo on the tie, not on the pointer', Tie::history_can_undo( $e1, array() ) && ! Tie::history_can_undo( $em, array() ) && ! Tie::history_can_undo( $e1, array( (int) $e1['id'] ) ) );
$card = Stats::existing_stock( $store->existing_stays( $today, $settings ) );
check( 'the card: the tied family left out of "already here", counted as tied (1 group, 5 fish)', 1 === (int) $card['tied_groups'] && 5 === (int) $card['tied_fish'] && 2 === (int) $card['groups'] && 6 === (int) $card['added'], fh_test_export( $card ) );
check( 'its "left out" counts only the rest', 2 === (int) $card['left_out_groups'] && 6 === (int) $card['left_out_fish'] );
// A typed note on the History's own Note box cannot pose as a tie.
$typed = Tie::typed_note( Tie::encode( array( 'order' => $w['order'], 'line' => $w['goby'], 'members' => array( $w['h2'] ), 'own' => true ) ) );
$store->record_event( $w['h2'], array( 'type' => 'note', 'note' => $typed ), $today, $settings );
$g = Admin_Workbook::resolve_order( $store, $store->order( $w['order'] ) )['lines'][1];
check( 'a typed look-alike changes no figure and offers no Undo', ! $g['linked'] && ! Tie::is_note( $typed ) );

/* ================================================================== */
echo "10. The AJAX op\n";

$GLOBALS['fh_current_user'] = 5;
$GLOBALS['fh_user_caps']    = array();
$_POST                      = array( 'nonce' => wp_create_nonce( Admin::NONCE_AJAX ), 'op' => 'tie', 'order_id' => '1' );
try {
	( new Admin_Workbook() )->ajax_order();
	check( 'no capability: refused', false );
} catch ( \Fh_Test_Json $e ) {
	check( 'no capability: 403', 403 === (int) $e->status );
}
$GLOBALS['fh_user_caps'][ Clean_Room::CAPABILITY ] = array( 5 );
$_POST['nonce']                                    = 'bad';
try {
	( new Admin_Workbook() )->ajax_order();
	check( 'a bad nonce: refused', false );
} catch ( \Fh_Test_Json $e ) {
	check( 'a bad nonce: refused', true );
}
$w     = fh_world();
$store = $w['store'];
$res   = Admin_Workbook::tie_request( $store, $store->order( $w['order'] ), array( 'ties' => array( $w['tang'] => array( (string) $w['h1'] ), 'x' => 'y' ) ), $today, $settings, 8 );
check( 'the request: ties[<line>][] = group ids; junk is ignored', 1 === (int) $res['tied'] && $w['tang'] === (int) $store->stays[ $w['h1'] ]['order_line_id'] );
$res = Admin_Workbook::tie_request( $store, $store->order( $w['order'] ), array(), $today, $settings, 8 );
check_contains( 'nothing ticked: said', 'Tick a group', $res['error'] ?? '' );
$many = array( $w['goby'] => range( 1000, 1200 ) );
$res  = Admin_Workbook::tie_request( $store, $store->order( $w['order'] ), array( 'ties' => $many ), $today, $settings, 8 );
check_contains( 'at most 200 groups per press', '200', $res['error'] ?? '' );

// A group of another size picked with "Another group…": said before the tie; a correction of the line reaches it.
$w     = fh_world();
$store = $w['store'];
$fam   = Tie::families( $store->hand_stays( $today, $settings ) );
$order = $store->order( $w['order'] );
check_contains( 'another fish or size: the panel says so before the tie', '#' . $w['h3'] . ' is Test Tang (L); line 1 says Test Tang (M)', Tie::warnings( $order['lines'][0], $fam[ $w['h3'] ], $order, 1, 12 ) );
check_contains( 'a group of another fish altogether too', 'line 2 says Test Goby', Tie::warnings( $order['lines'][1], $fam[ $w['h3'] ], $order, 2, 13 ) );
Tie::tie( $store, $w['order'], array( $w['tang'] => array( $w['h3'] ) ), $base, $today, $settings );
$r = Admin_Workbook::identify_line( $store, $store->order( $w['order'] ), array( 'line_id' => $w['tang'], 'species' => 'Test Blenny', 'product_id' => 14 ), $today, $settings, 8 );
check( 'Correct the fish… on the line reaches the tied group (as it reaches a checked-in one)', empty( $r['error'] ) && in_array( $w['h3'], (array) ( $r['stays'] ?? array() ), true ) && 'Test Blenny' === $store->stays[ $w['h3'] ]['species'], fh_test_export( $r ) );

/* ================================================================== */
echo "11. The order page\n";

// The template helpers the view echoes with (as order-view-test.php has them).
if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = null ) {
		echo esc_html( $text );
	}
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = null ) {
		echo esc_attr( $text );
	}
}
if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
function fh_tie_attr( $name, $a, $b, $echo ) {
	$out = (string) $a === (string) $b ? ' ' . $name . '="' . $name . '"' : '';
	if ( $echo ) {
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
	}
	return $out;
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $a, $b = true, $echo = true ) {
		return fh_tie_attr( 'selected', $a, $b, $echo );
	}
}
if ( ! function_exists( 'checked' ) ) {
	function checked( $a, $b = true, $echo = true ) {
		return fh_tie_attr( 'checked', $a, $b, $echo );
	}
}
if ( ! function_exists( 'disabled' ) ) {
	function disabled( $a, $b = true, $echo = true ) {
		return fh_tie_attr( 'disabled', $a, $b, $echo );
	}
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce' ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

/** The order page as wp-admin draws it. */
function fh_page( Fake_Store $store, $order_id ) {
	global $today, $settings;
	$_GET['order'] = (string) $order_id;
	ob_start();
	Admin_Workbook::render(
		'arrivals',
		array(
			'store'        => $store,
			'settings'     => $settings,
			'today'        => $today,
			'tables_ok'    => true,
			'can_settings' => true,
			'labels_url'   => '',
		)
	);
	unset( $_GET['order'] );
	return (string) ob_get_clean();
}

function fh_xpath( $html ) {
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	return new DOMXPath( $dom );
}

$GLOBALS['fh_current_user'] = 1;
$w     = fh_world();
$store = $w['store'];
$html  = fh_page( $store, $w['order'] );
$x     = fh_xpath( $html );
check( 'the panel is on the page, inside the order form', 1 === $x->query( '//form[@id="fh-cr-order"]//div[@id="fh-cr-tie"]' )->length );
check_contains( 'its title', 'Fish of this order that are already in tanks', $html );
check( 'nothing in the panel or the guard box has a name: a Save never posts it', 0 === $x->query( '//div[@id="fh-cr-tie"]//*[@name]' )->length && 0 === $x->query( '//div[@id="fh-cr-guard"]//*[@name]' )->length );
$ticked = array();
foreach ( $x->query( '//input[contains(@class,"fh-cr-tie-tick")][@checked]' ) as $el ) {
	$ticked[] = (int) $el->getAttribute( 'data-head' );
}
check( 'the clean matches are ticked: the tang group and the goby group', array( $w['h1'], $w['h2'] ) === $ticked, fh_test_export( $ticked ) );
check( 'the other tang (another size) is listed, not ticked', 1 === $x->query( '//input[contains(@class,"fh-cr-tie-tick")][@data-head="' . $w['h3'] . '"][not(@checked)]' )->length );
check( 'Another group… on each line', 3 === $x->query( '//select[contains(@class,"fh-cr-tie-other")]' )->length );
check( 'the guard box: hidden until Check in is pressed, one line each for the tang and the goby', 1 === $x->query( '//div[@id="fh-cr-guard"][@hidden]' )->length && 2 === $x->query( '//input[contains(@class,"fh-cr-guard-different")]' )->length );
check( 'the Check in button knows how many lines it would check in (3)', '3' === $x->query( '//button[contains(@class,"fh-cr-checkin")]' )->item( 0 )->getAttribute( 'data-lines' ) );
check_contains( 'its tooltip says the real day', 'received on this order\'s Received date (today when it is empty)', html_entity_decode( $html, ENT_QUOTES ) );
$store->update_order_fields( $w['order'], array( 'sale_date' => '2026-12-20' ) );
$store->record_event( $w['h2'], array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . '2026-12-18' ), $today, $settings );
Tie::tie( $store, $w['order'], array( $w['tang'] => array( $w['h1'] ), $w['goby'] => array( $w['h2'] ) ), $base, $today, $settings );
$html = fh_page( $store, $w['order'] );
$x    = fh_xpath( $html );
check_contains( 'after the tie: the line says it is tied, where, since when', 'Line 1 is tied to #' . $w['h1'] . ' (Tank 121, 3 alive) since 12-12-26.', $html );
check( 'each tie has its Undo on the page', 2 === $x->query( '//button[contains(@class,"fh-cr-tie-undo")]' )->length );
check_contains( 'a tied group with its own day: said, with the button to drop it', 'Use the fish order\'s date (12-20-26)', html_entity_decode( $html, ENT_QUOTES ) );
check( 'no guard any more: no line left whose fish could be in tanks', 0 === $x->query( '//div[@id="fh-cr-guard"]' )->length );
$entry = $x->query( '//tr[@data-line="' . $w['tang'] . '"]//*[@data-f="doa"]' );
check( 'the Entry view counts the tied line: DOA 1', $entry->length > 0 && '1' === trim( $entry->item( 0 )->textContent ) );

fh_finish();
