<?php
/**
 * A fish of a paid invoice and its bag — the faults a review found in
 * 0.46.28's first build, and the guards no test watched. On invented
 * products, invoices, tank groups and orders:
 *
 *   1. one line reserved from two tank groups that give different bags
 *      gets NO bag (the owner chooses one) — never the first group's bag
 *      for every fish, whatever order the groups are written in;
 *   2. while a fish has no bag, no reader gets a box worked out without
 *      it: the shipment plan (the theme's Shipments box) and Foam Cuts
 *      get no suggested box; a box the owner confirmed still counts;
 *   3. a screen that lists many orders reads the invoices and the tank
 *      groups of all of them in ONE grouped read each
 *      (fishotel_packing_prime_orders()); a line that needs no lookup
 *      costs nothing, and a sticker never works out a plan;
 *   5. order lines changed after payment: when the lines of a name no
 *      longer match the invoice's records of that name, a record is used
 *      only when every record of that name gives the same bag;
 *   6. a line with no product that is not a fish gets no bag from its name
 *      or a tank group;
 *   and the review's untested guards (M08 … M47).
 *
 * Nothing here writes, but the owner's own click.
 *
 * Run from the plugin root:  php includes/sections/packing/tests/invoice-fish-fix-test.php
 */

require_once __DIR__ . '/invoice-fish-fakes.php';

if ( ! function_exists( 'has_filter' ) ) {
	function has_filter( $hook, $callback = false ) {
		return false;
	}
}
if ( ! function_exists( 'wc_get_orders' ) ) {
	function wc_get_orders( $args = array() ) {
		return array();
	}
}

use FisHotel\Misc\Sections\Packing\Bags;
use FisHotel\Misc\Sections\Packing\Lines;
use FisHotel\Misc\Sections\Packing\Order_Box;
use FisHotel\Misc\Sections\Packing\Order_Packing;
use FisHotel\Misc\Sections\Packing\Packing;
use FisHotel\Misc\Sections\Packing\Shipment_Plan;

$lookup = '\\FisHotel\\Misc\\Sections\\Packing\\Lookup';

/**
 * A line WooCommerce says is not a product line (a fee, shipping).
 */
class Fh_Fake_Fee_Item extends Fh_Fake_Item {
	public function is_type( $type ) {
		return 'fee' === $type;
	}
}

/**
 * The bag id of a line of a suggestion (null = none).
 */
function fh_fix_bag( array $result, $index ) {
	return isset( $result['lines'][ $index ]['bag']['id'] ) ? (int) $result['lines'][ $index ]['bag']['id'] : null;
}

Packing::set_enabled( true );
fh_login( 5, array( 'manage_woocommerce' ) );

