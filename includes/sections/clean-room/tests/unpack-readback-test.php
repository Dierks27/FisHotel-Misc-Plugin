<?php
/**
 * Unpack on the phone (0.46.37) — what the phone reads back is what is
 * stored. A line whose bag was taken back with Undo is waiting again, and
 * its next bag is a FIRST bag on the server too: the bag's own size is
 * stored (it was stored at the line's old size before). In every state —
 * waiting, in, short, undone, undone after a split bag, the undone second
 * bag of a line, a line whose only bag was all dead, a line checked in at
 * the desk and undone there, an order that starts QT late, a fish not on
 * the order — the server's would_store() equals what the bag really
 * writes, and the states are written to fixtures/unpack-readback.json so
 * the phone's test (front-desk-unpack.test.js) checks its read-back
 * against the same answers. A bag whose read-back differs writes nothing
 * and says what it would have stored; a bag without a read-back (a phone
 * from before 0.46.37) goes in as before. The desk's Check in received
 * fish takes an emptied line again too.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/unpack-readback-test.php
 * FH_WRITE_FIXTURE=1 writes the fixture again.
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Unpack;
use FisHotel\Misc\Sections\Clean_Room\Unpack_Bag;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );

// The site's day (an arrival made today is stamped now): the fixture holds days as {D+n}, never a date.
$today    = Replay::date_in_zone( time(), wp_timezone() );
$settings = Settings::get();
$actor    = array( 'actor_id' => 5 );

$GLOBALS['fh_rb_today'] = $today;

$GLOBALS['fh_rb_store'] = null;
add_action(
	'fishotel_cleanroom_event_recorded',
	static function ( $stay_id, $event_id, $data ) {
		if ( $GLOBALS['fh_rb_store'] && Unpack_Bag::wants( (array) $data ) ) {
			Unpack_Bag::after_event( $GLOBALS['fh_rb_store'], (int) $stay_id, $GLOBALS['fh_rb_today'], Settings::get() );
		}
	},
	10,
	3
);

/** A store with sizes and one order: lines [species, ordered, received, size slug]. */
function rb_store( array $lines ) {
	global $today;
	$store                  = new Fake_Store( array( 21 => 'Blonde Test Tang', 22 => 'Yellow Test Tang', 23 => 'Test Goby' ) );
	$store->size_attributes = array( array( 'taxonomy' => 'pa_size', 'name' => 'size', 'label' => 'Size', 'orderby' => 'menu_order' ) );
	$store->size_terms      = array(
		'pa_size' => array(
			array( 'term_id' => 30, 'name' => '1-2"', 'slug' => '1-2', 'menu_order' => 0 ),
			array( 'term_id' => 31, 'name' => '2-3"', 'slug' => '2-3', 'menu_order' => 1 ),
			array( 'term_id' => 32, 'name' => '3-4"', 'slug' => '3-4', 'menu_order' => 2 ),
			array( 'term_id' => 33, 'name' => '4-5"', 'slug' => '4-5', 'menu_order' => 3 ),
			array( 'term_id' => 34, 'name' => '5-6"', 'slug' => '5-6', 'menu_order' => 4 ),
			array( 'term_id' => 35, 'name' => '6-7"', 'slug' => '6-7', 'menu_order' => 5 ),
		),
	);
	$id   = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-54', 'supplier' => 'Reef Supply Co', 'status' => 'ordered', 'received_date' => $today ) ) );
	$rows = array();
	foreach ( $lines as $line ) {
		$rows[] = Orders::normalize_line( array( 'species' => $line[0], 'qty_ordered' => $line[1], 'qty_received' => $line[2] ?? null, 'size_slug' => $line[3] ?? '', 'size_label' => isset( $line[3] ) ? $line[3] . '"' : '', 'unit_price' => 10, 'worth' => 45, 'per_box' => 6 ) );
	}
	$store->save_order_lines( $id, $rows );
	$GLOBALS['fh_rb_store'] = $store;
	return array( $store, $id );
}

