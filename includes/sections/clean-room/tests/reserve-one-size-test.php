<?php
/**
 * RESERVED for a fish sold in ONE size (a simple product: no sizes on the
 * product, the order line or the tank group). The owner's rule: a paid
 * order holds its fish, and the staff screens say RESERVED.
 *
 * What the proof site showed (past-due proof, "Rev Wrasse C"): a paid
 * order (Processing) for both fish of a group in a Clean Room tank never
 * reserved them — the group stayed FINISHED QT, the order's line sat on
 * "Tank not known". The cause was not the missing Ready to ship day: a
 * line matched by its product was reserved only when the line AND the
 * group both named the same size (Sold_Line::exact()), and a one-size fish
 * names none. A fish with sizes is still never reserved on a guess: a line
 * or a group that leaves its size open, while the other side or the
 * product has sizes, stays "Tank not known".
 *
 * Runs on the stand-in shop (fake-shop-orders.php) and the in-memory
 * store. Invented fish, orders and ids only.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/reserve-one-size-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fake-shop-orders.php';

use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Reserve;
use FisHotel\Misc\Sections\Clean_Room\Reserve_Shop;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Ship_Lines;
use FisHotel\Misc\Sections\Clean_Room\Sold_Line;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

class FST_Shipment {
	public static function get_by_order( $order_id ) {
		return array();
	}
}

add_filter( 'fishotel_cleanroom_batch_present', 'os_true' );
function os_true() {
	return true;
}

$GLOBALS['fh_now'] = '2026-12-03 09:00:00';
$today             = (string) current_time( 'Y-m-d' );
$settings          = Settings::get();
$protocols         = Settings::protocols();

/** A group received into a Spa tank 60 days ago and moved to a Clean Room tank 44 days ago. */
function os_group( Fake_Store $store, $species, $qty, array $more = array(), $sale = null, $spa = 512, $clean = 221 ) {
	global $today, $settings;
	$in   = Replay::add_days( $today, -60 );
	$spa_t = $store->tank_by_number( $spa );
	$id   = $store->create_stay( array_merge( array( 'species' => $species, 'checkin_date' => $in, 'tank_id' => (int) $spa_t['id'] ), $more ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => (int) $spa_t['id'], 'event_at' => Front_Desk::event_at_for_date( $in, $today ) ), $today, $settings );
	$store->record_event( $id, array( 'type' => 'move', 'from_tank_id' => (int) $spa_t['id'], 'to_tank_id' => (int) $store->tank_by_number( $clean )['id'], 'event_at' => Front_Desk::event_at_for_date( Replay::add_days( $today, -44 ), $today ) ), $today, $settings );
	if ( null !== $sale ) {
		$store->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $sale, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
	}
	return $id;
}

function os_held( $item ) {
	return Reserve::held( $item->get_meta( Reserve::META ) );
}

/** The groups as the Board shows them (its tank cards' occupants), after a fresh read. */
function os_room( Fake_Store $store ) {
	global $today, $settings, $protocols;
	Reserve_Shop::reset();
	Reserve_Shop::flush();
	Ship_Lines::flush();
	$out = array();
	foreach ( $store->room( $today, $settings, $protocols )['tanks'] as $tank ) {
		foreach ( $tank['occupants'] as $stay ) {
			$out[ (int) $stay['id'] ] = $stay;
		}
	}
	return $out;
}

$store = new Fake_Store();

/* ------------------------------------------------------------------ */
echo "1. The proof's case: a paid order for both fish of a one-size group with no Ready to ship day\n";

