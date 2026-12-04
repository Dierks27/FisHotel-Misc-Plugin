<?php
/**
 * ONE rule for "ready", everywhere: a fish is ready only when its Ready to
 * ship day has come AND it stands in a Clean Room tank.
 *
 * The owner: fish are never for sale while in quarantine — only once they
 * land in the Clean Room. The badge already said so (IN QT for a group in
 * a Spa tank whose day has passed); the product's Systems box ("N fish
 * ready"), the "Ready now" filter, a hold by hand and the Requests
 * section still counted those fish as ready. Requests also offered fish
 * that are ON INVOICE (UNPAID) or RESERVED for somebody else.
 *
 *   1. The rule itself (Reserve::sellable(), ready(), the badge).
 *   2. The product's Systems box and the "Ready now" filter.
 *   3. A hold by hand.
 *   4. What another section may offer (Reserve_Shop::offer(): Requests).
 *   5. A temporary tank is read as what it is set up as, on every screen.
 *   6. The yellow stock notes: nothing about fish in quarantine; "could be
 *      sold twice" first, never cut off; "and N more".
 *   7. Two unpaid invoices on one group: each customer keeps their own tag.
 *
 * Invented fish and customers. No WordPress, no WooCommerce, no database.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/ready-rule-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fake-shop-orders.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Holds;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Reserve;
use FisHotel\Misc\Sections\Clean_Room\Reserve_Shop;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Ship_Lines;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

/** A group whose Ready to ship day has come. */
function rr_stay( array $more = array() ) {
	return array_merge(
		array(
			'id'           => 9,
			'species'      => 'Invented Goby',
			'product_id'   => 501,
			'size_slug'    => '',
			'qty_live'     => 4,
			'status'       => 'cleared',
			'sale_ready'   => true,
			'ready_in_spa' => false,
			'area'         => 'clean',
			'reserved'     => 0,
			'on_invoice'   => 0,
			'tank_number'  => 121,
		),
		$more
	);
}
$has = static function ( $method ) {
	return method_exists( Reserve::class, $method );
};

/* ------------------------------------------------------------------ */
echo "1. The rule: the Ready to ship day has come AND the fish stand in a Clean Room tank\n";

$clean   = rr_stay();
$spa     = rr_stay( array( 'status' => 'in_qt', 'ready_in_spa' => true, 'area' => 'spa' ) );
$spa_fin = rr_stay( array( 'area' => 'spa' ) ); // Finished QT typed while it stayed in the Spa (or moved back for treatment).
$unknown = rr_stay( array( 'area' => 'temp' ) ); // A temporary tank read without what is set up in it.
$early   = rr_stay( array( 'sale_ready' => false ) );

check( 'Reserve::sellable() exists', $has( 'sellable' ) );
$sellable = static function ( array $stay ) use ( $has ) {
	return $has( 'sellable' ) ? Reserve::sellable( $stay ) : null;
};
check_same( 'in a Clean Room tank, day come: can be sold', true, $sellable( $clean ) );
check_same( 'in a Spa tank, in QT, day passed: cannot', false, $sellable( $spa ) );
check_same( 'in a Spa tank, Finished QT on record, day passed: cannot', false, $sellable( $spa_fin ) );
check_same( 'in a tank whose room is not known: cannot', false, $sellable( $unknown ) );
check_same( 'in a Clean Room tank, day not come: cannot', false, $sellable( $early ) );
check_same( 'the screen\'s own word for the tank wins over the building (a temporary tank set up as quarantine)', false, $sellable( rr_stay( array( 'area' => 'clean', 'stand_area' => 'spa' ) ) ) );
check_same( '… and a temporary tank set up as clean counts as the Clean Room', true, $sellable( rr_stay( array( 'area' => 'temp', 'stand_area' => 'clean' ) ) ) );

check_same( 'Reserve::ready(): 4 in the Clean Room; 0 in the Spa (twice); 0 where the room is not known; 0 before the day', array( 4, 0, 0, 0, 0 ), array( Reserve::ready( $clean ), Reserve::ready( $spa ), Reserve::ready( $spa_fin ), Reserve::ready( $unknown ), Reserve::ready( $early ) ) );
check_same( '… less the fish reserved and on an unpaid invoice, as before', 1, Reserve::ready( rr_stay( array( 'reserved' => 2, 'on_invoice' => 1 ) ) ) );
check_same( 'the badge: READY in the Clean Room, IN QT in the Spa (twice)', array( 'ready', 'in_qt', 'in_qt' ), array( Reserve::state( $clean )['shown'], Reserve::state( $spa )['shown'], Reserve::state( $spa_fin )['shown'] ) );
check( 'the badge is never READY where the room is not known', 'ready' !== Reserve::state( $unknown )['shown'], Reserve::state( $unknown )['shown'] );
check_same( 'the words under the badge never say "N ready" for fish in the Spa', false, strpos( Reserve::stage_text( rr_stay( array( 'area' => 'spa', 'reserved' => 1, 'reserved_orders' => array( '7001' ) ) ), 1800000000 ), 'ready' ) );