function rb_line( $store, $order_id, $no ) {
	return $store->order( $order_id )['lines'][ $no - 1 ];
}

/** A bag as the phone posts it (no read-back unless given). */
function rb_bag( $store, $order_id, $no, array $fields ) {
	global $today, $settings, $actor;
	$line = $no > 0 ? rb_line( $store, $order_id, $no ) : null;
	$own  = $line && ! empty( $line['stay_id'] ) ? Unpack::net_arrived( $store->events( (int) $line['stay_id'] ) ) : 0;
	return Unpack_Bag::put(
		$store,
		$order_id,
		array_merge(
			array(
				'key'     => 'k' . substr( md5( uniqid( '', true ) ), 0, 10 ),
				'line_id' => $line ? (int) $line['id'] : 0,
				'qty'     => 1,
				'dead'    => 0,
				'seen'    => $line ? Unpack::seen_token( $line, $own ) : '',
			),
			$fields
		),
		$actor,
		$today,
		$settings
	);
}

function rb_undo( $store, array $ids ) {
	global $today, $settings;
	return Front_Desk::perform(
		'undo',
		array(
			'store'    => $store,
			'settings' => $settings,
			'today'    => $today,
			'tank'     => null,
			'base'     => array( 'actor_id' => 5, 'source' => 'qr' ),
		),
		array( 'event_ids' => $ids )
	);
}

/** Live fish per tank over every group of a line. */
function rb_tanks( $store, $line_id ) {
	global $today, $settings;
	$out = array();
	foreach ( $store->stays_for_line( (int) $line_id, $today, $settings ) as $stay ) {
		if ( (int) $stay['qty_live'] > 0 ) {
			$out[ (int) $stay['tank_number'] ] = ( $out[ (int) $stay['tank_number'] ] ?? 0 ) + (int) $stay['qty_live'];
		}
	}
	return $out;
}

/**
 * One case: the screen the phone draws, the server's would_store(), the bag
 * put in, and what it really stored. Returns the fixture row.
 */
function rb_case( $name, $store, $order_id, $no, array $bag, array $when = array() ) {
	global $today, $settings;
	$screen  = Unpack_Bag::screen( $store, $order_id, $today, $settings );
	$line    = $no > 0 ? rb_line( $store, $order_id, $no ) : null;
	$row     = $no > 0 ? $screen['lines'][ $no - 1 ] : null;
	$before  = $line ? rb_tanks( $store, (int) $line['id'] ) : array();
	$fields  = $bag + ( $when ? array( 'received' => $when['received'], 'qt_start' => ! empty( $when['qtLate'] ) ? $when['qtStart'] : '' ) : array() );
	$result  = rb_bag( $store, $order_id, $no, $fields );
	$after   = $store->order( $order_id );
	$line    = $no > 0 ? rb_line( $store, $order_id, $no ) : end( $after['lines'] );
	$group   = $store->stay( (int) $line['stay_id'], $today, $settings );
	$now     = rb_tanks( $store, (int) $line['id'] );
	$tanks   = array();
	foreach ( $now as $tank => $live ) {
		$diff = $live - ( $before[ $tank ] ?? 0 );
		if ( $diff > 0 ) {
			$tanks[] = array( 'tank' => $tank, 'qty' => $diff );
		}
	}
	// The QT start of the group(s) the bag's fish went into ('' = the Received day).
	$qt = '';
	foreach ( $store->stays_for_line( (int) $line['id'], $today, $settings ) as $stay ) {
		if ( (int) $stay['qty_live'] > 0 && isset( $now[ (int) $stay['tank_number'] ] ) && ( $now[ (int) $stay['tank_number'] ] - ( $before[ (int) $stay['tank_number'] ] ?? 0 ) ) > 0 ) {
			$qt = ! empty( $stay['qt_start_late'] ) ? (string) $stay['qt_start_date'] : '';
		}
	}
	$qty  = (int) ( $bag['qty'] ?? 1 );
	$dead = min( (int) ( $bag['dead'] ?? 0 ), $qty );
	return array(
		'name'   => $name,
		'order'  => $screen['order'],
		'line'   => $row,
		'when'   => $when ? $when : null,
		'draft'  => array(
			'species' => (string) ( $bag['species'] ?? '' ),
			'qty'     => $qty,
			'dead'    => $dead,
			'inches'  => $bag['inches'] ?? null,
			'size'    => isset( $bag['size'] ) ? array( 'slug' => $bag['size'], 'label' => $bag['size'] . '"', 'options' => array(), 'ask' => false ) : null,
			'parts'   => $bag['parts'] ?? array(),
		),
		'stored' => array(
			'size'  => (string) ( $group['size_slug'] ?? '' ),
			'qty'   => $qty,
			'dead'  => $dead,
			'tanks' => $qty > $dead ? $tanks : array(),
			'qt'    => $qty > $dead ? $qt : '',
		),
		'error'  => (string) ( $result['error'] ?? '' ),
	);
}