$wrasse = new Fh_Shop_Product( 901, 'Invented Plain Wrasse', array( 'quarantined-fish' ) ); // A simple product: no sizes.
$g_w    = os_group( $store, 'Invented Plain Wrasse', 2, array( 'product_id' => 901 ) );
$o_w    = fh_shop_order( new WC_Order( 4101, 'processing', array(), time() - 3600 ) );
$i_w    = $o_w->add_item( 'Invented Plain Wrasse', 2, $wrasse );
$occ    = os_room( $store );
check_same( 'the group: in a Clean Room tank, finished QT, no Ready to ship day, 2 fish', array( 'cleared', null, 2 ), array( $occ[ $g_w ]['status'], $occ[ $g_w ]['sale_ready_date'], (int) $occ[ $g_w ]['qty_live'] ) );
check_same( 'the paid order\'s line is held in that group', array( $g_w => 2 ), os_held( $i_w ) );
check_same( 'the Board: RESERVED, "all 2 reserved (#4101)"', array( 'reserved', 'reserved', 2, array( '4101' ) ), array( Reserve::state( $occ[ $g_w ] )['key'], Reserve::state( $occ[ $g_w ] )['shown'], (int) $occ[ $g_w ]['reserved'], $occ[ $g_w ]['reserved_orders'] ) );
$found = Reserve::candidates( array( 'ref' => 'i:1', 'name' => 'Invented Plain Wrasse', 'qty' => 2, 'product_id' => 901, 'variation_id' => 0, 'size_slug' => '', 'size_label' => '', 'names' => array(), 'link' => array(), 'held' => array(), 'one_size' => true ), array( $occ[ $g_w ] ), array( $occ[ $g_w ] ) );
check_same( '… found by its product, sure (not "coarse", which is "Tank not known")', array( 'product', array( $g_w ) ), array( $found['rung'], array_map( 'intval', array_column( $found['stays'], 'id' ) ) ) );

/* ------------------------------------------------------------------ */
echo "2. The Ready to ship day is not what decides it\n";

$damsel = new Fh_Shop_Product( 902, 'Invented Plain Damsel', array( 'quarantined-fish' ) );
$g_d    = os_group( $store, 'Invented Plain Damsel', 1, array( 'product_id' => 902 ), Replay::add_days( $today, -20 ) );
$o_d    = fh_shop_order( new WC_Order( 4102, 'processing', array(), time() - 3000 ) );
$i_d    = $o_d->add_item( 'Invented Plain Damsel', 1, $damsel );
$occ    = os_room( $store );
check_same( 'a one-size group that IS ready to ship: held too, RESERVED', array( array( $g_d => 1 ), 'reserved' ), array( os_held( $i_d ), Reserve::state( $occ[ $g_d ] )['key'] ) );

/* ------------------------------------------------------------------ */
echo "3. A size left open while sizes exist is still never a reservation by itself\n";

$tang   = new Fh_Shop_Product( 903, 'Invented Size Tang', array( 'quarantined-fish' ) );
$tang_m = new Fh_Shop_Product( 904, 'Invented Size Tang - Medium', array(), 903, array( 'pa_size' => 'medium' ) );
$g_t    = os_group( $store, 'Invented Size Tang', 2, array( 'product_id' => 903, 'size_slug' => 'medium', 'size_label' => 'Medium' ) );
$g_u    = os_group( $store, 'Invented Size Tang', 2, array( 'product_id' => 903 ) ); // A group whose size nobody wrote down.
$o_t    = fh_shop_order( new WC_Order( 4103, 'processing', array(), time() - 2000 ) );
$i_t1   = $o_t->add_item( 'Invented Size Tang', 1, $tang ); // The product, no size on the line.
$i_t2   = $o_t->add_item( 'Invented Size Tang - Large', 1, $tang_m, array( 'pa_size' => 'large' ) ); // A size no group has.
os_room( $store );
check_same( 'a line with no size of a fish that has sizes: not reserved (a guess)', array(), os_held( $i_t1 ) );
check_same( 'a Large line, only a Medium group and one with no size: not reserved (a guess)', array(), os_held( $i_t2 ) );