/* ------------------------------------------------------------------ */
echo "\n2. The product's Systems box and the \"Ready now\" filter\n";

$box = Admin::product_box_counts( array( $spa ) );
check_same( 'the box: a group of 4 in a Spa tank whose day passed is 0 fish ready', 0, $box['for_sale'] );
check_same( '… and one group IN QT', array( 1, 0 ), array( $box['groups']['in_qt'], $box['groups']['ready'] ) );
$box = Admin::product_box_counts( array( $spa, $clean, rr_stay( array( 'id' => 10, 'qty_live' => 3, 'on_invoice' => 1 ) ) ) );
check_same( 'the box: 4 in the Clean Room + 2 more not on an invoice = 6 ready; the 4 in the Spa are not counted', 6, $box['for_sale'] );
check_same( 'the box: a group whose room is not known adds none', 0, Admin::product_box_counts( array( $unknown ) )['for_sale'] );

$ids = static function ( array $stays ) {
	return array_values( array_map( 'intval', array_column( $stays, 'id' ) ) );
};
$list = array( rr_stay( array( 'id' => 1 ) ), array_merge( $spa, array( 'id' => 2 ) ), array_merge( $spa_fin, array( 'id' => 3 ) ), array_merge( $unknown, array( 'id' => 4 ) ), rr_stay( array( 'id' => 5, 'reserved' => 4 ) ), array_merge( $early, array( 'id' => 6 ) ) );
check_same( '"Ready now" lists only the group in a Clean Room tank with a fish left to sell', array( 1 ), $ids( Admin::narrow_stays( $list, array( 'ready' => 1 ) ) ) );

/* ------------------------------------------------------------------ */
echo "\n3. A hold by hand\n";

$refuse = Holds::refuse( $spa, 1, 'Test Person', array() );
check( 'a hold by hand on fish in a Spa tank whose day passed is refused', '' !== $refuse, $refuse );
check_contains( '… it says why', 'still in quarantine', $refuse );
check_contains( '… and what to do', 'Clean Room', $refuse );
check( '… and never the banned word', false === stripos( $refuse, 'releas' ) );
check( 'the same for Finished QT fish still standing in the Spa', '' !== Holds::refuse( $spa_fin, 1, 'Test Person', array() ) );
check( 'a tank whose room is not known: refused, saying so', false !== strpos( Holds::refuse( $unknown, 1, 'Test Person', array() ), 'which room' ), Holds::refuse( $unknown, 1, 'Test Person', array() ) );
check_same( 'in a Clean Room tank it may be made, as before', '', Holds::refuse( $clean, 1, 'Test Person', array() ) );
check_contains( 'before the day: the older refusal stays', 'not ready to ship yet', Holds::refuse( $early, 1, 'Test Person', array() ) );

/* ------------------------------------------------------------------ */
echo "\n4. What another section may offer (Requests): free of every hold, and ready by the one rule\n";