$cases = array();

echo "1. The fault: bag in, Undo, a bag at another size\n";
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 2, null, '1-2' ) ) );
$a = rb_bag( $s, $o, 1, array( 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
$u = rb_undo( $s, $a['event_ids'] );
check( 'the first bag (no size said) is in, then taken back', empty( $a['error'] ) && empty( $u['error'] ) && null === rb_line( $s, $o, 1 )['qty_received'] );
$screen = Unpack_Bag::screen( $s, $o, $today, $settings );
check( 'the phone sees the line waiting again, its emptied group still named', 'waiting' === $screen['lines'][0]['state'] && $screen['lines'][0]['groupId'] > 0 );
$gid = (int) rb_line( $s, $o, 1 )['stay_id'];
$c   = rb_case( 'undone, then a bag at another size', $s, $o, 1, array( 'qty' => 2, 'inches' => 2.5, 'size' => '2-3', 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
$cases[] = $c;
check( '"two three inch yellow tangs into 512": stored at 2-3", the size read back (it was 1-2")', '' === $c['error'] && '2-3' === $c['stored']['size'] && '2-3' === rb_line( $s, $o, 1 )['size_slug'], $c );
check( '…in the same group (no second group for one line), 2 fish in Tank 512, the line 2 of 2', $gid === (int) rb_line( $s, $o, 1 )['stay_id'] && 2 === (int) $s->stay( $gid )['qty_live'] && 2 === (int) rb_line( $s, $o, 1 )['qty_received'] );
$ev   = $s->events( $gid );
$note = Unpack::parse_bag_note( (string) end( $ev )['note'] );
check( '…its bag note carries the cost it wrote, so the landed cost is worked out again at the last line', null !== $note && null !== $note['cost'] && abs( (float) $s->stay( $gid )['landed_cost'] - $note['cost'] ) < 0.005, $note );
check( 'Unpack::bag_cost() reads the bag in use, never the one taken back', abs( (float) Unpack::bag_cost( $ev ) - $note['cost'] ) < 0.005 );

list( $s, $o ) = rb_store( array( array( 'Blonde Test Tang', 1, null, '5-6' ) ) );
$a = rb_bag( $s, $o, 1, array( 'qty' => 1, 'inches' => 6.5, 'size' => '6-7', 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
rb_undo( $s, $a['event_ids'] );
$c = rb_case( 'measured, undone, measured again', $s, $o, 1, array( 'qty' => 1, 'inches' => 5.5, 'size' => '5-6', 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
$cases[] = $c;
check( 'read back 5-6", stored 5-6" (it stayed 6-7")', '5-6' === $c['stored']['size'], $c );

echo "2. Every state: would_store() = what the bag writes\n";
// Waiting, no group.
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 4, null, '1-2' ), array( 'Test Goby', 4, null ) ) );
$cases[] = rb_case( 'waiting', $s, $o, 1, array( 'qty' => 2, 'inches' => 2.5, 'size' => '2-3', 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
// Short: 2 of 4 in, a later bag measured otherwise goes in at the group's size.
$cases[] = rb_case( 'short (a later bag)', $s, $o, 1, array( 'qty' => 1, 'inches' => 3.5, 'size' => '3-4', 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
// In: a later bag, no size said.
$cases[] = rb_case( 'in (a later bag, no size)', $s, $o, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
// Undone after a split bag.
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 3, null, '3-4' ) ) );
$a = rb_bag( $s, $o, 1, array( 'qty' => 3, 'size' => '3-4', 'parts' => array( array( 'tank' => 511, 'qty' => 2 ), array( 'tank' => 512, 'qty' => 1 ) ) ) );
$u = rb_undo( $s, $a['event_ids'] );
check( 'a split bag taken back whole', empty( $a['error'] ) && empty( $u['error'] ) && array() === rb_tanks( $s, (int) rb_line( $s, $o, 1 )['id'] ), array( $a, $u ) );
$cases[] = rb_case( 'undone after a split bag', $s, $o, 1, array( 'qty' => 3, 'inches' => 4.5, 'size' => '4-5', 'parts' => array( array( 'tank' => 513, 'qty' => 2 ), array( 'tank' => 521, 'qty' => 1 ) ) ) );
// The undone second bag of a line: still a later bag.
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 3, null, '2-3' ) ) );
rb_bag( $s, $o, 1, array( 'qty' => 1, 'size' => '2-3', 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
$b = rb_bag( $s, $o, 1, array( 'qty' => 1, 'size' => '3-4', 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
rb_undo( $s, $b['event_ids'] );
$cases[] = rb_case( 'the undone second bag of a line', $s, $o, 1, array( 'qty' => 1, 'inches' => 4.5, 'size' => '4-5', 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
// A line whose only bag was all dead: a later bag at the group's size.
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 3, null, '2-3' ) ) );
rb_bag( $s, $o, 1, array( 'qty' => 2, 'dead' => 2, 'size' => '2-3', 'parts' => array() ) );
$cases[] = rb_case( 'a line whose only bag was all dead', $s, $o, 1, array( 'qty' => 1, 'inches' => 3.5, 'size' => '3-4', 'parts' => array( array( 'tank' => 511, 'qty' => 1 ) ) ) );
// The desk twin: checked in at the desk, its arrival undone in History, then a bag.
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 2, 2, '1-2' ) ) );
Orders::check_in( $s, $s->order( $o ), $today, $settings, $actor );
$dl  = rb_line( $s, $o, 1 );
$dev = $s->events( (int) $dl['stay_id'] );
$s->undo_event( $s->stay( (int) $dl['stay_id'] ), $dev[0], array( 'actor_id' => 5, 'source' => 'manual' ), $today, $settings );
check( 'checked in at the desk, its arrival undone in History: the line waits again', 'waiting' === Unpack_Bag::screen( $s, $o, $today, $settings )['lines'][0]['state'] );
$cases[] = rb_case( 'checked in at the desk, undone there, then a bag', $s, $o, 1, array( 'qty' => 2, 'inches' => 2.5, 'size' => '2-3', 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
// An order that starts QT late: the first bag, then a later one.
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 4, null, '1-2' ), array( 'Test Goby', 2, null ) ) );
$when    = array( 'received' => $today, 'qtLate' => true, 'qtStart' => Replay::add_days( $today, 1 ) );
$cases[] = rb_case( 'Start QT late: the first bag', $s, $o, 1, array( 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ), $when );
$cases[] = rb_case( 'Start QT late: a later bag', $s, $o, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
$cases[] = rb_case( 'Start QT late: another line\'s first bag', $s, $o, 2, array( 'qty' => 2, 'parts' => array( array( 'tank' => 513, 'qty' => 2 ) ) ) );
// A count after the bag: the bag is not taken back while the count stands (the count first, then the bag).
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 2, null, '1-2' ) ) );
$a   = rb_bag( $s, $o, 1, array( 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
$gid = (int) rb_line( $s, $o, 1 )['stay_id'];
$cnt = $s->record_event( $gid, array( 'actor_id' => 5, 'source' => 'qr', 'type' => 'count', 'qty' => 3 ), $today, $settings );
$u   = rb_undo( $s, $a['event_ids'] );
check( 'a count of 3 after a bag of 2: Undo of the bag is refused, and says why', false !== strpos( (string) ( $u['error'] ?? '' ), 'counted since they came in' ) && 3 === (int) $s->stay( $gid )['qty_live'] && 'in' === Unpack_Bag::screen( $s, $o, $today, $settings )['lines'][0]['state'], $u );
check( '…the desk\'s Undo in History says the same', Unpack::undo_counted_text() === \FisHotel\Misc\Sections\Clean_Room\Admin::undo_refusal( $s->stay( $gid ), $s->events( $gid )[0] ) );
$u2 = rb_undo( $s, array( is_array( $cnt ) ? (int) $cnt['event_id'] : (int) $cnt ) );
$u  = rb_undo( $s, $a['event_ids'] );
check( '…the count undone first, then the bag: both taken back, the group empty', empty( $u2['error'] ) && empty( $u['error'] ) && 0 === (int) $s->stay( $gid )['qty_live'], array( $u2, $u ) );
$cases[] = rb_case( 'a count, the count undone, the bag undone, then a measured bag', $s, $o, 1, array( 'qty' => 2, 'inches' => 2.5, 'size' => '2-3', 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
// The same state from before 0.46.37 (the bag taken back while the count stood): its group still
// holds the fish the count found. The server takes the next bag as a later bag, and says so on the
// screen (firstBag), so the phone reads it back that way — never a refusal that comes back every time.
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 2, null, '1-2' ) ) );
$a   = rb_bag( $s, $o, 1, array( 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
$gid = (int) rb_line( $s, $o, 1 )['stay_id'];
$s->record_event( $gid, array( 'actor_id' => 5, 'source' => 'qr', 'type' => 'count', 'qty' => 3 ), $today, $settings );
$s->undo_event( $s->stay( $gid ), $s->events( $gid )[0], array( 'actor_id' => 5, 'source' => 'qr' ), $today, $settings );
$row = Unpack_Bag::screen( $s, $o, $today, $settings )['lines'][0];
check( 'a bag taken back while a count stood (before 0.46.37): the line waits, 1 fish in its group, its next bag is a later bag (firstBag false)', 'waiting' === $row['state'] && 1 === (int) $row['live'] && false === $row['firstBag'], $row );
$cases[] = rb_case( 'a bag taken back while a count stood, then a measured bag', $s, $o, 1, array( 'qty' => 2, 'inches' => 2.5, 'size' => '2-3', 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 2, null, '1-2' ) ) );
$row = Unpack_Bag::screen( $s, $o, $today, $settings )['lines'][0];
check( 'a line with no group: firstBag true; a line with fish in: firstBag false', true === $row['firstBag'] && false === ( function () use ( $s, $o ) {
	global $today, $settings;
	rb_bag( $s, $o, 1, array( 'qty' => 1, 'parts' => array( array( 'tank' => 512, 'qty' => 1 ) ) ) );
	return Unpack_Bag::screen( $s, $o, $today, $settings )['lines'][0]['firstBag'];
} )() );
// A fish not on the order.
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 2, null, '1-2' ) ) );
$cases[] = rb_case( 'a fish not on the order', $s, $o, 0, array( 'species' => 'Test Wrasse', 'qty' => 1, 'size' => '2-3', 'different' => 1, 'parts' => array( array( 'tank' => 513, 'qty' => 1 ) ) ) );