$line = array( 'name' => 'Invented Size Tang', 'product_id' => 903, 'variation_id' => 0, 'size_slug' => '' );
check_same( 'Sold_Line::exact(): no size on the line, the group\'s size written: a guess', false, Sold_Line::exact( $line, array( 'product_id' => 903, 'species' => 'Invented Size Tang', 'size_slug' => 'medium' ) ) );
check_same( 'Sold_Line::exact(): a size on the line, none on the group: a guess', false, Sold_Line::exact( array_merge( $line, array( 'size_slug' => 'medium' ) ), array( 'product_id' => 903, 'species' => 'Invented Size Tang', 'size_slug' => null ) ) );
check_same( 'Sold_Line::exact(): a variation with no size, a group with none: a guess', false, Sold_Line::exact( array_merge( $line, array( 'variation_id' => 904 ) ), array( 'product_id' => 903, 'species' => 'Invented Size Tang', 'size_slug' => null ) ) );
check_same( 'Sold_Line::exact(): matched by the name only, no size either side: a guess', false, Sold_Line::exact( array( 'name' => 'Invented Size Tang', 'product_id' => 0, 'variation_id' => 0, 'size_slug' => '' ), array( 'product_id' => 0, 'species' => 'Invented Size Tang', 'size_slug' => null ) ) );
check_same( 'Sold_Line::exact(): another product: never', false, Sold_Line::exact( $line, array( 'product_id' => 905, 'species' => 'Invented Size Tang', 'size_slug' => null ) ) );
check_same( 'Sold_Line::exact(): the same product the shop calls simple (one size), no size anywhere: sure', true, Sold_Line::exact( array( 'name' => 'Invented Plain Wrasse', 'product_id' => 901, 'variation_id' => 0, 'size_slug' => '', 'one_size' => true ), array( 'product_id' => 901, 'species' => 'Invented Plain Wrasse', 'size_slug' => null ) ) );
check_same( 'Sold_Line::exact(): the same, but the shop never said it is simple (a variable product\'s own line): a guess', false, Sold_Line::exact( array( 'name' => 'Invented Plain Wrasse', 'product_id' => 901, 'variation_id' => 0, 'size_slug' => '' ), array( 'product_id' => 901, 'species' => 'Invented Plain Wrasse', 'size_slug' => null ) ) );
check_same( 'Sold_Line::exact(): one size, but the group has a size label written: a guess', false, Sold_Line::exact( array( 'name' => 'Invented Plain Wrasse', 'product_id' => 901, 'variation_id' => 0, 'size_slug' => '', 'one_size' => true ), array( 'product_id' => 901, 'species' => 'Invented Plain Wrasse', 'size_slug' => null, 'size_label' => 'Large' ) ) );
check_same( 'Ship_Lines::item_facts(): the shop\'s word — a simple product is one size; a variation or a variable product is not', array( true, false, false ), array( \FisHotel\Misc\Sections\Clean_Room\Ship_Lines::item_facts( new Fh_Shop_Item( 1, 'W', 1, $wrasse ) )['one_size'], \FisHotel\Misc\Sections\Clean_Room\Ship_Lines::item_facts( new Fh_Shop_Item( 2, 'T', 1, $tang_m ) )['one_size'], \FisHotel\Misc\Sections\Clean_Room\Ship_Lines::item_facts( new Fh_Shop_Item( 3, 'T', 1, $tang ) )['one_size'] ) );

$fl = \FisHotel\Misc\Sections\Clean_Room\Feeding::fish_lines(
	array(
		'id'   => 1,
		'rows' => array(
			array( 'type' => 'product', 'name' => 'Invented Plain Wrasse', 'qty' => 1, 'product_id' => 901, 'categories' => array( 'quarantined-fish' ), 'one_size' => true ),
			array( 'type' => 'invoice_fish', 'name' => 'Invented Plain Wrasse', 'qty' => 1, 'product_id' => 901, 'categories' => array( 'quarantined-fish' ), 'one_size' => true ),
		),
	),
	array( 'quarantined-fish' )
);
check_same( 'Feeding::fish_lines(): the one-size word only on a shop product\'s own line (an invoice\'s line is the invoice, not the fish)', array( true, false ), array_column( $fl, 'one_size' ) );

/* ------------------------------------------------------------------ */
echo "4. Only the fish it has: two one-size groups, a line of three\n";