echo "1. One line, two tank groups of different sizes\n";
fh_inv_catalogue();
$GLOBALS['fh_stays'] = array(
	7  => array( 'product_id' => 0, 'size_slug' => 'small' ), // Small bag.
	8  => array( 'product_id' => 0, 'size_slug' => 'big' ),   // Large bag.
	17 => array( 'product_id' => 0, 'size_slug' => 'tiny' ),  // Small bag too.
	18 => array( 'product_id' => 0, 'size_slug' => 'show' ),  // No bag for that size.
);
$order  = fh_inv_order(
	630,
	array(
		fh_inv_line( 1, 'Split Goby', 2, 150, array( '_fh_stay' => '{"7":1,"8":1}' ) ),
		fh_inv_line( 2, 'Split Goby Too', 2, 150, array( '_fh_stay' => '{"8":1,"7":1}' ) ),
		fh_inv_line( 3, 'Same Bag Goby', 2, 150, array( '_fh_stay' => '{"7":1,"17":1}' ) ),
		fh_inv_line( 4, 'Half Known Goby', 2, 150, array( '_fh_stay' => '{"7":1,"18":1}' ) ),
		fh_inv_line( 5, 'Named Split Goby (Small (1-2"))', 2, 150, array( '_fh_stay' => '{"7":1,"8":1}' ) ),
	)
);
$result = fh_suggest_inv( $order );
check_same( 'two groups that give different bags: no bag, whatever order they are written in; the same bag from both: that bag; one group with no bag for its size: no bag; a size in the name does not overrule two groups that disagree', array( null, null, 1, null, null ), array( fh_fix_bag( $result, 0 ), fh_fix_bag( $result, 1 ), fh_fix_bag( $result, 2 ), fh_fix_bag( $result, 3 ), fh_fix_bag( $result, 4 ) ) );
check( 'the suggestion is incomplete and names them, so the owner chooses their bag', false === $result['complete'] && array( 'Split Goby', 'Split Goby Too', 'Half Known Goby', 'Named Split Goby (Small (1-2"))' ) === array_column( $result['incomplete'], 'name' ) && true === $result['incomplete'][0]['choose'], fh_test_export( $result['incomplete'] ) );
check( 'Bags::for_item() (the pick list) says the same: none for the mixed line', null === Bags::for_item( $order->items[1], $settings, $standard ) && null === Bags::for_item( $order->items[2], $settings, $standard ) );
$snapshot = wp_json_encode( array( array( 'name' => 'Kept Split Goby', 'qty' => 2, 'price' => 10, 'kind' => 'fish' ) ) );
$order    = fh_inv_order( 631, array( new Fh_Fake_Item( 1, 'Kept Invoice (1/2/26)', 1, 140, array( '_fh_invoice_lines' => $snapshot, '_fh_invoice_product_id' => '140', '_fh_stay_0' => '{"8":1,"7":1}' ) ) ) );
$result   = fh_suggest_inv( $order );
check_same( 'one fish of an Invoice kept as one line, from two such groups: no bag either', array( '2 × Kept Split Goby → none' ), fh_inv_lines( $result ) );

echo "2. While a fish has no bag, no reader gets a box worked out without it\n";
fh_inv_catalogue();
$order    = fh_inv_order(
	640,
	array(
		fh_inv_line( 1, 'Typed Blenny', 1, 151 ),
		new Fh_Fake_Item( 2, 'Shop Goby - Small', 1, 100, array( 'pa_size' => 'small' ), 101 ),
	)
);
$suggest  = fh_suggest_inv( $order );
check( 'the suggestion itself still has the box worked out from the fish that have bags, and says it is incomplete', $suggest['boxes'] && false === $suggest['complete'] );
$plan = Shipment_Plan::build( $suggest, $settings['bags'], null, 640 );
check( 'the shipment plan (what the theme\'s Shipments box fills in from) has no suggested box while a fish has no bag', array() === $plan['boxes'] && '' === $plan['from'], fh_test_export( array( $plan['boxes'], $plan['from'] ) ) );
check( '… it says the plan is not complete, and which fish has no bag', false === ( $plan['complete'] ?? null ) && array( '1 × Typed Blenny' ) === ( $plan['missing'] ?? null ), fh_test_export( array( $plan['complete'] ?? 'absent', $plan['missing'] ?? 'absent' ) ) );
check( '… its lines are still there (the bags to pull are counted)', 2 === count( $plan['lines'] ) );
$whole = Shipment_Plan::build( fh_suggest_inv( fh_inv_order( 641, array( new Fh_Fake_Item( 2, 'Shop Goby - Small', 1, 100, array( 'pa_size' => 'small' ), 101 ) ) ) ), $settings['bags'], null, 641 );
check( 'an order whose every fish has a bag keeps its suggested box, and says it is complete', 1 === count( $whole['boxes'] ) && 'suggestion' === $whole['from'] && true === ( $whole['complete'] ?? null ) && array() === ( $whole['missing'] ?? null ), fh_test_export( array( $whole['from'], $whole['complete'] ?? 'absent' ) ) );