foreach ( $cases as $case ) {
	check( $case['name'] . ': written', '' === $case['error'], $case['error'] );
}

echo "3. would_store() before the bag = what it stored\n";
// Run every state again on a fresh store and compare would_store() (worked out as put() does) with the result.
foreach ( $cases as $case ) {
	$draft = $case['draft'];
	$bag   = Unpack::bag_in(
		array(
			'key'     => 'abcdefgh12',
			'line_id' => $case['line'] ? (int) $case['line']['id'] : 0,
			'species' => $draft['species'],
			'qty'     => $draft['qty'],
			'dead'    => $draft['dead'],
			'size'    => $draft['size'] ? $draft['size']['slug'] : '',
			'parts'   => $draft['parts'],
		)
	);
	$numbers = Unpack::check_numbers( $bag );
	$late    = $case['line'] && ! $case['line']['firstBag']; // The server's own rule, as put() takes it.
	$group   = $late ? array(
		'size_slug'         => $case['line']['groupSize'],
		'size_label'        => $case['line']['groupSizeLabel'],
		'qty_live'          => $case['line']['live'],
		'qt_start_override' => $case['line']['groupOwnQt'] ? $case['line']['groupQt'] : null,
		'qt_start_late'     => '' !== $case['line']['groupQt'],
		'qt_start_date'     => $case['line']['groupQt'],
		'checkin_date'      => $case['line']['groupReceived'],
	) : null;
	$qt_first = $case['when'] ? ( $case['when']['qtLate'] ? $case['when']['qtStart'] : '' ) : (string) $case['order']['qtStart'];
	$size     = $draft['size'] ? array( 'slug' => $draft['size']['slug'], 'label' => $draft['size']['label'] ) : null;
	$line     = $case['line'] ? array( 'size_slug' => $case['line']['sizeSlug'], 'size_label' => $case['line']['size'] ) : null;
	$would    = Unpack_Bag::would_store( $line, $group, $bag, $numbers['parts'], $size, $qt_first, $case['order']['received'] );
	$same     = $would['size'] === $case['stored']['size'] && $would['qty'] === $case['stored']['qty'] && $would['dead'] === $case['stored']['dead'] && $would['qt'] === $case['stored']['qt'] && ! Unpack::readback_differs( $case['stored'], $would );
	check( $case['name'] . ': would store ' . json_encode( array( $would['size'], $would['qt'] ) ) . ' = stored', $same, array( $would, $case['stored'] ) );
}