$goby = new Fh_Shop_Product( 906, 'Invented Plain Goby', array( 'quarantined-fish' ) );
$g_g1 = os_group( $store, 'Invented Plain Goby', 2, array( 'product_id' => 906 ), Replay::add_days( $today, -20 ) );
$g_g2 = os_group( $store, 'Invented Plain Goby', 2, array( 'product_id' => 906 ), null, 513, 222 );
$o_g  = fh_shop_order( new WC_Order( 4104, 'on-hold', array(), time() - 1000 ) );
$i_g  = $o_g->add_item( 'Invented Plain Goby', 3, $goby );
$occ  = os_room( $store );
check_same( 'spread over the two groups, the one for sale first', array( $g_g1 => 2, $g_g2 => 1 ), os_held( $i_g ) );
check_same( '… RESERVED on the first, "1 of 2 reserved" on the second', array( 'reserved', 'cleared', true ), array( Reserve::state( $occ[ $g_g1 ] )['key'], Reserve::state( $occ[ $g_g2 ] )['key'], Reserve::state( $occ[ $g_g2 ] )['part'] ) );

/* ------------------------------------------------------------------ */
echo "5. Not paid yet holds nothing of its own (unchanged)\n";

$blenny = new Fh_Shop_Product( 907, 'Invented Plain Blenny', array( 'quarantined-fish' ) );
$g_b    = os_group( $store, 'Invented Plain Blenny', 1, array( 'product_id' => 907 ) );
$o_b    = fh_shop_order( new WC_Order( 4105, 'pending', array(), time() - 500 ) );
$i_b    = $o_b->add_item( 'Invented Plain Blenny', 1, $blenny );
$occ    = os_room( $store );
check_same( 'a Pending payment order: nothing held, the group not RESERVED', array( array(), 'cleared' ), array( os_held( $i_b ), Reserve::state( $occ[ $g_b ] )['key'] ) );

/* ------------------------------------------------------------------ */
echo "6. A paid shop order never takes fish promised on another customer's unpaid invoice\n";

// The Invoices lookup, as the site's database would answer it: published, not paid, product in the shop.
$GLOBALS['os_invoices'] = array();
add_filter( 'fishotel_cleanroom_invoice_holds', 'os_invoice_rows', 10, 2 );
function os_invoice_rows( $rows, $stay_ids ) {
	$out = array();
	foreach ( $GLOBALS['os_invoices'] as $r ) {
		if ( in_array( (int) $r['stay_id'], array_map( 'intval', (array) $stay_ids ), true ) ) {
			$out[] = $r;
		}
	}
	return $out;
}
function os_inv( $stay_id, $invoice_id, $qty, $who ) {
	return array( 'stay_id' => (int) $stay_id, 'invoice_id' => (int) $invoice_id, 'qty' => (int) $qty, 'who' => $who, 'date' => '2026-11-30', 'url' => '' );
}

// The review's case: one group, both fish on Otto's unpaid invoice, then a paid shop order for 1.
$inv_damsel = new Fh_Shop_Product( 921, 'Invented Invoiced Damsel', array( 'quarantined-fish' ) );
$g_inv      = os_group( $store, 'Invented Invoiced Damsel', 2, array( 'product_id' => 921 ), Replay::add_days( $today, -20 ) );
$GLOBALS['os_invoices'][] = os_inv( $g_inv, 801, 2, 'Otto Samplefin' );
$o_inv  = fh_shop_order( new WC_Order( 4121, 'processing', array(), time() - 400 ) );
$i_inv  = $o_inv->add_item( 'Invented Invoiced Damsel', 1, $inv_damsel );
$occ    = os_room( $store );
check_same( 'the shop order\'s line holds nothing: both fish stay with Otto\'s invoice', array(), os_held( $i_inv ) );
check_same( '… the group still reads ON INVOICE (UNPAID), 0 reserved, 2 on the invoice', array( 'invoiced', 0, 2 ), array( Reserve::state( $occ[ $g_inv ] )['key'], (int) $occ[ $g_inv ]['reserved'], (int) $occ[ $g_inv ]['on_invoice'] ) );
check_same( '… and nothing promised twice (the invoices fit)', 0, Reserve::over_promised( $occ[ $g_inv ] ) );