require_once FISHOTEL_MISC_PATH . 'includes/sections/foam-cuts/class-foam-cuts.php';
\FisHotel\Misc\Sections\Foam_Cuts\Foam_Cuts::load();
update_option( \FisHotel\Misc\Sections\Foam_Cuts\Boxes::SECTIONS_OPTION, array( 'foam-cuts', 'packing' ) );
$foam_list = \FisHotel\Misc\Sections\Foam_Cuts\Boxes::all( \FisHotel\Misc\Sections\Foam_Cuts\Settings::defaults() )['boxes'];
Order_Packing::forget();
$found = \FisHotel\Misc\Sections\Foam_Cuts\Orders::order_boxes( wc_get_order( 640 ), $foam_list );
check_same( 'Foam Cuts counts no box for it: the order is one "without a box" until its fish has a bag', array( '', array() ), array( $found['how'], $found['boxes'] ) );
Order_Packing::forget();
$found = \FisHotel\Misc\Sections\Foam_Cuts\Orders::order_boxes( wc_get_order( 641 ), $foam_list );
check( '… an order whose every fish has a bag is counted as before', 'suggested' === $found['how'] && 1 === count( $found['boxes'] ), fh_test_export( $found ) );
$out = Order_Packing::confirm_request( array( '_wpnonce' => $nonce, 'order_id' => '640', 'op' => 'confirm', 'choice' => 'long 20', 'count' => '1' ) );
Order_Packing::forget();
$found = \FisHotel\Misc\Sections\Foam_Cuts\Orders::order_boxes( wc_get_order( 640 ), $foam_list );
$plan  = Shipment_Plan::build( fh_suggest_inv( wc_get_order( 640 ) ), $settings['bags'], null, 640 );
check( 'a box the owner chose by hand still counts, for Foam Cuts and the shipment plan', 200 === $out['status'] && 'confirmed' === $found['how'] && 1 === count( $plan['boxes'] ) && 'confirmed' === $plan['from'], fh_test_export( array( $out['message'] ?? '', $found['how'], $plan['from'] ) ) );

echo "3. A screen that lists many orders: one grouped read\n";
fh_inv_catalogue();
$GLOBALS['fh_stays']    = array( 7 => array( 'product_id' => 0, 'size_slug' => 'small' ), 8 => array( 'product_id' => 0, 'size_slug' => 'big' ) );
$GLOBALS['fh_inv'][650] = array( array( 'id' => 20, 'product_id' => 160, 'lines' => array( fh_rec( 'Listed Goby', 100, 101, 'small' ) ) ) );
$GLOBALS['fh_inv'][651] = array( array( 'id' => 21, 'product_id' => 161, 'lines' => array( fh_rec( 'Listed Tang', 110, null, 'big' ) ) ) );
$a = fh_inv_order( 650, array( fh_inv_line( 1, 'Listed Goby', 1, 160, array( '_fh_stay' => '{"7":1}' ) ), new Fh_Fake_Item( 2, 'Shop Goby - Small', 1, 100, array( 'pa_size' => 'small' ), 101 ) ) );
$b = fh_inv_order( 651, array( fh_inv_line( 1, 'Listed Tang', 1, 161, array( '_fh_stay' => '{"8":1}' ) ), new Fh_Fake_Item( 2, 'Sample Sticker', 1, 0, array( '_fh_sticker' => 'free', '_fh_stay' => '{"9":1}' ) ) ) );
$c = fh_inv_order( 652, array( new Fh_Fake_Item( 1, 'Shop Goby - Small', 1, 100, array( 'pa_size' => 'small' ), 101 ) ) );
check( 'the contract is there', function_exists( 'fishotel_packing_prime_orders' ) );
if ( function_exists( 'fishotel_packing_prime_orders' ) ) {
	fishotel_packing_prime_orders( array( 650, 651, 652 ) );
	$bags = array();
	foreach ( array( $a, $b, $c ) as $one ) {
		foreach ( $one->items as $item ) {
			$got    = fishotel_packing_bag_for_item( $item );
			$bags[] = is_array( $got ) ? (int) ( $got['min']['id'] ?? $got['id'] ) : null; // Its smallest bag (the box may move it up).
		}
	}
	check_same( 'each line gets its bag (the sticker none)', array( 1, 1, 3, null, 1 ), $bags );
	check_same( 'the invoices of all the listed orders were read in ONE call', array( array( 160, 161 ) ), $GLOBALS['fh_invp_calls'] );
	check_same( 'the tank groups of all of them in ONE call — and not the sticker\'s', array( array( 7, 8 ) ), $GLOBALS['fh_stay_calls'] );
}
fh_inv_catalogue();
$d = fh_inv_order( 653, array( new Fh_Fake_Item( 1, 'Sample Sticker', 1, 0, array( '_fh_sticker' => 'free' ) ), fh_inv_line( 2, 'Typed Blenny', 1, 162 ) ) );
$d->calls = array();
check( 'a sticker with no product: no bag, and its order is not even read for a plan', null === fishotel_packing_bag_for_item( $d->items[1] ) && array() === $d->calls, fh_test_export( $d->calls ) );
$d->calls = array();
check( 'a fish with no bag and none chosen by hand: no bag, and no plan worked out for it (only the bags chosen by hand are looked at)', null === fishotel_packing_bag_for_item( $d->items[2] ) && array() === array_diff( array_unique( array_column( $d->calls, 1 ) ), array( Packing::META_BAGS, Lines::META_FULFILLED_BY, Lines::META_IS_FULFILLMENT ) ), fh_test_export( $d->calls ) );