echo "4. The fixture the phone's test reads\n";
$fixture = __DIR__ . '/fixtures/unpack-readback.json';
/** Every day near today as {D+n} / {D-n}: the fixture is the same whichever day the test runs. */
function rb_days( $value ) {
	global $today;
	if ( is_array( $value ) ) {
		return array_map( 'rb_days', $value );
	}
	if ( is_string( $value ) && Replay::is_date( $value ) ) {
		$n = (int) Replay::day_number( $today, $value ) - 1;
		return '{D' . ( $n < 0 ? '-' : '+' ) . abs( $n ) . '}';
	}
	return $value;
}
$json    = json_encode( rb_days( $cases ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
if ( getenv( 'FH_WRITE_FIXTURE' ) ) {
	file_put_contents( $fixture, $json );
}
check( 'fixtures/unpack-readback.json holds these states (FH_WRITE_FIXTURE=1 writes it again)', file_exists( $fixture ) && json_decode( (string) file_get_contents( $fixture ), true ) == json_decode( $json, true ) );

echo "5. A read-back that differs writes nothing\n";
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 2, null, '1-2' ) ) );
$a = rb_bag( $s, $o, 1, array( 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ) ) );
rb_undo( $s, $a['event_ids'] );
$count = count( $s->events( (int) rb_line( $s, $o, 1 )['stay_id'] ) );
$rb    = array( 'size' => '1-2', 'qty' => 2, 'dead' => 0, 'tanks' => array( array( 'tank' => 512, 'qty' => 2 ) ), 'qt' => '' );
$r     = rb_bag( $s, $o, 1, array( 'qty' => 2, 'size' => '2-3', 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ), 'readback' => json_encode( $rb ) ) );
check( 'read back 1-2", the bag would store 2-3": refused, asked to look again', 'readback' === ( $r['ask'] ?? '' ) && false !== strpos( (string) $r['error'], 'Nothing was saved' ) && false !== strpos( (string) $r['error'], '2 fish · size 2-3" · 2 into Tank 512' ) && false !== strpos( (string) $r['error'], 'Look at the bag again' ), $r );
check( '…and nothing was written (no event, the line still waiting, its size as it was)', $count === count( $s->events( (int) rb_line( $s, $o, 1 )['stay_id'] ) ) && null === rb_line( $s, $o, 1 )['qty_received'] && '1-2' === rb_line( $s, $o, 1 )['size_slug'] );
foreach ( array(
	'a count'          => array( 'qty' => 3 ),
	'the dead'         => array( 'dead' => 1 ),
	'a tank'           => array( 'tanks' => array( array( 'tank' => 513, 'qty' => 2 ) ) ),
	'a tank\'s count'  => array( 'tanks' => array( array( 'tank' => 512, 'qty' => 1 ), array( 'tank' => 513, 'qty' => 1 ) ) ),
	'a QT start'       => array( 'qt' => Replay::add_days( $today, 2 ) ),
) as $what => $change ) {
	$r = rb_bag( $s, $o, 1, array( 'qty' => 2, 'size' => '2-3', 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ), 'readback' => json_encode( array_merge( $rb, array( 'size' => '2-3' ), $change ) ) ) );
	check( 'read back with ' . $what . ' that differs: refused, nothing written', 'readback' === ( $r['ask'] ?? '' ) && $count === count( $s->events( (int) rb_line( $s, $o, 1 )['stay_id'] ) ), $r );
}
$r = rb_bag( $s, $o, 1, array( 'qty' => 2, 'size' => '2-3', 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ), 'readback' => json_encode( array_merge( $rb, array( 'size' => '2-3' ) ) ) ) );
check( 'read back as it will be stored: written', empty( $r['error'] ) && '2-3' === $s->stay( (int) rb_line( $s, $o, 1 )['stay_id'] )['size_slug'], $r );
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 2, null, '1-2' ) ) );
$r = rb_bag( $s, $o, 1, array( 'qty' => 2, 'parts' => array( array( 'tank' => 512, 'qty' => 2 ) ), 'readback' => '' ) );
check( 'no read-back (a phone from before): written as before', empty( $r['error'] ) && 2 === (int) rb_line( $s, $o, 1 )['qty_received'] );
check( 'a read-back that is not one (not JSON, no count): no check, as for an old phone', null === Unpack::readback_in( 'nonsense' ) && null === Unpack::readback_in( array( 'size' => '1-2' ) ) && null === Unpack::readback_in( null ) );