// Two groups: the one that ships first is all on an invoice; the other is free. The free one is taken.
$inv_goby = new Fh_Shop_Product( 922, 'Invented Invoiced Goby', array( 'quarantined-fish' ) );
$g_first  = os_group( $store, 'Invented Invoiced Goby', 2, array( 'product_id' => 922 ), Replay::add_days( $today, -30 ) );
$g_second = os_group( $store, 'Invented Invoiced Goby', 2, array( 'product_id' => 922 ), Replay::add_days( $today, -5 ), 513, 222 );
$GLOBALS['os_invoices'][] = os_inv( $g_first, 802, 2, 'Maria Testwell' );
$o_goby = fh_shop_order( new WC_Order( 4122, 'processing', array(), time() - 300 ) );
$i_goby = $o_goby->add_item( 'Invented Invoiced Goby', 1, $inv_goby );
$occ    = os_room( $store );
check_same( 'two groups, the first all on an invoice: the shop order takes the free group\'s fish', array( $g_second => 1 ), os_held( $i_goby ) );
check_same( '… the invoiced group keeps both for the invoice', array( 'invoiced', 0, 2 ), array( Reserve::state( $occ[ $g_first ] )['key'], (int) $occ[ $g_first ]['reserved'], (int) $occ[ $g_first ]['on_invoice'] ) );

// An invoice for 1 of 2: a paid order for 2 takes only the 1 nobody was promised.
$inv_blenny = new Fh_Shop_Product( 923, 'Invented Invoiced Blenny', array( 'quarantined-fish' ) );
$g_half     = os_group( $store, 'Invented Invoiced Blenny', 2, array( 'product_id' => 923 ), Replay::add_days( $today, -20 ) );
$GLOBALS['os_invoices'][] = os_inv( $g_half, 803, 1, 'Otto Samplefin' );
$o_half = fh_shop_order( new WC_Order( 4123, 'processing', array(), time() - 200 ) );
$i_half = $o_half->add_item( 'Invented Invoiced Blenny', 2, $inv_blenny );
$occ    = os_room( $store );
check_same( 'an invoice for 1 of 2: a paid order for 2 holds only the free 1', array( $g_half => 1 ), os_held( $i_half ) );
check_same( '… the group: 1 reserved, 1 on the invoice', array( 1, 1 ), array( (int) $occ[ $g_half ]['reserved'], (int) $occ[ $g_half ]['on_invoice'] ) );

// A fish WITH sizes: the same rule (a Medium line, the Medium group all on an invoice).
$sz_parent = new Fh_Shop_Product( 924, 'Invented Invoiced Tang', array( 'quarantined-fish' ) );
$sz_medium = new Fh_Shop_Product( 925, 'Invented Invoiced Tang - Medium', array(), 924, array( 'pa_size' => 'medium' ) );
$g_sized   = os_group( $store, 'Invented Invoiced Tang', 1, array( 'product_id' => 924, 'size_slug' => 'medium', 'size_label' => 'Medium' ), Replay::add_days( $today, -20 ) );
$GLOBALS['os_invoices'][] = os_inv( $g_sized, 804, 1, 'Maria Testwell' );
$o_sized = fh_shop_order( new WC_Order( 4124, 'processing', array(), time() - 100 ) );
$i_sized = $o_sized->add_item( 'Invented Invoiced Tang - Medium', 1, $sz_medium, array( 'pa_size' => 'medium' ) );
$occ     = os_room( $store );
check_same( 'a Medium line, the only Medium on an invoice: nothing taken, still ON INVOICE (UNPAID)', array( array(), 'invoiced' ), array( os_held( $i_sized ), Reserve::state( $occ[ $g_sized ] )['key'] ) );

// A new paid order worked out on its own (the order hook: Reserve_Shop::process(), the counts read once before).
$inv_chromis = new Fh_Shop_Product( 926, 'Invented Invoiced Chromis', array( 'quarantined-fish' ) );
$g_hook      = os_group( $store, 'Invented Invoiced Chromis', 1, array( 'product_id' => 926 ), Replay::add_days( $today, -20 ) );
$GLOBALS['os_invoices'][] = os_inv( $g_hook, 805, 1, 'Otto Samplefin' );
os_room( $store );
$o_hook = fh_shop_order( new WC_Order( 4125, 'processing', array(), time() - 50 ) );
$i_hook = $o_hook->add_item( 'Invented Invoiced Chromis', 1, $inv_chromis );
Reserve_Shop::process( $store, $settings, 4125, false );
check_same( 'the order hook on its own: the invoiced fish is not taken either', array(), os_held( $i_hook ) );