echo "4. (M17) A tank group the order did not list is read too\n";
fh_inv_catalogue();
$GLOBALS['fh_stays'] = array( 7 => array( 'product_id' => 0, 'size_slug' => 'small' ), 8 => array( 'product_id' => 0, 'size_slug' => 'big' ) );
fh_inv_order( 655, array( fh_inv_line( 1, 'Listed Goby', 1, 163, array( '_fh_stay' => '{"7":1}' ) ) ) );
$loose           = fh_inv_line( 2, 'Loose Tang', 1, 163, array( '_fh_stay' => '{"8":1}' ) );
$loose->order_id = 655; // Its order does not list it (a line being added).
Bags::for_item( wc_get_order( 655 )->items[1], $settings, $standard );
check_same( 'it gets its group\'s bag: Large', 3, Bags::for_item( $loose, $settings, $standard )['id'] ?? null );

echo "5. Order lines changed after payment\n";
fh_inv_catalogue();
$GLOBALS['fh_inv'][660] = array(
	array(
		'id'         => 30,
		'product_id' => 170,
		'lines'      => array( fh_rec( 'Twin Goby', 100, 101, 'small' ), fh_rec( 'Twin Goby', 110, null, 'big' ), fh_rec( 'Pair Goby', 100, 101, 'small' ), fh_rec( 'Pair Goby', 210, 211, 'tiny' ) ),
	),
);
$order  = fh_inv_order( 660, array( fh_inv_line( 2, 'Twin Goby', 1, 170 ), fh_inv_line( 4, 'Pair Goby', 1, 170 ) ) );
$result = fh_suggest_inv( $order );
check_same( 'one of two "Twin Goby" lines was deleted: which record is left cannot be told, and the two give different bags — no bag, the owner chooses; both "Pair Goby" records give Small — Small', array( null, 1 ), array( fh_fix_bag( $result, 0 ), fh_fix_bag( $result, 1 ) ) );
$order  = fh_inv_order( 661, array( fh_inv_line( 1, 'Twin Goby', 1, 170 ), fh_inv_line( 2, 'Twin Goby', 1, 170 ) ) );
$GLOBALS['fh_inv'][661] = $GLOBALS['fh_inv'][660];
Order_Packing::forget();
$result = fh_suggest_inv( $order );
check_same( 'both lines still there: each its own record, by its place (Small, Large)', array( 1, 3 ), array( fh_fix_bag( $result, 0 ), fh_fix_bag( $result, 1 ) ) );