echo "6. The desk twin: Check in received fish takes an emptied line again\n";
list( $s, $o ) = rb_store( array( array( 'Yellow Test Tang', 2, 2, '1-2' ), array( 'Test Goby', 3, 3 ) ) );
Orders::check_in( $s, $s->order( $o ), $today, $settings, $actor );
$dl  = rb_line( $s, $o, 1 );
$gid = (int) $dl['stay_id'];
$s->undo_event( $s->stay( $gid ), $s->events( $gid )[0], array( 'actor_id' => 5, 'source' => 'manual' ), $today, $settings );
$s->update_line_fields( (int) $dl['id'], array( 'size_slug' => '2-3', 'size_label' => '2-3"' ) );
$again = Orders::check_in( $s, $s->order( $o ), $today, $settings, $actor );
check( 'the emptied line is checked in again (not "skipped"), the line already in is skipped', 1 === count( $again['created'] ) && 1 === (int) $again['skipped'] && ! empty( $again['created'][0]['reused'] ), $again );
check( '…in its own group, at the line\'s size now (2-3"), 2 fish', $gid === (int) rb_line( $s, $o, 1 )['stay_id'] && '2-3' === $s->stay( $gid )['size_slug'] && 2 === (int) $s->stay( $gid )['qty_live'] );
check( 'Orders::emptied_lines(): none now', array() === Orders::emptied_lines( $s, $s->order( $o )['lines'], $today, $settings ) );

fh_finish();