// The invoice withdrawn: the shop order takes the fish on the next read.
$GLOBALS['os_invoices'] = array_values( array_filter( $GLOBALS['os_invoices'], static function ( $r ) { return 801 !== (int) $r['invoice_id']; } ) );
$occ = os_room( $store );
check_same( 'Otto\'s invoice withdrawn: the paid order holds 1 fish at once (1 of 2 reserved, nothing on an invoice)', array( array( $g_inv => 1 ), 1, 0 ), array( os_held( $i_inv ), (int) $occ[ $g_inv ]['reserved'], (int) $occ[ $g_inv ]['on_invoice'] ) );

// Pure: the promise is counted only once — an order of the invoice itself (On hold: not paid) holds its fish
// by the Invoices link, and those fish are no longer "promised" on top.
check_same( 'Reserve::promised(): fish per group from the lookup\'s rows (a bad row is skipped)', array( 7 => 3, 8 => 1 ), Reserve::promised( array( os_inv( 7, 1, 2, 'A' ), os_inv( 7, 2, 1, 'B' ), os_inv( 8, 3, 1, 'C' ), array( 'stay_id' => 0, 'qty' => 4 ), array( 'stay_id' => 9, 'qty' => 0 ), 'junk' ) ) );
$pg     = array( 'id' => 7, 'qty_live' => 3, 'product_id' => 931, 'species' => 'Pure Damsel', 'size_slug' => null, 'size_label' => null, 'sale_ready' => true, 'sale_ready_date' => '2026-11-01', 'checkin_date' => '2026-10-01' );
$p_line = array( 'name' => 'Pure Damsel', 'product_id' => 931, 'variation_id' => 0, 'size_slug' => '', 'size_label' => '', 'names' => array(), 'link' => array(), 'held' => array(), 'one_size' => true );
$p_inv  = array(
	'id'     => 5001,
	'number' => '5001',
	'paid'   => false,
	'lines'  => array( array_merge( $p_line, array( 'ref' => 'i:51', 'item_id' => 51, 'qty' => 2, 'link' => array( 'stay_id' => 7 ) ) ) ),
);
$p_shop = array(
	'id'     => 5002,
	'number' => '5002',
	'paid'   => true,
	'lines'  => array( array_merge( $p_line, array( 'ref' => 'i:52', 'item_id' => 52, 'qty' => 2 ) ) ),
);
$plan = Reserve::plan( array( $p_inv, $p_shop ), array( $pg ), array( $pg ), array(), array(), array( 7 => 2 ) );
check_same( 'Reserve::plan(): the invoice\'s own order (not paid) takes its 2 by the link; the shop order gets the 1 left', array( 5001 => array( 'i:51' => array( 7 => 2 ) ), 5002 => array( 'i:52' => array( 7 => 1 ) ) ), $plan['adds'] );
$plan = Reserve::plan( array( $p_shop, $p_inv ), array( $pg ), array( $pg ), array(), array(), array( 7 => 2 ) );
check_same( '… the shop order first (older): still only the 1 not promised; the invoice\'s order then gets its 2', array( 5002 => array( 'i:52' => array( 7 => 1 ) ), 5001 => array( 'i:51' => array( 7 => 2 ) ) ), $plan['adds'] );
$plan = Reserve::plan( array( $p_shop ), array( $pg ), array( $pg ), array(), array(), array() );
check_same( '… with nothing promised: the shop order takes both', array( 5002 => array( 'i:52' => array( 7 => 2 ) ) ), $plan['adds'] );
$p_paid = array(
	'id'     => 5003,
	'number' => '5003',
	'paid'   => true,
	'lines'  => array( array_merge( $p_line, array( 'ref' => 'i:53', 'item_id' => 53, 'qty' => 1, 'held' => array( 7 => 1 ), 'link' => array( 'stay_id' => 7 ) ) ) ),
);
$plan = Reserve::plan( array( $p_paid, $p_shop ), array( $pg ), array( $pg ), array(), array(), array( 7 => 1 ) );
check_same( '… Maria\'s PAID invoice order holds 1 by its link, Otto\'s unpaid invoice promises 1 more: the shop order gets only the 1 left (a paid order never stands in for another invoice\'s promise)', array( 5002 => array( 'i:52' => array( 7 => 1 ) ) ), $plan['adds'] );
check_same( 'Reserve::assign(): a group\'s promised fish are not free', array( 7 => 1 ), Reserve::assign( 3, array( $pg ), array(), array( 7 => 2 ) ) );