echo "6. A line with no product that is not a fish gets no bag\n";
fh_inv_catalogue();
$GLOBALS['fh_stays'] = array( 7 => array( 'product_id' => 0, 'size_slug' => 'small' ) );
$order               = fh_inv_order(
	670,
	array(
		new Fh_Fake_Item( 1, 'Gift wrap (Small (1-2"))', 1, 0 ),
		new Fh_Fake_Item( 2, 'Sticker', 1, 0, array( '_fh_sticker' => 'free', '_fh_stay' => '{"7":1}' ) ),
		new Fh_Fake_Item( 3, 'Batch Goby (Small (1-2"))', 1, 0, array( '_fishotel_fish_id' => '999' ) ),
	)
);
check( 'gift wrap with a size in its name, a sticker with a tank group: no bag, no size', null === Bags::for_item( $order->items[1], $settings, $standard ) && null === Bags::for_item( $order->items[2], $settings, $standard ) && '' === Bags::item_size( $order->items[1], $standard ) . Bags::item_size( $order->items[2], $standard ) );
check( 'Bags::item_bag() says the same', null === Bags::item_bag( $order->items[1], $settings, $standard ) && null === Bags::item_bag( $order->items[2], $settings, $standard ) );
check_same( 'a group-order fish still gets the size in its name', 1, Bags::for_item( $order->items[3], $settings, $standard )['id'] ?? null );
check_same( 'the sticker\'s tank group was never read', array(), $GLOBALS['fh_stay_calls'] );

echo "7. The lookup's guards (M08, M10, M12, M13, M19, M23, M46)\n";
fh_inv_catalogue();
fh_product( new Fh_Fake_Product( 220, 'variable', array( 'pa_size' => array( 'small', 'show' ) ) ) );
fh_product( new Fh_Fake_Product( 221, 'variation', array( 'pa_size' => 'small' ), array(), 220 ) );
fh_product( new Fh_Fake_Product( 222, 'variation', array( 'pa_size' => 'show' ), array(), 220 ) );
fh_product( new Fh_Fake_Product( 906, 'post', array(), array( '_master_id' => '907' ) ) );
fh_product( new Fh_Fake_Product( 907, 'post', array(), array( '_wc_product_id' => '220' ) ) );
$GLOBALS['fh_terms'][220] = array( 'quarantined-fish' );
check_same( '(M08) a group-order product one of whose sizes has no bag: none — that fish\'s size decides', array( 'bag' => null, 'size' => '' ), $lookup::of_batch_fish( 906, $settings, $standard ) );
check_same( '(M10) a whole name in brackets is not a size at the end of a name', '', $lookup::name_size( '(small)', $standard['sizes'] ) );
check_same( '(M11) two records of the same name: the nth is the nth (pure)', 'big', $lookup::pick_record( array( fh_rec( 'Pair Tang', 100, 101, 'small' ), fh_rec( 'Pair Tang', 110, null, 'big' ) ), 'Pair Tang', 1 )['size_slug'] ?? null );
check_same( '(M12) a credit of the same name is never the fish\'s record', 'Small', $lookup::pick_record( array( fh_rec( 'Odd Goby', 110, null, 'big', null, 'credit' ), fh_rec( 'Odd Goby', 100, 101, 'small' ) ), 'Odd Goby', 0 )['size_slug'] === 'small' ? 'Small' : 'the credit' );

$GLOBALS['fh_inv'][680] = array(
	array( 'id' => 40, 'product_id' => 180, 'lines' => array( fh_rec( 'Dup Goby', 110, null, 'big' ) ) ),
	array( 'id' => 41, 'product_id' => 181, 'lines' => array( fh_rec( 'Dup Goby', 100, 101, 'small' ), fh_rec( 'Dup Goby', 110, null, 'big' ) ) ),
);
$order  = fh_inv_order( 680, array( fh_inv_line( 1, 'Dup Goby', 1, 180 ), fh_inv_line( 2, 'Dup Goby', 1, 181 ), fh_inv_line( 3, 'Dup Goby', 1, 181 ) ) );
$result = fh_suggest_inv( $order );
check_same( '(M13) two invoices in one order with fish of the same name: each line is placed among its OWN invoice\'s fish (Large; Small, Large)', array( 3, 1, 3 ), array( fh_fix_bag( $result, 0 ), fh_fix_bag( $result, 1 ), fh_fix_bag( $result, 2 ) ) );