class FST_Shipment {
	public static function get_by_order( $order_id ) {
		return array();
	}
}
$GLOBALS['fh_now'] = '2026-12-02 09:00:00';
$today             = (string) current_time( 'Y-m-d' );
$settings          = Settings::get();
add_filter( 'fishotel_cleanroom_batch_present', 'rr_true' );
function rr_true() {
	return true;
}
$GLOBALS['rr_open'] = array();
add_filter( 'fishotel_cleanroom_invoice_holds', 'rr_lookup', 10, 2 );
function rr_lookup( $rows, $stay_ids ) {
	$out = array();
	foreach ( $GLOBALS['rr_open'] as $r ) {
		if ( in_array( (int) $r['stay_id'], array_map( 'intval', (array) $stay_ids ), true ) ) {
			$out[] = $r;
		}
	}
	return $out;
}
function rr_fresh() {
	Reserve_Shop::reset();
	Reserve_Shop::flush();
	Ship_Lines::flush();
}
/** A group in a tank: received 40 days ago; $finished = Finished QT on record; $sale = its Ready to ship day. */
function rr_place( Fake_Store $store, $tank_number, $species, $qty, $product, $sale, $finished = true ) {
	global $today, $settings;
	$tank = $store->tank_by_number( $tank_number );
	$date = Replay::add_days( $today, -40 );
	$id   = $store->create_stay( array( 'species' => $species, 'checkin_date' => $date, 'tank_id' => (int) $tank['id'], 'product_id' => $product, 'size_slug' => 'small', 'size_label' => 'Small' ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => (int) $tank['id'], 'event_at' => Front_Desk::event_at_for_date( $date, $today ) ), $today, $settings );
	if ( $finished ) {
		$store->record_event( $id, array( 'type' => 'clear', 'note' => Replay::NOTE_CLEARED . Replay::add_days( $today, -20 ), 'event_at' => Front_Desk::event_at_for_date( Replay::add_days( $today, -20 ), $today ) ), $today, $settings );
	}
	$store->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $sale, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
	return $id;
}
function rr_inv( $stay, $invoice, $qty, $who ) {
	return array(
		'stay_id'    => (int) $stay,
		'invoice_id' => (int) $invoice,
		'qty'        => (int) $qty,
		'who'        => (string) $who,
		'date'       => '2026-12-01',
		'url'        => 'https://example.test/wp-admin/admin.php?page=fishotel-misc-invoices&view=invoice&id=' . (int) $invoice,
	);
}

$store = new Fake_Store();
$past  = Replay::add_days( $today, -5 );
$g     = array(
	'free' => rr_place( $store, 121, 'Invented Goby', 3, 961, $past ),          // Clean Room, day come, nobody holds it.
	'inv'  => rr_place( $store, 121, 'Invented Coralfish', 1, 962, $past ),     // Clean Room, day come, ON INVOICE (UNPAID) for somebody.
	'part' => rr_place( $store, 122, 'Invented Wrasse', 3, 963, $past ),        // Clean Room, 1 of 3 on an unpaid invoice.
	'spa'  => rr_place( $store, 521, 'Invented Blenny', 4, 964, $past, false ), // Still in a Spa tank, day passed.
	'held' => rr_place( $store, 122, 'Invented Anthias', 2, 965, $past ),       // Clean Room, both held by hand.
);
foreach ( array( 961, 962, 963, 964, 965 ) as $p ) {
	new Fh_Shop_Product( $p, 'Invented ' . $p, array( 'quarantined-fish' ) );
}
$GLOBALS['rr_open'] = array( rr_inv( $g['inv'], 801, 1, 'Maria Testwell' ), rr_inv( $g['part'], 802, 1, 'Otto Samplefin' ) );
rr_fresh();
$made = Reserve_Shop::hold_create( $store, $settings, array( 'stay_id' => $g['held'], 'qty' => 2, 'who' => 'Test Person', 'by' => 1 ) );
check( 'setup: 2 fish held by hand', ! empty( $made['ok'] ), wp_json_encode( $made ) );
rr_fresh();

check( 'Reserve_Shop::offer() exists', method_exists( Reserve_Shop::class, 'offer' ) );
$stays = array();
foreach ( $g as $id ) {
	$stays[] = $store->stay( $id, $today, $settings );
}
$offer = method_exists( Reserve_Shop::class, 'offer' ) ? Reserve_Shop::offer( $store, $settings, $stays, $today ) : array();
$of    = static function ( $key ) use ( $offer, $g ) {
	$o = $offer[ $g[ $key ] ] ?? array();
	return array( $o['free'] ?? null, $o['ready'] ?? null );
};
check_same( 'a group nobody holds, in the Clean Room, day come: all 3 free, ready', array( 3, true ), $of( 'free' ) );
check_same( 'a fish ON INVOICE (UNPAID) for somebody: 0 free', 0, $of( 'inv' )[0] );
check_same( '1 of 3 on an unpaid invoice: 2 free, ready', array( 2, true ), $of( 'part' ) );
check_same( 'held by hand for somebody: 0 free', 0, $of( 'held' )[0] );
check_same( 'still in a Spa tank, day passed: not ready (its 4 fish are in quarantine)', false, $of( 'spa' )[1] );