/* ------------------------------------------------------------------ */
echo "7. Holds by hand for a one-size fish\n";

$h_stay = array( 'id' => 77, 'status' => 'cleared', 'sale_ready' => true, 'qty_live' => 3, 'reserved' => 0, 'species' => 'Invented Plain Wrasse', 'product_id' => 901, 'size_slug' => null, 'size_label' => null );
$h_line = array( 'ref' => 'i:71', 'item_id' => 71, 'qty' => 1, 'name' => 'Invented Plain Wrasse', 'product_id' => 901, 'variation_id' => 0, 'size_slug' => '', 'size_label' => '', 'names' => array(), 'link' => array(), 'held' => array(), 'one_size' => true );
$h_acct = array( 'id' => 1, 'stay_id' => 77, 'qty' => 2, 'asked' => 2, 'who' => 'Ann B.', 'user_id' => 42, 'email' => 'ann@example.test', 'at' => 1000, 'not' => array() );
$h_type = array( 'id' => 2, 'stay_id' => 77, 'qty' => 1, 'asked' => 1, 'who' => 'Mike S.', 'user_id' => 0, 'email' => '', 'at' => 1000, 'not' => array() );
$h_by   = array( 77 => $h_stay );
check_same( 'Holds::for_line(): Ann\'s own one-size line takes her hold', array( 1 ), array_column( \FisHotel\Misc\Sections\Clean_Room\Holds::for_line( $h_line, array( 'user_id' => 42 ), array( 1 => $h_acct ), $h_by ), 'id' ) );
check_same( '… not another customer', array(), \FisHotel\Misc\Sections\Clean_Room\Holds::for_line( $h_line, array( 'user_id' => 43, 'email' => 'otto@example.test' ), array( 1 => $h_acct ), $h_by ) );
check_same( '… not a line the shop never called one size (a guess)', array(), \FisHotel\Misc\Sections\Clean_Room\Holds::for_line( array_merge( $h_line, array( 'one_size' => false ) ), array( 'user_id' => 42 ), array( 1 => $h_acct ), $h_by ) );
check_same( '… not a one-size line of another product', array(), \FisHotel\Misc\Sections\Clean_Room\Holds::for_line( array_merge( $h_line, array( 'product_id' => 902, 'name' => 'Invented Plain Wrasse' ) ), array( 'user_id' => 42 ), array( 1 => $h_acct ), $h_by ) );
check_same( 'Holds::give_refuse(): a one-size hold given to a one-size line of its fish: given', '', \FisHotel\Misc\Sections\Clean_Room\Holds::give_refuse( $h_type, $h_line, $h_stay, array() ) );
check( '… to a one-size line of another product: refused', '' !== \FisHotel\Misc\Sections\Clean_Room\Holds::give_refuse( $h_type, array_merge( $h_line, array( 'product_id' => 902 ) ), $h_stay, array() ) );
$h_orders = array( array( 'id' => 6001, 'number' => '6001', 'created' => 2000, 'lines' => array( $h_line ) ) );
check_same( 'Holds::suggestions(): a typed-name hold is suggested to a later one-size order of that fish', array( array( 2, 6001, 'i:71' ) ), array_map( static function ( $s ) { return array( (int) $s['hold_id'], (int) $s['order_id'], (string) $s['ref'] ); }, \FisHotel\Misc\Sections\Clean_Room\Holds::suggestions( $h_orders, array( 2 => $h_type ), $h_by ) ) );
check_same( '… never to a one-size order of another product', array(), \FisHotel\Misc\Sections\Clean_Room\Holds::suggestions( array( array( 'id' => 6002, 'number' => '6002', 'created' => 2000, 'lines' => array( array_merge( $h_line, array( 'product_id' => 902 ) ) ) ) ), array( 2 => $h_type ), $h_by ) );
$plan = Reserve::plan( array( array( 'id' => 6003, 'number' => '6003', 'paid' => true, 'customer' => array( 'user_id' => 42 ), 'lines' => array( array_merge( $h_line, array( 'ref' => 'i:73', 'item_id' => 73 ) ) ) ) ), array( $h_stay ), array( $h_stay ), \FisHotel\Misc\Sections\Clean_Room\Holds::add_to( array(), array( 1 => $h_acct ) ), array( 1 => $h_acct ) );
check_same( 'Reserve::plan(): Ann\'s paid one-size order takes 1 of her 2 held (the top rung)', array( array( 6003 => array( 'i:73' => array( 77 => 1 ) ) ), array( 1 ), 1 ), array( $plan['adds'], array_keys( $plan['takes'] ), (int) $plan['holds'][1]['qty'] ) );