$GLOBALS['fh_inv'][681] = array( array( 'id' => 42, 'product_id' => 182, 'lines' => array( fh_rec( 'Shop Thing', 100, 101, 'small' ) ) ) );
$order                  = fh_inv_order( 681, array( fh_inv_line( 1, 'Shop Thing', 1, 182 ) ) );
$order->items[1]->product_id = 140; // A line WITH a product that gives no bag.
$GLOBALS['fh_invp_calls']    = array();
check( '(M19) a line with a product is never looked up: no bag from an invoice record, nothing read', null === Bags::item_bag( $order->items[1], $settings, $standard ) && array() === $GLOBALS['fh_invp_calls'] );

$GLOBALS['fh_inv'][682] = array( array( 'id' => 43, 'product_id' => 140, 'lines' => array( fh_rec( 'Kept Twin', 100, 101, 'small' ), fh_rec( 'Kept Twin', 110, null, 'big' ) ) ) );
$snapshot               = wp_json_encode( array( array( 'name' => 'Kept Twin', 'qty' => 1, 'price' => 10, 'kind' => 'fish' ), array( 'name' => 'Kept Twin', 'qty' => 1, 'price' => 10, 'kind' => 'fish' ) ) );
$order                  = fh_inv_order( 682, array( new Fh_Fake_Item( 1, 'Kept Invoice (1/2/26)', 1, 140, array( '_fh_invoice_lines' => $snapshot, '_fh_invoice_product_id' => '140' ) ) ) );
check_same( '(M23) two fish of the same name in an Invoice kept as one line: each its own record (Small, Large)', array( '1 × Kept Twin → Small (invoice)', '1 × Kept Twin → Large (invoice)' ), fh_inv_lines( fh_suggest_inv( $order ) ) );

$GLOBALS['fh_inv'][683] = array( array( 'id' => 44, 'product_id' => 183, 'lines' => array( fh_rec( 'Changing Goby', 100, 101, 'small' ) ) ) );
$order                  = fh_inv_order( 683, array( fh_inv_line( 1, 'Changing Goby', 1, 183 ) ) );
$first                  = Bags::for_item( $order->items[1], $settings, $standard )['id'] ?? null;
$GLOBALS['fh_inv'][683][0]['lines'] = array( fh_rec( 'Changing Goby', 110, null, 'big' ) );
Order_Packing::forget();
check_same( '(M46) Order_Packing::forget() drops what the lookup kept: the next read sees the new record', array( 1, 3 ), array( $first, Bags::for_item( $order->items[1], $settings, $standard )['id'] ?? null ) );

echo "8. A bag chosen by hand (M24, M25, M26, M27, M30)\n";
fh_inv_catalogue();
$lines = Order_Packing::keyed(
	array(
		array( 'order_id' => 690, 'item_id' => 1, 'name' => 'Three Blennies', 'qty' => 3, 'fish_per_bag' => 1, 'bag' => null, 'bags' => 0, 'size' => '' ),
		array( 'order_id' => 690, 'item_id' => 2, 'name' => 'Shop Goby', 'qty' => 1, 'fish_per_bag' => 1, 'bag' => Bags::describe( Bags::find( $settings['bags'], 1 ), Bags::SOURCE_MAP, 'small', $standard['sizes'] ), 'bags' => 1, 'size' => 'small' ),
		array( 'order_id' => 690, 'item_id' => 3, 'name' => 'Unknown Bag Blenny', 'qty' => 1, 'fish_per_bag' => 1, 'bag' => null, 'bags' => 0, 'size' => '' ),
	)
);
$with  = Order_Packing::with_hand_bags( $lines, array( '690-1-0' => 2, '690-2-0' => 3, '690-3-0' => 99 ), $settings, $standard );
check_same( '(M25) a bag chosen by hand for a line of 3 fish is 3 bags', array( 2, 'hand', 3 ), array( $with[0]['bag']['id'] ?? null, $with[0]['bag']['source'] ?? null, $with[0]['bags'] ) );
check_same( '(M24) a line that has a bag keeps it (the plan uses the choice, see overrides())', array( 1, 'map' ), array( $with[1]['bag']['id'], $with[1]['bag']['source'] ) );
check_same( '(M26) a bag that is not in the list any more is not used', null, $with[2]['bag'] );
check( '(M27) an Invoice whose fish could not be read (one line for many fish) offers no choice', false === Order_Packing::can_choose( array( 'key' => '690-4-0', 'reason' => 'its fish could not be read' ) ) && true === Order_Packing::can_choose( array( 'key' => '690-4-0' ) ) );