// The same hold by hand, through the real route: refused for the Spa group.
rr_fresh();
$try = Reserve_Shop::hold_create( $store, $settings, array( 'stay_id' => $g['spa'], 'qty' => 1, 'who' => 'Test Person', 'by' => 1 ) );
check( 'Reserve…: a hold by hand on the Spa group is refused through the real route', empty( $try['ok'] ) && false !== strpos( (string) ( $try['message'] ?? '' ), 'quarantine' ), wp_json_encode( $try ) );

// The product's box and the filter, through the real screens.
rr_fresh();
$pbox = Admin::product_box_counts( Admin::product_stays( $store, 964, $today, $settings ) );
check_same( 'the product screen: the Spa group whose day passed shows 0 fish ready', 0, $pbox['for_sale'] );
rr_fresh();
$now = array_map( 'intval', array_column( Admin::stays_tab_rows( $store, Admin::filters_from_request( array( 'ready' => '1' ) ), $today, $settings ), 'id' ) );
sort( $now );
$want = array( $g['free'], $g['part'] );
sort( $want );
check_same( '"Ready now" through the real screen: the free group and the one with fish left; not the Spa group, not the invoiced one, not the one held by hand', $want, $now );

/* ------------------------------------------------------------------ */
echo "\n5. A temporary tank is read as what it is set up as\n";

$slot_q = $store->tank_by_number( 901 );
$slot_c = $store->tank_by_number( 903 );
$store->insert_setup( array( 'tank_id' => (int) $slot_q['id'], 'slot' => 1, 'kind' => 'quarantine', 'start_date' => $today ) );
$store->insert_setup( array( 'tank_id' => (int) $slot_c['id'], 'slot' => 3, 'kind' => 'clean', 'start_date' => $today ) );
$t = array(
	'q' => rr_place( $store, 901, 'Invented Hospital Fish', 2, 966, $past, false ),
	'c' => rr_place( $store, 903, 'Invented Holding Fish', 2, 967, $past ),
);
new Fh_Shop_Product( 966, 'Invented 966', array( 'quarantined-fish' ) );
new Fh_Shop_Product( 967, 'Invented 967', array( 'quarantined-fish' ) );
rr_fresh();
$rows = array();
foreach ( Admin::stays_tab_rows( $store, Admin::filters_from_request( array() ), $today, $settings ) as $s ) {
	$rows[ (int) $s['id'] ] = $s;
}
check_same( 'Fish groups: a temporary QUARANTINE tank reads as the Spa, a temporary CLEAN tank as the Clean Room', array( 'spa', 'clean' ), array( Reserve::where( $rows[ $t['q'] ] ?? array() ), Reserve::where( $rows[ $t['c'] ] ?? array() ) ) );
check_same( '… so its fish are 0 ready in the one, 2 ready in the other', array( 0, 2 ), array( Reserve::ready( $rows[ $t['q'] ] ?? array() ), Reserve::ready( $rows[ $t['c'] ] ?? array() ) ) );
rr_fresh();
$offer = method_exists( Reserve_Shop::class, 'offer' ) ? Reserve_Shop::offer( $store, $settings, array( $store->stay( $t['q'], $today, $settings ), $store->stay( $t['c'], $today, $settings ) ), $today ) : array();
check_same( 'Requests: the same for a temporary tank', array( false, true ), array( $offer[ $t['q'] ]['ready'] ?? null, $offer[ $t['c'] ]['ready'] ?? null ) );
rr_fresh();
$try = Reserve_Shop::hold_create( $store, $settings, array( 'stay_id' => $t['q'], 'qty' => 1, 'who' => 'Test Person', 'by' => 1 ) );
check( 'a hold by hand on fish in a temporary QUARANTINE tank is refused', empty( $try['ok'] ), wp_json_encode( $try ) );
rr_fresh();
$try = Reserve_Shop::hold_create( $store, $settings, array( 'stay_id' => $t['c'], 'qty' => 1, 'who' => 'Test Person', 'by' => 1 ) );
check( '… and made in a temporary CLEAN tank', ! empty( $try['ok'] ), wp_json_encode( $try ) );

/* ------------------------------------------------------------------ */
echo "\n6. The yellow stock notes\n";