/* ------------------------------------------------------------------ */
echo "8. Every part of the one-size rule is needed\n";

$one = array( 'name' => 'Invented Plain Wrasse', 'product_id' => 901, 'variation_id' => 0, 'size_slug' => '', 'size_label' => '', 'one_size' => true );
$grp = array( 'product_id' => 901, 'species' => 'Invented Plain Wrasse', 'size_slug' => null, 'size_label' => null );
check_same( 'Sold_Line::exact(): one size, the group has a size SLUG written (no label): a guess', false, Sold_Line::exact( $one, array_merge( $grp, array( 'size_slug' => 'medium' ) ) ) );
check_same( 'Sold_Line::exact(): one size, a group of ANOTHER product with no size: never', false, Sold_Line::exact( $one, array_merge( $grp, array( 'product_id' => 905, 'species' => 'Invented Other Fish' ) ) ) );
check_same( 'Sold_Line::exact(): one size, a group with no product, the same name: a guess', false, Sold_Line::exact( $one, array_merge( $grp, array( 'product_id' => 0 ) ) ) );
check_same( 'Sold_Line::exact(): "one size" said, but the line was bought as a variation: a guess', false, Sold_Line::exact( array_merge( $one, array( 'variation_id' => 9011 ) ), $grp ) );
check_same( 'Sold_Line::exact(): "one size" said, but the line names a size slug: a guess', false, Sold_Line::exact( array_merge( $one, array( 'size_slug' => 'medium' ) ), $grp ) );
check_same( 'Sold_Line::exact(): "one size" said, but the line names a size label: a guess', false, Sold_Line::exact( array_merge( $one, array( 'size_label' => 'Large' ) ), $grp ) );
check_same( 'Sold_Line::line(): one_size only with a product, no variation, no size slug, no size label', array( true, false, false, false, false, false ), array(
	Sold_Line::line( $one )['one_size'],
	Sold_Line::line( array_merge( $one, array( 'product_id' => 0 ) ) )['one_size'],
	Sold_Line::line( array_merge( $one, array( 'variation_id' => 9011 ) ) )['one_size'],
	Sold_Line::line( array_merge( $one, array( 'size_slug' => 'medium' ) ) )['one_size'],
	Sold_Line::line( array_merge( $one, array( 'size_label' => 'Large' ) ) )['one_size'],
	Sold_Line::line( array_merge( $one, array( 'one_size' => false ) ) )['one_size'],
) );
class Os_Typed_Product extends Fh_Shop_Product {
	private $type;
	public function __construct( $id, $title, $type ) {
		parent::__construct( $id, $title, array( 'quarantined-fish' ) );
		$this->type = (string) $type;
	}
	public function get_type() {
		return $this->type;
	}
}
$types = array();
foreach ( array( 'simple', 'grouped', 'external', 'bundle', 'variable', 'variation' ) as $n => $type ) {
	$types[ $type ] = Ship_Lines::item_facts( new Fh_Shop_Item( 80 + $n, 'T', 1, new Os_Typed_Product( 940 + $n, 'Invented Typed Fish', $type ) ) )['one_size'];
}
check_same( 'Ship_Lines::item_facts(): one size only for the shop\'s own word "simple" (grouped, external, a bundle: never)', array( 'simple' => true, 'grouped' => false, 'external' => false, 'bundle' => false, 'variable' => false, 'variation' => false ), $types );

fh_finish();