$GLOBALS['fh_inv'][691] = array( array( 'id' => 45, 'product_id' => 140, 'lines' => array( fh_rec( 'Kept Goby', 100, 101, 'small' ) ) ) );
$snapshot               = wp_json_encode( array( array( 'name' => 'Kept Goby', 'qty' => 1, 'price' => 10, 'kind' => 'fish' ), array( 'name' => 'Kept Blenny', 'qty' => 1, 'price' => 10, 'kind' => 'fish' ) ) );
$order                  = fh_inv_order( 691, array( new Fh_Fake_Item( 1, 'Kept Invoice (1/2/26)', 1, 140, array( '_fh_invoice_lines' => $snapshot, '_fh_invoice_product_id' => '140' ) ) ), array( '_fh_packing_bags' => array( '691-1-1' => 3 ) ) );
$picked                 = fishotel_packing_bag_for_item( $order->items[1] );
check( '(M30) the pick list gets the bag CHOSEN BY HAND for an Invoice kept as one line, not the bag another of its fish was found to have', is_array( $picked ) && 3 === ( $picked['min']['id'] ?? $picked['id'] ) && true === ( $picked['chosen_by_hand'] ?? null ), fh_test_export( $picked ) );

echo "9. A combined box (M29, M36, M47)\n";
fh_inv_catalogue();
$source = fh_inv_order( 692, array( fh_inv_line( 1, 'Combined Blenny', 1, 164 ) ), array( '_fishotel_fulfilled_by_order' => '693' ) );
$wrap   = fh_order( new Fh_Fake_Order( 693, array(), array( '_fishotel_is_fulfillment' => '1', '_fishotel_fulfillment_sources' => '692', '_fh_packing_bags' => array( '692-1-0' => 2 ) ), 'fulfillment' ) );
Order_Packing::forget();
$picked = fishotel_packing_bag_for_item( $source->items[1] );
check( '(M29) the pick list reads the bag chosen on the combined box, where it is kept', is_array( $picked ) && 2 === $picked['id'], fh_test_export( $picked ) );
$html = Order_Box::render_body( $source );
check( '(M36) the source order itself offers no "Choose a bag…": the bags are chosen on the combined box', false === strpos( $html, 'Choose a bag' ) );
$messages = Order_Packing::messages(
	array_merge(
		fh_suggest_inv( $source ),
		array(
			'packed_with' => 693,
			'incomplete'  => array( array( 'item_id' => 1, 'order_id' => 692, 'name' => 'Combined Blenny', 'qty' => 1, 'reason' => 'no bag size', 'choose' => true ) ),
		)
	),
	$settings,
	$current
);
check( '(M47) no "choose a bag for it in the list above" on an order packed with a combined box', false === strpos( implode( ' ', $messages ), 'in the list above' ), fh_test_export( $messages ) );

echo "10. The box chooser while a fish has no bag (M35)\n";
fh_inv_catalogue();
$order = fh_inv_order( 694, array( fh_inv_line( 1, 'Typed Blenny', 1, 165 ), new Fh_Fake_Item( 2, 'Shop Goby - Small', 1, 100, array( 'pa_size' => 'small' ), 101 ) ) );
$html  = Order_Box::render_body( $order );
check( 'the boxes to choose by hand carry no "so many %" worked out without the fish', 0 === preg_match( '/<option value="[^"]*">[^<]*—\s*[\d.]+%/u', $html ) && false !== strpos( $html, 'Use this box' ), substr( strip_tags( $html ), 0, 400 ) );

echo "11. Which lines are fish (M38)\n";
check( 'a fee or shipping line is never a fish, whatever it carries', false === fishotel_packing_is_fish_line( new Fh_Fake_Fee_Item( 9, 'Batch Goby', 1, 0, array( '_fishotel_fish_id' => '900' ) ) ) );

Packing::set_enabled( false );
fh_finish();