$row = static function ( $stock, $product = 501, $label = 'Invented Goby' ) {
	return array(
		'product_id' => $product,
		'size_slug'  => '',
		'label'      => $label,
		'stock'      => $stock,
	);
};
// A new shipment: 10 received three days ago, in a Spa tank, shop stock 0.
$qt = array( rr_stay( array( 'id' => 7, 'qty_live' => 10, 'status' => 'in_qt', 'sale_ready' => false, 'area' => 'spa' ) ) );
check_same( 'shop 0, 10 fish in quarantine: no line at all (nothing to raise)', array(), Reserve::stock_warnings( array( $row( 0 ) ), $qt, array() ) );
$qt[] = rr_stay( array( 'id' => 8, 'qty_live' => 4, 'status' => 'in_qt', 'sale_ready' => true, 'ready_in_spa' => true, 'area' => 'spa' ) );
check_same( '… nor when their Ready to ship day has passed while they are still in the Spa', array(), Reserve::stock_warnings( array( $row( 0 ) ), $qt, array() ) );
// The shop sells 2, one fish stands in the Clean Room, 10 more are in quarantine: one could be sold that is not there.
$mix  = array( rr_stay( array( 'id' => 11, 'qty_live' => 1 ) ), rr_stay( array( 'id' => 12, 'qty_live' => 10, 'status' => 'in_qt', 'sale_ready' => false, 'area' => 'spa' ) ) );
$warn = Reserve::stock_warnings( array( $row( 2 ) ), $mix, array() );
check_same( 'shop 2, 1 in the Clean Room, 10 in quarantine: the shop has 1 more than the Clean Room can cover', array( 1, 'over' ), array( count( $warn ), $warn[0]['kind'] ?? '' ) );
check_contains( '… in plain words', 'The shop has 1 more for sale than the tanks can cover', $warn[0]['text'] ?? '' );
check_contains( '… it says the fish in quarantine are not counted', '10 more are still in quarantine and are not counted', $warn[0]['text'] ?? '' );
check( '… and never tells anyone to raise the stock', false === stripos( $warn[0]['text'] ?? '', 'raise' ) );
// Clean Room fish the shop does not list: the older line, still.
$warn = Reserve::stock_warnings( array( $row( 1 ) ), array( rr_stay( array( 'id' => 13, 'qty_live' => 3 ) ) ), array() );
check_same( 'shop 1, 3 ready in the Clean Room: "the tanks have 2 more", kind under', array( 'under', true ), array( $warn[0]['kind'] ?? '', false !== strpos( $warn[0]['text'] ?? '', 'The tanks have 2 more than the shop has for sale' ) ) );

