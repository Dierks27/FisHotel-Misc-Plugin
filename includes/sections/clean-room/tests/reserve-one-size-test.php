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

fh_finish();