// The order and the line limit.
check( 'Reserve::stock_lines() exists', $has( 'stock_lines' ) );
$notes = array();
for ( $i = 1; $i <= 14; $i++ ) {
	$notes[] = array( 'product_id' => 600 + $i, 'label' => 'Under ' . $i, 'kind' => 'under', 'text' => 'The tanks have 1 more…' );
}
$notes[] = array( 'product_id' => 700, 'label' => 'Over A', 'kind' => 'over', 'text' => 'The shop has 2 more…' );
$notes[] = array( 'product_id' => 701, 'label' => 'Over B', 'kind' => 'over', 'text' => 'The shop has 1 more…' );
$lines   = $has( 'stock_lines' ) ? Reserve::stock_lines( $notes, 12 ) : array( 'shown' => array(), 'more' => 0, 'more_text' => '' );
check_same( '"could be sold twice" lines come first', array( 'Over A', 'Over B' ), array_slice( array_column( $lines['shown'], 'label' ), 0, 2 ) );
check_same( '12 lines shown, 4 more counted', array( 12, 4 ), array( count( $lines['shown'] ), $lines['more'] ) );
check_contains( '… and it says so', '4 more', $lines['more_text'] );
$many = array();
for ( $i = 1; $i <= 15; $i++ ) {
	$many[] = array( 'product_id' => 800 + $i, 'label' => 'Over ' . $i, 'kind' => 'over', 'text' => 'The shop has 1 more…' );
}
$lines = $has( 'stock_lines' ) ? Reserve::stock_lines( array_merge( $notes, $many ), 12 ) : array( 'shown' => array(), 'more' => 0, 'more_text' => '' );
check_same( 'a "could be sold twice" line is never cut off by the limit: all 17 shown', 17, count( array_keys( array_column( $lines['shown'], 'kind' ), 'over', true ) ) );
check_same( '… the 14 others are counted, not shown', array( 17, 14 ), array( count( $lines['shown'] ), $lines['more'] ) );
$lines = $has( 'stock_lines' ) ? Reserve::stock_lines( array_slice( $notes, 0, 3 ), 12 ) : array( 'shown' => array(), 'more' => -1, 'more_text' => 'x' );
check_same( 'a short list: every line, no "more"', array( 3, 0, '' ), array( count( $lines['shown'] ), $lines['more'], $lines['more_text'] ) );
// A filtered list (one tank, "Ready now"…) hides groups: the notes are worked out from every open group, then narrowed
// to the products listed — never "the shop has more than the tanks can cover" only because a filter hid a tank.
$two  = array( rr_stay( array( 'id' => 21, 'qty_live' => 2, 'tank_number' => 121 ) ), rr_stay( array( 'id' => 22, 'qty_live' => 3, 'tank_number' => 122 ) ) );
check_same( 'shop 5, 2 + 3 in two Clean Room tanks: no line', array(), Reserve::stock_warnings( array( $row( 5 ) ), $two, array() ) );
check_same( '… counted from one tank alone it would wrongly say "the shop has 3 more" (why the filtered list is not used)', 'over', Reserve::stock_warnings( array( $row( 5 ) ), array( $two[0] ), array() )[0]['kind'] ?? '' );
$other = array( 'product_id' => 777, 'size_slug' => '', 'label' => 'Another Fish', 'stock' => 4, 'kind' => 'over', 'text' => 'The shop has 4 more…' );
check_same( 'the notes of a filtered list: only the products listed', array( 'Invented Goby' ), array_column( $has( 'stock_notes_for' ) ? Reserve::stock_notes_for( array( array_merge( $row( 9 ), array( 'kind' => 'over', 'text' => 'x' ) ), $other ), array( $two[0] ) ) : array(), 'label' ) );
$admin_src = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-admin.php' );
check( 'the Fish groups tab works its notes out from every open group when a filter is on', false !== strpos( $admin_src, 'Reserve::stock_notes_for( Reserve_Shop::stock_warnings( $store, $settings, $every_stay ), $stays )' ) && false !== strpos( $admin_src, '$every_stay     = array_filter( $filters ) ? self::stays_tab_rows( $store, self::filters_from_request( array() ), $today, $settings ) : $stays;' ) );
$view = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/stays.php' );
check( 'the Fish groups tab draws its yellow box from stock_lines() (no silent cut at 12)', false !== strpos( $view, 'Admin::stock_box_html(' ) && false !== strpos( $admin_src, '$lines = Reserve::stock_lines( $stock_notes, $limit );' ) && false === strpos( $view, 'array_slice( (array) $stock_notes, 0, 12 )' ) );

/* ------------------------------------------------------------------ */
echo "\n7. Two unpaid invoices on one group: each customer keeps their own tag\n";

// Invoice 5 (Customer A, no order yet) and invoice 9 (Customer B, whose On-hold order #7001 already holds 1), one group of 2.
$counts = Reserve_Shop::with_invoices(
	array( 9 => array( 'qty' => 1, 'orders' => array( '7001' ), 'holds' => array() ) ),
	array(
		array( 'id' => 7001, 'paid' => false, 'lines' => array( array( 'ref' => 'i:70011', 'qty' => 1, 'held' => array( 9 => 1 ), 'link' => array( 'stay_id' => 9, 'invoice_id' => 9 ) ) ) ),
	),
	array()
);
check_same( 'the On-hold order\'s fish are marked with the invoice it pays', array( 1, array( 9 => 1 ) ), array( $counts[9]['invoice'] ?? null, $counts[9]['invoice_of'] ?? null ) );
$c = Reserve::with_invoice_holds(
	$counts,
	array(
		rr_inv( 9, 5, 1, 'Customer A' ),
		rr_inv( 9, 9, 1, 'Customer B' ),
	)
);
check_same( 'the tag kept is Customer A\'s (still only on an invoice); Customer B\'s fish is RESERVED by their own order', array( 1, array( 'Customer A' ) ), array( $c[9]['on_invoice'], array_column( $c[9]['on_invoices'], 'who' ) ) );
// An order whose invoice is not known (an older line): as before, the lowest invoice number first.
$c = Reserve::with_invoice_holds(
	array( 9 => array( 'qty' => 1, 'orders' => array( '7001' ), 'holds' => array(), 'invoice' => 1 ) ),
	array( rr_inv( 9, 5, 1, 'Customer A' ), rr_inv( 9, 9, 1, 'Customer B' ) )
);
check_same( 'the invoice of the order not known: counted once all the same (1 on invoice, 1 reserved)', 1, $c[9]['on_invoice'] );

fh_finish();
